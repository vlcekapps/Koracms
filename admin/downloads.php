<?php
require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu souborů ke stažení nemáte potřebné oprávnění.');
requireModuleEnabled('downloads');

$pdo = db_connect();
$message = trim((string)($_GET['msg'] ?? ''));
$deleteError = trim((string)($_GET['delete_error'] ?? ''));
$deleteErrorDownloadId = inputInt('get', 'delete_error_id');
$deleteErrorMessage = match ($deleteError) {
    'confirm_required' => 'Položka ke stažení nebyla smazána. Potvrďte přesun vybrané položky do koše.',
    'invalid' => 'Položku ke stažení nejde smazat, protože už není dostupná.',
    default => '',
};
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$statusFilter = is_string($_GET['status'] ?? null) ? trim($_GET['status']) : 'all';
$categoryFilter = inputInt('get', 'kat');
$rawTypeFilter = is_string($_GET['typ'] ?? null) ? trim($_GET['typ']) : 'all';
$typeFilter = $rawTypeFilter;
$sourceFilter = is_string($_GET['source'] ?? null) ? trim($_GET['source']) : 'all';
$platformFilter = is_string($_GET['platform'] ?? null) ? trim($_GET['platform']) : '';
$featuredFilter = is_string($_GET['featured'] ?? null) ? trim($_GET['featured']) : 'all';

$allowedStatusFilters = ['all', 'draft', 'pending', 'published', 'hidden'];
$allowedSourceFilters = ['all', 'local', 'external', 'hybrid'];
$allowedFeaturedFilters = ['all', 'featured', 'regular'];
if (!in_array($statusFilter, $allowedStatusFilters, true)) {
    $statusFilter = 'all';
}
if (!in_array($sourceFilter, $allowedSourceFilters, true)) {
    $sourceFilter = 'all';
}
if (!in_array($featuredFilter, $allowedFeaturedFilters, true)) {
    $featuredFilter = 'all';
}
if ($typeFilter !== 'all' && !isset(downloadTypeDefinitions()[$typeFilter])) {
    $typeFilter = 'all';
}

$categories = $pdo->query("SELECT id, name FROM cms_dl_categories ORDER BY name")->fetchAll();
$validCategoryIds = array_map(static fn (array $category): int => (int)$category['id'], $categories);
if ($categoryFilter !== null && !in_array($categoryFilter, $validCategoryIds, true)) {
    $categoryFilter = null;
}

$platformOptions = $pdo->query(
    "SELECT DISTINCT platform_label
     FROM cms_downloads
     WHERE TRIM(COALESCE(platform_label, '')) <> ''
     ORDER BY platform_label"
)->fetchAll(PDO::FETCH_COLUMN);
$platformOptions = array_values(array_filter(array_map(static fn ($value): string => trim((string)$value), $platformOptions)));
if ($platformFilter !== '' && !in_array($platformFilter, $platformOptions, true)) {
    $platformFilter = '';
}

$whereParts = ['d.deleted_at IS NULL'];
$params = [];

if ($q !== '') {
    $whereParts[] = '(d.title LIKE ? OR d.excerpt LIKE ? OR d.description LIKE ? OR c.name LIKE ?
        OR d.version_label LIKE ? OR d.platform_label LIKE ? OR d.license_label LIKE ? OR d.requirements LIKE ?)';
    for ($i = 0; $i < 8; $i++) {
        $params[] = '%' . $q . '%';
    }
}

if ($statusFilter === 'draft') {
    $whereParts[] = "d.status = 'draft'";
} elseif ($statusFilter === 'pending') {
    $whereParts[] = "COALESCE(d.status,'published') = 'pending'";
} elseif ($statusFilter === 'published') {
    $whereParts[] = "COALESCE(d.status,'published') = 'published' AND d.is_published = 1";
} elseif ($statusFilter === 'hidden') {
    $whereParts[] = "COALESCE(d.status,'published') = 'published' AND d.is_published = 0";
}

if ($categoryFilter !== null) {
    $whereParts[] = 'd.dl_category_id = ?';
    $params[] = $categoryFilter;
}

if ($typeFilter !== 'all') {
    $whereParts[] = 'd.download_type = ?';
    $params[] = $typeFilter;
}

if ($sourceFilter === 'local') {
    $whereParts[] = "d.filename <> '' AND d.external_url = ''";
} elseif ($sourceFilter === 'external') {
    $whereParts[] = "d.filename = '' AND d.external_url <> ''";
} elseif ($sourceFilter === 'hybrid') {
    $whereParts[] = "d.filename <> '' AND d.external_url <> ''";
}

if ($platformFilter !== '') {
    $whereParts[] = 'd.platform_label = ?';
    $params[] = $platformFilter;
}

if ($featuredFilter === 'featured') {
    $whereParts[] = 'd.is_featured = 1';
} elseif ($featuredFilter === 'regular') {
    $whereParts[] = 'd.is_featured = 0';
}

$whereSql = 'WHERE ' . implode(' AND ', $whereParts);
$currentListUrl = appendUrlQuery(BASE_URL . '/admin/downloads.php', [
    'q' => $q,
    'status' => $statusFilter !== 'all' ? $statusFilter : null,
    'typ' => $typeFilter !== 'all' ? $typeFilter : null,
    'kat' => $categoryFilter,
    'source' => $sourceFilter !== 'all' ? $sourceFilter : null,
    'platform' => $platformFilter,
    'featured' => $featuredFilter !== 'all' ? $featuredFilter : null,
]);

$stmt = $pdo->prepare(
    "SELECT d.id, d.title, d.slug, d.download_type, d.dl_category_id, COALESCE(c.name, '') AS category_name,
            d.excerpt, d.description, d.image_file, d.version_label, d.platform_label, d.license_label,
            d.project_url, d.release_date, d.requirements, d.checksum_sha256, d.series_key,
            d.download_series_id, d.is_current_version, COALESCE(s.title, '') AS series_title, COALESCE(s.slug, '') AS series_slug,
            d.external_url, d.filename, d.original_name, d.file_size, d.download_count, d.external_click_count, d.is_featured, d.is_published,
            d.created_at, d.updated_at, COALESCE(d.status,'published') AS status,
            COALESCE(NULLIF(u.nickname,''), NULLIF(TRIM(CONCAT(u.first_name,' ',u.last_name)),''), u.email) AS author_name
     FROM cms_downloads d
     LEFT JOIN cms_dl_categories c ON c.id = d.dl_category_id
     LEFT JOIN cms_download_series s ON s.id = d.download_series_id
     LEFT JOIN cms_users u ON u.id = d.author_id
     {$whereSql}
     ORDER BY d.is_featured DESC, COALESCE(d.release_date, DATE(d.created_at)) DESC, d.created_at DESC, d.id DESC"
);
$stmt->execute($params);
$items = array_map(
    static fn (array $download): array => hydrateDownloadPresentation($download),
    $stmt->fetchAll()
);

adminHeader('Ke stažení');
?>
<?php if ($message === 'deleted'): ?><p class="success" role="status">Položka ke stažení byla přesunuta do koše.</p><?php endif; ?>
<?php if ($deleteErrorMessage !== ''): ?><p id="download-delete-error" class="error" role="alert" aria-atomic="true"><?= h($deleteErrorMessage) ?></p><?php endif; ?>
<p><a href="download_form.php" class="btn">+ Přidat položku</a></p>

<form method="get">
  <fieldset class="admin-filter-fieldset button-row button-row--baseline admin-stack-sm">
    <legend class="sr-only">Filtrování položek ke stažení</legend>
  <div>
    <label for="q">Hledat</label>
    <input type="search" id="q" name="q" placeholder="Název, popis, platforma, požadavky…"
           value="<?= h($q) ?>" class="admin-search-input">
  </div>
  <div>
    <label for="status">Stav</label>
    <select id="status" name="status">
      <option value="all"<?= $statusFilter === 'all' ? ' selected' : '' ?>>Vše</option>
      <option value="published"<?= $statusFilter === 'published' ? ' selected' : '' ?>>Publikované</option>
      <option value="draft"<?= $statusFilter === 'draft' ? ' selected' : '' ?>>Koncepty</option>
      <option value="pending"<?= $statusFilter === 'pending' ? ' selected' : '' ?>>Čekající</option>
      <option value="hidden"<?= $statusFilter === 'hidden' ? ' selected' : '' ?>>Skryté</option>
    </select>
  </div>
  <div>
    <label for="kat">Kategorie</label>
    <select id="kat" name="kat">
      <option value="">Všechny kategorie</option>
      <?php foreach ($categories as $category): ?>
        <option value="<?= (int)$category['id'] ?>"<?= $categoryFilter !== null && $categoryFilter === (int)$category['id'] ? ' selected' : '' ?>>
          <?= h((string)$category['name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label for="typ">Typ</label>
    <select id="typ" name="typ">
      <option value="all">Všechny typy</option>
      <?php foreach (downloadTypeDefinitions() as $typeKey => $typeMeta): ?>
        <option value="<?= h($typeKey) ?>"<?= $typeFilter === $typeKey ? ' selected' : '' ?>><?= h((string)$typeMeta['label']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label for="source">Zdroj</label>
    <select id="source" name="source">
      <option value="all"<?= $sourceFilter === 'all' ? ' selected' : '' ?>>Vše</option>
      <option value="local"<?= $sourceFilter === 'local' ? ' selected' : '' ?>>Jen lokální soubor</option>
      <option value="external"<?= $sourceFilter === 'external' ? ' selected' : '' ?>>Jen externí odkaz</option>
      <option value="hybrid"<?= $sourceFilter === 'hybrid' ? ' selected' : '' ?>>Soubor i externí odkaz</option>
    </select>
  </div>
  <div>
    <label for="platform">Platforma</label>
    <select id="platform" name="platform">
      <option value="">Všechny platformy</option>
      <?php foreach ($platformOptions as $platformOption): ?>
        <option value="<?= h($platformOption) ?>"<?= $platformFilter === $platformOption ? ' selected' : '' ?>><?= h($platformOption) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label for="featured">Doporučení</label>
    <select id="featured" name="featured">
      <option value="all"<?= $featuredFilter === 'all' ? ' selected' : '' ?>>Vše</option>
      <option value="featured"<?= $featuredFilter === 'featured' ? ' selected' : '' ?>>Jen doporučené</option>
      <option value="regular"<?= $featuredFilter === 'regular' ? ' selected' : '' ?>>Bez doporučených</option>
    </select>
  </div>
  <button type="submit" class="btn">Použít filtr</button>
  <?php if ($q !== '' || $statusFilter !== 'all' || $categoryFilter !== null || $typeFilter !== 'all' || $sourceFilter !== 'all' || $platformFilter !== '' || $featuredFilter !== 'all'): ?>
    <a href="downloads.php" class="btn">Zrušit filtr</a>
  <?php endif; ?>
  </fieldset>
</form>

<?php if (empty($items)): ?>
  <p>
    <?php if ($q !== '' || $statusFilter !== 'all' || $categoryFilter !== null || $typeFilter !== 'all' || $sourceFilter !== 'all' || $platformFilter !== '' || $featuredFilter !== 'all'): ?>
      Pro zvolený filtr tu teď nejsou žádné položky ke stažení.
    <?php else: ?>
      Zatím tu nejsou žádné položky ke stažení. <a href="download_form.php">Přidat první položku</a>.
    <?php endif; ?>
  </p>
<?php else: ?>
  <?= bulkActions('downloads', $currentListUrl, 'Hromadné akce s položkami ke stažení', 'položka') ?>
  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="downloads-table-caption">
  <table>
    <caption id="downloads-table-caption">Přehled položek ke stažení</caption>
    <thead>
      <tr>
        <th scope="col"><label for="check-all" class="sr-only">Vybrat vše</label><input type="checkbox" id="check-all"></th>
        <th scope="col">Položka</th>
        <th scope="col">Katalog a metadata</th>
        <th scope="col">Zdroj a statistika</th>
        <th scope="col">Autor</th>
        <th scope="col">Stav</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($items as $download): ?>
      <?php
        $downloadId = (int)$download['id'];
        $deleteConfirmField = 'confirm_download_delete_' . $downloadId;
        $deleteConfirmId = 'confirm-download-delete-' . $downloadId;
        $deleteReviewId = 'download-delete-review-' . $downloadId;
        $deleteHasError = $deleteError === 'confirm_required' && $deleteErrorDownloadId === $downloadId;
        $deleteErrorFields = $deleteHasError ? [$deleteConfirmField] : [];
        ?>
      <tr>
        <td><label for="download-select-<?= (int)$download['id'] ?>" class="sr-only">Vybrat <?= h((string)$download['title']) ?></label><input type="checkbox" id="download-select-<?= (int)$download['id'] ?>" name="ids[]" value="<?= (int)$download['id'] ?>" form="bulk-form"></td>
        <td>
          <strong><?= h((string)$download['title']) ?></strong><br>
          <small class="table-meta">/downloads/<?= h((string)$download['slug']) ?></small>
          <?php if ($download['category_name'] !== ''): ?>
            <br><small class="table-meta"><?= h((string)$download['category_name']) ?></small>
          <?php endif; ?>
          <?php if (!empty($download['image_file'])): ?>
            <br><small class="table-meta">Náhledový obrázek připojen</small>
          <?php endif; ?>
        </td>
        <td>
          <?php if ((int)$download['is_featured'] === 1): ?>
            <strong>Doporučená položka</strong><br>
          <?php endif; ?>
          <strong><?= h((string)$download['download_type_label']) ?></strong>
          <?php if ($download['version_label'] !== ''): ?>
            <br><small class="table-meta">Verze <?= h((string)$download['version_label']) ?></small>
          <?php endif; ?>
          <?php if ($download['release_date_label'] !== ''): ?>
            <br><small class="table-meta">Vydáno <?= h((string)$download['release_date_label']) ?></small>
          <?php endif; ?>
          <?php if ($download['platform_label'] !== ''): ?>
            <br><small class="table-meta"><?= h((string)$download['platform_label']) ?></small>
          <?php endif; ?>
          <?php if ($download['license_label'] !== ''): ?>
            <br><small class="table-meta">Licence: <?= h((string)$download['license_label']) ?></small>
          <?php endif; ?>
          <?php if ($download['series_title'] !== ''): ?>
            <br><small class="table-meta">Série: <?= h((string)$download['series_title']) ?><?= (int)$download['is_current_version'] === 1 ? ' · aktuální verze' : '' ?></small>
          <?php elseif ($download['series_key'] !== ''): ?>
            <br><small class="table-meta">Starší skupina verzí: <?= h((string)$download['series_key']) ?></small>
          <?php endif; ?>
        </td>
        <td>
          <?php if ($download['has_file']): ?>
            <a href="<?= moduleFileUrl('downloads', (int)$download['id']) ?>"
               target="_blank" rel="noopener noreferrer" download="<?= h((string)$download['original_name']) ?>">
              <?= h((string)$download['original_name']) ?>
              <?= newWindowLinkSrOnlySuffix() ?>
            </a>
            <?php if ((int)$download['file_size'] > 0): ?>
              <small>(<?= h(formatFileSize((int)$download['file_size'])) ?>)</small>
            <?php endif; ?>
          <?php elseif ($download['has_external_url']): ?>
            <small class="table-meta">Externí zdroj bez lokálního souboru</small>
          <?php else: ?>
            <small class="table-meta">Bez lokálního souboru</small>
          <?php endif; ?>
          <?php if ($download['has_external_url']): ?>
            <br><a href="<?= h((string)$download['external_url']) ?>" target="_blank" rel="noopener noreferrer">Externí odkaz<?= newWindowLinkSrOnlySuffix() ?></a>
          <?php endif; ?>
          <?php if ($download['has_project_url']): ?>
            <br><a href="<?= h((string)$download['project_url']) ?>" target="_blank" rel="noopener noreferrer">Domovská stránka projektu<?= newWindowLinkSrOnlySuffix() ?></a>
          <?php endif; ?>
          <?php if ($download['has_file']): ?>
            <br><small class="table-meta"><?= h((string)$download['download_count_label']) ?></small>
          <?php endif; ?>
          <?php if ($download['has_external_url']): ?>
            <br><small class="table-meta"><?= h((string)$download['external_click_count_label']) ?></small>
          <?php endif; ?>
        </td>
        <td><?= $download['author_name'] ? h((string)$download['author_name']) : '<em>–</em>' ?></td>
        <td>
          <?php if ($download['status'] === 'draft'): ?>
            <strong>Koncept</strong>
          <?php elseif ($download['status'] === 'pending'): ?>
            <strong class="status-badge status-badge--pending">Čeká na schválení</strong>
          <?php elseif ((int)$download['is_published'] === 1): ?>
            Publikováno
          <?php else: ?>
            <strong>Skryto</strong>
          <?php endif; ?>
        </td>
        <td class="actions">
          <a href="download_form.php?id=<?= (int)$download['id'] ?>" class="btn">Upravit</a>
          <?php if ((string)$download['status'] === 'published' && (int)$download['is_published'] === 1): ?>
            <a href="<?= h(downloadPublicPath($download)) ?>" class="btn" target="_blank" rel="noopener noreferrer">Zobrazit na webu<?= newWindowLinkSrOnlySuffix() ?></a>
          <?php endif; ?>
          <?php if ($download['status'] === 'pending' && currentUserHasCapability('content_approve_shared')): ?>
            <form action="approve.php" method="post">
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="module" value="downloads">
              <input type="hidden" name="id" value="<?= (int)$download['id'] ?>">
              <input type="hidden" name="redirect" value="<?= h($currentListUrl) ?>">
              <button type="submit" class="btn btn-success">Schválit</button>
            </form>
          <?php endif; ?>
          <form action="download_delete.php" method="post" novalidate<?= $deleteHasError ? ' aria-describedby="download-delete-error"' : '' ?>>
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= (int)$download['id'] ?>">
            <fieldset class="admin-inline-fieldset">
              <legend class="sr-only">Smazání položky <?= h((string)$download['title']) ?></legend>
              <p id="<?= h($deleteReviewId) ?>" class="field-help field-help--flush">Položka <?= h((string)$download['title']) ?> přestane být veřejně dostupná. Soubor, obrázek a zařazení do série zůstanou zachované pro obnovení z koše.</p>
              <label for="<?= h($deleteConfirmId) ?>" class="admin-checkbox-label">
                <input type="checkbox" id="<?= h($deleteConfirmId) ?>" name="<?= h($deleteConfirmField) ?>" value="1" required aria-required="true"
                       <?= adminFieldAttributes($deleteConfirmField, $deleteErrorFields, [], [$deleteReviewId]) ?>>
                Potvrzuji přesun této položky do koše.
              </label>
              <?php adminRenderFieldError($deleteConfirmField, $deleteErrorFields, [], 'Před smazáním znovu potvrďte přesun této položky do koše.'); ?>
              <button type="submit" class="btn btn-danger"
                      data-confirm="Smazat položku ke stažení?">Smazat</button>
            </fieldset>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?= bulkCheckboxJs() ?>
<?php endif; ?>

<?php adminFooter(); ?>
