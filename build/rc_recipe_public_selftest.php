<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASE_URL', '/cms');
require_once __DIR__ . '/test_sqlite.php';
require_once dirname(__DIR__) . '/lib/definitions.php';
require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/pagination.php';
require_once dirname(__DIR__) . '/lib/recipes.php';

function h(?string $value): string { return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function siteUrl(string $path): string { return 'https://recipes.test' . BASE_URL . $path; }
function getSetting(string $key, string $fallback): string { return $fallback; }
function db_connect(): PDO { return $GLOBALS['fixture']; }
function isModuleEnabled(string $name): bool { return $name === 'recipes' && $GLOBALS['enabled']; }
function checkMaintenanceMode(): void {}
function rateLimit(string $key, int $limit, int $seconds): void {}
function trackPageView(string $kind, int $id): void { $GLOBALS['views'][] = $id; }
function sendNoStoreNoIndexHeaders(): void { $GLOBALS['private'] = true; }
function csrfToken(): string { return 'test-token'; }
function verifyCsrf(): void
{
    if (($_POST['csrf_token'] ?? '') !== csrfToken()) {
        throw new RecipeResponse('csrf');
    }
}
function requireHttpMethods(array $methods): void
{
    if (!in_array($_SERVER['REQUEST_METHOD'], $methods, true)) {
        throw new RecipeResponse('405');
    }
}
function inputInt(string $source, string $key): ?int
{
    $values = $source === 'get' ? $_GET : $_POST;
    return filter_var($values[$key] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
}
function mediaPublicImageAvailable(array $media): bool
{
    return (int)$media['id'] > 0 && $media['visibility'] === 'public' && $media['filename'] !== '';
}
function mediaFileUrl(array $media): string { return BASE_URL . '/media/' . $media['filename']; }
function normalizeHttpExternalUrl(string $url, bool $prependScheme = true): string
{
    return !$prependScheme && preg_match('~^https?://~i', $url) && filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
}

final class RecipeResponse extends RuntimeException {}
function renderPublicNotFoundPage(array $data): void { throw new RecipeResponse('404'); }
function renderPublicPage(array $data): void
{
    $GLOBALS['page'] = $data;
    extract($data['view_data'], EXTR_SKIP);
    require dirname(__DIR__) . '/themes/default/views/' . $data['view'] . '.php';
}

// Pouze místní handlery, bez db.php, webového serveru a skutečné relace.
function recipeRequest(string $entry, array $query = [], array $post = [], string $method = 'GET'): string
{
    if (!in_array($entry, ['index', 'recipe', 'shopping', 'cookbook'], true)) {
        throw new LogicException($entry);
    }
    $_GET = $query;
    $_POST = $post;
    $_SERVER['REQUEST_METHOD'] = $post === [] ? $method : 'POST';
    $GLOBALS['page'] = [];
    $GLOBALS['private'] = false;
    $source = (string)file_get_contents(dirname(__DIR__) . '/recipes/' . $entry . '.php');
    $source = str_replace("require_once __DIR__ . '/../db.php';", '', $source, $count);
    if ($count !== 1 || str_contains($source, 'db.php')) {
        throw new LogicException('Nepodařilo se izolovat bootstrap.');
    }
    $source = str_replace("header('Location: ' . ", 'throw new RecipeResponse(', $source);
    $source = str_replace('exit;', "throw new LogicException('Neočekávané ukončení handleru.');", $source);
    ob_start();
    try {
        eval('?>' . $source);
        return (string)ob_get_contents();
    } catch (RecipeResponse $response) {
        return $response->getMessage();
    } finally {
        ob_end_clean();
    }
}

function recipeCheck(bool $ok, string $message): void
{
    $GLOBALS['checks']++;
    if (!$ok) {
        $GLOBALS['failures'][] = $message;
    }
}

function recipeDom(string $html): DOMXPath
{
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $dom = new DOMXPath($doc);
    foreach ($dom->query('//*[@aria-labelledby or @aria-describedby or @for]') as $node) {
        foreach (['aria-labelledby', 'aria-describedby', 'for'] as $attr) {
            foreach (preg_split('/\s+/', trim($node->getAttribute($attr)), -1, PREG_SPLIT_NO_EMPTY) as $id) {
                recipeCheck($dom->query("//*[@id='$id']")->length === 1, "Nejednoznačná vazba $attr: $id");
            }
        }
    }
    recipeCheck($dom->query('//form[not(fieldset/legend)]')->length === 0, 'Formulář bez legendy');
    foreach ($dom->query('//input[not(@type="hidden")] | //select') as $control) {
        $id = $control->getAttribute('id');
        recipeCheck($id !== '' && $dom->query("//label[@for='$id']")->length === 1, "Chybějící popisek: $id");
    }
    recipeCheck($dom->query('//ul[not(li)] | //ol[not(li)] | //dl[not(.//dt)]')->length === 0, 'Prázdný seznam v obsahu');
    return $dom;
}

$checks = 0;
$failures = $views = $_SESSION = [];
$enabled = true;
$fixture = new KoraTestSqlite('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
if (getenv('KORA_RC_STRINGIFY_FETCHES') === '1') {
    $fixture->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
}
$fixture->createFunction('NOW', static fn () => '2026-01-01 12:00:00', 0);
$fixture->createFunction('FIND_IN_SET', static function ($item, $csv): int {
    $position = array_search((string)$item, explode(',', (string)$csv), true);
    return $position === false ? 0 : $position + 1;
}, 2);
$fixture->exec("CREATE TABLE cms_recipe_categories (id INTEGER PRIMARY KEY, name TEXT, slug TEXT,
    is_active INTEGER, description TEXT DEFAULT '', meta_title TEXT DEFAULT '', meta_description TEXT DEFAULT '', sort_order INTEGER);
    INSERT INTO cms_recipe_categories (id,name,slug,is_active) VALUES
        (1,'Polévky','polevky',1),(2,'Skrytá','skryta',0),(3,'Dezerty','dezerty',1);
    CREATE TABLE cms_media (id INTEGER PRIMARY KEY, filename TEXT, file_size INTEGER, original_name TEXT,
        alt_text TEXT, mime_type TEXT, visibility TEXT);
    INSERT INTO cms_media VALUES (1,'tajne.jpg',10,'foto','Soukromá fotka','image/jpeg','private');
    CREATE TABLE cms_recipes (id INTEGER PRIMARY KEY, category_id INTEGER, title TEXT, slug TEXT, servings INTEGER,
        prep_minutes INTEGER, cook_minutes INTEGER, dietary_flags TEXT, allergens TEXT, difficulty TEXT DEFAULT 'easy',
        media_id INTEGER, status TEXT DEFAULT 'published', publish_at TEXT, deleted_at TEXT,
        created_at TEXT DEFAULT '2025-01-01', summary TEXT DEFAULT '', notes TEXT DEFAULT '', meta_title TEXT DEFAULT '',
        meta_description TEXT DEFAULT '', source_url TEXT DEFAULT '', source_name TEXT DEFAULT '');
    INSERT INTO cms_recipes (id,category_id,title,slug,servings,prep_minutes,cook_minutes,dietary_flags,allergens) VALUES
        (1,1,'Mrkev & hrášek','mrkev',4,10,20,'vegetarian,vegan','11'),
        (2,1,'Vývar','vyvar',2,10,21,'vegetarian','1,7'),
        (3,1,'Koncept','koncept',4,1,1,'',''),(4,1,'Koš','kos',4,1,1,'',''),
        (5,1,'Zítra','zitra',4,1,1,'',''),(6,2,'Tajný','tajny',4,1,1,'',''),
        (7,3,'Zmrzlina','zmrzlina',NULL,NULL,NULL,'',''),(8,3,'Kompot','kompot',NULL,NULL,15,'','');
    UPDATE cms_recipes SET media_id=1, publish_at=NOW(), source_url='ftp://example.test/a', source_name='Archiv' WHERE id=1;
    UPDATE cms_recipes SET status='draft' WHERE id=3;
    UPDATE cms_recipes SET deleted_at=NOW() WHERE id=4;
    UPDATE cms_recipes SET publish_at='2026-01-02' WHERE id=5;
    CREATE TABLE cms_recipe_ingredient_groups (id INTEGER PRIMARY KEY, recipe_id INTEGER, title TEXT, sort_order INTEGER);
    INSERT INTO cms_recipe_ingredient_groups VALUES (1,1,'Základ',1),(2,1,'',2),(3,2,'',1),(4,7,'',1);
    CREATE TABLE cms_recipe_ingredients (id INTEGER PRIMARY KEY, recipe_id INTEGER, group_id INTEGER,
        name TEXT, amount TEXT, quantity_min TEXT, quantity_max TEXT, unit TEXT, note TEXT DEFAULT '',
        is_optional INTEGER DEFAULT 0, sort_order INTEGER DEFAULT 1);
    INSERT INTO cms_recipe_ingredients (id,recipe_id,group_id,name,amount,quantity_min,quantity_max,unit) VALUES
        (1,1,1,'Mrkev 100%_!','','250.0000','350.0000','g'),(2,1,1,'Sůl','podle chuti',NULL,NULL,''),
        (3,2,3,'Voda','','1.0000',NULL,'l'),(4,7,4,'Cukr','podle chuti',NULL,NULL,'');
    CREATE TABLE cms_recipe_steps (id INTEGER PRIMARY KEY, recipe_id INTEGER, instruction TEXT, title TEXT DEFAULT '',
        media_id INTEGER, sort_order INTEGER DEFAULT 1);
    INSERT INTO cms_recipe_steps (id,recipe_id,instruction,media_id) VALUES
        (1,1,'Vařte.',1),(2,2,'Zahřejte.',NULL),(3,7,'Zmrazte.',NULL),(4,8,'Povařte.',NULL);");

$enabled = false;
foreach (['index', 'recipe', 'shopping'] as $entry) {
    recipeCheck(recipeRequest($entry, ['slug' => 'mrkev']) === '/cms/index.php', "Vypnutý modul: $entry");
}
$enabled = true;
$catalog = recipeDom(recipeRequest('index', ['category' => '']));
recipeCheck((int)$page['view_data']['total'] === 4 && $catalog->query('//article')->length === 4
    && $catalog->query('//option[@value="1" and contains(., "Polévky (2)")]')->length === 1,
    'Počet veřejných receptů a kategorie včetně okamžiku publikace');
recipeCheck($catalog->query('//a[@href="/cms/recipes/nakupni-seznam"]')->length === 1, 'Přístup k seznamu z katalogu');
foreach ([3 => 'koncept', 4 => 'kos', 5 => 'zitra', 6 => 'tajny'] as $id => $slug) {
    recipeCheck(recipeRequest('recipe', ['slug' => $slug]) === '404' && recipeFindPublicById($fixture, $id) === null,
        "Neveřejný detail či nákup: $slug");
}
recipeCheck($views === [], 'Skryté recepty se nesmějí započítat');
recipeCheck(recipeRequest('recipe', ['slug' => 'mrkev/']) === '404' && $views === [], 'Chybná adresa nemá otevřít ani započítat jiný recept');
recipeCheck(recipeRequest('cookbook', ['category_slug' => 'polevky!']) === '404', 'Chybná kategorie nesmí spustit export jiné kuchařky');
foreach ([['category_slug' => 'skryta'], ['category_slug' => 'polevky!'], ['category' => '2'], ['category' => '999'], ['category' => ['1']]] as $query) {
    recipeCheck(recipeRequest('index', $query) === '404', 'Neznámá či neaktivní kategorie nesmí rozšířit výpis');
}
foreach ([['q' => ['x']], ['cas_max' => '1441'], ['obtiznost' => 'nic'], ['dieta' => [['vegan']]], ['bez_alergenu' => ['7', '15']]] as $query) {
    $invalid = recipeDom(recipeRequest('index', $query));
    recipeCheck($invalid->query('//article')->length === 0 && $invalid->query('//*[@role="alert"]')->length === 1
        && $invalid->query('//*[@aria-invalid="true" and @aria-describedby]')->length === 1
        && $invalid->query('//a[.="Zrušit filtr"]')->length === 1,
        'Chybí vysvětlení nebo se filtr tiše zahodil: ' . key($query));
    if (isset($query['cas_max'])) {
        recipeCheck($invalid->evaluate('string(//input[@name="cas_max"]/@value)') === '1441', 'Zadaný čas zůstává k opravě');
    }
}
$noResults = recipeDom(recipeRequest('index', ['q' => 'neexistuje']));
recipeCheck($noResults->query('//article | //*[@role="alert"]')->length === 0
    && $noResults->query('//*[@role="status" and contains(., "žádné veřejné recepty")]')->length === 1,
    'Platný filtr bez shody není chyba formuláře');
$time = recipeDom(recipeRequest('index', ['cas_max' => '30']));
recipeCheck($time->query('//article')->length === 2 && str_contains($time->evaluate('string(//div)'), 'Kompot')
    && !str_contains($time->evaluate('string(//div)'), 'Vývar'), 'Mez času včetně hranice, jednoho známého času a bez neznámých');
$filters = ['category' => '1', 'q' => '100%_!', 'dieta' => ['vegan', 'vegetarian'], 'obtiznost' => 'easy',
    'bez_alergenu' => ['1', '7'], 'cas_max' => '30'];
$catalog = recipeDom(recipeRequest('index', $filters));
recipeCheck($catalog->query('//article')->length === 1 && $catalog->query('//input[@checked]')->length === 4
    && $catalog->query('//img')->length === 0, 'Doslovné hledání, kombinace filtrů, 1 není 11 a neveřejná fotografie');
$detailUrl = $catalog->evaluate('string(//article//h2/a/@href)');
parse_str((string)parse_url($detailUrl, PHP_URL_QUERY), $context);
recipeCheck(($context['category_slug'] ?? '') === 'polevky' && ($context['bez_alergenu'] ?? []) === ['1', '7'],
    'Odkaz přenáší kategorii a volby');
$detail = recipeDom(recipeRequest('recipe', ['slug' => 'mrkev', 'porce' => '6'] + $context));
recipeCheck(str_contains($page['extra_head_html'], '"recipeYield":"6 porcí"')
    && str_contains($page['extra_head_html'], '375–525 g'), 'Strukturovaná data patří k zobrazenému počtu porcí');
recipeCheck($detail->evaluate('string(//dt[.="Porce"]/../dd)') === '6'
    && $detail->evaluate('string(//input[@name="servings"]/@value)') === '6'
    && str_contains($detail->evaluate('string(//article)'), '375–525 g')
    && str_contains($detail->evaluate('string(//article)'), 'podle chuti'), 'Shodné porce, přepočet rozsahu a slovní množství');
recipeCheck($detail->query('//img | //a[starts-with(@href,"ftp:")]')->length === 0
    && str_contains($detail->evaluate('string(//article)'), 'Archiv'), 'Jen veřejná média a ověřené HTTP(S) zdroje');
recipeCheck($detail->evaluate('string(//footer/a/@href)') === recipeListingPath($context)
    && $detail->query('//input[@name="bez_alergenu[]"]')->length === 2, 'Návrat k filtrům i po přepočtu');
$invalid = recipeDom(recipeRequest('recipe', ['slug' => 'mrkev', 'porce' => ['6']]));
recipeCheck($invalid->query('//input[@aria-invalid="true"]')->length === 1
    && str_contains($invalid->evaluate('string(//article)'), '250–350 g'), 'Vadné porce ponechají původní množství');
$empty = recipeDom(recipeRequest('recipe', ['slug' => 'kompot']));
recipeCheck($empty->query('//form[@method="post"]')->length === 0
    && str_contains($empty->evaluate('string(//article)'), 'Povařte.'), 'Detail bez surovin zachová postup, ale nenabídne prázdný nákup');

$fixture->beginTransaction();
for ($id = 10; $id <= 21; $id++) {
    $fixture->exec("INSERT INTO cms_recipes (id,category_id,title,slug,prep_minutes,dietary_flags,allergens)
        VALUES ($id,1,'Mrkev $id','mrkev-$id',5,'vegetarian,vegan','11')");
}
$paged = ['category_slug' => 'polevky', 'dieta' => ['vegan', 'vegetarian'], 'bez_alergenu' => ['1', '7'], 'cas_max' => 30];
$first = recipeDom(recipeRequest('index', $paged));
$secondUrl = $first->evaluate('string(//a[@rel="next"]/@href)');
recipeCheck($secondUrl === recipeListingPath($paged + ['strana' => 2]), 'Stránkování zachová kategorii a všechny filtry');
$second = recipeDom(recipeRequest('index', $paged + ['strana' => '99']));
recipeCheck($second->query('//article')->length === 1 && (int)$page['view_data']['total'] === 13
    && str_contains($second->evaluate('string(//article//h2/a/@href)'), 'strana=2'), 'Počet shod a odkaz na poslední dostupnou stránku');
$fixture->rollBack();

function shoppingPost(string $action, int $id, array $data = []): string
{
    return recipeRequest('shopping', [], $data + ['action' => $action, 'recipe_id' => (string)$id, 'csrf_token' => csrfToken()]);
}

$list = recipeShoppingPublicPath();
recipeCheck(shoppingPost('add', 1, ['csrf_token' => '', 'servings' => '6']) === 'csrf' && $_SESSION === [], 'CSRF před zápisem');
recipeCheck(shoppingPost('add', 6) === $list . '?msg=missing' && $_SESSION['recipe_shopping_list'] === [], 'Neaktivní kategorie v nákupu');
recipeCheck(shoppingPost('add', 8) === $list . '?msg=missing' && $_SESSION['recipe_shopping_list'] === [], 'Nákup bez surovin');
shoppingPost('add', 1, ['servings' => '101']);
$retry = recipeDom(recipeRequest('shopping'));
recipeCheck($retry->query('//*[@role="alert"]//a[@href="/cms/recipes/mrkev"]')->length === 1
    && $_SESSION['recipe_shopping_list'] === [], 'Neplatné přidání nabídne opravu na detailu, protože v seznamu ještě není pole');
$fixture->beginTransaction();
for ($id = 10; $id <= 59; $id++) {
    $fixture->exec("INSERT INTO cms_recipes (id,category_id,title,slug) VALUES ($id,1,'Jídlo $id','jidlo-$id');
        INSERT INTO cms_recipe_ingredient_groups VALUES ($id,$id,'',1);
        INSERT INTO cms_recipe_ingredients (id,recipe_id,group_id,name) VALUES ($id,$id,$id,'Mouka')");
}
$_SESSION['recipe_shopping_list'] = array_fill(10, 50, 1);
recipeCheck(shoppingPost('add', 1, ['servings' => '2']) === $list . '?msg=full'
    && !isset($_SESSION['recipe_shopping_list'][1]), 'Padesát platných položek nelze překročit');
$fixture->exec('DELETE FROM cms_recipe_ingredients WHERE recipe_id=10');
recipeCheck(shoppingPost('add', 1, ['servings' => '2']) === $list . '?msg=added'
    && !isset($_SESSION['recipe_shopping_list'][10]) && count($_SESSION['recipe_shopping_list']) === 50,
    'Nedostupná položka bez ingrediencí nesmí blokovat místo');
$fixture->rollBack();
$_SESSION = [];
recipeCheck(shoppingPost('add', 1, ['servings' => '6']) === $list . '?msg=added' && $private, 'Přidání s vybranými porcemi');
recipeRequest('shopping', [], [], 'HEAD');
$shopping = recipeDom(recipeRequest('shopping'));
recipeCheck($private && $page['meta']['robots'] === 'noindex,nofollow' && $shopping->query('//*[@role="status"]')->length === 1,
    'Soukromý seznam a hlášení i po HEAD');
recipeCheck($shopping->evaluate('string(//article/h2/a/@href)') === '/cms/recipes/mrkev?porce=6'
    && str_contains($shopping->evaluate('string(//article)'), '375–525 g'), 'Odkaz na detail musí zachovat nákupní množství');
recipeCheck(!str_contains(recipeRequest('shopping', ['msg' => 'added']), 'Recept byl přidán'), 'Hlášení je jednorázové a nepochází z URL');
shoppingPost('add', 7);
$shopping = recipeDom(recipeRequest('shopping'));
recipeCheck($shopping->query('//input[@name="servings"]')->length === 1
    && $shopping->query('//a[@href="/cms/recipes/zmrzlina"]')->length === 1, 'Bez číselných množství se nic nepřepočítá');
shoppingPost('update', 1, ['servings' => '101']);
$shopping = recipeDom(recipeRequest('shopping'));
recipeCheck($shopping->query('//input[@id="shopping-servings-1" and @aria-invalid="true" and @value="6"]')->length === 1
    && $_SESSION['recipe_shopping_list'][1] === 6, 'Neplatný přepočet nepoškodí výběr');
shoppingPost('clear', 0);
$shopping = recipeDom(recipeRequest('shopping'));
recipeCheck(count($_SESSION['recipe_shopping_list']) === 2
    && $shopping->query('//input[@name="confirm_action" and @aria-invalid="true" and not(@checked)]')->length === 1,
    'Vyprázdnění vyžaduje čerstvé potvrzení');
shoppingPost('remove', 7);
recipeCheck(shoppingPost('update', 1, ['servings' => '2']) === $list . '?msg=updated'
    && str_contains(recipeRequest('shopping'), '125–175 g'), 'Aktualizované množství i po odebrání jiného receptu');
shoppingPost('update', 1, ['servings' => '3']);
$fixture->exec('UPDATE cms_recipe_categories SET is_active=0 WHERE id=1');
$hidden = recipeDom(recipeRequest('shopping'));
recipeCheck($hidden->query('//article')->length === 0 && $hidden->query('//input[@name="confirm_action"]')->length === 1
    && $hidden->query('//*[@role="alert"]')->length === 1 && !str_contains($hidden->evaluate('string(//body)'), 'Mrkev'),
    'Po skrytí položky nehlásit úspěch a umožnit vyprázdnění bez prozrazení názvu');
recipeCheck(shoppingPost('clear', 0, ['confirm_action' => '1']) === $list . '?msg=cleared'
    && $_SESSION['recipe_shopping_list'] === [], 'Potvrzené vyprázdnění');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, array_unique($failures)) . PHP_EOL);
    exit(1);
}
echo "Veřejné recepty: OK ($checks kontrol)." . PHP_EOL;
