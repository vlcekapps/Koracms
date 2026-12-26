<?php

declare(strict_types=1);

require_once __DIR__ . '/json_transfer.php';

/**
 * @param array<string,mixed> $data
 * @return list<string>
 */
function importDownloadCatalog(PDO $pdo, array $data): array
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('Download import requires a transaction.');
    }
    $total = 0;
    foreach (['dl_categories', 'download_series', 'downloads'] as $key) {
        if (array_key_exists($key, $data) && !is_array($data[$key])) {
            throw new UnexpectedValueException('Invalid download export section: ' . $key);
        }
        $total += count($data[$key] ?? []);
    }
    if ($total === 0) {
        return [];
    }

    $now = date('Y-m-d H:i:s');
    $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $added = $review = $invalidDownloadReferences = 0;
    $categories = $series = $current = $legacy = [];
    // Reusing a missing parent's ID would adopt unrelated local files, even in trash.
    $categoryUsed = $pdo->prepare("SELECT id FROM cms_downloads WHERE dl_category_id = ? LIMIT 1" . $lock);
    $seriesUsed = $pdo->prepare("SELECT id FROM cms_downloads WHERE download_series_id = ? LIMIT 1" . $lock);
    $insert = $pdo->prepare("INSERT IGNORE INTO cms_dl_categories
        (id, name, slug, description, meta_title, meta_description, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?)");
    foreach (jsonTransferRows($data, 'dl_categories') as $id => $row) {
        if (!jsonTransferRowValid($row, ['name' => 255, 'meta_title' => 160]) || trim((string)($row['name'] ?? '')) === '') {
            continue;
        }
        $categoryUsed->execute([$id]);
        if ($categoryUsed->fetchColumn() !== false) {
            continue;
        }
        $name = trim((string)$row['name']);
        $slug = uniqueDownloadCategorySlug($pdo, trim((string)($row['slug'] ?? '')) ?: $name);
        $insert->execute([$id, $name, $slug, $row['description'] ?? '', $row['meta_title'] ?? '',
            $row['meta_description'] ?? '', $row['created_at'] ?? $now, $row['updated_at'] ?? $row['created_at'] ?? $now]);
        if ($insert->rowCount() === 1) {
            $categories[$id] = true;
            ++$added;
        }
    }

    $insert = $pdo->prepare("INSERT IGNORE INTO cms_download_series
        (id, title, slug, description, is_active, sort_order, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?)");
    foreach (jsonTransferRows($data, 'download_series') as $id => $row) {
        if (!jsonTransferRowValid($row, ['title' => 255]) || trim((string)($row['title'] ?? '')) === '') {
            continue;
        }
        $seriesUsed->execute([$id]);
        if ($seriesUsed->fetchColumn() !== false) {
            continue;
        }
        $title = trim((string)$row['title']);
        $slug = uniqueDownloadSeriesSlug($pdo, trim((string)($row['slug'] ?? '')) ?: $title);
        $insert->execute([$id, $title, $slug, $row['description'] ?? '', $row['is_active'] ?? 1,
            $row['sort_order'] ?? 0, $row['created_at'] ?? $now, $row['updated_at'] ?? $row['created_at'] ?? $now]);
        if ($insert->rowCount() === 1) {
            $series[$id] = $slug;
            ++$added;
        }
    }

    $owners = [
        'filename' => $pdo->prepare("SELECT id FROM cms_downloads WHERE filename = ? LIMIT 1" . $lock),
        'image_file' => $pdo->prepare("SELECT id FROM cms_downloads WHERE image_file = ? LIMIT 1" . $lock),
    ];
    $insert = $pdo->prepare("INSERT IGNORE INTO cms_downloads
         (id, title, slug, download_type, dl_category_id, excerpt, description,
          image_file, version_label, platform_label, license_label, project_url,
          release_date, requirements, checksum_sha256, series_key, download_series_id, is_current_version, external_url,
          filename, original_name, file_size, download_count, external_click_count, is_featured, sort_order, is_published, status, deleted_at,
          created_at, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    foreach (jsonTransferRows($data, 'downloads', true) as $id => $row) {
        if (!jsonTransferRowValid($row, [
            'title' => 255, 'version_label' => 100, 'platform_label' => 100, 'license_label' => 100,
            'series_key' => 150, 'original_name' => 255, 'external_url' => 255, 'project_url' => 255,
        ]) || trim((string)($row['title'] ?? '')) === ''
            || (!empty($row['release_date']) && !jsonTransferDateValid((string)$row['release_date']))
            || !in_array($row['is_current_version'] ?? 0, [0, 1, '0', '1'], true)
            || !in_array($row['is_featured'] ?? 0, [0, 1, '0', '1'], true)) {
            continue;
        }
        $categoryId = jsonTransferId($row['dl_category_id'] ?? null);
        $seriesId = jsonTransferId($row['download_series_id'] ?? null);
        if ((!in_array($row['dl_category_id'] ?? null, [null, '', 0, '0'], true) && !isset($categories[$categoryId]))
            || (!in_array($row['download_series_id'] ?? null, [null, '', 0, '0'], true) && !isset($series[$seriesId]))) {
            continue;
        }

        $external = normalizeDownloadExternalUrl((string)($row['external_url'] ?? ''));
        $project = normalizeDownloadExternalUrl((string)($row['project_url'] ?? ''));
        if (mb_strlen($external) > 255 || mb_strlen($project) > 255) {
            continue;
        }
        foreach (['filename' => false, 'image_file' => true] as $column => $image) {
            $reference = (string)($row[$column] ?? '');
            $filename = downloadStoredFilename($reference, $image);
            if ($filename !== '') {
                $owners[$column]->execute([$filename]);
                if ($owners[$column]->fetchColumn() !== false) {
                    $filename = '';
                }
            }
            if ($reference !== '' && $filename === '') {
                ++$invalidDownloadReferences;
                if (!$image) {
                    $row['checksum_sha256'] = '';
                }
            }
            $row[$column] = $filename;
        }
        $title = trim((string)$row['title']);
        $slug = uniqueDownloadSlug($pdo, trim((string)($row['slug'] ?? '')) ?: $title);
        $status = $row['status'] ?? 'draft';
        $needsReview = ($status === 'published' && !array_key_exists('deleted_at', $row))
            || ($row['filename'] === '' && $external === '');
        $visible = !$needsReview && $status === 'published' && (int)($row['is_published'] ?? 1) === 1;
        $markCurrent = $visible && !isset($row['deleted_at']) && $seriesId > 0
            && !empty($row['is_current_version']) && !isset($current[$seriesId]);
        $insert->execute([
            $id, $title, $slug, normalizeDownloadType((string)($row['download_type'] ?? 'document')),
            $categoryId ?: null, $row['excerpt'] ?? '', $row['description'] ?? '', $row['image_file'],
            $row['version_label'] ?? '', $row['platform_label'] ?? '', $row['license_label'] ?? '',
            $project, ($row['release_date'] ?? '') ?: null, $row['requirements'] ?? '',
            normalizeDownloadChecksum((string)($row['checksum_sha256'] ?? '')),
            $series[$seriesId] ?? '', $seriesId ?: null, (int)$markCurrent, $external,
            $row['filename'], $row['filename'] === '' ? '' : ($row['original_name'] ?? ''),
            $row['filename'] === '' ? 0 : max(0, min(2147483647, (int)($row['file_size'] ?? 0))),
            max(0, min(2147483647, (int)($row['download_count'] ?? 0))),
            max(0, min(2147483647, (int)($row['external_click_count'] ?? 0))),
            $row['is_featured'] ?? 0, $row['sort_order'] ?? 0, $needsReview ? 0 : ($row['is_published'] ?? 1),
            $needsReview ? 'draft' : $status, $row['deleted_at'] ?? null,
            $row['created_at'] ?? $now, $row['updated_at'] ?? $row['created_at'] ?? $now,
        ]);
        if ($insert->rowCount() !== 1) {
            continue;
        }
        ++$added;
        $review += (int)$needsReview;
        if ($markCurrent) {
            $current[$seriesId] = true;
        }
        // Only pre-series exports use the free-text key. Never attach by a local slug.
        if (!isset($data['download_series']) && !array_key_exists('download_series_id', $row)) {
            $key = normalizeDownloadSeriesKey((string)($row['series_key'] ?? ''));
            if ($key !== '') {
                $legacy[$key][] = $id;
            }
        }
    }
    foreach ($legacy as $key => $ids) {
        $slug = uniqueDownloadSeriesSlug($pdo, (string)$key);
        $pdo->prepare("INSERT INTO cms_download_series (title, slug, is_active) VALUES (?, ?, 0)")
            ->execute([ucwords(str_replace('-', ' ', (string)$key)), $slug]);
        $seriesId = (int)$pdo->lastInsertId();
        $attach = $pdo->prepare("UPDATE cms_downloads SET series_key = ?, download_series_id = ? WHERE id = ?");
        foreach ($ids as $id) {
            $attach->execute([$slug, $seriesId, $id]);
        }
    }

    return ['Ke stažení: přidáno ' . $added . ', přeskočeno ' . ($total - $added)
        . '. Vynechané odkazy na soubory: ' . $invalidDownloadReferences . '.'
        . ($review ? ' Zkontrolujte koncepty ze staršího exportu nebo bez zdroje: ' . $review . '.' : '')
        . ($legacy ? ' Ze starých skupin verzí vznikly skryté série: ' . count($legacy) . '.' : '')];
}
