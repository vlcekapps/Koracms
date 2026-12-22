<?php
require_once __DIR__ . '/layout.php';
requireCapability('newsletter_manage', 'Přístup odepřen. Pro rozesílání newsletteru nemáte potřebné oprávnění.');

$pdo = db_connect();
$subscriberCounts = newsletterSubscriberCounts($pdo);
$audience = newsletterAudience(newsletterConfirmedRecipients($pdo));
$confirmedCount = $audience['count'];
$review = bin2hex(random_bytes(16));
$_SESSION['newsletter_reviews'][$review] = $audience['hash'];
$_SESSION['newsletter_reviews'] = array_slice($_SESSION['newsletter_reviews'], -12, null, true);
$pendingCount = $subscriberCounts['pending'];

$formState = $_SESSION['newsletter_form_state'] ?? [
    'subject' => '',
    'body' => '',
];
$formError = $_SESSION['newsletter_form_error'] ?? '';
$formErrorFields = $_SESSION['newsletter_form_error_fields'] ?? [];
unset($_SESSION['newsletter_form_state'], $_SESSION['newsletter_form_error'], $_SESSION['newsletter_form_error_fields']);

$fieldErrorMessages = [
    'subject' => 'Doplňte krátký předmět, který odběratel uvidí v doručené poště.',
    'body' => 'Doplňte text rozesílky. Odkaz pro odhlášení CMS přidá automaticky.',
    'confirm_newsletter_send' => 'Před odesláním potvrďte, že jste zkontrolovali obsah a počet příjemců rozesílky.',
];

if (in_array('subject', $formErrorFields, true) && $formState['subject'] !== '') {
    $fieldErrorMessages['subject'] = 'Zadejte předmět na jeden řádek, nejvýše 255 znaků.';
}
if (in_array('body', $formErrorFields, true) && $formState['body'] !== '') {
    $fieldErrorMessages['body'] = 'Zkraťte zprávu na nejvýše 65 535 bajtů v UTF-8.';
}
adminHeader('Nová rozesílka');
?>

<?php if ($formError !== ''): ?>
  <p class="error" role="alert" id="newsletter-form-error" aria-atomic="true"><?= h($formError) ?></p>
<?php endif; ?>

<p><a href="newsletter.php">&larr; Zpět na newsletter</a></p>

<div class="button-row button-row--between button-row--top admin-stack-md">
  <div>
    <p class="admin-copy">Rozesílka se odešle všem potvrzeným odběratelům newsletteru.</p>
    <p class="admin-copy--compact">
      Odeslání proběhne na <strong><?= $confirmedCount ?></strong> potvrzených odběratelů.
      <?php if ($pendingCount > 0): ?>
        Dalších <strong><?= $pendingCount ?></strong> odběrů zatím čeká na potvrzení.
      <?php endif; ?>
    </p>
  </div>
</div>

<?php if ($confirmedCount === 0): ?>
  <p class="error">Zatím nemáte žádné potvrzené odběratele, takže novou rozesílku teď nelze odeslat.</p>
<?php endif; ?>
<?php if ($confirmedCount > 0 || $formError !== ''): ?>
  <form method="post" action="newsletter_send.php" novalidate<?= $formError !== '' ? ' aria-describedby="newsletter-form-error"' : '' ?>>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="newsletter_review" value="<?= h($review) ?>">
    <fieldset>
      <legend>Obsah e-mailu</legend>

      <label for="subject">Předmět <span aria-hidden="true">*</span></label>
      <input type="text" id="subject" name="subject" required aria-required="true" maxlength="255"
             value="<?= h((string)$formState['subject']) ?>"<?= adminFieldAttributes('subject', $formErrorFields) ?>>
      <?php adminRenderFieldError('subject', $formErrorFields, [], $fieldErrorMessages['subject']); ?>

      <label for="body">Text e-mailu <span aria-hidden="true">*</span></label>
      <textarea id="body" name="body" rows="15" required aria-required="true"<?= adminFieldAttributes('body', $formErrorFields, [], ['newsletter-body-help']) ?>><?= h((string)$formState['body']) ?></textarea>
      <?php adminRenderFieldError('body', $formErrorFields, [], $fieldErrorMessages['body']); ?>

      <p id="newsletter-body-help" class="field-help">
        Pište prostý text bez HTML, nejvýše 65 535 bajtů v UTF-8. Do každého e-mailu se automaticky přidá odkaz pro odhlášení z odběru.
      </p>
    </fieldset>

    <?php if ($confirmedCount > 0): ?>
    <fieldset class="admin-fieldset-card admin-fieldset-spaced" aria-describedby="newsletter-review-help">
      <legend>Kontrola rozesílky</legend>
      <p id="newsletter-review-help" class="field-help field-help--flush">
        Rozesílka se po potvrzení odešle všem potvrzeným odběratelům. Před odesláním zkontrolujte obsah,
        počet příjemců a správnou cílovou skupinu.
      </p>
      <dl class="admin-definition-list admin-definition-list--compact">
        <div>
          <dt>Potvrzených odběratelů</dt>
          <dd><?= $confirmedCount ?></dd>
        </div>
        <div>
          <dt>Čekajících potvrzení</dt>
          <dd><?= $pendingCount ?></dd>
        </div>
      </dl>
      <label for="confirm_newsletter_send" class="admin-checkbox-label">
        <input type="checkbox" id="confirm_newsletter_send" name="confirm_newsletter_send" value="1" required
               <?= adminFieldAttributes('confirm_newsletter_send', $formErrorFields, [], ['newsletter-review-help'], 'confirm-newsletter-send-error') ?>>
        Potvrzuji, že jsem zkontroloval(a) obsah rozesílky a počet potvrzených příjemců.
      </label>
      <?php adminRenderFieldError('confirm_newsletter_send', $formErrorFields, [], $fieldErrorMessages['confirm_newsletter_send'], 'confirm-newsletter-send-error'); ?>
    </fieldset>

    <div class="button-row admin-action-row">
      <button type="submit" class="btn"
              data-confirm="Opravdu odeslat newsletter <?= $confirmedCount ?> potvrzeným odběratelům?">
        Odeslat rozesílku
      </button>
      <a href="newsletter.php" class="btn">Zrušit</a>
    </div>
    <?php else: ?>
      <p>Text si můžete zkopírovat. Bez potvrzených odběratelů nelze zprávu odeslat.</p>
    <?php endif; ?>
  </form>

<?php endif; ?>

<?php adminFooter(); ?>
