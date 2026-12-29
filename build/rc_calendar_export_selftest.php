<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASE_URL', '/cms');
date_default_timezone_set('Europe/Prague');
require_once dirname(__DIR__) . '/lib/definitions.php';
require_once dirname(__DIR__) . '/lib/presentation.php';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
function siteUrl(string $path): string
{
    return 'https://calendar.test' . BASE_URL . $path;
}
function normalizeHttpExternalUrl(string $url): string
{
    return '';
}
function isModuleEnabled(string $module): bool
{
    return $module !== 'places' || $GLOBALS['placesEnabled'];
}
function checkCalendar(bool $ok, string $reason): void
{
    if (!$ok) {
        throw new RuntimeException($reason);
    }
    $GLOBALS['checks']++;
}

/** Unfold independently of the writer before comparing property values. */
function calendarFields(string $ics): array
{
    checkCalendar(str_starts_with($ics, "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n")
        && str_ends_with($ics, "END:VEVENT\r\nEND:VCALENDAR\r\n"), 'Obálka ICS, BOM nebo konec souboru');
    foreach (explode("\r\n", $ics) as $line) {
        checkCalendar(strlen($line) <= 75 && mb_check_encoding($line, 'UTF-8')
            && !preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $line), 'Délka, UTF-8 nebo CRLF fyzického řádku');
    }
    $body = str_replace("\r\n ", '', $ics);
    checkCalendar(substr_count($body, "BEGIN:VEVENT\r\n") === 1, 'Počet událostí');
    $body = explode("BEGIN:VEVENT\r\n", $body, 2)[1];
    $fields = [];
    foreach (explode("\r\n", explode("\r\nEND:VEVENT", $body, 2)[0]) as $line) {
        [$key, $value] = explode(':', $line, 2);
        checkCalendar(!isset($fields[$key]), 'Duplicitní vlastnost ' . $key);
        $fields[$key] = $value;
    }
    checkCalendar(preg_match('/^\d{8}T\d{6}Z$/D', $fields['DTSTAMP']) === 1, 'DTSTAMP v UTC');
    return $fields;
}

function calendarLinks(string $view, array $data): array
{
    extract($data, EXTR_SKIP);
    ob_start();
    require dirname(__DIR__) . '/themes/default/views/' . $view . '.php';
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="UTF-8">' . ob_get_clean(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $links = [];
    foreach ((new DOMXPath($dom))->query('//a[@type="text/calendar"]') as $link) {
        checkCalendar(!$link->hasAttribute('aria-label') && !$link->hasAttribute('aria-labelledby'),
            'Přístupný název musí zachovat viditelný text');
        foreach ((new DOMXPath($dom))->query('.//*[@aria-hidden="true"]', $link) as $hidden) {
            $hidden->parentNode->removeChild($hidden);
        }
        $links[] = [$link->getAttribute('href'), trim($link->textContent)];
    }
    return $links;
}

// Only fixture rows, no PDO connection, configuration, HTTP server or mail transport.
final class CalendarFixture extends PDO
{
    public function __construct() {}

    public function prepare(string $query, array $options = []): PDOStatement
    {
        return new class extends PDOStatement {
            public function execute(?array $params = null): bool
            {
                if (isset($params[1])) {
                    checkCalendar(abs((int)strtotime($params[1]) - time()) <= 10, 'Aktuální čas webu pro kalendářový odkaz');
                    array_pop($params);
                }
                checkCalendar($params === [$GLOBALS['expectedKey']], 'Parametr dotazu');
                return true;
            }
            public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT,
                int $cursorOffset = 0): mixed
            {
                return $GLOBALS['fixtureRow'];
            }
        };
    }
}
function db_connect(): PDO
{
    return new CalendarFixture();
}
function inputInt(string $source, string $key): ?int
{
    return isset($_GET[$key]) ? (int)$_GET[$key] : null;
}
function checkMaintenanceMode(): void {}
function sendNoStoreNoIndexHeaders(): void {}
function requireReadOnlyHttpMethod(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'HEAD';
}
function requireHttpMethods(array $methods): string
{
    return $_SERVER['REQUEST_METHOD'];
}
function safeDownloadName(string $name, string $fallback): string
{
    return $name;
}
function storedFileContentDisposition(string $kind, string $name): string
{
    return $kind . '; filename="' . $name . '"';
}
function sendContentTypeNoSniffHeaders(string $type, string $disposition, string $robots): void
{
    $GLOBALS['calendarHeaders'] = [$type, $disposition];
}
final class CalendarStop extends RuntimeException {}
function sendReadOnlyContentHeaders(string $type, bool $head, string $disposition): void
{
    sendContentTypeNoSniffHeaders($type, $disposition, '');
    if ($head) {
        throw new CalendarStop();
    }
}
function sendReadOnlyNotFoundResponse(string $message, bool $head): void
{
    checkCalendar($GLOBALS['calendarHeaders'] === null, 'Chyba až po hlavičkách přílohy');
    if (!$head) {
        echo $message;
    }
    throw new CalendarStop();
}
function calendarRequest(string $path, array $query, array $row, string $method = 'GET'): array
{
    $_GET = $query;
    $_SERVER['REQUEST_METHOD'] = $method;
    $GLOBALS['fixtureRow'] = $row;
    $GLOBALS['expectedKey'] = reset($query);
    $GLOBALS['calendarHeaders'] = null;
    $code = file_get_contents(dirname(__DIR__) . '/' . $path);
    $code = str_replace("require_once __DIR__ . '/../db.php';", '', $code, $count);
    checkCalendar($count === 1, 'Izolace bootstrapu ' . $path);
    ob_start();
    try {
        eval('?>' . $code);
    } catch (CalendarStop $stop) {
        // The real response helpers exit here.
    } finally {
        $body = ob_get_clean();
    }
    return [$GLOBALS['calendarHeaders'], $body];
}

$checks = 0;
$placesEnabled = true;
$event = [
    'id' => 42, 'slug' => 'cteni', 'title' => 'Čtení & dílna',
    'event_date' => '2026-03-29 01:30:00', 'event_end' => '2026-03-29 03:30:00',
    'excerpt' => '<b>Číst &amp; psát</b>', 'accessibility_note' => "Výtah, vlevo\r\nŠířka: 90 cm",
    'location' => 'Sál B', 'place_id' => 3, 'place_name' => 'Dům dětí',
    'place_address' => 'Nábřeží 1', 'place_locality' => 'Plzeň',
    'place_status' => 'published', 'place_is_published' => 1,
];
$booking = [
    'id' => 42, 'resource_name' => 'Lázně & sauna', 'resource_slug' => 'lazne',
    'booking_date' => '2026-07-01', 'start_time' => '00:15:00', 'end_time' => '01:15:00',
    'location_label' => 'Přízemí (Žitná 8, Praha)', 'resource_location' => 'Starší údaj',
    'status' => 'confirmed', 'status_label' => 'Potvrzeno', 'party_size' => 2,
    'guest_name' => 'Jan Čáp', 'calendar_invite_enabled' => 1,
    'calendar_token' => str_repeat('a', 32), 'confirmation_token' => str_repeat('b', 32),
];
$eventPath = 'events/ics.php';
$bookingPath = 'reservations/calendar.php';
$tokenQuery = ['token' => $booking['calendar_token']];
[$headers, $body] = calendarRequest($eventPath, ['slug' => 'cteni'], $event);
checkCalendar($headers === ['text/calendar; charset=utf-8', 'attachment; filename="cteni.ics"'], 'Hlavičky události');
$e = calendarFields($body);
checkCalendar($e['DTSTART'] === '20260329T003000Z' && $e['DTEND'] === '20260329T013000Z', 'Přechod na letní čas');
checkCalendar($e['LOCATION'] === 'Dům dětí\, Sál B\, Nábřeží 1\, Plzeň', 'Veřejná adresa a upřesnění');
checkCalendar($e['DESCRIPTION'] === 'Číst & psát\nPřístupnost: Výtah\, vlevo\nŠířka: 90 cm', 'Text a přístupnost');
checkCalendar($e['URL'] === siteUrl('/events/cteni'), 'Veřejná URL');
checkCalendar(calendarFields(calendarRequest($eventPath, ['id' => 42], $event)[1])['UID'] === $e['UID'], 'UID přes ID a slug');
checkCalendar(calendarRequest($eventPath, ['id' => 42], $event, 'HEAD') === [$headers, ''], 'HEAD události');
foreach ([['place_status' => 'draft'], ['place_is_published' => 0], []] as $change) {
    $placesEnabled = $change !== [];
    $hidden = calendarFields(eventIcsContent(hydrateEventPresentation($change + $event)));
    checkCalendar($hidden['LOCATION'] === 'Sál B', 'Skryté či vypnuté místo');
}
$placesEnabled = true;
$winter = calendarFields(eventIcsContent(['event_date' => '2026-12-01 14:30', 'event_end' => null] + $event));
checkCalendar($winter['DTSTART'] === '20261201T133000Z' && !isset($winter['DTEND']), 'Zima a nepovinný konec');

[$headers, $body] = calendarRequest($bookingPath, $tokenQuery, $booking);
$b = calendarFields($body);
$attachment = reservationMailAttachments($booking)[0];
$mail = calendarFields($attachment['content']);
unset($mail['DTSTAMP'], $b['DTSTAMP']);
checkCalendar($mail === $b && $headers === [$attachment['content_type'], 'attachment; filename="rezervace-lazne-20260701.ics"'],
    'Příloha a stažení');
checkCalendar($b['DTSTART'] === '20260630T221500Z' && $b['DTEND'] === '20260630T231500Z', 'UTC přes půlnoc');
checkCalendar($b['LOCATION'] === 'Přízemí (Žitná 8\, Praha)' && str_contains($b['DESCRIPTION'], 'Zákazník: Jan Čáp'),
    'Lokalita a český text rezervace');
checkCalendar($b['UID'] !== $e['UID'] && !str_contains($body, $booking['calendar_token'])
    && $b['UID'] === calendarFields(reservationBuildIcs(['calendar_token' => str_repeat('c', 32)] + $booking))['UID'],
    'Identita bez stahovacího tokenu');
checkCalendar($b['URL'] === siteUrl('/reservations/cancel_booking.php?token=' . str_repeat('b', 32)), 'URL storna');
checkCalendar(calendarFields(reservationBuildIcs(['id' => 43] + $booking))['UID'] !== $b['UID'], 'UID různých rezervací');
checkCalendar(reservationMailAttachments(['calendar_invite_enabled' => 0] + $booking) === []
    && reservationMailAttachments(['status' => 'cancelled'] + $booking) === [], 'Bez pozvánky pro vypnutou či zrušenou rezervaci');
checkCalendar(calendarRequest($bookingPath, $tokenQuery, $booking, 'HEAD') === [$headers, ''], 'HEAD rezervace');
$fallback = calendarFields(reservationBuildIcs(['location_label' => '', 'booking_date' => '2026-12-01'] + $booking));
checkCalendar($fallback['LOCATION'] === 'Starší údaj' && $fallback['DTSTART'] === '20261130T231500Z', 'Náhradní místo a zima');

$long = str_repeat('Příliš žluťoučký kůň ', 8);
$special = $long . "a,b;c\\d\r\nATTENDEE:x\rX-Y:z\nk";
$expected = $long . 'a\,b\;c\\\\d\nATTENDEE:x\nX-Y:z\nk';
foreach ([eventIcsContent(['title' => $special] + $event), reservationBuildIcs(['resource_name' => $special] + $booking)] as $i => $ics) {
    $fields = calendarFields($ics);
    checkCalendar($fields['SUMMARY'] === ($i ? 'Rezervace: ' : '') . $expected
        && !isset($fields['ATTENDEE']) && !isset($fields['X-Y']), 'Skládání UTF-8 a escapování TEXT');
}

foreach ([['event_date' => ''], ['event_date' => 'tomorrow'], ['event_date' => '2026-02-29 10:00:00'],
    ['event_date' => '2026-03-29 02:15:00'], ['event_end' => 'chyba'], ['event_end' => $event['event_date']],
    ['event_end' => '2026-03-28 15:00:00']] as $bad) {
    checkCalendar(eventIcsContent($bad + $event) === '', 'Neplatný termín události');
    checkCalendar(calendarRequest($eventPath, ['id' => 42], $bad + $event, 'HEAD') === [null, ''], 'Neplatná událost HEAD');
}
foreach ([['booking_date' => '2026-02-30'], ['start_time' => '24:00'], ['end_time' => ''], ['end_time' => '00:10'],
    ['end_time' => '00:15'], ['booking_date' => '2026-03-29', 'end_time' => '02:30']] as $bad) {
    checkCalendar(reservationCalendarUrl($bad + $booking) === '' && reservationMailAttachments($bad + $booking) === [],
        'Neplatná rezervace bez odkazu a přílohy');
    checkCalendar(calendarRequest($bookingPath, $tokenQuery, $bad + $booking, 'HEAD') === [null, ''], 'Neplatná rezervace HEAD');
}
foreach ([[$eventPath, ['slug' => []]], [$bookingPath, ['token' => []]], [$bookingPath, ['token' => str_repeat('a', 32) . "\n"]]] as [$path, $query]) {
    [$headers, $body] = calendarRequest($path, $query, []);
    checkCalendar($headers === null && $body !== '' && !str_contains($body, 'VCALENDAR'), 'Textová chyba místo přílohy');
}
foreach ([[$eventPath, ['id' => 42], ['event_end' => 'chyba'] + $event],
    [$bookingPath, $tokenQuery, ['end_time' => '25:30'] + $booking]] as [$path, $query, $invalid]) {
    [$headers, $body] = calendarRequest($path, $query, $invalid);
    checkCalendar($headers === null && $body !== '' && !str_contains($body, 'VCALENDAR'), 'Chybný termín při GET');
}

$next = ['id' => 43, 'slug' => '', 'event_date' => '2026-04-01 16:00', 'event_end' => null] + $event;
checkCalendar(calendarFields(eventIcsContent($next))['UID'] !== $e['UID'], 'UID různých termínů');
$links = calendarLinks('modules/events-index', ['items' => [$event, $next, ['id' => 44, 'event_date' => ''] + $event]]);
checkCalendar($links === [
    ['/cms/events/cteni.ics', 'Přidat do kalendáře (stáhnout ICS): Čtení & dílna, 29. března 2026, 01:30'],
    ['/cms/events/ics.php?id=43', 'Přidat do kalendáře (stáhnout ICS): Čtení & dílna, 1. dubna 2026, 16:00'],
], 'Rozlišení odkazů stejnojmenných termínů');
checkCalendar(calendarLinks('modules/events-article', ['event' => $event]) === [$links[0]], 'Odkaz na detailu');
$booking['calendar_url'] = reservationCalendarUrl($booking);
$sections = [['title' => 'Termíny', 'heading_id' => 'terms', 'show_actions' => true, 'items' => [$booking]]];
checkCalendar(calendarLinks('account/reservations', ['sections' => $sections, 'flashMessage' => null]) === [
    [siteUrl('/reservations/calendar.php?token=' . str_repeat('a', 32)), 'Stáhnout do kalendáře (ICS): Lázně & sauna, 1. července 2026, 00:15 až 01:15'],
], 'Název odkazu rezervace');
echo "OK: ICS, UTF-8, UTC, UID, lokality, přílohy, chyby, GET/HEAD a DOM ($checks kontrol).\n";
