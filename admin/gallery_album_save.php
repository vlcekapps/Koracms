<?php

require_once __DIR__ . '/../db.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu galerie nemáte potřebné oprávnění.');
requireModuleEnabled('gallery');
verifyCsrf();

$id = inputInt('post', 'id') ?: null;
$name = trim($_POST['name'] ?? '');
$slugInput = trim($_POST['slug'] ?? '');
$description = trim($_POST['description'] ?? '');
$defaultCredit = trim((string)($_POST['default_credit'] ?? ''));
$defaultLicenseLabel = trim((string)($_POST['default_license_label'] ?? ''));
$defaultLicenseUrlInput = trim((string)($_POST['default_license_url'] ?? ''));
$defaultLicenseUrl = normalizeGalleryLicenseUrl($defaultLicenseUrlInput);
$parentId = inputInt('post', 'parent_id');
$coverId = inputInt('post', 'cover_photo_id');

$redirectBack = static function (?int $albumId, string $error = '') {
    $path = '/admin/gallery_album_form.php';
    $query = [];
    if ($albumId !== null) {
        $query['id'] = (string)$albumId;
    }
    if ($error !== '') {
        $query['err'] = $error;
    }
    header('Location: ' . BASE_URL . appendUrlQuery($path, $query));
    exit;
};

if ($name === '') {
    $redirectBack($id, 'required');
}

if ($defaultLicenseUrlInput !== '' && $defaultLicenseUrl === '') {
    $redirectBack($id, 'license_url');
}

$pdo = db_connect();

$allAlbums = [];
if ($parentId !== null || $id !== null) {
    $allAlbums = $pdo->query("SELECT id, name, parent_id FROM cms_gallery_albums ORDER BY id")->fetchAll();
}

if ($parentId !== null) {
    if ($id !== null && $parentId === $id) {
        $redirectBack($id, 'parent');
    }

    $forbidden = $id !== null ? [$id] : [];
    if ($id !== null) {
        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($allAlbums as $candidateAlbum) {
                if (!in_array((int)$candidateAlbum['id'], $forbidden, true) && in_array((int)$candidateAlbum['parent_id'], $forbidden, true)) {
                    $forbidden[] = (int)$candidateAlbum['id'];
                    $changed = true;
                }
            }
        }
        if (in_array($parentId, $forbidden, true)) {
            $redirectBack($id, 'parent');
        }
    }

    $parentExistsStmt = $pdo->prepare("SELECT COUNT(*) FROM cms_gallery_albums WHERE id = ? AND deleted_at IS NULL");
    $parentExistsStmt->execute([$parentId]);
    if ((int)$parentExistsStmt->fetchColumn() === 0) {
        $redirectBack($id, 'parent');
    }
}

$normalizedSlug = galleryAlbumSlug($slugInput);
$resolvedSlug = uniqueGalleryAlbumSlug(
    $pdo,
    $normalizedSlug !== '' ? $normalizedSlug : $name,
    $id
);
if ($normalizedSlug !== '' && $normalizedSlug !== $resolvedSlug) {
    $redirectBack($id, 'slug');
}

if ($id !== null) {
    $albumStmt = $pdo->prepare("SELECT id FROM cms_gallery_albums WHERE id = ? AND deleted_at IS NULL");
    $albumStmt->execute([$id]);
    if (!$albumStmt->fetch()) {
        $redirectBack(null, 'required');
    }
}

$coverPhotoId = null;
if ($coverId !== null && $id !== null) {
    $coverStmt = $pdo->prepare("SELECT COUNT(*) FROM cms_gallery_photos WHERE id = ? AND album_id = ? AND deleted_at IS NULL");
    $coverStmt->execute([$coverId, $id]);
    if ((int)$coverStmt->fetchColumn() > 0) {
        $coverPhotoId = $coverId;
    }
}

$isPublished = isset($_POST['is_published']) ? 1 : 0;

if ($id !== null) {
    $existingAlbumStmt = $pdo->prepare("SELECT * FROM cms_gallery_albums WHERE id = ? AND deleted_at IS NULL");
    $existingAlbumStmt->execute([$id]);
    $existingAlbum = $existingAlbumStmt->fetch() ?: null;
    if ($existingAlbum === null) {
        $redirectBack(null, 'required');
    }

    $albumNames = [];
    foreach ($allAlbums as $existingAlbumRow) {
        $albumNames[(int)$existingAlbumRow['id']] = trim((string)($existingAlbumRow['name'] ?? ''));
    }

    $photoLabels = [];
    $photoLabelsStmt = $pdo->query("SELECT id, title, filename FROM cms_gallery_photos");
    foreach ($photoLabelsStmt->fetchAll() as $existingPhotoRow) {
        $photoLabels[(int)$existingPhotoRow['id']] = galleryPhotoLabel($existingPhotoRow);
    }

    $oldPath = galleryAlbumPublicPath($existingAlbum);
    $oldRevision = galleryAlbumRevisionSnapshot($existingAlbum, $albumNames, $photoLabels);

    $pdo->prepare(
        "UPDATE cms_gallery_albums
         SET name = ?, slug = ?, description = ?, default_credit = ?, default_license_label = ?, default_license_url = ?,
             parent_id = ?, cover_photo_id = ?, is_published = ?, updated_at = NOW()
         WHERE id = ?"
    )->execute([
        $name,
        $resolvedSlug,
        $description,
        $defaultCredit,
        $defaultLicenseLabel,
        $defaultLicenseUrl,
        $parentId,
        $coverPhotoId,
        $isPublished,
        $id,
    ]);
    $newRevision = galleryAlbumRevisionSnapshot([
        'name' => $name,
        'slug' => $resolvedSlug,
        'description' => $description,
        'default_credit' => $defaultCredit,
        'default_license_label' => $defaultLicenseLabel,
        'default_license_url' => $defaultLicenseUrl,
        'parent_id' => $parentId,
        'cover_photo_id' => $coverPhotoId,
        'is_published' => $isPublished,
        'status' => $existingAlbum['status'] ?? 'published',
    ], $albumNames, $photoLabels);
    saveRevision($pdo, 'gallery_album', $id, $oldRevision, $newRevision);
    upsertPathRedirect($pdo, $oldPath, galleryAlbumPublicPath(['id' => $id, 'slug' => $resolvedSlug]));
    logAction('gallery_album_edit', 'id=' . $id);
} else {
    $status = currentUserHasCapability('content_approve_shared') ? 'published' : 'pending';
    $visible = currentUserHasCapability('content_approve_shared') ? $isPublished : 0;
    $pdo->prepare(
        "INSERT INTO cms_gallery_albums
         (name, slug, description, default_credit, default_license_label, default_license_url, parent_id, cover_photo_id, status, is_published)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    )->execute([
        $name,
        $resolvedSlug,
        $description,
        $defaultCredit,
        $defaultLicenseLabel,
        $defaultLicenseUrl,
        $parentId,
        null,
        $status,
        $visible,
    ]);
    $id = (int)$pdo->lastInsertId();
    logAction('gallery_album_add', 'id=' . $id . ' status=' . $status);
    if ($status === 'pending') {
        notifyPendingContent('Fotoalbum', $name, '/admin/gallery_albums.php');
    }
}

header('Location: ' . BASE_URL . '/admin/gallery_albums.php');
exit;
