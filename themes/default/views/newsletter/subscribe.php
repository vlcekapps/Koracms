<div class="auth-shell">
  <section class="surface surface--narrow" aria-labelledby="subscribe-title">
    <p class="section-kicker">Newsletter</p>
    <h1 id="subscribe-title" class="section-title section-title--hero">Přihlášení k odběru novinek</h1>

    <?php if ($state === 'ok'): ?>
      <div class="status-message status-message--success" role="status" aria-atomic="true" aria-labelledby="newsletter-subscribe-success-message">
        <p id="newsletter-subscribe-success-message"><strong>Žádost o odběr jsme přijali.</strong></p>
        <p>Pro nový odběr otevřete odkaz v potvrzovacím e-mailu a na stránce zvolte „Potvrdit odběr novinek“.</p>
        <p>Pokud už novinky odebíráte, další e-mail neposíláme a nemusíte nic dělat.</p>
        <p>Čekáte na potvrzovací e-mail? Zkontrolujte i nevyžádanou poštu. Pokud zpráva nedorazí, zkuste o odběr požádat znovu později.</p>
      </div>
      <div class="status-actions">
        <a class="button-secondary" href="<?= h(BASE_URL . '/subscribe.php') ?>">Znovu požádat o odběr novinek</a>
      </div>
    <?php elseif ($state === 'error'): ?>
      <div id="newsletter-form-errors" class="status-message status-message--error" role="alert" aria-atomic="true" aria-labelledby="newsletter-form-error-message">
        <p id="newsletter-form-error-message"><strong>Přihlášení k odběru se nepodařilo.</strong></p>
        <ul>
          <?php foreach ($errors as $field => $error): ?>
            <?php if (in_array($field, $errorFields, true)): ?>
              <li><a href="#<?= h($field) ?>"><?= h($error) ?></a></li>
            <?php else: ?>
              <li><?= h($error) ?></li>
            <?php endif; ?>
          <?php endforeach; ?>
        </ul>
        <?php if (!isset($errors['captcha'])): ?>
          <p>Před dalším odesláním <a href="#captcha">spočítejte nový příklad</a>.</p>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($state === 'form' || $state === 'error'): ?>
      <p class="section-subtitle">Po odeslání žádosti otevřete odkaz v e-mailu a na stránce zvolte „Potvrdit odběr novinek“. Odkaz pro odhlášení najdete na konci každé zprávy s novinkami.</p>
      <form method="post" action="<?= h(BASE_URL . '/subscribe.php') ?>" novalidate class="form-stack"<?php if ($state === 'error'): ?> aria-describedby="newsletter-form-errors"<?php endif; ?>>
        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
        <?= honeypotField() ?>

        <fieldset class="form-fieldset">
          <legend>Přihlášení k odběru</legend>
          <p class="field-help">Obě pole jsou povinná.</p>

          <div class="field">
            <label for="email">Váš e-mail <span aria-hidden="true">*</span></label>
            <?php $emailHasError = in_array('email', $errorFields ?? [], true); ?>
            <input type="email" id="email" name="email" class="form-control" required aria-required="true"
                   maxlength="254" value="<?= h($postedEmail) ?>" autocomplete="email"
                   <?php if ($emailHasError): ?>aria-invalid="true" aria-describedby="newsletter-email-error"<?php endif; ?>>
            <?php if ($emailHasError): ?>
              <small id="newsletter-email-error" class="field-error"><?= h($errors['email']) ?></small>
            <?php endif; ?>
          </div>

          <div class="field">
            <input type="hidden" name="captcha_id" value="<?= h((string)($captchaId ?? '')) ?>">
            <label for="captcha">Ověření: kolik je <?= h($captchaExpr) ?>? <span aria-hidden="true">*</span></label>
            <?php $captchaHasError = in_array('captcha', $errorFields ?? [], true); ?>
            <input type="text" id="captcha" name="captcha" class="form-control form-control--compact" required aria-required="true"
                   inputmode="numeric" autocomplete="off" maxlength="3"
                   <?php if ($captchaHasError): ?>aria-invalid="true" aria-describedby="newsletter-captcha-error"<?php else: ?>aria-describedby="newsletter-captcha-help"<?php endif; ?>>
            <?php if ($captchaHasError): ?>
              <small id="newsletter-captcha-error" class="field-error"><?= h(publicCaptchaErrorMessage()) ?> Jde o nový příklad na násobení.</small>
            <?php else: ?>
              <small id="newsletter-captcha-help" class="field-help"><?= $state === 'error' ? 'Spočítejte nový příklad. ' : '' ?>Výsledek násobení zadejte jako číslo.</small>
            <?php endif; ?>
          </div>

          <div class="button-row button-row--start">
            <button type="submit" class="button-primary">Přihlásit k odběru</button>
          </div>
        </fieldset>
      </form>
    <?php endif; ?>
  </section>
</div>
