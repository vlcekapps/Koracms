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

function db_connect(): PDO
{
    return $GLOBALS['fixture'];
}

function getSetting(string $key, string $default = ''): string
{
    return $GLOBALS['settings'][$key] ?? $default;
}

function isModuleEnabled(string $module): bool
{
    return in_array($module, $GLOBALS['modules'], true);
}

function requireReadOnlyHttpMethod(): bool
{
    return false;
}

function checkMaintenanceMode(string $format): void
{
}

function sendContentTypeNoSniffHeaders(string $type): void
{
    checkFeed($type === 'application/rss+xml; charset=UTF-8', 'Typ odpovědi RSS');
}

function sendReadOnlyNotFoundResponse(string $message, bool $head): void
{
    throw new RuntimeException($message, 404);
}

function internalRedirectTarget(string $target): string
{
    throw new RuntimeException($target, 301);
}

function checkFeed(bool $ok, string $label): void
{
    $GLOBALS['checks']++;
    if (!$ok) {
        throw new RuntimeException($label);
    }
}

function readFeed(array $query = []): SimpleXMLElement
{
    $_GET = $query;
    ob_start();
    try {
        require $GLOBALS['dir'] . '/feed.php';
        $xml = simplexml_load_string((string)ob_get_contents(), SimpleXMLElement::class, LIBXML_NONET);
        checkFeed($xml !== false && $xml->getName() === 'rss' && (string)$xml['version'] === '2.0', 'Neplatné RSS');
        $self = $xml->channel->children('http://www.w3.org/2005/Atom')->link;
        checkFeed(count($self) === 1 && (string)$self->attributes()->rel === 'self'
            && (string)$self->attributes()->type === 'application/rss+xml'
            && str_starts_with((string)$self->attributes()->href, 'https://example.test/kora/feed.php'), 'Odkaz Atom na RSS');
        return $xml->channel;
    } finally {
        ob_end_clean();
    }
}

$checks = 0;
$settings = ['site_name' => 'Čtení & zprávy', 'site_url' => 'https://example.test'];
$modules = ['blog', 'news'];
$fixture = new KoraTestSqlite('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_STRINGIFY_FETCHES => getenv('KORA_RC_STRINGIFY_FETCHES') === '1',
]);
date_default_timezone_set('Pacific/Kiritimati');
$fixture->createFunction('NOW', static fn (): string => '2026-03-01 10:00:00');
$fixture->createFunction('UNIX_TIMESTAMP', static function (?string $value): ?int {
    return $value === null || $value === '0000-00-00 00:00:00' ? null : (new DateTimeImmutable($value, new DateTimeZone('Europe/Prague')))->getTimestamp();
});
$fixture->exec(<<<'SQL'
CREATE TABLE cms_blogs (id INTEGER, name TEXT, slug TEXT, sort_order INTEGER, feed_item_limit INTEGER, rss_subtitle TEXT);
INSERT INTO cms_blogs VALUES (1,'První','blog',1,20,''), (2,'Druhý','druhy',2,1,'Tipy & triky');
CREATE TABLE cms_blog_slug_redirects (id INTEGER, blog_id INTEGER, old_slug TEXT);
INSERT INTO cms_blog_slug_redirects VALUES (1,2,'stary');
CREATE TABLE cms_categories (id INTEGER, name TEXT, slug TEXT, blog_id INTEGER, parent_id INTEGER,
    description TEXT, meta_title TEXT, meta_description TEXT);
INSERT INTO cms_categories VALUES (1,'Čtení','cteni',1,NULL,'','',''), (2,'Čtení','cteni',2,NULL,'','',''),
    (3,'Knihy','knihy',2,2,'','',''), (4,'Jiný blog','jiny',1,2,'','','');
CREATE TABLE cms_tags AS SELECT * FROM cms_categories WHERE id IN (1,2);
CREATE TABLE cms_article_tags (article_id INTEGER, tag_id INTEGER);
INSERT INTO cms_article_tags VALUES (1,1),(2,2);
CREATE TABLE cms_articles (id INTEGER, blog_id INTEGER, category_id INTEGER, title TEXT, slug TEXT, perex TEXT, content TEXT,
    created_at TEXT, publish_at TEXT, unpublish_at TEXT, deleted_at TEXT, status TEXT);
INSERT INTO cms_articles VALUES
    (1,1,1,'První článek','stejny','Perex','','2026-02-20 12:00:00',NULL,NULL,NULL,'published'),
    (2,2,3,'Kniha & čaj','stejny','','<p>Úvod.</p><p>Druhý<br>řádek.</p>','2025-01-01 12:00:00','2026-02-28 15:00:00',NULL,NULL,'published'),
    (3,2,4,'Starší','starsi','','','2026-02-01 12:00:00',NULL,NULL,NULL,'published'),
    (4,99,NULL,'Bez blogu','sirotek','','',NOW(),NULL,NULL,NULL,'published');
CREATE TABLE cms_news (id INTEGER, title TEXT, slug TEXT, content TEXT, created_at TEXT, publish_at TEXT,
    unpublish_at TEXT, deleted_at TEXT, status TEXT);
INSERT INTO cms_news VALUES (1,'','novinka','<p>Právě</p><p>vyšlo</p>','2024-01-01 12:00:00',NOW(),NULL,NULL,'published');
SQL);
foreach (['draft', 'pending', 'future', 'expired', 'trash'] as $case) {
    $state = [
        $case === 'future' ? '2026-03-01 10:00:01' : null,
        $case === 'expired' ? '2026-03-01 10:00:00' : null,
        $case === 'trash' ? '2026-02-01 00:00:00' : null,
        in_array($case, ['draft', 'pending'], true) ? $case : 'published',
    ];
    $fixture->prepare("INSERT INTO cms_articles VALUES (9,2,3,'Skrytý','skryty','','',NOW(),?,?,?,?)")->execute($state);
    $fixture->prepare("INSERT INTO cms_news VALUES (9,'Skrytá','skryta','',NOW(),?,?,?,?)")->execute($state);
}

// Spouštíme skutečný vstupní soubor, ale nikdy produkční db.php ani config.php.
$dir = sys_get_temp_dir() . '/kora-feed-' . bin2hex(random_bytes(12));
if (!mkdir($dir, 0700)) {
    throw new RuntimeException('Nelze vytvořit izolovanou složku RSS.');
}
try {
    if (!touch($dir . '/db.php') || !copy(dirname(__DIR__) . '/feed.php', $dir . '/feed.php')
        || !mkdir($dir . '/lib', 0700) || !copy(dirname(__DIR__) . '/lib/Parsedown.php', $dir . '/lib/Parsedown.php')) {
        throw new RuntimeException('Nelze připravit kopii RSS.');
    }
    $base = 'https://example.test/kora';
    $main = readFeed(['preview' => 'tajny-token']);
    checkFeed((string)$main->children('http://www.w3.org/2005/Atom')->link->attributes()->href === $base . '/feed.php'
        && !str_contains((string)$main->asXML(), 'tajny-token'), 'Odkaz na odběr nepřebírá náhled ani další parametry');
    checkFeed(count($main->item) === 4, 'Hlavní odběr má obsahovat jen veřejné položky existujících blogů a novinek.');
    checkFeed((string)$main->title === 'Čtení & zprávy' && (string)$main->language === 'cs', 'Název a jazyk webu');
    checkFeed((string)$main->item[0]->title === 'Právě vyšlo' && (string)$main->item[0]->link === $base . '/news/novinka', 'Naplánovaná novinka a její titulek');
    checkFeed((string)$main->item[0]->pubDate === 'Sun, 01 Mar 2026 09:00:00 +0000', 'Čas vydání novinky podle databáze');
    checkFeed((string)$main->item[1]->pubDate === 'Sat, 28 Feb 2026 14:00:00 +0000', 'Čas vydání článku podle databáze');
    checkFeed((string)$main->item[2]->link === $base . '/blog/stejny' && (string)$main->item[2]->description === 'Perex', 'Článek prvního blogu');
    $fixture->exec("UPDATE cms_articles SET publish_at='2025-01-01 12:00:00' WHERE id=1");
    checkFeed((string)readFeed()->item[2]->pubDate === (string)$main->item[2]->pubDate,
        'Starší plán nesmí změnit řazení nebo datum vytvořeného článku.');
    $fixture->exec("UPDATE cms_articles SET publish_at=NULL WHERE id=1");
    $blog = ['blog' => 'druhy'];
    foreach (['' => 'Druhý', 'category' => 'Kategorie Čtení', 'tag' => 'Štítek #Čtení'] as $filter => $label) {
        if ($filter === 'category') {
            $fixture->exec('UPDATE cms_blogs SET feed_item_limit = 20 WHERE id = 2');
            clearBlogCache();
            checkFeed(count(readFeed($blog)->item) === 2, 'Oba články bez filtru při zvýšeném limitu');
        }
        $channel = readFeed($blog + ($filter === '' ? [] : [$filter => 'cteni']));
        $self = $channel->children('http://www.w3.org/2005/Atom')->link;
        checkFeed((string)$self->attributes()->href === $base . '/feed.php?blog=druhy' . ($filter === '' ? '' : '&' . $filter . '=cteni'), 'Adresa odběru ' . $label);
        $path = ['' => '/', 'category' => '/kategorie/cteni', 'tag' => '/stitky/cteni'][$filter];
        checkFeed((string)$channel->link === $base . '/druhy' . $path, 'Odkaz na odpovídající výpis ' . $label);
        checkFeed(str_starts_with((string)$channel->title, $label) && (string)$channel->description === 'Tipy & triky', 'Popis odběru ' . $label);
        checkFeed(count($channel->item) === 1 && (string)$channel->item->title === 'Kniha & čaj', 'Rozsah a limit odběru ' . $label);
        checkFeed((string)$channel->item->link === $base . '/druhy/stejny' && (string)$channel->item->guid === (string)$channel->item->link, 'Odkaz a GUID druhého blogu');
        checkFeed((string)$channel->item->description === 'Úvod. Druhý řádek.', 'Oddělení textu odstavců');
    }
    for ($i = 1; $i <= 20; $i++) {
        $fixture->prepare("INSERT INTO cms_news VALUES (?, 'Z archivu', ?, '', '2025-12-01 10:00:00', NULL, NULL, NULL, 'published')")
            ->execute([$i + 10, 'archiv-' . $i]);
    }
    foreach ([$blog + ['category' => 'jiny'], $blog + ['tag' => ' '], $blog + ['category' => 'cteni', 'tag' => 'cteni'],
        ['blog' => ' '], ['category' => ''], ['blog' => []], ['tag' => 'cteni'], $blog] as $invalid) {
        $modules = $invalid === $blog ? ['news'] : ['blog', 'news'];
        try {
            readFeed($invalid);
            throw new RuntimeException('Chybné zadání rozšířilo odběr.');
        } catch (RuntimeException $error) {
            checkFeed($error->getCode() === 404, 'Neplatný odběr musí vrátit 404.');
        }
    }
    $modules = ['news'];
    $news = readFeed();
    checkFeed(count($news->item) === 20 && (string)$news->item[0]->title === 'Právě vyšlo', 'Výběr podle vydání ještě před limitem');
    $modules = ['blog'];
    try {
        readFeed(['blog' => 'stary', 'category' => 'cteni']);
        throw new RuntimeException('Chybí přesměrování.');
    } catch (RuntimeException $error) {
        checkFeed($error->getCode() === 301 && $error->getMessage() === '/kora/feed.php?blog=druhy&category=cteni', 'Kontrola cíle staré adresy s filtrem');
    }
    $fixture->exec("UPDATE cms_articles SET created_at = '0000-00-00 00:00:00', title = ' ' WHERE id = 1");
    $legacy = readFeed(['blog' => 'blog']);
    checkFeed(!isset($legacy->item->pubDate), 'Neplatné datum nesmí vytvořit falešný čas vydání.');
    checkFeed((string)$legacy->item->title === 'Článek č. 1', 'Neprázdný název odkazu u historického článku');

    $fixture->exec(<<<'SQL'
UPDATE cms_blogs SET sort_order = 3, name = '', feed_item_limit = 1 WHERE id = 1;
UPDATE cms_categories SET name = '', description = '<p>O knihách</p><p>a čaji.</p>' WHERE id = 1;
UPDATE cms_tags SET name = '' WHERE id = 1;
UPDATE cms_articles SET slug = NULL, perex = '<p>&nbsp;</p>', content = '<p>Čte<strong>ní</strong></p><p>pro všechny</p>' WHERE id = 1;
INSERT INTO cms_blogs VALUES (3,'Kolize','news',4,1,''), (4,'Poškozený','spatny/blog',5,1,'');
INSERT INTO cms_blog_slug_redirects VALUES (2,4,'byvaly');
INSERT INTO cms_articles VALUES
    (10,1,1,'Vadný odkaz','!!!','','',NOW(),NULL,NULL,NULL,'published'),
    (11,1,1,'Jiný cíl','stejny/','','',NOW(),NULL,NULL,NULL,'published'),
    (12,3,1,'Kolize','novinka','','',NOW(),NULL,NULL,NULL,'published'),
    (13,4,1,'Bez cesty','clanek','','',NOW(),NULL,NULL,NULL,'published');
SQL);
    clearBlogCache();
    $first = ['blog' => 'blog'];
    $reordered = readFeed($first);
    checkFeed((string)$reordered->link === $base . '/blog/index.php?blog_id=1', 'Odkaz při změně výchozího blogu');
    checkFeed((string)$reordered->title === 'blog – Čtení & zprávy', 'Chybějící jméno blogu nahrazuje jeho slug');
    checkFeed(count($reordered->item) === 1 && (string)$reordered->item->link === $base . '/blog/article.php?id=1'
        && (string)$reordered->item->guid === (string)$reordered->item->link
        && (string)$reordered->item->guid['isPermaLink'] === 'true', 'Vadné slugy nevytlačí dostupný článek bez slugu');
    checkFeed((string)$reordered->item->description === 'Čtení pro všechny', 'Prázdný perex a zvýraznění uvnitř slova');
    checkFeed(count(readFeed()->item) === 3, 'Hlavní kanál bez neplatných tras a kolizí blogů');
    $category = readFeed($first + ['category' => 'cteni']);
    checkFeed((string)$category->title === 'Kategorie cteni – blog' && (string)$category->description === 'O knihách a čaji.', 'Neúplná kategorie');
    $tag = readFeed($first + ['tag' => 'cteni']);
    checkFeed((string)$tag->title === 'Štítek #cteni – blog' && (string)$tag->description === (string)$tag->title, 'Popis odpovídá štítku bez jména');
    foreach ([['blog' => 'news'], ['blog' => 'spatny/blog'], ['blog' => 'byvaly'], ['blog' => 'stary', 'tag' => 'chybi']] as $invalid) {
        try {
            readFeed($invalid);
            throw new RuntimeException('Nedostupná trasa blogu.');
        } catch (RuntimeException $error) {
            checkFeed($error->getCode() === 404, 'Neplatný cíl nesmí vést na jiný kanál ani na trvalé přesměrování.');
        }
    }

    $modules = ['news'];
    $fixture->exec(<<<'SQL'
UPDATE cms_news SET content = '<style>tajne</style><script>tajne</script>

**Čteme** [zprávy](https://example.test/?preview=tajne) [audio src="tajne"]tajne[/audio] dnes.' WHERE id = 1;
INSERT INTO cms_news VALUES (50,'Vadná','novinka/','',NOW(),NULL,NULL,NULL,'published'),
    (51,'',NULL,'',NULL,NULL,NULL,NULL,'published');
SQL);
    $news = readFeed();
    checkFeed(count($news->item) === 20 && (string)$news->item[0]->title === 'Čteme zprávy dnes.'
        && (string)$news->item[0]->description === 'Čteme zprávy dnes.'
        && !str_contains((string)$news->asXML(), 'tajne'), 'Titulek ani výpis nečtou skripty, cíle Markdown odkazů či parametry přehrávače');
    $fixture->exec('DELETE FROM cms_news WHERE id BETWEEN 11 AND 30');
    $settings['site_name'] = "\u{00A0}";
    $news = readFeed();
    checkFeed((string)$news->title === 'Kora CMS' && (string)$news->description === 'Kora CMS', 'Název webu nesmí tvořit pouze mezery');
    checkFeed((string)$news->item[1]->title === 'Novinka č. 51' && (string)$news->item[1]->link === $base . '/news/article.php?id=51'
        && !isset($news->item[1]->pubDate) && !isset($news->item[1]->description), 'Rozlišitelná novinka bez obsahu, slugu a data');
    $fixture->prepare('UPDATE cms_news SET title = ?, content = ? WHERE id = 1')->execute([
        "Příliš\x01žluťoučký & kůň ]]>",
        '<p>A &amp; B: &lt;img src="https://example.test/mereni"&gt;</p><p>Dále</p>',
    ]);
    $escaped = readFeed()->item[0];
    checkFeed((string)$escaped->title === 'Příliš žluťoučký & kůň ]]>', 'Řídicí znak ani konec CDATA nerozbije český titul');
    $readerHtml = (string)$escaped->description;
    checkFeed(!str_contains($readerHtml, '<img') && html_entity_decode($readerHtml, ENT_QUOTES | ENT_HTML5, 'UTF-8')
        === 'A & B: <img src="https://example.test/mereni"> Dále', 'Doslovná ukázka HTML nesmí v popisu načítat obrázek');
    $modules = [];
    checkFeed(count(readFeed()->item) === 0, 'Prázdný odběr bez modulů');
    echo "RSS OK ($checks kontrol)" . PHP_EOL;
} finally {
    foreach (['feed.php', 'db.php', 'lib/Parsedown.php'] as $file) {
        if (is_file($dir . '/' . $file)) {
            unlink($dir . '/' . $file);
        }
    }
    if (is_dir($dir . '/lib')) {
        rmdir($dir . '/lib');
    }
    rmdir($dir);
}
