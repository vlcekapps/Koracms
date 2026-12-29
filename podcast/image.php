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

$filename = presentationStoredImageFilename((string)($episode['image_file'] ?? ''));
if ($filename === '') {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$isPublic = podcastEpisodeIsPublic($episode);

if (!$isPublic && !currentUserHasCapability('content_manage_shared')) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$filePath = podcastAvailableAssetPath('image', $filename);
if ($filePath === '') {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

sendInlineStoredFileResponse($filePath, basename($filePath), $isPublic, $isHeadRequest);
