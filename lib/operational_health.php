<?php

const KORA_OPERATIONAL_CRON_AGE = 86400;
const KORA_OPERATIONAL_BACKUP_AGE = 2 * 86400;

/**
 * Cron zapisuje DATE_ATOM. Na rozdíl od strtotime zde nechceme relativní
 * časy ani automatické přetečení neexistujícího dne do dalšího měsíce.
 */
function koraOperationalCronTimestamp(string $value, int $now): ?int
{
    if (str_ends_with($value, 'Z')) {
        $value = substr($value, 0, -1) . '+00:00';
    }
    if (strlen($value) !== 25 || str_contains($value, "\0")
        || preg_match('/[+-](?:(?:0\d|1[0-3]):[0-5]\d|14:00)\z/', $value) !== 1) {
        return null;
    }
    $run = DateTimeImmutable::createFromFormat('!' . DATE_ATOM, $value);
    if ($run === false || $run->format(DATE_ATOM) !== $value) {
        return null;
    }

    $timestamp = $run->getTimestamp();
    return $timestamp > 0 && $timestamp <= $now ? $timestamp : null;
}

/**
 * Vrací cestu pro denní zálohy i před prvním během cronu. Null značí
 * nedostupné úložiště, nikoli pouze chybějící podsložku backups.
 */
function koraOperationalBackupDirectory(bool $createStorage): ?string
{
    $configured = defined('KORA_STORAGE_DIR') ? trim((string)constant('KORA_STORAGE_DIR')) : '';
    $path = $configured !== '' ? $configured : koraStorageDirectory();
    $windows = DIRECTORY_SEPARATOR === '\\';
    $path = rtrim($windows ? str_replace('\\', '/', $path) : $path, '/');
    if (($windows ? preg_match('~\A[A-Za-z]:/~', $path) !== 1 : !str_starts_with($path, '/'))
        || str_contains($path, '//') || str_contains($path, '\\') || str_contains($path, "\0")
        || @is_link($path)) {
        return null;
    }

    // Hosting může zakázat čtení předků. Vyhodnotíme i __DIR__ . '/../kora_storage'
    // od nejbližší existující složky a povolíme zápis až po ověření její skutečné cesty.
    if (!@is_dir($path)) {
        if (!$createStorage) {
            return null;
        }
        $parent = $path;
        while (!@is_dir($parent)) {
            if (@is_link($parent) || @file_exists($parent) || in_array(basename($parent), ['.', '..'], true)
                || dirname($parent) === $parent) {
                return null;
            }
            $parent = dirname($parent);
        }
        if (@is_link($parent) || !@koraDirectoryOutsideWebRoot($parent) || !@koraEnsureDirectory($path, 0700)) {
            return null;
        }
    }

    $root = @realpath($path);
    if ($root === false || $root === dirname($root) || !@koraDirectoryOutsideWebRoot($root) || !@is_writable($root)) {
        return null;
    }
    $backups = koraStoragePath('backups');
    if (@is_link($backups)) {
        return null;
    }
    if (!@file_exists($backups)) {
        if (@realpath(dirname($backups)) !== $root || basename($backups) !== 'backups') {
            return null;
        }
        return $backups;
    }

    $resolved = @realpath($backups);
    if ($resolved === false || dirname($resolved) !== $root || !@is_dir($resolved) || !@koraDirectoryOutsideWebRoot($resolved)
        || !@is_readable($resolved) || !@is_writable($resolved)) {
        return null;
    }
    return $resolved;
}

function koraOperationalLatestBackup(string $directory, int $now): ?int
{
    if (@is_link($directory) || !@is_dir($directory)) {
        return null;
    }
    $today = date('Y-m-d', $now);
    $cutoff = $now - KORA_OPERATIONAL_BACKUP_AGE;
    $oldestRecentDay = date('Y-m-d', $cutoff);
    $candidates = [];
    foreach (@scandir($directory, SCANDIR_SORT_NONE) ?: [] as $name) {
        if (!koraIsDailyBackupPath($name)) {
            continue;
        }
        $day = substr($name, strlen('kora_backup_'), 10);
        if ($day > $today || !checkdate((int)substr($day, 5, 2), (int)substr($day, 8, 2), (int)substr($day, 0, 4))) {
            continue;
        }
        $backupFile = $directory . DIRECTORY_SEPARATOR . $name;
        if (@is_link($backupFile) || !@is_file($backupFile)) {
            continue;
        }
        $modified = @filemtime($backupFile);
        if ($modified === false || $modified <= 0 || $modified > $now) {
            continue;
        }
        // Po obnově může mít stará záloha dnešní čas zápisu. Rozporný
        // údaj nesmí zakrýt jinou doloženou zálohu ani potvrdit čerstvost.
        if ($day > date('Y-m-d', $modified) || ($modified >= $cutoff && $day < $oldestRecentDay)) {
            continue;
        }
        $candidates[$backupFile] = $modified;
    }

    // Pořadí určuje čas zápisu jako v původním monitoringu. Obsah starších
    // souborů po nalezení první dokončené zálohy už neotvíráme.
    arsort($candidates, SORT_NUMERIC);
    foreach ($candidates as $backupFile => $modified) {
        try {
            if (@koraDailyBackupComplete($backupFile)) {
                return $modified;
            }
        } catch (Throwable $e) {
            // Jeden nečitelný soubor nevylučuje starší dokončenou zálohu.
        }
    }
    return null;
}

/**
 * @return array{
 *     database: array{status:'ok'|'fail'},
 *     storage: array{status:'ok'|'fail'},
 *     backup: array{status:'unknown'}|array{status:'ok'|'stale',last_backup:string},
 *     cron: array{status:'unknown'}|array{status:'ok'|'stale',last_run:string}
 * }
 */
function koraOperationalHealthChecks(bool $createStorage = true, ?int $now = null): array
{
    $now ??= time();
    $checks = [
        'database' => ['status' => 'fail'],
        'storage' => ['status' => 'fail'],
        'backup' => ['status' => 'unknown'],
        'cron' => ['status' => 'unknown'],
    ];

    try {
        if (db_connect()->query('SELECT 1') !== false) {
            $checks['database']['status'] = 'ok';
        }
    } catch (Throwable $e) {
        // I při výpadku databáze má monitoring vrátit stav úložiště.
    }

    try {
        $backupDirectory = koraOperationalBackupDirectory($createStorage);
        if ($backupDirectory !== null) {
            $checks['storage']['status'] = 'ok';
            $latestBackupTimestamp = koraOperationalLatestBackup($backupDirectory, $now);
            if ($latestBackupTimestamp !== null) {
                $checks['backup'] = [
                    'status' => $latestBackupTimestamp >= $now - KORA_OPERATIONAL_BACKUP_AGE ? 'ok' : 'stale',
                    'last_backup' => date(DATE_ATOM, $latestBackupTimestamp),
                ];
            }
        }
    } catch (Throwable $e) {
        // Chyba úložiště nesmí zveřejnit cestu ani přerušit kontrolu cronu.
    }

    if ($checks['database']['status'] === 'ok') {
        try {
            $cronLastRunTimestamp = koraOperationalCronTimestamp(getSetting('cron_last_run_at', ''), $now);
            if ($cronLastRunTimestamp !== null) {
                $checks['cron'] = [
                    'status' => $cronLastRunTimestamp >= $now - KORA_OPERATIONAL_CRON_AGE ? 'ok' : 'stale',
                    'last_run' => date(DATE_ATOM, $cronLastRunTimestamp),
                ];
            }
        } catch (Throwable $e) {
            // Nedostupný čas běhu není výsledkem běhu ani výpadkem úložiště.
        }
    }

    return $checks;
}
