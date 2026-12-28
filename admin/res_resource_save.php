<?php

require_once __DIR__ . '/../db.php';
requireCapability('bookings_manage', 'Přístup odepřen. Pro správu zdrojů rezervací nemáte potřebné oprávnění.');
requireModuleEnabled('reservations');
verifyCsrf();

$pdo = db_connect();
$id = inputInt('post', 'id');
$formUrl = BASE_URL . '/admin/res_resource_form.php';
$listUrl = BASE_URL . '/admin/res_resources.php';

$redirectToForm = static function (?int $resourceId, string $error = '') use ($formUrl): string {
    $params = [];
    if ($resourceId !== null) {
        $params['id'] = $resourceId;
    }
    if ($error !== '') {
        $params['err'] = $error;
    }

    return appendUrlQuery($formUrl, $params);
};

// The last successful control disappears if PHP truncates the POST at max_input_vars.
$incomplete = static function () use ($id, $redirectToForm): void {
    header('Location: ' . $redirectToForm($id, 'incomplete'));
    exit;
};
if (($_POST['schedule_complete'] ?? '') !== '1' || (isset($_POST['id']) && ($id ?? 0) < 1)) {
    $incomplete();
}
$values = [];
foreach (['name', 'slug', 'description', 'category_id', 'capacity', 'slot_mode', 'slot_duration_min',
    'min_advance_hours', 'max_advance_days', 'cancellation_hours', 'reminder_hours_before',
    'reminder_message', 'max_concurrent', 'deleted_blocked_ids'] as $field) {
    if (isset($_POST[$field])) {
        if (!is_string($_POST[$field]) || str_contains($_POST[$field], "\0")) {
            $incomplete();
        }
        $values[$field] = trim($_POST[$field]);
    }
}
foreach (['requires_approval', 'allow_guests', 'calendar_invite_enabled', 'reminders_enabled'] as $field) {
    if (isset($_POST[$field]) && $_POST[$field] !== '1') {
        $incomplete();
    }
    $values[$field] = isset($_POST[$field]) ? 1 : 0;
}
$isList = static function (mixed $list): bool {
    return is_array($list) && $list === array_values($list)
        && count(array_filter($list, 'is_string')) === count($list);
};
$hoursData = $_POST['hours'] ?? [];
$slotsData = $_POST['slots'] ?? [];
$blockedIds = $_POST['blocked_ids'] ?? [];
$blockedDates = $_POST['blocked_dates'] ?? [];
$blockedReasons = $_POST['blocked_reasons'] ?? [];
$locationIds = $_POST['location_ids'] ?? [];
if (!is_array($hoursData) || count($hoursData) !== 7 || !is_array($slotsData)
    || !$isList($blockedIds) || !$isList($blockedDates) || !$isList($blockedReasons) || !$isList($locationIds)
    || count($blockedIds) !== count($blockedDates) || count($blockedReasons) !== count($blockedDates)
    || !in_array($values['slot_mode'] ?? '', ['slots', 'range', 'duration'], true)) {
    $incomplete();
}
for ($day = 0; $day < 7; $day++) {
    $hours = $hoursData[$day] ?? null;
    if (!is_array($hours) || !is_string($hours['open_time'] ?? null) || !is_string($hours['close_time'] ?? null)
        || (isset($hours['is_closed']) && $hours['is_closed'] !== '1')) {
        $incomplete();
    }
}
foreach ($slotsData as $day => $row) {
    if (!is_int($day) || $day < 0 || $day > 6 || !is_array($row) || !$isList($row['start_time'] ?? null)
        || !$isList($row['end_time'] ?? null) || !$isList($row['max_bookings'] ?? null)
        || count($row['start_time']) !== count($row['end_time']) || count($row['start_time']) !== count($row['max_bookings'])) {
        $incomplete();
    }
}

$slotMode = $values['slot_mode'];
$name = $values['name'] ?? '';
$slug = $values['slug'] ?? '';
$description = $values['description'] ?? '';
$reminderMessage = $values['reminder_message'] ?? '';
$categoryId = inputInt('post', 'category_id');
$requiresApproval = $values['requires_approval'];
$allowGuests = $values['allow_guests'];
$remindersEnabled = $values['reminders_enabled'];
$calendarInviteEnabled = $values['calendar_invite_enabled'];
$originalId = $id;
$reject = static function (string $error) use ($originalId, $redirectToForm, $values, $locationIds, $hoursData, $slotsData, $blockedIds, $blockedDates, $blockedReasons): void {
    $draft = compact('values', 'locationIds', 'hoursData', 'slotsData', 'blockedIds', 'blockedDates', 'blockedReasons');
    if (strlen(serialize($draft)) <= 524288) {
        $_SESSION['res_resource_draft'] = ['id' => $originalId, 'error' => $error, 'data' => $draft];
    }
    header('Location: ' . $redirectToForm($originalId, $error));
    exit;
};
unset($_SESSION['res_resource_draft']);
$number = static fn ($value, int $min = 1): int|false => filter_var($value, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => $min, 'max_range' => 2147483647],
]);
$capacity = $number($values['capacity'] ?? '');
$reminderHoursBefore = $number($values['reminder_hours_before'] ?? '24');
$slotDurationMin = $number($values['slot_duration_min'] ?? '60');
$minAdvanceHours = $number($values['min_advance_hours'] ?? '0', 0);
$maxAdvanceDays = $number($values['max_advance_days'] ?? '30');
$cancellationHours = $number($values['cancellation_hours'] ?? '0', 0);
$maxConcurrent = $number($values['max_concurrent'] ?? '1');
if ($capacity === false) {
    $reject('capacity');
}
foreach ([
    'slot_duration_min' => $slotDurationMin,
    'min_advance_hours' => $minAdvanceHours,
    'max_advance_days' => $maxAdvanceDays,
    'cancellation_hours' => $cancellationHours,
    'max_concurrent' => $maxConcurrent,
] as $field => $limitValue) {
    if ($limitValue === false) {
        $reject($field);
    }
}
if (($values['category_id'] ?? '') !== '' && $number($values['category_id']) === false) {
    $reject('category');
}
foreach ($locationIds as $locationId) {
    if ($number($locationId) === false) {
        $reject('locations');
    }
}
$locationIds = array_values(array_unique($locationIds));
if (strlen($description) > 65535) {
    $reject('description');
}
if (strlen($reminderMessage) > 65535) {
    $reject('reminder_message');
}
$dateTimeHasErrors = static function ($errors): bool {
    return is_array($errors)
        && (((int)($errors['warning_count'] ?? 0)) > 0 || ((int)($errors['error_count'] ?? 0)) > 0);
};
$isValidTime = static function (string $value) use ($dateTimeHasErrors): bool {
    if (str_contains($value, "\0")) {
        return false;
    }
    $dateTime = DateTime::createFromFormat('H:i', $value);
    $errors = DateTime::getLastErrors();

    return $dateTime !== false
        && !$dateTimeHasErrors($errors)
        && $dateTime->format('H:i') === $value;
};
$isValidDate = static function (string $value) use ($dateTimeHasErrors): bool {
    if (str_contains($value, "\0")) {
        return false;
    }
    $dateTime = DateTime::createFromFormat('Y-m-d', $value);
    $errors = DateTime::getLastErrors();

    return $dateTime !== false
        && !$dateTimeHasErrors($errors)
        && $dateTime->format('Y-m-d') === $value;
};

if ($slug === '' && $name !== '') {
    $slug = reservationResourceSlug($name);
}
$slug = reservationResourceSlug($slug);

if ($name === '' || mb_strlen($name) > 255) {
    $reject('name');
}
if ($slug === '' || strlen($slug) > 255) {
    $reject('slug');
}
$stmtSlug = $pdo->prepare('SELECT id FROM cms_res_resources WHERE slug = ? AND id != ?');
$stmtSlug->execute([$slug, $id ?? 0]);
if ($stmtSlug->fetch()) {
    $reject('slug');
}
if ($reminderHoursBefore === false) {
    $reject('reminder_hours');
}

for ($dayOfWeek = 0; $dayOfWeek < 7; $dayOfWeek++) {
    $isClosed = isset($hoursData[$dayOfWeek]['is_closed']);
    $openTime = trim((string)($hoursData[$dayOfWeek]['open_time'] ?? '09:00'));
    $closeTime = trim((string)($hoursData[$dayOfWeek]['close_time'] ?? '17:00'));

    if ($isClosed && (!$isValidTime($openTime) || !$isValidTime($closeTime) || $openTime >= $closeTime)) {
        $hoursData[$dayOfWeek]['open_time'] = '09:00';
        $hoursData[$dayOfWeek]['close_time'] = '17:00';
        continue;
    }

    if (!$isValidTime($openTime) || !$isValidTime($closeTime) || $openTime >= $closeTime) {
        $reject('hours');
    }
}

if ($slotMode === 'slots') {
    for ($dayOfWeek = 0; $dayOfWeek < 7; $dayOfWeek++) {
        $startTimes = $slotsData[$dayOfWeek]['start_time'] ?? [];
        $endTimes = $slotsData[$dayOfWeek]['end_time'] ?? [];
        $seenTimes = [];

        for ($slotIndex = 0; $slotIndex < count($startTimes); $slotIndex++) {
            $startTime = trim((string)($startTimes[$slotIndex] ?? ''));
            $endTime = trim((string)($endTimes[$slotIndex] ?? ''));

            if ($startTime === '' && $endTime === '') {
                continue;
            }

            $pair = $startTime . '-' . $endTime;
            if (!$isValidTime($startTime) || !$isValidTime($endTime) || $startTime >= $endTime
                || isset($seenTimes[$pair]) || $number($slotsData[$dayOfWeek]['max_bookings'][$slotIndex]) === false) {
                $reject('slots');
            }
            $seenTimes[$pair] = true;
        }
    }
}

$seenDates = [];
$editedIds = [];
for ($blockedIndex = 0; $blockedIndex < count($blockedDates); $blockedIndex++) {
    $blockedDate = trim($blockedDates[$blockedIndex]);
    $blockedId = $number($blockedIds[$blockedIndex], 0);
    if ($blockedId === false || ($blockedId && isset($editedIds[$blockedId]))
        || !$isValidDate($blockedDate) || isset($seenDates[$blockedDate]) || mb_strlen($blockedReasons[$blockedIndex]) > 255) {
        $reject('blocked_date');
    }
    if ($blockedId) {
        $editedIds[$blockedId] = true;
    }
    $seenDates[$blockedDate] = true;
}
$deletedIds = [];
if (!empty($values['deleted_blocked_ids'])) {
    foreach (explode(',', $values['deleted_blocked_ids']) as $value) {
        $blockedId = $number($value);
        if (!$blockedId || isset($editedIds[$blockedId])) {
            $reject('blocked_date');
        }
        $deletedIds[$blockedId] = true;
    }
}

$action = $id !== null ? 'res_resource_edit' : 'res_resource_add';

try {
    $pdo->beginTransaction();

    if ($id !== null) {
        $existingStmt = $pdo->prepare('SELECT id FROM cms_res_resources WHERE id = ? FOR UPDATE');
        $existingStmt->execute([$id]);
        if (!$existingStmt->fetch()) {
            $pdo->rollBack();
            header('Location: ' . $listUrl);
            exit;
        }

        $pdo->prepare(
            'UPDATE cms_res_resources
             SET name = ?, slug = ?, description = ?, category_id = ?,
                 capacity = ?, slot_mode = ?, slot_duration_min = ?,
                 min_advance_hours = ?, max_advance_days = ?, cancellation_hours = ?,
                 requires_approval = ?, allow_guests = ?, reminders_enabled = ?,
                 reminder_hours_before = ?, reminder_message = ?, calendar_invite_enabled = ?,
                 max_concurrent = ?
             WHERE id = ?'
        )->execute([
            $name,
            $slug,
            $description !== '' ? $description : null,
            $categoryId,
            $capacity,
            $slotMode,
            $slotDurationMin,
            $minAdvanceHours,
            $maxAdvanceDays,
            $cancellationHours,
            $requiresApproval,
            $allowGuests,
            $remindersEnabled,
            $reminderHoursBefore,
            $reminderMessage !== '' ? $reminderMessage : null,
            $calendarInviteEnabled,
            $maxConcurrent,
            $id,
        ]);
    } else {
        $pdo->prepare(
            'INSERT INTO cms_res_resources
                (name, slug, description, category_id, capacity, slot_mode, slot_duration_min,
                 min_advance_hours, max_advance_days, cancellation_hours, requires_approval, allow_guests,
                 reminders_enabled, reminder_hours_before, reminder_message, calendar_invite_enabled,
                 max_concurrent, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
        )->execute([
            $name,
            $slug,
            $description !== '' ? $description : null,
            $categoryId,
            $capacity,
            $slotMode,
            $slotDurationMin,
            $minAdvanceHours,
            $maxAdvanceDays,
            $cancellationHours,
            $requiresApproval,
            $allowGuests,
            $remindersEnabled,
            $reminderHoursBefore,
            $reminderMessage !== '' ? $reminderMessage : null,
            $calendarInviteEnabled,
            $maxConcurrent,
        ]);

        $id = (int)$pdo->lastInsertId();
    }

    if ($categoryId !== null) {
        $categoryCheck = $pdo->prepare('SELECT id FROM cms_res_categories WHERE id = ? FOR UPDATE');
        $categoryCheck->execute([$categoryId]);
        if (!$categoryCheck->fetchColumn()) {
            $pdo->rollBack();
            $reject('category');
        }
    }
    if ($locationIds !== []) {
        $marks = implode(',', array_fill(0, count($locationIds), '?'));
        $locationCheck = $pdo->prepare("SELECT id FROM cms_res_locations WHERE id IN ($marks) FOR UPDATE");
        $locationCheck->execute($locationIds);
        if (count($locationCheck->fetchAll()) !== count($locationIds)) {
            $pdo->rollBack();
            $reject('locations');
        }
    }
    $pdo->prepare('DELETE FROM cms_res_resource_locations WHERE resource_id = ?')->execute([$id]);
    if ($locationIds !== []) {
        $insertLocation = $pdo->prepare('INSERT INTO cms_res_resource_locations (resource_id, location_id) VALUES (?, ?)');
        foreach ($locationIds as $locationId) {
            $insertLocation->execute([$id, $locationId]);
        }
    }

    $pdo->prepare('DELETE FROM cms_res_hours WHERE resource_id = ?')->execute([$id]);
    $insertHours = $pdo->prepare(
        'INSERT INTO cms_res_hours (resource_id, day_of_week, is_closed, open_time, close_time)
         VALUES (?, ?, ?, ?, ?)'
    );
    for ($dayOfWeek = 0; $dayOfWeek < 7; $dayOfWeek++) {
        $isClosed = isset($hoursData[$dayOfWeek]['is_closed']) ? 1 : 0;
        $openTime = trim((string)($hoursData[$dayOfWeek]['open_time'] ?? '09:00'));
        $closeTime = trim((string)($hoursData[$dayOfWeek]['close_time'] ?? '17:00'));
        $insertHours->execute([$id, $dayOfWeek, $isClosed, $openTime, $closeTime]);
    }

    $pdo->prepare('DELETE FROM cms_res_slots WHERE resource_id = ?')->execute([$id]);
    if ($slotMode === 'slots') {
        $insertSlot = $pdo->prepare(
            'INSERT INTO cms_res_slots (resource_id, day_of_week, start_time, end_time, max_bookings)
             VALUES (?, ?, ?, ?, ?)'
        );
        for ($dayOfWeek = 0; $dayOfWeek < 7; $dayOfWeek++) {
            $startTimes = $slotsData[$dayOfWeek]['start_time'] ?? [];
            $endTimes = $slotsData[$dayOfWeek]['end_time'] ?? [];
            $maxBookings = $slotsData[$dayOfWeek]['max_bookings'] ?? [];

            for ($slotIndex = 0; $slotIndex < count($startTimes); $slotIndex++) {
                $startTime = trim((string)($startTimes[$slotIndex] ?? ''));
                $endTime = trim((string)($endTimes[$slotIndex] ?? ''));
                $limit = max(1, (int)($maxBookings[$slotIndex] ?? 1));

                if ($startTime === '' || $endTime === '') {
                    continue;
                }

                $insertSlot->execute([$id, $dayOfWeek, $startTime, $endTime, $limit]);
            }
        }
    }

    $blockCheck = $pdo->prepare('SELECT id FROM cms_res_blocked WHERE resource_id = ? FOR UPDATE');
    $blockCheck->execute([$id]);
    $currentBlocks = array_map('intval', $blockCheck->fetchAll(PDO::FETCH_COLUMN));
    $submittedBlocks = array_keys($editedIds + $deletedIds);
    sort($currentBlocks);
    sort($submittedBlocks);
    if ($submittedBlocks !== $currentBlocks) {
        $pdo->rollBack();
        header('Location: ' . $redirectToForm($originalId, 'conflict'));
        exit;
    }
    if ($deletedIds !== []) {
        $marks = implode(',', array_fill(0, count($deletedIds), '?'));
        $pdo->prepare("DELETE FROM cms_res_blocked WHERE id IN ($marks) AND resource_id = ?")
            ->execute(array_merge(array_keys($deletedIds), [$id]));
    }
    $insertBlocked = $pdo->prepare(
        'INSERT INTO cms_res_blocked (resource_id, blocked_date, reason) VALUES (?, ?, ?)'
    );
    $updateBlocked = $pdo->prepare(
        'UPDATE cms_res_blocked SET blocked_date = ?, reason = ? WHERE id = ? AND resource_id = ?'
    );

    for ($blockedIndex = 0; $blockedIndex < count($blockedDates); $blockedIndex++) {
        $blockedDate = trim((string)($blockedDates[$blockedIndex] ?? ''));
        $blockedReason = trim((string)($blockedReasons[$blockedIndex] ?? ''));
        $blockedId = (int)($blockedIds[$blockedIndex] ?? 0);

        if ($blockedDate === '') {
            continue;
        }

        if ($blockedId > 0) {
            $updateBlocked->execute([$blockedDate, $blockedReason, $blockedId, $id]);
        } else {
            $insertBlocked->execute([$id, $blockedDate, $blockedReason]);
        }
    }

    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $reject('save');
}

logAction($action, 'id=' . $id . ', name=' . mb_substr($name, 0, 80));

header('Location: ' . $listUrl);
exit;
