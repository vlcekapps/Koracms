<?php
require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu galerie nemáte potřebné oprávnění.');

requireModuleEnabled('gallery');
$pdo = db_connect();
$id = inputInt('get', 'id');
$albumId = inputInt('get', 'album_id');
$errorKey = is_string($_GET['err'] ?? null) ? $_GET['err'] : '';
$errorMap = [
    'changed' => 'Fotografie se mezitím změnila. Načetli jsme aktuální údaje. Zkontrolujte je a změny zadejte znovu.',
    'save' => 'Změny fotografie se nepodařilo uložit. Zkontrolujte údaje a zkuste to znovu.',
    'sort_order' => 'Pořadí fotografie musí být nezáporné celé číslo.',
    'slug' => 'Slug fotografie už používá jiná fotografie. U pole Slug adresy je konkrétní nápověda.',
    'license_url' => 'Adresa licence fotografie není použitelná. U pole Adresa licence je konkrétní nápověda.',
    'taken_at' => 'Datum pořízení fotografie není použitelné. U pole Datum pořízení je konkrétní nápověda.',
];
$formError = $errorMap[$errorKey] ?? '';
$fieldErrorMap = [
    'sort_order' => ['sort_order'],
    'photos' => ['photos'],
    'slug' => ['slug'],
    'license_url' => ['license_url'],
    'taken_at' => ['taken_at'],
];
$fieldErrorMessages = [
    'slug' => 'Zadejte jiný jedinečný slug z malých písmen, číslic a pomlček, nebo pole nechte prázdné pro automatické vytvoření.',
    'license_url' => 'Zadejte úplnou adresu licence začínající http:// nebo https://, nebo pole nechte prázdné.',
    'taken_at' => 'Vyberte skutečné kalendářní datum v poli Datum pořízení, nebo pole nechte prázdné.',
];

$photo = null;
$review = '';
$publicPhoto = false;
if ($id !== null) {
    $stmt = $pdo->prepare("SELECT * FROM cms_gallery_photos WHERE id = ? AND deleted_at IS NULL");
    $stmt->execute([$id]);
    $photo = $stmt->fetch();
    if ($photo) {
        $review = galleryPhotoReview($photo);
        $publicPhoto = (int)($photo['is_published'] ?? 1) === 1 && ($photo['status'] ?? 'published') === 'published';
        $photo = hydrateGalleryPhotoPresentation($photo);
        $albumId = (int)$photo['album_id'];
    } elseif ($albumId !== null) {
        header('Location: ' . BASE_URL . '/admin/gallery_photos.php?album_id=' . $albumId);
        exit;
    } else {
        header('Location: ' . BASE_URL . '/admin/gallery_albums.php');
        exit;
    }
}

if ($albumId === null) {
    header('Location: ' . BASE_URL . '/admin/gallery_albums.php');
    exit;
}

$albumStmt = $pdo->prepare("SELECT *, (" . galleryAlbumPublicVisibilitySql() . ") AS visible_on_web FROM cms_gallery_albums WHERE id = ? AND deleted_at IS NULL");
$albumStmt->execute([$albumId]);
$album = $albumStmt->fetch();
if (!$album) {
    header('Location: ' . BASE_URL . '/admin/gallery_albums.php');
    exit;
}
$album = hydrateGalleryAlbumPresentation($album);

$filters = galleryAdminPhotoFilters($_GET);
$listUrl = galleryAdminPhotosUrl($albumId, $filters);
$uploadErrors = [];
if ($photo) {
    $flash = adminEditorFormFlashTake('gallery_photo', $id, $albumId);
    if ($flash && ($flash['photo_review'] ?? null) !== $review) {
        $errorKey = 'changed';
        $formError = $errorMap[$errorKey];
    } else {
        $photo = array_replace($photo, $flash);
    }
} else {
    $uploadErrors = $_SESSION['gallery_upload_errors'][$albumId] ?? [];
    unset($_SESSION['gallery_upload_errors'][$albumId]);
    if ($uploadErrors) {
        $errorKey = 'photos';
        $formError = 'Některé soubory se nepodařilo nahrát. Vyberte znovu jen neuložené fotografie.';
    }
}

$pageTitle = $id ? 'Upravit fotografii' : 'Nahrát fotografie do alba';
adminHeader($pageTitle);
?>

<p>
  <a href="<?= h($listUrl) ?>"><span aria-hidden="true">←</span> Zpět na fotografie v albu</a>
</p>

<?php if ($formError !== ''): ?>
  <div id="form-errors" class="error" role="alert" aria-atomic="true">
    <p><?= h($formError) ?></p>
  </div>
<?php endif; ?>

<?php if ($id !== null): ?>
  <form method="post" action="<?= BASE_URL ?>/admin/gallery_photo_save.php" novalidate<?= $formError !== '' ? ' aria-describedby="form-errors"' : '' ?>>
    <?php foreach ($filters as $key => $value): ?>
      <input type="hidden" name="<?= h($key) ?>" value="<?= h((string)$value) ?>">
    <?php endforeach; ?>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="id" value="<?= (int)$photo['id'] ?>">
    <input type="hidden" name="album_id" value="<?= (int)$album['id'] ?>">
    <input type="hidden" name="mode" value="edit">
    <input type="hidden" name="photo_review" value="<?= h($review) ?>" data-autosave-revision>

    <div class="admin-stack-sm">
      <img src="<?= h((string)$photo['thumb_url']) ?>"
           alt="<?= h((string)($photo['alt_text_resolved'] ?? $photo['label'])) ?>"
           class="admin-image-preview admin-image-preview--medium">
    </div>

    <fieldset>
      <legend>Údaje o fotografii</legend>

      <label for="title">Titulek fotografie</label>
      <input type="text" id="title" name="title" maxlength="255"
             value="<?= h((string)$photo['title']) ?>">

      <label for="slug">Slug adresy</label>
      <input type="text" id="slug" name="slug" maxlength="255"
             <?= adminFieldAttributes('slug', $errorKey, $fieldErrorMap, ['gallery-photo-slug-help']) ?>
             value="<?= h((string)$photo['slug']) ?>" inputmode="url" autocapitalize="off" spellcheck="false">
      <small id="gallery-photo-slug-help" class="field-help">Adresa se vyplní automaticky podle titulku fotografie. Pokud ji upravíte ručně, použijte malá písmena, číslice a pomlčky.</small>
      <?php adminRenderFieldError('slug', $errorKey, $fieldErrorMap, $fieldErrorMessages['slug']); ?>

      <label for="sort_order">Pořadí</label>
      <input type="number" id="sort_order" name="sort_order" min="0" max="2147483647" value="<?= h((string)$photo['sort_order']) ?>"<?= adminFieldAttributes('sort_order', $errorKey, $fieldErrorMap, ['photo-order-help']) ?>>
      <?php adminRenderFieldError('sort_order', $errorKey, $fieldErrorMap, 'Zadejte celé číslo od 0 do 2147483647.'); ?>
      <small id="photo-order-help" class="field-help">Pořadí můžete rychle upravit i přímo v přehledu fotografií pomocí tlačítek Nahoru a Dolů.</small>

      <fieldset class="admin-fieldset-spaced">
        <legend>Popis a práva</legend>

        <label for="alt_text">Alt text obrázku</label>
        <input type="text" id="alt_text" name="alt_text" maxlength="255"
               value="<?= h((string)($photo['alt_text'] ?? '')) ?>" aria-describedby="gallery-photo-alt-help">
        <small id="gallery-photo-alt-help" class="field-help">Popište význam fotografie pro čtečky obrazovky. Pokud zůstane prázdný, CMS použije popisek nebo titulek.</small>

        <label for="caption">Viditelný popisek</label>
        <textarea id="caption" name="caption" rows="3"><?= h((string)($photo['caption'] ?? '')) ?></textarea>

        <label for="description">Delší popis fotografie</label>
        <textarea id="description" name="description" rows="4"><?= h((string)($photo['description'] ?? '')) ?></textarea>

        <label for="credit">Kredit autora</label>
        <input type="text" id="credit" name="credit" maxlength="255" value="<?= h((string)($photo['credit'] ?? '')) ?>">

        <label for="license_label">Licence</label>
        <input type="text" id="license_label" name="license_label" maxlength="100" value="<?= h((string)($photo['license_label'] ?? '')) ?>">

        <label for="license_url">Adresa licence</label>
        <input type="url" id="license_url" name="license_url" maxlength="255"
               value="<?= h((string)($photo['license_url'] ?? '')) ?>"
               placeholder="https://creativecommons.org/licenses/by/4.0/"<?= adminFieldAttributes('license_url', $errorKey, $fieldErrorMap, ['gallery-photo-license-url-help']) ?>>
        <small id="gallery-photo-license-url-help" class="field-help">Volitelné. Použijte úplnou adresu začínající <code>http://</code> nebo <code>https://</code>.</small>
        <?php adminRenderFieldError('license_url', $errorKey, $fieldErrorMap, $fieldErrorMessages['license_url']); ?>

        <label for="taken_at">Datum pořízení</label>
        <input type="date" id="taken_at" name="taken_at"
               value="<?= h((string)($photo['taken_at'] ?? '')) ?>"<?= adminFieldAttributes('taken_at', $errorKey, $fieldErrorMap, ['gallery-photo-taken-at-help']) ?>>
        <small id="gallery-photo-taken-at-help" class="field-help">Volitelné. Vyberte skutečné datum pořízení fotografie.</small>
        <?php adminRenderFieldError('taken_at', $errorKey, $fieldErrorMap, $fieldErrorMessages['taken_at']); ?>

        <label for="location_label">Místo pořízení</label>
        <input type="text" id="location_label" name="location_label" maxlength="255" value="<?= h((string)($photo['location_label'] ?? '')) ?>">
      </fieldset>

      <?php if (currentUserHasCapability('content_approve_shared')): ?>
      <div class="admin-field-row">
        <label class="admin-checkbox-label">
          <input type="checkbox" name="is_published" value="1"<?= (int)($photo['is_published'] ?? 1) === 1 ? ' checked' : '' ?>>
          Zveřejnit po schválení fotografie ve veřejném albu
        </label>
      </div>
      <?php else: ?>
        <p>Viditelnost může změnit uživatel s oprávněním schvalovat obsah.</p>
      <?php endif; ?>

      <div class="button-row admin-fieldset-spaced">
        <button type="submit">Uložit změny</button>
        <a href="<?= h($listUrl) ?>">Zrušit</a>
        <a href="<?= BASE_URL ?>/admin/revisions.php?type=gallery_photo&amp;id=<?= (int)$photo['id'] ?>">Historie revizí</a>
        <?php if ($publicPhoto && !empty($album['visible_on_web'])): ?>
          <a href="<?= h((string)$photo['public_path']) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<?= newWindowLinkSrOnlySuffix() ?></a>
        <?php endif; ?>
      </div>
    </fieldset>
  </form>

  <script nonce="<?= cspNonce() ?>">
  (() => {
    const titleInput = document.getElementById('title');
    const slugInput = document.getElementById('slug');
    if (!titleInput || !slugInput) return;

    const transliteration = {
      'á':'a','č':'c','ď':'d','é':'e','ě':'e','í':'i','ň':'n','ó':'o','ř':'r','š':'s','ť':'t','ú':'u','ů':'u','ý':'y','ž':'z',
      'Á':'a','Č':'c','Ď':'d','É':'e','Ě':'e','Í':'i','Ň':'n','Ó':'o','Ř':'r','Š':'s','Ť':'t','Ú':'u','Ů':'u','Ý':'y','Ž':'z'
    };
    const slugify = (value) => value
      .split('')
      .map((char) => transliteration[char] ?? char)
      .join('')
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '');

    let slugTouched = slugInput.value.trim() !== '';
    slugInput.addEventListener('input', () => {
      slugTouched = slugInput.value.trim() !== '';
    });
    titleInput.addEventListener('input', () => {
      if (!slugTouched) {
        slugInput.value = slugify(titleInput.value);
      }
    });
  })();
  </script>
<?php else: ?>
  <form method="post" action="<?= BASE_URL ?>/admin/gallery_photo_save.php"
        enctype="multipart/form-data" novalidate>
    <?php foreach ($filters as $key => $value): ?>
      <input type="hidden" name="<?= h($key) ?>" value="<?= h((string)$value) ?>">
    <?php endforeach; ?>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="album_id" value="<?= (int)$album['id'] ?>">
    <input type="hidden" name="mode" value="upload">

    <fieldset>
      <legend>Nahrání fotografií do alba</legend>

      <label for="photos">Vyberte fotografie</label>
      <input type="file" id="photos" name="photos[]"
             accept="image/jpeg,image/png,image/gif,image/webp"
             multiple required aria-required="true"<?= adminFieldAttributes('photos', $errorKey, $fieldErrorMap, ['gallery-photos-help']) ?>>
      <?php if ($uploadErrors): ?>
        <ul class="error" id="<?= h(adminFieldErrorId('photos')) ?>">
          <?php foreach ($uploadErrors as $reason): ?>
            <li><?= h((string)$reason) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <small id="gallery-photos-help" class="field-help">Můžete vybrat více fotografií najednou. Povolené jsou JPEG, PNG, GIF a WebP do <?= h(koraUploadMaxSizeLabel()) ?> na soubor.</small>

      <p class="admin-description admin-description--muted admin-action-row">Slug se při hromadném nahrání vytvoří automaticky z názvu souboru.</p>
      <?php if ((string)($album['default_credit'] ?? '') !== '' || (string)($album['default_license_label'] ?? '') !== '' || (string)($album['default_license_url'] ?? '') !== ''): ?>
        <p class="admin-description admin-description--muted admin-action-row">Nově nahrané fotografie převezmou výchozí kredit nebo licenci nastavenou u alba.</p>
      <?php endif; ?>

      <div class="button-row admin-fieldset-spaced">
        <button type="submit">Nahrát fotografie</button>
        <a href="<?= h($listUrl) ?>">Zrušit</a>
      </div>
    </fieldset>
  </form>
<?php endif; ?>

<?php adminFooter(); ?>
