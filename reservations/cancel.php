<?php

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../lib/reservation_booking_validation.php';
checkMaintenanceMode();

if (!isModuleEnabled('reservations')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

requirePublicLogin(BASE_URL . '/reservations/my.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/reservations/my.php');
    exit;
}

verifyCsrf();

$pdo = db_connect();
$userId = currentUserId();
$bookingId = inputInt('post', 'booking_id');
$accountUrl = BASE_URL . '/reservations/my.php';
$problem = static function (string $message) use ($accountUrl, $userId, $bookingId): void {
    $_SESSION['reservation_account_notice'] = ['user_id' => $userId, 'message' => $message, 'booking_id' => $bookingId];
    header('Location: ' . $accountUrl . '?msg=cancel_error');
    exit;
};

if ($bookingId === null) {
    $problem('unavailable');
}
$stmt = $pdo->prepare(
    "SELECT b.*, r.cancellation_hours, r.name AS resource_name, u.email AS user_email
     FROM cms_res_bookings b
     JOIN cms_res_resources r ON r.id = b.resource_id
     JOIN cms_users u ON u.id = b.user_id
     WHERE b.id = ? AND b.user_id = ? AND b.status IN ('pending','confirmed')"
);
$stmt->execute([$bookingId, $userId]);
$booking = $stmt->fetch();
if (!$booking || !reservationBookingCanBeCancelled($booking)) {
    $problem('unavailable');
}
if (($_POST['confirm_cancel_' . $bookingId] ?? null) !== '1') {
    $problem('confirm');
}

try {
    if (!reservationCancelBooking($pdo, $booking, $userId)) {
        $problem('unavailable');
    }
} catch (\PDOException $exception) {
    koraLog('warning', 'Account reservation cancellation failed', ['booking_id' => $bookingId]);
    $problem('failed');
}

$_SESSION['reservation_account_notice'] = [
    'user_id' => $userId,
    'message' => 'cancelled',
    'sent' => reservationSendCancellationNotice($booking),
];
header('Location: ' . $accountUrl . '?msg=cancelled');
exit;
