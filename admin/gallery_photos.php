<?php
require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu galerie nemáte potřebné oprávnění.');

requireModuleEnabled('gallery');
$albumId = inputInt('get', 'album_id');
if ($albumId === null) {
    header('Location: ' . BASE_URL . '/admin/gallery_albums.php');
    exit;
}

$pdo = db_connect();
$albumStmt = $pdo->prepare("SELECT *, (" . galleryAlbumPublicVisibilitySql() . ") AS visible_on_web FROM cms_gallery_albums WHERE id = ? AND deleted_at IS NULL");
$albumStmt->execute([$albumId]);
$album = $albumStmt->fetch();
if (!$album) {
    header('Location: ' . BASE_URL . '/admin/gallery_albums.php');
    exit;
}
$albumVisible = (bool)$album['visible_on_web'];
$album = hydrateGalleryAlbumPresentation($album);

$filters = galleryAdminPhotoFilters($_GET);
$q = (string)($filters['q'] ?? '');
$statusFilter = $filters['status'] ?? 'all';
$sortFilter = $filters['sort'] ?? 'position';
$metadataFilter = $filters['metadata'] ?? 'all';
$filtered = $q !== '' || $statusFilter !== 'all' || $metadataFilter !== 'all';
$canReorder = !$filtered && $sortFilter === 'position';

$whereSql = 'WHERE deleted_at IS NULL AND album_id = ?';
$params = [$albumId];
if ($q !== '') {
    $whereSql .= ' AND (title LIKE ? OR slug LIKE ? OR filename LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if ($statusFilter === 'pending') {
    $whereSql .= " AND COALESCE(status,'published') = 'pending'";
} elseif ($statusFilter === 'published') {
    $whereSql .= $albumVisible ? " AND COALESCE(status,'published') = 'published' AND COALESCE(is_published, 1) = 1" : ' AND 1 = 0';
} elseif ($statusFilter === 'hidden') {
    $whereSql .= " AND COALESCE(status,'published') = 'published'";
    if ($albumVisible) {
        $whereSql .= " AND COALESCE(is_published, 1) = 0";
    }
}
if ($metadataFilter === 'missing_alt') {
    $whereSql .= " AND TRIM(COALESCE(alt_text, '')) = ''";
}

$orderBySql = match ($sortFilter) {
    'newest' => 'ORDER BY id DESC',
    'title' => 'ORDER BY COALESCE(NULLIF(title, \'\'), filename), id',
    default => 'ORDER BY sort_order, id',
};

$pagination = paginate($pdo, "SELECT COUNT(*) FROM cms_gallery_photos {$whereSql}", $params, GALLERY_ADMIN_PAGE_SIZE);
$offset = $pagination['offset'];
$start = max(0, $offset - 1);
$limit = GALLERY_ADMIN_PAGE_SIZE + 2;
$photosStmt = $pdo->prepare(
    "SELECT * FROM cms_gallery_photos {$whereSql} {$orderBySql} LIMIT {$limit} OFFSET {$start}"
);
$photosStmt->execute($params);
// One neighboring row on each side keeps cross-page moves explicit.
$window = $photosStmt->fetchAll(PDO::FETCH_ASSOC);
$photos = array_map(
    static fn (array $photo): array => hydrateGalleryPhotoPresentation($photo),
    array_slice($window, $offset - $start, GALLERY_ADMIN_PAGE_SIZE)
);
unset($filters['strana']);
$pagerBase = galleryAdminPhotosUrl($albumId, $filters);
if ($pagination['page'] > 1) {
    $filters['strana'] = $pagination['page'];
}
$currentUrl = galleryAdminPhotosUrl($albumId, $filters);
$editorUrl = BASE_URL . '/admin/gallery_photo_form.php';
$addUrl = appendUrlQuery($editorUrl, ['album_id' => $albumId] + $filters);
adminHeader('Galerie – ' . $album['name']);
?>

<p><a href="<?= BASE_URL ?>/admin/gallery_albums.php"><span aria-hidden="true">←</span> Zpět na seznam alb</a></p>

<p><a href="<?= h($addUrl) ?>" class="btn">+ Přidat fotografie</a></p>

<form method="get" role="search" aria-labelledby="gallery-photo-filter-title">
  <fieldset class="admin-filter-fieldset button-row button-row--baseline admin-stack-sm">
    <legend id="gallery-photo-filter-title">Filtrování fotografií v albu</legend>
  <input type="hidden" name="album_id" value="<?= (int)$album['id'] ?>">
  <div>
    <label for="q" >Hledat ve fotografiích</label>
    <input type="search" id="q" name="q" placeholder="Hledat ve fotografiích..." value="<?= h($q) ?>" class="admin-search-input">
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
    <label for="metadata">Metadata</label>
    <select id="metadata" name="metadata">
      <option value="all"<?= $metadataFilter === 'all' ? ' selected' : '' ?>>Vše</option>
      <option value="missing_alt"<?= $metadataFilter === 'missing_alt' ? ' selected' : '' ?>>Chybí alt text</option>
    </select>
  </div>
  <div>
    <label for="sort">Řazení</label>
    <select id="sort" name="sort">
      <option value="position"<?= $sortFilter === 'position' ? ' selected' : '' ?>>Podle pořadí</option>
      <option value="newest"<?= $sortFilter === 'newest' ? ' selected' : '' ?>>Nejnovější první</option>
      <option value="title"<?= $sortFilter === 'title' ? ' selected' : '' ?>>Podle názvu</option>
    </select>
  </div>
  <button type="submit" class="btn">Použít filtr</button>
  <?php if (!$canReorder): ?>
    <a href="<?= BASE_URL ?>/admin/gallery_photos.php?album_id=<?= (int)$album['id'] ?>" class="btn">Zrušit filtr</a>
  <?php endif; ?>
  </fieldset>
</form>

<?php if (empty($photos)): ?>
  <p role="status">
    <?php if ($filtered): ?>
      Pro zvolený filtr tu teď nejsou žádné fotografie.
    <?php else: ?>
      V tomto albu zatím nejsou žádné fotografie.
      <a href="<?= h($addUrl) ?>">Přidat první fotografie</a>.
    <?php endif; ?>
  </p>
<?php else: ?>
  <p>Počet fotografií: <?= $pagination['total'] ?>. Stránka <?= $pagination['page'] ?> z <?= $pagination['totalPages'] ?>.</p>
  <?php if (!$canReorder): ?>
    <p>Pro přesun fotografií nahoru nebo dolů <a href="<?= h(galleryAdminPhotosUrl($albumId, [])) ?>">zrušte filtry a zobrazte celé album podle pořadí</a>.</p>
  <?php endif; ?>
  <?= bulkActions('gallery_photos', $currentUrl, 'Hromadné akce s fotografiemi', 'fotografie') ?>
  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="gallery-photos-table-caption">
  <table>
    <caption id="gallery-photos-table-caption">Fotografie v albu „<?= h($album['name']) ?>”</caption>
    <thead>
      <tr>
        <th scope="col"><label for="gallery-photos-check-all" class="sr-only">Vybrat všechny fotografie na této stránce</label><input type="checkbox" id="gallery-photos-check-all" class="bulk-select-all"></th>
        <th scope="col">Náhled</th>
        <th scope="col">Fotografie</th>
        <th scope="col">Pořadí</th>
        <th scope="col">Stav</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($photos as $index => $photo): ?>
        <?php
        $photoId = (int)$photo['id'];
          $position = $offset + $index + 1;
          $actionLabel = (string)$photo['label'] . ' (číslo ' . $photoId . ')';
          ?>
        <tr id="photo-<?= $photoId ?>" tabindex="-1">
          <td><label for="gallery-photo-select-<?= (int)$photo['id'] ?>" class="sr-only">Vybrat <?= h($actionLabel) ?></label><input type="checkbox" id="gallery-photo-select-<?= (int)$photo['id'] ?>" name="ids[]" value="<?= (int)$photo['id'] ?>" form="bulk-form"></td>
          <td>
            <img src="<?= h((string)$photo['thumb_url']) ?>"
                 alt="<?= h((string)$photo['alt_text_resolved']) ?>"
                 class="admin-thumb">
          </td>
          <th scope="row">
            <strong><?= h((string)$photo['label']) ?></strong><br>
            <small class="table-meta"><?= h(parse_url((string)$photo['public_path'], PHP_URL_PATH) ?: (string)$photo['public_path']) ?></small>
            <?php if ((string)($photo['alt_text'] ?? '') === ''): ?>
              <br><small class="table-meta"><strong>Chybí alt text</strong> – veřejně se použije popisek, titulek nebo název souboru.</small>
            <?php endif; ?>
          </th>
          <td><?= (int)$photo['sort_order'] ?></td>
          <td>
            <?php $photoStatus = (string)($photo['status'] ?? 'published'); ?>
            <?php if ($photoStatus === 'pending'): ?>
              <strong class="status-badge status-badge--pending">Čeká</strong>
            <?php elseif (!$albumVisible && (int)($photo['is_published'] ?? 1) === 1): ?>
              <strong>Skryto kvůli albu</strong>
            <?php elseif ((int)($photo['is_published'] ?? 1) === 1): ?>
              Publikováno
            <?php else: ?>
              <strong>Skryto</strong>
            <?php endif; ?>
          </td>
          <td class="actions">
            <a href="<?= h(appendUrlQuery($editorUrl, ['id' => $photoId, 'album_id' => $albumId] + $filters)) ?>" class="btn">Upravit<span class="sr-only"> fotografii <?= h($actionLabel) ?></span></a>
            <a href="<?= BASE_URL ?>/admin/revisions.php?type=gallery_photo&amp;id=<?= $photoId ?>">Historie revizí<span class="sr-only"> fotografie <?= h($actionLabel) ?></span></a>
            <?php if ($albumVisible && (int)($photo['is_published'] ?? 1) === 1 && $photoStatus === 'published'): ?>
              <a href="<?= h((string)$photo['public_path']) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<span class="sr-only"> fotografii <?= h($actionLabel) ?></span><?= newWindowLinkSrOnlySuffix() ?></a>
            <?php endif; ?>
            <?php if ($canReorder && $pagination['total'] > 1): ?>
              <form method="post" action="<?= BASE_URL ?>/admin/gallery_photo_reorder.php">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="id" value="<?= $photoId ?>">
                <input type="hidden" name="album_id" value="<?= $albumId ?>">
                <input type="hidden" name="position" value="<?= $position ?>">
                <fieldset class="admin-inline-fieldset">
                  <legend class="sr-only">Pořadí fotografie <?= h($actionLabel) ?></legend>
                  <?php foreach ([-1 => 'up', 1 => 'down'] as $step => $direction): ?>
                    <?php $neighbor = $window[$position - 1 - $start + $step] ?? null; ?>
                    <?php if ($neighbor !== null): ?>
                      <input type="hidden" name="neighbor_<?= $direction ?>" value="<?= (int)$neighbor['id'] ?>">
                      <button type="submit" class="btn" name="direction" value="<?= $direction ?>"><?= $step < 0 ? 'Nahoru' : 'Dolů' ?><span class="sr-only">: <?= h($actionLabel) ?> na pozici <?= $position + $step ?></span></button>
                    <?php endif; ?>
                  <?php endforeach; ?>
                </fieldset>
              </form>
            <?php endif; ?>
            <?php if (($photo['status'] ?? 'published') === 'pending' && currentUserHasCapability('content_approve_shared')): ?>
              <form action="<?= BASE_URL ?>/admin/approve.php" method="post">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="module" value="gallery_photos">
                <input type="hidden" name="id" value="<?= (int)$photo['id'] ?>">
                <input type="hidden" name="redirect" value="<?= h($currentUrl) ?>">
                <button type="submit" class="btn btn-success">Schválit<span class="sr-only"> fotografii <?= h($actionLabel) ?></span></button>
              </form>
            <?php endif; ?>
            <?php adminRenderTrashForm('gallery_photo', $photoId, $actionLabel, $currentUrl); ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?= renderPager($pagination['page'], $pagination['totalPages'], $pagerBase . '&', 'Stránkování fotografií v administraci') ?>
  <?= bulkCheckboxJs() ?>
<?php endif; ?>

<?php adminFooter(); ?>
