<?php

require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu podcastů nemáte potřebné oprávnění.');
requireModuleEnabled('podcast');
requireHttpMethods(['POST']);
verifyCsrf();

$pdo = db_connect();
$id = inputInt('post', 'id');
$showId = inputInt('post', 'show_id');
$title = trim((string)($_POST['title'] ?? ''));
$slugInput = trim((string)($_POST['slug'] ?? ''));
$description = (string)($_POST['description'] ?? '');
$transcript = (string)($_POST['transcript'] ?? '');
$audioUrlInput = trim((string)($_POST['audio_url'] ?? ''));
$audioMimeTypeInput = trim((string)($_POST['audio_mime_type'] ?? ''));
$audioFileSizeInput = trim((string)($_POST['audio_file_size'] ?? ''));
$subtitle = trim((string)($_POST['subtitle'] ?? ''));
$duration = trim((string)($_POST['duration'] ?? ''));
$episodeNum = !empty($_POST['episode_num']) ? max(1, (int)$_POST['episode_num']) : null;
$seasonNum = !empty($_POST['season_num']) ? max(1, (int)$_POST['season_num']) : null;
$episodeType = normalizePodcastEpisodeType((string)($_POST['episode_type'] ?? 'full'));
$explicitMode = normalizePodcastEpisodeExplicitMode((string)($_POST['explicit_mode'] ?? 'inherit'));
$blockFromFeed = isset($_POST['block_from_feed']) ? 1 : 0;
$deleteAudioFile = ($_POST['confirm_audio_file_delete'] ?? null) === '1';
$deleteImageFile = ($_POST['confirm_image_file_delete'] ?? null) === '1';
$backUrl = internalRedirectTarget(
    (string)($_POST['redirect'] ?? ''),
    BASE_URL . '/admin/podcast.php?show_id=' . (int)($showId ?? 0)
);

if ($showId === null && $id !== null) {
    $showLookup = $pdo->prepare("SELECT show_id FROM cms_podcasts WHERE id = ?");
    $showLookup->execute([$id]);
    $showId = (int)($showLookup->fetchColumn() ?: 0);
}

if ($showId === null || $showId < 1) {
    header('Location: ' . BASE_URL . '/admin/podcast_shows.php');
    exit;
}

$redirectBase = BASE_URL . '/admin/podcast_form.php';
$redirectWithError = static function (string $errorCode) use ($redirectBase, $id, $showId, $backUrl): void {
    adminEditorFormFlashStore('podcast', $id, array_diff_key($_POST, ['confirm_audio_file_delete' => true, 'confirm_image_file_delete' => true]), $showId);
    $query = '?show_id=' . $showId . '&err=' . rawurlencode($errorCode);
    if ($id !== null) {
        $query .= '&id=' . $id;
    }
    $query .= '&redirect=' . rawurlencode($backUrl);
    header('Location: ' . $redirectBase . $query);
    exit;
};

if ($title === '') {
    $redirectWithError('required');
}

$showStmt = $pdo->prepare("SELECT * FROM cms_podcast_shows WHERE id = ? AND deleted_at IS NULL");
$showStmt->execute([$showId]);
$show = $showStmt->fetch() ?: null;
if (!$show) {
    header('Location: ' . BASE_URL . '/admin/podcast_shows.php');
    exit;
}
$show = hydratePodcastShowPresentation($show);

$existing = [
    'audio_file' => '',
    'image_file' => '',
    'status' => 'published',
];
$oldData = null;
if ($id !== null) {
    $existingStmt = $pdo->prepare("SELECT * FROM cms_podcasts WHERE id = ? AND deleted_at IS NULL");
    $existingStmt->execute([$id]);
    $existingRow = $existingStmt->fetch();
    if (!$existingRow || (int)$existingRow['show_id'] !== $showId) {
        header('Location: ' . $backUrl);
        exit;
    }
    $existing = array_merge($existing, $existingRow);
    $oldData = $existingRow;
}

$resolvedSlug = podcastEpisodeSlug($slugInput !== '' ? $slugInput : $title);
if ($resolvedSlug === '') {
    $redirectWithError('slug');
}

$uniqueSlug = uniquePodcastEpisodeSlug($pdo, $showId, $resolvedSlug, $id);
if ($slugInput !== '' && $uniqueSlug !== $resolvedSlug) {
    $redirectWithError('slug_taken');
}

$audioUrl = normalizePodcastEpisodeAudioUrl($audioUrlInput);
if ($audioUrlInput !== '' && $audioUrl === '') {
    $redirectWithError('url');
}
if ($audioUrl !== '' && !empty($existing['audio_file']) && !$deleteAudioFile && empty($_FILES['audio_file']['name'])
    && $audioUrl !== normalizePodcastEpisodeAudioUrl((string)($existing['audio_url'] ?? ''))) {
    $redirectWithError('audio_conflict');
}
$audioMimeType = normalizePodcastAudioMimeType($audioMimeTypeInput);
if ($audioMimeTypeInput !== '' && $audioMimeType === '') {
    $redirectWithError('audio_mime');
}
$audioFileSize = normalizePodcastAudioFileSize($audioFileSizeInput);
if ($audioFileSizeInput !== '' && (preg_match('/^\d+$/', $audioFileSizeInput) !== 1 || $audioFileSize < 0)) {
    $redirectWithError('audio_size');
}

$publishAt = null;
if (!empty($_POST['publish_at'])) {
    $publishAtInput = trim((string)$_POST['publish_at']);
    $publishAt = validateDateTimeLocal($publishAtInput);
    if ($publishAt === null) {
        $redirectWithError('publish_at');
    }
}

// Stage replacements without passing the old name: upload helpers delete it otherwise.
$audioUpload = uploadPodcastAudioFile($_FILES['audio_file'] ?? []);
if ($audioUpload['error'] !== '') {
    $redirectWithError('audio');
}
$audioFilename = $audioUpload['uploaded'] ? $audioUpload['filename'] : (string)$existing['audio_file'];

if ($deleteAudioFile && empty($_FILES['audio_file']['name']) && $audioFilename !== '') {
    $audioFilename = '';
}

$imageUpload = uploadPodcastEpisodeImage($_FILES['image_file'] ?? []);
if ($imageUpload['error'] !== '') {
    if ($audioUpload['uploaded']) {
        deletePodcastAudioFile($audioUpload['filename']);
    }
    $redirectWithError('image');
}
$imageFilename = $imageUpload['uploaded'] ? $imageUpload['filename'] : (string)$existing['image_file'];

if ($deleteImageFile && empty($_FILES['image_file']['name']) && $imageFilename !== '') {
    $imageFilename = '';
}

if (!empty($_FILES['audio_file']['name'])) {
    $audioUrl = '';
}

if ($audioFilename !== '') {
    $audioMimeType = podcastAudioMimeType($audioFilename);
    // Editing text must not turn a truncated or missing copy into the new reference size.
    $audioFileSize = $audioUpload['uploaded'] ? 0 : (int)($existing['audio_file_size'] ?? 0);
    if ($audioFileSize <= 0) {
        $audioFileSize = podcastEpisodeEnclosureLength(['audio_file' => $audioFilename]);
    }
} elseif ($audioUrl === '') {
    $audioMimeType = '';
    $audioFileSize = 0;
}

$notifyPending = false;
try {
    $pdo->beginTransaction();
    $lock = $pdo->prepare("SELECT * FROM cms_podcast_shows WHERE id = ? AND deleted_at IS NULL FOR UPDATE");
    $lock->execute([$showId]);
    $lockedShow = $lock->fetch();
    if (!$lockedShow || $lockedShow['slug'] !== $show['slug']) {
        throw new RuntimeException('Pořad byl mezitím změněn.');
    }
    if ($id !== null) {
        $lock = $pdo->prepare("SELECT * FROM cms_podcasts WHERE id = ? AND show_id = ? AND deleted_at IS NULL FOR UPDATE");
        $lock->execute([$id, $showId]);
        if ($lock->fetch() !== $oldData) {
            throw new RuntimeException('Epizoda byla mezitím změněna.');
        }
    }
    if ($id !== null) {
        $requestedStatus = trim($_POST['article_status'] ?? '');
        if (!in_array($requestedStatus, ['draft', 'pending', 'published'], true)) {
            $requestedStatus = $oldData['status'] ?? 'published';
        }
        if ($requestedStatus === 'published' && !currentUserHasCapability('content_approve_shared')) {
            $requestedStatus = 'pending';
        }

        saveRevision(
            $pdo,
            'podcast_episode',
            $id,
            podcastEpisodeRevisionSnapshot($oldData),
            podcastEpisodeRevisionSnapshot([
                'title' => $title,
                'slug' => $uniqueSlug,
                'description' => $description,
                'transcript' => $transcript,
                'audio_url' => $audioUrl,
                'audio_mime_type' => $audioMimeType,
                'audio_file_size' => $audioFileSize,
                'subtitle' => $subtitle,
                'duration' => $duration,
                'episode_num' => $episodeNum,
                'season_num' => $seasonNum,
                'episode_type' => $episodeType,
                'explicit_mode' => $explicitMode,
                'block_from_feed' => $blockFromFeed,
                'publish_at' => $publishAt,
                'status' => $requestedStatus,
            ]),
            true
        );

        // Při první publikaci aktualizovat created_at
        $publishingNow = $requestedStatus === 'published' && ($oldData['status'] ?? '') !== 'published';
        $createdAtClause = $publishingNow ? ', created_at = NOW()' : '';

        $oldPath = podcastEpisodePublicPath([
            'show_slug' => (string)($show['slug'] ?? ''),
            'slug' => (string)($oldData['slug'] ?? ''),
        ]);
        $pdo->prepare(
            "UPDATE cms_podcasts
         SET show_id = ?, title = ?, slug = ?, description = ?, transcript = ?, audio_file = ?, image_file = ?, audio_url = ?,
             audio_mime_type = ?, audio_file_size = ?,
             subtitle = ?, duration = ?, episode_num = ?, season_num = ?, episode_type = ?, explicit_mode = ?,
             block_from_feed = ?, publish_at = ?, status = ?, updated_at = NOW(){$createdAtClause}
         WHERE id = ?"
        )->execute([
            $showId,
            $title,
            $uniqueSlug,
            $description,
            $transcript,
            $audioFilename,
            $imageFilename,
            $audioUrl,
            $audioMimeType,
            $audioFileSize,
            $subtitle,
            $duration,
            $episodeNum,
            $seasonNum,
            $episodeType,
            $explicitMode,
            $blockFromFeed,
            $publishAt,
            $requestedStatus,
            $id,
        ]);
        upsertPathRedirect($pdo, $oldPath, podcastEpisodePublicPath([
            'show_slug' => (string)$show['slug'],
            'slug' => $uniqueSlug,
        ]), 301, true);
        $notifyPending = $requestedStatus === 'pending' && ($oldData['status'] ?? '') !== 'pending';
        logAction('podcast_edit', "id={$id} show_id={$showId} slug={$uniqueSlug}");
    } else {
        $requestedStatus = trim($_POST['article_status'] ?? '');
        if (!in_array($requestedStatus, ['draft', 'pending', 'published'], true)) {
            $requestedStatus = 'draft';
        }
        if ($requestedStatus === 'published' && !currentUserHasCapability('content_approve_shared')) {
            $requestedStatus = 'pending';
        }
        $status = $requestedStatus;
        $pdo->prepare(
            "INSERT INTO cms_podcasts
         (show_id, title, slug, description, transcript, audio_file, image_file, audio_url, audio_mime_type, audio_file_size, feed_guid, subtitle, duration, episode_num, season_num,
          episode_type, explicit_mode, block_from_feed, publish_at, status)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
        )->execute([
            $showId,
            $title,
            $uniqueSlug,
            $description,
            $transcript,
            $audioFilename,
            $imageFilename,
            $audioUrl,
            $audioMimeType,
            $audioFileSize,
            newPodcastFeedGuid(),
            $subtitle,
            $duration,
            $episodeNum,
            $seasonNum,
            $episodeType,
            $explicitMode,
            $blockFromFeed,
            $publishAt,
            $status,
        ]);
        $id = (int)$pdo->lastInsertId();
        logAction('podcast_add', "id={$id} show_id={$showId} slug={$uniqueSlug} status={$status}");
        $notifyPending = $status === 'pending';
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($audioUpload['uploaded']) {
        deletePodcastAudioFile($audioUpload['filename']);
    }
    if ($imageUpload['uploaded']) {
        deletePodcastEpisodeImageFile($imageUpload['filename']);
    }
    koraLog('error', 'Podcast episode save failed', ['exception' => $e]);
    $redirectWithError('save');
}

if ((string)$existing['audio_file'] !== '' && $existing['audio_file'] !== $audioFilename) {
    deleteUnusedPodcastFile($pdo, 'audio_file', (string)$existing['audio_file']);
}
if ((string)$existing['image_file'] !== '' && $existing['image_file'] !== $imageFilename) {
    deleteUnusedPodcastFile($pdo, 'image_file', (string)$existing['image_file']);
}

if ($notifyPending) {
    notifyPendingContent('Podcast', $title, '/admin/podcast.php?show_id=' . $showId);
}

header('Location: ' . $backUrl);
exit;
