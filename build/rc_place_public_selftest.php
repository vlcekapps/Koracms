<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const BASE_URL = '/cms';
const PLACES_ROOT = __DIR__ . '/..';
const PLACES_INDEX = BASE_URL . '/places/index.php';

require_once __DIR__ . '/test_sqlite.php';
require_once PLACES_ROOT . '/lib/definitions.php';
require_once PLACES_ROOT . '/lib/presentation.php';
require_once PLACES_ROOT . '/lib/pagination.php';
require_once PLACES_ROOT . '/lib/content.php';

set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $level)) {
        return false;
    }
    throw new ErrorException($message, 0, $level, $file, $line);
});

// Z bootstrapu čteme jen definice čistých funkcí, bez konfigurace a relace CMS.
foreach ([
    'db.php' => ['h', 'inputInt'],
    'auth.php' => ['internalRedirectTarget', 'normalizeHttpExternalUrl'],
] as $file => $functions) {
    $source = (string)file_get_contents(PLACES_ROOT . '/' . $file);
    foreach ($functions as $function) {
        if (!preg_match('/^function ' . $function . '\(.*?^}/ms', $source, $match)) {
            throw new LogicException('Chybí funkce: ' . $function);
        }
        eval($match[0]);
    }
}

function db_connect(): PDO { return $GLOBALS['fixture']; }
function getSetting(string $key, string $fallback): string { return $fallback; }
function siteUrl(string $path): string { return 'https://places.test' . BASE_URL . $path; }
function isModuleEnabled(string $name): bool { return $name === 'places' && $GLOBALS['enabled']; }
function checkMaintenanceMode(): void {}
function trackPageView(string $type, int $id): void { $GLOBALS['views'][] = [$type, $id]; }
function fixtureImagePath(string $file): string { return $file === 'centrum.jpg' ? '/fixture/centrum.jpg' : ''; }

final class PlaceResponse extends RuntimeException {}
function requireHttpMethods(array $methods): string
{
    if (!in_array($_SERVER['REQUEST_METHOD'], $methods, true)) {
        throw new PlaceResponse('', 405);
    }
    return $_SERVER['REQUEST_METHOD'];
}
function fixtureHeader(string $header, bool $replace = true, int $code = 302): void
{
    $GLOBALS['location'] = $header;
    $GLOBALS['status'] = $code;
}
function renderPublicNotFoundPage(array $data): void
{
    throw new PlaceResponse($data['title'], 404);
}
function renderPublicPage(array $data): void
{
    if (!in_array($data['view'], ['modules/places-index', 'modules/places-article'], true)) {
        throw new LogicException('Neznámá šablona míst.');
    }
    $GLOBALS['pageData'] = $data;
    extract($data['view_data'], EXTR_SKIP);
    require PLACES_ROOT . '/themes/default/views/' . $data['view'] . '.php';
}

function placeRequest(string $entry, array $query = [], string $method = 'GET'): string
{
    static $number = 0;
    if (!in_array($entry, ['index', 'place'], true)) {
        throw new LogicException('Neznámý vstup.');
    }
    $_GET = $query;
    $_SERVER['REQUEST_METHOD'] = $method;
    $GLOBALS['pageData'] = $GLOBALS['views'] = [];
    $GLOBALS['status'] = 200;
    $GLOBALS['location'] = '';
    $source = (string)file_get_contents(PLACES_ROOT . '/places/' . $entry . '.php');
    $code = preg_replace("~^<\\?php\\s+require_once __DIR__ \\. '/\\.\\./db\\.php';~", '', $source, 1, $count);
    if ($count !== 1 || $code === null || preg_match('/\b(?:require|include)(?:_once)?\b/', $code)) {
        throw new LogicException('Nepodařilo se izolovat vstup: ' . $entry);
    }
    // Vlastní prostor pro funkci počtu míst při opakovaném načtení výpisu.
    ob_start();
    try {
        eval('namespace PlaceRequest' . (++$number) . '; use \PDO; use function \fixtureHeader as header; '
            . 'use function \fixtureImagePath as placeStoredImagePath; '
            . str_replace('exit;', 'throw new \PlaceResponse();', $code));
    } catch (PlaceResponse $response) {
        if ($response->getCode() !== 0) {
            $GLOBALS['status'] = $response->getCode();
        }
    } finally {
        $html = (string)ob_get_clean();
    }
    return $html;
}

function checkPlace(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    ++$GLOBALS['checks'];
}

function placeDom(string $html): DOMXPath
{
    $document = new DOMDocument();
    $document->loadHTML('<!doctype html><meta charset="utf-8"><body>' . $html . '</body>',
        LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $dom = new DOMXPath($document);
    checkPlace($GLOBALS['status'] === 200 && $dom->query('//h1')->length === 1, 'Jeden hlavní nadpis.');
    $ids = [];
    foreach ($dom->query('//@id') as $attribute) {
        checkPlace($attribute->value !== '' && !isset($ids[$attribute->value]), 'Duplicitní ID: ' . $attribute->value);
        $ids[$attribute->value] = true;
    }
    foreach ($dom->query('//@aria-labelledby | //@aria-describedby | //label/@for') as $attribute) {
        foreach (explode(' ', $attribute->value) as $id) {
            checkPlace(isset($ids[$id]), 'Chybí cíl vazby: ' . $id);
        }
    }
    foreach ($dom->query('//a[@target="_blank"]') as $link) {
        checkPlace($link->getAttribute('rel') === 'noopener noreferrer'
            && str_contains($link->textContent, 'otevře se v novém okně'), 'Oznámení nového okna.');
    }
    return $dom;
}

function listedIds(): array
{
    return array_map('intval', array_column($GLOBALS['pageData']['view_data']['places'], 'id'));
}

$checks = 0;
$enabled = true;
$fixture = new KoraTestSqlite('sqlite::memory:', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
if (getenv('KORA_RC_STRINGIFY_FETCHES') === '1' || in_array('--stringify', $argv, true)) {
    $fixture->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
}
$fixture->exec("CREATE TABLE cms_places (
    id INTEGER PRIMARY KEY, name TEXT, slug TEXT COLLATE RTRIM UNIQUE, place_kind TEXT DEFAULT 'sight',
    category TEXT, locality TEXT, address TEXT, excerpt TEXT, description TEXT, url TEXT,
    image_file TEXT, contact_phone TEXT, contact_email TEXT, latitude NUMERIC, longitude NUMERIC,
    opening_hours TEXT, status TEXT DEFAULT 'published', is_published INTEGER DEFAULT 1, deleted_at TEXT
);
INSERT INTO cms_places (id, name, slug, category, locality, status, is_published, deleted_at) VALUES
    (1, 'Tajné A', 'koncept', 'Tajná A', 'Tajná obec A', 'draft', 1, NULL),
    (2, 'Tajné B', 'ceka', 'Tajná B', 'Tajná obec B', 'pending', 1, NULL),
    (3, 'Tajné C', 'skryte', 'Tajná C', 'Tajná obec C', 'published', 0, NULL),
    (4, 'Tajné D', 'kos', 'Tajná D', 'Tajná obec D', 'published', 1, '2026-01-01');");

$html = placeRequest('index');
checkPlace(!str_contains($html, 'Tajn') && listedIds() === []
    && str_contains($html, 'Zatím tu nejsou žádná zveřejněná místa.'), 'Výpis ani nabídky nesmějí prozradit skryté místo.');
foreach ([1 => 'koncept', 2 => 'ceka', 3 => 'skryte', 4 => 'kos', 99 => 'nezname'] as $id => $slug) {
    foreach ([['id' => (string)$id], ['slug' => $slug]] as $query) {
        $html = placeRequest('place', $query);
        checkPlace($status === 404 && $html === '' && $views === [] && $location === '', 'Nedostupný detail: ' . $slug);
    }
}

$fixture->exec("INSERT INTO cms_places (id, name, slug, category, locality, excerpt, description, image_file) VALUES
    (5, 'Nula', '0', ' 0 ', ' 0 ', '0', '0', 'chybi.jpg'),
    (6, 'Památník', '', '', '', '', 'Jediný popis', ''),
    (7, 'Rozcestí', 'rozcesti', 'Turistika', '', 'Sleva 100%_!', '', ''),
    (8, 'Staré místo', 'Dům 23!', '', '', '', '', '');
UPDATE cms_places SET opening_hours = '0' WHERE id = 5;
UPDATE cms_places SET contact_phone = 'volejte po obědě', contact_email = 'není e-mail',
    latitude = 91, longitude = 14, url = 'javascript:chyba' WHERE id = 7;");
$insert = $fixture->prepare("INSERT INTO cms_places (id, name, slug, address, place_kind, category, locality, description)
    VALUES (?, 'Informační centrum', ?, ?, 'info', ' Les & voda ', ' Lipová ', 'Dům & les')");
for ($i = 11; $i <= 23; ++$i) {
    $insert->execute([$i, 'dum-' . $i, 'Náves ' . $i]);
}
$fixture->exec("UPDATE cms_places SET image_file = 'centrum.jpg', contact_phone = '+420 123-456-789',
    contact_email = 'info+les@example.test', latitude = 0, longitude = -14.5, url = 'example.test/les',
    excerpt = 'Tip na výlet' WHERE id = 23");

foreach (['%', '_', '!', '100%_!', 'Turistika'] as $term) {
    placeRequest('index', ['q' => $term]);
    checkPlace(listedIds() === [7], 'Doslovné hledání: ' . $term);
}
placeRequest('index', ['kind' => '', 'category' => '', 'locality' => '', 'q' => 'Náves 23']);
checkPlace(listedIds() === [23] && $pageData['view_data']['listingQuery'] === ['q' => 'Náves 23'],
    'Hledání v adrese s prázdnými filtry.');
$html = placeRequest('index', ['q' => 'Tajné']);
checkPlace(listedIds() === [] && str_contains($html, 'Pro zvolený filtr se nenašla žádná místa.'), 'Prázdný výsledek hledání.');
$dom = placeDom(placeRequest('index', ['q' => '0', 'category' => '0', 'locality' => '0', 'strana' => []]));
checkPlace(listedIds() === [5] && $dom->query('//option[@selected and @value="0"]')->length === 2
    && $dom->query('//article//span[normalize-space(.)="0"]')->length === 3
    && $dom->query('//img')->length === 0, 'Nuly ve filtrech, adrese a kartě, nedostupný obrázek.');
checkPlace($dom->evaluate('string(//article//h2/a/@href)') === '/cms/places/0?q=0&category=0&locality=0', 'Odkaz se slugem 0.');
placeRequest('place', ['id' => '5']);
checkPlace($status === 302 && $location === 'Location: /cms/places/0', 'Přesměrování na slug 0.');
$dom = placeDom(placeRequest('place', ['slug' => '0', 'q' => '0', 'category' => '0', 'locality' => '0']));
checkPlace($pageData['view_data']['backUrl'] === PLACES_INDEX . '?q=0&category=0&locality=0'
    && $dom->query('//p[@class="article-shell__lead" and .="0"]')->length === 1
    && $dom->query('//div[contains(@class, "prose") and normalize-space(.)="0"]')->length === 2
    && $dom->query('//img')->length === 0 && !str_contains($pageData['extra_head_html'], '"image"'),
    'Nulové údaje na detailu, návrat a chybějící fotografie i v JSON-LD.');

foreach ([['q' => [], 'kind' => [], 'category' => [], 'locality' => []],
    ['kind' => 'neznámý', 'category' => 'Tajná A', 'locality' => 'Tajná obec D'],
    ['q' => str_repeat('ř', 201)], ['q' => "\xff"]] as $query) {
    $html = placeRequest('index', $query);
    $dom = placeDom($html);
    checkPlace($dom->query('//*[@role="alert"]')->length === 1 && listedIds() === []
        && !str_contains($html, 'Tajná') && !str_contains($html, 'Array')
        && $dom->query('//*[@class="empty-state"]')->length === 0
        && $dom->evaluate('string(//a[.="Zrušit filtr"]/@href)') === PLACES_INDEX, 'Neplatný filtr nesmí rozšířit výpis.');
    foreach (array_keys($query) as $key) {
        checkPlace($dom->query("//*[@name='$key' and @aria-invalid='true' and @aria-describedby='places-error-$key']")->length === 1,
            'Chybí konkrétní chyba pole: ' . $key);
    }
}

$filters = ['q' => 'Dům & les', 'kind' => 'info', 'category' => 'Les & voda', 'locality' => 'Lipová'];
foreach (['q' => 'Nula', 'kind' => 'sight', 'category' => 'Turistika', 'locality' => '0'] as $key => $other) {
    placeRequest('index', [$key => $other] + $filters);
    checkPlace(listedIds() === [] && $pageData['view_data']['filterErrors'] === []
        && $pageData['view_data']['resultCountLabel'] === '0 míst', 'Chybí podmínka filtru: ' . $key);
}
$dom = placeDom(placeRequest('index', ['category' => 'nedostupná'] + $filters));
checkPlace($dom->query('//*[@aria-invalid="true" and @name="category"]')->length === 1
    && $dom->evaluate('string(//input[@name="q"]/@value)') === $filters['q']
    && $dom->query('//option[@selected and (@value="info" or @value="Lipová")]')->length === 2,
    'Při opravě kategorie zůstanou platné filtry vyplněné.');
$context = $filters + ['strana' => '2'];
$second = PLACES_INDEX . '?' . http_build_query($context);
$dom = placeDom(placeRequest('index', $filters));
checkPlace(listedIds() === range(11, 22) && $pageData['view_data']['resultCountLabel'] === '13 míst'
    && $dom->evaluate('string(//nav//a[@rel="next"]/@href)') === $second, 'Počet, stabilní pořadí a následující stránka.');
checkPlace($dom->query('//form[@method="get" and @action="/cms/places/index.php"]/fieldset/legend[.="Filtrovat adresář míst"]')->length === 1
    && $dom->query('//form//label[@for]')->length === 4 && $dom->query('//option[@selected]')->length === 3
    && $dom->evaluate('string(//input[@name="q"]/@value)') === $filters['q'], 'Popisky a zachování polí formuláře.');
$dom = placeDom(placeRequest('index', $filters + ['strana' => '900']));
checkPlace(listedIds() === [23] && $pageData['meta']['url'] === 'https://places.test' . $second
    && str_contains($pageData['title'], 'strana 2')
    && $dom->query('//nav//*[@aria-current="page"]')->length === 1
    && $dom->evaluate('string(//nav//a[@rel="prev"]/@href)') === PLACES_INDEX . '?' . http_build_query($filters) . '&strana=1',
    'Poslední skutečná stránka, předchozí stránka a kanonická URL.');
$link = $dom->evaluate('string(//article//h2/a/@href)');
checkPlace($link === '/cms/places/dum-23?' . http_build_query($context)
    && $dom->query('//article//a[starts-with(@href, "/cms/places/dum-23?")]')->length === 3
    && $dom->query('//img[@src="/cms/places/image.php?id=23" and contains(@alt, "Náves 23")]')->length === 1
    && $dom->query('//a[starts-with(., "Zobrazit místo: Informační centrum, Náves 23")]')->length === 1
    && $dom->query('//a[@href="https://example.test/les" and contains(., "Navštívit web: Informační centrum")]')->length === 1,
    'Odkazy na kartě a rozlišení stejnojmenných míst.');
parse_str((string)parse_url($link, PHP_URL_QUERY), $backQuery);
placeRequest('place', ['id' => '23', 'redirect' => '//example.test'] + $backQuery);
checkPlace($status === 302 && $location === 'Location: ' . $link && $views === [], 'Interní přesměrování s kontextem výpisu.');
$dom = placeDom(placeRequest('place', ['slug' => 'DUM-23'] + $backQuery));
$canonical = 'https://places.test/cms/places/dum-23';
checkPlace($dom->evaluate('string(//a[contains(., "Zpět na zajímavá místa")]/@href)') === $second
    && $dom->evaluate('string(//button[contains(., "Kopírovat odkaz")]/@data-url)') === $canonical
    && $pageData['meta']['url'] === $canonical && str_contains($pageData['extra_head_html'], $canonical)
    && $views === [['place', 23]], 'Návrat se všemi filtry, sdílení bez filtrů a jedno zobrazení.');
checkPlace($dom->query('//a[@href="tel:+420123456789"]')->length === 1
    && $dom->query('//a[@href="mailto:info%2Bles@example.test"]')->length === 1
    && $dom->query('//a[contains(@href, "google.com/maps/search/?api=1&query=0%2C-14.5")]')->length === 1
    && $dom->query('//img[@src="/cms/places/image.php?id=23"]')->length === 1, 'Telefon, e-mail, GPS s nulou a veřejná fotografie.');

foreach (['', ' ', [], 'dum 23', 'Dům 23!', 'dum--23', 'dum-23/', 'dum-23 ', str_repeat('x', 256), 'koncept'] as $badSlug) {
    placeRequest('place', ['slug' => $badSlug, 'id' => '23']);
    checkPlace($status === 404 && $views === [] && $location === '' && $pageData === [], 'Chybný nebo skrytý slug nesmí přejít na ID.');
}
foreach (['0', '-1', '23x', []] as $badId) {
    placeRequest('place', ['id' => $badId]);
    checkPlace($status === 404 && $views === [] && $location === '', 'Chybné ID musí skončit na 404.');
}
placeRequest('place');
checkPlace($status === 302 && $location === 'Location: ' . PLACES_INDEX, 'Vstup bez identifikátoru vede na výpis.');
foreach ([['q' => [], 'kind' => [], 'category' => [], 'locality' => [], 'strana' => []],
    ['q' => "\xff", 'kind' => 'cizí', 'category' => 'Tajná A', 'locality' => 'Tajná obec D', 'strana' => '2x']] as $query) {
    placeRequest('place', ['slug' => 'dum-23', 'redirect' => '//example.test'] + $query);
    checkPlace($pageData['view_data']['backUrl'] === PLACES_INDEX, 'Návrat nesmí šířit neplatné parametry ani skryté volby.');
}
placeRequest('place', ['slug' => 'dum-23', 'category' => 'Turistika']);
checkPlace($pageData['view_data']['backUrl'] === PLACES_INDEX . '?category=Turistika', 'Platný původní filtr po změně kategorie.');

foreach ([6 => 'Památník', 8 => 'Staré místo'] as $id => $title) {
    $dom = placeDom(placeRequest('index', ['q' => $title]));
    $legacy = '/cms/places/place.php?id=' . $id;
    checkPlace($dom->evaluate('string(//article//h2/a/@href)') === $legacy . '&q=' . urlencode($title),
        'Chybějící nebo neplatný uložený slug musí použít ID.');
    $html = placeRequest('place', ['id' => (string)$id]);
    $dom = placeDom($html);
    checkPlace($dom->evaluate('string(//h1)') === $title && $pageData['meta']['url'] === 'https://places.test' . $legacy
        && $dom->query('//article//section')->length === 0, 'Bez záměny za jiné místo a bez prázdných oddílů.');
    if ($id === 6) {
        checkPlace(substr_count($html, 'Jediný popis') === 1, 'Bez samostatného perexu se neopakuje popis.');
    }
}
$html = placeRequest('place', ['slug' => 'rozcesti']);
$dom = placeDom($html);
checkPlace($dom->query('//article//section//a | //*[@id="place-info"] | //a[@target="_blank"]')->length === 0
    && str_contains($html, 'volejte po obědě') && str_contains($html, 'není e-mail')
    && !preg_match('/"(geo|telephone|email|sameAs)":/', $pageData['extra_head_html']),
    'Neplatný web, GPS a kontakty nesmějí vytvořit odkaz ani strukturovaná data.');

checkPlace(placePublicPath(['id' => 98, 'slug' => 'Dům 23!']) === BASE_URL . '/places/place.php?id=98',
    'Neplatný uložený slug nesmí vést na jiné místo.');
$fixture->exec("UPDATE cms_places SET slug = 'stare-misto ' WHERE id = 8");
placeRequest('place', ['slug' => 'stare-misto']);
checkPlace($status === 404 && !$views, 'Ani volnější porovnání v DB nepovolí odlišný slug.');
placeRequest('place', ['slug' => 'dum-23'], 'HEAD');
checkPlace($status === 200 && $views === [], 'HEAD nezapočítá návštěvu.');
$_SESSION['cms_user_id'] = 1;
placeRequest('place', ['slug' => 'dum-23']);
checkPlace($status === 200 && $views === [], 'Přihlášený správce se nezapočítá.');
unset($_SESSION['cms_user_id']);
foreach (['index', 'place'] as $entry) {
    $enabled = true;
    placeRequest($entry, ['slug' => 'dum-23'], 'POST');
    checkPlace($status === 405 && $pageData === [] && $views === [], 'Nepovolená metoda: ' . $entry);
    $enabled = false;
    placeRequest($entry, ['slug' => 'dum-23']);
    checkPlace($status === 302 && $location === 'Location: /cms/index.php' && $views === [] && $pageData === [],
        'Vypnutá Místa: ' . $entry);
}

echo 'Místa: OK (' . $checks . " kontrol)\n";
