<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/test_sqlite.php';
require_once __DIR__ . '/../lib/presentation.php';
require_once __DIR__ . '/../lib/definitions.php';
require_once __DIR__ . '/../lib/pagination.php';
require_once __DIR__ . '/../lib/mail.php';
require_once __DIR__ . '/../lib/content.php';
require_once __DIR__ . '/../lib/ui.php';

const BASE_URL = '/demo';
const FOOD_ROOT = BASE_URL . '/food/';
const FOOD_ARCHIVE = FOOD_ROOT . 'archive.php';
const FOOD_INDEX = FOOD_ROOT . 'index.php';

final class FoodResponse extends RuntimeException {}

function foodCheck(bool $ok, string $reason): void
{
    if (!$ok) {
        throw new RuntimeException($reason);
    }
}

function db_connect(): PDO
{
    foodCheck($GLOBALS['enabled'], 'Vypnutý modul načítá obsah.');
    return $GLOBALS['fixture'];
}

function getSetting(string $key, string $default = ''): string
{
    return $key === 'site_url' ? 'https://example.test' : $default;
}

function isModuleEnabled(string $module): bool { return $module === 'food' && $GLOBALS['enabled']; }
function currentUserHasCapability(string $capability): bool { return false; }
function sendNoStoreNoIndexHeaders(): void { $GLOBALS['protected'] = true; }
function sendNoSniffHeader(): void {}
function rateLimit(string $key, int $count, int $seconds): void { $GLOBALS['limited'] = $key; }
function trackPageView(string $type, int $id): void { $GLOBALS['views'][] = [$type, $id]; }
function foodRedirect(string $target): void { throw new FoodResponse($target, 302); }
function renderPublicNotFoundPage(array $data): void { throw new FoodResponse($data['title'], 404); }

function renderPublicPage(array $data): void
{
    foodCheck(in_array($data['view'], ['modules/food-index', 'modules/food-archive', 'modules/food-card'], true), 'Nečekaná šablona.');
    $GLOBALS['pageData'] = $data['view_data'];
    echo '<!doctype html><html lang="cs"><head><meta charset="utf-8"><title>', h($data['title']), '</title>';
    echo seoMeta($data['meta']), $data['extra_head_html'] ?? '', '</head><body>';
    extract($data['view_data'], EXTR_SKIP);
    require dirname(__DIR__) . '/themes/default/views/' . $data['view'] . '.php';
    echo '</body></html>';
}

function foodPage(string $entry, array $query = [], string $method = 'GET'): DOMXPath
{
    foodCheck(in_array($entry, ['index', 'archive', 'card'], true), 'Neznámý kontroler.');
    $_GET = $query;
    $_SERVER['REQUEST_METHOD'] = $method;
    $GLOBALS['views'] = $GLOBALS['pageData'] = [];
    $GLOBALS['protected'] = $GLOBALS['limited'] = false;
    $source = (string)file_get_contents(dirname(__DIR__) . '/food/' . $entry . '.php');
    $code = str_replace("require_once __DIR__ . '/../db.php';", '', $source, $count);
    foodCheck($count === 1 && !preg_match('/\b(require|include)(_once)?\b|db\.php|config\.php/', $code), 'Nelze izolovat ' . $entry);
    $code = str_replace(['header(', 'exit;'], ['foodRedirect(', 'throw new LogicException("Nečekaný konec");'], $code);
    ob_start();
    try {
        eval('?>' . $code);
        $html = (string)ob_get_contents();
    } finally {
        ob_end_clean();
    }
    $dom = new DOMDocument();
    $dom->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $x = new DOMXPath($dom);
    foodCheck($x->evaluate('count(//h1[normalize-space()])') === 1.0, 'Chybí jednoznačný hlavní nadpis.');
    foreach ($x->query('//@aria-labelledby | //@aria-describedby | //@aria-controls | //label/@for') as $attr) {
        foreach (explode(' ', $attr->nodeValue) as $ref) {
            foodCheck($ref !== '' && $x->evaluate("count(//*[@id='$ref'])") === 1.0, 'Chybná vazba: ' . $ref);
        }
    }
    foodCheck(!$x->evaluate('boolean(//a[not(@href) or not(normalize-space())] | //form[not(@method="get") or not(fieldset/legend)] | //fieldset[not(legend)])'),
        'Nepřístupný odkaz nebo formulář.');
    foodCheck(!str_contains($html, 'Soukromý') && !str_contains($html, 'neposilat@example.test'), 'Únik neveřejných údajů.');
    return $x;
}

function foodExpect(string $entry, array $query, int $status, string $target = '', string $method = 'GET'): void
{
    try {
        foodPage($entry, $query, $method);
    } catch (FoodResponse $response) {
        foodCheck($response->getCode() === $status && !$GLOBALS['views'] && !$GLOBALS['pageData']
            && ($target === '' || $response->getMessage() === 'Location: ' . $target), 'Nesprávná odpověď: ' . $response->getMessage());
        return;
    }
    throw new RuntimeException('Chybí odpověď ' . $status . ' pro ' . $entry);
}

function foodFollow(string $url): DOMXPath
{
    foodCheck(str_starts_with($url, FOOD_ROOT), 'Neplatný cíl: ' . $url);
    parse_str((string)parse_url($url, PHP_URL_QUERY), $params);
    $path = parse_url($url, PHP_URL_PATH);
    if (str_starts_with($path, FOOD_ROOT . 'card/')) {
        return foodPage('card', ['slug' => basename($path)] + $params);
    }
    return foodPage(basename($path, '.php'), $params);
}

// Prohlížeč pro GET nahradí query z action úspěšnými ovládacími prvky.
function foodSubmit(DOMXPath $x, string $legend, array $changes = []): DOMXPath
{
    $form = $x->query("//form[@aria-labelledby='$legend']")->item(0);
    foodCheck($form instanceof DOMElement, 'Chybí formulář ' . $legend);
    $fields = [];
    foreach ($x->query('.//input[not(@type="checkbox") or @checked] | .//select', $form) as $control) {
        $value = $control->tagName === 'select' ? $x->evaluate('string(option[@selected]/@value)', $control) : $control->getAttribute('value');
        $fields[] = urlencode($control->getAttribute('name')) . '=' . urlencode($value);
    }
    parse_str(implode('&', $fields), $params);
    return foodFollow(parse_url($form->getAttribute('action'), PHP_URL_PATH) . '?' . http_build_query($changes + $params));
}

set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $level)) {
        return false;
    }
    throw new ErrorException($message, 0, $level, $file, $line);
});

// Z bootstrapu používáme jen funkce bez připojení k databázi CMS.
foreach ([
    'db.php' => ['inputInt', 'h'],
    'auth.php' => ['internalRedirectTarget', 'normalizeHttpExternalUrl', 'normalizeHttpMethods', 'requireHttpMethods', 'cspNonce'],
] as $file => $names) {
    $source = (string)file_get_contents(dirname(__DIR__) . '/' . $file);
    foreach ($names as $name) {
        foodCheck(preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $match) === 1, 'Chybí funkce: ' . $name);
        eval(str_replace('exit;', 'throw new FoodResponse("Metoda", http_response_code());', $match[0]));
    }
}

$enabled = true;
$_SESSION = [];
$fixture = new KoraTestSqlite('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_STRINGIFY_FETCHES => getenv('KORA_RC_STRINGIFY_FETCHES') === '1',
]);
$fixture->createFunction('CURDATE', static fn (): string => date('Y-m-d'), 0);
$fixture->createFunction('FIND_IN_SET', static function ($value, $list): int {
    $pos = array_search((string)$value, explode(',', $list), true);
    return $pos === false ? 0 : $pos + 1;
}, 2);
$fixture->exec(<<<'SQL'
    CREATE TABLE cms_food_cards (id INTEGER PRIMARY KEY, title TEXT, slug TEXT, type TEXT DEFAULT 'food', description TEXT,
        content TEXT DEFAULT '', valid_from TEXT, valid_to TEXT, is_current INTEGER DEFAULT 0, is_published INTEGER DEFAULT 1,
        status TEXT DEFAULT 'published', deleted_at TEXT, created_at TEXT DEFAULT '2020-01-01', updated_at TEXT,
        order_email TEXT DEFAULT 'neposilat@example.test');
    CREATE TABLE cms_food_sections (id INTEGER PRIMARY KEY, card_id INTEGER, title TEXT, description TEXT, serving_date TEXT,
        serving_time_from TEXT, serving_time_to TEXT, serving_note TEXT, sort_order INTEGER);
    CREATE TABLE cms_food_items (id INTEGER PRIMARY KEY, card_id INTEGER, section_id INTEGER, title TEXT, description TEXT,
        price_amount REAL, price_currency TEXT, price_note TEXT, portion_label TEXT, energy_kj INTEGER, energy_kcal INTEGER,
        protein_g REAL, carbs_g REAL, fat_g REAL, salt_g REAL, media_id INTEGER, image_alt_text TEXT,
        allergens TEXT DEFAULT '', dietary_flags TEXT DEFAULT '', is_available INTEGER DEFAULT 1, sort_order INTEGER);
    CREATE TABLE cms_food_item_variants (id INTEGER PRIMARY KEY, card_id INTEGER, item_id INTEGER, label TEXT, portion_label TEXT,
        price_amount REAL, price_currency TEXT, price_note TEXT, is_available INTEGER, sort_order INTEGER);
    CREATE TABLE cms_media (id INTEGER PRIMARY KEY, filename TEXT, original_name TEXT, mime_type TEXT, visibility TEXT, alt_text TEXT, file_size INTEGER);
    INSERT INTO cms_food_cards (id,title,slug,is_current) VALUES
        (20,'Nápoje','napoje',1), (21,'Minulý','minuly',1), (22,'Příští','pristi',1), (23,'Starší adresa','menu--1',0),
        (24,'Nula','0',0), (25,'Soukromý koncept','koncept',1), (26,'Soukromý koš','kos',1), (27,'Soukromý vypnutý','vypnuto',1);
    UPDATE cms_food_cards SET type='beverage' WHERE id=20;
    UPDATE cms_food_cards SET valid_to='2001-01-01' WHERE id=21;
    UPDATE cms_food_cards SET valid_from='2099-01-01' WHERE id=22;
    UPDATE cms_food_cards SET content='**Původní** nabídka' WHERE id=23;
    UPDATE cms_food_cards SET status='pending' WHERE id=25;
    UPDATE cms_food_cards SET deleted_at='2024-01-01' WHERE id=26;
    UPDATE cms_food_cards SET is_published=0 WHERE id=27;
    INSERT INTO cms_food_sections (id,card_id,title,serving_date) VALUES
        (20,20,'Nápoje','2024-02-29'),(31,1,'Večeře','2024-03-01'),(32,1,'Prázdná','2024-03-02');
    INSERT INTO cms_food_items (id,card_id,section_id,title,dietary_flags,allergens,is_available) VALUES
        (20,20,20,'Voda','vegan','',1),(31,1,31,'Zítra','vegan,spicy','',1),
        (32,1,1,'Vyprodáno','vegan,spicy','',0),(33,1,1,'Mléko','vegan,spicy','7',1),
        (34,1,1,'Bez porce','','',1);
    INSERT INTO cms_food_item_variants (card_id,item_id,label,price_amount,is_available) VALUES
        (1,32,'Malá',10,1),(1,34,'Velká',15,0);
    SQL);
for ($id = 1; $id <= 13; $id++) {
    $fixture->exec("INSERT INTO cms_food_cards (id,title,slug) VALUES ($id,'Menu $id','menu-$id');
        INSERT INTO cms_food_sections (id,card_id,title,serving_date) VALUES ($id,$id,'Oběd','2024-02-29');
        INSERT INTO cms_food_items (id,card_id,section_id,title,dietary_flags) VALUES ($id,$id,$id,'Salát 100%_!','vegan,spicy');");
}
$fixture->exec('UPDATE cms_food_cards SET is_current=1, valid_from=CURDATE(), valid_to=CURDATE() WHERE id=13');

foreach (['index', 'archive', 'card'] as $entry) {
    $enabled = false;
    foodExpect($entry, [], 302, BASE_URL . '/index.php');
    $enabled = true;
    foodExpect($entry, [], 405, '', 'POST');
}
foreach ([25 => 'koncept', 26 => 'kos', 27 => 'vypnuto'] as $id => $slug) {
    foodExpect('card', ['id' => (string)$id], 404);
    foodExpect('card', ['slug' => $slug], 404);
}
foreach (['', ['menu-1'], 'menu--1', ' menu-1', 'menu-1/', 'Menu 1', str_repeat('a', 256)] as $bad) {
    foodExpect('card', ['slug' => $bad, 'id' => '1'], 404);
}
foodExpect('card', ['id' => ['1']], 404);
foodExpect('card', ['id' => '24', 'return' => '//example.org'], 302, FOOD_ROOT . 'card/0');
foodExpect('card', ['id' => '1', 'scope' => 'all', 'den' => '2024-02-29', 'preview' => 'tajné'], 302, FOOD_ROOT . 'card/menu-1?scope=all&den=2024-02-29');

$all = foodPage('archive');
foodCheck(array_column($pageData['scopeLinks'], 'count') === [16, 1, 1, 18]
    && $all->evaluate('count(//article)') === 12.0, 'Chybné počty období nebo zveřejnění.');
$legacy = foodPage('archive', ['q' => 'Starší']);
$legacyUrl = $legacy->evaluate('string(//article//h3/a/@href)');
foodCheck(str_starts_with($legacyUrl, FOOD_ROOT . 'card.php?id=23&'), 'Starý slug míří na jiný lístek.');
$old = foodFollow($legacyUrl);
foodCheck($old->evaluate('boolean(//strong[.="Původní"])')
    && foodSubmit($old, 'food-card-structured-filter-title')->evaluate('string(//h1)') === 'Starší adresa', 'GET ztratil ID lístku.');

$filters = ['dieta' => ['vegan', 'spicy'], 'bez_alergenu' => ['1', '7'], 'pouze_dostupne' => '1', 'den' => '2024-02-29'];
$combined = ['scope' => 'current', 'typ' => 'food', 'q' => '100%_!'] + $filters;
$first = foodPage('archive', $combined);
foodCheck($protected && $limited === 'food_search' && array_column($pageData['scopeLinks'], 'count') === [13, 0, 0, 13]
    && $first->evaluate('count(//input[@checked])') === 5.0, 'Neúplný filtr nebo chybný počet shod.');
$next = $first->evaluate('string(//a[@rel="next"]/@href)');
$second = foodFollow($next);
foodCheck(str_ends_with($next, 'strana=2#food-archive-results') && $second->evaluate('count(//article)') === 1.0
    && $second->evaluate('normalize-space(//article//h3/a)') === 'Menu 1'
    && str_contains($second->evaluate('string(//title)'), 'strana 2 z 2')
    && str_ends_with($second->evaluate('string(//link[@rel="canonical"]/@href)'), 'strana=2')
    && !preg_match('/vegan|alergenu|100%/', $second->document->saveHTML($second->query('//head')->item(0))),
    'Chybné stránkování nebo osobní filtry v metadatech.');
foreach (['food-archive-legend', 'food-archive-structured-filter-title'] as $legend) {
    $submitted = foodSubmit($second, $legend);
    foodCheck($submitted->evaluate('string(//a[@rel="next"]/@href)') === $next, 'Formulář nepřenesl filtry nebo neresetoval stránku.');
}
$detailUrl = $second->evaluate('string(//article//h3/a/@href)');
$detail = foodFollow($detailUrl);
foodCheck($protected && $views === [['food_card', 1]] && $detail->evaluate('count(//h4)') === 1.0
    && $detail->evaluate('string(//h4)') === 'Salát 100%_!'
    && $detail->evaluate('string(//link[@rel="canonical"]/@href)') === 'https://example.test' . FOOD_ROOT . 'card/menu-1'
    && $detail->evaluate('boolean(//*[@hidden]//button[contains(@class,"js-print-page")])'), 'Detail nesouhlasí s výpisem nebo tisk vyžaduje JS.');
$day = foodFollow($detail->evaluate('string(//nav[@aria-labelledby="food-card-day-nav-title"]/a[last()]/@href)'));
foodCheck($day->evaluate('string(//h4)') === 'Zítra' && $day->evaluate('count(//nav//a[@aria-current="page"])') === 1.0,
    'Změna dne nezobrazila správnou nabídku.');
$changed = foodSubmit($day, 'food-card-structured-filter-title', ['dieta' => ['alcohol']]);
foodCheck($changed->evaluate('boolean(//p[@class="empty-state"])') && !$changed->evaluate('boolean(//h4)'), 'Prázdný filtr zobrazil jiné jídlo.');
$cleared = foodFollow($changed->evaluate('string(//a[.="Zrušit filtr položek"]/@href)'));
foodCheck($cleared->evaluate('string(//h4)') === 'Zítra' && !$cleared->evaluate('boolean(//input[@checked])'), 'Zrušení položek zrušilo den.');
foreach ([$detail, $day, $changed, $cleared] as $view) {
    $back = $view->evaluate('string(//a[contains(.,"Zpět do archivu")]/@href)');
    foodCheck($back === $view->evaluate('string(//a[.="Archiv"]/@href)') . '#food-archive-results'
        && foodFollow($back)->evaluate('string(//article//h3/a/@href)') === $detailUrl, 'Návrat neobnovil původní stránku a filtry.');
}
foreach ([['q' => 'Vyprodáno'], ['q' => 'Zítra'], ['q' => 'Mléko'], ['den' => '2024-03-02']] as $other) {
    foodCheck(!foodPage('archive', $other + $combined)->evaluate('boolean(//article)'), 'Spojení různých položek či dnů.');
}
foreach (['q' => ['x'], 'typ' => 'jiný', 'scope' => ['all'], 'den' => '2024-02-30'] as $key => $bad) {
    $error = foodPage('archive', [$key => $bad] + $combined);
    foodCheck($error->evaluate("boolean(//*[@name='$key' and @aria-invalid='true' and @aria-describedby])")
        && $error->evaluate('boolean(//*[@role="alert" and @aria-atomic="true"])')
        && !$error->evaluate('boolean(//article | //*[@id="food-archive-results"])'), 'Chybný filtr: ' . $key);
}
foreach (['index', 'card'] as $entry) {
    $error = foodPage($entry, ['slug' => 'menu-1', 'den' => ['2024-02-29']]);
    foodCheck($error->evaluate('boolean(//*[@role="alert"])') && !$error->evaluate('boolean(//h4 | //script[@type="application/ld+json"])')
        && !$views, 'Neplatný den nesmí tiše zobrazit všechny dny.');
}
$menu = foodPage('index');
foodCheck($menu->evaluate('count(//section[@data-panel and not(@hidden)]/h2[@tabindex="-1"])') === 2.0
    && $menu->evaluate('boolean(//*[@role="tablist" and @hidden])')
    && $menu->evaluate('normalize-space(//*[@id="food-panel-food"]/h2/a)') === 'Menu 13', 'Nabídky bez JS nebo hranice platnosti.');
$beverages = foodPage('archive', ['typ' => 'beverage', 'den' => '2024-02-29', 'dieta' => ['vegan']]);
$indexUrl = $beverages->evaluate('string(//a[contains(.,"Aktuální lístek")]/@href)');
$index = foodFollow($indexUrl);
foodCheck($index->evaluate('count(//input[@name="den"])') === 1.0
    && $index->evaluate('boolean(//input[@name="den" and @type="date" and @value="2024-02-29"])'), 'Den není jednoznačný.');
$otherDay = foodSubmit($index, 'food-index-structured-filter-title', ['den' => '2024-03-01']);
foodCheck(!$otherDay->evaluate('boolean(//h4)') && $otherDay->evaluate('boolean(//input[@value="vegan" and @checked])')
    && foodFollow($otherDay->evaluate('string(//a[@data-food-clear-day]/@href)'))->evaluate('count(//h4)') === 2.0,
    'Změna nebo zrušení dne na přehledu ztratily filtr.');
$drink = foodFollow($index->evaluate('string(//*[@id="food-panel-beverage"]/h2/a/@href)'));
foodCheck(str_ends_with($indexUrl, '#beverage') && $drink->evaluate('string(//a[contains(.,"Zpět")]/@href)') === $indexUrl
    && $drink->evaluate('string(//h4)') === 'Voda', 'Návrat k nápojům ztratil filtry nebo kotvu.');
$preview = foodPage('archive', ['q' => 'Vyprodáno']);
foodCheck(str_contains($preview->evaluate('string(//article)'), 'Vyprodáno (nedostupné)'), 'Náhled zamlčel nedostupnost.');
$sold = foodPage('card', ['slug' => 'MENU-1'], 'HEAD');
foodCheck(!$views && $sold->evaluate('count(//strong[.="Nedostupné"])') === 2.0
    && $sold->evaluate('count(//dt/span[contains(.,"nedostupná")])') === 2.0, 'HEAD, nedostupná položka či její varianty.');
$onlyAvailable = ['pouze_dostupne' => '1'];
$variantQuery = ['q' => 'Bez porce'] + $onlyAvailable;
foodCheck(!foodPage('archive', $variantQuery)->evaluate('boolean(//article)')
    && !foodPage('card', ['slug' => 'menu-1'] + $onlyAvailable)->evaluate('boolean(//h4[.="Bez porce"])'),
    'Dostupnost nesmí započítat položku bez dostupných variant.');
$fixture->exec('UPDATE cms_food_item_variants SET is_available=1 WHERE item_id=34');
foodCheck(foodPage('archive', $variantQuery)->evaluate('boolean(//article)')
    && foodPage('card', ['slug' => 'menu-1'] + $onlyAvailable)->evaluate('boolean(//h4[.="Bez porce"])'),
    'Vrácená varianta chybí v archivu nebo v detailu.');
$fixture->exec('UPDATE cms_food_item_variants SET is_available=0 WHERE item_id=34');
$absent = foodPage('card', ['slug' => 'menu-1', 'den' => '2024-03-02']);
foodCheck(!$absent->evaluate('boolean(//h4)') && str_contains($absent->evaluate('string(//body)'), foodServingDateLabel('2024-03-02'))
    && foodFollow($absent->evaluate('string(//a[.="Celý lístek"]/@href)'))->evaluate('count(//h4)') === 5.0, 'Den mimo nabídku nelze rozpoznat nebo zrušit.');
$_SESSION['cms_user_id'] = 7;
foodPage('card', ['slug' => 'menu-1']);
foodCheck(!$views, 'Přihlášený uživatel nesmí navyšovat veřejné statistiky.');
unset($_SESSION['cms_user_id']);
$archive = foodPage('card', ['slug' => 'minuly', 'scope' => 'current', 'strana' => '3']);
foodCheck(!str_contains($archive->evaluate('string(//body)'), 'Aktuální doporučený')
    && $archive->evaluate('string(//a[contains(.,"Zpět")]/@href)') === FOOD_ARCHIVE . '?scope=archive#food-archive-results', 'Archivní lístek není aktuální.');
echo "Veřejné lístky Food: OK\n";
