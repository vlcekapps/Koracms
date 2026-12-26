<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/content_reference_picker.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu souborů ke stažení nemáte potřebné oprávnění.');

$pdo = db_connect();
$id = inputInt('get', 'id');
$download = [
    'id' => null,
    'title' => '',
    'slug' => '',
    'download_type' => 'document',
    'dl_category_id' => null,
    'excerpt' => '',
    'description' => '',
    'image_file' => '',
    'version_label' => '',
    'platform_label' => '',
    'license_label' => '',
    'project_url' => '',
    'release_date' => '',
    'requirements' => '',
    'checksum_sha256' => '',
    'series_key' => '',
    'download_series_id' => null,
    'is_current_version' => 0,
    'external_url' => '',
    'filename' => '',
    'original_name' => '',
    'file_size' => 0,
    'download_count' => 0,
    'is_featured' => 0,
    'is_published' => 1,
    'status' => 'published',
];

if ($id !== null) {
    $stmt = $pdo->prepare("SELECT * FROM cms_downloads WHERE id = ? AND deleted_at IS NULL");
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        header('Location: downloads.php');
        exit;
    }
    $download = array_merge($download, $existing);
}

$download = hydrateDownloadPresentation($download);
$downloadFormFlash = is_array($_SESSION['download_form_flash'] ?? null) ? $_SESSION['download_form_flash'] : [];
$downloadFilesNeedReselect = false;
if (array_key_exists('download_id', $downloadFormFlash) && $downloadFormFlash['download_id'] === $id) {
    unset($_SESSION['download_form_flash']);
    $downloadFormValues = is_array($downloadFormFlash['values'] ?? null) ? $downloadFormFlash['values'] : [];
    // Obnovujeme jen editovatelná data, nikdy soubory, ID ani souhlas s jejich mazáním.
    $downloadEditableFields = [
        'title', 'slug', 'download_type', 'dl_category_id', 'excerpt', 'description',
        'version_label', 'platform_label', 'license_label', 'project_url', 'release_date',
        'requirements', 'checksum_sha256', 'download_series_id', 'is_current_version',
        'external_url', 'is_published', 'is_featured', 'status',
    ];
    $download = array_merge($download, array_intersect_key($downloadFormValues, array_flip($downloadEditableFields)));
    $downloadFilesNeedReselect = !empty($downloadFormFlash['files_need_reselect']);
}
$categories = $pdo->query("SELECT id, name FROM cms_dl_categories ORDER BY name")->fetchAll();
$downloadSeriesOptions = $pdo->query(
    "SELECT id, title, slug, is_active
     FROM cms_download_series
     ORDER BY sort_order, title"
)->fetchAll();
$downloadTypes = downloadTypeDefinitions();
$editorMode = getSetting('content_editor', 'html');
$err = trim((string)($_GET['err'] ?? ''));
$downloadSourceErrorMessage = 'Nahrajte soubor nebo vyplňte externí odkaz ke stažení. U externího odkazu lze zadat http/https adresu nebo doménu bez schématu, kterou CMS uloží jako https://.';
$downloadExternalUrlErrorMessage = 'Externí odkaz ke stažení musí být platná http/https adresa. Lze zadat i doménu bez schématu; CMS ji uloží jako https://.';
$downloadProjectUrlErrorMessage = 'Domovská stránka projektu musí být platná http/https adresa. Lze zadat i doménu bez schématu; CMS ji uloží jako https://. Pokud odkaz nechcete vyplnit, nechte pole prázdné.';
$downloadReleaseDateErrorMessage = 'Datum vydání musí být platné kalendářní datum. Vyberte datum v poli Datum vydání nebo pole nechte prázdné.';
$downloadChecksumErrorMessage = 'SHA-256 checksum musí mít přesně 64 znaků 0-9 a a-f. Mezery CMS ignoruje; u lokálního souboru můžete pole nechat prázdné a CMS checksum dopočítá.';
$downloadFileErrorMessage = 'Nahrajte soubor v povoleném formátu dokumentu, archivu nebo instalačního balíčku, případně místo uploadu vyplňte externí odkaz.';
$downloadImageUploadErrorMessage = 'Náhledový obrázek položky se nepodařilo nahrát. Nahrajte JPEG, PNG, GIF nebo WebP; SVG a jiné formáty CMS nepřijímá. Pokud obrázek nechcete měnit, nechte pole prázdné.';
$errorMessage = match ($err) {
    'required' => 'Položku ke stažení nejde uložit bez názvu. U pole Název je konkrétní nápověda.',
    'slug' => 'Slug položky ke stažení není použitelný. U pole Slug je konkrétní nápověda.',
    'slug_taken' => 'Slug položky ke stažení už používá jiná položka. U pole Slug je konkrétní nápověda.',
    'source' => $downloadSourceErrorMessage,
    'url' => $downloadExternalUrlErrorMessage,
    'project_url' => $downloadProjectUrlErrorMessage,
    'release_date' => $downloadReleaseDateErrorMessage,
    'save' => 'Změny se nepodařilo uložit. Zkontrolujte aktuální podobu položky a zkuste to znovu.',
    'category' => 'Vybraná kategorie není dostupná. Zkontrolujte pole Kategorie.',
    'series' => 'Vybraná série ke stažení není dostupná. U pole Série / řada verzí je konkrétní nápověda.',
    'checksum' => $downloadChecksumErrorMessage,
    'image' => $downloadImageUploadErrorMessage,
    'file' => $downloadFileErrorMessage,
    'file_delete_confirmation' => 'Soubor nebyl odebrán. Pokud ho chcete smazat, znovu potvrďte odebrání stávajícího souboru.',
    'image_delete_confirmation' => 'Náhledový obrázek nebyl odebrán. Pokud ho chcete smazat, znovu potvrďte odebrání stávajícího obrázku.',
    default => '',
};
$fieldErrorMap = [
    'required' => ['title'],
    'slug' => ['slug'],
    'slug_taken' => ['slug'],
    'source' => ['file', 'external_url'],
    'url' => ['external_url'],
    'project_url' => ['project_url'],
    'release_date' => ['release_date'],
    'category' => ['dl_category_id'],
    'series' => ['download_series_id'],
    'checksum' => ['checksum_sha256'],
    'image' => ['download_image'],
    'file' => ['file'],
    'file_delete_confirmation' => ['confirm_download_file_delete'],
    'image_delete_confirmation' => ['confirm_download_image_delete'],
];
$fieldErrorMessages = [
    'title' => 'Doplňte krátký název položky, například Instalační balíček Kora CMS 2.4.',
    'slug' => 'Použijte jedinečný slug z malých písmen, číslic a pomlček, nebo upravte název pro automatické vytvoření.',
    'source' => $downloadSourceErrorMessage,
    'external_url' => $downloadExternalUrlErrorMessage,
    'project_url' => $downloadProjectUrlErrorMessage,
    'release_date' => $downloadReleaseDateErrorMessage,
    'category' => 'Vyberte existující kategorii nebo ponechte položku bez kategorie.',
    'series' => 'Vyberte existující sérii ke stažení, nebo položku ponechte bez série.',
    'checksum_sha256' => $downloadChecksumErrorMessage,
    'download_image' => $downloadImageUploadErrorMessage,
    'file' => $downloadFileErrorMessage,
];
$downloadFileHelpIds = ['download-file-help'];
if ((string)$download['original_name'] !== '') {
    $downloadFileHelpIds[] = 'download-file-current';
}
$downloadImageHelpIds = ['download-image-help'];
if ((string)$download['image_url'] !== '') {
    $downloadImageHelpIds[] = 'download-image-current';
}

adminHeader($id ? 'Upravit položku ke stažení' : 'Nová položka ke stažení');
?>

<?php if ($errorMessage !== ''): ?>
  <p class="error" role="alert" id="form-error" aria-atomic="true"><?= h($errorMessage) ?></p>
<?php endif; ?>

<?php if ($downloadFilesNeedReselect): ?>
  <p class="field-help" role="status">Zadané údaje zůstaly zachované. Soubor a náhledový obrázek je po chybě nutné vybrat znovu; původní soubory se nezměnily.</p>
<?php endif; ?>

<?php if ($id !== null): ?>
  <p><a href="revisions.php?type=download&amp;id=<?= (int)$id ?>">Historie revizí</a></p>
<?php endif; ?>

<p><a href="downloads.php"><span aria-hidden="true">←</span> Zpět na přehled ke stažení</a></p>
<p class="admin-description admin-description--flush admin-description--muted">
  Vytvořte přehlednou kartu ke stažení. Položka může mít lokální soubor, externí odkaz třeba na GitHub Releases, nebo obojí zároveň.
</p>

<form method="post" action="download_save.php" enctype="multipart/form-data" novalidate<?= $errorMessage !== '' ? ' aria-describedby="form-error"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <?php if ($id !== null): ?>
    <input type="hidden" name="id" value="<?= (int)$id ?>">
  <?php endif; ?>

  <fieldset>
    <legend>Základní údaje položky</legend>

    <label for="title">Název <span aria-hidden="true">*</span></label>
    <input type="text" id="title" name="title" required aria-required="true" maxlength="255"
           <?= adminFieldAttributes('title', $err, $fieldErrorMap) ?>
           value="<?= h((string)$download['title']) ?>">
    <?php adminRenderFieldError('title', $err, $fieldErrorMap, $fieldErrorMessages['title']); ?>

    <label for="slug">Slug <span aria-hidden="true">*</span></label>
    <input type="text" id="slug" name="slug" required aria-required="true" maxlength="255"
           pattern="[a-z0-9\-]+"<?= adminFieldAttributes('slug', $err, $fieldErrorMap, ['download-slug-help']) ?>
           value="<?= h((string)$download['slug']) ?>">
    <small id="download-slug-help" class="field-help">Adresa se vyplní automaticky podle názvu položky. Pokud ji upravíte ručně, použijte malá písmena, číslice a pomlčky.</small>
    <?php adminRenderFieldError('slug', $err, $fieldErrorMap, $fieldErrorMessages['slug']); ?>

    <label for="download_type">Typ položky</label>
    <select id="download_type" name="download_type">
      <?php foreach ($downloadTypes as $typeKey => $typeMeta): ?>
        <option value="<?= h($typeKey) ?>"<?= (string)$download['download_type'] === $typeKey ? ' selected' : '' ?>>
          <?= h((string)$typeMeta['label']) ?>
        </option>
      <?php endforeach; ?>
    </select>

    <label for="dl_category_id">Kategorie</label>
    <select id="dl_category_id" name="dl_category_id"<?= adminFieldAttributes('dl_category_id', $err, $fieldErrorMap) ?>>
      <option value="">– bez kategorie –</option>
      <?php foreach ($categories as $category): ?>
        <option value="<?= (int)$category['id'] ?>"
          <?= (int)($download['dl_category_id'] ?? 0) === (int)$category['id'] ? ' selected' : '' ?>>
          <?= h((string)$category['name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <?php adminRenderFieldError('dl_category_id', $err, $fieldErrorMap, $fieldErrorMessages['category']); ?>

    <label for="excerpt">Krátký perex</label>
    <textarea id="excerpt" name="excerpt" rows="3"><?= h((string)$download['excerpt']) ?></textarea>

    <label for="description">Popis položky</label>
    <?php if ($editorMode === 'wysiwyg'): ?>
      <div id="description_editor" class="quill-editor admin-rich-editor-md"></div>
      <textarea id="description" name="description" rows="10" class="visually-hidden" aria-describedby="download-description-help"><?= h((string)$download['description']) ?></textarea>
      <small id="download-description-help" class="field-help">HTML textarea je přístupnější varianta; WYSIWYG je jen volitelný vizuální režim.</small>
    <?php else: ?>
      <textarea id="description" name="description" rows="10" aria-describedby="download-description-help"><?= h((string)$download['description']) ?></textarea>
      <small id="download-description-help" class="field-help"><?= adminHtmlSnippetSupportMarkup() ?></small>
      <?php renderAdminContentReferencePicker('description'); ?>
    <?php endif; ?>
  </fieldset>

  <fieldset>
    <legend>Zdroje a odkazy</legend>

    <label for="file">Soubor ke stažení, volitelné</label>
    <input type="file" id="file" name="file"
           accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.ods,.odp,.zip,.7z,.tar,.gz,.bz2,.txt,.exe,.msi,.apk,.jar,.dmg,.pkg,.deb,.rpm,.appimage"
           <?= adminFieldAttributes('file', $err, $fieldErrorMap, $downloadFileHelpIds, 'download-file-error') ?>>
    <small id="download-file-help" class="field-help">Můžete nahrát dokument, archiv nebo instalační balíček. Pokud software hostujete jinde, stačí místo uploadu vyplnit externí odkaz. U lokálního souboru se SHA-256 checksum dopočítá automaticky.</small>
    <?php if ((string)$download['original_name'] !== ''): ?>
      <small id="download-file-current" class="field-help">Aktuální soubor: <strong><?= h((string)$download['original_name']) ?></strong><?php if ((int)$download['file_size'] > 0): ?> (<?= h(formatFileSize((int)$download['file_size'])) ?>)<?php endif; ?>. Nahrajte nový, pokud ho chcete nahradit.</small>
    <?php endif; ?>
    <?php adminRenderFieldError('file', $err, $fieldErrorMap, $err === 'source' ? $fieldErrorMessages['source'] : $fieldErrorMessages['file'], 'download-file-error'); ?>
    <?php if ((string)$download['filename'] !== ''): ?>
      <div class="admin-field-row">
        <label for="confirm-download-file-delete" class="admin-checkbox-label">
          <input type="checkbox" id="confirm-download-file-delete" name="confirm_download_file_delete" value="1"
                 <?= adminFieldAttributes('confirm_download_file_delete', $err, $fieldErrorMap, ['download-file-delete-help']) ?>>
          Odebrat stávající soubor a ponechat jen detail / externí odkaz
        </label>
        <small id="download-file-delete-help" class="field-help">Potvrzuji trvalé odebrání souboru při uložení. Soubor nepůjde obnovit z koše; položka musí mít jiný zdroj ke stažení.</small>
        <?php adminRenderFieldError('confirm_download_file_delete', $err, $fieldErrorMap, 'Pro odebrání souboru je nutné nové potvrzení.'); ?>
      </div>
    <?php endif; ?>

    <label for="external_url">Externí odkaz ke stažení</label>
    <input type="url" id="external_url" name="external_url" maxlength="255"
           <?= adminFieldAttributes('external_url', $err, $fieldErrorMap, ['download-external-url-help'], 'download-external-url-error') ?>
           placeholder="https://example.com/download"
           value="<?= h((string)$download['external_url']) ?>">
    <small id="download-external-url-help" class="field-help">Externí odkaz může být použit místo uploadu souboru, například pro GitHub Releases, App Store nebo veřejnou stránku balíčku.</small>
    <?php adminRenderFieldError('external_url', $err, $fieldErrorMap, $err === 'source' ? $fieldErrorMessages['source'] : $fieldErrorMessages['external_url'], 'download-external-url-error'); ?>

    <label for="project_url">Domovská stránka projektu</label>
    <input type="url" id="project_url" name="project_url" maxlength="255"
           <?= adminFieldAttributes('project_url', $err, $fieldErrorMap, ['download-project-url-help'], 'download-project-url-error') ?>
           placeholder="https://example.com"
           value="<?= h((string)$download['project_url']) ?>">
    <small id="download-project-url-help" class="field-help">Volitelný odkaz na web projektu, dokumentaci nebo produktovou stránku.</small>
    <?php adminRenderFieldError('project_url', $err, $fieldErrorMap, $fieldErrorMessages['project_url'], 'download-project-url-error'); ?>
  </fieldset>

  <fieldset>
    <legend>Praktické informace a kompatibilita</legend>

    <label for="version_label">Verze</label>
    <input type="text" id="version_label" name="version_label" maxlength="100"
           placeholder="např. 2.4.1"
           value="<?= h((string)$download['version_label']) ?>">

    <label for="release_date">Datum vydání</label>
    <input type="date" id="release_date" name="release_date"
           <?= adminFieldAttributes('release_date', $err, $fieldErrorMap, ['download-release-date-help'], 'download-release-date-error') ?>
           value="<?= h((string)$download['release_date']) ?>">
    <small id="download-release-date-help" class="field-help">Volitelné. Použijte kalendářní datum vydání položky nebo pole nechte prázdné.</small>
    <?php adminRenderFieldError('release_date', $err, $fieldErrorMap, $fieldErrorMessages['release_date'], 'download-release-date-error'); ?>

    <label for="platform_label">Platforma / cílové prostředí</label>
    <input type="text" id="platform_label" name="platform_label" maxlength="100"
           placeholder="např. Windows, Android, PDF, Web"
           value="<?= h((string)$download['platform_label']) ?>">

    <label for="license_label">Licence</label>
    <input type="text" id="license_label" name="license_label" maxlength="100"
           placeholder="např. MIT, GPL, freeware"
           value="<?= h((string)$download['license_label']) ?>">

    <label for="checksum_sha256">SHA-256 checksum</label>
    <input type="text" id="checksum_sha256" name="checksum_sha256" maxlength="64"
           <?= adminFieldAttributes('checksum_sha256', $err, $fieldErrorMap, ['download-checksum-help'], 'download-checksum-error') ?>
           placeholder="64 hexadecimálních znaků"
           value="<?= h((string)$download['checksum_sha256']) ?>">
    <small id="download-checksum-help" class="field-help">Pro lokální soubor se vyplní automaticky při nahrání. U externího odkazu ho můžete doplnit ručně.</small>
    <?php adminRenderFieldError('checksum_sha256', $err, $fieldErrorMap, $fieldErrorMessages['checksum_sha256'], 'download-checksum-error'); ?>

    <label for="download_series_id">Série / řada verzí</label>
    <select id="download_series_id" name="download_series_id"<?= adminFieldAttributes('download_series_id', $err, $fieldErrorMap, ['download-series-help']) ?>>
      <option value="">– bez série –</option>
      <?php foreach ($downloadSeriesOptions as $seriesOption): ?>
        <option value="<?= (int)$seriesOption['id'] ?>"<?= (int)($download['download_series_id'] ?? 0) === (int)$seriesOption['id'] ? ' selected' : '' ?>>
          <?= h((string)$seriesOption['title']) ?><?= (int)$seriesOption['is_active'] === 1 ? '' : ' (skrytá)' ?>
        </option>
      <?php endforeach; ?>
    </select>
    <small id="download-series-help" class="field-help">Série propojí více vydání stejného dokumentu, aplikace nebo balíčku. Spravovat je můžete v části <a href="download_series.php">Série a verze</a>.</small>
    <?php adminRenderFieldError('download_series_id', $err, $fieldErrorMap, $fieldErrorMessages['series']); ?>

    <div class="admin-field-row">
      <label class="admin-checkbox-label">
        <input type="checkbox" name="is_current_version" aria-describedby="download-current-help" value="1"<?= (int)($download['is_current_version'] ?? 0) === 1 ? ' checked' : '' ?>>
        Označit jako aktuální verzi vybrané série
      </label>
    </div>
    <small id="download-current-help" class="field-help">Aktuální může být jen publikovaná a viditelná položka série. Jejím označením nahradíte dosavadní aktuální verzi.</small>

    <label for="requirements">Požadavky a kompatibilita</label>
    <textarea id="requirements" name="requirements" rows="4" aria-describedby="download-requirements-help"><?= h((string)$download['requirements']) ?></textarea>
    <small id="download-requirements-help" class="field-help">Uveďte třeba požadovaný systém, závislosti, podporované verze nebo instalační poznámky.</small>
  </fieldset>

  <fieldset>
    <legend>Náhled a zveřejnění</legend>

    <label for="download_image">Náhledový obrázek</label>
    <input type="file" id="download_image" name="download_image" accept=".jpg,.jpeg,.png,.gif,.webp,image/jpeg,image/png,image/gif,image/webp"
           <?= adminFieldAttributes('download_image', $err, $fieldErrorMap, $downloadImageHelpIds, 'download-image-error') ?>>
    <small id="download-image-help" class="field-help">Volitelné. Hodí se pro detail položky a sdílení odkazu. Nahrajte JPEG, PNG, GIF nebo WebP; SVG a jiné formáty CMS nepřijímá.</small>
    <?php adminRenderFieldError('download_image', $err, $fieldErrorMap, $fieldErrorMessages['download_image'], 'download-image-error'); ?>
    <?php if ((string)$download['image_url'] !== ''): ?>
      <div class="admin-preview-block">
        <img src="<?= h((string)$download['image_url']) ?>" alt="Náhled obrázku" class="admin-image-preview">
      </div>
      <small id="download-image-current" class="field-help">Aktuální náhledový obrázek je nahraný. Nahrajte nový, pokud ho chcete nahradit.</small>
      <label for="confirm-download-image-delete" class="admin-checkbox-label">
        <input type="checkbox" id="confirm-download-image-delete" name="confirm_download_image_delete" value="1"
               <?= adminFieldAttributes('confirm_download_image_delete', $err, $fieldErrorMap, ['download-image-delete-help']) ?>>
        Odebrat stávající náhledový obrázek
      </label>
      <small id="download-image-delete-help" class="field-help">Potvrzuji trvalé odebrání náhledového obrázku při uložení. Obrázek nepůjde obnovit z koše.</small>
      <?php adminRenderFieldError('confirm_download_image_delete', $err, $fieldErrorMap, 'Pro odebrání obrázku je nutné nové potvrzení.'); ?>
    <?php endif; ?>

    <div class="admin-field-row">
      <label class="admin-checkbox-label">
        <input type="checkbox" name="is_featured" value="1"<?= (int)($download['is_featured'] ?? 0) === 1 ? ' checked' : '' ?>>
        Doporučená položka
      </label>
    </div>
    <small class="field-help">Doporučené položky se ve výpisech řadí výš a můžete na ně cílit i filtry.</small>

    <div class="admin-field-row">
      <label class="admin-checkbox-label">
        <input type="checkbox" name="is_published" value="1" aria-describedby="download-published-help"
               <?= (int)($download['is_published'] ?? 1) === 1 ? 'checked' : '' ?>>
        Zveřejnit na webu
      </label>
    </div>
    <small id="download-published-help" class="field-help">Když volbu vypnete, položka se na veřejném webu nezobrazí.</small>
  </fieldset>

  <fieldset class="admin-fieldset-card admin-action-row">
    <legend>Stav publikace</legend>
    <?php $needsReview = !currentUserHasCapability('content_approve_shared') && ($download['status'] ?? '') === 'published'; ?>
    <label for="article_status">Stav</label>
    <?php if ($needsReview): ?>
      <p id="download-review-help">Nemáte oprávnění publikovat. Uložením se položka skryje z webu až do nového schválení.</p>
    <?php endif; ?>
    <select id="article_status" name="article_status"<?= $needsReview ? ' aria-describedby="download-review-help"' : '' ?>>
      <option value="draft"<?= ($download['status'] ?? '') === 'draft' ? ' selected' : '' ?>>Koncept</option>
      <?php if (currentUserHasCapability('content_approve_shared')): ?>
        <option value="published"<?= ($download['status'] ?? 'published') === 'published' ? ' selected' : '' ?>>Publikováno</option>
      <?php endif; ?>
      <option value="pending"<?= $needsReview || ($download['status'] ?? '') === 'pending' ? ' selected' : '' ?>>Čeká na schválení</option>
    </select>
  </fieldset>

  <div class="button-row admin-fieldset-spaced">
    <button type="submit" class="btn"><?= $id !== null ? 'Uložit změny' : 'Přidat položku ke stažení' ?></button>
    <a href="downloads.php">Zrušit</a>
    <?php if ($id !== null && (string)$existing['slug'] !== '' && (string)$existing['status'] === 'published' && (int)($existing['is_published'] ?? 0) === 1): ?>
      <a href="<?= h(downloadPublicPath($existing)) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<?= newWindowLinkSrOnlySuffix() ?></a>
    <?php endif; ?>
  </div>
</form>

<script nonce="<?= cspNonce() ?>">
(() => {
  const titleField = document.getElementById('title');
  const slugField = document.getElementById('slug');
  if (!titleField || !slugField) {
    return;
  }

  const slugify = (value) => value
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '');

  let slugTouched = slugField.value.trim() !== '';
  slugField.addEventListener('input', () => {
    slugTouched = slugField.value.trim() !== '';
  });
  titleField.addEventListener('input', () => {
    if (!slugTouched) {
      slugField.value = slugify(titleField.value);
    }
  });
})();
</script>

<?php if ($editorMode === 'wysiwyg'): ?>
  <link href="https://cdn.jsdelivr.net/npm/quill@2/dist/quill.snow.css" rel="stylesheet">
  <script nonce="<?= cspNonce() ?>" src="https://cdn.jsdelivr.net/npm/quill@2/dist/quill.js"></script>
  <script nonce="<?= cspNonce() ?>">
  (() => {
    const descriptionField = document.getElementById('description');
    const host = document.getElementById('description_editor');
    if (!descriptionField || !host || typeof Quill === 'undefined') {
      return;
    }

    const toolbar = [
      [{ header: [1, 2, 3, false] }],
      ['bold', 'italic', 'underline', 'link'],
      [{ list: 'ordered' }, { list: 'bullet' }],
      ['blockquote', 'code-block'],
      ['clean']
    ];

    const quill = new Quill(host, {
      theme: 'snow',
      modules: { toolbar }
    });

    quill.root.innerHTML = descriptionField.value;
    quill.on('text-change', () => {
      descriptionField.value = quill.root.innerHTML;
    });
  })();
  </script>
<?php endif; ?>

<?php adminFooter(); ?>
