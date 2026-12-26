<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
$isHeadRequest = requireReadOnlyHttpMethod();

if (!isModuleEnabled('podcast')) {
    sendFileDownloadNotFound();
}

$episodeId = inputInt('get', 'id');
if ($episodeId === null) {
    sendFileDownloadNotFound();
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
    sendFileDownloadNotFound();
}

$filename = podcastStoredAudioFilename((string)($episode['audio_file'] ?? ''));
if ($filename === '') {
    sendFileDownloadNotFound();
}

$isPublic = podcastEpisodeIsPublic($episode);

if (!$isPublic && !currentUserHasCapability('content_manage_shared')) {
    sendFileDownloadNotFound();
}

$filePath = podcastAudioFilePath($filename);
if (!is_file($filePath) || !is_readable($filePath)) {
    sendFileDownloadNotFound();
}

$fileSize = filesize($filePath);
if ($fileSize === false) {
    storedFileLogFailure('filesize', $filePath);
    sendFileDownloadNotFound();
}

$mimeType = podcastAudioMimeType($filename);
$rangeHeader = trim((string)($_SERVER['HTTP_RANGE'] ?? ''));
$lastModified = filemtime($filePath);
$lastModifiedTimestamp = is_int($lastModified) ? $lastModified : null;
$etag = $isPublic && $lastModifiedTimestamp !== null
    ? storedFileEtag($filePath, $fileSize, $lastModifiedTimestamp)
    : '';

if ($rangeHeader === '' && $isPublic && $etag !== '' && $lastModifiedTimestamp !== null && storedFileRequestValidatorsMatch($etag, $lastModifiedTimestamp)) {
    http_response_code(304);
    header('Accept-Ranges: bytes');
    header('Cache-Control: public, max-age=3600');
    header('ETag: ' . $etag);
    header('Last-Modified: ' . storedFileHttpDate($lastModifiedTimestamp));
    sendNoSniffHeader();
    exit;
}

$start = 0;
$end = $fileSize - 1;
$statusCode = 200;

header('Accept-Ranges: bytes');
header('Content-Type: ' . $mimeType);
header('Content-Disposition: ' . storedFileContentDisposition('inline', basename($filePath)));
header('Cache-Control: ' . ($isPublic ? 'public, max-age=3600' : 'private, max-age=0, no-store'));
if ($etag !== '') {
    header('ETag: ' . $etag);
}
sendNoSniffHeader();

if ($rangeHeader !== '' && preg_match('/bytes=(\d*)-(\d*)/i', $rangeHeader, $matches) === 1) {
    $rangeStart = $matches[1] !== '' ? (int)$matches[1] : null;
    $rangeEnd = $matches[2] !== '' ? (int)$matches[2] : null;

    if ($rangeStart === null && $rangeEnd !== null) {
        $start = max(0, $fileSize - $rangeEnd);
    } elseif ($rangeStart !== null) {
        $start = $rangeStart;
        if ($rangeEnd !== null) {
            $end = min($rangeEnd, $fileSize - 1);
        }
    }

    if ($start > $end || $start >= $fileSize) {
        header('Content-Range: bytes */' . $fileSize, true, 416);
        exit;
    }

    $statusCode = 206;
    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $fileSize);
}

$contentLength = ($end - $start) + 1;
header('Content-Length: ' . $contentLength, true, $statusCode);

if ($lastModifiedTimestamp !== null) {
    header('Last-Modified: ' . storedFileHttpDate($lastModifiedTimestamp));
}

if ($isHeadRequest) {
    exit;
}

$handle = fopen($filePath, 'rb');
if ($handle === false) {
    storedFileLogFailure('fopen', $filePath);
    exit;
}

if ($start > 0) {
    fseek($handle, $start);
}

$remaining = $contentLength;
while (!feof($handle) && $remaining > 0) {
    $chunkSize = (int)min(8192, $remaining);
    $chunk = fread($handle, $chunkSize);
    if ($chunk === false || $chunk === '') {
        break;
    }
    $remaining -= strlen($chunk);
    echo $chunk;
}

fclose($handle);
exit;
