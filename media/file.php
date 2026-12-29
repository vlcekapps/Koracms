<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
$isHeadRequest = requireReadOnlyHttpMethod();

$mediaId = inputInt('get', 'id');
if ($mediaId === null) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$media = mediaGetById($mediaId);
if ($media === null) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$isPublic = mediaIsPublic($media);
if (!$isPublic && !mediaStaffCanAccessPrivate()) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$filePath = mediaAvailableOriginalPath($media);
if ($filePath === '') {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

sendStoredFileDownload($filePath, mediaDownloadName($media));
