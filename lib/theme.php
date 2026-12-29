<?php

function defaultThemeName(): string
{
    return 'default';
}

function themeBasePath(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'themes';
}

function themeLogFilesystemCleanupFailure(string $operation, string $path): void
{
    koraLog('warning', 'theme filesystem cleanup failed', [
        'operation' => $operation,
        'name' => basename($path),
        'path_hash' => hash('sha256', $path),
    ]);
}

function isValidThemeKey(string $themeKey): bool
{
    return preg_match('/^[a-z0-9][a-z0-9_-]*$/i', $themeKey) === 1;
}

function themeExists(string $themeKey): bool
{
    if (!isValidThemeKey($themeKey)) {
        return false;
    }

    $themePath = themeBasePath() . DIRECTORY_SEPARATOR . $themeKey;
    return is_dir($themePath) && is_file($themePath . DIRECTORY_SEPARATOR . 'theme.json');
}

function resolveThemeName(?string $themeKey = null): string
{
    $fallback = defaultThemeName();
    $candidate = trim((string)($themeKey ?? ''));

    if ($candidate === '') {
        $preview = themePreviewData();
        if ($preview !== []) {
            return $preview['theme'];
        }

        $candidate = trim(getSetting('active_theme', $fallback));
    }

    return themeExists($candidate) ? $candidate : $fallback;
}

/**
 * @return list<string>
 */
function availableThemes(): array
{
    $themes = [];
    $basePath = themeBasePath();

    if (!is_dir($basePath)) {
        return [defaultThemeName()];
    }

    foreach (scandir($basePath) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        if (themeExists($entry)) {
            $themes[] = $entry;
        }
    }

    sort($themes, SORT_NATURAL | SORT_FLAG_CASE);

    if (empty($themes)) {
        $themes[] = defaultThemeName();
    }

    return $themes;
}

/**
 * @return array<string,mixed>
 */
function themeManifest(?string $themeKey = null): array
{
    static $cache = [];

    $resolvedTheme = resolveThemeName($themeKey);
    if (isset($cache[$resolvedTheme])) {
        return $cache[$resolvedTheme];
    }

    $manifestPath = themeBasePath()
        . DIRECTORY_SEPARATOR
        . $resolvedTheme
        . DIRECTORY_SEPARATOR
        . 'theme.json';

    $manifest = [];
    if (is_file($manifestPath)) {
        $decoded = json_decode((string)file_get_contents($manifestPath), true);
        if (is_array($decoded)) {
            $manifest = $decoded;
        }
    }

    $normalizedSettings = themeNormalizeSettingDefinitions(
        is_array($manifest['settings'] ?? null) ? $manifest['settings'] : []
    );
    if ($resolvedTheme !== defaultThemeName()) {
        if ($normalizedSettings === []) {
            $normalizedSettings = themeSettingDefinitions(defaultThemeName());
        }

        $normalizedSettings = themeApplySettingDefaultOverrides(
            $normalizedSettings,
            is_array($manifest['settings_defaults'] ?? null) ? $manifest['settings_defaults'] : []
        );
    }

    $cache[$resolvedTheme] = [
        'key' => $resolvedTheme,
        'name' => trim((string)($manifest['name'] ?? 'Kora Default')),
        'version' => trim((string)($manifest['version'] ?? '1.0.0')),
        'author' => trim((string)($manifest['author'] ?? 'Kora CMS')),
        'description' => trim((string)($manifest['description'] ?? '')),
        'preview' => themeNormalizePreviewData(
            is_array($manifest['preview'] ?? null) ? $manifest['preview'] : []
        ),
        'settings' => $normalizedSettings,
    ];

    return $cache[$resolvedTheme];
}

function themeIsSafeCssVariable(string $value): bool
{
    return preg_match('/^[a-z][a-z0-9-]*$/i', $value) === 1;
}

function themeIsSafeSettingKey(string $value): bool
{
    return preg_match('/^[a-z][a-z0-9_]*$/i', $value) === 1;
}

/**
 * @return list<string>
 */
function themeNormalizeRequiredModules(mixed $value): array
{
    $modules = [];
    foreach ((array)$value as $module) {
        if (!is_string($module)) {
            continue;
        }

        $moduleKey = trim($module);
        if ($moduleKey !== '' && preg_match('/^[a-z][a-z0-9_]*$/i', $moduleKey) === 1) {
            $modules[] = $moduleKey;
        }
    }

    return array_values(array_unique($modules));
}

function themeNormalizeHexColor(string $value): ?string
{
    $color = trim($value);
    if (preg_match('/^#([0-9a-f]{3})$/i', $color, $matches) === 1) {
        $chars = strtolower($matches[1]);
        return '#'
            . $chars[0] . $chars[0]
            . $chars[1] . $chars[1]
            . $chars[2] . $chars[2];
    }

    if (preg_match('/^#([0-9a-f]{6})$/i', $color) === 1) {
        return strtolower($color);
    }

    return null;
}

/**
 * @return array{r:int,g:int,b:int}|null
 */
function themeHexToRgb(string $value): ?array
{
    $color = themeNormalizeHexColor($value);
    if ($color === null) {
        return null;
    }

    return [
        'r' => hexdec(substr($color, 1, 2)),
        'g' => hexdec(substr($color, 3, 2)),
        'b' => hexdec(substr($color, 5, 2)),
    ];
}

function themeRelativeLuminance(string $value): ?float
{
    $rgb = themeHexToRgb($value);
    if ($rgb === null) {
        return null;
    }

    $channels = [];
    foreach (['r', 'g', 'b'] as $channel) {
        $srgb = $rgb[$channel] / 255;
        $channels[] = $srgb <= 0.03928
            ? $srgb / 12.92
            : (($srgb + 0.055) / 1.055) ** 2.4;
    }

    return (0.2126 * $channels[0]) + (0.7152 * $channels[1]) + (0.0722 * $channels[2]);
}

function themeContrastRatio(string $foreground, string $background): ?float
{
    $foregroundLum = themeRelativeLuminance($foreground);
    $backgroundLum = themeRelativeLuminance($background);
    if ($foregroundLum === null || $backgroundLum === null) {
        return null;
    }

    $lighter = max($foregroundLum, $backgroundLum);
    $darker = min($foregroundLum, $backgroundLum);
    return ($lighter + 0.05) / ($darker + 0.05);
}

function themeCssValueIsSafe(string $value): bool
{
    if (themeNormalizeHexColor($value) !== null) {
        return true;
    }

    return preg_match('/^[A-Za-z0-9\s,"\'.%(),-]+$/', $value) === 1;
}

/**
 * @param array<string,mixed> $settings
 * @return array<string,array<string,mixed>>
 */
function themeNormalizeSettingDefinitions(array $settings): array
{
    $normalized = [];

    foreach ($settings as $settingKey => $definition) {
        if (!themeIsSafeSettingKey($settingKey) || !is_array($definition)) {
            continue;
        }

        $type = trim((string)($definition['type'] ?? ''));
        $label = trim((string)($definition['label'] ?? $settingKey));
        $description = trim((string)($definition['description'] ?? ''));
        $requiresModules = themeNormalizeRequiredModules($definition['requires_modules'] ?? []);

        if ($type === 'color') {
            $cssVar = trim((string)($definition['css_var'] ?? ''));
            $default = themeNormalizeHexColor((string)($definition['default'] ?? ''));
            if ($default === null || !themeIsSafeCssVariable($cssVar)) {
                continue;
            }

            $contrastWith = [];
            foreach ((array)($definition['contrast_with'] ?? []) as $contrastColor) {
                if (!is_string($contrastColor)) {
                    continue;
                }

                $normalizedColor = themeNormalizeHexColor($contrastColor);
                if ($normalizedColor !== null) {
                    $contrastWith[] = $normalizedColor;
                }
            }

            $normalized[$settingKey] = [
                'type' => 'color',
                'label' => $label,
                'description' => $description,
                'default' => $default,
                'css_var' => $cssVar,
                'requires_modules' => $requiresModules,
                'contrast_with' => $contrastWith,
                'min_contrast' => max(1.0, min(21.0, (float)($definition['min_contrast'] ?? 4.5))),
            ];
            continue;
        }

        if ($type !== 'select' || !is_array($definition['options'] ?? null)) {
            continue;
        }

        $options = [];
        foreach ($definition['options'] as $optionKey => $option) {
            if (!is_string($optionKey) || !themeIsSafeSettingKey($optionKey) || !is_array($option)) {
                continue;
            }

            $optionRequiresModules = themeNormalizeRequiredModules($option['requires_modules'] ?? []);

            $cssVars = [];
            if (is_array($option['css_vars'] ?? null)) {
                foreach ($option['css_vars'] as $cssVarName => $cssVarValue) {
                    if (!is_string($cssVarName) || !is_string($cssVarValue)) {
                        continue;
                    }

                    $normalizedColor = themeNormalizeHexColor($cssVarValue);
                    $normalizedValue = $normalizedColor ?? trim($cssVarValue);
                    if (!themeIsSafeCssVariable($cssVarName) || $normalizedValue === '' || !themeCssValueIsSafe($normalizedValue)) {
                        continue;
                    }

                    $cssVars[$cssVarName] = $normalizedValue;
                }
            } else {
                $cssVarName = trim((string)($option['css_var'] ?? ''));
                $cssVarValue = trim((string)($option['value'] ?? ''));
                $normalizedColor = themeNormalizeHexColor($cssVarValue);
                $normalizedValue = $normalizedColor ?? $cssVarValue;
                if ($cssVarName !== '' && $normalizedValue !== '' && themeIsSafeCssVariable($cssVarName) && themeCssValueIsSafe($normalizedValue)) {
                    $cssVars[$cssVarName] = $normalizedValue;
                }
            }

            $options[$optionKey] = [
                'label' => trim((string)($option['label'] ?? $optionKey)),
                'description' => trim((string)($option['description'] ?? '')),
                'requires_modules' => $optionRequiresModules,
                'css_vars' => $cssVars,
            ];
        }

        if ($options === []) {
            continue;
        }

        $default = trim((string)($definition['default'] ?? ''));
        if ($default === '' || !isset($options[$default])) {
            $default = (string)array_key_first($options);
        }

        $normalized[$settingKey] = [
            'type' => 'select',
            'label' => $label,
            'description' => $description,
            'default' => $default,
            'requires_modules' => $requiresModules,
            'options' => $options,
        ];
    }

    return $normalized;
}

/**
 * @param array<string,mixed> $preview
 * @return array{summary:string,colors:list<string>}
 */
function themeNormalizePreviewData(array $preview): array
{
    $colors = [];
    foreach ((array)($preview['colors'] ?? []) as $colorValue) {
        if (!is_string($colorValue)) {
            continue;
        }

        $normalizedColor = themeNormalizeHexColor($colorValue);
        if ($normalizedColor !== null) {
            $colors[] = $normalizedColor;
        }
    }

    return [
        'summary' => is_string($preview['summary'] ?? null) ? trim($preview['summary']) : '',
        'colors' => array_values(array_unique($colors)),
    ];
}

/**
 * @return array<string,string>
 */
function themeModuleLabelMap(): array
{
    static $labels = null;

    if (is_array($labels)) {
        return $labels;
    }

    $labels = [
        'newsletter' => 'Newsletter',
    ];

    foreach (navModuleDefaults() as $moduleKey => $moduleConfig) {
        $labels[$moduleKey] = $moduleConfig[1];
    }

    return $labels;
}

/**
 * @param list<string> $requiredModules
 */
function themeRequiredModulesDescription(array $requiredModules): string
{
    if ($requiredModules === []) {
        return '';
    }

    $moduleLabels = themeModuleLabelMap();
    $labels = [];
    foreach ($requiredModules as $moduleKey) {
        $labels[] = $moduleLabels[$moduleKey] ?? $moduleKey;
    }

    return implode(', ', array_values(array_unique($labels)));
}

/**
 * @param list<string> $requiredModules
 */
function themeModulesAvailable(array $requiredModules): bool
{
    foreach ($requiredModules as $moduleKey) {
        if ($moduleKey === '' || !isModuleEnabled($moduleKey)) {
            return false;
        }
    }

    return true;
}

/**
 * @param array<string,mixed> $definition
 */
function themeSettingIsAvailable(array $definition): bool
{
    return themeModulesAvailable((array)($definition['requires_modules'] ?? []));
}

/**
 * @param array<string,mixed> $option
 */
function themeSelectOptionIsAvailable(array $option): bool
{
    return themeModulesAvailable((array)($option['requires_modules'] ?? []));
}

/**
 * @param array<string,mixed> $definition
 * @return array<string,array<string,mixed>>
 */
function themeAvailableSelectOptions(array $definition): array
{
    if (($definition['type'] ?? '') !== 'select') {
        return [];
    }

    $availableOptions = [];
    foreach ((array)($definition['options'] ?? []) as $optionKey => $option) {
        if (is_string($optionKey) && is_array($option) && themeSelectOptionIsAvailable($option)) {
            $availableOptions[$optionKey] = $option;
        }
    }

    return $availableOptions;
}

/**
 * @param array<string,mixed> $definition
 */
function themeAvailableSelectValue(array $definition, string $currentValue): string
{
    $availableOptions = themeAvailableSelectOptions($definition);
    if (isset($availableOptions[$currentValue])) {
        return $currentValue;
    }

    $defaultValue = (string)($definition['default'] ?? '');
    if (isset($availableOptions[$defaultValue])) {
        return $defaultValue;
    }

    $firstKey = array_key_first($availableOptions);
    return is_string($firstKey) ? $firstKey : $defaultValue;
}

/**
 * @param array<string,array<string,mixed>> $definitions
 * @param array<string,mixed> $overrides
 * @return array<string,array<string,mixed>>
 */
function themeApplySettingDefaultOverrides(array $definitions, array $overrides): array
{
    foreach ($overrides as $settingKey => $overrideValue) {
        if (!isset($definitions[$settingKey])) {
            continue;
        }

        $validated = themeValidateSettingValue($definitions[$settingKey], $overrideValue);
        if ($validated['valid']) {
            $definitions[$settingKey]['default'] = (string)$validated['value'];
        }
    }

    return $definitions;
}

/**
 * @return array<string,array<string,mixed>>
 */
function themeSettingDefinitions(?string $themeKey = null): array
{
    $manifest = themeManifest($themeKey);
    return is_array($manifest['settings'] ?? null) ? $manifest['settings'] : [];
}

function themeSettingStorageKey(?string $themeKey = null): string
{
    return 'theme_settings_' . resolveThemeName($themeKey);
}

/**
 * @return array<string,mixed>
 */
function themePersistedSettings(?string $themeKey = null): array
{
    $raw = trim(getSetting(themeSettingStorageKey($themeKey), ''));
    if ($raw === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function themePreviewAllowed(): bool
{
    return isLoggedIn() && isSuperAdmin() && !isPublicUser();
}

/**
 * @return array<string,mixed>
 */
function themePreviewData(): array
{
    if (!themePreviewAllowed()) {
        clearThemePreview();
        return [];
    }

    $preview = $_SESSION['cms_theme_preview'] ?? null;
    if (!is_array($preview)) {
        return [];
    }

    $themeKey = is_string($preview['theme'] ?? null) ? trim($preview['theme']) : '';
    if ($themeKey === '' || !themeExists($themeKey)
        || !is_string($preview['id'] ?? null) || $preview['id'] === ''
        || ($preview['baseline'] ?? null) !== themePreviewBaseline($themeKey)) {
        clearThemePreview();
        $_SESSION['cms_theme_preview_expired'] = true;
        return [];
    }

    $validation = themeSettingsValidation(
        is_array($preview['settings'] ?? null) ? $preview['settings'] : [],
        $themeKey
    );

    return [
        'theme' => $themeKey,
        'id' => $preview['id'],
        'settings' => $validation['values'],
    ];
}

// Do not reapply a session draft over settings changed in another session.
function themePreviewBaseline(string $themeKey): string
{
    return hash('sha256', serialize([getSetting(themeSettingStorageKey($themeKey)), themeSettingDefinitions($themeKey)]));
}

function themePreviewIsActive(): bool
{
    return themePreviewData() !== [];
}

/**
 * @param array<string,mixed> $settings
 */
function setThemePreview(string $themeKey, array $settings = []): void
{
    if (!themePreviewAllowed() || !themeExists($themeKey)) {
        return;
    }

    $validation = themeSettingsValidation($settings, $themeKey);
    unset($_SESSION['cms_theme_preview_expired']);
    $_SESSION['cms_theme_preview'] = [
        'theme' => $themeKey,
        'id' => bin2hex(random_bytes(16)),
        'baseline' => themePreviewBaseline($themeKey),
        'settings' => $validation['values'],
    ];
}

function clearThemePreview(): void
{
    if (is_array($_SESSION ?? null)) {
        unset($_SESSION['cms_theme_preview'], $_SESSION['cms_theme_preview_expired']);
    }
}

/**
 * @return array<string,string>
 */
function themeDefaultSettings(?string $themeKey = null): array
{
    $defaults = [];
    foreach (themeSettingDefinitions($themeKey) as $settingKey => $definition) {
        $defaults[$settingKey] = (string)$definition['default'];
    }
    return $defaults;
}

/**
 * @return array<string,mixed>
 */
function themeStoredSettings(?string $themeKey = null): array
{
    $resolvedTheme = resolveThemeName($themeKey);
    $preview = themePreviewData();
    if ($preview !== [] && $preview['theme'] === $resolvedTheme) {
        return is_array($preview['settings']) ? $preview['settings'] : [];
    }

    return themePersistedSettings($resolvedTheme);
}

/**
 * @param array<string,mixed> $definition
 * @return array{valid:bool,value:string,error:string}
 */
function themeValidateSettingValue(array $definition, mixed $rawValue, bool $enforceAvailability = false): array
{
    if (!is_string($rawValue)) {
        return [
            'valid' => false,
            'value' => (string)$definition['default'],
            'error' => 'Zadejte jednu hodnotu.',
        ];
    }
    if ($definition['type'] === 'color') {
        $normalizedColor = themeNormalizeHexColor((string)$rawValue);
        if ($normalizedColor === null) {
            return [
                'valid' => false,
                'value' => (string)$definition['default'],
                'error' => 'Musí být zadaná platná hex barva.',
            ];
        }

        foreach ((array)$definition['contrast_with'] as $contrastColor) {
            $ratio = themeContrastRatio($normalizedColor, $contrastColor);
            if ($ratio !== null && $ratio < (float)$definition['min_contrast']) {
                return [
                    'valid' => false,
                    'value' => (string)$definition['default'],
                    'error' => 'Nesplňuje minimální kontrast ' . number_format((float)$definition['min_contrast'], 1, ',', '') . ':1.',
                ];
            }
        }

        return [
            'valid' => true,
            'value' => $normalizedColor,
            'error' => '',
        ];
    }

    $value = trim((string)$rawValue);
    if (!isset($definition['options'][$value])) {
        return [
            'valid' => false,
            'value' => (string)$definition['default'],
            'error' => 'Vybraná možnost není dostupná.',
        ];
    }

    if ($enforceAvailability && !themeSelectOptionIsAvailable($definition['options'][$value])) {
        return [
            'valid' => false,
            'value' => (string)$definition['default'],
            'error' => 'Vybraná možnost není dostupná, protože potřebný modul není zapnutý.',
        ];
    }

    return [
        'valid' => true,
        'value' => $value,
        'error' => '',
    ];
}

/**
 * @return array<string,string>
 */
function themeSettingsValues(?string $themeKey = null): array
{
    $definitions = themeSettingDefinitions($themeKey);
    $stored = themeStoredSettings($themeKey);
    $values = themeDefaultSettings($themeKey);

    foreach ($definitions as $settingKey => $definition) {
        if (!array_key_exists($settingKey, $stored)) {
            continue;
        }

        $validated = themeValidateSettingValue($definition, $stored[$settingKey]);
        $values[$settingKey] = (string)$validated['value'];
    }

    return $values;
}

/**
 * @return array<string,string>
 */
function themePersistedSettingsValues(?string $themeKey = null): array
{
    $definitions = themeSettingDefinitions($themeKey);
    $stored = themePersistedSettings($themeKey);
    $values = themeDefaultSettings($themeKey);

    foreach ($definitions as $settingKey => $definition) {
        if (!array_key_exists($settingKey, $stored)) {
            continue;
        }

        $validated = themeValidateSettingValue($definition, $stored[$settingKey]);
        $values[$settingKey] = (string)$validated['value'];
    }

    return $values;
}

function themeSettingValue(string $settingKey, ?string $themeKey = null): string
{
    $values = themeSettingsValues($themeKey);
    return (string)($values[$settingKey] ?? '');
}

/**
 * @param array<string,mixed> $submittedValues
 * @return array{values:array<string,string>,errors:array<string,string>}
 */
function themeSettingsValidation(array $submittedValues, ?string $themeKey = null): array
{
    $definitions = themeSettingDefinitions($themeKey);
    $stored = themePersistedSettings($themeKey);
    $values = [];
    $errors = [];

    foreach ($definitions as $settingKey => $definition) {
        $storedCandidate = array_key_exists($settingKey, $stored)
            ? $stored[$settingKey]
            : $definition['default'];
        $storedValidated = themeValidateSettingValue($definition, $storedCandidate);
        $preservedValue = (string)$storedValidated['value'];

        if (!themeSettingIsAvailable($definition)
            || ($definition['type'] === 'select' && themeAvailableSelectOptions($definition) === [])) {
            $values[$settingKey] = $preservedValue;
            continue;
        }

        if (!array_key_exists($settingKey, $submittedValues)) {
            $values[$settingKey] = $preservedValue;
            continue;
        }

        $validated = themeValidateSettingValue($definition, $submittedValues[$settingKey], true);
        if (!$validated['valid']) {
            $values[$settingKey] = $preservedValue;
            $errors[$settingKey] = (string)$validated['error'];
            continue;
        }

        $values[$settingKey] = (string)$validated['value'];
    }

    return [
        'values' => $values,
        'errors' => $errors,
    ];
}

/**
 * @param array<string,mixed> $values
 */
function saveThemeSettings(array $values, ?string $themeKey = null): void
{
    saveSetting(
        themeSettingStorageKey($themeKey),
        json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    );
}

function resetThemeSettings(?string $themeKey = null): void
{
    saveSetting(themeSettingStorageKey($themeKey), '');
}

/**
 * @return array<string,string>
 */
function themeCssVariables(?string $themeKey = null): array
{
    $definitions = themeSettingDefinitions($themeKey);
    $values = themeSettingsValues($themeKey);
    $cssVariables = [];

    foreach ($definitions as $settingKey => $definition) {
        $selectedValue = $values[$settingKey] ?? (string)$definition['default'];

        if ($definition['type'] === 'color') {
            $cssVariables[$definition['css_var']] = $selectedValue;
            continue;
        }

        $option = $definition['options'][$selectedValue] ?? $definition['options'][$definition['default']] ?? null;
        if ($option === null) {
            continue;
        }

        foreach ($option['css_vars'] as $cssVarName => $cssVarValue) {
            $cssVariables[$cssVarName] = $cssVarValue;
        }
    }

    foreach ($cssVariables as $cssVarName => $cssVarValue) {
        $rgb = themeHexToRgb($cssVarValue);
        if ($rgb === null) {
            continue;
        }

        $cssVariables[$cssVarName . '-rgb'] = $rgb['r'] . ', ' . $rgb['g'] . ', ' . $rgb['b'];
    }

    return $cssVariables;
}

function themeCssVariablesStyleTag(?string $themeKey = null): string
{
    $cssVariables = themeCssVariables($themeKey);
    if ($cssVariables === []) {
        return '';
    }

    $declarations = [];
    foreach ($cssVariables as $cssVarName => $cssVarValue) {
        if (!themeIsSafeCssVariable($cssVarName) || !themeCssValueIsSafe($cssVarValue)) {
            continue;
        }

        $declarations[] = '--' . $cssVarName . ':' . $cssVarValue;
    }

    if ($declarations === []) {
        return '';
    }

    $nonce = function_exists('cspNonce') ? cspNonce() : '';
    $nonceAttribute = $nonce !== ''
        ? ' nonce="' . htmlspecialchars($nonce, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"'
        : '';

    return "  <style{$nonceAttribute}>:root{" . implode(';', $declarations) . ";}</style>\n";
}

function themeDirectoryPath(string $themeKey): string
{
    if (!isValidThemeKey($themeKey)) {
        throw new InvalidArgumentException('Invalid theme key.');
    }

    return themeBasePath() . DIRECTORY_SEPARATOR . $themeKey;
}

/**
 * @return array<string,mixed>
 */
function themeRawManifest(?string $themeKey = null): array
{
    $resolvedTheme = resolveThemeName($themeKey);
    $manifestPath = themeDirectoryPath($resolvedTheme) . DIRECTORY_SEPARATOR . 'theme.json';
    if (!is_file($manifestPath)) {
        return [];
    }

    $decoded = json_decode((string)file_get_contents($manifestPath), true);
    return is_array($decoded) ? $decoded : [];
}

function themePortablePackageType(): string
{
    return 'kora-theme';
}

function themePortablePackageSchema(): int
{
    return 1;
}

function themePortablePackageMode(): string
{
    return 'portable-static';
}

/**
 * @return list<string>
 */
function themePortablePackageAllowedExtensions(): array
{
    return [
        'avif',
        'css',
        'gif',
        'ico',
        'jpeg',
        'jpg',
        'otf',
        'png',
        'svg',
        'ttf',
        'webp',
        'woff',
        'woff2',
    ];
}

function themePortablePackageMaxFileCount(): int
{
    return 48;
}

function themePortablePackageMaxFileBytes(): int
{
    return 2 * 1024 * 1024;
}

function themePortablePackageMaxTotalBytes(): int
{
    return 5 * 1024 * 1024;
}

function themePortablePackageMaxZipBytes(): int
{
    return 6 * 1024 * 1024;
}

function themePortablePackageMaxDirectoryCount(): int
{
    return 48;
}

function themePortableReadFile(string $path, int $limit): ?string
{
    if ($path === '' || str_contains($path, "\0")) {
        return null;
    }
    // Older PHP versions can retain the size of a previous file at this path.
    clearstatcache(true, $path);
    if (is_link($path) || !is_file($path)) {
        return null;
    }

    $size = @filesize($path);
    if ($size === false || $size > $limit) {
        return null;
    }
    $data = @file_get_contents($path, false, null, 0, $size + 1);
    return is_string($data) && strlen($data) === $size ? $data : null;
}

/** @param array<string,mixed> $manifest */
function themePortableManifestShapeIsValid(array $manifest): bool
{
    foreach (['key', 'name', 'version', 'author', 'description'] as $field) {
        if (array_key_exists($field, $manifest) && !is_string($manifest[$field])) {
            return false;
        }
    }
    foreach (['preview', 'settings_defaults'] as $field) {
        if (array_key_exists($field, $manifest) && !is_array($manifest[$field])) {
            return false;
        }
    }
    $preview = $manifest['preview'] ?? [];
    if ((array_key_exists('summary', $preview) && !is_string($preview['summary']))
        || (array_key_exists('colors', $preview) && !is_array($preview['colors']))) {
        return false;
    }
    foreach ($preview['colors'] ?? [] as $index => $color) {
        if (!is_int($index) || !is_string($color)) {
            return false;
        }
    }
    foreach ($manifest['settings_defaults'] ?? [] as $key => $value) {
        if (!is_string($key) || !is_string($value)) {
            return false;
        }
    }
    return true;
}

/** @return array<string,mixed>|null */
function themePortableSourceManifest(string $themeKey): ?array
{
    $directory = themeDirectoryPath($themeKey);
    if (is_link(themeBasePath()) || is_link($directory)) {
        return null;
    }
    $json = themePortableReadFile($directory . DIRECTORY_SEPARATOR . 'theme.json', themePortablePackageMaxFileBytes());
    $manifest = $json !== null ? json_decode($json, true) : null;
    return is_array($manifest) && themePortableManifestShapeIsValid($manifest) ? $manifest : null;
}

function themePortableStringLength(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

/**
 * @return array<string,mixed>
 */
function themePortablePackageManifest(?string $themeKey = null): array
{
    $resolvedTheme = resolveThemeName($themeKey);
    $rawManifest = themePortableSourceManifest($resolvedTheme);
    if ($rawManifest === null || ($resolvedTheme !== defaultThemeName() && themePortableSourceManifest(defaultThemeName()) === null)) {
        return [];
    }

    $version = trim($rawManifest['version'] ?? '1.0.0');
    if ($version === '') {
        $version = '1.0.0';
    }

    $author = trim($rawManifest['author'] ?? 'Kora CMS');
    if ($author === '') {
        $author = 'Kora CMS';
    }

    return [
        'key' => $resolvedTheme,
        'package' => [
            'type' => themePortablePackageType(),
            'schema' => themePortablePackageSchema(),
            'mode' => themePortablePackageMode(),
            'base_theme' => defaultThemeName(),
        ],
        'name' => trim($rawManifest['name'] ?? 'Kora Default'),
        'version' => $version,
        'author' => $author,
        'description' => trim($rawManifest['description'] ?? ''),
        'preview' => themeNormalizePreviewData(
            is_array($rawManifest['preview'] ?? null) ? $rawManifest['preview'] : []
        ),
        'settings_defaults' => themePersistedSettingsValues($resolvedTheme),
    ];
}

/**
 * @param array<string,mixed> $manifest
 * @return array{valid:bool,errors:list<string>,manifest:array<string,mixed>}
 */
function themeValidatePortablePackageManifest(array $manifest, string $themeKey): array
{
    if (!themePortableManifestShapeIsValid($manifest)) {
        return ['valid' => false, 'errors' => ['Zkontrolujte typy údajů, náhled a výchozí nastavení v `theme.json`.'], 'manifest' => []];
    }
    $errors = [];
    $allowedKeys = ['key', 'package', 'name', 'version', 'author', 'description', 'preview', 'settings_defaults'];
    foreach (array_keys($manifest) as $manifestKey) {
        if (!in_array($manifestKey, $allowedKeys, true)) {
            $errors[] = 'Manifest obsahuje nepodporovanou položku `' . $manifestKey . '`.';
        }
    }

    $manifestThemeKey = trim((string)($manifest['key'] ?? ''));
    if ($manifestThemeKey === '' || !isValidThemeKey($manifestThemeKey)) {
        $errors[] = 'Manifest musí obsahovat platný klíč šablony.';
    } elseif ($manifestThemeKey !== $themeKey) {
        $errors[] = 'Klíč v manifestu neodpovídá adresáři ZIP balíčku.';
    }

    $package = is_array($manifest['package'] ?? null) ? $manifest['package'] : [];
    if (($package['type'] ?? '') !== themePortablePackageType()) {
        $errors[] = 'Balíček nepoužívá podporovaný formát Kora theme package.';
    }
    if (!in_array($package['schema'] ?? null, [themePortablePackageSchema(), (string)themePortablePackageSchema()], true)) {
        $errors[] = 'Balíček používá nepodporovanou verzi schema.';
    }
    if (array_key_exists('base_theme', $package) && $package['base_theme'] !== defaultThemeName()) {
        $errors[] = 'Balíček vyžaduje jinou základní šablonu.';
    }
    if (($package['mode'] ?? '') !== themePortablePackageMode()) {
        $errors[] = 'Balíček musí být typu portable-static.';
    }

    $name = trim((string)($manifest['name'] ?? ''));
    if ($name === '') {
        $errors[] = 'Manifest musí obsahovat název šablony.';
    } elseif (themePortableStringLength($name) > 80) {
        $errors[] = 'Název šablony je příliš dlouhý.';
    }

    $version = trim((string)($manifest['version'] ?? ''));
    if ($version === '') {
        $errors[] = 'Manifest musí obsahovat verzi šablony.';
    } elseif (preg_match('/^[0-9A-Za-z][0-9A-Za-z._+-]{0,31}$/', $version) !== 1) {
        $errors[] = 'Verze šablony obsahuje nepodporované znaky.';
    }

    $author = trim((string)($manifest['author'] ?? ''));
    if ($author === '') {
        $errors[] = 'Manifest musí obsahovat autora šablony.';
    } elseif (themePortableStringLength($author) > 80) {
        $errors[] = 'Autor šablony je příliš dlouhý.';
    }

    $description = trim((string)($manifest['description'] ?? ''));
    if (themePortableStringLength($description) > 280) {
        $errors[] = 'Popis šablony je příliš dlouhý.';
    }

    $preview = is_array($manifest['preview'] ?? null) ? $manifest['preview'] : [];
    $normalizedPreview = themeNormalizePreviewData($preview);
    if ($preview !== []) {
        $rawColors = is_array($preview['colors'] ?? null) ? $preview['colors'] : [];
        if ($rawColors !== [] && count($rawColors) !== count($normalizedPreview['colors'])) {
            $errors[] = 'Náhled šablony obsahuje neplatné barvy.';
        }
    }
    if (themePortableStringLength($normalizedPreview['summary']) > 180) {
        $errors[] = 'Souhrn náhledu šablony je příliš dlouhý.';
    }
    if (count($normalizedPreview['colors']) > 6) {
        $errors[] = 'Náhled šablony může obsahovat nejvýše 6 barev.';
    }

    if (themePortableSourceManifest(defaultThemeName()) === null) {
        return ['valid' => false, 'errors' => ['Nelze načíst manifest základní šablony.'], 'manifest' => []];
    }
    $baseDefinitions = themeSettingDefinitions(defaultThemeName());
    $rawDefaults = is_array($manifest['settings_defaults'] ?? null) ? $manifest['settings_defaults'] : [];
    $sanitizedDefaults = [];
    foreach ($rawDefaults as $settingKey => $settingValue) {
        if (!is_string($settingKey) || !isset($baseDefinitions[$settingKey])) {
            $errors[] = 'Balíček obsahuje nepodporované výchozí theme setting `' . (string)$settingKey . '`.';
            continue;
        }

        $validated = themeValidateSettingValue($baseDefinitions[$settingKey], $settingValue);
        if (!$validated['valid']) {
            $errors[] = 'Výchozí hodnota `' . $settingKey . '` není platná: ' . $validated['error'];
            continue;
        }

        $sanitizedDefaults[$settingKey] = (string)$validated['value'];
    }

    return [
        'valid' => $errors === [],
        'errors' => $errors,
        'manifest' => [
            'key' => $themeKey,
            'package' => [
                'type' => themePortablePackageType(),
                'schema' => themePortablePackageSchema(),
                'mode' => themePortablePackageMode(),
                'base_theme' => defaultThemeName(),
            ],
            'name' => $name !== '' ? $name : $themeKey,
            'version' => $version !== '' ? $version : '1.0.0',
            'author' => $author !== '' ? $author : 'Kora CMS',
            'description' => $description,
            'preview' => $normalizedPreview,
            'settings_defaults' => $sanitizedDefaults,
        ],
    ];
}

function themePortableCssIsSafe(string $css): bool
{
    $blockedPatterns = [
        '/@import\s+(?:url\()?\s*[\'"]?(?:https?:)?\/\//i',
        '/url\(\s*[\'"]?(?:https?:|data:|javascript:|\/\/)/i',
        '/expression\s*\(/i',
        '/(?:^|[;{]\s*)behavior\s*:/i',
    ];

    foreach ($blockedPatterns as $pattern) {
        if (preg_match($pattern, $css) === 1) {
            return false;
        }
    }

    return true;
}

function themePortableSvgIsSafe(string $svg): bool
{
    return preg_match('/<script|javascript:|onload\s*=|onerror\s*=|<foreignObject/i', $svg) !== 1;
}

/**
 * @return array{valid:bool,error:string}
 */
function themePortablePackageFileValidation(string $relativePath, string $contents): array
{
    $normalizedPath = str_replace('\\', '/', $relativePath);
    if ($normalizedPath === '' || str_contains($normalizedPath, '..') || str_starts_with($normalizedPath, '/')
        || str_contains($normalizedPath, '//') || str_contains($normalizedPath, './')) {
        return ['valid' => false, 'error' => 'Balíček obsahuje neplatnou cestu souboru.'];
    }

    if (preg_match('/(^|\/)\.[^\/]/', $normalizedPath) === 1) {
        return ['valid' => false, 'error' => 'Balíček obsahuje skrytý soubor, který není podporovaný.'];
    }

    if ($normalizedPath === 'theme.json') {
        return ['valid' => true, 'error' => ''];
    }

    if (!str_starts_with($normalizedPath, 'assets/')) {
        return ['valid' => false, 'error' => 'Balíček smí obsahovat jen `theme.json` a soubory v `assets/`.'];
    }

    if (preg_match('/^[A-Za-z0-9._\/-]+$/D', $normalizedPath) !== 1) {
        return ['valid' => false, 'error' => 'Balíček obsahuje nepodporované znaky v cestě souboru.'];
    }

    $extension = strtolower(pathinfo($normalizedPath, PATHINFO_EXTENSION));
    if ($extension === '' || !in_array($extension, themePortablePackageAllowedExtensions(), true)) {
        return ['valid' => false, 'error' => 'Balíček obsahuje nepovolený typ assetu `' . $normalizedPath . '`.'];
    }

    if ($extension === 'css' && !themePortableCssIsSafe($contents)) {
        return ['valid' => false, 'error' => 'CSS asset obsahuje nepovolené externí nebo nebezpečné odkazy.'];
    }

    if ($extension === 'svg' && !themePortableSvgIsSafe($contents)) {
        return ['valid' => false, 'error' => 'SVG asset obsahuje nepovolený aktivní obsah.'];
    }

    return ['valid' => true, 'error' => ''];
}

function themeDeleteDirectory(string $path): void
{
    if ($path === '' || (!is_link($path) && !file_exists($path))) {
        return;
    }

    if (is_link($path) || is_file($path)) {
        if (!unlink($path)) {
            themeLogFilesystemCleanupFailure('delete_file', $path);
        }
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($iterator as $item) {
        if (!$item->isLink() && $item->isDir()) {
            if (!rmdir($item->getPathname())) {
                themeLogFilesystemCleanupFailure('delete_directory', $item->getPathname());
            }
        } else {
            if (!unlink($item->getPathname())) {
                themeLogFilesystemCleanupFailure('delete_file', $item->getPathname());
            }
        }
    }

    if (!rmdir($path)) {
        themeLogFilesystemCleanupFailure('delete_root_directory', $path);
    }
}

/**
 * @return array{time:int,date:int}
 */
function themeZipDosDateTime(?int $timestamp = null): array
{
    $parts = getdate($timestamp ?? time());
    $year = max(1980, min(2107, (int)$parts['year']));
    $month = max(1, min(12, (int)$parts['mon']));
    $day = max(1, min(31, (int)$parts['mday']));
    $hour = max(0, min(23, (int)$parts['hours']));
    $minute = max(0, min(59, (int)$parts['minutes']));
    $second = max(0, min(59, (int)$parts['seconds']));

    return [
        'time' => ($hour << 11) | ($minute << 5) | intdiv($second, 2),
        'date' => (($year - 1980) << 9) | ($month << 5) | $day,
    ];
}

function themeZipUnsignedIntString(int $value): string
{
    return sprintf('%u', $value);
}

/**
 * @param array<string,bool> $seen
 */
function themeZipRegisterEntry(string $name, int $size, array &$seen, int &$files, int &$directories, int &$total): ?string
{
    $directory = str_ends_with($name, '/');
    $key = strtolower(rtrim($name, '/'));
    if ($key === '' || strlen($name) > 65535 || str_starts_with($name, '/') || str_contains($name, '//')
        || str_contains($name, "\0") || preg_match('~(^|/)\.{1,2}(/|$)~', $name)) {
        return 'ZIP balíček obsahuje neplatnou cestu.';
    }
    if (isset($seen[$key])) {
        return 'ZIP balíček obsahuje duplicitní položku `' . $name . '`.';
    }
    $seen[$key] = $directory;
    if ($directory) {
        if ($size !== 0 || ++$directories > themePortablePackageMaxDirectoryCount()) {
            return 'ZIP balíček smí obsahovat nejvýše 48 prázdných záznamů složek.';
        }
    } elseif (++$files > themePortablePackageMaxFileCount()) {
        return 'ZIP balíček obsahuje příliš mnoho souborů (nejvýše 48 včetně `theme.json`).';
    }
    if ($size < 0 || $size > themePortablePackageMaxFileBytes()) {
        return 'Soubor `' . $name . '` překračuje limit 2 MiB.';
    }
    $total += $size;
    return $total > themePortablePackageMaxTotalBytes() ? 'ZIP balíček po rozbalení překračuje limit 5 MiB.' : null;
}

/**
 * @param array<string,string> $files
 */
function themeCreateZipArchive(string $path, array $files): bool
{
    $seen = [];
    $count = $directories = $total = 0;
    $archive = '';
    $centralDirectory = '';
    $offset = 0;
    $dosStamp = themeZipDosDateTime();

    foreach ($files as $entryName => $contents) {
        $entryName = str_replace('\\', '/', (string)$entryName);
        $size = strlen($contents);
        $nameLength = strlen($entryName);
        if (themeZipRegisterEntry($entryName, $size, $seen, $count, $directories, $total) !== null
            || $offset + strlen($centralDirectory) + 76 + 2 * $nameLength + $size + 22 > themePortablePackageMaxZipBytes()) {
            return false;
        }
        $crc = crc32($contents);

        $localHeader = "PK\x03\x04"
            . pack('v', 20)
            . pack('v', 0)
            . pack('v', 0)
            . pack('v', $dosStamp['time'])
            . pack('v', $dosStamp['date'])
            . pack('V', $crc)
            . pack('V', $size)
            . pack('V', $size)
            . pack('v', $nameLength)
            . pack('v', 0)
            . $entryName;

        $archive .= $localHeader . $contents;

        $centralDirectory .= "PK\x01\x02"
            . pack('v', 20)
            . pack('v', 20)
            . pack('v', 0)
            . pack('v', 0)
            . pack('v', $dosStamp['time'])
            . pack('v', $dosStamp['date'])
            . pack('V', $crc)
            . pack('V', $size)
            . pack('V', $size)
            . pack('v', $nameLength)
            . pack('v', 0)
            . pack('v', 0)
            . pack('v', 0)
            . pack('v', 0)
            . pack('V', 0)
            . pack('V', $offset)
            . $entryName;

        $offset += strlen($localHeader) + $size;
    }

    $entriesCount = count($files);
    $endOfCentralDirectory = "PK\x05\x06"
        . pack('v', 0)
        . pack('v', 0)
        . pack('v', $entriesCount)
        . pack('v', $entriesCount)
        . pack('V', strlen($centralDirectory))
        . pack('V', strlen($archive))
        . pack('v', 0);

    $binary = $archive . $centralDirectory . $endOfCentralDirectory;
    if ($path === '' || str_contains($path, "\0") || is_link($path) || !is_dir(dirname($path))) {
        return false;
    }
    $temporary = @tempnam(dirname($path), 'kora-zip-');
    if ($temporary === false) {
        return false;
    }
    try {
        return @file_put_contents($temporary, $binary) === strlen($binary) && @rename($temporary, $path);
    } finally {
        if (is_file($temporary) && !@unlink($temporary)) {
            themeLogFilesystemCleanupFailure('delete_zip_temp_file', $temporary);
        }
    }
}

/**
 * @return array{ok:bool,errors:list<string>,files:array<string,string>}
 */
function themeReadZipArchive(string $path): array
{
    $fail = static fn (string $error): array => ['ok' => false, 'errors' => [$error], 'files' => []];
    $binary = themePortableReadFile($path, themePortablePackageMaxZipBytes());
    if ($binary === null || $binary === '') {
        return $fail('ZIP balíček se nepodařilo přečíst. Zkontrolujte soubor a limit 6 MiB.');
    }

    $end = strrpos($binary, "PK\x05\x06");
    if ($end === false || $end + 22 > strlen($binary)) {
        return $fail('ZIP balíček nemá platnou koncovou hlavičku.');
    }
    $eocd = unpack(
        'vdisk/vdisk_start/ventries_disk/ventries_total/Vcentral_size/Vcentral_offset/vcomment_length',
        $binary,
        $end + 4
    );
    if (!$eocd || $eocd['disk'] !== 0 || $eocd['disk_start'] !== 0 || $eocd['entries_disk'] !== $eocd['entries_total']
        || $end + 22 + $eocd['comment_length'] !== strlen($binary)
        || $eocd['central_offset'] < 0 || $eocd['central_size'] < 0 || $eocd['central_offset'] + $eocd['central_size'] !== $end) {
        return $fail('ZIP balíček má poškozenou koncovou hlavičku.');
    }
    if ($eocd['entries_total'] > themePortablePackageMaxFileCount() + themePortablePackageMaxDirectoryCount()) {
        return $fail('ZIP balíček obsahuje příliš mnoho položek.');
    }

    // Nejprve ověřit celý adresář a všechny rozsahy, teprve poté rozbalovat.
    $start = $offset = $eocd['central_offset'];
    $entries = $seen = [];
    $count = $directories = $total = 0;
    for ($i = 0; $i < $eocd['entries_total']; $i++) {
        if ($offset + 46 > $end || substr($binary, $offset, 4) !== "PK\x01\x02") {
            return $fail('ZIP balíček má poškozený centrální adresář.');
        }
        $central = unpack(
            'vmade_by/vneeded/vflags/vcompression/vtime/vdate/Vcrc/Vcompressed_size/Vuncompressed_size/'
            . 'vname_length/vextra_length/vcomment_length/vdisk_number/vinternal_attr/Vexternal_attr/Vlocal_offset',
            $binary,
            $offset + 4
        );
        if (!$central || $central['disk_number'] !== 0 || $central['compressed_size'] < 0) {
            return $fail('ZIP balíček má nečitelný záznam v centrálním adresáři.');
        }
        $nameOffset = $offset + 46;
        $offset = $nameOffset + $central['name_length'] + $central['extra_length'] + $central['comment_length'];
        if ($offset > $end) {
            return $fail('ZIP balíček má neúplný záznam v centrálním adresáři.');
        }
        $rawName = substr($binary, $nameOffset, $central['name_length']);
        $name = str_replace('\\', '/', $rawName);
        $size = $central['uncompressed_size'];
        $error = themeZipRegisterEntry($name, $size, $seen, $count, $directories, $total);
        if ($error !== null) {
            return $fail($error);
        }
        if (($central['flags'] & ~0x080e) !== 0 || !in_array($central['compression'], [0, 8], true)
            || (($central['external_attr'] >> 16) & 0xf000) === 0xa000) {
            return $fail('Použijte běžné soubory v ZIPu bez šifrování, uložené bez komprese nebo metodou deflate.');
        }
        if ($central['compression'] === 0 && $central['compressed_size'] !== $size) {
            return $fail('ZIP balíček obsahuje soubor s neplatnou velikostí.');
        }

        $localOffset = $central['local_offset'];
        if ($localOffset < 0 || $localOffset + 30 > $start || substr($binary, $localOffset, 4) !== "PK\x03\x04") {
            return $fail('ZIP balíček má neplatnou lokální hlavičku souboru.');
        }
        $local = unpack(
            'vneeded/vflags/vcompression/vtime/vdate/Vcrc/Vcompressed_size/Vuncompressed_size/vname_length/vextra_length',
            $binary,
            $localOffset + 4
        );
        if (!$local || $local['flags'] !== $central['flags'] || $local['compression'] !== $central['compression']
            || $local['name_length'] !== $central['name_length']
            || substr($binary, $localOffset + 30, $local['name_length']) !== $rawName) {
            return $fail('Název nebo způsob uložení souboru se v hlavičkách ZIPu liší.');
        }
        $dataOffset = $localOffset + 30 + $local['name_length'] + $local['extra_length'];
        $next = $dataOffset + $central['compressed_size'];
        if ($next > $start) {
            return $fail('ZIP balíček obsahuje neúplná data souboru.');
        }
        $descriptor = ($central['flags'] & 8) !== 0;
        foreach (['crc', 'compressed_size', 'uncompressed_size'] as $field) {
            if ($local[$field] !== $central[$field] && !($descriptor && $local[$field] === 0)) {
                return $fail('Velikost nebo kontrolní součet souboru se v hlavičkách ZIPu liší.');
            }
        }
        if ($descriptor) {
            $expected = pack('VVV', $central['crc'], $central['compressed_size'], $size);
            if (substr($binary, $next, 16) === "PK\x07\x08" . $expected) {
                $next += 4;
            }
            if ($next + 12 > $start || substr($binary, $next, 12) !== $expected) {
                return $fail('ZIP balíček má neplatný datový popis souboru.');
            }
            $next += 12;
        }
        $entries[] = [$localOffset, $next, $name, $dataOffset, $central];
    }
    if ($offset !== $end) {
        return $fail('Počet položek neodpovídá centrálnímu adresáři ZIPu.');
    }

    sort($entries);
    $position = 0;
    foreach ($entries as [$localOffset, $next]) {
        if ($localOffset !== $position) {
            return $fail('Záznamy souborů v ZIPu na sebe nenavazují.');
        }
        $position = $next;
    }
    if ($position !== $start) {
        return $fail('Obsah ZIPu neodpovídá centrálnímu adresáři.');
    }

    $files = [];
    foreach ($entries as [, , $name, $dataOffset, $central]) {
        $contents = substr($binary, $dataOffset, $central['compressed_size']);
        $size = $central['uncompressed_size'];
        if ($central['compression'] === 8) {
            // Nula znamená pro gzinflate neomezený výstup i u prázdných složek.
            $contents = function_exists('gzinflate') ? @gzinflate($contents, max(1, $size)) : false;
        }
        if (!is_string($contents) || strlen($contents) !== $size) {
            return $fail('ZIP balíček obsahuje poškozená data nebo neplatnou rozbalenou velikost.');
        }
        if (themeZipUnsignedIntString(crc32($contents)) !== themeZipUnsignedIntString($central['crc'])) {
            return $fail('ZIP balíček obsahuje soubor s neplatným CRC.');
        }
        if (!str_ends_with($name, '/')) {
            $files[$name] = $contents;
        }
    }

    return ['ok' => true, 'errors' => [], 'files' => $files];
}

/**
 * @return array{ok:bool,errors:list<string>,path?:string,filename?:string,manifest?:array<string,mixed>}
 */
function themeBuildPortablePackage(?string $themeKey = null): array
{
    $resolvedTheme = resolveThemeName($themeKey);
    if ($themeKey !== null && trim($themeKey) !== '' && $resolvedTheme !== trim($themeKey)) {
        return ['ok' => false, 'errors' => ['Vybraná šablona neexistuje.']];
    }
    $manifest = themePortablePackageManifest($resolvedTheme);
    if ($manifest === []) {
        return ['ok' => false, 'errors' => ['Zkontrolujte soubor `theme.json`, jeho obsah a limit 2 MiB.']];
    }
    $manifestValidation = themeValidatePortablePackageManifest($manifest, $resolvedTheme);
    if (!$manifestValidation['valid']) {
        return ['ok' => false, 'errors' => $manifestValidation['errors']];
    }

    $json = json_encode($manifestValidation['manifest'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || strlen($json) + 1 > themePortablePackageMaxFileBytes()) {
        return ['ok' => false, 'errors' => ['Manifest šablony nelze uložit do souboru `theme.json` do 2 MiB.']];
    }
    $files = [$resolvedTheme . '/theme.json' => $json . "\n"];
    $totalBytes = strlen($json) + 1;
    $assetsPath = themeDirectoryPath($resolvedTheme) . DIRECTORY_SEPARATOR . 'assets';
    $assetsRoot = realpath($assetsPath);
    if (is_link($assetsPath) || $assetsRoot === false || !is_dir($assetsPath)) {
        return ['ok' => false, 'errors' => ['Šablona musí obsahovat vlastní složku `assets/` a soubor `assets/public.css`.']];
    }

    try {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($assetsPath, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            $fullPath = $item->getPathname();
            $realPath = $item->getRealPath();
            if ($item->isLink() || $realPath === false || !str_starts_with($realPath, $assetsRoot . DIRECTORY_SEPARATOR)) {
                return ['ok' => false, 'errors' => ['Složka `assets/` musí obsahovat vlastní soubory a složky, nikoli odkazy.']];
            }
            if ($item->isDir()) {
                continue;
            }

            if (count($files) >= themePortablePackageMaxFileCount()) {
                return ['ok' => false, 'errors' => ['Balíček smí obsahovat nejvýše 48 souborů včetně `theme.json`.']];
            }
            $relativePath = 'assets/' . str_replace(DIRECTORY_SEPARATOR, '/', substr($fullPath, strlen($assetsPath) + 1));
            $remaining = themePortablePackageMaxTotalBytes() - $totalBytes;
            $contents = themePortableReadFile($fullPath, min(themePortablePackageMaxFileBytes(), $remaining));
            if ($contents === null) {
                return ['ok' => false, 'errors' => ['Nelze načíst `' . $relativePath . '`. Zkontrolujte čitelnost, limit 2 MiB na soubor a 5 MiB celkem.']];
            }
            $validation = themePortablePackageFileValidation($relativePath, $contents);
            if (!$validation['valid']) {
                return ['ok' => false, 'errors' => [$validation['error']]];
            }
            $totalBytes += strlen($contents);
            $files[$resolvedTheme . '/' . $relativePath] = $contents;
        }
    } catch (UnexpectedValueException $exception) {
        return ['ok' => false, 'errors' => ['Zkontrolujte, zda lze přečíst celou složku `assets/`.']];
    }

    if (!isset($files[$resolvedTheme . '/assets/public.css'])) {
        return ['ok' => false, 'errors' => ['Šablona musí obsahovat `assets/public.css`.']];
    }

    $tempZipPath = @tempnam(sys_get_temp_dir(), 'kora-theme-');
    if ($tempZipPath === false) {
        return ['ok' => false, 'errors' => ['Nepodařilo se vytvořit dočasný ZIP balíček šablony.']];
    }
    if (!themeCreateZipArchive($tempZipPath, $files)) {
        if (!@unlink($tempZipPath)) {
            themeLogFilesystemCleanupFailure('delete_zip_temp_file', $tempZipPath);
        }
        return ['ok' => false, 'errors' => ['Nepodařilo se zapsat úplný ZIP balíček šablony.']];
    }

    $versionSlug = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string)$manifestValidation['manifest']['version']);
    $versionSlug = $versionSlug !== '' ? $versionSlug : '1.0.0';

    return [
        'ok' => true,
        'errors' => [],
        'path' => $tempZipPath,
        'filename' => 'kora-theme-' . $resolvedTheme . '-' . $versionSlug . '.zip',
        'manifest' => $manifestValidation['manifest'],
    ];
}

function themeUploadErrorMessage(int $uploadError): string
{
    return match ($uploadError) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Nahraný ZIP balíček je příliš velký.',
        UPLOAD_ERR_PARTIAL => 'ZIP balíček se nepodařilo nahrát celý.',
        UPLOAD_ERR_NO_TMP_DIR => 'Na serveru chybí dočasný adresář pro upload.',
        UPLOAD_ERR_CANT_WRITE => 'Server nedokázal uložit nahraný ZIP balíček na disk.',
        UPLOAD_ERR_EXTENSION => 'Upload ZIP balíčku byl zastaven rozšířením PHP.',
        UPLOAD_ERR_NO_FILE => 'Nebyl vybrán žádný ZIP balíček šablony.',
        default => 'Nahrání ZIP balíčku šablony selhalo.',
    };
}

/**
 * @return array<string,mixed>
 */
function themeImportPortablePackageUpload(mixed $upload): array
{
    if (!is_array($upload)) {
        return [
            'ok' => false,
            'errors' => ['Nebyl předán žádný ZIP balíček šablony.'],
        ];
    }

    $uploadError = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
    if (!is_int($uploadError)) {
        return ['ok' => false, 'errors' => ['Server nedostal platný upload ZIP balíčku šablony.']];
    }
    if ($uploadError !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'errors' => [themeUploadErrorMessage($uploadError)]];
    }
    $tmpPath = $upload['tmp_name'] ?? null;
    $size = $upload['size'] ?? null;
    if (!is_string($upload['name'] ?? null) || !is_string($tmpPath) || $tmpPath === '' || !is_int($size) || $size < 0
        || str_contains($tmpPath, "\0") || str_contains($tmpPath, '://') || is_link($tmpPath) || !is_file($tmpPath)
        || !is_string($upload['type'] ?? '') || !is_string($upload['full_path'] ?? '')) {
        return ['ok' => false, 'errors' => ['Server nedostal platný upload ZIP balíčku šablony.']];
    }
    $actualSize = @filesize($tmpPath);
    if ($size > themePortablePackageMaxZipBytes() || $actualSize > themePortablePackageMaxZipBytes()) {
        return ['ok' => false, 'errors' => ['Vyberte ZIP balíček o velikosti nejvýše 6 MiB.']];
    }
    if ($actualSize !== $size) {
        return ['ok' => false, 'errors' => [themeUploadErrorMessage(UPLOAD_ERR_PARTIAL)]];
    }

    $inspectedUpload = koraInspectUploadedFile($upload, [
        'max_bytes' => themePortablePackageMaxZipBytes(),
        'no_file_error' => themeUploadErrorMessage(UPLOAD_ERR_NO_FILE),
        'upload_error' => themeUploadErrorMessage($uploadError),
        'invalid_upload_error' => 'Server nedostal platný upload ZIP balíčku šablony.',
        'empty_file_error' => 'ZIP balíček šablony je prázdný.',
    ]);
    if (empty($inspectedUpload['ok'])) {
        return [
            'ok' => false,
            'errors' => [(string)$inspectedUpload['error']],
        ];
    }

    $tmpName = (string)$inspectedUpload['tmp_path'];
    $zipResult = themeReadZipArchive($tmpName);
    if (!$zipResult['ok']) {
        return [
            'ok' => false,
            'errors' => $zipResult['errors'],
        ];
    }

    $archiveFiles = $zipResult['files'];
    $files = [];
    $errors = [];
    $packageThemeKey = '';
    $totalBytes = 0;

    if ($archiveFiles === []) {
        $errors[] = 'ZIP balíček šablony je prázdný.';
    }
    foreach ($archiveFiles as $entryName => $contents) {
        $segments = explode('/', (string)$entryName);
        $baseName = end($segments);
        if ($segments[0] === '__MACOSX' || $baseName === '.DS_Store' || str_starts_with($baseName, '._')) {
            continue;
        }

        if (count($segments) < 2) {
            $errors[] = 'ZIP balíček musí mít jediný kořenový adresář s obsahem šablony.';
            break;
        }

        $rootThemeKey = array_shift($segments);
        if (!isValidThemeKey($rootThemeKey) || trim($rootThemeKey) !== $rootThemeKey) {
            $errors[] = 'ZIP balíček používá neplatný kořenový adresář šablony.';
            break;
        }

        if ($packageThemeKey === '') {
            $packageThemeKey = $rootThemeKey;
        } elseif ($packageThemeKey !== $rootThemeKey) {
            $errors[] = 'ZIP balíček obsahuje více kořenových adresářů šablon.';
            break;
        }

        $relativePath = implode('/', $segments);
        $validation = themePortablePackageFileValidation($relativePath, $contents);
        if (!$validation['valid']) {
            $errors[] = $validation['error'];
            continue;
        }

        $totalBytes += strlen($contents);
        $files[$relativePath] = $contents;
    }

    if ($packageThemeKey === '') {
        $errors[] = 'ZIP balíček neobsahuje platný kořenový adresář šablony.';
    }
    if (!isset($files['theme.json'])) {
        $errors[] = 'ZIP balíček musí obsahovat soubor `theme.json`.';
    }
    if (!isset($files['assets/public.css'])) {
        $errors[] = 'ZIP balíček musí obsahovat soubor `assets/public.css`.';
    }
    if ($packageThemeKey !== '' && (file_exists(themeDirectoryPath($packageThemeKey)) || is_link(themeDirectoryPath($packageThemeKey)))) {
        $errors[] = 'Šablona s klíčem `' . $packageThemeKey . '` už na serveru existuje.';
    }

    $decodedManifest = isset($files['theme.json']) ? json_decode($files['theme.json'], true) : null;
    if (!is_array($decodedManifest)) {
        $errors[] = 'Soubor `theme.json` neobsahuje platný JSON manifest.';
    }

    $manifestValidation = ['valid' => false, 'errors' => [], 'manifest' => []];
    if ($packageThemeKey !== '' && is_array($decodedManifest)) {
        $manifestValidation = themeValidatePortablePackageManifest($decodedManifest, $packageThemeKey);
        if (!$manifestValidation['valid']) {
            $errors = array_merge($errors, $manifestValidation['errors']);
        }
    }

    if ($errors !== []) {
        return [
            'ok' => false,
            'errors' => array_values(array_unique($errors)),
        ];
    }

    $json = json_encode($manifestValidation['manifest'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || strlen($json) + 1 > themePortablePackageMaxFileBytes()
        || $totalBytes - strlen($files['theme.json']) + strlen($json) + 1 > themePortablePackageMaxTotalBytes()) {
        return ['ok' => false, 'errors' => ['Po úpravě manifestu musí mít soubor nejvýše 2 MiB a balíček nejvýše 5 MiB.']];
    }
    $files['theme.json'] = $json . "\n";

    $tempImportDir = themeBasePath() . DIRECTORY_SEPARATOR . '__import_' . bin2hex(random_bytes(8));
    $tempThemeDir = $tempImportDir . DIRECTORY_SEPARATOR . $packageThemeKey;
    $targetThemeDir = themeDirectoryPath($packageThemeKey);
    if (is_link(themeBasePath()) || !@mkdir($tempImportDir, 0700)) {
        return ['ok' => false, 'errors' => ['Nepodařilo se vytvořit dočasný adresář pro import šablony.']];
    }

    try {
        if (!@mkdir($tempThemeDir, 0775)) {
            throw new RuntimeException('Nepodařilo se vytvořit dočasný adresář pro import šablony.');
        }

        foreach ($files as $relativePath => $contents) {
            $destination = $tempThemeDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
            $destinationDir = dirname($destination);
            if (!is_dir($destinationDir) && !@mkdir($destinationDir, 0775, true)) {
                throw new RuntimeException('Nepodařilo se připravit strukturu souborů pro import šablony.');
            }

            if (file_exists($destination) || is_link($destination) || @file_put_contents($destination, $contents) !== strlen($contents)) {
                throw new RuntimeException('Nepodařilo se uložit soubor `' . $relativePath . '` do importované šablony.');
            }
        }

        clearstatcache(true, $targetThemeDir);
        if (file_exists($targetThemeDir) || is_link($targetThemeDir) || !@rename($tempThemeDir, $targetThemeDir)) {
            throw new RuntimeException('Nepodařilo se přesunout importovanou šablonu do adresáře `themes/`.');
        }
    } catch (Throwable $exception) {
        return [
            'ok' => false,
            'errors' => [$exception->getMessage()],
        ];
    } finally {
        themeDeleteDirectory($tempImportDir);
    }

    return [
        'ok' => true,
        'errors' => [],
        'theme_key' => $packageThemeKey,
        'manifest' => $manifestValidation['manifest'],
    ];
}

function themeSafeRelativePath(string $path): string
{
    $normalized = trim(str_replace('\\', '/', $path), '/');
    if ($normalized === ''
        || str_contains($normalized, '..')
        || preg_match('/[^A-Za-z0-9._\\/-]/', $normalized) === 1
    ) {
        throw new InvalidArgumentException('Invalid theme path.');
    }

    return $normalized;
}

function themeTemplatePath(string $bucket, string $templateName, ?string $themeKey = null): string
{
    $resolvedTheme = resolveThemeName($themeKey);
    $relativePath = themeSafeRelativePath($templateName);
    if (!str_ends_with($relativePath, '.php')) {
        $relativePath .= '.php';
    }

    $relativeFsPath = str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    $candidates = [
        themeBasePath() . DIRECTORY_SEPARATOR . $resolvedTheme . DIRECTORY_SEPARATOR . $bucket . DIRECTORY_SEPARATOR . $relativeFsPath,
    ];

    if ($resolvedTheme !== defaultThemeName()) {
        $candidates[] = themeBasePath() . DIRECTORY_SEPARATOR . defaultThemeName() . DIRECTORY_SEPARATOR . $bucket . DIRECTORY_SEPARATOR . $relativeFsPath;
    }

    foreach ($candidates as $candidatePath) {
        if (is_file($candidatePath)) {
            return $candidatePath;
        }
    }

    throw new RuntimeException("Theme template not found: {$bucket}/{$relativePath}");
}

function themeViewPath(string $viewName, ?string $themeKey = null): string
{
    return themeTemplatePath('views', $viewName, $themeKey);
}

function themePartialPath(string $partialName, ?string $themeKey = null): string
{
    return themeTemplatePath('partials', $partialName, $themeKey);
}

function themeLayoutPath(string $layoutName = 'base', ?string $themeKey = null): string
{
    return themeTemplatePath('layouts', $layoutName, $themeKey);
}

function themeAssetUrl(string $path, ?string $themeKey = null): string
{
    $resolvedTheme = resolveThemeName($themeKey);
    $relativePath = themeSafeRelativePath($path);
    $encodedSegments = array_map('rawurlencode', explode('/', $relativePath));

    return BASE_URL
        . '/themes/'
        . rawurlencode($resolvedTheme)
        . '/'
        . implode('/', $encodedSegments);
}

function themePreviewAssetPath(?string $themeKey = null): string
{
    $resolvedTheme = resolveThemeName($themeKey);
    $themePath = themeDirectoryPath($resolvedTheme);

    foreach (['preview.svg', 'preview.webp', 'preview.png', 'preview.jpg', 'preview.jpeg'] as $filename) {
        $candidate = $themePath . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . $filename;
        if (is_file($candidate)) {
            return $candidate;
        }
    }

    return '';
}

function themePreviewAssetUrl(?string $themeKey = null): string
{
    $previewPath = themePreviewAssetPath($themeKey);
    if ($previewPath === '') {
        return '';
    }

    return themeAssetUrl('assets/' . basename($previewPath), $themeKey);
}

/**
 * @param array<string,mixed> $data
 */
function renderThemeTemplate(string $bucket, string $templateName, array $data = [], ?string $themeKey = null): string
{
    $resolvedTheme = resolveThemeName($themeKey);
    $templatePath = themeTemplatePath($bucket, $templateName, $resolvedTheme);
    $themeManifest = themeManifest($resolvedTheme);

    ob_start();
    extract($data, EXTR_SKIP);
    include $templatePath;
    return (string)ob_get_clean();
}

/**
 * @param array<string,mixed> $data
 */
function renderThemeView(string $viewName, array $data = [], ?string $themeKey = null): string
{
    return renderThemeTemplate('views', $viewName, $data, $themeKey);
}

/**
 * @param array<string,mixed> $data
 */
function renderThemePartial(string $partialName, array $data = [], ?string $themeKey = null): string
{
    return renderThemeTemplate('partials', $partialName, $data, $themeKey);
}

/**
 * @param array<string,mixed> $pageData
 */
function renderPublicPage(array $pageData): void
{
    $themeName = resolveThemeName(isset($pageData['theme']) ? (string)$pageData['theme'] : null);
    $siteName = getSetting('site_name', 'Kora CMS');
    $pageTitle = trim((string)($pageData['title'] ?? $siteName));
    if ($pageTitle === '') {
        $pageTitle = $siteName;
    }

    $viewName = trim((string)($pageData['view'] ?? ''));
    if ($viewName === '') {
        throw new InvalidArgumentException('Missing public theme view.');
    }

    $meta = is_array($pageData['meta'] ?? null) ? $pageData['meta'] : [];
    if (!isset($meta['title'])) {
        $meta['title'] = $pageTitle;
    }

    $bodyClasses = ['theme-public', 'theme-' . $themeName];
    $bodyClass = trim((string)($pageData['body_class'] ?? ''));
    if ($bodyClass !== '') {
        $bodyClasses[] = $bodyClass;
    }
    $extraBodyClasses = is_array($pageData['body_classes'] ?? null) ? $pageData['body_classes'] : [];
    foreach ($extraBodyClasses as $extraBodyClass) {
        $extraBodyClass = trim((string)$extraBodyClass);
        if ($extraBodyClass !== '') {
            $bodyClasses[] = $extraBodyClass;
        }
    }
    // Přihlášené stránky obsahují osobní navigaci a odhlašovací formulář.
    if (isLoggedIn() && !headers_sent()) {
        header('Cache-Control: private, no-store, max-age=0');
    }
    $hasAdminBar = showAdminNavigation();
    if ($hasAdminBar) {
        $bodyClasses[] = 'has-admin-bar';
    }

    $viewData = is_array($pageData['view_data'] ?? null) ? $pageData['view_data'] : [];
    $viewData['viewerIsAdmin'] = $hasAdminBar && ($viewData['viewerIsAdmin'] ?? true);
    if (!array_key_exists('currentDate', $viewData)) {
        $viewData['currentDate'] = date('Y-m-d');
    }

    $contentHtml = renderThemeView(
        $viewName,
        $viewData,
        $themeName
    );

    $layoutPath = themeLayoutPath((string)($pageData['layout'] ?? 'base'), $themeName);
    $currentNav = (string)($pageData['current_nav'] ?? '');
    $adminEditUrl = (string)($pageData['admin_edit_url'] ?? '');
    $pageKind = (string)($pageData['page_kind'] ?? 'page');
    $showSiteDescription = (bool)($pageData['show_site_description'] ?? false);
    $siteDescription = (string)($pageData['site_description'] ?? getSetting('site_description', ''));
    $mainClass = trim('site-main ' . (string)($pageData['main_class'] ?? ''));
    $bodyClassAttr = implode(' ', array_unique(array_filter($bodyClasses)));
    $themeManifest = themeManifest($themeName);
    $extraHeadHtml = (string)($pageData['extra_head_html'] ?? '');
    $currentRequestUri = safePublicReturnTarget((string)($_SERVER['REQUEST_URI'] ?? ''), BASE_URL . '/index.php');

    $headerData = [
        'siteName' => $siteName,
        'siteDescription' => $siteDescription,
        'showSiteDescription' => $showSiteDescription,
        'currentNav' => $currentNav,
        'pageKind' => $pageKind,
    ];

    include $layoutPath;
}

/**
 * @param array<string,mixed> $options
 */
function renderPublicNotFoundPage(array $options = []): void
{
    http_response_code(404);
    sendNoStoreNoIndexHeaders();
    header('Content-Type: text/html; charset=UTF-8');
    sendNoSniffHeader();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
        exit;
    }

    $text = static fn (mixed $value): ?string =>
        is_string($value) && trim($value) !== '' ? trim($value) : null;
    $viewData = is_array($options['view_data'] ?? null) ? $options['view_data'] : [];
    $themeName = resolveThemeName();
    $bodyClass = $text($options['body_class'] ?? null) ?? 'page-not-found';

    // Běžný layout vytváří SEO odkazy, návrat na aktuální URL a v patičce počítá návštěvu.
    $title = $text($viewData['title'] ?? null) ?? $text($options['title'] ?? null) ?? 'Stránka nenalezena';
    $viewData['title'] = $title;
    $viewData['message'] = $text($viewData['message'] ?? null) ?? 'Požadovaný obsah se nepodařilo najít nebo už není veřejně dostupný.';
    $viewData['showContact'] = isModuleEnabled('contact');
    echo renderThemeTemplate('layouts', 'not-found', [
        'themeName' => $themeName,
        'siteName' => $text(getSetting('site_name', '')) ?? 'Kora CMS',
        'title' => $title,
        'bodyClassAttr' => implode(' ', array_unique(['theme-public', 'theme-' . $themeName, 'page-not-found', $bodyClass])),
        'content' => renderThemeView('not-found', $viewData, $themeName),
    ], $themeName);
    exit;
}
/**
 * @param array<string,mixed> $pageData
 */
function renderPublicEmbedPage(array $pageData): void
{
    $themeName = resolveThemeName(isset($pageData['theme']) ? (string)$pageData['theme'] : null);
    $siteName = getSetting('site_name', 'Kora CMS');
    $pageTitle = trim((string)($pageData['title'] ?? $siteName));
    if ($pageTitle === '') {
        $pageTitle = $siteName;
    }

    $viewName = trim((string)($pageData['view'] ?? ''));
    if ($viewName === '') {
        throw new InvalidArgumentException('Missing public embed theme view.');
    }

    $meta = is_array($pageData['meta'] ?? null) ? $pageData['meta'] : [];
    if (!isset($meta['title'])) {
        $meta['title'] = $pageTitle;
    }

    $bodyClasses = ['theme-public', 'theme-' . $themeName, 'theme-embed'];
    $bodyClass = trim((string)($pageData['body_class'] ?? ''));
    if ($bodyClass !== '') {
        $bodyClasses[] = $bodyClass;
    }
    $extraBodyClasses = is_array($pageData['body_classes'] ?? null) ? $pageData['body_classes'] : [];
    foreach ($extraBodyClasses as $extraBodyClass) {
        $extraBodyClass = trim((string)$extraBodyClass);
        if ($extraBodyClass !== '') {
            $bodyClasses[] = $extraBodyClass;
        }
    }

    $contentHtml = renderThemeView(
        $viewName,
        is_array($pageData['view_data'] ?? null) ? $pageData['view_data'] : [],
        $themeName
    );

    sendFramePolicyHeaders(pageContentSecurityPolicy(), true);
    header('X-Robots-Tag: noindex', true);
    header('Cache-Control: private, no-store', true);

    $mainClass = trim('site-main site-main--embed ' . (string)($pageData['main_class'] ?? ''));
    $bodyClassAttr = implode(' ', array_unique(array_filter($bodyClasses)));
    $extraHeadHtml = (string)($pageData['extra_head_html'] ?? '');
    $coreStylesheetUrl = themeAssetUrl('assets/public-core.css', defaultThemeName());
    $stylesheetUrl = themeAssetUrl('assets/public.css', $themeName);

    echo "<!DOCTYPE html>\n";
    echo '<html lang="cs">' . "\n";
    echo "<head>\n";
    echo '  <meta charset="utf-8">' . "\n";
    echo '  <meta name="viewport" content="width=device-width, initial-scale=1">' . "\n";
    echo '  <title>' . h((string)$meta['title']) . "</title>\n";
    echo faviconTag();
    echo seoMeta($meta);
    echo '  <link rel="stylesheet" href="' . h($coreStylesheetUrl) . '">' . "\n";
    echo '  <link rel="stylesheet" href="' . h($stylesheetUrl) . '">' . "\n";
    echo $extraHeadHtml;
    echo "</head>\n";
    echo '<body class="' . h($bodyClassAttr) . '">' . "\n";
    echo '  <a class="skip-link" href="#main">Přeskočit na obsah</a>' . "\n";
    echo '  <main id="main" class="' . h($mainClass) . '">' . "\n";
    echo '    <div class="container"><div class="page-stack">' . $contentHtml . "</div></div>\n";
    echo "  </main>\n";
    echo "</body>\n";
    echo "</html>";
}
