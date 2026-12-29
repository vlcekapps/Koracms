<?php

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../lib/reservation_booking_validation.php';
checkMaintenanceMode();
sendNoStoreNoIndexHeaders();

$requestMethod = requireHttpMethods(['GET', 'POST']);

if (!isModuleEnabled('reservations')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');
$token = $requestMethod === 'POST' ? ($_POST['token'] ?? '') : ($_GET['token'] ?? '');

if (!is_string($token) || !preg_match('/^[a-f0-9]{32}$/D', $token)) {
    header('Location: ' . BASE_URL . '/reservations/index.php');
    exit;
}

$stmt = $pdo->prepare(
    "SELECT b.*, r.cancellation_hours, r.name AS resource_name, u.email AS user_email
     FROM cms_res_bookings b
     JOIN cms_res_resources r ON r.id = b.resource_id
     LEFT JOIN cms_users u ON u.id = b.user_id
     WHERE b.confirmation_token = ?"
);
$stmt->execute([$token]);
$booking = $stmt->fetch();

if (!$booking) {
    $error = 'Rezervace nebyla nalezena.';
} elseif (!hash_equals((string)$booking['confirmation_token'], $token)) {
    $booking = null;
    $error = 'Rezervace nebyla nalezena.';
} elseif (!in_array($booking['status'], ['pending', 'confirmed'], true)) {
    $error = 'Tato rezervace již byla zrušena nebo dokončena.';
} else {
    $error = null;
}

$canCancel = false;
if ($error === null) {
    $hours = (int)$booking['cancellation_hours'];

    if (reservationBookingCanBeCancelled($booking)) {
        $canCancel = true;
    } else {
        $error = 'Lhůta pro bezplatné zrušení již vypršela (nejpozději ' . $hours . ' hodin předem).';
    }
}

$success = false;
$noticeSent = false;
$confirmError = false;
if ($requestMethod === 'POST' && $canCancel) {
    verifyCsrf();
    if (($_POST['confirm_cancel'] ?? null) !== '1') {
        $confirmError = true;
    } else {
        try {
            if (!reservationCancelBooking($pdo, $booking, null, $token)) {
                $error = 'Rezervaci již nelze zrušit. Stav nebo lhůta pro zrušení se mezitím změnily.';
            } else {
                $success = true;
                $noticeSent = reservationSendCancellationNotice($booking);
            }
        } catch (\PDOException $exception) {
            koraLog('warning', 'Guest reservation cancellation failed', ['booking_id' => (int)$booking['id']]);
            $error = 'Zrušení se nepodařilo uložit. Zkontrolujte stav rezervace u provozovatele.';
        }
    }
}

renderPublicPage([
    'title' => 'Zrušení rezervace – ' . $siteName,
    'meta' => [
        'title' => 'Zrušení rezervace – ' . $siteName,
        'url' => BASE_URL . '/reservations/cancel_booking.php',
    ],
    'view' => 'modules/reservations-cancel-booking',
    'view_data' => [
        'pageTitle' => 'Zrušení rezervace',
        'success' => $success,
        'noticeSent' => $noticeSent,
        'confirmError' => $confirmError,
        'error' => $error,
        'booking' => $booking ?: null,
        'token' => $token,
    ],
    'current_nav' => 'reservations',
    'body_class' => 'page-reservations-cancel-booking',
    'page_kind' => 'utility',
]);
