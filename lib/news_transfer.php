<?php

declare(strict_types=1);

require_once __DIR__ . '/json_transfer.php';

/**
 * @param array<string,mixed> $data
 * @return list<string>
 */
function importNewsCatalog(PDO $pdo, array $data): array
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('News import requires a transaction.');
    }
    if (array_key_exists('news', $data) && !is_array($data['news'])) {
        throw new UnexpectedValueException('Invalid news export section.');
    }
    $total = count($data['news'] ?? []);
    if (!$total) {
        return [];
    }

    // Local users and preview links are not portable. Never attach a foreign item to local history.
    $existing = $pdo->prepare("SELECT 1 FROM cms_news WHERE id = ?
        UNION ALL SELECT 1 FROM cms_revisions WHERE entity_type = 'news' AND entity_id = ?
        UNION ALL SELECT 1 FROM cms_content_locks WHERE entity_type = 'news' AND entity_id = ? LIMIT 1");
    $insert = $pdo->prepare('INSERT INTO cms_news (
        id, title, slug, content, status, created_at, updated_at, publish_at, unpublish_at,
        admin_note, meta_title, meta_description, deleted_at
    ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $imported = $review = 0;
    foreach (jsonTransferRows($data, 'news', true) as $id => $row) {
        if (!jsonTransferRowValid($row, ['title' => 255, 'meta_title' => 160])
            || !jsonTransferScheduleValid($row) || !is_string($row['content'] ?? null)
            || trim($row['content']) === '' || !isset($row['created_at'])) {
            continue;
        }
        $existing->execute([$id, $id, $id]);
        if ($existing->fetchColumn() !== false) {
            continue;
        }
        $title = newsTitleCandidate((string)($row['title'] ?? ''), $row['content']);
        $slug = newsSlug((string)($row['slug'] ?? ''));
        $status = $row['status'] ?? 'draft';
        if (!isset($row['status']) || ($status === 'published'
            && array_diff(['publish_at', 'unpublish_at', 'deleted_at'], array_keys($row)) !== [])) {
            $status = 'draft';
            $review++;
        }
        $insert->execute([
            $id, $title, uniqueNewsSlug($pdo, $slug !== '' ? $slug : $title), $row['content'], $status,
            $row['created_at'], $row['updated_at'] ?? $row['created_at'],
            ($row['publish_at'] ?? '') !== '' ? $row['publish_at'] : null,
            ($row['unpublish_at'] ?? '') !== '' ? $row['unpublish_at'] : null,
            $row['admin_note'] ?? '', $row['meta_title'] ?? '', $row['meta_description'] ?? '', $row['deleted_at'] ?? null,
        ]);
        $imported++;
    }
    $summary = [sprintf('Novinky: importováno %d, přeskočeno %d.', $imported, $total - $imported)];
    if ($review > 0) {
        $summary[] = "Novinky s neúplnými údaji o zveřejnění uložené jako koncepty: {$review}. Před publikací zkontrolujte termíny.";
    }
    return $summary;
}
