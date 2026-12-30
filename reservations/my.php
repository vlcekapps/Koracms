<?php

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../lib/reservation_booking_validation.php';
header('Cache-Control: no-cache, no-store, must-revalidate');
checkMaintenanceMode();

if (!isModuleEnabled('reservations')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$currentUrl = BASE_URL . '/reservations/my.php';
$requestMethod = requireHttpMethods(['GET', 'HEAD']);
requirePublicLogin($currentUrl);

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');
$userId = currentUserId();
$nowTs = time();
$msg = $_GET['msg'] ?? '';

$statusLabels = [
    'pending' => 'Čeká na schválení',
    'confirmed' => 'Potvrzeno',
    'cancelled' => 'Zrušeno',
    'rejected' => 'Zamítnuto',
    'completed' => 'Dokončeno',
    'no_show' => 'Nedostavil se',
];

// Read one snapshot: a concurrent cron cannot put the same visit in two sections.
$accountBookings = $pdo->prepare(
    "SELECT b.id, b.booking_date, b.start_time, b.end_time, b.status, b.party_size, b.calendar_token,
            r.name AS resource_name, r.slug AS resource_slug, r.is_active AS resource_active, r.cancellation_hours
     FROM cms_res_bookings b
     LEFT JOIN cms_res_resources r ON r.id = b.resource_id
     WHERE b.user_id = ?
     ORDER BY b.booking_date, b.start_time, b.id"
);
$accountBookings->execute([$userId]);
$upcoming = $past = $cancelled = [];
while ($booking = $accountBookings->fetch(PDO::FETCH_ASSOC)) {
    $ended = (string)$booking['booking_date'] . ' ' . (string)$booking['end_time'] <= date('Y-m-d H:i:s', $nowTs);
    if ($ended && in_array($booking['status'], ['pending', 'confirmed'], true)) {
        $booking['status'] = $booking['status'] === 'confirmed' ? 'completed' : 'cancelled';
    }
    $booking['status_label'] = $statusLabels[$booking['status']] ?? $booking['status'];
    if ($booking['status'] === 'completed') {
        $past[] = $booking;
        continue;
    }
    if (!in_array($booking['status'], ['pending', 'confirmed'], true)) {
        $cancelled[] = $booking;
        continue;
    }
    $booking['can_cancel'] = $booking['resource_name'] !== null && reservationBookingCanBeCancelled($booking, $nowTs);
    $bookingTs = strtotime($booking['booking_date'] . ' ' . $booking['start_time']);
    $booking['calendar_url'] = '';
    if (
        $booking['status'] === 'confirmed'
        && $bookingTs !== false
        && $bookingTs > $nowTs
        && trim((string)($booking['calendar_token'] ?? '')) !== ''
    ) {
        $booking['calendar_url'] = reservationCalendarUrl($booking);
    }
    $upcoming[] = $booking;
}
$past = array_reverse($past);
$cancelled = array_reverse($cancelled);

$notice = $requestMethod === 'GET' ? ($_SESSION['reservation_account_notice'] ?? null) : null;
$flashMessage = $cancelError = $confirmBooking = null;
if (is_array($notice) && $notice['user_id'] === $userId) {
    if ($msg === 'cancel_error' && in_array($notice['message'], ['confirm', 'failed', 'unavailable'], true)) {
        $cancelError = match ($notice['message']) {
            'confirm' => 'Zaškrtněte potvrzení u rezervace, kterou chcete zrušit.',
            'failed' => 'Zrušení se nepodařilo uložit. Zkontrolujte stav rezervace u provozovatele.',
            default => 'Rezervaci nelze zrušit. Zkontrolujte její stav a lhůtu pro zrušení.',
        };
        if ($notice['message'] === 'confirm') {
            $confirmBooking = $notice['booking_id'];
        }
    } elseif ($notice['message'] === $msg) {
        $flashMessage = match ($msg) {
            'ok' => $notice['status'] === 'confirmed' ? 'Rezervace byla potvrzena.' : 'Rezervace byla uložena a čeká na schválení.',
            'cancelled' => 'Rezervace byla zrušena.',
            default => null,
        };
        if ($flashMessage !== null && !$notice['sent']) {
            $flashMessage .= ' Odeslání e-mailu se nepodařilo ověřit. Akci neopakujte, v případě potřeby kontaktujte provozovatele.';
        }
    }
    if ($flashMessage !== null || $cancelError !== null) {
        unset($_SESSION['reservation_account_notice']);
    }
}

renderPublicPage([
    'title' => 'Moje rezervace – ' . $siteName,
    'meta' => [
        'title' => 'Moje rezervace – ' . $siteName,
        'url' => BASE_URL . '/reservations/my.php',
    ],
    'view' => 'account/reservations',
    'view_data' => [
        'flashMessage' => $flashMessage,
        'cancelError' => $cancelError,
        'confirmBooking' => $confirmBooking,
        'sections' => [
            [
                'heading_id' => 'reservations-upcoming',
                'title' => 'Nadcházející rezervace',
                'items' => $upcoming,
                'empty' => 'Žádné nadcházející rezervace.',
                'show_actions' => true,
            ],
            [
                'heading_id' => 'reservations-past',
                'title' => 'Proběhlé rezervace',
                'items' => $past,
                'empty' => 'Žádné proběhlé rezervace.',
                'show_actions' => false,
            ],
            [
                'heading_id' => 'reservations-cancelled',
                'title' => 'Zrušené a zamítnuté',
                'items' => $cancelled,
                'empty' => 'Žádné zrušené nebo zamítnuté rezervace.',
                'show_actions' => false,
            ],
        ],
    ],
    'current_nav' => 'reservations',
    'body_class' => 'page-reservations-my',
    'page_kind' => 'account',
]);
