<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once __DIR__ . '/../lib/appmarket.php';
require_once __DIR__ . '/../lib/presentation.php';
require_once __DIR__ . '/../lib/mail.php';

const BASE_URL = '/demo';
const CATALOG = BASE_URL . '/aplikace';
const APP_PATH = CATALOG . '/demo-editor';

set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $level)) {
        return false;
    }
    throw new ErrorException($message, 0, $level, $file, $line);
});

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
    $GLOBALS['checks']++;
}

function db_connect(): PDO
{
    return $GLOBALS['fixture'];
}

// The only readable manual artifact is this test itself. No writes or CMS storage.
function koraStorageDirectory(): string
{
    return sys_get_temp_dir();
}

function koraEnsureDirectory(string $path, int $mode): bool
{
    return is_dir($path);
}

function koraStoragePath(string $path): string
{
    return $path === 'appmarket/software/' . $GLOBALS['hash'] . '.bin' ? __FILE__ : __FILE__ . '.absent';
}

function checkMaintenanceMode(string $kind = ''): void
{
}

function isModuleEnabled(string $module): bool
{
    return $module === 'appmarket';
}

function getSetting(string $key, string $default): string
{
    return $key === 'site_url' ? 'https://example.test' : $default;
}

function trackPageView(string $kind, int $id): void
{
    $GLOBALS['views'][] = [$kind, $id];
}

function mediaPublicImageAvailable(array $media): bool
{
    return $media['visibility'] === 'public' && $media['filename'] === 'screen.png';
}

function mediaFileUrl(array $media): string
{
    return '/image/' . $media['id'];
}

function h(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function formatFileSize(int $size): string
{
    return $size . ' B';
}

function safeDownloadName(string $name, string $fallback): string
{
    return $name;
}

function requireReadOnlyHttpMethod(): bool
{
    return true;
}

function koraLog(string $level, string $message, array $context): void
{
    check($level === 'warning', 'Neočekávaná úroveň záznamu.');
}

function sendStoredFileRangeDownload(string $path, string $name, bool $head, string $mime, string $hash): void
{
    check($head && $path === __FILE__ && $hash === $GLOBALS['hash'], 'Neplatný podklad pro stažení.');
    echo $name;
}

final class NotFound extends RuntimeException
{
}

function sendFileDownloadNotFound(string $message, bool $head): void
{
    throw new NotFound($message);
}

function renderPublicNotFoundPage(array $data): void
{
    throw new NotFound($data['title']);
}

function renderPublicPage(array $page): void
{
    $GLOBALS['canonical'] = $page['meta']['url'];
    extract($page['view_data'], EXTR_SKIP);
    require __DIR__ . '/../themes/default/views/' . $page['view'] . '.php';
}

function requestPage(string $page, array $query = []): ?string
{
    $_GET = $query;
    $_SESSION = [];
    $GLOBALS['canonical'] = null;
    // Run only local handlers, replacing the exact bootstrap before evaluation.
    if (!in_array($page, ['index', 'app', 'release', 'download'], true)) {
        throw new LogicException('Neznámá stránka.');
    }
    $source = (string)file_get_contents(__DIR__ . '/../appmarket/' . $page . '.php');
    $code = str_replace("require_once __DIR__ . '/../db.php';", '', $source, $count);
    if ($count !== 1 || str_contains($code, 'db.php')) {
        throw new LogicException('Neočekávané načítání konfigurace.');
    }
    ob_start();
    try {
        eval('?>' . $code);
        return (string)ob_get_contents();
    } catch (NotFound) {
        return null;
    } finally {
        ob_end_clean();
    }
}

function markup(?string $html): DOMXPath
{
    check($html !== null, 'Stránka má být veřejná.');
    $doc = new DOMDocument();
    $doc->loadHTML('<!doctype html><meta charset="utf-8">' . $html, LIBXML_NONET | LIBXML_NOERROR);
    $xpath = new DOMXPath($doc);
    check($xpath->evaluate('count(//h1)') === 1.0, 'Chybí jednoznačný hlavní nadpis.');
    foreach ($xpath->query('//@aria-labelledby | //@aria-describedby | //label/@for | //a[starts-with(@href,"#")]/@href') as $attr) {
        foreach (explode(' ', ltrim($attr->nodeValue, '#')) as $id) {
            check($id !== '' && $xpath->evaluate("count(//*[@id='$id'])") === 1.0, 'Neplatná vazba: ' . $id);
        }
    }
    foreach ($xpath->query('//a') as $link) {
        check($link->getAttribute('href') !== '' && (trim($link->textContent) !== '' || $link->hasAttribute('aria-labelledby')),
            'Odkaz bez cíle nebo názvu.');
    }
    return $xpath;
}

$checks = 0;
$views = [];
$hash = hash_file('sha256', __FILE__);
$size = filesize(__FILE__);
$fixture = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_STRINGIFY_FETCHES => getenv('KORA_RC_STRINGIFY_FETCHES') === '1',
]);
$fixture->exec(<<<'SQL'
    CREATE TABLE cms_appmarket_apps (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, status TEXT,
        short_description TEXT DEFAULT '', description TEXT DEFAULT '', package_id TEXT,
        icon_media_id INTEGER, is_featured INTEGER DEFAULT 0, sort_order INTEGER DEFAULT 0,
        license_label TEXT DEFAULT '', website_url TEXT, support_url TEXT, privacy_url TEXT);
    INSERT INTO cms_appmarket_apps (id,slug,name,status,icon_media_id,website_url,support_url,privacy_url) VALUES
        (1,'demo-editor','Editor_100%','published',1,'https://example.test/čtení','https://bad host.test','https://u:p@example.test'),
        (2,'hidden','Skrytá','draft',NULL,NULL,NULL,NULL),
        (3,'broken','Nedostupná','published',NULL,NULL,NULL,NULL),
        (4,'wrong slug','Chybná','published',NULL,NULL,NULL,NULL);
    CREATE TABLE cms_media (id INTEGER PRIMARY KEY, filename TEXT, file_size INTEGER, original_name TEXT,
        mime_type TEXT, visibility TEXT, alt_text TEXT);
    INSERT INTO cms_media VALUES
        (1,'screen.png',10,'screen.png','image/png','public','Pracovní plocha'),
        (2,'screen.png',10,'screen.png','image/png','private','Soukromý'),
        (3,'screen.png',10,'screen.png','image/png','public','');
    CREATE TABLE cms_appmarket_screenshots (id INTEGER PRIMARY KEY, app_id INTEGER, media_id INTEGER,
        sort_order INTEGER, alt_text TEXT, caption TEXT);
    INSERT INTO cms_appmarket_screenshots VALUES (1,1,1,1,'   ',''),(2,1,2,2,'Soukromý',''),(3,1,3,3,'','');
    CREATE TABLE cms_appmarket_certificates (id INTEGER, app_id INTEGER, is_active INTEGER, fingerprint_sha256 TEXT);
    CREATE TABLE cms_appmarket_releases (id INTEGER PRIMARY KEY, app_id INTEGER, version_code INTEGER,
        version_name TEXT, platform TEXT, release_channel TEXT, status TEXT, metadata_source TEXT DEFAULT 'manual',
        file_storage_name TEXT, file_size INTEGER, file_sha256 TEXT, file_extension TEXT DEFAULT 'zip',
        apk_storage_name TEXT, apk_size INTEGER, apk_sha256 TEXT, certificate_id INTEGER,
        certificate_fingerprint_sha256 TEXT, release_notes TEXT DEFAULT '', system_requirements TEXT DEFAULT 'A & B');
    SQL);
$insert = $fixture->prepare('INSERT INTO cms_appmarket_releases
    (id,app_id,version_code,version_name,platform,release_channel,status,file_storage_name,file_size,file_sha256)
    VALUES (?,?,?,?,?,?,?,?,?,?)');
foreach ([
    [1, 10, 'windows', 'stable'], [1, 20, 'windows', 'stable'], [1, 30, 'windows', 'beta'],
    [1, 40, 'linux', 'beta'], [1, 50, 'windows', 'stable', 'missing'], [1, 60, 'linux', 'stable', 'short'],
    [1, 70, 'windows', 'stable', 'draft'], [1, 80, 'windows', 'stable', 'withdrawn'],
    [1, 90, 'unknown', 'stable'], [1, 100, 'windows', 'invalid'], [1, 0, 'macos', 'stable'],
    [2, 110, 'windows', 'stable'], [3, 120, 'windows', 'stable', 'missing'], [4, 130, 'linux', 'stable'],
] as $item) {
    [$appId, $code, $platform, $channel] = $item;
    $kind = $item[4] ?? '';
    $digest = $kind === 'missing' ? str_repeat('a', 64) : $hash;
    $insert->execute([$code, $appId, $code, $code === 30 ? 'v20' : 'v' . $code, $platform, $channel,
        in_array($kind, ['draft', 'withdrawn'], true) ? $kind : 'published',
        $digest . '.bin', $kind === 'short' ? $size + 1 : $size, $digest]);
}

$catalog = markup(requestPage('index'));
check($catalog->evaluate('count(//article)') === 1.0, 'Katalog nabízí neveřejnou nebo rozbitou aplikaci.');
check($catalog->evaluate('count(//form[@role="search"]//fieldset/legend)') === 1.0, 'Hledání nemá legendu.');
check($catalog->evaluate('count(//a[contains(@href,"/stahnout/")])') === 2.0, 'Chybný počet platforem.');
foreach ([20, 40] as $code) {
    check($catalog->evaluate('count(//a[@href="' . APP_PATH . '/stahnout/' . $code . '"])') === 1.0,
        'Chybné upřednostnění stabilní verze nebo náhradní bety.');
}
check(str_contains(requestPage('index', ['q' => '_100%']), 'Editor_100%'), 'Přesné hledání selhalo.');
check(str_contains(requestPage('index', ['q' => 'E_itor%']), 'Hledání neodpovídá'), 'Zástupné znaky změnily hledání.');
check(str_contains(requestPage('index', ['q' => ['x']]), 'Editor_100%'), 'Neplatný typ hledání.');

$slug = ['slug' => 'demo-editor'];
$app = markup(requestPage('app', $slug));
check($canonical === 'https://example.test' . APP_PATH, 'Poškozená kanonická URL aplikace.');
check($app->evaluate('count(//figure/img[@alt="Pracovní plocha"])') === 1.0
    && $app->evaluate('count(//figure)') === 1.0, 'Neplatný snímek nebo náhradní popis.');
check($app->evaluate('count(//a[starts-with(@href,"https:")])') === 1.0, 'Neplatné externí adresy.');
check($app->evaluate('count(//h2[@tabindex="-1"])') === 2.0, 'Chybí cíle přesunu fokusu.');
$history = $app->query('//section[@aria-labelledby="appmarket-releases-heading"]//a');
check($history->length === 4 && $history[1]->textContent !== $history[2]->textContent, 'Nerozlišené kanály v historii.');
foreach ([40, 30, 20, 10] as $i => $code) {
    $params = $slug + ['version_code' => (string)$code];
    check($history[$i]->getAttribute('href') === APP_PATH . '/verze/' . $code, 'Neplatné pořadí nebo cíl historie.');
    $detail = markup(requestPage('release', $params));
    check($canonical === 'https://example.test' . APP_PATH . '/verze/' . $code, 'Poškozená kanonická URL vydání.');
    check($detail->evaluate('count(//a[@href="' . APP_PATH . '/stahnout/' . $code . '"])') === 1.0,
        'Stažení míří na jiné vydání.');
    check($detail->evaluate('string(//a[contains(@href,"/verze/")]/@href)') === ($code === 10 ? APP_PATH . '/verze/20' : ''),
        'Přechod na jinou platformu, jiný kanál nebo nedostupnou verzi.');
    check(str_ends_with(requestPage('download', $params), '.zip'), 'Selhalo ověření souboru ke stažení.');
}
$before = $views;
foreach (['hidden', 'broken', 'demo editor', 'demo--editor', ['demo-editor']] as $invalid) {
    check(requestPage('app', ['slug' => $invalid]) === null, 'Neveřejný nebo neplatný detail.');
}
foreach (['0', '+20', '50', '60', '70', '80', '90', '100', '110', ['20']] as $invalid) {
    foreach (['release', 'download'] as $page) {
        check(requestPage($page, $slug + ['version_code' => $invalid]) === null, 'Neplatný cíl: ' . $page);
    }
}
foreach (['release', 'download'] as $page) {
    check(requestPage($page, ['slug' => 'hidden', 'version_code' => '110']) === null, 'Skrytá aplikace má veřejné vydání.');
    check(requestPage($page, ['slug' => 'demo editor', 'version_code' => '20']) === null, 'Chybná adresa vede na jinou aplikaci.');
}
check($views === $before, 'Nedostupné stránky nesmějí navyšovat návštěvnost.');

$fixture->exec("UPDATE cms_appmarket_releases SET file_sha256='invalid' WHERE id=20");
check(appmarketFindPublicRelease($fixture, 1, 20) === null, 'Neplatný otisk souboru nevyřadil vydání.');
check(str_contains(requestPage('index'), APP_PATH . '/stahnout/10'), 'Nevybrala se starší dostupná stabilní verze.');
$fixture->exec("INSERT INTO cms_appmarket_certificates VALUES (1,1,1,'$hash')");
$fixture->exec("UPDATE cms_appmarket_releases SET metadata_source='apk', platform='android',
    apk_storage_name='$hash.apk', apk_size=$size, apk_sha256='$hash', certificate_id=1,
    certificate_fingerprint_sha256='$hash' WHERE id=20");
check(appmarketFindPublicRelease($fixture, 1, 20) !== null, 'Platné starší APK nebylo nalezeno.');
$fixture->exec('UPDATE cms_appmarket_certificates SET is_active=0');
check(appmarketFindPublicRelease($fixture, 1, 20) === null, 'Neaktivní certifikát nevyřadil APK.');
echo "Appmarket: $checks kontrol v pořádku.\n";
