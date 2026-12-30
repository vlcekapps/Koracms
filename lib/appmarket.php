<?php

/** @return array<string,string> */
function appmarketPlatformDefinitions(): array
{
    return ['windows' => 'Windows', 'linux' => 'Linux', 'macos' => 'macOS',
        'android' => 'Android', 'cross_platform' => 'Více platforem', 'other' => 'Jiná platforma'];
}

function appmarketNormalizePlatform(string $platform): string
{
    $platform = strtolower(trim($platform));
    return isset(appmarketPlatformDefinitions()[$platform]) ? $platform : '';
}

/** @return list<string> */
function appmarketSoftwareExtensions(): array
{
    return ['tar.gz', 'tar.xz', 'tar.bz2', 'tar.zst', 'tar.lz', 'tar.lzma',
        'zip', 'exe', 'msi', 'msix', 'msixbundle', 'rpm', 'deb', 'dmg', 'pkg',
        'tar', 'tgz', 'txz', 'tbz', 'tbz2', 'tzst', '7z', 'appimage', 'flatpak',
        'flatpakref', 'snap', 'apk', 'aab', 'run', 'sh'];
}

function appmarketSoftwareExtension(string $filename): string
{
    if ($filename !== basename(str_replace('\\', '/', $filename))
        || preg_match('/[\x00-\x1f\x7f]/', $filename)) {
        return '';
    }
    foreach (appmarketSoftwareExtensions() as $extension) {
        if (str_ends_with(strtolower($filename), '.' . $extension)) {
            return $extension;
        }
    }
    return '';
}

function appmarketSoftwareStorageName(string $sha256): string
{
    $hash = appmarketNormalizeSha256($sha256);
    return $hash === '' ? '' : $hash . '.bin';
}

function appmarketSoftwarePath(string $storageName): string
{
    return preg_match('/\A[a-f0-9]{64}\.bin\z/', $storageName) === 1
        ? koraStoragePath('appmarket/software/' . $storageName) : '';
}

/** @return resource */
function appmarketAcquireSoftwareLock()
{
    $directory = koraStoragePath('appmarket/software');
    if (!appmarketPrivateStorageIsSafe() || !koraEnsureDirectory($directory, 0750)) {
        throw new RuntimeException('software storage unavailable');
    }
    $lock = fopen($directory . '/.catalog.lock', 'c');
    if ($lock === false) {
        throw new RuntimeException('software lock unavailable');
    }
    if (!flock($lock, LOCK_EX)) {
        fclose($lock);
        throw new RuntimeException('software lock failed');
    }
    return $lock;
}

/** @param array<string,mixed> $release */
function appmarketReleaseFilePath(array $release): string
{
    return ($release['metadata_source'] ?? '') === 'manual'
        ? appmarketSoftwarePath((string)($release['file_storage_name'] ?? ''))
        : appmarketPrivateApkPath((string)($release['apk_storage_name'] ?? ''));
}

/**
 * @param array<string,mixed> $app
 * @param array<string,mixed> $release
 */
function appmarketReleaseDownloadName(array $app, array $release): string
{
    $extension = ($release['metadata_source'] ?? '') === 'manual'
        ? (string)($release['file_extension'] ?? '') : 'apk';
    if (!in_array($extension, appmarketSoftwareExtensions(), true)) {
        $extension = 'bin';
    }
    return safeDownloadName(
        (string)($app['slug'] ?? 'software') . '-' . (string)($release['version_name'] ?? '') . '.' . $extension,
        'software.' . $extension
    );
}

/** @param array<string,mixed> $release */
function appmarketCatalogRevision(array $release): string
{
    $values = [];
    foreach (['id', 'version_name', 'platform', 'system_requirements', 'release_notes',
        'file_storage_name', 'file_original_name', 'file_size', 'file_sha256', 'file_extension', 'status', 'release_channel'] as $key) {
        $values[] = (string)($release[$key] ?? '');
    }
    return hash('sha256', serialize($values));
}

/**
 * @param array<string,mixed> $release
 * @return list<string>
 */
function appmarketCatalogPublicationIssues(array $release): array
{
    $issues = [];
    $path = appmarketReleaseFilePath($release);
    $hash = appmarketNormalizeSha256((string)($release['file_sha256'] ?? ''));
    if (appmarketNormalizeVersionName((string)($release['version_name'] ?? '')) === ''
        || appmarketNormalizePlatform((string)($release['platform'] ?? '')) === '') {
        $issues[] = 'Doplňte platné číslo verze a platformu.';
    }
    if (!in_array((string)($release['file_extension'] ?? ''), appmarketSoftwareExtensions(), true)) {
        $issues[] = 'Nepodporovaný formát souboru.';
    }
    if (!appmarketPrivateStorageIsSafe() || $path === '' || !is_file($path) || !is_readable($path)
        || (int)($release['file_size'] ?? 0) <= 0 || $hash === ''
        || filesize($path) !== (int)$release['file_size']
        || !hash_equals($hash, (string)hash_file('sha256', $path))) {
        $issues[] = 'Uložený soubor není dostupný nebo nesouhlasí jeho velikost či kontrolní součet.';
    }
    return $issues;
}

/**
 * Software packages are opaque downloads: never extract, include or execute them.
 * @param array<string,mixed> $file
 * @return array{ok:bool,error:string,file:array<string,mixed>}
 */
function appmarketStoreSoftwareUpload(array $file): array
{
    $failure = static fn (string $error): array => ['ok' => false, 'error' => $error, 'file' => []];
    if (!is_string($file['name'] ?? null) || !is_string($file['tmp_name'] ?? null)
        || !is_int($file['error'] ?? null) || !is_int($file['size'] ?? null)) {
        return $failure('Vyberte jeden soubor vydání.');
    }
    $inspection = koraInspectUploadedFile($file, [
        'max_bytes' => koraDefaultUploadMaxSizeBytes(),
        'too_large_error' => 'Soubor překračuje nastavený limit ' . koraUploadMaxSizeLabel() . '.',
    ]);
    if (empty($inspection['ok'])) {
        return $failure((string)($inspection['error'] ?? 'Soubor se nepodařilo nahrát.'));
    }
    $extension = appmarketSoftwareExtension($file['name']);
    if ($extension === '') {
        return $failure('Nepodporovaný formát. Vyberte některý z uvedených instalačních souborů nebo archivů.');
    }
    $sourcePath = (string)$inspection['tmp_path'];
    $size = filesize($sourcePath);
    if ($size === false || $size <= 0 || $size > koraDefaultUploadMaxSizeBytes()) {
        return $failure('Soubor je prázdný nebo překračuje nastavený limit.');
    }
    $hash = (string)hash_file('sha256', $sourcePath);
    $storageName = appmarketSoftwareStorageName($hash);
    $targetPath = appmarketSoftwarePath($storageName);
    if ($targetPath === '' || !appmarketPrivateStorageIsSafe()
        || !koraEnsureDirectory(dirname($targetPath), 0750)) {
        return $failure('Soubor nelze uložit do soukromého úložiště mimo veřejný adresář webu.');
    }
    if (is_file($targetPath)) {
        if (filesize($targetPath) !== $size || !hash_equals($hash, (string)hash_file('sha256', $targetPath))) {
            return $failure('V úložišti je poškozený soubor se stejným identifikátorem.');
        }
    } elseif (!move_uploaded_file($sourcePath, $targetPath)) {
        return $failure('Soubor se nepodařilo bezpečně uložit.');
    }
    if (!chmod($targetPath, 0640)) {
        return $failure('Nepodařilo se nastavit bezpečná oprávnění souboru.');
    }
    return ['ok' => true, 'error' => '', 'file' => [
        'file_storage_name' => $storageName,
        'file_original_name' => mb_substr(safeDownloadName((string)$file['name'], 'software.' . $extension), 0, 255),
        'file_size' => $size, 'file_sha256' => $hash, 'file_extension' => $extension,
    ]];
}

function appmarketDeleteSoftwareIfUnused(PDO $pdo, string $storageName): void
{
    $path = appmarketSoftwarePath($storageName);
    if ($path === '') {
        return;
    }
    $lock = appmarketAcquireSoftwareLock();
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM cms_appmarket_releases WHERE file_storage_name = ?');
        $stmt->execute([$storageName]);
        if ((int)$stmt->fetchColumn() === 0 && is_file($path)) {
            koraUploadRunFilesystemOperation(static fn (): bool => unlink($path));
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/**
 * Validate catalog metadata before presentation defaults can turn a bad row
 * into a link to version 1 or a different channel.
 * @param array<string,mixed> $row
 * @return array<string,mixed>|null
 */
function appmarketCatalogRelease(array $row): ?array
{
    if (appmarketNormalizeVersionCode($row['version_code'] ?? null) === null
        || !isset(appmarketReleaseChannelDefinitions()[(string)($row['release_channel'] ?? '')])) {
        return null;
    }

    $release = appmarketHydrateReleasePresentation($row);
    $manual = $release['metadata_source'] === 'manual';
    $storageName = $manual ? (string)$release['file_storage_name'] : strtolower(trim((string)$release['apk_storage_name']));
    $expectedName = $manual ? appmarketSoftwareStorageName($release['file_sha256']) : appmarketApkStorageName($release['file_sha256']);
    if ($release['platform'] === '' || $release['version_name'] === ''
        || !in_array($release['file_extension'], appmarketSoftwareExtensions(), true)
        || $release['file_sha256'] === '' || $release['file_size'] <= 0
        || $storageName !== $expectedName) {
        return null;
    }
    return $release;
}

/** @param array<string,mixed> $release */
function appmarketCatalogFileAvailable(array $release): bool
{
    // Do not hash the entire catalog on each page view. Download verifies the bytes.
    $path = appmarketReleaseFilePath($release);
    return $path !== '' && is_file($path) && is_readable($path)
        && @filesize($path) === $release['file_size'];
}

/** @return array{history:list<array<string,mixed>>,preferred:list<array<string,mixed>>} */
function appmarketCatalogSelection(PDO $pdo, int $appId, bool $withHistory): array
{
    if (!is_dir(koraStorageDirectory()) || !appmarketPrivateStorageIsSafe()) {
        return ['history' => [], 'preferred' => []];
    }
    $stmt = $pdo->prepare("SELECT r.* FROM cms_appmarket_releases r WHERE r.app_id = ? AND "
        . appmarketReleasePublicVisibilitySql('r')
        . ' ORDER BY r.version_code DESC, r.id DESC');
    $stmt->execute([$appId]);
    $history = $stable = $beta = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        // On the index, older releases cannot displace an available newer one in the same channel.
        $platform = appmarketNormalizePlatform((string)$row['platform']);
        if (!$withHistory && (isset($stable[$platform]) || ($row['release_channel'] === 'beta' && isset($beta[$platform])))) {
            continue;
        }
        $release = appmarketCatalogRelease($row);
        if ($release === null || !appmarketCatalogFileAvailable($release)) {
            continue;
        }
        if ($withHistory) {
            $history[] = $release;
        }
        if ($release['release_channel'] === 'stable') {
            $stable[$platform] ??= $release;
        } else {
            $beta[$platform] ??= $release;
        }
    }
    return ['history' => $history, 'preferred' => array_values($stable + $beta)];
}

/** @return list<array<string,mixed>> */
function appmarketPreferredPublicReleasesByPlatform(PDO $pdo, int $appId): array
{
    return appmarketCatalogSelection($pdo, $appId, false)['preferred'];
}

function appmarketDeleteCatalogDraft(PDO $pdo, int $releaseId): bool
{
    $lock = appmarketAcquireSoftwareLock();
    $storageName = '';
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT * FROM cms_appmarket_releases WHERE id = ? FOR UPDATE');
        $stmt->execute([$releaseId]);
        $release = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($release) || $release['metadata_source'] !== 'manual' || $release['status'] !== 'draft') {
            $pdo->rollBack();
            return false;
        }
        $pdo->prepare('DELETE FROM cms_appmarket_releases WHERE id = ?')->execute([$releaseId]);
        $pdo->commit();
        $storageName = (string)$release['file_storage_name'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    try {
        appmarketDeleteSoftwareIfUnused($pdo, $storageName);
    } catch (Throwable $cleanupError) {
        koraLog('warning', 'appmarket unused software cleanup failed', ['exception' => $cleanupError]);
    }
    return true;
}

/**
 * The app row serializes release numbering and version duplicate checks.
 * @param array<string,mixed> $form
 * @param array<string,mixed> $upload
 * @return array{ok:bool,id:int,errors:array<string,string>}
 */
function appmarketSaveCatalogRelease(PDO $pdo, int $appId, ?int $id, array $form, array $upload, int $userId, bool $canPublish = false): array
{
    $errors = [];
    if (appmarketNormalizeVersionName((string)($form['version_name'] ?? '')) === '') {
        $errors['version_name'] = 'Vyplňte číslo verze, nejvýše 100 znaků bez řídicích znaků.';
    }
    if (appmarketNormalizePlatform((string)($form['platform'] ?? '')) === '') {
        $errors['platform'] = 'Vyberte platformu softwaru.';
    }
    if (mb_strlen((string)($form['system_requirements'] ?? '')) > 5000) {
        $errors['system_requirements'] = 'Požadavky na systém mohou mít nejvýše 5 000 znaků.';
    }
    if (!appmarketReleaseNotesValid((string)($form['release_notes'] ?? ''))) {
        $errors['release_notes'] = 'Seznam změn je příliš dlouhý.';
    }
    if (!in_array($form['status'] ?? '', ['draft', 'published'], true)) {
        $errors['status'] = 'Vyberte koncept nebo zveřejnění.';
    }
    if (($form['status'] ?? '') === 'published' && !$canPublish) {
        $errors['status'] = 'Zveřejnění smí provést pouze superadmin.';
    }
    if (!isset(appmarketReleaseChannelDefinitions()[(string)($form['release_channel'] ?? '')])) {
        $errors['release_channel'] = 'Vyberte platný kanál vydání.';
    }
    if ($errors !== []) {
        return ['ok' => false, 'id' => 0, 'errors' => $errors];
    }
    $storageLock = null;
    $cleanupFiles = [];
    try {
        // Shared content-addressed files need a cross-app lock until the reference is committed.
        $storageLock = appmarketAcquireSoftwareLock();
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT * FROM cms_appmarket_apps WHERE id = ? FOR UPDATE');
        $lock->execute([$appId]);
        $app = $lock->fetch(PDO::FETCH_ASSOC);
        if (!is_array($app)) {
            throw new RuntimeException('missing app');
        }
        $existing = null;
        if ($id !== null) {
            $releaseLock = $pdo->prepare('SELECT * FROM cms_appmarket_releases WHERE id = ? FOR UPDATE');
            $releaseLock->execute([$id]);
            $row = $releaseLock->fetch(PDO::FETCH_ASSOC);
            $existing = is_array($row) ? appmarketHydrateReleasePresentation($row) : null;
        }
        if ($id !== null && ($existing === null || (int)$existing['app_id'] !== $appId
            || $existing['metadata_source'] !== 'manual' || $existing['status'] === 'withdrawn')) {
            $errors['form'] = 'Toto vydání nelze upravit v editoru katalogu.';
        } elseif ($existing !== null && !hash_equals(appmarketCatalogRevision($existing), (string)($form['revision'] ?? ''))) {
            $errors['form'] = 'Vydání mezitím změnil jiný správce. Otevřete jeho aktuální podobu; vaše texty zůstaly ve formuláři.';
        }
        if ($existing !== null && $existing['status'] === 'published' && !$canPublish) {
            $errors['form'] = 'Zveřejněné vydání smí měnit pouze superadmin.';
        }
        $duplicate = $pdo->prepare('SELECT id FROM cms_appmarket_releases WHERE app_id = ? AND platform = ? AND version_name = ? AND id <> ? LIMIT 1');
        $duplicate->execute([$appId, $form['platform'], $form['version_name'], $id ?? 0]);
        if ($duplicate->fetchColumn() !== false) {
            $errors['version_name'] = 'Tato verze pro zvolenou platformu již existuje. Upravte stávající vydání nebo zadejte novou verzi.';
        }
        $artifact = $existing ?? [];
        if ($existing !== null) {
            $cleanupFiles[] = (string)($existing['file_storage_name'] ?? '');
        }
        if ($errors === []) {
            if ($upload !== [] && ($upload['error'] ?? null) !== UPLOAD_ERR_NO_FILE) {
                $stored = appmarketStoreSoftwareUpload($upload);
                if (!$stored['ok']) {
                    $errors['release_file'] = $stored['error'];
                } else {
                    $artifact = $stored['file'];
                    $cleanupFiles[] = (string)$artifact['file_storage_name'];
                }
            } elseif ($existing === null || trim((string)($existing['file_storage_name'] ?? '')) === '') {
                $errors['release_file'] = 'Vyberte soubor tohoto vydání.';
            }
        }
        if ($errors === []) {
            $issues = appmarketCatalogPublicationIssues(array_merge($artifact, $form, ['metadata_source' => 'manual']));
            if ($issues !== []) {
                $errors['release_file'] = implode(' ', $issues);
            }
        }
        if ($errors !== []) {
            $pdo->rollBack();
            return ['ok' => false, 'id' => 0, 'errors' => $errors];
        }
        $values = [$form['version_name'], $form['platform'], $form['system_requirements'], $form['release_notes'],
            $artifact['file_storage_name'], $artifact['file_original_name'], $artifact['file_size'],
            $artifact['file_sha256'], $artifact['file_extension'], $form['status'], $form['release_channel']];
        if ($existing === null) {
            $sequence = appmarketLatestVersionCode($pdo, $appId) ?? 0;
            if ($sequence >= PHP_INT_MAX) {
                throw new RuntimeException('release sequence exhausted');
            }
            $pdo->prepare("INSERT INTO cms_appmarket_releases
                (version_name, platform, system_requirements, release_notes, file_storage_name, file_original_name,
                 file_size, file_sha256, file_extension, status, release_channel, app_id, version_code,
                 package_id_snapshot, metadata_source, created_by_user_id)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,'manual',?)")
                ->execute(array_merge($values, [$appId, $sequence + 1, (string)($app['package_id'] ?? ''), $userId]));
            $id = (int)$pdo->lastInsertId();
        } else {
            $pdo->prepare('UPDATE cms_appmarket_releases SET version_name = ?, platform = ?, system_requirements = ?,
                release_notes = ?, file_storage_name = ?, file_original_name = ?, file_size = ?, file_sha256 = ?,
                file_extension = ?, status = ?, release_channel = ? WHERE id = ? AND app_id = ?')
                ->execute(array_merge($values, [$id, $appId]));
        }
        if ($form['status'] === 'published') {
            $pdo->prepare('UPDATE cms_appmarket_releases SET published_at = COALESCE(published_at, NOW()), published_by_user_id = ? WHERE id = ?')
                ->execute([$userId, $id]);
            $pdo->prepare("UPDATE cms_appmarket_apps SET status = 'published', published_at = COALESCE(published_at, NOW()) WHERE id = ?")
                ->execute([$appId]);
        }
        $pdo->commit();
        return ['ok' => true, 'id' => (int)$id, 'errors' => []];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        koraLog('error', 'appmarket software release save failed', ['app_id' => $appId, 'exception' => $e]);
        return ['ok' => false, 'id' => 0, 'errors' => ['form' => 'Vydání se nepodařilo uložit. Původní vydání zůstalo beze změny.']];
    } finally {
        if (is_resource($storageLock)) {
            flock($storageLock, LOCK_UN);
            fclose($storageLock);
        }
        foreach (array_unique($cleanupFiles) as $storageName) {
            try {
                appmarketDeleteSoftwareIfUnused($pdo, $storageName);
            } catch (Throwable $cleanupError) {
                koraLog('warning', 'appmarket unused software cleanup failed', ['exception' => $cleanupError]);
            }
        }
    }
}

/**
 * @return array<string,string>
 */
function appmarketAppStatusDefinitions(): array
{
    return [
        'draft' => 'Koncept',
        'published' => 'Zveřejněná',
        'archived' => 'Archivovaná',
    ];
}

/**
 * @return array<string,string>
 */
function appmarketReleaseStatusDefinitions(): array
{
    return [
        'draft' => 'Koncept',
        'published' => 'Zveřejněné',
        'withdrawn' => 'Stažené',
    ];
}

/**
 * @return array<string,string>
 */
function appmarketUpdatePriorityDefinitions(): array
{
    return [
        'normal' => 'Běžná',
        'important' => 'Důležitá',
        'critical' => 'Kritická',
    ];
}

/**
 * @return array<string,string>
 */
function appmarketReleaseChannelDefinitions(): array
{
    return [
        'stable' => 'Stabilní',
        'beta' => 'Beta',
    ];
}

/**
 * @return array<string,string>
 */
function appmarketSupportedAbiDefinitions(): array
{
    return [
        'arm64-v8a' => 'ARM 64-bit',
        'armeabi-v7a' => 'ARM 32-bit',
        'x86_64' => 'x86 64-bit',
        'x86' => 'x86 32-bit',
        'riscv64' => 'RISC-V 64-bit',
        'armeabi' => 'ARM legacy',
        'mips64' => 'MIPS 64-bit',
        'mips' => 'MIPS 32-bit',
    ];
}

function appmarketNormalizeAppStatus(?string $status): string
{
    $normalized = trim((string)$status);
    return array_key_exists($normalized, appmarketAppStatusDefinitions()) ? $normalized : 'draft';
}

function appmarketNormalizeReleaseStatus(?string $status): string
{
    $normalized = trim((string)$status);
    return array_key_exists($normalized, appmarketReleaseStatusDefinitions()) ? $normalized : 'draft';
}

function appmarketNormalizeUpdatePriority(?string $priority): string
{
    $normalized = trim((string)$priority);
    return array_key_exists($normalized, appmarketUpdatePriorityDefinitions()) ? $normalized : 'normal';
}

function appmarketNormalizeReleaseChannel(?string $channel): string
{
    $normalized = strtolower(trim((string)$channel));
    return array_key_exists($normalized, appmarketReleaseChannelDefinitions()) ? $normalized : 'stable';
}

function appmarketNormalizeRolloutPercentage(mixed $percentage): ?int
{
    if ($percentage === null || $percentage === '') {
        return null;
    }

    $normalized = filter_var($percentage, FILTER_VALIDATE_INT, [
        'options' => [
            'min_range' => 0,
            'max_range' => 100,
        ],
    ]);

    return $normalized === false ? null : (int)$normalized;
}

function appmarketNormalizeRolloutBucket(mixed $bucket): ?int
{
    if ($bucket === null || $bucket === '') {
        return null;
    }

    $normalized = filter_var($bucket, FILTER_VALIDATE_INT, [
        'options' => [
            'min_range' => 0,
            'max_range' => 99,
        ],
    ]);

    return $normalized === false ? null : (int)$normalized;
}

function appmarketNormalizeAbi(?string $abi): string
{
    $normalized = strtolower(trim((string)$abi));
    return array_key_exists($normalized, appmarketSupportedAbiDefinitions()) ? $normalized : '';
}

/**
 * @return list<string>
 */
function appmarketNormalizeSupportedAbis(mixed $abis): array
{
    if (is_string($abis)) {
        $trimmed = trim($abis);
        if ($trimmed !== '' && str_starts_with($trimmed, '[')) {
            try {
                $decoded = json_decode($trimmed, true, 16, JSON_THROW_ON_ERROR);
                $abis = is_array($decoded) ? $decoded : [];
            } catch (JsonException $e) {
                $abis = [];
            }
        } else {
            $abis = preg_split('/[\s,;]+/', $trimmed) ?: [];
        }
    }

    $normalized = [];
    foreach (is_array($abis) ? $abis : [] as $abi) {
        $value = appmarketNormalizeAbi((string)$abi);
        if ($value !== '') {
            $normalized[$value] = true;
        }
    }

    $result = array_keys($normalized);
    sort($result);
    return $result;
}

function appmarketSupportedAbiListValid(mixed $abis): bool
{
    if (!is_array($abis)) {
        return false;
    }

    $expectedIndex = 0;
    foreach ($abis as $index => $abi) {
        if ($index !== $expectedIndex
            || !is_string($abi)
            || appmarketNormalizeAbi($abi) === ''
        ) {
            return false;
        }
        $expectedIndex++;
    }

    return true;
}

function appmarketSupportedAbiLabel(string $abi): string
{
    $normalized = appmarketNormalizeAbi($abi);
    return $normalized === ''
        ? ''
        : appmarketSupportedAbiDefinitions()[$normalized] . ' (' . $normalized . ')';
}

function appmarketMetadataMaxBytes(): int
{
    return 65536;
}

function appmarketReleaseNotesMaxLength(): int
{
    return 50000;
}

function appmarketMaxPermissions(): int
{
    return 256;
}

function appmarketMaxArchiveEntries(): int
{
    return 32;
}

function appmarketAttestationSignatureMaxBytes(): int
{
    return 2048;
}

function appmarketAttestationPublicKeyMaxBytes(): int
{
    return 4096;
}

function appmarketAttestationMaxAgeSeconds(): int
{
    return 86400;
}

function appmarketReleaseNotesValid(string $releaseNotes): bool
{
    return mb_strlen(appmarketNormalizeReleaseNotes($releaseNotes)) <= appmarketReleaseNotesMaxLength();
}

function appmarketNormalizeReleaseNotes(string $releaseNotes): string
{
    return trim(str_replace(["\r\n", "\r"], "\n", $releaseNotes));
}

function appmarketNormalizePackageId(?string $packageId): string
{
    $normalized = trim((string)$packageId);
    if (mb_strlen($normalized) > 255
        || !preg_match('/^[A-Za-z][A-Za-z0-9_]*(?:\.[A-Za-z][A-Za-z0-9_]*)+$/D', $normalized)
    ) {
        return '';
    }

    return $normalized;
}

function appmarketNormalizeVersionName(?string $versionName): string
{
    $normalized = trim((string)$versionName);
    if ($normalized === '' || mb_strlen($normalized) > 100 || preg_match('/[\x00-\x1F\x7F]/u', $normalized)) {
        return '';
    }

    return $normalized;
}

function appmarketNormalizeVersionCode(mixed $versionCode): ?int
{
    $normalized = filter_var($versionCode, FILTER_VALIDATE_INT, [
        'options' => [
            'min_range' => 1,
            'max_range' => PHP_INT_MAX,
        ],
    ]);

    return $normalized === false ? null : (int)$normalized;
}

/**
 * @return array{
 *     priority:string,
 *     required_below_version_code:?int,
 *     channel:string,
 *     rollout_percentage:int,
 *     priority_error:string,
 *     required_below_error:string,
 *     channel_error:string,
 *     rollout_error:string,
 *     errors:list<string>
 * }
 */
function appmarketNormalizeReleasePolicy(
    mixed $priority,
    mixed $requiredBelowVersionCode,
    int $releaseVersionCode,
    mixed $channel = 'stable',
    mixed $rolloutPercentage = 100
): array {
    $rawPriority = trim((string)$priority);
    $normalizedPriority = appmarketNormalizeUpdatePriority($rawPriority);
    $errors = [];
    $priorityError = '';
    if ($rawPriority !== '' && !array_key_exists($rawPriority, appmarketUpdatePriorityDefinitions())) {
        $priorityError = 'Vyberte podporovanou naléhavost aktualizace.';
        $errors[] = $priorityError;
    }

    $requiredVersion = null;
    $requiredBelowError = '';
    $rawRequiredVersion = trim((string)$requiredBelowVersionCode);
    if ($rawRequiredVersion !== '') {
        $requiredVersion = appmarketNormalizeVersionCode($rawRequiredVersion);
        if ($requiredVersion === null || $requiredVersion > $releaseVersionCode) {
            $requiredBelowError = 'Hranice povinné aktualizace musí být kladný versionCode nejvýše rovný nové verzi.';
            $errors[] = $requiredBelowError;
            $requiredVersion = null;
        }
    }

    $rawChannel = strtolower(trim((string)$channel));
    $normalizedChannel = appmarketNormalizeReleaseChannel($rawChannel);
    $channelError = '';
    if ($rawChannel === '' || !array_key_exists($rawChannel, appmarketReleaseChannelDefinitions())) {
        $channelError = 'Vyberte podporovaný distribuční kanál.';
        $errors[] = $channelError;
    }

    $normalizedRollout = appmarketNormalizeRolloutPercentage($rolloutPercentage);
    $rolloutError = '';
    if ($normalizedRollout === null) {
        $rolloutError = 'Postupné nasazení musí být celé číslo od 0 do 100 procent.';
        $errors[] = $rolloutError;
        $normalizedRollout = 100;
    }

    return [
        'priority' => $normalizedPriority,
        'required_below_version_code' => $requiredVersion,
        'channel' => $normalizedChannel,
        'rollout_percentage' => $normalizedRollout,
        'priority_error' => $priorityError,
        'required_below_error' => $requiredBelowError,
        'channel_error' => $channelError,
        'rollout_error' => $rolloutError,
        'errors' => $errors,
    ];
}

/**
 * @param array<string,mixed> $release
 */
function appmarketReleaseUpdateRequired(array $release, int $currentVersionCode): bool
{
    $requiredBelow = appmarketNormalizeVersionCode($release['required_below_version_code'] ?? null);
    return $requiredBelow !== null
        && $currentVersionCode > 0
        && $currentVersionCode < $requiredBelow
        && (int)($release['version_code'] ?? 0) > $currentVersionCode;
}

function appmarketNormalizeSdkLevel(mixed $sdkLevel): ?int
{
    if ($sdkLevel === null || $sdkLevel === '') {
        return null;
    }

    $normalized = filter_var($sdkLevel, FILTER_VALIDATE_INT, [
        'options' => [
            'min_range' => 1,
            'max_range' => 1000,
        ],
    ]);

    return $normalized === false ? null : (int)$normalized;
}

function appmarketNormalizeDateTime(?string $value): ?string
{
    $normalized = trim((string)$value);
    if ($normalized === '') {
        return null;
    }

    try {
        return (new DateTimeImmutable($normalized))->format('Y-m-d H:i:s');
    } catch (Throwable $e) {
        return null;
    }
}

function appmarketNormalizeJsonMetadata(mixed $value): string
{
    if (is_array($value)) {
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return is_string($encoded) ? $encoded : '[]';
    }

    $normalized = trim((string)$value);
    if ($normalized === '') {
        return '[]';
    }

    try {
        $decoded = json_decode($normalized, true, 64, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        return '[]';
    }

    if (!is_array($decoded)) {
        return '[]';
    }

    $encoded = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return is_string($encoded) ? $encoded : '[]';
}

function appmarketNormalizeSha256(?string $hash): string
{
    $normalized = strtolower(preg_replace('/[^a-fA-F0-9]/', '', (string)$hash) ?? '');
    return preg_match('/^[a-f0-9]{64}$/D', $normalized) ? $normalized : '';
}

function appmarketNormalizeCertificateFingerprint(?string $fingerprint): string
{
    return appmarketNormalizeSha256($fingerprint);
}

function appmarketAppSlug(?string $value): string
{
    return slugify((string)$value);
}

function appmarketCatalogSlug(mixed $value): string
{
    return is_string($value) && strlen($value) <= 150
        && preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/i', $value) === 1
        ? strtolower($value) : '';
}

function appmarketCatalogVersionCode(mixed $value): ?int
{
    return is_string($value) && ctype_digit($value) ? appmarketNormalizeVersionCode($value) : null;
}

function uniqueAppmarketAppSlug(PDO $pdo, string $candidate, ?int $excludeId = null): string
{
    $base = appmarketAppSlug($candidate);
    if ($base === '') {
        $base = 'aplikace';
    }

    $slug = $base;
    $suffix = 2;
    while (true) {
        $sql = 'SELECT id FROM cms_appmarket_apps WHERE slug = ?';
        $params = [$slug];
        if ($excludeId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }
        $sql .= ' LIMIT 1';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        if (!$stmt->fetch()) {
            return $slug;
        }

        $slug = $base . '-' . $suffix;
        $suffix++;
    }
}

function appmarketPrivateApkDirectory(): string
{
    return koraStoragePath('appmarket/apks');
}

function appmarketPrivateStorageIsSafe(): bool
{
    $webRoot = realpath(dirname(__DIR__));
    if (!is_string($webRoot) || !koraEnsureDirectory(koraStorageDirectory(), 0750)) {
        return false;
    }

    $storageRoot = realpath(koraStorageDirectory());
    if (!is_string($storageRoot)) {
        return false;
    }

    $normalize = static function (string $path): string {
        $normalized = rtrim(str_replace('\\', '/', $path), '/');
        return PHP_OS_FAMILY === 'Windows' ? strtolower($normalized) : $normalized;
    };
    $normalizedWebRoot = $normalize($webRoot);
    $normalizedStorageRoot = $normalize($storageRoot);

    return $normalizedStorageRoot !== $normalizedWebRoot
        && !str_starts_with($normalizedStorageRoot . '/', $normalizedWebRoot . '/');
}

function appmarketApkStorageName(?string $sha256): string
{
    $normalized = appmarketNormalizeSha256($sha256);
    return $normalized === '' ? '' : $normalized . '.apk';
}

function appmarketPrivateApkPath(?string $storageName): string
{
    $normalized = strtolower(trim((string)$storageName));
    if (!preg_match('/^[a-f0-9]{64}\.apk$/D', $normalized)) {
        return '';
    }

    return appmarketPrivateApkDirectory() . DIRECTORY_SEPARATOR . $normalized;
}

function appmarketHashPublishToken(string $token): string
{
    return hash('sha256', $token);
}

/**
 * @return array{token:string,prefix:string,hash:string}
 */
function appmarketGeneratePublishToken(): array
{
    $random = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $token = 'kam_' . $random;

    return [
        'token' => $token,
        'prefix' => substr($token, 0, 12),
        'hash' => appmarketHashPublishToken($token),
    ];
}

function appmarketAttestationAlgorithm(): string
{
    return 'rsa-sha256';
}

function appmarketAttestationOpenSslAvailable(): bool
{
    return function_exists('openssl_pkey_get_public')
        && function_exists('openssl_pkey_get_details')
        && function_exists('openssl_verify')
        && defined('OPENSSL_ALGO_SHA256')
        && defined('OPENSSL_KEYTYPE_RSA');
}

function appmarketNormalizeAttestationPublicKey(?string $publicKey): string
{
    $normalized = trim((string)$publicKey);
    if ($normalized === ''
        || strlen($normalized) > appmarketAttestationPublicKeyMaxBytes()
        || !appmarketAttestationOpenSslAvailable()
    ) {
        return '';
    }

    $key = openssl_pkey_get_public($normalized);
    if ($key === false) {
        return '';
    }
    $details = openssl_pkey_get_details($key);
    if (!is_array($details)
        || (int)($details['type'] ?? -1) !== OPENSSL_KEYTYPE_RSA
        || (int)($details['bits'] ?? 0) < 3072
        || !is_string($details['key'] ?? null)
    ) {
        return '';
    }

    return trim($details['key']) . "\n";
}

function appmarketAttestationKeyFingerprint(?string $publicKey): string
{
    $normalized = appmarketNormalizeAttestationPublicKey($publicKey);
    if ($normalized === '') {
        return '';
    }

    $base64 = preg_replace(
        '/-----BEGIN PUBLIC KEY-----|-----END PUBLIC KEY-----|\s+/',
        '',
        $normalized
    );
    $der = is_string($base64) ? base64_decode($base64, true) : false;

    return is_string($der) && $der !== '' ? hash('sha256', $der) : '';
}

function appmarketNormalizeAttestationSignature(?string $signature): string
{
    $normalized = preg_replace('/\s+/', '', trim((string)$signature));
    if (!is_string($normalized) || $normalized === '') {
        return '';
    }
    $decoded = base64_decode($normalized, true);
    if (!is_string($decoded)
        || $decoded === ''
        || strlen($decoded) > appmarketAttestationSignatureMaxBytes()
    ) {
        return '';
    }

    return base64_encode($decoded);
}

function appmarketAttestationMessage(string $manifestJson): string
{
    return "KORA-APPMARKET-ATTESTATION-V1\n" . $manifestJson;
}

function appmarketReleaseNotesSha256(string $releaseNotes): string
{
    return hash('sha256', appmarketNormalizeReleaseNotes($releaseNotes));
}

function appmarketAttestationIssuedAtValid(?string $issuedAt, ?int $now = null): bool
{
    $timestamp = strtotime(trim((string)$issuedAt));
    $currentTime = $now ?? time();
    if ($timestamp === false || $timestamp > $currentTime + 300) {
        return false;
    }

    return $timestamp >= $currentTime - appmarketAttestationMaxAgeSeconds();
}

/**
 * @return list<string>
 */
function appmarketNormalizeTokenScopes(?string $scopes): array
{
    $allowed = ['release:create'];
    $normalized = [];
    foreach (preg_split('/[\s,]+/', trim((string)$scopes)) ?: [] as $scope) {
        if (in_array($scope, $allowed, true) && !in_array($scope, $normalized, true)) {
            $normalized[] = $scope;
        }
    }

    return $normalized;
}

function appmarketTokenScopesValue(?string $scopes): string
{
    return implode(',', appmarketNormalizeTokenScopes($scopes));
}

function appmarketReleaseVersionIsNewer(int $candidateVersionCode, ?int $latestVersionCode): bool
{
    return $candidateVersionCode > 0
        && ($latestVersionCode === null || $candidateVersionCode > $latestVersionCode);
}

function appmarketNormalizeHttpUrl(?string $value): string
{
    $normalized = trim((string)$value);
    if ($normalized === '' || mb_strlen($normalized) > 500
        || preg_match('/[\s\p{Cc}\\\\]/u', $normalized) !== 0) {
        return '';
    }

    if (!preg_match('~^https?://~i', $normalized)) {
        return '';
    }

    $parts = parse_url($normalized);
    if (!is_array($parts)
        || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)
        || trim((string)($parts['host'] ?? '')) === ''
        || isset($parts['user'])
        || isset($parts['pass'])
    ) {
        return '';
    }

    return $normalized;
}

/**
 * @param array<string,mixed>|string $app
 */
function appmarketAppPath(array|string $app): string
{
    $slug = is_array($app) ? (string)($app['slug'] ?? '') : $app;
    $normalized = appmarketAppSlug($slug);
    return BASE_URL . '/aplikace/' . rawurlencode($normalized);
}

/**
 * @param array<string,mixed>|string $app
 */
function appmarketAppUrl(array|string $app): string
{
    return siteUrl(substr(appmarketAppPath($app), strlen(BASE_URL)));
}

/**
 * @param array<string,mixed>|string $app
 */
function appmarketReleasePath(array|string $app, int $versionCode): string
{
    return appmarketAppPath($app) . '/verze/' . max(1, $versionCode);
}

/** @param array<string,mixed>|string $app */
function appmarketReleaseUrl(array|string $app, int $versionCode): string
{
    return siteUrl(substr(appmarketReleasePath($app, $versionCode), strlen(BASE_URL)));
}

/**
 * @param array<string,mixed>|string $app
 */
function appmarketDownloadPath(array|string $app, int $versionCode): string
{
    return appmarketAppPath($app) . '/stahnout/' . max(1, $versionCode);
}

function appmarketUpdateApiPath(): string
{
    return BASE_URL . '/api/appmarket/v1/update';
}

function appmarketUpdateApiV2Path(): string
{
    return BASE_URL . '/api/appmarket/v2/update';
}

function appmarketUpdateApiV3Path(): string
{
    return BASE_URL . '/api/appmarket/v3/update';
}

function appmarketPublishApiPath(): string
{
    return BASE_URL . '/api/appmarket/v1/releases';
}

function appmarketAppPublicVisibilitySql(string $alias = 'a'): string
{
    $prefix = $alias !== '' ? $alias . '.' : '';
    return $prefix . "status = 'published'";
}

function appmarketReleasePublicVisibilitySql(string $alias = 'r'): string
{
    $prefix = $alias !== '' ? $alias . '.' : '';
    return $prefix . "status = 'published' AND (("
        . $prefix . "metadata_source = 'manual'"
        . ' AND ' . $prefix . "file_storage_name <> ''"
        . ' AND ' . $prefix . 'file_size > 0'
        . ' AND ' . $prefix . "file_sha256 <> ''"
        . ') OR (' . appmarketLegacyArtifactVisibilitySql($alias) . '))';
}

function appmarketLegacyArtifactVisibilitySql(string $alias = 'r'): string
{
    $prefix = $alias !== '' ? $alias . '.' : '';
    return $prefix . "metadata_source IN ('apk','publisher_attestation')"
        . ' AND ' . $prefix . "apk_storage_name <> ''"
        . ' AND ' . $prefix . 'apk_size > 0'
        . ' AND ' . $prefix . "apk_sha256 <> ''"
        . ' AND EXISTS ('
        . 'SELECT 1 FROM cms_appmarket_certificates appmarket_certificate '
        . 'WHERE appmarket_certificate.id = ' . $prefix . 'certificate_id '
        . 'AND appmarket_certificate.app_id = ' . $prefix . 'app_id '
        . 'AND appmarket_certificate.is_active = 1 '
        . 'AND appmarket_certificate.fingerprint_sha256 = '
        . $prefix . 'certificate_fingerprint_sha256'
        . ')';
}

function appmarketReleaseLegacyUpdateVisibilitySql(string $alias = 'r'): string
{
    $prefix = $alias !== '' ? $alias . '.' : '';
    return appmarketReleasePublicVisibilitySql($alias)
        . ' AND ' . appmarketLegacyArtifactVisibilitySql($alias)
        . ' AND ' . $prefix . "release_channel = 'stable'"
        . ' AND ' . $prefix . 'rollout_percentage = 100';
}

function appmarketDownloadCountLabel(int $count): string
{
    $count = max(0, $count);
    if ($count === 1) {
        return 'Staženo 1krát';
    }

    return 'Staženo ' . number_format($count, 0, ',', "\u{00a0}") . 'krát';
}

/**
 * @param array<string,mixed> $release
 * @return array<string,mixed>
 */
function appmarketHydrateReleasePresentation(array $release): array
{
    $release['version_code'] = max(0, (int)($release['version_code'] ?? 0));
    $release['version_name'] = appmarketNormalizeVersionName((string)($release['version_name'] ?? ''));
    $release['min_sdk'] = appmarketNormalizeSdkLevel($release['min_sdk'] ?? null);
    $release['target_sdk'] = appmarketNormalizeSdkLevel($release['target_sdk'] ?? null);
    $release['apk_size'] = max(0, (int)($release['apk_size'] ?? 0));
    $release['apk_sha256'] = appmarketNormalizeSha256((string)($release['apk_sha256'] ?? ''));
    $release['certificate_fingerprint_sha256'] = appmarketNormalizeCertificateFingerprint(
        (string)($release['certificate_fingerprint_sha256'] ?? '')
    );
    $release['download_count'] = max(0, (int)($release['download_count'] ?? 0));
    $release['download_count_label'] = appmarketDownloadCountLabel($release['download_count']);
    $release['status'] = appmarketNormalizeReleaseStatus((string)($release['status'] ?? ''));
    $release['update_priority'] = appmarketNormalizeUpdatePriority(
        (string)($release['update_priority'] ?? '')
    );
    $release['update_priority_label'] = appmarketUpdatePriorityDefinitions()[$release['update_priority']];
    $release['required_below_version_code'] = appmarketNormalizeVersionCode(
        $release['required_below_version_code'] ?? null
    );
    $release['release_channel'] = appmarketNormalizeReleaseChannel(
        (string)($release['release_channel'] ?? 'stable')
    );
    $release['release_channel_label'] = appmarketReleaseChannelDefinitions()[$release['release_channel']];
    $release['rollout_percentage'] = appmarketNormalizeRolloutPercentage(
        $release['rollout_percentage'] ?? 100
    ) ?? 100;
    $release['rollout_label'] = $release['rollout_percentage'] === 0
        ? 'Distribuce aktualizace pozastavena'
        : 'Nasazení pro ' . $release['rollout_percentage'] . ' % anonymních kohort';
    $release['supported_abis_known'] = array_key_exists('supported_abis_json', $release)
        && $release['supported_abis_json'] !== null;
    $release['supported_abis'] = $release['supported_abis_known']
        ? appmarketNormalizeSupportedAbis($release['supported_abis_json'])
        : [];
    $release['supported_abis_label'] = !$release['supported_abis_known']
        ? 'Nezjištěno u staršího vydání'
        : ($release['supported_abis'] === []
            ? 'Univerzální APK bez nativního ABI omezení'
            : implode(', ', array_map('appmarketSupportedAbiLabel', $release['supported_abis'])));
    $release['has_apk'] = appmarketPrivateApkPath((string)($release['apk_storage_name'] ?? '')) !== '';
    $release['release_notes_plain'] = trim(strip_tags((string)($release['release_notes'] ?? '')));
    $release['published_at_label'] = '';
    if (trim((string)($release['published_at'] ?? '')) !== '') {
        $release['published_at_label'] = formatCzechDate((string)$release['published_at']);
    }

    $manual = ($release['metadata_source'] ?? '') === 'manual';
    $release['platform'] = appmarketNormalizePlatform((string)($release['platform'] ?? 'android'));
    $release['platform_label'] = appmarketPlatformDefinitions()[$release['platform']] ?? '';
    $release['system_requirements'] = trim((string)($release['system_requirements'] ?? ''));
    $release['file_size'] = $manual ? max(0, (int)($release['file_size'] ?? 0)) : $release['apk_size'];
    $release['file_sha256'] = $manual
        ? appmarketNormalizeSha256((string)($release['file_sha256'] ?? '')) : $release['apk_sha256'];
    $release['file_extension'] = $manual ? (string)($release['file_extension'] ?? '') : 'apk';
    $release['file_original_name'] = $manual
        ? (string)($release['file_original_name'] ?? '') : (string)($release['apk_original_name'] ?? '');
    return $release;
}

/**
 * @param array<string,mixed> $app
 * @return array<string,mixed>
 */
function appmarketHydrateAppPresentation(array $app): array
{
    $app['id'] = max(0, (int)($app['id'] ?? 0));
    $app['slug'] = appmarketAppSlug((string)($app['slug'] ?? ''));
    $app['package_id'] = appmarketNormalizePackageId((string)($app['package_id'] ?? ''));
    $app['status'] = appmarketNormalizeAppStatus((string)($app['status'] ?? ''));
    $app['is_featured'] = (int)($app['is_featured'] ?? 0) === 1 ? 1 : 0;
    $app['short_description'] = trim((string)($app['short_description'] ?? ''));
    $app['description'] = (string)($app['description'] ?? '');
    $app['website_url'] = appmarketNormalizeHttpUrl((string)($app['website_url'] ?? ''));
    $app['support_url'] = appmarketNormalizeHttpUrl((string)($app['support_url'] ?? ''));
    $app['privacy_url'] = appmarketNormalizeHttpUrl((string)($app['privacy_url'] ?? ''));
    $app['icon_url'] = '';
    $app['icon_alt'] = trim((string)($app['icon_alt_text'] ?? ''));

    if ((int)($app['icon_media_id'] ?? 0) > 0
        && trim((string)($app['icon_filename'] ?? '')) !== ''
        && trim((string)($app['icon_mime_type'] ?? '')) !== ''
    ) {
        $media = [
            'id' => (int)$app['icon_media_id'],
            'filename' => (string)$app['icon_filename'],
            'file_size' => $app['icon_file_size'] ?? 0,
            'original_name' => (string)($app['icon_original_name'] ?? ''),
            'mime_type' => (string)$app['icon_mime_type'],
            'visibility' => (string)($app['icon_visibility'] ?? 'private'),
            'alt_text' => (string)($app['icon_alt_text'] ?? ''),
        ];
        if (mediaPublicImageAvailable($media)) {
            $app['icon_url'] = mediaFileUrl($media);
            if ($app['icon_alt'] === '') {
                $app['icon_alt'] = 'Ikona aplikace ' . trim((string)($app['name'] ?? ''));
            }
        }
    }

    return $app;
}

/**
 * @param array<string,mixed>|string|null $releaseOrPermissions
 * @return list<string>
 */
function appmarketReleasePermissions(array|string|null $releaseOrPermissions): array
{
    $rawPermissions = is_array($releaseOrPermissions)
        ? ($releaseOrPermissions['permissions_json'] ?? [])
        : $releaseOrPermissions;
    if (is_string($rawPermissions)) {
        try {
            $decoded = json_decode($rawPermissions, true, 32, JSON_THROW_ON_ERROR);
            $rawPermissions = is_array($decoded) ? $decoded : [];
        } catch (JsonException $e) {
            $rawPermissions = [];
        }
    }

    $permissions = [];
    foreach (is_array($rawPermissions) ? $rawPermissions : [] as $permission) {
        $normalized = trim((string)$permission);
        if ($normalized !== ''
            && preg_match('/\A[a-zA-Z0-9._-]{1,255}\z/', $normalized) === 1
        ) {
            $permissions[$normalized] = true;
        }
    }
    $result = array_keys($permissions);
    sort($result);
    return $result;
}

/**
 * @param array<string,mixed>|string|null $fromRelease
 * @param array<string,mixed>|string|null $toRelease
 * @return array{added:list<string>,removed:list<string>}
 */
function appmarketPermissionDiff(
    array|string|null $fromRelease,
    array|string|null $toRelease
): array {
    $fromPermissions = appmarketReleasePermissions($fromRelease);
    $toPermissions = appmarketReleasePermissions($toRelease);

    return [
        'added' => array_values(array_diff($toPermissions, $fromPermissions)),
        'removed' => array_values(array_diff($fromPermissions, $toPermissions)),
    ];
}

/**
 * @param array<string,mixed>|string|null $releaseOrAbis
 * @return list<string>
 */
function appmarketReleaseSupportedAbis(array|string|null $releaseOrAbis): array
{
    $rawAbis = is_array($releaseOrAbis)
        ? ($releaseOrAbis['supported_abis_json'] ?? $releaseOrAbis['supported_abis'] ?? [])
        : $releaseOrAbis;
    return appmarketNormalizeSupportedAbis($rawAbis);
}

/**
 * @param array<string,mixed> $release
 */
function appmarketReleaseAbiMetadataKnown(array $release): bool
{
    if (array_key_exists('supported_abis_known', $release)) {
        return (bool)$release['supported_abis_known'];
    }

    return (array_key_exists('supported_abis_json', $release)
            && $release['supported_abis_json'] !== null)
        || array_key_exists('supported_abis', $release);
}

/**
 * @param array<string,mixed> $release
 */
function appmarketReleaseSupportsAbi(array $release, string $deviceAbi): bool
{
    if (!appmarketReleaseAbiMetadataKnown($release)) {
        return false;
    }

    $supportedAbis = appmarketReleaseSupportedAbis($release);
    if ($supportedAbis === []) {
        return true;
    }

    $normalizedDeviceAbi = appmarketNormalizeAbi($deviceAbi);
    return $normalizedDeviceAbi !== '' && in_array($normalizedDeviceAbi, $supportedAbis, true);
}

/**
 * @param array<string,mixed> $release
 */
function appmarketReleaseRolloutEligible(array $release, ?int $rolloutBucket): bool
{
    $percentage = appmarketNormalizeRolloutPercentage($release['rollout_percentage'] ?? 100) ?? 100;
    if ($percentage <= 0) {
        return false;
    }
    if ($percentage >= 100) {
        return true;
    }

    return $rolloutBucket !== null && $rolloutBucket < $percentage;
}

/**
 * @param array<string,mixed> $release
 */
function appmarketReleaseChannelEligible(array $release, string $requestedChannel): bool
{
    $requested = appmarketNormalizeReleaseChannel($requestedChannel);
    $releaseChannel = appmarketNormalizeReleaseChannel((string)($release['release_channel'] ?? 'stable'));
    return $requested === 'beta'
        ? in_array($releaseChannel, ['stable', 'beta'], true)
        : $releaseChannel === 'stable';
}

/**
 * @return array<string,mixed>|null
 */
function appmarketFindApp(PDO $pdo, int $appId): ?array
{
    if ($appId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare('SELECT * FROM cms_appmarket_apps WHERE id = ? LIMIT 1');
    $stmt->execute([$appId]);
    $row = $stmt->fetch();
    return is_array($row) ? $row : null;
}

/**
 * @return array<string,mixed>|null
 */
function appmarketFindPublicAppBySlug(PDO $pdo, string $slug): ?array
{
    $normalized = appmarketCatalogSlug($slug);
    if ($normalized === '') {
        return null;
    }

    $stmt = $pdo->prepare(
        "SELECT a.*,
                m.filename AS icon_filename,
                m.file_size AS icon_file_size,
                m.original_name AS icon_original_name,
                m.mime_type AS icon_mime_type,
                m.visibility AS icon_visibility,
                m.alt_text AS icon_alt_text
         FROM cms_appmarket_apps a
         LEFT JOIN cms_media m ON m.id = a.icon_media_id
         WHERE a.slug = ?
           AND " . appmarketAppPublicVisibilitySql('a') . "
           AND EXISTS (
             SELECT 1
             FROM cms_appmarket_releases r
             WHERE r.app_id = a.id
               AND " . appmarketReleasePublicVisibilitySql('r') . "
           )
         LIMIT 1"
    );
    $stmt->execute([$normalized]);
    $row = $stmt->fetch();
    if (!is_array($row) || appmarketCatalogSlug($row['slug']) !== $normalized || trim((string)$row['name']) === '') {
        return null;
    }
    return appmarketHydrateAppPresentation($row);
}

/**
 * @return array<string,mixed>|null
 */
function appmarketLatestPublishedRelease(PDO $pdo, int $appId, ?int $greaterThanVersionCode = null): ?array
{
    if ($appId <= 0) {
        return null;
    }

    $sql = "SELECT r.*
            FROM cms_appmarket_releases r
            WHERE r.app_id = ?
              AND " . appmarketReleasePublicVisibilitySql('r');
    $params = [$appId];
    if ($greaterThanVersionCode !== null) {
        $sql .= ' AND r.version_code > ?';
        $params[] = max(0, $greaterThanVersionCode);
    }
    $sql .= ' ORDER BY r.version_code DESC, r.id DESC LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return is_array($row) ? appmarketHydrateReleasePresentation($row) : null;
}

/**
 * @return array<string,mixed>|null
 */
function appmarketLatestPublishedReleaseForChannel(
    PDO $pdo,
    int $appId,
    string $channel
): ?array {
    if ($appId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare(
        "SELECT r.*
         FROM cms_appmarket_releases r
         WHERE r.app_id = ?
           AND r.release_channel = ?
           AND " . appmarketReleasePublicVisibilitySql('r') . "
         ORDER BY r.version_code DESC, r.id DESC
         LIMIT 1"
    );
    $stmt->execute([$appId, appmarketNormalizeReleaseChannel($channel)]);
    $row = $stmt->fetch();
    return is_array($row) ? appmarketHydrateReleasePresentation($row) : null;
}

/**
 * @return array<string,mixed>|null
 */
function appmarketPreferredPublicRelease(PDO $pdo, int $appId): ?array
{
    return appmarketLatestPublishedReleaseForChannel($pdo, $appId, 'stable')
        ?? appmarketLatestPublishedReleaseForChannel($pdo, $appId, 'beta');
}

/**
 * @return array<string,mixed>|null
 */
function appmarketLatestLegacyUpdateRelease(
    PDO $pdo,
    int $appId,
    ?int $greaterThanVersionCode = null
): ?array {
    if ($appId <= 0) {
        return null;
    }

    $sql = "SELECT r.*
            FROM cms_appmarket_releases r
            WHERE r.app_id = ?
              AND " . appmarketReleaseLegacyUpdateVisibilitySql('r');
    $params = [$appId];
    if ($greaterThanVersionCode !== null) {
        $sql .= ' AND r.version_code > ?';
        $params[] = max(0, $greaterThanVersionCode);
    }
    $sql .= ' ORDER BY r.version_code DESC, r.id DESC LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return is_array($row) ? appmarketHydrateReleasePresentation($row) : null;
}

/**
 * @return array<string,mixed>|null
 */
function appmarketLatestCompatiblePublishedRelease(
    PDO $pdo,
    int $appId,
    int $sdkLevel,
    ?int $greaterThanVersionCode = null
): ?array {
    if ($appId <= 0 || appmarketNormalizeSdkLevel($sdkLevel) === null) {
        return null;
    }

    $sql = "SELECT r.*
            FROM cms_appmarket_releases r
            WHERE r.app_id = ?
              AND " . appmarketReleaseLegacyUpdateVisibilitySql('r') . '
              AND (r.min_sdk IS NULL OR r.min_sdk <= ?)';
    $params = [$appId, $sdkLevel];
    if ($greaterThanVersionCode !== null) {
        $sql .= ' AND r.version_code > ?';
        $params[] = max(0, $greaterThanVersionCode);
    }
    $sql .= ' ORDER BY r.version_code DESC, r.id DESC LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return is_array($row) ? appmarketHydrateReleasePresentation($row) : null;
}

/**
 * @return array<string,mixed>|null
 */
function appmarketLatestV3UpdateRelease(
    PDO $pdo,
    int $appId,
    int $sdkLevel,
    int $greaterThanVersionCode,
    string $channel,
    string $deviceAbi,
    ?int $rolloutBucket
): ?array {
    if ($appId <= 0
        || appmarketNormalizeSdkLevel($sdkLevel) === null
        || $greaterThanVersionCode < 0
    ) {
        return null;
    }

    $requestedChannel = appmarketNormalizeReleaseChannel($channel);
    $stmt = $pdo->prepare(
        "SELECT r.*
         FROM cms_appmarket_releases r
         WHERE r.app_id = ?
           AND r.version_code > ?
           AND " . appmarketReleasePublicVisibilitySql('r') . "
           AND " . appmarketLegacyArtifactVisibilitySql('r') . "
           AND (r.min_sdk IS NULL OR r.min_sdk <= ?)
           AND r.rollout_percentage > 0
           AND r.release_channel IN ('stable','beta')
         ORDER BY r.version_code DESC, r.id DESC"
    );
    $stmt->execute([$appId, $greaterThanVersionCode, $sdkLevel]);
    foreach ($stmt->fetchAll() as $row) {
        if (!is_array($row)) {
            continue;
        }
        $release = appmarketHydrateReleasePresentation($row);
        if (!appmarketReleaseChannelEligible($release, $requestedChannel)
            || !appmarketReleaseRolloutEligible($release, $rolloutBucket)
            || !appmarketReleaseSupportsAbi($release, $deviceAbi)
        ) {
            continue;
        }

        return $release;
    }

    return null;
}

/**
 * @return array<string,mixed>|null
 */
function appmarketFindPublishedReleaseByVersionCode(
    PDO $pdo,
    int $appId,
    int $versionCode
): ?array {
    if ($appId <= 0 || $versionCode <= 0) {
        return null;
    }

    $stmt = $pdo->prepare(
        "SELECT r.*
         FROM cms_appmarket_releases r
         WHERE r.app_id = ?
           AND r.version_code = ?
           AND " . appmarketReleasePublicVisibilitySql('r') . '
         LIMIT 1'
    );
    $stmt->execute([$appId, $versionCode]);
    $row = $stmt->fetch();
    return is_array($row) ? appmarketHydrateReleasePresentation($row) : null;
}

/**
 * @return array<string,mixed>|null
 */
function appmarketPreviousPublishedRelease(
    PDO $pdo,
    int $appId,
    int $beforeVersionCode
): ?array {
    if ($appId <= 0 || $beforeVersionCode <= 0) {
        return null;
    }

    $stmt = $pdo->prepare(
        "SELECT r.*
         FROM cms_appmarket_releases r
         WHERE r.app_id = ?
           AND r.version_code < ?
           AND " . appmarketReleasePublicVisibilitySql('r') . '
         ORDER BY r.version_code DESC, r.id DESC
         LIMIT 1'
    );
    $stmt->execute([$appId, $beforeVersionCode]);
    $row = $stmt->fetch();
    return is_array($row) ? appmarketHydrateReleasePresentation($row) : null;
}

function appmarketLatestVersionCode(PDO $pdo, int $appId, bool $publishedOnly = false): ?int
{
    if ($appId <= 0) {
        return null;
    }

    $sql = 'SELECT MAX(version_code) FROM cms_appmarket_releases WHERE app_id = ?';
    if ($publishedOnly) {
        $sql .= " AND status = 'published'";
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$appId]);
    $value = $stmt->fetchColumn();
    return $value === null || $value === false ? null : (int)$value;
}

/**
 * @return array<string,mixed>|null
 */
function appmarketFindRelease(PDO $pdo, int $releaseId): ?array
{
    if ($releaseId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare(
        "SELECT r.*, a.name AS app_name, a.slug AS app_slug, a.package_id AS app_package_id,
                a.status AS app_status, c.is_active AS certificate_is_active
         FROM cms_appmarket_releases r
         INNER JOIN cms_appmarket_apps a ON a.id = r.app_id
         LEFT JOIN cms_appmarket_certificates c ON c.id = r.certificate_id
         WHERE r.id = ?
         LIMIT 1"
    );
    $stmt->execute([$releaseId]);
    $row = $stmt->fetch();
    return is_array($row) ? appmarketHydrateReleasePresentation($row) : null;
}

/**
 * @return array<string,mixed>|null
 */
function appmarketFindPublicRelease(PDO $pdo, int $appId, int $versionCode): ?array
{
    if ($appId <= 0 || $versionCode <= 0) {
        return null;
    }

    $stmt = $pdo->prepare(
        "SELECT r.*
         FROM cms_appmarket_releases r
         WHERE r.app_id = ?
           AND r.version_code = ?
           AND " . appmarketReleasePublicVisibilitySql('r') . "
         LIMIT 1"
    );
    $stmt->execute([$appId, $versionCode]);
    $row = $stmt->fetch();
    return is_array($row) ? appmarketCatalogRelease($row) : null;
}

/**
 * @param array<string,mixed> $release
 * @return list<string>
 */
function appmarketReleasePublicationIssues(PDO $pdo, array $release): array
{
    if (($release['metadata_source'] ?? '') === 'manual') {
        return appmarketCatalogPublicationIssues($release);
    }
    $issues = [];
    if (appmarketNormalizePackageId((string)($release['package_id_snapshot'] ?? '')) === ''
        || (string)($release['package_id_snapshot'] ?? '') !== (string)($release['app_package_id'] ?? '')
    ) {
        $issues[] = 'Balíček APK neodpovídá aplikaci.';
    }
    if (appmarketNormalizeVersionCode($release['version_code'] ?? null) === null) {
        $issues[] = 'Vydání nemá platný versionCode.';
    }
    $path = appmarketPrivateApkPath((string)($release['apk_storage_name'] ?? ''));
    $fileReady = true;
    if ($path === '' || !is_file($path) || !is_readable($path)) {
        $issues[] = 'Soukromě uložený APK soubor není dostupný.';
        $fileReady = false;
    } elseif (filesize($path) !== (int)($release['apk_size'] ?? 0)) {
        $issues[] = 'Velikost uloženého APK nesouhlasí.';
        $fileReady = false;
    } elseif (appmarketNormalizeSha256((string)hash_file('sha256', $path))
        !== appmarketNormalizeSha256((string)($release['apk_sha256'] ?? ''))
    ) {
        $issues[] = 'Kontrolní součet uloženého APK nesouhlasí.';
        $fileReady = false;
    }

    $storedAnalysis = json_decode((string)($release['analysis_json'] ?? ''), true);
    $metadataSource = (string)($release['metadata_source'] ?? '');
    $compareMetadata = static function (array $metadata, string $prefix) use ($release): array {
        $comparisonIssues = [];
        foreach ([
            'package_id' => ['release_key' => 'package_id_snapshot', 'label' => 'applicationId', 'integer' => false],
            'version_code' => ['release_key' => 'version_code', 'label' => 'versionCode', 'integer' => true],
            'version_name' => ['release_key' => 'version_name', 'label' => 'versionName', 'integer' => false],
            'certificate_sha256' => [
                'release_key' => 'certificate_fingerprint_sha256',
                'label' => 'podpisový certifikát',
                'integer' => false,
            ],
            'apk_sha256' => ['release_key' => 'apk_sha256', 'label' => 'SHA-256 APK', 'integer' => false],
        ] as $metadataKey => $definition) {
            $actual = !empty($definition['integer'])
                ? (int)($metadata[$metadataKey] ?? 0)
                : (string)($metadata[$metadataKey] ?? '');
            $expected = !empty($definition['integer'])
                ? (int)($release[$definition['release_key']] ?? 0)
                : (string)($release[$definition['release_key']] ?? '');
            if ($actual !== $expected) {
                $comparisonIssues[] = $prefix . ' zjistila jiný údaj: ' . $definition['label'] . '.';
            }
        }
        $releaseAbisKnown = array_key_exists('supported_abis_json', $release)
            && $release['supported_abis_json'] !== null;
        if ($releaseAbisKnown !== (bool)($metadata['supported_abis_known'] ?? false)
            || ($releaseAbisKnown
                && appmarketNormalizeSupportedAbis($release['supported_abis_json'])
                    !== appmarketNormalizeSupportedAbis($metadata['supported_abis'] ?? []))
        ) {
            $comparisonIssues[] = $prefix . ' zjistila jiné ABI APK.';
        }

        return $comparisonIssues;
    };

    if ($metadataSource === 'apk') {
        if (!is_array($storedAnalysis) || empty($storedAnalysis['tool_verified'])) {
            $issues[] = 'Vydání nemá úplný záznam nezávislého serverového ověření APK.';
        }
        if ($fileReady) {
            $verifiedAnalysis = appmarketAnalyzeApk($path);
            if (!$verifiedAnalysis['ok']) {
                foreach ($verifiedAnalysis['errors'] as $analysisError) {
                    $issues[] = 'Opakovaná kontrola APK: ' . $analysisError;
                }
            } else {
                $issues = array_merge(
                    $issues,
                    $compareMetadata($verifiedAnalysis['metadata'], 'Opakovaná kontrola APK')
                );
            }
        }
    } elseif ($metadataSource === 'publisher_attestation') {
        $publisherTokenId = (int)($release['publisher_token_id'] ?? 0);
        if (!is_array($storedAnalysis)
            || empty($storedAnalysis['attestation_verified'])
            || $publisherTokenId <= 0
        ) {
            $issues[] = 'Vydání nemá úplný záznam kryptograficky ověřené publisher attestation.';
        } elseif ($fileReady) {
            $attestation = appmarketVerifyPublisherAttestation(
                $pdo,
                (int)($release['app_id'] ?? 0),
                (string)($storedAnalysis['manifest_json'] ?? ''),
                (string)($storedAnalysis['signature'] ?? ''),
                (string)($release['release_notes'] ?? ''),
                $path,
                $publisherTokenId,
                false
            );
            if (!$attestation['ok']) {
                foreach ($attestation['errors'] as $attestationError) {
                    $issues[] = 'Opakovaná kontrola publisher podpisu: ' . $attestationError;
                }
            } else {
                $issues = array_merge(
                    $issues,
                    $compareMetadata($attestation['metadata'], 'Podepsaný publisher manifest')
                );
            }

            if (appmarketAndroidToolsAvailable()) {
                $verifiedAnalysis = appmarketAnalyzeApk($path);
                if (!$verifiedAnalysis['ok']) {
                    foreach ($verifiedAnalysis['errors'] as $analysisError) {
                        $issues[] = 'Volitelná serverová kontrola APK: ' . $analysisError;
                    }
                } else {
                    $issues = array_merge(
                        $issues,
                        $compareMetadata($verifiedAnalysis['metadata'], 'Volitelná serverová kontrola APK')
                    );
                }
            }
        }
    } else {
        $issues[] = 'Vydání nemá podporovaný zdroj ověřených metadat.';
    }

    if ((int)($release['certificate_id'] ?? 0) <= 0
        || (int)($release['certificate_is_active'] ?? 0) !== 1
        || appmarketNormalizeCertificateFingerprint((string)($release['certificate_fingerprint_sha256'] ?? '')) === ''
    ) {
        $issues[] = 'Podpisový certifikát vydání není schválený.';
    }

    return $issues;
}

function appmarketMetadataBool(mixed $value): bool
{
    if (is_bool($value)) {
        return $value;
    }

    return in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'ano'], true);
}

/**
 * @param array<string,mixed> $metadata
 * @return array{
 *     package_id:string,
 *     version_name:string,
 *     version_code:?int,
 *     min_sdk:?int,
 *     target_sdk:?int,
 *     certificate_sha256:string,
 *     certificate_subject:string,
 *     certificate_serial:string,
 *     certificate_valid_from:?string,
 *     certificate_valid_to:?string,
 *     debuggable:bool,
 *     build_type:string,
 *     permissions:list<string>,
 *     supported_abis:list<string>,
 *     supported_abis_known:bool,
 *     apk_sha256:string
 * }
 */
function appmarketNormalizeReleaseMetadata(array $metadata): array
{
    $permissionSet = [];
    $rawPermissions = $metadata['permissions'] ?? [];
    if (is_string($rawPermissions)) {
        $rawPermissions = preg_split('/[\r\n,]+/', $rawPermissions) ?: [];
    }
    if (is_array($rawPermissions)) {
        foreach ($rawPermissions as $permission) {
            if (count($permissionSet) >= appmarketMaxPermissions()) {
                break;
            }
            $normalized = trim((string)$permission);
            if ($normalized !== ''
                && preg_match('/\A[a-zA-Z0-9._-]{1,255}\z/', $normalized) === 1
            ) {
                $permissionSet[$normalized] = true;
            }
        }
    }
    $permissions = array_keys($permissionSet);
    sort($permissions);

    $buildType = strtolower(trim((string)($metadata['build_type'] ?? 'unknown')));
    if (!in_array($buildType, ['release', 'debug', 'qa'], true)) {
        $buildType = 'unknown';
    }

    return [
        'package_id' => appmarketNormalizePackageId((string)($metadata['package_id'] ?? '')),
        'version_name' => appmarketNormalizeVersionName((string)($metadata['version_name'] ?? '')),
        'version_code' => appmarketNormalizeVersionCode($metadata['version_code'] ?? null),
        'min_sdk' => appmarketNormalizeSdkLevel($metadata['min_sdk'] ?? null),
        'target_sdk' => appmarketNormalizeSdkLevel($metadata['target_sdk'] ?? null),
        'certificate_sha256' => appmarketNormalizeCertificateFingerprint(
            (string)($metadata['certificate_sha256'] ?? $metadata['certificate_fingerprint_sha256'] ?? '')
        ),
        'certificate_subject' => mb_substr(trim((string)($metadata['certificate_subject'] ?? '')), 0, 4000),
        'certificate_serial' => mb_substr(trim((string)($metadata['certificate_serial'] ?? '')), 0, 255),
        'certificate_valid_from' => appmarketNormalizeDateTime(
            (string)($metadata['certificate_valid_from'] ?? '')
        ),
        'certificate_valid_to' => appmarketNormalizeDateTime(
            (string)($metadata['certificate_valid_to'] ?? '')
        ),
        'debuggable' => appmarketMetadataBool($metadata['debuggable'] ?? false),
        'build_type' => $buildType,
        'permissions' => $permissions,
        'supported_abis' => appmarketNormalizeSupportedAbis($metadata['supported_abis'] ?? []),
        'supported_abis_known' => array_key_exists('supported_abis', $metadata),
        'apk_sha256' => appmarketNormalizeSha256((string)($metadata['apk_sha256'] ?? '')),
    ];
}

function appmarketFindAndroidTool(string $tool): string
{
    if (defined('KORA_TEST_APPMARKET_NO_ANDROID_TOOLS')
        && constant('KORA_TEST_APPMARKET_NO_ANDROID_TOOLS') === true
    ) {
        return '';
    }

    static $cache = [];
    $normalizedTool = strtolower(trim($tool));
    if (!in_array($normalizedTool, ['apkanalyzer', 'apksigner'], true)) {
        return '';
    }
    if (array_key_exists($normalizedTool, $cache)) {
        return $cache[$normalizedTool];
    }

    $fileNames = PHP_OS_FAMILY === 'Windows'
        ? [$normalizedTool . '.bat', $normalizedTool . '.cmd', $normalizedTool . '.exe']
        : [$normalizedTool];
    $sdkRoots = [];
    foreach (['ANDROID_SDK_ROOT', 'ANDROID_HOME'] as $environmentKey) {
        $root = trim((string)getenv($environmentKey));
        if ($root !== '' && is_dir($root)) {
            $sdkRoots[] = rtrim($root, "\\/");
        }
    }

    foreach ($sdkRoots as $root) {
        $directories = $normalizedTool === 'apkanalyzer'
            ? [
                $root . DIRECTORY_SEPARATOR . 'cmdline-tools' . DIRECTORY_SEPARATOR . 'latest'
                    . DIRECTORY_SEPARATOR . 'bin',
                $root . DIRECTORY_SEPARATOR . 'tools' . DIRECTORY_SEPARATOR . 'bin',
            ]
            : (glob($root . DIRECTORY_SEPARATOR . 'build-tools' . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: []);
        if ($normalizedTool === 'apksigner') {
            rsort($directories, SORT_NATURAL);
        }
        foreach ($directories as $directory) {
            foreach ($fileNames as $fileName) {
                $candidate = rtrim((string)$directory, "\\/") . DIRECTORY_SEPARATOR . $fileName;
                if (is_file($candidate)) {
                    $cache[$normalizedTool] = $candidate;
                    return $candidate;
                }
            }
        }
    }

    foreach (explode(PATH_SEPARATOR, (string)getenv('PATH')) as $directory) {
        $directory = trim($directory, " \t\n\r\0\x0B\"");
        if ($directory === '') {
            continue;
        }
        foreach ($fileNames as $fileName) {
            $candidate = rtrim($directory, "\\/") . DIRECTORY_SEPARATOR . $fileName;
            if (is_file($candidate)) {
                $cache[$normalizedTool] = $candidate;
                return $candidate;
            }
        }
    }

    $cache[$normalizedTool] = '';
    return '';
}

function appmarketAndroidToolsAvailable(): bool
{
    return appmarketFindAndroidTool('apkanalyzer') !== ''
        && appmarketFindAndroidTool('apksigner') !== '';
}

/**
 * @param list<string> $arguments
 * @return array{ok:bool,output:string,exit_code:int,timed_out:bool}
 */
function appmarketRunAndroidTool(string $toolPath, array $arguments): array
{
    if ($toolPath === '' || !is_file($toolPath)) {
        return ['ok' => false, 'output' => '', 'exit_code' => 127, 'timed_out' => false];
    }

    $command = array_merge([$toolPath], array_map('strval', $arguments));
    $pipes = [];
    $process = proc_open(
        $command,
        [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes,
        null,
        null,
        PHP_OS_FAMILY === 'Windows' ? [] : ['bypass_shell' => true]
    );
    if (!is_resource($process)) {
        return ['ok' => false, 'output' => '', 'exit_code' => 127, 'timed_out' => false];
    }

    foreach ($pipes as $pipe) {
        if (is_resource($pipe)) {
            stream_set_blocking($pipe, false);
        }
    }

    $startedAt = microtime(true);
    $output = '';
    $exitCode = -1;
    $timedOut = false;
    $outputLimit = 200000;
    while (true) {
        foreach ($pipes as $pipe) {
            if (!is_resource($pipe)) {
                continue;
            }
            $chunk = stream_get_contents($pipe);
            if (is_string($chunk) && $chunk !== '' && strlen($output) < $outputLimit) {
                $output .= substr($chunk, 0, $outputLimit - strlen($output));
            }
        }

        $status = proc_get_status($process);
        if (!$status['running']) {
            $exitCode = $status['exitcode'];
            break;
        }
        if ((microtime(true) - $startedAt) >= 30.0) {
            $timedOut = true;
            proc_terminate($process);
            usleep(100000);
            $status = proc_get_status($process);
            if ($status['running']) {
                proc_terminate($process, 9);
            }
            $exitCode = 124;
            break;
        }

        usleep(10000);
    }

    foreach ($pipes as $pipe) {
        if (!is_resource($pipe)) {
            continue;
        }
        $chunk = stream_get_contents($pipe);
        if (is_string($chunk) && $chunk !== '' && strlen($output) < $outputLimit) {
            $output .= substr($chunk, 0, $outputLimit - strlen($output));
        }
        fclose($pipe);
    }
    $closeCode = proc_close($process);
    if ($exitCode < 0 && $closeCode >= 0) {
        $exitCode = $closeCode;
    }
    $output = trim($output);

    return [
        'ok' => !$timedOut && $exitCode === 0,
        'output' => $output,
        'exit_code' => $exitCode,
        'timed_out' => $timedOut,
    ];
}

/**
 * @return list<string>|null
 */
function appmarketInspectApkSupportedAbis(string $apkPath): ?array
{
    if (!class_exists(ZipArchive::class) || !is_file($apkPath) || !is_readable($apkPath)) {
        return null;
    }

    $archive = new ZipArchive();
    if ($archive->open($apkPath) !== true) {
        return null;
    }
    if ($archive->numFiles < 0 || $archive->numFiles > 100000) {
        $archive->close();
        return null;
    }

    $abis = [];
    for ($index = 0; $index < $archive->numFiles; $index++) {
        $entryName = str_replace('\\', '/', (string)$archive->getNameIndex($index));
        if (preg_match('/\Alib\/([^\/]+)\/.+\z/', $entryName, $match) !== 1) {
            continue;
        }
        $abi = appmarketNormalizeAbi($match[1]);
        if ($abi !== '') {
            $abis[$abi] = true;
        }
    }
    $archive->close();

    $result = array_keys($abis);
    sort($result);
    return $result;
}

/**
 * @param array<string,mixed> $fallbackMetadata
 * @return array{
 *     ok:bool,
 *     errors:list<string>,
 *     metadata:array<string,mixed>,
 *     metadata_source:string,
 *     tool_verified:bool,
 *     analysis_json:string
 * }
 */
function appmarketAnalyzeApk(string $apkPath, array $fallbackMetadata = []): array
{
    $errors = [];
    if (!is_file($apkPath) || !is_readable($apkPath)) {
        return [
            'ok' => false,
            'errors' => ['APK soubor není čitelný.'],
            'metadata' => [],
            'metadata_source' => 'apk',
            'tool_verified' => false,
            'analysis_json' => '[]',
        ];
    }

    $fileSize = filesize($apkPath);
    $sha256 = hash_file('sha256', $apkPath);
    if (!is_int($fileSize) || $fileSize <= 0 || !is_string($sha256)) {
        return [
            'ok' => false,
            'errors' => ['APK soubor se nepodařilo bezpečně načíst.'],
            'metadata' => [],
            'metadata_source' => 'apk',
            'tool_verified' => false,
            'analysis_json' => '[]',
        ];
    }

    $apkanalyzerPath = appmarketFindAndroidTool('apkanalyzer');
    $apksignerPath = appmarketFindAndroidTool('apksigner');
    $toolsAvailable = $apkanalyzerPath !== '' && $apksignerPath !== '';
    $toolDetails = [
        'apkanalyzer_available' => $apkanalyzerPath !== '',
        'apksigner_available' => $apksignerPath !== '',
    ];
    if (!$toolsAvailable) {
        $errors[] = 'Server nemá dostupné nástroje apkanalyzer a apksigner; APK nelze nezávisle ověřit.';
    }

    $rawMetadata = ['apk_sha256' => $sha256, 'build_type' => 'unknown'];
    $detectedAbis = appmarketInspectApkSupportedAbis($apkPath);
    if ($detectedAbis !== null) {
        $rawMetadata['supported_abis'] = $detectedAbis;
    }
    if ($toolsAvailable) {
        $manifestFields = [
            'package_id' => 'application-id',
            'version_name' => 'version-name',
            'version_code' => 'version-code',
            'min_sdk' => 'min-sdk',
            'target_sdk' => 'target-sdk',
            'debuggable' => 'debuggable',
        ];
        foreach ($manifestFields as $metadataKey => $manifestField) {
            $result = appmarketRunAndroidTool(
                $apkanalyzerPath,
                ['manifest', $manifestField, $apkPath]
            );
            $toolDetails['manifest_' . $metadataKey . '_exit_code'] = $result['exit_code'];
            $value = trim($result['output']);
            if (!$result['ok'] || $value === '') {
                $errors[] = 'Z APK se nepodařilo bezpečně načíst pole ' . $manifestField . '.';
                continue;
            }
            $rawMetadata[$metadataKey] = $value;
        }

        $debuggableValue = strtolower(trim((string)($rawMetadata['debuggable'] ?? '')));
        if (!in_array($debuggableValue, ['0', '1', 'false', 'true'], true)) {
            $errors[] = 'APK nevrátilo jednoznačnou informaci o debug režimu.';
            $rawMetadata['build_type'] = 'unknown';
        } else {
            $rawMetadata['debuggable'] = in_array($debuggableValue, ['1', 'true'], true);
            $rawMetadata['build_type'] = !empty($rawMetadata['debuggable']) ? 'debug' : 'release';
        }

        $permissionsResult = appmarketRunAndroidTool($apkanalyzerPath, ['manifest', 'permissions', $apkPath]);
        $toolDetails['permissions_exit_code'] = $permissionsResult['exit_code'];
        if (!$permissionsResult['ok']) {
            $errors[] = 'Z APK se nepodařilo bezpečně načíst oprávnění.';
        } else {
            $permissions = preg_split('/\R+/', $permissionsResult['output']) ?: [];
            if (count($permissions) > appmarketMaxPermissions()) {
                $errors[] = 'APK deklaruje příliš mnoho oprávnění pro bezpečnou kontrolu.';
            } else {
                $rawMetadata['permissions'] = $permissions;
            }
        }

        $signatureResult = appmarketRunAndroidTool($apksignerPath, ['verify', '--print-certs', $apkPath]);
        $toolDetails['signature_exit_code'] = $signatureResult['exit_code'];
        if (!$signatureResult['ok']) {
            $errors[] = $signatureResult['timed_out']
                ? 'Kontrola podpisu APK překročila bezpečný časový limit.'
                : 'APK nemá platný produkční podpis.';
        } elseif (preg_match(
            '/Signer #1 certificate SHA-256 digest:\s*([A-Fa-f0-9: ]{64,})/i',
            $signatureResult['output'],
            $match
        ) !== 1) {
            $errors[] = 'Z APK se nepodařilo bezpečně načíst SHA-256 podpisového certifikátu.';
        } else {
            $rawMetadata['certificate_sha256'] = $match[1];
            if (preg_match('/Signer #1 certificate DN:\s*(.+)/i', $signatureResult['output'], $match) === 1) {
                $rawMetadata['certificate_subject'] = trim($match[1]);
            }
        }
    }

    $metadata = appmarketNormalizeReleaseMetadata($rawMetadata);
    $metadata['apk_sha256'] = appmarketNormalizeSha256($sha256);
    $metadata['apk_size'] = $fileSize;

    $declaredMetadata = appmarketNormalizeReleaseMetadata($fallbackMetadata);
    foreach ([
        'package_id' => 'applicationId',
        'version_name' => 'versionName',
        'version_code' => 'versionCode',
        'certificate_sha256' => 'podpisový certifikát',
        'apk_sha256' => 'SHA-256 APK',
    ] as $metadataKey => $label) {
        if (!array_key_exists($metadataKey, $fallbackMetadata)
            && !($metadataKey === 'certificate_sha256'
                && array_key_exists('certificate_fingerprint_sha256', $fallbackMetadata))
        ) {
            continue;
        }
        $declaredValue = $declaredMetadata[$metadataKey] ?? null;
        $verifiedValue = $metadata[$metadataKey] ?? null;
        if ($declaredValue !== null
            && $declaredValue !== ''
            && (string)$declaredValue !== (string)$verifiedValue
        ) {
            $errors[] = 'Publisher metadata neodpovídají ověřené hodnotě ' . $label . '.';
        }
    }
    if (array_key_exists('supported_abis', $fallbackMetadata)
        && $metadata['supported_abis_known']
        && $declaredMetadata['supported_abis'] !== $metadata['supported_abis']
    ) {
        $errors[] = 'Publisher metadata neodpovídají ABI knihovnám ověřeným v APK.';
    }
    if ($metadata['package_id'] === '') {
        $errors[] = 'Z APK se nepodařilo zjistit platné applicationId.';
    }
    if ($metadata['version_name'] === '') {
        $errors[] = 'Z APK se nepodařilo zjistit platný versionName.';
    }
    if ($metadata['version_code'] === null) {
        $errors[] = 'Z APK se nepodařilo zjistit platný versionCode.';
    }
    if ($metadata['certificate_sha256'] === '') {
        $errors[] = 'Z APK se nepodařilo zjistit SHA-256 podpisového certifikátu.';
    }
    if ($metadata['debuggable'] || $metadata['build_type'] !== 'release') {
        $errors[] = 'Appmarket přijímá jen produkční release APK; debug a QA sestavení jsou zakázaná.';
    }
    $toolVerified = $toolsAvailable && $errors === [];
    $analysis = [
        'schema_version' => 1,
        'tool_verified' => $toolVerified,
        'tools' => $toolDetails,
        'metadata' => $metadata,
    ];

    return [
        'ok' => $errors === [],
        'errors' => array_values(array_unique($errors)),
        'metadata' => $metadata,
        'metadata_source' => 'apk',
        'tool_verified' => $toolVerified,
        'analysis_json' => appmarketNormalizeJsonMetadata($analysis),
    ];
}

function appmarketStagingDirectory(): string
{
    return koraStoragePath('appmarket/staging');
}

function appmarketStagingPath(string $extension = 'apk'): string
{
    $normalizedExtension = strtolower(trim($extension));
    if (!in_array($normalizedExtension, ['apk', 'json'], true)) {
        $normalizedExtension = 'apk';
    }

    return appmarketStagingDirectory() . DIRECTORY_SEPARATOR
        . bin2hex(random_bytes(16)) . '.' . $normalizedExtension;
}

function appmarketFileHasZipSignature(string $path): bool
{
    $handle = fopen($path, 'rb');
    if ($handle === false) {
        return false;
    }
    $signature = fread($handle, 4);
    fclose($handle);

    return is_string($signature) && str_starts_with($signature, "PK\x03\x04");
}

/**
 * @param array<string,mixed> $app
 * @param array<string,mixed> $file
 * @return array{
 *     ok:bool,
 *     errors:list<string>,
 *     apk_path:string,
 *     apk_original_name:string,
 *     source_is_upload:bool,
 *     cleanup_paths:list<string>,
 *     analysis:array<string,mixed>,
 *     publisher_token_id:int,
 *     release_notes:string
 * }
 */
function appmarketInspectReleaseUpload(
    PDO $pdo,
    array $app,
    array $file,
    string $releaseNotes,
    string $metadataJson = '',
    string $attestationSignature = '',
    ?int $expectedPublisherTokenId = null
): array {
    $releaseNotes = appmarketNormalizeReleaseNotes($releaseNotes);
    $emptyResult = [
        'ok' => false,
        'errors' => [],
        'apk_path' => '',
        'apk_original_name' => '',
        'source_is_upload' => false,
        'cleanup_paths' => [],
        'analysis' => [],
        'publisher_token_id' => 0,
        'release_notes' => $releaseNotes,
    ];
    if (strlen($metadataJson) > appmarketMetadataMaxBytes()) {
        $emptyResult['errors'][] = 'Metadata vydání překračují bezpečný limit 64 KiB.';
        return $emptyResult;
    }
    if ((int)($app['id'] ?? 0) <= 0 || !appmarketReleaseNotesValid($releaseNotes)) {
        $emptyResult['errors'][] = 'Aplikace nebo seznam změn nejsou platné.';
        return $emptyResult;
    }
    if (strlen($attestationSignature) > appmarketAttestationSignatureMaxBytes() * 2) {
        $emptyResult['errors'][] = 'Publisher podpis překračuje bezpečný limit.';
        return $emptyResult;
    }

    $inspection = koraInspectUploadedFile($file, [
        'max_bytes' => koraDefaultUploadMaxSizeBytes(),
        'too_large_error' => 'Balíček překračuje nastavený limit uploadu ' . koraUploadMaxSizeLabel() . '.',
        'unsupported_type_error' => 'Nahrajte APK nebo .kora-app-release.zip.',
    ]);
    if (empty($inspection['ok'])) {
        $emptyResult['errors'][] = (string)($inspection['error'] ?? 'Soubor se nepodařilo ověřit.');
        return $emptyResult;
    }

    $sourcePath = (string)$inspection['tmp_path'];
    $originalName = safeDownloadName((string)$inspection['original_name'], 'app-release.apk');
    $extension = strtolower((string)pathinfo($originalName, PATHINFO_EXTENSION));
    if (!in_array($extension, ['apk', 'zip'], true) || !appmarketFileHasZipSignature($sourcePath)) {
        $emptyResult['errors'][] = 'Nahrajte platný Android APK nebo .kora-app-release.zip.';
        return $emptyResult;
    }

    $fallbackMetadata = [];
    if (trim($metadataJson) !== '') {
        try {
            $decoded = json_decode($metadataJson, true, 32, JSON_THROW_ON_ERROR);
            if (is_array($decoded)) {
                $fallbackMetadata = $decoded;
            }
        } catch (JsonException $e) {
            $emptyResult['errors'][] = 'Metadata vydání nejsou platný JSON.';
            return $emptyResult;
        }
    }

    $apkPath = $sourcePath;
    $sourceIsUpload = true;
    $cleanupPaths = [];
    if ($extension === 'zip') {
        if (!class_exists(ZipArchive::class)) {
            $emptyResult['errors'][] = 'Server nemá rozšíření ZIP potřebné pro publisher balíček.';
            return $emptyResult;
        }

        $archive = new ZipArchive();
        if ($archive->open($sourcePath) !== true) {
            $emptyResult['errors'][] = 'Publisher balíček se nepodařilo otevřít.';
            return $emptyResult;
        }
        if ($archive->numFiles <= 0 || $archive->numFiles > appmarketMaxArchiveEntries()) {
            $archive->close();
            $emptyResult['errors'][] = 'Publisher balíček obsahuje příliš mnoho souborů.';
            return $emptyResult;
        }

        $manifestIndex = $archive->locateName('release.json', ZipArchive::FL_NOCASE);
        $signatureIndex = $archive->locateName('release.sig', ZipArchive::FL_NOCASE);
        $releaseNotesIndex = $archive->locateName('release-notes.md', ZipArchive::FL_NOCASE);
        $apkIndex = false;
        for ($index = 0; $index < $archive->numFiles; $index++) {
            $entryName = (string)$archive->getNameIndex($index);
            if ($entryName !== basename($entryName)
                || str_contains($entryName, '..')
                || strtolower((string)pathinfo($entryName, PATHINFO_EXTENSION)) !== 'apk'
            ) {
                continue;
            }
            if ($apkIndex !== false) {
                $apkIndex = false;
                break;
            }
            $apkIndex = $index;
        }

        if ($manifestIndex === false || $apkIndex === false) {
            $archive->close();
            $emptyResult['errors'][] = 'Publisher balíček musí obsahovat právě jeden APK a soubor release.json.';
            return $emptyResult;
        }

        $archiveApkName = (string)$archive->getNameIndex((int)$apkIndex);
        $manifestStat = $archive->statIndex((int)$manifestIndex);
        $signatureStat = $signatureIndex !== false ? $archive->statIndex((int)$signatureIndex) : null;
        $releaseNotesStat = $releaseNotesIndex !== false
            ? $archive->statIndex((int)$releaseNotesIndex)
            : null;
        $apkStat = $archive->statIndex((int)$apkIndex);
        if (!is_array($manifestStat)
            || !is_array($apkStat)
            || $manifestStat['size'] <= 0
            || $manifestStat['size'] > 65536
            || $apkStat['size'] <= 0
            || $apkStat['size'] > koraDefaultUploadMaxSizeBytes()
        ) {
            $archive->close();
            $emptyResult['errors'][] = 'Publisher balíček obsahuje neplatně velký manifest nebo APK.';
            return $emptyResult;
        }
        if ($signatureIndex !== false
            && (!is_array($signatureStat)
                || $signatureStat['size'] <= 0
                || $signatureStat['size'] > appmarketAttestationSignatureMaxBytes() * 2)
        ) {
            $archive->close();
            $emptyResult['errors'][] = 'Publisher balíček obsahuje neplatně velký podpis.';
            return $emptyResult;
        }
        if ($releaseNotesIndex !== false
            && (!is_array($releaseNotesStat)
                || $releaseNotesStat['size'] < 0
                || $releaseNotesStat['size'] > appmarketReleaseNotesMaxLength() * 4)
        ) {
            $archive->close();
            $emptyResult['errors'][] = 'Publisher balíček obsahuje neplatně velký seznam změn.';
            return $emptyResult;
        }

        $manifestJson = $archive->getFromIndex((int)$manifestIndex);
        if (!is_string($manifestJson)) {
            $archive->close();
            $emptyResult['errors'][] = 'Metadata publisher balíčku se nepodařilo načíst.';
            return $emptyResult;
        }
        try {
            $decoded = json_decode($manifestJson, true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) {
                throw new JsonException('Manifest must be an object.');
            }
            $fallbackMetadata = $decoded;
            $metadataJson = $manifestJson;
        } catch (JsonException $e) {
            $archive->close();
            $emptyResult['errors'][] = 'release.json v publisher balíčku není platný JSON.';
            return $emptyResult;
        }
        if ($signatureIndex !== false) {
            $bundleSignature = $archive->getFromIndex((int)$signatureIndex);
            if (!is_string($bundleSignature)) {
                $archive->close();
                $emptyResult['errors'][] = 'Podpis publisher balíčku se nepodařilo načíst.';
                return $emptyResult;
            }
            $attestationSignature = trim($bundleSignature);
        }
        if ($releaseNotesIndex !== false) {
            $bundleReleaseNotes = $archive->getFromIndex((int)$releaseNotesIndex);
            if (!is_string($bundleReleaseNotes)) {
                $archive->close();
                $emptyResult['errors'][] = 'Seznam změn z publisher balíčku se nepodařilo načíst.';
                return $emptyResult;
            }
            $bundleReleaseNotes = appmarketNormalizeReleaseNotes($bundleReleaseNotes);
            if (!appmarketReleaseNotesValid($bundleReleaseNotes)) {
                $archive->close();
                $emptyResult['errors'][] = 'Seznam změn v publisher balíčku překračuje bezpečný limit.';
                return $emptyResult;
            }
            if ($releaseNotes !== ''
                && !hash_equals(
                    appmarketReleaseNotesSha256($releaseNotes),
                    appmarketReleaseNotesSha256($bundleReleaseNotes)
                )
            ) {
                $archive->close();
                $emptyResult['errors'][] = 'Seznam změn ve formuláři neodpovídá podepsanému publisher balíčku.';
                return $emptyResult;
            }
            $releaseNotes = $bundleReleaseNotes;
        }

        if (!appmarketPrivateStorageIsSafe()
            || !koraEnsureDirectory(appmarketStagingDirectory(), 0750)
        ) {
            $archive->close();
            $emptyResult['errors'][] = 'Soukromé úložiště Appmarketu musí být dostupné mimo veřejný webroot.';
            return $emptyResult;
        }
        $apkPath = appmarketStagingPath();
        $input = $archive->getStream((string)$archive->getNameIndex((int)$apkIndex));
        $output = fopen($apkPath, 'wb');
        $copied = false;
        if (is_resource($input) && is_resource($output)) {
            $copiedBytes = stream_copy_to_stream($input, $output, koraDefaultUploadMaxSizeBytes() + 1);
            $copied = is_int($copiedBytes)
                && $copiedBytes > 0
                && $copiedBytes <= koraDefaultUploadMaxSizeBytes();
        }
        if (is_resource($input)) {
            fclose($input);
        }
        if (is_resource($output)) {
            fclose($output);
        }
        $archive->close();
        if (!$copied || !appmarketFileHasZipSignature($apkPath)) {
            if (is_file($apkPath)) {
                unlink($apkPath);
            }
            $emptyResult['errors'][] = 'APK se z publisher balíčku nepodařilo bezpečně rozbalit.';
            return $emptyResult;
        }

        $sourceIsUpload = false;
        $cleanupPaths[] = $apkPath;
        $originalName = safeDownloadName(
            (string)($fallbackMetadata['apk_name'] ?? $archiveApkName),
            'app-release.apk'
        );
    }

    $attestation = null;
    if (trim($metadataJson) !== '' || trim($attestationSignature) !== '') {
        if (trim($metadataJson) === '' || trim($attestationSignature) === '') {
            foreach ($cleanupPaths as $cleanupPath) {
                if (is_file($cleanupPath)) {
                    unlink($cleanupPath);
                }
            }
            $emptyResult['errors'][] = 'Podepsaný publisher upload musí obsahovat manifest i jeho podpis.';
            return $emptyResult;
        }
        $attestation = appmarketVerifyPublisherAttestation(
            $pdo,
            (int)$app['id'],
            $metadataJson,
            $attestationSignature,
            $releaseNotes,
            $apkPath,
            $expectedPublisherTokenId
        );
        if (!$attestation['ok']) {
            foreach ($cleanupPaths as $cleanupPath) {
                if (is_file($cleanupPath)) {
                    unlink($cleanupPath);
                }
            }
            $emptyResult['errors'] = $attestation['errors'];
            return $emptyResult;
        }
        $fallbackMetadata = $attestation['metadata'];
    }

    if (appmarketAndroidToolsAvailable()) {
        $analysis = appmarketAnalyzeApk($apkPath, $fallbackMetadata);
        if (!empty($analysis['ok']) && is_array($attestation)) {
            $storedAnalysis = json_decode($analysis['analysis_json'], true);
            if (!is_array($storedAnalysis)) {
                $storedAnalysis = [];
            }
            $storedAnalysis['attestation_verified'] = true;
            $storedAnalysis['attestation_algorithm'] = appmarketAttestationAlgorithm();
            $storedAnalysis['attestation_key_fingerprint'] = $attestation['key_fingerprint'];
            $storedAnalysis['publisher_token_id'] = $attestation['publisher_token_id'];
            $storedAnalysis['manifest_json'] = $attestation['manifest_json'];
            $storedAnalysis['signature'] = $attestation['signature'];
            $analysis['analysis_json'] = appmarketNormalizeJsonMetadata($storedAnalysis);
            $analysis['attestation_verified'] = true;
        }
    } elseif (is_array($attestation)) {
        $analysis = [
            'ok' => true,
            'errors' => [],
            'metadata' => $attestation['metadata'],
            'metadata_source' => 'publisher_attestation',
            'tool_verified' => false,
            'attestation_verified' => true,
            'analysis_json' => $attestation['analysis_json'],
        ];
    } else {
        $analysis = [
            'ok' => false,
            'errors' => [
                'Server nemá Android SDK nástroje. Nahrajte vydání přes lokální publisher s platně podepsaným manifestem.',
            ],
        ];
    }

    if (empty($analysis['ok'])) {
        foreach ($cleanupPaths as $cleanupPath) {
            if (is_file($cleanupPath)) {
                unlink($cleanupPath);
            }
        }
        $emptyResult['errors'] = $analysis['errors'];
        return $emptyResult;
    }

    return [
        'ok' => true,
        'errors' => [],
        'apk_path' => $apkPath,
        'apk_original_name' => $originalName,
        'source_is_upload' => $sourceIsUpload,
        'cleanup_paths' => $cleanupPaths,
        'analysis' => $analysis,
        'publisher_token_id' => is_array($attestation) ? (int)$attestation['publisher_token_id'] : 0,
        'release_notes' => $releaseNotes,
    ];
}

/**
 * @return array{ok:bool,path:string,storage_name:string,error:string}
 */
function appmarketStorePrivateApk(string $sourcePath, string $sha256, bool $sourceIsUpload): array
{
    $storageName = appmarketApkStorageName($sha256);
    $targetPath = appmarketPrivateApkPath($storageName);
    if ($storageName === '' || $targetPath === '' || !is_file($sourcePath)) {
        return ['ok' => false, 'path' => '', 'storage_name' => '', 'error' => 'APK se nepodařilo připravit k uložení.'];
    }
    if (!appmarketPrivateStorageIsSafe()
        || !koraEnsureDirectory(appmarketPrivateApkDirectory(), 0750)
    ) {
        return [
            'ok' => false,
            'path' => '',
            'storage_name' => '',
            'error' => 'Soukromé úložiště APK musí být dostupné mimo veřejný webroot.',
        ];
    }

    if (is_file($targetPath)) {
        $existingHash = hash_file('sha256', $targetPath);
        if (is_string($existingHash) && hash_equals($sha256, strtolower($existingHash))) {
            if (!chmod($targetPath, 0640)) {
                return [
                    'ok' => false,
                    'path' => '',
                    'storage_name' => '',
                    'error' => 'Existující APK nemá bezpečná oprávnění.',
                ];
            }
            if (!$sourceIsUpload && $sourcePath !== $targetPath) {
                unlink($sourcePath);
            }
            return ['ok' => true, 'path' => $targetPath, 'storage_name' => $storageName, 'error' => ''];
        }
        return ['ok' => false, 'path' => '', 'storage_name' => '', 'error' => 'V soukromém úložišti existuje konfliktní soubor.'];
    }

    $stored = $sourceIsUpload
        ? move_uploaded_file($sourcePath, $targetPath)
        : rename($sourcePath, $targetPath);
    if (!$stored) {
        return ['ok' => false, 'path' => '', 'storage_name' => '', 'error' => 'APK se nepodařilo přesunout do soukromého úložiště.'];
    }
    if (!chmod($targetPath, 0640)) {
        if (is_file($targetPath) && !unlink($targetPath)) {
            koraLog('warning', 'appmarket insecure APK cleanup failed', [
                'storage_name_hash' => hash('sha256', $storageName),
            ]);
        }
        return [
            'ok' => false,
            'path' => '',
            'storage_name' => '',
            'error' => 'APK se nepodařilo uložit s bezpečnými oprávněními.',
        ];
    }

    return ['ok' => true, 'path' => $targetPath, 'storage_name' => $storageName, 'error' => ''];
}

function appmarketDeletePrivateApkIfUnused(PDO $pdo, string $storageName, ?int $excludeReleaseId = null): void
{
    $path = appmarketPrivateApkPath($storageName);
    if ($path === '') {
        return;
    }

    $sql = 'SELECT COUNT(*) FROM cms_appmarket_releases WHERE apk_storage_name = ?';
    $params = [$storageName];
    if ($excludeReleaseId !== null) {
        $sql .= ' AND id <> ?';
        $params[] = $excludeReleaseId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    if ((int)$stmt->fetchColumn() === 0 && is_file($path) && !unlink($path)) {
        koraLog('warning', 'appmarket APK cleanup failed', [
            'storage_name_hash' => hash('sha256', $storageName),
        ]);
    }
}

function appmarketBearerToken(): string
{
    $authorization = trim((string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
    if (preg_match('/\ABearer\s+([A-Za-z0-9_-]{20,})\z/i', $authorization, $match) !== 1) {
        return '';
    }

    return $match[1];
}

/**
 * @return array<string,mixed>|null
 */
function appmarketAuthenticatePublishToken(PDO $pdo, string $token): ?array
{
    if (!str_starts_with($token, 'kam_') || strlen($token) > 200) {
        return null;
    }

    $hash = appmarketHashPublishToken($token);
    $stmt = $pdo->prepare(
        "SELECT t.*, a.name AS app_name, a.slug AS app_slug, a.package_id
         FROM cms_appmarket_publish_tokens t
         INNER JOIN cms_appmarket_apps a ON a.id = t.app_id
         WHERE t.token_hash = ?
           AND t.revoked_at IS NULL
           AND (t.expires_at IS NULL OR t.expires_at > NOW())
         LIMIT 1"
    );
    $stmt->execute([$hash]);
    $row = $stmt->fetch();
    if (!is_array($row)
        || !hash_equals((string)$row['token_hash'], $hash)
        || !in_array('release:create', appmarketNormalizeTokenScopes((string)$row['scopes']), true)
        || (string)($row['attestation_algorithm'] ?? '') !== appmarketAttestationAlgorithm()
        || appmarketNormalizeAttestationPublicKey((string)($row['attestation_public_key'] ?? '')) === ''
        || !hash_equals(
            appmarketAttestationKeyFingerprint((string)($row['attestation_public_key'] ?? '')),
            appmarketNormalizeSha256((string)($row['attestation_key_fingerprint'] ?? ''))
        )
    ) {
        return null;
    }

    return $row;
}

/**
 * @return array{
 *     ok:bool,
 *     errors:list<string>,
 *     metadata:array<string,mixed>,
 *     publisher_token_id:int,
 *     key_fingerprint:string,
 *     manifest_json:string,
 *     signature:string,
 *     analysis_json:string
 * }
 */
function appmarketVerifyPublisherAttestation(
    PDO $pdo,
    int $appId,
    string $manifestJson,
    string $signature,
    string $releaseNotes,
    string $apkPath,
    ?int $expectedTokenId = null,
    bool $enforceFreshness = true
): array {
    $result = [
        'ok' => false,
        'errors' => [],
        'metadata' => [],
        'publisher_token_id' => 0,
        'key_fingerprint' => '',
        'manifest_json' => '',
        'signature' => '',
        'analysis_json' => '[]',
    ];
    $normalizedSignature = appmarketNormalizeAttestationSignature($signature);
    if (!appmarketAttestationOpenSslAvailable()) {
        $result['errors'][] = 'Server nemá PHP rozšíření OpenSSL potřebné k ověření publisher podpisu.';
        return $result;
    }
    if ($appId <= 0
        || trim($manifestJson) === ''
        || strlen($manifestJson) > appmarketMetadataMaxBytes()
        || $normalizedSignature === ''
    ) {
        $result['errors'][] = 'Publisher attestation nemá platný manifest nebo podpis.';
        return $result;
    }
    if (!is_file($apkPath) || !is_readable($apkPath)) {
        $result['errors'][] = 'APK soubor není čitelný pro ověření publisher attestation.';
        return $result;
    }

    try {
        $decoded = json_decode($manifestJson, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        $result['errors'][] = 'Podepsaný publisher manifest není platný JSON.';
        return $result;
    }
    if (!is_array($decoded)) {
        $result['errors'][] = 'Podepsaný publisher manifest musí být JSON objekt.';
        return $result;
    }

    $manifestSchemaVersion = (int)($decoded['schema_version'] ?? 0);
    $fingerprint = appmarketNormalizeSha256((string)($decoded['key_fingerprint_sha256'] ?? ''));
    $algorithm = strtolower(trim((string)($decoded['attestation_algorithm'] ?? '')));
    $nonce = strtolower(trim((string)($decoded['nonce'] ?? '')));
    $releaseNotesHash = appmarketNormalizeSha256((string)($decoded['release_notes_sha256'] ?? ''));
    if (!in_array($manifestSchemaVersion, [2, 3], true)
        || (string)($decoded['attestation_type'] ?? '') !== 'kora-appmarket-release'
        || $algorithm !== appmarketAttestationAlgorithm()
        || $fingerprint === ''
        || preg_match('/\A[a-f0-9]{32,128}\z/', $nonce) !== 1
        || ($enforceFreshness && !appmarketAttestationIssuedAtValid((string)($decoded['issued_at'] ?? '')))
        || (!$enforceFreshness && strtotime((string)($decoded['issued_at'] ?? '')) === false)
        || $releaseNotesHash === ''
        || !hash_equals($releaseNotesHash, appmarketReleaseNotesSha256($releaseNotes))
    ) {
        $result['errors'][] = 'Publisher manifest nemá platné schéma, čas, nonce nebo vazbu na seznam změn.';
        return $result;
    }
    if ($manifestSchemaVersion >= 3
        && (!array_key_exists('supported_abis', $decoded)
            || !appmarketSupportedAbiListValid($decoded['supported_abis']))
    ) {
        $result['errors'][] = 'Publisher manifest V3 neobsahuje platný seznam ověřených ABI APK.';
        return $result;
    }
    $sourceCommit = trim((string)($decoded['source_commit'] ?? ''));
    if ($sourceCommit !== '' && preg_match('/\A[a-f0-9]{40,64}\z/i', $sourceCommit) !== 1) {
        $result['errors'][] = 'Publisher manifest obsahuje neplatný identifikátor zdrojového commitu.';
        return $result;
    }

    $sql = "SELECT *
            FROM cms_appmarket_publish_tokens
            WHERE app_id = ?
              AND attestation_key_fingerprint = ?
              AND attestation_algorithm = ?
              AND revoked_at IS NULL";
    if ($enforceFreshness) {
        $sql .= ' AND (expires_at IS NULL OR expires_at > NOW())';
    }
    $params = [$appId, $fingerprint, appmarketAttestationAlgorithm()];
    if ($expectedTokenId !== null) {
        $sql .= ' AND id = ?';
        $params[] = $expectedTokenId;
    }
    $sql .= ' ORDER BY id DESC LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $token = $stmt->fetch();
    if (!is_array($token)
        || !in_array('release:create', appmarketNormalizeTokenScopes((string)($token['scopes'] ?? '')), true)
    ) {
        $result['errors'][] = 'Publisher podpis neodpovídá aktivnímu publikačnímu tokenu této aplikace.';
        return $result;
    }

    $publicKey = appmarketNormalizeAttestationPublicKey((string)($token['attestation_public_key'] ?? ''));
    if ($publicKey === ''
        || !hash_equals($fingerprint, appmarketAttestationKeyFingerprint($publicKey))
    ) {
        $result['errors'][] = 'Veřejný publisher klíč není platný nebo neodpovídá uloženému otisku.';
        return $result;
    }
    $signatureBytes = base64_decode($normalizedSignature, true);
    $verified = is_string($signatureBytes)
        && openssl_verify(
            appmarketAttestationMessage($manifestJson),
            $signatureBytes,
            $publicKey,
            OPENSSL_ALGO_SHA256
        ) === 1;
    if (!$verified) {
        $result['errors'][] = 'Kryptografický podpis publisher manifestu není platný.';
        return $result;
    }

    $fileSize = filesize($apkPath);
    $fileHash = hash_file('sha256', $apkPath);
    $declaredSize = filter_var(
        $decoded['apk_size'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    $declaredHash = appmarketNormalizeSha256((string)($decoded['apk_sha256'] ?? ''));
    if (!is_int($fileSize)
        || !is_string($fileHash)
        || !is_int($declaredSize)
        || $fileSize !== $declaredSize
        || $declaredHash === ''
        || !hash_equals($declaredHash, appmarketNormalizeSha256($fileHash))
    ) {
        $result['errors'][] = 'Nahrané APK neodpovídá velikosti nebo SHA-256 v podepsaném manifestu.';
        return $result;
    }

    $metadata = appmarketNormalizeReleaseMetadata($decoded);
    $metadata['apk_sha256'] = $declaredHash;
    $metadata['apk_size'] = $fileSize;
    $verifiedAbis = appmarketInspectApkSupportedAbis($apkPath);
    if ($verifiedAbis !== null
        && $metadata['supported_abis_known']
        && $verifiedAbis !== $metadata['supported_abis']
    ) {
        $result['errors'][] = 'ABI v publisher manifestu neodpovídají knihovnám obsaženým v APK.';
        return $result;
    }
    if ($metadata['package_id'] === ''
        || $metadata['version_name'] === ''
        || $metadata['version_code'] === null
        || $metadata['certificate_sha256'] === ''
        || $metadata['debuggable']
        || $metadata['build_type'] !== 'release'
    ) {
        $result['errors'][] = 'Podepsaný manifest nepopisuje platné produkční release APK.';
        return $result;
    }

    $analysis = [
        'schema_version' => $manifestSchemaVersion,
        'tool_verified' => false,
        'attestation_verified' => true,
        'attestation_algorithm' => appmarketAttestationAlgorithm(),
        'attestation_key_fingerprint' => $fingerprint,
        'publisher_token_id' => (int)$token['id'],
        'manifest_json' => $manifestJson,
        'signature' => $normalizedSignature,
        'metadata' => $metadata,
    ];
    $result['ok'] = true;
    $result['metadata'] = $metadata;
    $result['publisher_token_id'] = (int)$token['id'];
    $result['key_fingerprint'] = $fingerprint;
    $result['manifest_json'] = $manifestJson;
    $result['signature'] = $normalizedSignature;
    $result['analysis_json'] = appmarketNormalizeJsonMetadata($analysis);

    return $result;
}

/**
 * @param array<string,mixed> $payload
 */
function appmarketSendJson(int $statusCode, array $payload, bool $publicCache = false, bool $isHeadRequest = false): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: ' . ($publicCache ? 'public, max-age=300' : 'no-store, max-age=0'));
    if (!$publicCache) {
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Referrer-Policy: no-referrer');
    }
    sendNoSniffHeader();

    if (!$isHeadRequest) {
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        echo is_string($encoded) ? $encoded : '{"error":"json_encoding_failed"}';
    }
    exit;
}

/**
 * @param array<string,mixed> $app
 * @param array<string,mixed>|null $release
 * @return array<string,mixed>
 */
function appmarketUpdatePayload(array $app, ?array $release, int $currentVersionCode): array
{
    $payload = [
        'schema_version' => 1,
        'package_id' => (string)($app['package_id'] ?? ''),
        'current_version_code' => max(0, $currentVersionCode),
        'update_available' => $release !== null,
        'latest' => null,
    ];
    if ($release === null) {
        return $payload;
    }

    $payload['latest'] = [
        'version_name' => (string)($release['version_name'] ?? ''),
        'version_code' => (int)($release['version_code'] ?? 0),
        'release_notes' => trim((string)($release['release_notes'] ?? '')),
        'published_at' => (string)($release['published_at'] ?? ''),
        'min_sdk' => $release['min_sdk'] ?? null,
        'target_sdk' => $release['target_sdk'] ?? null,
        'apk_size' => (int)($release['apk_size'] ?? 0),
        'apk_sha256' => (string)($release['apk_sha256'] ?? ''),
        'certificate_sha256' => (string)($release['certificate_fingerprint_sha256'] ?? ''),
        'release_url' => siteUrl(str_replace(
            BASE_URL,
            '',
            appmarketReleasePath($app, (int)($release['version_code'] ?? 0))
        )),
        'download_url' => siteUrl(str_replace(
            BASE_URL,
            '',
            appmarketDownloadPath($app, (int)($release['version_code'] ?? 0))
        )),
    ];

    return $payload;
}

/**
 * @param array<string,mixed> $app
 * @param array<string,mixed>|null $release
 * @param array<string,mixed>|null $currentRelease
 * @return array<string,mixed>
 */
function appmarketUpdatePayloadV2(
    array $app,
    ?array $release,
    int $currentVersionCode,
    int $sdkLevel,
    ?array $currentRelease = null
): array {
    $payload = [
        'schema_version' => 2,
        'package_id' => (string)($app['package_id'] ?? ''),
        'current_version_code' => max(0, $currentVersionCode),
        'device_sdk' => $sdkLevel,
        'update_available' => $release !== null,
        'update_required' => $release !== null
            && appmarketReleaseUpdateRequired($release, $currentVersionCode),
        'latest' => null,
    ];
    if ($release === null) {
        return $payload;
    }

    $permissionDiff = $currentRelease !== null
        ? appmarketPermissionDiff($currentRelease, $release)
        : ['added' => [], 'removed' => []];
    $payload['latest'] = [
        'version_name' => (string)($release['version_name'] ?? ''),
        'version_code' => (int)($release['version_code'] ?? 0),
        'release_notes' => trim((string)($release['release_notes'] ?? '')),
        'published_at' => (string)($release['published_at'] ?? ''),
        'min_sdk' => $release['min_sdk'] ?? null,
        'target_sdk' => $release['target_sdk'] ?? null,
        'apk_size' => (int)($release['apk_size'] ?? 0),
        'apk_sha256' => (string)($release['apk_sha256'] ?? ''),
        'certificate_sha256' => (string)($release['certificate_fingerprint_sha256'] ?? ''),
        'update_priority' => appmarketNormalizeUpdatePriority(
            (string)($release['update_priority'] ?? '')
        ),
        'required_below_version_code' => appmarketNormalizeVersionCode(
            $release['required_below_version_code'] ?? null
        ),
        'permissions' => appmarketReleasePermissions($release),
        'permission_changes' => [
            'baseline_known' => $currentRelease !== null,
            'added' => $permissionDiff['added'],
            'removed' => $permissionDiff['removed'],
        ],
        'release_url' => siteUrl(str_replace(
            BASE_URL,
            '',
            appmarketReleasePath($app, (int)($release['version_code'] ?? 0))
        )),
        'download_url' => siteUrl(str_replace(
            BASE_URL,
            '',
            appmarketDownloadPath($app, (int)($release['version_code'] ?? 0))
        )),
    ];

    return $payload;
}

/**
 * @param array<string,mixed> $app
 * @param array<string,mixed>|null $release
 * @param array<string,mixed>|null $currentRelease
 * @return array<string,mixed>
 */
function appmarketUpdatePayloadV3(
    array $app,
    ?array $release,
    int $currentVersionCode,
    int $sdkLevel,
    string $channel,
    string $deviceAbi,
    ?int $rolloutBucket,
    ?array $currentRelease = null
): array {
    $payload = appmarketUpdatePayloadV2(
        $app,
        $release,
        $currentVersionCode,
        $sdkLevel,
        $currentRelease
    );
    $payload['schema_version'] = 3;
    $payload['channel'] = appmarketNormalizeReleaseChannel($channel);
    $payload['device_abi'] = appmarketNormalizeAbi($deviceAbi) ?: null;
    $payload['rollout_bucket'] = $rolloutBucket;
    if ($release === null || !is_array($payload['latest'])) {
        return $payload;
    }

    $payload['latest']['release_channel'] = appmarketNormalizeReleaseChannel(
        (string)($release['release_channel'] ?? 'stable')
    );
    $payload['latest']['rollout_percentage'] = appmarketNormalizeRolloutPercentage(
        $release['rollout_percentage'] ?? 100
    ) ?? 100;
    $payload['latest']['supported_abis'] = appmarketReleaseSupportedAbis($release);
    $payload['latest']['abi_metadata_known'] = appmarketReleaseAbiMetadataKnown($release);

    return $payload;
}

/**
 * @param array<string,mixed> $upload
 */
function appmarketCleanupInspectedUpload(array $upload): void
{
    foreach (is_array($upload['cleanup_paths'] ?? null) ? $upload['cleanup_paths'] : [] as $path) {
        $normalized = (string)$path;
        if ($normalized !== '' && is_file($normalized)) {
            unlink($normalized);
        }
    }
}

/**
 * @param array<string,mixed> $app
 * @param array<string,mixed> $upload
 * @return array{ok:bool,release_id:int,errors:list<string>}
 */
function appmarketCreateReleaseDraft(
    PDO $pdo,
    array $app,
    array $upload,
    string $releaseNotes,
    ?int $createdByUserId = null
): array {
    $releaseNotes = appmarketNormalizeReleaseNotes($releaseNotes);
    $errors = [];
    $appId = (int)($app['id'] ?? 0);
    $analysis = is_array($upload['analysis'] ?? null) ? $upload['analysis'] : [];
    $metadata = is_array($analysis['metadata'] ?? null) ? $analysis['metadata'] : [];
    $packageId = appmarketNormalizePackageId((string)($metadata['package_id'] ?? ''));
    $versionName = appmarketNormalizeVersionName((string)($metadata['version_name'] ?? ''));
    $versionCode = appmarketNormalizeVersionCode($metadata['version_code'] ?? null);
    $fingerprint = appmarketNormalizeCertificateFingerprint(
        (string)($metadata['certificate_sha256'] ?? '')
    );
    $sha256 = appmarketNormalizeSha256((string)($metadata['apk_sha256'] ?? ''));
    $metadataSource = (string)($analysis['metadata_source'] ?? '');
    $publisherTokenId = (int)($upload['publisher_token_id'] ?? 0);

    if (!(($metadataSource === 'apk' && !empty($analysis['tool_verified']))
        || ($metadataSource === 'publisher_attestation'
            && !empty($analysis['attestation_verified'])
            && $publisherTokenId > 0))
    ) {
        $errors[] = 'APK nebylo ověřeno serverovými Android nástroji ani platnou publisher attestation.';
    }
    if (!appmarketReleaseNotesValid($releaseNotes)) {
        $errors[] = 'Seznam změn může mít nejvýše 50 000 znaků.';
    }
    if ($appId <= 0 || $packageId === '' || $packageId !== (string)($app['package_id'] ?? '')) {
        $errors[] = 'ApplicationId APK neodpovídá vybrané aplikaci.';
    }
    if ($versionName === '' || $versionCode === null) {
        $errors[] = 'APK nemá platné označení verze.';
    } elseif (!appmarketReleaseVersionIsNewer($versionCode, appmarketLatestVersionCode($pdo, $appId))) {
        $errors[] = 'versionCode musí být vyšší než u všech dříve nahraných vydání této aplikace.';
    }
    if ($fingerprint === '') {
        $errors[] = 'APK nemá ověřitelný podpisový certifikát.';
    }
    if ($sha256 === '') {
        $errors[] = 'APK nemá platný SHA-256 kontrolní součet.';
    }
    if ($errors !== []) {
        appmarketCleanupInspectedUpload($upload);
        return ['ok' => false, 'release_id' => 0, 'errors' => $errors];
    }

    $stored = appmarketStorePrivateApk(
        (string)($upload['apk_path'] ?? ''),
        $sha256,
        !empty($upload['source_is_upload'])
    );
    if (!$stored['ok']) {
        appmarketCleanupInspectedUpload($upload);
        return ['ok' => false, 'release_id' => 0, 'errors' => [$stored['error']]];
    }

    try {
        $pdo->beginTransaction();

        $certificateStmt = $pdo->prepare(
            'SELECT id FROM cms_appmarket_certificates WHERE app_id = ? AND fingerprint_sha256 = ? LIMIT 1'
        );
        $certificateStmt->execute([$appId, $fingerprint]);
        $certificateId = (int)($certificateStmt->fetchColumn() ?: 0);
        if ($certificateId <= 0) {
            $pdo->prepare(
                "INSERT INTO cms_appmarket_certificates
                 (app_id, fingerprint_sha256, subject_dn, serial_number, valid_from, valid_to,
                  is_active, notes, created_by_user_id)
                 VALUES (?,?,?,?,?,?,0,?,?)"
            )->execute([
                $appId,
                $fingerprint,
                (string)($metadata['certificate_subject'] ?? ''),
                (string)($metadata['certificate_serial'] ?? ''),
                $metadata['certificate_valid_from'] ?? null,
                $metadata['certificate_valid_to'] ?? null,
                'Certifikát zjištěný při nahrání vydání; před zveřejněním vyžaduje schválení superadminem.',
                $createdByUserId,
            ]);
            $certificateId = (int)$pdo->lastInsertId();
        }

        $permissionsJson = appmarketNormalizeJsonMetadata($metadata['permissions'] ?? []);
        $supportedAbisJson = !empty($metadata['supported_abis_known'])
            ? appmarketNormalizeJsonMetadata($metadata['supported_abis'] ?? [])
            : null;
        $pdo->prepare(
            "INSERT INTO cms_appmarket_releases
             (app_id, version_name, version_code, release_notes, min_sdk, target_sdk,
              package_id_snapshot, apk_storage_name, apk_original_name, apk_size, apk_sha256,
              certificate_id, certificate_fingerprint_sha256, permissions_json, supported_abis_json, analysis_json,
              metadata_source, publisher_token_id, status, created_by_user_id)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'draft', ?)"
        )->execute([
            $appId,
            $versionName,
            $versionCode,
            $releaseNotes,
            $metadata['min_sdk'] ?? null,
            $metadata['target_sdk'] ?? null,
            $packageId,
            $stored['storage_name'],
            safeDownloadName((string)($upload['apk_original_name'] ?? ''), $packageId . '-' . $versionName . '.apk'),
            max(0, (int)($metadata['apk_size'] ?? 0)),
            $sha256,
            $certificateId,
            $fingerprint,
            $permissionsJson,
            $supportedAbisJson,
            (string)($analysis['analysis_json'] ?? '[]'),
            $metadataSource,
            $publisherTokenId > 0 ? $publisherTokenId : null,
            $createdByUserId,
        ]);
        $releaseId = (int)$pdo->lastInsertId();
        $pdo->commit();

        return ['ok' => true, 'release_id' => $releaseId, 'errors' => []];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        appmarketDeletePrivateApkIfUnused($pdo, (string)$stored['storage_name']);
        koraLog('error', 'appmarket release draft creation failed', [
            'app_id' => $appId,
            'version_code' => $versionCode,
            'exception' => $e,
        ]);

        return [
            'ok' => false,
            'release_id' => 0,
            'errors' => ['Koncept vydání se nepodařilo uložit. Ověřte, zda versionCode už neexistuje.'],
        ];
    }
}

/**
 * @return array{ok:bool,errors:list<string>}
 */
function appmarketPublishRelease(
    PDO $pdo,
    int $releaseId,
    int $userId,
    string $updatePriority = 'normal',
    mixed $requiredBelowVersionCode = null,
    string $releaseChannel = 'stable',
    mixed $rolloutPercentage = 100
): array {
    $release = appmarketFindRelease($pdo, $releaseId);
    if ($release === null || (string)$release['status'] !== 'draft') {
        return ['ok' => false, 'errors' => ['Zveřejnit lze jen existující koncept vydání.']];
    }
    if ($release['metadata_source'] === 'manual') {
        return ['ok' => false, 'errors' => ['Obecné vydání zveřejněte přes jeho editor s kontrolou aktuální revize.']];
    }

    $issues = appmarketReleasePublicationIssues($pdo, $release);
    $policy = appmarketNormalizeReleasePolicy(
        $updatePriority,
        $requiredBelowVersionCode,
        (int)$release['version_code'],
        $releaseChannel,
        $rolloutPercentage
    );
    $issues = array_merge($issues, $policy['errors']);
    $latestPublished = appmarketLatestVersionCode($pdo, (int)$release['app_id'], true);
    if (!appmarketReleaseVersionIsNewer((int)$release['version_code'], $latestPublished)) {
        $issues[] = 'versionCode musí být vyšší než u aktuálně zveřejněného vydání.';
    }
    if ($issues !== []) {
        return ['ok' => false, 'errors' => array_values(array_unique($issues))];
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare(
            "UPDATE cms_appmarket_releases
             SET status = 'published', update_priority = ?, required_below_version_code = ?,
                 release_channel = ?, rollout_percentage = ?,
                 published_at = NOW(), published_by_user_id = ?
             WHERE id = ? AND status = 'draft'"
        )->execute([
            $policy['priority'],
            $policy['required_below_version_code'],
            $policy['channel'],
            $policy['rollout_percentage'],
            $userId,
            $releaseId,
        ]);
        $pdo->prepare(
            "UPDATE cms_appmarket_apps
             SET status = 'published', published_at = COALESCE(published_at, NOW())
             WHERE id = ?"
        )->execute([(int)$release['app_id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        koraLog('error', 'appmarket release publication failed', [
            'release_id' => $releaseId,
            'exception' => $e,
        ]);
        return ['ok' => false, 'errors' => ['Vydání se nepodařilo zveřejnit.']];
    }

    return ['ok' => true, 'errors' => []];
}
