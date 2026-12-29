<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
$isHeadRequest = requireReadOnlyHttpMethod();

if (!isModuleEnabled('podcast')) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$showId = inputInt('get', 'id');
if ($showId === null) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$pdo = db_connect();
$stmt = $pdo->prepare(
    "SELECT *
     FROM cms_podcast_shows
     WHERE id = ?
     LIMIT 1"
);
$stmt->execute([$showId]);
$show = $stmt->fetch() ?: null;

if ($show === null) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$show = hydratePodcastShowPresentation($show);
$filename = presentationStoredImageFilename((string)($show['cover_image'] ?? ''));
if ($filename === '') {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$isPublic = podcastShowIsPublic($show);

if (!$isPublic && !currentUserHasCapability('content_manage_shared')) {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

$filePath = podcastAvailableAssetPath('cover', $filename);
if ($filePath === '') {
    sendFileDownloadNotFound('Soubor nebyl nalezen.', $isHeadRequest);
}

sendInlineStoredFileResponse($filePath, basename($filePath), $isPublic, $isHeadRequest);
