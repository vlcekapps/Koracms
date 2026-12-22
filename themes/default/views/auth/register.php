<div class="auth-shell">
  <section class="surface surface--narrow" aria-labelledby="register-title">
    <p class="section-kicker">Nový účet</p>
    <h1 id="register-title" class="section-title section-title--hero">Registrace</h1>
    <p class="section-subtitle">Vytvořte si účet pro správu profilu a využívání služeb webu.</p>

    <?php if ($resent): ?>
      <div class="status-message status-message--warning" role="status" aria-atomic="true" aria-labelledby="register-resent-message">
        <p id="register-resent-message"><strong>Váš účet dosud nebyl aktivován.</strong></p>
        <p>Znovu jsme vám poslali odkaz. Otevřete jej a zvolte „Potvrdit e-mail“. Použijte heslo z první registrace, údaje se nezměnily.</p>
      </div>
    <?php elseif ($success): ?>
      <div class="status-message status-message--success" role="status" aria-atomic="true" aria-labelledby="register-success-message">
        <p id="register-success-message"><strong>Na váš e-mail jsme odeslali potvrzovací odkaz.</strong></p>
        <p>Otevřete odkaz v e-mailu a na stránce zvolte „Potvrdit e-mail“.</p>
      </div>
    <?php else: ?>
      <?php if (!empty($errors)): ?>
        <div id="form-errors" class="status-message status-message--error" role="alert" aria-atomic="true" aria-labelledby="register-errors-heading">
          <p id="register-errors-heading" class="sr-only">Registraci se nepodařilo odeslat</p>
          <ul>
            <?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <form method="post" novalidate class="form-stack" <?php if (!empty($errors)): ?>aria-describedby="form-errors"<?php endif; ?>>
        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
        <?= honeypotField() ?>

        <fieldset class="form-fieldset">
          <legend>Registrační údaje</legend>

          <div class="field">
            <label for="first_name">Jméno <span aria-hidden="true">*</span></label>
            <input type="text" id="first_name" name="first_name" class="form-control" required aria-required="true"
                   maxlength="100" value="<?= h($formData['first_name']) ?>" autocomplete="given-name"<?php if (isset($fieldErrors['first_name'])): ?> aria-invalid="true" aria-describedby="register-first_name-error"<?php endif; ?>>
            <?php if (isset($fieldErrors['first_name'])): ?><small id="register-first_name-error"><?= h($fieldErrors['first_name']) ?></small><?php endif; ?>
          </div>

          <div class="field">
            <label for="last_name">Příjmení <span aria-hidden="true">*</span></label>
            <input type="text" id="last_name" name="last_name" class="form-control" required aria-required="true"
                   maxlength="100" value="<?= h($formData['last_name']) ?>" autocomplete="family-name"<?php if (isset($fieldErrors['last_name'])): ?> aria-invalid="true" aria-describedby="register-last_name-error"<?php endif; ?>>
            <?php if (isset($fieldErrors['last_name'])): ?><small id="register-last_name-error"><?= h($fieldErrors['last_name']) ?></small><?php endif; ?>
          </div>

          <div class="field">
            <label for="email">E-mail <span aria-hidden="true">*</span></label>
            <input type="email" id="email" name="email" class="form-control" required aria-required="true"
                   maxlength="255" value="<?= h($formData['email']) ?>" autocomplete="email"<?php if (isset($fieldErrors['email'])): ?> aria-invalid="true" aria-describedby="register-email-error"<?php endif; ?>>
            <?php if (isset($fieldErrors['email'])): ?><small id="register-email-error"><?= h($fieldErrors['email']) ?></small><?php endif; ?>
          </div>

          <div class="field">
            <label for="phone">Telefon <?= $phoneRequired ? '<span aria-hidden="true">*</span>' : '(nepovinné)' ?></label>
            <input type="tel" id="phone" name="phone" class="form-control"<?= $phoneRequired ? ' required aria-required="true"' : '' ?>
                   maxlength="20" value="<?= h($formData['phone']) ?>" autocomplete="tel"<?php if (isset($fieldErrors['phone'])): ?> aria-invalid="true" aria-describedby="phone-hint register-phone-error"<?php else: ?> aria-describedby="phone-hint"<?php endif; ?>>
            <?php if (isset($fieldErrors['phone'])): ?><small id="register-phone-error"><?= h($fieldErrors['phone']) ?></small><?php endif; ?>
            <small id="phone-hint"><?= $phoneRequired ? 'Nutné pro rezervace. ' : '' ?>Nejvýše 20 znaků.</small>
          </div>

          <div class="field">
            <label for="password">Heslo (alespoň 8 znaků, nejvýše 72 bajtů) <span aria-hidden="true">*</span></label>
            <input type="password" id="password" name="password" class="form-control" required aria-required="true"
                   minlength="8" autocomplete="new-password"<?php if (isset($fieldErrors['password'])): ?> aria-invalid="true" aria-describedby="register-password-error"<?php endif; ?>>
            <?php if (isset($fieldErrors['password'])): ?><small id="register-password-error"><?= h($fieldErrors['password']) ?></small><?php endif; ?>
          </div>

          <div class="field">
            <label for="password2">Heslo znovu <span aria-hidden="true">*</span></label>
            <input type="password" id="password2" name="password2" class="form-control" required aria-required="true"
                   minlength="8" autocomplete="new-password"<?php if (isset($fieldErrors['password2'])): ?> aria-invalid="true" aria-describedby="register-password2-error"<?php endif; ?>>
            <?php if (isset($fieldErrors['password2'])): ?><small id="register-password2-error"><?= h($fieldErrors['password2']) ?></small><?php endif; ?>
          </div>

          <div class="button-row">
            <button type="submit" class="button-primary">Zaregistrovat se</button>
            <a class="button-secondary" href="<?= BASE_URL ?>/public_login.php">Přejít na přihlášení</a>
          </div>
        </fieldset>
      </form>
    <?php endif; ?>

    <?php if (!$success && !$resent): ?>
      <p class="inline-links">Již máte účet? <a href="<?= BASE_URL ?>/public_login.php">Přihlaste se</a></p>
    <?php endif; ?>
  </section>
</div>
