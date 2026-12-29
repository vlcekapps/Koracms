<?php

declare(strict_types=1);

namespace KoraBoardAvailabilityTest;

use PDO;
use RuntimeException;
use Throwable;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/test_sqlite.php';

const BASE_URL = '/kora';
const NOTICE = 'Příloha není dostupná ke stažení.';
const TODAY = '2026-10-19';

final class EndpointExit extends RuntimeException
{
}

function check(bool $ok, string $label): void
{
    $GLOBALS['checks']++;
    if (!$ok) {
        throw new RuntimeException($label);
    }
}

function db_connect(): PDO
{
    return $GLOBALS['pdo'];
}

function getSetting(string $key, string $fallback = ''): string
{
    return $key === 'board_public_label' ? 'Vývěska' : $fallback;
}

function siteUrl(string $path): string
{
    return BASE_URL . $path;
}

function isModuleEnabled(string $module): bool
{
    return $module === 'board';
}

function currentUserHasCapability(string $capability): bool
{
    return $capability === $GLOBALS['capability'];
}

function checkMaintenanceMode(): void {}
function trackPageView(string $type, int $id): void {}
function sendNoStoreNoIndexHeaders(): void {}
function sendNoSniffHeader(): void {}

function renderContent(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

// Capture the real file responder without letting it discard the CLI capture buffer.
function ob_get_level(): int
{
    return 0;
}

function header(string $header): void
{
    $GLOBALS['headers'][] = $header;
}

/** @param array<string,mixed> $page */
function renderPublicPage(array $page): void
{
    extract($page['view_data'], EXTR_SKIP);
    $currentDate = TODAY;
    $GLOBALS['viewData'] = $page['view_data'];
    require $GLOBALS['root'] . '/' . $page['view'] . '.php';
}

/**
 * @param array<string,string> $query
 * @return array{status:int,body:string,headers:string}
 */
function request(string $controller, array $query, string $method = 'GET'): array
{
    clearstatcache();
    $_GET = $query;
    $_SERVER['REQUEST_METHOD'] = $method;
    $GLOBALS['headers'] = [];
    http_response_code(200);
    ob_start();
    try {
        require $GLOBALS['root'] . '/board/' . $controller . '.php';
    } catch (EndpointExit $exit) {
        // Normal end of a download or a 404 response.
    } finally {
        $body = (string)ob_get_clean();
    }
    return ['status' => (int)http_response_code(), 'body' => $body, 'headers' => implode("\n", $GLOBALS['headers'])];
}

function fixture(string $relative, string $bytes): void
{
    $path = $GLOBALS['root'] . '/' . $relative;
    $GLOBALS['files'][] = $path;
    if (file_put_contents($path, $bytes) !== strlen($bytes)) {
        throw new RuntimeException('Cannot write fixture ' . $relative);
    }
}

function source(string $relative): string
{
    $source = file_get_contents(dirname(__DIR__) . '/' . $relative);
    if (!is_string($source) || !str_starts_with($source, '<?php')) {
        throw new RuntimeException('Cannot load ' . $relative);
    }
    return $source;
}

function checkFile(int $id, ?string $bytes): void
{
    foreach (['GET', 'HEAD'] as $method) {
        $result = request('file', ['id' => (string)$id], $method);
        $label = 'Document ' . $id . ' ' . $method;
        check($result['status'] === ($bytes === null ? 404 : 200), $label . ' status');
        check($result['body'] === ($method === 'HEAD' ? '' : ($bytes ?? 'Soubor nebyl nalezen.')), $label . ' body');
        check(str_contains($result['headers'], 'Content-Disposition: attachment') === ($bytes !== null), $label . ' disposition');
    }
}

$checks = $exitCode = 0;
$root = sys_get_temp_dir() . '/kora-board-availability-' . bin2hex(random_bytes(12));
$files = $directories = [];
$capability = '';
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new \ErrorException($message, 0, $severity, $file, $line);
});

try {
    foreach (['', '/lib', '/board', '/modules', '/uploads', '/uploads/board', '/uploads/board/images'] as $suffix) {
        if (!mkdir($root . $suffix, 0700)) {
            throw new RuntimeException('Cannot create private fixture directory');
        }
        $directories[] = $root . $suffix;
    }

    // Only pure helpers from the bootstrap; never include project db.php or auth.php.
    $prefix = '<?php namespace ' . __NAMESPACE__ . '; use \PDO; use \PDOException; use \DateTimeImmutable; ';
    $bootstrap = $prefix;
    foreach (['db.php' => ['inputInt', 'h'], 'auth.php' => ['normalizeHttpMethods', 'requireHttpMethods', 'internalRedirectTarget'],
        'lib/content.php' => ['formatFileSize']] as $relative => $names) {
        $source = source($relative);
        foreach ($names as $name) {
            if (preg_match('/^function ' . $name . '\b.*?^\}/ms', $source, $match) !== 1) {
                throw new RuntimeException('Missing production helper ' . $name);
            }
            $bootstrap .= $match[0] . "\n";
        }
    }
    fixture('db.php', $bootstrap);
    foreach (['lib/presentation.php', 'lib/definitions.php', 'lib/pagination.php', 'lib/filedownloads.php',
        'board/index.php', 'board/document.php', 'board/file.php', 'modules/board-index.php', 'modules/board-article.php'] as $relative) {
        $path = str_starts_with($relative, 'modules/') ? 'themes/default/views/' . $relative : $relative;
        fixture($relative, $prefix . str_replace('exit;', 'throw new EndpointExit();', substr(source($path), 5)));
        if (str_starts_with($relative, 'lib/')) {
            require $root . '/' . $relative;
        }
    }

    $pdo = new \KoraTestSqlite('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_STRINGIFY_FETCHES => getenv('KORA_RC_STRINGIFY_FETCHES') === '1']);
    $pdo->createFunction('NOW', static fn (): string => TODAY . ' 12:00:00');
    $pdo->createFunction('CURDATE', static fn (): string => TODAY);
    $pdo->createFunction('DATE_FORMAT', static fn (string $date): string => substr($date, 0, 7));
    $pdo->exec("CREATE TABLE cms_board_categories (id, name, slug, description, meta_title, meta_description, updated_at, sort_order);
        CREATE TABLE cms_board (id INTEGER PRIMARY KEY, title TEXT, slug TEXT, filename TEXT, original_name TEXT, file_size INTEGER,
        image_file TEXT, removal_date TEXT, category_id INTEGER, posted_date TEXT DEFAULT '2025-01-01', is_pinned INTEGER DEFAULT 0,
        is_published INTEGER DEFAULT 1, status TEXT DEFAULT 'published', deleted_at TEXT, publish_at TEXT, unpublish_at TEXT,
        created_at TEXT, preview_token TEXT, description TEXT DEFAULT 'Obsah dokumentu');
        CREATE TABLE cms_board_publication_events (id INTEGER PRIMARY KEY, board_id INTEGER, event_type, event_date, public_path,
        attachment_name, attachment_size, attachment_checksum)");
    $checksum = hash('sha256', 'historical');
    $pdo->prepare("INSERT INTO cms_board_publication_events VALUES (1,1,'published','2025-01-01 10:00:00',
        '/kora/board/doc-1','Historie.txt',10,?)")->execute([$checksum]);
    fixture('uploads/board/native.txt', 'complete');
    fixture('uploads/board/empty.txt', '');
    fixture('uploads/board/images/empty.png', '');
    fixture('uploads/board/images/ok.png', (string)base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
    $insert = $pdo->prepare('INSERT INTO cms_board (id,title,slug,filename,original_name,file_size,image_file,removal_date) VALUES (?,?,?,?,?,?,?,?)');
    foreach ([
        1 => ['restored.txt', 'Zápis.txt', 8, 'missing.png', '2025-12-31'],
        2 => ['empty.txt', '', 0, 'empty.png', null],
        3 => ['native.txt', 'Krátký.txt', 12, '', null],
        4 => ['native.txt', 'Dlouhý.txt', 3, '', null],
        5 => ['', 'Pouze název.txt', 0, '', null],
        6 => ['invalid.ext', '', 0, '', null],
        7 => ['', '', 0, '', null],
        8 => ['native.txt', 'Plán & zápis.txt', 8, 'ok.png', '2025-12-31'],
        9 => ['native.txt', '', 0, '', null],
        10 => ['native.txt', 'Chybná velikost.txt', -1, '', null],
    ] as $id => $row) {
        $insert->execute(array_merge([$id, 'Dokument & ' . $id, 'doc-' . $id], $row));
    }
    $list = request('index', ['scope' => 'all'])['body'];
    check(substr_count($list, NOTICE) === 7 && substr_count($list, ' download=') === 2, 'Listing distinguishes absent, missing and available');
    check(substr_count($list, '8 B') === 2 && !str_contains($list, '12 B'), 'Listing shows actual lengths only');
    check(substr_count($list, '/uploads/board/images/') === 1 && str_contains($list, '/images/ok.png'), 'Only available illustration');
    check(str_contains($list, 'Stáhnout přílohu<span class="sr-only">: Dokument &amp; 8'), 'Names distinguish repeated download links');
    foreach ($GLOBALS['viewData']['items'] as $item) {
        $id = (int)$item['id'];
        $available = $id === 8 || $id === 9;
        $url = '/kora/board/file.php?id=' . $id;
        check(str_contains($list, 'href="/kora/board/doc-' . $id . '"'), 'Listing retains detail ' . $id);
        check(str_contains($list, $url) === $available && ($item['filename'] !== '') === $available, 'Listing and legacy theme link ' . $id);
        $detail = request('document', ['slug' => 'doc-' . $id])['body'];
        check(str_contains($detail, 'Obsah dokumentu') && str_contains($detail, NOTICE) === (!$available && $id !== 7), 'Detail and notice ' . $id);
        check(str_contains($detail, $url) === $available && str_contains($detail, '8 B') === $available, 'Detail action and size ' . $id);
        check(str_contains($detail, '/uploads/board/images/') === ($id === 8), 'Detail illustration ' . $id);
        if ($id === 1) {
            foreach (['Archivní položka', '/board/index.php?scope=archive', 'Evidence zveřejnění', 'Historie.txt', '10 B', $checksum] as $expected) {
                check(str_contains($detail, $expected), 'Archive preserves ' . $expected);
            }
        }
        if ($available) {
            $name = $id === 8 ? 'Plán &amp; zápis.txt' : 'Dokument &amp; 9.txt';
            check(str_contains($detail, 'download="' . $name . '"') && str_contains($list, 'download="' . $name . '"'), 'Download name ' . $id);
        }
        checkFile($id, $available ? 'complete' : null);
    }

    fixture('uploads/board/restored.txt', 'complete');
    checkFile(1, 'complete');
    $restored = request('document', ['slug' => 'doc-1'])['body'];
    check(!str_contains($restored, NOTICE) && str_contains($restored, 'download="Zápis.txt"') && str_contains($restored, $checksum), 'Recovery without rewriting evidence');
    $pdo->exec("UPDATE cms_board SET status='draft', preview_token='preview' WHERE id=8");
    $preview = ['slug' => 'doc-8', 'preview' => 'preview'];
    check(!str_contains(request('document', $preview)['body'], '/board/file.php'), 'Preview token does not grant attachment access');
    checkFile(8, null);
    $capability = 'content_approve_shared';
    check(str_contains(request('document', $preview)['body'], '/board/file.php?id=8'), 'Staff preview allows valid file');
    checkFile(8, 'complete');
    checkFile(3, null);

    echo 'Board availability selftest: OK (' . $checks . ' checks)' . PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, 'Board availability selftest: FAIL: ' . $exception->getMessage() . ' at ' . $exception->getFile() . ':' . $exception->getLine() . PHP_EOL);
    $exitCode = 1;
} finally {
    restore_error_handler();
    foreach (array_reverse($files) as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
    foreach (array_reverse($directories) as $directory) {
        rmdir($directory);
    }
}
exit($exitCode);
