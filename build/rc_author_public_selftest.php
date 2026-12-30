<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once __DIR__ . '/test_sqlite.php';
require_once __DIR__ . '/../lib/presentation.php';
require_once __DIR__ . '/../lib/comments.php';
require_once __DIR__ . '/../lib/pagination.php';
require_once __DIR__ . '/../lib/mail.php';

const BASE_URL = '/demo';
const PROFILE = BASE_URL . '/author/jana-nova';
const CANONICAL = 'https://example.test' . PROFILE;

set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $level)) {
        return false;
    }
    throw new ErrorException($message, 0, $level, $file, $line);
});

// Pouze čisté funkce, bez inicializace relace, konfigurace a databáze CMS.
foreach ([
    'db.php' => ['h', 'inputInt'],
    'auth.php' => ['roleDefinitions', 'normalizeUserRole', 'normalizeHttpExternalUrl'],
] as $file => $names) {
    $source = (string)file_get_contents(dirname(__DIR__) . '/' . $file);
    foreach ($names as $name) {
        if (!preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $match)) {
            throw new LogicException('Chybí funkce: ' . $name);
        }
        eval($match[0]);
    }
}

function db_connect(): PDO { return $GLOBALS['fixture']; }
function getSetting(string $key, string $default = ''): string { return $GLOBALS['settings'][$key] ?? $default; }
function isModuleEnabled(string $module): bool { return $GLOBALS['modules'][$module] ?? false; }
function currentSiteProfileKey(): string { return 'default'; }
function checkMaintenanceMode(): void {}
function requireHttpMethods(array $methods): void
{
    check($methods === ['GET', 'HEAD'], 'Vstup musí zůstat pouze pro čtení.');
}

function check(bool $ok, string $message): void
{
    if (!$ok) {
        $GLOBALS['issues'][] = $message;
    }
}

final class AuthorNotFound extends RuntimeException {}

function renderPublicNotFoundPage(array $options): void
{
    throw new AuthorNotFound($options['title']);
}

function renderPublicPage(array $payload): void
{
    $GLOBALS['meta'] = $payload['meta'];
    extract($payload['view_data'], EXTR_SKIP);
    require dirname(__DIR__) . '/themes/default/views/' . $payload['view'] . '.php';
}

function authorPage(array $query = [], bool $listing = false): ?DOMXPath
{
    $_GET = $query;
    $GLOBALS['meta'] = [];
    $file = $listing ? 'authors/index.php' : 'author.php';
    $source = (string)file_get_contents(dirname(__DIR__) . '/' . $file);
    $bootstrap = $listing ? "require_once __DIR__ . '/../db.php';" : "require_once __DIR__ . '/db.php';";
    $code = str_replace($bootstrap, '', $source, $count);
    if ($count !== 1 || str_contains($code, 'db.php') || str_contains($code, 'config.php')) {
        throw new LogicException('Nepodařilo se izolovat ' . $file);
    }
    ob_start();
    try {
        eval('?>' . $code);
        $html = (string)ob_get_contents();
    } catch (AuthorNotFound $e) {
        check($e->getMessage() === 'Autor nenalezen', 'Chybí rozpoznatelná chyba profilu.');
        return null;
    } finally {
        ob_end_clean();
    }
    $doc = new DOMDocument();
    $doc->loadHTML('<!doctype html><meta charset="utf-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $dom = new DOMXPath($doc);
    check($dom->evaluate('count(//h1)') === 1.0, 'Chybí jednoznačný hlavní nadpis.');
    foreach ($dom->query('//@aria-labelledby | //@aria-describedby') as $attr) {
        foreach (explode(' ', $attr->nodeValue) as $id) {
            check($id !== '' && $dom->evaluate("count(//*[@id='$id'])") === 1.0, 'Neplatná vazba: ' . $id);
        }
    }
    check($dom->evaluate('count(//a[not(@href) or @href="" or (not(normalize-space(.)) and not(.//img[@alt!=""]))])') === 0.0,
        'Odkaz bez názvu nebo cíle: ' . $file);
    return $dom;
}

function profile(array $query = []): DOMXPath
{
    $dom = authorPage(['slug' => 'jana-nova'] + $query);
    if (!$dom) {
        throw new RuntimeException('Veřejný profil je nedostupný.');
    }
    check($dom->evaluate('count(//h2[@id="author-content-title" and @tabindex="-1"])') === 1.0
        && $dom->evaluate('normalize-space(//a[@href="/demo/authors/"])') === 'Všichni autoři',
        'Chybí cíl filtru nebo návrat na seznam.');
    return $dom;
}

$issues = [];
$settings = ['site_url' => 'https://example.test', 'blog_per_page' => '2', 'news_per_page' => '1'];
$modules = ['blog' => true, 'news' => true];
$fixture = new KoraTestSqlite('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_STRINGIFY_FETCHES => getenv('KORA_RC_STRINGIFY_FETCHES') === '1',
]);
$fixture->createFunction('NOW', static fn (): string => '2026-03-01 12:00:00', 0);
$fixture->createFunction('GREATEST', 'max', 2);
$fixture->createFunction('REGEXP', static fn (string $pattern, ?string $value): int => (int)preg_match('~' . $pattern . '~', $value ?? ''), 2);
$fixture->exec(<<<'SQL'
    CREATE TABLE cms_users (id INTEGER PRIMARY KEY, author_slug TEXT, nickname TEXT, role TEXT, is_confirmed INTEGER,
        author_public_enabled INTEGER, first_name TEXT, last_name TEXT, is_superadmin INTEGER DEFAULT 0,
        author_bio TEXT, author_avatar TEXT, author_website TEXT);
    INSERT INTO cms_users (id,author_slug,nickname,role,is_confirmed,author_public_enabled) VALUES
        (1,'jana-nova','Jana Nová','author',1,1), (2,'beze-jmena','','editor',1,1),
        (3,'ctenar','Skrytý účet','public',1,1), (4,'nepotvrzeny','Skrytý účet','author',0,1),
        (5,'soukromy','Skrytý účet','admin',1,0), (6,'vadny--slug','Skrytý účet','author',1,1),
        (7,'stara-role','Skrytý účet','unknown',1,1), (8,NULL,'Skrytý účet','author',1,1);
    CREATE TABLE cms_blogs (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, show_in_nav INTEGER, sort_order INTEGER);
    INSERT INTO cms_blogs VALUES (1,'blog','Hlavní',1,1), (2,'denik','Deník',1,2), (3,'archiv','Archiv',0,0);
    CREATE TABLE cms_categories (id INTEGER PRIMARY KEY, name TEXT);
    CREATE TABLE cms_articles (id INTEGER PRIMARY KEY, author_id INTEGER, title TEXT, slug TEXT, blog_id INTEGER,
        created_at TEXT, content TEXT DEFAULT '', perex TEXT, image_file TEXT, view_count INTEGER, category_id INTEGER,
        status TEXT DEFAULT 'published', deleted_at TEXT, publish_at TEXT, unpublish_at TEXT);
    INSERT INTO cms_articles (id,author_id,title,slug,blog_id,created_at) VALUES
        (1,1,'První článek','prvni',2,'2026-02-25'), (2,1,'Z archivu','druhy',3,'2026-02-23'),
        (3,1,'Starší článek','treti',1,'2026-02-21');
    CREATE TABLE cms_news (id INTEGER PRIMARY KEY, author_id INTEGER, title TEXT, slug TEXT,
        created_at TEXT, content TEXT DEFAULT '', meta_description TEXT,
        status TEXT DEFAULT 'published', deleted_at TEXT, publish_at TEXT, unpublish_at TEXT);
    INSERT INTO cms_news (id,author_id,title,slug,created_at) VALUES
        (1,1,'První novinka','aktualita','2026-02-24'), (2,1,'Další novinka',NULL,'2026-02-22');
    SQL);
foreach (['cms_articles', 'cms_news'] as $table) {
    $fixture->exec("INSERT INTO $table (author_id,title,status,created_at,deleted_at,publish_at,unpublish_at) VALUES
        (1,'Skryté','draft',NOW(),NULL,NULL,NULL), (1,'Skryté','published',NOW(),NOW(),NULL,NULL),
        (1,'Skryté','published',NOW(),NULL,'2026-03-02',NULL), (1,'Skryté','published',NOW(),NULL,NULL,NOW()),
        (3,'Cizí obsah','published',NOW(),NULL,NULL,NULL)");
}

$fixture->exec("UPDATE cms_news SET publish_at='2026-02-26' WHERE id=1");
$scheduled = fetchPublicAuthorContent($fixture, 1, 'vse', 1, 0);
check(($scheduled[0]['content_type'] ?? '') === 'news' && $scheduled[0]['display_date'] === '2026-02-26',
    'Plánovaná novinka se musí na profilu řadit podle vydání ještě před cronem.');
check(fetchPublicAuthors($fixture)[0]['latest_content_at'] === '2026-02-26', 'Přehled autora respektuje vydání novinky.');
$fixture->exec("UPDATE cms_articles SET publish_at='2026-02-27' WHERE id=1");
check(fetchPublicAuthors($fixture)[0]['latest_content_at'] === '2026-02-27', 'Přehled autora respektuje vydání článku.');
$fixture->exec("UPDATE cms_articles SET publish_at='2025-01-01' WHERE id=1");
check(fetchPublicAuthorContent($fixture, 1, 'clanky', 1, 0)[0]['display_date'] === '2026-02-25',
    'Datum před založením článku nepřesune článek do staršího archivu.');
$fixture->exec("UPDATE cms_articles SET publish_at=NULL WHERE id=1");
$settings['comment_close_days'] = '7';
$recent = date('Y-m-d H:i:s', strtotime('-1 day'));
$old = date('Y-m-d H:i:s', strtotime('-10 days'));
check(!articleCommentsClosedByAge(['publish_at' => $old, 'created_at' => $recent])
    && !articleCommentsClosedByAge(['publish_at' => $recent, 'created_at' => $old])
    && articleCommentsClosedByAge(['publish_at' => null, 'created_at' => $old]), 'Stáří diskuse odpovídá datu vydání.');
unset($settings['comment_close_days']);
$fixture->exec("UPDATE cms_news SET created_at='2026-02-25', publish_at=NULL WHERE id=1");
$first = fetchPublicAuthorContent($fixture, 1, 'vse', 1, 0);
$second = fetchPublicAuthorContent($fixture, 1, 'vse', 1, 1);
check(($first[0]['content_type'] ?? '') === 'article' && ($second[0]['content_type'] ?? '') === 'news',
    'Při shodě data a ID musí být pořadí článku a novinky stabilní i na hranici stránek.');
$fixture->exec("UPDATE cms_news SET created_at='2026-02-24' WHERE id=1");

$index = authorPage([], true);
check($index->evaluate('count(//article)') === 2.0 && str_contains($index->evaluate('string(//body)'), 'Autor: beze-jmena')
    && !str_contains($index->evaluate('string(//body)'), 'Skrytý účet'), 'Přehled neodpovídá dostupným profilům.');
$card = "//article[@aria-labelledby='author-card-title-jana-nova']";
check(str_contains($index->evaluate("normalize-space($card)"), '3 články, 2 novinky')
    && $index->evaluate("normalize-space($card//a[@href='" . PROFILE . "?typ=clanky#author-content-title'])") === 'Články autora: Jana Nová'
    && $index->evaluate("normalize-space($card//a[@href='/demo/news/index.php?autor=jana-nova'])") === 'Novinky autora: Jana Nová',
    'Nesouhlasí počty, cíle nebo jméno autora ve zkratkách.');
foreach (['ctenar', 'nepotvrzeny', 'soukromy', 'chybi', 'stara-role', 'jana--nova', 'jana/nova', ['jana-nova'], ''] as $invalid) {
    check(authorPage(['slug' => $invalid]) === null, 'Očekávána 404 pro slug: ' . json_encode($invalid));
}
$empty = authorPage(['slug' => 'BEZE-JMENA', 'typ' => 'novinky', 'strana' => '2']);
check($empty !== null && $empty->evaluate('count(//article | //ul[@class="pager"])') === 0.0
    && $empty->evaluate('normalize-space(//p[@class="empty-state"])') === 'Autor zatím nemá žádné veřejně publikované novinky.'
    && $empty->evaluate('string(//a[@aria-current="page"]/@href)') === '/demo/author/beze-jmena?typ=novinky#author-content-title',
    'Platný prázdný filtr musí zůstat vybraný, bez stránkování a s vysvětlením.');

$all = profile();
check($all->evaluate('count(//article)') === 2.0 && $all->evaluate('normalize-space((//article//h3)[1])') === 'První článek'
    && $all->evaluate('normalize-space((//article//h3)[2])') === 'První novinka', 'Chybné pořadí nebo viditelnost příspěvků.');
check($all->evaluate('normalize-space(//a[@href="/demo/denik/"])') === 'Přejít na blog: Deník'
    && $all->evaluate('count(//a[@href="/demo/archiv/"])') === 0.0, 'Nesprávný cíl navigace na blog.');
check($all->evaluate('normalize-space(//a[@href="/demo/news/aktualita?autor=jana-nova" and @class="section-link"]/span[@class="sr-only"])')
    === ': První novinka', 'Odkaz na novinku postrádá autora v cíli nebo název pro čtečku.');
$mixed = profile(['strana' => '2']);
check($mixed->evaluate('count(//a[@href="/demo/archiv/druhy"])') === 2.0, 'Skrytí navigace skrylo i článek.');
check($mixed->evaluate('count(//a[@href="/demo/news/article.php?id=2&autor=jana-nova"])') === 2.0,
    'Smíšený výpis musí předat autora, nikoli číslo smíšené stránky.');
$news = profile(['typ' => 'novinky', 'strana' => '99']);
check($meta['url'] === CANONICAL . '?typ=novinky&strana=2' && str_contains($meta['title'], 'Novinky – strana 2 z 2')
    && $news->evaluate('count(//article)') === 1.0, 'Nesprávná poslední stránka novinek nebo její metadata.');
check($news->evaluate('count(//a[@href="/demo/news/article.php?id=2&autor=jana-nova&strana=2"])') === 2.0,
    'Detail novinky ztratil autora nebo stránku.');
$current = "//nav[@aria-labelledby='author-content-filter-heading']//a[@aria-current='page']";
check($news->evaluate("count($current)") === 1.0
    && str_contains($news->evaluate("normalize-space($current)"), 'vybráno')
    && $news->evaluate("string($current/@href)") === PROFILE . '?typ=novinky#author-content-title'
    && $news->evaluate('string(//a[@rel="prev"]/@href)') === PROFILE . '?typ=novinky&strana=1#author-content-title',
    'Filtr nebo návrat na předchozí stránku ztratil typ, stav či cíl fokusu.');
$articles = profile(['typ' => 'Články']);
check($articles->evaluate('string(//a[@rel="next"]/@href)') === PROFILE . '?typ=clanky&strana=2#author-content-title'
    && !str_contains($articles->evaluate('string(//body)'), 'První novinka'), 'Nefunguje český filtr článků nebo další stránka.');
foreach ([['typ' => ['novinky'], 'strana' => '2'], ['typ' => 'chyba', 'strana' => '2'], ['strana' => ['2']], ['strana' => '2abc']] as $query) {
    profile($query);
    check($meta['url'] === CANONICAL, 'Neplatný parametr nezobrazil začátek výpisu: ' . json_encode($query));
}

$modules['news'] = false;
$fixture->exec('ALTER TABLE cms_news RENAME TO off_news');
$blogOnly = profile(['typ' => 'novinky', 'strana' => '2']);
check($meta['url'] === CANONICAL && $blogOnly->evaluate('count(//article)') === 2.0, 'Vypnutý filtr novinek ponechal cizí stránku.');
foreach ([$blogOnly, authorPage([], true)] as $dom) {
    check($dom->evaluate('count(//a[contains(@href,"novinky") or contains(@href,"/news/")])') === 0.0
        && !str_contains($dom->evaluate('string(//body)'), 'novink'), 'Vypnuté novinky zůstaly ve výpisu.');
}
$modules['blog'] = false;
clearBlogCache();
$fixture->exec('ALTER TABLE cms_articles RENAME TO off_articles');
foreach ([profile(), authorPage([], true)] as $dom) {
    check($dom->evaluate('count(//nav | //a[contains(@href,"blog") or contains(@href,"typ=")])') === 0.0
        && str_contains($dom->evaluate('string(//body)'), 'Žádný veřejný obsah'), 'Při vypnutí obou modulů zůstaly neplatné akce.');
}
$modules['news'] = true;
$fixture->exec('ALTER TABLE off_news RENAME TO cms_news');
$newsOnly = profile(['typ' => 'clanky', 'strana' => '2']);
check($meta['url'] === CANONICAL && $newsOnly->evaluate('normalize-space(//article//h3)') === 'První novinka',
    'Vypnutý filtr článků ponechal cizí stránku.');
check(profile(['strana' => '2'])->evaluate('count(//a[@href="/demo/news/article.php?id=2&autor=jana-nova&strana=2"])') === 2.0,
    'Bez blogu musí i výpis Vše zachovat stránku novinek autora.');
foreach ([$newsOnly, authorPage([], true)] as $dom) {
    check($dom->evaluate('count(//a[contains(@href,"blog") or contains(@href,"clanky")])') === 0.0
        && !str_contains($dom->evaluate('string(//body)'), 'člán'), 'Vypnutý blog zůstal ve výpisu.');
}
$settings['news_per_page'] = '999';
$fixture->exec("WITH RECURSIVE seq(i) AS (SELECT 1 UNION ALL SELECT i+1 FROM seq WHERE i<99)
    INSERT INTO cms_news (author_id,title,created_at) SELECT 1,'Novinka ' || i,'2026-02-01' FROM seq");
check(profile()->evaluate('count(//article)') === 100.0, 'Počet položek není omezen stejně jako v novinkách.');
$fixture->exec('UPDATE cms_users SET author_public_enabled=0');
check(str_contains(authorPage([], true)->evaluate('string(//body)'), 'Zatím tu nejsou žádní veřejní autoři.'), 'Chybí prázdný stav přehledu.');

if ($issues !== []) {
    fwrite(STDERR, implode(PHP_EOL, $issues) . PHP_EOL);
    exit(1);
}
echo "Veřejné profily autorů: OK\n";
