<div class="auth-shell">
  <section class="surface surface--narrow" aria-labelledby="login-title">
    <h1 id="login-title" class="section-title section-title--hero">Přihlášení pro návštěvníky</h1>
    <p class="section-subtitle">Tady se přihlásíte ke svému profilu na webu.</p>
    <p>Spravujete web? <a href="<?= h(BASE_URL) ?>/admin/login.php">Přihlášení do administrace</a></p>

    <?php if (!empty($passwordChanged)): ?>
      <div class="status-message status-message--success" role="status" aria-atomic="true" aria-labelledby="password-success-message">
        <p id="password-success-message"><strong>Heslo bylo změněno.</strong></p>
        <p>Přihlaste se prosím novým heslem.</p>
      </div>
    <?php endif; ?>

    <?php if ($notConfirmed): ?>
      <div id="login-not-confirmed-message" class="status-message status-message--warning" role="alert" aria-atomic="true" aria-labelledby="login-not-confirmed-heading">
        <p id="login-not-confirmed-heading"><strong>Váš účet dosud nebyl aktivován.</strong></p>
        <?php if ($publicRegistrationEnabled): ?>
          <p>Zkontrolujte e-mail s potvrzovacím odkazem, nebo se <a href="<?= h(BASE_URL) ?>/register.php">zaregistrujte znovu</a> pro odeslání nového odkazu.</p>
        <?php else: ?>
          <p>Zkontrolujte e-mail s potvrzovacím odkazem. Pokud už zprávu nemůžete dohledat, kontaktujte správce webu.</p>
        <?php endif; ?>
      </div>
    <?php elseif (!empty($errors)): ?>
      <div id="login-errors" class="status-message status-message--error" role="alert" aria-atomic="true" aria-labelledby="login-errors-heading">
        <p id="login-errors-heading" class="sr-only">Přihlášení se nepodařilo</p>
        <ul>
          <?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <form method="post" novalidate class="form-stack" aria-labelledby="login-title"<?php if ($notConfirmed): ?> aria-describedby="login-not-confirmed-message"<?php elseif (!empty($errors)): ?> aria-describedby="login-errors"<?php endif; ?>>
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="redirect" value="<?= h($redirect) ?>">

      <fieldset class="form-fieldset">
        <legend>Údaje návštěvníka</legend>

        <div class="field">
          <label for="email">E-mail <span aria-hidden="true">*</span></label>
          <input type="email" id="email" name="email" class="form-control" required aria-required="true"
                 maxlength="255" value="<?= h($postedEmail) ?>" autocomplete="username">
        </div>

        <div class="field">
          <label for="password">Heslo <span aria-hidden="true">*</span></label>
          <input type="password" id="password" name="password" class="form-control" required aria-required="true"
                 autocomplete="current-password">
        </div>

        <div class="button-row">
          <button type="submit" class="button-primary">Přihlásit se jako návštěvník</button>
          <a class="button-secondary" href="<?= BASE_URL ?>/reset_password.php">Zapomenuté heslo</a>
        </div>
      </fieldset>
    </form>

    <?php if ($publicRegistrationEnabled): ?>
      <p class="inline-links">Nemáte účet? <a href="<?= BASE_URL ?>/register.php">Zaregistrujte se</a></p>
    <?php endif; ?>
  </section>
</div>
