<?php
require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu galerie nemáte potřebné oprávnění.');
requireModuleEnabled('gallery');
$pdo = db_connect();
$id = inputInt('get', 'id');
if ($id === null && isset($_GET['id'])) {
    $_SESSION['admin_content_error'] = 'Album nelze určit. Vyberte ho znovu.';
    header('Location: ' . BASE_URL . '/admin/gallery_albums.php');
    exit;
}
$errorKey = is_string($_GET['err'] ?? null) ? $_GET['err'] : '';
$errorMap = [
    'changed' => 'Album se mezitím změnilo. Nic jsme nepřepsali. Před načtením aktuálního alba si poznamenejte rozepsané změny.',
    'save' => 'Album se nepodařilo uložit. Zkontrolujte zadané údaje a zkuste uložení znovu.',
    'name_length' => 'Zadejte název do 255 znaků.',
    'slug_format' => 'Zadejte platný slug s písmeny nebo číslicemi do 255 znaků, nebo jej ponechte prázdný.',
    'description' => 'Zkraťte popis alba na nejvýše 65 535 bajtů.',
    'credit' => 'Zadejte kredit do 255 znaků.',
    'license_label' => 'Zadejte název licence do 100 znaků.',
    'cover' => 'Vyberte fotografii z tohoto alba nebo automatický náhled.',
    'visibility' => 'Zkontrolujte volbu zveřejnění alba.',
    'required' => 'Album galerie nejde uložit bez názvu. U pole Název alba je konkrétní nápověda.',
    'slug' => 'Slug alba galerie už používá jiné album. U pole Slug adresy je konkrétní nápověda.',
    'parent' => 'Nadřazené album není možné použít. U pole Nadřazené album je konkrétní nápověda.',
    'license_url' => 'Adresa výchozí licence alba není použitelná. U pole Adresa výchozí licence je konkrétní nápověda.',
];
$fieldErrorMap = [
    'name_length' => ['name'],
    'slug_format' => ['slug'],
    'description' => ['description'],
    'credit' => ['default_credit'],
    'license_label' => ['default_license_label'],
    'cover' => ['cover_photo_id'],
    'visibility' => ['is_published'],
    'required' => ['name'],
    'slug' => ['slug'],
    'parent' => ['parent_id'],
    'license_url' => ['default_license_url'],
];
$fieldErrorMessages = [
    'description' => $errorMap['description'],
    'default_credit' => $errorMap['credit'],
    'default_license_label' => $errorMap['license_label'],
    'cover_photo_id' => $errorMap['cover'],
    'is_published' => $errorMap['visibility'],
    'name' => 'Doplňte krátký název alba, například Jarní setkání obce.',
    'slug' => 'Zadejte jiný jedinečný slug z malých písmen, číslic a pomlček, nebo pole nechte prázdné pro automatické vytvoření.',
    'parent_id' => 'Vyberte existující album mimo vlastní podstrom, nebo ponechte nejvyšší úroveň.',
    'default_license_url' => 'Zadejte úplnou adresu licence začínající http:// nebo https://, nebo pole nechte prázdné.',
];

$album = [
    'id' => null,
    'name' => '',
    'slug' => '',
    'description' => '',
    'parent_id' => null,
    'cover_photo_id' => null,
    'default_credit' => '',
    'default_license_label' => '',
    'default_license_url' => '',
];
$albumPublicPath = '';
$review = '';
if ($id !== null) {
    $stmt = $pdo->prepare("SELECT * FROM cms_gallery_albums WHERE id = ? AND deleted_at IS NULL");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        $album = $row;
        $review = galleryAlbumReview($album);
        if ($row['status'] === 'published' && (int)$row['is_published'] === 1
            && galleryHasPublicAncestors($pdo, $row['parent_id'] === null ? null : (int)$row['parent_id'])) {
            $albumPublicPath = galleryAlbumPublicPath($row);
        }
    } else {
        $_SESSION['admin_content_error'] = 'Album už není dostupné. Vyberte jiné album z přehledu.';
        header('Location: ' . BASE_URL . '/admin/gallery_albums.php');
        exit;
    }
}

$flash = adminEditorFormFlashTake('gallery_album', $id);
$conflict = $errorKey === 'changed' || ($flash && ($flash['album_review'] ?? '') !== $review);
if ($conflict) {
    $errorKey = 'changed';
}
$formError = $errorMap[$errorKey] ?? '';
if ($errorKey === 'name_length' || $errorKey === 'slug_format') {
    $fieldErrorMessages[$fieldErrorMap[$errorKey][0]] = $formError;
}
$album = $flash + $album;
$allAlbums = $pdo->query("SELECT id, name, parent_id FROM cms_gallery_albums WHERE deleted_at IS NULL ORDER BY name")->fetchAll();
$parents = [];
foreach ($allAlbums as $candidateAlbum) {
    if ((int)$candidateAlbum['id'] !== $id) {
        $parents[(int)$candidateAlbum['id']] = $candidateAlbum['parent_id'] === null ? null : (int)$candidateAlbum['parent_id'];
    }
}
$availableParents = array_fill_keys(galleryReachableAlbumIds($parents), true);
$photos = [];
if ($id !== null) {
    $stmt = $pdo->prepare(
        "SELECT id, filename, title, slug, caption, alt_text FROM cms_gallery_photos WHERE album_id = ? AND deleted_at IS NULL ORDER BY sort_order, id"
    );
    $stmt->execute([$id]);
    $photos = array_map(
        static fn (array $photo): array => hydrateGalleryPhotoPresentation($photo),
        $stmt->fetchAll()
    );
}

$pageTitle = $id ? 'Upravit album galerie' : 'Nové album galerie';
adminHeader($pageTitle);
?>

<p><a href="<?= BASE_URL ?>/admin/gallery_albums.php"><span aria-hidden="true">←</span> Zpět na alba galerie</a></p>

<?php if ($formError !== ''): ?>
  <div id="form-errors" class="error" role="alert" aria-atomic="true">
    <p><?= h($formError) ?></p>
  </div>
<?php endif; ?>

<form method="post" action="<?= BASE_URL ?>/admin/gallery_album_save.php" novalidate<?= $formError !== '' ? ' aria-describedby="form-errors"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <input type="hidden" name="id" value="<?= (int)$album['id'] ?>">
  <input type="hidden" name="album_review" value="<?= h($conflict ? '' : $review) ?>" data-autosave-revision>

  <fieldset>
    <legend>Údaje o albu</legend>

    <label for="name">Název alba <span aria-hidden="true">*</span></label>
    <input type="text" id="name" name="name" required aria-required="true"
           maxlength="255"<?= adminFieldAttributes('name', $errorKey, $fieldErrorMap) ?>
           value="<?= h((string)$album['name']) ?>">
    <?php adminRenderFieldError('name', $errorKey, $fieldErrorMap, $fieldErrorMessages['name']); ?>

    <label for="slug">Slug adresy</label>
    <input type="text" id="slug" name="slug" maxlength="255"<?= adminFieldAttributes('slug', $errorKey, $fieldErrorMap, ['gallery-album-slug-help']) ?>
           value="<?= h((string)$album['slug']) ?>" inputmode="url" autocapitalize="off" spellcheck="false">
    <small id="gallery-album-slug-help" class="field-help">Adresa se vyplní automaticky podle názvu alba. Pokud ji upravíte ručně, použijte malá písmena, číslice a pomlčky.</small>
    <?php adminRenderFieldError('slug', $errorKey, $fieldErrorMap, $fieldErrorMessages['slug']); ?>

    <label for="description">Popis</label>
    <textarea id="description" name="description" rows="4"<?= adminFieldAttributes('description', $errorKey, $fieldErrorMap) ?>><?= h((string)($album['description'] ?? '')) ?></textarea>
    <?php adminRenderFieldError('description', $errorKey, $fieldErrorMap, $fieldErrorMessages['description']); ?>

    <fieldset class="admin-fieldset-spaced">
      <legend>Výchozí metadata pro nové fotografie</legend>
      <p class="admin-description admin-description--muted">Tyto údaje se použijí jen pro nově nahrané fotografie v tomto albu. Existující fotografie nepřepíšou.</p>

      <label for="default_credit">Výchozí kredit autora</label>
      <input type="text" id="default_credit" name="default_credit" maxlength="255"
             value="<?= h((string)($album['default_credit'] ?? '')) ?>"<?= adminFieldAttributes('default_credit', $errorKey, $fieldErrorMap) ?>>
      <?php adminRenderFieldError('default_credit', $errorKey, $fieldErrorMap, $fieldErrorMessages['default_credit']); ?>

      <label for="default_license_label">Výchozí licence</label>
      <input type="text" id="default_license_label" name="default_license_label" maxlength="100"
             value="<?= h((string)($album['default_license_label'] ?? '')) ?>"<?= adminFieldAttributes('default_license_label', $errorKey, $fieldErrorMap) ?>>
      <?php adminRenderFieldError('default_license_label', $errorKey, $fieldErrorMap, $fieldErrorMessages['default_license_label']); ?>

      <label for="default_license_url">Adresa výchozí licence</label>
      <input type="url" id="default_license_url" name="default_license_url" maxlength="255"
             value="<?= h((string)($album['default_license_url'] ?? '')) ?>"
             placeholder="https://creativecommons.org/licenses/by/4.0/"<?= adminFieldAttributes('default_license_url', $errorKey, $fieldErrorMap, ['gallery-album-license-url-help']) ?>>
      <small id="gallery-album-license-url-help" class="field-help">Volitelné. Použijte úplnou adresu začínající <code>http://</code> nebo <code>https://</code>.</small>
      <?php adminRenderFieldError('default_license_url', $errorKey, $fieldErrorMap, $fieldErrorMessages['default_license_url']); ?>
    </fieldset>

    <label for="parent_id">Nadřazené album</label>
    <select id="parent_id" name="parent_id"<?= adminFieldAttributes('parent_id', $errorKey, $fieldErrorMap) ?>>
      <option value="">— Nejvyšší úroveň —</option>
      <?php foreach ($allAlbums as $candidateAlbum): ?>
        <?php if (!isset($availableParents[(int)$candidateAlbum['id']])) {
            continue;
        } ?>
        <option value="<?= (int)$candidateAlbum['id'] ?>"<?= (string)$album['parent_id'] === (string)$candidateAlbum['id'] ? ' selected' : '' ?>>
          <?= h((string)$candidateAlbum['name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <?php adminRenderFieldError('parent_id', $errorKey, $fieldErrorMap, $fieldErrorMessages['parent_id']); ?>

    <?php if (!empty($photos) || $errorKey === 'cover'): ?>
      <label for="cover_photo_id">Náhledová fotka alba</label>
      <select id="cover_photo_id" name="cover_photo_id"<?= adminFieldAttributes('cover_photo_id', $errorKey, $fieldErrorMap) ?>>
        <option value="">— Automaticky (první fotka) —</option>
        <?php foreach ($photos as $photo): ?>
          <option value="<?= (int)$photo['id'] ?>"<?= (string)$album['cover_photo_id'] === (string)$photo['id'] ? ' selected' : '' ?>>
            <?= h((string)$photo['label']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <?php adminRenderFieldError('cover_photo_id', $errorKey, $fieldErrorMap, $fieldErrorMessages['cover_photo_id']); ?>
    <?php endif; ?>

    <?php if (currentUserHasCapability('content_approve_shared') && ($album['status'] ?? 'published') === 'published'): ?>
    <div class="admin-field-row">
      <label>
        <input type="checkbox" name="is_published" value="1"<?= (int)($album['is_published'] ?? 1) === 1 ? ' checked' : '' ?><?= adminFieldAttributes('is_published', $errorKey, $fieldErrorMap) ?>>
        Publikováno (na webu jen tehdy, jsou-li veřejná i všechna nadřazená alba)
      </label>
      <?php adminRenderFieldError('is_published', $errorKey, $fieldErrorMap, $fieldErrorMessages['is_published']); ?>
    </div>
    <?php else: ?>
      <p>O zveřejnění alba rozhoduje schvalující redaktor.</p>
    <?php endif; ?>

    <div class="button-row admin-action-row">
      <?php if ($conflict): ?>
        <a class="btn" href="<?= BASE_URL ?>/admin/gallery_album_form.php<?= $id ? '?id=' . (int)$id : '' ?>">Načíst aktuální údaje</a>
      <?php else: ?>
        <button type="submit"><?= $id ? 'Uložit změny' : 'Vytvořit album' ?></button>
      <?php endif; ?>
      <a href="<?= BASE_URL ?>/admin/gallery_albums.php">Zrušit</a>
      <?php if ($id !== null): ?>
        <a href="<?= BASE_URL ?>/admin/revisions.php?type=gallery_album&amp;id=<?= (int)$album['id'] ?>">Historie revizí</a>
        <?php if ($albumPublicPath !== ''): ?>
          <a href="<?= h($albumPublicPath) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<?= newWindowLinkSrOnlySuffix() ?></a>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </fieldset>
</form>

<script nonce="<?= cspNonce() ?>">
(() => {
  const nameInput = document.getElementById('name');
  const slugInput = document.getElementById('slug');
  if (!nameInput || !slugInput) return;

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
  nameInput.addEventListener('input', () => {
    if (!slugTouched) {
      slugInput.value = slugify(nameInput.value);
    }
  });
})();
</script>

<?php adminFooter(); ?>
