<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASE_URL', '/cms');
date_default_timezone_set('Europe/Prague');
require_once __DIR__ . '/test_sqlite.php';
require_once dirname(__DIR__) . '/lib/definitions.php';
require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/pagination.php';

function h(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function siteUrl(string $path): string { return 'https://events.test' . BASE_URL . $path; }
function normalizeHttpExternalUrl(string $url): string { return ''; }
function checkMaintenanceMode(): void {}
function trackPageView(string $kind, int $id): void {}
function sendNoStoreNoIndexHeaders(): void { $GLOBALS['noStore'] = true; }
function isModuleEnabled(string $name): bool { return $name !== 'places' || $GLOBALS['placesEnabled']; }
function getSetting(string $key, string $fallback): string
{
    return $key === 'events_per_page' ? (string)$GLOBALS['perPage'] : $fallback;
}
function inputInt(string $source, string $key): ?int
{
    return filter_var($_GET[$key] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
}
function db_connect(): PDO { return $GLOBALS['fixture']; }
function requireReadOnlyHttpMethod(): bool { return false; }
function sendReadOnlyContentHeaders(string $type, bool $head, string $disposition): void {}
final class EventNotFound extends RuntimeException {}
function sendReadOnlyNotFoundResponse(string $message, bool $head): void { throw new EventNotFound(); }
function renderPublicNotFoundPage(array $data): void { throw new EventNotFound(); }
function renderPublicPage(array $data): void
{
    $GLOBALS['page'] = $data;
    extract($data['view_data'], EXTR_SKIP);
    require dirname(__DIR__) . '/themes/default/views/' . $data['view'] . '.php';
}

// Run only these local entry points, without the application bootstrap or a web server.
function eventRequest(string $entry, array $query): ?string
{
    if (!in_array($entry, ['index', 'event', 'ics'], true)) {
        throw new LogicException($entry);
    }
    $_GET = $query;
    $GLOBALS['page'] = [];
    $GLOBALS['noStore'] = false;
    $source = file_get_contents(dirname(__DIR__) . '/events/' . $entry . '.php');
    $source = str_replace("require_once __DIR__ . '/../db.php';", '', $source, $count);
    if ($count !== 1) {
        throw new LogicException('Nepodařilo se izolovat bootstrap.');
    }
    ob_start();
    try {
        eval('?>' . $source);
        return ob_get_contents();
    } catch (EventNotFound) {
        return null;
    } finally {
        ob_end_clean();
    }
}

function eventDom(string $html): DOMXPath
{
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    return new DOMXPath($dom);
}

/** SQLite on PHP 8.0 returns numeric IDs as strings. Compare IDs, not driver-specific types. */
function eventIds(array $items): array
{
    return array_map('intval', array_column($items, 'id'));
}

function checkEvent(bool $ok, string $message): void
{
    $GLOBALS['checks']++;
    if (!$ok) {
        $GLOBALS['failures'][] = $message;
    }
}

$checks = 0;
$failures = [];
$placesEnabled = true;
$perPage = 20;
$fixture = new KoraTestSqlite('sqlite::memory:', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
if (getenv('KORA_RC_STRINGIFY_FETCHES') === '1' || in_array('--stringify', $argv, true)) {
    $fixture->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
}
$fixture->createFunction('NOW', static fn () => '2026-01-01 12:00:00');
$fixture->createFunction('CURDATE', static fn () => '2026-01-01');
$fixture->exec("CREATE TABLE cms_event_types (id INTEGER PRIMARY KEY, title, slug, legacy_key, description,
    meta_title, meta_description, is_active, sort_order, created_at, updated_at);
    INSERT INTO cms_event_types (id, title, slug, is_active) VALUES (1, 'Klub', 'all', 1), (2, 'Skrytý', 'skryty', 0);
    CREATE TABLE cms_places (id INTEGER PRIMARY KEY, name, slug, address, locality, latitude, longitude, status, is_published, deleted_at);
    INSERT INTO cms_places (id, name, slug, status, is_published) VALUES
        (1, 'Dům dětí', 'dum', 'published', 1), (2, 'Tajné místo', 'tajne', 'draft', 0);
    CREATE TABLE cms_events (id INTEGER PRIMARY KEY, title, slug, event_date TEXT, event_end TEXT, event_kind,
        event_type_id INTEGER, place_id INTEGER, location, recurrence_group_id, preview_token, excerpt, description,
        program_note, organizer_name, price_note, status DEFAULT 'published', is_published DEFAULT 1,
        publish_at TEXT, unpublish_at TEXT, deleted_at TEXT);
    INSERT INTO cms_events (id, title, slug, event_date, event_end, event_type_id, place_id, location, recurrence_group_id) VALUES
        (1, 'Klub', 'klub', '2025-12-28 18:00:00', '2026-01-01 15:00:00', 1, 1, '', 'serie'),
        (2, 'Klub', 'dalsi', '2026-01-01 18:00:00', NULL, 1, 1, '0', 'serie'),
        (3, 'Půlnoc', 'pulnoc', '2026-01-02 00:00:00', NULL, 2, 2, 'Hala', NULL),
        (4, 'Návrh', 'navrh', '2026-01-01 14:00:00', NULL, 1, 1, 'Neveřejné', 'serie');
    UPDATE cms_events SET status='draft', preview_token='aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa' WHERE id=4;");

$html = eventRequest('index', ['period' => 'today', 'scope' => 'all']);
$view = $page['view_data'];
checkEvent(eventIds($view['items']) === [1, 2], 'Dnes: přesah ze včerejška a hranice zítřka');
checkEvent(array_column($view['scopeLinks'], 'count') === [1, 1, 0, 2], 'Počty při překryvu období');
checkEvent(str_contains($html, 'Právě probíhá</span>') && str_contains($html, 'Připravujeme</span>'),
    'Stav karet odpovídá databázovému času filtru');
checkEvent(in_array('Dům dětí', $view['locationOptions'], true) && in_array('0', $view['locationOptions'], true)
    && !str_contains($html, 'Tajné místo') && !str_contains($html, 'Neveřejné'), 'Dostupná místa ve filtru');

$detail = eventDom(eventRequest('event', ['slug' => 'klub', 'period' => 'today', 'scope' => 'all']));
checkEvent($detail->query('//ol/li/span[@aria-current="page"]')->length === 1
    && $detail->query('//a[@type="text/calendar" and @href="/cms/events/klub.ics"]')->length === 1,
    'Aktuální termín a veřejný odkaz ICS bez parametrů výpisu');
foreach ($detail->query('//*[@aria-labelledby]') as $node) {
    $label = $node->getAttribute('aria-labelledby');
    checkEvent($detail->query("//*[@id='$label']")->length === 1, 'Chybějící nadpis: ' . $label);
}
checkEvent($detail->evaluate('string(//ol//a/@href)') === '/cms/events/dalsi?period=today&scope=all'
    && $detail->query('//ol/li')->length === 2, 'Zachování filtrů u veřejných termínů');
checkEvent($detail->query('//time[@datetime="2026-01-01T15:00:00"]')->length === 2, 'Konec v obou údajích detailu');
eventRequest('event', ['slug' => 'klub']);
checkEvent($page['view_data']['backUrl'] === '/cms/events/index.php?scope=ongoing', 'Přímý vstup na probíhající akci');
$preview = eventRequest('event', ['slug' => 'navrh', 'preview' => str_repeat('a', 32)]);
checkEvent($noStore && str_contains($preview, 'Návrh') && !str_contains($preview, 'text/calendar')
    && !str_contains($preview, 'js-copy-link'), 'Náhled bez nefunkčních veřejných odkazů');
foreach (['event', 'ics'] as $entry) {
    checkEvent(eventRequest($entry, ['slug' => 'navrh']) === null, 'Koncept nesmí být dostupný: ' . $entry);
    checkEvent(eventRequest($entry, ['slug' => [], 'id' => 1]) === null, 'Neplatný slug nesmí přejít na ID: ' . $entry);
}

foreach (['this_week' => '2026-01-05', 'this_month' => '2026-02-01', 'next_30_days' => '2026-01-31',
    'this_year' => '2027-01-01'] as $period => $boundary) {
    $fixture->prepare('UPDATE cms_events SET event_date = ? WHERE id = 3')->execute([$boundary . ' 00:00:00']);
    eventRequest('index', ['period' => $period, 'scope' => 'all']);
    checkEvent(eventIds($page['view_data']['items']) === [1, 2], 'Překryv a horní mez: ' . $period);
    $last = (new DateTimeImmutable($boundary))->modify('-1 second')->format('Y-m-d H:i:s');
    $fixture->prepare('UPDATE cms_events SET event_date = ? WHERE id = 3')->execute([$last]);
    eventRequest('index', ['period' => $period, 'scope' => 'upcoming']);
    checkEvent(eventIds($page['view_data']['items']) === [2, 3], 'Poslední sekunda: ' . $period);
}

$perPage = 1;
$listing = eventDom(eventRequest('index', ['type_slug' => 'all', 'scope' => 'all', 'misto' => 'Dům dětí', 'strana' => '2']));
$view = $page['view_data'];
checkEvent(eventIds($view['items']) === [2] && $view['resultCountLabel'] === '2 akce'
    && $view['selectedLocation'] === 'Dům dětí', 'Filtr místa, počet a druhá strana');
checkEvent($listing->query('//label[@for="events-filter-location"]')->length === 1
    && $listing->query('//select[@id="events-filter-location"]/option[@selected and @value="Dům dětí"]')->length === 1,
    'Místo má popisek a vybraná hodnota je dostupná ve formuláři');
checkEvent($listing->query('//a[starts-with(normalize-space(.), "Zobrazit detail: Klub, 1. ledna 2026, 18:00")]')->length === 1,
    'Název odkazu na detail odlišuje stejnojmenné termíny');
checkEvent($listing->query('//option[@selected and @value="type:all"]')->length === 1
    && $view['clearUrl'] === '/cms/events/index.php', 'Typ all, vybraný filtr a jeho zrušení');
$link = $listing->evaluate('string(//article//h2/a/@href)');
parse_str((string)parse_url($link, PHP_URL_QUERY), $context);
eventRequest('event', ['slug' => 'dalsi'] + $context);
checkEvent($page['view_data']['backUrl'] === '/cms/events/typ/all?' . http_build_query([
    'misto' => 'Dům dětí', 'scope' => 'all', 'strana' => '2',
]), 'Návrat na stránku typu, s místem i stránkováním');
$perPage = 20;
eventRequest('index', ['scope' => 'all', 'q' => 'Dům dětí']);
checkEvent(eventIds($page['view_data']['items']) === [1, 2], 'Hledání podle názvu připojeného veřejného místa');
foreach (['Tajné místo', '%', '_'] as $term) {
    eventRequest('index', ['scope' => 'all', 'q' => $term]);
    checkEvent($page['view_data']['items'] === [], 'Skryté místo ani zástupné znaky nerozšíří výsledky: ' . $term);
}
$placesEnabled = false;
eventRequest('index', ['scope' => 'all', 'q' => 'Dům dětí']);
checkEvent($page['view_data']['items'] === [], 'Hledání bez vypnutých míst');
$html = eventRequest('index', ['scope' => 'all', 'misto' => '0']);
checkEvent(!str_contains($html, 'Dům dětí') && eventIds($page['view_data']['items']) === [2],
    'Vypnutá místa, ručně zadaná hodnota 0');
$placesEnabled = true;
checkEvent(eventRequest('index', ['type_slug' => 'skryty']) === null, 'Neaktivní typ');

foreach (["publish_at = '2026-01-01 12:00:01'", "unpublish_at = '2026-01-01 12:00:00'",
    'is_published = 0', "deleted_at = '2026-01-01'"] as $change) {
    $fixture->beginTransaction();
    $fixture->exec("UPDATE cms_events SET $change WHERE id = 2");
    eventRequest('index', ['scope' => 'all']);
    checkEvent(!in_array(2, eventIds($page['view_data']['items']), true), 'Výpis: ' . $change);
    checkEvent(!str_contains(eventRequest('event', ['slug' => 'klub']), '/events/dalsi'), 'Série: ' . $change);
    foreach (['event', 'ics'] as $entry) {
        checkEvent(eventRequest($entry, ['slug' => 'dalsi']) === null, $entry . ': ' . $change);
    }
    $fixture->rollBack();
}
$fixture->exec("UPDATE cms_events SET publish_at='2026-01-01 12:00:00', event_date='2026-03-29 01:30:00',
    event_end='2026-03-29 03:30:00' WHERE id=2");
$ics = eventRequest('ics', ['id' => 2]);
checkEvent(str_contains($ics, 'DTSTART:20260329T003000Z') && str_contains($ics, 'DTEND:20260329T013000Z')
    && str_contains($ics, 'URL:https://events.test/cms/events/dalsi'), 'ICS: okamžik zveřejnění, změna času a čistá URL');
foreach (['2026-03-29 02:30:00', '2026-03-29 03:30:00', '2026-03-29 04:00:00'] as $invalid) {
    $fixture->prepare('UPDATE cms_events SET event_date = ? WHERE id = 2')->execute([$invalid]);
    $list = eventDom(eventRequest('index', ['scope' => 'all', 'misto' => '0']));
    checkEvent($list->query('//article[contains(., "Termín nelze ověřit")]')->length === 1
        && $list->query('//article//time | //article//a[@type="text/calendar"]')->length === 0,
        'Karta bez chybného času a ICS: ' . $invalid);
    $html = eventRequest('event', ['slug' => 'dalsi']);
    checkEvent(!str_contains($html, '<time ') && !str_contains($html, 'text/calendar')
        && str_contains($html, 'Termín nelze ověřit') && $page['extra_head_html'] === '', 'Neplatný termín: ' . $invalid);
    checkEvent(eventRequest('ics', ['slug' => 'dalsi']) === null, 'Odmítnout vadné ICS: ' . $invalid);
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "OK: veřejné události, $checks kontrol (SQLite v paměti, DOM, ICS)\n";
