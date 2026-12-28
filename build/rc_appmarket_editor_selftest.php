<?php

declare(strict_types=1);

namespace KoraAppmarketEditorTest;

use PDO;
use RuntimeException;

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once __DIR__ . '/test_sqlite.php';
require_once __DIR__ . '/../lib/appmarket.php';

define('BASE_URL', '/fixture');
$checks = 0;
$superAdmin = true;
$_SESSION = [];

function check(bool $ok, string $label): void
{
    $GLOBALS['checks']++;
    if (!$ok) {
        throw new RuntimeException($label);
    }
}

// Use the real field helpers and handlers without bootstrapping the site's session or database.
foreach ([
    'lib/presentation.php' => ['slugify'],
    'db.php' => ['inputInt'],
    'admin/layout.php' => ['adminFieldHasError', 'adminFieldErrorId', 'adminFieldAttributes', 'adminRenderFieldError'],
] as $file => $names) {
    $source = (string)file_get_contents(dirname(__DIR__) . '/' . $file);
    foreach ($names as $name) {
        if (!preg_match('/^function ' . $name . '\b.*?^\}/ms', $source, $match)) {
            throw new RuntimeException('Missing helper: ' . $name);
        }
        eval(($name === 'slugify' ? '' : 'namespace ' . __NAMESPACE__ . '; ') . $match[0]);
    }
}

final class FixtureDb extends \KoraTestSqlite
{
    public bool $withdrawBeforeSave = false;

    public function beginTransaction(): bool
    {
        if ($this->withdrawBeforeSave) {
            $this->withdrawBeforeSave = false;
            $this->exec("UPDATE cms_appmarket_releases SET status = 'withdrawn'");
        }
        return parent::beginTransaction();
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
    }
}

final class Redirect extends RuntimeException
{
}

function header(string $line): void
{
    throw new Redirect($line);
}
function db_connect(): PDO
{
    return $GLOBALS['fixture'];
}
function currentUserId(): int
{
    return 7;
}
function isSuperAdmin(): bool
{
    return $GLOBALS['superAdmin'];
}
function requireCapability(string $capability, string $message): void
{
    if ($capability !== 'appmarket_manage') {
        throw new RuntimeException($message);
    }
}
function requireModuleEnabled(string $module): void
{
}
function requireHttpMethods(array $methods): void
{
}
function verifyCsrf(): void
{
}
function csrfToken(): string
{
    return 'fixture';
}
function internalRedirectTarget(string $path, string $fallback): string
{
    return str_starts_with($path, BASE_URL . '/admin/') ? $path : $fallback;
}
function koraLog(string $level, string $message, array $context): void
{
    throw new RuntimeException($message, 0, $context['exception'] ?? null);
}
function adminHeader(string $title): void
{
}
function adminFooter(): void
{
}
function adminHtmlSnippetSupportMarkup(): string
{
    return 'Nápověda';
}
function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function runPage(string $page, array $get = [], array $post = []): string
{
    $_GET = $get;
    $_POST = $post;
    $source = (string)file_get_contents(dirname(__DIR__) . '/admin/' . $page . '.php');
    $code = preg_replace('/^require_once [^\r\n]+;\R/m', '', $source);
    ob_start();
    try {
        eval('namespace ' . __NAMESPACE__ . '; use \PDO; use \PDOException; use \Throwable; use \DomainException; use \RuntimeException; ?>' . $code);
        return (string)ob_get_contents();
    } catch (Redirect $response) {
        return $response->getMessage();
    } finally {
        ob_end_clean();
    }
}

function checkReferences(string $html): void
{
    preg_match_all('/(?:aria-describedby|aria-labelledby|for)="([^"]+)"|href="#([^"]+)"/', $html, $matches, PREG_SET_ORDER);
    $ids = [];
    foreach ($matches as $match) {
        foreach (explode(' ', $match[2] ?? $match[1]) as $id) {
            $ids[$id] = substr_count($html, 'id="' . $id . '"');
        }
    }
    check($ids !== [] && array_unique(array_values($ids)) === [1], 'Broken or duplicate target: ' . json_encode($ids));
}

$fixture = new FixtureDb('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_STRINGIFY_FETCHES => getenv('KORA_RC_STRINGIFY_FETCHES') === '1',
]);
$fixture->createFunction('NOW', static fn (): string => '2026-12-28 10:00:00');
$fixture->exec("CREATE TABLE cms_appmarket_apps (
    id INTEGER PRIMARY KEY, name TEXT, slug TEXT UNIQUE, package_id TEXT UNIQUE, short_description TEXT,
    description TEXT, icon_media_id INTEGER, website_url TEXT, support_url TEXT, privacy_url TEXT,
    license_label TEXT, status TEXT, is_featured INTEGER, sort_order INTEGER, created_by_user_id INTEGER, published_at TEXT);
    CREATE TABLE cms_appmarket_releases (
    id INTEGER PRIMARY KEY, app_id INTEGER, version_code INTEGER, version_name TEXT, status TEXT, metadata_source TEXT,
    file_storage_name TEXT, file_size INTEGER, file_sha256 TEXT, apk_storage_name TEXT, apk_size INTEGER,
    apk_sha256 TEXT, certificate_id INTEGER, certificate_fingerprint_sha256 TEXT);
    CREATE TABLE cms_appmarket_certificates (id INTEGER, app_id INTEGER, is_active INTEGER, fingerprint_sha256 TEXT);
    CREATE TABLE cms_appmarket_screenshots (id INTEGER PRIMARY KEY, app_id INTEGER, media_id INTEGER, alt_text TEXT, caption TEXT, sort_order INTEGER);
    CREATE TABLE cms_media (id INTEGER PRIMARY KEY, original_name TEXT, alt_text TEXT, caption TEXT, visibility TEXT, mime_type TEXT, created_at TEXT);
    INSERT INTO cms_media VALUES (1,'one.png','Okno','Popisek','public','image/png',''),
        (2,'two.png','','','public','image/png',''), (3,'private.png','Text','','private','image/png','');");

$base = ['name' => 'Česká aplikace', 'short_description' => 'Krátký popis', 'is_featured' => '1',
    'icon_media_id' => '1', 'screenshot_ids' => ['1']];
$save = static fn (array $fields): string => runPage('appmarket_save', [], $fields);
$form = static fn (): string => runPage('appmarket_form', ['id' => '1']);
$overview = static fn (): string => runPage('appmarket', ['app_id' => '1']);
$row = static fn (): array => db_connect()->query('SELECT * FROM cms_appmarket_apps WHERE id = 1')->fetch();
$success = 'Location: /fixture/admin/appmarket.php?app_id=1';
$retry = 'Location: /fixture/admin/appmarket_form.php?id=1';
check($save($base + ['id' => ['1']]) === 'Location: appmarket.php', 'Malformed update ID');
check(runPage('appmarket_form', ['id' => 'bad']) === 'Location: appmarket.php', 'Malformed form ID');
check($save($base) === $success && $row()['slug'] === 'ceska-aplikace' && $row()['status'] === 'draft', 'Draft with generated slug');
check($row()['package_id'] === null && (int)$row()['icon_media_id'] === 1, 'Optional package and icon');
check(str_contains($overview(), 'uložena jako koncept'), 'Creation notice');
check(!str_contains(runPage('appmarket', ['ok' => 'saved']), 'Aplikace byla uložena'), 'Success is not a query flag');
$edit = $base + ['id' => '1'];
$invalid = array_replace($edit, [
    'name' => str_repeat('ř', 256), 'slug' => '!!!', 'short_description' => str_repeat('s', 501),
    'description' => '</textarea><script>1</script>', 'license_label' => str_repeat('L', 101),
    'website_url' => 'https://example.cz/' . str_repeat('x', 500), 'privacy_url' => 'https://bad host/',
    'support_url' => 'https://name:secret@example.cz/', 'status' => 'unknown', 'sort_order' => '3.5',
    'icon_media_id' => '3', 'screenshot_ids' => ['1', '2'],
]);
$original = $row();
check($save($invalid) === $retry && $row() === $original, 'Invalid metadata must not write');
runPage('appmarket_form');
$html = $form();
checkReferences($html);
check(str_contains($html, 'href="#website_url">Web aplikace:') && str_contains($html, 'href="#support_url">Podpora:')
    && str_contains($html, 'href="#privacy_url">Ochrana soukromí:'), 'Error links identify the individual URL fields');
foreach (['name', 'slug', 'short_description', 'license_label', 'website_url', 'privacy_url', 'support_url',
    'sort_order', 'status', 'icon_media_id', 'screenshots'] as $field) {
    check(str_contains($html, 'href="#' . $field . '"') && str_contains($html, 'id="' . $field . '-error"')
        && preg_match('/id="' . $field . '"[^>]*aria-invalid="true"[^>]*aria-describedby="[^"]*' . $field . '-error"/', $html) === 1,
        'Missing error or field association: ' . $field);
}
check(str_contains($html, 'value="3.5"') && str_contains($html, h($invalid['description']))
    && str_contains($html, $invalid['name']) && !str_contains($html, 'private.png'), 'Safe recovery of submitted values');
check(str_contains($html, 'name="is_featured" value="1" checked') && str_contains($html, 'value="2" checked'), 'Data checkboxes survive');
check($save(array_replace($edit, ['slug' => str_repeat('a', 151), 'sort_order' => '100001',
    'icon_media_id' => 'bad', 'screenshot_ids' => '1', 'description' => [], 'is_featured' => [], 'status' => []])) === $retry,
    'Invalid shapes, order and slug length');
$html = $form();
checkReferences($html);
check(substr_count($html, 'aria-invalid="true"') === 7 && str_contains($html, 'value="1" checked'), 'Shape errors retain prior selections');

$fixture->exec("INSERT INTO cms_appmarket_releases (app_id, status, metadata_source, version_code, version_name,
    file_storage_name, file_size, file_sha256) VALUES (1, 'published', 'manual', 1, '1.0', '', 0, '')");
$publish = $edit + ['status' => 'published'];
check($save($publish) === $retry && $row()['status'] === 'draft' && str_contains($form(), 'href="#status"'), 'Incomplete release does not qualify');
$fixture->exec("UPDATE cms_appmarket_releases SET file_storage_name='fixture', file_size=20, file_sha256='fixture'");
$fixture->withdrawBeforeSave = true;
check($save($publish) === $retry && $row()['status'] === 'draft', 'Release rechecked inside transaction');
$form();
$fixture->exec("UPDATE cms_appmarket_releases SET status='published'");
check($save($publish) === $success && $row()['status'] === 'published' && str_contains($overview(), 'Veřejný detail'), 'Public detail for eligible app');
check($save($edit + ['status' => 'typo']) === $retry && $row()['status'] === 'published', 'Invalid state cannot silently unpublish');
$form();
$superAdmin = false;
check($save($edit + ['status' => 'archived']) === $retry && $row()['status'] === 'published', 'Manager cannot set status');
$html = $form();
check(!str_contains($html, 'href="#status"') && str_contains($html, 'role="alert"'), 'No link to unavailable status field');
check($save($edit + ['sort_order' => '100000']) === $success && $row()['status'] === 'published', 'Omitted state preserved');
$fixture->exec("UPDATE cms_appmarket_releases SET file_size=0");
$html = $overview();
check(!str_contains($html, 'Veřejný detail') && str_contains($html, 'V katalogu se nezobrazuje'), 'No dead public link');
check($fixture->query('SELECT caption FROM cms_appmarket_screenshots')->fetchColumn() === 'Popisek', 'Screenshot caption retained');
check($save(array_replace($base, ['name' => str_repeat('ž', 255)])) === 'Location: /fixture/admin/appmarket.php?app_id=2'
    && $fixture->query('SELECT slug FROM cms_appmarket_apps WHERE id=2')->fetchColumn() === str_repeat('z', 150),
    'Generated slug respects schema even for the longest allowed name');
echo 'Appmarket editor: ' . $checks . " checks OK\n";
