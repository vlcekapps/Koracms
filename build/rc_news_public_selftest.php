<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once __DIR__ . '/test_sqlite.php';
require_once __DIR__ . '/../lib/presentation.php';
require_once __DIR__ . '/../lib/pagination.php';
require_once __DIR__ . '/../lib/mail.php';
require_once __DIR__ . '/../lib/ui.php';
require_once __DIR__ . '/../lib/content.php';

const BASE_URL = '/demo';
const NEWS_URL = 'https://example.test/demo/news/';
const NEWS_TOKEN = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $level)) {
        return false;
    }
    throw new ErrorException($message, 0, $level, $file, $line);
});

// Z bootstrapu použijeme jen čisté funkce, bez konfigurace, relace a připojení CMS.
foreach ([
    'db.php' => ['h', 'inputInt'],
    'auth.php' => ['roleDefinitions', 'normalizeUserRole', 'normalizeHttpExternalUrl', 'internalRedirectTarget'],
] as $file => $names) {
    $source = (string)file_get_contents(dirname(__DIR__) . '/' . $file);
    foreach ($names as $name) {
        if (!preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $match)) {
            throw new LogicException('Chybí funkce: ' . $name);
        }
        eval($match[0]);
    }
}

function checkNews(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function db_connect(): PDO
{
    checkNews($GLOBALS['enabled'], 'Vypnutý modul nesmí načítat novinky.');
    return $GLOBALS['fixture'];
}

function getSetting(string $key, string $default = ''): string { return $GLOBALS['settings'][$key] ?? $default; }
function isModuleEnabled(string $module): bool { return $module === 'news' && $GLOBALS['enabled']; }
function currentSiteProfileKey(): string { return 'default'; }
function requireHttpMethods(array $methods): void { checkNews($methods === ['GET', 'HEAD'], 'Vstupy mají být pouze pro čtení.'); }
function sendNoStoreNoIndexHeaders(): void { $GLOBALS['protected'] = true; }
function trackPageView(string $type, int $id): void { $GLOBALS['views'][] = [$type, $id]; }

final class NewsResponse extends RuntimeException {}

function newsRedirect(string $header, bool $replace = true, int $status = 302): void
{
    throw new NewsResponse($header, $status);
}

function renderPublicNotFoundPage(array $data): void
{
    throw new NewsResponse($data['title'], 404);
}

function renderPublicPage(array $data): void
{
    checkNews(in_array($data['view'], ['modules/news-index', 'modules/news-article'], true), 'Nečekaná šablona.');
    echo '<!doctype html><html lang="cs"><head><meta charset="utf-8"><title>', h($data['title']), '</title>';
    echo seoMeta($data['meta'] + ['title' => $data['title']]), '</head><body>';
    extract($data['view_data'], EXTR_SKIP);
    require dirname(__DIR__) . '/themes/default/views/' . $data['view'] . '.php';
    echo '</body></html>';
}

function newsPage(string $entry, array $params = [], string $method = 'GET'): DOMXPath
{
    $_GET = $params;
    $_SERVER['REQUEST_METHOD'] = $method;
    $GLOBALS['views'] = [];
    $GLOBALS['protected'] = false;
    $source = (string)file_get_contents(dirname(__DIR__) . '/news/' . $entry . '.php');
    $code = str_replace("require_once __DIR__ . '/../db.php';", '', $source, $count);
    checkNews($count === 1 && !preg_match('/\b(require|include)(_once)?\b|db\.php|config\.php/', $code),
        'Vstup se nepodařilo izolovat: ' . $entry);
    $code = str_replace(["header('Location:", 'exit;'], ["newsRedirect('Location:", 'throw new LogicException("Nečekaný konec");'], $code);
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
    checkNews($dom->evaluate('count(//h1[normalize-space()])') === 1.0, 'Chybí jednoznačný hlavní nadpis.');
    foreach ($dom->query('//@aria-labelledby | //@aria-describedby | //label/@for') as $attr) {
        foreach (explode(' ', $attr->nodeValue) as $ref) {
            checkNews($ref !== '' && $dom->evaluate("count(//*[@id='$ref'])") === 1.0, 'Vadná vazba: ' . $ref);
        }
    }
    checkNews($dom->evaluate('count(//a[not(@href) or @href="" or not(normalize-space())])') === 0.0, 'Prázdný odkaz.');
    return $dom;
}

function expectNewsResponse(string $entry, array $params, int $status = 404, string $message = 'Novinka nenalezena'): void
{
    try {
        newsPage($entry, $params);
    } catch (NewsResponse $response) {
        checkNews($response->getCode() === $status && $response->getMessage() === $message && !$GLOBALS['views'],
            'Neočekávaná odpověď: ' . $response->getMessage());
        return;
    }
    throw new RuntimeException('Chybí odpověď ' . $status . ': ' . json_encode($params));
}

$enabled = true;
$settings = ['site_url' => 'https://example.test', 'news_per_page' => '100'];
$_SESSION = [];
$fixture = new KoraTestSqlite('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_STRINGIFY_FETCHES => getenv('KORA_RC_STRINGIFY_FETCHES') === '1',
]);
$fixture->createFunction('NOW', static fn (): string => '2026-03-01 12:00:00', 0);
$fixture->createFunction('REGEXP', static fn (string $pattern, ?string $value): int => (int)preg_match('~' . $pattern . '~', $value ?? ''), 2);
$fixture->createFunction('CONCAT_WS', static fn (string $sep, ...$parts): string =>
    implode($sep, array_filter($parts, static fn ($value): bool => $value !== null)));
$fixture->exec(<<<'SQL'
    CREATE TABLE cms_users (id INTEGER PRIMARY KEY, author_slug TEXT, nickname TEXT, role TEXT, is_confirmed INTEGER,
        author_public_enabled INTEGER, first_name TEXT, last_name TEXT, author_bio TEXT, author_avatar TEXT, author_website TEXT);
    INSERT INTO cms_users (id,author_slug,nickname,role,is_confirmed,author_public_enabled) VALUES
        (1,'jana-nova','Jana & spol.','author',1,1), (2,'beze-jmena','','editor',1,1),
        (3,'ctenar','Skrytá identita','public',1,1), (4,'nepotvrzeny','Skrytá identita','editor',0,1),
        (5,'bez-profilu','','author',1,0), (6,'jana--nova','Pouze jméno','editor',1,1),
        (7,'stara-role','Skrytá identita','unknown',1,1), (8,'prazdny','Bez novinek','admin',1,1);
    UPDATE cms_users SET first_name='Eva', last_name='Malá' WHERE id=5;
    CREATE TABLE cms_news (id INTEGER PRIMARY KEY, author_id INTEGER, title TEXT, slug TEXT, content TEXT,
        meta_title TEXT, meta_description TEXT, created_at TEXT DEFAULT '2026-02-25 10:00:00', updated_at TEXT,
        status TEXT DEFAULT 'published', deleted_at TEXT, publish_at TEXT, unpublish_at TEXT, preview_token TEXT);
    INSERT INTO cms_news (id,author_id,title,slug,content) VALUES
        (1,1,'První & další','prvni-zprava','<p>Text 100%_!</p>'), (2,1,'Další 100%_!',NULL,'0'),
        (3,1,'Nová 100%_!','0','Novinka na hranici'), (4,2,'Cizí 100%_!','cizi','Text'),
        (5,3,'Čtenář','ctenar','Text'), (6,4,'Nepotvrzený','nepotvrzeny','Text'),
        (7,5,'Bez profilu','bez-profilu','Text'), (8,6,'Vadná adresa','vadna','Text'),
        (9,7,'Stará role','stara-role','Text'), (10,NULL,'Podobná 100XY!','stary--slug','Text');
    UPDATE cms_news SET meta_title='Titulek SEO', meta_description='Český popis', updated_at=NOW() WHERE id=1;
    UPDATE cms_news SET created_at='2026-01-01 10:00:00', updated_at='2026-01-02 14:00:00', publish_at=NOW() WHERE id=3;
    INSERT INTO cms_news (id,author_id,title,slug,status,deleted_at,publish_at,unpublish_at) VALUES
        (11,1,'Skryto 100%_!','koncept','draft',NULL,NULL,NULL),
        (12,1,'Skryto 100%_!','ceka','pending',NULL,NULL,NULL),
        (13,1,'Skryto 100%_!','kos','published',NOW(),NULL,NULL),
        (14,1,'Skryto 100%_!','pozdeji','published',NULL,'2026-03-01 12:00:01',NULL),
        (15,1,'Skryto 100%_!','konec','published',NULL,NULL,NOW());
    UPDATE cms_news SET preview_token='aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', content='Neveřejný obsah' WHERE id IN (11,13);
    SQL);

$enabled = false;
foreach (['index', 'article'] as $entry) {
    expectNewsResponse($entry, ['id' => '11', 'preview' => NEWS_TOKEN], 302, 'Location: /demo/index.php');
}
$enabled = true;
foreach ([11 => 'koncept', 12 => 'ceka', 13 => 'kos', 14 => 'pozdeji', 15 => 'konec'] as $id => $slug) {
    expectNewsResponse('article', ['id' => (string)$id]);
    expectNewsResponse('article', ['slug' => $slug]);
}
foreach (['', ['prvni-zprava'], 'První zpráva', 'prvni--zprava', 'prvni-zprava/', ' prvni-zprava'] as $slug) {
    expectNewsResponse('article', ['slug' => $slug, 'id' => '2']);
}
foreach (['', 'bad', ['bad'], str_repeat('b', 32)] as $token) {
    expectNewsResponse('article', ['slug' => 'prvni-zprava', 'preview' => $token]);
    checkNews($protected, 'Vadný náhled postrádá ochranu před indexací a ukládáním.');
}
expectNewsResponse('article', ['slug' => 'kos', 'preview' => NEWS_TOKEN]);
foreach ([['id' => '11'], ['slug' => 'koncept']] as $target) {
    $preview = newsPage('article', $target + ['preview' => NEWS_TOKEN, 'q' => 'dotaz', 'autor' => 'jana-nova', 'strana' => '3']);
    checkNews($protected && !$views && str_contains($preview->evaluate('string(//body)'), 'Neveřejný obsah')
        && str_contains($preview->evaluate('string(//body)'), 'Náhled novinky')
        && $preview->evaluate('count(//script | //button | //link[@rel="canonical"] | //meta[@property="og:url"])') === 0.0
        && $preview->evaluate('string(//a[contains(.,"Zpět")]/@href)') === '/demo/news/index.php'
        && !str_contains($preview->document->saveHTML(), NEWS_TOKEN)
        && !str_contains($preview->evaluate('string(//head)'), 'Skryto'), 'Náhled se chová jako veřejná stránka.');
}

$all = newsPage('index');
checkNews($all->evaluate('count(//article)') === 10.0 && !str_contains($all->evaluate('string(//body)'), 'Skryto')
    && !str_contains($all->evaluate('string(//body)'), 'Skrytá identita'), 'Chybná viditelnost obsahu nebo podpisů.');
checkNews($all->evaluate('string((//article)[1]//time/@datetime)') === '2026-03-01T12:00:00'
    && $all->evaluate('string((//article)[1]/h2/a/@href)') === '/demo/news/0',
    'Novinka právě vydaná před průchodem cronu neodpovídá datu vydání.');
checkNews($all->evaluate('count(//article//a[@href="/demo/author/jana-nova"])') === 3.0
    && $all->evaluate('normalize-space(//a[@href="/demo/author/beze-jmena"])') === 'Autor: beze-jmena'
    && $all->evaluate('normalize-space(//article//span[.="Eva Malá"])') === 'Eva Malá'
    && $all->evaluate('count(//article//a[contains(@href,"/author/")])') === 4.0, 'Chybné odkazy na profily.');
checkNews($all->evaluate('count(//article//h2/a[@href="/demo/news/article.php?id=10"])') === 1.0
    && $all->evaluate('count(//article/p[.="0"])') === 1.0, 'Neplatný uložený slug nebo ztracený úryvek 0.');
foreach (['ctenar', 'nepotvrzeny', 'stara-role', 'vadna', 'bez-profilu'] as $slug) {
    $detail = newsPage('article', ['slug' => $slug, 'autor' => $slug]);
    checkNews(!str_contains($detail->document->saveHTML(), 'Skrytá identita')
        && !str_contains($detail->document->saveHTML(), '/author/')
        && !str_contains($detail->document->saveHTML(), 'autor='), 'V detailu zůstal neplatný profil: ' . $slug);
}
foreach (['', 'Jana Nová', 'jana--nova', ['jana-nova'], 'ctenar', 'nepotvrzeny', 'stara-role', 'bez-profilu', 'neznamy'] as $author) {
    $invalid = newsPage('index', ['autor' => $author, 'q' => '0']);
    checkNews($protected && $invalid->evaluate('count(//article | //link[@rel="canonical"] | //input[@name="autor"])') === 0.0
        && str_contains($invalid->evaluate('string(//body)'), 'Zvolený autor není veřejně dostupný.')
        && $invalid->evaluate('string(//a[.="Zrušit filtr autora"]/@href)') === '/demo/news/index.php?q=0',
        'Nedostupný autor zpřístupnil obsah nebo zablokoval návrat.');
}
foreach ([['text'], "\xff", str_repeat('ž', 201)] as $query) {
    $invalid = newsPage('index', ['q' => $query, 'autor' => 'jana-nova']);
    checkNews($protected && $invalid->evaluate('count(//article | //link[@rel="canonical"])') === 0.0
        && $invalid->evaluate('string(//input[@aria-invalid="true"]/@aria-describedby)') === 'news-search-error'
        && $invalid->evaluate('count(//*[@id="news-search-error" and @role="alert" and normalize-space()])') === 1.0
        && $invalid->evaluate('string(//a[.="Zrušit hledání"]/@href)') === '/demo/news/index.php?autor=jana-nova',
        'Chybné hledání bez přístupného vysvětlení nebo bez zachování autora.');
}
checkNews(str_contains(newsPage('index', ['autor' => 'prazdny'])->evaluate('string(//body)'), 'Autor zatím nemá')
    && str_contains(newsPage('index', ['q' => 'nenalezeno'])->evaluate('string(//body)'), 'Pro zadaný dotaz')
    && newsPage('index', ['q' => '100%_!'])->evaluate('count(//article)') === 4.0, 'Prázdné výsledky nebo doslovné hledání.');

$settings['news_per_page'] = '1';
$filter = ['autor' => 'JANA-NOVA', 'q' => ' 100%_! '];
$query = 'autor=jana-nova&q=100%25_%21';
$page = newsPage('index', $filter + ['strana' => '2', 'extra' => 'pryč']);
checkNews($page->evaluate('count(//form[@role="search"]/fieldset[legend and label[@for="news-search"]])') === 1.0
    && $page->evaluate('string(//input[@name="q"]/@value)') === '100%_!'
    && $page->evaluate('string(//input[@name="autor"]/@value)') === 'jana-nova'
    && $page->evaluate('string(//a[.="Zrušit filtr autora"]/@href)') === '/demo/news/index.php?q=100%25_%21'
    && $page->evaluate('string(//a[.="Zrušit hledání"]/@href)') === '/demo/news/index.php?autor=jana-nova',
    'Formulář nebo rušení jednoho filtru mění druhý filtr.');
checkNews($page->evaluate('string(//a[@rel="prev"]/@href)') === '?' . $query . '&strana=1'
    && $page->evaluate('string(//a[@rel="next"]/@href)') === '?' . $query . '&strana=3'
    && $page->evaluate('normalize-space(//*[@aria-current="page"])') === 'Stránka 2 z 3'
    && $page->evaluate('string(//link[@rel="canonical"]/@href)') === NEWS_URL . '?' . $query . '&strana=2'
    && str_contains($page->evaluate('string(//title)'), 'Jana & spol. – strana 2 z 3')
    && str_contains($page->evaluate('string(//title)'), '100%_!'), 'Nesouhlasí filtr, stránkování a metadata.');
checkNews($page->evaluate('string(//article/h2/a/@href)') === '/demo/news/article.php?id=2&' . $query . '&strana=2'
    && $page->evaluate('normalize-space(//article//a/span[@class="sr-only"])') === ': Další 100%_!',
    'Chybí kontext nebo konkrétní název odkazu.');
foreach ([['2'], '2abc', '0', '-1'] as $badPage) {
    checkNews(newsPage('index', $filter + ['strana' => $badPage])->evaluate('string(//article/h2/a/@href)')
        === '/demo/news/0?' . $query, 'Neplatná stránka musí začínat od první novinky.');
}
$last = newsPage('index', $filter + ['strana' => '999']);
checkNews($last->evaluate('string(//article/h2/a/@href)') === '/demo/news/prvni-zprava?' . $query . '&strana=3'
    && $last->evaluate('string(//link[@rel="canonical"]/@href)') === NEWS_URL . '?' . $query . '&strana=3',
    'Řazení nebo ořez stránky na poslední dostupnou neodpovídá filtrům.');

$context = $filter + ['strana' => '3', 'extra' => 'pryč'];
expectNewsResponse('article', ['id' => '1'] + $context, 302, 'Location: /demo/news/prvni-zprava?' . $query . '&strana=3');
expectNewsResponse('article', ['id' => '3'], 302, 'Location: /demo/news/0');
$detail = newsPage('article', ['slug' => 'PRVNI-ZPRAVA'] + $context);
$canonical = NEWS_URL . 'prvni-zprava';
$schema = json_decode($detail->evaluate('string(//script[@type="application/ld+json"])'), true, 512, JSON_THROW_ON_ERROR);
checkNews(!$protected && $views === [['news', 1]] && $detail->evaluate('normalize-space(//h1)') === 'První & další'
    && $detail->evaluate('string(//a[contains(.,"Zpět")]/@href)') === '/demo/news/index.php?' . $query . '&strana=3'
    && $detail->evaluate('normalize-space(//button[@data-url])') === 'Kopírovat odkaz na novinku'
    && $detail->evaluate('string(//button/@data-url)') === $canonical, 'Chybné sdílení, návrat nebo počítání zobrazení.');
checkNews($detail->evaluate('string(//link[@rel="canonical"]/@href)') === $canonical
    && $detail->evaluate('string(//meta[@property="og:url"]/@content)') === $canonical
    && $detail->evaluate('string(//meta[@name="description"]/@content)') === 'Český popis'
    && $detail->evaluate('string(//title)') === 'Titulek SEO – Kora CMS'
    && $schema['@type'] === 'NewsArticle' && $schema['url'] === $canonical && $schema['mainEntityOfPage'] === $canonical
    && $schema['author']['name'] === 'Jana & spol.' && $schema['author']['url'] === 'https://example.test/demo/author/jana-nova'
    && $schema['datePublished'] === $detail->evaluate('string(//meta[@property="article:published_time"]/@content)')
    && $schema['dateModified'] === $detail->evaluate('string(//meta[@property="article:modified_time"]/@content)'),
    'Nesouhlasí veřejná adresa, autor nebo metadata detailu.');
$legacy = newsPage('article', ['id' => '2', 'autor' => 'jana-nova', 'q' => '0', 'strana' => '2']);
checkNews($legacy->evaluate('string(//link[@rel="canonical"]/@href)') === NEWS_URL . 'article.php?id=2'
    && $legacy->evaluate('string(//a[contains(.,"Zpět")]/@href)') === '/demo/news/index.php?autor=jana-nova&q=0&strana=2'
    && $legacy->evaluate('string(//meta[@name="description"]/@content)') === '0', 'Návrat nebo metadata novinky bez slugu.');
$anonymous = newsPage('article', ['slug' => 'cizi']);
$authorData = json_decode($anonymous->evaluate('string(//script[@type="application/ld+json"])'), true, 512, JSON_THROW_ON_ERROR);
checkNews($authorData['author']['name'] === 'Autor: beze-jmena', 'Strukturovaná data opomíjejí viditelný podpis.');
$head = newsPage('article', ['slug' => '0', 'autor' => 'beze-jmena', 'strana' => '2'], 'HEAD');
checkNews(!$views && $head->evaluate('string(//a[contains(.,"Zpět")]/@href)') === '/demo/news/index.php',
    'HEAD počítá návštěvu nebo detail zachoval cizí kontext.');
$published = $head->evaluate('string(//meta[@property="article:published_time"]/@content)');
checkNews(str_starts_with($published, '2026-03-01T12:00:00')
    && $head->evaluate('string(//meta[@property="article:modified_time"]/@content)') === $published
    && $head->evaluate('string(//article//time/@datetime)') === '2026-03-01T12:00:00',
    'Detail a metadata neodpovídají okamžiku plánovaného vydání.');
$_SESSION['cms_user_id'] = 1;
newsPage('article', ['slug' => 'prvni-zprava']);
checkNews(!$views, 'Přihlášený uživatel zvýšil počítadlo.');

echo "OK: veřejné novinky, filtry, návraty, metadata a náhledy.\n";
