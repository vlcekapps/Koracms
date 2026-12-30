<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/test_sqlite.php';
require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/pagination.php';
require_once dirname(__DIR__) . '/lib/mail.php';
require_once dirname(__DIR__) . '/lib/content.php';
require_once dirname(__DIR__) . '/lib/filedownloads.php';

const BASE_URL = '/demo';
const PODCAST_ROOT = BASE_URL . '/podcast/';

set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $level)) {
        return false;
    }
    throw new ErrorException($message, 0, $level, $file, $line);
});

function checkPodcast(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

// Pouze čisté funkce, nikdy bootstrap s konfigurací, relací a databází CMS.
foreach (['db.php' => ['h', 'inputInt'], 'auth.php' => ['normalizeHttpExternalUrl', 'internalRedirectTarget']] as $file => $names) {
    $source = (string)file_get_contents(dirname(__DIR__) . '/' . $file);
    foreach ($names as $name) {
        checkPodcast(preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $match) === 1, 'Chybí funkce ' . $name);
        eval($match[0]);
    }
}

function db_connect(): PDO
{
    checkPodcast($GLOBALS['enabled'], 'Vypnuté podcasty nesmí načítat obsah.');
    return $GLOBALS['fixture'];
}

function getSetting(string $key, string $default = ''): string { return $key === 'site_url' ? 'https://example.test' : $default; }
function isModuleEnabled(string $module): bool { return $module === 'podcast' && $GLOBALS['enabled']; }
function checkMaintenanceMode(): void {}
function trackPageView(string $type, int $id): void { $GLOBALS['views'][] = [$type, $id]; }

final class PodcastResponse extends RuntimeException {}

function requireHttpMethods(array $methods): string
{
    if (!in_array($_SERVER['REQUEST_METHOD'], $methods, true)) {
        throw new PodcastResponse('Metoda', 405);
    }
    return $_SERVER['REQUEST_METHOD'];
}

function podcastRedirect(string $header, bool $replace = true, int $status = 302): void
{
    throw new PodcastResponse($header, $status);
}

function renderPublicNotFoundPage(array $data): void
{
    throw new PodcastResponse($data['title'], 404);
}

function renderPublicPage(array $data): void
{
    checkPodcast(in_array($data['view'], ['modules/podcast-index', 'modules/podcast-show', 'modules/podcast-episode'], true),
        'Nepovolená šablona.');
    echo '<!doctype html><html lang="cs"><head><meta charset="utf-8"><title>', h($data['title']), '</title>';
    echo '<link rel="canonical" href="', h($data['meta']['url']), '"><meta name="description" content="',
        h($data['meta']['description'] ?? ''), '">', $data['extra_head_html'] ?? '', '</head><body>';
    extract($data['view_data'], EXTR_SKIP);
    require dirname(__DIR__) . '/themes/default/views/' . $data['view'] . '.php';
    echo '</body></html>';
}

function podcastPage(string $entry, array $params = [], string $path = '', string $method = 'GET'): DOMXPath
{
    $_GET = $params;
    $_SERVER['REQUEST_URI'] = PODCAST_ROOT . ($path !== '' ? $path : $entry . '.php');
    $_SERVER['REQUEST_METHOD'] = $method;
    $GLOBALS['views'] = [];
    checkPodcast(in_array($entry, ['index', 'show', 'episode'], true), 'Neznámá stránka.');
    $source = (string)file_get_contents(dirname(__DIR__) . '/podcast/' . $entry . '.php');
    $code = str_replace("require_once __DIR__ . '/../db.php';", '', $source, $count);
    checkPodcast($count === 1 && !preg_match('/\b(require|include)(_once)?\b|db\.php|config\.php/', $code),
        'Nelze izolovat vstup ' . $entry);
    $code = str_replace(["header('Location:", 'exit;'], ["podcastRedirect('Location:", 'throw new LogicException("Nečekaný konec");'], $code);
    ob_start();
    try {
        eval('?>' . $code);
        $html = (string)ob_get_contents();
    } finally {
        ob_end_clean();
    }

    $document = new DOMDocument();
    $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $dom = new DOMXPath($document);
    checkPodcast($dom->evaluate('count(//h1[normalize-space()])') === 1.0, 'Chybí jednoznačný hlavní nadpis.');
    foreach ($dom->query('//@aria-labelledby | //@aria-describedby | //label/@for') as $attribute) {
        foreach (explode(' ', $attribute->nodeValue) as $ref) {
            checkPodcast($ref !== '' && $dom->evaluate("count(//*[@id='$ref'])") === 1.0, 'Neplatná vazba: ' . $ref);
        }
    }
    checkPodcast(!$dom->evaluate('boolean(//a[not(@href) or @href="" or not(normalize-space() or img[normalize-space(@alt)])])'),
        'Odkaz nemá cíl nebo název.');
    checkPodcast(!str_contains($html, 'discard-me') && !str_contains($html, 'javascript:')
        && !str_contains($html, 'stale.mp3') && !str_contains($html, 'SKRYTO'),
        'Na stránce zůstal nepovolený parametr, odkaz nebo neveřejný obsah: ' . $entry);
    foreach ($dom->query('//a[@target="_blank"]') as $link) {
        checkPodcast(str_contains($link->textContent, 'otevře se v novém okně')
            && str_contains($link->getAttribute('rel'), 'noopener'), 'Chybí informace o novém okně.');
    }
    return $dom;
}

function expectPodcastResponse(string $entry, array $params, int $status, string $message, string $method = 'GET'): void
{
    try {
        podcastPage($entry, $params, '', $method);
    } catch (PodcastResponse $response) {
        checkPodcast($response->getCode() === $status && $response->getMessage() === $message && !$GLOBALS['views'],
            'Neočekávaná odpověď: ' . $response->getMessage());
        return;
    }
    throw new RuntimeException('Chybí odpověď ' . $status . ': ' . json_encode($params));
}

$enabled = true;
$_SESSION = [];
$stringify = getenv('KORA_RC_STRINGIFY_FETCHES') === '1';
$fixture = new KoraTestSqlite('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_STRINGIFY_FETCHES => $stringify,
]);
$fixture->createFunction('NOW', static fn (): string => '2026-03-01 10:00:00', 0);
$fixture->createFunction('REGEXP', static fn (string $pattern, ?string $value): int => (int)preg_match('~' . $pattern . '~', $value ?? ''), 2);
$fixture->exec(<<<'SQL'
    CREATE TABLE cms_podcast_shows (id INTEGER PRIMARY KEY, title TEXT, slug TEXT COLLATE NOCASE, description TEXT, author TEXT,
        cover_image TEXT, website_url TEXT, subtitle TEXT, language TEXT, category TEXT, owner_name TEXT, owner_email TEXT,
        explicit_mode TEXT, show_type TEXT, feed_complete INTEGER, feed_episode_limit INTEGER, status TEXT DEFAULT 'published',
        is_published INTEGER DEFAULT 1, deleted_at TEXT);
    CREATE TABLE cms_podcasts (id INTEGER PRIMARY KEY, show_id INTEGER, title TEXT, slug TEXT COLLATE NOCASE, description TEXT,
        transcript TEXT, audio_file TEXT, audio_url TEXT, image_file TEXT, duration TEXT, season_num INTEGER, episode_num INTEGER,
        status TEXT DEFAULT 'published', deleted_at TEXT, publish_at TEXT, created_at TEXT DEFAULT '2026-01-01 10:00:00',
        block_from_feed INTEGER DEFAULT 0);
    CREATE TABLE cms_podcast_people (id INTEGER PRIMARY KEY, show_id INTEGER, episode_id INTEGER, sort_order INTEGER, name TEXT,
        role_key TEXT, profile_url TEXT, image_url TEXT);
    CREATE TABLE cms_podcast_platform_links (id INTEGER PRIMARY KEY, show_id INTEGER, sort_order INTEGER, platform_key TEXT, label TEXT, url TEXT);
    CREATE TABLE cms_podcast_chapters (id INTEGER PRIMARY KEY, episode_id INTEGER, start_time_seconds REAL, title TEXT, url TEXT);
    INSERT INTO cms_podcast_shows (id,title,slug,category,description,website_url) VALUES
        (1,'Pořad & hosté','porad','Věda','<p>Pokus 100%_!</p>','porad.example.test'),
        (2,'Bez dílů','0','0','Pokus 100XY!',NULL),
        (3,'Archiv','archiv','Dvě  slova','0',NULL),
        (7,'SKRYTO','vadny--slug','SKRYTO',NULL,NULL);
    INSERT INTO cms_podcast_shows (id,title,slug,category,is_published,status,deleted_at) VALUES
        (4,'SKRYTO','neverejny','SKRYTO',0,'published',NULL),
        (5,'SKRYTO','koncept','SKRYTO',1,'draft',NULL),
        (6,'SKRYTO','kos','SKRYTO',1,'published',NOW());
    INSERT INTO cms_podcasts (id,show_id,title,slug,season_num,episode_num,transcript,audio_file,audio_url) VALUES
        (11,1,'První díl','prvni-dil',1,1,'**Veřejný přepis**','chybi-rc-podcast-test.mp3','https://example.test/stale.mp3'),
        (12,1,'Druhý díl','druhy-dil',1,2,'<p>&nbsp;<br></p>',NULL,'https://example.test/audio.mp3'),
        (13,1,'Bez zvuku','0',2,1,NULL,NULL,NULL);
    UPDATE cms_podcasts SET block_from_feed = 1, publish_at = NOW() WHERE id = 12;
    INSERT INTO cms_podcasts (id,show_id,title,slug,season_num,status,deleted_at,publish_at) VALUES
        (14,1,'SKRYTO','koncept',8,'draft',NULL,NULL),
        (15,1,'SKRYTO','kos',8,'published',NOW(),NULL),
        (16,1,'SKRYTO','budouci',8,'published',NULL,'2099-01-01 12:00:00'),
        (17,4,'SKRYTO','dil',1,'published',NULL,NULL),
        (18,5,'SKRYTO','dil',1,'published',NULL,NULL),
        (19,6,'SKRYTO','dil',1,'published',NULL,NULL),
        (20,7,'SKRYTO','dil',1,'published',NULL,NULL);
    INSERT INTO cms_podcast_people VALUES
        (1,1,NULL,0,'Eva','host','eva.example.test','javascript:alert(1)'),
        (2,1,11,0,'Jan','guest','javascript:alert(1)','jan.example.test/portret.jpg'),
        (3,4,11,0,'SKRYTO','host',NULL,NULL);
    INSERT INTO cms_podcast_platform_links VALUES
        (1,1,0,'other','Poslech','poslech.example.test'), (2,1,1,'other','SKRYTO','javascript:alert(1)');
    INSERT INTO cms_podcast_chapters VALUES
        (1,11,63.5,'Rozhovor','kapitola.example.test'), (2,11,0,'Úvod','javascript:alert(1)'), (3,15,0,'SKRYTO',NULL);
    SQL);

$showParams = ['slug' => 'PORAD'];
$episodeParams = ['show' => 'PORAD', 'slug' => 'PRVNI-DIL'];
$enabled = false;
foreach (['index', 'show', 'episode'] as $entry) {
    expectPodcastResponse($entry, $episodeParams, 302, 'Location: ' . BASE_URL . '/index.php');
}
$enabled = true;
foreach (['index', 'show', 'episode'] as $entry) {
    expectPodcastResponse($entry, $episodeParams, 405, 'Metoda', 'POST');
}
foreach (['', [], ' porad', 'pořad', "porad\n", 'po--rad', 'po/rad', str_repeat('a', 256), 'neverejny', 'koncept', 'kos'] as $invalid) {
    expectPodcastResponse('show', ['slug' => $invalid], 404, 'Podcast nenalezen');
    expectPodcastResponse('episode', ['id' => 11, 'show' => $invalid, 'slug' => 'prvni-dil'], 404, 'Epizoda nenalezena');
}
foreach ([[], ['show' => 'porad'], ['slug' => 'prvni-dil'], ['show' => [], 'slug' => 'prvni-dil']] as $partial) {
    expectPodcastResponse('episode', $partial, 404, 'Epizoda nenalezena');
    if ($partial !== []) {
        expectPodcastResponse('episode', ['id' => 11] + $partial, 404, 'Epizoda nenalezena');
    }
}
foreach (['', [], 'prvni dil', 'prvni--dil', 'prvni-dil ', 'první-díl', 'koncept', 'kos', 'budouci'] as $invalid) {
    expectPodcastResponse('episode', ['id' => 11, 'show' => 'porad', 'slug' => $invalid], 404, 'Epizoda nenalezena');
}
foreach ([0, 14, 15, 16, 17, 18, 19, 20, 999] as $id) {
    expectPodcastResponse('episode', ['id' => (string)$id], 404, 'Epizoda nenalezena');
}

$catalog = podcastPage('index');
checkPodcast($catalog->evaluate('count(//article)') === 3.0
    && $catalog->evaluate('boolean(//article[1]//span[.="Počet epizod: 3"])')
    && $catalog->evaluate('boolean(//article[1]//time[@datetime="2026-03-01T10:00:00"])')
    && $catalog->evaluate('boolean(//form[@role="search"]//fieldset[legend]//input[@type="search"][@name="q"])')
    && $catalog->evaluate('boolean(//label[@for="podcast-query"] and //label[@for="podcast-category"])'),
    'Viditelnost, počty nebo přístupnost vyhledávání v katalogu.');
foreach ([['q', '100%_!', 'porad'], ['kategorie', '0', '0'], ['kategorie', 'Dvě slova', 'archiv']] as [$field, $value, $expected]) {
    $filtered = podcastPage('index', [$field => $value]);
    checkPodcast($filtered->evaluate('count(//article)') === 1.0
        && $filtered->evaluate('string(//article//h2/a/@href)') === PODCAST_ROOT . $expected . '?' . http_build_query([$field => $value])
        && $filtered->evaluate('boolean(//a[.="Zrušit filtr"])')
        && ($field !== 'kategorie' || $filtered->evaluate('string(//option[@selected]/@value)') === $value),
        'Nefunkční filtr: ' . $value);
}
checkPodcast(podcastPage('index', ['kategorie' => 'cizí'])->evaluate('boolean(//p[contains(., "kategorie není dostupná")])'),
    'Chybí vysvětlení náhradního výpisu kategorií.');
checkPodcast(podcastPage('index', ['q' => 'Nenalezeno'])->evaluate('boolean(//p[contains(., "Zadanému filtru")])'),
    'Nulový výsledek hledání.');
checkPodcast(podcastPage('show', ['slug' => '0'], '0')->evaluate('boolean(//p[contains(., "žádné zveřejněné epizody")])'),
    'Pořad bez epizod musí zůstat dostupný.');

$showDom = podcastPage('show', $showParams, 'porad');
checkPodcast($showDom->evaluate('string(//link[@rel="canonical"]/@href)') === siteUrl('/podcast/porad')
    && $showDom->evaluate('string(//meta[@name="description"]/@content)') === 'Pokus 100%_!'
    && $showDom->evaluate('boolean(//a[@href="https://porad.example.test"])'), 'Chybí metadata nebo web pořadu.');
checkPodcast($views === [['podcast_show', 1]] && $showDom->evaluate('count(//article)') === 3.0
    && $showDom->evaluate('count(//article//p[contains(., "Nahrávka teď není dostupná.")])') === 2.0
    && $showDom->evaluate('boolean(//a[@href="https://eva.example.test"][contains(., "Eva")])')
    && $showDom->evaluate('boolean(//nav//a[@href="https://poslech.example.test"])')
    && !$showDom->evaluate('boolean(//a[contains(., "Sezóna 8")])'), 'Obsah pořadu a dostupnost zvuku.');
checkPodcast(podcastPage('show', $showParams + ['sezona' => '8'], 'porad')->evaluate('boolean(//p[contains(., "sezóna není dostupná")])'),
    'Neplatná sezóna musí být vysvětlena.');
podcastPage('show', $showParams, 'porad', 'HEAD');
checkPodcast(!$views, 'HEAD není návštěva pořadu.');

$context = ['q' => 'Pořad &', 'kategorie' => 'Věda', 'prehled' => '3', 'sezona' => '1', 'strana' => '2', 'token' => 'discard-me'];
$catalogUrl = PODCAST_ROOT . 'index.php?q=Po%C5%99ad+%26&kategorie=V%C4%9Bda&strana=3';
$query = '?q=Po%C5%99ad+%26&kategorie=V%C4%9Bda&prehled=3&sezona=1';
$showPath = PODCAST_ROOT . 'porad';
expectPodcastResponse('show', $showParams + $context, 302, 'Location: ' . $showPath . $query);
foreach ([['id' => '11'], $episodeParams] as $legacy) {
    expectPodcastResponse('episode', $legacy + $context, 302, 'Location: ' . $showPath . '/prvni-dil' . $query . '&strana=2');
}
$seasonDom = podcastPage('show', $showParams + $context, 'porad');
checkPodcast($seasonDom->evaluate('count(//article)') === 2.0
    && $seasonDom->evaluate('boolean(//a[@aria-current="page"][.="Sezóna 1"])')
    && $seasonDom->evaluate('boolean(//span[.="Počet epizod: 3"] and //p[contains(., "Počet epizod v sezóně: 2")])')
    && $seasonDom->evaluate('string(//a[contains(., "Zpět na přehled")]/@href)') === $catalogUrl
    && $seasonDom->evaluate('string(//article//a[contains(., "Přepis")]/@href)') === $showPath . '/prvni-dil' . $query . '#podcast-episode-transcript',
    'Nesouhlasí počty, sezóna, přímý přepis nebo návrat do katalogu.');
$first = podcastPage('episode', $episodeParams + $context, 'porad/prvni-dil');
checkPodcast($views === [['podcast_episode', 11]]
    && $first->evaluate('string(//a[contains(., "Zpět na pořad")]/@href)') === $showPath . $query . '&strana=2'
    && $first->evaluate('string(//a[.="Podcasty"]/@href)') === $catalogUrl
    && $first->evaluate('string(//a[contains(., "Další:")]/@href)') === $showPath . '/druhy-dil' . $query . '&strana=2'
    && !$first->evaluate('boolean(//audio | //source | //a[contains(@href, "audio.php")])')
    && $first->evaluate('boolean(//p[contains(., "Nahrávka teď není dostupná.")])')
    && $first->evaluate('boolean(//a[@href="#podcast-episode-transcript"] and //h2[@id="podcast-episode-transcript"][@tabindex="-1"])')
    && $first->evaluate('boolean(//strong[.="Veřejný přepis"])')
    && $first->evaluate('boolean(//a[@href="https://kapitola.example.test"][contains(., "Rozhovor")])')
    && $first->evaluate('boolean(//img[@src="https://jan.example.test/portret.jpg"][@alt=""])'),
    'Nedostupný soubor nesmí skrýt přepis, kapitoly, osoby a navigaci.');

$secondParams = ['show' => 'porad', 'slug' => 'druhy-dil'];
$second = podcastPage('episode', $secondParams + $context, 'porad/druhy-dil');
checkPodcast($second->evaluate('boolean(//audio[@controls][@aria-labelledby="podcast-episode-player-label"]/source[@src="https://example.test/audio.mp3"])')
    && $second->evaluate('boolean(//*[@id="podcast-episode-player-label"][contains(., "Druhý díl")])')
    && $second->evaluate('boolean(//a[@href="https://example.test/audio.mp3"][contains(., "Druhý díl")])')
    && !$second->evaluate('boolean(//a[@href="#podcast-episode-transcript"] | //*[@id="podcast-episode-transcript"] | //a[contains(., "Bez zvuku")])')
    && $second->evaluate('boolean(//p[contains(., "Přepis této epizody není k dispozici.")])'),
    'Ovládání zvuku bez přepisu, omezení sousedů na sezónu nebo díl skrytý jen v RSS.');
$silent = podcastPage('episode', ['show' => 'porad', 'slug' => '0', 'sezona' => '1', 'strana' => '2'], 'porad/0', 'HEAD');
checkPodcast(!$views && $silent->evaluate('string(//a[contains(., "Zpět na pořad")]/@href)') === $showPath
    && !$silent->evaluate('boolean(//audio)') && $silent->evaluate('boolean(//p[contains(., "Nahrávka teď není dostupná.")])'),
    'Chybná sezóna, HEAD nebo díl bez zvuku i přepisu.');

// Stejná čísla dílů: o pořadí v seznamu i mezi sousedy rozhoduje datum vydání.
$fixture->exec(<<<'SQL'
    INSERT INTO cms_podcasts (id,show_id,title,slug,created_at,publish_at) VALUES
        (21,3,'Nejnovější','novy','2026-02-20 12:00:00','2026-01-10 12:00:00'),
        (22,3,'Plánovaný','plan','2026-01-05 12:00:00','2026-02-10 12:00:00'),
        (23,3,'Prostřední','stred','2026-02-15 12:00:00',NULL);
    SQL);
foreach (['před cronem', 'po cronu'] as $phase) {
    if ($phase === 'po cronu') {
        $fixture->exec('UPDATE cms_podcasts SET created_at = ' . contentPublicationDateSql() . ',
            publish_at = NULL WHERE publish_at <= NOW() AND show_id = 3');
    }
    $archive = podcastPage('index', ['q' => 'Archiv']);
    $series = podcastPage('show', ['slug' => 'archiv'], 'archiv');
    $middle = podcastPage('episode', ['show' => 'archiv', 'slug' => 'stred'], 'archiv/stred');
    checkPodcast($archive->evaluate('string(//article//time/@datetime)') === '2026-02-20T12:00:00'
        && $series->evaluate('string(//article[1]//h3/a)') === 'Nejnovější'
        && $series->evaluate('string(//article[1]//time/@datetime)') === '2026-02-20T12:00:00'
        && $series->evaluate('string(//article[3]//time/@datetime)') === '2026-02-10T12:00:00'
        && $middle->evaluate('string(//a[contains(., "Předchozí:")]/@href)') === PODCAST_ROOT . 'archiv/plan'
        && $middle->evaluate('string(//a[contains(., "Další:")]/@href)') === PODCAST_ROOT . 'archiv/novy',
        'Nesouhlasí datum nebo pořadí epizod ' . $phase);
    foreach (['novy' => '2026-02-20', 'plan' => '2026-02-10'] as $slug => $day) {
        $detail = podcastPage('episode', ['show' => 'archiv', 'slug' => $slug], 'archiv/' . $slug);
        $data = json_decode($detail->evaluate('string(//script[@type="application/ld+json"])'), true, 512, JSON_THROW_ON_ERROR);
        checkPodcast($detail->evaluate('string(//time/@datetime)') === $day . 'T12:00:00'
            && str_starts_with($data['datePublished'], $day . 'T12:00:00') && !isset($data['associatedMedia']),
            'Rozpor mezi HTML a JSON-LD ' . $phase);
    }
}

// Neplatný uložený slug nesmí vést na stejně pojmenovaný jiný díl ani do smyčky.
$fixture->exec("INSERT INTO cms_podcasts (id,show_id,title,slug,transcript) VALUES (24,3,'Starý díl','novy!','0')");
$legacyShow = podcastPage('show', ['slug' => 'archiv'], 'archiv');
$legacyEpisode = podcastPage('episode', ['id' => '24']);
checkPodcast($legacyShow->evaluate('string(//a[.="Starý díl"]/@href)') === PODCAST_ROOT . 'episode.php?id=24'
    && $legacyEpisode->evaluate('string(//h1)') === 'Starý díl'
    && $legacyEpisode->evaluate('boolean(//a[@href="#podcast-episode-transcript"])'), 'Náhradní adresa podle ID nebo přepis 0.');

// Skutečný přechod mezi druhými stránkami dvou nezávislých výpisů.
$addShow = $fixture->prepare("INSERT INTO cms_podcast_shows (id,title,slug,category) VALUES (?,?,?,'Věda')");
$addEpisode = $fixture->prepare("INSERT INTO cms_podcasts (id,show_id,title,slug,season_num,episode_num,created_at)
    VALUES (?,?,?,?,1,?,?)");
for ($n = 1; $n <= 13; $n++) {
    $addShow->execute([100 + $n, 'Cyklus ' . $n, 'cyklus-' . $n]);
    $addEpisode->execute([100 + $n, 100 + $n, 'Díl 1', 'dil-1', 1, $n < 13 ? '2026-02-01 10:00:00' : '2026-01-01 10:00:00']);
}
for ($n = 2; $n <= 11; $n++) {
    $addEpisode->execute([200 + $n, 113, 'Díl ' . $n, 'dil-' . $n, $n, '2026-01-01 10:00:00']);
}
$pageQuery = ['q' => 'Cyklus', 'kategorie' => 'Věda'];
$catalogOne = podcastPage('index', $pageQuery + ['token' => 'discard-me']);
$catalogNext = $catalogOne->evaluate('string(//a[@rel="next"]/@href)');
checkPodcast($catalogNext === '?q=Cyklus&kategorie=V%C4%9Bda&strana=2', 'Stránkování ztratilo hledání nebo kategorii.');
parse_str(substr($catalogNext, 1), $params);
$catalogTwo = podcastPage('index', $params);
$seriesUrl = $catalogTwo->evaluate('string(//article//h2/a/@href)');
checkPodcast($seriesUrl === PODCAST_ROOT . 'cyklus-13?q=Cyklus&kategorie=V%C4%9Bda&prehled=2', 'Chybí stránka katalogu.');
parse_str(parse_url($seriesUrl, PHP_URL_QUERY), $params);
$seriesOne = podcastPage('show', ['slug' => 'cyklus-13', 'sezona' => '1'] + $params, 'cyklus-13');
$seriesNext = $seriesOne->evaluate('string(//a[@rel="next"]/@href)');
checkPodcast($seriesNext === '?q=Cyklus&kategorie=V%C4%9Bda&prehled=2&sezona=1&strana=2', 'Stránkování ztratilo sezónu.');
parse_str(substr($seriesNext, 1), $params);
$seriesTwo = podcastPage('show', ['slug' => 'cyklus-13'] + $params, 'cyklus-13');
$detailUrl = $seriesTwo->evaluate('string(//article//h3/a/@href)');
checkPodcast($detailUrl === PODCAST_ROOT . 'cyklus-13/dil-1' . $seriesNext
    && $seriesTwo->evaluate('string(//a[.="Všechny epizody"]/@href)') === $seriesUrl, 'Změna sezóny nezrušila stránku dílů.');
parse_str(parse_url($detailUrl, PHP_URL_QUERY), $params);
$detail = podcastPage('episode', ['show' => 'cyklus-13', 'slug' => 'dil-1'] + $params, 'cyklus-13/dil-1');
checkPodcast($detail->evaluate('string(//a[.="Podcasty"]/@href)') === PODCAST_ROOT . 'index.php' . $catalogNext
    && $detail->evaluate('string(//a[contains(., "Zpět na pořad")]/@href)') === PODCAST_ROOT . 'cyklus-13' . $seriesNext,
    'Návrat neobnovil obě stránky.');

echo 'OK: veřejné podcasty, SQLite + DOM, PDO::ATTR_STRINGIFY_FETCHES=' . (int)$stringify . PHP_EOL;
