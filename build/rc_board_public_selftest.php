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
require_once __DIR__ . '/../lib/filedownloads.php';
require_once __DIR__ . '/../lib/mail.php';
require_once __DIR__ . '/../lib/content.php';
require_once __DIR__ . '/../lib/ui.php';

const BASE_URL = '/demo';
const BOARD_PATH = BASE_URL . '/board/';
const BOARD_INDEX = BOARD_PATH . 'index.php';
const BOARD_CATEGORY = BOARD_PATH . 'kategorie/rada-obce';
const BOARD_NOW = '2024-03-01 00:00:00';

final class BoardResponse extends RuntimeException {}

function boardCheck(bool $ok, string $reason): void
{
    if (!$ok) {
        throw new RuntimeException($reason);
    }
}

function db_connect(): PDO
{
    boardCheck($GLOBALS['enabled'], 'Vypnutá Vývěska nesmí načítat obsah.');
    return $GLOBALS['fixture'];
}

function getSetting(string $key, string $default = ''): string
{
    return $GLOBALS['settings'][$key] ?? $default;
}

function isModuleEnabled(string $module): bool { return $module === 'board' && $GLOBALS['enabled']; }
function currentUserHasCapability(string $capability): bool { return false; }
function sendNoStoreNoIndexHeaders(): void { $GLOBALS['protected'] = true; }
function sendNoSniffHeader(): void {}
function trackPageView(string $type, int $id): void { $GLOBALS['views'][] = [$type, $id]; }
function koraLog(string $level, string $message, array $context): void { $GLOBALS['logs'][] = [$level, $message]; }
function boardRedirect(string $location): void { throw new BoardResponse($location, 302); }
function renderPublicNotFoundPage(array $data): void { throw new BoardResponse($data['title'], 404); }

function renderPublicPage(array $data): void
{
    boardCheck(in_array($data['view'], ['modules/board-index', 'modules/board-article'], true), 'Nečekaná šablona.');
    $GLOBALS['pageData'] = $data['view_data'];
    echo '<!doctype html><html lang="cs"><head><meta charset="utf-8"><title>', h($data['title']), '</title>';
    echo seoMeta($data['meta'] + ['title' => $data['title']]), '</head><body>';
    extract($data['view_data'], EXTR_SKIP);
    require dirname(__DIR__) . '/themes/default/views/' . $data['view'] . '.php';
    echo '</body></html>';
}

function boardPage(string $entry, array $query = [], string $method = 'GET'): DOMXPath
{
    boardCheck(in_array($entry, ['index', 'document'], true), 'Nečekaný vstup.');
    $_GET = $query;
    $_SERVER['REQUEST_METHOD'] = $method;
    $GLOBALS['views'] = $GLOBALS['logs'] = $GLOBALS['pageData'] = [];
    $GLOBALS['protected'] = false;
    $source = (string)file_get_contents(dirname(__DIR__) . '/board/' . $entry . '.php');
    $code = str_replace("require_once __DIR__ . '/../db.php';", '', $source, $count);
    boardCheck($count === 1 && !preg_match('/\b(require|include)(_once)?\b|db\.php|config\.php/', $code), 'Nelze izolovat vstup ' . $entry);
    $code = str_replace(['header(', 'exit;'], ['boardRedirect(', 'throw new LogicException("Nečekaný konec");'], $code);
    ob_start();
    try {
        eval('?>' . $code);
        $html = (string)ob_get_contents();
    } finally {
        ob_end_clean();
    }

    $dom = new DOMDocument();
    $dom->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($dom);
    boardCheck($xpath->evaluate('count(//h1[normalize-space()])') === 1.0, 'Chybí jednoznačný hlavní nadpis.');
    foreach ($xpath->query('//@aria-labelledby | //@aria-describedby | //label/@for') as $attr) {
        foreach (explode(' ', $attr->nodeValue) as $ref) {
            boardCheck($ref !== '' && $xpath->evaluate("count(//*[@id='$ref'])") === 1.0, 'Chybná vazba: ' . $ref);
        }
    }
    boardCheck(!$xpath->evaluate('boolean(//a[not(@href) or @href="" or not(normalize-space()) or @aria-hidden="true"])'), 'Nepřístupný odkaz.');
    return $xpath;
}

function boardExpect(string $entry, array $query, int $status = 404, string $target = '', string $method = 'GET'): void
{
    try {
        boardPage($entry, $query, $method);
    } catch (BoardResponse $response) {
        boardCheck($response->getCode() === $status && !$GLOBALS['views'] && !$GLOBALS['pageData']
            && ($target === '' || $response->getMessage() === 'Location: ' . $target), 'Nesprávná odpověď: ' . $response->getMessage());
        return;
    }
    throw new RuntimeException('Chybí odpověď ' . $status . ' pro ' . $entry . ': ' . json_encode($query));
}

// Projdeme skutečné interní odkazy bez HTTP, se stejnými parametry jako při přepisu URL.
function boardFollow(string $url): DOMXPath
{
    $path = parse_url($url, PHP_URL_PATH);
    parse_str((string)parse_url($url, PHP_URL_QUERY), $params);
    if ($path === BOARD_INDEX) {
        return boardPage('index', $params);
    }
    if (str_starts_with($path, BOARD_PATH . 'kategorie/')) {
        return boardPage('index', ['category_slug' => basename($path)] + $params);
    }
    boardCheck(str_starts_with($path, BOARD_PATH), 'Cizí návrat: ' . $url);
    return boardPage('document', $path === BOARD_PATH . 'document.php' ? $params : ['slug' => basename($path)] + $params);
}

set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $level)) {
        return false;
    }
    throw new ErrorException($message, 0, $level, $file, $line);
});

// Z bootstrapu jen samostatné funkce. Konfigurace ani připojení CMS se nespouštějí.
foreach ([
    'db.php' => ['inputInt', 'h'],
    'auth.php' => ['internalRedirectTarget', 'normalizeHttpExternalUrl', 'normalizeHttpMethods', 'requireHttpMethods'],
] as $file => $names) {
    $source = (string)file_get_contents(dirname(__DIR__) . '/' . $file);
    foreach ($names as $name) {
        boardCheck(preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $match) === 1, 'Chybí funkce: ' . $name);
        eval(str_replace('exit;', 'throw new BoardResponse("Metoda", http_response_code());', $match[0]));
    }
}

$enabled = true;
$settings = ['site_url' => 'https://example.test', 'board_per_page' => '50', 'site_name' => 'Obec', 'board_public_label' => 'Vývěska'];
$_SESSION = [];
$fixture = new KoraTestSqlite('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_STRINGIFY_FETCHES => getenv('KORA_RC_STRINGIFY_FETCHES') === '1',
]);
$fixture->createFunction('NOW', static fn (): string => BOARD_NOW, 0);
$fixture->createFunction('CURDATE', static fn (): string => substr(BOARD_NOW, 0, 10), 0);
$fixture->createFunction('DATE_FORMAT', static fn (string $date, string $format): string => substr($date, 0, 7), 2);
$fixture->exec(<<<'SQL'
    CREATE TABLE cms_board_categories (id INTEGER PRIMARY KEY, name TEXT, slug TEXT, description TEXT, meta_title TEXT,
        meta_description TEXT, updated_at TEXT, sort_order INTEGER);
    INSERT INTO cms_board_categories (id,name,slug,description,meta_title,meta_description) VALUES
        (1,'Rada & obec','rada-obce','**Program** jednání','Zasedání rady','Termíny zasedání'),
        (2,'Komise','komise','','',''), (3,'Historie','historie','','',''),
        (4,'Skrytá kategorie','skryta','Skrytý popis','',''), (5,'Původní','rada--obce','','',''),
        (6,'Číslo','0','','','');
    CREATE TABLE cms_board (id INTEGER PRIMARY KEY, title TEXT, slug TEXT, excerpt TEXT, description TEXT,
        category_id INTEGER, original_name TEXT, filename TEXT, file_size INTEGER, image_file TEXT,
        contact_name TEXT, contact_phone TEXT, contact_email TEXT, posted_date TEXT DEFAULT '2024-02-29',
        removal_date TEXT, created_at TEXT, is_pinned INTEGER DEFAULT 0, is_published INTEGER DEFAULT 1,
        status TEXT DEFAULT 'published', deleted_at TEXT, publish_at TEXT, unpublish_at TEXT, preview_token TEXT COLLATE NOCASE);
    CREATE TABLE cms_board_publication_events (id INTEGER PRIMARY KEY, board_id INTEGER, event_type TEXT, event_date TEXT,
        public_path TEXT, attachment_name TEXT, attachment_size INTEGER, attachment_checksum TEXT);
    INSERT INTO cms_board_publication_events (board_id,event_type,event_date,public_path)
        VALUES (2,'published','2024-02-01 08:00:00','/demo/board/stary-zapis');
    INSERT INTO cms_board (id,title,slug,category_id,posted_date,removal_date) VALUES
        (1,'Plán 100%_!','novy-plan',1,'2024-02-29','2024-03-01'),
        (2,'Zápis rady','stary-zapis',1,'2024-02-01','2024-02-29'),
        (3,'Porada','porada',1,'2024-02-15','2024-03-02'),
        (4,'Komise 100%_!','komise',2,'2024-02-29',NULL),
        (5,'Jiný měsíc 100%_!','brezen',1,'2024-03-01',NULL),
        (6,'Podobný 100XY!','podobny',1,'2024-02-20',NULL),
        (7,'Dřívější','drive',3,'2023-12-01','2023-12-31'),
        (8,'Starší adresa','novy--plan',5,'2024-01-01',NULL),
        (9,'Nula','0',6,'2024-01-15',NULL);
    UPDATE cms_board SET publish_at=NOW(), is_pinned=1, contact_phone='123 456 789' WHERE id=1;
    UPDATE cms_board SET excerpt='Zpráva 100%_!', description='Původní obsah' WHERE id=2;
    UPDATE cms_board SET original_name='podklady 100%_!.pdf', contact_email='porada@example.test', contact_name='Dana' WHERE id=3;
    INSERT INTO cms_board (id,title,slug,category_id,posted_date,is_published,status,deleted_at,publish_at,unpublish_at) VALUES
        (11,'Skrytý koncept','koncept',4,'2022-01-01',1,'draft',NULL,NULL,NULL),
        (12,'Skrytý ve frontě','ceka',4,'2022-01-01',1,'pending',NULL,NULL,NULL),
        (13,'Skrytý koš','kos',4,'2022-01-01',1,'published',NOW(),NULL,NULL),
        (14,'Skrytý plán','plan',4,'2022-01-01',1,'published',NULL,'2024-03-01 00:00:01',NULL),
        (15,'Skrytý konec','konec',4,'2022-01-01',1,'published',NULL,NULL,NOW()),
        (16,'Skrytý zítřek','zitra',4,'2024-03-02',1,'published',NULL,NULL,NULL),
        (17,'Skrytý vypnutý','vypnuto',4,'2022-01-01',0,'published',NULL,NULL,NULL);
    UPDATE cms_board SET preview_token='ukazka', description='Neveřejný obsah' WHERE id IN (11,13);
    SQL);

foreach (['index', 'document'] as $entry) {
    $enabled = false;
    boardExpect($entry, ['id' => '11', 'preview' => 'ukazka'], 302, BASE_URL . '/index.php');
    $enabled = true;
    boardExpect($entry, ['id' => '1'], 405, '', 'POST');
}
foreach ([11 => 'koncept', 12 => 'ceka', 13 => 'kos', 14 => 'plan', 15 => 'konec', 16 => 'zitra', 17 => 'vypnuto'] as $id => $slug) {
    boardExpect('document', ['slug' => $slug]);
    boardExpect('document', ['id' => (string)$id]);
}
foreach (['', ['novy-plan'], 'Nový plán', 'novy--plan', 'novy-plan/', ' novy-plan', str_repeat('a', 256)] as $bad) {
    boardExpect('document', ['slug' => $bad, 'id' => '1']);
}
foreach (['', ['rada-obce'], 'Rada obce', 'rada--obce', 'rada-obce/', ' rada-obce', str_repeat('a', 256)] as $bad) {
    boardExpect('index', ['category_slug' => $bad, 'kat' => '1']);
}
foreach ([['kat' => '999'], ['kat' => ['1']], ['kat' => '4'], ['category_slug' => 'skryta'],
    ['category_slug' => 'rada-obce', 'kat' => '2'], ['category_slug' => 'chybi']] as $bad) {
    boardExpect('index', $bad);
}
boardExpect('document', ['id' => ['1']]);
boardExpect('document', ['id' => '9'], 302, BOARD_PATH . '0');
boardExpect('document', ['id' => '1'], 302, BOARD_PATH . 'novy-plan');
boardCheck(boardPage('index', ['category_slug' => '0'])->evaluate('string(//a[@class="link-list__title"]/@href)') === BOARD_PATH . '0?kat=6',
    'Platná nulová adresa se ztratila.');

$all = boardPage('index', ['scope' => 'all']);
boardCheck($all->evaluate('count(//a[@class="link-list__title"])') === 9.0
    && !str_contains($all->evaluate('string(//body)'), 'Skryt')
    && !$all->evaluate('boolean(//option[@value="2022-01"])')
    && array_column($pageData['scopeLinks'], 'count') === [7, 2, 9], 'Neveřejný obsah, období nebo chybné počty.');
boardCheck($all->evaluate('count(//form[@method="get"]/fieldset[legend[normalize-space()]]//label)') === 3.0
    && $all->evaluate('string(//form/@action)') === BOARD_INDEX
    && $all->evaluate('string(//input[@name="scope"]/@value)') === 'all'
    && $all->evaluate('count(//nav[@class="tab-nav"]/a[@aria-current="page"])') === 1.0,
    'Formulář nebo navigace nepředává rozsah.');
boardCheck($all->evaluate('string(//a[normalize-space()="Starší adresa"]/@href)') === BOARD_PATH . 'document.php?id=8&scope=all'
    && $all->evaluate('string(//a[normalize-space()="Původní"]/@href)') === BOARD_INDEX . '?kat=5&scope=all',
    'Vadná uložená adresa míří na jiný dokument nebo kategorii.');
$old = boardFollow($all->evaluate('string(//a[normalize-space()="Starší adresa"]/@href)'));
boardCheck($old->evaluate('string(//h1)') === 'Starší adresa'
    && $old->evaluate('string(//button/@data-url)') === siteUrl('/board/document.php?id=8'), 'Starý dokument není dostupný přes ID.');
$legacyCategory = boardFollow($old->evaluate('string(//a[@class="pill"]/@href)'));
$legacyDetail = boardFollow($legacyCategory->evaluate('string(//a[@class="link-list__title"]/@href)'));
boardCheck($legacyCategory->evaluate('string(//h1)') === 'Kategorie: Původní'
    && $legacyDetail->evaluate('string(//a[contains(.,"Zpět")]/@href)') === BOARD_INDEX . '?kat=5&scope=all',
    'Návrat do kategorie bez platného slugu vynechal nebo zdvojil ID.');
$zero = boardPage('index', ['q' => '0']);
boardCheck($zero->evaluate('count(//a[@class="link-list__title"])') === 5.0
    && $zero->evaluate('string(//input[@name="q"]/@value)') === '0'
    && $zero->evaluate('string(//nav[@class="tab-nav"]/a[2]/@href)') === BOARD_INDEX . '?q=0&scope=archive',
    'Nula není prázdný dotaz.');

foreach (['100%_!' => 5, '%' => 5, '_' => 5, '!' => 6, 'Původní obsah' => 1, 'Rada & obec' => 5, '123 456' => 1,
    'porada@example' => 1, 'Dana' => 1, 'podklady' => 1, 'Skrytý' => 0] as $term => $count) {
    $list = boardPage('index', ['q' => $term, 'scope' => 'all']);
    boardCheck($list->evaluate('count(//a[@class="link-list__title"])') === (float)$count, 'Chybné doslovné hledání: ' . $term);
}

$category = boardPage('index', ['category_slug' => 'RADA-OBCE']);
boardCheck($category->evaluate('string(//h1)') === 'Kategorie: Rada & obec'
    && $category->evaluate('string(//title)') === 'Zasedání rady - Obec'
    && $category->evaluate('string(//meta[@name="description"]/@content)') === 'Termíny zasedání'
    && $category->evaluate('string(//link[@rel="canonical"]/@href)') === 'https://example.test' . BOARD_CATEGORY
    && $category->evaluate('boolean(//strong[.="Program"])')
    && $category->evaluate('string(//select[@name="kat"]/option[@selected]/@value)') === '1', 'Vlastní metadata, popis nebo výběr kategorie chybí.');

$settings['board_per_page'] = '2';
$combined = ['q' => '100%_!', 'kat' => '1', 'month' => '2024-02', 'scope' => 'all'];
$first = boardPage('index', $combined);
boardCheck(array_column($pageData['scopeLinks'], 'count') === [2, 1, 3]
    && $first->evaluate('normalize-space(//a[@class="link-list__title"])') === 'Plán 100%_!'
    && $first->evaluate('count(//a[@class="link-list__title"])') === 2.0
    && $first->evaluate('normalize-space(//select[@name="month"]/option[@selected])') === 'únor 2024'
    && !str_contains($first->evaluate('string(//body)'), 'Sejmuto')
    && $first->evaluate('string(//a[.="Zrušit filtr"]/@href)') === BOARD_INDEX, 'Nesouhlasí filtry nebo hranice data sejmutí.');
$next = $first->evaluate('string(//a[@rel="next"]/@href)');
boardCheck($next === BOARD_CATEGORY . '?q=100%25_%21&month=2024-02&scope=all&strana=2', 'Stránkování ztratilo kontext.');
$second = boardFollow($next);
boardCheck($second->evaluate('string(//link[@rel="canonical"]/@href)') === 'https://example.test' . $next
    && $second->evaluate('normalize-space(//a[@class="link-list__title"])') === 'Zápis rady'
    && $second->evaluate('boolean(//span[.="Archivní položka"])')
    && $second->evaluate('boolean(//a[starts-with(.,"Trvalý odkaz") and @href="/demo/board/stary-zapis"])'), 'Chybná druhá strana.');
$archiveUrl = $second->evaluate('string(//nav[@class="tab-nav"]/a[2]/@href)');
boardCheck($archiveUrl === BOARD_CATEGORY . '?q=100%25_%21&month=2024-02&scope=archive'
    && boardFollow($archiveUrl)->evaluate('normalize-space(//a[@class="link-list__title"])') === 'Zápis rady', 'Přepnutí rozsahu nevrací na první stranu se stejnými filtry.');
$detailUrl = $second->evaluate('string(//a[@class="link-list__title"]/@href)');
$detail = boardFollow($detailUrl);
$back = $detail->evaluate('string(//a[contains(.,"Zpět")]/@href)');
boardCheck($back === $next && $views === [['board', 2]]
    && $detail->evaluate('string(//a[@class="pill"]/@href)') === BOARD_CATEGORY . '?scope=all'
    && $detail->evaluate('string(//button/@data-url)') === siteUrl('/board/stary-zapis')
    && $detail->evaluate('string(//link[@rel="canonical"]/@href)') === siteUrl('/board/stary-zapis')
    && $detail->evaluate('boolean(//h2[.="Evidence zveřejnění"])'), 'Návrat, trvalá adresa nebo evidence detailu neodpovídá výpisu.');
boardCheck(boardFollow($back)->evaluate('string(//a[@class="link-list__title"]/@href)') === $detailUrl, 'Návrat nevede ke stejnému dokumentu.');
boardExpect('document', $combined + ['id' => '2', 'strana' => '2', 'return' => '//example.org'], 302, $detailUrl);

$empty = boardPage('index', ['category_slug' => 'historie']);
$archive = boardFollow($empty->evaluate('string(//p[@class="empty-state"]/a/@href)'));
boardCheck($archive->evaluate('normalize-space(//a[@class="link-list__title"])') === 'Dřívější', 'Z kategorie se nelze dostat k archivnímu obsahu.');
$archived = boardPage('document', ['slug' => 'STARY-ZAPIS', 'scope' => 'current', 'month' => '2024-03', 'kat' => '2', 'strana' => '7']);
boardCheck($archived->evaluate('string(//a[contains(.,"Zpět")]/@href)') === BOARD_INDEX . '?scope=archive'
    && $archived->evaluate('string(//a[@class="pill"]/@href)') === BOARD_CATEGORY . '?scope=archive'
    && $archived->evaluate('boolean(//span[.="Archivní položka"])'), 'Chybný kontext nesmí přesměrovat mimo archiv.');
$today = boardPage('document', ['slug' => 'novy-plan'], 'HEAD');
boardCheck(!$views && !str_contains($today->evaluate('string(//body)'), 'Sejmuto')
    && !$today->evaluate('boolean(//span[.="Archivní položka"])')
    && $today->evaluate('string(//a[contains(.,"Zpět")]/@href)') === BOARD_INDEX, 'HEAD nebo poslední den aktuálního výpisu.');

foreach ([['q' => ['a']], ['q' => str_repeat('ž', 201)], ['q' => "\xff"], ['month' => '2024-00'],
    ['month' => '2024-13'], ['month' => ['2024-01']], ['scope' => ['archive']], ['scope' => 'other']] as $invalid) {
    $error = boardPage('index', $invalid + ['kat' => '1', 'q' => 'Plán']);
    $field = array_key_first($invalid);
    boardCheck($error->evaluate('boolean(//*[@role="alert" and @aria-atomic="true"])')
        && ($field === 'scope'
            ? $error->evaluate('boolean(//nav[@aria-describedby="board-error-scope"])')
            : $error->evaluate("boolean(//*[@name='$field' and @aria-invalid='true' and contains(@aria-describedby,'board-error-$field')])"))
        && !$error->evaluate('boolean(//a[@class="link-list__title"] | //p[@class="empty-state"])')
        && $error->evaluate('string(//select[@name="kat"]/option[@selected]/@value)') === '1'
        && ($field === 'q' || $error->evaluate('string(//input[@name="q"]/@value)') === 'Plán'), 'Chybné pole nebo ztráta ostatních voleb: ' . $field);
}
$missing = boardPage('index', ['month' => '2020-02', 'q' => '"><b>text</b>']);
boardCheck($missing->evaluate('string(//select[@name="month"]/option[@selected]/@value)') === '2020-02'
    && str_contains($missing->evaluate('string(//body)'), 'období: únor 2020')
    && $missing->evaluate('boolean(//span[.="0 položek"])') && !$missing->evaluate('boolean(//b)'), 'Neviditelný aktivní měsíc, nesprávný počet nebo vložené HTML.');

foreach (['', ['ukazka'], 'UKAZKA', 'chyba'] as $token) {
    boardExpect('document', ['slug' => 'koncept', 'preview' => $token]);
    boardCheck($protected, 'Chybí ochrana chybného náhledu.');
}
boardExpect('document', ['slug' => 'novy-plan', 'preview' => []]);
boardExpect('document', ['slug' => 'kos', 'preview' => 'ukazka']);
foreach ([['slug' => 'koncept'], ['id' => '11']] as $target) {
    $preview = boardPage('document', $target + ['preview' => 'ukazka', 'kat' => '4']);
    boardCheck($protected && !$views && !$preview->evaluate('boolean(//button | //link[@rel="canonical"] | //meta[@property="og:url"])')
        && str_contains($preview->evaluate('string(//body)'), 'Neveřejný obsah')
        && str_contains($preview->evaluate('string(//body)'), 'Náhled položky')
        && !str_contains($preview->document->saveHTML(), 'ukazka')
        && !isset($pageData['document']['preview_token']), 'Náhled musí fungovat bez veřejných akcí, tokenu v HTML a statistik.');
}

$fixture->createFunction('DATE_FORMAT', static function (): string {
    throw new PDOException('Porucha nabídky měsíců');
}, 2);
$degraded = boardPage('index', $combined);
boardCheck($logs === [['warning', 'board archive months query failed']]
    && $degraded->evaluate('boolean(//select[@aria-describedby="board-month-notice"]/option[@selected and @value="2024-02"])')
    && $degraded->evaluate('count(//a[@class="link-list__title"])') === 2.0, 'Porucha období zrušila filtr nebo výpis.');
echo "Veřejná Vývěska: OK\n";
