<?php

declare(strict_types=1);

function integritySkippedDirectory(string $relativePath): bool
{
    $skipDirs = ['vendor', 'node_modules', '.git', '.claude'];
    return in_array($relativePath, $skipDirs, true);
}

function integrityTrackedPath(string $path): bool
{
    return preg_match('~\.(?:php|htaccess)\z~i', $path) === 1;
}

function integrityValidPath(string $path): bool
{
    return preg_match('~[\x00-\x1f\x7f:\\\\]|(?:^|/)\.{0,2}(?:/|$)~u', $path) === 0
        && !integritySkippedDirectory(explode('/', $path, 2)[0])
        && integrityTrackedPath($path);
}

/**
 * @return array<string, string>
 * @throws RuntimeException S neúplným seznamem nelze spolehlivě určit smazané soubory.
 */
function scanPhpFiles(string $baseDir): array
{
    $hashes = [];
    $directories = [''];
    while ($directories !== []) {
        $relativeDir = array_pop($directories);
        $directory = $baseDir . '/' . $relativeDir;
        $entries = @scandir($directory);
        if ($entries === false) {
            throw new RuntimeException('Adresář nelze přečíst.');
        }
        foreach ($entries as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $relativeDir . $name;
            $file = $directory . $name;
            if (integritySkippedDirectory($path) || @is_link($file)) {
                continue;
            }
            if (@is_dir($file)) {
                $directories[] = $path . '/';
                continue;
            }
            if (!@is_file($file)) {
                throw new RuntimeException('Typ položky nelze ověřit.');
            }
            if (!integrityTrackedPath($path)) {
                continue;
            }
            $hash = @hash_file('sha256', $file);
            if ($hash === false || !integrityValidPath($path)) {
                throw new RuntimeException('Soubor nelze zpracovat.');
            }
            $hashes[$path] = $hash;
        }
    }

    ksort($hashes, SORT_STRING);
    return $hashes;
}

/**
 * @return array{generated_at: string, file_count: int, files: array<string, string>}|null
 */
function integrityValidateSnapshot(mixed $data): ?array
{
    if (!is_array($data) || !is_string($data['generated_at'] ?? null)
        || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $data['generated_at']) !== 1
        || !is_array($data['files'] ?? null) || $data['files'] === []
        || ($data['file_count'] ?? null) !== count($data['files'])) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $data['generated_at'], new DateTimeZone('UTC'));
    if (!$date || $date->format('Y-m-d H:i:s') !== $data['generated_at']) {
        return null;
    }
    foreach ($data['files'] as $path => $hash) {
        if (!is_string($path) || !integrityValidPath($path)
            || !is_string($hash) || preg_match('/^[a-f0-9]{64}\z/', $hash) !== 1) {
            return null;
        }
    }
    return $data;
}

/**
 * @return array{state: 'missing'|'unreadable'|'invalid'|'ready', version: ?string,
 *     snapshot: array{generated_at: string, file_count: int, files: array<string, string>}|null}
 */
function integrityReadSnapshot(string $snapshotFile): array
{
    clearstatcache(true, $snapshotFile);
    $unreadable = ['state' => 'unreadable', 'version' => null, 'snapshot' => null];
    if (@is_link($snapshotFile)) {
        return $unreadable;
    }
    if (!@file_exists($snapshotFile)) {
        $directory = dirname($snapshotFile);
        if (@file_exists($directory) && (!@is_dir($directory) || @scandir($directory) === false)) {
            return $unreadable;
        }
        return ['state' => 'missing', 'version' => 'missing', 'snapshot' => null];
    }
    $raw = @is_file($snapshotFile) ? @file_get_contents($snapshotFile) : false;
    if (!is_string($raw) || @filesize($snapshotFile) !== strlen($raw)) {
        return $unreadable;
    }
    $snapshot = integrityValidateSnapshot(json_decode($raw, true));
    return [
        'state' => $snapshot === null ? 'invalid' : 'ready',
        'version' => hash('sha256', $raw),
        'snapshot' => $snapshot,
    ];
}

/**
 * @param array<string, string> $saved
 * @param array<string, string> $current
 * @return array{new: list<string>, modified: list<string>, deleted: list<string>}
 */
function integrityChanges(array $saved, array $current): array
{
    return [
        'new' => array_keys(array_diff_key($current, $saved)),
        'modified' => array_keys(array_diff_assoc(array_intersect_key($current, $saved), $saved)),
        'deleted' => array_keys(array_diff_key($saved, $current)),
    ];
}

/**
 * @param array<string, mixed> $snapshot
 */
function writeIntegritySnapshotFile(string $snapshotFile, array $snapshot, string $expectedVersion = 'missing'): bool
{
    if (integrityValidateSnapshot($snapshot) === null || !koraEnsureDirectory(dirname($snapshotFile), 0700)) {
        return false;
    }
    $encoded = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($encoded === false) {
        return false;
    }

    // Zámek musí přežít výměnu snapshotu, proto je na samostatném souboru.
    $lock = @fopen($snapshotFile . '.lock', 'c');
    if (!$lock) {
        return false;
    }
    try {
        if (!@flock($lock, LOCK_EX | LOCK_NB)
            || integrityReadSnapshot($snapshotFile)['version'] !== $expectedVersion) {
            return false;
        }
        $temporaryFile = $snapshotFile . '.tmp.' . bin2hex(random_bytes(8));
        if (@file_put_contents($temporaryFile, $encoded, LOCK_EX) !== strlen($encoded)
            || !@chmod($temporaryFile, 0600)) {
            return false;
        }
        // Při neúspěchu zůstává původní soubor na místě i pro souběžné čtení.
        return @rename($temporaryFile, $snapshotFile);
    } catch (Throwable $exception) {
        return false;
    } finally {
        if (isset($temporaryFile) && @is_file($temporaryFile)) {
            @unlink($temporaryFile);
        }
        fclose($lock);
    }
}
