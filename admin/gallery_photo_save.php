<?php

require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu galerie nemáte potřebné oprávnění.');
requireModuleEnabled('gallery');
requireHttpMethods(['POST']);
verifyCsrf();

$pdo = db_connect();
$filters = galleryAdminPhotoFilters($_POST);
$mode = is_string($_POST['mode'] ?? null) ? $_POST['mode'] : '';
$albumId = inputInt('post', 'album_id');

$redirectToAlbumPhotos = static function (?int $targetAlbumId) use ($filters): void {
    $location = BASE_URL . '/admin/gallery_albums.php';
    if ($targetAlbumId !== null) {
        $location = galleryAdminPhotosUrl($targetAlbumId, $filters);
    }
    header('Location: ' . $location);
    exit;
};

if ($albumId === null) {
    $redirectToAlbumPhotos(null);
}

$albumStmt = $pdo->prepare("SELECT * FROM cms_gallery_albums WHERE id = ? AND deleted_at IS NULL");
$albumStmt->execute([$albumId]);
$album = $albumStmt->fetch() ?: null;
if ($album === null) {
    $redirectToAlbumPhotos(null);
}

$redirectToPhotoForm = static function (int $photoId, int $targetAlbumId, string $error) use ($filters): void {
    if ($error !== 'changed') {
        adminEditorFormFlashStore('gallery_photo', $photoId, $_POST, $targetAlbumId);
    }
    $form = BASE_URL . '/admin/gallery_photo_form.php';
    header('Location: ' . internalRedirectTarget(appendUrlQuery($form, [
        'id' => (string)$photoId,
        'album_id' => (string)$targetAlbumId,
        'err' => $error,
    ] + $filters), $form));
    exit;
};

if ($mode === 'edit') {
    $id = inputInt('post', 'id');
    $read = static fn (string $field): string => is_string($_POST[$field] ?? null) ? trim($_POST[$field]) : '';
    $title = $read('title');
    $slugInput = $read('slug');
    $altText = $read('alt_text');
    $caption = $read('caption');
    $description = $read('description');
    $credit = $read('credit');
    $licenseLabel = $read('license_label');
    $licenseUrlInput = $read('license_url');
    $licenseUrl = normalizeGalleryLicenseUrl($licenseUrlInput);
    $takenAt = $read('taken_at');
    $locationLabel = $read('location_label');
    $review = $read('photo_review');
    $sortOrder = filter_var($_POST['sort_order'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
    $canApproveContent = currentUserHasCapability('content_approve_shared');
    $isPublished = isset($_POST['is_published']) ? 1 : 0;

    if ($id === null) {
        $redirectToAlbumPhotos($albumId);
    }

    $photoStmt = $pdo->prepare("SELECT * FROM cms_gallery_photos WHERE id = ? AND album_id = ? AND deleted_at IS NULL");
    $photoStmt->execute([$id, $albumId]);
    $existingPhoto = $photoStmt->fetch();
    if (!$existingPhoto) {
        $redirectToAlbumPhotos($albumId);
    }

    if (!hash_equals(galleryPhotoReview($existingPhoto), $review)) {
        $redirectToPhotoForm($id, $albumId, 'changed');
    }
    if ($sortOrder === false) {
        $redirectToPhotoForm($id, $albumId, 'sort_order');
    }
    if ($licenseUrlInput !== '' && $licenseUrl === '') {
        $redirectToPhotoForm($id, $albumId, 'license_url');
    }
    if ($takenAt !== '') {
        $takenAtDate = DateTimeImmutable::createFromFormat('!Y-m-d', $takenAt);
        if (!$takenAtDate instanceof DateTimeImmutable || $takenAtDate->format('Y-m-d') !== $takenAt) {
            $redirectToPhotoForm($id, $albumId, 'taken_at');
        }
    }

    $slugCandidate = $slugInput !== ''
        ? $slugInput
        : ($title !== '' ? $title : pathinfo((string)$existingPhoto['filename'], PATHINFO_FILENAME));
    $normalizedSlug = galleryPhotoSlug($slugInput);
    $resolvedSlug = uniqueGalleryPhotoSlug($pdo, $slugCandidate, $id);
    if ($normalizedSlug !== '' && $normalizedSlug !== $resolvedSlug) {
        $redirectToPhotoForm($id, $albumId, 'slug');
    }

    try {
        $pdo->beginTransaction();
        $album = galleryLockAlbum($pdo, $albumId);
        $locked = $pdo->prepare('SELECT * FROM cms_gallery_photos WHERE id = ? AND album_id = ? AND deleted_at IS NULL FOR UPDATE');
        $locked->execute([$id, $albumId]);
        $existingPhoto = $locked->fetch(PDO::FETCH_ASSOC);
        if (!$album || !$existingPhoto || !hash_equals(galleryPhotoReview($existingPhoto), $review)) {
            $pdo->rollBack();
            $redirectToPhotoForm($id, $albumId, 'changed');
        }
        $albumName = (string)$album['name'];
        $oldPath = galleryPhotoPublicPath($existingPhoto);
        $oldRevision = galleryPhotoRevisionSnapshot($existingPhoto, $albumName);
        $values = [
            'title' => $title,
            'slug' => $resolvedSlug,
            'alt_text' => $altText,
            'caption' => $caption,
            'description' => $description,
            'credit' => $credit,
            'license_label' => $licenseLabel,
            'license_url' => $licenseUrl,
            'taken_at' => $takenAt !== '' ? $takenAt : null,
            'location_label' => $locationLabel,
            'sort_order' => $sortOrder,
            'is_published' => $canApproveContent ? $isPublished : (int)$existingPhoto['is_published'],
        ];
        $pdo->prepare(
            "UPDATE cms_gallery_photos
             SET title = ?, slug = ?, alt_text = ?, caption = ?, description = ?, credit = ?,
                 license_label = ?, license_url = ?, taken_at = ?, location_label = ?,
                 sort_order = ?, is_published = ?
             WHERE id = ? AND album_id = ? AND deleted_at IS NULL"
        )->execute(array_merge(array_values($values), [$id, $albumId]));
        $newRevision = galleryPhotoRevisionSnapshot($values + $existingPhoto, $albumName);
        saveRevision($pdo, 'gallery_photo', $id, $oldRevision, $newRevision, true);
        upsertPathRedirect($pdo, $oldPath, galleryPhotoPublicPath(['id' => $id, 'slug' => $resolvedSlug]), 301, true);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        koraLog('warning', 'gallery photo save failed', ['exception_class' => get_class($e), 'photo_id' => $id]);
        $redirectToPhotoForm($id, $albumId, 'save');
    }
    $_SESSION['admin_content_status'] = 'Změny fotografie byly uloženy.';
    logAction('gallery_photo_edit', 'id=' . $id);
    $redirectToAlbumPhotos($albumId);
}

if ($mode !== 'upload') {
    $redirectToAlbumPhotos(null);
}

$files = $_FILES['photos'] ?? [];
$names = is_array($files['name'] ?? null) ? $files['name'] : [];
$uploadedCount = 0;
$uploadErrors = [];
$canApproveContent = currentUserHasCapability('content_approve_shared');
$uploadStatus = $canApproveContent ? 'published' : 'pending';
foreach ($names as $index => $name) {
    $label = is_string($name) ? mb_substr(basename($name), 0, 160) : '';
    $error = $files['error'][$index] ?? UPLOAD_ERR_NO_FILE;
    if ($label === '' || !is_int($error) || $error === UPLOAD_ERR_NO_FILE) {
        $uploadErrors[] = 'Vyberte soubor s fotografií.';
        continue;
    }
    if ($error !== UPLOAD_ERR_OK || !is_string($files['tmp_name'][$index] ?? null) || !is_int($files['size'][$index] ?? null)) {
        $uploadErrors[] = $label . ': ' . koraUploadErrorMessage($error);
        continue;
    }

    $filename = '';
    try {
        $photoUpload = uploadGalleryPhotoImage([
            'name' => $name,
            'tmp_name' => $files['tmp_name'][$index],
            'size' => $files['size'][$index],
            'error' => $error,
        ]);
        if (!$photoUpload['uploaded']) {
            $uploadErrors[] = $label . ': ' . ($photoUpload['error'] ?: 'Fotografii se nepodařilo uložit.');
            continue;
        }

        $filename = $photoUpload['filename'];
        $pdo->beginTransaction();
        $album = galleryLockAlbum($pdo, $albumId);
        if ($album === null) {
            throw new RuntimeException('Album unavailable.');
        }
        $sortOrderStmt = $pdo->prepare("SELECT COALESCE(MAX(sort_order), -1) FROM cms_gallery_photos WHERE album_id = ? AND deleted_at IS NULL");
        $sortOrderStmt->execute([$albumId]);
        $nextSortOrder = min(2147483647, (int)$sortOrderStmt->fetchColumn() + 1);
        $resolvedSlug = uniqueGalleryPhotoSlug($pdo, pathinfo($photoUpload['original_name'], PATHINFO_FILENAME));
        $pdo->prepare(
            "INSERT INTO cms_gallery_photos
             (album_id, filename, title, slug, credit, license_label, license_url, sort_order, is_published, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $albumId,
            $filename,
            '',
            $resolvedSlug,
            trim((string)($album['default_credit'] ?? '')),
            trim((string)($album['default_license_label'] ?? '')),
            normalizeGalleryLicenseUrl((string)($album['default_license_url'] ?? '')),
            $nextSortOrder,
            $canApproveContent ? 1 : 0,
            $uploadStatus,
        ]);
        $pdo->commit();
        $uploadedCount++;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($filename !== '') {
            deleteGalleryPhotoFile($filename);
            deleteGalleryPhotoFile(presentationWebpVariantPath($filename));
        }
        koraLog('warning', 'gallery photo upload failed', ['exception_class' => get_class($e), 'album_id' => $albumId]);
        $uploadErrors[] = $label . ': Fotografii se nepodařilo uložit. Zkontrolujte album a zkuste to znovu.';
    }
}

if ($uploadedCount > 0) {
    logAction('gallery_photo_upload', 'album_id=' . $albumId . ';count=' . $uploadedCount . ';status=' . $uploadStatus);
    $_SESSION['admin_content_status'] = 'Počet uložených fotografií: ' . $uploadedCount . '.'
        . ($uploadStatus === 'pending' ? ' Fotografie čekají na schválení.' : '');
    if ($uploadStatus === 'pending') {
        notifyPendingContent('Fotografie galerie', 'Nové fotografie v albu', '/admin/gallery_photos.php?album_id=' . $albumId);
    }
}
if (!$names || $uploadErrors) {
    $_SESSION['gallery_upload_errors'][$albumId] = $uploadErrors ?: ['Vyberte alespoň jednu fotografii.'];
    $form = BASE_URL . '/admin/gallery_photo_form.php';
    header('Location: ' . internalRedirectTarget(appendUrlQuery($form, ['album_id' => $albumId] + $filters), $form));
    exit;
}
$redirectToAlbumPhotos($albumId);
