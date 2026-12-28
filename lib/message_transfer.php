<?php

declare(strict_types=1);

require_once __DIR__ . '/json_transfer.php';
require_once __DIR__ . '/messages.php';

/**
 * Topic IDs are local. Only reuse a slug if the complete topic matches.
 * Never change an existing contact recipient as a side effect of import.
 * @param array<string,mixed> $data
 * @return array<int,int>
 */
function importMessageTopics(PDO $pdo, array $data, bool $contact): array
{
    $key = $contact ? 'contact_topics' : 'chat_topics';
    $rows = jsonTransferRows($data, $key);
    if (!$rows) {
        return [];
    }
    $find = $pdo->prepare($contact
        ? 'SELECT * FROM cms_contact_topics WHERE slug = ?'
        : 'SELECT * FROM cms_chat_topics WHERE slug = ?');
    $insert = $pdo->prepare($contact
        ? 'INSERT INTO cms_contact_topics (name, slug, description, is_active, sort_order, created_at, updated_at, recipient_email) VALUES (?,?,?,?,?,?,?,?)'
        : 'INSERT INTO cms_chat_topics (name, slug, description, is_active, sort_order, created_at, updated_at) VALUES (?,?,?,?,?,?,?)');
    $map = [];
    foreach ($rows as $id => $row) {
        if (!jsonTransferRowValid($row, ['name' => 255, 'slug' => 150, 'recipient_email' => 255])
            || !is_string($row['name'] ?? null) || (isset($row['slug']) && !is_string($row['slug']))
            || (isset($row['recipient_email']) && !is_string($row['recipient_email']))) {
            continue;
        }
        $name = trim($row['name']);
        $slug = trim($row['slug'] ?? '');
        $slug = $slug === '' ? rtrim(substr(slugify($name), 0, 150), '-') : slugify($slug);
        $email = $contact ? trim($row['recipient_email'] ?? '') : '';
        if ($name === '' || $slug === '' || strlen($slug) > 150
            || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            continue;
        }
        $active = (int)($row['is_active'] ?? 0);
        $order = (int)($row['sort_order'] ?? 0);
        $description = (string)($row['description'] ?? '');
        $find->execute([$slug]);
        $existing = $find->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
            if ($existing['name'] === $name && (string)$existing['description'] === $description
                && (int)$existing['is_active'] === $active && (int)$existing['sort_order'] === $order
                && ($existing['recipient_email'] ?? '') === $email) {
                $map[$id] = (int)$existing['id'];
            }
            continue;
        }
        $created = $row['created_at'] ?? date('Y-m-d H:i:s');
        $values = [$name, $slug, $description, $active, $order, $created, $row['updated_at'] ?? $created];
        if ($contact) {
            $values[] = $email;
        }
        $insert->execute($values);
        $map[$id] = (int)$pdo->lastInsertId();
    }
    return $map;
}

/** @param array<string,mixed> $row */
function messageTransferRowValid(array $row): bool
{
    // Inbox and moderation statuses have different enums than editorial content.
    unset($row['status']);
    if (!jsonTransferRowValid($row, [
        'name' => 100, 'email' => 255, 'topic_label' => 255, 'web' => 255, 'reference_code' => 32,
        'replied_subject' => 255, 'replied_to_email' => 255, 'event_type' => 50,
    ]) || !is_string($row['message'] ?? null) || trim($row['message']) === '') {
        return false;
    }
    foreach (['pinned_at', 'pinned_until', 'approved_at', 'replied_at'] as $time) {
        if (isset($row[$time]) && !jsonTransferDateTimeValid($row[$time])) {
            return false;
        }
    }
    return true;
}

/**
 * Thread IDs form public URLs. Keep them or skip the entire thread on conflict.
 * Reply, event and user IDs are installation-local and must not be copied.
 * @param array<string,mixed> $data
 * @return list<string>
 */
function importMessageCatalog(PDO $pdo, array $data): array
{
    $keys = ['chat_topics', 'contact_topics', 'chat', 'chat_replies', 'chat_history'];
    if (!array_intersect($keys, array_keys($data))) {
        return [];
    }
    if (!$pdo->inTransaction()) {
        throw new LogicException('Import zpráv vyžaduje transakci.');
    }
    foreach ($keys as $key) {
        if (array_key_exists($key, $data) && !is_array($data[$key])) {
            throw new InvalidArgumentException('Neplatná struktura přenášených zpráv.');
        }
    }
    $topics = importMessageTopics($pdo, $data, false);
    $contacts = importMessageTopics($pdo, $data, true);
    $summary = [];
    foreach (['chat_topics' => ['Témata chatu', count($topics)], 'contact_topics' => ['Témata kontaktu', count($contacts)]] as $key => [$label, $total]) {
        if (!empty($data[$key])) {
            $summary[] = $label . ': přiřazeno nebo přidáno ' . $total . ', přeskočeno ' . (count($data[$key]) - $total) . '.';
        }
    }
    if (empty($data['chat'])) {
        return $summary;
    }
    $occupied = $pdo->prepare(
        'SELECT 1 FROM cms_chat WHERE id = ?
         UNION ALL SELECT 1 FROM cms_chat_replies WHERE chat_id = ?
         UNION ALL SELECT 1 FROM cms_chat_history WHERE chat_id = ? LIMIT 1'
    );
    $byReference = $pdo->prepare('SELECT id FROM cms_chat WHERE reference_code = ? LIMIT 1');
    $insert = $pdo->prepare(
        'INSERT INTO cms_chat
         (id, topic_id, topic_label, conversation_type, reference_code, name, email, web, message, status, public_visibility,
          is_pinned, pinned_until, pinned_at, approved_at, internal_note, replied_at, replied_subject, replied_to_email,
          replied_body, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    $now = date('Y-m-d H:i:s');
    $importedChats = [];
    foreach (jsonTransferRows($data, 'chat') as $chatId => $row) {
        if (!messageTransferRowValid($row) || !is_string($row['name'] ?? null) || trim($row['name']) === '') {
            continue;
        }
        $occupied->execute([$chatId, $chatId, $chatId]);
        if ($occupied->fetchColumn() !== false) {
            continue;
        }
        $topicId = $topics[jsonTransferId($row['topic_id'] ?? null)] ?? null;
        if ($topicId === null && !in_array($row['topic_id'] ?? null, [null, 0, '0', ''], true)) {
            continue;
        }
        $reference = trim((string)($row['reference_code'] ?? ''));
        if ($reference !== '') {
            $byReference->execute([$reference]);
            if ($byReference->fetchColumn() !== false) {
                continue;
            }
        }
        $type = chatImportedType($row);
        $visibility = $type === 'public' ? normalizeChatPublicVisibility((string)($row['public_visibility'] ?? 'pending')) : 'hidden';
        $approved = $visibility === 'approved';
        $pinned = $approved && in_array($row['is_pinned'] ?? null, [1, '1'], true);
        $insert->execute([
            $chatId, $topicId, (string)($row['topic_label'] ?? ''), $type, $reference,
            trim($row['name']), trim((string)($row['email'] ?? '')), (string)($row['web'] ?? ''), $row['message'],
            normalizeMessageStatus(is_string($row['status'] ?? null) ? $row['status'] : 'new'), $visibility,
            (int)$pinned, $pinned ? ($row['pinned_until'] ?? null) : null, $pinned ? ($row['pinned_at'] ?? null) : null,
            $approved ? ($row['approved_at'] ?? null) : null, $row['internal_note'] ?? '', $row['replied_at'] ?? null,
            $row['replied_subject'] ?? '', $row['replied_to_email'] ?? '', $row['replied_body'] ?? '',
            $row['created_at'] ?? $now, $row['updated_at'] ?? $row['created_at'] ?? $now,
        ]);
        $importedChats[$chatId] = $type;
    }
    $summary[] = 'Chat zprávy importovány: ' . count($importedChats) . '. Přeskočeno: ' . (count($data['chat']) - count($importedChats)) . '.';
    $reply = $pdo->prepare(
        'INSERT INTO cms_chat_replies (chat_id, name, email, message, status, approved_at, created_at, updated_at)
         VALUES (?,?,?,?,?,?,?,?)'
    );
    $event = $pdo->prepare('INSERT INTO cms_chat_history (chat_id, event_type, message, created_at) VALUES (?,?,?,?)');
    $replies = $events = 0;
    foreach ($data['chat_replies'] ?? [] as $row) {
        $chatId = jsonTransferId($row['chat_id'] ?? null);
        if (($importedChats[$chatId] ?? null) !== 'public' || !messageTransferRowValid($row)
            || !is_string($row['name'] ?? null) || trim($row['name']) === '' || !is_string($row['status'] ?? 'pending')) {
            continue;
        }
        $status = normalizeChatReplyStatus((string)($row['status'] ?? 'pending'));
        $reply->execute([
            $chatId, trim($row['name']), $row['email'] ?? '', $row['message'], $status,
            $status === 'approved' ? ($row['approved_at'] ?? null) : null,
            $row['created_at'] ?? $now, $row['updated_at'] ?? $row['created_at'] ?? $now,
        ]);
        $replies++;
    }
    foreach ($data['chat_history'] ?? [] as $row) {
        $chatId = jsonTransferId($row['chat_id'] ?? null);
        if (!isset($importedChats[$chatId]) || !messageTransferRowValid($row)) {
            continue;
        }
        $event->execute([$chatId, $row['event_type'] ?? 'workflow', $row['message'], $row['created_at'] ?? $now]);
        $events++;
    }
    $summary[] = 'Přidáno odpovědí: ' . $replies . ', záznamů historie: ' . $events . '.';
    return $summary;
}
