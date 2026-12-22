<div class="auth-shell">
  <section class="surface surface--narrow" aria-labelledby="profile-title">
    <p class="section-kicker">Můj účet</p>
    <h1 id="profile-title" class="section-title section-title--hero">Můj profil</h1>
    <p class="section-subtitle">Spravujte své kontaktní údaje, profil a přístupové heslo.</p>

    <h2 id="profile-links-heading" class="sr-only">Uživatelské odkazy</h2>
    <nav aria-labelledby="profile-links-heading">
      <ul class="account-nav">
        <?php if ($showReservationsLink): ?>
          <li><a class="button-secondary" href="<?= BASE_URL ?>/reservations/my.php">Moje rezervace</a></li>
        <?php endif; ?>
        <?php if (!empty($showShopLink)): ?>
          <li><a class="button-secondary" href="<?= BASE_URL ?>/shop/my.php">Moje objednávky</a></li>
        <?php endif; ?>
        <li><a class="button-secondary" href="<?= BASE_URL ?>/public_logout.php">Odhlásit se</a></li>
      </ul>
    </nav>

    <?php if ($profileSuccess): ?>
      <div class="status-message status-message--success" role="status" aria-atomic="true" aria-labelledby="profile-success-message">
        <p id="profile-success-message"><strong>Profil byl uložen.</strong></p>
      </div>
    <?php endif; ?>

    <?php if (!empty($profileErrors)): ?>
      <div id="profile-errors" class="status-message status-message--error" role="alert" aria-atomic="true" aria-labelledby="profile-errors-heading">
        <p id="profile-errors-heading" class="sr-only">Profil se nepodařilo uložit</p>
        <ul>
          <?php foreach ($profileErrors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <form method="post" novalidate class="form-stack"<?php if (!empty($profileErrors)): ?> aria-describedby="profile-errors"<?php endif; ?>>
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="action" value="profile">

      <fieldset class="form-fieldset">
        <legend>Osobní údaje</legend>

        <div class="field">
          <label for="first_name">Jméno <span aria-hidden="true">*</span></label>
          <input type="text" id="first_name" name="first_name" class="form-control" required aria-required="true"
                 maxlength="100" value="<?= h($profileRow['first_name']) ?>" autocomplete="given-name"<?php if (isset($profileErrors['first_name'])): ?> aria-invalid="true" aria-describedby="profile-first_name-error"<?php endif; ?>>
          <?php if (isset($profileErrors['first_name'])): ?><small id="profile-first_name-error"><?= h($profileErrors['first_name']) ?></small><?php endif; ?>
        </div>

        <div class="field">
          <label for="last_name">Příjmení <span aria-hidden="true">*</span></label>
          <input type="text" id="last_name" name="last_name" class="form-control" required aria-required="true"
                 maxlength="100" value="<?= h($profileRow['last_name']) ?>" autocomplete="family-name"<?php if (isset($profileErrors['last_name'])): ?> aria-invalid="true" aria-describedby="profile-last_name-error"<?php endif; ?>>
          <?php if (isset($profileErrors['last_name'])): ?><small id="profile-last_name-error"><?= h($profileErrors['last_name']) ?></small><?php endif; ?>
        </div>

        <div class="field">
          <label for="phone">Telefon <?= $phoneRequired ? '<span aria-hidden="true">*</span>' : '(nepovinné)' ?></label>
          <input type="tel" id="phone" name="phone" class="form-control"<?= $phoneRequired ? ' required aria-required="true"' : '' ?>
                 maxlength="20" value="<?= h($profileRow['phone'] ?? '') ?>" autocomplete="tel"<?php if (isset($profileErrors['phone'])): ?> aria-invalid="true" aria-describedby="phone-hint profile-phone-error"<?php else: ?> aria-describedby="phone-hint"<?php endif; ?>>
          <?php if (isset($profileErrors['phone'])): ?><small id="profile-phone-error"><?= h($profileErrors['phone']) ?></small><?php endif; ?>
          <small id="phone-hint"><?= $phoneRequired ? 'Nutné pro rezervace. ' : '' ?>Nejvýše 20 znaků.</small>
        </div>

        <div class="field">
          <label for="email_display">E-mail</label>
          <input type="email" id="email_display" class="form-control readonly-control"
                 value="<?= h($profileRow['email']) ?>" readonly aria-readonly="true">
        </div>

        <div class="button-row button-row--start">
          <button type="submit" class="button-primary">Uložit profil</button>
        </div>
      </fieldset>
    </form>

    <?php if (!empty($passwordErrors)): ?>
      <div id="password-errors" class="status-message status-message--error" role="alert" aria-atomic="true" aria-labelledby="password-errors-heading">
        <p id="password-errors-heading" class="sr-only">Heslo se nepodařilo změnit</p>
        <ul>
          <?php foreach ($passwordErrors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <form method="post" novalidate class="form-stack"<?php if (!empty($passwordErrors)): ?> aria-describedby="password-errors"<?php endif; ?>>
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="action" value="password">

      <fieldset class="form-fieldset">
        <legend>Změna hesla</legend>
        <p id="profile-password-help">Alespoň 8 znaků, nejvýše 72 bajtů. Po změně se na všech zařízeních znovu přihlaste.</p>

        <div class="field">
          <label for="current_pass">Současné heslo <span aria-hidden="true">*</span></label>
          <input type="password" id="current_pass" name="current_pass" class="form-control" required aria-required="true"
                 autocomplete="current-password"<?php if (isset($passwordErrors['current_pass'])): ?> aria-invalid="true" aria-describedby="profile-current_pass-error"<?php endif; ?>>
          <?php if (isset($passwordErrors['current_pass'])): ?><small id="profile-current_pass-error"><?= h($passwordErrors['current_pass']) ?></small><?php endif; ?>
        </div>

        <div class="field">
          <label for="new_pass">Nové heslo (min. 8 znaků) <span aria-hidden="true">*</span></label>
          <input type="password" id="new_pass" name="new_pass" class="form-control" required aria-required="true"
                 minlength="8" autocomplete="new-password"<?php if (isset($passwordErrors['new_pass'])): ?> aria-invalid="true" aria-describedby="profile-password-help profile-new_pass-error"<?php else: ?> aria-describedby="profile-password-help"<?php endif; ?>>
          <?php if (isset($passwordErrors['new_pass'])): ?><small id="profile-new_pass-error"><?= h($passwordErrors['new_pass']) ?></small><?php endif; ?>
        </div>

        <div class="field">
          <label for="new_pass2">Nové heslo znovu <span aria-hidden="true">*</span></label>
          <input type="password" id="new_pass2" name="new_pass2" class="form-control" required aria-required="true"
                 minlength="8" autocomplete="new-password"<?php if (isset($passwordErrors['new_pass2'])): ?> aria-invalid="true" aria-describedby="profile-new_pass2-error"<?php endif; ?>>
          <?php if (isset($passwordErrors['new_pass2'])): ?><small id="profile-new_pass2-error"><?= h($passwordErrors['new_pass2']) ?></small><?php endif; ?>
        </div>

        <div class="button-row button-row--start">
          <button type="submit" class="button-primary">Změnit heslo</button>
        </div>
      </fieldset>
    </form>
  </section>
</div>
