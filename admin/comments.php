<?php
require_once __DIR__ . '/layout.php';
requireLogin(BASE_URL . '/admin/login.php');
requireModuleEnabled('blog');

$pdo = db_connect();
$statusDefinitions = commentStatusDefinitions();
$validFilters = array_merge(array_keys($statusDefinitions), ['all']);

$filter = is_string($_GET['filter'] ?? null) ? trim($_GET['filter']) : 'pending';
if (!in_array($filter, $validFilters, true)) {
    $filter = 'pending';
}
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';

$statusCounts = array_fill_keys(array_keys($statusDefinitions), 0);
try {
    $statusRows = $pdo->query("SELECT status, COUNT(*) AS cnt FROM cms_comments GROUP BY status")->fetchAll();
    foreach ($statusRows as $statusRow) {
        $statusKey = normalizeCommentStatus((string)$statusRow['status']);
        $statusCounts[$statusKey] = (int)$statusRow['cnt'];
    }
} catch (\PDOException $e) {
    $statusCounts['approved'] = (int)$pdo->query(
        "SELECT COUNT(*) FROM cms_comments WHERE is_approved = 1"
    )->fetchColumn();
    $statusCounts['pending'] = (int)$pdo->query(
        "SELECT COUNT(*) FROM cms_comments WHERE is_approved = 0"
    )->fetchColumn();
}

$where = 'WHERE 1';
$params = [];
if ($filter !== 'all') {
    $where .= ' AND c.status = ?';
    $params[] = $filter;
}

if ($q !== '') {
    $where .= " AND (c.author_name LIKE ? OR c.author_email LIKE ? OR c.content LIKE ? OR COALESCE(a.title, '') LIKE ?)";
    $searchNeedle = '%' . $q . '%';
    $params[] = $searchNeedle;
    $params[] = $searchNeedle;
    $params[] = $searchNeedle;
    $params[] = $searchNeedle;
}

$comments = [];
try {
    $stmt = $pdo->prepare(
        "SELECT c.id, c.author_name, c.author_email, c.content, c.status, c.created_at,
                a.title AS article_title, a.id AS article_id, a.slug AS article_slug, a.blog_id
         FROM cms_comments c
         LEFT JOIN cms_articles a ON a.id = c.article_id
         {$where}
         ORDER BY c.created_at DESC"
    );
    $stmt->execute($params);
    $comments = $stmt->fetchAll();
} catch (\PDOException $e) {
    $legacyParams = $params;
    if ($filter === 'spam' || $filter === 'trash') {
        $legacyWhere = str_replace('c.status = ?', '0 = 1', $where);
        array_shift($legacyParams);
    } else {
        $legacyWhere = str_replace('c.status = ?', 'c.is_approved = ?', $where);
    }
    if ($filter !== 'all' && $filter !== 'spam' && $filter !== 'trash') {
        $legacyParams[0] = $filter === 'approved' ? 1 : 0;
    }
    $stmt = $pdo->prepare(
        "SELECT c.id, c.author_name, c.author_email, c.content,
                CASE WHEN c.is_approved = 1 THEN 'approved' ELSE 'pending' END AS status,
                c.created_at, a.title AS article_title, a.id AS article_id, a.slug AS article_slug, a.blog_id
         FROM cms_comments c
         LEFT JOIN cms_articles a ON a.id = c.article_id
         {$legacyWhere}
         ORDER BY c.created_at DESC"
    );
    $stmt->execute($legacyParams);
    $comments = $stmt->fetchAll();
}

$bulkOptions = [
    'approve' => 'Schválit vybrané',
    'pending' => 'Vrátit do čekajících',
    'spam' => 'Označit jako spam',
    'trash' => 'Přesunout do koše',
    'delete' => 'Smazat trvale',
];
$currentParams = [];
if ($filter !== 'all') {
    $currentParams['filter'] = $filter;
}
if ($q !== '') {
    $currentParams['q'] = $q;
}
$currentRedirect = BASE_URL . '/admin/comments.php' . ($currentParams !== [] ? '?' . http_build_query($currentParams) : '');
$feedbackCode = trim((string)($_GET['ok'] ?? ''));
$deleteConfirmError = trim((string)($_GET['error'] ?? '')) === 'delete_confirm_required';
$deleteErrorCommentId = inputInt('get', 'delete_id');
$bulkDeleteConfirmError = trim((string)($_GET['error'] ?? '')) === 'bulk_delete_confirm_required';
$bulkDeleteErrorFields = $bulkDeleteConfirmError ? ['confirm_comment_bulk_delete'] : [];
$bulkDeletedCount = max(0, (int)($_GET['count'] ?? 0));

$commentRows = [];
foreach ($comments as $comment) {
    $commentStatus = normalizeCommentStatus((string)$comment['status']);
    $rowActions = [];
    if ($commentStatus !== 'approved') {
        $rowActions['approve'] = 'Schválit';
    }
    if ($commentStatus !== 'pending') {
        $rowActions['pending'] = 'Do čekajících';
    }
    if ($commentStatus !== 'spam') {
        $rowActions['spam'] = 'Spam';
    }
    if ($commentStatus !== 'trash') {
        $rowActions['trash'] = 'Koš';
    }

    $commentRows[] = $comment + [
        'article_title_display' => $comment['article_title'] ?: 'Bez článku',
        'normalized_status' => $commentStatus,
        'row_actions' => $rowActions,
    ];
}

adminHeader('Komentáře');
?>

<?php if ($deleteConfirmError): ?>
  <p id="comments-delete-form-error" class="error" role="alert" aria-atomic="true">Komentář nelze trvale smazat bez potvrzení. U pole Potvrzení trvalého smazání je konkrétní nápověda.</p>
<?php elseif ($bulkDeleteConfirmError): ?>
  <p id="comments-bulk-delete-form-error" class="error" role="alert" aria-atomic="true">Vybrané komentáře nelze trvale smazat bez potvrzení. U pole Potvrzení hromadného trvalého smazání je konkrétní nápověda.</p>
<?php endif; ?>
<?php if ($feedbackCode === 'deleted'): ?>
  <p class="success" role="status" aria-atomic="true">Komentář byl trvale smazán.</p>
<?php elseif ($feedbackCode === 'bulk_deleted'): ?>
  <p class="success" role="status" aria-atomic="true"><?= $bulkDeletedCount === 1 ? 'Vybraný komentář byl trvale smazán.' : 'Vybrané komentáře byly trvale smazány.' ?></p>
<?php endif; ?>

<nav aria-labelledby="comments-filter-heading" class="button-row admin-stack-sm">
  <h2 id="comments-filter-heading" class="sr-only">Filtr komentářů</h2>
  <a href="?filter=pending" <?= $filter === 'pending' ? 'aria-current="page"' : '' ?>>
    Čekající (<?= $statusCounts['pending'] ?>)
  </a>
  <a href="?filter=approved" <?= $filter === 'approved' ? 'aria-current="page"' : '' ?>>
    Schválené (<?= $statusCounts['approved'] ?>)
  </a>
  <a href="?filter=spam" <?= $filter === 'spam' ? 'aria-current="page"' : '' ?>>
    Spam (<?= $statusCounts['spam'] ?>)
  </a>
  <a href="?filter=trash" <?= $filter === 'trash' ? 'aria-current="page"' : '' ?>>
    Koš (<?= $statusCounts['trash'] ?>)
  </a>
  <a href="?filter=all" <?= $filter === 'all' ? 'aria-current="page"' : '' ?>>
    Všechny (<?= array_sum($statusCounts) ?>)
  </a>
</nav>

<form method="get" class="button-row admin-stack-sm">
  <input type="hidden" name="filter" value="<?= h($filter) ?>">
  <label for="q" class="sr-only">Hledat v komentářích</label>
  <input type="search" id="q" name="q" placeholder="Hledat v komentářích…"
         value="<?= h($q) ?>" class="admin-search-input">
  <button type="submit" class="btn">Použít filtr</button>
  <?php if ($q !== ''): ?>
    <a href="?filter=<?= h($filter) ?>" class="btn">Zrušit filtr</a>
  <?php endif; ?>
</form>

<?php if (empty($commentRows)): ?>
  <p><?= $q !== '' || $filter !== 'all' ? 'Pro zvolený filtr tu teď nejsou žádné komentáře.' : 'Zatím tu nejsou žádné komentáře.' ?></p>
<?php else: ?>
  <form method="post" action="<?= BASE_URL ?>/admin/comment_bulk.php" id="bulk-form" novalidate<?= $bulkDeleteConfirmError ? ' aria-describedby="comments-bulk-delete-form-error"' : '' ?>>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="redirect" value="<?= h($currentRedirect) ?>">
    <fieldset class="admin-fieldset-card">
      <legend>Hromadné akce s vybranými komentáři</legend>
      <p data-selection-status="comments" class="field-help field-help--flush" aria-live="polite">Zatím není vybraný žádný komentář.</p>
      <p id="comments-bulk-delete-review-help" class="field-help field-help--flush">Trvalé smazání odstraní text, údaje autora a stav moderace vybraných komentářů. Články zůstanou zachované a akci nelze vrátit.</p>
      <label for="confirm-comment-bulk-delete" class="admin-checkbox-label">
        <input type="checkbox" id="confirm-comment-bulk-delete" name="confirm_comment_bulk_delete" value="1" required aria-required="true"<?= adminFieldAttributes('confirm_comment_bulk_delete', $bulkDeleteErrorFields, [], ['comments-bulk-delete-review-help'], 'confirm-comment-bulk-delete-error') ?>>
        Potvrzuji hromadné trvalé smazání vybraných komentářů.
      </label>
      <?php adminRenderFieldError('confirm_comment_bulk_delete', $bulkDeleteErrorFields, [], 'Před trvalým smazáním potvrďte, že jste zkontrolovali vybrané komentáře a nevratnost akce.', 'confirm-comment-bulk-delete-error'); ?>
      <div class="button-row">
        <?php foreach ($bulkOptions as $bulkAction => $bulkLabel): ?>
          <?php if (($bulkAction === 'approve' && $filter === 'approved')
              || ($bulkAction === 'pending' && $filter === 'pending')
              || ($bulkAction === 'spam' && $filter === 'spam')
              || ($bulkAction === 'trash' && $filter === 'trash')): ?>
            <?php continue; ?>
          <?php endif; ?>
          <button type="submit" form="bulk-form" name="action" value="<?= h($bulkAction) ?>"
                  class="btn bulk-action-btn<?= $bulkAction === 'delete' ? ' btn-danger' : '' ?>"
                  disabled
                  <?php if ($bulkAction === 'delete'): ?>data-confirm="Smazat vybrané komentáře trvale?"<?php endif; ?>>
            <?= h($bulkLabel) ?>
          </button>
        <?php endforeach; ?>
      </div>
    </fieldset>
  </form>

  <div class="table-responsive">
    <table>
      <caption>Komentáře</caption>
      <thead>
        <tr>
          <th scope="col"><label for="check-all" class="sr-only">Vybrat všechny komentáře</label><input type="checkbox" id="check-all" form="bulk-form"></th>
          <th scope="col">Autor</th>
          <th scope="col">Článek</th>
          <th scope="col">Komentář</th>
          <th scope="col">Datum</th>
          <th scope="col">Stav</th>
          <th scope="col">Akce</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($commentRows as $comment): ?>
          <?php
          $commentId = (int)$comment['id'];
            $deleteConfirmField = 'confirm_comment_delete_' . $commentId;
            $deleteConfirmId = 'confirm-comment-delete-' . $commentId;
            $deleteReviewId = 'comment-delete-review-' . $commentId;
            $deleteFieldErrorId = 'confirm-comment-delete-' . $commentId . '-error';
            $deleteHasError = $deleteConfirmError && $deleteErrorCommentId === $commentId;
            $deleteErrorFields = $deleteHasError ? [$deleteConfirmField] : [];
            ?>
          <tr>
            <td>
              <label for="comment-select-<?= (int)$comment['id'] ?>" class="sr-only">Vybrat komentář od <?= h($comment['author_name']) ?></label>
              <input type="checkbox" id="comment-select-<?= (int)$comment['id'] ?>" name="ids[]" value="<?= (int)$comment['id'] ?>" form="bulk-form">
            </td>
            <td>
              <strong><?= h($comment['author_name']) ?></strong>
              <?php if ($comment['author_email'] !== ''): ?>
                <br><a href="mailto:<?= h($comment['author_email']) ?>"><?= h($comment['author_email']) ?></a>
              <?php endif; ?>
            </td>
            <td>
              <?php if (!empty($comment['article_id'])): ?>
                <a href="<?= h(articlePublicPath(['id' => (int)$comment['article_id'], 'slug' => (string)($comment['article_slug'] ?? ''), 'blog_id' => $comment['blog_id']])) ?>">
                  <?= h((string)$comment['article_title_display']) ?>
                </a>
              <?php else: ?>
                <?= h((string)$comment['article_title_display']) ?>
              <?php endif; ?>
            </td>
            <td>
              <div class="table-cell--prewrap"><?= h($comment['content']) ?></div>
            </td>
            <td>
              <time datetime="<?= h(str_replace(' ', 'T', (string)$comment['created_at'])) ?>">
                <?= formatCzechDate((string)$comment['created_at']) ?>
              </time>
            </td>
            <td><?= h(commentStatusLabel((string)$comment['normalized_status'])) ?></td>
            <td class="actions">
              <?php foreach ($comment['row_actions'] as $actionKey => $actionLabel): ?>
                <form method="post" action="<?= BASE_URL ?>/admin/comment_action.php">
                  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                  <input type="hidden" name="id" value="<?= $commentId ?>">
                  <input type="hidden" name="filter" value="<?= h($filter) ?>">
                  <input type="hidden" name="redirect" value="<?= h($currentRedirect) ?>">
                  <input type="hidden" name="action" value="<?= h($actionKey) ?>">
                  <input type="hidden" name="expected_status" value="<?= h($comment['normalized_status']) ?>">
                  <fieldset class="admin-inline-fieldset">
                    <legend class="sr-only">Moderace komentáře</legend>
                    <button type="submit" class="btn"><?= h($actionLabel) ?><span class="sr-only">: komentář č. <?= $commentId ?> od <?= h($comment['author_name']) ?></span></button>
                  </fieldset>
                </form>
              <?php endforeach; ?>
              <form method="post" action="<?= BASE_URL ?>/admin/comment_action.php" id="comment-delete-form-<?= $commentId ?>" class="admin-inline-form" novalidate
                    data-confirm="Smazat tento komentář trvale?"<?= $deleteHasError ? ' aria-describedby="comments-delete-form-error"' : '' ?>>
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="id" value="<?= $commentId ?>">
                <input type="hidden" name="filter" value="<?= h($filter) ?>">
                <input type="hidden" name="redirect" value="<?= h($currentRedirect) ?>">
                <input type="hidden" name="action" value="delete">
                <fieldset class="admin-inline-fieldset">
                  <legend class="sr-only">Trvalé smazání komentáře od <?= h((string)$comment['author_name']) ?></legend>
                  <p id="<?= h($deleteReviewId) ?>" class="field-help field-help--flush">Odstraní text, údaje autora a stav moderace; článek zůstane zachovaný. Akci nelze vrátit.</p>
                  <label for="<?= h($deleteConfirmId) ?>" class="admin-checkbox-label">
                    <input type="checkbox" id="<?= h($deleteConfirmId) ?>" name="<?= h($deleteConfirmField) ?>" value="1" required aria-required="true"<?= adminFieldAttributes($deleteConfirmField, $deleteErrorFields, [], [$deleteReviewId], $deleteFieldErrorId) ?>>
                    Potvrzuji trvalé smazání tohoto komentáře.
                  </label>
                  <?php adminRenderFieldError($deleteConfirmField, $deleteErrorFields, [], 'Před trvalým smazáním potvrďte, že jste zkontrolovali komentář a nevratnost akce.', $deleteFieldErrorId); ?>
                  <button type="submit" class="btn btn-danger">Smazat trvale</button>
                </fieldset>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="table-note" aria-hidden="true">Po výběru komentářů můžete použít hromadné akce nahoře.</div>

  <script nonce="<?= cspNonce() ?>">
  (() => {
      const checkAll = document.getElementById('check-all');
      const checkboxes = Array.from(document.querySelectorAll('input[form="bulk-form"][name="ids[]"]'));
      const actionButtons = Array.from(document.querySelectorAll('#bulk-form .bulk-action-btn'));
      const status = document.querySelector('[data-selection-status="comments"]');

      const updateBulkUi = () => {
          const selectedCount = checkboxes.filter((checkbox) => checkbox.checked).length;
          if (status) {
              status.textContent = selectedCount === 0
                  ? 'Zatím není vybraný žádný komentář.'
                  : (selectedCount === 1
                      ? 'Vybraný je 1 komentář.'
                      : 'Vybrané jsou ' + selectedCount + ' komentáře.');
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

      updateBulkUi();
  })();
  </script>
<?php endif; ?>

<?php adminFooter(); ?>
