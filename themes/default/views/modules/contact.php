<?php
$fieldErrors = is_array($fieldErrors ?? null) ? $fieldErrors : [];
$topics = is_array($topics ?? null) ? $topics : [];
$topicsUnavailable = !empty($topicsUnavailable);
$receiptUnavailable = !empty($receiptUnavailable);
$referenceCode = trim((string)($referenceCode ?? ''));
$formData = is_array($formData ?? null) ? $formData : [];
$formValue = static function (string $key) use ($formData): string {
    return (string)($formData[$key] ?? '');
};
$fieldErrorId = static fn (string $key): string => 'contact-' . str_replace('_', '-', $key) . '-error';
$fieldAttributes = static function (string $key, array $extraDescriptions = []) use ($fieldErrors, $fieldErrorId): string {
    $descriptions = [];
    foreach ($extraDescriptions as $descriptionId) {
        if (trim((string)$descriptionId) !== '') {
            $descriptions[] = trim((string)$descriptionId);
        }
    }
    if (isset($fieldErrors[$key])) {
        array_unshift($descriptions, $fieldErrorId($key));
    }

    $attributes = isset($fieldErrors[$key]) ? ' aria-invalid="true"' : '';
    if ($descriptions !== []) {
        $attributes .= ' aria-describedby="' . h(implode(' ', array_unique($descriptions))) . '"';
    }

    return $attributes;
};
?>
<div class="auth-shell">
  <section class="surface surface--narrow" aria-labelledby="contact-title">
    <p class="section-kicker">Spojte se s námi</p>
    <h1 id="contact-title" class="section-title section-title--hero" tabindex="-1"<?php if ($success): ?> aria-describedby="contact-result"<?php elseif ($receiptUnavailable): ?> aria-describedby="contact-receipt-unavailable"<?php endif; ?>>Kontakt</h1>

    <?php if ($success): ?>
      <div id="contact-result" class="status-message status-message--success" role="status" aria-atomic="true" aria-labelledby="contact-success-message" tabindex="-1" autofocus<?php if ($referenceCode !== ''): ?> aria-describedby="contact-receipt-details"<?php endif; ?>>
        <p id="contact-success-message"><?= empty($errors) ? 'Zpráva byla odeslána. Děkujeme!' : 'Zprávu jsme přijali. Děkujeme!' ?></p>
        <?php if ($referenceCode !== ''): ?>
          <div id="contact-receipt-details">
            <p>Referenční kód zprávy: <strong><?= h($referenceCode) ?></strong></p>
            <?php foreach ($errors as $error): ?>
              <p><?= h((string)$error) ?> Zprávu znovu neodesílejte; správce ji má uloženou v administraci.</p>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      <p><a href="<?= h(BASE_URL . '/contact/index.php') ?>">Napsat další zprávu</a></p>
    <?php elseif ($receiptUnavailable): ?>
      <div id="contact-receipt-unavailable" class="status-message status-message--error" role="alert" tabindex="-1" autofocus>
        <p>Potvrzení není dostupné. Zkuste ho otevřít v původním prohlížeči. Zpráva už může být uložená.</p>
      </div>
      <p><a href="<?= h(BASE_URL . '/contact/index.php') ?>">Otevřít nový kontaktní formulář</a></p>
    <?php else: ?>
      <?php if (!empty($errors)): ?>
        <?php $unavailable = $topicsUnavailable && empty($hasDraft); ?>
        <div id="form-errors" class="status-message status-message--error" role="alert" aria-atomic="true" aria-labelledby="contact-errors-heading" aria-describedby="contact-error-list" tabindex="-1" autofocus>
          <p id="contact-errors-heading"<?= $unavailable ? '' : ' class="sr-only"' ?>><?= $unavailable ? 'Kontaktní formulář teď není dostupný.' : 'Kontaktní zprávu se nepodařilo odeslat' ?></p>
          <ul id="contact-error-list">
            <?php foreach ($errors as $key => $error): ?>
              <?php if (isset($fieldErrors[$key])): ?>
                <li><a href="#<?= h((string)$key) ?>"><?= h($error) ?></a></li>
              <?php else: ?>
                <li><?= h($error) ?></li>
              <?php endif; ?>
            <?php endforeach; ?>
          </ul>
          <?php if ($topicsUnavailable && !empty($hasDraft)): ?>
            <p>Zprávu jsme neodeslali. Před otevřením nového formuláře si zkopírujte rozepsaný text.</p>
          <?php elseif (!isset($fieldErrors['captcha']) && !$topicsUnavailable): ?>
            <p>Před dalším odesláním vyřešte nový příklad pro ověření.</p>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if ($topicsUnavailable): ?>
        <p><a href="<?= h(BASE_URL . '/contact/index.php') ?>">Otevřít nový kontaktní formulář</a></p>
      <?php else: ?>
        <p class="section-subtitle">Pošlete nám zprávu, dotaz nebo zpětnou vazbu. Ozveme se vám na uvedený e-mail.</p>
        <form method="post" action="<?= h(BASE_URL . '/contact/index.php#form-errors') ?>" novalidate class="form-stack"<?php if (!empty($errors)): ?> aria-describedby="form-errors"<?php endif; ?>>
          <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
          <?= honeypotField() ?>
      <?php endif; ?>
      <?php if (!$topicsUnavailable || !empty($hasDraft)): ?>
        <fieldset class="form-fieldset">
          <legend><?= $topicsUnavailable ? 'Neodeslaná zpráva' : 'Kontaktní formulář' ?></legend>
          <?php if (!$topicsUnavailable): ?><p>Pole označená hvězdičkou (*) jsou povinná.</p><?php endif; ?>

          <div class="field">
            <label for="sender_name">Vaše jméno</label>
            <input type="text" id="sender_name" name="sender_name" class="form-control"<?= $topicsUnavailable ? ' readonly' : '' ?>
                   maxlength="255" value="<?= h($formValue('sender_name')) ?>" autocomplete="name"<?= $fieldAttributes('sender_name') ?>>
            <?php if (isset($fieldErrors['sender_name'])): ?><small id="<?= h($fieldErrorId('sender_name')) ?>" class="field-help field-error"><?= h((string)$fieldErrors['sender_name']) ?></small><?php endif; ?>
          </div>

          <div class="field">
            <label for="from">Váš e-mail <span aria-hidden="true">*</span></label>
            <input type="email" id="from" name="from" class="form-control"<?= $topicsUnavailable ? ' readonly' : ' required aria-required="true"' ?>
                   maxlength="255" value="<?= h($formValue('from')) ?>" autocomplete="email"<?= $fieldAttributes('from') ?>>
            <?php if (isset($fieldErrors['from'])): ?><small id="<?= h($fieldErrorId('from')) ?>" class="field-help field-error"><?= h((string)$fieldErrors['from']) ?></small><?php endif; ?>
          </div>

          <?php if ($topics !== []): ?>
            <div class="field">
              <label for="topic_id">Téma dotazu <span aria-hidden="true">*</span></label>
              <?php $topicHelp = array_filter($topics, static fn (array $topic): bool => trim((string)($topic['description'] ?? '')) !== ''); ?>
              <select id="topic_id" name="topic_id" class="form-control" required aria-required="true"<?= $fieldAttributes('topic_id', $topicHelp ? ['contact-topic-help'] : []) ?>>
                <option value="">Vyberte téma</option>
                <?php foreach ($topics as $topic): ?>
                  <?php $topicId = (string)(int)($topic['id'] ?? 0); ?>
                  <option value="<?= h($topicId) ?>"<?= $formValue('topic_id') === $topicId ? ' selected' : '' ?>>
                    <?= h((string)($topic['name'] ?? '')) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <?php if (isset($fieldErrors['topic_id'])): ?><small id="<?= h($fieldErrorId('topic_id')) ?>" class="field-help field-error"><?= h((string)$fieldErrors['topic_id']) ?></small><?php endif; ?>
              <?php if ($topicHelp): ?>
                <ul id="contact-topic-help" class="field-help">
                  <?php foreach ($topicHelp as $topic): ?>
                    <li><?= h((string)$topic['name']) ?>: <?= h((string)$topic['description']) ?></li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>
            </div>
          <?php endif; ?>

          <div class="field">
            <label for="subject">Předmět <span aria-hidden="true">*</span></label>
            <input type="text" id="subject" name="subject" class="form-control"<?= $topicsUnavailable ? ' readonly' : ' required aria-required="true"' ?>
                   maxlength="255" value="<?= h($formValue('subject')) ?>"<?= $fieldAttributes('subject') ?>>
            <?php if (isset($fieldErrors['subject'])): ?><small id="<?= h($fieldErrorId('subject')) ?>" class="field-help field-error"><?= h((string)$fieldErrors['subject']) ?></small><?php endif; ?>
          </div>

          <div class="field">
            <label for="message">Zpráva <span aria-hidden="true">*</span></label>
            <textarea id="message" name="message" class="form-control"<?= $topicsUnavailable ? ' readonly' : ' required aria-required="true"' ?><?= $fieldAttributes('message') ?>><?= h($formValue('message')) ?></textarea>
            <?php if (isset($fieldErrors['message'])): ?><small id="<?= h($fieldErrorId('message')) ?>" class="field-help field-error"><?= h((string)$fieldErrors['message']) ?></small><?php endif; ?>
          </div>

          <?php if (!$topicsUnavailable): ?>
          <div class="field">
            <input type="hidden" name="captcha_id" value="<?= h((string)($captchaId ?? '')) ?>">
            <label for="captcha">Ověření: kolik je <?= h($captchaExpr) ?>? <span aria-hidden="true">*</span></label>
            <input type="text" id="captcha" name="captcha" class="form-control form-control--compact" required
                   aria-required="true" inputmode="numeric" autocomplete="off"<?= $fieldAttributes('captcha') ?>>
            <?php if (isset($fieldErrors['captcha'])): ?><small id="<?= h($fieldErrorId('captcha')) ?>" class="field-help field-error"><?= h((string)$fieldErrors['captcha']) ?></small><?php endif; ?>
          </div>

          <div class="button-row button-row--start">
            <button type="submit" class="button-primary">Odeslat zprávu</button>
          </div>
          <?php endif; ?>
        </fieldset>
      <?php endif; ?>
      <?php if (!$topicsUnavailable): ?>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</div>
