<?php
require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu objednávkových poptávek nemáte potřebné oprávnění.');
requireModuleEnabled('food');

requireHttpMethods(['GET', 'HEAD']);
sendNoStoreNoIndexHeaders();
$pdo = db_connect();
$filter = static fn (string $key): string => is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
$q = $filter('q');
$requestedStatus = $filter('status');
$statusLabels = foodOrderStatusLabels();
$statusFilter = array_key_exists($requestedStatus, $statusLabels) ? $requestedStatus : 'all';
$requestedFulfillment = $filter('fulfillment');
$fulfillmentDefinitions = foodOrderFulfillmentDefinitions();
$fulfillmentFilter = array_key_exists($requestedFulfillment, $fulfillmentDefinitions)
    ? $requestedFulfillment
    : 'all';

$whereParts = ['1=1'];
$params = [];
if ($q !== '') {
    $whereParts[] = "(o.reference_code LIKE ? ESCAPE '!' OR o.card_title LIKE ? ESCAPE '!' OR o.customer_name LIKE ? ESCAPE '!' OR o.customer_email LIKE ? ESCAPE '!' OR o.customer_phone LIKE ? ESCAPE '!')";
    for ($i = 0; $i < 5; $i++) {
        $params[] = siteSearchLikePattern($q);
    }
}
if ($statusFilter !== 'all') {
    $whereParts[] = 'o.status = ?';
    $params[] = $statusFilter;
}
if ($fulfillmentFilter !== 'all') {
    $whereParts[] = 'o.fulfillment_type = ?';
    $params[] = $fulfillmentFilter;
}

$whereSql = implode(' AND ', $whereParts);
$pagination = paginate($pdo, 'SELECT COUNT(*) FROM cms_food_orders o WHERE ' . $whereSql, $params, 25);
$pagerQuery = http_build_query(['q' => $q, 'status' => $statusFilter, 'fulfillment' => $fulfillmentFilter]);
$stmt = $pdo->prepare(
    "SELECT o.id, o.card_id, o.card_title, o.reference_code, o.customer_name, o.customer_email,
            o.customer_phone, o.fulfillment_type, o.requested_at, o.status,
            o.total_amount, o.price_currency, o.created_at, c.slug AS card_slug
     FROM cms_food_orders o
     LEFT JOIN cms_food_cards c ON c.id = o.card_id AND " . foodCardPublicVisibilitySql('c') . "
     WHERE {$whereSql}
     ORDER BY o.created_at DESC, o.id DESC
     LIMIT ? OFFSET ?"
);
$stmt->execute(array_merge($params, [$pagination['perPage'], $pagination['offset']]));
$orders = $stmt->fetchAll();

adminHeader('Objednávkové poptávky z lístků');
?>

<p class="button-row button-row--start">
  <a href="food.php"><span aria-hidden="true">&larr;</span> Zpět na lístky</a>
</p>

<form method="get" class="admin-stack-sm">
  <fieldset class="button-row button-row--baseline">
    <legend>Filtrovat poptávky</legend>
  <div>
    <label for="q">Hledat v poptávkách</label>
    <input type="search" id="q" name="q" placeholder="Hledat podle kódu, lístku nebo zákazníka"
           value="<?= h($q) ?>" class="admin-search-input">
  </div>
  <div>
    <label for="status">Stav</label>
    <select id="status" name="status">
      <option value="all"<?= $statusFilter === 'all' ? ' selected' : '' ?>>Vše</option>
      <?php foreach ($statusLabels as $statusKey => $statusLabel): ?>
        <option value="<?= h($statusKey) ?>"<?= $statusFilter === $statusKey ? ' selected' : '' ?>><?= h($statusLabel) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label for="fulfillment">Převzetí</label>
    <select id="fulfillment" name="fulfillment">
      <option value="all"<?= $fulfillmentFilter === 'all' ? ' selected' : '' ?>>Vše</option>
      <?php foreach ($fulfillmentDefinitions as $fulfillmentKey => $fulfillmentLabel): ?>
        <option value="<?= h($fulfillmentKey) ?>"<?= $fulfillmentFilter === $fulfillmentKey ? ' selected' : '' ?>><?= h($fulfillmentLabel) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <button type="submit" class="btn">Použít filtr</button>
  <?php if ($q !== '' || $statusFilter !== 'all' || $fulfillmentFilter !== 'all'): ?>
    <a href="food_orders.php" class="btn">Zrušit filtr</a>
  <?php endif; ?>
  </fieldset>
</form>

<?php if ($orders === []): ?>
  <p>Pro zvolený filtr tu nejsou žádné objednávkové poptávky.</p>
<?php else: ?>
  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="food-orders-table-caption">
  <table>
    <caption id="food-orders-table-caption">Přehled objednávkových poptávek z jídelních a nápojových lístků</caption>
    <thead>
      <tr>
        <th scope="col">Referenční kód</th>
        <th scope="col">Lístek</th>
        <th scope="col">Zákazník</th>
        <th scope="col">Převzetí</th>
        <th scope="col">Stav</th>
        <th scope="col">Součet</th>
        <th scope="col">Vytvořeno</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($orders as $order): ?>
        <tr>
          <td><strong><?= h((string)$order['reference_code']) ?></strong></td>
          <td>
            <?= h((string)$order['card_title']) ?>
            <?php if (trim((string)($order['card_slug'] ?? '')) !== ''): ?>
              <br><a class="table-meta" href="<?= h(foodCardPublicPath(['slug' => (string)$order['card_slug']])) ?>" target="_blank" rel="noopener noreferrer">Zobrazit lístek<span class="sr-only">: <?= h((string)$order['card_title']) ?></span><?= newWindowLinkSrOnlySuffix() ?></a>
            <?php endif; ?>
          </td>
          <td>
            <?= h((string)$order['customer_name']) ?>
            <br><small class="table-meta"><?= h((string)$order['customer_email']) ?></small>
            <br><small class="table-meta"><?= h((string)$order['customer_phone']) ?></small>
          </td>
          <td>
            <?= h(foodOrderFulfillmentLabel((string)($order['fulfillment_type'] ?? '')) ?: 'Neuvedeno') ?>
            <?php if (!empty($order['requested_at'])): ?>
              <br><small class="table-meta"><?= h(formatCzechDateTime((string)$order['requested_at'])) ?></small>
            <?php endif; ?>
          </td>
          <td><?= h(foodOrderStatusLabel((string)$order['status'])) ?></td>
          <td><?= h(foodPriceLabel($order['total_amount'] !== null ? (string)$order['total_amount'] : null, (string)$order['price_currency'])) ?></td>
          <td><?= h(formatCzechDateTime((string)$order['created_at'])) ?></td>
          <td class="actions">
            <a class="btn" href="food_order.php?id=<?= (int)$order['id'] ?>">Detail<span class="sr-only">: <?= h((string)$order['reference_code']) ?></span></a>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?= renderPager($pagination['page'], $pagination['totalPages'], '?' . $pagerQuery . '&', 'Stránkování objednávkových poptávek') ?>
<?php endif; ?>

<?php adminFooter(); ?>
