<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/../lib/reservation_booking_validation.php';
requireCapability('bookings_manage', 'Přístup odepřen. Pro správu rezervací nemáte potřebné oprávnění.');
requireModuleEnabled('reservations');

$pdo = db_connect();
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$filterResource = inputInt('get', 'resource_id');
$filterStatus = in_array($_GET['status'] ?? '', ['pending', 'confirmed', 'cancelled', 'rejected', 'completed', 'no_show'], true)
    ? (string)$_GET['status']
    : '';
$filterReminder = in_array($_GET['reminder'] ?? '', ['sent', 'waiting', 'failed', 'off', 'inactive'], true)
    ? (string)$_GET['reminder']
    : '';
$dateErrors = [];
$filterDate = static function (string $field) use (&$dateErrors): string {
    $value = $_GET[$field] ?? '';
    if (!is_string($value) || ($value !== '' && (reservationBookingDate($value) === null || $value < '1000-01-01'))) {
        $dateErrors[$field] = 'Zadejte platné datum.';
        return '';
    }
    return $value;
};
$dateFrom = $filterDate('date_from');
$dateTo = $filterDate('date_to');
if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    $dateErrors['date_to'] = 'Datum do nesmí být dříve než datum od.';
}

$statusSql = reservationEffectiveStatusSql();
$reminderSql = reservationReminderStateSql();
$where = $dateErrors === [] ? [] : ['1 = 0'];
$params = [];

if ($q !== '') {
    $where[] = "(r.name LIKE ? ESCAPE '!' OR b.guest_name LIKE ? ESCAPE '!' OR b.guest_email LIKE ? ESCAPE '!' OR b.guest_phone LIKE ? ESCAPE '!' OR b.notes LIKE ? ESCAPE '!' OR b.admin_note LIKE ? ESCAPE '!' OR CONCAT_WS(' ', u.first_name, u.last_name) LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!')";
    for ($i = 0; $i < 8; $i++) {
        $params[] = siteSearchLikePattern($q);
    }
}

if ($filterResource !== null) {
    $where[] = 'b.resource_id = ?';
    $params[] = $filterResource;
}

if ($filterStatus !== '') {
    $where[] = "({$statusSql}) = ?";
    $params[] = $filterStatus;
}

if ($filterReminder !== '') {
    $where[] = "({$reminderSql}) = ?";
    $params[] = $filterReminder;
}

if ($dateFrom !== '') {
    $where[] = 'b.booking_date >= ?';
    $params[] = $dateFrom;
}

if ($dateTo !== '') {
    $where[] = 'b.booking_date <= ?';
    $params[] = $dateTo;
}

$defaultFilter = ($dateErrors === [] && $q === '' && $filterStatus === '' && $filterReminder === '' && $dateFrom === '' && $dateTo === '' && $filterResource === null);
$hiddenSql = "({$statusSql}) IN ('cancelled','rejected') AND b.booking_date < DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
if ($defaultFilter) {
    $where[] = "NOT ({$hiddenSql})";
}

$whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

$perPage = 20;
$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM cms_res_bookings b
     LEFT JOIN cms_res_resources r ON r.id = b.resource_id
     LEFT JOIN cms_users u ON u.id = b.user_id
     {$whereSql}"
);
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = max(1, min($pages, (int)($_GET['strana'] ?? 1)));
$offset = ($page - 1) * $perPage;

$rowsStmt = $pdo->prepare(
    "SELECT b.*, r.name AS resource_name, r.slug AS resource_slug, r.is_active AS resource_active,
            {$reminderSql} AS reminder_state, {$statusSql} AS effective_status,
            COALESCE(NULLIF(TRIM(CONCAT(u.first_name,' ',u.last_name)), ''), u.email) AS user_name
     FROM cms_res_bookings b
     LEFT JOIN cms_res_resources r ON r.id = b.resource_id
     LEFT JOIN cms_users u ON u.id = b.user_id
     {$whereSql}
     ORDER BY b.booking_date DESC, b.start_time DESC, b.id DESC
     LIMIT ? OFFSET ?"
);
$rowsParams = $params;
$rowsParams[] = $perPage;
$rowsParams[] = $offset;
$rowsStmt->execute($rowsParams);
$bookings = $rowsStmt->fetchAll();

$resources = $pdo->query(
    "SELECT id, name, slug FROM cms_res_resources ORDER BY is_active DESC, name"
)->fetchAll();

$statusLabels = reservationBookingStatusLabels();

$filterParams = array_filter([
    'q' => $q,
    'resource_id' => $filterResource,
    'status' => $filterStatus,
    'reminder' => $filterReminder,
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
], static fn ($value): bool => $value !== '' && $value !== null);
$paginationParams = $filterParams;
$listRedirect = BASE_URL . '/admin/res_bookings.php';
$currentRedirect = $listRedirect . ($paginationParams !== [] ? '?' . http_build_query($paginationParams + ['strana' => $page]) : ($page > 1 ? '?strana=' . $page : ''));
$filterBaseQuery = $filterParams !== [] ? http_build_query($filterParams) : '';

adminHeader('Rezervace');
?>
<?php if ($dateErrors !== []): ?>
  <p class="error" role="alert" aria-atomic="true">Opravte datum ve filtru rezervací. <?= h(implode(' ', array_unique($dateErrors))) ?></p>
<?php elseif (isset($_GET['ok'])): ?>
  <p class="success" role="status">Rezervace byla úspěšně aktualizována.</p>
<?php endif; ?>
<p class="button-row res-bookings-toolbar">
  <a href="res_booking_add.php" class="btn">+ Přidat rezervaci</a>
  <a href="res_resources.php" class="btn">Zdroje rezervací</a>
</p>

<form method="get" aria-labelledby="filter-heading" class="res-bookings-filter">
  <fieldset class="admin-fieldset-card">
    <legend id="filter-heading">Filtrovat rezervace</legend>
    <div class="res-bookings-filter-row">
      <div>
        <label for="q">Hledat</label>
        <input type="search" id="q" name="q" value="<?= h($q) ?>" placeholder="Jméno, e-mail, zdroj nebo poznámka">
      </div>
      <div>
        <label for="resource_id">Zdroj</label>
        <select id="resource_id" name="resource_id" class="res-bookings-filter-select">
          <option value="">– Všechny –</option>
          <?php foreach ($resources as $resource): ?>
            <option value="<?= (int)$resource['id'] ?>"<?= $filterResource === (int)$resource['id'] ? ' selected' : '' ?>><?= h((string)$resource['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="status">Stav</label>
        <select id="status" name="status" class="res-bookings-filter-select">
          <option value="">– Všechny –</option>
          <?php foreach ($statusLabels as $statusKey => $statusLabel): ?>
            <option value="<?= h($statusKey) ?>"<?= $filterStatus === $statusKey ? ' selected' : '' ?>><?= h($statusLabel) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="reminder">Připomínka</label>
        <select id="reminder" name="reminder" class="res-bookings-filter-select">
          <option value="">– Všechny –</option>
          <option value="sent"<?= $filterReminder === 'sent' ? ' selected' : '' ?>>Odeslána</option>
          <option value="waiting"<?= $filterReminder === 'waiting' ? ' selected' : '' ?>>Čeká</option>
          <option value="failed"<?= $filterReminder === 'failed' ? ' selected' : '' ?>>Odeslání selhalo</option>
          <option value="off"<?= $filterReminder === 'off' ? ' selected' : '' ?>>Vypnuto</option>
          <option value="inactive"<?= $filterReminder === 'inactive' ? ' selected' : '' ?>>Neplánuje se</option>
        </select>
      </div>
      <div>
        <label for="date_from">Datum od</label>
        <input type="date" id="date_from" name="date_from" value="<?= h($dateFrom) ?>" class="res-bookings-filter-select"<?= isset($dateErrors['date_from']) ? ' aria-invalid="true" aria-describedby="date_from-error"' : '' ?>>
        <?php if (isset($dateErrors['date_from'])): ?>
          <p id="date_from-error" class="field-error"><?= h($dateErrors['date_from']) ?></p>
        <?php endif; ?>
      </div>
      <div>
        <label for="date_to">Datum do</label>
        <input type="date" id="date_to" name="date_to" value="<?= h($dateTo) ?>" class="res-bookings-filter-select"<?= isset($dateErrors['date_to']) ? ' aria-invalid="true" aria-describedby="date_to-error"' : '' ?>>
        <?php if (isset($dateErrors['date_to'])): ?>
          <p id="date_to-error" class="field-error"><?= h($dateErrors['date_to']) ?></p>
        <?php endif; ?>
      </div>
      <div>
        <button type="submit" class="btn">Použít filtr</button>
        <?php if (!$defaultFilter): ?>
          <a href="res_bookings.php" class="btn">Zrušit filtr</a>
        <?php endif; ?>
      </div>
    </div>
  </fieldset>
</form>

<?php if ($defaultFilter):
    $hiddenCount = (int)$pdo->query(
        "SELECT COUNT(*) FROM cms_res_bookings b WHERE {$hiddenSql}"
    )->fetchColumn();
    if ($hiddenCount > 0): ?>
  <p class="res-bookings-hidden-note">
    (<?= $hiddenCount ?> starších zrušených nebo zamítnutých rezervací je skryto. Pro zobrazení všech použijte filtr.)
  </p>
<?php endif; endif; ?>

<?php if ($dateErrors !== []): ?>
  <p><a href="#<?= h((string)array_key_first($dateErrors)) ?>">Přejít na datum k opravě</a></p>
<?php elseif ($bookings === []): ?>
  <p><?= $filterParams !== [] ? 'Pro zvolený filtr tu teď nejsou žádné rezervace.' : 'Zatím tu nejsou žádné rezervace.' ?></p>
<?php else: ?>
  <div class="table-responsive" tabindex="0" role="region" aria-labelledby="bookings-caption">
  <table>
    <caption id="bookings-caption">Přehled rezervací (celkem <?= $total ?>)</caption>
    <thead>
      <tr>
        <th scope="col">ID</th>
        <th scope="col">Zdroj</th>
        <th scope="col">Zákazník</th>
        <th scope="col">Termín</th>
        <th scope="col">Počet osob</th>
        <th scope="col">Stav</th>
        <th scope="col">Připomínka</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($bookings as $booking): ?>
      <?php
      $customerLabel = trim((string)($booking['user_name'] ?? ''));
        if ($customerLabel === '') {
            $customerLabel = trim((string)($booking['guest_name'] ?? ''));
        }
        if ($customerLabel === '') {
            $customerLabel = '–';
        }

        $resourcePublicPath = '';
        if (!empty($booking['resource_active']) && !empty($booking['resource_slug'])) {
            $resourcePublicPath = reservationResourcePublicPath($booking);
        }

        $detailHref = 'res_booking_detail.php?id=' . (int)$booking['id'];
        $detailHref .= '&redirect=' . rawurlencode($currentRedirect);
        $statusKey = (string)$booking['effective_status'];
        $reminderLabel = reservationReminderLabel($booking);
        ?>
      <tr>
        <td><?= (int)$booking['id'] ?></td>
        <td>
          <?= h((string)($booking['resource_name'] ?? '–')) ?>
          <?php if ($resourcePublicPath !== ''): ?>
            <br><small><a href="<?= h($resourcePublicPath) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<?= newWindowLinkSrOnlySuffix() ?></a></small>
          <?php endif; ?>
        </td>
        <td><?= h($customerLabel) ?></td>
        <td>
          <time datetime="<?= h((string)$booking['booking_date']) ?>"><?= h((string)$booking['booking_date']) ?></time>
          <br><small><?= h((string)$booking['start_time']) ?> – <?= h((string)$booking['end_time']) ?></small>
        </td>
        <td><?= (int)$booking['party_size'] ?></td>
        <td>
          <strong class="res-booking-status--<?= h($statusKey) ?>">
            <?= h((string)($statusLabels[$statusKey] ?? $statusKey)) ?>
          </strong>
          <?php if ($statusKey !== $booking['status']): ?>
            <br><small>Po termínu, čeká na zápis cronem.</small>
          <?php endif; ?>
        </td>
        <td><?= h($reminderLabel) ?></td>
        <td class="actions">
          <a href="<?= h($detailHref) ?>" class="btn"><span class="sr-only">Rezervace #<?= (int)$booking['id'] ?>: </span><?= $statusKey === 'pending' ? 'Zkontrolovat a rozhodnout' : 'Zobrazit detail' ?></a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>

  <?php if ($pages > 1): ?>
  <nav aria-labelledby="reservation-bookings-pager-heading">
    <h2 id="reservation-bookings-pager-heading" class="sr-only">Stránkování rezervací</h2>
    <ul class="res-bookings-pager-list">
      <?php if ($page > 1): ?>
        <li><a href="?<?= h($filterBaseQuery !== '' ? $filterBaseQuery . '&' : '') ?>strana=<?= $page - 1 ?>" rel="prev"><span aria-hidden="true">‹</span> Předchozí stránka</a></li>
      <?php endif; ?>
      <?php for ($p = 1; $p <= $pages; $p++): ?>
        <li>
          <?php if ($p === $page): ?>
            <span aria-current="page"><strong><?= $p ?></strong></span>
          <?php else: ?>
            <a href="?<?= h($filterBaseQuery !== '' ? $filterBaseQuery . '&' : '') ?>strana=<?= $p ?>"><?= $p ?></a>
          <?php endif; ?>
        </li>
      <?php endfor; ?>
      <?php if ($page < $pages): ?>
        <li><a href="?<?= h($filterBaseQuery !== '' ? $filterBaseQuery . '&' : '') ?>strana=<?= $page + 1 ?>" rel="next">Další stránka <span aria-hidden="true">›</span></a></li>
      <?php endif; ?>
    </ul>
  </nav>
  <?php endif; ?>
<?php endif; ?>

<?php adminFooter(); ?>
