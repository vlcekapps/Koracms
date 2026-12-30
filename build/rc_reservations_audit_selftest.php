<?php

declare(strict_types=1);

namespace KoraReservationsAuditTest;

use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;

require_once __DIR__ . '/test_sqlite.php';
require_once __DIR__ . '/../lib/calendar_export.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Execute production handlers and views without application bootstrap, network or mail.
// Reservation tables come from install.php, retaining its NOT NULL and unique constraints.
define('BASE_URL', '');
date_default_timezone_set('Europe/Prague');
$checks = 0;

final class Response extends RuntimeException
{
}

function same(mixed $actual, mixed $expected, string $label): void
{
    $GLOBALS['checks']++;
    if ($actual !== $expected) {
        throw new RuntimeException($label . ': ' . var_export($actual, true));
    }
}

function source(string $path): string
{
    $code = file_get_contents(dirname(__DIR__) . '/' . $path);
    if ($code === false) {
        throw new RuntimeException('Missing production source: ' . $path);
    }
    return $code;
}

function evaluate(string $code, array $variables = []): mixed
{
    extract($variables, EXTR_SKIP);
    return eval('namespace ' . __NAMESPACE__ . '; use \\PDO; use \\DateTime; use \\DateTimeImmutable; use \\Throwable; use \\LogicException; ' . $code);
}

function loadFunction(string $path, string $name): void
{
    if (preg_match('/^function ' . preg_quote($name, '/') . '\b.*?^\}/ms', source($path), $match) !== 1) {
        throw new RuntimeException('Missing production function: ' . $name);
    }
    evaluate(str_replace("require_once __DIR__ . '/calendar_export.php';", '', $match[0]));
}

function runFile(string $path, array $variables = []): string
{
    $code = preg_replace('/^require_once [^\r\n]+;\R/m', '', source($path));
    // Intercept redirects, but do not turn a successful header/exit into a save failure.
    $code = preg_replace_callback('/catch\s*\((?:\\\\)?Throwable\s+(\$\w+)\)\s*\{/', static function (array $match): string {
        return $match[0] . ' if (' . $match[1] . ' instanceof \\KoraReservationsAuditTest\\Response) { throw ' . $match[1] . '; }';
    }, $code);
    ob_start();
    try {
        evaluate('?>' . $code, $variables);
        return (string)ob_get_contents();
    } catch (Response $response) {
        return $response->getMessage();
    } finally {
        ob_end_clean();
    }
}

function header(string $value): void
{
    if (str_starts_with($value, 'Location: ')) {
        throw new Response(substr($value, 10));
    }
}
function db_connect(): PDO
{
    return $GLOBALS['fixtureDb'];
}
function requireCapability(string $capability, string $message = ''): void
{
    if (!$GLOBALS['authorized']) {
        throw new Response('forbidden');
    }
}
function requireModuleEnabled(string $module): void
{
    if (!isModuleEnabled($module)) {
        throw new Response('module-disabled');
    }
}
function isModuleEnabled(string $module): bool
{
    return $GLOBALS['moduleEnabled'];
}
function verifyCsrf(): void
{
    if (($_POST['csrf_token'] ?? '') !== csrfToken()) {
        throw new Response('csrf-rejected');
    }
}
function csrfToken(): string
{
    return 'isolated-csrf';
}
function currentUserId(): int
{
    return 7;
}
function requirePublicLogin(string $redirect = ''): void
{
}
function internalRedirectTarget(string $url, string $fallback): string
{
    return str_starts_with($url, '/') && !str_starts_with($url, '//') ? $url : $fallback;
}
function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function adminHeader(string $title): void
{
}
function adminFooter(): void
{
}
function checkMaintenanceMode(): void
{
}
function sendNoStoreNoIndexHeaders(): void
{
}
function requireHttpMethods(array $methods): string
{
    same(in_array($_SERVER['REQUEST_METHOD'], $methods, true), true, 'allowed reservation method');
    return $_SERVER['REQUEST_METHOD'];
}
function getSetting(string $key, string $fallback = ''): string
{
    return $fallback;
}
function honeypotTriggered(): bool
{
    return false;
}
function honeypotField(): string
{
    return '';
}
function rateLimit(string $key, int $limit, int $seconds): void
{
}
function cspNonce(): string
{
    return 'isolated-nonce';
}
function formatCzechDate(string $date): string
{
    return $date;
}
function siteUrl(string $path): string
{
    return 'https://example.test' . $path;
}
function reservationResourceSlug(string $value): string
{
    return $value;
}
function reservationResourcePublicPath(array $resource): string
{
    return '/reservations/resource.php?slug=' . rawurlencode((string)$resource['resource_slug']);
}
function newWindowLinkSrOnlySuffix(): string
{
    return ' (new window)';
}
function logAction(string $action, string $detail): void
{
    $GLOBALS['effects'][] = ['log', $action, $detail];
}
function koraLog(string $level, string $message, array $context = []): void
{
    $GLOBALS['failures'][] = [$level, $message];
}
function reservationBookingForNotification(PDO $pdo, int $bookingId): ?array
{
    $stmt = $pdo->prepare('SELECT b.*, r.name AS resource_name, r.calendar_invite_enabled,
        u.email AS user_email FROM cms_res_bookings b
        JOIN cms_res_resources r ON r.id = b.resource_id
        LEFT JOIN cms_users u ON u.id = b.user_id WHERE b.id = ?');
    $stmt->execute([$bookingId]);
    $row = $stmt->fetch();
    return is_array($row) ? $row : null;
}
function reservationSendMail(array $booking, string $subject, string $body, string $notification, bool $includeCalendar = true): bool
{
    same(db_connect()->inTransaction(), false, 'mail follows committed booking history');
    $GLOBALS['effects'][] = ['mail', (int)$booking['id'], $notification];
    if (!empty($GLOBALS['failNotice'])) {
        throw new RuntimeException('fixture mail unavailable');
    }
    return true;
}
function renderPublicPage(array $page): void
{
    $GLOBALS['renderedPage'] = $page;
    echo runFile('themes/default/views/' . $page['view'] . '.php', $page['view_data']);
}

final class FixturePdo extends \KoraTestSqlite
{
    public array $lockingReads = [];

    public function __construct()
    {
        parent::__construct('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STRINGIFY_FETCHES => getenv('KORA_RC_STRINGIFY_FETCHES') === '1',
        ]);
        $this->createFunction('NOW', static fn (): string => date('Y-m-d H:i:s'), 0);
        $this->createFunction('CONCAT', static fn (...$parts): ?string => in_array(null, $parts, true) ? null : implode('', $parts));
        $this->createFunction('CONCAT_WS', static fn ($separator, ...$parts): string => implode($separator, array_filter($parts, static fn ($part): bool => $part !== null)));
    }

    public function beginTransaction(): bool
    {
        $this->lockingReads = [];
        return parent::beginTransaction();
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'FOR UPDATE')) {
            same($this->inTransaction(), true, 'locking read requires a transaction');
            if ($this->lockingReads === []) {
                same(str_contains($query, 'FROM cms_res_resources WHERE id = ?'), true, 'resource lock remains first');
            }
            $this->lockingReads[] = $query;
            $query = str_replace(' FOR UPDATE', '', $query);
        }
        if (str_contains($query, 'INSERT INTO cms_res_bookings')) {
            same($this->inTransaction(), true, 'handler INSERT retains the validation transaction');
            $registered = ($_POST['mode'] ?? 'user') === 'user';
            $expected = ['cms_res_resources', 'cms_res_hours', 'cms_res_blocked', 'cms_res_slots', 'cms_res_bookings'];
            if ($registered) {
                array_splice($expected, 1, 0, ['cms_users']);
            }
            $actual = array_map(static function (string $sql): string {
                preg_match('/FROM (cms_\w+)/', $sql, $match);
                return $match[1] ?? '';
            }, $this->lockingReads);
            same($actual, $expected, 'all booking locks in order, including customer for a registered booking');
        }
        return parent::prepare($query, $options);
    }
}

function canonicalSchema(string $table): string
{
    if (preg_match('/CREATE TABLE IF NOT EXISTS ' . preg_quote($table, '/') . ' \((.*?)\) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4/s', source('install.php'), $match) !== 1) {
        throw new RuntimeException('Canonical table not found: ' . $table);
    }
    $body = preg_replace('/\bINT\s+NOT NULL AUTO_INCREMENT PRIMARY KEY/', 'INTEGER PRIMARY KEY AUTOINCREMENT', $match[1]);
    $body = preg_replace('/\bENUM\([^)]*\)|\bVARCHAR\(\d+\)|\bDATETIME\b|\bDATE\b|\bTIME\b/', 'TEXT', $body);
    $body = preg_replace('/\b(?:INT|TINYINT|BIGINT)(?:\(\d+\))?(?!\w)/', 'INTEGER', $body);
    $body = preg_replace('/ ON UPDATE CURRENT_TIMESTAMP/', '', $body);
    $body = preg_replace('/^\s*INDEX[^\r\n]*\R?/m', '', $body);
    $body = preg_replace('/UNIQUE KEY \w+\s*\(/', 'UNIQUE (', $body);
    return 'CREATE TABLE ' . $table . ' (' . rtrim($body, " \t\r\n,") . ')';
}

function fixture(): FixturePdo
{
    $pdo = new FixturePdo();
    foreach (['cms_res_resources', 'cms_res_hours', 'cms_res_slots', 'cms_res_blocked', 'cms_res_locations',
        'cms_res_resource_locations', 'cms_res_bookings', 'cms_res_booking_events'] as $table) {
        $pdo->exec(canonicalSchema($table));
    }
    $pdo->exec("CREATE TABLE cms_users (id INTEGER PRIMARY KEY, email TEXT, first_name TEXT, last_name TEXT, phone TEXT, nickname TEXT, is_confirmed INTEGER);
        INSERT INTO cms_users VALUES (7, 'user@example.test', 'Fixture', 'User', '', 'fixture', 1),
            (8, 'pending@example.test', 'Pending', 'User', '', 'pending', 0);
        INSERT INTO cms_res_resources (id, name, slug, capacity, slot_mode, max_concurrent, min_advance_hours, allow_guests)
        VALUES (1, 'Room', 'room-1', 5, 'range', 1, 0, 1), (2, 'Other room', 'room-2', 5, 'range', 1, 0, 1);");
    for ($day = 0; $day < 7; $day++) {
        $pdo->prepare("INSERT INTO cms_res_hours (resource_id, day_of_week, open_time, close_time) VALUES (1, ?, '09:00:00', '11:00:00')")->execute([$day]);
    }
    $GLOBALS['fixtureDb'] = $pdo;
    $GLOBALS['authorized'] = true;
    $GLOBALS['moduleEnabled'] = true;
    $GLOBALS['effects'] = [];
    $GLOBALS['failures'] = [];
    $GLOBALS['renderedPage'] = null;
    $_SESSION = ['cms_user_id' => 7];
    $_GET = [];
    $_POST = ['csrf_token' => csrfToken()];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    return $pdo;
}

function tomorrow(): string
{
    return (new \DateTimeImmutable('tomorrow'))->format('Y-m-d');
}

function booking(PDO $pdo, array $overrides = []): int
{
    $values = array_replace([
        'resource_id' => 1, 'user_id' => 7, 'guest_name' => 'Host', 'guest_email' => 'host@example.test',
        'booking_date' => tomorrow(), 'start_time' => '09:00:00', 'end_time' => '10:00:00',
        'status' => 'confirmed', 'confirmation_token' => str_repeat('a', 32), 'calendar_token' => bin2hex(random_bytes(16)),
    ], $overrides);
    $pdo->exec('INSERT INTO cms_res_bookings (' . implode(', ', array_keys($values)) . ') VALUES ('
        . implode(', ', array_map(static fn ($value): string => $value === null ? 'NULL' : $pdo->quote((string)$value), array_values($values))) . ')');
    return (int)$pdo->lastInsertId();
}

function snapshot(PDO $pdo): array
{
    $result = [];
    foreach (['cms_res_resources', 'cms_res_hours', 'cms_res_slots', 'cms_res_blocked', 'cms_res_bookings', 'cms_res_booking_events'] as $table) {
        $result[$table] = $pdo->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetchAll();
    }
    $result['cms_res_resource_locations'] = $pdo->query('SELECT * FROM cms_res_resource_locations ORDER BY resource_id, location_id')->fetchAll();
    return $result;
}

function dom(string $html): \DOMXPath
{
    $doc = new \DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $xpath = new \DOMXPath($doc);
    foreach ($xpath->query('//*[@aria-describedby or @aria-labelledby]') as $node) {
        foreach (['aria-describedby', 'aria-labelledby'] as $attribute) {
            foreach (preg_split('/\s+/', trim($node->getAttribute($attribute)), -1, PREG_SPLIT_NO_EMPTY) as $id) {
                same($xpath->query('//*[@id="' . $id . '"]')->length, 1, 'ARIA target exists uniquely: ' . $id);
            }
        }
    }
    return $xpath;
}

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    throw new RuntimeException('pdo_sqlite is required; no configured database fallback is allowed.');
}
evaluate(substr(source('lib/reservation_booking_validation.php'), strlen('<?php')));
evaluate(substr(source('lib/pagination.php'), strlen('<?php')));
foreach (['inputInt', 'currentUserContactDefaults', 'captchaGenerate'] as $name) {
    loadFunction($name === 'inputInt' ? 'db.php' : 'auth.php', $name);
}
foreach (['siteSearchLikePattern', 'appendUrlQuery', 'reservationCalendarToken', 'reservationCalendarUrl', 'reservationBookingEventLabels', 'reservationRecordBookingEvent',
    'reservationBookingContactEmail', 'reservationStatusMailBody', 'reservationBookingStatusLabels'] as $name) {
    loadFunction('lib/presentation.php', $name);
}
foreach (['adminFieldHasError', 'adminFieldErrorId', 'adminFieldAttributes', 'adminRenderFieldError'] as $name) {
    loadFunction('admin/layout.php', $name);
}

// Prove the fixture rejects the original NULL writes rather than relaxing the schema.
$pdo = fixture();
$bookingId = booking($pdo);
$pdo->exec("INSERT INTO cms_res_blocked (id, resource_id, blocked_date) VALUES (1, 1, '2030-01-01')");
foreach (['cms_res_bookings' => ['guest_name', 'guest_email', 'guest_phone'], 'cms_res_blocked' => ['reason']] as $table => $columns) {
    $metadata = array_column($pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(), null, 'name');
    foreach ($columns as $column) {
        same((int)$metadata[$column]['notnull'], 1, 'canonical NOT NULL: ' . $table . '.' . $column);
        same(preg_match('/\b' . $column . '\s+VARCHAR\(\d+\)\s+NOT NULL/', source('migrate.php')), 1, 'migration retains NOT NULL: ' . $column);
        try {
            $pdo->exec('UPDATE ' . $table . ' SET ' . $column . ' = NULL');
            same(true, false, 'NULL must violate the canonical schema: ' . $column);
        } catch (PDOException) {
            same(true, true, 'canonical constraint rejects NULL: ' . $column);
        }
    }
}

foreach ([
    ['mode' => 'user', 'user_id' => '7'],
    ['mode' => 'guest', 'guest_name' => 'Host'],
    ['mode' => 'guest', 'guest_name' => 'Host', 'guest_email' => 'guest@example.test'],
    ['mode' => 'guest', 'guest_name' => 'Host', 'guest_phone' => '123'],
    ['mode' => 'guest', 'guest_name' => '0', 'guest_email' => 'guest@example.test', 'guest_phone' => '0'],
] as $customer) {
    $pdo = fixture();
    $_POST += $customer + ['resource_id' => '1', 'booking_date' => tomorrow(), 'start_time' => '09:00', 'end_time' => '09:30', 'party_size' => '1'];
    $response = runFile('admin/res_booking_add.php');
    same(str_starts_with($response, 'res_booking_detail.php?id='), true, 'manual creation succeeds: ' . $customer['mode']);
    same($GLOBALS['failures'], [], 'manual creation has no caught SQL failure');
    same((int)$pdo->query('SELECT COUNT(*) FROM cms_res_bookings')->fetchColumn(), 1, 'manual creation writes exactly one booking');
    $row = $pdo->query('SELECT * FROM cms_res_bookings')->fetch();
    foreach (['guest_name', 'guest_email', 'guest_phone'] as $column) {
        same($row[$column], $customer[$column] ?? '', 'manual contact remains a string: ' . $column);
    }
    same($row['user_id'] === null ? null : (int)$row['user_id'], $customer['mode'] === 'user' ? 7 : null, 'nullable guest user_id is retained');
    same($row['notes'], null, 'optional notes remain nullable');
    same($row['status'], 'confirmed', 'manual booking is confirmed');
    same((int)$pdo->query("SELECT COUNT(*) FROM cms_res_booking_events WHERE event_type = 'created'")->fetchColumn(), 1, 'manual creation records actual history');
    same($pdo->inTransaction(), false, 'manual creation commits');
}

$pdo = fixture();
$_POST += ['mode' => 'user', 'user_id' => '8', 'resource_id' => '1', 'booking_date' => tomorrow(),
    'start_time' => '09:00', 'end_time' => '09:30', 'party_size' => '1'];
$rejectedCustomer = runFile('admin/res_booking_add.php');
same(str_contains($rejectedCustomer, 'user@example.test'), true, 'Confirmed customer still offered');
same(str_contains($rejectedCustomer, 'pending@example.test'), false, 'Pending customer excluded');
same(str_contains($rejectedCustomer, 'Účet už není dostupný'), true, 'Explain the unavailable account');
same((int)$pdo->query('SELECT COUNT(*) FROM cms_res_bookings')->fetchColumn(), 0, 'No booking for a pending account');
same($pdo->inTransaction(), false, 'Unavailable account rolls back');

function resourcePost(): array
{
    $hours = [];
    for ($day = 0; $day < 7; $day++) {
        $hours[$day] = ['open_time' => '09:00', 'close_time' => '11:00'];
    }
    return ['csrf_token' => csrfToken(), 'schedule_complete' => '1', 'id' => '1', 'name' => 'Edited room', 'slug' => 'room-1', 'slot_mode' => 'range',
        'capacity' => '5', 'max_concurrent' => '1', 'hours' => $hours, 'allow_guests' => '1', 'reminder_hours_before' => '24',
        'blocked_dates' => [tomorrow()], 'blocked_reasons' => [''], 'blocked_ids' => ['0']];
}
foreach (['hours', 'slots', 'capacity', 'blocked_date', 'conflict', 'max_advance_days', 'min_advance_hours',
    'cancellation_hours', 'max_concurrent', 'slot_duration_min', 'description', 'reminder_message'] as $problem) {
    $pdo = fixture();
    $before = snapshot($pdo);
    $_POST = resourcePost();
    if ($problem === 'hours') {
        unset($_POST['hours'][2]);
    } elseif ($problem === 'slots') {
        $_POST['slot_mode'] = 'slots';
        $_POST['slots'] = [['start_time' => ['09:00', '09:00'], 'end_time' => ['10:00', '10:00'], 'max_bookings' => ['1', '2']]];
    } elseif ($problem === 'blocked_date') {
        $_POST['blocked_dates'][0] = "2026-04-0\x001";
    } elseif ($problem === 'conflict') {
        $_POST['blocked_ids'] = ['9'];
    } elseif (in_array($problem, ['description', 'reminder_message'], true)) {
        $_POST[$problem] = str_repeat('a', 65536);
    } else {
        $_POST[$problem] = '1.5';
    }
    $error = $problem === 'hours' ? 'incomplete' : $problem;
    same(runFile('admin/res_resource_save.php'), '/admin/res_resource_form.php?id=1&err=' . $error, 'resource validation: ' . $problem);
    same(snapshot($pdo), $before, 'rejected schedule preserves original: ' . $problem);
    same($pdo->inTransaction(), false, 'no open transaction: ' . $problem);
}
foreach ([false, true] as $existing) {
    $pdo = fixture();
    $pdo->prepare('INSERT INTO cms_res_blocked (id, resource_id, blocked_date, reason) VALUES (2, 2, ?, ?)')->execute([tomorrow(), 'Other resource']);
    $_POST = resourcePost();
    if ($existing) {
        $pdo->prepare('INSERT INTO cms_res_blocked (id, resource_id, blocked_date, reason) VALUES (1, 1, ?, ?)')->execute([tomorrow(), 'Previous reason']);
        $_POST['blocked_ids'] = ['1'];
    }
    same(runFile('admin/res_resource_save.php'), '/admin/res_resources.php', 'blank block reason saves through actual handler');
    same($pdo->query('SELECT reason FROM cms_res_blocked WHERE resource_id = 1')->fetchColumn(), '', 'block reason is an empty string');
    same($pdo->query('SELECT reason FROM cms_res_blocked WHERE resource_id = 2')->fetchColumn(), 'Other resource', 'other resource block is untouched');
    same($pdo->query('SELECT name FROM cms_res_resources WHERE id = 1')->fetchColumn(), 'Edited room', 'resource update commits with blank reason');
    same((int)$pdo->query('SELECT COUNT(*) FROM cms_res_hours WHERE resource_id = 1')->fetchColumn(), 7, 'all availability rules persist');
    same($pdo->inTransaction(), false, 'resource save commits');
}
$pdo = fixture();
$before = snapshot($pdo);
$pdo->exec("CREATE TRIGGER fail_block BEFORE INSERT ON cms_res_blocked BEGIN SELECT RAISE(ABORT, 'isolated failure'); END");
$_POST = resourcePost();
same(runFile('admin/res_resource_save.php'), '/admin/res_resource_form.php?id=1&err=save', 'real block failure takes save-error path');
same(snapshot($pdo), $before, 'late resource-save failure rolls back resource and schedule changes');
same($GLOBALS['effects'], [], 'failed resource save writes no audit log');
same($pdo->inTransaction(), false, 'failed resource save releases transaction');

// Render and submit the public range form using real validation and actual INSERT SQL.
foreach (['09:00' => '09:30', '09:15' => '09:45'] as $open => $boundary) {
    $pdo = fixture();
    $close = $open === '09:00' ? '11:00' : '11:15';
    $pdo->prepare('UPDATE cms_res_hours SET open_time = ?, close_time = ?')->execute([$open . ':00', $close . ':00']);
    booking($pdo, ['start_time' => $boundary . ':00', 'end_time' => $close . ':00']);
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_GET = ['slug' => 'room-1', 'date' => tomorrow()];
    $_POST = [];
    $xpath = dom(runFile('reservations/book.php'));
    same($xpath->query('//input[@name="captcha" or @name="captcha_id"]')->length, 0, 'signed-in booking has no guest challenge');
    same($xpath->query('//select[@name="start_time"]/option[@value="' . $open . '"]')->length, 1, 'free range start is offered');
    same($xpath->query('//select[@name="start_time"]/option[@value="' . $boundary . '"]')->length, 0, 'occupied boundary is not offered as a start');
    same($xpath->query('//select[@name="start_time"]/option[@value="' . $close . '"]')->length, 0, 'closing boundary is not a start');
    same($xpath->query('//select[@name="end_time"]/option[@value="' . $boundary . '"]')->length, 1, 'adjacent booking start remains a valid end');
    same($xpath->query('//select[@name="end_time"]/option[@value="' . $close . '"]')->length, 0, 'occupied closing boundary is not offered as an end');
    same($xpath->query('//label[@for="end_time"]')->length, 1, 'range end has a label');
    same($xpath->query('//fieldset/legend[@id="reservation-time-legend"]')->length, 1, 'range controls retain their legend');

    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = ['csrf_token' => csrfToken(), 'start_time' => $open, 'end_time' => $close, 'party_size' => '1', 'notes' => 'Preserved note'];
    $before = snapshot($pdo);
    $xpath = dom(runFile('reservations/book.php'));
    same(snapshot($pdo), $before, 'overlapping range is rejected without partial writes');
    same($GLOBALS['effects'], [], 'overlapping range sends no mail or log');
    same($xpath->query('//*[@role="alert"]')->length, 1, 'overlap rejection has an alert');
    same($xpath->query('//select[@name="end_time" and @aria-invalid="true"]')->length, 1, 'overlap error is attached to the end control');
    same($xpath->query('//select[@name="end_time"]/option[@value="' . $boundary . '"]')->length, 1, 'adjacent end survives error regeneration');
    same($xpath->query('//select[@name="end_time"]/option[@value="' . $close . '" and @selected and @disabled]')->length, 1, 'submitted unavailable end remains visible without being selectable');
    same($xpath->query('//textarea[@name="notes"]')->item(0)->textContent, 'Preserved note', 'range rejection preserves typed notes');
    same($pdo->inTransaction(), false, 'overlap rejection rolls back');

    $_POST['end_time'] = $boundary;
    same(runFile('reservations/book.php'), '/reservations/my.php?msg=ok', 'adjacent public range commits');
    same((int)$pdo->query('SELECT COUNT(*) FROM cms_res_bookings')->fetchColumn(), 2, 'only the adjacent booking is inserted');
    $row = $pdo->query('SELECT * FROM cms_res_bookings ORDER BY id DESC LIMIT 1')->fetch();
    same($row['start_time'], $open . ':00', 'adjacent start persists');
    same($row['end_time'], $boundary . ':00', 'adjacent end persists');
    same(count($pdo->lockingReads), 6, 'signed-in public booking includes the account lock');
    same($pdo->inTransaction(), false, 'adjacent public creation commits');
}
$pdo = fixture();
booking($pdo, ['end_time' => '11:00:00']);
$_GET = ['slug' => 'room-1', 'date' => tomorrow()];
$_POST = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
$xpath = dom(runFile('reservations/book.php'));
same($GLOBALS['renderedPage']['view_data']['slotsEmpty'], true, 'fully occupied range has no artificial closing-time start');
same($xpath->query('//form')->length, 0, 'fully occupied range does not offer an unusable form');

$pdo = fixture();
$_GET = ['slug' => 'room-1', 'date' => tomorrow()];
$_POST += ['start_time' => '09:00', 'end_time' => '10:00', 'party_size' => '1.5', 'notes' => ['invalid']];
$xpath = dom(runFile('reservations/book.php'));
same($xpath->query('//*[@name="party_size" and @aria-invalid="true"]')->length, 1, 'noninteger headcount cannot silently become one');
same($xpath->query('//*[@name="notes" and @aria-invalid="true"]')->length, 1, 'malformed notes rejected without warnings');
same((int)$pdo->query('SELECT COUNT(*) FROM cms_res_bookings')->fetchColumn(), 0, 'malformed form creates no booking');

// No-show follows the detail UI's existing previous-date rule and named consent.
foreach (['confirmed', 'completed'] as $status) {
    foreach (['today', 'tomorrow'] as $day) {
        $pdo = fixture();
        $date = (new \DateTimeImmutable($day))->format('Y-m-d');
        $bookingId = booking($pdo, ['booking_date' => $date, 'status' => $status]);
        $before = snapshot($pdo);
        $_POST += ['booking_id' => (string)$bookingId, 'action' => 'no_show', 'confirm_reservation_status_no_show' => '1', 'admin_note' => 'Do not save'];
        $response = runFile('admin/res_booking_save.php');
        same(str_contains($response, 'error=no_show_not_available'), true, 'premature no-show is rejected: ' . $status . '/' . $day);
        same(snapshot($pdo), $before, 'premature no-show preserves status, note, tokens and history');
        same($GLOBALS['effects'], [], 'premature no-show emits no log or mail');
        parse_str((string)parse_url($response, PHP_URL_QUERY), $_GET);
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $xpath = dom(runFile('admin/res_booking_detail.php'));
        same($xpath->query('//*[@role="alert"]')->length, 1, 'temporal rejection renders an accessible alert');
        same($xpath->query('//*[@id="reservation-status-error"]')->length, 1, 'temporal rejection uses an existing message target');
        same($xpath->query('//input[@name="confirm_reservation_status_no_show"]')->length, 0, 'premature no-show remains unavailable in the detail');
        if ($day === 'tomorrow' && $status === 'confirmed') {
            $pdo->beginTransaction();
            same(reservationValidateBookingInsert($pdo, 1, $date, '09:00', '10:00', 1)['error'], 'capacity', 'rejected no-show does not free future capacity');
            $pdo->rollBack();
        }
    }
}
foreach (['confirmed', 'completed'] as $status) {
    $pdo = fixture();
    $bookingId = booking($pdo, ['booking_date' => (new \DateTimeImmutable('yesterday'))->format('Y-m-d'), 'status' => $status]);
    $_POST += ['booking_id' => (string)$bookingId, 'action' => 'no_show', 'confirm_reservation_status_cancel' => '1'];
    $before = snapshot($pdo);
    $response = runFile('admin/res_booking_save.php');
    same(str_contains($response, 'error=status_confirm_required'), true, 'wrong confirmation cannot authorize no-show');
    same(snapshot($pdo), $before, 'unconfirmed no-show preserves all data');
    same($GLOBALS['effects'], [], 'unconfirmed no-show emits no log or mail');
    $submitted = $_POST;
    parse_str((string)parse_url($response, PHP_URL_QUERY), $_GET);
    $_POST = [];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $xpath = dom(runFile('admin/res_booking_detail.php'));
    same($xpath->query('//*[@role="alert" and @aria-atomic="true"]')->length, 1, 'no-show consent error renders an atomic alert');
    same($xpath->query('//input[@name="confirm_reservation_status_no_show" and @aria-invalid="true" and not(@checked)]')->length, 1, 'no-show consent error marks an unchecked confirmation');
    same($xpath->query('//*[@id="reservation-status-confirm-no-show-error"]')->length, 1, 'no-show consent error has field-level text');
    $_POST = $submitted;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST['confirm_reservation_status_no_show'] = '1';
    $_POST['admin_note'] = 'Checked absence';
    same(str_contains(runFile('admin/res_booking_save.php'), 'ok=1'), true, 'confirmed previous-day no-show succeeds');
    same($pdo->query('SELECT status FROM cms_res_bookings')->fetchColumn(), 'no_show', 'valid no-show status persists');
    same($pdo->query('SELECT admin_note FROM cms_res_bookings')->fetchColumn(), 'Checked absence', 'valid no-show note persists');
    same((int)$pdo->query("SELECT COUNT(*) FROM cms_res_booking_events WHERE event_type = 'no_show'")->fetchColumn(), 1, 'valid no-show records one event');
    same(count($GLOBALS['effects']), 2, 'valid no-show emits one audit log and one intercepted mail');
    same(str_contains(runFile('admin/res_booking_save.php'), 'error=status_conflict'), true, 'no-show replay is rejected by the original status guard');
    same(count($GLOBALS['effects']), 2, 'no-show replay emits no duplicate side effects');
}

// Follow the real list link to detail; never synthesize hidden or inherited consent.
$pdo = fixture();
$bookingId = booking($pdo, ['status' => 'pending']);
booking($pdo, ['status' => 'pending', 'start_time' => '10:00:00', 'end_time' => '11:00:00']);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_POST = [];
$_GET = ['resource_id' => '1', 'status' => 'pending'];
$before = snapshot($pdo);
$xpath = dom(runFile('admin/res_bookings.php'));
same(snapshot($pdo), $before, 'list navigation does not change reservation data');
same($xpath->query('//form[@action="res_booking_save.php"]')->length, 0, 'list has no broken consent-free status POST');
$links = $xpath->query('//td[@class="actions"]/a');
same($links->length, 2, 'each pending row offers a review link');
foreach ($links as $link) {
    same($link->getElementsByTagName('span')->item(0)->getAttribute('class'), 'sr-only', 'review link includes a screen-reader booking identity');
    same(str_contains($link->textContent, '#'), true, 'review link names its booking');
    parse_str((string)parse_url($link->getAttribute('href'), PHP_URL_QUERY), $params);
    same(str_contains($params['redirect'], 'status=pending'), true, 'review navigation retains the status filter');
    same(str_contains($params['redirect'], 'resource_id=1'), true, 'review navigation retains the resource filter');
    $_GET = $params;
    $detail = dom(runFile('admin/res_booking_detail.php'));
    foreach (['approve', 'reject'] as $action) {
        same($detail->query('//input[@type="checkbox" and @name="confirm_reservation_status_' . $action . '" and @required and not(@checked)]')->length, 1, 'review offers fresh named confirmation: ' . $action);
        same($detail->query('//label[@for="confirm-reservation-status-' . $action . '"]')->length, 1, 'confirmation is labeled: ' . $action);
    }
    same($detail->query('//input[@type="hidden" and starts-with(@name, "confirm_")]')->length, 0, 'detail does not bypass consent with a hidden field');
}
same(snapshot($pdo), $before, 'following review links changes no booking data');
foreach (['approve' => 'confirmed', 'reject' => 'rejected'] as $action => $status) {
    $pdo = fixture();
    $bookingId = booking($pdo, ['status' => 'pending']);
    $_POST += ['booking_id' => (string)$bookingId, 'action' => $action];
    $before = snapshot($pdo);
    $response = runFile('admin/res_booking_save.php');
    same(str_contains($response, 'error=status_confirm_required'), true, 'direct status POST still needs consent: ' . $action);
    same(snapshot($pdo), $before, 'unconfirmed status action preserves state and history: ' . $action);
    same($GLOBALS['effects'], [], 'unconfirmed status action sends no mail: ' . $action);
    $submitted = $_POST;
    parse_str((string)parse_url($response, PHP_URL_QUERY), $_GET);
    $_POST = [];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $xpath = dom(runFile('admin/res_booking_detail.php'));
    same($xpath->query('//*[@role="alert" and @aria-atomic="true"]')->length, 1, 'review consent error renders an atomic alert: ' . $action);
    same($xpath->query('//input[@name="confirm_reservation_status_' . $action . '" and @aria-invalid="true" and not(@checked)]')->length, 1, 'review consent error marks unchecked confirmation: ' . $action);
    same($xpath->query('//*[@id="reservation-status-confirm-' . $action . '-error"]')->length, 1, 'review consent error has field-level text: ' . $action);
    $_POST = $submitted;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST['confirm_reservation_status_' . $action] = '1';
    same(str_contains(runFile('admin/res_booking_save.php'), 'ok=1'), true, 'confirmed review action succeeds: ' . $action);
    same($pdo->query('SELECT status FROM cms_res_bookings')->fetchColumn(), $status, 'confirmed review action persists: ' . $action);
    same((int)$pdo->query('SELECT COUNT(*) FROM cms_res_booking_events')->fetchColumn(), 1, 'confirmed review action records one event: ' . $action);
}

$pdo = fixture();
$bookingId = booking($pdo, ['status' => 'pending']);
$_POST += ['booking_id' => (string)$bookingId, 'action' => 'approve', 'confirm_reservation_status_approve' => '1'];
$before = snapshot($pdo);
$_POST['csrf_token'] = 'wrong';
same(runFile('admin/res_booking_save.php'), 'csrf-rejected', 'status handler retains CSRF guard');
same(snapshot($pdo), $before, 'CSRF rejection writes nothing');
$_POST['csrf_token'] = csrfToken();
$GLOBALS['authorized'] = false;
same(runFile('admin/res_booking_save.php'), 'forbidden', 'status handler retains capability guard');
same(snapshot($pdo), $before, 'unauthorized status POST writes nothing');
$GLOBALS['authorized'] = true;
$GLOBALS['moduleEnabled'] = false;
same(runFile('admin/res_booking_save.php'), 'module-disabled', 'status handler retains module guard');
same(snapshot($pdo), $before, 'disabled-module status POST writes nothing');

$pdo = fixture();
for ($i = 0; $i < 261; $i++) {
    booking($pdo, ['notes' => 'A & B']);
}
$_GET = ['resource_id' => '1', 'status' => 'confirmed', 'q' => 'A & B', 'strana' => '7'];
$xpath = dom(runFile('admin/res_bookings.php'));
same($xpath->query('//nav[@aria-labelledby]//span[@aria-current="page" and normalize-space(.)="Stránka 7 z 14"]')->length, 1, 'Current page and total announced');
same($xpath->query('//nav//a')->length <= 10, true, 'Pager does not grow with the number of bookings');
foreach (['prev' => 6, 'next' => 8] as $rel => $target) {
    $href = $xpath->evaluate('string(//nav//a[@rel="' . $rel . '"]/@href)');
    parse_str((string)parse_url($href, PHP_URL_QUERY), $params);
    same($params, ['q' => 'A & B', 'resource_id' => '1', 'status' => 'confirmed', 'strana' => (string)$target], 'Retain booking filters');
}
same($xpath->query('//nav//a[@aria-label="Stránka 14 z 14"]')->length, 1, 'Last page remains directly reachable');
$_GET = [];
$pdo = fixture();
$today = date('Y-m-d');
$pastDate = date('Y-m-d', strtotime('yesterday'));
$missed = booking($pdo, ['status' => 'pending', 'booking_date' => $pastDate]);
$finished = booking($pdo, ['booking_date' => $pastDate]);
booking($pdo, ['status' => 'completed', 'booking_date' => $today]);
booking($pdo, ['status' => 'cancelled', 'resource_id' => 999]);
booking($pdo, ['status' => 'completed', 'user_id' => 8]);
$waiting = booking($pdo, ['status' => 'pending', 'notes' => '100%_!']);
$before = snapshot($pdo);
$_SERVER['REQUEST_METHOD'] = 'GET';
$xpath = dom(runFile('reservations/my.php'));
same($xpath->query('//*[@aria-labelledby="reservations-past"]/tbody/tr')->length, 2, 'completed today and confirmed yesterday visible before cron');
same($xpath->query('//*[@aria-labelledby="reservations-upcoming"]/tbody/tr')->length, 1, 'only future booking has actions');
same($xpath->query('//*[@aria-labelledby="reservations-cancelled"]/tbody/tr')->length, 2, 'expired unapproved and deleted resource visible');
same($xpath->query('//th[@scope="row" and contains(., "Odstraněný zdroj") and not(a)]')->length, 1, 'no dead link for deleted resource');
same($xpath->query('//th[@scope="row"]/a[contains(@href,"room-1")]')->length, 4, 'public resource links retained');
same(snapshot($pdo), $before, 'reading my bookings does not change any booking or event');
$_GET = ['id' => (string)$missed];
$xpath = dom(runFile('admin/res_booking_detail.php'));
same($xpath->query('//form[@action="res_booking_save.php"]')->length, 0, 'expired pending has no stale actions');
same(snapshot($pdo), $before, 'admin detail does not mutate bookings');
$_GET = ['resource_id' => '1', 'status' => 'pending', 'q' => '%_!'];
$xpath = dom(runFile('admin/res_bookings.php'));
same($xpath->query('//td[@class="actions"]/a')->length, 1, 'pending list and literal LIKE match');
same(snapshot($pdo), $before, 'admin list does not mutate bookings');
$_SERVER['REQUEST_METHOD'] = 'POST';
foreach (['approve', 'reject', 'complete'] as $action) {
    $_POST = ['csrf_token' => csrfToken(), 'booking_id' => (string)$missed, 'action' => $action,
        'admin_note' => 'do not save', 'confirm_reservation_status_' . $action => '1'];
    same(str_contains(runFile('admin/res_booking_save.php'), 'error=status_conflict'), true, 'expired pending rejects ' . $action);
    same(snapshot($pdo), $before, 'expired review cannot change status, note or history');
}
same($GLOBALS['effects'], [], 'expired review sends no email or audit event');
same(reservationCompareAndSetBookingStatus($pdo, $finished, 'confirmed', 'cancelled'), false, 'cannot cancel elapsed visit');
same(reservationCompareAndSetBookingStatus($pdo, $finished, 'confirmed', 'completed'), true, 'elapsed confirmed visit can be completed');
$review = reservationResourceOpenBookings($pdo)[1];
$pdo->beginTransaction();
same(reservationLockBookingResource($pdo, 1)['id'] == 1, true, 'resource locked before reviewing bookings');
same(reservationResourceOpenBookings($pdo, 1)[1], $review, 'locked removal review matches list');
$pdo->rollBack();
same(array_keys($review), [$waiting], 'only open bookings in removal review');
$pdo->exec("UPDATE cms_res_bookings SET status='confirmed' WHERE id = $waiting");
same(reservationResourceDeleteReview(1, 'Room', $review) !== reservationResourceDeleteReview(1, 'Room', reservationResourceOpenBookings($pdo)[1]), true, 'same count but changed review needs confirmation');
$pdo->exec("DROP TABLE cms_res_booking_events");
$_POST = ['csrf_token' => csrfToken(), 'booking_id' => (string)$waiting, 'action' => 'cancel', 'confirm_reservation_status_cancel' => '1'];
try {
    runFile('admin/res_booking_save.php');
    throw new RuntimeException('Status change without history unexpectedly succeeded.');
} catch (\PDOException $expected) {
    same($pdo->inTransaction(), false, 'failed event releases transaction');
    same($pdo->query("SELECT status FROM cms_res_bookings WHERE id=$waiting")->fetchColumn(), 'confirmed', 'failed history rolls status back');
    same($GLOBALS['effects'], [], 'failed history sends no email or audit event');
}

foreach (['account', 'public_token'] as $source) {
    $pdo = fixture();
    $pdo->exec('UPDATE cms_res_resources SET cancellation_hours = 0');
    $visit = booking($pdo, ['user_id' => $source === 'account' ? 7 : null]);
    $before = snapshot($pdo);
    $account = $source === 'account';
    $path = $account ? 'reservations/cancel.php' : 'reservations/cancel_booking.php';
    $field = $account ? 'confirm_cancel_' . $visit : 'confirm_cancel';
    $fields = $account ? ['booking_id' => (string)$visit] : ['token' => str_repeat('a', 32)];
    $view = $account ? 'reservations/my.php' : $path;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_GET = $account ? ['msg' => 'cancelled'] : $fields;
    $markup = runFile($view);
    $xpath = dom($markup);
    same(str_contains($markup, 'Rezervace byla zrušena.'), false, 'GET cannot forge a cancellation status');
    $selector = '//form/fieldset[legend]/input[@name="' . $field . '"]';
    same($xpath->query($selector . '[@required and not(@checked) and @value="1"]')->length, 1, 'explicit confirmation with legend');
    same($xpath->query('//label[@for=' . $selector . '/@id]')->length, 1, 'confirmation has a label');
    if ($account) {
        same($xpath->query('//button[contains(., "Room") and contains(., "09:00")]')->length, 1, 'specific action name for each booking');
    }
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_GET = [];
    $_POST = $fields + [$field => '1'];
    same(runFile($path), 'csrf-rejected', 'confirmation never replaces CSRF');
    $_POST = ['csrf_token' => csrfToken()] + ($account ? ['booking_id' => [$visit]] : ['token' => ['a']]);
    same(runFile($path), $account ? '/reservations/my.php?msg=cancel_error' : '/reservations/index.php', 'array identifier rejected');
    $_POST = ['csrf_token' => csrfToken()] + $fields + [$field => ['1']];
    $result = runFile($path);
    if ($account) {
        same($result, '/reservations/my.php?msg=cancel_error', 'account receives actionable error');
        $_GET = ['msg' => 'cancel_error'];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $result = runFile($view);
        $_SERVER['REQUEST_METHOD'] = 'POST';
    }
    $xpath = dom($result);
    same($xpath->query($selector . '[@aria-invalid="true" and @aria-describedby and not(@checked)]')->length, 1, 'invalid consent stays unchecked and gets a linked error');
    same($xpath->query('//*[@role="alert"]')->length, 1, 'cancellation error announced once');
    same(snapshot($pdo), $before, 'no change before explicit confirmation');
    same($GLOBALS['effects'], [], 'no mail before explicit confirmation');
    $_POST[$field] = '1';
    $GLOBALS['failNotice'] = true;
    $result = runFile($path);
    unset($GLOBALS['failNotice']);
    if ($account) {
        same($result, '/reservations/my.php?msg=cancelled', 'account redirects after success');
        $_GET = ['msg' => 'cancelled'];
        $_SERVER['REQUEST_METHOD'] = 'HEAD';
        runFile($view);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $result = runFile($view);
        same(str_contains(runFile($view), 'Rezervace byla zrušena.'), false, 'account status is one use');
    }
    $xpath = dom($result);
    same($xpath->query('//*[@role="status" and contains(.,"zrušena") and contains(.,"nepodařilo")]')->length, 1, 'mail failure does not mask cancellation');
    $after = snapshot($pdo);
    same($after['cms_res_bookings'][0]['status'], 'cancelled', 'cancellation committed');
    same(count($after['cms_res_booking_events']), 1, 'event committed exactly once');
    same($after['cms_res_booking_events'][0]['metadata_json'], json_encode(['source' => $source]), 'no personal link in history');
    runFile($path);
    same(snapshot($pdo), $after, 'cancellation replay never adds history');
    same(count($GLOBALS['effects']), 1, 'no second mail after replay');
}

$pdo = fixture();
$_GET = ['slug' => 'room-1', 'date' => tomorrow()];
$_POST += ['start_time' => '09:00', 'end_time' => '09:30', 'party_size' => '1', 'notes' => ''];
$GLOBALS['failNotice'] = true;
same(runFile('reservations/book.php'), '/reservations/my.php?msg=ok', 'committed booking survives an exception in mail delivery');
unset($GLOBALS['failNotice']);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['msg' => 'cancel_error'];
same(str_contains(runFile('reservations/my.php'), 'role="alert"'), false, 'a stale error URL cannot turn a creation notice into a cancellation failure');
$_GET = ['msg' => 'ok'];
same(str_contains(runFile('reservations/my.php'), 'Akci neopakujte'), true, 'account distinguishes creation from mail delivery');
same(count(snapshot($pdo)['cms_res_booking_events']), 1, 'created event committed before mail');

echo 'OK: ' . $checks . ' reservation audit checks; canonical isolated SQLite schema; no application DB/HTTP/mail.' . PHP_EOL;
