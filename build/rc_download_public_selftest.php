<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once __DIR__ . '/test_sqlite.php';
require_once __DIR__ . '/../lib/definitions.php';
require_once __DIR__ . '/../lib/pagination.php';

const BASE_URL = '/kora';
const RC_ROOT = __DIR__ . '/..';

final class DownloadResponseSent extends RuntimeException
{
}

function check(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException($label);
    }
    $GLOBALS['checks']++;
}

function db_connect(): PDO
{
    return $GLOBALS['fixtureDb'];
}

function isModuleEnabled(string $module): bool
{
    return $module === 'downloads' && $GLOBALS['enabled'];
}

function currentUserHasCapability(string $capability): bool
{
    return $capability === $GLOBALS['capability'];
}

function checkMaintenanceMode(): void {}
function sendNoStoreNoIndexHeaders(): void {}
function sendNoSniffHeader(): void {}
function getSetting(string $key, string $fallback): string { return $fallback; }
function siteUrl(string $path): string { return 'https://fixture.invalid' . BASE_URL . $path; }
function renderContent(string $text): string { return h($text); }
function trackPageView(string $type, int $id): void { $GLOBALS['views'][] = [$type, $id]; }
function koraLog(string $level, string $message, array $context): void { $GLOBALS['logs'][] = $message; }

function fixtureHeader(string $value, bool $replace = true, int $status = 0): void
{
    $GLOBALS['headers'][] = $value;
    if (str_starts_with($value, 'Location: ')) {
        http_response_code($status ?: 302);
    }
}

function sendFileDownloadNotFound(string $message, bool $head): void
{
    http_response_code(404);
    if (!$head) {
        echo $message;
    }
    throw new DownloadResponseSent();
}

function sendStoredFileDownload(string $path, string $name): void
{
    check($path === realpath($GLOBALS['fixtureFile']), 'Přenos smí číst jen vlastní soubor testu.');
    if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
        echo file_get_contents($path);
    }
    throw new DownloadResponseSent();
}

function renderPublicNotFoundPage(array $page): void
{
    http_response_code(404);
    throw new DownloadResponseSent();
}

function renderPublicPage(array $page): void
{
    $GLOBALS['pageData'] = $page;
    extract($page['view_data'], EXTR_SKIP);
    require RC_ROOT . '/themes/default/views/' . $page['view'] . '.php';
}

// Z DB a autentizace načteme jen čisté funkce, nikdy bootstrap ani konfiguraci.
function fixtureHelpers(): void
{
    foreach ([
        'db.php' => ['inputInt', 'h'],
        'auth.php' => ['internalRedirectTarget', 'normalizeHttpExternalUrl', 'normalizeHttpMethods', 'requireHttpMethods'],
        'lib/content.php' => ['formatFileSize'],
        'lib/filedownloads.php' => ['moduleFileUrl', 'safeDownloadName', 'requireReadOnlyHttpMethod',
            'downloadUsableFileSize', 'downloadPublicSources', 'hydratePublicDownloadPresentation'],
    ] as $file => $names) {
        $source = (string)file_get_contents(RC_ROOT . '/' . $file);
        foreach ($names as $name) {
            if (!preg_match('/^function ' . $name . '\(.*?^}/ms', $source, $match)) {
                throw new RuntimeException('Chybí funkce ' . $name);
            }
            eval('use function fixtureHeader as header; ' . str_replace('exit;', 'throw new DownloadResponseSent();', $match[0]));
        }
    }
}

/** @return array{status:int,headers:array,html:string,page:array} */
function runRoute(string $route, array $query = [], string $method = 'GET'): array
{
    static $request = 0;
    ++$request;
    $_GET = $query;
    $_SERVER['REQUEST_METHOD'] = $method;
    http_response_code(200);
    $GLOBALS['headers'] = $GLOBALS['pageData'] = [];
    $source = (string)file_get_contents(RC_ROOT . '/downloads/' . $route . '.php');
    $source = preg_replace("~^<\\?php\\s+require_once __DIR__ \\. '/\\.\\./db\\.php';~", '', $source, 1, $removed);
    if ($removed !== 1 || $source === null || preg_match('/\b(?:require|include)(?:_once)?\b/', $source)) {
        throw new RuntimeException('Test nesmí načíst bootstrap: ' . $route);
    }
    // Vlastní jmenný prostor pro každé načtení funkcí katalogu ve stejném procesu.
    ob_start();
    try {
        eval('namespace DownloadRequest' . $request . '; use \PDO; use function \fixtureHeader as header; '
            . str_replace('exit;', 'throw new \DownloadResponseSent();', $source));
    } catch (DownloadResponseSent $sent) {
    } finally {
        $html = (string)ob_get_clean();
    }
    return ['status' => http_response_code(), 'headers' => $GLOBALS['headers'], 'html' => $html, 'page' => $GLOBALS['pageData']];
}

function dom(array $response): DOMXPath
{
    check($response['status'] === 200, 'Očekávána veřejná stránka.');
    $doc = new DOMDocument();
    $doc->loadHTML('<!doctype html><meta charset="utf-8"><body>' . $response['html'] . '</body>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xp = new DOMXPath($doc);
    check($xp->evaluate('count(//h1)') === 1.0, 'Jediný hlavní nadpis.');
    $ids = [];
    foreach ($xp->query('//*[@id]') as $node) {
        $id = $node->getAttribute('id');
        check($id !== '' && !isset($ids[$id]), 'Jedinečné ID: ' . $id);
        $ids[$id] = true;
    }
    foreach ($xp->query('//@aria-labelledby | //@aria-describedby | //label/@for') as $attr) {
        foreach (explode(' ', $attr->value) as $id) {
            check(isset($ids[$id]), 'Chybí cíl vazby: ' . $id);
        }
    }
    return $xp;
}

function seed(PDO $db): void
{
    $db->exec("CREATE TABLE cms_dl_categories (id INTEGER PRIMARY KEY, name TEXT, slug TEXT, description TEXT,
        meta_title TEXT, meta_description TEXT, updated_at TEXT);
    CREATE TABLE cms_download_series (id INTEGER PRIMARY KEY, title TEXT, slug TEXT, description TEXT, is_active INTEGER);
    CREATE TABLE cms_downloads (
        id INTEGER PRIMARY KEY, title TEXT DEFAULT 'Balíček', slug TEXT UNIQUE, download_type TEXT DEFAULT 'software',
        dl_category_id INTEGER, excerpt TEXT DEFAULT '', description TEXT DEFAULT '', image_file TEXT DEFAULT '',
        version_label TEXT DEFAULT '', platform_label TEXT DEFAULT '', license_label TEXT DEFAULT '', project_url TEXT DEFAULT '',
        release_date TEXT, requirements TEXT DEFAULT '', checksum_sha256 TEXT DEFAULT '', series_key TEXT DEFAULT '',
        external_url TEXT DEFAULT '', download_series_id INTEGER, is_current_version INTEGER DEFAULT 0,
        filename TEXT DEFAULT '', original_name TEXT DEFAULT 'Balíček.txt', file_size INTEGER DEFAULT 0, is_featured INTEGER DEFAULT 0,
        is_published INTEGER DEFAULT 1, status TEXT DEFAULT 'published', deleted_at TEXT,
        download_count INTEGER DEFAULT 0, external_click_count INTEGER DEFAULT 0,
        created_at TEXT DEFAULT '2026-09-01 10:00:00', updated_at TEXT DEFAULT '2026-09-01 10:00:00'
    );
    INSERT INTO cms_dl_categories (id, name, slug, description) VALUES
        (1, 'Programy', 'programy', 'Přehled programů'), (2, 'Interní', 'interni', 'Skrytý popis'), (3, 'Archiv', '', '');
    INSERT INTO cms_download_series VALUES
        (1, 'Vydání', 'vydani', 'Historie vydání', 1), (2, 'Neaktivní', 'neaktivni', '', 0), (3, 'Prázdná', 'prazdna', '', 1);
    INSERT INTO cms_downloads (id, slug, dl_category_id, download_series_id, is_current_version, version_label,
        platform_label, filename, file_size, external_url, is_featured, requirements) VALUES
        (1, 'starsi', 1, 1, 0, '1.0', ' Linux ', 'test.txt', 4, 'cdn.example.org/1', 1, '100%_!'),
        (2, 'nova', 1, 1, 1, '2.0', 'Linux', 'test.txt', 9, 'https://cdn.example.org/2', 1, ''),
        (3, 'archiv', 3, 2, 1, '3.0', '', 'test.txt', 0, 'javascript:bad', 0, ''),
        (4, 'bez-zdroje', NULL, NULL, 0, '', '', 'chybi.txt', 0, '', 0, '');
    UPDATE cms_downloads SET series_key = 'archiv' WHERE id IN (3, 4);
    UPDATE cms_downloads SET project_url = 'project.example.org/about', release_date = '2026-10-01' WHERE id = 1;
    UPDATE cms_downloads SET project_url = 'javascript:bad', image_file = 'chybi.png' WHERE id = 2;
    INSERT INTO cms_downloads (id, slug, title, dl_category_id, download_series_id, is_current_version, status, is_published, deleted_at) VALUES
        (5, 'koncept', 'Tajné', 2, 1, 1, 'draft', 1, NULL),
        (6, 'ceka', 'Tajné', 2, 3, 0, 'pending', 1, NULL),
        (7, 'skryta', 'Tajné', 2, 1, 0, 'published', 0, NULL),
        (8, 'kos', 'Tajné', 2, 1, 0, 'published', 1, '2026-09-02'),
        (9, 'bez-stavu', 'Tajné', 2, 1, 0, NULL, 1, NULL),
        (10, 'priznak', 'Tajné', 2, 1, 0, 'published', 2, NULL);
    UPDATE cms_downloads SET filename = 'test.txt', external_url = 'https://cdn.example.org/private', platform_label = 'Tajné' WHERE id >= 5;
    CREATE TABLE timestamps (before_value TEXT, after_value TEXT);
    CREATE TRIGGER explicit_timestamp AFTER UPDATE OF updated_at ON cms_downloads
        BEGIN INSERT INTO timestamps VALUES (OLD.updated_at, NEW.updated_at); END;");
}

function checkCatalog(PDO $db): void
{
    $catalog = runRoute('index');
    $xp = dom($catalog);
    check($xp->evaluate('count(//article)') === 4.0, 'V katalogu pouze veřejné položky včetně nedostupné.');
    check(!preg_match('/Tajné|Interní|Neaktivní|javascript:|\/uploads\//u', $catalog['html']), 'Žádné interní údaje ani vadné cíle.');
    check($xp->evaluate('count(//form/fieldset/legend)') === 1.0, 'Pojmenovaná skupina filtrů.');
    foreach ($xp->query('//form//input | //form//select') as $control) {
        check($xp->evaluate('count(//label[@for="' . $control->getAttribute('id') . '"])') === 1.0, 'Popisek filtru.');
    }
    foreach ([['category_slug' => 'interni'], ['kat' => '2'], ['kat' => '99'], ['kat' => ['1']], ['category_slug' => '---'], ['category_slug' => 'programy!']] as $query) {
        check(runRoute('index', $query)['status'] === 404, 'Neplatná nebo neveřejná kategorie nesmí rozšířit výběr.');
    }
    $legacy = dom(runRoute('index', ['source' => 'local']));
    check($legacy->evaluate('count(//h2/a[@href="/kora/downloads/index.php?kat=3&source=local"])') === 1.0, 'Jediná skupina bez slugu zachová filtr.');
    check(dom(runRoute('index', ['kat' => '3']))->evaluate('string(//h1)') === 'Archiv', 'Kategorie bez slugu je dosažitelná.');
    foreach (['%', '_', '100%_!'] as $literal) {
        $matches = dom(runRoute('index', ['q' => $literal]));
        check($matches->evaluate('count(//article)') === 1.0 && $matches->evaluate('count(//article[@aria-labelledby="download-card-title-1"])') === 1.0,
            'Doslovné hledání v požadavcích: ' . $literal);
    }
    foreach (['local' => 3, 'external' => 2, 'hybrid' => 1] as $kind => $id) {
        $filtered = runRoute('index', ['source' => $kind]);
        $items = $filtered['page']['view_data']['items'];
        check(count($items) === 1 && (int)$items[0]['id'] === $id, 'Skutečné zdroje: ' . $kind);
    }
    $bad = dom(runRoute('index', ['q' => ['x'], 'platform' => 'Neznámá', 'source' => ['local'], 'typ' => 'chyba', 'featured' => 'x']));
    check($bad->evaluate('count(//article)') === 0.0 && $bad->evaluate('count(//*[@role="alert"])') === 1.0, 'Chybné filtry bez zavádějících výsledků.');
    check($bad->evaluate('count(//*[@aria-invalid="true" and @aria-describedby])') === 5.0, 'Všechny chyby spojené s poli.');
    check($bad->evaluate('count(//form//a[.="Zrušit filtr"])') === 1.0, 'Chybný výběr lze zrušit.');
    $empty = dom(runRoute('index', ['q' => '"><b>nic</b>', 'featured' => '1']));
    check($empty->evaluate('count(//b)') === 0.0 && $empty->evaluate('count(//input[@name="featured" and @checked])') === 1.0
        && str_contains($empty->evaluate('string(//p[@class="empty-state"])'), 'Pro zadaný filtr'), 'Bezpečný prázdný výsledek se zachovanou volbou.');

    $insert = $db->prepare("INSERT INTO cms_downloads (slug, dl_category_id, platform_label, is_featured, external_url)
        VALUES (?, 1, 'Linux', 1, 'https://example.org/release')");
    for ($i = 0; $i < 12; ++$i) {
        $insert->execute(['dalsi-' . $i]);
    }
    $filters = ['q' => 'Bal', 'platform' => 'Linux', 'kat' => '1', 'strana' => '2', 'typ' => 'software', 'source' => 'external', 'featured' => '1'];
    $query = http_build_query($filters);
    $back = '/kora/downloads/kategorie/programy?q=Bal&platform=Linux&strana=2&typ=software&source=external&featured=1';
    $page = runRoute('index', ['category_slug' => 'programy'] + $filters);
    $second = dom($page);
    check($page['page']['meta']['url'] === 'https://fixture.invalid' . $back, 'Kanonická adresa kategorie a druhé stránky.');
    check($second->evaluate('count(//article)') === 1.0 && $second->evaluate('count(//a[@href="/kora/downloads/nova?' . $query . '"])') >= 1,
        'Náhrada externím zdrojem před stránkováním.');
    check($second->evaluate('string(//a[@rel="prev"]/@href)') === '/kora/downloads/kategorie/programy?q=Bal&platform=Linux&typ=software&source=external&featured=1&strana=1',
        'Předchozí stránka zachová výběr.');
    $detail = dom(runRoute('item', ['slug' => 'nova', 'return_to' => '//ignored.invalid'] + $filters));
    $series = dom(runRoute('series', ['slug' => 'vydani'] + $filters));
    foreach ([$detail, $series] as $xp) {
        check($xp->evaluate('count(//a[@href="' . $back . '"])') === 1.0, 'Návrat se všemi filtry a stránkou.');
    }
    check($detail->evaluate('count(//a[@href="/kora/downloads/serie/vydani?' . $query . '"])') >= 1
        && $series->evaluate('count(//a[@href="/kora/downloads/starsi?' . $query . '"])') >= 1, 'Výběr se neztratí při změně verze.');
    $redirect = runRoute('item', ['id' => '1', 'return_to' => '//ignored.invalid'] + $filters);
    check($redirect['headers'] === ['Location: /kora/downloads/starsi?' . $query], 'Staré ID vede jen na interní detail s povolenými filtry.');
    $platform = dom(runRoute('index', ['platform' => 'Linux', 'source' => 'hybrid']));
    check($platform->evaluate('count(//article)') === 1.0 && $platform->evaluate('count(//option[@value="Linux" and @selected])') === 1.0,
        'Nabídka a filtr platformy shodně oříznou mezery.');
}

function checkVersions(PDO $db): void
{
    foreach (['neaktivni', 'prazdna', 'nezname', '---', 'vydani/', ['vydani']] as $slug) {
        check(runRoute('series', ['slug' => $slug])['status'] === 404, 'Neveřejná či neplatná série.');
    }
    foreach (['item' => 'nova', 'series' => 'vydani'] as $route => $slug) {
        $stale = runRoute($route, ['slug' => $slug, 'kat' => '2', 'strana' => '2', 'q' => 'Bal']);
        check(!str_contains($stale['html'], 'interni') && !str_contains($stale['html'], 'kat=2')
            && str_contains($stale['html'], 'href="/kora/downloads/index.php?q=Bal"'), 'Návrat neodhalí prázdnou kategorii.');
        $cross = runRoute($route, ['slug' => $slug, 'kat' => '3', 'strana' => '2']);
        check(str_contains($cross['html'], 'href="/kora/downloads/index.php?kat=3&amp;strana=2"'), 'Návrat do jiné veřejné kategorie.');
    }
    $series = runRoute('series', ['slug' => 'vydani']);
    $xp = dom($series);
    check($xp->evaluate('count(//article)') === 2.0 && $xp->evaluate('string(//article[1]/@aria-labelledby)') === 'download-series-card-title-2',
        'Aktuální veřejná verze je první, skryté chybějí.');
    check($xp->evaluate('count(//a[@download])') === 1.0 && $xp->evaluate('count(//a[@href="/kora/downloads/file.php?id=1"])') === 1.0,
        'Série nabízí jen čitelný soubor se správnou velikostí.');
    $detail = runRoute('item', ['slug' => 'nova']);
    check(!preg_match('/javascript:|\/uploads\/|<dt>Velikost|Tajné/', $detail['html']), 'Detail nevystavuje chybný projekt, náhled ani velikost.');
    foreach ([$xp, dom($detail), dom(runRoute('index', ['source' => 'external']))] as $view) {
        $link = $view->query('//a[@href="/kora/downloads/external.php?id=2"]')->item(0);
        check($link instanceof DOMElement && $link->getAttribute('rel') === 'nofollow noopener noreferrer'
            && $link->getAttribute('target') === '_blank' && str_contains($link->textContent, 'cdn.example.org')
            && str_contains($link->textContent, 'Balíček, verze 2.0') && str_contains($link->textContent, 'novém okně'),
            'Přístupný měřený externí odkaz na všech třech stránkách.');
        check($view->evaluate('count(//a[@href="https://cdn.example.org/2"])') === 0.0, 'Bez přímého obcházení endpointu.');
    }
    $old = dom(runRoute('item', ['slug' => 'starsi']));
    check($old->evaluate('count(//*[@aria-labelledby="download-info-title"])') === 1.0, 'Praktické informace mají jednu pojmenovanou oblast.');
    $project = $old->query('//a[@href="https://project.example.org/about"]')->item(0);
    check($project instanceof DOMElement && $project->getAttribute('target') === '_blank'
        && $project->getAttribute('rel') === 'noopener noreferrer' && str_contains($project->textContent, 'novém okně'),
        'Odkaz projektu je samostatný cíl s upozorněním na nové okno.');
    check(str_contains($old->evaluate('string(//*[@role="status"])'), 'Místní soubor není dostupný.')
        && str_contains($old->evaluate('string(//li[a[@href="/kora/downloads/nova"]])'), 'Místní soubor není dostupný.'),
        'Upozornění i seznam verzí ověřují místní soubor.');
    check(str_contains($old->evaluate('string(//a[@download])'), 'Balíček, verze 1.0'), 'Název stažení obsahuje verzi.');
    $archive = runRoute('item', ['slug' => 'archiv']);
    check(!preg_match('/Neaktivní|Aktuální verze|bez-zdroje/', $archive['html']) && str_contains($archive['html'], '/downloads/index.php?kat=3'),
        'Skrytá série se neprozradí ani přes starý klíč, kategorie funguje bez slugu.');
    $db->exec("UPDATE cms_downloads SET download_series_id = NULL, is_current_version = 0 WHERE id = 3");
    $legacy = dom(runRoute('item', ['slug' => 'archiv']));
    check(str_contains($legacy->evaluate('string(//li[a[@href="/kora/downloads/bez-zdroje"]])'), 'Soubor teď není dostupný'),
        'Původní textová skupina používá stejnou kontrolu dostupnosti.');
}

function checkSources(PDO $db): void
{
    $views = $GLOBALS['views'];
    foreach (['index', 'item', 'series'] as $entry) {
        check(runRoute($entry, ['slug' => 'nova'], 'POST')['status'] === 405, 'Veřejný katalog pouze ke čtení: ' . $entry);
    }
    foreach ([['slug' => '---'], ['slug' => 'nova!', 'id' => '1'], ['slug' => ['nova'], 'id' => '1'], ['id' => '0']] as $invalid) {
        check(runRoute('item', $invalid)['status'] === 404, 'Neplatný detail nesmí přesměrovat na jinou položku.');
    }
    foreach ($db->query('SELECT id, slug FROM cms_downloads WHERE id BETWEEN 5 AND 10') as $row) {
        $id = (string)$row['id'];
        check(runRoute('item', ['slug' => $row['slug']])['status'] === 404 && runRoute('item', ['id' => $id])['status'] === 404,
            'Skrytá položka bez detailu: ' . $id);
        foreach (['file', 'external'] as $route) {
            $get = runRoute($route, ['id' => $id]);
            $head = runRoute($route, ['id' => $id], 'HEAD');
            check($get['status'] === 404 && $get['headers'] === [] && $head['status'] === 404 && $head['html'] === '',
                'Přímý zdroj používá stejná pravidla jako katalog: ' . $route . ' ' . $id);
        }
    }
    check($GLOBALS['views'] === $views, 'Chybějící detail se nepočítá.');
    check(runRoute('file', ['id' => '2'])['status'] === 404 && runRoute('external', ['id' => '3'])['status'] === 404,
        'Neshoda velikosti ani nepovolený externí cíl neprojdou.');
    $query = ['id' => '1', 'url' => 'https://ignored.invalid'];
    $GLOBALS['enabled'] = false;
    foreach (['index', 'series', 'item'] as $page) {
        check(runRoute($page, $query)['headers'] === ['Location: /kora/index.php'], 'Vypnutý modul: ' . $page);
    }
    foreach (['file', 'external'] as $route) {
        check(runRoute($route, $query)['status'] === 404, 'Vypnutý modul blokuje zdroj.');
    }
    $GLOBALS['enabled'] = true;
    foreach (['content_manage_shared', 'content_approve_shared'] as $capability) {
        $GLOBALS['capability'] = $capability;
        check(runRoute('file', ['id' => '5'])['html'] === 'test' && runRoute('external', ['id' => '5'])['status'] === 302,
            'Oprávněný náhled konceptu: ' . $capability);
    }
    $GLOBALS['capability'] = '';
    foreach (['file', 'external'] as $route) {
        check(runRoute($route, $query, 'POST')['status'] === 405, 'Zápisová metoda odmítnuta.');
        $head = runRoute($route, $query, 'HEAD');
        check($head['status'] === ($route === 'file' ? 200 : 302) && $head['html'] === '', 'HEAD bez těla.');
    }
    check((int)$db->query('SELECT SUM(download_count + external_click_count) FROM cms_downloads')->fetchColumn() === 0,
        'Bez počítání náhledů, HEAD a chyb.');
    check(runRoute('file', $query)['html'] === 'test', 'Vlastní soubor.');
    check(runRoute('external', $query)['headers'] === ['Location: https://cdn.example.org/1'], 'Cíl jen z uložené adresy.');
    check((int)$db->query('SELECT COUNT(*) FROM cms_downloads WHERE id = 1 AND download_count = 1 AND external_click_count = 1')->fetchColumn() === 1,
        'Samostatná počítadla.');
    // SQLite sleduje explicitní SET updated_at, který v MySQL brání automatické změně času.
    check((int)$db->query('SELECT COUNT(*) FROM timestamps WHERE before_value = after_value')->fetchColumn() === 2,
        'Kliknutí zachová datum redakční úpravy.');
    $db->exec("CREATE TRIGGER broken_counter BEFORE UPDATE ON cms_downloads BEGIN SELECT RAISE(FAIL, 'fixture'); END;");
    check(runRoute('file', $query)['html'] === 'test' && runRoute('external', $query)['status'] === 302 && count($GLOBALS['logs']) === 2,
        'Porucha počítadla se zaznamená, ale nezablokuje zdroj.');
}

$checks = 0;
$views = $logs = $_SESSION = [];
$enabled = true;
$capability = '';
$stringify = getenv('KORA_RC_STRINGIFY_FETCHES') === '1';
$fixtureDb = new KoraTestSqlite('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_STRINGIFY_FETCHES => $stringify,
]);
$root = sys_get_temp_dir() . '/kora_public_download_' . bin2hex(random_bytes(12));
$fixtureFile = $root . '/uploads/downloads/test.txt';
if (!mkdir($root, 0700)) {
    throw new RuntimeException('Nepodařilo se vytvořit vlastní adresář testu.');
}
try {
    // Relativní kořen produkčních helperů tím míří pouze do dočasného úložiště.
    mkdir($root . '/lib', 0700);
    mkdir(dirname($fixtureFile), 0700, true);
    file_put_contents($fixtureFile, 'test');
    copy(RC_ROOT . '/lib/presentation.php', $root . '/lib/presentation.php');
    require $root . '/lib/presentation.php';
    fixtureHelpers();
    seed($fixtureDb);
    checkVersions($fixtureDb);
    checkCatalog($fixtureDb);
    checkSources($fixtureDb);
    echo 'OK: veřejné Ke stažení, kontrol: ' . $checks . ', PDO řetězce: ' . (int)$stringify . PHP_EOL;
} finally {
    foreach ([$fixtureFile, $root . '/lib/presentation.php'] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    foreach ([dirname($fixtureFile), $root . '/uploads', $root . '/lib', $root] as $directory) {
        if (is_dir($directory)) {
            rmdir($directory);
        }
    }
}
