<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
$isHeadRequest = requireReadOnlyHttpMethod();

$id = inputInt('get', 'id');
if ($id === null) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$allowPrivateAccess = currentUserHasCapability('content_manage_shared') || currentUserHasCapability('content_approve_shared');
if (!$allowPrivateAccess && !isModuleEnabled('board')) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$stmt = db_connect()->prepare(
    "SELECT id, title, slug, filename, original_name, file_size, posted_date, publish_at, unpublish_at, deleted_at,
            is_published, COALESCE(status, 'published') AS status, NOW() AS visibility_now
     FROM cms_board
     WHERE id = ?"
);
$stmt->execute([$id]);
$document = $stmt->fetch();

if (!$document) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

if (
    !$allowPrivateAccess
    && !boardIsPubliclyReachable($document, (string)$document['visibility_now'])
) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$storedName = boardStoredFilename((string)$document['filename']);
$storedPath = boardStoredFilePath($storedName);
if (boardUsableAttachmentSize($storedPath, (int)$document['file_size']) === 0) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$downloadName = boardAttachmentDownloadName($document);
sendStoredFileDownload($storedPath, $downloadName);
