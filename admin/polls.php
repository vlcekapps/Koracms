<?php
require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu anket nemáte potřebné oprávnění.');
requireModuleEnabled('polls');

$pdo = db_connect();
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$statusFilter = is_string($_GET['status'] ?? null) ? trim($_GET['status']) : 'all';
$allowedStatusFilters = ['all', 'active', 'scheduled', 'closed'];
if (!in_array($statusFilter, $allowedStatusFilters, true)) {
    $statusFilter = 'all';
}

$perPage = 25;
$whereParts = ['p.deleted_at IS NULL'];
$params = [];

if ($q !== '') {
    $whereParts[] = "(p.question LIKE ? ESCAPE '!' OR p.description LIKE ? ESCAPE '!' OR p.slug LIKE ? ESCAPE '!')";
    $params = array_fill(0, 3, siteSearchLikePattern($q));
}

if ($statusFilter === 'active') {
    $whereParts[] = pollPublicVisibilitySql('p', 'active');
} elseif ($statusFilter === 'scheduled') {
    $whereParts[] = "COALESCE(p.status, 'active') = 'active' AND p.start_date > NOW() AND (p.end_date IS NULL OR p.end_date > NOW())";
} elseif ($statusFilter === 'closed') {
    $whereParts[] = pollPublicVisibilitySql('p', 'archive');
}

$whereSql = 'WHERE ' . implode(' AND ', $whereParts);
$pagination = paginate(
    $pdo,
    "SELECT COUNT(*) FROM cms_polls p {$whereSql}",
    $params,
    $perPage
);
['totalPages' => $pages, 'page' => $page, 'offset' => $offset] = $pagination;

$stmt = $pdo->prepare(
    "SELECT p.*,
            (SELECT COUNT(*) FROM cms_poll_votes WHERE poll_id = p.id) AS vote_count,
            (SELECT COUNT(DISTINCT ip_hash) FROM cms_poll_votes WHERE poll_id = p.id) AS voter_count
     FROM cms_polls p
     {$whereSql}
     ORDER BY COALESCE(p.start_date, p.created_at) DESC, p.id DESC
     LIMIT ? OFFSET ?"
);
$stmt->execute(array_merge($params, [$perPage, $offset]));
$polls = array_map(
    static fn (array $poll): array => hydratePollPresentation($poll),
    $stmt->fetchAll()
);

$listQuery = array_filter([
    'q' => $q !== '' ? $q : null,
    'status' => $statusFilter !== 'all' ? $statusFilter : null,
    'strana' => $page > 1 ? $page : null,
], static fn ($value): bool => $value !== null);
$currentListUrl = BASE_URL . '/admin/polls.php' . ($listQuery !== [] ? '?' . http_build_query($listQuery) : '');
$pagerQuery = array_filter([
    'q' => $q !== '' ? $q : null,
    'status' => $statusFilter !== 'all' ? $statusFilter : null,
], static fn ($value): bool => $value !== null);
$pagerBaseUrl = '?' . ($pagerQuery !== [] ? http_build_query($pagerQuery) . '&' : '');

adminHeader('Ankety');
?>
<p class="button-row button-row--start"><a href="polls_form.php?redirect=<?= urlencode($currentListUrl) ?>" class="btn">+ Nová anketa</a></p>

<form method="get">
  <fieldset class="admin-filter-fieldset button-row button-row--baseline admin-stack-sm">
    <legend class="sr-only">Filtrování anket</legend>
  <div>
    <label for="q">Hledat v anketách</label>
    <input type="search" id="q" name="q" placeholder="Hledat v anketách..." value="<?= h($q) ?>" class="admin-search-input">
  </div>
  <div>
    <label for="status">Stav</label>
    <select id="status" name="status">
      <option value="all"<?= $statusFilter === 'all' ? ' selected' : '' ?>>Vše</option>
      <option value="active"<?= $statusFilter === 'active' ? ' selected' : '' ?>>Aktivní</option>
      <option value="scheduled"<?= $statusFilter === 'scheduled' ? ' selected' : '' ?>>Naplánované</option>
      <option value="closed"<?= $statusFilter === 'closed' ? ' selected' : '' ?>>Uzavřené</option>
    </select>
  </div>
  <button type="submit" class="btn">Použít filtr</button>
  <?php if ($q !== '' || $statusFilter !== 'all'): ?>
    <a href="polls.php" class="btn">Zrušit filtr</a>
  <?php endif; ?>
  </fieldset>
</form>

<?php if (empty($polls)): ?>
  <p>
    <?php if ($q !== '' || $statusFilter !== 'all'): ?>
      Pro zvolený filtr tu teď nejsou žádné ankety.
    <?php else: ?>
      Zatím tu nejsou žádné ankety. <a href="polls_form.php?redirect=<?= urlencode($currentListUrl) ?>">Přidat první anketu</a>.
    <?php endif; ?>
  </p>
<?php else: ?>
  <?= bulkActions('polls', $currentListUrl, 'Hromadné akce s anketami', 'anketa', false) ?>
  <div class="table-responsive" tabindex="0" role="region" aria-labelledby="polls-table-caption">
  <table>
    <caption id="polls-table-caption">Přehled anket</caption>
    <thead>
      <tr>
        <th scope="col"><label for="check-all" class="sr-only">Vybrat vše</label><input type="checkbox" id="check-all"></th>
        <th scope="col">Otázka</th>
        <th scope="col">Stav</th>
        <th scope="col">Typ</th>
        <th scope="col">Viditelnost výsledků</th>
        <th scope="col">Hlasující</th>
        <th scope="col">Začátek</th>
        <th scope="col">Konec</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($polls as $poll): ?>
      <?php
        $state = (string)($poll['state'] ?? 'active');
        $stateBadgeClass = match ($state) {
            'closed' => 'status-badge--neutral',
            'scheduled' => 'status-badge--scheduled',
            default => 'status-badge--published',
        };
        ?>
      <tr<?= $state === 'scheduled' ? ' class="table-row--scheduled"' : '' ?>>
        <td><label for="poll-select-<?= (int)$poll['id'] ?>" class="sr-only">Vybrat <?= h((string)$poll['question']) ?></label><input type="checkbox" id="poll-select-<?= (int)$poll['id'] ?>" name="ids[]" value="<?= (int)$poll['id'] ?>" form="bulk-form"></td>
        <th scope="row" aria-labelledby="poll-question-<?= (int)$poll['id'] ?>">
          <strong id="poll-question-<?= (int)$poll['id'] ?>"><?= h((string)$poll['question']) ?></strong><br>
          <small class="table-meta"><?= h(pollPublicPath($poll)) ?></small>
          <?php if ($poll['excerpt'] !== ''): ?>
            <br><small class="table-meta"><?= h((string)$poll['excerpt']) ?></small>
          <?php endif; ?>
        </th>
        <td><strong class="status-badge <?= h($stateBadgeClass) ?>"><?= h((string)$poll['state_label']) ?></strong></td>
        <td><?= h((string)($poll['vote_mode_label'] ?? 'Jedna možnost')) ?></td>
        <td><?= h((string)($poll['results_visibility_label'] ?? 'Po hlasování')) ?></td>
        <td><?= (int)($poll['voter_count'] ?? $poll['vote_count'] ?? 0) ?></td>
        <td><?= !empty($poll['start_date']) ? h(formatCzechDate((string)$poll['start_date'])) : '–' ?></td>
        <td><?= !empty($poll['end_date']) ? h(formatCzechDate((string)$poll['end_date'])) : '–' ?></td>
        <td class="actions">
          <a href="polls_form.php?id=<?= (int)$poll['id'] ?>&amp;redirect=<?= urlencode($currentListUrl) ?>" class="btn">Upravit<span class="sr-only">: <?= h((string)$poll['question']) ?></span></a>
          <?php if ($state !== 'scheduled'): ?>
            <a href="<?= h(pollPublicPath($poll)) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<span class="sr-only">: <?= h((string)$poll['question']) ?></span><?= newWindowLinkSrOnlySuffix() ?></a>
          <?php endif; ?>
          <?php adminRenderTrashForm('poll', (int)$poll['id'], (string)$poll['question'], $currentListUrl); ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?= renderPager($page, $pages, $pagerBaseUrl, 'Stránkování anket', 'Novější stránka', 'Starší stránka') ?>
  <?= bulkCheckboxJs() ?>
<?php endif; ?>

<?php adminFooter(); ?>
