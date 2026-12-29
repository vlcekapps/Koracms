<?php

declare(strict_types=1);

// Keep each component within the integer range even on 32-bit PHP.
const ADMIN_UPDATE_CORE = '(?:0|[1-9][0-9]{0,8})(?:\.(?:0|[1-9][0-9]{0,8})){2}';
const ADMIN_UPDATE_MAX_BYTES = 131072;

function adminAvailableUpdate(): ?string
{
    if (!isSuperAdmin()) {
        return null;
    }

    try {
        return adminUpdateLookup(KORA_VERSION, time(), 'adminScheduleUpdateCheck');
    } catch (Throwable) {
        // Optional storage must not prevent access to the dashboard.
        return null;
    }
}

/** @param callable(string):void $schedule */
function adminUpdateLookup(string $installed, int $now, callable $schedule): ?string
{
    // VERSION can be a prerelease; 0.0.0 is the bootstrap's missing-file fallback.
    if ($installed === '0.0.0' || strlen($installed) > 128
        || !preg_match('/\A(' . ADMIN_UPDATE_CORE . ')(?:-([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?\z/', $installed, $local)) {
        return null;
    }
    if (isset($local[2]) && preg_match('/(?:^|\.)0[0-9]+(?:\.|$)/', $local[2])) {
        return null;
    }

    $file = koraStoragePath('admin-update.json');
    $directory = dirname($file);
    if ($directory === dirname($directory) || !stream_is_local($directory)
        || !@koraEnsureDirectory($directory, 0700) || !@koraDirectoryOutsideWebRoot($directory)) {
        return null;
    }

    $cache = adminUpdateReadCache($file, $now);
    if ($cache === null) {
        $schedule($file);
        return null;
    }
    $version = $cache['version'];
    if ($version === null) {
        return null;
    }
    // A stable release also supersedes any prerelease of the same core.
    return version_compare($version, $local[1], '>') || ($version === $local[1] && isset($local[2]))
        ? $version : null;
}

/**
 * A fresh record with no version is a completed or pending attempt, not a miss.
 * If an existing file cannot be read, we cannot safely retry either.
 *
 * @return array{version:?string}|null
 */
function adminUpdateReadCache(string $file, int $now): ?array
{
    if (@is_link($file)) {
        return ['version' => null];
    }
    if (!@file_exists($file)) {
        return null;
    }
    $raw = @is_file($file) ? @file_get_contents($file, false, null, 0, 513) : false;
    if ($raw === false) {
        return ['version' => null];
    }
    if (strlen($raw) > 512) {
        return null;
    }
    $data = json_decode($raw, true, 4);
    $checked = $data['checked_at'] ?? null;
    if (!is_int($checked) || $checked <= 0 || $checked > $now || $checked <= $now - 86400) {
        return null;
    }
    $version = $data['version'] ?? null;
    return ['version' => is_string($version) && preg_match('/\A' . ADMIN_UPDATE_CORE . '\z/', $version) ? $version : null];
}

function adminUpdateWriteCache(string $file, int $now, ?string $version): bool
{
    $json = json_encode(['checked_at' => $now, 'version' => $version], JSON_THROW_ON_ERROR);
    $temporary = $file . '.' . bin2hex(random_bytes(8)) . '.tmp';
    try {
        return @file_put_contents($temporary, $json) === strlen($json) && @rename($temporary, $file);
    } finally {
        if (@is_file($temporary)) {
            @unlink($temporary);
        }
    }
}

function adminScheduleUpdateCheck(string $file): void
{
    if (PHP_SAPI === 'cli' || !function_exists('curl_init')) {
        return;
    }
    register_shutdown_function(static function () use ($file): void {
        try {
            if (session_status() === PHP_SESSION_ACTIVE && !@session_write_close()) {
                return;
            }
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            } else {
                @flush();
            }
            adminRefreshUpdate($file, 'adminFetchUpdate');
        } catch (Throwable) {
            // A failed refresh must not append diagnostics to the HTML response.
        }
    });
}

/** @param callable():?string $fetch */
function adminRefreshUpdate(string $file, callable $fetch, ?int $now = null): void
{
    // Use a separate lock: publishing the JSON replaces its inode.
    $lockFile = $file . '.lock';
    if (!@koraDirectoryOutsideWebRoot(dirname($file)) || @is_link($lockFile)
        || (@file_exists($lockFile) && !@is_file($lockFile))) {
        return;
    }
    $lock = @fopen($lockFile, 'c');
    if ($lock === false) {
        return;
    }
    try {
        if (!@flock($lock, LOCK_EX | LOCK_NB)) {
            return;
        }
        clearstatcache(true, $file);
        $now ??= time();
        if (adminUpdateReadCache($file, $now) !== null) {
            return;
        }
        // Reserve the entire interval before I/O, even if the worker later exits.
        if (!adminUpdateWriteCache($file, $now, null)) {
            return;
        }
        $version = $fetch();
        if ($version !== null) {
            adminUpdateWriteCache($file, $now, $version);
        }
    } finally {
        fclose($lock);
    }
}

function adminUpdateRelease(int $status, string $body): ?string
{
    if ($status !== 200 || strlen($body) > ADMIN_UPDATE_MAX_BYTES) {
        return null;
    }
    $release = json_decode($body, true, 16);
    $tag = $release['tag_name'] ?? null;
    if (!is_string($tag) || ($release['draft'] ?? null) !== false || ($release['prerelease'] ?? null) !== false
        || !preg_match('/\Av?(' . ADMIN_UPDATE_CORE . ')\z/', $tag, $match)) {
        return null;
    }
    return $match[1];
}

function adminFetchUpdate(): ?string
{
    $curl = curl_init('https://api.github.com/repos/vlcekapps/Koracms/releases/latest');
    $body = '';
    if ($curl === false || !curl_setopt_array($curl, [
        CURLOPT_USERAGENT => 'KoraCMS/' . KORA_VERSION,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT_MS => 600,
        CURLOPT_TIMEOUT_MS => 1200,
        CURLOPT_WRITEFUNCTION => static function (CurlHandle $handle, string $chunk) use (&$body): int {
            if (strlen($body) + strlen($chunk) > ADMIN_UPDATE_MAX_BYTES) {
                return 0;
            }
            $body .= $chunk;
            return strlen($chunk);
        },
    ]) || curl_exec($curl) !== true) {
        return null;
    }
    return adminUpdateRelease((int)curl_getinfo($curl, CURLINFO_HTTP_CODE), $body);
}
