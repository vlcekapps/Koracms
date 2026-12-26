<?php

declare(strict_types=1);

require_once __DIR__ . '/test_sqlite.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASE_URL', '');
require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/definitions.php';
require_once dirname(__DIR__) . '/lib/event_transfer.php';

function normalizeHttpExternalUrl(string $target): string
{
    return $target === 'https://example.org/' ? $target : '';
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function checkTransfer(bool $ok, string $context): void
{
    if (!$ok) {
        throw new RuntimeException($context);
    }
}

final class EventTransferDatabase extends \KoraTestSqlite
{
    public function __construct(bool $stringify)
    {
        parent::__construct('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_STRINGIFY_FETCHES => $stringify,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->exec("CREATE TABLE cms_event_types (id INTEGER PRIMARY KEY, legacy_key TEXT UNIQUE,
            title, slug TEXT UNIQUE, description, meta_title, meta_description, is_active INTEGER DEFAULT 1,
            sort_order INTEGER DEFAULT 0, created_at, updated_at);
            CREATE TABLE cms_places (id INTEGER PRIMARY KEY, name, slug TEXT UNIQUE, place_kind, excerpt, description,
            url, image_file, category, address, locality, latitude, longitude, contact_phone, contact_email, opening_hours,
            meta_title, meta_description, is_published INTEGER DEFAULT 1, sort_order INTEGER DEFAULT 0,
            status TEXT DEFAULT 'published', deleted_at, created_at, updated_at);
            CREATE TABLE cms_events (id INTEGER PRIMARY KEY, title, slug TEXT UNIQUE, event_kind, event_type_id INTEGER,
            place_id INTEGER, recurrence_group_id, excerpt, description, program_note, location, organizer_name,
            organizer_email, registration_url, price_note, accessibility_note, image_file, event_date, event_end,
            is_published INTEGER DEFAULT 1, status TEXT DEFAULT 'published', publish_at, unpublish_at, admin_note,
            deleted_at, created_at, updated_at, preview_token);
            CREATE TABLE cms_redirects (old_path TEXT PRIMARY KEY)");
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $query), $options);
    }
}

$export = (string)file_get_contents(dirname(__DIR__) . '/admin/export.php');
foreach ([false, true] as $stringify) {
    $upgrade = new EventTransferDatabase($stringify);
    $upgrade->createFunction('NOW', static fn (): string => '2026-01-01 10:00:00');
    $upgrade->exec("INSERT INTO cms_events (id, event_kind) VALUES (1, 'workshop'), (2, 'general')");
    checkTransfer(migrateLegacyEventTypes($upgrade, true, true), 'Legacy upgrade skipped');
    checkTransfer((int)$upgrade->query('SELECT COUNT(event_type_id) FROM cms_events')->fetchColumn() === 2, 'Legacy types not attached');
    $upgrade->exec("UPDATE cms_events SET event_type_id = NULL;
        DELETE FROM cms_event_types WHERE legacy_key = 'workshop'");
    checkTransfer(!migrateLegacyEventTypes($upgrade, false, false), 'Repeating upgrade must be a no-op');
    checkTransfer((int)$upgrade->query('SELECT COUNT(event_type_id) FROM cms_events')->fetchColumn() === 0
        && (int)$upgrade->query("SELECT COUNT(*) FROM cms_event_types WHERE legacy_key = 'workshop'")->fetchColumn() === 0,
        'Upgrade restored removed types or links');

    $source = new EventTransferDatabase($stringify);
    $source->exec("INSERT INTO cms_event_types (id, legacy_key, title, slug) VALUES
        (1, 'workshop', 'Dílna', 'dilna'), (2, NULL, 'Ples', 'ples'), (3, NULL, 'Kurz', 'kurz');
        INSERT INTO cms_places (id, name, slug, latitude, longitude, deleted_at) VALUES
        (1, 'Sál', 'sal', 50, 14, NULL), (2, 'Park', 'park', 50, NULL, '2026-03-01 12:00:00');
        INSERT INTO cms_events (id, title, slug, event_type_id, place_id, recurrence_group_id, event_date, deleted_at, preview_token) VALUES
        (1, 'A', 'a', 1, 1, 'abc', '2027-01-31 13:15:00', NULL, 'secret'),
        (2, 'B', 'b', 2, 2, 'abc', '2027-02-28 13:15:00', '2026-02-01 12:00:00', NULL),
        (3, 'C', 'c', 3, 5, '', '2027-03-31 13:15:00', NULL, NULL)");
    $data = [];
    foreach (['event_types', 'places', 'events'] as $table) {
        checkTransfer(preg_match("/'$table'\s*=>\s*\"(SELECT [^\"]+ FROM cms_$table)\"/", $export, $match) === 1, 'Missing export: ' . $table);
        $data[$table] = $source->query($match[1] . ' ORDER BY id')->fetchAll();
    }
    checkTransfer(!array_key_exists('preview_token', $data['events'][0]), 'Preview token leaked');
    $dst = new EventTransferDatabase($stringify);
    $dst->exec("INSERT INTO cms_event_types (id, legacy_key, title, slug) VALUES
        (7, 'workshop', 'Workshop', 'workshop'), (3, NULL, 'Místní', 'mistni');
        INSERT INTO cms_places (id, name, slug) VALUES (5, 'Jiné místo', 'jine');
        INSERT INTO cms_events (id, title, slug, recurrence_group_id) VALUES (9, 'Místní', 'local', 'abc');
        INSERT INTO cms_redirects VALUES ('/events/a')");
    try {
        importEventContent($dst, $data);
        throw new RuntimeException('Transaction not enforced');
    } catch (LogicException $expected) {
    }
    $dst->beginTransaction();
    importEventContent($dst, $data);
    $rows = $dst->query('SELECT * FROM cms_events ORDER BY id')->fetchAll();
    checkTransfer(count($rows) === 4 && $rows[3]['title'] === 'Místní', 'Unexpected events');
    checkTransfer((int)$rows[0]['event_type_id'] === 7 && (int)$rows[0]['place_id'] === 1, 'Legacy mapping');
    checkTransfer($rows[0]['slug'] === 'a-2' && $rows[0]['status'] === 'published' && $rows[0]['preview_token'] === null, 'Public event');
    checkTransfer($rows[1]['deleted_at'] === '2026-02-01 12:00:00' && (int)$rows[1]['event_type_id'] === 2, 'Event trash or type');
    checkTransfer($rows[2]['event_type_id'] === null && $rows[2]['place_id'] === null, 'Foreign links');
    checkTransfer(!empty($rows[0]['recurrence_group_id']) && $rows[0]['recurrence_group_id'] !== 'abc'
        && $rows[0]['recurrence_group_id'] === $rows[1]['recurrence_group_id'], 'Series merged or lost');
    $park = $dst->query('SELECT * FROM cms_places WHERE id = 2')->fetch();
    checkTransfer($park['latitude'] === null && $park['longitude'] === null && $park['deleted_at'] !== null, 'Place trash or coordinates');
    importEventContent($dst, $data);
    checkTransfer($dst->query('SELECT * FROM cms_events ORDER BY id')->fetchAll() === $rows, 'Import not idempotent');

    $old = ['id' => 11, 'event_date' => '2027-01-01 12:00:00', 'image_file' => '../photo.png', 'registration_url' => 'bad'];
    $summary = importEventContent($dst, ['events' => [
        $old, ['id' => 12, 'event_date' => '2027-02-29 12:00:00'],
        ['id' => 13, 'event_end' => '2026-12-01 11:00:00'] + $old,
        ['id' => 14, 'publish_at' => '2027-02-01 12:00:00', 'unpublish_at' => '2027-01-01 12:00:00'] + $old,
        ['id' => 15, 'deleted_at' => 'bad'] + $old,
    ]]);
    $saved = $dst->query('SELECT * FROM cms_events WHERE id > 9')->fetchAll();
    checkTransfer(count($saved) === 1 && (int)$saved[0]['id'] === 11 && count($summary) === 2, 'Malformed rows or missing warning');
    checkTransfer($saved[0]['status'] === 'draft' && !(int)$saved[0]['is_published']
        && $saved[0]['image_file'] === '' && $saved[0]['registration_url'] === '', 'Unsafe legacy draft');
    $legacy = ['event_kind' => 'workshop', 'deleted_at' => null] + $old;
    importEventContent($dst, ['events' => [
        ['id' => 16, 'event_type_id' => null] + $legacy,
        ['id' => 17] + $legacy,
    ]]);
    $types = $dst->query('SELECT event_type_id, event_kind FROM cms_events WHERE id >= 16 ORDER BY id')->fetchAll();
    checkTransfer($types[0]['event_type_id'] === null && $types[0]['event_kind'] === ''
        && (int)$types[1]['event_type_id'] === 7, 'Explicit opt-out and legacy type are distinct');
    $dst->commit();

    checkTransfer(eventTypeFilterValue('all') !== 'all' && eventTypeFilterValue('workshop') === 'workshop', 'Ambiguous filter');
    $dst->exec("UPDATE cms_events SET event_kind = 'workshop' WHERE id = 3");
    foreach ([[7, 'workshop', [1, 3, 17]], [2, null, [2]]] as [$id, $legacy, $expectedIds]) {
        [$sql, $params] = eventTypeFilterSql(['id' => $id, 'slug' => 'workshop', 'legacy_key' => $legacy]);
        $stmt = $dst->prepare("SELECT e.id FROM cms_events e WHERE $sql ORDER BY e.id");
        $stmt->execute($params);
        checkTransfer(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)) === $expectedIds, 'Custom type claimed legacy row');
    }
}
$eventTypes = [['slug' => 'all', 'title' => 'Klub All']];
$selectedType = eventTypeFilterValue('all');
ob_start();
require dirname(__DIR__) . '/themes/default/views/modules/events-index.php';
$dom = new DOMDocument();
$dom->loadHTML('<?xml encoding="UTF-8">' . ob_get_clean(), LIBXML_NOERROR | LIBXML_NOWARNING);
$xpath = new DOMXPath($dom);
checkTransfer($xpath->query('//label[@for="events-filter-type"]')->length === 1, 'Missing type filter label');
$options = '//select[@id="events-filter-type" and @name="typ"]/option';
checkTransfer($xpath->query($options . '[@value="all"]')->length === 1
    && $xpath->query($options . '[@selected and @value="type:all"]')->length === 1, 'Ambiguous type selection');

echo "OK: Event and place JSON round trip, legacy trash, references, validation, repeat import and type filters\n";
