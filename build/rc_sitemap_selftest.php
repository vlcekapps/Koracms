<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const BASE_URL = '/kora';
require_once __DIR__ . '/test_sqlite.php';
require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/mail.php';
require_once dirname(__DIR__) . '/lib/ui.php';
require_once dirname(__DIR__) . '/lib/recipes.php';
require_once dirname(__DIR__) . '/lib/appmarket.php';

function sitemapCheck(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function db_connect(): PDO
{
    return $GLOBALS['fixture'];
}

function isModuleEnabled(string $module): bool
{
    return in_array($module, $GLOBALS['modules'], true);
}

function getSetting(string $key, string $default = ''): string
{
    return $key === 'site_url' ? 'https://example.test' : $default;
}

function normalizeUserRole(?string $role): string
{
    return $role === 'admin' ? 'admin' : 'public';
}

function internalRedirectTarget(string $target, string $default = ''): string
{
    return str_starts_with($target, BASE_URL . '/') ? $target : $default;
}

function h(?string $s): string
{
    return htmlspecialchars($s ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function requireReadOnlyHttpMethod(): bool
{
    return false;
}

function sendReadOnlyContentHeaders(string $type, bool $head): void
{
    sitemapCheck(!$head && $type === 'application/xml; charset=UTF-8', 'Chybný typ mapy.');
}

/** @param array<string, mixed> $context */
function koraLog(string $level, string $message, array $context): void
{
    throw new RuntimeException($message . ': ' . $context['section'], 0, $context['exception']);
}

function renderSitemapFixture(): string
{
    // Skutečný vstupní soubor, ale bez přístupu k aplikačnímu db.php a config.php.
    $dir = sys_get_temp_dir() . '/kora-sitemap-' . bin2hex(random_bytes(12));
    sitemapCheck(mkdir($dir, 0700), 'Nelze vytvořit dočasnou složku.');
    ob_start();
    try {
        sitemapCheck(touch($dir . '/db.php') && copy(dirname(__DIR__) . '/sitemap.php', $dir . '/sitemap.php'),
            'Nelze připravit izolovanou mapu.');
        require $dir . '/sitemap.php';
        return (string)ob_get_contents();
    } finally {
        ob_end_clean();
        foreach (['sitemap.php', 'db.php'] as $file) {
            if (is_file($dir . '/' . $file)) {
                unlink($dir . '/' . $file);
            }
        }
        rmdir($dir);
    }
}

// Každý požadavek má vlastní funkce vstupního souboru i mezipaměť blogů.
$scenario = $argv[1] ?? '';
if ($scenario === '') {
    foreach (['no-blog-tables', 'disabled', 'default', 'reordered'] as $case) {
        $process = proc_open([PHP_BINARY, __FILE__, $case], [1 => STDOUT, 2 => STDERR], $pipes);
        sitemapCheck(is_resource($process) && proc_close($process) === 0, 'Selhal scénář: ' . $case);
    }
    echo "Veřejná mapa webu: OK (chybějící tabulky, vypnuté moduly, výchozí a změněné pořadí blogů).\n";
    exit;
}

$modules = in_array($scenario, ['default', 'reordered'], true) ? ['blog', 'recipes', 'appmarket', 'forms'] : [];
$fixture = new KoraTestSqlite('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_STRINGIFY_FETCHES => getenv('KORA_RC_STRINGIFY_FETCHES') === '1',
]);
$fixture->createFunction('NOW', static fn (): string => '2026-03-01 10:00:00');
$fixture->createFunction('GREATEST', static fn (string $a, string $b): string => max($a, $b));
$fixture->createFunction('DATE_FORMAT', static fn (string $value, string $format): string => substr($value, 0, 7));
$fixture->createFunction('REGEXP', static fn (string $pattern, string $value): int => (int)preg_match('/' . $pattern . '/', $value));
$fixture->exec(<<<'SQL'
CREATE TABLE cms_pages (id INTEGER, blog_id INTEGER, slug TEXT, status TEXT DEFAULT 'published',
    is_published INTEGER DEFAULT 1, deleted_at TEXT, publish_at TEXT, unpublish_at TEXT, nav_order INTEGER,
    title TEXT, created_at TEXT DEFAULT '2025-01-02', updated_at TEXT);
INSERT INTO cms_pages (id, blog_id, slug) VALUES
    (1,NULL,'uvod'), (2,1,'uvod'), (3,2,'uvod'), (4,99,'sirotek'), (5,NULL,''), (6,3,'bez-blogu');
INSERT INTO cms_pages (slug, is_published) VALUES ('skryta',0);
INSERT INTO cms_pages (slug, updated_at) VALUES ('historie','0000-00-00 00:00:00');
CREATE TABLE cms_users (id INTEGER, author_slug TEXT, author_public_enabled INTEGER, is_confirmed INTEGER,
    role TEXT, is_superadmin INTEGER, created_at TEXT, updated_at TEXT);
INSERT INTO cms_users VALUES (1,'autor',1,1,'admin',0,NOW(),NULL), (2,'nepotvrzeny',1,0,'admin',0,NOW(),NULL),
    (3,'soukromy',0,1,'admin',0,NOW(),NULL), (4,'ctenar',1,1,'public',0,NOW(),NULL);
CREATE TABLE cms_forms (id INTEGER, slug TEXT, is_active INTEGER, updated_at TEXT, created_at TEXT);
INSERT INTO cms_forms VALUES (1,'dotaz',1,NULL,NOW()), (2,'neaktivni',0,NULL,NOW());
SQL);

$expected = ['/', '/page.php?slug=uvod', '/page.php?slug=historie', '/authors/', '/author/autor'];
if ($scenario !== 'no-blog-tables') {
    $fixture->exec(<<<'SQL'
CREATE TABLE cms_blogs (id INTEGER, name TEXT, slug TEXT, sort_order INTEGER);
INSERT INTO cms_blogs VALUES (1,'Blog','blog',1), (2,'Deník','denik',2), (3,'Bez adresy','',3), (4,'Nula','0',4);
CREATE TABLE cms_articles (id INTEGER, blog_id INTEGER, category_id INTEGER, slug TEXT, status TEXT DEFAULT 'published',
    deleted_at TEXT, publish_at TEXT, unpublish_at TEXT, created_at TEXT DEFAULT '2025-11-02', updated_at TEXT);
INSERT INTO cms_articles (id, blog_id, category_id, slug, publish_at) VALUES
    (1,1,1,'stejny',NULL), (2,2,3,'stejny',NOW()), (3,99,1,'sirotek',NULL), (4,3,4,'bez-blogu',NULL),
    (5,4,NULL,'nula',NULL), (6,1,NULL,'',NULL);
CREATE TABLE cms_categories (id INTEGER, name TEXT, slug TEXT, blog_id INTEGER, parent_id INTEGER, created_at TEXT, updated_at TEXT);
INSERT INTO cms_categories VALUES (1,'Tipy','tipy',1,NULL,NOW(),NULL), (2,'Tipy','tipy',2,NULL,NOW(),NULL),
    (3,'Knihy','knihy',2,2,NOW(),NULL), (4,'Chyba','chyba',3,NULL,NOW(),NULL), (5,'Skryté','skryte',1,NULL,NOW(),NULL);
CREATE TABLE cms_tags AS SELECT * FROM cms_categories;
CREATE TABLE cms_article_tags (article_id INTEGER, tag_id INTEGER);
INSERT INTO cms_article_tags VALUES (1,1), (2,2), (1,3), (4,4);
CREATE TABLE cms_blog_series (id INTEGER, slug TEXT, blog_id INTEGER, is_active INTEGER, title TEXT,
    sort_order INTEGER, created_at TEXT, updated_at TEXT);
INSERT INTO cms_blog_series (id,slug,blog_id,is_active,created_at) VALUES
    (1,'cteni',1,1,NOW()), (2,'cteni',2,1,NOW()), (3,'cizi',1,1,NOW()), (4,'skryte',1,1,NOW()),
    (5,'neaktivni',1,0,NOW()), (6,'',1,1,NOW());
CREATE TABLE cms_blog_series_items (series_id INTEGER, article_id INTEGER);
INSERT INTO cms_blog_series_items VALUES (1,1), (2,2), (3,2), (5,1), (6,1);
CREATE TABLE cms_recipe_categories (id INTEGER, slug TEXT, name TEXT, is_active INTEGER, sort_order INTEGER,
    created_at TEXT, updated_at TEXT);
INSERT INTO cms_recipe_categories VALUES (1,'kora',NULL,1,1,NOW(),NULL), (2,'skryta',NULL,0,2,NOW(),NULL);
CREATE TABLE cms_recipes (id INTEGER, slug TEXT, category_id INTEGER, status TEXT, created_at TEXT,
    updated_at TEXT, publish_at TEXT, deleted_at TEXT);
INSERT INTO cms_recipes VALUES (1,'kora-kolace',1,'published',NOW(),NULL,NULL,NULL),
    (2,'skryty',2,'published',NOW(),NULL,NULL,NULL), (3,'koncept',1,'draft',NOW(),NULL,NULL,NULL);
CREATE TABLE cms_appmarket_apps (id INTEGER, slug TEXT, status TEXT, name TEXT, sort_order INTEGER,
    is_featured INTEGER, created_at TEXT, updated_at TEXT, published_at TEXT);
INSERT INTO cms_appmarket_apps (id,slug,status) VALUES (1,'kora','published'), (2,'bez-verze','published'), (3,'koncept','draft');
CREATE TABLE cms_appmarket_certificates (id INTEGER, app_id INTEGER, is_active INTEGER, fingerprint_sha256 TEXT);
CREATE TABLE cms_appmarket_releases (id INTEGER, app_id INTEGER, version_code INTEGER, status TEXT,
    metadata_source TEXT DEFAULT 'manual', file_storage_name TEXT DEFAULT 'soubor', file_size INTEGER DEFAULT 1,
    file_sha256 TEXT DEFAULT 'hash', apk_storage_name TEXT, apk_size INTEGER, apk_sha256 TEXT,
    certificate_id INTEGER, certificate_fingerprint_sha256 TEXT, created_at TEXT, updated_at TEXT, published_at TEXT);
INSERT INTO cms_appmarket_releases (app_id,version_code,status) VALUES (1,7,'published'), (1,8,'withdrawn'),
    (2,1,'draft'), (3,1,'published');
SQL);
    foreach (['draft', 'pending', 'future', 'expired', 'trash'] as $index => $state) {
        $id = $index + 10;
        $params = [$id, $state, in_array($state, ['draft', 'pending'], true) ? $state : 'published',
            $state === 'future' ? '2026-03-01 10:00:01' : null,
            $state === 'expired' ? '2026-03-01 10:00:00' : null,
            $state === 'trash' ? '2025-01-01' : null];
        $fixture->prepare("INSERT INTO cms_articles (id,slug,status,publish_at,unpublish_at,deleted_at,blog_id,category_id,created_at)
            VALUES (?,?,?,?,?,?,1,5,'2024-01-01')")->execute($params);
        $fixture->prepare('INSERT INTO cms_pages (id,slug,status,publish_at,unpublish_at,deleted_at) VALUES (?,?,?,?,?,?)')->execute($params);
        $fixture->prepare('INSERT INTO cms_article_tags VALUES (?,5)')->execute([$id]);
        $fixture->prepare('INSERT INTO cms_blog_series_items VALUES (4,?)')->execute([$id]);
    }
    if ($scenario === 'reordered') {
        $fixture->exec('UPDATE cms_blogs SET sort_order = 0 WHERE id = 2');
    }
}
if ($modules !== []) {
    $expected = array_merge($expected, [
        $scenario === 'reordered' ? '/blog/index.php?blog_id=1' : '/blog/index.php',
        $scenario === 'reordered' ? '/blog/series.php?slug=cteni&blog_id=1' : '/blog/series.php?slug=cteni',
        '/blog/stranka/uvod', '/blog/stejny', '/blog/kategorie/tipy', '/blog/stitky/tipy', '/blog/archiv/2025/11',
        '/denik/', '/denik/stranka/uvod', '/denik/stejny', '/denik/serie/cteni', '/denik/kategorie/tipy',
        '/denik/kategorie/knihy', '/denik/stitky/tipy', '/denik/archiv/2026/03',
        '/0/', '/0/nula', '/0/archiv/2025/11',
        '/recipes/', '/recipes/kategorie/kora', '/recipes/kora-kolace',
        '/aplikace', '/aplikace/kora', '/aplikace/kora/verze/7', '/forms/dotaz',
    ]);
}

$document = new DOMDocument();
sitemapCheck($document->loadXML(renderSitemapFixture(), LIBXML_NONET), 'Neplatné XML.');
$xpath = new DOMXPath($document);
$xpath->registerNamespace('sm', 'http://www.sitemaps.org/schemas/sitemap/0.9');
$urls = $xpath->query('/sm:urlset/sm:url');
if ($urls === false) {
    throw new RuntimeException('Nelze načíst položky mapy.');
}
$actual = [];
foreach ($urls as $url) {
    $location = (string)$xpath->evaluate('string(sm:loc)', $url);
    $base = 'https://example.test/kora';
    sitemapCheck(str_starts_with($location, $base . '/'), 'Chybný základ: ' . $location);
    $path = substr($location, strlen($base));
    $actual[] = $path;
    if ($path === '/page.php?slug=historie') {
        sitemapCheck(!$xpath->evaluate('boolean(sm:lastmod)', $url), 'Nulové datum změny má být vynecháno.');
    } elseif ($path === '/page.php?slug=uvod') {
        sitemapCheck($xpath->evaluate('string(sm:lastmod)', $url) === '2025-01-02', 'Chybí datum vytvoření stránky.');
    }
}
sort($actual);
sort($expected);
sitemapCheck($actual === $expected, $scenario . ': nesprávné nebo duplicitní adresy. Chybí: '
    . implode(', ', array_diff($expected, $actual)) . '; navíc: ' . implode(', ', array_diff($actual, $expected)));
