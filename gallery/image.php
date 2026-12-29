<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
$isHeadRequest = requireReadOnlyHttpMethod();

if (!isModuleEnabled('gallery')) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$photoId = inputInt('get', 'id');
$size = ($_GET['size'] ?? '') === 'thumb' ? 'thumb' : 'full';

if ($photoId === null) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$pdo = db_connect();
$stmt = $pdo->prepare(
    "SELECT p.id, p.filename, a.parent_id,
            (" . galleryPhotoPublicVisibilitySql('p') . " AND " . galleryAlbumOwnVisibilitySql('a') . ") AS locally_visible
     FROM cms_gallery_photos p
     INNER JOIN cms_gallery_albums a ON a.id = p.album_id
     WHERE p.id = ?
     LIMIT 1"
);
$stmt->execute([$photoId]);
$photo = $stmt->fetch() ?: null;

if ($photo === null) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$isPublic = (bool)$photo['locally_visible']
    && galleryHasPublicAncestors($pdo, $photo['parent_id'] === null ? null : (int)$photo['parent_id']);

if (!$isPublic && !currentUserHasCapability('content_manage_shared')) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$filePath = galleryUsableImagePath(galleryPhotoStoredPath((string)$photo['filename'], $size));
if ($filePath === '' && $size === 'thumb') {
    $filePath = galleryUsableImagePath(galleryPhotoStoredPath((string)$photo['filename']));
}

if ($filePath === '') {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

// Před použitím uložené kopie znovu ověřit i viditelnost nadřazených alb.
sendInlineStoredFileResponse($filePath, basename($filePath), $isPublic, $isHeadRequest, 0);
