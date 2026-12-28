<?php

declare(strict_types=1);

require_once __DIR__ . '/json_transfer.php';
require_once __DIR__ . '/reservation_booking_validation.php';

/** @param array<string,mixed> $row */
function reservationTransferResourceValid(array $row): bool
{
    if (!jsonTransferRowValid($row, ['name' => 255, 'slug' => 255, 'location' => 255])
        || trim((string)($row['name'] ?? '')) === ''
        || !in_array($row['slot_mode'] ?? '', ['slots', 'range', 'duration'], true)) {
        return false;
    }
    foreach (['capacity' => 1, 'slot_duration_min' => 1, 'min_advance_hours' => 0, 'max_advance_days' => 1,
        'cancellation_hours' => 0, 'max_concurrent' => 1, 'reminder_hours_before' => 1] as $key => $min) {
        if (!array_key_exists($key, $row)) {
            continue;
        }
        if ((!is_int($row[$key]) && !is_string($row[$key])) || filter_var($row[$key], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => $min, 'max_range' => 2147483647],
        ]) === false) {
            return false;
        }
    }
    foreach (['allow_guests', 'requires_approval', 'reminders_enabled', 'calendar_invite_enabled', 'is_active'] as $key) {
        if (array_key_exists($key, $row) && !in_array($row[$key], [0, 1, '0', '1'], true)) {
            return false;
        }
    }
    return true;
}

/**
 * Categories and venues have no slug. Reuse an exact, unambiguous local match
 * without ever renaming or reordering an existing record.
 * @param array<string,mixed> $data
 * @return array<int,int>
 */
function reservationTransferLookup(PDO $pdo, array $data, bool $location): array
{
    $key = $location ? 'res_locations' : 'res_categories';
    $rows = jsonTransferRows($data, $key);
    if (!$rows) {
        return [];
    }
    $insert = $pdo->prepare($location
        ? 'INSERT INTO cms_res_locations (name, address, created_at) VALUES (?, ?, ?)'
        : 'INSERT INTO cms_res_categories (name, sort_order, created_at) VALUES (?, ?, ?)');
    $lookup = [];
    foreach ($pdo->query($location ? 'SELECT id, name, address FROM cms_res_locations'
        : 'SELECT id, name FROM cms_res_categories')->fetchAll(PDO::FETCH_ASSOC) as $existing) {
        $identity = serialize([$existing['name'], $existing['address'] ?? '']);
        $lookup[$identity] = isset($lookup[$identity]) ? 0 : (int)$existing['id'];
    }
    $map = [];
    foreach ($rows as $sourceId => $row) {
        if (!jsonTransferRowValid($row, ['name' => 255, 'address' => 500])) {
            continue;
        }
        $name = trim((string)($row['name'] ?? ''));
        if ($name === '') {
            continue;
        }
        $address = $location ? trim((string)($row['address'] ?? '')) : '';
        $identity = serialize([$name, $address]);
        if (!isset($lookup[$identity])) {
            $insert->execute([$name, $location ? $address : (int)($row['sort_order'] ?? 0), $row['created_at'] ?? date('Y-m-d H:i:s')]);
            $lookup[$identity] = (int)$pdo->lastInsertId();
        }
        if ($lookup[$identity] > 0) {
            $map[$sourceId] = $lookup[$identity];
        }
    }
    return $map;
}

/**
 * A missing block or a coerced weekday could expose a term that was never offered.
 * Validate the entire schedule before making its parent available.
 * @param array<string,list<array<string,mixed>>> $groups
 * @param array<int,int> $locations
 * @return array<string,array<int|string,list<int|string>>>|null
 */
function reservationTransferSchedule(array $groups, array $locations): ?array
{
    $result = [];
    foreach ($groups as $key => $rows) {
        foreach ($rows as $row) {
            if (!jsonTransferRowValid($row, ['reason' => 255])) {
                return null;
            }
            if ($key === 'res_resource_locations') {
                $location = $locations[jsonTransferId($row['location_id'] ?? null)] ?? null;
                if ($location === null) {
                    return null;
                }
                $result[$key][$location] = [$location];
                continue;
            }
            if ($key === 'res_blocked') {
                $date = (string)($row['blocked_date'] ?? '');
                if (!jsonTransferDateValid($date) || isset($result[$key][$date])) {
                    return null;
                }
                $result[$key][$date] = [$date, (string)($row['reason'] ?? ''), (string)($row['created_at'] ?? date('Y-m-d H:i:s'))];
                continue;
            }
            $day = $row['day_of_week'] ?? null;
            if ((!is_int($day) && !is_string($day)) || preg_match('/^[0-6]$/D', (string)$day) !== 1) {
                return null;
            }
            $hours = $key === 'res_hours';
            $from = reservationBookingMinutes((string)($row[$hours ? 'open_time' : 'start_time'] ?? ''));
            $to = reservationBookingMinutes((string)($row[$hours ? 'close_time' : 'end_time'] ?? ''));
            $closed = $row['is_closed'] ?? null;
            if ($hours && !in_array($closed, [0, 1, '0', '1'], true)) {
                return null;
            }
            if ($from === null || $to === null || ($from >= $to && !($hours && $closed))) {
                return null;
            }
            $index = $hours ? (int)$day : $day . '-' . $from . '-' . $to;
            $value = $hours ? (int)$closed : jsonTransferId($row['max_bookings'] ?? null);
            if (isset($result[$key][$index]) || (!$hours && $value < 1)) {
                return null;
            }
            $result[$key][$index] = [(int)$day, reservationBookingTime($from), reservationBookingTime($to), $value];
        }
    }
    return $result;
}

/**
 * @param array<string,mixed> $data
 * @return list<string>
 */
function importReservationCatalog(PDO $pdo, array $data): array
{
    $keys = ['res_hours', 'res_slots', 'res_blocked', 'res_resource_locations'];
    if (!array_intersect(['res_categories', 'res_locations', 'res_resources', ...$keys], array_keys($data))) {
        return [];
    }
    if (!$pdo->inTransaction()) {
        throw new LogicException('Import rezervací vyžaduje transakci.');
    }
    foreach (['res_categories', 'res_locations', 'res_resources', ...$keys] as $key) {
        if (array_key_exists($key, $data) && !is_array($data[$key])) {
            throw new InvalidArgumentException('Neplatná struktura dat rezervací.');
        }
    }
    $resources = jsonTransferRows($data, 'res_resources');
    $children = $invalid = [];
    foreach ($keys as $key) {
        $links = $key === 'res_resource_locations';
        $unique = $links ? [] : jsonTransferRows($data, $key);
        foreach ($data[$key] ?? [] as $row) {
            $resourceId = jsonTransferId($row['resource_id'] ?? null);
            if (!$resourceId) {
                throw new InvalidArgumentException('Přenášený rozvrh nemá platný identifikátor zdroje.');
            }
            if (!isset($resources[$resourceId])) {
                continue;
            }
            if (!$links && !isset($unique[jsonTransferId($row['id'] ?? null)])) {
                $invalid[$resourceId] = true;
                continue;
            }
            $children[$resourceId][$key][] = $row;
        }
    }
    $categories = reservationTransferLookup($pdo, $data, false);
    $locations = reservationTransferLookup($pdo, $data, true);
    $find = $pdo->prepare('SELECT id FROM cms_res_resources WHERE slug = ?');
    $insert = $pdo->prepare(
        'INSERT INTO cms_res_resources
         (category_id, name, slug, description, capacity, slot_mode, slot_duration_min, min_advance_hours,
          max_advance_days, cancellation_hours, requires_approval, allow_guests, reminders_enabled,
          reminder_hours_before, reminder_message, calendar_invite_enabled, max_concurrent, location, is_active, created_at, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    $inserts = [
        'res_hours' => $pdo->prepare('INSERT INTO cms_res_hours (resource_id, day_of_week, open_time, close_time, is_closed) VALUES (?,?,?,?,?)'),
        'res_slots' => $pdo->prepare('INSERT INTO cms_res_slots (resource_id, day_of_week, start_time, end_time, max_bookings) VALUES (?,?,?,?,?)'),
        'res_blocked' => $pdo->prepare('INSERT INTO cms_res_blocked (resource_id, blocked_date, reason, created_at) VALUES (?,?,?,?)'),
        'res_resource_locations' => $pdo->prepare('INSERT INTO cms_res_resource_locations (resource_id, location_id) VALUES (?,?)'),
    ];
    $added = $conflicts = 0;
    $now = date('Y-m-d H:i:s');
    foreach ($resources as $id => $row) {
        if (isset($invalid[$id]) || !reservationTransferResourceValid($row)) {
            continue;
        }
        $slug = reservationResourceSlug(trim((string)($row['slug'] ?? '')) ?: $row['name']);
        if ($slug === '' || strlen($slug) > 255) {
            continue;
        }
        $find->execute([$slug]);
        if ($find->fetchColumn() !== false) {
            $conflicts++;
            continue;
        }
        $category = $categories[jsonTransferId($row['category_id'] ?? null)] ?? null;
        if ($category === null && !in_array($row['category_id'] ?? null, [null, '', '0', 0], true)) {
            continue;
        }
        $schedule = reservationTransferSchedule($children[$id] ?? [], $locations);
        if ($schedule === null) {
            continue;
        }
        $insert->execute([
            $category, $row['name'], $slug, $row['description'] ?? '', $row['capacity'] ?? 1, $row['slot_mode'],
            $row['slot_duration_min'] ?? 60, $row['min_advance_hours'] ?? 1, $row['max_advance_days'] ?? 30,
            $row['cancellation_hours'] ?? 24, $row['requires_approval'] ?? 0, $row['allow_guests'] ?? 0,
            $row['reminders_enabled'] ?? 0, $row['reminder_hours_before'] ?? 24, $row['reminder_message'] ?? '',
            $row['calendar_invite_enabled'] ?? 1, $row['max_concurrent'] ?? 1, $row['location'] ?? '', $row['is_active'] ?? 0,
            $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
        ]);
        $newId = (int)$pdo->lastInsertId();
        foreach ($schedule as $key => $rows) {
            foreach ($rows as $fields) {
                $inserts[$key]->execute([$newId, ...$fields]);
            }
        }
        $added++;
    }
    return [
        'Rezervace: přidáno zdrojů ' . $added . ', přeskočeno kvůli shodné adrese ' . $conflicts
        . ', neplatné nebo neúplné zdroje ' . (count($data['res_resources'] ?? []) - $added - $conflicts)
        . '. Přiřazené kategorie: ' . count($categories) . ', lokality: ' . count($locations) . '.',
    ];
}
