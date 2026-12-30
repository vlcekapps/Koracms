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

$from = ' FROM cms_comments c LEFT JOIN cms_articles a ON a.id = c.article_id LEFT JOIN cms_blogs b ON b.id = a.blog_id';
$where = ' WHERE 1';
$params = [];
if ($q !== '') {
    $where .= " AND (c.author_name LIKE ? ESCAPE '!' OR c.author_email LIKE ? ESCAPE '!'
                 OR c.content LIKE ? ESCAPE '!' OR a.title LIKE ? ESCAPE '!')";
    $params = array_fill(0, 4, siteSearchLikePattern($q));
}

$statusCounts = array_fill_keys(array_keys($statusDefinitions), 0);
$statusSql = 'c.status';
try {
    $counts = $pdo->prepare("SELECT c.status, COUNT(*) AS cnt {$from}{$where} GROUP BY c.status");
    $counts->execute($params);
} catch (PDOException $e) {
    if ($e->getCode() !== '42S22') {
        throw $e;
    }
    $statusSql = "CASE WHEN c.is_approved = 1 THEN 'approved' ELSE 'pending' END";
    $counts = $pdo->prepare("SELECT {$statusSql} AS status, COUNT(*) AS cnt {$from}{$where} GROUP BY c.is_approved");
    $counts->execute($params);
}
foreach ($counts->fetchAll() as $row) {
    $statusCounts[normalizeCommentStatus((string)$row['status'])] = (int)$row['cnt'];
}

if ($filter !== 'all') {
    $where .= " AND {$statusSql} = ?";
    $params[] = $filter;
}
$pagination = paginateArray($filter === 'all' ? array_sum($statusCounts) : $statusCounts[$filter], 20);
$publicArticle = commentArticlePublicSql();
$stmt = $pdo->prepare(
    "SELECT c.id, c.author_name, c.author_email, c.content, {$statusSql} AS status, c.created_at,
            a.title AS article_title, a.id AS article_id, a.slug AS article_slug, a.blog_id,
            (b.id IS NOT NULL AND {$publicArticle}) AS article_public
     {$from}{$where} ORDER BY c.created_at DESC, c.id DESC
     LIMIT {$pagination['perPage']} OFFSET {$pagination['offset']}"
);
$stmt->execute($params);
$comments = $stmt->fetchAll();

$bulkOptions = [
    'approve' => 'Schválit vybrané',
    'pending' => 'Vrátit do čekajících',
    'spam' => 'Označit jako spam',
    'trash' => 'Přesunout do koše',
];
$filterPath = static fn (string $key): string => appendUrlQuery('comments.php', ['filter' => $key, 'q' => $q]);
$listPath = BASE_URL . '/admin/' . $filterPath($filter);
$currentRedirect = appendUrlQuery($listPath, ['strana' => $pagination['page'] > 1 ? $pagination['page'] : null]);
$feedbackCode = is_string($_GET['ok'] ?? null) ? $_GET['ok'] : '';
$deleteConfirmError = ($_GET['error'] ?? null) === 'delete_confirm_required';
$deleteErrorCommentId = inputInt('get', 'delete_id');
$bulkDeleteConfirmError = ($_GET['error'] ?? null) === 'bulk_delete_confirm_required';
$bulkDeleteErrorFields = $bulkDeleteConfirmError ? ['confirm_comment_bulk_delete'] : [];
$bulkDeletedCount = inputInt('get', 'count') ?? 0;

$commentRows = [];
$canApproveOnPage = false;
$hasBlockedApproval = false;
foreach ($comments as $comment) {
    $commentStatus = normalizeCommentStatus((string)$comment['status']);
    $rowActions = [];
    $approval = $commentStatus === 'approved' ? 'approved' : (empty($comment['article_public']) ? 'blocked' : 'available');
    if ($approval === 'available') {
        $rowActions['approve'] = 'Schválit';
        $canApproveOnPage = true;
    } elseif ($approval === 'blocked') {
        $hasBlockedApproval = true;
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
        'article_title_display' => trim((string)$comment['article_title']) !== '' ? $comment['article_title'] : 'Bez článku',
        'approval' => $approval,
        'normalized_status' => $commentStatus,
        'row_actions' => $rowActions,
    ];
}

if (!$canApproveOnPage) {
    unset($bulkOptions['approve']);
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
  <?php foreach (['pending' => 'Čekající', 'approved' => 'Schválené', 'spam' => 'Spam', 'trash' => 'Koš', 'all' => 'Všechny'] as $key => $label): ?>
    <a href="<?= h($filterPath($key)) ?>"<?= $filter === $key ? ' aria-current="page"' : '' ?>>
      <?= h($label) ?> (<?= $key === 'all' ? array_sum($statusCounts) : $statusCounts[$key] ?>)
    </a>
  <?php endforeach; ?>
</nav>

<form method="get" role="search" aria-labelledby="comment-search-label">
  <input type="hidden" name="filter" value="<?= h($filter) ?>">
  <fieldset class="admin-filter-fieldset button-row button-row--baseline">
    <legend class="sr-only">Filtr seznamu</legend>
    <label for="q" id="comment-search-label">Hledat v komentářích</label>
    <input type="search" id="q" name="q" value="<?= h($q) ?>" class="admin-search-input">
    <button type="submit" class="btn">Použít filtr</button>
    <?php if ($q !== ''): ?>
      <a href="?filter=<?= h($filter) ?>" class="btn">Zrušit filtr</a>
    <?php endif; ?>
  </fieldset>
</form>

<?php if (empty($commentRows)): ?>
  <p><?= $q !== '' || $filter !== 'all' ? 'Pro zvolený filtr tu teď nejsou žádné komentáře.' : 'Zatím tu nejsou žádné komentáře.' ?></p>
<?php else: ?>
  <form method="post" action="<?= BASE_URL ?>/admin/comment_bulk.php" id="bulk-form" tabindex="-1" novalidate<?= $bulkDeleteConfirmError ? ' aria-describedby="comments-bulk-delete-form-error"' : '' ?>>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="redirect" value="<?= h($currentRedirect) ?>">
    <fieldset class="admin-fieldset-card">
      <legend>Hromadné akce s vybranými komentáři</legend>
      <p id="comment-selection-help" class="field-help field-help--flush">Výběr platí jen na této stránce. Po výběru se vraťte k hromadným akcím nad tabulkou.</p>
      <?php if ($canApproveOnPage && $hasBlockedApproval): ?>
        <p class="field-help field-help--flush">Před schválením zrušte výběr komentářů, které nelze schválit. Jinak se neschválí ani ostatní.</p>
      <?php endif; ?>
      <p data-selection-status="comments" class="field-help field-help--flush" aria-live="polite" aria-atomic="true"></p>
      <div class="button-row">
        <?php foreach ($bulkOptions as $bulkAction => $bulkLabel): ?>
          <?php if (($bulkAction === 'approve' ? 'approved' : $bulkAction) === $filter) {
              continue;
          } ?>
          <button type="submit" name="action" value="<?= h($bulkAction) ?>" class="btn bulk-action-btn" formnovalidate><?= h($bulkLabel) ?></button>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <fieldset class="admin-fieldset-card">
      <legend>Jen pro trvalé smazání</legend>
      <p id="comments-bulk-delete-review-help" class="field-help field-help--flush">Trvalé smazání odstraní text, údaje autora a stav moderace vybraných komentářů. Články zůstanou zachované a akci nelze vrátit.</p>
      <label for="confirm-comment-bulk-delete" class="admin-checkbox-label">
        <input type="checkbox" id="confirm-comment-bulk-delete" name="confirm_comment_bulk_delete" autocomplete="off" value="1" required aria-required="true"<?= adminFieldAttributes('confirm_comment_bulk_delete', $bulkDeleteErrorFields, [], ['comments-bulk-delete-review-help'], 'confirm-comment-bulk-delete-error') ?>>
        Potvrzuji hromadné trvalé smazání vybraných komentářů.
      </label>
      <?php adminRenderFieldError('confirm_comment_bulk_delete', $bulkDeleteErrorFields, [], 'Před trvalým smazáním potvrďte, že jste zkontrolovali vybrané komentáře a nevratnost akce.', 'confirm-comment-bulk-delete-error'); ?>
      <button type="submit" name="action" value="delete" class="btn bulk-action-btn btn-danger" data-confirm="Smazat vybrané komentáře trvale?">Smazat vybrané trvale</button>
    </fieldset>
  </form>

  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="comments-table-caption">
    <table>
      <caption id="comments-table-caption">Komentáře: <?= $pagination['offset'] + 1 ?> až <?= $pagination['offset'] + count($commentRows) ?> z <?= $pagination['total'] ?></caption>
      <thead>
        <tr>
          <th scope="col">Výběr <span id="comment-check-all-control" hidden><label for="check-all" class="sr-only">Vybrat všechny komentáře na této stránce</label><input type="checkbox" id="check-all" form="bulk-form" aria-describedby="comment-selection-help"></span></th>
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
              <label for="comment-select-<?= (int)$comment['id'] ?>" class="sr-only">Vybrat komentář č. <?= $commentId ?> od <?= h($comment['author_name']) ?></label>
              <input type="hidden" name="expected_status[<?= $commentId ?>]" value="<?= h($comment['normalized_status']) ?>" form="bulk-form">
              <input type="checkbox" id="comment-select-<?= (int)$comment['id'] ?>" name="ids[]" value="<?= (int)$comment['id'] ?>" form="bulk-form"
                     data-approval="<?= h($comment['approval']) ?>"<?php if (empty($comment['article_public'])): ?> aria-describedby="comment-unavailable-<?= $commentId ?>"<?php endif; ?>>
            </td>
            <td>
              <strong><?= h($comment['author_name']) ?></strong>
              <?php if (filter_var($comment['author_email'], FILTER_VALIDATE_EMAIL)): ?>
                <br><a href="mailto:<?= h(str_replace('%40', '@', rawurlencode($comment['author_email']))) ?>"><?= h($comment['author_email']) ?></a>
              <?php elseif ($comment['author_email'] !== ''): ?>
                <br><?= h($comment['author_email']) ?>
              <?php endif; ?>
            </td>
            <td>
              <?php if (!empty($comment['article_public'])): ?>
                <a href="<?= h(articlePublicPath(['id' => (int)$comment['article_id'], 'slug' => (string)($comment['article_slug'] ?? ''), 'blog_id' => $comment['blog_id']])) ?>">
                  <?= h((string)$comment['article_title_display']) ?>
                </a>
              <?php else: ?>
                <?= h((string)$comment['article_title_display']) ?>
                <span class="field-help" id="comment-unavailable-<?= $commentId ?>">Článek není veřejně dostupný. <?= $comment['approval'] === 'blocked' ? 'Komentář nelze schválit.' : 'Schválený komentář se nyní nezobrazuje.' ?></span>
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
                <input type="hidden" name="expected_status" value="<?= h($comment['normalized_status']) ?>">
                <fieldset class="admin-inline-fieldset">
                  <legend class="sr-only">Trvalé smazání komentáře od <?= h((string)$comment['author_name']) ?></legend>
                  <p id="<?= h($deleteReviewId) ?>" class="field-help field-help--flush">Odstraní text, údaje autora a stav moderace; článek zůstane zachovaný. Akci nelze vrátit.</p>
                  <label for="<?= h($deleteConfirmId) ?>" class="admin-checkbox-label">
                    <input type="checkbox" id="<?= h($deleteConfirmId) ?>" name="<?= h($deleteConfirmField) ?>" autocomplete="off" value="1" required aria-required="true"<?= adminFieldAttributes($deleteConfirmField, $deleteErrorFields, [], [$deleteReviewId], $deleteFieldErrorId) ?>>
                    Potvrzuji trvalé smazání komentáře č. <?= $commentId ?>.
                  </label>
                  <?php adminRenderFieldError($deleteConfirmField, $deleteErrorFields, [], 'Před trvalým smazáním potvrďte, že jste zkontrolovali komentář a nevratnost akce.', $deleteFieldErrorId); ?>
                  <button type="submit" class="btn btn-danger">Smazat trvale<span class="sr-only">: komentář č. <?= $commentId ?> od <?= h($comment['author_name']) ?></span></button>
                </fieldset>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="table-note"><a href="#bulk-form">Zpět k hromadným akcím</a></div>
  <?= renderPager($pagination['page'], $pagination['totalPages'], $listPath . '&', 'Stránkování moderace komentářů') ?>

  <script nonce="<?= cspNonce() ?>">
  (() => {
      const checkAll = document.getElementById('check-all');
      const deleteConfirmation = document.getElementById('confirm-comment-bulk-delete');
      document.getElementById('comment-check-all-control').hidden = false;
      const checkboxes = Array.from(document.querySelectorAll('input[form="bulk-form"][name="ids[]"]'));
      const actionButtons = Array.from(document.querySelectorAll('#bulk-form .bulk-action-btn'));
      const status = document.querySelector('[data-selection-status="comments"]');

      const updateBulkUi = () => {
          deleteConfirmation.checked = false;
          const selected = checkboxes.filter((checkbox) => checkbox.checked);
          const selectedCount = selected.length;
          const blocked = selected.filter((checkbox) => checkbox.dataset.approval === 'blocked').length;
          const canApprove = !blocked && selected.some((checkbox) => checkbox.dataset.approval === 'available');
          if (status) {
              status.textContent = 'Počet vybraných komentářů: ' + selectedCount + '.'
                  + (blocked ? ' Schválení brání komentáře u neveřejných článků. Počet: ' + blocked + '.' : '');
          }
          actionButtons.forEach((button) => {
              button.disabled = selectedCount === 0 || (button.value === 'approve' && !canApprove);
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
              document.getElementById('confirm-comment-delete-' + checkbox.value).checked = false;
          });
      });
      updateBulkUi();
  })();
  </script>
<?php endif; ?>

<?php adminFooter(); ?>
