<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require_once dirname(__DIR__) . '/lib/theme.php';

function isLoggedIn(): bool
{
    return isset($_SESSION['role']);
}

function isSuperAdmin(): bool
{
    return !empty($_SESSION['super']);
}

function isPublicUser(): bool
{
    return ($_SESSION['role'] ?? '') === 'public';
}

function getSetting(string $key, string $default = ''): string
{
    return $GLOBALS['themeEditorSettings'][$key] ?? $default;
}

function isModuleEnabled(string $module): bool
{
    return $module !== 'newsletter';
}

function themeEditorCheck(bool $ok, string $reason): void
{
    if (!$ok) {
        throw new RuntimeException($reason);
    }
}

$key = defaultThemeName();
$storageKey = themeSettingStorageKey($key);
$GLOBALS['themeEditorSettings'] = [$storageKey => '{"accent":"#123456"}'];
$defaults = themeDefaultSettings($key);
$color = themeSettingDefinitions($key)['accent'];
themeEditorCheck(!themeValidateSettingValue($color, ['#333'])['valid'], 'Pole není hex barva.');
themeEditorCheck(!themeValidateSettingValue($color, '#fff')['valid'], 'Nedostatečný kontrast akcentu.');
themeEditorCheck(themeValidateSettingValue($color, '#AbC')['valid'] === false, 'Zkrácený světlý zápis nesmí obejít kontrast.');
themeEditorCheck(themeValidateSettingValue($color, '#12A')['value'] === '#1122aa', 'Zkrácený zápis barvy.');

$_SESSION = ['role' => 'admin', 'super' => true];
setThemePreview($key, ['accent' => '#123']);
$first = themePreviewData();
themeEditorCheck(themeSettingsValues($key)['accent'] === '#112233' && themePersistedSettingsValues($key)['accent'] === '#123456', 'Náhled nesmí změnit uloženou barvu.');
setThemePreview($key, ['accent' => '#123']);
themeEditorCheck($first['id'] !== themePreviewData()['id'], 'Dva náhledy musí mít odlišné identifikátory.');
$GLOBALS['themeEditorSettings'][$storageKey] = '{"accent":"#212121"}';
themeEditorCheck(themeSettingsValues($key)['accent'] === '#212121' && !empty($_SESSION['cms_theme_preview_expired']), 'Zastaralý náhled překrývá nový vzhled.');
foreach ([[], ['role' => 'admin'], ['role' => 'public', 'super' => true]] as $role) {
    $_SESSION = ['role' => 'admin', 'super' => true];
    setThemePreview($key, $defaults);
    $_SESSION = $role + ['cms_theme_preview' => $_SESSION['cms_theme_preview']];
    themeEditorCheck(themePreviewData() === [] && !isset($_SESSION['cms_theme_preview']), 'Náhled zůstal bez oprávnění.');
}

$select = [
    'type' => 'select',
    'default' => 'list',
    'options' => ['list' => [], 'mail' => ['requires_modules' => ['newsletter']]],
];
themeEditorCheck(themeAvailableSelectValue($select, 'mail') === 'list', 'Veřejný výpis potřebuje dostupnou variantu.');
themeEditorCheck(themeValidateSettingValue($select, 'mail')['valid'] && !themeValidateSettingValue($select, 'mail', true)['valid'], 'Vypnutá možnost se zachová, ale nesmí jít nově vybrat.');
echo "OK: editor vzhledu, náhled, oprávnění a zachování nastavení.\n";
