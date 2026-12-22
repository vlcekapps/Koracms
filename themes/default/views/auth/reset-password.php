<div class="auth-shell">
  <section class="surface surface--narrow" aria-labelledby="reset-title">
    <p class="section-kicker">Bezpečnost účtu</p>
    <h1 id="reset-title" class="section-title section-title--hero">Obnovení hesla</h1>
    <?php if (!$success && $mode === 'request'): ?>
      <p class="section-subtitle">Zadejte svůj e-mail a pošleme vám odkaz pro nastavení nového hesla.</p>
    <?php elseif (!$success && $reviewKey !== ''): ?>
      <p class="section-subtitle">Nastavte nové heslo pro svůj účet a potom se znovu přihlaste.</p>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
      <div id="form-errors" class="status-message status-message--error" role="alert" aria-atomic="true" aria-labelledby="reset-errors-heading">
        <p id="reset-errors-heading" class="sr-only">Obnovení hesla se nepodařilo odeslat</p>
        <ul>
          <?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <?php if ($mode === 'request'): ?>
      <?php if ($success): ?>
        <div class="status-message status-message--success" role="status" aria-atomic="true" aria-labelledby="reset-request-success-message">
          <p id="reset-request-success-message"><strong>Žádost o obnovení hesla jsme přijali.</strong></p>
          <p>Pokud máte aktivní veřejný účet, zkontrolujte svou e-mailovou schránku i složku spam. Pokud zpráva nepřijde, zkuste to později nebo kontaktujte správce webu.</p>
        </div>
      <?php else: ?>
        <form method="post" action="<?= h(BASE_URL) ?>/reset_password.php" novalidate class="form-stack"<?php if (!empty($errors)): ?> aria-describedby="form-errors"<?php endif; ?>>
          <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
          <?= honeypotField() ?>

          <fieldset class="form-fieldset">
            <legend>Žádost o obnovení hesla</legend>

            <div class="field">
              <label for="email">Váš e-mail <span aria-hidden="true">*</span></label>
              <input type="email" id="email" name="email" class="form-control" required aria-required="true"
                     maxlength="255" value="<?= h($requestEmail) ?>" autocomplete="email"<?php if (isset($errors['email'])): ?> aria-invalid="true" aria-describedby="reset-email-error"<?php endif; ?>>
              <?php if (isset($errors['email'])): ?><small id="reset-email-error"><?= h($errors['email']) ?></small><?php endif; ?>
            </div>

            <div class="button-row">
              <button type="submit" class="button-primary">Odeslat odkaz</button>
            </div>
          </fieldset>
        </form>
      <?php endif; ?>
    <?php else: ?>
      <?php if ($success): ?>
        <div class="status-message status-message--success" role="status" aria-atomic="true" aria-labelledby="reset-password-success-message">
          <p id="reset-password-success-message"><strong>Heslo bylo úspěšně změněno.</strong></p>
          <p>Nyní se můžete <a href="<?= BASE_URL ?>/public_login.php">přihlásit</a>.</p>
        </div>
      <?php elseif ($reviewKey === ''): ?>
        <p><a href="<?= h(BASE_URL) ?>/reset_password.php">Požádat o nový odkaz</a></p>
      <?php else: ?>
        <form method="post" action="<?= h(BASE_URL) ?>/reset_password.php" novalidate class="form-stack"<?php if (!empty($errors)): ?> aria-describedby="form-errors"<?php endif; ?>>
          <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
          <input type="hidden" name="email_review" value="<?= h($reviewKey) ?>">

          <fieldset class="form-fieldset">
            <legend>Nastavení nového hesla</legend>
            <p id="reset-password-help">Alespoň 8 znaků, nejvýše 72 bajtů. Po změně se na všech zařízeních znovu přihlaste.</p>

            <div class="field">
              <label for="new_pass">Nové heslo (min. 8 znaků) <span aria-hidden="true">*</span></label>
              <input type="password" id="new_pass" name="new_pass" class="form-control" required aria-required="true"
                     minlength="8" autocomplete="new-password"<?php if (isset($errors['new_pass'])): ?> aria-invalid="true" aria-describedby="reset-password-help reset-new_pass-error"<?php else: ?> aria-describedby="reset-password-help"<?php endif; ?>>
              <?php if (isset($errors['new_pass'])): ?><small id="reset-new_pass-error"><?= h($errors['new_pass']) ?></small><?php endif; ?>
            </div>

            <div class="field">
              <label for="new_pass2">Nové heslo znovu <span aria-hidden="true">*</span></label>
              <input type="password" id="new_pass2" name="new_pass2" class="form-control" required aria-required="true"
                     minlength="8" autocomplete="new-password"<?php if (isset($errors['new_pass2'])): ?> aria-invalid="true" aria-describedby="reset-new_pass2-error"<?php endif; ?>>
              <?php if (isset($errors['new_pass2'])): ?><small id="reset-new_pass2-error"><?= h($errors['new_pass2']) ?></small><?php endif; ?>
            </div>

            <div class="button-row">
              <button type="submit" class="button-primary">Nastavit nové heslo</button>
            </div>
          </fieldset>
        </form>
      <?php endif; ?>
    <?php endif; ?>

    <p class="inline-links"><a href="<?= BASE_URL ?>/public_login.php">Zpět na přihlášení</a></p>
  </section>
</div>
