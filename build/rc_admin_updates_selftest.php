<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../lib/admin_updates.php';

const KORA_VERSION = '5.0.0-rc.1';

function isSuperAdmin(): bool
{
    return $GLOBALS['updatesSuper'];
}

function koraStoragePath(string $subpath = ''): string
{
    return $GLOBALS['updatesRoot'] . DIRECTORY_SEPARATOR . $subpath;
}

function koraEnsureDirectory(string $path, int $permissions = 0755): bool
{
    return is_dir($path) || @mkdir($path, $permissions, true);
}

function koraDirectoryOutsideWebRoot(string $path): bool
{
    return $GLOBALS['updatesPrivate'] && is_dir($path);
}

function updatesCheck(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function updatesRelease(mixed $tag, mixed $draft = false, mixed $prerelease = false): string
{
    return json_encode(['tag_name' => $tag, 'draft' => $draft, 'prerelease' => $prerelease], JSON_THROW_ON_ERROR);
}

final class UpdatesSchedule
{
    /** @var list<string> */
    private array $files = [];

    public function __invoke(string $file): void
    {
        $this->files[] = $file;
    }

    /** @return list<string> */
    public function take(): array
    {
        $files = $this->files;
        $this->files = [];
        return $files;
    }
}

set_error_handler(static function (int $severity, string $message): bool {
    if ((error_reporting() & $severity) !== 0) {
        throw new RuntimeException($message);
    }
    return true;
});

foreach (['v5.0.0', '5.0.0'] as $tag) {
    updatesCheck(adminUpdateRelease(200, updatesRelease($tag)) === '5.0.0', 'Stable release not recognized');
}
foreach (['', 'vv5.0.0', 'V5.0.0', ' 5.0.0', "v5.0.0\n", '5.0.0 ', '5.0', '5.0.0.1', '05.0.0', '5.01.0',
    '5.0.00', '5.0.0-beta.2', '5.0.0+build', '5.0.0-rc.1', '5.0.0foo', '1234567890.0.0', 5, null, ['v5.0.0']] as $tag) {
    updatesCheck(adminUpdateRelease(200, updatesRelease($tag)) === null, 'Invalid tag accepted: ' . json_encode($tag));
}
$release = updatesRelease('v5.0.0');
foreach ([201, 301, 403, 429, 500] as $status) {
    updatesCheck(adminUpdateRelease($status, $release) === null, 'Wrong HTTP status accepted');
}
foreach (['', '{', 'null', '[]', '{"tag_name":"v5.0.0"}', updatesRelease('v5.0.0', true),
    updatesRelease('v5.0.0', false, true), updatesRelease('v5.0.0', 0), updatesRelease('v5.0.0', false, 'false'),
    $release . str_repeat(' ', ADMIN_UPDATE_MAX_BYTES)] as $body) {
    updatesCheck(adminUpdateRelease(200, $body) === null, 'Invalid release metadata accepted');
}

$updatesSuper = true;
$updatesPrivate = true;
$fixture = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kora-updates-' . bin2hex(random_bytes(10));
$updatesRoot = $fixture;
$file = koraStoragePath('admin-update.json');
$lockFile = $file . '.lock';
$now = time();
$schedule = new UpdatesSchedule();
$calls = 0;
$fetch = static function () use (&$calls, $release, $file, $now): ?string {
    ++$calls;
    updatesCheck(adminUpdateReadCache($file, $now) === ['version' => null], 'Missing reservation before fetch');
    return adminUpdateRelease(200, $release);
};
updatesCheck(mkdir($fixture, 0700), 'Cannot create private fixture');
try {
    $updatesPrivate = false;
    updatesCheck(adminUpdateLookup(KORA_VERSION, $now, $schedule) === null && $schedule->take() === [], 'Public storage accepted');
    $updatesPrivate = true;
    $updatesRoot = $fixture . DIRECTORY_SEPARATOR . 'not-a-directory';
    file_put_contents($updatesRoot, 'unchanged');
    updatesCheck(adminUpdateLookup(KORA_VERSION, $now, $schedule) === null && $schedule->take() === [], 'Invalid storage accepted');
    $updatesRoot = $fixture;
    mkdir($file, 0700);
    try {
        updatesCheck(adminUpdateLookup(KORA_VERSION, $now, $schedule) === null && $schedule->take() === [], 'Directory used as cache');
        adminRefreshUpdate($file, $fetch, $now);
        updatesCheck($calls === 0, 'Invalid cache triggered a request');
    } finally {
        rmdir($file);
    }
    foreach (['0.0.0', 'unknown', '5.0', '5.0.0-rc.01', '5.0.0+', 'v5.0.0'] as $installed) {
        updatesCheck(adminUpdateLookup($installed, $now, $schedule) === null && $schedule->take() === [], 'Invalid installed version accepted');
    }

    // Two dashboards miss before either deferred task runs. Neither performs a fetch.
    for ($i = 0; $i < 2; ++$i) {
        updatesCheck(adminUpdateLookup(KORA_VERSION, $now, $schedule) === null, 'Unexpected cold result');
    }
    $queue = $schedule->take();
    updatesCheck($queue === [$file, $file] && !file_exists($file), 'Refresh not deferred');
    $lock = fopen($lockFile, 'c');
    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Fixture lock unavailable');
    }
    try {
        adminRefreshUpdate($file, $fetch, $now);
        updatesCheck($calls === 0 && !file_exists($file), 'Busy lock ignored');
    } finally {
        fclose($lock);
    }
    foreach ($queue as $path) {
        adminRefreshUpdate($path, $fetch, $now);
    }
    updatesCheck($calls === 1 && adminAvailableUpdate() === '5.0.0', 'Concurrent refresh or RC promotion failed');
    $updatesSuper = false;
    updatesCheck(adminAvailableUpdate() === null, 'Non-superadmin received an update');
    $updatesSuper = true;
    foreach (['5.0.0', '5.0.1', '5.1.0-beta.1', '10.0.0'] as $installed) {
        updatesCheck(adminUpdateLookup($installed, $now, $schedule) === null, 'Equal or older version offered');
    }
    foreach (['4.10.1', '5.0.0-rc.1', '5.0.0-0'] as $installed) {
        updatesCheck(adminUpdateLookup($installed, $now + 86399, $schedule) === '5.0.0', 'Stable update hidden');
    }
    updatesCheck($schedule->take() === [], 'Fresh cache scheduled a check');

    $later = $now + 86400;
    updatesCheck(adminUpdateLookup(KORA_VERSION, $later, $schedule) === null && $schedule->take() === [$file], 'Wrong expiry boundary');
    $failure = static function () use (&$calls): ?string {
        ++$calls;
        return null;
    };
    adminRefreshUpdate($file, $failure, $later);
    adminRefreshUpdate($file, $failure, $later + 86399);
    updatesCheck($calls === 2 && adminUpdateLookup(KORA_VERSION, $later + 86399, $schedule) === null && $schedule->take() === [],
        'API failure retried early or stale release advertised');
    try {
        adminRefreshUpdate($file, static function (): ?string {
            throw new RuntimeException('Interrupted fetch');
        }, $later + 86400);
    } catch (RuntimeException $error) {
        updatesCheck($error->getMessage() === 'Interrupted fetch', 'Unexpected failure during refresh');
    }
    updatesCheck(adminUpdateReadCache($file, $later + 86400) === ['version' => null], 'Next day retry missing');
    adminRefreshUpdate($file, $failure, $later + 86401);
    updatesCheck($calls === 2, 'Interrupted refresh lost its reservation');

    foreach (['v9.0.0', '9.0.0-rc.1', "9.0.0\n", '9.01.0', ['9.0.0'], true] as $version) {
        file_put_contents($file, json_encode(['checked_at' => $now, 'version' => $version], JSON_THROW_ON_ERROR));
        updatesCheck(adminUpdateLookup(KORA_VERSION, $now, $schedule) === null && $schedule->take() === [], 'Invalid cached version accepted or retried');
    }
    $valid = json_encode(['checked_at' => $now, 'version' => '9.0.0'], JSON_THROW_ON_ERROR);
    foreach (['{', $valid . str_repeat(' ', 512), '{"version":"9.0.0"}',
        json_encode(['checked_at' => (string)$now, 'version' => '9.0.0'], JSON_THROW_ON_ERROR),
        json_encode(['checked_at' => $now + 1, 'version' => '9.0.0'], JSON_THROW_ON_ERROR)] as $bad) {
        file_put_contents($file, $bad);
        updatesCheck(adminUpdateLookup(KORA_VERSION, $now, $schedule) === null && $schedule->take() === [$file], 'Corrupt cache not ignored');
    }
    adminRefreshUpdate($file, $fetch, $now);
    updatesCheck($calls === 3 && adminAvailableUpdate() === '5.0.0', 'Cache did not recover');
    $updatesPrivate = false;
    updatesCheck(adminAvailableUpdate() === null, 'Cache exposed after storage became public');
    adminRefreshUpdate($file, $failure, $later);
    updatesCheck($calls === 3, 'Deferred check used invalid storage');
} finally {
    foreach (new FilesystemIterator($fixture) as $entry) {
        unlink($entry->getPathname());
    }
    rmdir($fixture);
}
echo "Admin updates OK (offline)\n";
