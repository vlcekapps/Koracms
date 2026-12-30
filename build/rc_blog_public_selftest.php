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

final class BlogResponse extends RuntimeException {}

function blogCheck(bool $ok, string $reason): void
{
    if (!$ok) {
        throw new RuntimeException($reason);
    }
}

function db_connect(): PDO { return $GLOBALS['fixture']; }
function isModuleEnabled(string $module): bool { return $module === 'blog' && $GLOBALS['enabled']; }
function rateLimit(string $key, int $count, int $period): void { blogCheck($key === 'search', 'Limit hledání'); }
function koraLog(string $level, string $message, array $context): void { throw new RuntimeException($message, 0, $context['exception'] ?? null); }
function getSetting(string $key, string $default = ''): string
{
    return ['blog_per_page' => '1', 'site_url' => 'https://example.test'][$key] ?? $default;
}

function renderPublicNotFoundPage(array $data): void { throw new BlogResponse('Not found', 404); }
function renderPublicPage(array $data): void
{
    blogCheck(in_array($data['view'], ['modules/blog-index', 'modules/blog-series', 'search'], true), 'Nečekaná šablona.');
    $GLOBALS['response'] = $data;
    extract($data['view_data'], EXTR_SKIP);
    require dirname(__DIR__) . '/themes/default/views/' . $data['view'] . '.php';
}

function blogPage(array $query, string $entry = 'index'): DOMXPath
{
    $_GET = $query;
    ob_start();
    try {
        if ($entry === 'search') {
            renderPublicPage(['view' => 'search', 'view_data' => publicSearchViewData()]);
        } else {
            blogCheck(in_array($entry, ['index', 'series'], true), 'Nečekaný vstup.');
            $src = (string)file_get_contents(dirname(__DIR__) . '/blog/' . $entry . '.php');
            $code = str_replace("require_once __DIR__ . '/../db.php';", '', $src, $count);
            blogCheck($count === 1 && !preg_match('/\b(require|include)(_once)?\b|db\.php|config\.php/', $code), 'Nelze izolovat vstup.');
            eval('?>' . $code);
        }
        $html = (string)ob_get_contents();
    } finally {
        ob_end_clean();
    }
    $doc = new DOMDocument();
    $doc->loadHTML('<!doctype html><meta charset="utf-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $dom = new DOMXPath($doc);
    blogCheck($dom->evaluate('count(//h1[normalize-space()])') === 1.0, 'Chybí nadpis.');
    foreach ($dom->query('//@aria-labelledby | //@aria-describedby | //label/@for') as $attr) {
        foreach (explode(' ', $attr->nodeValue) as $ref) {
            blogCheck($ref !== '' && $dom->evaluate("count(//*[@id='$ref'])") === 1.0, 'Neplatná vazba: ' . $ref);
        }
    }
    return $dom;
}

function blogLink(DOMXPath $dom, string $selector): string
{
    $href = $dom->evaluate('string(//a[' . $selector . ']/@href)');
    blogCheck(str_starts_with($href, BASE_URL . '/'), 'Chybí odkaz: ' . $selector);
    return $href;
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
        blogCheck(preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $match) === 1, 'Chybí funkce: ' . $name);
        eval(str_replace('exit;', 'throw new BlogResponse("Metoda", http_response_code());', $match[0]));
    }
}

$source = (string)file_get_contents(dirname(__DIR__) . '/search.php');
$start = strpos($source, 'function searchLogSourceError(');
blogCheck($start !== false, 'Chybí vyhledávací funkce.');
eval(substr($source, $start));

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SESSION = [];
$enabled = true;
$fixture = new KoraTestSqlite('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_STRINGIFY_FETCHES => getenv('KORA_RC_STRINGIFY_FETCHES') === '1',
]);
$fixture->createFunction('NOW', static fn (): string => '2025-03-01 12:00:00', 0);
$fixture->createFunction('DATE_FORMAT', static fn (string $date, string $format): string => substr($date, 0, 7), 2);
$fixture->createFunction('CONCAT', static fn (...$parts): string => implode('', $parts));
$fixture->exec(<<<'SQL'
    CREATE TABLE cms_blogs (id INTEGER PRIMARY KEY, name TEXT, slug TEXT, sort_order INTEGER);
    INSERT INTO cms_blogs VALUES (1,'První','jiny',0),(2,'Magazín','blog',1);
    CREATE TABLE cms_users (id INTEGER, nickname TEXT, first_name TEXT, last_name TEXT, author_public_enabled INTEGER,
        author_slug TEXT, role TEXT, is_confirmed INTEGER);
    CREATE TABLE cms_pages (id INTEGER, blog_id INTEGER, title TEXT, slug TEXT, blog_nav_order INTEGER, deleted_at TEXT,
        status TEXT, is_published INTEGER, publish_at TEXT, unpublish_at TEXT);
    CREATE TABLE cms_nav_links (id INTEGER, blog_id INTEGER, title TEXT, url TEXT, alt_text TEXT, target_blank INTEGER,
        is_active INTEGER, nav_order INTEGER);
    CREATE TABLE cms_categories (id INTEGER, blog_id INTEGER, name TEXT, slug TEXT, parent_id INTEGER,
        description TEXT, meta_title TEXT, meta_description TEXT);
    INSERT INTO cms_categories VALUES (1,1,'Tipy','tipy',NULL,'0',NULL,NULL),(2,2,'Tipy','tipy',NULL,'0',NULL,NULL),
        (3,2,'Vlaky','vlaky',2,NULL,NULL,NULL),(4,2,'Tipy skryté','skryte',NULL,NULL,NULL,NULL);
    CREATE TABLE cms_tags (id INTEGER, blog_id INTEGER, name TEXT, slug TEXT, description TEXT, meta_title TEXT, meta_description TEXT);
    INSERT INTO cms_tags VALUES (1,2,'Tipy na výlet','vylet',NULL,NULL,NULL),(2,2,'Tipy do budoucna','skryte',NULL,NULL,NULL);
    CREATE TABLE cms_article_tags (article_id INTEGER, tag_id INTEGER);
    INSERT INTO cms_article_tags VALUES (1,1),(2,1),(4,2),(5,2);
    CREATE TABLE cms_blog_series (id INTEGER, blog_id INTEGER, title TEXT, slug TEXT, description TEXT, sort_order INTEGER, is_active INTEGER);
    INSERT INTO cms_blog_series VALUES (1,2,'Tipy','tipy',NULL,0,1),(2,2,'Tipy skryté','skryte',NULL,0,1),
        (3,2,'Tipy vypnuté','vypnute',NULL,0,0),(4,1,'Cizí','tipy',NULL,0,1);
    CREATE TABLE cms_blog_series_items (series_id INTEGER, article_id INTEGER, sort_order INTEGER);
    INSERT INTO cms_blog_series_items VALUES (1,1,1),(1,2,2),(2,4,0),(2,5,0),(3,1,1),(4,5,1);
    CREATE TABLE cms_articles (id INTEGER, blog_id INTEGER, category_id INTEGER, title TEXT, slug TEXT, created_at TEXT,
        publish_at TEXT, unpublish_at TEXT, deleted_at TEXT, status TEXT DEFAULT 'published', author_id INTEGER,
        is_featured_in_blog INTEGER DEFAULT 0, image_file TEXT, content TEXT, perex TEXT, view_count INTEGER DEFAULT 0);
    INSERT INTO cms_articles (id,blog_id,category_id,title,slug,created_at,publish_at,unpublish_at) VALUES
        (1,2,3,'Vlak 100%','vlak','2024-02-01 00:00:00',NULL,NULL),
        (2,2,3,'Vlak 200%','rychlik','2024-02-29 23:59:59',NULL,NULL),
        (3,2,3,'Vlak bez štítku','mimo','2024-01-10 12:00:00',NULL,NULL),
        (4,2,4,'Budoucí','budouci','2024-02-20 12:00:00','2026-03-01 00:00:00',NULL),
        (5,1,1,'Jiný blog','jiny','2024-01-01 12:00:00',NULL,NULL),
        (6,2,4,'Archivní','stazeno','2024-02-10 00:00:00',NULL,'2025-03-01 12:00:00');
    UPDATE cms_articles SET is_featured_in_blog = 1 WHERE id = 3;
    SQL);

$dom = blogPage([]);
blogCheck($dom->evaluate('string(//h1)') === 'Magazín' && $dom->evaluate('count(//*[@id="featured-article-heading"])') === 1.0, 'Výchozí adresa blogu a doporučený článek.');
$dom = blogPage(['strana' => 2]);
blogCheck(!$dom->evaluate('boolean(//*[@id="featured-article-heading"])') && str_ends_with($response['meta']['url'], '?strana=2'), 'Strana 2 nesmí opakovat doporučení a canonical první strany.');
$dom = blogPage(['slug' => 'tipy'], 'series');
blogCheck(str_contains($dom->evaluate('string(//h1)'), 'Tipy'), 'Série se zaměnila po přeřazení blogů.');

$filters = ['kat' => '2', 'tag' => 'vylet', 'q' => 'Vlak', 'archiv' => '2024-02'];
$dom = blogPage($filters);
blogCheck($dom->evaluate('count(//form[@role="search"]//input[@name="tag" and @value="vylet"])') === 1.0, 'Hledání ztratilo štítek.');
blogCheck($dom->evaluate('boolean(//a[contains(.,"Číst článek: Vlak 200%")])'), 'Odkaz pro čtečku nemá titulek.');
blogCheck(blogLink($dom, 'contains(.,"únor 2024 (2)")') === '/demo/blog/archiv/2024/02?kat=2&tag=vylet&q=Vlak', 'Počty nebo odkazy archivu.');
blogCheck(!$dom->evaluate('boolean(//a[contains(.,"leden 2024")])'), 'Archiv počítá články bez štítku.');
blogCheck(blogLink($dom, '.="Všechny štítky"') === '/demo/blog/kategorie/tipy?q=Vlak&archiv=2024-02', 'Odebrání samotného štítku.');
blogCheck(blogLink($dom, '.="Všechny kategorie"') === '/demo/blog/stitky/vylet?q=Vlak&archiv=2024-02', 'Odebrání samotné kategorie.');
$next = blogLink($dom, 'contains(@href,"strana=2")');
blogCheck(str_starts_with($next, '/demo/blog/kategorie/tipy?'), 'Stránkování nemá kategorii.');
parse_str((string)parse_url($next, PHP_URL_QUERY), $params);
blogCheck(($params['tag'] ?? '') === 'vylet' && ($params['archiv'] ?? '') === '2024-02' && ($params['q'] ?? '') === 'Vlak', 'Stránkování ztratilo filtry.');
$nextDom = blogPage(['category_slug' => 'tipy'] + $params);
blogCheck($nextDom->evaluate('boolean(//article//a[.="Vlak 100%"])'), 'Chybná druhá strana.');
blogPage(['q' => '%']);
blogCheck($response['view_data']['pages'] === 2, 'Procento musí hledat doslovně.');
foreach ([['bad'], str_repeat('ž', 201)] as $invalid) {
    $dom = blogPage(['q' => $invalid]);
    blogCheck($dom->evaluate('boolean(//input[@id="blog-search-q" and @aria-invalid="true" and @aria-describedby="blog-search-error"])')
        && !$dom->evaluate('boolean(//article)'), 'Neplatné hledání vrátilo články nebo nepopsalo chybu.');
}
foreach ([['blog_id' => [1]], ['blog_id' => 44], ['kat' => 1], ['tag' => ['x']], ['archiv' => '2025-14'], ['category_slug' => 'tipy/']] as $query) {
    try {
        blogPage($query);
        throw new RuntimeException('Neplatná adresa zobrazila obsah.');
    } catch (BlogResponse $e) {
        blogCheck($e->getCode() === 404, 'Chybí veřejná 404.');
    }
}

foreach (['blog_category' => ['/demo/jiny/kategorie/tipy', '/demo/blog/kategorie/tipy'],
    'blog_series' => ['/demo/blog/series.php?slug=tipy'], 'blog_tag' => ['/demo/blog/stitky/vylet']] as $type => $links) {
    $dom = blogPage(['type' => $type, 'q' => 'Tipy'], 'search');
    blogCheck($dom->evaluate('count(//h3/a)') === (float)count($links), 'Skryté, prázdné nebo duplicitní cíle: ' . $type);
    foreach ($links as $url) {
        $context = str_contains($url, '/jiny/') ? 'První' : 'Magazín';
        blogCheck($dom->evaluate("boolean(//h3/a[@href='$url' and contains(@aria-label,'$context')])"), 'Nesprávný cíl nebo chybějící kontext: ' . $url);
    }
}
$enabled = false;
$dom = blogPage(['type' => 'blog_tag', 'q' => 'Tipy'], 'search');
blogCheck(!$dom->evaluate('boolean(//option[starts-with(@value,"blog")] | //h3/a)'), 'Vypnutý modul v hledání.');
echo "OK: Blog, kombinované filtry, archiv, série a veřejné vyhledávání.\n";
