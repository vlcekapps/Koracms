<?php

declare(strict_types=1);

require_once __DIR__ . '/json_transfer.php';

/** @param array<string,mixed> $data
 * @return array<int,int>
 */
function importMediaCollections(PDO $pdo, array $data): array
{
    $map = [];
    $lookup = $pdo->prepare('SELECT * FROM cms_media_collections WHERE slug = ?');
    $insert = $pdo->prepare(
        'INSERT INTO cms_media_collections (name, slug, description, default_visibility, default_credit,
         default_license_label, default_license_url, sort_order, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)'
    );
    foreach (jsonTransferRows($data, 'media_collections') as $id => $row) {
        if (!jsonTransferRowValid($row, ['name' => 160, 'slug' => 180, 'default_credit' => 255,
            'default_license_label' => 120, 'default_license_url' => 255])
            || !is_string($row['name'] ?? null) || trim($row['name']) === ''
            || !in_array($row['default_visibility'] ?? null, ['private', 'public'], true)) {
            continue;
        }
        $candidate = trim((string)($row['slug'] ?? ''));
        $slug = slugify($candidate === '' ? $row['name'] : $candidate);
        $url = trim((string)($row['default_license_url'] ?? ''));
        if ($slug === '' || strlen($slug) > 180 || ($url !== '' && normalizeMediaLicenseUrl($url) === '')) {
            continue;
        }
        $values = [
            'name' => trim($row['name']), 'slug' => $slug, 'description' => $row['description'] ?? '',
            'default_visibility' => $row['default_visibility'], 'default_credit' => $row['default_credit'] ?? '',
            'default_license_label' => $row['default_license_label'] ?? '', 'default_license_url' => $url,
            'sort_order' => (int)($row['sort_order'] ?? 0),
        ];
        $lookup->execute([$slug]);
        $existing = $lookup->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
            if (!array_diff_assoc($values, $existing)) {
                $map[$id] = (int)$existing['id'];
            }
            continue;
        }
        $created = $row['created_at'] ?? date('Y-m-d H:i:s');
        $insert->execute([...array_values($values), $created, $row['updated_at'] ?? $created]);
        $map[$id] = (int)$pdo->lastInsertId();
    }
    return $map;
}

/** @param array<string,mixed> $row */
function mediaTransferFileValid(array $row): bool
{
    if (!jsonTransferRowValid($row, ['filename' => 255, 'original_name' => 255, 'alt_text' => 500,
        'credit' => 255, 'license_label' => 120, 'license_url' => 255])
        || !in_array($row['visibility'] ?? null, ['private', 'public'], true)
        || ($row['folder'] ?? 'media') !== 'media') {
        return false;
    }
    $filename = $row['filename'] ?? null;
    $mime = $row['mime_type'] ?? null;
    $size = $row['file_size'] ?? null;
    $license = trim((string)($row['license_url'] ?? ''));
    return is_string($filename) && preg_match('/^[a-zA-Z0-9_-][a-zA-Z0-9_.-]*\.[a-zA-Z0-9]+$/D', $filename) === 1
        && is_string($mime) && isset(mediaAllowedMimeMap()[$mime])
        && strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === mediaSanitizeExtension($filename, $mime)
        && (is_string($size) || is_int($size))
        && filter_var($size, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]) !== false
        && ($license === '' || normalizeMediaLicenseUrl($license) !== '');
}

/**
 * Stored filenames and numeric endpoints occur in authored content. Never rename or
 * renumber them, alias a local file, or reuse an unrelated uploader during transfer.
 * @param array<string,mixed> $data
 * @return list<string>
 */
function importMediaCatalog(PDO $pdo, array $data): array
{
    if (!isset($data['media']) && !isset($data['media_collections'])) {
        return [];
    }
    if (!$pdo->inTransaction()) {
        throw new LogicException('Import knihovny médií vyžaduje transakci.');
    }
    if (!is_array($data['media'] ?? []) || !is_array($data['media_collections'] ?? [])) {
        throw new InvalidArgumentException('Neplatný formát knihovny médií.');
    }

    $collections = importMediaCollections($pdo, $data);
    $added = 0;
    $insert = $pdo->prepare(
        'INSERT INTO cms_media (id, filename, original_name, mime_type, file_size, folder, collection_id, alt_text,
         caption, description, credit, license_label, license_url, visibility, created_at, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    // Different image extensions can share the same derived WebP and thumbnail.
    $files = [];
    $ids = [];
    $local = $pdo->query('SELECT id, filename FROM cms_media');
    while ($existing = $local->fetch(PDO::FETCH_ASSOC)) {
        $ids[(int)$existing['id']] = true;
        $files[strtolower(pathinfo($existing['filename'], PATHINFO_FILENAME))] = true;
    }
    foreach (jsonTransferRows($data, 'media') as $id => $row) {
        if (isset($ids[$id]) || !mediaTransferFileValid($row)) {
            continue;
        }
        $stem = strtolower(pathinfo($row['filename'], PATHINFO_FILENAME));
        $collection = $collections[jsonTransferId($row['collection_id'] ?? null)] ?? null;
        if (isset($files[$stem]) || ($collection === null && !in_array($row['collection_id'] ?? null, [null, 0, '0', ''], true))) {
            continue;
        }
        $created = $row['created_at'] ?? date('Y-m-d H:i:s');
        $insert->execute([
            $id, $row['filename'], $row['original_name'] ?? $row['filename'], $row['mime_type'], $row['file_size'],
            'media', $collection, $row['alt_text'] ?? '', $row['caption'] ?? '', $row['description'] ?? '',
            $row['credit'] ?? '', $row['license_label'] ?? '', normalizeMediaLicenseUrl((string)($row['license_url'] ?? '')),
            $row['visibility'], $created, $row['updated_at'] ?? $created,
        ]);
        $files[$stem] = true;
        $added++;
    }
    return [
        'Kolekce médií: přiřazeno nebo přidáno ' . count($collections) . ', přeskočeno ' . (count($data['media_collections'] ?? []) - count($collections)) . '.',
        'Média: přidáno ' . $added . ', přeskočeno ' . (count($data['media'] ?? []) - $added) . '.',
    ];
}
