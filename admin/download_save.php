<?php

require_once __DIR__ . '/../db.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu souborů ke stažení nemáte potřebné oprávnění.');
requireModuleEnabled('downloads');
verifyCsrf();

$pdo = db_connect();
$id = inputInt('post', 'id');
$title = trim((string)($_POST['title'] ?? ''));
$slugInput = trim((string)($_POST['slug'] ?? ''));
$downloadType = normalizeDownloadType(trim((string)($_POST['download_type'] ?? 'document')));
$dlCategoryId = inputInt('post', 'dl_category_id');
$excerpt = trim((string)($_POST['excerpt'] ?? ''));
$description = trim((string)($_POST['description'] ?? ''));
$versionLabel = trim((string)($_POST['version_label'] ?? ''));
$platformLabel = trim((string)($_POST['platform_label'] ?? ''));
$licenseLabel = trim((string)($_POST['license_label'] ?? ''));
$projectUrlInput = trim((string)($_POST['project_url'] ?? ''));
$releaseDateInput = trim((string)($_POST['release_date'] ?? ''));
$requirements = trim((string)($_POST['requirements'] ?? ''));
$checksumInput = trim((string)($_POST['checksum_sha256'] ?? ''));
$downloadSeriesId = inputInt('post', 'download_series_id');
$isCurrentVersion = isset($_POST['is_current_version']) ? 1 : 0;
$externalUrlInput = trim((string)($_POST['external_url'] ?? ''));
$isPublished = isset($_POST['is_published']) ? 1 : 0;
$isFeatured = isset($_POST['is_featured']) ? 1 : 0;
$deleteStoredFile = ($_POST['confirm_download_file_delete'] ?? '') === '1';
$deleteImage = ($_POST['confirm_download_image_delete'] ?? '') === '1';

$requestedStatus = is_string($_POST['article_status'] ?? null) ? trim($_POST['article_status']) : '';
$formValues = [
    'title' => $title,
    'slug' => $slugInput,
    'download_type' => $downloadType,
    'dl_category_id' => $dlCategoryId,
    'excerpt' => $excerpt,
    'description' => $description,
    'version_label' => $versionLabel,
    'platform_label' => $platformLabel,
    'license_label' => $licenseLabel,
    'project_url' => $projectUrlInput,
    'release_date' => $releaseDateInput,
    'requirements' => $requirements,
    'checksum_sha256' => $checksumInput,
    'download_series_id' => $downloadSeriesId,
    'is_current_version' => $isCurrentVersion,
    'external_url' => $externalUrlInput,
    'is_published' => $isPublished,
    'is_featured' => $isFeatured,
    'status' => $requestedStatus,
];

$redirectBase = BASE_URL . '/admin/download_form.php';
$redirectWithError = static function (string $errorCode) use ($redirectBase, $id, $formValues) {
    // Potvrzení mazání není obsah konceptu a při opakovaném odeslání musí být čerstvé.
    $_SESSION['download_form_flash'] = [
        'download_id' => $id,
        'values' => $formValues,
        'files_need_reselect' => koraUploadHasFile($_FILES['file'] ?? [])
            || koraUploadHasFile($_FILES['download_image'] ?? []),
    ];
    $query = $id !== null
        ? '?id=' . $id . '&err=' . rawurlencode($errorCode)
        : '?err=' . rawurlencode($errorCode);
    header('Location: ' . $redirectBase . $query);
    exit;
};

if (isset($_POST['file_delete']) || (isset($_POST['confirm_download_file_delete']) && !$deleteStoredFile)) {
    $redirectWithError('file_delete_confirmation');
}
if (isset($_POST['download_image_delete']) || (isset($_POST['confirm_download_image_delete']) && !$deleteImage)) {
    $redirectWithError('image_delete_confirmation');
}

if ($title === '') {
    $redirectWithError('required');
}

$resolvedSlug = downloadSlug($slugInput !== '' ? $slugInput : $title);
if ($resolvedSlug === '') {
    $redirectWithError('slug');
}

$checksumSha256 = normalizeDownloadChecksum($checksumInput);
if ($checksumInput !== '' && $checksumSha256 === '') {
    $redirectWithError('checksum');
}

$projectUrl = normalizeDownloadExternalUrl($projectUrlInput);
if ($projectUrlInput !== '' && $projectUrl === '') {
    $redirectWithError('project_url');
}

$releaseDate = null;
if ($releaseDateInput !== '') {
    $releaseDateTime = DateTimeImmutable::createFromFormat('Y-m-d', $releaseDateInput);
    if (!$releaseDateTime || $releaseDateTime->format('Y-m-d') !== $releaseDateInput) {
        $redirectWithError('release_date');
    }
    $releaseDate = $releaseDateTime->format('Y-m-d');
}

$existing = [
    'filename' => '',
    'original_name' => '',
    'file_size' => 0,
    'image_file' => '',
    'checksum_sha256' => '',
];
$existingDownload = null;
if ($id !== null) {
    $existingStmt = $pdo->prepare("SELECT * FROM cms_downloads WHERE id = ? AND deleted_at IS NULL");
    $existingStmt->execute([$id]);
    $existingDownload = $existingStmt->fetch();
    if (!$existingDownload) {
        header('Location: ' . BASE_URL . '/admin/downloads.php');
        exit;
    }
    $existing = array_merge($existing, $existingDownload);
}

$uniqueSlug = uniqueDownloadSlug($pdo, $resolvedSlug, $id);
if ($uniqueSlug !== $resolvedSlug) {
    $redirectWithError('slug_taken');
}

if (!in_array($requestedStatus, ['draft', 'pending', 'published'], true)) {
    $requestedStatus = 'draft';
}
if ($requestedStatus === 'published' && !currentUserHasCapability('content_approve_shared')) {
    $requestedStatus = 'pending';
}
if ($requestedStatus !== 'published' || !$isPublished || $downloadSeriesId === null) {
    $isCurrentVersion = 0;
}

$seriesKey = '';
if ($dlCategoryId === null && !in_array($_POST['dl_category_id'] ?? '', ['', '0', 0], true)) {
    $redirectWithError('category');
}
if ($downloadSeriesId === null && !in_array($_POST['download_series_id'] ?? '', ['', '0', 0], true)) {
    $redirectWithError('series');
}
$checkGroups = static function (string $lock) use ($pdo, $dlCategoryId, $downloadSeriesId, &$seriesKey): ?string {
    if ($dlCategoryId !== null) {
        $categoryStmt = $pdo->prepare("SELECT id FROM cms_dl_categories WHERE id = ?" . $lock);
        $categoryStmt->execute([$dlCategoryId]);
        if (!$categoryStmt->fetchColumn()) {
            return 'category';
        }
    }
    if ($downloadSeriesId !== null) {
        $seriesStmt = $pdo->prepare("SELECT id, slug FROM cms_download_series WHERE id = ?" . $lock);
        $seriesStmt->execute([$downloadSeriesId]);
        $downloadSeries = $seriesStmt->fetch();
        if (!$downloadSeries) {
            return 'series';
        }
        $seriesKey = (string)$downloadSeries['slug'];
    }
    return null;
};
$groupError = $checkGroups('');
if ($groupError !== null) {
    $redirectWithError($groupError);
}

$externalUrl = normalizeDownloadExternalUrl($externalUrlInput);
if ($externalUrlInput !== '' && $externalUrl === '') {
    $redirectWithError('url');
}

$prepared = downloadPrepareFileMutation(
    $existing,
    is_array($_FILES['file'] ?? null) ? $_FILES['file'] : [],
    is_array($_FILES['download_image'] ?? null) ? $_FILES['download_image'] : [],
    $deleteStoredFile,
    $deleteImage,
    $externalUrl
);
if (!$prepared['ok']) {
    $redirectWithError((string)$prepared['error']);
}
$imageFilename = (string)$prepared['image_file'];
$storedFilename = (string)$prepared['filename'];
$originalName = (string)$prepared['original_name'];
$fileSize = (int)$prepared['file_size'];
if ($checksumSha256 === '') {
    $checksumSha256 = normalizeDownloadChecksum((string)$existing['checksum_sha256']);
}

if (!empty($prepared['uploaded'])) {
    $checksumSha256 = (string)$prepared['checksum'];
}

if ($storedFilename === '' && $checksumInput === '') {
    $checksumSha256 = '';
}

$notifyNewDownload = false;
try {
    $pdo->beginTransaction();
    $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $groupError = $checkGroups($lock);
    if ($groupError !== null) {
        throw new RuntimeException('Zařazení položky již není dostupné.');
    }
    if ($id !== null) {
        $currentRow = $pdo->prepare('SELECT * FROM cms_downloads WHERE id = ? AND deleted_at IS NULL' . $lock);
        $currentRow->execute([$id]);
        $lockedDownload = $currentRow->fetch();
        $volatile = ['download_count' => true, 'external_click_count' => true, 'updated_at' => true];
        if (!$lockedDownload || array_diff_key($lockedDownload, $volatile) !== array_diff_key($existingDownload, $volatile)) {
            throw new RuntimeException('Položka se během přípravy změnila.');
        }
        $oldSnapshot = downloadRevisionSnapshot($existingDownload);
        $oldPath = downloadPublicPath($existingDownload);

        $notifyNewDownload = $requestedStatus === 'pending' && $existingDownload['status'] !== 'pending';

        // Při první publikaci aktualizovat created_at
        $publishingNow = $requestedStatus === 'published' && ($existingDownload['status'] ?? '') !== 'published';
        $createdAtClause = $publishingNow ? ', created_at = NOW()' : '';

        $stmt = $pdo->prepare(
            "UPDATE cms_downloads
         SET title = ?, slug = ?, download_type = ?, dl_category_id = ?, excerpt = ?, description = ?,
             image_file = ?, version_label = ?, platform_label = ?, license_label = ?, project_url = ?,
             release_date = ?, requirements = ?, checksum_sha256 = ?, series_key = ?, external_url = ?,
             download_series_id = ?, is_current_version = ?, filename = ?, original_name = ?, file_size = ?, is_featured = ?, is_published = ?,
             status = ?, author_id = COALESCE(author_id, ?), updated_at = NOW(){$createdAtClause}
         WHERE id = ?"
        );
        $stmt->execute([
            $title,
            $uniqueSlug,
            $downloadType,
            $dlCategoryId,
            $excerpt,
            $description,
            $imageFilename,
            $versionLabel,
            $platformLabel,
            $licenseLabel,
            $projectUrl,
            $releaseDate,
            $requirements,
            $checksumSha256,
            $seriesKey,
            $externalUrl,
            $downloadSeriesId,
            $isCurrentVersion,
            $storedFilename,
            $originalName,
            $fileSize,
            $isFeatured,
            $isPublished,
            $requestedStatus,
            currentUserId(),
            $id,
        ]);

        saveRevision($pdo, 'download', $id, $oldSnapshot, downloadRevisionSnapshot([
            'title' => $title,
            'slug' => $uniqueSlug,
            'download_type' => $downloadType,
            'dl_category_id' => $dlCategoryId,
            'excerpt' => $excerpt,
            'description' => $description,
            'version_label' => $versionLabel,
            'platform_label' => $platformLabel,
            'license_label' => $licenseLabel,
            'project_url' => $projectUrl,
            'release_date' => $releaseDate,
            'requirements' => $requirements,
            'checksum_sha256' => $checksumSha256,
            'series_key' => $seriesKey,
            'download_series_id' => $downloadSeriesId,
            'is_current_version' => $isCurrentVersion,
            'external_url' => $externalUrl,
            'is_featured' => $isFeatured,
            'is_published' => $isPublished,
        ]), true);
        if ($downloadSeriesId !== null && $isCurrentVersion === 1) {
            $pdo->prepare("UPDATE cms_downloads SET is_current_version = 0 WHERE download_series_id = ? AND id <> ?")->execute([$downloadSeriesId, $id]);
        }
        upsertPathRedirect($pdo, $oldPath, downloadPublicPath(['id' => $id, 'slug' => $uniqueSlug]), 301, true);
        logAction('download_edit', "id={$id} title={$title} slug={$uniqueSlug} featured={$isFeatured}");
    } else {
        $status = $requestedStatus;
        $authorId = currentUserId();
        $stmt = $pdo->prepare(
            "INSERT INTO cms_downloads
         (title, slug, download_type, dl_category_id, excerpt, description, image_file, version_label,
          platform_label, license_label, project_url, release_date, requirements, checksum_sha256,
          series_key, download_series_id, is_current_version, external_url, filename, original_name, file_size, is_featured,
          is_published, status, author_id)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
        );
        $stmt->execute([
            $title,
            $uniqueSlug,
            $downloadType,
            $dlCategoryId,
            $excerpt,
            $description,
            $imageFilename,
            $versionLabel,
            $platformLabel,
            $licenseLabel,
            $projectUrl,
            $releaseDate,
            $requirements,
            $checksumSha256,
            $seriesKey,
            $downloadSeriesId,
            $isCurrentVersion,
            $externalUrl,
            $storedFilename,
            $originalName,
            $fileSize,
            $isFeatured,
            currentUserHasCapability('content_approve_shared') ? $isPublished : 0,
            $status,
            $authorId,
        ]);
        $newDownloadId = (int)$pdo->lastInsertId();
        if ($downloadSeriesId !== null && $isCurrentVersion === 1) {
            $pdo->prepare("UPDATE cms_downloads SET is_current_version = 0 WHERE download_series_id = ? AND id <> ?")->execute([$downloadSeriesId, $newDownloadId]);
        }
        logAction('download_add', "title={$title} status={$status} featured={$isFeatured}");
        $notifyNewDownload = $status === 'pending';
    }

    $removals = downloadUnusedPaths($pdo, $prepared['removals']);
    if (!mediaApplyFileChanges($prepared['files'], $removals, static fn (): bool => $pdo->commit())) {
        throw new RuntimeException('Cannot commit download files and record.');
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    koraLog('error', 'download save failed', ['download_id' => $id, 'exception' => $e]);
    mediaRemoveWorkDirectory($prepared['directory']);
    $redirectWithError($groupError ?? 'save');
}
mediaRemoveWorkDirectory($prepared['directory']);
if (is_array($_SESSION['download_form_flash'] ?? null)
    && array_key_exists('download_id', $_SESSION['download_form_flash'])
    && $_SESSION['download_form_flash']['download_id'] === $id) {
    unset($_SESSION['download_form_flash']);
}
if ($notifyNewDownload) {
    notifyPendingContent('Soubor ke stažení', $title, '/admin/downloads.php');
}

header('Location: ' . BASE_URL . '/admin/downloads.php');
exit;
