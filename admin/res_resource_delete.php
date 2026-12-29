<?php

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../lib/reservation_booking_validation.php';
requireCapability('bookings_manage', 'Přístup odepřen. Pro správu zdrojů rezervací nemáte potřebné oprávnění.');
requireModuleEnabled('reservations');

$redirectToResources = static function (array $params = []): void {
    $target = BASE_URL . '/admin/res_resources.php';
    if ($params !== []) {
        $target .= '?' . http_build_query($params);
    }
    header('Location: ' . $target);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $redirectToResources();
}

verifyCsrf();

$pdo = db_connect();
$id  = inputInt('post', 'id');

if ($id === null) {
    $redirectToResources();
}

$resourceStmt = $pdo->prepare('SELECT id, name FROM cms_res_resources WHERE id = ?');
$resourceStmt->execute([$id]);
$resource = $resourceStmt->fetch();
if (!$resource) {
    $redirectToResources();
}

$confirmFieldName = 'confirm_res_resource_delete_' . $id;
$confirmedResourceDelete = isset($_POST[$confirmFieldName])
    && $_POST[$confirmFieldName] === '1';
if (!$confirmedResourceDelete) {
    $redirectToResources(['delete_error' => 'confirm_required', 'delete_error_id' => $id]);
}

$pdo->beginTransaction();
try {
    $resource = reservationLockBookingResource($pdo, $id);
    if ($resource === null) {
        $pdo->rollBack();
        $redirectToResources();
    }
    $open = reservationResourceOpenBookings($pdo, $id)[$id] ?? [];
    $review = reservationResourceDeleteReview($id, (string)$resource['name'], $open);
    if (($_POST['resource_review_' . $id] ?? null) !== $review) {
        $pdo->rollBack();
        $redirectToResources(['delete_error' => 'changed', 'delete_error_id' => $id]);
    }
    $futureCancelCount = count($open);
    $locationCountStmt = $pdo->prepare('SELECT COUNT(*) FROM cms_res_resource_locations WHERE resource_id = ?');
    $locationCountStmt->execute([$id]);
    $locationCount = (int)$locationCountStmt->fetchColumn();

    $blockedCountStmt = $pdo->prepare('SELECT COUNT(*) FROM cms_res_blocked WHERE resource_id = ?');
    $blockedCountStmt->execute([$id]);
    $blockedCount = (int)$blockedCountStmt->fetchColumn();

    $slotCountStmt = $pdo->prepare('SELECT COUNT(*) FROM cms_res_slots WHERE resource_id = ?');
    $slotCountStmt->execute([$id]);
    $slotCount = (int)$slotCountStmt->fetchColumn();

    $hoursCountStmt = $pdo->prepare('SELECT COUNT(*) FROM cms_res_hours WHERE resource_id = ?');
    $hoursCountStmt->execute([$id]);
    $hoursCount = (int)$hoursCountStmt->fetchColumn();

    $cancel = $pdo->prepare(
        "UPDATE cms_res_bookings
         SET status = 'cancelled', cancelled_at = COALESCE(cancelled_at, NOW()), updated_at = NOW()
         WHERE id = ? AND resource_id = ? AND status IN ('pending', 'confirmed')"
    );
    foreach (array_keys($open) as $bookingId) {
        $cancel->execute([$bookingId, $id]);
        if ($cancel->rowCount() !== 1) {
            throw new RuntimeException('Reservation changed during resource deletion.');
        }
        reservationRecordBookingEvent(
            $pdo,
            $bookingId,
            'cancelled',
            'Rezervace zrušena při odstranění zdroje: ' . (string)$resource['name'],
            currentUserId(),
            [],
            true
        );
    }

    $pdo->prepare("DELETE FROM cms_res_resource_locations WHERE resource_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM cms_res_blocked WHERE resource_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM cms_res_slots   WHERE resource_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM cms_res_hours   WHERE resource_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM cms_res_resources WHERE id = ?")->execute([$id]);

    logAction(
        'res_resource_delete',
        "id={$id};future_cancelled_count={$futureCancelCount};location_count={$locationCount};hours_count={$hoursCount};slot_count={$slotCount};blocked_count={$blockedCount}"
    );
    $pdo->commit();
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

$redirectToResources(['deleted' => '1']);
