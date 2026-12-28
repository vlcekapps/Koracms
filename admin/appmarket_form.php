<?php

require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/content_reference_picker.php';
requireCapability('appmarket_manage', 'Přístup odepřen. Pro správu Appmarketu nemáte potřebné oprávnění.');
requireModuleEnabled('appmarket');

$pdo = db_connect();
$id = inputInt('get', 'id');
if (array_key_exists('id', $_GET) && $id === null) {
    $_SESSION['appmarket_notice_error'] = 'Neplatné číslo aplikace. Vyberte aplikaci z přehledu.';
    header('Location: appmarket.php');
    exit;
}
$app = [
    'id' => null,
    'name' => '',
    'slug' => '',
    'package_id' => '',
    'short_description' => '',
    'description' => '',
    'icon_media_id' => null,
    'website_url' => '',
    'support_url' => '',
    'privacy_url' => '',
    'license_label' => '',
    'status' => 'draft',
    'is_featured' => 0,
    'sort_order' => 0,
];
$hasLegacyReleases = false;

if ($id !== null) {
    $existing = appmarketFindApp($pdo, $id);
    if ($existing === null) {
        $_SESSION['appmarket_notice_error'] = 'Aplikace již neexistuje. Vyberte aplikaci z přehledu.';
        header('Location: appmarket.php');
        exit;
    }
    $app = array_merge($app, $existing);
    $releaseCountStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM cms_appmarket_releases WHERE app_id = ? AND COALESCE(metadata_source, '') <> 'manual'"
    );
    $releaseCountStmt->execute([$id]);
    $hasLegacyReleases = (int)$releaseCountStmt->fetchColumn() > 0;
}

$flash = is_array($_SESSION['appmarket_form_flash'] ?? null) ? $_SESSION['appmarket_form_flash'] : [];
if (($flash['app_id'] ?? null) !== $id) {
    $flash = [];
} else {
    unset($_SESSION['appmarket_form_flash']);
}
if (isset($flash['form']) && is_array($flash['form'])) {
    $app = array_merge($app, $flash['form']);
}
if ($hasLegacyReleases && isset($existing)) {
    $app['package_id'] = $existing['package_id'];
}
$errors = isset($flash['errors']) && is_array($flash['errors']) ? $flash['errors'] : [];
$fieldErrors = isset($flash['field_errors']) && is_array($flash['field_errors'])
    ? array_values(array_unique(array_map('strval', $flash['field_errors'])))
    : [];
$fieldErrorMap = [];
foreach ($fieldErrors as $fieldName) {
    $fieldErrorMap[$fieldName] = [$fieldName];
}

$mediaRows = $pdo->query(
    "SELECT id, original_name, alt_text, mime_type
     FROM cms_media
     WHERE visibility = 'public'
       AND mime_type LIKE 'image/%'
     ORDER BY created_at DESC, id DESC
     LIMIT 300"
)->fetchAll();
$selectedScreenshots = [];
if ($id !== null) {
    $screenshotStmt = $pdo->prepare(
        'SELECT media_id FROM cms_appmarket_screenshots WHERE app_id = ? ORDER BY sort_order, id'
    );
    $screenshotStmt->execute([$id]);
    $selectedScreenshots = array_map('intval', $screenshotStmt->fetchAll(PDO::FETCH_COLUMN));
}
if (isset($flash['screenshots']) && is_array($flash['screenshots'])) {
    $selectedScreenshots = array_values(array_unique(array_map('intval', $flash['screenshots'])));
}

// Include selected media beyond the recent-media window so an edit cannot silently remove them.
$mediaById = [];
foreach ($mediaRows as $media) {
    $mediaById[(int)$media['id']] = $media;
}
$selectedMediaIds = $selectedScreenshots;
if ((int)($app['icon_media_id'] ?? 0) > 0) {
    $selectedMediaIds[] = (int)$app['icon_media_id'];
}
$missingMediaIds = array_values(array_diff(array_unique($selectedMediaIds), array_keys($mediaById)));
if ($missingMediaIds !== []) {
    $placeholders = implode(',', array_fill(0, count($missingMediaIds), '?'));
    $selectedMediaStmt = $pdo->prepare(
        "SELECT id, original_name, alt_text, mime_type FROM cms_media
         WHERE id IN ({$placeholders}) AND visibility = 'public' AND mime_type LIKE 'image/%'"
    );
    $selectedMediaStmt->execute($missingMediaIds);
    foreach ($selectedMediaStmt->fetchAll() as $media) {
        $mediaById[(int)$media['id']] = $media;
    }
}
$orderedMedia = [];
foreach ($selectedScreenshots as $mediaId) {
    $orderedMedia[$mediaId] = $mediaById[$mediaId] ?? [
        'id' => $mediaId,
        'original_name' => 'Nedostupný vybraný snímek #' . $mediaId . ' (zrušte výběr nebo obnovte veřejné médium)',
        'alt_text' => '',
        'mime_type' => '',
    ];
}
$mediaRows = array_values($orderedMedia + $mediaById);
$errorFieldTargets = [
    'name' => 'Název',
    'slug' => 'Slug veřejné stránky',
    'short_description' => 'Krátký popis',
    'description' => 'Podrobný popis',
    'website_url' => 'Web aplikace',
    'support_url' => 'Podpora',
    'privacy_url' => 'Ochrana soukromí',
    'license_label' => 'Licence aplikace',
    'icon_media_id' => 'Ikona aplikace',
    'screenshots' => 'Snímky obrazovky',
    'package_id' => 'Android applicationId',
    'sort_order' => 'Pořadí',
    'is_featured' => 'Doporučená aplikace',
];
if ($id !== null && isSuperAdmin()) {
    $errorFieldTargets['status'] = 'Stav aplikace';
}

$fieldMessage = static function (string $fieldName) use ($errors): string {
    foreach ($errors as $error) {
        if (is_array($error) && (string)($error['field'] ?? '') === $fieldName) {
            return (string)($error['message'] ?? '');
        }
    }
    return '';
};

adminHeader($id !== null ? 'Upravit aplikaci' : 'Nová aplikace');
?>
<p><a href="appmarket.php<?= $id !== null ? '?app_id=' . $id . '#appmarket-app-heading' : '' ?>"><span aria-hidden="true">←</span> Zpět na Appmarket</a></p>
<p class="admin-description">Společné údaje softwaru pro všechny platformy. Verzi, platformu, systémové požadavky, soubor a seznam změn zadáte samostatně při aktualizaci verze.</p>

<?php if ($errors !== []): ?>
  <div class="error" role="alert" id="appmarket-form-errors" aria-atomic="true" aria-labelledby="appmarket-form-errors-heading" tabindex="-1">
    <h2 id="appmarket-form-errors-heading">Aplikaci se nepodařilo uložit.</h2>
    <ul>
      <?php foreach ($errors as $error): ?>
        <?php $errorField = is_array($error) ? (string)($error['field'] ?? '') : ''; ?>
        <li>
          <?php if (isset($errorFieldTargets[$errorField])): ?>
            <a href="#<?= h($errorField) ?>"><?= h($errorFieldTargets[$errorField]) ?>: <?= h((string)($error['message'] ?? '')) ?></a>
          <?php else: ?>
            <?= h(is_array($error) ? (string)($error['message'] ?? '') : (string)$error) ?>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<form method="post" action="appmarket_save.php" novalidate<?= $errors !== [] ? ' aria-describedby="appmarket-form-errors"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <?php if ($id !== null): ?>
    <input type="hidden" name="id" value="<?= (int)$id ?>">
  <?php endif; ?>

  <fieldset>
    <legend>Základní údaje aplikace</legend>

    <label for="name">Název (povinné)</label>
    <input type="text" id="name" name="name" required aria-required="true" maxlength="255"
           value="<?= h((string)$app['name']) ?>"<?= adminFieldAttributes('name', $fieldErrors, $fieldErrorMap) ?>>
    <?php adminRenderFieldError('name', $fieldErrors, $fieldErrorMap, $fieldMessage('name')); ?>

    <label for="slug">Slug veřejné stránky, volitelné</label>
    <input type="text" id="slug" name="slug" maxlength="150"
           pattern="[a-z0-9]+(-[a-z0-9]+)*" value="<?= h((string)$app['slug']) ?>"
           <?= adminFieldAttributes('slug', $fieldErrors, $fieldErrorMap, ['appmarket-slug-help']) ?>>
    <small id="appmarket-slug-help" class="field-help">Prázdný slug se vytvoří z názvu. Použijte nejvýše 150 znaků: malá písmena bez diakritiky a číslice, slova oddělte jednou pomlčkou. Změnou slugu se změní veřejná adresa aplikace.</small>
    <?php adminRenderFieldError('slug', $fieldErrors, $fieldErrorMap, $fieldMessage('slug')); ?>

    <label for="short_description">Krátký popis (povinné)</label>
    <textarea id="short_description" name="short_description" rows="3" maxlength="500" required aria-required="true"
              <?= adminFieldAttributes('short_description', $fieldErrors, $fieldErrorMap, ['appmarket-short-description-help']) ?>><?= h((string)$app['short_description']) ?></textarea>
    <small id="appmarket-short-description-help" class="field-help">Stručné vysvětlení účelu aplikace pro katalog a výsledky hledání.</small>
    <?php adminRenderFieldError('short_description', $fieldErrors, $fieldErrorMap, $fieldMessage('short_description')); ?>

    <label for="description">Podrobný popis</label>
    <textarea id="description" name="description" rows="12"<?= in_array('description', $fieldErrors, true)
        ? adminFieldAttributes('description', $fieldErrors, $fieldErrorMap, ['appmarket-description-help'])
        : ' aria-describedby="appmarket-description-help"' ?>><?= h((string)$app['description']) ?></textarea>
    <small id="appmarket-description-help" class="field-help"><?= adminHtmlSnippetSupportMarkup() ?></small>
    <?php adminRenderFieldError('description', $fieldErrors, $fieldErrorMap, $fieldMessage('description')); ?>
  </fieldset>

  <fieldset>
    <legend>Odkazy a licence</legend>
    <p id="appmarket-url-help" class="field-help">Zadejte úplné adresy s http:// nebo https:// bez přihlašovacích údajů, nejvýše 500 znaků. Nepoužité odkazy nechte prázdné.</p>

    <label for="website_url">Web aplikace</label>
    <input type="url" id="website_url" name="website_url" maxlength="500"
           value="<?= h((string)$app['website_url']) ?>" placeholder="https://example.cz"
           <?= adminFieldAttributes('website_url', $fieldErrors, $fieldErrorMap, ['appmarket-url-help']) ?>>
    <?php adminRenderFieldError('website_url', $fieldErrors, $fieldErrorMap, $fieldMessage('website_url')); ?>

    <label for="support_url">Podpora</label>
    <input type="url" id="support_url" name="support_url" maxlength="500"
           value="<?= h((string)$app['support_url']) ?>" placeholder="https://example.cz/podpora"
           <?= adminFieldAttributes('support_url', $fieldErrors, $fieldErrorMap, ['appmarket-url-help']) ?>>
    <?php adminRenderFieldError('support_url', $fieldErrors, $fieldErrorMap, $fieldMessage('support_url')); ?>

    <label for="privacy_url">Ochrana soukromí</label>
    <input type="url" id="privacy_url" name="privacy_url" maxlength="500"
           value="<?= h((string)$app['privacy_url']) ?>" placeholder="https://example.cz/soukromi"
           <?= adminFieldAttributes('privacy_url', $fieldErrors, $fieldErrorMap, ['appmarket-url-help']) ?>>
    <?php adminRenderFieldError('privacy_url', $fieldErrors, $fieldErrorMap, $fieldMessage('privacy_url')); ?>

    <label for="license_label">Licence aplikace</label>
    <input type="text" id="license_label" name="license_label" maxlength="100"
           value="<?= h((string)$app['license_label']) ?>" placeholder="například Proprietární nebo GPL-3.0"
           <?= adminFieldAttributes('license_label', $fieldErrors, $fieldErrorMap) ?>>
    <?php adminRenderFieldError('license_label', $fieldErrors, $fieldErrorMap, $fieldMessage('license_label')); ?>
  </fieldset>

  <fieldset>
    <legend>Obrázky z knihovny médií</legend>

    <label for="icon_media_id">Ikona aplikace</label>
    <select id="icon_media_id" name="icon_media_id"
            <?= adminFieldAttributes('icon_media_id', $fieldErrors, $fieldErrorMap, ['appmarket-icon-help']) ?>>
      <option value="">Bez ikony</option>
      <?php if ((int)($app['icon_media_id'] ?? 0) > 0 && !isset($mediaById[(int)$app['icon_media_id']])): ?>
        <option value="<?= (int)$app['icon_media_id'] ?>" selected>Nedostupná vybraná ikona #<?= (int)$app['icon_media_id'] ?> (vyberte jinou nebo Bez ikony)</option>
      <?php endif; ?>
      <?php foreach ($mediaRows as $media): ?>
        <?php if (!isset($mediaById[(int)$media['id']])) {
            continue;
        } ?>
        <option value="<?= (int)$media['id'] ?>"<?= (int)($app['icon_media_id'] ?? 0) === (int)$media['id'] ? ' selected' : '' ?>>
          <?= h((string)$media['original_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <small id="appmarket-icon-help" class="field-help">Nabízí se 300 nejnovějších veřejných obrázků a dříve vybrané obrázky.</small>
    <?php adminRenderFieldError('icon_media_id', $fieldErrors, $fieldErrorMap, $fieldMessage('icon_media_id')); ?>

    <fieldset id="screenshots" tabindex="-1"<?= adminFieldAttributes('screenshots', $fieldErrors, $fieldErrorMap, ['appmarket-screenshots-help']) ?>>
      <legend>Snímky obrazovky, nejvýše 12</legend>
      <p id="appmarket-screenshots-help" class="field-help">Vybrané snímky jsou uvedené první ve svém uloženém pořadí. Nově vybrané snímky se přidají za ně podle seznamu. Vybrat lze jen veřejné snímky s výstižným alt textem doplněným v knihovně médií.</p>
      <?php if ($mediaRows === []): ?>
        <p>V knihovně médií zatím není žádný veřejný obrázek.</p>
      <?php else: ?>
        <?php foreach ($mediaRows as $media): ?>
          <?php $mediaId = (int)$media['id']; ?>
          <label class="admin-checkbox-label" for="appmarket-screenshot-<?= $mediaId ?>">
            <input type="checkbox" id="appmarket-screenshot-<?= $mediaId ?>" name="screenshot_ids[]"
                   value="<?= $mediaId ?>"<?= in_array($mediaId, $selectedScreenshots, true) ? ' checked' : '' ?>>
            <?= h((string)$media['original_name']) ?>
            <?php if (trim((string)$media['alt_text']) === ''): ?>
              <span>(chybí alt text)</span>
            <?php endif; ?>
          </label>
        <?php endforeach; ?>
      <?php endif; ?>
    </fieldset>
    <?php adminRenderFieldError('screenshots', $fieldErrors, $fieldErrorMap, $fieldMessage('screenshots')); ?>
  </fieldset>

  <details<?= trim((string)$app['package_id']) !== '' || in_array('package_id', $fieldErrors, true) ? ' open' : '' ?>>
    <summary>Pokročilé: kompatibilita s Android update API (volitelné)</summary>
    <fieldset>
      <legend>Identita pro původní Android aktualizace</legend>
      <label for="package_id">Android applicationId (volitelné)</label>
      <input type="text" id="package_id" name="package_id" maxlength="255" spellcheck="false"
             value="<?= h((string)$app['package_id']) ?>"<?= $hasLegacyReleases ? ' readonly' : '' ?>
             <?= adminFieldAttributes('package_id', $fieldErrors, $fieldErrorMap, ['appmarket-package-help']) ?>>
      <small id="appmarket-package-help" class="field-help">
        Pro běžný software nechte prázdné, a to i pro ručně spravovaná vydání pro Android.
        Například <code>cz.example.aplikace</code> vyplňte jen pro původní Android update API.
        <?php if ($hasLegacyReleases): ?>Aplikace má původní Android vydání, proto tuto identitu nelze změnit ani odstranit.<?php endif; ?>
      </small>
      <?php adminRenderFieldError('package_id', $fieldErrors, $fieldErrorMap, $fieldMessage('package_id')); ?>
    </fieldset>
  </details>

  <fieldset>
    <legend>Zobrazení</legend>

    <label for="sort_order">Pořadí</label>
    <input type="text" inputmode="numeric" id="sort_order" name="sort_order"
           value="<?= h((string)$app['sort_order']) ?>"
           <?= adminFieldAttributes('sort_order', $fieldErrors, $fieldErrorMap, ['appmarket-order-help']) ?>>
    <small id="appmarket-order-help" class="field-help">Celé číslo od 0 do 100000. Nižší číslo řadí aplikaci výše. Prázdné pole znamená 0.</small>
    <?php adminRenderFieldError('sort_order', $fieldErrors, $fieldErrorMap, $fieldMessage('sort_order')); ?>

    <label class="admin-checkbox-label" for="is_featured">
      <input type="checkbox" id="is_featured" name="is_featured" value="1"<?= (int)$app['is_featured'] === 1 ? ' checked' : '' ?>
             <?= adminFieldAttributes('is_featured', $fieldErrors, $fieldErrorMap) ?>>
      Doporučená aplikace
    </label>
    <?php adminRenderFieldError('is_featured', $fieldErrors, $fieldErrorMap, $fieldMessage('is_featured')); ?>

    <?php if ($id !== null && isSuperAdmin()): ?>
      <label for="status">Stav aplikace</label>
      <select id="status" name="status"
              <?= adminFieldAttributes('status', $fieldErrors, $fieldErrorMap, ['appmarket-status-help']) ?>>
        <?php foreach (appmarketAppStatusDefinitions() as $statusKey => $statusLabel): ?>
          <option value="<?= h($statusKey) ?>"<?= (string)$app['status'] === $statusKey ? ' selected' : '' ?>><?= h($statusLabel) ?></option>
        <?php endforeach; ?>
      </select>
      <small id="appmarket-status-help" class="field-help">Pro zveřejnění je nutné alespoň jedno zveřejněné vydání splňující podmínky katalogu. Koncept i archivovaná aplikace jsou včetně vydání před veřejností skryté.</small>
      <?php adminRenderFieldError('status', $fieldErrors, $fieldErrorMap, $fieldMessage('status')); ?>
    <?php elseif ($id === null): ?>
      <p>Nová aplikace se uloží jako koncept. První vydání poté přidáte přes Aktualizovat verzi.</p>
    <?php else: ?>
      <p>Stav aplikace: <?= h(appmarketAppStatusDefinitions()[appmarketNormalizeAppStatus((string)$existing['status'])]) ?>. Stav může změnit pouze superadmin.</p>
    <?php endif; ?>
  </fieldset>

  <button type="submit">Uložit aplikaci</button>
</form>

<?php adminFooter(); ?>
