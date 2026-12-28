<?php

declare(strict_types=1);

/** Source identifiers must be unambiguous positive MySQL INTs, not coerced values. */
function jsonTransferId(mixed $value): int
{
    return is_int($value) || is_string($value)
        ? (int)filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]])
        : 0;
}

/**
 * @param array<string,mixed> $data
 * @return array<int,array<string,mixed>>
 */
function jsonTransferRows(array $data, string $key, bool $includeDeleted = false): array
{
    $rows = [];
    $seen = [];
    foreach ($data[$key] ?? [] as $row) {
        $id = jsonTransferId($row['id'] ?? null);
        if (!$id || isset($seen[$id])) {
            unset($rows[$id]);
            continue;
        }
        $seen[$id] = true;
        if (is_array($row) && ($includeDeleted || empty($row['deleted_at']))) {
            $rows[$id] = $row;
        }
    }
    return $rows;
}

/**
 * @param array<string,mixed> $row
 * @param array<string,int> $limits
 */
function jsonTransferRowValid(array $row, array $limits): bool
{
    foreach ($row as $value) {
        if ($value !== null && (!is_scalar($value) || (is_string($value) && strlen($value) > 65535))) {
            return false;
        }
    }
    foreach ($limits as $field => $limit) {
        if (mb_strlen((string)($row[$field] ?? '')) > $limit) {
            return false;
        }
    }
    foreach (['created_at', 'updated_at', 'deleted_at'] as $field) {
        if (isset($row[$field]) && !jsonTransferDateTimeValid($row[$field])) {
            return false;
        }
    }
    foreach (['is_published', 'is_active'] as $field) {
        if (array_key_exists($field, $row) && !in_array($row[$field], [0, 1, '0', '1'], true)) {
            return false;
        }
    }
    return (!array_key_exists('status', $row) || in_array($row['status'], ['draft', 'pending', 'published'], true))
        && filter_var($row['sort_order'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]) !== false;
}

function jsonTransferDateValid(string $value): bool
{
    return preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $value) === 1
        && checkdate((int)substr($value, 5, 2), (int)substr($value, 8, 2), (int)substr($value, 0, 4));
}

function jsonTransferDateTimeValid(mixed $value): bool
{
    return is_string($value) && preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value) === 1
        && jsonTransferDateValid(substr($value, 0, 10))
        && substr($value, 11, 2) <= 23 && substr($value, 14, 2) <= 59 && substr($value, 17, 2) <= 59;
}

/** @param array<string,mixed> $row */
function jsonTransferScheduleValid(array $row): bool
{
    foreach (['publish_at', 'unpublish_at'] as $field) {
        $value = $row[$field] ?? '';
        if ($value === '') {
            continue;
        }
        if (!jsonTransferDateTimeValid($value)) {
            return false;
        }
    }
    return empty($row['publish_at']) || empty($row['unpublish_at']) || $row['publish_at'] < $row['unpublish_at'];
}

/**
 * Match both ends of a media link. IDs alone can refer to unrelated local files.
 * @param array<int,array<string,mixed>> $media
 */
function jsonTransferPublicImage(PDO $pdo, array $media, mixed $value): ?int
{
    $id = jsonTransferId($value);
    $source = $media[$id] ?? null;
    if (!$source || !jsonTransferRowValid($source, []) || ($source['visibility'] ?? '') !== 'public'
        || empty($source['filename']) || !mediaCanPreviewImage($source)) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT filename, folder, mime_type, file_size FROM cms_media WHERE id = ? AND visibility = 'public'");
    $stmt->execute([$id]);
    $target = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$target) {
        return null;
    }
    foreach ($target as $field => $expected) {
        if ((string)($source[$field] ?? '') !== (string)$expected) {
            return null;
        }
    }
    return $id;
}

/** @return array<string,int> Closed list: never trust incoming setting names, even from a legacy backup. */
function jsonTransferSettingLimits(): array
{
    return [
        'site_name' => 255, 'site_description' => 2000, 'board_public_label' => 60,
        'news_per_page' => 100, 'blog_per_page' => 100, 'events_per_page' => 100, 'board_per_page' => 100,
    ];
}

/**
 * @param array<mixed> $rows
 * @return array<string,string>
 */
function jsonTransferSettings(array $rows): array
{
    $limits = jsonTransferSettingLimits();
    $seen = $result = [];
    foreach ($rows as $row) {
        $key = $row['key'] ?? null;
        if (!is_string($key) || !isset($limits[$key])) {
            continue;
        }
        if (isset($seen[$key])) {
            unset($result[$key]);
            continue;
        }
        $seen[$key] = true;
        $value = $row['value'] ?? null;
        if (!is_string($value) && !is_int($value)) {
            continue;
        }
        $value = trim((string)$value);
        if (str_ends_with($key, '_per_page')) {
            if (!ctype_digit($value) || (int)$value < 1 || (int)$value > $limits[$key]) {
                continue;
            }
            $value = (string)(int)$value;
        } elseif (mb_strlen($value) > $limits[$key] || preg_match('/[\x00-\x1f\x7f]/', $value)
            || ($value === '' && $key !== 'site_description')) {
            continue;
        }
        $result[$key] = $value;
    }
    return $result;
}

/** @return list<array{key:string,value:string}> */
function jsonExportSettings(PDO $pdo): array
{
    $keys = array_keys(jsonTransferSettingLimits());
    $marks = implode(',', array_fill(0, count($keys), '?'));
    $stmt = $pdo->prepare("SELECT `key`, value FROM cms_settings WHERE `key` IN ($marks)");
    $stmt->execute($keys);
    $rows = [];
    foreach (jsonTransferSettings($stmt->fetchAll(PDO::FETCH_ASSOC)) as $key => $value) {
        $rows[] = ['key' => $key, 'value' => $value];
    }
    return $rows;
}

/**
 * Drop sections outside the selected scope before any module can process their rows.
 * @param array<string,mixed> $data
 * @param list<string> $keys
 * @param list<string> $summary
 */
function jsonSkipSections(array &$data, array $keys, array &$summary, string $label): void
{
    $hasData = false;
    foreach ($keys as $key) {
        $hasData = $hasData || !empty($data[$key]);
        unset($data[$key]);
    }
    if ($hasData) {
        $summary[] = $label . ': vynecháno, není součástí zvoleného přenosu.';
    }
}

/**
 * Reject all occurrences of an ambiguous email, including conflicting confirmation states.
 * @param array<string,mixed> $data
 * @return array<int,array<string,mixed>>
 */
function jsonTransferConfirmedSubscribers(array $data, string $section): array
{
    $counts = [];
    foreach ($data[$section] ?? [] as $row) {
        if (is_string($row['email'] ?? null)) {
            $key = strtolower(trim($row['email']));
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
    }
    $subscribers = [];
    foreach (jsonTransferRows($data, $section) as $id => $row) {
        $email = is_string($row['email'] ?? null) ? trim($row['email'], ' ') : '';
        if (!in_array($row['confirmed'] ?? null, [1, '1'], true)
            || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 || preg_match('/[\x00-\x1F\x7F]/', $email)
            || $counts[strtolower($email)] !== 1
            || (isset($row['created_at']) && !jsonTransferDateTimeValid($row['created_at']))
            || (isset($row['confirmed_at']) && !jsonTransferDateTimeValid($row['confirmed_at']))) {
            continue;
        }
        $subscribers[$id] = [
            'email' => $email, 'created_at' => $row['created_at'] ?? date('Y-m-d H:i:s'),
            'confirmed_at' => $row['confirmed_at'] ?? null,
        ];
        if (array_key_exists('all_categories', $row)) {
            $subscribers[$id]['all_categories'] = $row['all_categories'];
        }
    }
    return $subscribers;
}

/**
 * @param array<string,mixed> $data
 * @return list<string>
 */
function importNewsletterData(PDO $pdo, array $data): array
{
    $summary = [];
    foreach (['subscribers', 'newsletters'] as $key) {
        if (array_key_exists($key, $data) && !is_array($data[$key])) {
            throw new InvalidArgumentException('Neplatný formát newsletteru.');
        }
    }
    if (!empty($data['subscribers'])) {
        $insert = $pdo->prepare('INSERT IGNORE INTO cms_subscribers
            (id, email, confirmed, token, created_at) VALUES (?, ?, 1, ?, ?)');
        $added = 0;
        foreach (jsonTransferConfirmedSubscribers($data, 'subscribers') as $id => $row) {
            $insert->execute([$id, $row['email'], bin2hex(random_bytes(32)), $row['created_at']]);
            $added += $insert->rowCount();
        }
        $summary[] = 'Odběratelé newsletteru: přidáno ' . $added . ', přeskočeno ' . (count($data['subscribers']) - $added) . '.';
    }
    if (!empty($data['newsletters'])) {
        $insert = $pdo->prepare('INSERT IGNORE INTO cms_newsletters
            (id, subject, body, recipient_count, sent_at, created_at) VALUES (?, ?, ?, ?, ?, ?)');
        $added = 0;
        foreach (jsonTransferRows($data, 'newsletters') as $id => $row) {
            $subject = $row['subject'] ?? null;
            $body = $row['body'] ?? null;
            $count = $row['recipient_count'] ?? 0;
            if (!is_string($subject) || trim($subject) === '' || mb_strlen($subject) > 255 || preg_match('/[\r\n\x00]/', $subject)
                || !is_string($body) || trim($body) === '' || strlen($body) > 65535 || str_contains($body, "\0")
                || (!in_array($count, [0, '0'], true) && jsonTransferId($count) === 0)
                || (isset($row['sent_at']) && !jsonTransferDateTimeValid($row['sent_at']))
                || (isset($row['created_at']) && !jsonTransferDateTimeValid($row['created_at']))) {
                continue;
            }
            $insert->execute([$id, $subject, $body, $count, $row['sent_at'] ?? null, $row['created_at'] ?? date('Y-m-d H:i:s')]);
            $added += $insert->rowCount();
        }
        $summary[] = 'Historie newsletteru: přidáno ' . $added . ', přeskočeno ' . (count($data['newsletters']) - $added) . '.';
    }
    return $summary;
}
