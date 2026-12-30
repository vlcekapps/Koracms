<?php
require_once __DIR__ . '/layout.php';
requireLogin(BASE_URL . '/admin/login.php');
requireModuleEnabled('news');

$pdo = db_connect();
$deleteError = is_string($_GET['delete_error'] ?? null) ? trim($_GET['delete_error']) : '';
$deleteErrorId = inputInt('get', 'delete_error_id');
$deleteErrorMessage = match ($deleteError) {
    'confirm_required' => 'Novinka nebyla smazána. Potvrďte přesun vybrané novinky do Koše.',
    'invalid' => 'Novinka už není dostupná nebo k ní nemáte oprávnění. Nebyla provedena nová změna.',
    'save' => 'Novinku se nepodařilo přesunout do Koše. Zkontrolujte její stav a případně akci zopakujte.',
    default => '',
};
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$statusFilter = is_string($_GET['status'] ?? null) ? trim($_GET['status']) : 'all';
$allowedStatusFilters = ['all', 'draft', 'pending', 'published', 'scheduled', 'expired'];
if (!in_array($statusFilter, $allowedStatusFilters, true)) {
    $statusFilter = 'all';
}

$perPage = 25;
$whereParts = ['n.deleted_at IS NULL'];
$params = [];

if (canManageOwnNewsOnly()) {
    $whereParts[] = 'n.author_id = ?';
    $params[] = currentUserId();
}

if ($q !== '') {
    $whereParts[] = "(n.title LIKE ? ESCAPE '!' OR n.content LIKE ? ESCAPE '!')";
    $like = siteSearchLikePattern($q);
    $params[] = $like;
    $params[] = $like;
}

$visibility = newsPublicVisibilitySql('n');
$expired = 'n.unpublish_at IS NOT NULL AND n.unpublish_at <= NOW()';
if ($statusFilter === 'published') {
    $whereParts[] = $visibility;
} elseif ($statusFilter === 'scheduled') {
    $whereParts[] = "n.status = 'published' AND n.publish_at > NOW() AND NOT ({$expired})";
} elseif ($statusFilter === 'expired') {
    $whereParts[] = "n.status = 'published' AND {$expired}";
} elseif ($statusFilter !== 'all') {
    $whereParts[] = "COALESCE(n.status, 'published') = ?";
    $params[] = $statusFilter;
}

$whereSql = 'WHERE ' . implode(' AND ', $whereParts);
$pagination = paginate(
    $pdo,
    "SELECT COUNT(*) FROM cms_news n {$whereSql}",
    $params,
    $perPage
);
['totalPages' => $pages, 'page' => $page, 'offset' => $offset] = $pagination;

$stmt = $pdo->prepare(
    "SELECT n.id, n.title, n.slug, n.content, n.publish_at, n.unpublish_at,
            CASE WHEN {$visibility} THEN " . contentPublicationDateSql('n') . " ELSE n.created_at END AS created_at,
            ({$visibility}) AS publicly_visible, ({$expired}) AS expired, COALESCE(n.status, 'published') AS status,
            COALESCE(NULLIF(u.nickname,''), NULLIF(TRIM(CONCAT(u.first_name,' ',u.last_name)),''), u.email) AS author_name
     FROM cms_news n
     LEFT JOIN cms_users u ON u.id = n.author_id
     {$whereSql}
     ORDER BY created_at DESC, n.id DESC
     LIMIT ? OFFSET ?"
);
$stmt->execute(array_merge($params, [$perPage, $offset]));
$items = array_map(
    static fn (array $item): array => hydrateNewsPresentation($item),
    $stmt->fetchAll()
);

$canApproveNews = currentUserHasCapability('news_approve');
$listQuery = array_filter([
    'q' => $q !== '' ? $q : null,
    'status' => $statusFilter !== 'all' ? $statusFilter : null,
    'strana' => $page > 1 ? $page : null,
], static fn ($value): bool => $value !== null);
$currentListUrl = BASE_URL . '/admin/news.php' . ($listQuery !== [] ? '?' . http_build_query($listQuery) : '');
$pagerQuery = $listQuery;
unset($pagerQuery['strana']);
$pagerBaseUrl = '?' . ($pagerQuery !== [] ? http_build_query($pagerQuery) . '&' : '');

adminHeader('Novinky');
?>
<?php if (($_GET['clone_error'] ?? '') === '1'): ?><p class="error" role="alert">Kopii se nepodařilo vytvořit. Zkontrolujte dostupnost novinky a své oprávnění.</p><?php endif; ?>
<?php if ($deleteErrorMessage !== ''): ?><p id="news-delete-error" class="error" role="alert" aria-atomic="true"><?= h($deleteErrorMessage) ?></p><?php endif; ?>
<?php if (($_GET['msg'] ?? '') === 'deleted'): ?><p class="success" role="status">Novinka byla přesunuta do Koše.</p><?php endif; ?>
<p><a href="news_form.php" class="btn">+ Přidat novinku</a></p>

<form method="get" class="admin-stack-sm">
  <fieldset class="admin-filter-fieldset button-row button-row--baseline">
    <legend class="sr-only">Filtrování novinek</legend>
  <div>
    <label for="q" class="visually-hidden">Hledat v novinkách</label>
    <input type="search" id="q" name="q" placeholder="Hledat v novinkách…" value="<?= h($q) ?>" class="admin-search-input">
  </div>
  <div>
    <label for="status">Stav</label>
    <select id="status" name="status">
      <option value="all"<?= $statusFilter === 'all' ? ' selected' : '' ?>>Vše</option>
      <option value="draft"<?= $statusFilter === 'draft' ? ' selected' : '' ?>>Koncepty</option>
      <option value="published"<?= $statusFilter === 'published' ? ' selected' : '' ?>>Veřejné</option>
      <option value="scheduled"<?= $statusFilter === 'scheduled' ? ' selected' : '' ?>>Naplánované</option>
      <option value="expired"<?= $statusFilter === 'expired' ? ' selected' : '' ?>>Po skončení publikace</option>
      <option value="pending"<?= $statusFilter === 'pending' ? ' selected' : '' ?>>Čekající</option>
    </select>
  </div>
  <button type="submit" class="btn">Použít filtr</button>
  <?php if ($q !== '' || $statusFilter !== 'all'): ?>
    <a href="news.php" class="btn">Zrušit filtr</a>
  <?php endif; ?>
  </fieldset>
</form>

<?php if (empty($items)): ?>
  <p>
    <?php if ($q !== '' || $statusFilter !== 'all'): ?>
      Pro zvolený filtr tu teď nejsou žádné novinky.
    <?php else: ?>
      Zatím tu nejsou žádné novinky. <a href="news_form.php">Přidat první novinku</a>.
    <?php endif; ?>
  </p>
<?php else: ?>
  <?= bulkActions('news', $currentListUrl, 'Hromadné akce s novinkami', 'novinka', $canApproveNews) ?>
  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="news-table-caption">
  <table>
    <caption id="news-table-caption">Přehled novinek</caption>
    <thead>
      <tr>
        <th scope="col"><label for="check-all" class="sr-only">Vybrat vše</label><input type="checkbox" id="check-all"></th>
        <th scope="col">Titulek</th>
        <th scope="col">Autor</th>
        <th scope="col">Datum</th>
        <th scope="col">Stav</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($items as $item): ?>
      <tr<?= $item['status'] === 'pending' ? ' class="table-row--pending"' : '' ?>>
        <td><label for="news-select-<?= (int)$item['id'] ?>" class="sr-only">Vybrat <?= h((string)$item['title']) ?></label><input type="checkbox" id="news-select-<?= (int)$item['id'] ?>" name="ids[]" value="<?= (int)$item['id'] ?>" form="bulk-form"></td>
        <td>
          <strong><?= h((string)$item['title']) ?></strong><br>
          <small class="table-meta">/news/<?= h((string)$item['slug']) ?></small>
          <?php if ($item['excerpt'] !== ''): ?>
            <br><small class="table-meta"><?= h((string)$item['excerpt']) ?></small>
          <?php endif; ?>
          <?php if (!empty($item['unpublish_at']) && !$item['expired'] && $item['status'] === 'published'): ?>
            <br><small class="table-meta">Skryje se: <?= h(formatCzechDate((string)$item['unpublish_at'])) ?></small>
          <?php endif; ?>
        </td>
        <td><?= $item['author_name'] ? h((string)$item['author_name']) : '<em>–</em>' ?></td>
        <td><?= h(formatCzechDate((string)$item['created_at'])) ?></td>
        <td>
          <?php if ($item['status'] === 'pending'): ?>
            <strong class="status-badge status-badge--pending">Čeká na schválení</strong>
          <?php elseif ($item['status'] === 'draft'): ?>
            Koncept
          <?php elseif ($item['expired']): ?>
            Po skončení publikace: <?= h(formatCzechDate((string)$item['unpublish_at'])) ?>
          <?php elseif (!$item['publicly_visible']): ?>
            Naplánováno: <?= h(formatCzechDate((string)$item['publish_at'])) ?>
          <?php else: ?>
            Publikováno
          <?php endif; ?>
        </td>
        <td class="actions">
          <a href="news_form.php?id=<?= (int)$item['id'] ?>">Upravit<span class="sr-only">: <?= h((string)$item['title']) ?></span></a>
          <?php if ($item['publicly_visible']): ?>
            <a href="<?= h(newsPublicPath($item)) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<span class="sr-only">: <?= h((string)$item['title']) ?></span><?= newWindowLinkSrOnlySuffix() ?></a>
          <?php endif; ?>
          <?php if ($item['status'] === 'pending' && $canApproveNews): ?>
            <form action="approve.php" method="post">
              <fieldset><legend class="sr-only">Schválení novinky</legend>
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="module" value="news">
              <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
              <input type="hidden" name="redirect" value="<?= h($currentListUrl) ?>">
              <button type="submit" class="btn btn-success">Schválit<span class="sr-only">: <?= h((string)$item['title']) ?></span></button>
              </fieldset>
            </form>
          <?php endif; ?>
          <form action="news_clone.php" method="post">
            <fieldset><legend class="sr-only">Kopie novinky</legend>
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
            <button type="submit" class="btn" data-confirm="Vytvořit kopii novinky?">Duplikovat<span class="sr-only">: <?= h((string)$item['title']) ?></span></button>
            </fieldset>
          </form>
          <form action="news_delete.php" method="post">
            <fieldset>
              <legend class="sr-only">Přesun novinky do Koše: <?= h((string)$item['title']) ?></legend>
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
            <?php $confirmField = 'confirm_news_delete_' . (int)$item['id'];
        $confirmErrors = $deleteError === 'confirm_required' && $deleteErrorId === (int)$item['id'] ? [$confirmField] : []; ?>
            <label for="<?= h($confirmField) ?>"><input type="checkbox" id="<?= h($confirmField) ?>" name="<?= h($confirmField) ?>" value="1"<?= adminFieldAttributes($confirmField, $confirmErrors) ?>> Potvrzuji přesun novinky „<?= h((string)$item['title']) ?>“ do Koše</label>
            <?php adminRenderFieldError($confirmField, $confirmErrors, [], 'Nejprve potvrďte přesun této novinky do Koše.'); ?>
            <button type="submit" class="btn btn-danger">Přesunout do Koše<span class="sr-only">: <?= h((string)$item['title']) ?></span></button>
            </fieldset>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?= renderPager($page, $pages, $pagerBaseUrl, 'Stránkování novinek', 'Novější stránka', 'Starší stránka') ?>
  <?= bulkCheckboxJs() ?>
<?php endif; ?>

<?php adminFooter(); ?>
