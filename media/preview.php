<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
$isHeadRequest = requireReadOnlyHttpMethod();

$mediaId = inputInt('get', 'id');
if ($mediaId === null) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$media = mediaGetById($mediaId);
if ($media === null || !mediaCanPreviewPdf($media)) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$filePath = mediaAvailableOriginalPath($media);
if ($filePath === '') {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

sendFramePolicyHeaders("default-src 'self'", true);
header('X-Robots-Tag: noindex, nofollow', true);

sendStoredFileInline($filePath, mediaDownloadName($media), 'application/pdf');
