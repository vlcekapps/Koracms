<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const BASE_URL = '/kora';
const GALLERY_ROOT = BASE_URL . '/gallery/';

require_once __DIR__ . '/test_sqlite.php';
require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/gallery.php';
require_once dirname(__DIR__) . '/lib/pagination.php';

function check(bool $ok, string $message): void
{
    ++$GLOBALS['checks'];
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

final class GalleryExit extends RuntimeException {}
function db_connect(): PDO { return $GLOBALS['fixture']; }
function getSetting(string $key, string $default = ''): string { return $default; }
function siteUrl(string $path): string { return 'https://gallery.test' . BASE_URL . $path; }
function isModuleEnabled(string $module): bool { return $module === 'gallery' && $GLOBALS['enabled']; }
function checkMaintenanceMode(): void {}
function trackPageView(string $type, int $id): void { $GLOBALS['views'][] = [$type, $id]; }
function sendNoStoreNoIndexHeaders(): void {}
function sendNoSniffHeader(): void {}
function galleryHeader(string $value): void { $GLOBALS['headers'][] = $value; }
function renderPublicNotFoundPage(array $data): void
{
    $GLOBALS['missing'] = $data['title'];
    throw new GalleryExit();
}

function renderPublicPage(array $data): void
{
    $GLOBALS['page'] = $data;
    extract($data['view_data'], EXTR_SKIP);
    require dirname(__DIR__) . '/themes/default/views/' . $data['view'] . '.php';
}

// Pouze vybrané definice, nikdy bootstrap s připojením nebo relací.
function galleryCode(string $source): string
{
    return str_replace(['header(', 'exit;'], ['galleryHeader(', 'throw new GalleryExit();'], $source);
}

foreach (['db.php' => ['inputInt', 'h'], 'auth.php' => ['normalizeHttpMethods', 'requireHttpMethods',
    'internalRedirectTarget', 'normalizeHttpExternalUrl']] as $file => $functions) {
    $source = (string)file_get_contents(dirname(__DIR__) . '/' . $file);
    foreach ($functions as $function) {
        if (!preg_match('/^function ' . $function . '\b.*?^\}/ms', $source, $match)) {
            throw new LogicException('Chybí funkce ' . $function);
        }
        eval(galleryCode($match[0]));
    }
}

function request(string $route, array $query = [], string $method = 'GET'): string
{
    if (!in_array($route, ['index', 'album', 'photo'], true)) {
        throw new LogicException($route);
    }
    $source = (string)file_get_contents(dirname(__DIR__) . '/gallery/' . $route . '.php');
    $source = str_replace("require_once __DIR__ . '/../db.php';", '', $source, $removed);
    if ($removed !== 1) {
        throw new LogicException('Bootstrap galerie se nepodařilo izolovat.');
    }
    $_GET = $query;
    $_SERVER['REQUEST_METHOD'] = $method;
    $GLOBALS['page'] = $GLOBALS['views'] = $GLOBALS['headers'] = [];
    $GLOBALS['missing'] = '';
    http_response_code(200);
    ob_start();
    try {
        eval('?>' . galleryCode($source));
    } catch (GalleryExit $exit) {
        // Přesměrování nebo chybová odpověď.
    } finally {
        $body = (string)ob_get_clean();
    }
    return $body;
}

function visit(string $path): DOMXPath
{
    $url = parse_url($path);
    check(isset($url['path']) && !isset($url['host']) && str_starts_with($url['path'], GALLERY_ROOT), 'Odkaz galerie: ' . $path);
    $route = substr($url['path'], strlen(GALLERY_ROOT));
    parse_str($url['query'] ?? '', $params);
    if (preg_match('~^(album|photo)/([a-z0-9-]+)$~i', $route, $parts)) {
        $route = $parts[1];
        $params['slug'] = $parts[2];
    } else {
        $route = basename($route, '.php');
    }
    $body = request($route, $params);
    check($GLOBALS['page'] !== [] && $GLOBALS['missing'] === '', 'Nedostupný detail: ' . $path);
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8">' . $body, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    $dom = new DOMXPath($doc);
    check($dom->query('//h1')->length === 1 && !$dom->evaluate('boolean(//a[not(normalize-space(@href))] | //img[not(normalize-space(@src))])'), 'Nadpis a odkazy: ' . $path);
    foreach ($dom->query('//@aria-labelledby | //@aria-describedby | //label/@for') as $attribute) {
        foreach (explode(' ', $attribute->value) as $id) {
            check($dom->query('//*[@id="' . $id . '"]')->length === 1, 'Neplatná vazba: ' . $id);
        }
    }
    return $dom;
}

function linkTo(DOMXPath $dom, string $selector): string
{
    $links = $dom->query($selector . '/@href');
    check($links->length === 1, 'Chybí jednoznačný odkaz: ' . $selector);
    return $links->item(0)->value;
}

function filterAlbum(DOMXPath $dom, string $search): DOMXPath
{
    $form = '//form[@role="search" and @method="get"][fieldset/legend and .//label[@for="gallery-album-search-q"]]';
    $path = $dom->evaluate('string(' . $form . '/@action)');
    $query = [];
    foreach ($dom->query($form . '//input[@type="hidden"]') as $input) {
        $query[$input->getAttribute('name')] = $input->getAttribute('value');
    }
    // Prohlížeč při GET nahradí celou query v action.
    return visit(explode('?', $path)[0] . '?' . http_build_query($query + ['q' => $search]));
}

set_error_handler(static function (int $level, string $message, string $file, int $line): void {
    throw new ErrorException($message, 0, $level, $file, $line);
});
$enabled = true;
$checks = 0;
$fixture = new KoraTestSqlite('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_STRINGIFY_FETCHES => getenv('KORA_RC_STRINGIFY_FETCHES') === '1',
]);
$visibility = "status TEXT DEFAULT 'published', is_published INTEGER DEFAULT 1, deleted_at TEXT";
$fixture->exec("CREATE TABLE cms_gallery_albums (id INTEGER PRIMARY KEY, parent_id INTEGER, name TEXT, slug TEXT COLLATE RTRIM,
    description TEXT, cover_photo_id INTEGER, created_at TEXT, updated_at TEXT, $visibility);
    CREATE TABLE cms_gallery_photos (id INTEGER PRIMARY KEY, album_id INTEGER, filename TEXT DEFAULT '', title TEXT,
    slug TEXT COLLATE RTRIM, alt_text TEXT, caption TEXT, description TEXT, credit TEXT, license_label TEXT, license_url TEXT,
    taken_at TEXT, location_label TEXT, sort_order INTEGER DEFAULT 1, created_at TEXT, $visibility);
    INSERT INTO cms_gallery_albums (id, parent_id, name, slug, description) VALUES
    (1,NULL,'Cesta Z','cesta-z','0'), (2,1,'Most %_ & řeka','','0'), (3,2,'Ostrov','0','0'),
    (4,1,'Most xy & řeka','jiny',NULL), (5,1,'Most %_ & řeka TAJNÉ','tajne',NULL),
    (6,5,'Cesta TAJNÉ','potomek',NULL), (7,99,'Cesta TAJNÉ','sirotek',NULL),
    (8,9,'Cesta TAJNÉ','cyklus',NULL), (9,8,'Cesta TAJNÉ','cyklus-b',NULL);
    UPDATE cms_gallery_albums SET status='pending' WHERE id=5;
    INSERT INTO cms_gallery_photos (id, album_id, title, slug) VALUES
    (1,6,'TAJNÉ','tajne'), (2,3,'Břeh TAJNÉ','skryte'), (3,3,'Břeh TAJNÉ','ceka'),
    (4,3,'Břeh TAJNÉ','kos'), (5,3,'Jiný snímek','jiny');
    UPDATE cms_gallery_photos SET is_published=0 WHERE id=2;
    UPDATE cms_gallery_photos SET status='pending' WHERE id=3;
    UPDATE cms_gallery_photos SET deleted_at='2025-01-01' WHERE id=4;");
for ($i = 1; $i <= 12; ++$i) {
    $fixture->exec("INSERT INTO cms_gallery_albums (id, name, slug) VALUES (10+$i,'Cesta A$i','cesta-a$i')");
}
$insert = $fixture->prepare('INSERT INTO cms_gallery_photos (id,album_id,title,slug) VALUES (?,?,?,?)');
foreach ([1 => 'Most %_ & řeka', 2 => 'Ostrov', 3 => 'Břeh'] as $albumId => $title) {
    for ($i = 1; $i <= 19; ++$i) {
        $id = 100 * $albumId + $i;
        $insert->execute([$id, $albumId, $title . ' ' . $i, $id === 318 ? '' : 'foto-' . $id]);
    }
}

$listing = GALLERY_ROOT . 'index.php?q=Cesta&strana=2';
$gallery = visit($listing);
check(str_contains($gallery->document->textContent, '13 alb'), 'Hledání včetně kontroly předků');
check(str_contains($gallery->document->textContent, '2 podalba'), 'Počet podalb na kartě nezahrnuje neveřejné větve');
$root = visit(linkTo($gallery, '//*[@id="gallery-album-title-1"]/ancestor::a'));
check(str_contains($root->evaluate('string(//label[@for="gallery-album-search-q"])'), 'přímá podalba')
    && $root->evaluate('string(//*[@id="gallery-subalbums-title"])') === 'Podalba', 'Rozsah hledání v albu');
check(filterAlbum($root, 'Břeh')->query('//article | //figure')->length === 0, 'Fotografie potomků patří do jejich vlastních alb');
$root = filterAlbum($root, 'Most %_ & řeka');
$rootUrl = linkTo($root, '//a[@rel="next"]');
$root = visit($rootUrl);
check($root->query('//article')->length === 1 && str_contains($root->document->textContent, '1 podalbum'), 'Doslovný filtr přímých veřejných podalb');
$child = visit(linkTo($root, '//*[@id="gallery-subalbum-title-2"]/ancestor::a'));
check($child->evaluate('string(//input[@name="q"]/@value)') === '' && $child->query('//figure')->length === 18,
    'Dotaz rodiče nesmí filtrovat dítě');
$crumbs = '//ol[@class="breadcrumb-list"]';
$toRoot = $crumbs . '/li[2]/a';
$toChild = $crumbs . '/li[3]/a';
check(linkTo($child, $toRoot) === $rootUrl, 'Návrat z podalba musí obnovit filtr i stránku rodiče');
$child = filterAlbum($child, 'Ostrov');
$childUrl = linkTo($child, '//a[@rel="next"]');
$child = visit($childUrl);
$leafUrl = linkTo($child, '//*[@id="gallery-subalbum-title-3"]/ancestor::a');
$leaf = visit($leafUrl);
check(linkTo($leaf, $toRoot) === $rootUrl && linkTo($leaf, $toChild) === $childUrl, 'Nezávislé návraty do obou alb');
check(str_contains($leaf->document->textContent, '20 fotografií') && !str_contains($leaf->document->textContent, 'TAJNÉ'), 'Počet veřejných snímků');
$empty = filterAlbum($leaf, 'bez výsledku');
check($empty->evaluate('string(//*[@id="gallery-empty-title"])') === 'Hledání bez výsledků'
    && linkTo($empty, '//a[.="Zrušit filtr"]') === $leafUrl, 'Prázdný filtr není prázdné album');
$filtered = filterAlbum($leaf, 'Břeh');
check(linkTo($filtered, '//a[.="Zrušit filtr"]') === $leafUrl, 'Zrušení pouze filtru aktuálního alba');
$leafPage = linkTo($filtered, '//a[@rel="next"]');
$detail = visit(linkTo($filtered, '//figure[18]//a'));
$nav = '//nav[@aria-labelledby="gallery-photo-nav-heading"]';
$next = linkTo($detail, $nav . '/a[contains(.,"Následující")]');
check($next === linkTo($detail, '//section[@aria-labelledby="gallery-related-title"]//a[contains(.,"Břeh 19")]'),
    'Stejný odkaz souseda a související karty bez náhledu');
$last = visit($next);
check($views === [['gallery_photo', 319]] && str_contains($last->document->textContent, 'Fotografie 19 z 19')
    && !str_contains($last->document->textContent, 'TAJNÉ') && !$last->evaluate('boolean(' . $nav . '/a[contains(.,"Následující")])'),
    'Veřejné pořadí a konec výsledků');
check(linkTo($last, $crumbs . '/li[1]/a') === $listing && linkTo($last, $toRoot) === $rootUrl
    && linkTo($last, $toChild) === $childUrl, 'Detail zachová všechna nadřazená hledání');
$back = linkTo($last, $nav . '/a[contains(.,"Zpět na výsledky")]');
check($back === linkTo($last, $crumbs . '/li[4]/a') && linkTo($last, $nav . '/a[contains(.,"Celé album")]') === $leafUrl,
    'Drobečky i tlačítko vedou na tutéž stránku, celé album ruší pouze poslední filtr');
check($last->evaluate('string(//button/@data-url)') === siteUrl('/gallery/photo/foto-319')
    && $last->evaluate('string(//details[summary and label[@for="gallery-photo-permalink"]]/input[@readonly and @id="gallery-photo-permalink"]/@value)') === siteUrl('/gallery/photo/foto-319')
    && $page['meta']['url'] === siteUrl('/gallery/photo/foto-319'), 'Stejná čistá adresa pro schránku, ruční kopírování a metadata');
check(linkTo(visit($back), '//figure//a') === $next && linkTo(visit($leafPage), '//figure//a') === $next,
    'Oba návraty vedou na stránku s aktuálním snímkem');
check(linkTo(visit(linkTo($last, $nav . '/a[contains(.,"Předchozí")]')), $toChild) === $childUrl,
    'Zpět přes hranici stránky na snímek bez slugu');

$fixture->exec("UPDATE cms_gallery_photos SET title='Skála' WHERE id=319");
$expired = visit($next);
check(str_contains($expired->document->textContent, 'Fotografie už neodpovídá hledání')
    && str_contains($expired->document->textContent, 'Fotografie 20 z 20')
    && linkTo($expired, '//a[.="Zpět k původnímu hledání v albu"]') === $back
    && linkTo($expired, $toRoot) === $rootUrl && linkTo($expired, $toChild) === $childUrl,
    'Ztráta shody ponechá samostatný návrat k původnímu dotazu');
$previous = visit(linkTo($expired, $nav . '/a[contains(.,"Předchozí")]'));
check($page['view_data']['photoSearch'] === '' && linkTo($previous, $toChild) === $childUrl,
    'Sousedé po ztrátě shody procházejí celé album, nikoli celý strom');
check(visit($back)->query('//figure')->length === 18, 'Původní hledání po zániku poslední stránky');

foreach (['album' => 3, 'photo' => 319] as $route => $id) {
    request($route, ['id' => (string)$id, 'q' => ['x'], 'galerie_q' => ['x'], 'galerie_strana' => '-2',
        'album_1_q' => '0', 'album_1_strana' => '2', 'album_2_q' => ['cizí'], 'album_2_strana' => ['2'],
        'album_3_q' => 'aktuální', 'album_99_q' => 'cizí']);
    $target = $route === 'album' ? 'album/0' : 'photo/foto-319';
    check($headers === ['Location: ' . GALLERY_ROOT . $target . '?album_1_q=0&album_1_strana=2'],
        'Přesměrování nese pouze platné skalární filtry předků: ' . $route);
}

foreach ([[$gallery, '//article//p[.="0"]'], [$root, '//article//p[.="0"]'], [$leaf, '//p[.="0"]']] as [$dom, $selector]) {
    check($dom->query($selector)->length === 1, 'Popis „0“ se nesmí ztratit');
}
foreach (['album' => [1, 'cesta-z'], 'photo' => [319, 'foto-319']] as $route => [$id, $slug]) {
    request($route);
    check($headers === ['Location: ' . GALLERY_ROOT . 'index.php'] && !$views, 'Chybějící identifikátor: ' . $route);
    request($route, ['id' => (string)$id, 'q' => '0', 'strana' => '2']);
    check($headers === ['Location: ' . GALLERY_ROOT . $route . '/' . $slug . '?q=0&strana=2'] && !$views, 'Starší adresa: ' . $route);
    request($route, ['slug' => strtoupper($slug)], 'HEAD');
    check($page !== [] && !$views, 'HEAD s platným slugem nepočítá návštěvu');
    foreach (['', [$slug], " $slug", str_replace('-', '--', $slug), str_repeat('a', 256), 'neexistuje'] as $badSlug) {
        request($route, ['slug' => $badSlug, 'id' => (string)$id]);
        check($missing !== '' && !$headers && !$page && !$views, 'Neplatný slug nesmí otevřít jinou položku ani ID: ' . $route);
    }
    foreach ([['id' => '0'], ['id' => ['1']], ['id' => '1.0']] as $invalid) {
        request($route, $invalid);
        check($missing !== '' && !$headers && !$views, 'Neplatné ID: ' . $route);
    }
}
foreach (['album' => ['tajne', 'potomek', 'sirotek', 'cyklus'], 'photo' => ['tajne', 'skryte', 'ceka', 'kos']] as $route => $slugs) {
    foreach ($slugs as $slug) {
        request($route, ['slug' => $slug]);
        check($missing !== '' && !$page && !$views && !$headers, 'Neveřejný obsah: ' . $slug);
    }
}
$fixture->exec("UPDATE cms_gallery_albums SET slug = 'cesta-z ' WHERE id = 1");
$fixture->exec("UPDATE cms_gallery_photos SET slug = 'foto-319 ' WHERE id = 319");
foreach (['album' => 'cesta-z', 'photo' => 'foto-319'] as $route => $slug) {
    request($route, ['slug' => $slug]);
    check($missing !== '' && !$headers && !$page && !$views, 'Podobná adresa při volnějším porovnání v DB: ' . $route);
}
$fixture->exec("UPDATE cms_gallery_albums SET slug = 'Cesta Z!' WHERE id = 1");
$fixture->exec("UPDATE cms_gallery_photos SET slug = 'Foto 319!' WHERE id = 319");
foreach (['album' => 1, 'photo' => 319] as $route => $id) {
    request($route, ['id' => (string)$id]);
    check($page !== [] && !$headers, 'Poškozený uložený slug zachová přímý přístup přes ID: ' . $route);
    check(str_contains($page['meta']['url'], $route . '.php?id=' . $id), 'Kanonická adresa podle ID: ' . $route);
}
check(gallery_breadcrumb(3)[0]['public_path'] === GALLERY_ROOT . 'album.php?id=1', 'Neplatný slug předka se nepřepisuje');
$fixture->exec("UPDATE cms_gallery_photos SET slug = 'foto-319' WHERE id = 319");
$fixture->exec("UPDATE cms_gallery_albums SET slug = 'cesta-z', is_published=0 WHERE id=1");
foreach ([['album', ['slug' => '0']], ['album', ['id' => '2']], ['photo', ['id' => '319']], ['photo', ['slug' => 'foto-319']]] as [$route, $query]) {
    request($route, $query);
    check($missing !== '' && !$page && !$headers && !$views, 'Skrytý předek musí zablokovat i dříve dostupnou adresu');
}
check(visit(GALLERY_ROOT . 'index.php?q=Ostrov')->query('//article')->length === 0, 'Skrytá větev nezůstala ve výsledcích');
$enabled = false;
foreach (['index', 'album', 'photo'] as $route) {
    request($route, ['id' => '1']);
    check($headers === ['Location: ' . BASE_URL . '/index.php'] && !$page && !$views, 'Vypnutá galerie: ' . $route);
    request($route, [], 'POST');
    check(http_response_code() === 405 && in_array('Allow: GET, HEAD', $headers, true), 'Ochrana metody: ' . $route);
}
echo "OK: veřejná galerie ($checks kontrol)\n";
