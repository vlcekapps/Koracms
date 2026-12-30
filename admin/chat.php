<?php
require_once __DIR__ . '/layout.php';
requireCapability('messages_manage', 'Přístup odepřen. Pro správu chat zpráv nemáte potřebné oprávnění.');
requireModuleEnabled('chat');

$pdo = db_connect();
$filter = static fn (string $key, string $fallback): string => is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : $fallback;
$statusFilter = $filter('status', 'all');
if (!isset(messageStatusDefinitions()[$statusFilter])) {
    $statusFilter = 'all';
}
$visibilityFilter = $filter('visibility', 'all');
if (!isset(chatPublicVisibilityDefinitions()[$visibilityFilter])) {
    $visibilityFilter = 'all';
}
$queryText = $filter('q', '');
$topics = chatTopics($pdo, false);
$topicFilterId = inputInt('get', 'topic_id');
$conversationTypes = chatConversationTypeDefinitions();
$conversationTypeFilter = $filter('type', 'all');
if (!isset($conversationTypes[$conversationTypeFilter])) {
    $conversationTypeFilter = 'all';
}
$pinFilter = $filter('pin', '') === 'pinned' ? 'pinned' : 'all';
$replyFilter = $filter('replies', '') === 'pending' ? 'pending' : 'all';
$perPage = chatAdminMessagesPerPage();
$whereSql = 'WHERE 1';
$queryParams = [];

$publicTypeSql = "(c.conversation_type = 'public' AND LENGTH(c.reference_code) = 0)";
$visibilitySql = "CASE WHEN {$publicTypeSql} THEN c.public_visibility ELSE 'hidden' END";
$pinnedSql = "({$publicTypeSql} AND c.public_visibility = 'approved' AND c.is_pinned = 1 AND (c.pinned_until IS NULL OR c.pinned_until >= NOW()))";
if ($conversationTypeFilter !== 'all') {
    $whereSql .= $conversationTypeFilter === 'public' ? " AND {$publicTypeSql}" : " AND NOT {$publicTypeSql}";
}

if ($topicFilterId !== null && $topicFilterId > 0) {
    $whereSql .= ' AND c.topic_id = ?';
    $queryParams[] = $topicFilterId;
}

if ($pinFilter === 'pinned') {
    $whereSql .= " AND {$pinnedSql}";
}

if ($replyFilter === 'pending') {
    $whereSql .= " AND EXISTS (SELECT 1 FROM cms_chat_replies cr WHERE cr.chat_id = c.id AND cr.status = 'pending')";
}

if ($queryText !== '') {
    $whereSql .= " AND (c.name LIKE ? ESCAPE '!' OR c.email LIKE ? ESCAPE '!' OR c.web LIKE ? ESCAPE '!'
        OR c.message LIKE ? ESCAPE '!' OR c.reference_code LIKE ? ESCAPE '!' OR c.topic_label LIKE ? ESCAPE '!')";
    $queryNeedle = siteSearchLikePattern($queryText);
    $queryParams[] = $queryNeedle;
    $queryParams[] = $queryNeedle;
    $queryParams[] = $queryNeedle;
    $queryParams[] = $queryNeedle;
    $queryParams[] = $queryNeedle;
    $queryParams[] = $queryNeedle;
}

// Both groups of counts include the other filters, but not their own selection.
$statusCounts = array_fill_keys(array_keys(messageStatusDefinitions()), 0);
$visibilityCounts = array_fill_keys(array_keys(chatPublicVisibilityDefinitions()), 0);
$counts = $pdo->prepare("SELECT c.status, {$visibilitySql} AS public_visibility, COUNT(*) AS cnt FROM cms_chat c {$whereSql} GROUP BY c.status, 2");
$counts->execute($queryParams);
foreach ($counts as $row) {
    if ($visibilityFilter === 'all' || $visibilityFilter === $row['public_visibility']) {
        $statusCounts[$row['status']] += (int)$row['cnt'];
    }
    if ($statusFilter === 'all' || $statusFilter === $row['status']) {
        $visibilityCounts[$row['public_visibility']] += (int)$row['cnt'];
    }
}
if ($statusFilter !== 'all') {
    $whereSql .= ' AND c.status = ?';
    $queryParams[] = $statusFilter;
}
if ($visibilityFilter !== 'all') {
    $whereSql .= " AND {$visibilitySql} = ?";
    $queryParams[] = $visibilityFilter;
}
$pagination = paginateArray($statusFilter === 'all' ? array_sum($statusCounts) : $statusCounts[$statusFilter], $perPage);

$messagesStmt = $pdo->prepare(
    "SELECT c.id, c.name, c.email, c.web, LEFT(c.message, 500) AS message, c.thread_revision, c.status, {$visibilitySql} AS public_visibility, c.created_at, c.updated_at,
            c.approved_at, c.replied_at, c.topic_id, c.topic_label, c.conversation_type, c.reference_code,
            c.is_pinned, c.pinned_until,
            t.name AS topic_name,
            (SELECT COUNT(*) FROM cms_chat_replies cr WHERE cr.chat_id = c.id) AS reply_count,
            (SELECT COUNT(*) FROM cms_chat_replies cr WHERE cr.chat_id = c.id AND cr.status = 'pending') AS pending_reply_count
     FROM cms_chat c
     LEFT JOIN cms_chat_topics t ON t.id = c.topic_id
     {$whereSql}
     ORDER BY {$pinnedSql} DESC,
              FIELD({$visibilitySql}, 'pending', 'approved', 'hidden'),
              FIELD(c.status, 'new', 'read', 'handled'),
              c.created_at DESC, c.id DESC
     LIMIT ? OFFSET ?"
);
$messagesStmt->execute(array_merge($queryParams, [$pagination['perPage'], $pagination['offset']]));
$messages = $messagesStmt->fetchAll();

$currentParams = [];
if ($statusFilter !== 'all') {
    $currentParams['status'] = $statusFilter;
}
if ($visibilityFilter !== 'all') {
    $currentParams['visibility'] = $visibilityFilter;
}
if ($conversationTypeFilter !== 'all') {
    $currentParams['type'] = $conversationTypeFilter;
}
if ($topicFilterId !== null && $topicFilterId > 0) {
    $currentParams['topic_id'] = (string)$topicFilterId;
}
if ($pinFilter !== 'all') {
    $currentParams['pin'] = $pinFilter;
}
if ($replyFilter !== 'all') {
    $currentParams['replies'] = $replyFilter;
}
if ($queryText !== '') {
    $currentParams['q'] = $queryText;
}
if ($pagination['page'] > 1) {
    $currentParams['strana'] = $pagination['page'];
}
$currentRedirect = BASE_URL . '/admin/chat.php' . ($currentParams !== [] ? '?' . http_build_query($currentParams) : '');
$feedbackCode = $filter('ok', '');
$deleteConfirmError = $filter('error', '') === 'chat_delete_confirm_required';
$bulkDeleteConfirmError = $filter('error', '') === 'chat_bulk_delete_confirm_required';
$bulkDeleteErrorFields = $bulkDeleteConfirmError ? ['confirm_chat_bulk_delete'] : [];
$bulkDeletedCount = max(0, (int)($_GET['count'] ?? 0));
$pagerParams = $currentParams;
unset($pagerParams['strana']);
$filterUrl = static fn (string $key, string $value): string => '?' . http_build_query([$key => $value] + $pagerParams);
$pagerBaseUrl = BASE_URL . '/admin/chat.php?' . ($pagerParams !== [] ? http_build_query($pagerParams) . '&' : '');
$bulkOptions = [
    'approve' => 'Schválit pro veřejný web',
    'hide' => 'Skrýt z veřejného webu',
    'read' => 'Označit jako přečtené',
    'new' => 'Označit jako nové',
    'handled' => 'Označit jako vyřízené',
    'delete' => 'Smazat trvale',
];
$emptyStateText = match ($visibilityFilter) {
    'pending' => 'Zatím tu nejsou žádné chat zprávy čekající na schválení.',
    'approved' => 'Zatím tu nejsou žádné veřejně schválené chat zprávy.',
    'hidden' => 'Zatím tu nejsou žádné skryté chat zprávy.',
    default => 'Zatím tu nejsou žádné chat zprávy.',
};
if ($statusFilter === 'new') {
    $emptyStateText = 'Zatím tu nejsou žádné nové chat zprávy v tomto filtru.';
}

$messageRows = [];
foreach ($messages as $message) {
    $messageStatus = normalizeMessageStatus((string)($message['status'] ?? 'new'));
    $messageVisibility = normalizeChatPublicVisibility((string)($message['public_visibility'] ?? 'pending'));
    $messageRows[] = $message + [
        'detail_href' => 'chat_message.php?id=' . (int)$message['id'] . '&redirect=' . rawurlencode($currentRedirect),
        'message_preview' => mb_strimwidth(
            preg_replace('/\s+/u', ' ', trim((string)$message['message'])),
            0,
            140,
            '…',
            'UTF-8'
        ),
        'normalized_status' => $messageStatus,
        'normalized_visibility' => $messageVisibility,
        'normalized_type' => chatThreadIsPublicType($message) ? 'public' : 'support',
        'is_currently_pinned' => chatActionAllowed($message, 'pin') && chatMessageIsPinned($message),
    ];
}

adminHeader('Chat');
?>

<?php if ($deleteConfirmError): ?>
  <p id="chat-delete-form-error" class="error" role="alert" aria-atomic="true">Chat zprávu nelze trvale smazat bez potvrzení. Otevřete detail zprávy a potvrďte kontrolu nevratného dopadu.</p>
<?php elseif ($bulkDeleteConfirmError): ?>
  <p id="chat-bulk-delete-form-error" class="error" role="alert" aria-atomic="true">Vybrané chat zprávy nelze trvale smazat bez potvrzení. U pole Potvrzení hromadného trvalého smazání je konkrétní nápověda.</p>
<?php endif; ?>
<?php if ($feedbackCode === 'deleted'): ?>
  <p class="success" role="status" aria-atomic="true">Chat zpráva, její historie a veřejné odpovědi byly trvale smazány.</p>
<?php elseif ($feedbackCode === 'bulk_deleted'): ?>
  <p class="success" role="status" aria-atomic="true"><?= $bulkDeletedCount === 1 ? 'Vybraná chat zpráva, její historie a odpovědi byly trvale smazány.' : 'Vybrané chat zprávy, jejich historie a odpovědi byly trvale smazány.' ?></p>
<?php elseif ($feedbackCode !== ''): ?>
  <p class="success" role="status">Chat zprávy byly aktualizovány.</p>
<?php endif; ?>

<nav aria-labelledby="chat-status-filter-heading" class="button-row admin-stack-sm">
  <h2 id="chat-status-filter-heading" class="sr-only">Stav chat zpráv</h2>
  <a href="<?= h($filterUrl('status', 'new')) ?>" <?= $statusFilter === 'new' ? 'aria-current="page"' : '' ?>>
    Nové (<?= $statusCounts['new'] ?>)
  </a>
  <a href="<?= h($filterUrl('status', 'read')) ?>" <?= $statusFilter === 'read' ? 'aria-current="page"' : '' ?>>
    Přečtené (<?= $statusCounts['read'] ?>)
  </a>
  <a href="<?= h($filterUrl('status', 'handled')) ?>" <?= $statusFilter === 'handled' ? 'aria-current="page"' : '' ?>>
    Vyřízené (<?= $statusCounts['handled'] ?>)
  </a>
  <a href="<?= h($filterUrl('status', 'all')) ?>" <?= $statusFilter === 'all' ? 'aria-current="page"' : '' ?>>
    Všechny (<?= array_sum($statusCounts) ?>)
  </a>
</nav>

<nav aria-labelledby="chat-visibility-filter-heading" class="button-row admin-stack-sm">
  <h2 id="chat-visibility-filter-heading" class="sr-only">Veřejná viditelnost chat zpráv</h2>
  <a href="<?= h($filterUrl('visibility', 'pending')) ?>" <?= $visibilityFilter === 'pending' ? 'aria-current="page"' : '' ?>>
    Ke schválení (<?= $visibilityCounts['pending'] ?>)
  </a>
  <a href="<?= h($filterUrl('visibility', 'approved')) ?>" <?= $visibilityFilter === 'approved' ? 'aria-current="page"' : '' ?>>
    Zveřejněné (<?= $visibilityCounts['approved'] ?>)
  </a>
  <a href="<?= h($filterUrl('visibility', 'hidden')) ?>" <?= $visibilityFilter === 'hidden' ? 'aria-current="page"' : '' ?>>
    Skryté (<?= $visibilityCounts['hidden'] ?>)
  </a>
  <a href="<?= h($filterUrl('visibility', 'all')) ?>" <?= $visibilityFilter === 'all' ? 'aria-current="page"' : '' ?>>
    Vše (<?= array_sum($visibilityCounts) ?>)
  </a>
</nav>

<p class="button-row">
  <a href="?type=support&amp;status=new">Nové soukromé dotazy</a>
  <a href="?replies=pending">Vlákna s odpověďmi ke schválení</a>
  <a href="chat_topics.php">Témata chatu</a>
</p>
<form method="get" class="admin-stack-sm" role="search" aria-labelledby="chat-search-title">
  <fieldset class="button-row">
    <legend id="chat-search-title" class="sr-only">Hledat v chat zprávách</legend>
    <input type="hidden" name="status" value="<?= h($statusFilter) ?>">
    <input type="hidden" name="visibility" value="<?= h($visibilityFilter) ?>">
    <label for="type">Typ zprávy</label>
    <select id="type" name="type">
      <option value="all"<?= $conversationTypeFilter === 'all' ? ' selected' : '' ?>>Všechny typy</option>
      <?php foreach ($conversationTypes as $typeKey => $definition): ?>
        <option value="<?= h($typeKey) ?>"<?= $conversationTypeFilter === $typeKey ? ' selected' : '' ?>><?= h((string)$definition['label']) ?></option>
      <?php endforeach; ?>
    </select>
    <label for="topic_id">Téma chatu</label>
    <select id="topic_id" name="topic_id">
      <option value="all"<?= $topicFilterId === null ? ' selected' : '' ?>>Všechna témata</option>
      <?php if ($topicFilterId && !in_array($topicFilterId, array_map('intval', array_column($topics, 'id')), true)): ?>
        <option value="<?= $topicFilterId ?>" selected>Nedostupné téma</option>
      <?php endif; ?>
      <?php foreach ($topics as $topic): ?>
        <option value="<?= (int)$topic['id'] ?>"<?= $topicFilterId === (int)$topic['id'] ? ' selected' : '' ?>><?= h((string)$topic['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <label for="pin">Připnutí</label>
    <select id="pin" name="pin">
      <option value="all"<?= $pinFilter === 'all' ? ' selected' : '' ?>>Všechny zprávy</option>
      <option value="pinned"<?= $pinFilter === 'pinned' ? ' selected' : '' ?>>Jen připnuté</option>
    </select>
    <label for="replies">Odpovědi</label>
    <select id="replies" name="replies">
      <option value="all"<?= $replyFilter === 'all' ? ' selected' : '' ?>>Všechny odpovědi</option>
      <option value="pending"<?= $replyFilter === 'pending' ? ' selected' : '' ?>>Odpovědi ke schválení</option>
    </select>
    <label for="q">Hledat v chat zprávách</label>
    <input type="search" id="q" name="q" placeholder="Hledat v chat zprávách…"
           value="<?= h($queryText) ?>" class="admin-search-input">
    <button type="submit" class="btn">Použít filtr</button>
    <?php if ($pagerParams): ?>
      <a href="chat.php" class="btn">Zrušit filtr</a>
    <?php endif; ?>
  </fieldset>
</form>

<?php if (empty($messageRows)): ?>
  <p><?= h($pagerParams ? 'Zvolenému filtru neodpovídají žádné chat zprávy.' : $emptyStateText) ?></p>
<?php else: ?>
  <form method="post" action="<?= BASE_URL ?>/admin/chat_bulk.php" id="chat-bulk-form" tabindex="-1" novalidate<?= $bulkDeleteConfirmError ? ' aria-describedby="chat-bulk-delete-form-error"' : '' ?>>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="redirect" value="<?= h($currentRedirect) ?>">
    <fieldset class="admin-fieldset-card">
      <legend>Hromadné akce s vybranými zprávami</legend>
      <p id="chat-selection-help">Vyberte zprávy na této stránce. Schválit a skrýt lze jen veřejné zprávy.</p>
      <p data-selection-status="chat" class="field-help field-help--flush" aria-live="polite">Zatím není vybraná žádná zpráva.</p>
      <div class="button-row">
        <?php foreach ($bulkOptions as $bulkAction => $bulkLabel): ?>
          <?php if ($bulkAction !== 'delete' && ($conversationTypeFilter !== 'support' || !in_array($bulkAction, ['approve', 'hide'], true))): ?>
            <button type="submit" name="action" value="<?= h($bulkAction) ?>" class="btn bulk-action-btn" formnovalidate><?= h($bulkLabel) ?></button>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <fieldset class="admin-fieldset-card">
      <legend>Trvalé smazání vybraných zpráv</legend>
      <p id="chat-bulk-delete-review-help" class="field-help field-help--flush">Trvalé smazání odstraní vybrané zprávy, kontaktní údaje, interní workflow historii a všechny veřejné odpovědi. Akci nelze vrátit.</p>
      <label for="confirm-chat-bulk-delete" class="admin-checkbox-label">
        <input type="checkbox" id="confirm-chat-bulk-delete" name="confirm_chat_bulk_delete" value="1" required aria-required="true"<?= adminFieldAttributes('confirm_chat_bulk_delete', $bulkDeleteErrorFields, [], ['chat-bulk-delete-review-help'], 'confirm-chat-bulk-delete-error') ?>>
        Potvrzuji hromadné trvalé smazání vybraných chat zpráv a souvisejících dat.
      </label>
      <?php adminRenderFieldError('confirm_chat_bulk_delete', $bulkDeleteErrorFields, [], 'Před trvalým smazáním potvrďte, že jste zkontrolovali vybrané chat zprávy, jejich odpovědi a nevratnost akce.', 'confirm-chat-bulk-delete-error'); ?>
      <button type="submit" name="action" value="delete" class="btn btn-danger bulk-action-btn" data-confirm="Smazat vybrané chat zprávy trvale?">Smazat vybrané trvale</button>
    </fieldset>
  </form>

  <div class="table-responsive" role="region" aria-labelledby="chat-table-caption" tabindex="0">
  <table>
    <caption id="chat-table-caption">Chat zprávy</caption>
    <thead>
      <tr>
        <th scope="col">Výběr <span id="chat-check-control" hidden><label for="chat-check-all" class="sr-only">Vybrat všechny chat zprávy na této stránce</label><input type="checkbox" id="chat-check-all" form="chat-bulk-form" aria-describedby="chat-selection-help"></span></th>
        <th scope="col">Odesílatel</th>
        <th scope="col">Zpráva</th>
        <th scope="col">Typ a téma</th>
        <th scope="col">Přijato</th>
        <th scope="col">Stav</th>
        <th scope="col">Veřejně</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($messageRows as $message): ?>
        <?php $context = ' zprávu č. ' . (int)$message['id'] . ' od ' . (string)$message['name']; ?>
        <tr>
          <td>
            <label for="chat-message-select-<?= (int)$message['id'] ?>" class="sr-only">Vybrat<?= h($context) ?></label>
            <input type="hidden" name="thread_revision[<?= (int)$message['id'] ?>]" value="<?= (int)$message['thread_revision'] ?>" form="chat-bulk-form">
            <input type="checkbox" id="chat-message-select-<?= (int)$message['id'] ?>" name="ids[]" value="<?= (int)$message['id'] ?>" form="chat-bulk-form">
          </td>
          <td>
            <strong><?= h((string)$message['name']) ?></strong>
            <?php if (filter_var($message['email'], FILTER_VALIDATE_EMAIL)): ?>
              <br><a href="mailto:<?= h((string)$message['email']) ?>"><?= h((string)$message['email']) ?></a>
            <?php endif; ?>
            <?php if (chatWebsiteUrl((string)$message['web']) !== ''): ?>
              <br><a href="<?= h((string)$message['web']) ?>" target="_blank" rel="nofollow noopener noreferrer"><?= h((string)$message['web']) ?><?= newWindowLinkSrOnlySuffix() ?></a>
            <?php endif; ?>
          </td>
          <td>
            <?= h((string)$message['message_preview']) ?>
            <?php if ((int)($message['reply_count'] ?? 0) > 0): ?>
              <br><small><?= (int)$message['reply_count'] ?> odpovědí<?= (int)$message['pending_reply_count'] > 0 ? ', z toho ' . (int)$message['pending_reply_count'] . ' ke schválení' : '' ?></small>
            <?php endif; ?>
            <?php if ($message['is_currently_pinned']): ?>
              <br><small>Připnuto<?= trim((string)($message['pinned_until'] ?? '')) !== '' ? ' do ' . h(formatCzechDate((string)$message['pinned_until'])) : '' ?></small>
            <?php endif; ?>
          </td>
          <td>
            <strong><?= h(chatConversationTypeLabel((string)$message['normalized_type'])) ?></strong>
            <?php if (trim((string)($message['reference_code'] ?? '')) !== ''): ?>
              <br><code><?= h((string)$message['reference_code']) ?></code>
            <?php endif; ?>
            <?php if (trim((string)($message['topic_name'] ?? $message['topic_label'] ?? '')) !== ''): ?>
              <br><small><?= h((string)($message['topic_name'] ?? $message['topic_label'])) ?></small>
            <?php endif; ?>
          </td>
          <td>
            <time datetime="<?= h(str_replace(' ', 'T', (string)$message['created_at'])) ?>">
              <?= formatCzechDate((string)$message['created_at']) ?>
            </time>
          </td>
          <td><strong><?= h(messageStatusLabel((string)$message['normalized_status'])) ?></strong></td>
          <td><strong><?= h(chatPublicVisibilityLabel((string)$message['normalized_visibility'])) ?></strong></td>
          <td class="actions">
            <a href="<?= h((string)$message['detail_href']) ?>" class="btn">Zobrazit detail<span class="sr-only"> zprávy č. <?= (int)$message['id'] ?> od <?= h((string)$message['name']) ?></span></a>
            <?php
            $actions = ['approve' => 'Schválit', 'hide' => 'Skrýt', 'read' => 'Označit jako přečtené', 'new' => 'Označit jako nové', 'handled' => 'Označit jako vyřízené'];
          $actions[$message['is_currently_pinned'] ? 'unpin' : 'pin'] = $message['is_currently_pinned'] ? 'Odepnout' : 'Připnout';
          foreach ($actions as $action => $label):
              if (!chatActionAllowed($message, $action) || $action === $message['status']
                  || ($action === 'approve' && $message['public_visibility'] === 'approved')
                  || ($action === 'hide' && $message['public_visibility'] === 'hidden')) {
                  continue;
              }
              ?>
              <form method="post" action="<?= BASE_URL ?>/admin/chat_action.php">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="id" value="<?= (int)$message['id'] ?>">
                <input type="hidden" name="thread_revision" value="<?= (int)$message['thread_revision'] ?>">
                <input type="hidden" name="action" value="<?= h($action) ?>">
                <input type="hidden" name="redirect" value="<?= h($currentRedirect) ?>">
                <button type="submit" class="btn"><?= h($label) ?><span class="sr-only"><?= h($context) ?></span></button>
              </form>
            <?php endforeach; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>

  <?= renderPager(
      (int)$pagination['page'],
      (int)$pagination['totalPages'],
      $pagerBaseUrl,
      'Stránkování inboxu chatu',
      'Novější zprávy',
      'Starší zprávy'
  ) ?>

  <div class="table-note"><a href="#chat-bulk-form">Zpět k hromadným akcím</a></div>

  <script nonce="<?= cspNonce() ?>">
  (() => {
      const checkAll = document.getElementById('chat-check-all');
      const confirmation = document.getElementById('confirm-chat-bulk-delete');
      document.getElementById('chat-check-control').hidden = false;
      const checkboxes = Array.from(document.querySelectorAll('input[form="chat-bulk-form"][name="ids[]"]'));
      const actionButtons = Array.from(document.querySelectorAll('#chat-bulk-form .bulk-action-btn'));
      const status = document.querySelector('[data-selection-status="chat"]');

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
