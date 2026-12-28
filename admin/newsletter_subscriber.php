<?php
require_once __DIR__ . '/layout.php';
requireCapability('newsletter_manage', 'Přístup odepřen. Pro správu odběratelů newsletteru nemáte potřebné oprávnění.');
requireModuleEnabled('newsletter');

$subscriberId = inputInt('get', 'id');
$redirect = internalRedirectTarget((is_string($_GET['redirect'] ?? null) ? trim($_GET['redirect']) : ''), BASE_URL . '/admin/newsletter.php');

if ($subscriberId === null) {
    header('Location: ' . appendUrlQuery($redirect, ['error' => 'selection_changed']));
    exit;
}

$pdo = db_connect();
$stmt = $pdo->prepare(
    "SELECT id, email, confirmed, token, created_at
     FROM cms_subscribers
     WHERE id = ?"
);
$stmt->execute([$subscriberId]);
$subscriber = $stmt->fetch();

if (!$subscriber) {
    header('Location: ' . appendUrlQuery($redirect, ['error' => 'selection_changed']));
    exit;
}

$isConfirmed = (int)$subscriber['confirmed'] === 1;
$selfRedirect = BASE_URL . '/admin/newsletter_subscriber.php?id=' . (int)$subscriber['id'] . '&redirect=' . rawurlencode($redirect);
$successMessages = [
    'confirmed' => 'Odběratel byl potvrzen.',
    'resent' => 'Potvrzovací e-mail byl znovu předán k odeslání.',
];
$errorMessages = [
    'selection_changed' => 'Výběr už neodpovídá aktuálním odběrům. Nic se nezměnilo. Zkontrolujte odběratele znovu.',
    'activation_required' => 'Před ruční aktivací potvrďte, že jste ověřili zájem odběratele.',
    'resend_failed' => 'Potvrzovací e-mail se nepodařilo odeslat. Zkuste to prosím znovu.',
];
$feedback = $_SESSION['newsletter_subscriber_result'] ?? [];
$ok = '';
if (($feedback['target'] ?? null) === $selfRedirect) {
    unset($_SESSION['newsletter_subscriber_result']);
    $ok = $feedback['result']['ok'] ?? '';
}
$error = (is_string($_GET['error'] ?? null) ? trim($_GET['error']) : '');
if (($error === 'activation_required' && $isConfirmed)
    || ($error === 'subscriber_delete_confirm_required' && inputInt('get', 'delete_error_id') !== $subscriberId)) {
    $error = 'selection_changed';
}
$activationErrors = $error === 'activation_required' ? ['confirm_newsletter_activation'] : [];
$deleteConfirmError = $error === 'subscriber_delete_confirm_required';
$deleteConfirmField = 'confirm_newsletter_subscriber_delete_' . (int)$subscriber['id'];
$deleteConfirmId = 'confirm-newsletter-subscriber-delete-' . (int)$subscriber['id'];
$deleteReviewId = 'newsletter-subscriber-delete-review-' . (int)$subscriber['id'];
$deleteFieldErrorId = 'confirm-newsletter-subscriber-delete-' . (int)$subscriber['id'] . '-error';
$deleteErrorFields = $deleteConfirmError ? [$deleteConfirmField] : [];

adminHeader('Detail odběratele');
?>

<?php if ($error === '' && $ok === ($_GET['ok'] ?? null) && isset($successMessages[$ok])): ?>
  <p class="success" role="status"><?= h($successMessages[$ok]) ?></p>
<?php endif; ?>
<?php if (isset($errorMessages[$error]) || $deleteConfirmError): ?>
  <p id="newsletter-subscriber-error" class="error" role="alert" aria-atomic="true">
    <?= h($deleteConfirmError ? 'Odběratele newsletteru nejde smazat bez potvrzení kontroly dopadu.' : $errorMessages[$error]) ?>
    <?php if ($deleteConfirmError): ?>
      <a href="#<?= h($deleteConfirmId) ?>">Přejít na potvrzení smazání</a>
    <?php elseif ($activationErrors): ?>
      <a href="#confirm-newsletter-activation">Přejít na ověření zájmu</a>
    <?php endif; ?>
  </p>
<?php endif; ?>

<p><a href="<?= h($redirect) ?>">&larr; Zpět na odběratele newsletteru</a></p>

<div class="table-responsive" role="region" tabindex="0" aria-labelledby="newsletter-detail-caption">
<table>
  <caption id="newsletter-detail-caption" class="sr-only">Detail odběratele newsletteru</caption>
  <tbody>
    <tr>
      <th scope="row">E-mail</th>
      <td><a href="mailto:<?= h((string)$subscriber['email']) ?>"><?= h((string)$subscriber['email']) ?></a></td>
    </tr>
    <tr>
      <th scope="row">Stav</th>
      <td><strong><?= h(newsletterSubscriberStatusLabel($isConfirmed)) ?></strong></td>
    </tr>
    <tr>
      <th scope="row">Přihlášen</th>
      <td>
        <time datetime="<?= h(str_replace(' ', 'T', (string)$subscriber['created_at'])) ?>">
          <?= formatCzechDate((string)$subscriber['created_at']) ?>
        </time>
      </td>
    </tr>
    <tr>
      <th scope="row">Potvrzení odběru</th>
      <td>
        <?php if ($isConfirmed): ?>
          Tento odběratel už je potvrzený a bude dostávat další rozesílky.
        <?php else: ?>
          Odběr zatím čeká na potvrzení. Můžete jej potvrdit ručně nebo znovu poslat potvrzovací e-mail.
        <?php endif; ?>
      </td>
    </tr>
  </tbody>
</table>
</div>

<h2>Co můžete udělat</h2>
<div class="button-row">
  <?php if (!$isConfirmed): ?>
    <form method="post" action="<?= BASE_URL ?>/admin/newsletter_subscriber_action.php"<?= $activationErrors ? ' aria-describedby="newsletter-subscriber-error"' : '' ?>>
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="id" value="<?= (int)$subscriber['id'] ?>">
      <input type="hidden" name="subscriber_review" value="<?= newsletterSubscriberReview($subscriber) ?>">
      <input type="hidden" name="action" value="confirm">
      <input type="hidden" name="redirect" value="<?= h($selfRedirect) ?>">
      <fieldset class="admin-inline-fieldset">
        <legend>Ruční potvrzení odběru</legend>
        <label for="confirm-newsletter-activation">
          <input type="checkbox" id="confirm-newsletter-activation" name="confirm_newsletter_activation" value="1" autocomplete="off" required<?= adminFieldAttributes('confirm_newsletter_activation', $activationErrors) ?>>
          Ověřil(a) jsem, že si odběratel přeje dostávat newsletter.
        </label>
        <?php adminRenderFieldError('confirm_newsletter_activation', $activationErrors, [], $errorMessages['activation_required']); ?>
        <button type="submit" class="btn">Potvrdit odběr</button>
      </fieldset>
    </form>

    <form method="post" action="<?= BASE_URL ?>/admin/newsletter_subscriber_action.php"
          data-confirm="Znovu poslat potvrzovací e-mail na adresu <?= h((string)$subscriber['email']) ?>?">
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="id" value="<?= (int)$subscriber['id'] ?>">
      <input type="hidden" name="subscriber_review" value="<?= newsletterSubscriberReview($subscriber) ?>">
      <input type="hidden" name="action" value="resend">
      <input type="hidden" name="redirect" value="<?= h($selfRedirect) ?>">
      <fieldset class="admin-inline-fieldset">
        <legend>Potvrzení e-mailem</legend>
        <p id="newsletter-resend-help" class="field-help">Odběr zůstane nepotvrzený. Původní potvrzovací odkaz zůstane platný.</p>
        <button type="submit" class="btn" aria-describedby="newsletter-resend-help">Znovu poslat potvrzení<span class="sr-only"> na adresu <?= h((string)$subscriber['email']) ?></span></button>
      </fieldset>
    </form>
  <?php endif; ?>

  <form method="post" action="<?= BASE_URL ?>/admin/newsletter_subscriber_action.php"
        class="admin-inline-form"
        <?= $deleteConfirmError ? ' aria-describedby="newsletter-subscriber-error"' : '' ?>
        data-confirm="Smazat odběratele <?= h((string)$subscriber['email']) ?>?">
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="id" value="<?= (int)$subscriber['id'] ?>">
    <input type="hidden" name="subscriber_review" value="<?= newsletterSubscriberReview($subscriber) ?>">
    <input type="hidden" name="error_redirect" value="<?= h($selfRedirect) ?>">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="redirect" value="<?= h($redirect) ?>">
    <fieldset class="admin-inline-fieldset">
      <legend class="sr-only">Smazání odběratele <?= h((string)$subscriber['email']) ?></legend>
      <p id="<?= h($deleteReviewId) ?>" class="field-help field-help--flush">
        Smazání odstraní e-mail z aktivních odběrů newsletteru. Historie už odeslaných rozesílek zůstane zachovaná.
      </p>
      <label for="<?= h($deleteConfirmId) ?>" class="admin-checkbox-label">
        <input
          type="checkbox"
          id="<?= h($deleteConfirmId) ?>"
          name="<?= h($deleteConfirmField) ?>"
          autocomplete="off"
          value="1"
          required
          aria-required="true"<?= adminFieldAttributes($deleteConfirmField, $deleteErrorFields, [], [$deleteReviewId], $deleteFieldErrorId) ?>>
        Potvrzuji smazání tohoto odběratele.
      </label>
      <?php adminRenderFieldError($deleteConfirmField, $deleteErrorFields, [], 'Před smazáním odběratele potvrďte, že jste zkontrolovali jeho e-mail a dopad na další rozesílky.', $deleteFieldErrorId); ?>
      <button type="submit" class="btn btn-danger">Smazat odběratele</button>
    </fieldset>
  </form>
</div>

<script nonce="<?= cspNonce() ?>">
window.addEventListener('pageshow', () => {
    document.querySelectorAll('input[name^="confirm_newsletter_"]').forEach((input) => {
        input.checked = false;
    });
});
</script>

<?php adminFooter(); ?>
