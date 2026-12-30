<?php
require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu podcastů nemáte potřebné oprávnění.');

requireModuleEnabled('podcast');
$pdo = db_connect();
$showId = inputInt('get', 'show_id');
if ($showId === null) {
    header('Location: podcast_shows.php');
    exit;
}

$showStmt = $pdo->prepare("SELECT * FROM cms_podcast_shows WHERE id = ? AND deleted_at IS NULL");
$showStmt->execute([$showId]);
$show = $showStmt->fetch() ?: null;
if (!$show) {
    header('Location: podcast_shows.php');
    exit;
}
$show = hydratePodcastShowPresentation($show);
$perPage = 20;

$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$statusFilter = is_string($_GET['status'] ?? null) ? trim($_GET['status']) : 'all';
$allowedStatusFilters = ['all', 'published', 'draft', 'pending', 'scheduled'];
if (!in_array($statusFilter, $allowedStatusFilters, true)) {
    $statusFilter = 'all';
}
$seasonRowsStmt = $pdo->prepare(
    "SELECT DISTINCT season_num FROM cms_podcasts
     WHERE show_id = ? AND deleted_at IS NULL AND season_num IS NOT NULL AND season_num > 0
     ORDER BY season_num DESC"
);
$seasonRowsStmt->execute([$showId]);
$seasons = array_map('intval', $seasonRowsStmt->fetchAll(PDO::FETCH_COLUMN));
$requestedSeason = inputInt('get', 'sezona');
$seasonFilter = $requestedSeason !== null && in_array($requestedSeason, $seasons, true) ? $requestedSeason : null;

$whereParts = ['p.deleted_at IS NULL', 'p.show_id = ?'];
$params = [$showId];

if ($q !== '') {
    $whereParts[] = '(p.title LIKE ? OR p.slug LIKE ? OR p.description LIKE ? OR p.duration LIKE ?)';
    for ($i = 0; $i < 4; $i++) {
        $params[] = '%' . $q . '%';
    }
}

if ($statusFilter === 'pending') {
    $whereParts[] = "COALESCE(p.status,'published') = 'pending'";
} elseif ($statusFilter === 'draft') {
    $whereParts[] = "COALESCE(p.status, 'published') = 'draft'";
} elseif ($statusFilter === 'published') {
    $whereParts[] = "COALESCE(p.status,'published') = 'published' AND (p.publish_at IS NULL OR p.publish_at <= NOW())";
} elseif ($statusFilter === 'scheduled') {
    $whereParts[] = "COALESCE(p.status,'published') = 'published' AND p.publish_at IS NOT NULL AND p.publish_at > NOW()";
}
if ($seasonFilter !== null) {
    $whereParts[] = 'p.season_num = ?';
    $params[] = $seasonFilter;
}

$whereSql = 'WHERE ' . implode(' AND ', $whereParts);
$pagination = paginate(
    $pdo,
    "SELECT COUNT(*)
     FROM cms_podcasts p
     INNER JOIN cms_podcast_shows s ON s.id = p.show_id
     {$whereSql}",
    $params,
    $perPage
);
['totalPages' => $pages, 'page' => $page, 'offset' => $offset, 'total' => $totalEpisodes] = $pagination;

$episodesStmt = $pdo->prepare(
    "SELECT p.*, s.slug AS show_slug, s.title AS show_title, s.status AS show_status, s.deleted_at AS show_deleted_at, s.is_published AS show_is_published
     FROM cms_podcasts p
     INNER JOIN cms_podcast_shows s ON s.id = p.show_id
     {$whereSql}
     ORDER BY COALESCE(p.episode_num, 0) DESC, " . contentPublicationDateSql('p') . " DESC, p.id DESC
     LIMIT ? OFFSET ?"
);
$episodesStmt->execute(array_merge($params, [$perPage, $offset]));
$episodes = array_map(
    static fn (array $episode): array => hydratePodcastEpisodePresentation($episode),
    $episodesStmt->fetchAll()
);

$canApprovePodcast = currentUserHasCapability('content_approve_shared');
$currentListUrl = BASE_URL . '/admin/podcast.php?show_id=' . (int)$showId;
$currentQuery = ['show_id' => $showId];
if ($q !== '') {
    $currentQuery['q'] = $q;
}
if ($statusFilter !== 'all') {
    $currentQuery['status'] = $statusFilter;
}
if ($seasonFilter !== null) {
    $currentQuery['sezona'] = $seasonFilter;
}
if ($page > 1) {
    $currentQuery['strana'] = $page;
}
$currentListUrl = BASE_URL . '/admin/podcast.php?' . http_build_query($currentQuery);
$pagerQuery = ['show_id' => $showId];
if ($q !== '') {
    $pagerQuery['q'] = $q;
}
if ($statusFilter !== 'all') {
    $pagerQuery['status'] = $statusFilter;
}
if ($seasonFilter !== null) {
    $pagerQuery['sezona'] = $seasonFilter;
}
$pagerHtml = renderPager($page, $pages, BASE_URL . '/admin/podcast.php?' . http_build_query($pagerQuery) . '&', 'Stránkování epizod podcastu v administraci');

adminHeader('Epizody podcastu: ' . (string)$show['title']);
?>
<?php if (isset($_GET['delete_error'])): ?>
  <p role="alert" class="error">Přesun do koše se nezdařil. Zkontrolujte aktuální údaje a potvrďte přesun znovu.</p>
<?php endif; ?>
<p>
  <a href="podcast_shows.php"><span aria-hidden="true">&larr;</span> Zpět na přehled podcastů</a>
  &nbsp;|&nbsp;
  <a href="podcast_show_form.php?id=<?= (int)$show['id'] ?>">Upravit podcast</a>
  &nbsp;|&nbsp;
  <a href="<?= h((string)$show['public_path']) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<?= newWindowLinkSrOnlySuffix() ?></a>
  &nbsp;|&nbsp;
  <a href="<?= h(BASE_URL . '/podcast/feed.php?slug=' . rawurlencode((string)$show['slug'])) ?>" target="_blank" rel="noopener noreferrer">RSS feed<?= newWindowLinkSrOnlySuffix() ?></a>
  &nbsp;|&nbsp;
  <a href="podcast_feed_health.php?show_id=<?= (int)$show['id'] ?>">Kontrola RSS feedu</a>
</p>

<p><a href="podcast_form.php?show_id=<?= (int)$showId ?>&amp;redirect=<?= rawurlencode($currentListUrl) ?>" class="btn">+ Přidat epizodu</a></p>

<form method="get" class="button-row button-row--baseline admin-stack-sm">
  <input type="hidden" name="show_id" value="<?= (int)$showId ?>">
  <div>
    <label for="q" class="visually-hidden">Hledat v epizodách</label>
    <input type="search" id="q" name="q" placeholder="Hledat v epizodách…"
           value="<?= h($q) ?>" class="admin-search-input">
  </div>
  <div>
    <label for="status">Stav</label>
    <select id="status" name="status">
      <option value="all"<?= $statusFilter === 'all' ? ' selected' : '' ?>>Vše</option>
      <option value="published"<?= $statusFilter === 'published' ? ' selected' : '' ?>>Publikované</option>
      <option value="draft"<?= $statusFilter === 'draft' ? ' selected' : '' ?>>Koncepty</option>
      <option value="scheduled"<?= $statusFilter === 'scheduled' ? ' selected' : '' ?>>Naplánované</option>
      <option value="pending"<?= $statusFilter === 'pending' ? ' selected' : '' ?>>Čekající</option>
    </select>
  </div>
  <?php if ($seasons !== []): ?>
    <div>
      <label for="sezona">Sezóna</label>
      <select id="sezona" name="sezona">
        <option value="">Všechny sezóny</option>
        <?php foreach ($seasons as $season): ?>
          <option value="<?= (int)$season ?>"<?= $seasonFilter === (int)$season ? ' selected' : '' ?>>Sezóna <?= (int)$season ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  <?php endif; ?>
  <button type="submit" class="btn">Použít filtr</button>
  <?php if ($q !== '' || $statusFilter !== 'all' || $seasonFilter !== null): ?>
    <a href="podcast.php?show_id=<?= (int)$showId ?>" class="btn">Zrušit filtr</a>
  <?php endif; ?>
</form>

<?php if (empty($episodes)): ?>
  <p>
    <?php if ($q !== '' || $statusFilter !== 'all' || $seasonFilter !== null): ?>
      Pro zvolený filtr tu teď nejsou žádné epizody.
    <?php else: ?>
      Zatím tu v tomto podcastu nejsou žádné epizody.
      <a href="podcast_form.php?show_id=<?= (int)$showId ?>">Přidat první epizodu</a>.
    <?php endif; ?>
  </p>
<?php else: ?>
  <p class="meta-row meta-row--tight"><?= $totalEpisodes ?> epizod</p>
  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="podcast-table-caption">
  <table>
    <caption id="podcast-table-caption">Přehled epizod podcastu</caption>
    <thead>
      <tr>
        <th scope="col">Epizoda</th>
        <th scope="col">Datum a délka</th>
        <th scope="col">Stav</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($episodes as $episode): ?>
      <tr<?= (string)$episode['status'] === 'pending' ? ' class="table-row--pending"' : '' ?>>
        <td>
          <?php if (!empty($episode['episode_num'])): ?>
            <strong>Epizoda <?= (int)$episode['episode_num'] ?></strong><br>
          <?php endif; ?>
          <strong><?= h((string)$episode['title']) ?></strong><br>
          <small class="table-meta"><?= h((string)$episode['public_path']) ?></small>
          <?php if ($episode['audio_unavailable']): ?>
            <br><strong>Místní nahrávka není dostupná.</strong>
          <?php endif; ?>
          <?php if ($episode['excerpt'] !== ''): ?>
            <br><small class="table-meta"><?= h((string)$episode['excerpt']) ?></small>
          <?php endif; ?>
        </td>
        <td>
          <?php if ((string)$episode['display_date'] !== ''): ?>
            <?= h(formatCzechDate((string)$episode['display_date'])) ?>
          <?php else: ?>
            –
          <?php endif; ?>
          <?php if (trim((string)($episode['duration'] ?? '')) !== ''): ?>
            <br><small class="table-meta"><?= h((string)$episode['duration']) ?></small>
          <?php endif; ?>
        </td>
        <td>
          <?php if ((string)$episode['status'] === 'pending'): ?>
            <strong class="status-badge status-badge--pending">Čeká na schválení</strong>
          <?php elseif ((string)$episode['status'] === 'draft'): ?>
            <strong>Koncept</strong>
          <?php elseif (!empty($episode['is_scheduled'])): ?>
            <strong>Naplánováno</strong>
          <?php else: ?>
            Publikováno
          <?php endif; ?>
        </td>
        <td class="actions">
          <a href="podcast_form.php?id=<?= (int)$episode['id'] ?>&amp;show_id=<?= (int)$showId ?>&amp;redirect=<?= rawurlencode($currentListUrl) ?>" class="btn">Upravit</a>
          <?php if ((string)$episode['status'] === 'published' && empty($episode['is_scheduled']) && !empty($show['is_public'])): ?>
            <a href="<?= h((string)$episode['public_path']) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<?= newWindowLinkSrOnlySuffix() ?></a>
          <?php endif; ?>
          <?php if ((string)$episode['status'] === 'pending' && $canApprovePodcast): ?>
            <form action="approve.php" method="post">
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="module" value="podcasts">
              <input type="hidden" name="id" value="<?= (int)$episode['id'] ?>">
              <input type="hidden" name="redirect" value="<?= h($currentListUrl) ?>">
              <button type="submit" class="btn btn-success">Schválit</button>
            </form>
          <?php endif; ?>
          <form action="podcast_delete.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= (int)$episode['id'] ?>">
            <input type="hidden" name="show_id" value="<?= (int)$showId ?>">
            <input type="hidden" name="redirect" value="<?= h($currentListUrl) ?>">
            <input type="hidden" name="podcast_review_<?= (int)$episode['id'] ?>" value="<?= h(podcastRemovalReview($episode)) ?>">
            <fieldset>
              <legend>Koš: <?= h((string)$episode['title']) ?></legend>
              <label for="podcast-remove-<?= (int)$episode['id'] ?>">
                <input type="checkbox" id="podcast-remove-<?= (int)$episode['id'] ?>" name="confirm_podcast_delete_<?= (int)$episode['id'] ?>" value="1" required>
                Potvrzuji přesun epizody do koše
              </label>
              <button type="submit" class="btn btn-danger">Přesunout do koše<span class="sr-only">: <?= h((string)$episode['title']) ?></span></button>
            </fieldset>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php if ($pagerHtml !== ''): ?>
    <div class="admin-action-row">
      <?= $pagerHtml ?>
    </div>
  <?php endif; ?>
<?php endif; ?>


<?php adminFooter(); ?>
