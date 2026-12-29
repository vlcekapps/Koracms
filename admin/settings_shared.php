<?php

/**
 * @return array{
 *   errors?: list<string>,
 *   field_errors?: list<string>,
 *   field_error_messages?: array<string, string>,
 *   form?: array<string, string>,
 *   revision?: string,
 *   success?: string
 * }
 */
function settingsFlashPull(): array
{
    $flash = $_SESSION['settings_flash'] ?? [];
    unset($_SESSION['settings_flash']);
    return is_array($flash) ? $flash : [];
}

/**
 * @param array{
 *   errors?: list<string>,
 *   field_errors?: list<string>,
 *   field_error_messages?: array<string, string>,
 *   form?: array<string, string>,
 *   revision?: string,
 *   success?: string
 * } $flash
 */
function settingsFlashSet(array $flash): void
{
    // Applying a profile is a one-off instruction, never part of a recoverable draft.
    unset($flash['form']['apply_site_profile']);
    $_SESSION['settings_flash'] = $flash;
}

/** @return list<string> */
function settingsFormKeys(bool $modulesOnly): array
{
    $modules = array_keys(moduleDefaultSettings());
    if ($modulesOnly) {
        return array_merge($modules, ['visitor_tracking_enabled', 'stats_retention_days']);
    }

    $keys = array_merge($modules, array_keys(settingsDefaultFormState()), [
        'site_logo', 'site_favicon', 'active_theme', 'nav_module_order',
    ]);
    foreach (siteProfileDefinitions() as $profile) {
        if (isset($profile['theme'])) {
            $keys[] = themeSettingStorageKey($profile['theme']);
        }
        foreach (array_keys($profile['settings'] ?? []) as $key) {
            $keys[] = $key;
        }
    }
    return array_values(array_unique(array_diff($keys, ['apply_site_profile'])));
}

// Sign only the fields this form or its presets may overwrite, not unrelated cron timestamps.
function settingsFormRevision(bool $modulesOnly, ?PDO $lock = null): string
{
    return settingsRevisionForKeys(settingsFormKeys($modulesOnly), $modulesOnly ? 'modules' : 'site', $lock);
}

/** @param list<string> $keys */
function settingsRevisionForKeys(array $keys, string $context, ?PDO $lock = null): string
{
    if ($lock !== null) {
        $stmt = $lock->prepare('SELECT `key`, value FROM cms_settings WHERE `key` IN ('
            . implode(',', array_fill(0, count($keys), '?')) . ') ORDER BY `key` FOR UPDATE');
        $stmt->execute($keys);
        $values = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    } else {
        $values = array_intersect_key(getSettings(), array_flip($keys));
    }
    ksort($values);
    $_SESSION['settings_revision_key'] ??= bin2hex(random_bytes(32));
    return hash_hmac('sha256', serialize([$context, $keys, $values]), $_SESSION['settings_revision_key']);
}

function settingsRevisionError(): string
{
    return 'Nastavení se mezitím změnilo nebo formulář nedorazil celý. Nic se neuložilo. Zkontrolujte aktuální hodnoty a změny zadejte znovu.';
}

/** @return list<string> */
function settingsCheckboxKeys(): array
{
    return [
        'public_registration_enabled', 'github_issues_enabled', 'notify_form_submission',
        'notify_pending_content', 'notify_chat_message', 'cookie_consent_enabled', 'maintenance_mode',
        'apply_site_profile', 'blog_authors_index_enabled', 'comments_enabled',
        'comment_notify_admin', 'comment_notify_author_approve',
    ];
}

function settingsFieldVisible(string $key): bool
{
    if (str_starts_with($key, 'comment') || $key === 'blog_authors_index_enabled') {
        return isModuleEnabled('blog');
    }
    return !in_array($key, ['notify_chat_message', 'chat_retention_days'], true) || isModuleEnabled('chat');
}

/** @return array<string,array{int,int,string}> */
function settingsNumberLimits(): array
{
    return [
        'news_per_page' => [1, 100, 'Novinek na stránku'],
        'blog_per_page' => [1, 100, 'Článků blogu na stránku'],
        'events_per_page' => [1, 100, 'Akcí na stránku'],
        'comment_close_days' => [0, 3650, 'Uzavření komentářů ve dnech'],
        'chat_retention_days' => [0, 3650, 'Mazání vyřízených zpráv Chatu ve dnech'],
        'upload_max_size_mb' => [1, 500, 'Maximální velikost uploadu v MB'],
    ];
}

/**
 * @return array<string, string>
 */
function settingsDefaultFormState(): array
{
    return [
        'site_name' => getSetting('site_name'),
        'site_description' => getSetting('site_description'),
        'contact_email' => getSetting('contact_email'),
        'site_profile' => currentSiteProfileKey(),
        'board_public_label' => getSetting('board_public_label', boardModulePublicLabel()),
        'public_registration_enabled' => getSetting('public_registration_enabled', '1'),
        'github_issues_enabled' => getSetting('github_issues_enabled', '0'),
        'github_issues_repository' => getSetting('github_issues_repository', ''),
        'news_per_page' => getSetting('news_per_page', '10'),
        'blog_per_page' => getSetting('blog_per_page', '10'),
        'events_per_page' => getSetting('events_per_page', '10'),
        'blog_authors_index_enabled' => getSetting('blog_authors_index_enabled', '0'),
        'comments_enabled' => getSetting('comments_enabled', '1'),
        'comment_moderation_mode' => commentModerationMode(),
        'comment_close_days' => getSetting('comment_close_days', '0'),
        'comment_notify_admin' => getSetting('comment_notify_admin', '1'),
        'comment_notify_author_approve' => getSetting('comment_notify_author_approve', '0'),
        'comment_notify_email' => getSetting('comment_notify_email', ''),
        'comment_blocked_emails' => getSetting('comment_blocked_emails', ''),
        'comment_spam_words' => getSetting('comment_spam_words', ''),
        'notify_form_submission' => getSetting('notify_form_submission', '1'),
        'notify_pending_content' => getSetting('notify_pending_content', '1'),
        'notify_chat_message' => getSetting('notify_chat_message', '0'),
        'chat_retention_days' => getSetting('chat_retention_days', '0'),
        'upload_max_size_mb' => (string)koraDefaultUploadMaxSizeMb(),
        'content_editor' => getSetting('content_editor', 'html'),
        'ga4_measurement_id' => getSetting('ga4_measurement_id', ''),
        'custom_head_code' => getSetting('custom_head_code', ''),
        'custom_footer_code' => getSetting('custom_footer_code', ''),
        'og_image_default' => getSetting('og_image_default', ''),
        'cookie_consent_enabled' => getSetting('cookie_consent_enabled', '0'),
        'cookie_consent_text' => getSetting(
            'cookie_consent_text',
            'Tento web používá soubory cookies ke zlepšení vašeho zážitku z prohlížení.'
        ),
        'maintenance_mode' => getSetting('maintenance_mode', '0'),
        'maintenance_text' => getSetting(
            'maintenance_text',
            'Právě probíhá údržba webu. Brzy budeme zpět, děkujeme za trpělivost.'
        ),
        'apply_site_profile' => '0',
    ];
}

/**
 * @return array<string, string>
 */
function settingsFieldErrorMessages(): array
{
    return [
        'site_name' => 'Doplňte krátký název webu, například název organizace nebo projektu.',
        'contact_email' => 'Zadejte úplnou kontaktní e-mailovou adresu ve tvaru jmeno@example.cz, nebo pole nechte prázdné.',
        'board_public_label' => 'Zkraťte veřejný název sekce vývěsky na nejvýše 60 znaků, například Úřední deska.',
        'github_issues_repository' => 'Zadejte repozitář ve formátu owner/repo, například vlcekapps/Koracms, nebo pole nechte prázdné.',
        'comment_notify_email' => 'Zadejte úplnou e-mailovou adresu pro upozornění ve tvaru jmeno@example.cz, nebo pole nechte prázdné.',
        'upload_max_size_mb' => 'Zadejte celé číslo od 1 do 500 podle limitu hostingu.',
        'site_favicon' => 'Nahrajte faviconu ve formátu ICO nebo PNG o velikosti nejvýše 256 KB, nebo pole nechte prázdné a stávající faviconu neměňte.',
        'site_logo' => 'Nahrajte logo ve formátu JPEG, PNG, GIF nebo WebP o velikosti nejvýše 2 MB, nebo pole nechte prázdné a stávající logo neměňte.',
    ];
}
