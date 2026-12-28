<?php

declare(strict_types=1);

require_once __DIR__ . '/json_transfer.php';

/**
 * Old gallery exports omitted both visibility flags, including for trashed content.
 * Such records must remain hidden until explicitly reviewed on the destination.
 * @param array<string,mixed> $row
 * @return array{string,int}
 */
function galleryTransferVisibility(array $row): array
{
    return ($row['status'] ?? '') === 'published'
        ? ['published', (int)($row['is_published'] ?? 0)]
        : ['pending', 0];
}

/**
 * Gallery URLs and shortcodes can contain both IDs and slugs. Keep their meaning
 * or skip the branch; never adopt local parents or photos by a coincidental ID.
 * @param array<string,mixed> $data
 * @return list<string>
 */
function importGalleryCatalog(PDO $pdo, array $data): array
{
    $total = 0;
    foreach (['gallery_albums', 'gallery_photos'] as $key) {
        if (array_key_exists($key, $data) && !is_array($data[$key])) {
            throw new InvalidArgumentException('Neplatný formát galerie.');
        }
        $total += count($data[$key] ?? []);
    }
    if ($total === 0) {
        return [];
    }
    if (!$pdo->inTransaction()) {
        throw new LogicException('Přenos galerie vyžaduje transakci.');
    }

    $albums = jsonTransferRows($data, 'gallery_albums');
    $parents = [];
    foreach ($albums as $id => $row) {
        $rawParent = $row['parent_id'] ?? null;
        $parents[$id] = in_array($rawParent, [null, 0, '0', ''], true) ? null : jsonTransferId($rawParent);
    }

    $albumExists = $pdo->prepare('SELECT id FROM cms_gallery_albums WHERE id = ? OR slug = ? LIMIT 1');
    $insertAlbum = $pdo->prepare(
        'INSERT INTO cms_gallery_albums (id, parent_id, name, slug, description, default_credit, default_license_label,
         default_license_url, status, is_published, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    $createdAlbums = [];
    $covers = [];
    $needsReview = 0;
    foreach (galleryReachableAlbumIds($parents) as $id) {
        $parent = $parents[$id];
        $row = $albums[$id];
        if (($parent !== null && !isset($createdAlbums[$parent]))
            || !jsonTransferRowValid($row, ['name' => 255, 'slug' => 255, 'default_credit' => 255,
                'default_license_label' => 100, 'default_license_url' => 255])
            || !is_string($row['name'] ?? null) || trim($row['name']) === '') {
            continue;
        }
        $name = trim($row['name']);
        $slug = galleryAlbumSlug((string)($row['slug'] ?? ''));
        if ($slug === '') {
            $slug = uniqueGalleryAlbumSlug($pdo, $name);
        }
        $albumExists->execute([$id, $slug]);
        if (strlen($slug) > 255 || $albumExists->fetchColumn() !== false
            || publicPathReserved($pdo, galleryAlbumPublicPath(['slug' => $slug]))) {
            continue;
        }
        [$status, $published] = galleryTransferVisibility($row);
        $created = $row['created_at'] ?? date('Y-m-d H:i:s');
        $insertAlbum->execute([
            $id, $parent, $name, $slug, $row['description'] ?? '', $row['default_credit'] ?? '',
            $row['default_license_label'] ?? '', normalizeGalleryLicenseUrl((string)($row['default_license_url'] ?? '')),
            $status, $published, $created, $row['updated_at'] ?? $created,
        ]);
        $createdAlbums[$id] = true;
        if (!isset($row['status'], $row['is_published'])) {
            ++$needsReview;
        }
        if (!empty($row['cover_photo_id'])) {
            $covers[$id] = jsonTransferId($row['cover_photo_id']);
        }
    }

    $photoExists = $pdo->prepare('SELECT id FROM cms_gallery_photos WHERE id = ? OR slug = ? LIMIT 1');
    $insertPhoto = $pdo->prepare(
        'INSERT INTO cms_gallery_photos (id, album_id, filename, title, slug, alt_text, caption, description, credit,
         license_label, license_url, taken_at, location_label, sort_order, status, is_published, created_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    $files = [];
    $photos = jsonTransferRows($data, 'gallery_photos');
    if ($createdAlbums !== [] && $photos !== []) {
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        foreach ($pdo->query('SELECT filename FROM cms_gallery_photos' . $lock) as $existing) {
            $files[mb_strtolower((string)$existing['filename'], 'UTF-8')] = true;
        }
    }
    $createdPhotos = [];
    $invalidNames = 0;
    foreach ($photos as $id => $row) {
        $filename = is_string($row['filename'] ?? null) ? galleryStoredFilename($row['filename']) : '';
        if ($filename === '') {
            ++$invalidNames;
            continue;
        }
        $album = jsonTransferId($row['album_id'] ?? null);
        $fileKey = mb_strtolower($filename, 'UTF-8');
        if (!isset($createdAlbums[$album]) || isset($files[$fileKey])
            || !jsonTransferRowValid($row, ['title' => 255, 'slug' => 255, 'alt_text' => 255, 'credit' => 255,
                'license_label' => 100, 'license_url' => 255, 'location_label' => 255])) {
            continue;
        }
        $taken = $row['taken_at'] ?? '';
        if ($taken !== '' && (!is_string($taken) || !jsonTransferDateValid($taken))) {
            continue;
        }
        $title = (string)($row['title'] ?? '');
        $slug = galleryPhotoSlug((string)($row['slug'] ?? ''));
        if ($slug === '') {
            $slug = uniqueGalleryPhotoSlug($pdo, $title !== '' ? $title : pathinfo($filename, PATHINFO_FILENAME));
        }
        $photoExists->execute([$id, $slug]);
        if (strlen($slug) > 255 || $photoExists->fetchColumn() !== false
            || publicPathReserved($pdo, galleryPhotoPublicPath(['slug' => $slug]))) {
            continue;
        }
        [$status, $published] = galleryTransferVisibility($row);
        $insertPhoto->execute([
            $id, $album, $filename, $title, $slug, $row['alt_text'] ?? '', $row['caption'] ?? '', $row['description'] ?? '',
            $row['credit'] ?? '', $row['license_label'] ?? '', normalizeGalleryLicenseUrl((string)($row['license_url'] ?? '')),
            $taken === '' ? null : $taken, $row['location_label'] ?? '', (int)($row['sort_order'] ?? 0),
            $status, $published, $row['created_at'] ?? date('Y-m-d H:i:s'),
        ]);
        $files[$fileKey] = true;
        $createdPhotos[$id] = $album;
        if (!isset($row['status'], $row['is_published'])) {
            ++$needsReview;
        }
    }
    $setCover = $pdo->prepare('UPDATE cms_gallery_albums SET cover_photo_id = ?, updated_at = updated_at WHERE id = ?');
    $missingCovers = 0;
    foreach ($covers as $album => $photo) {
        if (($createdPhotos[$photo] ?? null) === $album) {
            $setCover->execute([$photo, $album]);
        } else {
            ++$missingCovers;
        }
    }
    $messages = ['Galerie: přidáno alb: ' . count($createdAlbums) . ', fotografií: ' . count($createdPhotos)
        . ', přeskočeno záznamů: ' . ($total - count($createdAlbums) - count($createdPhotos)) . '.'];
    if ($invalidNames > 0) {
        $messages[] = 'Přeskočené fotografie s neplatným názvem souboru: ' . $invalidNames . '.';
    }
    if ($missingCovers > 0) {
        $messages[] = 'Alba s nedostupnou obálkou používají automatický náhled. Počet: ' . $missingCovers . '.';
    }
    if ($needsReview > 0) {
        $messages[] = 'Záznamy bez úplných údajů o zveřejnění zůstaly skryté ke kontrole: ' . $needsReview . '.';
    }
    return $messages;
}
