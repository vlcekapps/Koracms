<?php

/** @return list<string> */
function rcThemeEditorHttp(string $baseUrl, string $cookie, string $key): array
{
    $issues = [];
    $url = $baseUrl . '/admin/themes.php';
    $form = static function () use ($url, $cookie, $key): array {
        $page = fetchUrl($url, $cookie, 0);
        if (!str_contains($page['status'], '200') || extractHiddenInputValue($page['body'], 'theme_key') !== $key) {
            throw new RuntimeException('Pro test vzhledu není aktivní dočasná šablona.');
        }
        return [
            'csrf_token' => extractHiddenInputValue($page['body'], 'csrf_token'),
            'theme_revision' => extractHiddenInputValue($page['body'], 'theme_revision'),
            'theme_key' => $key,
        ];
    };
    $submit = static function (array $fields) use ($url, $cookie): array {
        $response = postUrl($url, $fields, $cookie, 0);
        clearSettingsCache();
        return $response;
    };
    $settings = [];
    foreach (themeSettingDefinitions($key) as $name => $definition) {
        if (!themeSettingIsAvailable($definition)) {
            continue;
        }
        if ($definition['type'] === 'select') {
            $available = themeAvailableSelectOptions($definition);
            if ($available === []) {
                continue;
            }
            $value = isset($available[$definition['default']]) ? $definition['default'] : '';
        } else {
            $value = $definition['default'];
        }
        $settings['theme_settings[' . $name . ']'] = $value;
    }

    $initial = $form();
    $save = ['form_action' => 'save_theme_settings'];
    $badTarget = $submit(['theme_key' => '__missing__'] + $initial + $save + $settings);
    $partial = $submit($initial + $save);
    if (!str_contains($badTarget['body'], 'href="#theme-appearance-heading"')
        || !str_contains($partial['status'], '303') || themePersistedSettings($key) !== []) {
        $issues[] = 'Editor nezastavil neúplný formulář nebo změnu cílové šablony.';
    }
    $saveResult = $submit($initial + $save + ['theme_settings[accent]' => '#123'] + $settings);
    if (!str_contains($saveResult['status'], '303') || (themePersistedSettings($key)['accent'] ?? '') !== '#112233') {
        $issues[] = 'Uložení zkrácené hex barvy do dočasné šablony selhalo.';
    }
    $stale = $submit($initial + $save + $settings);
    $stalePage = fetchUrl($url, $cookie, 0);
    if (!str_contains($stale['status'], '303') || !str_contains($stalePage['body'], 'Nic se neuložilo.')
        || (themePersistedSettings($key)['accent'] ?? '') !== '#112233') {
        $issues[] = 'Starší karta přepsala vzhled nebo nevysvětlila konflikt.';
    }

    $draft = $submit($form() + ['form_action' => 'preview_theme_settings'] + $settings);
    $activate = $submit($form() + ['form_action' => 'activate_theme', 'active_theme' => $key]);
    if (!str_contains($draft['status'], '302') || !str_contains($activate['body'], 'V náhledu máte neuložené změny.')) {
        $issues[] = 'Aktivace nechrání neuložený náhled vzhledu.';
    }
    $reset = $form() + ['form_action' => 'reset_theme_settings'];
    $blocked = $submit($reset);
    if (!str_contains($blocked['body'], 'href="#confirm_theme_reset"')
        || !str_contains($blocked['body'], 'aria-describedby="theme-reset-help confirm_theme_reset-error"')
        || (themePersistedSettings($key)['accent'] ?? '') !== '#112233') {
        $issues[] = 'Obnovení vzhledu nevyžaduje přístupné potvrzení.';
    }
    $confirmed = $submit($reset + ['confirm_theme_reset' => '1']);
    if (!str_contains($confirmed['status'], '303') || themePersistedSettings($key) !== []) {
        $issues[] = 'Potvrzené obnovení vzhledu nevrátilo výchozí barvy.';
    }
    $submit($form() + ['form_action' => 'clear_preview']);
    return $issues;
}
