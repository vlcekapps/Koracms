<?php
require_once __DIR__ . '/layout.php';
requireLogin(BASE_URL . '/admin/login.php');

if (!canAccessReviewQueue()) {
    adminForbidden('Přístup odepřen. Fronta ke schválení je dostupná jen rolím se schvalovacím oprávněním.');
}

$pdo = db_connect();
$sources = pendingReviewSources();
$summaryItems = pendingReviewSummary($pdo);
$labels = ['all' => 'Vše', 'content' => 'Obsah webu', 'comments' => 'Komentáře', 'reservations' => 'Rezervace'];
$categories = array_unique(array_column($sources, 'category'));
$scope = is_string($_GET['scope'] ?? null) ? trim($_GET['scope']) : 'all';
if (!in_array($scope, $categories, true)) {
    $scope = 'all';
}
$type = is_string($_GET['type'] ?? null) ? $_GET['type'] : '';
if ($scope !== 'content' || ($sources[$type]['category'] ?? '') !== 'content') {
    $type = '';
}
$counts = array_fill_keys(array_keys($labels), 0);
$keys = [];
foreach ($summaryItems as $item) {
    $counts['all'] += $item['count'];
    $counts[$item['category']] += $item['count'];
    $keys[$item['category']][] = $item['key'];
}

$rows = [];
$pagers = [];
$redirectPath = BASE_URL . '/admin/review_queue.php';
foreach ($categories as $category) {
    if ($scope !== 'all' && $scope !== $category) {
        continue;
    }
    $total = $counts[$category];
    $selected = $keys[$category] ?? [];
    if ($type !== '') {
        $selected = [$type];
        $total = array_column($summaryItems, 'count', 'key')[$type] ?? 0;
    }
    $pagination = paginateArray($total, 20, $scope === 'all' ? 1 : null);
    $rows[$category] = $total > 0 ? pendingReviewRows($pdo, $category, $selected, $pagination['offset'], $pagination['perPage']) : [];
    $path = appendUrlQuery(BASE_URL . '/admin/review_queue.php', ['scope' => $category, 'type' => $type]);
    if ($scope !== 'all') {
        $redirectPath = appendUrlQuery($path, ['strana' => $pagination['page'] > 1 ? $pagination['page'] : null]);
    }
    $pagers[$category] = renderPager($pagination['page'], $pagination['totalPages'], $path . '&', 'Stránkování: ' . ($sources[$type]['label'] ?? $labels[$category]));
}

$contentRows = $rows['content'] ?? [];
$commentRows = $rows['comments'] ?? [];
$reservationRows = $rows['reservations'] ?? [];

adminHeader('Ke schválení', $counts['all']);
?>

<p>Na jednom místě najdete obsah, komentáře i rezervace, které čekají na vaši reakci.</p>

<nav aria-labelledby="review-queue-filter-heading" class="button-row admin-stack-sm">
  <h2 id="review-queue-filter-heading" class="sr-only">Filtr fronty ke schválení</h2>
  <?php foreach ($labels as $key => $label): ?>
    <?php if ($key !== 'all' && !in_array($key, $categories, true)) {
        continue;
    } ?>
    <a href="<?= $key === 'all' ? 'review_queue.php' : 'review_queue.php?scope=' . h($key) ?>"<?= $scope === $key && $type === '' ? ' aria-current="page"' : '' ?>>
      <?= h($label) ?> (<?= $counts[$key] ?>)
    </a>
  <?php endforeach; ?>
</nav>

<?php if ($summaryItems !== []): ?>
<section aria-labelledby="queue-summary-heading" class="admin-stack-md">
  <h2 id="queue-summary-heading">Rychlý přehled</h2>
  <div class="admin-summary-grid">
    <?php foreach ($summaryItems as $summaryItem): ?>
      <section class="admin-summary-card">
        <h3 class="admin-summary-card__heading"><?= h($summaryItem['label']) ?></h3>
        <p class="admin-summary-card__value"><?= (int)$summaryItem['count'] ?></p>
        <p class="admin-copy--flush"><a href="<?= h($summaryItem['url']) ?>"<?= $type === $summaryItem['key'] ? ' aria-current="page"' : '' ?>>Přejít do seznamu<span class="sr-only">: <?= h($summaryItem['label']) ?></span> <span aria-hidden="true">→</span></a></p>
      </section>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if (isset($rows['content'])): ?>
  <section aria-labelledby="queue-content-heading" class="admin-fieldset-spaced">
    <h2 id="queue-content-heading">Obsah čekající na schválení<?= $type !== '' ? ': ' . h($sources[$type]['label']) : '' ?></h2>
    <?php if ($type !== ''): ?>
      <p><a href="review_queue.php?scope=content">Zrušit filtr typu obsahu</a></p>
    <?php endif; ?>
    <?php if ($contentRows === []): ?>
      <p>Zatím nic ke schválení.</p>
    <?php else: ?>
      <div class="table-responsive" tabindex="0" role="region" aria-labelledby="queue-content-caption">
        <table>
          <caption id="queue-content-caption">Čekající obsah</caption>
          <thead>
            <tr>
              <th scope="col">Sekce</th>
              <th scope="col">Název</th>
              <th scope="col">Upřesnění</th>
              <th scope="col">Vytvořeno</th>
              <th scope="col">Akce</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($contentRows as $row): ?>
              <tr>
                <td><?= h($row['module_label']) ?></td>
                <th scope="row"><?= h($row['title']) ?></th>
                <td><?= $row['meta'] !== '' ? h($row['meta']) : '<em>Bez doplňujících informací</em>' ?></td>
                <td>
                  <?php if ($row['date'] !== ''): ?>
                    <time datetime="<?= h(str_replace(' ', 'T', (string)$row['date'])) ?>"><?= formatCzechDate((string)$row['date']) ?></time>
                  <?php else: ?>
                    –
                  <?php endif; ?>
                </td>
                <td class="actions">
                  <?php $context = $row['module_label'] . ', ' . $row['title'] . ', č. ' . (int)$row['id']; ?>
                  <a href="<?= h($row['edit_url']) ?>" class="btn"><?= $row['approval_module'] === 'recipes' ? 'Zkontrolovat a zveřejnit' : 'Upravit' ?><span class="sr-only">: <?= h($context) ?></span></a>
                  <?php if ($row['approval_module'] !== 'recipes'): ?>
                    <form action="approve.php" method="post" class="admin-inline-form" data-submit-once>
                      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                      <input type="hidden" name="module" value="<?= h($row['approval_module']) ?>">
                      <?php if ($row['approval_module'] === 'faq'): ?>
                        <input type="hidden" name="faq_review" value="<?= h($row['faq_review']) ?>">
                      <?php endif; ?>
                      <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                      <input type="hidden" name="redirect" value="<?= h($redirectPath) ?>">
                      <fieldset class="admin-inline-fieldset">
                        <legend class="sr-only">Schválení položky</legend>
                        <button type="submit" class="btn btn-success">Schválit<span class="sr-only">: <?= h($context) ?></span></button>
                      </fieldset>
                    </form>
                  <?php endif; ?>
                  <a href="<?= h($row['manage_url']) ?>">Otevřít seznam<span class="sr-only">: <?= h($row['module_label']) ?></span></a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?= $pagers['content'] ?>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if (isset($rows['comments'])): ?>
  <section aria-labelledby="queue-comments-heading" class="admin-fieldset-spaced">
    <h2 id="queue-comments-heading">Komentáře čekající na moderaci</h2>
    <?php if ($commentRows === []): ?>
      <p>Zatím nic ke schválení.</p>
    <?php else: ?>
      <div class="table-responsive" tabindex="0" role="region" aria-labelledby="queue-comments-caption">
        <table>
          <caption id="queue-comments-caption">Čekající komentáře</caption>
          <thead>
            <tr>
              <th scope="col">Autor</th>
              <th scope="col">Článek</th>
              <th scope="col">Komentář</th>
              <th scope="col">Datum</th>
              <th scope="col">Akce</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($commentRows as $commentRow): ?>
              <tr>
                <td>
                  <strong><?= h((string)$commentRow['author_name']) ?></strong>
                </td>
                <td>
                  <a href="<?= h(articlePublicPath(['id' => $commentRow['article_id'], 'slug' => $commentRow['article_slug'], 'blog_slug' => $commentRow['blog_slug']])) ?>" target="_blank" rel="noopener noreferrer">
                    <?= h($commentRow['article_title']) ?><?= newWindowLinkSrOnlySuffix() ?>
                  </a>
                </td>
                <td><div class="table-cell--prewrap"><?= h($commentRow['content']) ?></div></td>
                <td><time datetime="<?= h(str_replace(' ', 'T', (string)$commentRow['created_at'])) ?>"><?= formatCzechDate((string)$commentRow['created_at']) ?></time></td>
                <td class="actions">
                  <form action="comment_action.php" method="post" class="admin-inline-form">
                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                    <input type="hidden" name="id" value="<?= (int)$commentRow['id'] ?>">
                    <input type="hidden" name="expected_status" value="pending">
                    <input type="hidden" name="redirect" value="<?= h($redirectPath) ?>">
                    <fieldset class="admin-inline-fieldset">
                      <legend class="sr-only">Moderace komentáře</legend>
                      <?php foreach (['approve' => 'Schválit', 'spam' => 'Spam', 'trash' => 'Koš'] as $actionKey => $actionLabel): ?>
                        <button type="submit" name="action" value="<?= h($actionKey) ?>" class="btn<?= $actionKey === 'trash' ? ' btn-danger' : '' ?>"><?= h($actionLabel) ?><span class="sr-only">: komentář č. <?= (int)$commentRow['id'] ?> od <?= h($commentRow['author_name']) ?></span></button>
                      <?php endforeach; ?>
                    </fieldset>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?= $pagers['comments'] ?>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if (isset($rows['reservations'])): ?>
  <section aria-labelledby="queue-reservations-heading" class="admin-fieldset-spaced">
    <h2 id="queue-reservations-heading">Rezervace čekající na schválení</h2>
    <?php if ($reservationRows === []): ?>
      <p>Zatím nic ke schválení.</p>
    <?php else: ?>
      <div class="table-responsive" tabindex="0" role="region" aria-labelledby="queue-reservations-caption">
        <table>
          <caption id="queue-reservations-caption">Čekající rezervace</caption>
          <thead>
            <tr>
              <th scope="col">Zdroj</th>
              <th scope="col">Uživatel</th>
              <th scope="col">Termín</th>
              <th scope="col">Počet osob</th>
              <th scope="col">Akce</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($reservationRows as $reservationRow): ?>
              <tr>
                <td><?= h((string)($reservationRow['resource_name'] ?? '–')) ?></td>
                <td><?= h((string)($reservationRow['customer_name'] ?? '–')) ?></td>
                <td>
                  <time datetime="<?= h((string)$reservationRow['booking_date']) ?>"><?= h((string)$reservationRow['booking_date']) ?></time>
                  <br><small><?= h((string)$reservationRow['start_time']) ?> – <?= h((string)$reservationRow['end_time']) ?></small>
                </td>
                <td><?= (int)$reservationRow['party_size'] ?></td>
                <td class="actions">
                  <a href="res_booking_detail.php?id=<?= (int)$reservationRow['id'] ?>&amp;redirect=<?= rawurlencode($redirectPath) ?>" class="btn">Zkontrolovat a rozhodnout<span class="sr-only">: rezervace č. <?= (int)$reservationRow['id'] ?>, <?= h((string)$reservationRow['resource_name']) ?>, <?= h($reservationRow['booking_date']) ?></span></a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?= $pagers['reservations'] ?>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($rows === []): ?>
  <p>Zatím tu není nic, co by vyžadovalo vaši akci.</p>
<?php endif; ?>

<?php adminFooter(); ?>
