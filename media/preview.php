<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
requireReadOnlyHttpMethod();

$mediaId = inputInt('get', 'id');
if ($mediaId === null) {
    sendFileDownloadNotFound();
}

$media = mediaGetById($mediaId);
if ($media === null || !mediaCanPreviewPdf($media)) {
    sendFileDownloadNotFound();
}

$filePath = mediaOriginalPath($media);
if ($filePath === '' || !is_file($filePath)) {
    sendFileDownloadNotFound();
}

sendFramePolicyHeaders("default-src 'self'", true);
header('X-Robots-Tag: noindex, nofollow', true);

sendStoredFileInline($filePath, mediaDownloadName($media), 'application/pdf');
