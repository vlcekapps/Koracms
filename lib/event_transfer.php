<?php

declare(strict_types=1);

require_once __DIR__ . '/json_transfer.php';

/**
 * @param array<string,mixed> $row
 * @param array<string,int> $limits
 */
function eventTransferRowValid(array $row, array $limits): bool
{
    foreach ($row as $value) {
        if ($value !== null && (!is_scalar($value) || (is_string($value) && strlen($value) > 65535))) {
            return false;
        }
    }
    foreach ($limits as $field => $limit) {
        if (mb_strlen((string)($row[$field] ?? '')) > $limit) {
            return false;
        }
    }
    foreach (['created_at', 'updated_at', 'deleted_at'] as $field) {
        if (isset($row[$field]) && !jsonTransferDateTimeValid($row[$field])) {
            return false;
        }
    }
    foreach (['is_published', 'is_active'] as $field) {
        if (array_key_exists($field, $row) && !in_array($row[$field], [0, 1, '0', '1'], true)) {
            return false;
        }
    }
    return (!array_key_exists('status', $row) || in_array($row['status'], ['draft', 'pending', 'published'], true))
        && filter_var($row['sort_order'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]) !== false;
}

/**
 * Import parents before events. An existing numeric ID is never proof of a shared
 * venue or custom type; only the built-in type keys have cross-site meaning.
 * @param array<string,mixed> $data
 * @return list<string>
 */
function importEventContent(PDO $pdo, array $data): array
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('Event import requires a transaction.');
    }
    $total = 0;
    foreach (['event_types', 'places', 'events'] as $section) {
        if (array_key_exists($section, $data) && !is_array($data[$section])) {
            throw new UnexpectedValueException('Invalid event export section: ' . $section);
        }
        $total += count($data[$section] ?? []);
    }
    if ($total === 0) {
        return [];
    }

    $now = date('Y-m-d H:i:s');
    $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $inserted = $detached = $legacyDrafts = $invalidImages = $invalidCoordinates = 0;
    $legacy = $types = $places = $groups = [];
    foreach ($pdo->query('SELECT id, legacy_key FROM cms_event_types WHERE legacy_key IS NOT NULL' . $lock) as $type) {
        $legacy[$type['legacy_key']] = (int)$type['id'];
    }
    $typeUsed = $pdo->prepare('SELECT id FROM cms_events WHERE event_type_id = ? LIMIT 1' . $lock);
    $insertType = $pdo->prepare(
        'INSERT IGNORE INTO cms_event_types
         (id, legacy_key, title, slug, description, meta_title, meta_description, is_active, sort_order, created_at, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?)'
    );
    foreach (jsonTransferRows($data, 'event_types') as $id => $row) {
        if (!eventTransferRowValid($row, ['title' => 255, 'meta_title' => 160]) || trim((string)($row['title'] ?? '')) === '') {
            continue;
        }
        $key = trim((string)($row['legacy_key'] ?? ''));
        if ($key !== '' && !isset(eventKindDefinitions()[$key])) {
            continue;
        }
        if (isset($legacy[$key])) {
            $types[$id] = $legacy[$key];
            continue;
        }
        $typeUsed->execute([$id]);
        if ($typeUsed->fetchColumn() !== false) {
            continue;
        }
        $title = trim((string)$row['title']);
        $slug = uniqueEventTypeSlug($pdo, trim((string)($row['slug'] ?? '')) ?: $title);
        $insertType->execute([
            $id, $key !== '' ? $key : null, $title, $slug, $row['description'] ?? '', $row['meta_title'] ?? '',
            $row['meta_description'] ?? '', $row['is_active'] ?? 1, $row['sort_order'] ?? 0,
            $row['created_at'] ?? $now, $row['updated_at'] ?? $row['created_at'] ?? $now,
        ]);
        if ($insertType->rowCount() === 1) {
            $types[$id] = $id;
            if ($key !== '') {
                $legacy[$key] = $id;
            }
            ++$inserted;
        }
    }

    $placeUsed = $pdo->prepare('SELECT id FROM cms_events WHERE place_id = ? LIMIT 1' . $lock);
    $insertPlace = $pdo->prepare(
        'INSERT IGNORE INTO cms_places
         (id, name, slug, place_kind, excerpt, description, url, image_file, category,
          address, locality, latitude, longitude, contact_phone, contact_email,
          opening_hours, meta_title, meta_description, is_published, sort_order, status, deleted_at, created_at, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    foreach (jsonTransferRows($data, 'places', true) as $id => $row) {
        if (!eventTransferRowValid($row, [
            'name' => 255, 'url' => 500, 'category' => 100, 'address' => 255, 'locality' => 255,
            'contact_phone' => 100, 'contact_email' => 255, 'meta_title' => 160,
        ]) || trim((string)($row['name'] ?? '')) === '') {
            continue;
        }
        $placeUsed->execute([$id]);
        if ($placeUsed->fetchColumn() !== false) {
            continue;
        }
        $name = trim((string)$row['name']);
        $slug = uniquePlaceSlug($pdo, trim((string)($row['slug'] ?? '')) ?: $name);
        $lat = $row['latitude'] ?? '';
        $lon = $row['longitude'] ?? '';
        $coordinatesValid = is_numeric($lat) && is_numeric($lon) && abs((float)$lat) <= 90 && abs((float)$lon) <= 180;
        $image = placeStoredImageFilename((string)($row['image_file'] ?? ''));
        $insertPlace->execute([
            $id, $name, $slug, normalizePlaceKind((string)($row['place_kind'] ?? 'sight')),
            $row['excerpt'] ?? '', $row['description'] ?? '', normalizePlaceUrl((string)($row['url'] ?? '')),
            $image, $row['category'] ?? '', $row['address'] ?? '', $row['locality'] ?? '',
            $coordinatesValid ? round((float)$lat, 7) : null, $coordinatesValid ? round((float)$lon, 7) : null,
            $row['contact_phone'] ?? '', $row['contact_email'] ?? '', $row['opening_hours'] ?? '',
            $row['meta_title'] ?? '', $row['meta_description'] ?? '', $row['is_published'] ?? 1, $row['sort_order'] ?? 0,
            $row['status'] ?? 'published', ($row['deleted_at'] ?? '') ?: null,
            $row['created_at'] ?? $now, $row['updated_at'] ?? $row['created_at'] ?? $now,
        ]);
        if ($insertPlace->rowCount() === 1) {
            $places[$id] = $id;
            ++$inserted;
            $invalidImages += (int)($image !== ($row['image_file'] ?? ''));
            $invalidCoordinates += (int)(!$coordinatesValid && ($lat !== '' || $lon !== ''));
        }
    }

    $insertEvent = $pdo->prepare(
        'INSERT IGNORE INTO cms_events
         (id, title, slug, event_kind, event_type_id, place_id, recurrence_group_id,
          excerpt, description, program_note, location, organizer_name, organizer_email, registration_url, price_note,
          accessibility_note, image_file, event_date, event_end, is_published, status, publish_at, unpublish_at, admin_note,
          deleted_at, created_at, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    foreach (jsonTransferRows($data, 'events', true) as $id => $row) {
        $start = $row['event_date'] ?? null;
        $end = $row['event_end'] ?? '';
        if (!eventTransferRowValid($row, [
            'title' => 255, 'location' => 255, 'organizer_name' => 255, 'organizer_email' => 255,
            'registration_url' => 500, 'price_note' => 255, 'recurrence_group_id' => 64,
        ]) || !jsonTransferScheduleValid($row) || !jsonTransferDateTimeValid($start)
            || ($end !== '' && (!jsonTransferDateTimeValid($end) || $end < $start))) {
            continue;
        }
        $title = trim((string)($row['title'] ?? ''));
        $title = $title !== '' ? $title : 'Událost';
        $slug = uniqueEventSlug($pdo, trim((string)($row['slug'] ?? '')) ?: $title);
        $kind = normalizeEventKind((string)($row['event_kind'] ?? 'general'));
        $hasType = ($row['event_type_id'] ?? '') !== '';
        $legacyOnly = !array_key_exists('event_type_id', $row);
        $typeId = $legacyOnly ? ($legacy[$kind] ?? null) : ($types[jsonTransferId($row['event_type_id'])] ?? null);
        if (!$legacyOnly && $typeId === null) {
            $kind = '';
        }
        $placeId = $places[jsonTransferId($row['place_id'] ?? null)] ?? null;
        $group = trim((string)($row['recurrence_group_id'] ?? ''));
        if ($group !== '') {
            $groups[$group] ??= eventRecurrenceGroupId();
        }
        $image = presentationStoredImageFilename((string)($row['image_file'] ?? ''));
        $status = $row['status'] ?? 'published';
        $visible = (int)($row['is_published'] ?? 1);
        // Older exports included trash without marking it. Never guess public intent.
        $review = !array_key_exists('deleted_at', $row) && $status === 'published' && $visible === 1;
        $insertEvent->execute([
            $id, $title, $slug, $kind, $typeId, $placeId, $groups[$group] ?? '',
            $row['excerpt'] ?? '', $row['description'] ?? '', $row['program_note'] ?? '', $row['location'] ?? '',
            $row['organizer_name'] ?? '', $row['organizer_email'] ?? '', normalizeDownloadExternalUrl((string)($row['registration_url'] ?? '')),
            $row['price_note'] ?? '', $row['accessibility_note'] ?? '', $image, $start, $end !== '' ? $end : null,
            $review ? 0 : $visible, $review ? 'draft' : $status,
            ($row['publish_at'] ?? '') ?: null, ($row['unpublish_at'] ?? '') ?: null, $row['admin_note'] ?? '',
            ($row['deleted_at'] ?? '') ?: null, $row['created_at'] ?? $now, $row['updated_at'] ?? $row['created_at'] ?? $now,
        ]);
        if ($insertEvent->rowCount() === 1) {
            ++$inserted;
            $legacyDrafts += (int)$review;
            $detached += (int)($hasType && $typeId === null) + (int)(($row['place_id'] ?? '') !== '' && $placeId === null);
            $invalidImages += (int)($image !== ($row['image_file'] ?? ''));
        }
    }

    $summary = ['Události, typy a místa: přidáno ' . $inserted . ', přeskočeno ' . ($total - $inserted)
        . '. Neobnovené vazby na místo nebo typ: ' . $detached . '. Vynechané obrázky: ' . $invalidImages
        . '. Vynechané souřadnice: ' . $invalidCoordinates . '.'];
    if ($legacyDrafts > 0) {
        $summary[] = 'Starší export nerozlišuje události v koši. Před zveřejněním zkontrolujte importované koncepty: ' . $legacyDrafts . '.';
    }
    return $summary;
}
