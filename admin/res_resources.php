<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/../lib/reservation_booking_validation.php';
requireCapability('bookings_manage', 'Přístup odepřen. Pro správu zdrojů rezervací nemáte potřebné oprávnění.');
requireModuleEnabled('reservations');

$pdo = db_connect();
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$statusFilter = in_array($_GET['status'] ?? '', ['all', 'active', 'inactive'], true)
    ? (string)$_GET['status']
    : 'all';

$where = [];
$params = [];

if ($q !== '') {
    $where[] = "(r.name LIKE ? ESCAPE '!' OR r.slug LIKE ? ESCAPE '!' OR r.description LIKE ? ESCAPE '!' OR c.name LIKE ? ESCAPE '!' OR l.name LIKE ? ESCAPE '!' OR l.address LIKE ? ESCAPE '!')";
    for ($i = 0; $i < 6; $i++) {
        $params[] = siteSearchLikePattern($q);
    }
}

if ($statusFilter === 'active') {
    $where[] = 'r.is_active = 1';
} elseif ($statusFilter === 'inactive') {
    $where[] = 'r.is_active = 0';
}

$whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare(
    "SELECT r.id, r.name, r.slug, r.slot_mode, r.capacity, r.is_active, r.description,
            c.name AS category_name,
            GROUP_CONCAT(DISTINCT l.name ORDER BY l.name SEPARATOR ', ') AS location_names,
            (SELECT COUNT(*) FROM cms_res_resource_locations rl2 WHERE rl2.resource_id = r.id) AS location_count,
            (SELECT COUNT(*) FROM cms_res_hours h WHERE h.resource_id = r.id) AS hours_count,
            (SELECT COUNT(*) FROM cms_res_slots s WHERE s.resource_id = r.id) AS slot_count,
            (SELECT COUNT(*) FROM cms_res_blocked bl WHERE bl.resource_id = r.id) AS blocked_count
     FROM cms_res_resources r
     LEFT JOIN cms_res_categories c ON c.id = r.category_id
     LEFT JOIN cms_res_resource_locations rl ON rl.resource_id = r.id
     LEFT JOIN cms_res_locations l ON l.id = rl.location_id
     {$whereSql}
     GROUP BY r.id, r.name, r.slug, r.slot_mode, r.capacity, r.is_active, r.description, c.name
     ORDER BY r.is_active DESC, r.name"
);
$stmt->execute($params);
$resources = $stmt->fetchAll();
$openByResource = $resources === [] ? [] : reservationResourceOpenBookings($pdo);

$slotModeLabels = [
    'slots' => 'Předdefinované sloty',
    'range' => 'Časový rozsah',
    'duration' => 'Pevná délka',
];

$deleteError = is_string($_GET['delete_error'] ?? null) ? $_GET['delete_error'] : '';
$deleteConfirmError = in_array($deleteError, ['confirm_required', 'changed'], true);
$deleteErrorId = inputInt('get', 'delete_error_id');
$errorMessage = $deleteConfirmError
    ? 'Zdroj rezervací nejde smazat bez potvrzení kontroly dopadu. U pole Potvrzení smazání je konkrétní nápověda.'
    : '';
if ($deleteError === 'changed') {
    $errorMessage = 'Zdroj nebo jeho otevřené rezervace se změnily. Nic se nesmazalo. Před potvrzením znovu zkontrolujte aktuální dopad.';
}
$successMessage = !$deleteConfirmError && ($_GET['deleted'] ?? '') === '1'
    ? 'Zdroj rezervací byl smazán.'
    : '';

adminHeader('Zdroje rezervací');
?>
<?php if ($successMessage !== ''): ?><p class="success" role="status"><?= h($successMessage) ?></p><?php endif; ?>
<?php if ($errorMessage !== ''): ?><p id="res-resource-form-error" class="error" role="alert" aria-atomic="true"><?= h($errorMessage) ?></p><?php endif; ?>

<p class="button-row button-row--start admin-stack-sm">
  <a href="res_resource_form.php" class="btn">+ Přidat zdroj</a>
  <a href="res_categories.php" class="btn">Kategorie zdrojů rezervací</a>
  <a href="res_locations.php" class="btn">Lokality rezervací</a>
</p>

<form method="get" aria-labelledby="resource-filter-title">
  <fieldset class="button-row button-row--baseline admin-stack-sm">
    <legend class="sr-only" id="resource-filter-title">Filtrovat zdroje rezervací</legend>
  <div>
    <label for="q">Hledat</label>
    <input type="search" id="q" name="q" value="<?= h($q) ?>" placeholder="Název, slug, kategorie nebo místo">
  </div>
  <div>
    <label for="status">Stav</label>
    <select id="status" name="status" class="admin-input-auto">
      <option value="all"<?= $statusFilter === 'all' ? ' selected' : '' ?>>Vše</option>
      <option value="active"<?= $statusFilter === 'active' ? ' selected' : '' ?>>Aktivní</option>
      <option value="inactive"<?= $statusFilter === 'inactive' ? ' selected' : '' ?>>Neaktivní</option>
    </select>
  </div>
  <button type="submit" class="btn">Použít filtr</button>
  <?php if ($q !== '' || $statusFilter !== 'all'): ?>
    <a href="res_resources.php" class="btn">Zrušit filtr</a>
  <?php endif; ?>
  </fieldset>
</form>

<?php if ($resources === []): ?>
  <p>
    <?php if ($q !== '' || $statusFilter !== 'all'): ?>
      Pro zvolený filtr tu teď nejsou žádné zdroje rezervací.
    <?php else: ?>
      Zatím tu nejsou žádné zdroje rezervací. <a href="res_resource_form.php">Přidat první zdroj</a>.
    <?php endif; ?>
  </p>
<?php else: ?>
  <div class="table-responsive" tabindex="0" role="region" aria-labelledby="resources-caption">
  <table>
    <caption id="resources-caption">Přehled zdrojů rezervací</caption>
    <thead>
      <tr>
        <th scope="col">Název</th>
        <th scope="col">Režim</th>
        <th scope="col">Kapacita</th>
        <th scope="col">Otevřené rezervace</th>
        <th scope="col">Stav</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($resources as $resource): ?>
      <?php
        $resourceId = (int)$resource['id'];
        $openBookings = $openByResource[$resourceId] ?? [];
        $pendingCount = count(array_filter($openBookings, static fn (string $entry): bool => str_starts_with($entry, 'pending:')));
        $deleteReview = reservationResourceDeleteReview($resourceId, (string)$resource['name'], $openBookings);
        $publicPath = reservationResourcePublicPath($resource);
        $deleteConfirmField = 'confirm_res_resource_delete_' . $resourceId;
        $deleteConfirmId = 'confirm-res-resource-delete-' . $resourceId;
        $deleteReviewId = 'res-resource-delete-review-' . $resourceId;
        $deleteFieldErrorId = 'confirm-res-resource-delete-' . $resourceId . '-error';
        $deleteHasError = $deleteConfirmError && $deleteErrorId === $resourceId;
        $deleteErrorFields = $deleteHasError ? [$deleteConfirmField] : [];
        ?>
      <tr>
        <td>
          <strong><?= h((string)$resource['name']) ?></strong>
          <br><small><?= h((string)$resource['slug']) ?></small>
          <?php if (!empty($resource['category_name'])): ?>
            <br><small>Kategorie: <?= h((string)$resource['category_name']) ?></small>
          <?php endif; ?>
          <?php if (!empty($resource['location_names'])): ?>
            <br><small>Místa: <?= h((string)$resource['location_names']) ?></small>
          <?php endif; ?>
          <?php if (!empty($resource['description'])): ?>
            <br><small class="table-meta"><?= h(mb_strimwidth((string)$resource['description'], 0, 110, '…', 'UTF-8')) ?></small>
          <?php endif; ?>
        </td>
        <td><?= h((string)($slotModeLabels[$resource['slot_mode']] ?? $resource['slot_mode'])) ?></td>
        <td><?= (int)$resource['capacity'] ?></td>
        <td>
          Aktivní: <strong><?= count($openBookings) ?></strong>
          <br><small>Čekající: <?= $pendingCount ?></small>
        </td>
        <td><?= (int)$resource['is_active'] === 1 ? 'Aktivní' : 'Neaktivní' ?></td>
        <td class="actions">
          <a href="res_resource_form.php?id=<?= $resourceId ?>" class="btn">Upravit<span class="sr-only"> zdroj <?= h((string)$resource['name']) ?></span></a>
          <?php if ((int)$resource['is_active'] === 1): ?>
            <a href="<?= h($publicPath) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<?= newWindowLinkSrOnlySuffix() ?></a>
          <?php endif; ?>
          <form action="res_resource_delete.php" method="post"
                class="admin-inline-form"
                novalidate<?= $deleteHasError ? ' aria-describedby="res-resource-form-error"' : '' ?>>
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= $resourceId ?>">
            <input type="hidden" name="resource_review_<?= $resourceId ?>" value="<?= h($deleteReview) ?>">
            <fieldset class="admin-inline-fieldset">
              <legend class="sr-only">Smazání rezervačního zdroje <?= h((string)$resource['name']) ?></legend>
              <p id="<?= h($deleteReviewId) ?>" class="field-help field-help--flush">
                Smazání zruší pouze čekající a potvrzené rezervace, které ještě neskončily, včetně probíhajících. Odstraní také dostupnost zdroje. Počty:
                rezervace ke zrušení <?= count($openBookings) ?>,
                vazby na místa <?= (int)$resource['location_count'] ?>,
                pravidla otevírací doby <?= (int)$resource['hours_count'] ?>,
                sloty <?= (int)$resource['slot_count'] ?>,
                blokované dny <?= (int)$resource['blocked_count'] ?>.
                Historické rezervace zůstanou v přehledu. Zákazníkům se automaticky neodešle e-mail.
              </p>
              <label for="<?= h($deleteConfirmId) ?>" class="admin-checkbox-label">
                <input
                  type="checkbox"
                  id="<?= h($deleteConfirmId) ?>"
                  name="<?= h($deleteConfirmField) ?>"
                  value="1"
                  required
                  aria-required="true"<?= adminFieldAttributes($deleteConfirmField, $deleteErrorFields, [], [$deleteReviewId], $deleteFieldErrorId) ?>>
                Potvrzuji smazání tohoto rezervačního zdroje.
              </label>
              <?php adminRenderFieldError($deleteConfirmField, $deleteErrorFields, [], 'Před smazáním zdroje potvrďte, že jste zkontrolovali budoucí rezervace, dostupnost a veřejnou stránku zdroje.', $deleteFieldErrorId); ?>
              <button type="submit" class="btn btn-danger"
                      data-confirm="Smazat zdroj, zrušit jeho otevřené rezervace a odstranit dostupnost?">Smazat<span class="sr-only"> zdroj <?= h((string)$resource['name']) ?></span></button>
            </fieldset>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>

<?php adminFooter(); ?>
