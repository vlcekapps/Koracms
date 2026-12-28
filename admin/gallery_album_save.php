<?php

require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu galerie nemáte potřebné oprávnění.');
requireModuleEnabled('gallery');
requireHttpMethods(['POST']);
verifyCsrf();

$pdo = db_connect();
$id = inputInt('post', 'id');
if ($id === null && ($_POST['id'] ?? null) !== '0') {
    $_SESSION['admin_content_error'] = 'Album nelze určit. Otevřete aktuální přehled.';
    header('Location: ' . BASE_URL . '/admin/gallery_albums.php');
    exit;
}
$retry = static function (string $error) use ($pdo, $id): void {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    adminEditorFormFlashStore('gallery_album', $id, $_POST);
    $form = BASE_URL . '/admin/gallery_album_form.php';
    $query = $id === null ? ['err' => $error] : ['id' => (string)$id, 'err' => $error];
    header('Location: ' . internalRedirectTarget(appendUrlQuery($form, $query), $form));
    exit;
};

$read = static function (string $key, int $limit, string $error) use ($retry): string {
    $raw = $_POST[$key] ?? '';
    if (!is_string($raw) || !mb_check_encoding($raw, 'UTF-8') || str_contains($raw, "\0")
        || ($limit ? mb_strlen($raw) > $limit : strlen($raw) > 65535)) {
        $retry($error);
    }
    return trim($raw);
};

$name = $read('name', 255, 'name_length');
if ($name === '') {
    $retry('required');
}
$slugInput = $read('slug', 255, 'slug_format');
$normalizedSlug = galleryAlbumSlug($slugInput);
if ($slugInput !== '' && ($normalizedSlug === '' || strlen($normalizedSlug) > 255)) {
    $retry('slug_format');
}
$description = $read('description', 0, 'description');
$defaultCredit = $read('default_credit', 255, 'credit');
$defaultLicenseLabel = $read('default_license_label', 100, 'license_label');
$defaultLicenseUrlInput = $read('default_license_url', 255, 'license_url');
$defaultLicenseUrl = normalizeGalleryLicenseUrl($defaultLicenseUrlInput);
if ($defaultLicenseUrlInput !== '' && $defaultLicenseUrl === '') {
    $retry('license_url');
}
$parentId = inputInt('post', 'parent_id');
$coverId = inputInt('post', 'cover_photo_id');
if ($parentId === null && ($_POST['parent_id'] ?? null) !== '') {
    $retry('parent');
}
if (($coverId === null && ($_POST['cover_photo_id'] ?? '') !== '') || ($id === null && $coverId !== null)) {
    $retry('cover');
}
if (isset($_POST['is_published']) && $_POST['is_published'] !== '1') {
    $retry('visibility');
}
$canApprove = currentUserHasCapability('content_approve_shared');
$review = is_string($_POST['album_review'] ?? null) ? $_POST['album_review'] : '';

try {
    $pdo->beginTransaction();
    $existing = $id !== null ? galleryLockAlbum($pdo, $id) : null;
    if ($id !== null && (!$existing || !hash_equals(galleryAlbumReview($existing), $review))) {
        $retry('changed');
    }
    if ($id === null && $review !== '') {
        $retry('changed');
    }

    // Lock the destination branch while checking that it reaches a root outside this album.
    $seen = $id !== null ? [$id => true] : [];
    $albumNames = [];
    $ancestor = $parentId;
    while ($ancestor !== null) {
        if (isset($seen[$ancestor])) {
            $retry('parent');
        }
        $parent = galleryLockAlbum($pdo, $ancestor);
        if (!$parent) {
            $retry('parent');
        }
        $seen[$ancestor] = true;
        $albumNames[$ancestor] = (string)$parent['name'];
        $ancestor = $parent['parent_id'] === null ? null : (int)$parent['parent_id'];
    }

    $resolvedSlug = uniqueGalleryAlbumSlug($pdo, $normalizedSlug !== '' ? $normalizedSlug : $name, $id);
    if ($normalizedSlug !== '' && $normalizedSlug !== $resolvedSlug) {
        $retry('slug');
    }
    $isPublished = $canApprove ? (int)isset($_POST['is_published']) : (int)($existing['is_published'] ?? 0);
    $status = $existing['status'] ?? ($canApprove ? 'published' : 'pending');
    $values = [
        'name' => $name, 'slug' => $resolvedSlug, 'description' => $description,
        'default_credit' => $defaultCredit, 'default_license_label' => $defaultLicenseLabel,
        'default_license_url' => $defaultLicenseUrl, 'parent_id' => $parentId, 'cover_photo_id' => $coverId,
        'is_published' => $isPublished, 'status' => $status,
    ];
    if ($existing) {
        $oldParentId = (int)($existing['parent_id'] ?? 0);
        if ($oldParentId && !isset($albumNames[$oldParentId])) {
            $oldParent = $pdo->prepare('SELECT name FROM cms_gallery_albums WHERE id = ?');
            $oldParent->execute([$oldParentId]);
            $albumNames[$oldParentId] = (string)$oldParent->fetchColumn();
        }
        $photoLabels = [];
        $photos = $pdo->prepare('SELECT id, title, caption, alt_text FROM cms_gallery_photos
            WHERE album_id = ? AND id IN (?, ?) AND deleted_at IS NULL ORDER BY id FOR UPDATE');
        $photos->execute([$id, $existing['cover_photo_id'], $coverId]);
        foreach ($photos as $photo) {
            $photoLabels[(int)$photo['id']] = galleryPhotoLabel($photo);
        }
        if ($coverId !== null && !isset($photoLabels[$coverId])) {
            $retry('cover');
        }
        $pdo->prepare(
            'UPDATE cms_gallery_albums
             SET name = ?, slug = ?, description = ?, default_credit = ?, default_license_label = ?, default_license_url = ?,
                 parent_id = ?, cover_photo_id = ?, is_published = ?, status = ?, updated_at = NOW()
             WHERE id = ? AND deleted_at IS NULL'
        )->execute([...array_values($values), $id]);
        $oldRevision = galleryAlbumRevisionSnapshot($existing, $albumNames, $photoLabels);
        $newRevision = galleryAlbumRevisionSnapshot($values, $albumNames, $photoLabels);
        saveRevision($pdo, 'gallery_album', $id, $oldRevision, $newRevision, true);
        upsertPathRedirect($pdo, galleryAlbumPublicPath($existing), galleryAlbumPublicPath($values), 301, true);
    } else {
        $pdo->prepare(
            'INSERT INTO cms_gallery_albums
             (name, slug, description, default_credit, default_license_label, default_license_url, parent_id, cover_photo_id, is_published, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute(array_values($values));
        $id = (int)$pdo->lastInsertId();
    }
    $pdo->commit();
} catch (Throwable $e) {
    koraLog('warning', 'gallery album save failed', ['exception_class' => get_class($e), 'album_id' => $id]);
    $retry($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062 ? 'slug' : 'save');
}

logAction($existing ? 'gallery_album_edit' : 'gallery_album_add', 'id=' . $id . ' status=' . $status);
if (!$existing && $status === 'pending') {
    notifyPendingContent('Fotoalbum', $name, '/admin/gallery_albums.php');
}
$_SESSION['admin_content_status'] = $status === 'pending' ? 'Album čeká na schválení.' : 'Album bylo uloženo.';
header('Location: ' . BASE_URL . '/admin/gallery_albums.php');
exit;
