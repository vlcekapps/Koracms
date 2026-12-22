<div class="auth-shell">
  <section class="surface surface--narrow" aria-labelledby="email-action-title">
    <p class="section-kicker"><?= h($kicker) ?></p>
    <h1 id="email-action-title" class="section-title section-title--hero"><?= h($title) ?></h1>
    <form method="post" action="<?= h($path) ?>" class="form-stack">
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="email_review" value="<?= h($review) ?>">
      <fieldset class="form-fieldset">
        <legend>Dokončení žádosti</legend>
        <p id="email-action-help"><?= h($messages[0]) ?></p>
        <div class="button-row">
          <button type="submit" class="button-primary" name="confirm_email_action" value="1" aria-describedby="email-action-help"><?= h($button) ?></button>
          <a class="button-secondary" href="<?= h($actions[0]['href']) ?>"><?= h($actions[0]['label']) ?></a>
        </div>
      </fieldset>
    </form>
  </section>
</div>
