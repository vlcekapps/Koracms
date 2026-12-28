<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASE_URL', '');
require_once __DIR__ . '/test_sqlite.php';
require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/reservation_transfer.php';

function reservationTransferTestSchema(string $install, string $table): string
{
    if (preg_match('/CREATE TABLE IF NOT EXISTS ' . preg_quote($table, '/') . ' \((.*?)\) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4/s', $install, $match) !== 1) {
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

function checkTransfer(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$export = (string)file_get_contents(dirname(__DIR__) . '/admin/export.php');
$install = (string)file_get_contents(dirname(__DIR__) . '/install.php');
checkTransfer(!str_contains($export, 'cms_res_bookings') && !str_contains($export, 'cms_res_booking_events'), 'No customers or history');
foreach ([false, true] as $stringify) {
    $source = new KoraTestSqlite('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_STRINGIFY_FETCHES => $stringify,
    ]);
    $target = new KoraTestSqlite('sqlite::memory:');
    $queries = [];
    foreach (['res_categories', 'res_locations', 'res_resources', 'res_hours', 'res_slots', 'res_blocked', 'res_resource_locations'] as $key) {
        checkTransfer(preg_match('/\'' . $key . '\'\s*=>\s*"(SELECT .*?FROM cms_' . $key . '[^"]*)"/s', $export, $parts) === 1, 'Export ' . $key);
        $queries[$key] = $parts[1];
        $ddl = reservationTransferTestSchema($install, 'cms_' . $key);
        $source->exec($ddl);
        $target->exec($ddl);
    }
    $source->exec("INSERT INTO cms_res_categories (name) VALUES ('Sport');
        INSERT INTO cms_res_locations (name, address) VALUES ('Hala', 'Jižní 1');
        INSERT INTO cms_res_resources (category_id, name, slug, slot_mode, reminders_enabled, requires_approval)
            VALUES (1, 'Tělocvična', 'telocvicna', 'slots', 1, 1);
        INSERT INTO cms_res_hours (resource_id, day_of_week) VALUES (1, 2);
        INSERT INTO cms_res_slots (resource_id, day_of_week, start_time, end_time, max_bookings)
            VALUES (1, 2, '11:00:00', '11:30:00', 3);
        INSERT INTO cms_res_blocked (resource_id, blocked_date) VALUES (1, '2030-01-09');
        INSERT INTO cms_res_resource_locations (resource_id, location_id) VALUES (1, 1)");
    $target->exec("INSERT INTO cms_res_categories (name) VALUES ('Služby');
        INSERT INTO cms_res_locations (name, address) VALUES ('Hala', 'Severní 2');
        INSERT INTO cms_res_resources (category_id, name, slug) VALUES (1, 'Místní', 'mistni');
        INSERT INTO cms_res_resource_locations (resource_id, location_id) VALUES (1, 1)");
    $data = [];
    foreach ($queries as $key => $query) {
        $data[$key] = $source->query($query)->fetchAll(PDO::FETCH_ASSOC);
    }
    $target->beginTransaction();
    importReservationCatalog($target, $data);
    importReservationCatalog($target, $data);
    $graph = $target->query("SELECT COUNT(*) FROM cms_res_resources r
        JOIN cms_res_categories c ON c.id=r.category_id
        JOIN cms_res_hours h ON h.resource_id=r.id
        JOIN cms_res_slots s ON s.resource_id=r.id AND s.day_of_week=h.day_of_week
        JOIN cms_res_blocked b ON b.resource_id=r.id
        JOIN cms_res_resource_locations rl ON rl.resource_id=r.id
        JOIN cms_res_locations l ON l.id=rl.location_id
        WHERE r.slug='telocvicna' AND r.id<>1 AND c.name='Sport' AND l.address='Jižní 1'
          AND s.max_bookings=3 AND b.blocked_date='2030-01-09' AND r.reminders_enabled=1 AND r.requires_approval=1");
    checkTransfer((int)$graph->fetchColumn() === 1, 'Graph remapped without duplication');
    foreach ($queries as $key => $query) {
        $expected = in_array($key, ['res_hours', 'res_slots', 'res_blocked'], true) ? 1 : 2;
        checkTransfer(count($target->query($query)->fetchAll()) === $expected, 'Repeat import: ' . $key);
    }
    $target->rollBack();
    foreach ([
        ['res_resources', 'slug', 'mistni'], ['res_resources', 'category_id', 8],
        ['res_resource_locations', 'location_id', 8], ['res_hours', 'day_of_week', '2x'],
        ['res_hours', 'is_closed', 'false'], ['res_slots', 'max_bookings', -1],
        ['res_blocked', 'blocked_date', '2026-02-29'], ['res_resources', 'allow_guests', 'yes'],
    ] as [$key, $field, $value]) {
        $bad = $data;
        $bad[$key][0][$field] = $value;
        $target->beginTransaction();
        importReservationCatalog($target, $bad);
        checkTransfer((int)$target->query('SELECT COUNT(*) FROM cms_res_resources')->fetchColumn() === 1
            && (int)$target->query('SELECT COUNT(*) FROM cms_res_blocked')->fetchColumn() === 0
            && (int)$target->query('SELECT COUNT(*) FROM cms_res_slots')->fetchColumn() === 0
            && (int)$target->query('SELECT COUNT(*) FROM cms_res_hours')->fetchColumn() === 0
            && (int)$target->query('SELECT COUNT(*) FROM cms_res_resource_locations')->fetchColumn() === 1,
            'No partial resource or change to local schedule: ' . $field);
        $target->rollBack();
    }
}
echo "OK: reservation configuration transfer\n";
