<?php
require_once __DIR__ . '/layout.php';
requireCapability('messages_manage', 'Přístup odepřen. Pro správu kontaktních zpráv nemáte potřebné oprávnění.');
requireModuleEnabled('contact');

$pdo = db_connect();
$statusDefinitions = messageStatusDefinitions();
$topics = contactTopics($pdo, false);
$validFilters = array_merge(array_keys($statusDefinitions), ['all']);
$statusFilter = is_string($_GET['status'] ?? null) ? trim($_GET['status']) : 'new';
if (!in_array($statusFilter, $validFilters, true)) {
    $statusFilter = 'new';
}
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$topicFilter = inputInt('get', 'topic_id') ?? 0;
$topicUnavailable = $topicFilter > 0 && !in_array($topicFilter, array_map('intval', array_column($topics, 'id')), true);
$where = 'WHERE 1';
$params = [];
if ($topicUnavailable) {
    $where .= ' AND 0';
} elseif ($topicFilter > 0) {
    $where .= ' AND c.topic_id = ?';
    $params[] = $topicFilter;
}
if ($q !== '') {
    $where .= ' AND (c.sender_name LIKE ? OR c.sender_email LIKE ? OR c.reference_code LIKE ? OR c.topic_label LIKE ? OR c.subject LIKE ? OR c.message LIKE ?)';
    $params = array_merge($params, array_fill(0, 6, '%' . $q . '%'));
}
$statusCounts = array_fill_keys(array_keys($statusDefinitions), 0);
$counts = $pdo->prepare("SELECT c.status, COUNT(*) AS cnt FROM cms_contact c {$where} GROUP BY c.status");
$counts->execute($params);
foreach ($counts as $row) {
    $statusCounts[(string)$row['status']] = (int)$row['cnt'];
}

if ($statusFilter !== 'all') {
    $where .= ' AND c.status = ?';
    $params[] = $statusFilter;
}
$pagination = paginateArray($statusFilter === 'all' ? array_sum($statusCounts) : $statusCounts[$statusFilter], CONTACT_INBOX_PAGE_SIZE);
$stmt = $pdo->prepare(
    "SELECT c.id, c.sender_name, c.sender_email, c.topic_label, c.reference_code, c.subject,
            LEFT(c.message, 500) AS message, c.status, c.created_at, c.inbox_revision
     FROM cms_contact c {$where}
     ORDER BY c.status ASC, c.created_at DESC, c.id DESC
     LIMIT {$pagination['perPage']} OFFSET {$pagination['offset']}"
);
$stmt->execute($params);
$messages = $stmt->fetchAll();

$filterPath = static fn (string $status): string => appendUrlQuery('contact.php', [
    'status' => $status, 'q' => $q, 'topic_id' => $topicFilter ?: null,
]);
$listPath = BASE_URL . '/admin/' . $filterPath($statusFilter);
$currentRedirect = appendUrlQuery($listPath, ['strana' => $pagination['page'] > 1 ? $pagination['page'] : null]);
$feedbackCode = is_string($_GET['ok'] ?? null) ? $_GET['ok'] : '';
$deleteConfirmError = ($_GET['error'] ?? null) === 'contact_delete_confirm_required';
$deleteErrorMessageId = inputInt('get', 'delete_id');
$bulkDeleteConfirmError = ($_GET['error'] ?? null) === 'contact_bulk_delete_confirm_required';
$bulkDeleteErrorFields = $bulkDeleteConfirmError ? ['confirm_contact_bulk_delete'] : [];
$bulkDeletedCount = inputInt('get', 'count') ?? 0;
$bulkOptions = [
    'read' => 'Označit jako přečtené',
    'new' => 'Označit jako nové',
    'handled' => 'Označit jako vyřízené',
];
$emptyStateText = match ($statusFilter) {
    'new' => 'Zatím tu nejsou žádné nové zprávy z kontaktního formuláře.',
    'read' => 'Zatím tu nejsou žádné přečtené zprávy z kontaktního formuláře.',
    'handled' => 'Zatím tu nejsou žádné vyřízené zprávy z kontaktního formuláře.',
    default => 'Zatím tu nejsou žádné zprávy z kontaktního formuláře.',
};

$messageRows = [];
foreach ($messages as $message) {
    $messageStatus = normalizeMessageStatus((string)($message['status'] ?? 'new'));
    $messageRows[] = $message + [
        'detail_href' => 'contact_message.php?id=' . (int)$message['id'] . '&redirect=' . rawurlencode($currentRedirect),
        'message_preview' => mb_strimwidth(
            preg_replace('/\s+/u', ' ', trim((string)$message['message'])),
            0,
            140,
            '…',
            'UTF-8'
        ),
        'normalized_status' => $messageStatus,
    ];
}

adminHeader('Kontakt');
?>

<?php if ($deleteConfirmError): ?>
  <p id="contact-delete-form-error" class="error" role="alert" aria-atomic="true">Kontaktní zprávu nelze trvale smazat bez potvrzení. U pole Potvrzení trvalého smazání je konkrétní nápověda.</p>
<?php elseif ($bulkDeleteConfirmError): ?>
  <p id="contact-bulk-delete-form-error" class="error" role="alert" aria-atomic="true">Vybrané kontaktní zprávy nelze trvale smazat bez potvrzení. U pole Potvrzení hromadného trvalého smazání je konkrétní nápověda.</p>
<?php endif; ?>
<?php if ($feedbackCode === 'deleted'): ?>
  <p class="success" role="status" aria-atomic="true">Kontaktní zpráva byla trvale smazána.</p>
<?php elseif ($feedbackCode === 'bulk_deleted'): ?>
  <p class="success" role="status" aria-atomic="true"><?= $bulkDeletedCount === 1 ? 'Vybraná kontaktní zpráva byla trvale smazána.' : 'Vybrané kontaktní zprávy byly trvale smazány.' ?></p>
<?php endif; ?>

<nav aria-labelledby="contact-filter-heading" class="button-row admin-stack-sm">
  <h2 id="contact-filter-heading" class="sr-only">Filtr kontaktních zpráv</h2>
  <?php foreach (['new' => 'Nové', 'read' => 'Přečtené', 'handled' => 'Vyřízené', 'all' => 'Všechny'] as $key => $label): ?>
    <a href="<?= h($filterPath($key)) ?>"<?= $statusFilter === $key ? ' aria-current="page"' : '' ?>>
      <?= h($label) ?> (<?= $key === 'all' ? array_sum($statusCounts) : $statusCounts[$key] ?>)
    </a>
  <?php endforeach; ?>
</nav>

<p class="button-row button-row--start">
  <a href="contact_topics.php" class="btn">Témata kontaktu</a>
</p>

<form method="get" role="search" aria-labelledby="contact-search-label">
  <input type="hidden" name="status" value="<?= h($statusFilter) ?>">
  <fieldset class="admin-filter-fieldset button-row button-row--baseline">
    <legend class="sr-only">Filtr kontaktních zpráv</legend>
    <label for="q" id="contact-search-label">Hledat v kontaktních zprávách</label>
    <input type="search" id="q" name="q" value="<?= h($q) ?>" class="admin-search-input">
    <label for="topic_id">Téma</label>
    <select id="topic_id" name="topic_id" class="admin-select-sm"<?= $topicUnavailable ? ' aria-describedby="contact-topic-unavailable"' : '' ?>>
      <option value="0">Všechna témata</option>
      <?php if ($topicUnavailable): ?>
        <option value="<?= $topicFilter ?>" selected>Nedostupné téma</option>
      <?php endif; ?>
      <?php foreach ($topics as $topic): ?>
        <option value="<?= (int)$topic['id'] ?>"<?= (int)$topic['id'] === $topicFilter ? ' selected' : '' ?>><?= h((string)$topic['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn">Použít filtr</button>
    <?php if ($q !== '' || $topicFilter > 0): ?>
      <a href="?status=<?= h($statusFilter) ?>" class="btn">Zrušit filtr</a>
    <?php endif; ?>
  </fieldset>
</form>

<?php if ($topicUnavailable): ?>
  <p id="contact-topic-unavailable" role="status">Zvolené téma už není dostupné.
    <a href="<?= h(appendUrlQuery('contact.php', ['status' => $statusFilter, 'q' => $q])) ?>">Zrušit pouze filtr tématu</a>
  </p>
<?php elseif (empty($messageRows)): ?>
  <p><?= h($q !== '' || $topicFilter ? 'Zvolenému filtru neodpovídají žádné zprávy.' : $emptyStateText) ?></p>
<?php else: ?>
  <form method="post" action="<?= BASE_URL ?>/admin/contact_bulk.php" id="contact-bulk-form" tabindex="-1" novalidate<?= $bulkDeleteConfirmError ? ' aria-describedby="contact-bulk-delete-form-error"' : '' ?>>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="redirect" value="<?= h($currentRedirect) ?>">
    <fieldset class="admin-fieldset-card">
      <legend>Hromadné akce s vybranými zprávami</legend>
      <p id="contact-selection-help" class="field-help">Výběr platí jen na této stránce. Po výběru se vraťte k akcím nad tabulkou.</p>
      <p data-selection-status="contact" class="field-help" aria-live="polite" aria-atomic="true"></p>
      <div class="button-row">
        <?php foreach ($bulkOptions as $bulkAction => $bulkLabel): ?>
          <?php if ($bulkAction !== $statusFilter): ?>
            <button type="submit" name="action" value="<?= h($bulkAction) ?>" class="btn bulk-action-btn" formnovalidate><?= h($bulkLabel) ?></button>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <fieldset class="admin-fieldset-card">
      <legend>Jen pro trvalé smazání</legend>
      <p id="contact-bulk-delete-review-help" class="field-help field-help--flush">Trvalé smazání odstraní text, referenci, kontaktní údaje odesílatele a uložené odpovědi vybraných zpráv. Akci nelze vrátit.</p>
      <label for="confirm-contact-bulk-delete" class="admin-checkbox-label">
        <input type="checkbox" id="confirm-contact-bulk-delete" name="confirm_contact_bulk_delete" value="1" required aria-required="true"<?= adminFieldAttributes('confirm_contact_bulk_delete', $bulkDeleteErrorFields, [], ['contact-bulk-delete-review-help'], 'confirm-contact-bulk-delete-error') ?>>
        Potvrzuji hromadné trvalé smazání vybraných kontaktních zpráv.
      </label>
      <?php adminRenderFieldError('confirm_contact_bulk_delete', $bulkDeleteErrorFields, [], 'Před trvalým smazáním potvrďte, že jste zkontrolovali vybrané kontaktní zprávy a nevratnost akce.', 'confirm-contact-bulk-delete-error'); ?>
      <button type="submit" name="action" value="delete" class="btn btn-danger bulk-action-btn" data-confirm="Smazat vybrané kontaktní zprávy trvale?">Smazat vybrané trvale</button>
    </fieldset>
  </form>

  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="contact-table-caption">
  <table>
    <caption id="contact-table-caption">Kontaktní zprávy: <?= $pagination['offset'] + 1 ?> až <?= $pagination['offset'] + count($messageRows) ?> z <?= $pagination['total'] ?></caption>
    <thead>
      <tr>
        <th scope="col">Výběr <span id="contact-check-control" hidden><label for="contact-check-all" class="sr-only">Vybrat všechny kontaktní zprávy na této stránce</label><input type="checkbox" id="contact-check-all" form="contact-bulk-form" aria-describedby="contact-selection-help"></span></th>
        <th scope="col">Reference a téma</th>
        <th scope="col">Od</th>
        <th scope="col">Předmět a zpráva</th>
        <th scope="col">Přijato</th>
        <th scope="col">Stav</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($messageRows as $message): ?>
        <?php
          $messageId = (int)$message['id'];
          $deleteConfirmField = 'confirm_contact_delete_' . $messageId;
          $deleteConfirmId = 'confirm-contact-delete-' . $messageId;
          $deleteReviewId = 'contact-delete-review-' . $messageId;
          $deleteFieldErrorId = 'confirm-contact-delete-' . $messageId . '-error';
          $deleteHasError = $deleteConfirmError && $deleteErrorMessageId === $messageId;
          $deleteErrorFields = $deleteHasError ? [$deleteConfirmField] : [];
          ?>
        <tr>
          <td>
            <label for="contact-message-select-<?= (int)$message['id'] ?>" class="sr-only">Vybrat zprávu č. <?= $messageId ?> od <?= h((string)$message['sender_email']) ?></label>
            <input type="hidden" name="inbox_revision[<?= $messageId ?>]" value="<?= (int)$message['inbox_revision'] ?>" form="contact-bulk-form">
            <input type="checkbox" id="contact-message-select-<?= (int)$message['id'] ?>" name="ids[]" value="<?= (int)$message['id'] ?>" form="contact-bulk-form">
          </td>
          <td>
            <strong><?= trim((string)($message['reference_code'] ?? '')) !== '' ? h((string)$message['reference_code']) : 'Bez reference' ?></strong>
            <br><small class="table-meta"><?= trim((string)($message['topic_label'] ?? '')) !== '' ? h((string)$message['topic_label']) : 'Bez tématu' ?></small>
          </td>
          <td>
            <?php if (trim((string)($message['sender_name'] ?? '')) !== ''): ?>
              <strong><?= h((string)$message['sender_name']) ?></strong><br>
            <?php endif; ?>
            <a href="mailto:<?= h((string)$message['sender_email']) ?>"><?= h((string)$message['sender_email']) ?></a>
          </td>
          <td>
            <strong><?= h((string)$message['subject']) ?></strong>
            <br><small class="table-meta"><?= h((string)$message['message_preview']) ?></small>
          </td>
          <td>
            <time datetime="<?= h(str_replace(' ', 'T', (string)$message['created_at'])) ?>">
              <?= formatCzechDate((string)$message['created_at']) ?>
            </time>
          </td>
          <td>
            <strong<?= $message['normalized_status'] === 'new' ? ' class="text-pending"' : '' ?>>
              <?= h(messageStatusLabel((string)$message['normalized_status'])) ?>
            </strong>
          </td>
          <td class="actions">
            <a href="<?= h((string)$message['detail_href']) ?>" class="btn">Zobrazit detail<span class="sr-only"> zprávy č. <?= $messageId ?>: <?= h($message['subject']) ?></span></a>
            <?php foreach (['new' => 'Označit jako nové', 'read' => 'Označit jako přečtené', 'handled' => 'Označit jako vyřízené'] as $actionKey => $actionLabel): ?>
              <?php if ($actionKey !== $message['normalized_status']): ?>
                <form method="post" action="<?= BASE_URL ?>/admin/contact_action.php">
                  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                  <input type="hidden" name="id" value="<?= $messageId ?>">
                  <input type="hidden" name="inbox_revision" value="<?= (int)$message['inbox_revision'] ?>">
                  <input type="hidden" name="action" value="<?= h($actionKey) ?>">
                  <input type="hidden" name="redirect" value="<?= h($currentRedirect) ?>">
                  <fieldset class="admin-inline-fieldset">
                    <legend class="sr-only">Stav zprávy č. <?= $messageId ?></legend>
                    <button type="submit" class="btn"><?= h($actionLabel) ?><span class="sr-only">: zpráva č. <?= $messageId ?></span></button>
                  </fieldset>
                </form>
              <?php endif; ?>
            <?php endforeach; ?>
            <form method="post" action="<?= BASE_URL ?>/admin/contact_action.php" id="contact-delete-form-<?= $messageId ?>" class="admin-inline-form" novalidate
                  data-confirm="Smazat tuto kontaktní zprávu trvale?"<?= $deleteHasError ? ' aria-describedby="contact-delete-form-error"' : '' ?>>
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="id" value="<?= $messageId ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="inbox_revision" value="<?= (int)$message['inbox_revision'] ?>">
              <input type="hidden" name="redirect" value="<?= h($currentRedirect) ?>">
              <fieldset class="admin-inline-fieldset">
                <legend class="sr-only">Trvalé smazání kontaktní zprávy <?= h(trim((string)($message['reference_code'] ?? '')) !== '' ? (string)$message['reference_code'] : (string)$message['subject']) ?></legend>
                <p id="<?= h($deleteReviewId) ?>" class="field-help field-help--flush">Odstraní zprávu, referenci, kontaktní údaje odesílatele a uloženou odpověď. Akci nelze vrátit.</p>
                <label for="<?= h($deleteConfirmId) ?>" class="admin-checkbox-label">
                  <input type="checkbox" id="<?= h($deleteConfirmId) ?>" name="<?= h($deleteConfirmField) ?>" value="1" required aria-required="true"<?= adminFieldAttributes($deleteConfirmField, $deleteErrorFields, [], [$deleteReviewId], $deleteFieldErrorId) ?>>
                  Potvrzuji trvalé smazání zprávy č. <?= $messageId ?>.
                </label>
                <?php adminRenderFieldError($deleteConfirmField, $deleteErrorFields, [], 'Před trvalým smazáním potvrďte, že jste zkontrolovali zprávu a nevratnost akce.', $deleteFieldErrorId); ?>
                <button type="submit" class="btn btn-danger">Smazat<span class="sr-only"> zprávu č. <?= $messageId ?></span></button>
              </fieldset>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <div class="table-note"><a href="#contact-bulk-form">Zpět k hromadným akcím</a></div>
  <?= renderPager($pagination['page'], $pagination['totalPages'], $listPath . '&', 'Stránkování kontaktních zpráv') ?>

  <script nonce="<?= cspNonce() ?>">
  (() => {
      const checkAll = document.getElementById('contact-check-all');
      const confirmation = document.getElementById('confirm-contact-bulk-delete');
      document.getElementById('contact-check-control').hidden = false;
      const checkboxes = Array.from(document.querySelectorAll('input[form="contact-bulk-form"][name="ids[]"]'));
      const actionButtons = Array.from(document.querySelectorAll('#contact-bulk-form .bulk-action-btn'));
      const status = document.querySelector('[data-selection-status="contact"]');

      const updateBulkUi = () => {
          confirmation.checked = false;
          const selectedCount = checkboxes.filter((checkbox) => checkbox.checked).length;
          if (status) {
              status.textContent = 'Počet vybraných zpráv: ' + selectedCount + '.';
          }
          actionButtons.forEach((button) => {
              button.disabled = selectedCount === 0;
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

      window.addEventListener('pageshow', updateBulkUi);
      updateBulkUi();
  })();
  </script>
<?php endif; ?>

<?php adminFooter(); ?>
