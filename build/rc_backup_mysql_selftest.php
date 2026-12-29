<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/cron.php';
restore_exception_handler();

$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException($label);
    }
    ++$checks;
};

$pdo = db_connect();
require_once dirname(__DIR__) . '/lib/backup_files.php';
foreach (BACKUP_FILE_GROUPS as [$label, $sql]) {
    $check($pdo->query($sql . ' WHERE 1 = 0') !== false, 'Invalid backup inventory query: ' . $label);
}
$name = 'cms_rc_backup_' . bin2hex(random_bytes(6));
$source = koraSqlQuoteIdentifier($name);
$target = koraSqlQuoteIdentifier($name . '_copy');
$stream = tmpfile();
if (!$stream) {
    throw new RuntimeException('No test stream');
}
$buffered = $pdo->getAttribute(koraBackupBufferAttribute());
try {
    $pdo->exec("CREATE TEMPORARY TABLE {$source} (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, blog_id INT NULL,
        slug_scope_id INT GENERATED ALWAYS AS (IFNULL(blog_id, 0)) STORED,
        slug VARCHAR(90) NOT NULL, content TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_pages_scope_slug (slug_scope_id, slug)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $insert = $pdo->prepare("INSERT INTO {$source} (blog_id, slug, content, created_at) VALUES (?, ?, ?, '2026-03-08 12:45:00')");
    foreach ([[null, null], [2, "Článek O'Brien\n\\test"], [3, '']] as [$blog, $content]) {
        $insert->execute([$blog, 'historicke-okenko', $content]);
    }

    koraWriteDatabaseBackup($pdo, $stream, [$name]);
    rewind($stream);
    $dump = (string)stream_get_contents($stream);
    $check(str_ends_with($dump, KORA_BACKUP_END), 'Missing completion marker');
    $check(!str_contains($dump, '-- Database:'), 'Database configuration in backup');
    $check(!$pdo->inTransaction() && $pdo->getAttribute(koraBackupBufferAttribute()) === $buffered, 'Connection not restored');

    // Replay only the fixture DDL and INSERTs against a second connection-local table.
    $ddl = koraSqlCreateTableStatement($pdo, $name);
    $check(str_contains($dump, $ddl) && str_contains($ddl, 'slug_scope_id'), 'Missing computed column definition');
    $copyDdl = preg_replace('/^CREATE (?:TEMPORARY )?TABLE ' . preg_quote($source, '/') . ' /', "CREATE TEMPORARY TABLE {$target} ", $ddl, 1, $changes);
    $check($changes === 1 && is_string($copyDdl), 'Unexpected temporary table definition');
    $pdo->exec($copyDdl);
    $restored = 0;
    foreach (explode("\n", $dump) as $statement) {
        if (str_starts_with($statement, "INSERT INTO {$source} ")) {
            $check(!str_contains($statement, 'slug_scope_id') && str_contains($statement, 'created_at'), 'Wrong writable column set');
            $pdo->exec("INSERT INTO {$target}" . substr($statement, strlen("INSERT INTO {$source}")));
            ++$restored;
        }
    }
    $check($restored === 3 && $pdo->query("SELECT * FROM {$source} ORDER BY id")->fetchAll()
        === $pdo->query("SELECT * FROM {$target} ORDER BY id")->fetchAll(), 'Restored rows differ');

    $failed = false;
    try {
        koraWriteDatabaseBackup($pdo, $stream, [$name . '_missing']);
    } catch (PDOException $e) {
        $failed = true;
    }
    $check($failed && !$pdo->inTransaction() && $pdo->getAttribute(koraBackupBufferAttribute()) === $buffered, 'Failed export leaked transaction or unbuffered mode');
} finally {
    fclose($stream);
    $pdo->exec("DROP TEMPORARY TABLE IF EXISTS {$source}, {$target}");
}

$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $name . DIRECTORY_SEPARATOR;
if (!mkdir($directory, 0700)) {
    throw new RuntimeException('No test directory');
}
$today = $directory . 'kora_backup_' . date('Y-m-d') . '.sql';
$old = $directory . 'kora_backup_2001-01-01.sql';
$manual = $directory . 'kora_backup_2001-01-01_120000.sql';
$lockPath = $directory . '.kora-sql.lock';
try {
    $header = "-- Kora CMS auto-backup 2001-01-01 10:00:00\n";
    foreach ([$old, $manual] as $path) {
        file_put_contents($path, $header . KORA_BACKUP_END);
        touch($path, time() - 86400 * 10);
    }
    file_put_contents($today, $header . 'Incomplete');
    $check(!koraDailyBackupComplete($today) && !koraDailyBackupComplete($manual), 'Incomplete or manual backup accepted');
    $log = [];
    // Simulate database unavailability without querying or writing any persistent tables.
    $unavailable = new class extends PDO {
        public function __construct()
        {
        }

        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
        {
            throw new PDOException('private-diagnostic');
        }
    };
    $check(!koraDirectoryOutsideWebRoot(dirname(__DIR__)), 'CMS directory accepted as private');
    $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
    try {
        $_SERVER['DOCUMENT_ROOT'] = dirname($directory);
        $publicLog = [];
        cronDailyBackup($unavailable, $directory, $publicLog);
        $check(count($publicLog) === 1 && str_contains($publicLog[0], 'mimo veřejnou složku')
            && !file_exists($lockPath) && !file_exists($today . '.part')
            && file_get_contents($today) === $header . 'Incomplete', 'Public backup destination not rejected before writing');
    } finally {
        if ($documentRoot === null) {
            unset($_SERVER['DOCUMENT_ROOT']);
        } else {
            $_SERVER['DOCUMENT_ROOT'] = $documentRoot;
        }
    }
    $lock = fopen($lockPath, 'cb');
    $check($lock && flock($lock, LOCK_EX | LOCK_NB), 'Cannot simulate concurrent writer');
    try {
        file_put_contents($today . '.part', 'ongoing');
        cronDailyBackup($unavailable, $directory, $log);
        $check($log === [] && file_get_contents($today . '.part') === 'ongoing', 'A second cron touched an active export');
    } finally {
        fclose($lock);
    }
    $previousLog = ini_set('error_log', $directory . 'test.log');
    try {
        cronDailyBackup($unavailable, $directory, $log);
    } finally {
        if ($previousLog !== false) {
            ini_set('error_log', $previousLog);
        }
    }
    $check(count($log) === 1 && str_starts_with($log[0], 'Chyba') && !str_contains($log[0], 'private-diagnostic'), 'Failure not reported safely');
    if ($previousLog !== false) {
        $diagnostics = (string)file_get_contents($directory . 'test.log');
        $check(str_contains($diagnostics, 'cron database backup failed') && !str_contains($diagnostics, 'private-diagnostic'), 'Private error in operational log');
    }
    $check(is_file($old) && !file_exists($today . '.part') && !koraDailyBackupComplete($today), 'Retention or publication on failure');
    file_put_contents($today, $header . KORA_BACKUP_END);
    $log = [];
    cronDailyBackup($unavailable, $directory, $log);
    $check($log === [] && koraDailyBackupComplete($today) && !file_exists($old) && is_file($manual), 'Daily retention or repeat run');
} finally {
    foreach ([$today, $today . '.part', $old, $manual, $lockPath, $directory . 'test.log'] as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
    rmdir($directory);
}
echo "SQL backup and restore checks: {$checks} OK\n";
