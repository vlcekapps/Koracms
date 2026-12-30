<?php
require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu galerie nemáte potřebné oprávnění.');
requireModuleEnabled('gallery');

$pdo = db_connect();
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$statusFilter = in_array($_GET['status'] ?? '', ['all', 'pending', 'published', 'hidden'], true)
    ? (string)$_GET['status']
    : 'all';
$hierarchyFilter = in_array($_GET['scope'] ?? '', ['all', 'root', 'nested'], true)
    ? (string)$_GET['scope']
    : 'all';

$whereParts = ['a.deleted_at IS NULL'];
$params = [];
if ($q !== '') {
    $whereParts[] = '(a.name LIKE ? OR a.slug LIKE ? OR a.description LIKE ? OR COALESCE(p.name, \'\') LIKE ?)';
    $params = ['%' . $q . '%', '%' . $q . '%', '%' . $q . '%', '%' . $q . '%'];
}
$publicAlbumSql = galleryAlbumPublicVisibilitySql('a');
if ($statusFilter === 'pending') {
    $whereParts[] = "COALESCE(a.status,'published') = 'pending'";
} elseif ($statusFilter === 'published') {
    $whereParts[] = $publicAlbumSql;
} elseif ($statusFilter === 'hidden') {
    $whereParts[] = "COALESCE(a.status,'published') = 'published' AND NOT ({$publicAlbumSql})";
}
if ($hierarchyFilter === 'root') {
    $whereParts[] = 'a.parent_id IS NULL';
} elseif ($hierarchyFilter === 'nested') {
    $whereParts[] = 'a.parent_id IS NOT NULL';
}
$whereSql = 'WHERE ' . implode(' AND ', $whereParts);

$stmt = $pdo->prepare(
    "SELECT a.id, a.name, a.slug, a.parent_id, a.description, a.cover_photo_id,
            ({$publicAlbumSql}) AS visible_on_web,
            COALESCE(a.status,'published') AS status, COALESCE(a.is_published, 1) AS is_published,
            (SELECT COUNT(*) FROM cms_gallery_photos gp WHERE gp.album_id = a.id AND gp.deleted_at IS NULL) AS photo_count,
            (SELECT COUNT(*) FROM cms_gallery_albums gs WHERE gs.parent_id = a.id AND gs.deleted_at IS NULL) AS sub_count,
            p.name AS parent_name
     FROM cms_gallery_albums a
     LEFT JOIN cms_gallery_albums p ON p.id = a.parent_id
     {$whereSql}
     ORDER BY a.parent_id IS NOT NULL, COALESCE(p.name, ''), a.name"
);
$stmt->execute($params);
$albums = array_map(
    static fn (array $album): array => hydrateGalleryAlbumPresentation($album),
    $stmt->fetchAll()
);
$currentUrl = appendUrlQuery(BASE_URL . '/admin/gallery_albums.php', [
    'q' => $q,
    'status' => $statusFilter !== 'all' ? $statusFilter : null,
    'scope' => $hierarchyFilter !== 'all' ? $hierarchyFilter : null,
]);
$galleryBulkConfirmError = ($_GET['error'] ?? '') === 'gallery_bulk_confirm_required';
$galleryBulkErrorFields = $galleryBulkConfirmError ? ['confirm_gallery_albums_bulk_action'] : [];
$galleryBulkConfirmErrorMessage = 'Hromadnou akci s alby galerie nejde provést bez potvrzení kontroly vybraných alb a zvolené akce.';

adminHeader('Alba galerie');
?>

<p><a href="<?= BASE_URL ?>/admin/gallery_album_form.php" class="btn">+ Nové album</a></p>

<?php if ($galleryBulkConfirmError): ?>
  <p id="gallery-bulk-form-error" class="error" role="alert" aria-atomic="true"><?= h($galleryBulkConfirmErrorMessage) ?></p>
<?php endif; ?>

<form method="get">
  <fieldset class="admin-filter-fieldset button-row button-row--baseline admin-stack-sm">
    <legend class="sr-only">Filtrování alb</legend>
  <div>
    <label for="q" class="visually-hidden">Hledat v albech</label>
    <input type="search" id="q" name="q" placeholder="Hledat v albech..." value="<?= h($q) ?>" class="admin-search-input">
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
    <label for="scope">Typ alba</label>
    <select id="scope" name="scope">
      <option value="all"<?= $hierarchyFilter === 'all' ? ' selected' : '' ?>>Všechna alba</option>
      <option value="root"<?= $hierarchyFilter === 'root' ? ' selected' : '' ?>>Jen hlavní alba</option>
      <option value="nested"<?= $hierarchyFilter === 'nested' ? ' selected' : '' ?>>Jen podalba</option>
    </select>
  </div>
  <button type="submit" class="btn">Použít filtr</button>
  <?php if ($q !== '' || $statusFilter !== 'all' || $hierarchyFilter !== 'all'): ?>
    <a href="gallery_albums.php" class="btn">Zrušit filtr</a>
  <?php endif; ?>
  </fieldset>
</form>

<?php if (empty($albums)): ?>
  <p>
    <?php if ($q !== '' || $statusFilter !== 'all' || $hierarchyFilter !== 'all'): ?>
      Pro zvolený filtr tu teď nejsou žádná alba.
    <?php else: ?>
      Zatím tu nejsou žádná alba. <a href="<?= BASE_URL ?>/admin/gallery_album_form.php">Přidat první album</a>.
    <?php endif; ?>
  </p>
<?php else: ?>
  <form method="post" action="<?= BASE_URL ?>/admin/bulk.php" id="bulk-form"<?= $galleryBulkConfirmError ? ' aria-describedby="gallery-bulk-form-error"' : '' ?>>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="module" value="gallery_albums">
    <input type="hidden" name="redirect" value="<?= h($currentUrl) ?>">
    <fieldset class="admin-fieldset-card">
      <legend>Hromadné akce s vybranými alby</legend>
      <p id="bulk-status" class="field-help field-help--flush" aria-live="polite">Zatím není vybrané žádné album.</p>
      <div class="admin-stack-sm">
        <p id="gallery-bulk-review-help" class="field-help field-help--flush">
          Do Koše se přesunou i podalba a fotografie. Obnovují se jednotlivě, od nadřazeného alba. ZIP obsahuje názvy alb a souborů, ale vynechá obsah Koše.
        </p>
        <label for="confirm_gallery_albums_bulk_action" class="admin-checkbox-label">
          <input type="checkbox" id="confirm_gallery_albums_bulk_action" name="confirm_gallery_albums_bulk_action" value="1" required aria-required="true"<?= adminFieldAttributes('confirm_gallery_albums_bulk_action', $galleryBulkErrorFields, [], ['gallery-bulk-review-help'], 'confirm-gallery-albums-bulk-action-error') ?>>
          Potvrzuji, že jsem zkontroloval(a) vybraná alba galerie a zvolenou hromadnou akci.
        </label>
        <?php adminRenderFieldError('confirm_gallery_albums_bulk_action', $galleryBulkErrorFields, [], 'Před přesunem do Koše nebo exportem ZIP potvrďte kontrolu vybraných alb a zvolené akce.', 'confirm-gallery-albums-bulk-action-error'); ?>
      </div>
      <div class="button-row">
        <button type="submit" name="action" value="delete" class="btn btn-danger bulk-action-btn"
                disabled>Přesunout vybraná alba do Koše</button>
        <button type="submit" name="action" value="export_zip" class="btn bulk-action-btn"
                disabled formaction="<?= BASE_URL ?>/admin/gallery_export_zip.php">Exportovat do ZIP</button>
      </div>
    </fieldset>
  </form>

  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="gallery-albums-table-caption">
  <table>
    <caption id="gallery-albums-table-caption">Přehled alb</caption>
    <thead>
      <tr>
        <th scope="col"><label for="check-all" class="sr-only">Vybrat vše</label><input type="checkbox" id="check-all"></th>
        <th scope="col">Název</th>
        <th scope="col">Nadřazené</th>
        <th scope="col">Fotek</th>
        <th scope="col">Stav</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($albums as $album): ?>
        <tr<?= ($album['status'] ?? 'published') === 'pending' ? ' class="table-row--pending"' : '' ?>>
          <td><label for="gallery-album-select-<?= (int)$album['id'] ?>" class="sr-only">Vybrat <?= h((string)$album['name']) ?></label><input type="checkbox" id="gallery-album-select-<?= (int)$album['id'] ?>" name="ids[]" value="<?= (int)$album['id'] ?>" form="bulk-form"></td>
          <td>
            <?= $album['parent_id'] ? '— ' : '' ?><strong><?= h($album['name']) ?></strong>
            <br><small class="table-meta"><?= h(parse_url((string)$album['public_path'], PHP_URL_PATH) ?: (string)$album['public_path']) ?></small>
          </td>
          <td><?= $album['parent_name'] !== null ? h((string)$album['parent_name']) : '–' ?></td>
          <td><?= (int)$album['photo_count'] ?><?= (int)$album['sub_count'] > 0 ? ' <small>(+' . (int)$album['sub_count'] . ' podalb)</small>' : '' ?></td>
          <td>
            <?php if (($album['status'] ?? 'published') === 'pending'): ?>
              <strong class="status-badge status-badge--pending">Čeká</strong>
            <?php elseif ($album['visible_on_web']): ?>
              Publikováno
            <?php elseif ((int)$album['is_published'] === 1): ?>
              <strong>Skryto kvůli nadřazenému albu</strong>
            <?php else: ?>
              <strong>Skryto</strong>
            <?php endif; ?>
          </td>
          <td class="actions">
            <a href="<?= BASE_URL ?>/admin/gallery_photos.php?album_id=<?= (int)$album['id'] ?>" class="btn">Spravovat fotografie</a>
            <a href="<?= BASE_URL ?>/admin/gallery_album_form.php?id=<?= (int)$album['id'] ?>" class="btn">Upravit</a>
            <a href="<?= BASE_URL ?>/admin/revisions.php?type=gallery_album&amp;id=<?= (int)$album['id'] ?>" class="btn">Historie revizí</a>
            <?php if ($album['visible_on_web']): ?>
              <a href="<?= h((string)$album['public_path']) ?>" class="btn" target="_blank" rel="noopener noreferrer">Zobrazit na webu<?= newWindowLinkSrOnlySuffix() ?></a>
            <?php endif; ?>
            <?php if (($album['status'] ?? 'published') === 'pending' && currentUserHasCapability('content_approve_shared')): ?>
              <form action="<?= BASE_URL ?>/admin/approve.php" method="post">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="module" value="gallery_albums">
                <input type="hidden" name="id" value="<?= (int)$album['id'] ?>">
                <input type="hidden" name="redirect" value="<?= h($currentUrl) ?>">
                <button type="submit" class="btn btn-success">Schválit</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>

  <script nonce="<?= cspNonce() ?>">
  (function(){
    var form = document.getElementById('bulk-form');
    var checkAll = document.getElementById('check-all');
    var checkboxes = document.querySelectorAll('input[name="ids[]"]');
    var statusEl = document.getElementById('bulk-status');
    var buttons = form.querySelectorAll('.bulk-action-btn');

    function update() {
      var checked = document.querySelectorAll('input[name="ids[]"]:checked').length;
      buttons.forEach(function(btn) { btn.disabled = checked === 0; });
      if (checked === 0) statusEl.textContent = 'Zatím není vybrané žádné album.';
      else if (checked === 1) statusEl.textContent = 'Vybráno 1 album.';
      else if (checked <= 4) statusEl.textContent = 'Vybrána ' + checked + ' alba.';
      else statusEl.textContent = 'Vybráno ' + checked + ' alb.';
      if (checkAll) checkAll.checked = checked === checkboxes.length && checked > 0;
    }

    if (checkAll) checkAll.addEventListener('change', function() {
      checkboxes.forEach(function(cb) { cb.checked = checkAll.checked; });
      update();
    });
    checkboxes.forEach(function(cb) { cb.addEventListener('change', update); });
  })();
  </script>
<?php endif; ?>

<?php adminFooter(); ?>
