<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
$isHeadRequest = requireReadOnlyHttpMethod();

if (!isModuleEnabled('podcast')) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$episodeId = inputInt('get', 'id');
if ($episodeId === null) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$pdo = db_connect();
$stmt = $pdo->prepare(
    "SELECT p.*, s.status AS show_status, s.is_published AS show_is_published, s.deleted_at AS show_deleted_at
     FROM cms_podcasts p
     INNER JOIN cms_podcast_shows s ON s.id = p.show_id
     WHERE p.id = ?
     LIMIT 1"
);
$stmt->execute([$episodeId]);
$episode = $stmt->fetch() ?: null;

if ($episode === null) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$filename = podcastStoredAudioFilename((string)($episode['audio_file'] ?? ''));
if ($filename === '') {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$isPublic = podcastEpisodeIsPublic($episode);

if (!$isPublic && !currentUserHasCapability('content_manage_shared')) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$filePath = podcastAvailableAssetPath('audio', $filename);
$fileSize = downloadUsableFileSize($filePath, (int)$episode['audio_file_size']);
if ($fileSize === 0) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$mimeType = podcastAudioMimeType($filename);
$rangeHeader = trim((string)($_SERVER['HTTP_RANGE'] ?? ''));
$lastModified = @filemtime($filePath);
$lastModifiedTimestamp = is_int($lastModified) ? $lastModified : null;
$etag = $isPublic && $lastModifiedTimestamp !== null
    ? storedFileEtag($filePath, $fileSize, $lastModifiedTimestamp)
    : '';

// A weak ETag cannot prove that two byte ranges belong to the same recording.
$ifRange = trim((string)($_SERVER['HTTP_IF_RANGE'] ?? ''));
if ($ifRange !== '' && (!$isPublic || $lastModifiedTimestamp === null || $ifRange !== storedFileHttpDate($lastModifiedTimestamp))) {
    $rangeHeader = '';
}
if ($rangeHeader === '' && $ifRange === '' && $isPublic && $etag !== '' && $lastModifiedTimestamp !== null
    && storedFileRequestValidatorsMatch($etag, $lastModifiedTimestamp)) {
    http_response_code(304);
    header('Accept-Ranges: bytes');
    header('Cache-Control: public, no-cache, must-revalidate');
    header('ETag: ' . $etag);
    header('Last-Modified: ' . storedFileHttpDate($lastModifiedTimestamp));
    sendNoSniffHeader();
    exit;
}

$range = storedFileParseSingleRange($rangeHeader, $fileSize);
if ($range === false) {
    http_response_code(416);
    header('Content-Range: bytes */' . $fileSize);
    header('Accept-Ranges: bytes');
    sendNoStoreNoIndexHeaders();
    sendNoSniffHeader();
    exit;
}

$start = $range['start'] ?? 0;
$end = $range['end'] ?? $fileSize - 1;
$contentLength = $end - $start + 1;
header('Accept-Ranges: bytes');
header('Content-Type: ' . $mimeType);
header('Content-Disposition: ' . storedFileContentDisposition('inline', basename($filePath)));
if ($isPublic) {
    header('Cache-Control: public, no-cache, must-revalidate');
    if ($etag !== '' && $lastModifiedTimestamp !== null) {
        header('ETag: ' . $etag);
        header('Last-Modified: ' . storedFileHttpDate($lastModifiedTimestamp));
    }
} else {
    sendNoStoreNoIndexHeaders();
}
sendNoSniffHeader();
if ($range !== null) {
    http_response_code(206);
    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $fileSize);
}
header('Content-Length: ' . $contentLength);
if (!$isHeadRequest) {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    streamStoredFileRange($filePath, $start, $contentLength);
}
exit;
