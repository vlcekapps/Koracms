<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/settings_shared.php';
requireCapability('settings_manage', 'Přístup odepřen. Pro správu modulů nemáte potřebné oprávnění.');

$moduleKeys = moduleKeysForSettings();
$moduleLabels = moduleSettingsLabels();
$flash = is_array($_SESSION['settings_modules_flash'] ?? null) ? $_SESSION['settings_modules_flash'] : [];
unset($_SESSION['settings_modules_flash']);
$successMessage = trim((string)($flash['success'] ?? ''));

$retentionInput = getSetting('stats_retention_days', '90');
$moduleErrors = [];
$revision = settingsFormRevision(true);
$moduleProblem = (string)($flash['error'] ?? '');
if (requireHttpMethods(['GET', 'HEAD', 'POST']) === 'POST') {
    verifyCsrf();
    $rejectModules = static function (string $message): void {
        $_SESSION['settings_modules_flash'] = ['error' => $message];
        header('Location: ' . BASE_URL . '/admin/settings_modules.php');
        exit;
    };
    $submittedRevision = is_string($_POST['settings_revision'] ?? null) ? $_POST['settings_revision'] : '';
    if (!hash_equals($revision, $submittedRevision)) {
        $rejectModules(settingsRevisionError());
    }
    foreach (array_merge(array_keys(moduleDefaultSettings()), ['visitor_tracking_enabled']) as $field) {
        if (isset($_POST[$field]) && $_POST[$field] !== '1') {
            $rejectModules(settingsRevisionError());
        }
    }
    $retentionInput = is_string($_POST['stats_retention_days'] ?? null) ? trim($_POST['stats_retention_days']) : '';
    $retDays = filter_var($retentionInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 3650]]);
    if ($retDays === false) {
        $moduleErrors[] = 'stats_retention_days';
    } else {
        $pdo = db_connect();
        try {
            $pdo->beginTransaction();
            if (!hash_equals(settingsFormRevision(true, $pdo), $submittedRevision)) {
                $pdo->rollBack();
                $rejectModules(settingsRevisionError());
            }
            foreach ($moduleKeys as $m) {
                $moduleSettingKey = moduleSettingKey($m);
                saveSetting($moduleSettingKey, isset($_POST[$moduleSettingKey]) ? '1' : '0');
            }
            saveSetting('visitor_tracking_enabled', isset($_POST['visitor_tracking_enabled']) ? '1' : '0');
            saveSetting('stats_retention_days', (string)$retDays);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            clearSettingsCache();
            koraLog('error', 'settings_modules_failed', ['code' => $e->getCode()]);
            $rejectModules('Nastavení modulů se nepodařilo uložit. Zkontrolujte aktuální hodnoty a zkuste to znovu.');
        }
        clearSettingsCache();
        logAction('settings_modules_save');
        $_SESSION['settings_modules_flash'] = [
            'success' => 'Nastavení modulů bylo uloženo.',
        ];
        header('Location: ' . BASE_URL . '/admin/settings_modules.php');
        exit;
    }
}

adminHeader('Správa modulů');
?>

<?php if ($moduleProblem !== ''): ?>
  <p class="error" role="alert"><?= h($moduleProblem) ?></p>
<?php elseif ($moduleErrors !== []): ?>
  <p class="error" role="alert">Změny modulů se neuložily. <a href="#stats_retention_days">Opravte dobu uchování návštěv.</a></p>
<?php elseif ($successMessage !== ''): ?>
  <p class="success" role="status"><?= h($successMessage) ?></p>
<?php endif; ?>

<p>Tady zapnete nebo vypnete jednotlivé moduly webu. Aktivní moduly se podle svého nastavení zobrazují návštěvníkům na veřejném webu.</p>

<form method="post" novalidate>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">

  <fieldset>
    <legend>Aktivní moduly</legend>
    <?php foreach ($moduleLabels as $k => $label): ?>
      <?php $moduleSettingKey = moduleSettingKey((string)$k); ?>
      <div>
        <input type="checkbox" id="<?= h($moduleSettingKey) ?>" name="<?= h($moduleSettingKey) ?>" value="1"
               <?= ($moduleErrors ? isset($_POST[$moduleSettingKey]) : isModuleEnabled($k)) ? 'checked' : '' ?>>
        <label for="<?= h($moduleSettingKey) ?>" class="admin-checkbox-label"><?= h($label) ?></label>
      </div>
    <?php endforeach; ?>
  </fieldset>

  <fieldset class="admin-fieldset-spaced">
    <legend>Sledování návštěvnosti</legend>
    <div>
      <input type="checkbox" id="visitor_tracking_enabled" name="visitor_tracking_enabled" value="1"
             <?= ($moduleErrors ? isset($_POST['visitor_tracking_enabled']) : getSetting('visitor_tracking_enabled', '0') === '1') ? 'checked' : '' ?>>
      <label for="visitor_tracking_enabled" class="admin-checkbox-label">Sledovat návštěvnost webu</label>
    </div>
    <p class="field-help">Veřejné statistiky se zobrazí jen tehdy, když je aktivní sledování návštěvnosti a současně zapnete widget <a href="widgets.php">Statistiky návštěvnosti ve Správě widgetů</a>.</p>
    <div class="admin-field-row">
      <label for="stats_retention_days">Uchovávat podrobná data (dní):</label>
      <input type="number" id="stats_retention_days" name="stats_retention_days" min="1" max="3650"
             value="<?= h($retentionInput) ?>" required
             class="admin-input-xs"<?= adminFieldAttributes('stats_retention_days', $moduleErrors, [], ['retention-hint']) ?>>
      <small id="retention-hint" class="field-help">Zadejte 1 až 3650 dní. Zkrácení doby při příštím úklidu trvale odstraní starší podrobné záznamy po uložení souhrnů.</small>
      <?php adminRenderFieldError('stats_retention_days', $moduleErrors, [], 'Zadejte celé číslo od 1 do 3650.'); ?>
    </div>
  </fieldset>

  <input type="hidden" name="settings_revision" value="<?= h($revision) ?>" data-autosave-revision>
  <button type="submit" class="admin-action-row">Uložit moduly</button>
</form>

<?php adminFooter(); ?>
