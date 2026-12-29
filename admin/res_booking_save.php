<?php

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../lib/reservation_booking_validation.php';
requireCapability('bookings_manage', 'Přístup odepřen. Pro správu rezervací nemáte potřebné oprávnění.');
requireModuleEnabled('reservations');
verifyCsrf();

$pdo       = db_connect();
$bookingId = inputInt('post', 'booking_id');
$action    = $_POST['action'] ?? '';
$adminNote = is_string($_POST['admin_note'] ?? null) ? trim($_POST['admin_note']) : '';
$returnPath = is_string($_POST['redirect'] ?? null) ? trim($_POST['redirect']) : '';
$listRedirect = internalRedirectTarget($returnPath, BASE_URL . '/admin/res_bookings.php');

if ($bookingId === null || !in_array($action, ['approve', 'reject', 'cancel', 'complete', 'no_show'], true)) {
    header('Location: ' . $listRedirect);
    exit;
}

// Načtení rezervace + zdroje + uživatele
$stmt = $pdo->prepare(
    "SELECT b.*, r.name AS resource_name,
            u.email AS user_email, u.first_name AS user_first_name, u.last_name AS user_last_name
     FROM cms_res_bookings b
     LEFT JOIN cms_res_resources r ON r.id = b.resource_id
     LEFT JOIN cms_users u ON u.id = b.user_id
     WHERE b.id = ?"
);
$stmt->execute([$bookingId]);
$booking = $stmt->fetch();

if (!$booking) {
    header('Location: ' . $listRedirect);
    exit;
}

$detailRedirect = internalRedirectTarget(
    $returnPath,
    BASE_URL . '/admin/res_booking_detail.php?id=' . $bookingId
);

$redirectStatusConflict = static function () use ($bookingId, $action, $adminNote): void {
    reservationRememberStatusConflict($bookingId, $action, $adminNote);
    header('Location: ' . appendUrlQuery(BASE_URL . '/admin/res_booking_detail.php', [
        'id' => $bookingId,
        'error' => 'status_conflict',
        'action' => $action,
    ]));
    exit;
};

// ── Validace přechodu stavů ──
$allowed = [
    'approve'  => ['pending'],
    'reject'   => ['pending'],
    'cancel'   => ['confirmed'],
    'complete' => ['confirmed'],
    'no_show'  => ['confirmed', 'completed'],
];

if (!in_array($booking['status'], $allowed[$action], true)) {
    $redirectStatusConflict();
}

// Dokončit lze až po uplynutí end_time rezervace
if ($action === 'complete') {
    $bookingEnd = new DateTime($booking['booking_date'] . ' ' . $booking['end_time']);
    if ($bookingEnd > new DateTime()) {
        header('Location: ' . $detailRedirect);
        exit;
    }
}

if ($action === 'no_show' && (string)$booking['booking_date'] >= date('Y-m-d')) {
    header('Location: ' . appendUrlQuery(BASE_URL . '/admin/res_booking_detail.php', [
        'id' => $bookingId,
        'error' => 'no_show_not_available',
        'action' => $action,
    ]));
    exit;
}

$statusActionConfirmationField = 'confirm_reservation_status_' . $action;
$statusActionConfirmed = ($_POST[$statusActionConfirmationField] ?? null) === '1';
if (!$statusActionConfirmed) {
    header('Location: ' . appendUrlQuery($detailRedirect, [
        'error' => 'status_confirm_required',
        'action' => $action,
    ]));
    exit;
}

// ── Nový stav ──
$statusMap = [
    'approve'  => 'confirmed',
    'reject'   => 'rejected',
    'cancel'   => 'cancelled',
    'complete' => 'completed',
    'no_show'  => 'no_show',
];
$newStatus = $statusMap[$action];

$calendarToken = null;
if ($action === 'approve' && trim((string)($booking['calendar_token'] ?? '')) === '') {
    $calendarToken = reservationCalendarToken();
}

$pdo->beginTransaction();
try {
    if (!reservationCompareAndSetBookingStatus(
        $pdo,
        $bookingId,
        (string)$booking['status'],
        $newStatus,
        $adminNote,
        $calendarToken
    )) {
        $pdo->rollBack();
        $redirectStatusConflict();
    }

    $eventTypes = [
        'approve' => 'approved',
        'reject' => 'rejected',
        'cancel' => 'cancelled',
        'complete' => 'completed',
        'no_show' => 'no_show',
    ];
    $eventDescriptions = [
        'approve' => 'Rezervace byla schválena.',
        'reject' => 'Rezervace byla zamítnuta.',
        'cancel' => 'Rezervace byla zrušena administrátorem.',
        'complete' => 'Rezervace byla označena jako dokončená.',
        'no_show' => 'Rezervace byla označena jako neomluvená absence.',
    ];
    reservationRecordBookingEvent(
        $pdo,
        $bookingId,
        $eventTypes[$action],
        $eventDescriptions[$action],
        currentUserId(),
        ['from_status' => (string)$booking['status'], 'to_status' => $newStatus],
        true
    );
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}
logAction('booking_' . $action, "id={$bookingId}, new_status={$newStatus}");

$notificationBooking = reservationBookingForNotification($pdo, $bookingId);
if ($notificationBooking !== null && reservationBookingContactEmail($notificationBooking) !== '') {
    $statusLabels = [
        'confirmed' => 'potvrzena',
        'rejected'  => 'zamítnuta',
        'cancelled' => 'zrušena',
        'completed' => 'dokončena',
        'no_show'   => 'označena jako neomluvená',
    ];

    $statusLabel = $statusLabels[$newStatus];
    $subject = 'Rezervace ' . $statusLabel . ' – ' . (string)$notificationBooking['resource_name'];
    $body = reservationStatusMailBody($notificationBooking, $statusLabel, $adminNote);
    reservationSendMail($notificationBooking, $subject, $body, 'reservation_status_changed', $newStatus === 'confirmed');
}

$successRedirect = appendUrlQuery($detailRedirect, ['ok' => 1]);
header('Location: ' . $successRedirect);
exit;
