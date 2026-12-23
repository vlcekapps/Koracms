<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/content_reference_picker.php';
requireCapability('settings_manage', 'Přístup odepřen. Pro správu widgetů nemáte potřebné oprávnění.');

require_once dirname(__DIR__) . '/lib/navigation_admin.php';
require_once dirname(__DIR__) . '/lib/widget_admin.php';
requireHttpMethods(['GET', 'HEAD', 'POST']);
$ordering = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($ordering) {
    verifyCsrf();
}
$pdo = db_connect();
$allWidgets = getAllWidgetsByZone();
$available = availableWidgetTypes();
$zones = widgetZoneDefinitions();
$types = widgetTypeDefinitions();
$selectedAddZone = is_string($_GET['zone'] ?? null) ? $_GET['zone'] : 'homepage';
if (!isset($zones[$selectedAddZone])) {
    $selectedAddZone = 'homepage';
}
$deleteError = is_string($_GET['delete_error'] ?? null) ? $_GET['delete_error'] : '';
$deleteErrorWidgetId = inputInt('get', 'delete_error_id');
$deleteErrorMessage = match ($deleteError) {
    'confirm_required' => 'Widget nejde odebrat bez potvrzení kontroly dopadu. U pole Potvrzení odebrání je konkrétní nápověda.',
    'changed' => 'Widget se mezitím změnil nebo už neexistuje. Nic se neodebralo. Zkontrolujte aktuální seznam.',
    'failed' => 'Odebrání se nezdařilo. Obnovte seznam a zkuste to znovu.',
    'invalid' => 'Widget nejde odebrat, protože už není dostupný. Vyberte položku ze seznamu znovu.',
    default => '',
};
$deleteSuccessMessage = ($_GET['deleted'] ?? '') === '1'
    ? 'Widget byl odebrán.'
    : '';

$allBlogs = getAllBlogs();
$allAlbums = [];
$allShows = [];
$allForms = [];
try {
    $allAlbums = $pdo->query(
        "SELECT id, name, deleted_at, (" . galleryAlbumPublicVisibilitySql() . ") AS visible_on_web
         FROM cms_gallery_albums ORDER BY name, id"
    )->fetchAll();
} catch (\PDOException $e) {
}
try {
    $allShows = $pdo->query("SELECT id, title FROM cms_podcast_shows ORDER BY title ASC")->fetchAll();
} catch (\PDOException $e) {
}
try {
    $allForms = $pdo->query("SELECT id, title FROM cms_forms WHERE is_active = 1 ORDER BY title, id")->fetchAll();
} catch (\PDOException $e) {
}

$editId = $ordering ? null : inputInt('get', 'edit');
$editing = null;
$orders = [];
$orderScope = is_string($_POST['order_scope'] ?? null) ? $_POST['order_scope'] : '';
foreach ($zones as $key => $label) {
    $orders[$key] = adminListOrder($pdo, $key, $allWidgets[$key], $ordering && $key === $orderScope ? $_POST : []);
    $allWidgets[$key] = $orders[$key]['items'];
    foreach ($allWidgets[$key] as $entry) {
        if ((int)$entry['id'] === $editId) {
            $editing = $entry;
        }
    }
}
$editorError = match ($_GET['error'] ?? '') {
    'changed' => 'Widget se mezitím změnil nebo už neexistuje. Nic se neuložilo. Otevřete aktuální nastavení.',
    'save' => 'Nastavení se nepodařilo uložit. Zkontrolujte seznam a zkuste to znovu.',
    'add' => 'Widget se nepodařilo přidat. Zkontrolujte dostupné typy a cílovou zónu.',
    default => '',
};
if ($ordering && !isset($zones[$orderScope])) {
    $editorError = 'Neplatná zóna. Pořadí se nezměnilo.';
}
if ($editId !== null && !$editing) {
    $editorError = 'Widget už není v seznamu. Vyberte jiný widget.';
}

$values = $editing ? widgetEditorValues($editing) : [];
$errors = [];
$retry = is_string($_GET['retry'] ?? null) ? $_GET['retry'] : '';
if ($editing && $retry !== '') {
    $draft = $_SESSION['widget_errors'][$retry] ?? null;
    unset($_SESSION['widget_errors'][$retry]);
    if ($draft && $draft['id'] === $editId && hash_equals(widgetReview($editing), $draft['review'])) {
        $values = $draft['values'];
        $errors = $draft['errors'];
    } else {
        $editorError = 'Původní formulář již nelze obnovit. Níže jsou aktuálně uložené údaje.';
    }
}

$choices = [
    'blog_id' => ['Blog', [0 => 'Všechny blogy', -1 => 'Aktuální blog (na blogových stránkách)'] + array_column($allBlogs, 'name', 'id'),
        'Vyberte konkrétní blog, nebo nechte widget reagovat na právě otevřený blog. Mimo blog se při této volbě zobrazí články ze všech blogů.'],
    'source' => ['Zdroj', widgetFeaturedSources(), 'Vyberte, odkud čerpat doporučený obsah.'],
    'album_id' => ['Album', [0 => 'Všechny veřejné fotografie'],
        'Widget zobrazí jen veřejné fotografie. Pokud vybrané album není veřejné nebo je prázdné, widget se nezobrazí.'],
    'show_id' => ['Pořad', [0 => 'Všechny pořady'] + array_column($allShows, 'title', 'id'), 'Na webu se zobrazí jen veřejné epizody.'],
    'form_id' => ['Formulář', [0 => 'Vyberte formulář'] + array_column($allForms, 'title', 'id'), 'Na webu se zobrazí jen aktivní formulář.'],
];
foreach ($allAlbums as $album) {
    if ($album['deleted_at'] === null) {
        $choices['album_id'][1][(int)$album['id']] = $album['name'] . ($album['visible_on_web'] ? '' : ' (neveřejné)');
    }
}
$attrs = static fn (string $name, array $help = []): string => adminFieldAttributes($name, array_keys($errors), [], $help);
$showError = static function (string $name) use ($errors): void {
    adminRenderFieldError($name, array_keys($errors), [], $errors[$name] ?? '');
};

adminHeader('Widgety');
?>
<?php if ($editorError !== ''): ?>
  <p class="error" role="alert" aria-atomic="true"><?= h($editorError) ?></p>
<?php endif; ?>
<?php if ($deleteSuccessMessage !== ''): ?>
  <p class="success" role="status"><?= h($deleteSuccessMessage) ?></p>
<?php endif; ?>
<?php if ($deleteErrorMessage !== ''): ?>
  <p id="widget-delete-error" class="error" role="alert" aria-atomic="true"><?= h($deleteErrorMessage) ?></p>
<?php endif; ?>

<p class="widgets-intro">Přidávejte a nastavujte widgety v jednotlivých zónách webu. Pro přesun do jiné zóny použijte Nastavení. U aktivních widgetů, které se nemohou zobrazit, najdete důvod přímo v seznamu.</p>

<form method="post" action="widget_add.php">
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <fieldset id="widget-add" class="widget-panel">
    <legend>Přidat widget do zóny</legend>
    <div class="widget-add-zone">
      <label for="widget-add-zone">Cílová zóna</label>
      <select id="widget-add-zone" name="zone">
        <?php foreach ($zones as $zoneKey => $zoneLabel): ?>
          <option value="<?= h($zoneKey) ?>"<?= $selectedAddZone === $zoneKey ? ' selected' : '' ?>><?= h($zoneLabel) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="widget-add-actions">
      <?php foreach ($available as $wType => $wDef): ?>
        <button type="submit" class="btn widget-button--compact" name="widget_type" value="<?= h($wType) ?>">Přidat <?= h($wDef['name']) ?></button>
      <?php endforeach; ?>
      <?php if (!$available): ?>
        <p class="field-help widget-empty">Žádné widgety nejsou dostupné. Zkontrolujte <a href="settings_modules.php">správu modulů</a>.</p>
      <?php endif; ?>
    </div>
  </fieldset>
</form>

<?php foreach ($zones as $zoneKey => $zoneLabel): ?>
  <fieldset id="widget-zone-<?= h($zoneKey) ?>" class="widget-panel" tabindex="-1">
    <legend><?= h($zoneLabel) ?></legend>

    <?php if (count($allWidgets[$zoneKey]) > 1 || ($ordering && $orderScope === $zoneKey)): ?>
      <?php adminListOrderForm($zoneKey, $zoneLabel, $orders[$zoneKey]); ?>
    <?php endif; ?>
    <?php if (empty($allWidgets[$zoneKey])): ?>
      <p class="field-help widget-empty">Žádné widgety v této zóně. <a href="widgets.php?zone=<?= h($zoneKey) ?>#widget-add">Vyberte <?= h(mb_strtolower($zoneLabel)) ?> a přidejte první widget</a>.</p>
    <?php else: ?>
      <ol class="widget-sort-list" id="order-<?= h($zoneKey) ?>-list" data-zone="<?= h($zoneKey) ?>">
        <?php foreach ($allWidgets[$zoneKey] as $wIndex => $w):
            $wId = (int)$w['id'];
            $wReview = widgetReview($w);
            $wTypeDef = $types[$w['widget_type']] ?? null;
            $wTypeName = $wTypeDef ? $wTypeDef['name'] : $w['widget_type'];
            $wTitle = trim((string)($w['title'] ?? ''));
            $wDisplayTitle = $wTitle !== '' ? $wTitle : $wTypeName;
            $wZoneLabel = $zones[(string)($w['zone'] ?? '')] ?? (string)($w['zone'] ?? $zoneLabel);
            $wMetaParts = [];
            if ($wTitle !== '' && $wTitle !== $wTypeName) {
                $wMetaParts[] = $wTypeName;
            }
            if (!(int)$w['is_active']) {
                $wMetaParts[] = 'neaktivní';
            }
            $wAvailability = widgetInstanceAvailability($w);
            $wDisplayable = $wAvailability['displayable'];
            $wDisplayWarning = (int)$w['is_active'] === 1 && !$wDisplayable;
            $wDisplayReasons = $wAvailability['reasons'];
            if ($wDisplayWarning) {
                $wMetaParts[] = 'na webu se teď nezobrazí';
            }
            $wDomId = 'widget-item-' . $wId;
            $wTitleId = $wDomId . '-title';
            $wMetaId = $wDomId . '-meta';
            $wWarningId = $wDomId . '-warning';
            $wDeleteConfirmField = 'confirm_widget_delete_' . $wId;
            $wDeleteConfirmId = 'confirm-widget-delete-' . $wId;
            $wDeleteReviewId = 'widget-delete-review-' . $wId;
            $wDeleteFieldErrorId = 'confirm-widget-delete-' . $wId . '-error';
            $wDeleteHasError = $deleteError === 'confirm_required' && $deleteErrorWidgetId === $wId;
            $wDeleteErrorFields = $wDeleteHasError ? [$wDeleteConfirmField] : [];
            $wDescriptionIds = [];
            if ($wMetaParts !== []) {
                $wDescriptionIds[] = $wMetaId;
            }
            if ($wDisplayWarning && $wDisplayReasons !== []) {
                $wDescriptionIds[] = $wWarningId;
            }
            ?>
          <li class="widget-sort-item<?= !(int)$w['is_active'] ? ' widget-sort-item--inactive' : '' ?>"
              data-sort-id="<?= (int)$w['id'] ?>" id="<?= h($wDomId) ?>" tabindex="-1"
              aria-labelledby="<?= h($wTitleId) ?>"<?= $wDescriptionIds !== [] ? ' aria-describedby="' . h(implode(' ', $wDescriptionIds)) . '"' : '' ?>>

            <div class="widget-sort-item__body">
              <?php if (!$ordering && inputInt('get', 'added') === $wId): ?>
                <p class="success" role="status">Widget byl přidán.</p>
              <?php elseif (!$ordering && inputInt('get', 'saved') === $wId): ?>
                <p class="success" role="status">Nastavení widgetu bylo uloženo.</p>
              <?php endif; ?>
              <strong id="<?= h($wTitleId) ?>"><?= h($wDisplayTitle) ?></strong>
              <?php if ($wMetaParts !== []): ?>
                <br><small id="<?= h($wMetaId) ?>" class="widget-sort-item__meta"><?= h(implode(' · ', $wMetaParts)) ?></small>
              <?php endif; ?>
            </div>

            <div class="widget-sort-item__tools">
              <?php if ($wDisplayWarning && $wDisplayReasons !== []): ?>
                <p id="<?= h($wWarningId) ?>" class="field-help widget-sort-item__warning">Na webu se teď nezobrazí: <?= h(implode('; ', $wDisplayReasons)) ?>.</p>
              <?php endif; ?>
              <div class="widget-sort-item__actions">
                <?php if (count($allWidgets[$zoneKey]) > 1): ?>
                  <?php adminOrderButtons('order-' . $zoneKey, (string)$wId, $wDisplayTitle, $wIndex, count($allWidgets[$zoneKey])); ?>
                <?php endif; ?>
                <a class="btn widget-button--compact widget-edit-btn" href="widgets.php?edit=<?= $wId ?>#widget-editor"
                   data-widget-id="<?= $wId ?>" data-widget-review="<?= h($wReview) ?>"
                   data-widget-values="<?= h(json_encode(widgetEditorValues($w), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) ?>">Nastavení<span class="sr-only"> widgetu <?= h($wDisplayTitle) ?></span></a>
                <form method="post" action="widget_delete.php" class="widget-inline-form admin-inline-form" novalidate<?= $wDeleteHasError ? ' aria-describedby="widget-delete-error"' : '' ?>>
                  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                  <input type="hidden" name="widget_id" value="<?= $wId ?>">
                  <input type="hidden" name="widget_review" value="<?= h($wReview) ?>">
                  <fieldset class="admin-inline-fieldset">
                    <legend class="sr-only">Odebrání widgetu <?= h($wDisplayTitle) ?></legend>
                    <p id="<?= h($wDeleteReviewId) ?>" class="field-help field-help--flush">
                      Odebrání odstraní widget <?= h($wDisplayTitle) ?>,
                      typ <?= h((string)$wTypeName) ?>,
                      ze zóny <?= h((string)$wZoneLabel) ?>.
                      <?= (int)$w['is_active'] === 1 ? 'Aktivní widget se přestane zobrazovat na veřejném webu.' : 'Widget je neaktivní, ale jeho nastavení se odstraní trvale.' ?>
                    </p>
                    <label for="<?= h($wDeleteConfirmId) ?>" class="admin-checkbox-label">
                      <input type="checkbox" id="<?= h($wDeleteConfirmId) ?>" name="<?= h($wDeleteConfirmField) ?>" value="1" required aria-required="true"<?= adminFieldAttributes($wDeleteConfirmField, $wDeleteErrorFields, [], [$wDeleteReviewId], $wDeleteFieldErrorId) ?>>
                      Potvrzuji odebrání tohoto widgetu.
                    </label>
                    <?php adminRenderFieldError($wDeleteConfirmField, $wDeleteErrorFields, [], 'Před odebráním widgetu potvrďte, že jste zkontrolovali jeho název, typ, zónu a dopad na veřejné zobrazení.', $wDeleteFieldErrorId); ?>
                    <button type="submit" class="btn btn-danger widget-button--compact"
                            data-confirm="<?= h('Odebrat widget „' . $wDisplayTitle . '“ ze zóny „' . $wZoneLabel . '“?') ?>"><span aria-hidden="true">✕</span><span class="sr-only">Odebrat widget <?= h($wDisplayTitle) ?></span></button>
                  </fieldset>
                </form>
              </div>
            </div>
          </li>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>
  </fieldset>
<?php endforeach; ?>

<?php
$hasField = static fn (string $field): bool => isset($values['widget_' . $field]);
$hiddenField = static fn (bool $visible): string => $visible ? '' : ' hidden aria-hidden="true"';
$disabled = static fn (string $field): string => $hasField($field) ? '' : ' disabled';
$dynamic = $editing && widgetEditorFields($editing['widget_type']) !== [];
?>
<?php if (!$editing): ?>
  <div id="widget-overlay" class="widget-dialog-overlay" hidden></div>
<?php endif; ?>
<section aria-labelledby="widget-dialog-title" aria-describedby="widget-dialog-description"
         <?php if ($editing): ?>id="widget-editor" tabindex="-1" class="widget-panel"
         <?php else: ?>id="widget-dialog" class="widget-dialog" role="dialog" aria-modal="true" hidden<?php endif; ?>>
  <div class="widget-dialog__header">
    <h2 id="widget-dialog-title" class="widget-dialog__title">Nastavení widgetu<?= $editing ? ': ' . h($editing['title'] ?: ($types[$editing['widget_type']]['name'] ?? 'Widget')) : '' ?></h2>
    <?php if (!$editing): ?>
      <button type="button" id="widget-dialog-close" class="btn"><span aria-hidden="true">✕</span><span class="sr-only">Zavřít dialog</span></button>
    <?php endif; ?>
  </div>
  <p id="widget-dialog-description" class="field-help widget-dialog__description">Při změně zóny se widget zařadí na konec nové zóny.</p>
  <?php if ($errors): ?><p class="error" role="alert" aria-atomic="true">Nastavení se neuložilo. Opravte označená pole.</p><?php endif; ?>
  <form method="post" action="widget_save.php" novalidate id="widget-dialog-form">
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="widget_id" id="wd-id" value="<?= (int)$editId ?>">
    <input type="hidden" name="widget_review" id="wd-review" value="<?= $editing ? h(widgetReview($editing)) : '' ?>">
    <fieldset id="wd-basic-fieldset" class="widget-dialog-fieldset">
      <legend>Základní nastavení widgetu</legend>
      <label for="wd-title">Název widgetu</label>
      <input type="text" id="wd-title" name="title" maxlength="255" value="<?= h($values['title'] ?? '') ?>"<?= $attrs('title') ?>>
      <?php $showError('title'); ?>
      <label for="wd-zone">Zóna</label>
      <select id="wd-zone" name="zone"<?= $attrs('zone') ?>>
        <?php foreach ($zones as $zk => $zl): ?>
          <option value="<?= h($zk) ?>"<?= ($values['zone'] ?? $editing['zone'] ?? '') === $zk ? ' selected' : '' ?>><?= h($zl) ?></option>
        <?php endforeach; ?>
      </select>
      <?php $showError('zone'); ?>
      <label class="widget-dialog-checkbox">
        <input type="checkbox" name="is_active" value="1" id="wd-active"<?= ($values['is_active'] ?? '0') === '1' ? ' checked' : '' ?><?= $attrs('is_active') ?>> Aktivní
      </label>
      <?php $showError('is_active'); ?>
    </fieldset>
    <fieldset id="wd-dynamic-fieldset" class="widget-dialog-fieldset widget-dialog-fieldset--dynamic" aria-describedby="wd-dynamic-help"<?= $hiddenField($dynamic) ?>>
      <legend id="wd-dynamic-legend">Doplňující nastavení widgetu</legend>
      <p id="wd-dynamic-help" class="field-help widget-dialog__description">Zobrazují se jen pole pro tento typ widgetu.</p>
      <div class="widget-dialog-field" data-setting="widget_count"<?= $hiddenField($hasField('count')) ?>>
        <label for="wd-count">Počet položek (1 až 50)</label>
        <input type="number" id="wd-count" class="widget-dialog-number-input" name="widget_count" min="1" max="50" value="<?= h($values['widget_count'] ?? '5') ?>"<?= $disabled('count') . $attrs('widget_count') ?>>
        <?php $showError('widget_count'); ?>
      </div>
      <?php foreach ($choices as $field => [$label, $options, $help]):
          $key = 'widget_' . $field;
          $fieldId = 'wd-' . str_replace('_id', '', $field);
          $helpId = $fieldId . '-help';
          $value = $values[$key] ?? '';
          ?>
        <div class="widget-dialog-field widget-dialog-field--compact" data-setting="<?= h($key) ?>"<?= $hiddenField($hasField($field)) ?>>
          <label for="<?= h($fieldId) ?>"><?= h($label) ?></label>
          <select id="<?= h($fieldId) ?>" name="<?= h($key) ?>"<?= $disabled($field) . $attrs($key, [$helpId]) ?>>
            <?php if ($hasField($field) && !isset($options[$value])): ?>
              <option value="<?= h($value) ?>" selected>Nedostupná volba, vyberte jinou pro změnu</option>
            <?php endif; ?>
            <?php foreach ($options as $option => $text): ?>
              <option value="<?= h((string)$option) ?>"<?= $value === (string)$option ? ' selected' : '' ?>><?= h($text) ?></option>
            <?php endforeach; ?>
          </select>
          <small id="<?= h($helpId) ?>" class="field-help"><?= h($help) ?></small>
          <?php $showError($key); ?>
        </div>
      <?php endforeach; ?>
      <div class="widget-dialog-field" data-setting="widget_cta_text"<?= $hiddenField($hasField('cta_text')) ?>>
        <label for="wd-cta">Úvodní text widgetu</label>
        <input type="text" id="wd-cta" name="widget_cta_text" maxlength="500" value="<?= h($values['widget_cta_text'] ?? '') ?>"<?= $disabled('cta_text') . $attrs('widget_cta_text', ['wd-cta-help']) ?>>
        <small id="wd-cta-help" class="field-help">Krátký text nad vyhledáváním nebo odkazem na odběr newsletteru.</small>
        <?php $showError('widget_cta_text'); ?>
      </div>
      <div class="widget-dialog-field" data-setting="widget_content"<?= $hiddenField($hasField('content')) ?>>
        <label for="wd-content">HTML obsah</label>
        <textarea id="wd-content" name="widget_content" rows="6"<?= $disabled('content') . $attrs('widget_content', ['wd-content-help']) ?>><?= h($values['widget_content'] ?? '') ?></textarea>
        <small id="wd-content-help" class="field-help"><?= adminHtmlSnippetSupportMarkup() ?></small>
        <?php $showError('widget_content'); ?>
        <?php if (!$editing || $hasField('content')) {
            renderAdminContentReferencePicker('wd-content');
        } ?>
      </div>
      <div class="widget-dialog-field" data-setting="widget_social_facebook"<?= $hiddenField($hasField('social_facebook')) ?>>
        <fieldset class="widget-dialog-fieldset widget-dialog-fieldset--nested">
          <legend>Odkazy na sociální sítě</legend>
          <p id="wd-social-help" class="field-help widget-dialog__description">Vyplňte jen odkazy, které chcete zobrazit. Bez odkazů se widget na webu nezobrazí.</p>
          <?php foreach (widgetSocialLinkDefinitions() as $socialSettingKey => $socialLabel):
              $socialFieldId = 'wd-' . str_replace('_', '-', $socialSettingKey);
              $key = 'widget_' . $socialSettingKey;
              ?>
            <label for="<?= h($socialFieldId) ?>"><?= h($socialLabel) ?></label>
            <input type="url" id="<?= h($socialFieldId) ?>" name="widget_<?= h($socialSettingKey) ?>" placeholder="https://" value="<?= h($values[$key] ?? '') ?>"<?= $disabled($socialSettingKey) . $attrs($key, ['wd-social-help']) ?>>
            <?php $showError($key); ?>
          <?php endforeach; ?>
        </fieldset>
      </div>
    </fieldset>
    <div class="button-row widget-dialog-actions">
      <button type="submit" class="btn">Uložit</button>
      <?php if ($editing): ?>
        <a class="btn" href="widgets.php#widget-item-<?= (int)$editId ?>">Zrušit</a>
      <?php else: ?>
        <button type="button" id="widget-dialog-cancel" class="btn">Zrušit</button>
      <?php endif; ?>
    </div>
  </form>
</section>
<script src="<?= h(BASE_URL . '/admin/assets/navigation.js?v=' . rawurlencode(KORA_VERSION)) ?>" nonce="<?= cspNonce() ?>"></script>
<?php if (!$editing): ?>
<script nonce="<?= cspNonce() ?>">
(function(){
  var overlay = document.getElementById('widget-overlay');
  var dialog = document.getElementById('widget-dialog');
  var lastTrigger = null;

  function getDialogFocusableElements() {
    return Array.from(dialog.querySelectorAll('a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'))
      .filter(function(el){ return !el.hidden && el.offsetParent !== null; });
  }

  function openDialog(btn) {
    var values = JSON.parse(btn.dataset.widgetValues);
    lastTrigger = btn;
    document.getElementById('wd-id').value = btn.dataset.widgetId;
    document.getElementById('wd-review').value = btn.dataset.widgetReview;
    document.getElementById('wd-title').value = values.title;
    document.getElementById('wd-zone').value = values.zone;
    document.getElementById('wd-active').checked = values.is_active === '1';
    document.getElementById('widget-dialog-title').textContent = 'Nastavení widgetu: ' + btn.closest('[data-sort-id]').querySelector('strong').textContent;
    var dynamic = false;
    dialog.querySelectorAll('[data-setting]').forEach(function(field) {
      var visible = Object.prototype.hasOwnProperty.call(values, field.dataset.setting);
      field.hidden = !visible;
      field.setAttribute('aria-hidden', visible ? 'false' : 'true');
      if (visible) dynamic = true;
      field.querySelectorAll('[name]').forEach(function(el) {
        el.disabled = !visible;
        if (!visible) return;
        var missing = el.querySelector('[data-missing]');
        if (missing) missing.remove();
        el.value = values[el.name];
        if (el.tagName === 'SELECT' && el.selectedIndex < 0) {
          var option = new Option('Nedostupná volba, vyberte jinou pro změnu', values[el.name], false, true);
          option.dataset.missing = '1';
          el.add(option);
        }
      });
    });
    var group = document.getElementById('wd-dynamic-fieldset');
    group.hidden = !dynamic;
    group.setAttribute('aria-hidden', dynamic ? 'false' : 'true');
    document.body.classList.add('admin-modal-open');
    overlay.hidden = false;
    dialog.hidden = false;
    btn.setAttribute('aria-expanded', 'true');
    window.requestAnimationFrame(function () { document.getElementById('wd-title').focus(); });
  }

  function closeDialog() {
    if (lastTrigger) lastTrigger.setAttribute('aria-expanded', 'false');
    document.body.classList.remove('admin-modal-open');
    overlay.hidden = true;
    dialog.hidden = true;
    if (lastTrigger) lastTrigger.focus();
  }

  document.querySelectorAll('.widget-edit-btn').forEach(function(btn){
    btn.setAttribute('aria-controls', 'widget-dialog');
    btn.setAttribute('aria-expanded', 'false');
    btn.setAttribute('aria-haspopup', 'dialog');
    btn.addEventListener('click', function(event){
      if (event.ctrlKey || event.shiftKey || event.altKey || event.metaKey || event.button) return;
      openDialog(this);
      event.preventDefault();
    });
  });
  document.getElementById('widget-dialog-close').addEventListener('click', closeDialog);
  document.getElementById('widget-dialog-cancel').addEventListener('click', closeDialog);
  overlay.addEventListener('click', closeDialog);
  dialog.addEventListener('keydown', function(e){
    if (e.defaultPrevented) return;
    if (e.key === 'Escape') { e.preventDefault(); closeDialog(); }
    if (e.key === 'Tab') {
      var focusable = getDialogFocusableElements();
      if (focusable.length === 0) return;
      if (e.shiftKey && document.activeElement === focusable[0]) { e.preventDefault(); focusable[focusable.length-1].focus(); }
      else if (!e.shiftKey && document.activeElement === focusable[focusable.length-1]) { e.preventDefault(); focusable[0].focus(); }
    }
  });
})();
</script>
<?php endif; ?>
<?php adminFooter(); ?>
