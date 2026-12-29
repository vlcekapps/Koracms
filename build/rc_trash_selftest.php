<?php

declare(strict_types=1);

namespace KoraTrashTest;

use DOMDocument;
use DOMXPath;
use PDO;
use RuntimeException;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const BASE_URL = '/kora';
const TRASH_URL = BASE_URL . '/admin/trash.php?';

function check(bool $valid, string $reason): void
{
    if (!$valid) {
        throw new RuntimeException($reason);
    }
}

set_error_handler(static function (int $level, string $message): void {
    throw new RuntimeException($message);
});

// Load production helpers without bootstrapping configuration, sessions or a real connection.
foreach ([
    'db.php' => ['inputInt', 'h'],
    'admin/layout.php' => ['adminFieldHasError', 'adminFieldErrorId', 'adminFieldAttributes', 'adminRenderFieldError'],
    'lib/presentation.php' => ['loadNavigationLinks', 'normalizePageNavigationOrder', 'normalizeBlogPageNavigationOrder'],
] as $file => $helpers) {
    $source = (string)file_get_contents(dirname(__DIR__) . '/' . $file);
    foreach ($helpers as $helper) {
        check(preg_match('/^function ' . $helper . '\b.*?^\}/ms', $source, $match) === 1, 'Missing helper ' . $helper);
        eval('namespace ' . __NAMESPACE__ . '; use PDO; ' . $match[0]);
    }
}

function db_connect(): PDO { return $GLOBALS['fixture']; }
function requireCapability(string $name): void { $GLOBALS['allowed'] = $name === 'content_manage_shared'; }
function csrfToken(): string { return 'token'; }
function verifyCsrf(): void { $GLOBALS['verified'] = ($_POST['csrf_token'] ?? '') === csrfToken(); }
function adminHeader(string $title): void {}
function adminFooter(): void {}
function logAction(string $action, string $detail): void { $GLOBALS['audit'][] = $action . ' ' . $detail; }
function koraLog(string $level, string $message, array $context): void { $GLOBALS['warnings'][] = $message; }
function articlePublicPath(array $article): string { return '/blog/' . $article['slug']; }
function deleteRedirectsTargetingPath(PDO $pdo, string $path): void {}
function header(string $header): void { $GLOBALS['location'] = substr($header, strlen('Location: ')); }

function request(array $get = [], ?array $post = null): string
{
    $_GET = $get;
    $_POST = $post === null ? [] : $post + ['csrf_token' => csrfToken()];
    $_SERVER['REQUEST_METHOD'] = $post === null ? 'GET' : 'POST';
    $GLOBALS['allowed'] = $GLOBALS['verified'] = false;
    $GLOBALS['location'] = '';
    $source = (string)file_get_contents(dirname(__DIR__) . '/admin/trash.php');
    // SQLite has no row locks. Return to this harness instead of exiting after a redirect.
    $source = str_replace(["require_once __DIR__ . '/layout.php';", ' FOR UPDATE', 'exit;'], ['', '', 'return;'], $source);
    check(!preg_match('/\b(?:require|include)(?:_once)?\b/', $source), 'Unexpected bootstrap');
    ob_start();
    try {
        eval('namespace ' . __NAMESPACE__ . '; use Throwable; use RuntimeException; ?>' . $source);
        check($GLOBALS['allowed'] && ($post === null || $GLOBALS['verified']), 'Missing capability or CSRF check');
        check(!db_connect()->inTransaction(), 'Unfinished transaction');
        return $post === null ? (string)ob_get_contents() : $GLOBALS['location'];
    } finally {
        ob_end_clean();
    }
}

function page(array $get = []): DOMXPath
{
    $doc = new DOMDocument();
    $doc->loadHTML('<meta charset="UTF-8">' . request($get), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $dom = new DOMXPath($doc);
    $ids = [];
    foreach ($dom->query('//*[@id]') as $node) {
        $id = $node->getAttribute('id');
        check(!isset($ids[$id]), 'Duplicate ID: ' . $id);
        $ids[$id] = true;
    }
    foreach ($dom->query('//@for | //@aria-describedby | //@aria-labelledby | //a[starts-with(@href, "#")]/@href') as $attr) {
        foreach (explode(' ', ltrim($attr->value, '#')) as $id) {
            check(isset($ids[$id]), 'Missing target: ' . $id);
        }
    }
    check(!$dom->evaluate('boolean(//form[not(fieldset/legend)] | //input[@type="checkbox" and @checked])'), 'Form grouping or stale consent');
    return $dom;
}

$fixture = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
if (in_array('--stringify', $argv, true)) {
    $fixture->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
}
$audit = $warnings = [];
foreach (['articles', 'news', 'pages', 'events', 'faqs', 'board', 'downloads', 'food_cards', 'podcasts',
    'podcast_shows', 'gallery_albums', 'gallery_photos', 'polls', 'places'] as $table) {
    $fixture->exec("CREATE TABLE cms_{$table} (id INTEGER PRIMARY KEY, title TEXT, name TEXT, question TEXT,
        slug TEXT, deleted_at TEXT, blog_id INTEGER, nav_order INTEGER, blog_nav_order INTEGER, image_file TEXT,
        parent_id INTEGER, album_id INTEGER, show_id INTEGER)");
}
check(str_contains(request(), 'Koš je prázdný.') && !$warnings, 'Empty trash');
$fixture->exec("CREATE TABLE cms_nav_links (id INTEGER, blog_id INTEGER, title TEXT, url TEXT, alt_text TEXT,
    target_blank INTEGER, is_active INTEGER, nav_order INTEGER);
    INSERT INTO cms_nav_links (id, blog_id, title, nav_order) VALUES (9, 3, 'Web', 1), (10, 4, 'Jiný blog', 7);
    INSERT INTO cms_pages (id, title, blog_id, nav_order, blog_nav_order, deleted_at) VALUES
    (1, 'Archiv & <test>', NULL, 1, 0, '2026-01-02'), (2, 'Zprávy', NULL, 1, 0, NULL),
    (3, 'Archiv & <test>', 3, 0, 1, '2026-01-02'), (4, 'Starší', 3, 0, 2, '2026-01-01');
    INSERT INTO cms_gallery_albums (id, name, deleted_at) VALUES (12, 'Léto', '2026-01-01');
    INSERT INTO cms_gallery_photos (id, title, album_id, deleted_at) VALUES (1, '  ', 12, '2026-01-01');
    INSERT INTO cms_podcast_shows (id, title, deleted_at) VALUES (12, 'Hovory', '2026-01-01');
    INSERT INTO cms_podcasts (id, title, show_id, deleted_at) VALUES (1, 'Rozhovor', 12, '2026-01-01')");

$dom = page(['err' => [], 'ok' => [], 'purge_module' => []]);
check($dom->evaluate('boolean(//*[@role="region" and @tabindex="0" and @aria-labelledby]/table/caption)'), 'Scrollable region');
check($dom->evaluate('count(//th[@scope="row"])') === 7.0 && !$dom->evaluate('boolean(//test)'), 'Escaped row headings');
check($dom->evaluate('count(//form[@data-confirm and not(@novalidate) and @autocomplete="off"]//input[@name="confirm_permanent_delete" and @required])') === 7.0,
    'Require fresh confirmation before the dialog');
foreach (['pages-1' => 'Archiv & <test> (ID 1)', 'pages-3' => 'Archiv & <test> (ID 3)', 'gallery_photos-1' => 'Bez názvu (ID 1)'] as $key => $title) {
    $row = "//tr[.//button[@id='trash-{$key}-restore']]";
    foreach (['th', './/label', './/button[@id]', './/button[not(@id)]', './/form/@data-confirm'] as $path) {
        check(str_contains($dom->evaluate("string({$row}/{$path})"), $title), 'Missing context: ' . $key . ' ' . $path);
    }
}
foreach (['gallery_photos' => 'gallery_albums', 'podcasts' => 'podcast_shows'] as $child => $parent) {
    check($dom->evaluate("boolean(//*[@id='trash-{$child}-1-restore-hint']/a[@href='#trash-{$parent}-12-restore'])"), 'Wrong parent');
    check($dom->evaluate("boolean(//button[@id='trash-{$child}-1-restore' and @aria-describedby='trash-{$child}-1-restore-hint'])"), 'Missing restore instructions');
    check(request([], ['module' => $child, 'id' => '1', 'action' => 'restore']) === TRASH_URL
        . ($child === 'podcasts' ? 'err=podcast_parent' : 'err=gallery_parent'), 'Orphan restore');
}
$purge = ['action' => 'purge', 'module' => 'pages', 'id' => '3'];
check(request([], $purge + ['confirm_permanent_delete' => ['1']]) === TRASH_URL . 'err=confirm_purge&purge_module=pages&purge_id=3', 'Unconfirmed purge');
$dom = page(['err' => 'confirm_purge', 'purge_module' => 'pages', 'purge_id' => '3', 'ok' => 'purged']);
check($dom->evaluate('count(//*[@aria-invalid="true"])') === 1.0
    && $dom->evaluate('boolean(//a[@href="#trash-pages-3-purge-confirm"])')
    && $dom->evaluate('boolean(//*[@id="trash-pages-3-purge-confirm" and @aria-invalid="true"])')
    && !$dom->evaluate('boolean(//*[@role="status"])') && !$audit, 'Wrong error target or false success');

$restore = ['action' => 'restore', 'module' => 'pages'];
$fixture->exec("CREATE TRIGGER reject_order BEFORE UPDATE OF nav_order ON cms_nav_links BEGIN SELECT RAISE(ABORT, 'fixture'); END");
check(request([], $restore + ['id' => '3']) === TRASH_URL . 'err=restore_failed'
    && $fixture->query('SELECT deleted_at FROM cms_pages WHERE id = 3')->fetchColumn() === '2026-01-02' && !$audit, 'Restore must roll back');
$fixture->exec('DROP TRIGGER reject_order');
foreach (['1', '3'] as $id) {
    check(request([], $restore + ['id' => $id]) === TRASH_URL . 'ok=restored', 'Page restore');
    check(request([], $restore + ['id' => $id]) === TRASH_URL . 'err=invalid_action', 'Repeat restore');
}
check(array_map('strval', $fixture->query('SELECT nav_order FROM cms_pages WHERE blog_id IS NULL ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)) === ['1', '2']
    && array_map('strval', $fixture->query('SELECT nav_order FROM cms_nav_links ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)) === ['2', '7']
    && $fixture->query('SELECT deleted_at FROM cms_pages WHERE id = 4')->fetchColumn() === '2026-01-01'
    && count($audit) === 2, 'Navigation must stay scoped and keep other trash intact');
check(request([], ['module' => 'gallery_albums', 'id' => '12', 'action' => 'restore']) === TRASH_URL . 'ok=restored'
    && $fixture->query('SELECT deleted_at FROM cms_gallery_photos WHERE id = 1')->fetchColumn() === '2026-01-01'
    && !str_contains(request(), 'trash-gallery_photos-1-restore-hint')
    && request([], ['module' => 'gallery_photos', 'id' => '1', 'action' => 'restore']) === TRASH_URL . 'ok=restored', 'Album and photo restore sequence');

$fixture->exec("CREATE TABLE cms_blogs (id INTEGER, slug TEXT);
    INSERT INTO cms_blogs VALUES (1, 'blog');
    INSERT INTO cms_articles (id, blog_id, title, slug, deleted_at) VALUES (1, 1, 'Text', 'text', '2026-01-01');
    CREATE TABLE cms_content_locks (entity_type TEXT, entity_id INTEGER);
    INSERT INTO cms_content_locks VALUES ('article', 1), ('page', 1), ('article', 2);
    CREATE TABLE cms_revisions (entity_type TEXT, entity_id INTEGER);
    CREATE TABLE cms_article_tags (article_id INTEGER);
    CREATE TABLE cms_article_related (article_id INTEGER, related_article_id INTEGER);
    CREATE TABLE cms_blog_series_items (article_id INTEGER);
    CREATE TABLE cms_comments (article_id INTEGER)");
check(request([], ['action' => 'purge', 'module' => 'articles', 'id' => '1', 'confirm_permanent_delete' => '1']) === TRASH_URL . 'ok=purged'
    && (string)$fixture->query("SELECT COUNT(*) FROM cms_content_locks WHERE entity_type = 'article' AND entity_id = 1")->fetchColumn() === '0'
    && (string)$fixture->query('SELECT COUNT(*) FROM cms_content_locks')->fetchColumn() === '2', 'Wrong article lock cleanup');

$fixture->exec('DROP TABLE cms_news');
check(str_contains(request(), 'Výpis Koše není úplný.') && end($warnings) === 'trash listing failed', 'Partial list silently ignored');
$fixture->exec('DELETE FROM cms_pages; DELETE FROM cms_gallery_albums; DELETE FROM cms_gallery_photos; DELETE FROM cms_podcasts; DELETE FROM cms_podcast_shows');
$html = request();
check(!str_contains($html, 'Koš je prázdný.') && str_contains($html, 'Novinka') && !str_contains($html, 'cms_news'), 'False empty state or leaked SQL');
echo "OK: RC trash\n";
