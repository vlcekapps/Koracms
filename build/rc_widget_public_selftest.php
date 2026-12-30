<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/test_sqlite.php';
require_once __DIR__ . '/../lib/definitions.php';
require_once __DIR__ . '/../lib/presentation.php';
require_once __DIR__ . '/../lib/filedownloads.php';
require_once __DIR__ . '/../lib/gallery.php';
require_once __DIR__ . '/../lib/content.php';
require_once __DIR__ . '/../lib/widgets.php';

const BASE_URL = '/web';

// Bez db.php, auth.php, session, souborových příloh a síťových požadavků.
function db_connect(): PDO
{
    return $GLOBALS['widgetDb'];
}

function isModuleEnabled(string $key): bool
{
    return $key !== ($GLOBALS['disabledModule'] ?? '');
}

function getSetting(string $key, string $fallback = ''): string
{
    return $GLOBALS['widgetConfig'][$key] ?? $fallback;
}

function h(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function siteUrl(string $path): string
{
    return 'https://example.test' . BASE_URL . $path;
}

function normalizeHttpExternalUrl(string $value): string
{
    if ($value !== '') {
        throw new LogicException('Test nepoužívá externí zdroje.');
    }
    return '';
}

function koraLog(string $level, string $message, array $context = []): void
{
    $GLOBALS['widgetFailures'][] = $context['operation'] ?? $message;
}

function checkWidget(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
    ++$GLOBALS['checks'];
}

/** @param array<string,mixed>|string $settings */
function fixtureWidget(string $type, array|string $settings = []): array
{
    static $id = 0;
    return ['id' => ++$id, 'widget_type' => $type, 'settings' => $settings, 'title' => '   '];
}

/** @param array<string,mixed> $widget */
function expectWidget(array $widget, ?string $path, string $name = ''): string
{
    $type = $widget['widget_type'];
    checkWidget(widgetInstanceAvailability($widget)['displayable'] === ($path !== null), "$type: dostupnost");
    $all = '';
    foreach (['homepage', 'sidebar', 'footer'] as $zone) {
        $html = renderWidget($widget, $zone);
        if ($path === null) {
            checkWidget($html === '', "$type: skrytý obsah v $zone");
            continue;
        }
        checkWidget(str_contains($html, 'href="' . BASE_URL . $path . '"'), "$type: cíl $path v $zone");
        checkWidget(!str_contains($html, 'Skryté'), "$type: neveřejná položka v $zone");
        $doc = new DOMDocument();
        $doc->loadHTML('<meta charset="utf-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $xpath = new DOMXPath($doc);
        $found = false;
        foreach ($xpath->query('//a') as $link) {
            checkWidget(trim($link->textContent) !== '', "$type: prázdný odkaz");
            if ($link->getAttribute('href') === BASE_URL . $path && str_contains($link->textContent, $name)) {
                $found = true;
            }
        }
        checkWidget($found, "$type: název odkazu $name v $zone");
        foreach ($xpath->query('//@aria-labelledby | //@aria-describedby') as $ref) {
            $targets = $xpath->query('//*[@id="' . $ref->nodeValue . '"]');
            checkWidget($targets->length === 1 && trim($targets->item(0)->textContent) !== '', "$type: vazba $ref->nodeValue");
        }
        $all .= $html;
    }
    return $all;
}

$checks = 0;
$widgetFailures = [];
$widgetConfig = ['board_public_label' => 'Vývěska'];
$widgetDb = new KoraTestSqlite('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_STRINGIFY_FETCHES => getenv('KORA_RC_STRINGIFY_FETCHES') === '1',
]);
$widgetDb->createFunction('NOW', static fn (): string => '2025-03-01 10:00:00', 0);
$widgetDb->createFunction('CURDATE', static fn (): string => '2025-03-01', 0);
$widgetDb->exec(<<<'SQL'
CREATE TABLE cms_blogs (id INTEGER, slug TEXT);
INSERT INTO cms_blogs VALUES (1,'denik'),(2,'prazdny'),(3,'');
CREATE TABLE cms_articles (id INTEGER, blog_id INTEGER, title TEXT, slug TEXT, status TEXT, deleted_at TEXT,
    publish_at TEXT, unpublish_at TEXT, created_at TEXT, perex TEXT, content TEXT, image_file TEXT, view_count INTEGER);
INSERT INTO cms_articles VALUES
    (1,1,'Den & noc','den','published',NULL,NOW(),NULL,NOW(),'A &amp; B','','../obrazek.jpg',2),
    (2,1,'Skryté','konec','published',NULL,NULL,NOW(),NOW(),'','','',15),
    (3,1,'Skryté','zitra','published',NULL,'2025-03-02',NULL,NOW(),'','','',20),
    (4,99,'Skryté','den','published',NULL,NULL,NULL,NOW(),'','','',50),
    (5,3,'Skryté','bez-blogu','published',NULL,NULL,NULL,NOW(),'','','',60);
CREATE TABLE cms_news (id INTEGER, title TEXT, slug TEXT, content TEXT, created_at TEXT, status TEXT,
    publish_at TEXT, unpublish_at TEXT, deleted_at TEXT);
INSERT INTO cms_news VALUES (1,' ','','<p>Nová &amp; další</p>',NOW(),'published',NULL,NULL,NULL),
    (2,'Skryté','x','',NOW(),'draft',NULL,NULL,NULL);
CREATE TABLE cms_forms (id INTEGER, title TEXT, slug TEXT, description TEXT, is_active INTEGER);
INSERT INTO cms_forms VALUES (1,'Dotaz & odpověď','dotaz','<p>O nás</p>',1),(2,'Skryté','x','',0);
CREATE TABLE cms_gallery_albums (id INTEGER, parent_id INTEGER, name TEXT, slug TEXT, status TEXT,
    deleted_at TEXT, is_published INTEGER);
INSERT INTO cms_gallery_albums VALUES (1,NULL,'Kořen','koren','published',NULL,1),(2,1,'Hory & les','hory','published',NULL,1);
CREATE TABLE cms_gallery_photos (id INTEGER, album_id INTEGER, filename TEXT, title TEXT, slug TEXT,
    alt_text TEXT, caption TEXT, deleted_at TEXT, status TEXT, is_published INTEGER);
INSERT INTO cms_gallery_photos VALUES (1,2,'','Vrchol','vrchol','Vysoká hora','',NULL,'published',1),
    (2,2,'','Skryté','x','','',NULL,'published',0);
CREATE TABLE cms_polls (id INTEGER, question TEXT, slug TEXT, status TEXT, start_date TEXT,
    end_date TEXT, created_at TEXT, deleted_at TEXT);
INSERT INTO cms_polls VALUES (1,'Kam dál?','kam','active',NOW(),NULL,NOW(),NULL),
    (2,'Skryté','x','active',NULL,NOW(),NOW(),NULL);
CREATE TABLE cms_places (id INTEGER, name TEXT, slug TEXT, locality TEXT, image_file TEXT,
    status TEXT, is_published INTEGER, deleted_at TEXT);
INSERT INTO cms_places VALUES (1,'Most','most','Praha','../foto.jpg','published',1,NULL),
    (2,'Skryté','x','','','published',1,NOW());
CREATE TABLE cms_downloads (id INTEGER, title TEXT, slug TEXT, download_type TEXT, excerpt TEXT, description TEXT,
    image_file TEXT, version_label TEXT, platform_label TEXT, release_date TEXT, filename TEXT, original_name TEXT,
    file_size INTEGER, external_url TEXT, is_featured INTEGER, download_count INTEGER, external_click_count INTEGER,
    status TEXT, is_published INTEGER, deleted_at TEXT, created_at TEXT);
INSERT INTO cms_downloads (id,title,slug,version_label,status,is_published,created_at) VALUES
    (1,'Nástroj','nastroj','2.1','published',1,NOW()),(2,'Skryté','x','','published',0,NOW());
CREATE TABLE cms_board_categories (id INTEGER, name TEXT);
CREATE TABLE cms_board (id INTEGER, title TEXT, slug TEXT, status TEXT, deleted_at TEXT, is_published INTEGER,
    posted_date TEXT, created_at TEXT, publish_at TEXT, unpublish_at TEXT, removal_date TEXT, is_pinned INTEGER,
    category_id INTEGER, board_type TEXT, excerpt TEXT, description TEXT, image_file TEXT, filename TEXT,
    original_name TEXT, file_size INTEGER, contact_name TEXT, contact_phone TEXT, contact_email TEXT);
INSERT INTO cms_board (id,title,slug,status,is_published,posted_date,created_at,removal_date,is_pinned) VALUES
    (1,'Oznámení','oznameni','published',1,CURDATE(),NOW(),CURDATE(),0),
    (2,'Skryté','x','published',1,'2025-01-01',NOW(),'2025-02-28',1);
CREATE TABLE cms_faq_categories (id INTEGER, name TEXT, slug TEXT);
CREATE TABLE cms_faqs (id INTEGER, question TEXT, slug TEXT, excerpt TEXT, answer TEXT, updated_at TEXT,
    created_at TEXT, category_id INTEGER, status TEXT, is_published INTEGER, deleted_at TEXT);
INSERT INTO cms_faqs VALUES (1,'Jak?','jak','','Ano',NOW(),NOW(),NULL,'published',1,NULL),
    (2,'Skryté','x','','',NOW(),NOW(),NULL,'pending',1,NULL);
CREATE TABLE cms_events (id INTEGER, title TEXT, slug TEXT, event_kind TEXT, excerpt TEXT, description TEXT,
    location TEXT, event_date TEXT, event_end TEXT, status TEXT, is_published INTEGER, deleted_at TEXT,
    publish_at TEXT, unpublish_at TEXT);
INSERT INTO cms_events (id,title,slug,event_date,event_end,status,is_published) VALUES
    (1,'Setkání','setkani','2025-02-28 08:00:00','2099-03-01 11:00:00','published',1),
    (2,'Skryté','x','2025-02-28 08:00:00',NULL,'published',1);
CREATE TABLE cms_podcast_shows (id INTEGER, slug TEXT, title TEXT, status TEXT, is_published INTEGER, deleted_at TEXT);
INSERT INTO cms_podcast_shows VALUES (1,'porad','Pořad','published',1,NULL),(2,'tajny','Skryté','draft',1,NULL);
CREATE TABLE cms_podcasts (id INTEGER, show_id INTEGER, title TEXT, slug TEXT, publish_at TEXT, created_at TEXT,
    episode_num INTEGER, status TEXT, deleted_at TEXT, audio_file TEXT);
INSERT INTO cms_podcasts VALUES (1,1,'Úvod','uvod',NULL,NOW(),1,'published',NULL,''),
    (2,2,'Skryté','x',NULL,NOW(),1,'published',NULL,'');
CREATE TABLE cms_widgets (id INTEGER, widget_type TEXT, zone TEXT, title TEXT, settings TEXT, is_active INTEGER, sort_order INTEGER);
INSERT INTO cms_widgets VALUES (1,'gallery_preview','footer','','{}',1,1),(2,'newsletter','footer','','{}',1,2);
SQL);

$latest = fixtureWidget('latest_articles', ['blog_id' => -1]);
$featured = fixtureWidget('featured_article', ['source' => 'blog']);
$current_blog = ['id' => 2];
expectWidget($latest, null);
$widgetDb->exec("UPDATE cms_articles SET created_at='2024-01-01' WHERE id=1");
$current_blog = ['id' => 1];
$html = expectWidget($latest, '/denik/den', 'Den & noc');
checkWidget(!str_contains($html, '<img') && !str_contains($html, '&amp;amp;'), 'Článek bez náhledu a dvojího kódování');
$widgetDb->exec("UPDATE cms_articles SET created_at=publish_at, publish_at=NULL WHERE id=1");
checkWidget($html === expectWidget($latest, '/denik/den', 'Den & noc'), 'Články: shodný widget před a po cronu');
unset($current_blog);
expectWidget($latest, '/denik/den');
$html = expectWidget($featured, '/denik/den', 'Den & noc');
checkWidget(str_contains(strip_tags($html), 'Číst článek: Den &amp; noc'), 'Kontext akce článku');
$widgetDb->exec('UPDATE cms_articles SET deleted_at=NOW() WHERE id=1');
expectWidget($latest, null);
expectWidget($featured, null);
expectWidget(fixtureWidget('latest_news'), '/news/article.php?id=1', 'Nová & další');
$widgetDb->exec("INSERT INTO cms_news VALUES (3,'Dnes','vadná adresa','','2024-01-01','published',NOW(),NULL,NULL)");
$newsWidget = fixtureWidget('latest_news', ['count' => 1]);
$scheduled = expectWidget($newsWidget, '/news/article.php?id=3', 'Dnes');
$widgetDb->exec("UPDATE cms_news SET created_at=publish_at, publish_at=NULL WHERE id=3");
checkWidget($scheduled === expectWidget($newsWidget, '/news/article.php?id=3', 'Dnes'), 'Novinky: shodný widget před a po cronu');
expectWidget(fixtureWidget('latest_faq'), '/faq/jak', 'Jak?');
$widgetDb->exec("UPDATE cms_faqs SET question=' ' WHERE id=1");
expectWidget(fixtureWidget('latest_faq'), '/faq/jak', 'Otázka č. 1');
expectWidget(fixtureWidget('upcoming_events'), '/events/setkani', 'Setkání');
expectWidget(fixtureWidget('board'), '/board/oznameni', 'Oznámení');
expectWidget(fixtureWidget('featured_article', ['source' => 'board']), '/board/oznameni', 'Zobrazit detail: Oznámení');
expectWidget(fixtureWidget('latest_podcast_episodes'), '/podcast/porad/uvod', 'Úvod');
expectWidget(fixtureWidget('latest_podcast_episodes', ['show_id' => 2]), null);
expectWidget(fixtureWidget('poll'), '/polls/kam', 'Hlasovat: Kam dál?');
$widgetDb->exec('UPDATE cms_polls SET end_date=NOW()');
expectWidget(fixtureWidget('featured_article', ['source' => 'poll']), null);
$formWidget = fixtureWidget('selected_form', ['form_id' => 1]);
$formWidget['title'] = 'Napište nám';
expectWidget($formWidget, '/forms/dotaz', 'Vyplnit formulář: Dotaz & odpověď');
expectWidget(fixtureWidget('selected_form', ['form_id' => 2]), null);
$disabledModule = 'forms';
expectWidget($formWidget, null);
$disabledModule = '';
$html = expectWidget(fixtureWidget('latest_places'), '/places/most', 'Most');
checkWidget(str_contains(strip_tags($html), 'Zobrazit místo: Most'), 'Kontext akce místa');
checkWidget(!str_contains($html, '<img'), 'Místo bez dostupného obrázku');
$html = expectWidget(fixtureWidget('latest_downloads'), '/downloads/nastroj', 'Nástroj, verze 2.1');
checkWidget(str_contains($html, 'Soubor teď není dostupný') && str_contains($html, 'Zobrazit položku'), 'Chybějící soubor');
$album = fixtureWidget('gallery_preview', ['album_id' => '2']);
$html = expectWidget($album, '/gallery/album/hory', 'Zobrazit album: Hory & les');
checkWidget(str_contains($html, 'Fotografie není dostupná.') && str_contains($html, 'Vysoká hora')
    && str_contains($html, '/gallery/photo/vrchol') && !str_contains($html, '<img'), 'Textová alternativa fotografie');
$html = expectWidget(fixtureWidget('gallery_preview'), '/gallery/index.php', 'Celá galerie');
checkWidget(!str_contains($html, 'Zobrazit album'), 'Smíšená galerie nevybírá album první fotografie');
expectWidget(fixtureWidget('gallery_preview', ['album_id' => 'chyba']), null);
expectWidget(fixtureWidget('gallery_preview', '{'), null);
$widgetDb->exec('UPDATE cms_gallery_albums SET is_published=0 WHERE id=1');
expectWidget($album, null);
$contact = fixtureWidget('contact_info');
$widgetConfig['contact_email'] = 'chybná adresa';
$html = expectWidget($contact, '/contact/index.php', 'Kontaktní formulář');
checkWidget(!str_contains($html, 'mailto:'), 'Neplatný e-mail není cílem');
$disabledModule = 'contact';
expectWidget($contact, null);
$widgetConfig['contact_email'] = 'info+dotaz@example.test';
checkWidget(str_contains(renderWidget($contact), 'mailto:info%2Bdotaz@example.test'), 'Platná adresa');
expectWidget(fixtureWidget('newsletter', ['cta_text' => ' ']), '/subscribe.php', 'Přihlásit k odběru');
$widgetDb->exec('DROP TABLE cms_gallery_albums');
$html = renderZone('footer');
checkWidget($widgetFailures === ['availability'] && str_contains($html, '/subscribe.php'), 'Výpadek galerie nevyřadí patičku');
echo "OK: veřejné widgety, $checks kontrol.\n";
