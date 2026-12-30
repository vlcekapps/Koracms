<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (($argv[1] ?? '') !== '--isolated') {
    fwrite(STDERR, "Run with --isolated on a local test server with create/drop privileges.\n");
    exit(2);
}

require_once dirname(__DIR__) . '/lib/backup.php';
require_once dirname(__DIR__) . '/lib/migration.php';

function rehearsalCheck(bool $ok, string $step): void
{
    if (!$ok) {
        throw new RuntimeException($step);
    }
}

/** @return array{int,string,string} */
function rehearsalRun(string $root, string $schema, string $code): array
{
    rehearsalCheck($schema === basename(dirname($root)) . '_' . basename($root), 'Mismatched rehearsal site and database');
    $env = getenv();
    $env['KORA_REHEARSAL_DB'] = $schema;
    $env['KORA_DISABLE_OUTBOUND_MAIL'] = '1';
    $process = proc_open(
        [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=',
        '-d', 'session.save_handler=files', '-d', 'session.save_path=../private/sessions', '-r', $code],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $root . '/web',
        $env
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start test process.');
    }
    fclose($pipes[0]);
    $html = (string)stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $errors = (string)stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    return [proc_close($process), $html, $errors];
}

function rehearsalWav(string $samples): string
{
    // Mono PCM, 8 kHz, 8 bits per sample. Equal sizes must not hide a swapped file.
    return 'RIFF' . pack('V', 36 + strlen($samples)) . 'WAVEfmt '
        . pack('VvvVVvv', 16, 1, 1, 8000, 8000, 1, 8) . 'data' . pack('V', strlen($samples)) . $samples;
}

function rehearsalMediaCheck(string $site, string $schema, int $id, string $filename, string $visibility, ?string $bytes): void
{
    // The real endpoint exits. Run it locally and keep the status separate from its binary stdout.
    $probe = <<<'PHP'
$_SERVER['REQUEST_METHOD'] = 'GET';
require 'db.php';
$_GET = ['id' => (string)$id];
$_SESSION = $editor ? ['cms_logged_in' => true, 'cms_user_role' => 'editor'] : [];
$media = mediaGetById($id);
$public = $visibility === 'public';
$listed = mediaGetPublicByStoredFilename($filename);
if ($media === null || (int)$media['id'] !== $id || mediaStoredFilename($media) !== $filename
    || $media['visibility'] !== $visibility || mediaIsPublic($media) !== $public
    || ($public ? (int)($listed['id'] ?? 0) !== $id : $listed !== null)
    || mediaFileUrl($media) !== ($public ? '/uploads/media/' . $filename : '/media/file.php?id=' . $id)) {
    fwrite(STDERR, 'Wrong media identity, visibility or URL');
    exit(1);
}
require_once 'lib/backup_files.php';
$inventory = backupFileCheck(db_connect(), 'media', 0);
if ($inventory['records'] !== 2 || $inventory['files'] !== 2 || count($inventory['issues']) !== ($present ? 0 : 2)) {
    fwrite(STDERR, 'Unexpected media inventory after restore');
    exit(1);
}
$path = mediaOriginalPath($media);
if ($path === '' || is_file($path) !== $present || ($present && filesize($path) !== (int)$media['file_size'])
    || file_exists(mediaOriginalPath($media, $public ? 'private' : 'public'))) {
    fwrite(STDERR, 'Wrong media location or size');
    exit(1);
}
http_response_code(200);
register_shutdown_function(static function (): void {
    fwrite(STDERR, (string)http_response_code());
});
require 'media/file.php';
PHP;
    foreach ($visibility === 'private' ? [true, false] : [false] as $editor) {
        $arguments = var_export([$id, $filename, $visibility, $bytes !== null, $editor], true);
        [$code, $body, $status] = rehearsalRun(
            $site,
            $schema,
            '[$id, $filename, $visibility, $present, $editor] = ' . $arguments . ';' . $probe
        );
        $available = $bytes !== null && ($visibility === 'public' || $editor);
        $step = basename($site) . ' media #' . $id . ($editor ? ' (editor)' : ' (guest)');
        rehearsalCheck($code === 0 && $status === ($available ? '200' : '404'), $step . ' unexpected response: ' . $status);
        rehearsalCheck($body === ($available ? $bytes : 'Soubor nebyl nalezen.'), $step . ' unexpected file contents');
    }
}

function rehearsalClean(string $root): void
{
    $entries = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($entries as $entry) {
        $path = $entry->getPathname();
        if ($entry->isLink() || !$entry->isDir()) {
            unlink($path);
        } else {
            rmdir($path);
        }
    }
    rmdir($root);
}

$dsn = 'mysql:host=127.0.0.1;port=3306;charset=utf8mb4';
$login = getenv('KORA_REHEARSAL_USER') ?: 'root';
$secret = (string)getenv('KORA_REHEARSAL_PASSWORD');
$connection = new PDO($dsn, $login, $secret, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$prefix = 'kora_rc_' . bin2hex(random_bytes(10));
$workspace = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $prefix;
$sourceRoot = $workspace . '/source';
$root = $workspace . '/target';
$web = $root . '/web';
$owned = [];
rehearsalCheck(mkdir($workspace, 0700), 'Cannot create private workspace');
try {
    $repo = dirname(__DIR__);
    $files = ['VERSION', 'auth.php', 'db.php', 'install.php', 'migrate.php', 'cron.php', 'media/file.php',
        'themes/default/theme.json', 'lib/third-party/shop/QrCode.php'];
    foreach (glob($repo . '/lib/*.php') ?: [] as $library) {
        $files[] = 'lib/' . basename($library);
    }
    // Only the disposable copies have this configuration. No credentials in files or arguments.
    $config = <<<'PHP'
<?php
$GLOBALS['server'] = '127.0.0.1;port=3306';
$GLOBALS['user'] = getenv('KORA_REHEARSAL_USER') ?: 'root';
$GLOBALS['pass'] = (string)getenv('KORA_REHEARSAL_PASSWORD');
$GLOBALS['database'] = getenv('KORA_REHEARSAL_DB');
if (!is_string($GLOBALS['database']) || !preg_match('/^kora_rc_[a-f0-9]{20}_(source|target)$/D', $GLOBALS['database'])) {
    exit(2);
}
define('BASE_URL', '');
define('KORA_STORAGE_DIR', dirname(__DIR__) . '/private');
PHP;
    // mediaOriginalPath() resolves public files relative to the loaded library, not the database.
    foreach ([$sourceRoot, $root] as $site) {
        foreach (['web/lib/third-party/shop', 'web/themes/default', 'web/media', 'private/backups', 'private/sessions'] as $folder) {
            rehearsalCheck(mkdir($site . '/' . $folder, 0700, true), 'Cannot create workspace directories');
        }
        foreach ($files as $file) {
            rehearsalCheck(copy($repo . '/' . $file, $site . '/web/' . $file), 'Missing fixture ' . $file);
        }
        rehearsalCheck(file_put_contents($site . '/web/config.php', $config) === strlen($config), 'Incomplete test configuration');
    }
    $schemas = [];
    foreach (['source', 'target'] as $suffix) {
        $schema = $prefix . '_' . $suffix;
        $connection->exec('CREATE DATABASE ' . koraSqlQuoteIdentifier($schema) . ' CHARACTER SET utf8mb4');
        $owned[] = $schema;
        $schemas[] = new PDO($dsn . ';dbname=' . $schema, $login, $secret, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }
    [$source, $target] = $schemas;
    $install = <<<'PHP'
$_SERVER['REQUEST_METHOD'] = 'POST';
require 'db.php';
$_POST = [
    'csrf_token' => csrfToken(), 'admin_email' => 'admin@example.test', 'site_profile' => 'custom',
    'site_name' => 'Test & obnova', 'admin_pass' => 'TestOnly-1234', 'admin_pass2' => 'TestOnly-1234',
];
PHP;
    $invalid = <<<'PHP'
$_POST['site_profile'] = [];
$_POST['admin_pass'] = 'čččč';
$_POST['admin_email'] = ['invalid'];
require 'install.php';
PHP;
    $fixtureVersion = $sourceRoot . '/web/VERSION';
    rehearsalCheck(rename($fixtureVersion, $fixtureVersion . '.hold'), 'Cannot simulate incomplete package');
    [$code, $html, $errors] = rehearsalRun($sourceRoot, $owned[0], $install . "require 'install.php';");
    rehearsalCheck($code === 0 && $errors === '' && str_contains($html, 'Verzi systému nelze ověřit')
        && koraBackupTableNames($source) === [], 'Missing VERSION created data or PHP errors: ' . $errors);
    rehearsalCheck(rename($fixtureVersion . '.hold', $fixtureVersion), 'Cannot restore test VERSION');
    [$code, $html, $errors] = rehearsalRun($sourceRoot, $owned[0], $install . $invalid);
    rehearsalCheck($code === 0 && $errors === '' && str_contains($html, 'Test &amp; obnova')
        && !str_contains($html, 'TestOnly-1234') && !str_contains($html, 'čččč'), 'Invalid installation request');
    foreach (['site_profile', 'admin_pass', 'admin_pass2', 'admin_email'] as $key) {
        rehearsalCheck(
            str_contains($html, 'id="install-error-' . $key . '"')
            && str_contains($html, 'href="#' . $key)
            && preg_match('/<input[^>]*name="' . $key . '"[^>]*aria-invalid="true"[^>]*aria-describedby="[^"]*install-error-' . $key . '"/', $html),
            'Missing field error ' . $key
        );
    }
    rehearsalCheck(koraBackupTableNames($source) === ['cms_rate_limit'], 'Invalid setup created application data');
    [$code, $html, $errors] = rehearsalRun($sourceRoot, $owned[0], $install . "require 'install.php';");
    rehearsalCheck($code === 0 && $errors === '' && str_contains($html, 'class="standalone-success"'), 'Installation failed: ' . $errors);
    $tables = koraBackupTableNames($source);
    $release = trim((string)file_get_contents(dirname(__DIR__) . '/VERSION'));
    rehearsalCheck(migrationReadState($source) === ['version' => $release, 'attempt' => ''], 'Installation did not record its version');
    rehearsalCheck(count($tables) > 80 && in_array('cms_users', $tables, true), 'Incomplete installation');
    rehearsalCheck(!(int)$source->query("SELECT COUNT(*) FROM cms_settings WHERE `key` = 'admin_password'")->fetchColumn(), 'Legacy password copied');
    $source->exec("INSERT INTO cms_blogs (id, name, slug) VALUES (2, 'Druhý', 'druhy')");
    foreach (['cms_articles', 'cms_pages'] as $table) {
        $insert = $source->prepare("INSERT INTO $table (blog_id, title, slug, content) VALUES (?, ?, 'stejna-adresa', ?)");
        foreach ([1, 2] as $blog) {
            $insert->execute([$blog, "Blog $blog", "Čtení; O'Brien\nPříloha \\ soubor\0"]);
        }
    }
    $mediaFiles = [
        41 => ['public', 'web/uploads/media', 'm_rehearsal_public.wav', rehearsalWav("\x00\x40\x80\xff\x80\x40\x00\x80")],
        73 => ['private', 'private/media/files', 'm_rehearsal_private.wav', rehearsalWav("\xff\x80\x40\x00\x40\x80\xff\x80")],
    ];
    $insertMedia = $source->prepare('INSERT INTO cms_media (id, filename, original_name, mime_type, file_size, visibility)
        VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($mediaFiles as $id => [$visibility, $directory, $filename, $bytes]) {
        $folder = $sourceRoot . '/' . $directory;
        rehearsalCheck(is_dir($folder) || mkdir($folder, 0700, true), 'Cannot create source media directory');
        rehearsalCheck(file_put_contents($folder . '/' . $filename, $bytes) === strlen($bytes), 'Incomplete source media');
        $insertMedia->execute([$id, $filename, $visibility . '.wav', 'audio/wav', strlen($bytes), $visibility]);
    }
    foreach ($mediaFiles as $id => [$visibility, $directory, $filename, $bytes]) {
        rehearsalMediaCheck($sourceRoot, $owned[0], $id, $filename, $visibility, $bytes);
    }
    $source->exec("CREATE TABLE unrelated (id INT)");
    $target->exec('CREATE TABLE cms_settings (`key` VARCHAR(80) PRIMARY KEY, value TEXT)');
    [$code, $html, $errors] = rehearsalRun($root, $owned[1], $install . "require 'install.php';");
    rehearsalCheck(
        $code === 0 && $errors === '' && str_contains($html, 'Databáze už obsahuje')
        && !str_contains($html, 'name="admin_pass"') && koraBackupTableNames($target) === ['cms_settings'],
        'Partial installation not protected: ' . $errors
    );
    $target->exec('DROP TABLE cms_settings');
    $handle = tmpfile();
    rehearsalCheck(is_resource($handle), 'Cannot open test stream');
    koraWriteDatabaseBackup($source, $handle, koraBackupTableNames($source));
    rewind($handle);
    $sql = (string)stream_get_contents($handle);
    fclose($handle);
    rehearsalCheck(!str_contains($sql, 'unrelated') && str_ends_with($sql, KORA_BACKUP_END), 'Unexpected dump contents');
    // Execute the unmodified output only on the newly created target.
    $target->exec($sql);
    rehearsalCheck(
        koraBackupTableNames($target) === $tables && (int)$target->query('SELECT @@FOREIGN_KEY_CHECKS')->fetchColumn() === 1,
        'Incomplete replay'
    );
    $rows = 0;
    foreach ($tables as $table) {
        rehearsalCheck(koraSqlCreateTableStatement($source, $table) === koraSqlCreateTableStatement($target, $table), 'Schema changed: ' . $table);
        $select = 'SELECT * FROM ' . koraSqlQuoteIdentifier($table);
        $before = $source->query($select)->fetchAll(PDO::FETCH_NUM);
        $after = $target->query($select)->fetchAll(PDO::FETCH_NUM);
        sort($before);
        sort($after);
        rehearsalCheck($before === $after, 'Rows changed: ' . $table);
        $rows += count($before);
    }
    echo 'Restore: ' . count($tables) . ' tables, ' . $rows . " rows matched.\n";
    // SQL restores the catalogue only. Check both missing originals before copying either one.
    foreach ($mediaFiles as $id => [$visibility, $directory, $filename]) {
        rehearsalMediaCheck($root, $owned[1], $id, $filename, $visibility, null);
    }
    foreach ($mediaFiles as [$visibility, $directory, $filename, $bytes]) {
        $from = $sourceRoot . '/' . $directory . '/' . $filename;
        $folder = $root . '/' . $directory;
        $to = $folder . '/' . $filename;
        rehearsalCheck(is_dir($folder) || mkdir($folder, 0700, true), 'Cannot create target media directory');
        rehearsalCheck(!is_link($from) && file_get_contents($from) === $bytes && !file_exists($to) && !is_link($to)
            && copy($from, $to) && file_get_contents($to) === $bytes, 'Failed to restore ' . $visibility . ' media');
    }
    foreach ($mediaFiles as $id => [$visibility, $directory, $filename, $bytes]) {
        rehearsalMediaCheck($root, $owned[1], $id, $filename, $visibility, $bytes);
    }
    echo "Media restore: SQL-only 404, public and private originals, IDs and access OK.\n";
    $hash = (string)$target->query("SELECT password FROM cms_users WHERE is_superadmin = 1")->fetchColumn();
    rehearsalCheck(password_verify('TestOnly-1234', $hash), 'Restored administrator not usable');
    $migration = "require 'migrate.php';";
    $version = static fn (): string => (string)$target->query("SELECT value FROM cms_settings WHERE `key` = 'migration_version'")->fetchColumn();
    $beforeInvalid = migrationReadState($target);
    rehearsalCheck(file_put_contents($web . '/VERSION', 'bad-package') !== false, 'Cannot simulate invalid package');
    [$code, $output, $errors] = rehearsalRun($root, $owned[1], $migration);
    rehearsalCheck($code === 1 && str_contains($errors, 'Verzi systému nelze ověřit')
        && migrationReadState($target) === $beforeInvalid, 'Invalid VERSION did not prevent migration: ' . $errors);
    rehearsalCheck(copy($repo . '/VERSION', $web . '/VERSION'), 'Cannot restore test VERSION');
    $target->exec("UPDATE cms_settings SET value = '99999.0.0' WHERE `key` = 'migration_version'");
    [$code, $output, $errors] = rehearsalRun($root, $owned[1], $migration);
    rehearsalCheck($code === 1 && str_contains($errors, 'novější') && $version() === '99999.0.0'
        && migrationReadState($target)['attempt'] === '', 'Downgrade was not blocked: ' . $errors);
    // A site installed without migration_version may already have deliberately empty zones.
    $target->exec("DELETE FROM cms_settings WHERE `key` = 'migration_version'");
    $lockKey = "CONCAT('kora:migrate:', LEFT(SHA2(DATABASE(), 256), 48))";
    rehearsalCheck((int)$target->query("SELECT GET_LOCK($lockKey, 0)")->fetchColumn() === 1, 'Cannot acquire test lock');
    try {
        [$code, $output, $errors] = rehearsalRun($root, $owned[1], $migration);
        rehearsalCheck($code === 1 && str_contains($errors, 'zamknout')
            && migrationReadState($target) === ['version' => '', 'attempt' => ''], 'Concurrent migration not blocked: ' . $errors);
    } finally {
        $target->query("SELECT RELEASE_LOCK($lockKey)");
    }
    $target->exec("UPDATE cms_settings SET value = 'Starý úvod' WHERE `key` = 'home_intro'");
    $target->exec("UPDATE cms_settings SET value = '1' WHERE `key` = 'visitor_counter_enabled'");
    $widgetCount = static fn (): int => (int)$target->query("SELECT COUNT(*) FROM cms_widgets")->fetchColumn();
    [$code, $output, $errors] = rehearsalRun($root, $owned[1], $migration);
    rehearsalCheck($code === 0 && $errors === '' && $widgetCount() === 0, 'Unversioned widget configuration changed: ' . $errors);
    $target->exec("DELETE FROM cms_settings WHERE `key` = 'migration_attempt'");
    $target->exec("UPDATE cms_settings SET value = '3.2.0' WHERE `key` = 'migration_version'");
    $target->exec('DROP TABLE cms_widgets');
    $legacy = $web . '/uploads/backups';
    mkdir($legacy, 0700, true);
    file_put_contents($legacy . '/same.sql', 'earlier');
    $private = $root . '/private/backups/same.sql';
    file_put_contents($private, 'different');
    [$code, $output, $errors] = rehearsalRun($root, $owned[1], $migration);
    rehearsalCheck(
        $code === 1 && str_contains($errors, 'uploads/backups') && $version() === '3.2.0'
        && file_get_contents($private) === 'different' && file_get_contents($legacy . '/same.sql') === 'earlier',
        'Conflicting file was not preserved: ' . $errors
    );
    $interrupted = migrationReadState($target);
    rehearsalCheck(str_starts_with($interrupted['attempt'], 'started:' . $release . ':')
        && migrationAssessment($release, $interrupted)['attention'], 'Missing interrupted migration marker');
    file_put_contents($private, 'earlier');
    file_put_contents($legacy . '/other.sql', 'new');
    $target->exec('ALTER TABLE cms_tags DROP INDEX uq_tags_blog_slug,
        ADD UNIQUE KEY slug (slug), ADD INDEX uq_tags_blog_slug (blog_id, slug)');
    $target->exec('ALTER TABLE cms_pages DROP INDEX uq_pages_scope_slug');
    $target->exec("INSERT INTO cms_pages (blog_id, title, slug) VALUES (2, 'Test duplicate', 'stejna-adresa')");
    $duplicate = (int)$target->lastInsertId();
    [$code, $output, $errors] = rehearsalRun($root, $owned[1], $migration);
    rehearsalCheck($code === 1 && str_contains($errors, '1062') && !str_contains($errors, 'stejna-adresa')
        && $version() === '3.2.0' && !str_contains($output, 'úspěšně'), 'Index failure not handled: ' . $errors);
    rehearsalCheck(
        str_contains($errors, 'uq_tags_blog_slug')
        && $target->query("SHOW INDEX FROM cms_tags WHERE Key_name = 'slug'")->fetch() !== false,
        'Global slug constraint removed before verifying scoped uniqueness'
    );
    $target->exec('ALTER TABLE cms_tags DROP INDEX uq_tags_blog_slug');
    $target->exec('DELETE FROM cms_pages WHERE id = ' . $duplicate);
    $previous = migrationReadState($target);
    rehearsalCheck($previous['attempt'] !== $interrupted['attempt'], 'Failed retry did not invalidate old confirmation');
    foreach ([1, 2] as $attempt) {
        [$code, $output, $errors] = rehearsalRun($root, $owned[1], $migration);
        rehearsalCheck(
            $code === 0 && $errors === '' && $version() === $release,
            'Migration attempt ' . $attempt . ': ' . $errors
        );
        $completed = migrationReadState($target);
        rehearsalCheck(str_starts_with($completed['attempt'], 'done:' . $release . ':')
            && !migrationAssessment($release, $completed)['attention']
            && migrationReview($release, $previous) !== migrationReview($release, $completed), 'Completion marker not updated');
        $previous = $completed;
        rehearsalCheck(
            $target->query("SHOW INDEX FROM cms_tags WHERE Key_name = 'slug'")->fetch() === false
            && $target->query("SHOW INDEX FROM cms_tags WHERE Key_name = 'uq_tags_blog_slug' AND Non_unique = 0")->fetch() !== false,
            'Legacy index not replaced after repair'
        );
        if ($attempt === 1) {
            $types = $target->query("SELECT widget_type FROM cms_widgets")->fetchAll(PDO::FETCH_COLUMN);
            foreach (['intro', 'visitor_stats', 'search'] as $type) {
                rehearsalCheck(count(array_keys($types, $type, true)) === 1, 'Expected one legacy widget: ' . $type);
            }
            $target->exec('DELETE FROM cms_widgets');
        } else {
            rehearsalCheck($widgetCount() === 0, 'Repeat migration reintroduced removed widgets');
        }
        foreach (['cms_articles', 'cms_pages'] as $table) {
            rehearsalCheck((int)$target->query("SELECT COUNT(*) FROM $table WHERE slug = 'stejna-adresa'")->fetchColumn() === 2, 'Cross-blog slug changed');
        }
    }
    rehearsalCheck(!is_file($legacy . '/same.sql') && !is_file($legacy . '/other.sql')
        && file_get_contents($private) === 'earlier' && file_get_contents(dirname($private) . '/other.sql') === 'new', 'Incomplete transfer');
    echo "Installation, restore, conflict recovery and repeat migration OK.\n";

    // A real cron also processes mail, orders and every expired row. Only run it on this restored fixture.
    $target->exec("INSERT INTO cms_settings (`key`, value) VALUES ('module_reservations','1')
        ON DUPLICATE KEY UPDATE value='1'");
    $target->exec("INSERT INTO cms_res_resources (name,slug) VALUES ('Cron','cron-expiry')");
    $room = (int)$target->lastInsertId();
    $target->exec("INSERT INTO cms_res_bookings (resource_id,booking_date,start_time,end_time,status,admin_note) VALUES
        ($room,'2020-01-01','09:00','10:00','confirmed',NULL),
        ($room,'2020-01-01','10:00','11:00','pending','Private note'),
        ($room,'2020-01-01','11:00','12:00','rejected',NULL),
        ($room,'2099-01-01','09:00','10:00','pending',NULL)");
    $target->exec("UPDATE cms_settings SET value = '1' WHERE `key` = 'chat_retention_days'");
    $target->exec("INSERT INTO cms_rate_limit (id, attempts, window_start, expires_at)
        VALUES ('expired', 1, NOW() - INTERVAL 2 HOUR, NOW() - INTERVAL 1 HOUR),
               ('active', 1, NOW(), NOW() + INTERVAL 1 HOUR)");
    $target->exec("INSERT INTO cms_chat (name, email, web, message, status, public_visibility, created_at, updated_at)
        VALUES ('Old', '', '', 'old', 'handled', 'hidden', NOW() - INTERVAL 10 DAY, NOW() - INTERVAL 10 DAY)");
    $chatId = (int)$target->lastInsertId();
    $target->exec("INSERT INTO cms_chat_history (chat_id, message) VALUES ($chatId, 'history')");
    $target->exec("INSERT INTO cms_chat_replies (chat_id, name, message) VALUES ($chatId, 'test', 'reply')");
    $target->exec("INSERT INTO cms_chat (name, email, web, message, status, public_visibility)
        VALUES ('New', '', '', 'recent', 'handled', 'hidden')");
    $logs = $root . '/private/logs';
    rehearsalCheck(is_dir($logs) || mkdir($logs, 0700), 'Cannot create log directory');
    $old = $logs . '/csp_reports-old.jsonl';
    $new = $logs . '/csp_reports-recent.jsonl';
    file_put_contents($old, "{}\n");
    file_put_contents($new, "{}\n");
    touch($old, time() - 31 * 86400);
    [$code, $output, $errors] = rehearsalRun(
        $root,
        $owned[1],
        "require 'cron.php'; foreach (runKoraCron(db_connect()) as \$message) { echo \$message . PHP_EOL; }"
    );
    rehearsalCheck($code === 0 && $errors === '' && !str_contains($output, 'Chyba'), 'Cron: ' . $errors . $output);
    rehearsalCheck(
        $target->query("SELECT id FROM cms_rate_limit WHERE id IN ('expired', 'active')")->fetchAll(PDO::FETCH_COLUMN) === ['active'],
        'Wrong rate limit cleanup'
    );
    rehearsalCheck($target->query("SELECT message FROM cms_chat")->fetchAll(PDO::FETCH_COLUMN) === ['recent']
        && !(int)$target->query("SELECT COUNT(*) FROM cms_chat_history WHERE chat_id = $chatId")->fetchColumn()
        && !(int)$target->query("SELECT COUNT(*) FROM cms_chat_replies WHERE chat_id = $chatId")->fetchColumn(), 'Wrong chat cleanup');
    $timestamp = (string)$target->query("SELECT value FROM cms_settings WHERE `key` = 'cron_last_run_at'")->fetchColumn();
    rehearsalCheck(strtotime($timestamp) >= time() - 300 && !is_file($old) && is_file($new), 'Cron heartbeat or log retention');
    $backups = glob($root . '/private/backups/kora_backup_*.sql') ?: [];
    rehearsalCheck(count($backups) === 1 && koraDailyBackupComplete($backups[0]) && !is_file($backups[0] . '.part')
        && !glob($web . '/uploads/backups/*.sql'), 'Daily backup not complete and private');
    $result = static fn () => json_decode((string)$target->query("SELECT value FROM cms_settings WHERE `key` = 'cron_last_result'")->fetchColumn(), true);
    rehearsalCheck($result() === ['at' => $timestamp, 'issues' => []], 'Wrong result of completed cron');
    $visit = $target->prepare("INSERT INTO cms_page_views (created_at, page_type, page_url, ip_hash)
        VALUES (CURDATE() - INTERVAL ? DAY, 'page', '/statistika', 'test')");
    foreach (range(16, 1) as $age) {
        $visit->execute([$age]);
    }
    $cronCode = "require 'cron.php'; echo implode(PHP_EOL, runKoraCron(db_connect()));";
    foreach ([9, 2] as $remaining) {
        [$code, $output, $errors] = rehearsalRun($root, $owned[1], $cronCode);
        $batch = $result();
        rehearsalCheck($code === 0 && $errors === '' && $batch['issues'] === []
            && ($batch['statistics'] ?? null) === ['processed' => 7, 'remaining' => $remaining]
            && str_contains($output, 'Počet zbývajících dní: ' . $remaining . '.'),
            'Progress must not raise a cron failure: ' . $errors . $output);
    }
    // Otevření administrace dokončí dávku mezi běhy cronu.
    [$code, $output, $errors] = rehearsalRun($root, $owned[1], "require 'db.php'; echo (int)statsCleanup();");
    rehearsalCheck($code === 0 && $errors === '' && $output === '1', 'Admin batch did not finish.');
    $completedMessage = 'Přepočet návštěvnosti byl dokončen.';
    // Chyba zápisu historie nesmí spotřebovat jednorázové oznámení.
    $target->exec('ALTER TABLE cms_log RENAME COLUMN detail TO unavailable_detail');
    [$code, $output, $errors] = rehearsalRun($root, $owned[1], $cronCode);
    rehearsalCheck($code === 0 && $result() === $batch && !str_contains($output, $completedMessage)
        && str_contains($output, 'Chyba uložení výsledku cronu') && str_contains($errors, 'Chyba uložení výsledku cronu'),
        'Failed history write lost progress or reported completion: ' . $errors . $output);
    $target->exec('ALTER TABLE cms_log RENAME COLUMN unavailable_detail TO detail');
    foreach ([true, false] as $first) {
        [$code, $output, $errors] = rehearsalRun($root, $owned[1], $cronCode);
        rehearsalCheck($code === 0 && $errors === '' && !isset($result()['statistics'])
            && $result()['issues'] === [] && str_contains($output, $completedMessage) === $first,
            'Cron must report completion once after an admin batch: ' . $errors . $output);
    }
    $history = $target->query("SELECT detail FROM cms_log WHERE action = 'cron' AND detail LIKE '%Přepočet návštěvnosti%' ORDER BY id")
        ->fetchAll(PDO::FETCH_COLUMN);
    rehearsalCheck(count($history) === 3 && str_contains($history[0], 'zbývajících dní: 9.')
        && str_contains($history[1], 'zbývajících dní: 2.') && str_contains($history[2], $completedMessage),
        'Expected exactly two progress entries and a single completion in cron history.');
    $target->exec('ALTER TABLE cms_stats_content_daily RENAME COLUMN total_views TO unavailable_views');
    [$code, $output, $errors] = rehearsalRun($root, $owned[1], $cronCode);
    rehearsalCheck($code === 0 && str_contains($errors, 'statistics aggregation failed')
        && str_contains($output, 'Přepočet návštěvnosti selhal.') && !str_contains($output, 'SQLSTATE')
        && ($result()['issues'] ?? null) === ['statistics'] && !isset($result()['statistics']),
        'An unavailable aggregate must not look like a pending batch.');
    $target->exec('ALTER TABLE cms_stats_content_daily RENAME COLUMN unavailable_views TO total_views');
    [$code, $output, $errors] = rehearsalRun($root, $owned[1], $cronCode);
    rehearsalCheck($code === 0 && $errors === '' && str_contains($output, $completedMessage)
        && $result()['issues'] === [], 'Missing recovery after statistics failure.');
    echo "Statistics cron progress, admin completion, history and recovery OK.\n";
    [$code, $output, $errors] = rehearsalRun(
        $root,
        $owned[1],
        "require 'cron.php'; runKoraCron(db_connect(), __DIR__ . '/db.php');"
    );
    rehearsalCheck(
        $code === 0 && $errors === '' && ($result()['issues'] ?? null) === ['backup'],
        'Cron did not distinguish a failed backup from a missing heartbeat: ' . $errors . $output
    );
    // Neplatná lokální hodnota se odmítne ještě před sestavením síťového požadavku.
    $target->exec("INSERT INTO cms_settings (`key`, value) VALUES ('module_shop', '1') ON DUPLICATE KEY UPDATE value='1'");
    $target->exec("INSERT INTO cms_shop_payment_methods (name,account_number,iban,fio_token_encrypted)
        VALUES ('Test', 'local-only', 'local-only', 'invalid-local-fixture')");
    [$code, $output, $errors] = rehearsalRun($root, $owned[1], "require 'cron.php'; runKoraCron(db_connect());");
    rehearsalCheck(
        $code === 0 && $errors === '' && ($result()['issues'] ?? null) === ['shop_payments'],
        'Cron did not report shop payment failure safely: ' . $errors . $output
    );
    // Poškozený testovací snapshot zastaví přípravu zprávy ještě před transportem.
    $target->exec("UPDATE cms_shop_payment_methods SET fio_token_encrypted=NULL");
    $target->exec("INSERT INTO cms_shop_orders (order_number,status,customer_name,email,address,city,postal_code,
        country_code,payment_method_id,total_cents,tax_cents,seller_snapshot,legal_snapshot,payment_snapshot,
        token_hash,token_encrypted,token_expires_at,consent_at)
        VALUES ('1000000001','paid','Test','test@example.invalid','Test','Test','10000','CZ',1,100,0,'{','{}',
            '{}','local-only','local-only',NOW(),NOW())");
    [$code, $output, $errors] = rehearsalRun($root, $owned[1], "require 'cron.php'; runKoraCron(db_connect());");
    rehearsalCheck(
        $code === 0 && $errors === '' && ($result()['issues'] ?? null) === ['shop_mail'],
        'Cron did not report shop mail failure safely: ' . $errors . $output
    );
    [$code, $output, $errors] = rehearsalRun($root, $owned[1], "require 'cron.php'; runKoraCron(db_connect());");
    rehearsalCheck(
        $code === 0 && $errors === '' && ($result()['issues'] ?? null) === []
        && (int)$target->query("SELECT COUNT(*) FROM cms_shop_orders WHERE status='paid' AND mail_attempts=1
            AND mail_retry_at>NOW() AND mail_last_error<>''")->fetchColumn() === 1,
        'Stale failure or premature retry: ' . $errors . $output
    );
    rehearsalCheck($target->query("SELECT status FROM cms_res_bookings WHERE resource_id=$room ORDER BY id")->fetchAll(PDO::FETCH_COLUMN)
        === ['completed', 'cancelled', 'rejected', 'pending']
        && (int)$target->query("SELECT COUNT(*) FROM cms_res_bookings WHERE resource_id=$room AND status='cancelled'
            AND admin_note='Private note' AND cancelled_at IS NOT NULL")->fetchColumn() === 1
        && $target->query("SELECT event_type FROM cms_res_booking_events e JOIN cms_res_bookings b ON b.id=e.booking_id
            WHERE b.resource_id=$room ORDER BY e.id")->fetchAll(PDO::FETCH_COLUMN) === ['auto_completed', 'auto_cancelled'],
        'Repeated cron did not close expired bookings exactly once');
    $target->exec("INSERT INTO cms_res_bookings (resource_id,booking_date,start_time,end_time,status)
        VALUES ($room,'2020-01-02','10:00','11:00','pending')");
    $unlogged = (int)$target->lastInsertId();
    $target->exec("ALTER TABLE cms_res_booking_events RENAME COLUMN metadata_json TO unavailable_metadata");
    foreach (['0', '1'] as $enabled) {
        $target->exec("UPDATE cms_settings SET value='$enabled' WHERE `key`='module_reservations'");
        [$code, $output, $errors] = rehearsalRun($root, $owned[1], "require 'cron.php'; runKoraCron(db_connect());");
        $entry = json_decode(trim($errors), true);
        $expectedLog = $enabled === '0' ? $errors === '' : (
            ($entry['message'] ?? null) === 'Chyba uzavírání rezervací po termínu'
            && array_keys($entry['context'] ?? []) === ['code']
            && !str_contains($errors, 'metadata_json')
        );
        rehearsalCheck($code === 0 && $expectedLog && ($result()['issues'] ?? null) === ($enabled === '1' ? ['booking_expiry'] : [])
            && (int)$target->query("SELECT COUNT(*) FROM cms_res_bookings WHERE id=$unlogged
                AND status='pending' AND cancelled_at IS NULL AND admin_note IS NULL")->fetchColumn() === 1,
            'Disabled module or failed history write changed a booking: ' . $errors . $output);
    }
    $target->exec("ALTER TABLE cms_res_booking_events RENAME COLUMN unavailable_metadata TO metadata_json");
    $target->exec("ALTER TABLE cms_res_resources DROP COLUMN reminder_message");
    $target->exec("ALTER TABLE cms_board_publication_events DROP COLUMN attachment_checksum");
    foreach (['1', '0'] as $enabled) {
        $target->prepare("INSERT INTO cms_settings (`key`, value) VALUES ('module_board', ?), ('module_reservations', ?)
            ON DUPLICATE KEY UPDATE value=VALUES(value)")->execute([$enabled, $enabled]);
        [$code, $output, $errors] = rehearsalRun(
            $root,
            $owned[1],
            "require 'cron.php'; echo implode(PHP_EOL, runKoraCron(db_connect()));"
        );
        $expectedIssues = $enabled === '1' ? ['publishing', 'reservations'] : [];
        rehearsalCheck(
            $code === 0 && $errors === '' && ($result()['issues'] ?? null) === $expectedIssues
            && substr_count($output, 'Ověřte migraci') === count($expectedIssues),
            'Missing schema did not respect module state: ' . $errors . $output
        );
    }
    echo "Isolated cron, retention, daily backup and failure reporting OK.\n";
} finally {
    try {
        foreach ($owned as $schema) {
            $connection->exec('DROP DATABASE ' . koraSqlQuoteIdentifier($schema));
        }
    } finally {
        rehearsalClean($workspace);
    }
}
