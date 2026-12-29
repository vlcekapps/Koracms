<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
$isHeadRequest = requireReadOnlyHttpMethod();

$mediaId = inputInt('get', 'id');
if ($mediaId === null) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$media = mediaGetById($mediaId);
if ($media === null || !mediaCanPreviewImage($media)) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$isPublic = mediaIsPublic($media);
if (!$isPublic && !mediaStaffCanAccessPrivate()) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$thumbPath = mediaAvailableThumbPath($media);
if ($thumbPath === '' && mediaRebuildDerivedFiles($media)) {
    $thumbPath = mediaAvailableThumbPath($media);
}

if ($thumbPath === '') {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

sendInlineStoredFileResponse($thumbPath, basename($thumbPath), $isPublic, $isHeadRequest);
