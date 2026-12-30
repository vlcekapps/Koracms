<div class="auth-shell">
  <section class="surface surface--narrow" aria-labelledby="cancel-booking-title">
    <p class="section-kicker">Rezervace</p>
    <h1 id="cancel-booking-title" class="section-title section-title--hero"><?= h($pageTitle) ?></h1>

    <?php if ($success): ?>
      <div class="status-message status-message--success" role="status" aria-atomic="true" aria-labelledby="reservation-cancel-success-message">
        <p id="reservation-cancel-success-message"><strong>Rezervace byla úspěšně zrušena.</strong></p>
        <p><?= !empty($noticeSent) ? 'Potvrzení jsme odeslali e-mailem.' : 'Odeslání e-mailu se nepodařilo ověřit. Rezervace je přesto zrušena.' ?></p>
      </div>
      <div class="button-row button-row--start">
        <a class="button-secondary" href="<?= BASE_URL ?>/reservations/index.php">Zpět na přehled zdrojů</a>
      </div>
    <?php elseif ($error !== null): ?>
      <div class="status-message status-message--error" role="alert" aria-atomic="true" aria-labelledby="reservation-cancel-error-message">
        <p id="reservation-cancel-error-message"><?= h($error) ?></p>
      </div>
      <div class="button-row button-row--start">
        <a class="button-secondary" href="<?= BASE_URL ?>/reservations/index.php">Zpět na přehled zdrojů</a>
      </div>
    <?php else: ?>
      <p class="section-subtitle">Opravdu chcete zrušit tuto rezervaci?</p>

      <div class="table-shell" role="group" tabindex="0" aria-labelledby="reservation-cancel-caption">
        <table class="data-table">
          <caption id="reservation-cancel-caption" class="sr-only">Detail rezervace</caption>
          <tbody>
            <tr><th scope="row">Zdroj</th><td><?= h($booking['resource_name']) ?></td></tr>
            <tr><th scope="row">Datum</th><td><time datetime="<?= h($booking['booking_date']) ?>"><?= formatCzechDate($booking['booking_date']) ?></time></td></tr>
            <tr><th scope="row">Čas</th><td><?= h(substr($booking['start_time'], 0, 5)) ?> – <?= h(substr($booking['end_time'], 0, 5)) ?></td></tr>
            <tr><th scope="row">Počet osob</th><td><?= (int)$booking['party_size'] ?></td></tr>
            <?php if ($booking['guest_name']): ?>
              <tr><th scope="row">Jméno</th><td><?= h($booking['guest_name']) ?></td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <form method="post" action="<?= BASE_URL ?>/reservations/cancel_booking.php" class="form-stack">
        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
        <input type="hidden" name="token" value="<?= h($token) ?>">
        <fieldset class="form-fieldset">
          <legend>Zrušení rezervace</legend>
          <input type="checkbox" id="confirm-cancel" name="confirm_cancel" value="1" required autocomplete="off"<?= !empty($confirmError) ? ' aria-invalid="true" aria-describedby="confirm-cancel-error"' : '' ?>>
          <label for="confirm-cancel">Potvrzuji zrušení uvedené rezervace</label>
          <?php if (!empty($confirmError)): ?>
            <p class="error" id="confirm-cancel-error" role="alert">Zaškrtněte potvrzení zrušení rezervace.</p>
          <?php endif; ?>
        </fieldset>
        <div class="button-row button-row--start">
          <button type="submit" class="button-danger">Zrušit rezervaci</button>
          <a class="button-secondary" href="<?= BASE_URL ?>/reservations/index.php">Zpět</a>
        </div>
      </form>
    <?php endif; ?>
  </section>
</div>
