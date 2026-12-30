<?php
require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu jídelních lístků nemáte potřebné oprávnění.');
requireModuleEnabled('food');

$pdo = db_connect();
$deleteError = is_string($_GET['delete_error'] ?? null) ? trim($_GET['delete_error']) : '';
$deleteErrorId = inputInt('get', 'delete_error_id');
$deleteErrorMessage = match ($deleteError) {
    'confirm_required' => 'Lístek nebyl smazán. Potvrďte přesun vybraného lístku do Koše.',
    'invalid' => 'Lístek už není dostupný. Nebyla provedena nová změna.',
    'save' => 'Lístek se nepodařilo přesunout do Koše. Zkontrolujte jeho stav a případně akci zopakujte.',
    default => '',
};
$search = siteSearchInput($_GET['q'] ?? '', true);
$q = $search['query'];
$statusFilter = is_string($_GET['status'] ?? null) ? trim($_GET['status']) : 'all';
$typeFilter = is_string($_GET['type'] ?? null) ? trim($_GET['type']) : 'all';
$scopeFilter = is_string($_GET['scope'] ?? null) ? trim($_GET['scope']) : 'all';
$allowedStatusFilters = ['all', 'pending', 'published', 'hidden'];
if (!in_array($statusFilter, $allowedStatusFilters, true)) {
    $statusFilter = 'all';
}
$allowedTypeFilters = ['all', 'food', 'beverage'];
if (!in_array($typeFilter, $allowedTypeFilters, true)) {
    $typeFilter = 'all';
}
$allowedScopeFilters = ['all', 'current', 'upcoming', 'archive'];
if (!in_array($scopeFilter, $allowedScopeFilters, true)) {
    $scopeFilter = 'all';
}

$whereParts = ['c.deleted_at IS NULL'];
$params = [];

if ($search['error'] !== '') {
    $whereParts[] = '1 = 0';
} elseif ($q !== '') {
    $match = foodStructuredFilterExistsSql([], 'c', '', $q);
    $whereParts[] = "(c.slug LIKE ? ESCAPE '!' OR " . $match['sql'] . ')';
    $params = array_merge([siteSearchLikePattern($q)], $match['params']);
}

if ($statusFilter === 'pending') {
    $whereParts[] = "COALESCE(c.status,'published') = 'pending'";
} elseif ($statusFilter === 'published') {
    $whereParts[] = "COALESCE(c.status,'published') = 'published' AND c.is_published = 1";
} elseif ($statusFilter === 'hidden') {
    $whereParts[] = "COALESCE(c.status,'published') = 'published' AND c.is_published = 0";
}
if ($typeFilter !== 'all') {
    $whereParts[] = 'c.type = ?';
    $params[] = $typeFilter;
}
if ($scopeFilter !== 'all') {
    $whereParts[] = '(' . foodCardScopeVisibilitySql($scopeFilter, 'c') . ')';
}

$whereSql = 'WHERE ' . implode(' AND ', $whereParts);
$stateOrderSql = "CASE
    WHEN c.valid_from IS NOT NULL AND c.valid_from > CURDATE() THEN 1
    WHEN c.valid_to IS NOT NULL AND c.valid_to < CURDATE() THEN 2
    ELSE 0
  END";

$stmt = $pdo->prepare(
    "SELECT c.id, c.type, c.title, c.slug, c.description, c.valid_from, c.valid_to, c.is_current,
            c.is_published, COALESCE(c.status,'published') AS status, c.created_at, c.updated_at,
            COALESCE(NULLIF(TRIM(u.nickname),''), NULLIF(TRIM(CONCAT_WS(' ',u.first_name,u.last_name)),'')) AS author_name
     FROM cms_food_cards c
     LEFT JOIN cms_users u ON u.id = c.author_id
     {$whereSql}
     ORDER BY c.type,
              {$stateOrderSql},
              c.is_current DESC,
              CASE WHEN c.valid_from IS NOT NULL AND c.valid_from > CURDATE() THEN c.valid_from END ASC,
              CASE WHEN c.valid_to IS NOT NULL AND c.valid_to < CURDATE() THEN c.valid_to END DESC,
              COALESCE(c.valid_from, c.created_at) DESC,
              c.id DESC"
);
$stmt->execute($params);
$items = array_map(
    static fn (array $item): array => hydrateFoodCardPresentation($item),
    $stmt->fetchAll()
);

$canApprove = currentUserHasCapability('content_approve_shared');

$currentListUrl = appendUrlQuery(BASE_URL . '/admin/food.php', [
    'q' => $q,
    'status' => $statusFilter !== 'all' ? $statusFilter : null,
    'type' => $typeFilter !== 'all' ? $typeFilter : null,
    'scope' => $scopeFilter !== 'all' ? $scopeFilter : null,
]);

adminHeader('Jídelní a nápojový lístek');
?>
<?php if ($deleteErrorMessage !== ''): ?><p id="food-delete-error" class="error" role="alert" aria-atomic="true"><?= h($deleteErrorMessage) ?></p><?php endif; ?>
<?php if (($_GET['msg'] ?? '') === 'deleted'): ?><p class="success" role="status">Lístek byl přesunut do Koše.</p><?php endif; ?>
<p class="button-row button-row--start admin-stack-sm">
  <a href="food_form.php?type=food" class="btn">+ Nový jídelní lístek</a>
  <a href="food_form.php?type=beverage" class="btn">+ Nový nápojový lístek</a>
  <a href="food_orders.php" class="btn">Objednávkové poptávky</a>
</p>

<form method="get">
  <fieldset class="admin-filter-fieldset button-row button-row--baseline admin-stack-sm">
    <legend class="sr-only">Filtrování jídelních a nápojových lístků</legend>
  <div>
    <label for="q">Hledat v lístcích a položkách</label>
    <input type="search" id="q" name="q" maxlength="200" value="<?= h($q) ?>" class="admin-search-input"<?= $search['error'] !== '' ? ' aria-invalid="true" aria-describedby="food-search-error"' : '' ?>>
    <?php if ($search['error'] !== ''): ?>
      <p class="error" role="alert" id="food-search-error"><?= h($search['error']) ?></p>
    <?php endif; ?>
  </div>
  <div>
    <label for="status">Stav</label>
    <select id="status" name="status">
      <option value="all"<?= $statusFilter === 'all' ? ' selected' : '' ?>>Vše</option>
      <option value="published"<?= $statusFilter === 'published' ? ' selected' : '' ?>>Publikováno</option>
      <option value="pending"<?= $statusFilter === 'pending' ? ' selected' : '' ?>>Čekající</option>
      <option value="hidden"<?= $statusFilter === 'hidden' ? ' selected' : '' ?>>Skryté</option>
    </select>
  </div>
  <div>
    <label for="type">Typ</label>
    <select id="type" name="type">
      <option value="all"<?= $typeFilter === 'all' ? ' selected' : '' ?>>Vše</option>
      <option value="food"<?= $typeFilter === 'food' ? ' selected' : '' ?>>Jídelní lístky</option>
      <option value="beverage"<?= $typeFilter === 'beverage' ? ' selected' : '' ?>>Nápojové lístky</option>
    </select>
  </div>
  <div>
    <label for="scope">Platnost</label>
    <select id="scope" name="scope">
      <option value="all"<?= $scopeFilter === 'all' ? ' selected' : '' ?>>Vše</option>
      <option value="current"<?= $scopeFilter === 'current' ? ' selected' : '' ?>>Platí nyní</option>
      <option value="upcoming"<?= $scopeFilter === 'upcoming' ? ' selected' : '' ?>>Připravujeme</option>
      <option value="archive"<?= $scopeFilter === 'archive' ? ' selected' : '' ?>>Archivní</option>
    </select>
  </div>
  <button type="submit" class="btn">Použít filtr</button>
  <?php if ($q !== '' || $statusFilter !== 'all' || $typeFilter !== 'all' || $scopeFilter !== 'all'): ?>
    <a href="food.php" class="btn">Zrušit filtr</a>
  <?php endif; ?>
  </fieldset>
</form>

<?php if ($search['error'] !== ''): ?>
  <?php adminFooter();
    return; ?>
<?php endif; ?>
<?php if (empty($items)): ?>
  <p role="status">
    <?php if ($q !== '' || $statusFilter !== 'all' || $typeFilter !== 'all' || $scopeFilter !== 'all'): ?>
      Pro zvolený filtr tu teď nejsou žádné jídelní ani nápojové lístky.
    <?php else: ?>
      Zatím tu nejsou žádné jídelní ani nápojové lístky.
      <a href="food_form.php?type=food">Přidat první jídelní lístek</a>.
    <?php endif; ?>
  </p>
<?php else: ?>
  <?= bulkActions('food', $currentListUrl, 'Hromadné akce s jídelníčky', 'položka') ?>
  <?php
    $groups = [];
    foreach ($items as $item) {
        $groups[$item['type']][] = $item;
    }
    $labels = ['food' => 'Jídelní lístky', 'beverage' => 'Nápojové lístky'];
    $captions = ['food' => 'Přehled jídelních lístků', 'beverage' => 'Přehled nápojových lístků'];
    foreach (['food', 'beverage'] as $type):
        if (!isset($groups[$type])) {
            continue;
        }
        $rows = $groups[$type];
        ?>
  <h2 class="admin-section-heading"><?= h($labels[$type]) ?></h2>
  <div class="table-responsive" role="region" aria-labelledby="food-list-<?= h($type) ?>" tabindex="0">
  <table>
    <caption id="food-list-<?= h($type) ?>"><?= h($captions[$type]) ?></caption>
    <thead>
      <tr>
        <th scope="col"><label for="check-all-<?= h($type) ?>" class="sr-only">Vybrat všechny <?= $type === 'food' ? 'jídelní' : 'nápojové' ?> lístky v této tabulce</label><input type="checkbox" id="check-all-<?= h($type) ?>" data-check-all="bulk-form"></th>
        <th scope="col">Název</th>
        <th scope="col">Platnost</th>
        <th scope="col">Autor</th>
        <th scope="col">Stav</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $card): ?>
      <?php
        $deleteConfirmField = 'confirm_food_delete_' . (int)$card['id'];
        $deleteReviewId = 'food-delete-review-' . (int)$card['id'];
        $deleteHasError = $deleteError === 'confirm_required' && $deleteErrorId === (int)$card['id'];
        $deleteErrorFields = $deleteHasError ? [$deleteConfirmField] : [];
        ?>
      <tr<?= $card['status'] === 'pending' ? ' class="table-row--pending"' : '' ?>>
        <td><label for="food-card-select-<?= h($type) ?>-<?= (int)$card['id'] ?>" class="sr-only">Vybrat <?= h((string)$card['title']) ?></label><input type="checkbox" id="food-card-select-<?= h($type) ?>-<?= (int)$card['id'] ?>" name="ids[]" value="<?= (int)$card['id'] ?>" form="bulk-form"></td>
        <th scope="row">
          <?php if ($card['is_current']): ?>
            <strong><span aria-hidden="true">★</span> <?= h((string)$card['title']) ?></strong>
          <?php else: ?>
            <?= h((string)$card['title']) ?>
          <?php endif; ?>
          <br><small class="table-meta">/food/card/<?= h((string)$card['slug']) ?></small>
          <?php if (!empty($card['description'])): ?>
            <br><small class="table-meta"><?= h((string)$card['description']) ?></small>
          <?php endif; ?>
        </th>
        <td>
          <strong><?= h((string)($card['state_label'] ?? 'Platí nyní')) ?></strong>
          <br><small class="table-meta"><?= h((string)($card['validity_label'] !== '' ? $card['validity_label'] : 'Bez omezení')) ?></small>
        </td>
        <td><?= h((string)($card['author_name'] ?? 'Neuveden')) ?></td>
        <td>
          <?php if ($card['status'] === 'pending'): ?>
            <strong class="status-badge status-badge--pending">Čeká na schválení</strong>
          <?php elseif ((int)$card['is_published'] === 1): ?>
            <?= $card['is_current'] ? '<strong class="status-badge status-badge--current">Aktuální</strong>' : 'Publikováno' ?>
          <?php else: ?>
            <strong>Skryto</strong>
          <?php endif; ?>
        </td>
        <td class="actions">
          <a href="food_form.php?id=<?= (int)$card['id'] ?>" class="btn">Upravit<span class="sr-only">: <?= h((string)$card['title']) ?></span></a>
          <a href="food_items.php?card=<?= (int)$card['id'] ?>" class="btn">Položky lístku<span class="sr-only">: <?= h((string)$card['title']) ?></span></a>
          <a href="revisions.php?type=food&amp;id=<?= (int)$card['id'] ?>" class="btn">Historie revizí<span class="sr-only">: <?= h((string)$card['title']) ?></span></a>
          <?php if ($card['is_publicly_visible']): ?>
            <a href="<?= h((string)$card['public_path']) ?>" class="btn" target="_blank" rel="noopener noreferrer">Zobrazit na webu<span class="sr-only">: <?= h((string)$card['title']) ?></span><?= newWindowLinkSrOnlySuffix() ?></a>
          <?php endif; ?>
          <?php if ($card['status'] === 'pending' && $canApprove): ?>
            <form action="approve.php" method="post">
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="module" value="food">
              <input type="hidden" name="id" value="<?= (int)$card['id'] ?>">
              <input type="hidden" name="redirect" value="<?= h($currentListUrl) ?>">
              <button type="submit" class="btn btn-success">Schválit<span class="sr-only">: <?= h((string)$card['title']) ?></span></button>
            </form>
          <?php endif; ?>
          <form action="food_delete.php" method="post" novalidate<?= $deleteHasError ? ' aria-describedby="food-delete-error"' : '' ?>>
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= (int)$card['id'] ?>">
            <fieldset class="admin-inline-fieldset">
              <legend class="sr-only">Smazání lístku <?= h((string)$card['title']) ?></legend>
              <p id="<?= h($deleteReviewId) ?>" class="field-help field-help--flush">Lístek přestane být veřejně dostupný. Položky a objednávkové poptávky zůstanou zachované pro obnovení z Koše.</p>
              <label for="<?= h($deleteConfirmField) ?>" class="admin-checkbox-label">
                <input type="checkbox" id="<?= h($deleteConfirmField) ?>" name="<?= h($deleteConfirmField) ?>" value="1" required aria-required="true"
                       <?= adminFieldAttributes($deleteConfirmField, $deleteErrorFields, [], [$deleteReviewId]) ?>>
                Potvrzuji přesun tohoto lístku do Koše.
              </label>
              <?php adminRenderFieldError($deleteConfirmField, $deleteErrorFields, [], 'Před smazáním znovu potvrďte přesun tohoto lístku do Koše.'); ?>
            <button type="submit" class="btn btn-danger"
                    data-confirm="Přesunout lístek &quot;<?= h((string)$card['title']) ?>&quot; do Koše?">Přesunout do Koše<span class="sr-only">: <?= h((string)$card['title']) ?></span></button>
            </fieldset>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endforeach; ?>
  <?= bulkCheckboxJs() ?>
<?php endif; ?>

<?php adminFooter(); ?>
