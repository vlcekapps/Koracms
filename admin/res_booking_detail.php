<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/../lib/reservation_booking_validation.php';
requireCapability('bookings_manage', 'Přístup odepřen. Pro správu rezervací nemáte potřebné oprávnění.');
requireModuleEnabled('reservations');

$pdo = db_connect();
$id = inputInt('get', 'id');

if ($id === null) {
    header('Location: res_bookings.php');
    exit;
}

$reminderSql = reservationReminderStateSql();
$stmt = $pdo->prepare(
    "SELECT b.*, r.name AS resource_name, r.slug AS resource_slug, r.is_active AS resource_active, {$reminderSql} AS reminder_state,
            u.email AS user_email, u.first_name AS user_first_name,
            u.last_name AS user_last_name, u.phone AS user_phone
     FROM cms_res_bookings b
     LEFT JOIN cms_res_resources r ON r.id = b.resource_id
     LEFT JOIN cms_users u ON u.id = b.user_id
     WHERE b.id = ?"
);
$stmt->execute([$id]);
$booking = $stmt->fetch();

if (!$booking) {
    header('Location: res_bookings.php');
    exit;
}

$statusLabels = reservationBookingStatusLabels();
$redirect = internalRedirectTarget(is_string($_GET['redirect'] ?? null) ? trim($_GET['redirect']) : '', BASE_URL . '/admin/res_bookings.php');
$backLabel = parse_url($redirect, PHP_URL_PATH) === BASE_URL . '/admin/review_queue.php'
    ? 'Zpět do fronty ke schválení'
    : 'Zpět na přehled rezervací';
$resourcePublicPath = !empty($booking['resource_active']) && !empty($booking['resource_slug']) ? reservationResourcePublicPath($booking) : '';

$contactName = '';
$contactEmail = '';
$contactPhone = '';

if (!empty($booking['user_id'])) {
    $contactName = trim((string)($booking['user_first_name'] ?? '') . ' ' . (string)($booking['user_last_name'] ?? ''));
    $contactEmail = (string)($booking['user_email'] ?? '');
    $contactPhone = (string)($booking['user_phone'] ?? '');
} else {
    $contactName = trim((string)($booking['guest_name'] ?? ''));
    $contactEmail = (string)($booking['guest_email'] ?? '');
    $contactPhone = (string)($booking['guest_phone'] ?? '');
}

$bookingEndDt = new DateTime((string)$booking['booking_date'] . ' ' . (string)$booking['end_time']);
$ended = $bookingEndDt <= new DateTime();
$canComplete = $booking['status'] === 'confirmed' && $ended;
$statusKey = preg_replace('/[^a-z0-9_-]/', '', (string)($booking['status'] ?? '')) ?: 'unknown';
$eventLabels = reservationBookingEventLabels();
$bookingEvents = [];
$statusActionErrorCode = is_string($_GET['error'] ?? null) ? trim($_GET['error']) : '';
$statusActionError = $statusActionErrorCode === 'status_confirm_required';
$statusConflict = $statusActionErrorCode === 'status_conflict';
$statusConflictFlash = $statusConflict ? reservationTakeStatusConflict($id) : null;
$statusConflictNote = $statusConflictFlash['admin_note'] ?? '';
$statusActionErrorParam = is_string($_GET['action'] ?? null) ? trim($_GET['action']) : '';
$statusActionErrorAction = in_array($statusActionErrorParam, ['approve', 'reject', 'cancel', 'complete', 'no_show'], true)
    ? $statusActionErrorParam
    : '';
$statusActionErrorMessage = match ($statusActionErrorCode) {
    'status_confirm_required' => 'Změnu stavu rezervace nejde provést bez potvrzení kontroly rezervace, nového stavu a případného e-mailového oznámení.',
    'status_conflict' => 'Rezervace byla mezitím změněna nebo její termín uplynul. Požadovaná změna se neprovedla a žádné oznámení se neodeslalo. Zkontrolujte aktuální stav níže; případnou další akci znovu potvrďte.',
    'no_show_not_available' => 'Neomluvenou absenci lze označit až následující den po termínu rezervace. Stav se nezměnil a žádné oznámení se neodeslalo.',
    default => '',
};
$statusActionFormErrorAttributes = static function (string $action) use ($statusActionErrorAction, $statusActionErrorMessage): string {
    return $statusActionErrorMessage !== '' && $statusActionErrorAction === $action
        ? ' aria-describedby="reservation-status-error"'
        : '';
};
$renderStatusConfirmation = static function (string $action, string $reviewText) use ($statusActionError, $statusActionErrorAction): void {
    $actionId = str_replace('_', '-', $action);
    $fieldName = 'confirm_reservation_status_' . $action;
    $fieldId = 'confirm-reservation-status-' . $actionId;
    $reviewId = 'reservation-status-review-' . $actionId;
    $errorId = 'reservation-status-confirm-' . $actionId . '-error';
    $fieldErrors = $statusActionError && $statusActionErrorAction === $action ? [$fieldName] : [];
    ?>
    <p id="<?= h($reviewId) ?>" class="field-help field-help--flush"><?= h($reviewText) ?></p>
    <label for="<?= h($fieldId) ?>" class="admin-checkbox-label">
      <input type="checkbox" id="<?= h($fieldId) ?>" name="<?= h($fieldName) ?>" value="1" required aria-required="true"<?= adminFieldAttributes($fieldName, $fieldErrors, [], [$reviewId], $errorId) ?>>
      Potvrzuji, že jsem zkontroloval(a) rezervaci, nový stav a dopad na zákazníka.
    </label>
    <?php adminRenderFieldError($fieldName, $fieldErrors, [], 'Před změnou stavu zaškrtněte potvrzení kontroly rezervace, nového stavu a případného e-mailového oznámení.', $errorId); ?>
    <?php
};
try {
    $eventsStmt = $pdo->prepare(
        "SELECT e.*, COALESCE(NULLIF(TRIM(CONCAT(u.first_name, ' ', u.last_name)), ''), u.email) AS actor_label
         FROM cms_res_booking_events e
         LEFT JOIN cms_users u ON u.id = e.actor_user_id
         WHERE e.booking_id = ?
         ORDER BY e.created_at, e.id"
    );
    $eventsStmt->execute([$id]);
    $bookingEvents = $eventsStmt->fetchAll();
} catch (\PDOException $e) {
    $bookingEvents = [];
}

adminHeader('Detail rezervace #' . (int)$booking['id']);
?>
<?php if (isset($_GET['ok']) && $statusActionErrorMessage === ''): ?>
  <p role="status" class="success">Rezervace byla úspěšně aktualizována.</p>
<?php endif; ?>
<?php if ($statusActionErrorMessage !== ''): ?>
  <div class="error" role="alert" aria-atomic="true" aria-labelledby="reservation-status-error">
    <p id="reservation-status-error"><?= h($statusActionErrorMessage) ?></p>
  </div>
<?php endif; ?>

<?php if ($statusConflictNote !== ''): ?>
  <section aria-labelledby="reservation-conflict-note-heading">
    <h2 id="reservation-conflict-note-heading">Neuložená poznámka</h2>
    <p id="reservation-conflict-note-help">Tato rozepsaná poznámka se kvůli souběžné změně neuložila. Zůstává zde pro vaši kontrolu, i když už původní akce není dostupná.</p>
    <label for="reservation-conflict-note">Vaše rozepsaná poznámka</label>
    <textarea id="reservation-conflict-note" rows="3" readonly class="res-booking-textarea--compact" aria-describedby="reservation-conflict-note-help"><?= h($statusConflictNote) ?></textarea>
  </section>
<?php endif; ?>

<p><a href="<?= h($redirect) ?>"><span aria-hidden="true">&larr;</span> <?= h($backLabel) ?></a></p>

<div class="table-responsive" role="region" tabindex="0" aria-labelledby="booking-detail-table-caption">
<table>
  <caption id="booking-detail-table-caption" class="sr-only">Informace o rezervaci</caption>
  <tbody>
    <tr><th scope="row">ID</th><td><?= (int)$booking['id'] ?></td></tr>
    <tr>
      <th scope="row">Zdroj</th>
      <td>
        <?= h((string)($booking['resource_name'] ?? '–')) ?>
        <?php if ($resourcePublicPath !== ''): ?>
          <br><small><a href="<?= h($resourcePublicPath) ?>" target="_blank" rel="noopener noreferrer">Zobrazit zdroj na webu<?= newWindowLinkSrOnlySuffix() ?></a></small>
        <?php endif; ?>
      </td>
    </tr>
    <tr><th scope="row">Jméno</th><td><?= h($contactName !== '' ? $contactName : '–') ?></td></tr>
    <tr><th scope="row">E-mail</th><td><?= $contactEmail !== '' ? '<a href="mailto:' . h($contactEmail) . '">' . h($contactEmail) . '</a>' : '–' ?></td></tr>
    <tr><th scope="row">Telefon</th><td><?= h($contactPhone !== '' ? $contactPhone : '–') ?></td></tr>
    <tr><th scope="row">Typ</th><td><?= !empty($booking['user_id']) ? 'Registrovaný uživatel' : 'Host' ?></td></tr>
    <tr><th scope="row">Datum</th><td><time datetime="<?= h((string)$booking['booking_date']) ?>"><?= h((string)$booking['booking_date']) ?></time></td></tr>
    <tr><th scope="row">Čas</th><td><?= h((string)$booking['start_time']) ?> – <?= h((string)$booking['end_time']) ?></td></tr>
    <tr><th scope="row">Počet osob</th><td><?= (int)$booking['party_size'] ?></td></tr>
    <tr><th scope="row">Poznámka</th><td><?= h((string)($booking['notes'] ?: '–')) ?></td></tr>
    <tr>
      <th scope="row">Stav</th>
      <td>
        <strong class="res-booking-status--<?= h($statusKey) ?>">
          <?= h((string)($statusLabels[$booking['status']] ?? $booking['status'])) ?>
        </strong>
      </td>
    </tr>
    <tr><th scope="row">Připomínka</th><td><?= h(reservationReminderLabel($booking)) ?></td></tr>
    <tr><th scope="row">Poznámka administrátora</th><td><?= h((string)($booking['admin_note'] ?: '–')) ?></td></tr>
    <tr><th scope="row">Vytvořeno</th><td><?= h((string)$booking['created_at']) ?></td></tr>
    <?php if (!empty($booking['cancelled_at'])): ?>
      <tr><th scope="row">Zrušeno</th><td><?= h((string)$booking['cancelled_at']) ?></td></tr>
    <?php endif; ?>
    <?php if (!empty($booking['updated_at'])): ?>
      <tr><th scope="row">Aktualizováno</th><td><?= h((string)$booking['updated_at']) ?></td></tr>
    <?php endif; ?>
  </tbody>
</table>
</div>

<section aria-labelledby="reservation-history-heading">
  <h2 id="reservation-history-heading">Historie rezervace</h2>
  <?php if ($bookingEvents === []): ?>
    <p>Zatím tu není žádná zaznamenaná historie této rezervace.</p>
  <?php else: ?>
    <div class="table-responsive" role="region" tabindex="0" aria-labelledby="booking-history-table-caption">
    <table>
      <caption id="booking-history-table-caption">Historie změn rezervace #<?= (int)$booking['id'] ?></caption>
      <thead>
        <tr>
          <th scope="col">Čas</th>
          <th scope="col">Událost</th>
          <th scope="col">Popis</th>
          <th scope="col">Uživatel</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($bookingEvents as $event): ?>
          <tr>
            <td><?= h((string)$event['created_at']) ?></td>
            <td><?= h((string)($eventLabels[$event['event_type']] ?? $event['event_type'])) ?></td>
            <td><?= h((string)($event['description'] ?? '')) ?></td>
            <td><?= h(trim((string)($event['actor_label'] ?? '')) !== '' ? (string)$event['actor_label'] : 'Systém') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
</section>

<h2>Co můžete udělat</h2>

<?php if ($ended && in_array($booking['status'], ['pending', 'confirmed'], true)): ?>
  <p><?= $booking['status'] === 'pending'
      ? 'Termín uplynul bez schválení. Při dalším spuštění cronu se rezervace automaticky zruší.'
      : 'Termín uplynul. Při dalším spuštění cronu se rezervace automaticky dokončí.' ?></p>
<?php endif; ?>

<?php if (!$ended && $booking['status'] === 'pending'): ?>
  <div class="button-row button-row--top res-booking-actions">
    <form action="res_booking_save.php" method="post"<?= $statusActionFormErrorAttributes('approve') ?>>
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="booking_id" value="<?= (int)$booking['id'] ?>">
      <input type="hidden" name="action" value="approve">
      <input type="hidden" name="redirect" value="<?= h(BASE_URL . '/admin/res_booking_detail.php?id=' . (int)$booking['id'] . '&redirect=' . rawurlencode($redirect)) ?>">
      <fieldset class="res-booking-fieldset">
        <legend>Schválení rezervace</legend>
        <?php $renderStatusConfirmation('approve', 'Schválení změní stav na Potvrzená, doplní kalendářový token a odešle potvrzení na kontakt rezervace, pokud je e-mail k dispozici.'); ?>
        <div class="res-booking-action-row">
          <button type="submit" class="btn btn-success" data-confirm="Schválit rezervaci? Tato akce může odeslat potvrzení zákazníkovi.">Schválit</button>
        </div>
      </fieldset>
    </form>

    <form action="res_booking_save.php" method="post"<?= $statusActionFormErrorAttributes('reject') ?>>
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="booking_id" value="<?= (int)$booking['id'] ?>">
      <input type="hidden" name="action" value="reject">
      <input type="hidden" name="redirect" value="<?= h(BASE_URL . '/admin/res_booking_detail.php?id=' . (int)$booking['id'] . '&redirect=' . rawurlencode($redirect)) ?>">
      <fieldset class="res-booking-fieldset">
        <legend>Zamítnutí</legend>
        <?php $renderStatusConfirmation('reject', 'Zamítnutí změní stav na Zamítnutá a odešle informační e-mail na kontakt rezervace, pokud je e-mail k dispozici.'); ?>
        <label for="admin_note_reject">Poznámka</label>
        <textarea id="admin_note_reject" name="admin_note" rows="3" class="res-booking-textarea--reject" aria-describedby="admin-note-reject-help"><?= h(($statusConflictFlash['action'] ?? '') === 'reject' ? $statusConflictNote : '') ?></textarea>
        <small id="admin-note-reject-help" class="field-help">Nepovinné pole.</small>
        <div class="res-booking-action-row">
          <button type="submit" class="btn btn-danger" data-confirm="Zamítnout rezervaci?">Zamítnout</button>
        </div>
      </fieldset>
    </form>
  </div>
<?php endif; ?>

<?php if (!$ended && $booking['status'] === 'confirmed'): ?>
  <form action="res_booking_save.php" method="post" class="res-booking-form"<?= $statusActionFormErrorAttributes('cancel') ?>>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="booking_id" value="<?= (int)$booking['id'] ?>">
    <input type="hidden" name="action" value="cancel">
    <input type="hidden" name="redirect" value="<?= h(BASE_URL . '/admin/res_booking_detail.php?id=' . (int)$booking['id'] . '&redirect=' . rawurlencode($redirect)) ?>">
    <fieldset class="res-booking-fieldset">
      <legend>Zrušení rezervace</legend>
      <?php $renderStatusConfirmation('cancel', 'Zrušení změní stav na Zrušená, nastaví čas zrušení a odešle informační e-mail na kontakt rezervace, pokud je e-mail k dispozici.'); ?>
      <label for="admin_note_cancel">Poznámka</label>
      <textarea id="admin_note_cancel" name="admin_note" rows="2" class="res-booking-textarea--compact" aria-describedby="admin-note-cancel-help"><?= h(($statusConflictFlash['action'] ?? '') === 'cancel' ? $statusConflictNote : '') ?></textarea>
      <small id="admin-note-cancel-help" class="field-help">Nepovinné pole.</small>
      <div class="res-booking-action-row">
        <button type="submit" class="btn btn-danger" data-confirm="Zrušit rezervaci?">Zrušit</button>
      </div>
    </fieldset>
  </form>
<?php endif; ?>

<?php if ($canComplete): ?>
  <form action="res_booking_save.php" method="post" class="res-booking-form"<?= $statusActionFormErrorAttributes('complete') ?>>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="booking_id" value="<?= (int)$booking['id'] ?>">
    <input type="hidden" name="action" value="complete">
    <input type="hidden" name="redirect" value="<?= h(BASE_URL . '/admin/res_booking_detail.php?id=' . (int)$booking['id'] . '&redirect=' . rawurlencode($redirect)) ?>">
    <fieldset class="res-booking-fieldset">
      <legend>Dokončení rezervace</legend>
      <?php $renderStatusConfirmation('complete', 'Dokončení změní stav na Dokončená a zapíše změnu do historie rezervace. Pokud je k dispozici e-mail, zákazníkovi přijde oznámení. Použijte ho až po skutečném konci termínu.'); ?>
      <div class="res-booking-action-row">
        <button type="submit" class="btn res-booking-complete-button">Označit jako dokončenou</button>
      </div>
    </fieldset>
  </form>
<?php elseif (!$ended && $booking['status'] === 'confirmed'): ?>
  <p class="res-booking-pending-note">Označit jako dokončenou bude možné po <?= h($bookingEndDt->format('d.m.Y H:i')) ?>.</p>
<?php endif; ?>

<?php if (in_array($booking['status'], ['confirmed', 'completed'], true) && (string)$booking['booking_date'] < date('Y-m-d')): ?>
  <form action="res_booking_save.php" method="post" class="res-booking-form"<?= $statusActionFormErrorAttributes('no_show') ?>>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="booking_id" value="<?= (int)$booking['id'] ?>">
    <input type="hidden" name="action" value="no_show">
    <input type="hidden" name="redirect" value="<?= h(BASE_URL . '/admin/res_booking_detail.php?id=' . (int)$booking['id'] . '&redirect=' . rawurlencode($redirect)) ?>">
    <fieldset class="res-booking-fieldset">
      <legend>Neomluvená absence</legend>
      <?php $renderStatusConfirmation('no_show', 'Označení absence změní stav na Neomluvená absence a zapíše změnu do historie rezervace.'); ?>
      <label for="admin_note_noshow">Poznámka</label>
      <textarea id="admin_note_noshow" name="admin_note" rows="2" class="res-booking-textarea--compact" aria-describedby="admin-note-noshow-help"><?= h(($statusConflictFlash['action'] ?? '') === 'no_show' ? $statusConflictNote : '') ?></textarea>
      <small id="admin-note-noshow-help" class="field-help">Nepovinné pole.</small>
      <div class="res-booking-action-row">
        <button type="submit" class="btn btn-danger"
                data-confirm="Označit rezervaci jako neomluvenou? Tato akce se zaznamená do historie.">Nedostavil se</button>
      </div>
    </fieldset>
  </form>
<?php endif; ?>

<?php adminFooter(); ?>
