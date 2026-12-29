<?php

declare(strict_types=1);

namespace KoraGalleryAvailabilityTest;

use PDO;
use RuntimeException;
use Throwable;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/test_sqlite.php';

const BASE_URL = '/kora';
const NOTICE = 'Fotografie není dostupná.';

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
    return $fallback;
}

function siteUrl(string $path): string
{
    return BASE_URL . $path;
}

function isModuleEnabled(string $module): bool
{
    return $module === 'gallery';
}

function currentUserHasCapability(string $capability): bool
{
    return $capability === $GLOBALS['capability'];
}

function checkMaintenanceMode(): void {}
function trackPageView(string $type, int $id): void {}
function sendNoStoreNoIndexHeaders(): void {}
function sendNoSniffHeader(): void {}

function header(string $header): void
{
    $GLOBALS['headers'][] = $header;
}

/** @param array<string,mixed> $page */
function renderPublicPage(array $page): void
{
    extract($page['view_data'], EXTR_SKIP);
    $GLOBALS['rendered'] = $page;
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
        require $GLOBALS['root'] . '/gallery/' . $controller . '.php';
    } catch (EndpointExit $exit) {
        // Normal end of an image response or a 404 response.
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

function checkImage(int $id, string $size, ?string $bytes): void
{
    foreach (['GET', 'HEAD'] as $method) {
        $result = request('image', ['id' => (string)$id, 'size' => $size], $method);
        $label = $method . ' ' . $id . '/' . $size;
        check($result['status'] === ($bytes === null ? 404 : 200), $label . ' status');
        check($result['body'] === ($method === 'HEAD' ? '' : ($bytes ?? 'Soubor nebyl nalezen.')), $label . ' body');
        check(str_contains($result['headers'], 'Content-Type: image/') === ($bytes !== null), $label . ' media type');
        check(str_contains($result['headers'], 'Content-Disposition: inline') === ($bytes !== null), $label . ' disposition');
    }
}

/** @param array<string,string> $query */
function page(string $controller, array $query): string
{
    $result = request($controller, $query);
    $html = $result['body'];
    check($result['status'] === 200 && str_contains($html, '<h1 '), $controller . ' renders');
    check(!str_contains($html, 'src=""') && !str_contains($html, '/uploads/gallery/'), 'No empty or direct image source');
    preg_match_all('/aria-labelledby="([^"]+)"/', $html, $matches);
    foreach ($matches[1] as $id) {
        check(substr_count($html, 'id="' . $id . '"') === 1, 'Unique heading or caption ' . $id);
    }
    return $html;
}

$checks = $exitCode = 0;
$root = sys_get_temp_dir() . '/kora-gallery-availability-' . bin2hex(random_bytes(12));
$files = $directories = [];
$capability = '';
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new \ErrorException($message, 0, $severity, $file, $line);
});

try {
    foreach (['', '/lib', '/gallery', '/modules', '/uploads', '/uploads/gallery', '/uploads/gallery/thumbs'] as $suffix) {
        if (!mkdir($root . $suffix, 0700)) {
            throw new RuntimeException('Cannot create private fixture directory');
        }
        $directories[] = $root . $suffix;
    }

    // Only pure helpers from the bootstrap; never include project db.php or auth.php.
    $prefix = '<?php namespace ' . __NAMESPACE__ . '; use \PDO; use \PDOException; use \DateTimeImmutable; use \RuntimeException; ';
    $bootstrap = $prefix;
    foreach (['db.php' => ['inputInt', 'h'], 'auth.php' => ['normalizeHttpMethods', 'requireHttpMethods', 'normalizeHttpExternalUrl', 'internalRedirectTarget'],
        'build/rc_gallery_http.php' => ['rcGalleryCreateTestPng', 'rcGalleryRemoveTestPngs']] as $relative => $names) {
        $source = source($relative);
        foreach ($names as $name) {
            if (preg_match('/^function ' . $name . '\b.*?^\}/ms', $source, $match) !== 1) {
                throw new RuntimeException('Missing production helper ' . $name);
            }
            $bootstrap .= $match[0] . "\n";
        }
    }
    fixture('db.php', $bootstrap);
    foreach (['lib/presentation.php', 'lib/gallery.php', 'lib/pagination.php', 'lib/filedownloads.php', 'lib/content.php', 'lib/widgets.php',
        'gallery/index.php', 'gallery/album.php', 'gallery/photo.php', 'gallery/image.php',
        'modules/gallery-index.php', 'modules/gallery-album.php', 'modules/gallery-photo.php', 'modules/gallery-photo-card.php'] as $relative) {
        $path = str_starts_with($relative, 'modules/') ? 'themes/default/views/' . $relative : $relative;
        fixture($relative, $prefix . str_replace('exit;', 'throw new EndpointExit();', substr(source($path), 5)));
        if (str_starts_with($relative, 'lib/')) {
            require $root . '/' . $relative;
        }
    }

    $pdo = new \KoraTestSqlite('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_STRINGIFY_FETCHES => getenv('KORA_RC_STRINGIFY_FETCHES') === '1']);
    $visibility = "status TEXT DEFAULT 'published', is_published INTEGER DEFAULT 1, deleted_at TEXT";
    $pdo->exec("CREATE TABLE cms_gallery_albums (id INTEGER PRIMARY KEY, parent_id INTEGER, name TEXT, slug TEXT,
        cover_photo_id INTEGER, description TEXT DEFAULT '', updated_at TEXT, created_at TEXT, $visibility);
        CREATE TABLE cms_gallery_photos (id INTEGER PRIMARY KEY, album_id INTEGER, filename TEXT, title TEXT, slug TEXT,
        alt_text TEXT, caption TEXT, description TEXT, credit TEXT, license_label TEXT, license_url TEXT, taken_at TEXT,
        location_label TEXT, sort_order INTEGER, created_at TEXT, $visibility);
        INSERT INTO cms_gallery_albums (id,parent_id,name,slug,cover_photo_id) VALUES
        (1,NULL,'Řeka','reka',1),(2,NULL,'Výlet','vylet',NULL),(3,2,'A','a',NULL),(4,2,'B','b',NULL),
        (5,NULL,'Prázdné','prazdne',NULL);
        INSERT INTO cms_gallery_photos (id,album_id,filename,slug,is_published) VALUES
        (30,3,'both.png','hidden',0),(31,4,'thumb.png','nested',1)");

    $original = (string)base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
    $thumbnail = (string)base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j1ioAAAAASUVORK5CYII=');
    $insert = $pdo->prepare("INSERT INTO cms_gallery_photos (id,album_id,filename,slug,title,caption,alt_text,description,credit,sort_order)
        VALUES (?,1,?,?,?,?,?,'Veřejný popis','Autor snímku',?)");
    $cases = [
        1 => ['missing.png', null, null],
        2 => ['thumb.png', null, $thumbnail],
        3 => ['original.png', $original, null],
        4 => ['both.png', $original, $thumbnail],
        5 => ['bad-thumb.png', $original, 'not an image'],
        6 => ['empty.png', '', ''],
        7 => ['bad-full.png', 'incomplete', $thumbnail],
        8 => ['empty-thumb.png', $original, ''],
    ];
    foreach ($cases as $id => [$filename, $full, $thumb]) {
        $insert->execute([$id, $filename, 'foto-' . $id, 'Řeka ' . $id, 'U mostu', 'Voda & břeh ' . $id, $id]);
        if ($full !== null) {
            fixture('uploads/gallery/' . $filename, $full);
        }
        if ($thumb !== null) {
            fixture('uploads/gallery/thumbs/' . $filename, $thumb);
        }
        $expected = $full === $original ? $original : null;
        checkImage($id, 'full', $expected);
        checkImage($id, 'thumb', $thumb === $thumbnail ? $thumbnail : $expected);
    }
    $index = page('index', []);
    check(str_contains($index, 'id=2&amp;size=thumb'), 'Missing selected cover replaced with available photo');
    check(str_contains($index, 'id=31&amp;size=thumb') && !str_contains($index, 'id=30&amp;'), 'Cover skips hidden photo and tries next subalbum');
    check(str_contains($index, 'Bez náhledu'), 'Empty album has a placeholder');
    $pdo->exec('UPDATE cms_gallery_albums SET cover_photo_id=4 WHERE id=1');
    $album = page('album', ['slug' => 'reka']);
    $schema = $rendered['extra_head_html'];
    check($rendered['view_data']['album']['cover_url'] === '/kora/gallery/image.php?id=4&size=thumb', 'Available selected cover wins');
    check(substr_count($album, NOTICE) === 2 && substr_count($album, '<img ') === 6, 'Album retains all cards');
    check(str_contains($album, 'Detail: Řeka 1') && str_contains($album, 'Voda &amp; břeh 1'), 'Missing card has visible link and alternative');
    check(str_contains($album, 'alt="Voda &amp; břeh 2"'), 'Thumbnail keeps alternative');
    check(substr_count($schema, '"contentUrl"') === 4 && !str_contains($schema, 'id=2&size=full'), 'Album schema includes only real originals');

    foreach ($cases as $id => [$filename, $full, $thumb]) {
        $html = page('photo', ['slug' => 'foto-' . $id]);
        $figure = explode('</figure>', explode('<figure class="photo-figure"', $html)[1])[0];
        $available = $full === $original;
        $previewOnly = !$available && $thumb === $thumbnail;
        $prefix = '/kora/gallery/image.php?id=' . $id . '&amp;size=';
        check(str_contains($figure, $prefix . 'full') === $available, 'Full image ' . $id);
        check(str_contains($figure, $prefix . 'thumb') === $previewOnly, 'Thumbnail instead of missing original ' . $id);
        check(str_contains($figure, 'pouze náhled') === $previewOnly, 'Preview notice ' . $id);
        check(str_contains($figure, NOTICE) === (!$available && !$previewOnly), 'Missing notice ' . $id);
        check(str_contains($figure, 'Voda &amp; břeh ' . $id) && str_contains($figure, 'U mostu'), 'Alternative and caption ' . $id);
        check(str_contains($html, 'Veřejný popis') && str_contains($html, 'Autor snímku'), 'Metadata remains accessible ' . $id);
        check(($rendered['meta']['image'] !== '') === $available && ($rendered['extra_head_html'] !== '') === $available, 'No false original in metadata ' . $id);
    }
    checkImage(30, 'thumb', null);
    $pdo->exec('UPDATE cms_gallery_albums SET is_published=0 WHERE id=2');
    checkImage(31, 'thumb', null);
    $capability = 'content_manage_shared';
    checkImage(31, 'thumb', $thumbnail);
    checkImage(31, 'full', null);
    $capability = '';
    $pdo->exec('UPDATE cms_gallery_albums SET is_published=1 WHERE id=2');

    $embed = (string)renderContentGalleryShortcode('reka');
    check(str_contains($embed, 'href="/kora/gallery/photo/foto-1">Detail: Řeka 1') && str_contains($embed, NOTICE)
        && str_contains($embed, 'Voda &amp; břeh 1'), 'Embed preserves missing photo link and alternative');
    check(substr_count($embed, '<img ') === 3 && str_contains($embed, 'alt="Voda &amp; břeh 2"')
        && !str_contains($embed, 'image.php?id=1&amp;') && !str_contains($embed, 'src=""'), 'Embed uses available previews only');
    $widget = ['id' => 42, 'title' => 'Galerie'];
    foreach (['sidebar', 'footer', 'homepage'] as $zone) {
        $preview = renderWidget_gallery_preview($widget, ['album_id' => 1], $zone);
        check(str_contains($preview, 'href="/kora/gallery/photo/foto-6">Detail: Řeka 6') && str_contains($preview, NOTICE)
            && str_contains($preview, 'Voda &amp; břeh 6'), 'Widget retains alternative and detail ' . $zone);
        check(substr_count($preview, '<img ') === 5 && str_contains($preview, 'alt="Voda &amp; břeh 7"')
            && !str_contains($preview, 'image.php?id=6&amp;') && !str_contains($preview, 'src=""'), 'Widget skips broken images ' . $zone);
    }
    $pdo->exec("UPDATE cms_gallery_photos SET caption='Most 100%_nový' WHERE id IN (1,2)");
    $literal = page('album', ['slug' => 'reka', 'q' => '%_']);
    check(str_contains($literal, 'href="/kora/gallery/photo/foto-1?q=%25_"') && str_contains($literal, NOTICE)
        && str_contains($literal, 'Voda &amp; břeh 1') && str_contains($literal, 'alt="Voda &amp; břeh 2"')
        && !str_contains($literal, '/gallery/photo/foto-3?'), 'Literal search retains matching unavailable photo only alongside matching preview');

    $ownedPngs = [];
    $existing = 'rc-gallery-123456abcdef-25.png';
    $owned = 'rc-gallery-123456abcdef-20.png';
    fixture('uploads/gallery/' . $existing, $thumbnail);
    $collision = false;
    try {
        rcGalleryCreateTestPng($owned, $original, $ownedPngs);
        check(file_get_contents($root . '/uploads/gallery/' . $owned) === $original, 'PNG written completely');
        try {
            rcGalleryCreateTestPng($existing, $original, $ownedPngs);
        } catch (RuntimeException $exception) {
            $collision = true;
        }
    } finally {
        check(rcGalleryRemoveTestPngs($ownedPngs), 'Fixture cleanup succeeds');
    }
    check($collision && count($ownedPngs) === 1 && !file_exists($root . '/uploads/gallery/' . $owned)
        && file_get_contents($root . '/uploads/gallery/' . $existing) === $thumbnail, 'Only newly created PNG is removed after collision');

    for ($id = 9; $id <= 20; ++$id) {
        $insert->execute([$id, 'later-' . $id . '.png', 'foto-' . $id, '', '', '', $id]);
    }
    $context = ['q' => 'foto', 'galerie_q' => 'voda', 'galerie_strana' => '3'];
    $filtered = page('photo', ['slug' => 'foto-19'] + $context);
    $returnQuery = 'q=foto&amp;strana=2&amp;galerie_q=voda&amp;galerie_strana=3';
    check(str_contains($filtered, 'Fotografie 19 z 20') && str_contains($filtered, 'Fotografie č. 19'), 'Missing image retains rank and fallback name');
    check(str_contains($filtered, '/gallery/album/reka?' . $returnQuery) && str_contains($filtered, 'Zpět na výsledky v albu'), 'Back to filtered page two');
    check(substr_count($filtered, '/gallery/photo/foto-18?q=foto&amp;galerie_q=voda&amp;galerie_strana=3') === 2, 'Previous and related links cross page boundary');
    check(substr_count($filtered, '/gallery/photo/foto-20?' . $returnQuery) === 2, 'Next and related links retain filters');
    check(!str_contains($filtered, '<img ') && !str_contains($filtered, 'later-19.png'), 'No broken images or storage names');
    check(str_contains($filtered, 'data-url="/kora/gallery/photo/foto-19"'), 'Copy URL is independent of search');
    $textOnly = renderWidget_gallery_preview($widget, ['album_id' => 1], 'sidebar');
    check(!str_contains($textOnly, '<img ') && substr_count($textOnly, NOTICE) === 6
        && str_contains($textOnly, 'Detail: Fotografie č. 20') && str_contains($textOnly, 'Celá galerie'), 'Text-only widget remains navigable');
    $lastPage = page('album', ['slug' => 'reka', 'strana' => '2'] + $context);
    check(str_contains($lastPage, '/gallery/photo/foto-19?' . $returnQuery) && substr_count($lastPage, NOTICE) === 2, 'Text-only album page remains navigable');

    fixture('uploads/gallery/missing.png', $original);
    checkImage(1, 'full', $original);
    checkImage(1, 'thumb', $original);
    check(!str_contains((string)renderContentGalleryShortcode('reka'), NOTICE), 'Embed recovers with restored file');
    $restored = page('photo', ['slug' => 'foto-1']);
    check(str_contains($restored, 'id=1&amp;size=full') && str_contains($rendered['extra_head_html'], 'id=1&size=full'), 'Restored original reappears automatically');

    echo 'Gallery availability selftest: OK (' . $checks . ' checks)' . PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, 'Gallery availability selftest: FAIL: ' . $exception->getMessage() . ' at ' . $exception->getFile() . ':' . $exception->getLine() . PHP_EOL);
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
