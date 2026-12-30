<div class="listing-shell">
  <section class="surface" aria-labelledby="my-reservations-title">
    <div class="section-heading">
      <div>
        <p class="section-kicker">Můj účet</p>
        <h1 id="my-reservations-title" class="section-title section-title--hero">Moje rezervace</h1>
      </div>
    </div>

    <?php if (!empty($cancelError)): ?>
      <p class="status-message status-message--error" id="cancel-error" role="alert" aria-atomic="true"><?= h($cancelError) ?></p>
    <?php elseif ($flashMessage !== null): ?>
      <div class="status-message status-message--success" role="status" aria-atomic="true" aria-labelledby="my-reservations-flash-message">
        <p id="my-reservations-flash-message"><?= h($flashMessage) ?></p>
      </div>
    <?php endif; ?>

    <div class="stack-sections">
      <?php foreach ($sections as $section): ?>
        <section aria-labelledby="<?= h($section['heading_id']) ?>">
          <h2 id="<?= h($section['heading_id']) ?>" class="section-title section-title--compact"><?= h($section['title']) ?></h2>

          <?php if (empty($section['items'])): ?>
            <p class="empty-state"><?= h($section['empty']) ?></p>
          <?php else: ?>
            <div class="table-shell" role="group" tabindex="0" aria-labelledby="<?= h($section['heading_id']) ?>">
              <table class="data-table" aria-labelledby="<?= h($section['heading_id']) ?>">
                <thead>
                  <tr>
                    <th scope="col">Prostor</th>
                    <th scope="col">Datum</th>
                    <th scope="col">Čas</th>
                    <th scope="col">Osob</th>
                    <th scope="col">Stav</th>
                    <?php if ($section['show_actions']): ?>
                      <th scope="col">Akce</th>
                    <?php endif; ?>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($section['items'] as $booking): ?>
                    <tr>
                      <th scope="row">
                        <?php if (!empty($booking['resource_active']) && !empty($booking['resource_slug'])): ?>
                          <a href="<?= h(reservationResourcePublicPath($booking)) ?>"><?= h((string)$booking['resource_name']) ?></a>
                        <?php else: ?>
                          <?= h((string)($booking['resource_name'] ?? 'Odstraněný zdroj')) ?>
                        <?php endif; ?>
                      </th>
                      <td><time datetime="<?= h($booking['booking_date']) ?>"><?= formatCzechDate($booking['booking_date']) ?></time></td>
                      <td><?= h(substr($booking['start_time'], 0, 5)) ?> – <?= h(substr($booking['end_time'], 0, 5)) ?></td>
                      <td><?= (int)$booking['party_size'] ?></td>
                      <td><span class="status-badge status-badge--<?= h($booking['status']) ?>"><?= h($booking['status_label']) ?></span></td>
                      <?php if ($section['show_actions']): ?>
                        <td>
                          <?php if (!empty($booking['calendar_url'])): ?>
                            <a class="button-secondary" href="<?= h((string)$booking['calendar_url']) ?>" type="text/calendar">Stáhnout do kalendáře (ICS)<span class="sr-only">: <?= h($booking['resource_name']) ?>, <?= h(formatCzechDate($booking['booking_date'] . ' ' . $booking['start_time'])) ?> až <?= h(substr($booking['end_time'], 0, 5)) ?></span></a>
                          <?php endif; ?>
                          <?php if (!empty($booking['can_cancel'])): ?>
                            <form method="post" action="<?= BASE_URL ?>/reservations/cancel.php" class="inline-form">
                              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                              <input type="hidden" name="booking_id" value="<?= (int)$booking['id'] ?>">
                              <?php $term = $booking['resource_name'] . ', ' . formatCzechDate($booking['booking_date'] . ' ' . $booking['start_time']) . ' až ' . substr($booking['end_time'], 0, 5); ?>
                              <fieldset class="form-fieldset">
                                <legend class="sr-only">Zrušení rezervace: <?= h($term) ?></legend>
                                <input type="checkbox" id="confirm-cancel-<?= (int)$booking['id'] ?>" name="confirm_cancel_<?= (int)$booking['id'] ?>" value="1" required autocomplete="off"<?= ($confirmBooking ?? null) === (int)$booking['id'] && !empty($cancelError) ? ' aria-invalid="true" aria-describedby="cancel-error"' : '' ?>>
                                <label for="confirm-cancel-<?= (int)$booking['id'] ?>">Potvrzuji zrušení<span class="sr-only">: <?= h($term) ?></span></label>
                                <button type="submit" class="button-danger">Zrušit<span class="sr-only"> rezervaci: <?= h($term) ?></span></button>
                              </fieldset>
                            </form>
                          <?php else: ?>
                            <span class="table-muted">Nelze zrušit</span>
                          <?php endif; ?>
                        </td>
                      <?php endif; ?>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>
      <?php endforeach; ?>
    </div>

    <div class="article-actions">
      <a class="button-secondary" href="<?= BASE_URL ?>/reservations/index.php"><span aria-hidden="true">←</span> Nová rezervace</a>
    </div>
  </section>
</div>
