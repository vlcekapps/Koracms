<?php
require_once __DIR__ . '/layout.php';
requireCapability('newsletter_manage', 'Přístup odepřen. Pro správu newsletteru nemáte potřebné oprávnění.');
requireModuleEnabled('newsletter');

$pdo = db_connect();
$statusFilter = (is_string($_GET['status'] ?? null) ? trim($_GET['status']) : 'all');
if (!in_array($statusFilter, ['all', 'pending', 'confirmed'], true)) {
    $statusFilter = 'all';
}
$q = (is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '');

$subscriberCounts = newsletterSubscriberCounts($pdo);
$sentNewsletterCount = (int)$pdo->query("SELECT COUNT(*) FROM cms_newsletters")->fetchColumn();

$filterCounts = $subscriberCounts;
$subscriberWhere = 'WHERE 1';
$subscriberParams = [];
// Addresses may contain literal underscores and percent signs.
$pattern = '%' . strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
if ($q !== '') {
    $subscriberWhere .= " AND s.email LIKE ? ESCAPE '!'";
    $subscriberParams[] = $pattern;
    $countsStmt = $pdo->prepare("SELECT s.confirmed, COUNT(*) AS cnt FROM cms_subscribers s {$subscriberWhere} GROUP BY s.confirmed");
    $countsStmt->execute($subscriberParams);
    $filterCounts = ['pending' => 0, 'confirmed' => 0];
    foreach ($countsStmt->fetchAll() as $row) {
        $filterCounts[(int)$row['confirmed'] === 1 ? 'confirmed' : 'pending'] = (int)$row['cnt'];
    }
}
if ($statusFilter === 'pending') {
    $subscriberWhere .= ' AND s.confirmed = 0';
} elseif ($statusFilter === 'confirmed') {
    $subscriberWhere .= ' AND s.confirmed = 1';
}
$pagination = paginateArray($filterCounts[$statusFilter] ?? array_sum($filterCounts), 25);
$subscriberStmt = $pdo->prepare(
    "SELECT s.id, s.email, s.confirmed, s.token, s.created_at
     FROM cms_subscribers s
     {$subscriberWhere}
     ORDER BY s.confirmed ASC, s.created_at DESC, s.id DESC
     LIMIT {$pagination['perPage']} OFFSET {$pagination['offset']}"
);
$subscriberStmt->execute($subscriberParams);
$subscribers = $subscriberStmt->fetchAll();

$newsletterWhere = 'WHERE 1';
$newsletterParams = [];
if ($q !== '') {
    $newsletterWhere .= " AND (n.subject LIKE ? ESCAPE '!' OR n.body LIKE ? ESCAPE '!')";
    $newsletterParams = [$pattern, $pattern];
}

$newsletterStmt = $pdo->prepare(
    "SELECT n.id, n.subject, n.sent_at, n.recipient_count, n.created_at
     FROM cms_newsletters n
     {$newsletterWhere}
     ORDER BY COALESCE(n.sent_at, n.created_at) DESC, n.id DESC
     LIMIT 30"
);
$newsletterStmt->execute($newsletterParams);
$newsletters = $newsletterStmt->fetchAll();

$currentParams = [];
if ($statusFilter !== 'all') {
    $currentParams['status'] = $statusFilter;
}
if ($q !== '') {
    $currentParams['q'] = $q;
}
$pagerBase = 'newsletter.php?' . ($currentParams ? http_build_query($currentParams) . '&' : '');
// The last row on the requested page may just have been removed.
$requestedPage = inputInt('get', 'strana') ?? 1;
$requestedRedirect = appendUrlQuery(BASE_URL . '/admin/newsletter.php', $currentParams + ['strana' => $requestedPage > 1 ? $requestedPage : null]);
if ($pagination['page'] > 1) {
    $currentParams['strana'] = $pagination['page'];
}
$currentRedirect = BASE_URL . '/admin/newsletter.php' . ($currentParams !== [] ? '?' . http_build_query($currentParams) : '');
$bulkOptions = [
    'confirm' => 'Potvrdit vybrané odběry',
    'resend' => 'Znovu poslat potvrzení',
    'delete' => 'Smazat vybrané',
];
$error = is_string($_GET['error'] ?? null) ? trim($_GET['error']) : '';
$feedback = $_SESSION['newsletter_subscriber_result'] ?? [];
$result = [];
if (($feedback['target'] ?? null) === $requestedRedirect) {
    unset($_SESSION['newsletter_subscriber_result']);
    if (($feedback['result']['ok'] ?? '') === ($_GET['ok'] ?? '')
        && ($feedback['result']['error'] ?? '') === $error) {
        $result = $feedback['result'];
    }
}
$bulkCount = (int)($result['count'] ?? 0);
$bulkFailed = (int)($result['failed'] ?? 0);
$bulkChanged = (int)($result['changed'] ?? 0);
$bulkSkipped = (int)($result['skipped'] ?? 0);
$bulkConfirmError = $error === 'bulk_confirm_required';
$bulkErrorFields = $bulkConfirmError ? ['confirm_newsletter_bulk_action'] : [];
$bulkActivationError = $error === 'bulk_activation_required' && $statusFilter !== 'confirmed';
$bulkActivationFields = $bulkActivationError ? ['confirm_newsletter_bulk_activation'] : [];
$subscriberDeleteConfirmError = $error === 'subscriber_delete_confirm_required';
$subscriberDeleteErrorId = inputInt('get', 'delete_error_id');

$review = $_SESSION['newsletter_bulk_review'] ?? [];
unset($_SESSION['newsletter_bulk_review']);
$restored = [];
if (($review['target'] ?? null) === $currentRedirect && ($bulkConfirmError || $bulkActivationError || $bulkFailed)) {
    foreach ($subscribers as $row) {
        $id = (int)$row['id'];
        if (($review['selection'][$id] ?? null) === newsletterSubscriberReview($row)) {
            $restored[$id] = true;
        }
    }
}

$errorTarget = '';
if ($subscribers) {
    $errorTarget = match ($error) {
        'bulk_empty' => 'newsletter-subscriber-select-' . (int)$subscribers[0]['id'],
        'bulk_confirm_required' => 'confirm_newsletter_bulk_action',
        'bulk_activation_required' => $bulkActivationError ? 'confirm_newsletter_bulk_activation' : '',
        'subscriber_delete_confirm_required' => in_array($subscriberDeleteErrorId, array_map('intval', array_column($subscribers, 'id')), true)
            ? 'confirm-newsletter-subscriber-delete-' . $subscriberDeleteErrorId : '',
        default => '',
    };
}
$successMessage = match ($result['ok'] ?? '') {
    'confirmed' => 'Odběratel byl potvrzen.',
    'resent' => 'Potvrzovací e-mail byl znovu předán k odeslání.',
    'deleted' => 'Odběratel byl smazán.',
    'bulk_confirmed' => 'Počet ručně potvrzených odběrů: ' . $bulkCount . '.',
    'bulk_resent' => 'Počet potvrzovacích e-mailů předaných k odeslání: ' . $bulkCount . '.',
    'bulk_deleted' => 'Počet smazaných odběratelů: ' . $bulkCount . '.',
    'bulk_no_change' => 'Všechny vybrané odběry už jsou potvrzené. Nic se nezměnilo ani neodeslalo.',
    default => '',
};
$errorMessage = match ($error) {
    'selection_changed' => 'Výběr už neodpovídá aktuálním odběrům. Nic se nezměnilo. Zkontrolujte odběratele znovu.',
    'resend_failed' => 'Potvrzovací e-mail se nepodařilo odeslat. Zkuste to prosím znovu.',
    'bulk_resend_failed' => $bulkFailed ? 'Počet neodeslaných potvrzovacích e-mailů: ' . $bulkFailed . '. Neopakujte celou dávku. Zkontrolujte výběr neúspěšných adres.' : '',
    'bulk_empty' => 'Vyberte alespoň jednoho odběratele na této stránce.',
    'bulk_confirm_required' => 'Hromadnou akci nejde provést bez potvrzení kontroly vybraných odběratelů.',
    'bulk_activation_required' => 'Před ručním potvrzením ověřte zájem všech vybraných čekajících odběratelů.',
    'subscriber_delete_confirm_required' => 'Odběratele newsletteru nejde smazat bez potvrzení kontroly dopadu.',
    default => '',
};
if ($bulkChanged) {
    $errorMessage .= ' Přeskočeno kvůli změně odběru před odesláním: ' . $bulkChanged . '.';
}
if ($bulkSkipped) {
    $skippedMessage = ' Již potvrzené odběry byly přeskočeny. Počet: ' . $bulkSkipped . '.';
    if ($errorMessage !== '') {
        $errorMessage .= $skippedMessage;
    } else {
        $successMessage .= $skippedMessage;
    }
}

adminHeader('Newsletter');
?>

<?php if ($successMessage !== ''): ?>
  <p class="success" role="status"><?= h($successMessage) ?></p>
<?php endif; ?>
<?php if ($errorMessage !== ''): ?>
  <p class="error" role="alert" id="newsletter-page-error" aria-atomic="true"><?= h($errorMessage) ?>
    <?php if ($errorTarget !== ''): ?>
      <a href="#<?= h($errorTarget) ?>">Přejít k opravě</a>
    <?php elseif ($subscriberDeleteConfirmError): ?>
      Odběratel už na této stránce není. Zkontrolujte filtr a aktuální seznam.
    <?php endif; ?>
  </p>
<?php endif; ?>

<div class="button-row button-row--between button-row--top admin-stack-md">
  <div>
    <p class="admin-copy">Tady spravujete odběratele newsletteru a kontrolujete historii odeslaných rozesílek.</p>
    <p class="admin-copy admin-copy--compact">
      Celkem: <strong><?= $subscriberCounts['confirmed'] ?></strong> potvrzených odběratelů,
      <strong><?= $subscriberCounts['pending'] ?></strong> čeká na potvrzení,
      <strong><?= $sentNewsletterCount ?></strong> rozesílek v historii.
    </p>
  </div>
  <a href="newsletter_form.php" class="btn">+ Nová rozesílka</a>
</div>
<p class="field-help">Nová rozesílka je určena všem potvrzeným odběratelům bez ohledu na filtr a výběr na této stránce.</p>

<nav aria-labelledby="newsletter-filter-heading" class="button-row admin-stack-sm">
  <h2 id="newsletter-filter-heading" class="sr-only">Filtr odběratelů newsletteru</h2>
  <a href="?status=all<?= $q === '' ? '' : '&amp;q=' . rawurlencode($q) ?>" <?= $statusFilter === 'all' ? 'aria-current="page"' : '' ?>>
    Všichni (<?= array_sum($filterCounts) ?>)
  </a>
  <a href="?status=pending<?= $q === '' ? '' : '&amp;q=' . rawurlencode($q) ?>" <?= $statusFilter === 'pending' ? 'aria-current="page"' : '' ?>>
    Čekají na potvrzení (<?= $filterCounts['pending'] ?>)
  </a>
  <a href="?status=confirmed<?= $q === '' ? '' : '&amp;q=' . rawurlencode($q) ?>" <?= $statusFilter === 'confirmed' ? 'aria-current="page"' : '' ?>>
    Potvrzení (<?= $filterCounts['confirmed'] ?>)
  </a>
</nav>

<form method="get" class="button-row admin-stack-md">
  <input type="hidden" name="status" value="<?= h($statusFilter) ?>">
  <fieldset class="admin-inline-fieldset">
  <legend class="sr-only">Hledání v newsletteru</legend>
  <label for="q">E-mail odběratele nebo předmět či text rozesílky</label>
  <input type="search" id="q" name="q" aria-describedby="newsletter-filter-help"
         value="<?= h($q) ?>" class="admin-search-input">
  <button type="submit" class="btn">Použít filtr</button>
  <?php if ($q !== ''): ?>
    <a href="?status=<?= h($statusFilter) ?>" class="btn">Zrušit hledání</a>
  <?php endif; ?>
  <?php if ($statusFilter !== 'all'): ?>
    <a href="newsletter.php" class="btn">Zrušit všechny filtry</a>
  <?php endif; ?>
  </fieldset>
</form>
<p id="newsletter-filter-help" class="field-help">Počty u stavů odpovídají hledání. Volba stavu neomezuje historii rozesílek.</p>

<section aria-labelledby="newsletter-subscribers-heading" class="admin-stack-lg">
  <div class="button-row button-row--between button-row--baseline admin-heading-row">
    <h2 id="newsletter-subscribers-heading">Odběratelé newsletteru</h2>
    <small>Zobrazeno: <?= count($subscribers) ?> z <?= $pagination['total'] ?>. Stránka <?= $pagination['page'] ?> z <?= $pagination['totalPages'] ?>.</small>
  </div>

  <?php if (empty($subscribers)): ?>
    <p><?= $statusFilter === 'all' && $q === '' ? 'Zatím tu nejsou žádní odběratelé.' : 'Pro zvolený filtr teď není k dispozici žádný odběratel.' ?></p>
  <?php else: ?>
    <form method="post" action="<?= BASE_URL ?>/admin/newsletter_bulk.php" id="newsletter-bulk-form"<?= $bulkConfirmError || $bulkActivationError || $error === 'bulk_empty' ? ' aria-describedby="newsletter-page-error"' : '' ?>>
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="redirect" value="<?= h($currentRedirect) ?>">
      <fieldset class="admin-fieldset-card">
        <legend>Hromadné akce s vybranými odběrateli</legend>
        <?php if ($restored || $bulkFailed): ?>
          <p><?= $bulkFailed ? 'Vybrány jsou jen neúspěšné adresy, které se nezměnily a jsou na této stránce.' : 'Obnoveny jsou jen nezměněné odběry na této stránce.' ?> Počet: <?= count($restored) ?>. Výběr znovu zkontrolujte.</p>
        <?php endif; ?>
        <p data-selection-status="newsletter-subscribers" class="field-help field-help--flush" aria-live="polite" aria-atomic="true">Vyberte odběratele v tabulce na této stránce.</p>
        <div class="admin-stack-sm">
          <p id="newsletter-bulk-review-help" class="field-help field-help--flush">
            Výběr platí jen pro tuto stránku. Smazání odstraní všechny vybrané odběry, nikoli historii rozesílek.
            <?php if ($statusFilter !== 'confirmed'): ?>
              Ruční potvrzení a opětovné zaslání e-mailu se týkají jen čekajících odběrů.
            <?php endif; ?>
          </p>
          <label for="confirm_newsletter_bulk_action" class="admin-checkbox-label">
            <input type="checkbox" id="confirm_newsletter_bulk_action" name="confirm_newsletter_bulk_action" value="1" autocomplete="off" required
                   <?= adminFieldAttributes('confirm_newsletter_bulk_action', $bulkErrorFields, [], ['newsletter-bulk-review-help'], 'confirm-newsletter-bulk-action-error') ?>>
            Potvrzuji, že jsem zkontroloval(a) vybrané odběratele a zvolenou hromadnou akci.
          </label>
          <?php adminRenderFieldError('confirm_newsletter_bulk_action', $bulkErrorFields, [], 'Před spuštěním hromadné akce zaškrtněte potvrzení kontroly vybraných odběratelů.', 'confirm-newsletter-bulk-action-error'); ?>
          <?php if ($statusFilter !== 'confirmed'): ?>
            <label for="confirm_newsletter_bulk_activation" class="admin-checkbox-label">
              <input type="checkbox" id="confirm_newsletter_bulk_activation" name="confirm_newsletter_bulk_activation" value="1" autocomplete="off"<?= adminFieldAttributes('confirm_newsletter_bulk_activation', $bulkActivationFields, [], ['newsletter-bulk-review-help']) ?>>
              Jen pro ruční potvrzení: ověřil(a) jsem, že všichni vybraní čekající odběratelé chtějí dostávat newsletter.
            </label>
            <?php adminRenderFieldError('confirm_newsletter_bulk_activation', $bulkActivationFields, [], 'Pro ruční potvrzení zaškrtněte ověření zájmu. Jinak zvolte opětovné zaslání e-mailu.'); ?>
          <?php endif; ?>
        </div>
        <div class="button-row">
          <?php foreach ($bulkOptions as $bulkAction => $bulkLabel): ?>
            <?php if (($bulkAction === 'confirm' || $bulkAction === 'resend') && $statusFilter === 'confirmed'): ?>
              <?php continue; ?>
            <?php endif; ?>
            <button type="submit" form="newsletter-bulk-form" name="action" value="<?= h($bulkAction) ?>"
                    class="btn bulk-action-btn<?= $bulkAction === 'delete' ? ' btn-danger' : '' ?>"
                    <?php if ($bulkAction === 'resend'): ?>data-confirm="Opravdu znovu poslat potvrzovací e-mail vybraným odběratelům?"<?php endif; ?>
                    <?php if ($bulkAction === 'delete'): ?>data-confirm="Smazat vybrané odběratele?"<?php endif; ?>>
              <?= h($bulkLabel) ?>
            </button>
          <?php endforeach; ?>
        </div>
      </fieldset>
    </form>

    <div class="table-responsive" role="region" tabindex="0" aria-labelledby="newsletter-subscribers-heading">
    <table>
      <caption class="sr-only">Odběratelé newsletteru</caption>
      <thead>
        <tr>
          <th scope="col"><span class="sr-only">Výběr</span><span id="newsletter-check-control" hidden><label for="newsletter-check-all" class="sr-only">Vybrat všechny odběratele newsletteru na této stránce</label><input type="checkbox" id="newsletter-check-all" form="newsletter-bulk-form"></span></th>
          <th scope="col">E-mail</th>
          <th scope="col">Stav</th>
          <th scope="col">Přihlášen</th>
          <th scope="col">Akce</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($subscribers as $subscriber): ?>
          <?php
            $subscriberId = (int)$subscriber['id'];
            $isConfirmed = (int)$subscriber['confirmed'] === 1;
            $subscriberDeleteConfirmField = 'confirm_newsletter_subscriber_delete_' . $subscriberId;
            $subscriberDeleteConfirmId = 'confirm-newsletter-subscriber-delete-' . $subscriberId;
            $subscriberDeleteReviewId = 'newsletter-subscriber-delete-review-' . $subscriberId;
            $subscriberDeleteFieldErrorId = 'confirm-newsletter-subscriber-delete-' . $subscriberId . '-error';
            $subscriberDeleteHasError = $subscriberDeleteConfirmError && $subscriberDeleteErrorId === $subscriberId;
            $subscriberDeleteErrorFields = $subscriberDeleteHasError ? [$subscriberDeleteConfirmField] : [];
            ?>
          <tr>
            <td>
              <label for="newsletter-subscriber-select-<?= $subscriberId ?>" class="sr-only">Vybrat odběratele <?= h((string)$subscriber['email']) ?></label>
              <input type="hidden" name="subscriber_review[<?= $subscriberId ?>]" value="<?= newsletterSubscriberReview($subscriber) ?>" form="newsletter-bulk-form">
              <input type="checkbox" id="newsletter-subscriber-select-<?= $subscriberId ?>" name="ids[]" value="<?= $subscriberId ?>" form="newsletter-bulk-form"
                     data-pending="<?= $isConfirmed ? '0' : '1' ?>"<?= isset($restored[$subscriberId]) ? ' checked' : '' ?><?= $error === 'bulk_empty' ? ' aria-describedby="newsletter-page-error"' : '' ?>>
            </td>
            <td><a href="mailto:<?= h((string)$subscriber['email']) ?>"><?= h((string)$subscriber['email']) ?></a></td>
            <td>
              <strong<?= !$isConfirmed ? ' class="text-pending"' : '' ?>>
                <?= h(newsletterSubscriberStatusLabel($isConfirmed)) ?>
              </strong>
            </td>
            <td>
              <time datetime="<?= h(str_replace(' ', 'T', (string)$subscriber['created_at'])) ?>">
                <?= formatCzechDate((string)$subscriber['created_at']) ?>
              </time>
            </td>
            <td class="actions">
              <a class="btn" href="newsletter_subscriber.php?id=<?= $subscriberId ?>&amp;redirect=<?= rawurlencode($currentRedirect) ?>">Zobrazit detail<span class="sr-only"> odběratele <?= h((string)$subscriber['email']) ?></span></a>
              <form action="<?= BASE_URL ?>/admin/newsletter_subscriber_action.php" method="post"
                    class="admin-inline-form"
                    <?= $subscriberDeleteHasError ? ' aria-describedby="newsletter-page-error"' : '' ?>
                    data-confirm="Smazat odběratele <?= h((string)$subscriber['email']) ?>?">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="id" value="<?= $subscriberId ?>">
                <input type="hidden" name="subscriber_review" value="<?= newsletterSubscriberReview($subscriber) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="redirect" value="<?= h($currentRedirect) ?>">
                <fieldset class="admin-inline-fieldset">
                  <legend class="sr-only">Smazání odběratele <?= h((string)$subscriber['email']) ?></legend>
                  <p id="<?= h($subscriberDeleteReviewId) ?>" class="field-help field-help--flush">
                    Smazání odstraní e-mail z aktivních odběrů newsletteru. Historie už odeslaných rozesílek zůstane zachovaná.
                  </p>
                  <label for="<?= h($subscriberDeleteConfirmId) ?>" class="admin-checkbox-label">
                    <input
                      type="checkbox"
                      id="<?= h($subscriberDeleteConfirmId) ?>"
                      name="<?= h($subscriberDeleteConfirmField) ?>"
                      autocomplete="off"
                      value="1"
                      required
                      aria-required="true"<?= adminFieldAttributes($subscriberDeleteConfirmField, $subscriberDeleteErrorFields, [], [$subscriberDeleteReviewId], $subscriberDeleteFieldErrorId) ?>>
                    Potvrzuji smazání tohoto odběratele<span class="sr-only"> <?= h((string)$subscriber['email']) ?></span>.
                  </label>
                  <?php adminRenderFieldError($subscriberDeleteConfirmField, $subscriberDeleteErrorFields, [], 'Před smazáním odběratele potvrďte, že jste zkontrolovali jeho e-mail a dopad na další rozesílky.', $subscriberDeleteFieldErrorId); ?>
                  <button type="submit" class="btn btn-danger">Smazat<span class="sr-only"> odběratele <?= h((string)$subscriber['email']) ?></span></button>
                </fieldset>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?= renderPager($pagination['page'], $pagination['totalPages'], $pagerBase, 'Stránkování odběratelů newsletteru', 'Předchozí', 'Další', 'newsletter-subscribers-heading') ?>
    <div class="table-note"><a href="#confirm_newsletter_bulk_action">Přejít k potvrzení hromadné akce</a></div>

  <script nonce="<?= cspNonce() ?>">
  (() => {
      const checkAll = document.getElementById('newsletter-check-all');
      const confirmation = document.getElementById('confirm_newsletter_bulk_action');
      const activation = document.getElementById('confirm_newsletter_bulk_activation');
      document.getElementById('newsletter-check-control').hidden = false;
      const checkboxes = Array.from(document.querySelectorAll('input[form="newsletter-bulk-form"][name="ids[]"]'));
      const actionButtons = Array.from(document.querySelectorAll('#newsletter-bulk-form .bulk-action-btn'));
      const status = document.querySelector('[data-selection-status="newsletter-subscribers"]');

      const updateBulkUi = () => {
          confirmation.checked = false;
          if (activation) activation.checked = false;
          const selected = checkboxes.filter((checkbox) => checkbox.checked);
          const selectedCount = selected.length;
          const pendingCount = selected.filter((checkbox) => checkbox.dataset?.pending === '1').length;
          if (status) {
              status.textContent = 'Počet vybraných odběratelů: ' + selectedCount + '. Z toho čeká na potvrzení: ' + pendingCount + '.';
          }
          actionButtons.forEach((button) => {
              button.disabled = selectedCount === 0 || (pendingCount === 0 && ['confirm', 'resend'].includes(button.value));
          });
          if (checkAll) {
              checkAll.checked = selectedCount > 0 && selectedCount === checkboxes.length;
              checkAll.indeterminate = selectedCount > 0 && selectedCount < checkboxes.length;
          }
      };

      checkAll?.addEventListener('change', function () {
          checkboxes.forEach((checkbox) => {
              checkbox.checked = this.checked;
          });
          updateBulkUi();
      });

      checkboxes.forEach((checkbox) => {
          checkbox.addEventListener('change', updateBulkUi);
      });

      window.addEventListener('pageshow', () => {
          updateBulkUi();
          checkboxes.forEach((checkbox) => {
              const rowConfirmation = document.getElementById('confirm-newsletter-subscriber-delete-' + checkbox.value);
              if (rowConfirmation) rowConfirmation.checked = false;
          });
      });
      updateBulkUi();
  })();
  </script>
  <?php endif; ?>
</section>

<section aria-labelledby="newsletter-history-heading">
  <div class="button-row button-row--between button-row--baseline admin-heading-row">
    <h2 id="newsletter-history-heading">Poslední rozesílky</h2>
    <small><?= count($newsletters) ?> zobrazených rozesílek</small>
  </div>

  <?php if (empty($newsletters)): ?>
    <p><?= $q === '' ? 'Zatím jste neodeslali žádný newsletter.' : 'Hledanému textu neodpovídá žádná rozesílka.' ?></p>
  <?php else: ?>
    <div class="table-responsive" role="region" tabindex="0" aria-labelledby="newsletter-history-heading">
    <table>
      <caption class="sr-only">Historie rozesílek newsletteru</caption>
      <thead>
        <tr>
          <th scope="col">Předmět</th>
          <th scope="col">Dokončeno</th>
          <th scope="col">Příjemců</th>
          <th scope="col">Akce</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($newsletters as $newsletter): ?>
          <tr>
            <td><strong><?= h((string)$newsletter['subject']) ?></strong></td>
            <td>
              <?php if (!empty($newsletter['sent_at'])): ?>
                <time datetime="<?= h(str_replace(' ', 'T', (string)$newsletter['sent_at'])) ?>">
                  <?= formatCzechDate((string)$newsletter['sent_at']) ?>
                </time>
              <?php else: ?>
                <em>Bez záznamu o dokončení</em>
              <?php endif; ?>
            </td>
            <td><?= (int)$newsletter['recipient_count'] ?></td>
            <td class="actions">
              <a class="btn" href="newsletter_history.php?id=<?= (int)$newsletter['id'] ?>&amp;redirect=<?= rawurlencode($currentRedirect) ?>">Zobrazit detail<span class="sr-only"> rozesílky <?= h((string)$newsletter['subject']) ?></span></a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
</section>

<?php adminFooter(); ?>
