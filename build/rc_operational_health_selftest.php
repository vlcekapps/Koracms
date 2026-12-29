<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require_once dirname(__DIR__) . '/lib/backup.php';
require_once dirname(__DIR__) . '/lib/operational_health.php';

function healthCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// Bez db.php, konfigurace, skutečného připojení nebo HTTP požadavku.
final class HealthFixture
{
    public static string $root;
    public static string $storage;
    public static ?string $backupOverride = null;
    public static bool $storageAvailable = true;
    public static string $cron = '';
    public static bool $settingsAvailable = true;
    public static bool $connected = true;
    public static bool $queryResult = true;
    public static int $settingsReads = 0;
    public static int $creates = 0;

    public function query(string $sql): bool
    {
        healthCheck($sql === 'SELECT 1', 'Neočekávaný dotaz.');
        return self::$queryResult;
    }
}

function db_connect(): HealthFixture
{
    if (!HealthFixture::$connected) {
        throw new RuntimeException('Soukromá diagnostika připojení.');
    }
    return new HealthFixture();
}

function getSetting(string $key, string $default = ''): string
{
    HealthFixture::$settingsReads++;
    if (!HealthFixture::$settingsAvailable) {
        throw new RuntimeException('Soukromá diagnostika nastavení.');
    }
    healthCheck($key === 'cron_last_run_at' && $default === '', 'Neočekávané nastavení.');
    return HealthFixture::$cron;
}

function koraStorageDirectory(): string
{
    if (!HealthFixture::$storageAvailable) {
        throw new RuntimeException(HealthFixture::$storage);
    }
    return HealthFixture::$storage;
}

function koraStoragePath(string $subpath = ''): string
{
    healthCheck($subpath === 'backups', 'Neočekávaná cesta v úložišti.');
    return HealthFixture::$backupOverride ?? koraStorageDirectory() . DIRECTORY_SEPARATOR . $subpath;
}

function koraDirectoryOutsideWebRoot(string $path): bool
{
    $resolved = realpath($path);
    $public = HealthFixture::$root . DIRECTORY_SEPARATOR . 'public';
    return $resolved !== false && is_dir($resolved) && $resolved !== $public
        && !str_starts_with($resolved, $public . DIRECTORY_SEPARATOR);
}

function koraEnsureDirectory(string $path, int $permissions = 0755): bool
{
    HealthFixture::$creates++;
    healthCheck($permissions === 0700 && realpath(dirname($path)) === HealthFixture::$root && basename($path) === 'private',
        'Pokus vytvořit jinou složku než dočasné privátní úložiště.');
    return mkdir($path, $permissions);
}

function healthBackup(string $directory, string $day, int $modified, bool $complete = true): string
{
    $path = $directory . DIRECTORY_SEPARATOR . 'kora_backup_' . $day . '.sql';
    $header = '-- Kora CMS auto-backup ' . date('Y-m-d H:i:s', $modified) . "\n";
    file_put_contents($path, $header . ($complete ? KORA_BACKUP_END : ''));
    touch($path, $modified);
    clearstatcache(true, $path);
    return $path;
}

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (($severity & error_reporting()) === 0) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$temporary = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kora-health-' . bin2hex(random_bytes(8));
mkdir($temporary, 0700);
$root = realpath($temporary);
if ($root === false) {
    throw new RuntimeException('Dočasný adresář není dostupný.');
}
HealthFixture::$root = $root;
$storage = HealthFixture::$storage = $root . DIRECTORY_SEPARATOR . 'private';
$backups = $storage . DIRECTORY_SEPARATOR . 'backups';
$public = $root . DIRECTORY_SEPARATOR . 'public';
$outside = null;
$now = time();
$empty = [
    'database' => ['status' => 'ok'],
    'storage' => ['status' => 'fail'],
    'backup' => ['status' => 'unknown'],
    'cron' => ['status' => 'unknown'],
];

try {
    healthCheck(koraOperationalHealthChecks(false) === $empty && !file_exists($storage), 'Dashboard založil úložiště.');
    mkdir($public, 0700);
    HealthFixture::$storage = $public . DIRECTORY_SEPARATOR . 'missing';
    healthCheck(koraOperationalHealthChecks() === $empty && HealthFixture::$creates === 0, 'Vytváření pod webrootem.');
    HealthFixture::$storage = $public;
    healthCheck(koraOperationalHealthChecks(false) === $empty, 'Veřejné úložiště.');
    HealthFixture::$storage = $public . '/../private';
    $ready = $empty;
    $ready['storage']['status'] = 'ok';
    healthCheck(koraOperationalHealthChecks() === $ready && HealthFixture::$creates === 1 && !file_exists($backups),
        'Inicializace prázdného úložiště endpointem.');
    healthCheck(koraOperationalHealthChecks(false) === $ready, 'Platné úložiště relativně k webu');
    HealthFixture::$storage = $storage;
    touch($backups);
    healthCheck(koraOperationalHealthChecks(false) === $empty, 'Soubor místo adresáře záloh.');
    unlink($backups);
    mkdir($backups, 0700);
    healthCheck(koraOperationalHealthChecks(false) === $ready, 'Prázdný adresář záloh.');
    HealthFixture::$backupOverride = $root;
    healthCheck(koraOperationalHealthChecks(false) === $empty, 'Adresář záloh mimo úložiště.');
    HealthFixture::$backupOverride = $public . DIRECTORY_SEPARATOR . 'backups';
    healthCheck(koraOperationalHealthChecks(false) === $empty, 'Neexistující složka záloh mimo úložiště.');
    HealthFixture::$backupOverride = null;

    $reference = strtotime('2026-09-11 12:00:00');
    $boundary = $reference - 172800;
    $atLimit = healthBackup($backups, date('Y-m-d', $boundary), $boundary);
    HealthFixture::$cron = date(DATE_ATOM, $reference - 86400);
    $limits = $ready;
    $limits['backup'] = ['status' => 'ok', 'last_backup' => date(DATE_ATOM, $boundary)];
    $limits['cron'] = ['status' => 'ok', 'last_run' => HealthFixture::$cron];
    healthCheck(koraOperationalHealthChecks(false, $reference) === $limits, 'Platnost přesně 24 a 48 hodin.');
    $limits['backup']['status'] = 'stale';
    $limits['cron']['status'] = 'stale';
    healthCheck(koraOperationalHealthChecks(false, $reference + 1) === $limits, 'Jedna sekunda po hranici stáří.');
    $restored = healthBackup($backups, '2026-09-01', $reference - 10 * 86400);
    touch($restored, $reference);
    clearstatcache(true, $restored);
    $impossible = healthBackup($backups, '2026-09-11', $reference - 86400);
    healthCheck(koraOperationalHealthChecks(false, $reference + 1) === $limits,
        'Obnovená stará záloha ani zápis před datem v názvu nesmí zakrýt doloženou zálohu.');
    unlink($atLimit);
    HealthFixture::$cron = date(DATE_ATOM, $reference + 1);
    healthCheck(koraOperationalHealthChecks(false, $reference) === $ready,
        'Bez jiného dokladu zůstávají časově rozporné údaje neznámé.');
    unlink($impossible);
    unlink($restored);
    HealthFixture::$cron = '';

    $today = date('Y-m-d', $now);
    $yesterday = date('Y-m-d', $now - 36 * 3600);
    $recent = $now - 3600;
    $old = $now - 4 * 86400;
    $latest = healthBackup($backups, $today, $now + 3600);
    healthBackup($backups, date('Y-m-d', $now + 3 * 86400), $recent);
    healthBackup($backups, '2025-02-29', $recent);
    healthBackup($backups, $today . '_120000', $recent);
    copy($latest, $latest . '.part');
    healthCheck(koraOperationalHealthChecks(false) === $ready, 'Neplatné datum, budoucí, ruční nebo rozpracovaná záloha.');
    healthBackup($backups, $today, $now - 60, false);
    healthBackup($backups, date('Y-m-d', $old), $old);
    $stale = ['status' => 'stale', 'last_backup' => date(DATE_ATOM, $old)];
    healthCheck(koraOperationalHealthChecks(false)['backup'] === $stale, 'Nedokončený soubor zakryl poslední úplnou zálohu.');

    healthBackup($backups, $yesterday, $recent);
    $expected = $ready;
    $expected['backup'] = ['status' => 'ok', 'last_backup' => date(DATE_ATOM, $recent)];
    healthCheck(koraOperationalHealthChecks(false) === $expected, 'Čerstvá úplná záloha.');
    healthBackup($backups, $today, $recent - 60);
    healthCheck(koraOperationalHealthChecks(false) === $expected, 'Rozhoduje čas zápisu, ne pořadí názvů.');
    unlink($latest);
    $outside = healthBackup($storage, $today, $now - 60);
    if (function_exists('symlink') && @symlink($outside, $latest)) {
        healthCheck(koraOperationalHealthChecks(false) === $expected, 'Odkaz místo zálohy.');
        unlink($latest);
    }

    foreach (['now', 'yesterday', '-1 hour', '2025-02-29T10:00:00+00:00', '2020-01-01T10:00:00+25:00',
        '2020-01-01T25:00:00+00:00', date(DATE_ATOM, $now + 3600)] as $invalid) {
        HealthFixture::$cron = $invalid;
        healthCheck(koraOperationalHealthChecks(false) === $expected, 'Neplatný čas cronu: ' . $invalid);
    }
    HealthFixture::$cron = gmdate('Y-m-d\TH:i:s\Z', $old);
    $expected['cron'] = ['status' => 'stale', 'last_run' => date(DATE_ATOM, $old)];
    healthCheck(koraOperationalHealthChecks(false) === $expected, 'Starý běh v UTC.');
    HealthFixture::$cron = date(DATE_ATOM, $recent);
    $expected['cron'] = ['status' => 'ok', 'last_run' => HealthFixture::$cron];
    healthCheck(koraOperationalHealthChecks(false) === $expected, 'Čerstvý běh a přesný veřejný tvar kontrol.');

    HealthFixture::$storageAvailable = false;
    $unavailable = $empty;
    $unavailable['cron'] = $expected['cron'];
    healthCheck(koraOperationalHealthChecks(false) === $unavailable, 'Chyba úložiště prozradila cestu nebo zakryla čas cronu.');
    HealthFixture::$storageAvailable = true;
    HealthFixture::$settingsAvailable = false;
    $expected['cron'] = ['status' => 'unknown'];
    healthCheck(koraOperationalHealthChecks(false) === $expected, 'Nedostupné nastavení.');
    $reads = HealthFixture::$settingsReads;
    $expected['database'] = ['status' => 'fail'];
    HealthFixture::$queryResult = false;
    healthCheck(koraOperationalHealthChecks(false) === $expected, 'Neúspěšný dotaz.');
    HealthFixture::$connected = false;
    healthCheck(koraOperationalHealthChecks(false) === $expected && HealthFixture::$settingsReads === $reads,
        'Výpadek připojení nebo opakovaný přístup k nedostupné databázi.');
    healthCheck(HealthFixture::$creates === 1, 'Neočekávaný zápis do úložiště.');
    echo "OK: provozní diagnostika, úložiště, denní zálohy a čas cronu.\n";
} finally {
    if ($outside !== null && is_file($outside)) {
        unlink($outside);
    }
    if (is_dir($backups)) {
        foreach (new FilesystemIterator($backups) as $entry) {
            unlink($entry->getPathname());
        }
        rmdir($backups);
    } elseif (is_file($backups)) {
        unlink($backups);
    }
    foreach ([$storage, $public, $root] as $directory) {
        if (is_dir($directory)) {
            rmdir($directory);
        }
    }
    restore_error_handler();
}
