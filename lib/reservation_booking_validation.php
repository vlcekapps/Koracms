<?php

/** The site clock is authoritative even when MySQL uses a different time zone. */
function reservationNotEndedSql(string $alias = 'b', ?DateTimeImmutable $now = null): string
{
    if (!in_array($alias, ['b', 'item', 'cms_res_bookings'], true)) {
        throw new LogicException('Invalid booking alias.');
    }
    $now ??= new DateTimeImmutable();
    $day = $now->format('Y-m-d');
    $time = $now->format('H:i:s');
    return "({$alias}.booking_date > '{$day}' OR ({$alias}.booking_date = '{$day}' AND {$alias}.end_time > '{$time}'))";
}

/**
 * The review and the write use the same set, including in-progress bookings.
 * Lock the resource before requesting a locked review for deletion.
 * @return array<int, array<int,string>>
 */
function reservationResourceOpenBookings(PDO $pdo, ?int $lockedResource = null): array
{
    if ($lockedResource !== null && !$pdo->inTransaction()) {
        throw new LogicException('A locked review requires a transaction.');
    }
    $notEnded = reservationNotEndedSql();
    $scope = $lockedResource !== null ? ' AND b.resource_id = ?' : '';
    $lock = $lockedResource !== null ? ' FOR UPDATE' : '';
    $stmt = $pdo->prepare(
        "SELECT b.resource_id, b.id, b.status, b.booking_date, b.start_time, b.end_time
         FROM cms_res_bookings b
         WHERE b.status IN ('pending', 'confirmed') AND {$notEnded}{$scope}
         ORDER BY b.resource_id, b.id{$lock}"
    );
    $stmt->execute($lockedResource === null ? [] : [$lockedResource]);
    $open = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $open[(int)$row['resource_id']][(int)$row['id']] = $row['status'] . ':' . $row['booking_date']
            . ':' . $row['start_time'] . ':' . $row['end_time'];
    }
    return $open;
}

/** @param array<int,string> $open */
function reservationResourceDeleteReview(int $id, string $name, array $open): string
{
    return hash('sha256', json_encode([$id, $name, $open], JSON_THROW_ON_ERROR));
}

function reservationEffectiveStatusSql(): string
{
    $notEnded = reservationNotEndedSql();
    return "CASE WHEN b.status = 'pending' AND NOT {$notEnded} THEN 'cancelled'
        WHEN b.status = 'confirmed' AND NOT {$notEnded} THEN 'completed' ELSE b.status END";
}

function reservationReminderStateSql(): string
{
    $now = date('Y-m-d H:i:s');
    return "CASE
        WHEN b.reminder_sent_at IS NOT NULL THEN 'sent'
        WHEN COALESCE(b.reminder_last_error, '') <> '' THEN 'failed'
        WHEN COALESCE(r.reminders_enabled, 0) <> 1 THEN 'off'
        WHEN b.status = 'confirmed' AND CONCAT(b.booking_date, ' ', b.start_time) > '{$now}' THEN 'waiting'
        ELSE 'inactive' END";
}

/** @param array<string,mixed> $booking */
function reservationReminderLabel(array $booking): string
{
    return match ($booking['reminder_state'] ?? '') {
        'sent' => 'Odeslána ' . (string)$booking['reminder_sent_at'],
        'failed' => 'Odeslání selhalo',
        'off' => 'Vypnuto',
        'waiting' => 'Čeká',
        default => 'Neplánuje se',
    };
}

function reservationBookingDate(string $value): ?DateTimeImmutable
{
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value)) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
}

function reservationBookingMinutes(string $value): ?int
{
    if (preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])(?::00)?$/D', $value, $parts) !== 1) {
        return null;
    }
    return (int)$parts[1] * 60 + (int)$parts[2];
}

function reservationBookingTime(int $minutes): string
{
    return sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);
}

/** @param list<array<string,mixed>> $bookings */
function reservationBookingPeakOverlap(array $bookings, string $start, string $end): int
{
    $events = [];
    foreach ($bookings as $booking) {
        if (isset($booking['status']) && !in_array($booking['status'], ['pending', 'confirmed'], true)) {
            continue;
        }
        $from = max($start, (string)$booking['start_time']);
        $until = min($end, (string)$booking['end_time']);
        if ($from >= $until) {
            continue;
        }
        $events[$from] = ($events[$from] ?? 0) + 1;
        $events[$until] = ($events[$until] ?? 0) - 1;
    }
    ksort($events, SORT_STRING);
    $current = 0;
    $peak = 0;
    // Group equal endpoints: a booking ending at a boundary releases its place immediately.
    foreach ($events as $delta) {
        $current += $delta;
        $peak = max($peak, $current);
    }
    return $peak;
}

/**
 * @param array<string,mixed> $resource
 * @param array<string,mixed>|null $hours
 * @param list<array<string,mixed>> $slots
 * @return array{error:string,start_time:string,end_time:string,limit:int}
 */
function reservationValidateBookingTime(
    array $resource,
    ?array $hours,
    array $slots,
    bool $blocked,
    string $date,
    string $start,
    ?string $end,
    int $partySize,
    bool $enforceAdvanceWindow = true,
    ?DateTimeImmutable $now = null
): array {
    $result = ['error' => '', 'start_time' => '', 'end_time' => '', 'limit' => 0];
    $fail = static fn (string $error): array => array_replace($result, ['error' => $error]);
    $day = reservationBookingDate($date);
    if ($day === null) {
        return $fail('date');
    }
    if ((int)($resource['is_active'] ?? 0) !== 1) {
        return $fail('resource');
    }
    if ($partySize < 1 || ((int)$resource['capacity'] > 0 && $partySize > (int)$resource['capacity'])) {
        return $fail('party_size');
    }
    if ($blocked || $hours === null || !empty($hours['is_closed'])) {
        return $fail('closed');
    }
    $open = reservationBookingMinutes((string)$hours['open_time']);
    $close = reservationBookingMinutes((string)$hours['close_time']);
    $from = reservationBookingMinutes($start);
    $until = $end !== null ? reservationBookingMinutes($end) : null;
    if ($open === null || $close === null || $open >= $close || $from === null) {
        return $fail('time');
    }
    $mode = (string)$resource['slot_mode'];
    if ($mode === 'duration') {
        $duration = (int)$resource['slot_duration_min'];
        if ($duration < 1 || ($from - $open) % $duration !== 0) {
            return $fail('duration');
        }
        if ($end === null) {
            $until = $from + $duration;
        }
        if ($until === null || $until - $from !== $duration) {
            return $fail('duration');
        }
    }
    if ($until === null || $from < $open || $until > $close || $from >= $until) {
        return $fail('time');
    }
    $limit = (int)$resource['max_concurrent'];
    if ($mode === 'slots') {
        $limit = 0;
        foreach ($slots as $slot) {
            if (reservationBookingMinutes((string)$slot['start_time']) === $from
                && reservationBookingMinutes((string)$slot['end_time']) === $until) {
                $limit = (int)$slot['max_bookings'];
                break;
            }
        }
        if ($limit < 1) {
            return $fail('slot');
        }
    } elseif ($mode === 'range') {
        if (($from - $open) % 30 !== 0 || ($until - $open) % 30 !== 0) {
            return $fail('time');
        }
    } elseif ($mode !== 'duration') {
        return $fail('time');
    }
    if ($limit < 1) {
        return $fail('capacity');
    }
    $startTime = reservationBookingTime($from);
    $endTime = reservationBookingTime($until);
    $startAt = new DateTimeImmutable($date . ' ' . $startTime);
    $endAt = new DateTimeImmutable($date . ' ' . $endTime);
    // Reject wall times normalized across a daylight-saving gap.
    if ($startAt->format('Y-m-d H:i:s') !== $date . ' ' . $startTime
        || $endAt->format('Y-m-d H:i:s') !== $date . ' ' . $endTime) {
        return $fail('time');
    }
    if ($enforceAdvanceWindow) {
        $now ??= new DateTimeImmutable();
        $today = $now->setTime(0, 0);
        $maxDay = $today->modify('+' . max(0, (int)$resource['max_advance_days']) . ' days');
        if ($day < $today || $day > $maxDay
            || $startAt->getTimestamp() - $now->getTimestamp() < max(0, (int)$resource['min_advance_hours']) * 3600) {
            return $fail('advance');
        }
    }
    return ['error' => '', 'start_time' => $startTime, 'end_time' => $endTime, 'limit' => $limit];
}

/**
 * Generate in wall-clock minutes on the same grid the locked write validates.
 * A range needs at least one complete, unoccupied half-hour.
 *
 * @param array<string,mixed> $resource
 * @param array<string,mixed> $hours
 * @param list<array<string,mixed>> $slots
 * @param list<array<string,mixed>> $bookings
 * @return array{status:string,choices:list<string|array{start:string,end:string,free:int,max:int}>,ends:list<string>,ranges:list<string>}
 */
function reservationDayOptions(
    array $resource,
    string $date,
    array $hours,
    array $slots,
    array $bookings,
    DateTimeImmutable $now,
    bool $firstOnly = false
): array {
    $result = ['status' => 'closed', 'choices' => [], 'ends' => [], 'ranges' => []];
    $open = reservationBookingMinutes((string)($hours['open_time'] ?? ''));
    $close = reservationBookingMinutes((string)($hours['close_time'] ?? ''));
    if ($open === null || $close === null || $open >= $close || !empty($hours['is_closed'])) {
        return $result;
    }
    $mode = $resource['slot_mode'];
    $candidates = [];
    if ($mode === 'slots') {
        foreach ($slots as $slot) {
            $start = (string)$slot['start_time'];
            $end = (string)$slot['end_time'];
            $candidates[$start . '-' . $end] ??= $slot;
        }
    } else {
        $step = $mode === 'range' ? 30 : (int)$resource['slot_duration_min'];
        if ($step < 1 || $step > $close - $open) {
            return $result;
        }
        for ($minute = $open; $minute + $step <= $close; $minute += $step) {
            $candidates[] = ['start_time' => reservationBookingTime($minute), 'end_time' => reservationBookingTime($minute + $step)];
        }
    }

    $rangeStart = $rangeEnd = '';
    foreach ($candidates as $candidate) {
        $term = reservationValidateBookingTime(
            $resource,
            $hours,
            [$candidate],
            false,
            $date,
            (string)$candidate['start_time'],
            (string)$candidate['end_time'],
            1,
            true,
            $now
        );
        if ($term['error'] !== '') {
            if ($term['error'] === 'advance' && $result['status'] === 'closed') {
                $result['status'] = 'late';
            }
            continue;
        }
        $free = $term['limit'] - reservationBookingPeakOverlap($bookings, $term['start_time'], $term['end_time']);
        if ($free < 1) {
            if (!$result['choices']) {
                $result['status'] = 'full';
            }
            continue;
        }
        $result['status'] = 'available';
        $start = substr($term['start_time'], 0, 5);
        $end = substr($term['end_time'], 0, 5);
        $result['choices'][] = $mode === 'slots'
            ? ['start' => $start, 'end' => $end, 'free' => $free, 'max' => $term['limit']]
            : $start;
        if ($firstOnly) {
            break;
        }
        if ($mode === 'range') {
            $result['ends'][] = $end;
            if ($rangeEnd !== $start) {
                if ($rangeStart !== '') {
                    $result['ranges'][] = $rangeStart . ' až ' . $rangeEnd;
                }
                $rangeStart = $start;
            }
            $rangeEnd = $end;
        }
    }
    if ($rangeStart !== '') {
        $result['ranges'][] = $rangeStart . ' až ' . $rangeEnd;
    }
    return $result;
}

function reservationBookingValidationMessage(string $error): string
{
    return match ($error) {
        'date' => 'Vyberte skutečné datum rezervace.',
        'resource' => 'Vybraný rezervační zdroj již není dostupný.',
        'guest' => 'Tento zdroj již nepovoluje rezervace bez přihlášení.',
        'account' => 'Účet už není dostupný nebo není potvrzený. Zkontrolujte výběr uživatele nebo přihlášení.',
        'party_size' => 'Počet osob musí být kladný a nesmí překročit kapacitu zdroje.',
        'closed' => 'V tomto dni je zdroj uzavřený nebo blokovaný. Vyberte jiný den.',
        'slot' => 'Vyberte jeden ze skutečně vypsaných časových slotů.',
        'duration' => 'Vyberte čas začátku a délku podle vypsaných termínů zdroje.',
        'advance' => 'Termín nesplňuje povolený předstih rezervace. Vyberte jiný termín.',
        'capacity' => 'Vybraný čas byl právě obsazen. Nabídka byla aktualizována, vyberte prosím jiný čas.',
        default => 'Vyberte platný začátek a pozdější konec v otevírací době zdroje.',
    };
}

/** @return array<string,mixed>|null */
function reservationLockBookingResource(PDO $pdo, int $resourceId): ?array
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('Reservation validation requires a transaction held through INSERT.');
    }
    $stmt = $pdo->prepare('SELECT * FROM cms_res_resources WHERE id = ? FOR UPDATE');
    $stmt->execute([$resourceId]);
    $resource = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($resource) ? $resource : null;
}

/** @return array<string,mixed> */
function reservationValidateBookingInsert(
    PDO $pdo,
    int $resourceId,
    string $date,
    string $start,
    ?string $end,
    int $partySize,
    bool $enforceAdvanceWindow = true,
    bool $isGuest = false,
    ?int $accountId = null
): array {
    // Both entrypoints lock the same existing row, including for an empty booking day.
    $resource = reservationLockBookingResource($pdo, $resourceId);
    if ($resource === null) {
        return ['error' => 'resource'];
    }
    if ($enforceAdvanceWindow && $isGuest && empty($resource['allow_guests'])) {
        return ['error' => 'guest'];
    }
    if ($accountId !== null) {
        $accountLock = $pdo->prepare('SELECT id FROM cms_users WHERE id = ? AND is_confirmed = 1 FOR UPDATE');
        $accountLock->execute([$accountId]);
        if (!$accountLock->fetchColumn()) {
            return ['error' => 'account'];
        }
    }
    $day = reservationBookingDate($date);
    if ($day === null) {
        return ['error' => 'date'];
    }
    $dayOfWeek = (int)$day->format('N') - 1;
    $stmt = $pdo->prepare('SELECT * FROM cms_res_hours WHERE resource_id = ? AND day_of_week = ? FOR UPDATE');
    $stmt->execute([$resourceId, $dayOfWeek]);
    $hours = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt = $pdo->prepare('SELECT id FROM cms_res_blocked WHERE resource_id = ? AND blocked_date = ? FOR UPDATE');
    $stmt->execute([$resourceId, $date]);
    $blocked = $stmt->fetchColumn() !== false;
    $stmt = $pdo->prepare('SELECT * FROM cms_res_slots WHERE resource_id = ? AND day_of_week = ? ORDER BY start_time, id FOR UPDATE');
    $stmt->execute([$resourceId, $dayOfWeek]);
    $validation = reservationValidateBookingTime(
        $resource,
        is_array($hours) ? $hours : null,
        $stmt->fetchAll(PDO::FETCH_ASSOC),
        $blocked,
        $date,
        $start,
        $end,
        $partySize,
        $enforceAdvanceWindow
    );
    $validation['resource'] = $resource;
    if ($validation['error'] !== '') {
        return $validation;
    }
    // A locking read sees the latest committed bookings after waiting for the resource lock.
    $stmt = $pdo->prepare(
        "SELECT start_time, end_time FROM cms_res_bookings
         WHERE resource_id = ? AND booking_date = ? AND status IN ('pending', 'confirmed')
           AND start_time < ? AND end_time > ? FOR UPDATE"
    );
    $stmt->execute([$resourceId, $date, $validation['end_time'], $validation['start_time']]);
    if (reservationBookingPeakOverlap($stmt->fetchAll(PDO::FETCH_ASSOC), $validation['start_time'], $validation['end_time']) >= $validation['limit']) {
        $validation['error'] = 'capacity';
    }
    return $validation;
}

function reservationCompareAndSetBookingStatus(
    PDO $pdo,
    int $bookingId,
    string $fromStatus,
    string $toStatus,
    string $adminNote = '',
    ?string $calendarToken = null
): bool {
    $allowed = [
        'pending' => ['confirmed', 'rejected', 'cancelled'],
        'confirmed' => ['cancelled', 'completed', 'no_show'],
        'completed' => ['no_show'],
    ];
    if (!in_array($toStatus, $allowed[$fromStatus] ?? [], true)) {
        return false;
    }
    $set = ['status = ?', 'updated_at = NOW()'];
    $params = [$toStatus];
    if ($adminNote !== '') {
        $set[] = 'admin_note = ?';
        $params[] = $adminNote;
    }
    if ($toStatus === 'cancelled') {
        $set[] = 'cancelled_at = NOW()';
    }
    if ($calendarToken !== null) {
        $set[] = 'calendar_token = ?';
        $params[] = $calendarToken;
    }
    $params[] = $bookingId;
    $params[] = $fromStatus;
    $notEnded = reservationNotEndedSql('cms_res_bookings');
    $timeGuard = match ($toStatus) {
        'completed' => ' AND NOT ' . $notEnded,
        'no_show' => '',
        default => ' AND ' . $notEnded,
    };
    $stmt = $pdo->prepare('UPDATE cms_res_bookings SET ' . implode(', ', $set) . ' WHERE id = ? AND status = ?' . $timeGuard);
    $stmt->execute($params);
    return $stmt->rowCount() === 1;
}

function reservationRememberStatusConflict(int $bookingId, string $action, string $adminNote): void
{
    $_SESSION['reservation_status_conflict'] = [
        'booking_id' => $bookingId,
        'action' => $action,
        'admin_note' => $adminNote,
    ];
}

/** @return array{action:string,admin_note:string}|null */
function reservationTakeStatusConflict(int $bookingId): ?array
{
    $flash = $_SESSION['reservation_status_conflict'] ?? null;
    if (!is_array($flash) || ($flash['booking_id'] ?? null) !== $bookingId) {
        return null;
    }
    unset($_SESSION['reservation_status_conflict']);
    return [
        'action' => is_string($flash['action'] ?? null) ? $flash['action'] : '',
        'admin_note' => is_string($flash['admin_note'] ?? null) ? $flash['admin_note'] : '',
    ];
}

/** @param array<string,mixed> $booking */
function reservationBookingCanBeCancelled(array $booking, ?int $now = null): bool
{
    if (!in_array($booking['status'] ?? '', ['pending', 'confirmed'], true)) {
        return false;
    }
    $start = strtotime((string)$booking['booking_date'] . ' ' . (string)$booking['start_time']);
    $now ??= time();
    return $start !== false && $start > $now
        && $start - $now >= max(0, (int)$booking['cancellation_hours']) * 3600;
}

/** @param array<string,mixed> $booking */
function reservationCancelBooking(PDO $pdo, array $booking, ?int $userId = null, ?string $token = null): bool
{
    $pdo->beginTransaction();
    try {
        $resource = reservationLockBookingResource($pdo, (int)$booking['resource_id']);
        $stmt = $pdo->prepare('SELECT * FROM cms_res_bookings WHERE id = ? AND resource_id = ? FOR UPDATE');
        $stmt->execute([(int)$booking['id'], (int)$booking['resource_id']]);
        $current = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($resource === null || !is_array($current)
            || ($userId === null && $token === null)
            || ($userId !== null && (int)$current['user_id'] !== $userId)
            || ($token !== null && !hash_equals((string)$current['confirmation_token'], $token))) {
            $pdo->rollBack();
            return false;
        }
        $current['cancellation_hours'] = $resource['cancellation_hours'];
        if (!reservationBookingCanBeCancelled($current)
            || !reservationCompareAndSetBookingStatus($pdo, (int)$current['id'], (string)$current['status'], 'cancelled')) {
            $pdo->rollBack();
            return false;
        }
        reservationRecordBookingEvent(
            $pdo,
            (int)$current['id'],
            'cancelled',
            $token === null ? 'Rezervace byla zrušena přihlášeným uživatelem.' : 'Rezervace byla zrušena přes veřejný storno odkaz.',
            $userId,
            ['source' => $token === null ? 'account' : 'public_token'],
            true
        );
        $pdo->commit();
        return true;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

/** @param array<string,mixed> $booking */
function reservationSendCancellationNotice(array $booking): bool
{
    $name = (string)$booking['resource_name'];
    $body = "Dobrý den,\n\nvaše rezervace byla zrušena:\n\n"
        . "Zdroj: " . $name . "\nDatum: " . $booking['booking_date'] . "\n"
        . "Čas: " . substr($booking['start_time'], 0, 5) . ' – ' . substr($booking['end_time'], 0, 5) . "\n\n"
        . "Pokud máte dotazy, kontaktujte nás.";
    try {
        return reservationSendMail($booking, 'Rezervace zrušena – ' . $name, $body, 'reservation_cancelled', false);
    } catch (Throwable $exception) {
        koraLog('warning', 'Reservation cancellation notice failed', ['booking_id' => (int)$booking['id']]);
        return false;
    }
}
