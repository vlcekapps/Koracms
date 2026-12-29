<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/settings_shared.php';
requireSuperAdmin();
requireHttpMethods(['GET', 'HEAD', 'POST']);
sendAdminNoStoreHeaders();

/**
 * @return array{
 *   availableThemeKeys: list<string>,
 *   themeManifests: array<string, array<string, mixed>>,
 *   configuredTheme: string,
 *   effectiveTheme: string,
 *   usingFallback: bool
 * }
 */
function themeAdminCatalogState(): array
{
    $availableThemeKeys = availableThemes();

    $themeManifests = [];
    foreach ($availableThemeKeys as $themeKey) {
        $themeManifests[$themeKey] = themeManifest($themeKey);
    }

    $configuredTheme = trim(getSetting('active_theme', defaultThemeName()));
    if ($configuredTheme === '') {
        $configuredTheme = defaultThemeName();
    }

    $effectiveTheme = resolveThemeName($configuredTheme);

    return [
        'availableThemeKeys' => $availableThemeKeys,
        'themeManifests' => $themeManifests,
        'configuredTheme' => $configuredTheme,
        'effectiveTheme' => $effectiveTheme,
        'usingFallback' => $configuredTheme !== $effectiveTheme,
    ];
}

function themeAdminPost(string $name): string
{
    return is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';
}

function themeAdminRevision(string $themeKey, ?PDO $lock = null): string
{
    $keys = array_merge(['active_theme', 'site_profile', themeSettingStorageKey($themeKey)], array_keys(moduleDefaultSettings()));
    $context = serialize(['theme', $themeKey, themeSettingDefinitions($themeKey), themePreviewData()]);
    return settingsRevisionForKeys($keys, $context, $lock);
}

function themeAdminHasDraft(): bool
{
    $preview = themePreviewData();
    return $preview !== [] && $preview['settings'] !== themePersistedSettingsValues($preview['theme']);
}

function themeAdminReturn(string $message, bool $error = false): void
{
    $_SESSION['theme_admin_flash'] = [$message, $error];
    header('Location: ' . BASE_URL . '/admin/themes.php', true, 303);
    exit;
}

// Check the revision again under the same row locks used by site settings.
function themeAdminCommit(string $themeKey, callable $write): void
{
    $pdo = db_connect();
    try {
        $pdo->beginTransaction();
        if (!hash_equals(themeAdminRevision($themeKey, $pdo), themeAdminPost('theme_revision'))) {
            $pdo->rollBack();
            themeAdminReturn(settingsRevisionError(), true);
        }
        $write();
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        clearSettingsCache();
        koraLog('error', 'theme_save_failed', ['code' => $exception->getCode()]);
        themeAdminReturn('Vzhled se nepodařilo uložit. Zkontrolujte aktuální nastavení a zkuste to znovu.', true);
    }
}

$successMessage = '';
$submittedSettings = [];
$errors = [];
$themeFieldErrors = [];
$themeFieldErrorMessages = [];
$previewRedirectDefault = BASE_URL . '/index.php';
$lastExportThemeKey = '';

[
    'availableThemeKeys' => $availableThemeKeys,
    'themeManifests' => $themeManifests,
    'configuredTheme' => $configuredTheme,
    'effectiveTheme' => $effectiveTheme,
    'usingFallback' => $usingFallback,
] = themeAdminCatalogState();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $formAction = themeAdminPost('form_action');
    $previewRedirect = internalRedirectTarget(themeAdminPost('preview_redirect'), $previewRedirectDefault);
    $previewData = themePreviewData();
    $previewThemeKey = (string)($previewData['theme'] ?? '');
    $previewIsActive = $previewThemeKey !== '';
    $currentThemeKey = $previewIsActive ? $previewThemeKey : $effectiveTheme;
    $editingActions = ['save_theme_settings', 'reset_theme_settings', 'preview_theme_settings'];
    if (in_array($formAction, [...$editingActions, 'activate_theme', 'preview_theme', 'clear_preview'], true)
        && !hash_equals(themeAdminRevision($currentThemeKey), themeAdminPost('theme_revision'))) {
        themeAdminReturn(settingsRevisionError(), true);
    }

    if ($formAction === 'activate_theme' || $formAction === 'preview_theme') {
        $selectedTheme = themeAdminPost('active_theme');
        if (!in_array($selectedTheme, $availableThemeKeys, true)) {
            $errors[] = 'Vybranou šablonu nejde použít. U výběru aktivní šablony je konkrétní nápověda.';
            $themeFieldErrors[] = 'active_theme';
            $themeFieldErrorMessages['active_theme'] = 'Vyberte některou z dostupných šablon v katalogu.';
        } elseif (themeAdminHasDraft() && ($formAction === 'activate_theme' || $selectedTheme !== $previewThemeKey)) {
            $errors[] = 'V náhledu máte neuložené změny. Nejdříve je uložte, nebo ukončete náhled bez uložení.';
            $themeFieldErrors[] = 'active_theme';
            $themeFieldErrorMessages['active_theme'] = 'Změny vzhledu uložíte pod katalogem šablon.';
        }

        if ($errors === []) {
            if ($formAction === 'activate_theme') {
                $profileDetached = siteProfileShouldDetachForTheme(currentSiteProfileKey(), $selectedTheme);
                themeAdminCommit($currentThemeKey, static function () use ($selectedTheme, $profileDetached): void {
                    saveSetting('active_theme', $selectedTheme);
                    if ($profileDetached) {
                        saveSetting('site_profile', 'custom');
                    }
                    logAction('theme_activate', 'theme=' . $selectedTheme);
                });
                clearThemePreview();
                $successMessage = 'Aktivní šablona byla uložena.';
                if ($profileDetached) {
                    $successMessage .= ' Profil webu byl přepnut na Vlastní profil, aby se ruční volba šablony nepřepisovala doporučeným presetem.';
                }
                themeAdminReturn($successMessage);
            } else {
                setThemePreview($selectedTheme, themeSettingsValues($selectedTheme));
                logAction('theme_preview_start', 'theme=' . $selectedTheme . ';source=theme');
                header('Location: ' . $previewRedirect);
                exit;
            }
        }
    } elseif (in_array($formAction, $editingActions, true)) {
        $postedThemeKey = themeAdminPost('theme_key');
        if ($postedThemeKey !== $currentThemeKey || !in_array($postedThemeKey, $availableThemeKeys, true)) {
            $errors[] = 'Vzhled vybrané šablony nejde uložit, protože šablona už není dostupná. Obnovte stránku a vyberte dostupnou šablonu.';
            $themeFieldErrors[] = 'theme_key';
            $themeFieldErrorMessages['theme_key'] = 'Obnovte stránku a upravte některou z dostupných šablon.';
        } elseif ($formAction === 'reset_theme_settings') {
            if (($_POST['confirm_theme_reset'] ?? null) !== '1') {
                $errors[] = 'Potvrďte, že chcete nahradit uložený vzhled výchozími hodnotami.';
                $themeFieldErrors[] = 'confirm_theme_reset';
                $themeFieldErrorMessages['confirm_theme_reset'] = 'Bez vašeho potvrzení se vzhled nezmění.';
            } else {
                themeAdminCommit($postedThemeKey, static function () use ($postedThemeKey): void {
                    resetThemeSettings($postedThemeKey);
                    logAction('theme_settings_reset', 'theme=' . $postedThemeKey);
                });
                if ($previewIsActive) {
                    setThemePreview($postedThemeKey, themeDefaultSettings($postedThemeKey));
                }
                themeAdminReturn('Vzhled vybrané šablony byl vrácen na výchozí hodnoty.');
            }
        } else {
            $submittedSettings = is_array($_POST['theme_settings'] ?? null) ? $_POST['theme_settings'] : [];
            $definitions = themeSettingDefinitions($postedThemeKey);
            $previous = themeSettingsValues($postedThemeKey);
            foreach ($definitions as $key => $definition) {
                if (!themeSettingIsAvailable($definition)) {
                    continue;
                }
                if ($definition['type'] === 'select') {
                    $available = themeAvailableSelectOptions($definition);
                    if ($available === []) {
                        continue;
                    }
                    if (($submittedSettings[$key] ?? null) === '' && !isset($available[$previous[$key]])) {
                        // The stored option requires a disabled module. Leave it untouched.
                        unset($submittedSettings[$key]);
                        continue;
                    }
                }
                if (!array_key_exists($key, $submittedSettings)) {
                    themeAdminReturn(settingsRevisionError(), true);
                }
            }

            $validation = themeSettingsValidation($submittedSettings, $postedThemeKey);

            if (!empty($validation['errors'])) {
                foreach ($validation['errors'] as $settingKey => $errorMessage) {
                    $label = $definitions[$settingKey]['label'] ?? $settingKey;
                    $themeSettingField = 'theme_setting_' . $settingKey;
                    $errors[] = $label . ' nejde uložit. U příslušného nastavení vzhledu je konkrétní nápověda.';
                    $themeFieldErrors[] = $themeSettingField;
                    $themeFieldErrorMessages[$themeSettingField] = $errorMessage . ' Upravte hodnotu podle nápovědy u pole nebo obnovte výchozí vzhled.';
                }
            } elseif ($formAction === 'save_theme_settings') {
                themeAdminCommit($postedThemeKey, static function () use ($validation, $postedThemeKey): void {
                    saveThemeSettings($validation['values'], $postedThemeKey);
                    logAction('theme_settings_save', 'theme=' . $postedThemeKey);
                });
                if ($previewIsActive) {
                    setThemePreview($postedThemeKey, $validation['values']);
                }
                themeAdminReturn('Vzhled vybrané šablony byl uložen.');
            } else {
                setThemePreview($postedThemeKey, $validation['values']);
                logAction('theme_preview_start', 'theme=' . $postedThemeKey . ';source=settings');
                header('Location: ' . $previewRedirect);
                exit;
            }
        }
    } elseif ($formAction === 'import_theme_package') {
        $importResult = themeImportPortablePackageUpload($_FILES['theme_package'] ?? null);
        if (!$importResult['ok']) {
            $errors[] = 'ZIP balíček šablony nejde importovat. U pole Soubor ZIP je konkrétní nápověda.';
            $themeFieldErrors[] = 'theme_package';
            $themeFieldErrorMessages['theme_package'] = implode(' ', array_map('strval', (array)$importResult['errors']))
                . ' Vyberte portable ZIP balíček s jedním kořenovým adresářem, manifestem theme.json a assets/public.css.';
        } else {
            $importThemeKey = (string)($importResult['theme_key'] ?? '');
            logAction('theme_import', 'theme=' . $importThemeKey);
            themeAdminReturn('ZIP balíček byl bezpečně importován jako šablona ' . $importThemeKey . '.');
        }
    } elseif ($formAction === 'export_theme_package') {
        $exportThemeKey = themeAdminPost('export_theme');
        $lastExportThemeKey = $exportThemeKey;
        $confirmThemeExport = isset($_POST['confirm_theme_export'])
            && $_POST['confirm_theme_export'] === '1';
        if (!in_array($exportThemeKey, $availableThemeKeys, true)) {
            $errors[] = 'Vybranou šablonu nejde exportovat. U pole Šablona k exportu je konkrétní nápověda.';
            $themeFieldErrors[] = 'export_theme';
            $themeFieldErrorMessages['export_theme'] = 'Vyberte některou z dostupných šablon v seznamu a export spusťte znovu.';
        } elseif (!$confirmThemeExport) {
            $errors[] = 'ZIP balíček šablony nejde stáhnout bez potvrzení kontroly balíčku. U pole Potvrzení exportu je konkrétní nápověda.';
            $themeFieldErrors[] = 'confirm_theme_export';
            $themeFieldErrorMessages['confirm_theme_export'] = 'Před stažením potvrďte, že jste zkontrolovali vybranou šablonu a rozumíte obsahu exportu.';
        } else {
            $exportResult = themeBuildPortablePackage($exportThemeKey);
            if (!$exportResult['ok']) {
                $errors[] = 'ZIP balíček šablony se nepodařilo vytvořit. U pole Šablona k exportu je konkrétní nápověda.';
                $themeFieldErrors[] = 'export_theme';
                $themeFieldErrorMessages['export_theme'] = implode(' ', array_map('strval', (array)$exportResult['errors']))
                    . ' Zkuste vybrat jinou šablonu nebo zkontrolovat soubory šablony.';
            } else {
                logAction('theme_export', 'theme=' . $exportThemeKey);
                $exportPath = (string)$exportResult['path'];
                $exportSize = filesize($exportPath);
                sendAdminAttachmentHeaders(
                    'application/zip',
                    basename((string)$exportResult['filename']),
                    is_int($exportSize) ? $exportSize : null
                );
                readfile($exportPath);
                @unlink($exportPath);
                exit;
            }
        }
    } elseif ($formAction === 'clear_preview') {
        clearThemePreview();
        logAction('theme_preview_stop');
        themeAdminReturn('Živý náhled byl ukončen.');
    } else {
        $errors[] = 'Akce formuláře není platná. Vraťte se na stránku šablon a použijte jedno z dostupných tlačítek.';
    }
} elseif (isset($_SESSION['theme_admin_flash'])) {
    [$message, $isError] = $_SESSION['theme_admin_flash'];
    unset($_SESSION['theme_admin_flash']);
    if ($isError) {
        $errors[] = $message;
    } else {
        $successMessage = $message;
    }
}

[
    'availableThemeKeys' => $availableThemeKeys,
    'themeManifests' => $themeManifests,
    'configuredTheme' => $configuredTheme,
    'effectiveTheme' => $effectiveTheme,
    'usingFallback' => $usingFallback,
] = themeAdminCatalogState();
$previewData = themePreviewData();
$previewThemeKey = (string)($previewData['theme'] ?? '');
$previewIsActive = $previewThemeKey !== '';
$selectedTheme = $previewIsActive ? $previewThemeKey : ($usingFallback ? $effectiveTheme : $configuredTheme);
$editableTheme = $previewIsActive ? $previewThemeKey : $effectiveTheme;
$editableManifest = $themeManifests[$editableTheme] ?? themeManifest($editableTheme);
$themeSettingDefinitions = themeSettingDefinitions($editableTheme);
$themeSettingValues = $previewIsActive && !empty($previewData['settings'])
    ? $previewData['settings']
    : themeSettingsValues($editableTheme);
$themeRevision = themeAdminRevision($editableTheme);
$previewHasDraft = themeAdminHasDraft();
if (!empty($_SESSION['cms_theme_preview_expired'])) {
    $errors[] = 'Původní náhled skončil, protože se šablona změnila nebo už není dostupná. Zkontrolujte aktuální vzhled.';
    unset($_SESSION['cms_theme_preview_expired']);
}
$exportThemeDefault = $availableThemeKeys[0] ?? defaultThemeName();
if (in_array($selectedTheme, $availableThemeKeys, true)) {
    $exportThemeDefault = $selectedTheme;
}
if (in_array($lastExportThemeKey, $availableThemeKeys, true)) {
    $exportThemeDefault = $lastExportThemeKey;
}
$themeFieldErrors = array_values(array_unique($themeFieldErrors));
$activeThemeHasError = adminFieldHasError('active_theme', $themeFieldErrors);
$themeSettingsHasError = adminFieldHasError('theme_key', $themeFieldErrors);
foreach ($themeFieldErrors as $themeFieldErrorName) {
    if (str_starts_with($themeFieldErrorName, 'theme_setting_')) {
        $themeSettingsHasError = true;
        break;
    }
}
$themePackageHasError = adminFieldHasError('theme_package', $themeFieldErrors);
$themeExportHasError = adminFieldHasError('export_theme', $themeFieldErrors)
    || adminFieldHasError('confirm_theme_export', $themeFieldErrors);

adminHeader($errors === [] ? 'Vzhled a šablony' : 'Chyba: Vzhled a šablony');
?>

<?php if ($successMessage !== ''): ?>
  <p class="success" role="status"><?= h($successMessage) ?></p>
<?php endif; ?>

<?php if (!empty($errors)): ?>
  <ul class="error" role="alert" id="themes-form-errors" aria-atomic="true">
    <?php foreach ($errors as $index => $errorMessage): ?>
      <?php
        $field = $themeFieldErrors[$index] ?? '';
        $targetId = match ($field) {
            'active_theme' => 'theme-' . $selectedTheme,
            'theme_key' => 'theme-appearance-heading',
            'theme_package' => 'theme-package',
            'export_theme' => 'export-theme',
            default => str_starts_with($field, 'theme_setting_') ? 'theme-setting-' . substr($field, 14) : $field,
        };
        ?>
      <li><?php if ($targetId !== ''): ?><a href="#<?= h($targetId) ?>"><?= h($errorMessage) ?></a><?php else: ?><?= h($errorMessage) ?><?php endif; ?></li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>

<?php if ($usingFallback): ?>
  <p class="error" role="alert">
    Uložená šablona <code><?= h($configuredTheme) ?></code> není na serveru dostupná.
    Web proto právě používá bezpečný fallback <code><?= h($effectiveTheme) ?></code>.
    Uložte platnou volbu, aby se konfigurace srovnala.
  </p>
<?php endif; ?>

<?php if ($previewIsActive): ?>
  <p class="success" role="status">
    Živý náhled je aktivní pro šablonu <code><?= h($previewThemeKey) ?></code>.
    Návštěvníci vidí šablonu <code><?= h($effectiveTheme) ?></code>.
    <?php if ($previewHasDraft): ?>
      Neuložený vzhled vidíte jen vy. Před změnou šablony <a href="#theme-appearance-heading">uložte vzhled</a>, nebo ukončete náhled bez uložení.
    <?php endif; ?>
  </p>
<?php endif; ?>

<p>
  Aktivní veřejná šablona určuje společný layout, assety a fallback view pro návštěvníky.
  Kromě vestavěných šablon teď můžete bezpečně importovat i portable ZIP balíček se statickými assety,
  bez PHP override souborů a bez zásahu do produkční konfigurace.
</p>

<form method="post" novalidate<?= $activeThemeHasError ? ' aria-describedby="themes-form-errors"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <input type="hidden" name="theme_revision" value="<?= h($themeRevision) ?>">
  <input type="hidden" name="preview_redirect" value="<?= h($previewRedirectDefault) ?>">

  <fieldset aria-describedby="theme-selection-help<?= $activeThemeHasError ? ' active-theme-error' : '' ?>">
    <legend>Aktivní šablona</legend>
    <p id="theme-selection-help">
      Pokud je v nastavení uložená chybějící nebo neplatná šablona, systém automaticky přejde
      na výchozí <code><?= h(defaultThemeName()) ?></code>.
    </p>

    <div class="theme-catalog">
      <?php foreach ($availableThemeKeys as $themeKey): ?>
        <?php
          $manifest = $themeManifests[$themeKey];
          $themeId = 'theme-' . preg_replace('/[^a-z0-9_-]+/i', '-', $themeKey);
          $metaId = $themeId . '-meta';
          $isDefaultTheme = $themeKey === defaultThemeName();
          $isEffectiveTheme = $themeKey === $effectiveTheme;
          $isPreviewTheme = $previewIsActive && $themeKey === $previewThemeKey;
          $isConfiguredTheme = !$usingFallback && $themeKey === $configuredTheme;
          $previewAssetUrl = themePreviewAssetUrl($themeKey);
          $cardClasses = ['theme-card'];
          if ($selectedTheme === $themeKey) {
              $cardClasses[] = 'theme-card--selected';
          }
          ?>
        <section class="<?= h(implode(' ', $cardClasses)) ?>">
          <div class="theme-card__heading">
            <input
              type="radio"
              id="<?= h($themeId) ?>"
              name="active_theme"
              value="<?= h($themeKey) ?>"
              <?= $selectedTheme === $themeKey ? 'checked' : '' ?>
              <?= adminFieldAttributes('active_theme', $themeFieldErrors, [], [$metaId, $themeId . '-status'], 'active-theme-error') ?>>
            <label for="<?= h($themeId) ?>" class="theme-card__title">
              <?= h($manifest['name']) ?>
            </label>
          </div>

          <p id="<?= h($metaId) ?>" class="theme-card__meta">
            Klíč: <code><?= h($manifest['key']) ?></code>
            · Verze: <?= h($manifest['version']) ?>
            · Autor: <?= h($manifest['author']) ?>
            <?= $isDefaultTheme ? '· Výchozí fallback' : '' ?>
          </p>

          <div class="theme-card__preview" aria-hidden="true">
            <?php if ($previewAssetUrl !== ''): ?>
              <img src="<?= h($previewAssetUrl) ?>" alt="" class="theme-card__preview-image">
            <?php else: ?>
              <div class="theme-card__placeholder">Náhled není k dispozici</div>
            <?php endif; ?>
          </div>

          <?php if (!empty($manifest['preview']['colors'])): ?>
            <div class="theme-card__swatches" aria-hidden="true">
              <?php foreach ($manifest['preview']['colors'] as $previewColor): ?>
                <svg class="theme-card__swatch" viewBox="0 0 16 16" focusable="false">
                  <circle cx="8" cy="8" r="7" fill="<?= h((string)$previewColor) ?>"></circle>
                </svg>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <?php if (!empty($manifest['preview']['summary'])): ?>
            <p class="theme-card__summary"><?= h($manifest['preview']['summary']) ?></p>
          <?php endif; ?>

          <?php if ($manifest['description'] !== ''): ?>
            <p class="theme-card__description"><?= h($manifest['description']) ?></p>
          <?php endif; ?>

          <p class="theme-card__status" id="<?= h($themeId) ?>-status">
            <?php if ($isEffectiveTheme): ?>
              <strong>Právě se používá na veřejném webu.</strong>
            <?php endif; ?>
            <?php if ($isPreviewTheme): ?>
              <strong>Je spuštěná v živém náhledu pro váš účet.</strong>
            <?php endif; ?>
            <?php if ($isConfiguredTheme): ?>
              Tato volba je zároveň uložená v nastavení.
            <?php elseif ($usingFallback && $isDefaultTheme): ?>
              Tato šablona se používá jen jako bezpečný fallback, dokud neuložíte platnou volbu.
            <?php endif; ?>
          </p>
        </section>
      <?php endforeach; ?>
    </div>
    <p class="theme-card__hint">
      Vyberte kartu šablony a potom použijte tlačítka níže pro aktivaci nebo živý náhled.
    </p>
    <?php adminRenderFieldError('active_theme', $themeFieldErrors, [], $themeFieldErrorMessages['active_theme'] ?? '', 'active-theme-error'); ?>
  </fieldset>

  <fieldset class="admin-fieldset-spaced">
    <legend>Stav konfigurace</legend>
    <p><strong>Uložená hodnota:</strong> <code><?= h($configuredTheme) ?></code></p>
    <p><strong>Runtime používá:</strong> <code><?= h($effectiveTheme) ?></code></p>
    <p><strong>Pracovní šablona pro úpravy:</strong> <code><?= h($editableTheme) ?></code></p>
    <p><strong>Adresář šablon:</strong> <code>/themes</code></p>
  </fieldset>

  <div class="button-row admin-action-row">
    <button type="submit" name="form_action" value="activate_theme" class="btn">Uložit šablonu</button>
    <button type="submit" name="form_action" value="preview_theme" class="btn">Spustit živý náhled</button>
    <?php if ($previewIsActive): ?>
      <button type="submit" name="form_action" value="clear_preview" class="btn">Ukončit náhled</button>
    <?php endif; ?>
  </div>
</form>

<section class="admin-section-block" aria-labelledby="theme-appearance-heading">
  <h2 class="admin-section-block__heading" id="theme-appearance-heading" tabindex="-1">Vzhled vybrané šablony</h2>
  <p>
    Nastavení níže upravují šablonu <strong><?= h($editableManifest['name']) ?></strong>.
    <?php if ($editableTheme === $effectiveTheme): ?>
      Uložení vzhledu se okamžitě projeví na veřejném webu. Pro soukromé vyzkoušení použijte náhled.
    <?php else: ?>
      Uložení vzhledu nezmění aktivní šablonu. Pro zveřejnění potom vyberte tuto šablonu v katalogu a použijte Uložit šablonu.
    <?php endif; ?>
  </p>

  <?php if ($themeSettingDefinitions === []): ?>
    <p>Tato šablona zatím nemá konfigurovatelné vizuální prvky.</p>
  <?php else: ?>
    <form method="post" novalidate<?= $themeSettingsHasError ? ' aria-describedby="themes-form-errors"' : '' ?>>
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="theme_key" value="<?= h($editableTheme) ?>">
      <input type="hidden" name="theme_revision" value="<?= h($themeRevision) ?>">
      <input type="hidden" name="preview_redirect" value="<?= h($previewRedirectDefault) ?>">

      <fieldset aria-describedby="theme-settings-help">
        <legend>Barvy, písmo a rozložení</legend>
        <p id="theme-settings-help">
          Barvy můžete zapsat přímo. U barev pozadí s bílým textem se kontroluje minimální kontrast.
        </p>

        <?php foreach ($themeSettingDefinitions as $settingKey => $definition): ?>
          <?php
            $fieldId = 'theme-setting-' . preg_replace('/[^a-z0-9_-]+/i', '-', $settingKey);
            $helpId = $fieldId . '-help';
            $errorFieldName = 'theme_setting_' . $settingKey;
            $errorId = $fieldId . '-error';
            $value = $themeSettingValues[$settingKey] ?? (string)$definition['default'];
            $settingAvailable = themeSettingIsAvailable($definition);
            $availableOptions = $definition['type'] === 'select' ? themeAvailableSelectOptions($definition) : [];
            $hasField = $settingAvailable && ($definition['type'] === 'color' || $availableOptions !== []);
            $submittedValue = $submittedSettings[$settingKey] ?? null;
            if (is_string($submittedValue) && ($definition['type'] === 'color' || isset($availableOptions[$submittedValue]))) {
                $value = $submittedValue;
            }
            $requiredModulesText = themeRequiredModulesDescription((array)($definition['requires_modules'] ?? []));
            ?>
          <div class="theme-setting-row">
            <?php if ($hasField): ?>
              <label for="<?= h($fieldId) ?>"><?= h($definition['label']) ?></label>
            <?php else: ?>
              <strong><?= h($definition['label']) ?></strong>
            <?php endif; ?>

            <?php if (!$settingAvailable): ?>
              <p id="<?= h($helpId) ?>" class="field-help theme-card__hint">
                Toto nastavení je k dispozici jen při zapnutém modulu
                <strong><?= h($requiredModulesText) ?></strong>.
                Uložená hodnota zůstává beze změny a homepage ji znovu použije, až modul znovu aktivujete.
              </p>
            <?php elseif ($definition['type'] === 'color'): ?>
              <div class="theme-setting-color-row">
                <input
                  type="text"
                  spellcheck="false"
                  autocapitalize="off"
                  id="<?= h($fieldId) ?>"
                  name="theme_settings[<?= h($settingKey) ?>]"
                  value="<?= h($value) ?>"
                  <?= adminFieldAttributes($errorFieldName, $themeFieldErrors, [], [$helpId], $errorId) ?>>
                <span hidden>
                  <label for="<?= h($fieldId) ?>-picker">Vybrat barvu: <?= h($definition['label']) ?></label>
                  <input type="color" id="<?= h($fieldId) ?>-picker" data-theme-picker="<?= h($fieldId) ?>"
                    value="<?= h(themeNormalizeHexColor((string)$value) ?? (string)$definition['default']) ?>">
                </span>
              </div>
              <small id="<?= h($helpId) ?>">
                <?= h($definition['description']) ?>
                Zadejte například <code>#123456</code> nebo <code>#123</code>.
                Výchozí hodnota: <code><?= h((string)$definition['default']) ?></code>.
              </small>
            <?php else: ?>
              <?php
                $displayValue = themeAvailableSelectValue($definition, (string)$value);
                $selectedOption = $definition['options'][$displayValue] ?? $definition['options'][$definition['default']];
                $hiddenOptionLabels = [];
                foreach ($definition['options'] as $optionKey => $option) {
                    if (isset($availableOptions[$optionKey])) {
                        continue;
                    }

                    $optionLabel = $option['label'];
                    $optionModules = themeRequiredModulesDescription((array)($option['requires_modules'] ?? []));
                    if ($optionModules !== '') {
                        $optionLabel .= ' (' . $optionModules . ')';
                    }
                    $hiddenOptionLabels[] = $optionLabel;
                }
                ?>
              <?php if ($availableOptions === []): ?>
                <p id="<?= h($helpId) ?>" class="field-help theme-card__hint">
                  Pro tuto volbu teď není k dispozici žádná aktivní modulová varianta.
                  Uložená hodnota zůstává beze změny.
                </p>
              <?php else: ?>
              <select
                id="<?= h($fieldId) ?>"
                name="theme_settings[<?= h($settingKey) ?>]"
                <?= adminFieldAttributes($errorFieldName, $themeFieldErrors, [], [$helpId], $errorId) ?>>
                <?php if (!isset($availableOptions[$value])): ?>
                  <option value="" selected>Ponechat uloženou volbu (modul je vypnutý)</option>
                <?php endif; ?>
                <?php foreach ($availableOptions as $optionKey => $option): ?>
                  <option value="<?= h($optionKey) ?>" <?= $value === $optionKey ? 'selected' : '' ?>>
                    <?= h($option['label']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <small id="<?= h($helpId) ?>">
                <?= h($definition['description']) ?>
                Aktuálně: <strong><?= h($selectedOption['label']) ?></strong>.
                <?php if ($selectedOption['description'] !== ''): ?>
                  <?= h($selectedOption['description']) ?>
                <?php endif; ?>
                <?php if ($hiddenOptionLabels !== []): ?>
                  Nedostupné při současném stavu modulů:
                  <?= h(implode(', ', $hiddenOptionLabels)) ?>.
                <?php endif; ?>
              </small>
              <?php endif; ?>
            <?php endif; ?>
            <?php adminRenderFieldError($errorFieldName, $themeFieldErrors, [], $themeFieldErrorMessages[$errorFieldName] ?? '', $errorId); ?>
          </div>
        <?php endforeach; ?>
      </fieldset>

      <div class="button-row admin-action-row">
        <button type="submit" name="form_action" value="save_theme_settings" class="btn">Uložit vzhled</button>
        <button type="submit" name="form_action" value="preview_theme_settings" class="btn">Náhled se zadaným vzhledem</button>
      </div>
    </form>

    <form method="post" novalidate>
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="theme_key" value="<?= h($editableTheme) ?>">
      <input type="hidden" name="theme_revision" value="<?= h($themeRevision) ?>">
      <fieldset>
        <legend>Obnovení výchozího vzhledu</legend>
        <p id="theme-reset-help">
          Nahradí uložený vzhled šablony <?= h($editableManifest['name']) ?> i změny v náhledu, včetně voleb vypnutých modulů.
          U aktivní šablony se změna ihned projeví na webu.
        </p>
        <label for="confirm_theme_reset" class="admin-checkbox-label">
          <input type="checkbox" id="confirm_theme_reset" name="confirm_theme_reset" value="1" autocomplete="off" required
            <?= adminFieldAttributes('confirm_theme_reset', $themeFieldErrors, [], ['theme-reset-help']) ?>>
          Potvrzuji nahrazení uloženého vzhledu výchozími hodnotami.
        </label>
        <?php adminRenderFieldError('confirm_theme_reset', $themeFieldErrors, [], $themeFieldErrorMessages['confirm_theme_reset'] ?? ''); ?>
        <button type="submit" name="form_action" value="reset_theme_settings" class="btn">Obnovit výchozí vzhled</button>
      </fieldset>
    </form>
  <?php endif; ?>
</section>

<section class="admin-section-block">
  <h2 class="admin-section-block__heading">Import a export balíčků</h2>
  <p>
    Portable theme package je bezpečný ZIP formát pro přenos vzhledu mezi instalacemi.
    Obsahuje jen <code>theme.json</code> a statické assety v <code>assets/</code>;
    PHP layouty, partialy a view override soubory se do balíčku vědomě nepouštějí.
  </p>

  <div class="theme-package-grid">
    <form method="post" enctype="multipart/form-data" novalidate class="theme-package-card"<?= $themePackageHasError ? ' aria-describedby="themes-form-errors"' : '' ?>>
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">

      <fieldset>
        <legend>Import ZIP balíčku</legend>
        <label for="theme-package">Soubor ZIP</label>
        <input
          type="file"
          id="theme-package"
          name="theme_package"
          accept=".zip,application/zip"
          <?= adminFieldAttributes('theme_package', $themeFieldErrors, [], ['theme-package-help']) ?>>
        <small id="theme-package-help">
          Balíček musí obsahovat jediný kořenový adresář šablony, platný <code>theme.json</code>
          a soubor <code>assets/public.css</code>. Externí URL v CSS a PHP soubory nejsou povolené.
          ZIP smí mít nejvýše 6 MiB, po rozbalení celkem 5 MiB. Nejvýše 48 souborů po 2 MiB a 48 složek.
        </small>
        <?php adminRenderFieldError('theme_package', $themeFieldErrors, [], $themeFieldErrorMessages['theme_package'] ?? ''); ?>
      </fieldset>

      <div class="button-row admin-action-row">
        <button type="submit" name="form_action" value="import_theme_package" class="btn">Importovat balíček</button>
      </div>
    </form>

    <form method="post" novalidate class="theme-package-card"<?= $themeExportHasError ? ' aria-describedby="themes-form-errors"' : '' ?>>
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">

      <fieldset>
        <legend>Export ZIP balíčku</legend>
        <label for="export-theme">Šablona k exportu</label>
        <select id="export-theme" name="export_theme"<?= adminFieldAttributes('export_theme', $themeFieldErrors, [], ['export-theme-help']) ?>>
          <?php foreach ($availableThemeKeys as $themeKey): ?>
            <?php $manifest = $themeManifests[$themeKey]; ?>
            <option value="<?= h($themeKey) ?>" <?= $exportThemeDefault === $themeKey ? 'selected' : '' ?>>
              <?= h($manifest['name']) ?> (<?= h($themeKey) ?>)
            </option>
          <?php endforeach; ?>
        </select>
        <small id="export-theme-help">
          Export vytvoří portable ZIP s manifestem, uloženými výchozími theme settings a statickými assety.
          Runtime PHP override soubory se do balíčku z bezpečnostních důvodů nevkládají.
        </small>
        <?php adminRenderFieldError('export_theme', $themeFieldErrors, [], $themeFieldErrorMessages['export_theme'] ?? ''); ?>

        <p id="theme-export-review-help" class="field-help field-help--flush">
          ZIP balíček může přenášet vizuální konfiguraci, CSS a statické assety šablony do jiné instalace.
          Před stažením zkontrolujte, že exportujete správnou šablonu a máte oprávnění balíček sdílet.
        </p>
        <label for="confirm_theme_export" class="admin-checkbox-label">
          <input
            type="checkbox"
            id="confirm_theme_export"
            name="confirm_theme_export"
            value="1"
            required
            aria-required="true"<?= adminFieldAttributes('confirm_theme_export', $themeFieldErrors, [], ['theme-export-review-help'], 'confirm-theme-export-error') ?>>
          Potvrzuji kontrolu šablony a oprávnění ke stažení ZIP balíčku.
        </label>
        <?php adminRenderFieldError('confirm_theme_export', $themeFieldErrors, [], $themeFieldErrorMessages['confirm_theme_export'] ?? '', 'confirm-theme-export-error'); ?>
      </fieldset>

      <div class="button-row admin-action-row">
        <button type="submit" name="form_action" value="export_theme_package" class="btn">Exportovat balíček</button>
      </div>
    </form>
  </div>
</section>

<script nonce="<?= cspNonce() ?>">
document.querySelectorAll('[data-theme-picker]').forEach(function (picker) {
  const field = document.getElementById(picker.dataset.themePicker);
  if (!field || picker.type !== 'color') return;
  picker.parentElement.hidden = false;
  picker.addEventListener('input', function () {
    field.value = picker.value;
    field.dispatchEvent(new Event('input', { bubbles: true }));
  });
  field.addEventListener('input', function () {
    const hex = field.value.trim();
    if (/^#[0-9a-f]{3}$/i.test(hex)) picker.value = hex.replace(/[0-9a-f]/gi, '$&$&');
    if (/^#[0-9a-f]{6}$/i.test(hex)) picker.value = hex;
  });
});
</script>
<?php adminFooter(); ?>
