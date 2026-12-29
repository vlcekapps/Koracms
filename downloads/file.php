<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
$isHeadRequest = requireReadOnlyHttpMethod();

$id = inputInt('get', 'id');
if ($id === null) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$allowPrivateAccess = currentUserHasCapability('content_manage_shared') || currentUserHasCapability('content_approve_shared');
if (!$allowPrivateAccess && !isModuleEnabled('downloads')) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$stmt = db_connect()->prepare(
    "SELECT id, title, filename, original_name, file_size, is_published, deleted_at, COALESCE(status, 'published') AS status
     FROM cms_downloads
     WHERE id = ?"
);
$stmt->execute([$id]);
$file = $stmt->fetch();

if (!$file) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

if (
    !$allowPrivateAccess
    && (
        $file['deleted_at'] !== null
        || $file['status'] !== 'published'
        || !(int)$file['is_published']
    )
) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$storedName = downloadStoredFilename((string)$file['filename']);
if ($storedName === '') {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$storedPath = downloadStoredFilePath($storedName);
if (!is_file($storedPath) || !is_readable($storedPath) || downloadUsableFileSize($storedPath, (int)$file['file_size']) === 0) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$downloadName = safeDownloadName((string)$file['original_name'], (string)$file['title']);
if ($downloadName === trim((string)$file['title'])) {
    $extension = pathinfo($storedName, PATHINFO_EXTENSION);
    if ($extension !== '' && !str_ends_with(strtolower($downloadName), '.' . strtolower($extension))) {
        $downloadName .= '.' . $extension;
    }
}

if (!$allowPrivateAccess && !$isHeadRequest) {
    try {
        db_connect()->prepare(
            "UPDATE cms_downloads
             SET download_count = download_count + 1
             WHERE id = ?"
        )->execute([$id]);
    } catch (\PDOException $e) {
        koraLog('warning', 'download count update failed', ['download_id' => $id, 'exception' => $e]);
    }
}

sendStoredFileDownload($storedPath, $downloadName);
