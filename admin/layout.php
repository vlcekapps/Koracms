<?php

require_once __DIR__ . '/../db.php';

/** @return array<string, list<string>> */
function adminEditorFormFields(): array
{
    return [
        'article' => ['title', 'slug', 'perex', 'content', 'category_id', 'category_selection_mode', 'tag_selection_mode', 'publish_at', 'unpublish_at', 'admin_note', 'meta_title', 'meta_description', 'article_status'],
        'news' => ['title', 'slug', 'content', 'publish_at', 'unpublish_at', 'admin_note', 'meta_title', 'meta_description', 'article_status'],
        'event' => ['title', 'slug', 'event_kind', 'event_type_id', 'place_id', 'excerpt', 'description', 'program_note', 'location', 'organizer_name', 'organizer_email', 'registration_url', 'price_note', 'accessibility_note', 'event_date', 'event_time', 'event_end_date', 'event_end_time', 'recurrence_frequency', 'recurrence_interval', 'recurrence_count', 'publish_at', 'unpublish_at', 'admin_note', 'article_status'],
        'place' => ['name', 'slug', 'place_kind', 'category', 'locality', 'address', 'excerpt', 'description', 'url', 'latitude', 'longitude', 'opening_hours', 'contact_phone', 'contact_email', 'meta_title', 'meta_description', 'article_status'],
        'board' => ['title', 'slug', 'board_type', 'category_id', 'excerpt', 'description', 'posted_date', 'removal_date', 'contact_name', 'contact_phone', 'contact_email', 'publish_at', 'unpublish_at', 'article_status'],
        'food' => ['type', 'title', 'slug', 'description', 'content', 'valid_from', 'valid_to', 'order_email', 'order_instructions'],
        'faq' => ['question', 'slug', 'excerpt', 'answer', 'category_id', 'meta_title', 'meta_description', 'article_status', 'faq_review'],
        'gallery_album' => ['name', 'slug', 'description', 'parent_id', 'cover_photo_id', 'default_credit', 'default_license_label', 'default_license_url', 'album_review'],
        'gallery_photo' => ['title', 'slug', 'alt_text', 'caption', 'description', 'credit', 'license_label', 'license_url', 'taken_at', 'location_label', 'sort_order', 'photo_review'],
        'poll' => ['question', 'slug', 'description', 'status', 'vote_mode', 'max_choices', 'results_visibility', 'start_date', 'start_time', 'end_date', 'end_time', 'meta_title', 'meta_description'],
        'podcast' => ['title', 'slug', 'description', 'transcript', 'audio_url', 'audio_mime_type', 'audio_file_size', 'subtitle', 'duration', 'episode_num', 'season_num', 'episode_type', 'explicit_mode', 'publish_at', 'article_status'],
        'podcast_show' => ['title', 'slug', 'author', 'subtitle', 'language', 'category', 'owner_name', 'owner_email', 'explicit_mode', 'show_type', 'feed_episode_limit', 'website_url', 'description', 'article_status'],
    ];
}

/** @param array<string, mixed> $input */
function adminEditorFormFlashStore(string $editor, ?int $id, array $input, ?int $scopeId = null): void
{
    $values = [];
    foreach (adminEditorFormFields()[$editor] ?? [] as $field) {
        if (isset($input[$field]) && is_scalar($input[$field])) {
            $values[$field === 'article_status' ? 'status' : $field] = (string)$input[$field];
        }
    }
    $checkboxes = match ($editor) {
        'article' => ['comments_enabled', 'is_featured_in_blog'],
        'event' => ['is_published', 'event_image_delete'],
        'board' => ['is_pinned', 'is_published'],
        'food' => ['is_current', 'is_published', 'orders_enabled', 'order_requested_at_enabled'],
        'place' => ['is_published'],
        'faq' => ['is_published'],
        'gallery_album', 'gallery_photo' => ['is_published'],
        'podcast' => ['block_from_feed'],
        'podcast_show' => ['feed_complete', 'is_published'],
        default => [],
    };
    foreach ($checkboxes as $field) {
        $values[$field] = isset($input[$field]) ? '1' : '0';
    }
    if ($editor === 'article') {
        foreach (['tags', 'series_ids', 'related_article_ids'] as $field) {
            $values[$field] = implode(',', blogSelectionIds($input[$field] ?? []) ?? []);
        }
    }
    if ($editor === 'food') {
        $values['order_fulfillment_modes'] = implode(',', normalizeFoodOrderFulfillmentModes($input['order_fulfillment_modes'] ?? []));
    }
    $key = $editor . ':' . ($id ?? 'new') . ':' . ($scopeId ?? '');
    $_SESSION['cms_editor_form_flash'][$key] = ['values' => $values];
}

/** @return array<string, string> */
function adminEditorFormFlashTake(string $editor, ?int $id, ?int $scopeId = null): array
{
    $key = $editor . ':' . ($id ?? 'new') . ':' . ($scopeId ?? '');
    $flash = $_SESSION['cms_editor_form_flash'][$key] ?? null;
    unset($_SESSION['cms_editor_form_flash'][$key]);
    return is_array($flash) && is_array($flash['values'] ?? null) ? $flash['values'] : [];
}

function adminEditorDateTimeValue(?string $value): string
{
    $value = trim($value ?? '');
    $candidate = substr(str_replace(' ', 'T', $value), 0, 16);
    return validateDateTimeLocal($candidate) !== null ? $candidate : $value;
}

/**
 * @param string|list<string> $errorState
 * @param array<string, list<string>> $fieldErrorMap
 */
function adminFieldHasError(string $fieldName, $errorState, array $fieldErrorMap = []): bool
{
    if (is_array($errorState)) {
        return in_array($fieldName, $errorState, true);
    }

    $errorCode = (string)$errorState;
    if ($errorCode === '' || !isset($fieldErrorMap[$errorCode])) {
        return false;
    }

    return in_array($fieldName, (array)$fieldErrorMap[$errorCode], true);
}

function adminFieldErrorId(string $fieldName, ?string $customId = null): string
{
    return $customId !== null && $customId !== '' ? $customId : $fieldName . '-error';
}

/**
 * @param string|list<string> $errorState
 * @param array<string, list<string>> $fieldErrorMap
 * @param list<string> $describedByIds
 */
function adminFieldAttributes(
    string $fieldName,
    $errorState,
    array $fieldErrorMap = [],
    array $describedByIds = [],
    ?string $customErrorId = null
): string {
    $hasError = adminFieldHasError($fieldName, $errorState, $fieldErrorMap);
    $ids = [];

    foreach ($describedByIds as $describedById) {
        $describedById = trim((string)$describedById);
        if ($describedById !== '') {
            $ids[] = $describedById;
        }
    }

    if ($hasError) {
        $ids[] = adminFieldErrorId($fieldName, $customErrorId);
    }

    $ids = array_values(array_unique($ids));
    $attributes = $hasError ? ' aria-invalid="true"' : '';
    if ($ids !== []) {
        $attributes .= ' aria-describedby="' . h(implode(' ', $ids)) . '"';
    }

    return $attributes;
}

/**
 * @param string|list<string> $errorState
 * @param array<string, list<string>> $fieldErrorMap
 */
function adminRenderFieldError(
    string $fieldName,
    $errorState,
    array $fieldErrorMap,
    string $message,
    ?string $customErrorId = null
): void {
    if ($message === '' || !adminFieldHasError($fieldName, $errorState, $fieldErrorMap)) {
        return;
    }

    echo '<small id="' . h(adminFieldErrorId($fieldName, $customErrorId))
        . '" class="field-help field-error">' . h($message) . '</small>';
}

function adminRenderTrashForm(string $entity, int $id, string $title, string $redirect): void
{
    [$endpoint, $label] = match ($entity) {
        'page' => ['page_delete.php', 'stránku'],
        'poll' => ['polls_delete.php', 'anketu'],
        'gallery_photo' => ['gallery_photo_delete.php', 'fotografii'],
        default => throw new InvalidArgumentException('Neznámý typ položky Koše.'),
    };
    $field = 'confirm_' . $entity . '_delete_' . $id;
    $hasError = ($_GET['delete_error'] ?? '') === 'confirm_required' && inputInt('get', 'delete_error_id') === $id;
    $errors = $hasError ? [$field] : [];
    $context = $label . ' „' . $title . '“';
    ?>
    <form method="post" action="<?= h(BASE_URL . '/admin/' . $endpoint) ?>" novalidate>
      <fieldset class="admin-inline-fieldset">
        <legend class="sr-only">Přesunout <?= h($context) ?> do Koše</legend>
        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="redirect" value="<?= h($redirect) ?>">
        <label for="<?= h($field) ?>" class="admin-checkbox-label">
          <input type="checkbox" name="<?= h($field) ?>" id="<?= h($field) ?>" value="1" required aria-required="true"<?= adminFieldAttributes($field, $errors) ?>>
          Potvrzuji přesun do Koše<span class="sr-only">: <?= h($title) ?></span>
        </label>
        <?php adminRenderFieldError($field, $errors, [], 'Nejdřív potvrďte přesun této položky do Koše.'); ?>
        <button type="submit" class="btn btn-danger">Přesunout do Koše<span class="sr-only">: <?= h($title) ?></span></button>
      </fieldset>
    </form>
    <?php
}

function adminRenderContentLockRefreshScript(string $entityType, ?int $entityId): void
{
    if ($entityId === null || $entityId <= 0) {
        return;
    }

    ?>
    <div id="content-lock-status" role="status" aria-live="polite" aria-atomic="true"></div>
    <script nonce="<?= h(cspNonce()) ?>"
            data-lock-url="<?= h(BASE_URL . '/admin/content_lock_refresh.php') ?>"
            data-lock-type="<?= h($entityType) ?>" data-lock-id="<?= $entityId ?>"
            data-csrf-token="<?= h(csrfToken()) ?>">
    (function (config) {
        const status = document.getElementById('content-lock-status');
        const palette = document.getElementById('admin-command-dialog');
        let busy = false;
        let failures = 0;

        function warn(message) {
            if (status.textContent === message) return;
            status.className = message ? 'admin-warning-box' : '';
            status.textContent = message;
        }

        function stop(message) {
            clearInterval(timer);
            warn(message);
        }

        async function refresh() {
            if (busy) return;
            busy = true;
            const controller = new AbortController();
            const timeout = window.setTimeout(() => controller.abort(), 30000);
            const sentToken = palette && palette.dataset.csrfToken || config.csrfToken;
            const fd = new FormData();
            fd.append('csrf_token', sentToken);
            fd.append('entity_type', config.lockType);
            fd.append('entity_id', config.lockId);
            try {
                const response = await fetch(config.lockUrl, {
                    method: 'POST', body: fd, credentials: 'same-origin', signal: controller.signal
                });
                if (response.status === 401) {
                    stop('Přihlášení vypršelo. Zkopírujte si rozepsané změny a znovu se přihlaste v jiné kartě. Před uložením otevřete aktuální verzi.');
                    return;
                }
                if (response.status === 403) {
                    if (palette && palette.dataset.csrfToken !== sentToken) return;
                    stop('Ověření formuláře selhalo. Zkopírujte si rozepsané změny a před uložením znovu otevřete editor.');
                    return;
                }
                if (!response.ok) throw new Error();
                const payload = await response.json();
                if (typeof payload.ok !== 'boolean' || !payload.csrf_token) throw new Error();
                if (window.koraSyncAdminCsrfToken) {
                    window.koraSyncAdminCsrfToken(payload.csrf_token, sentToken);
                } else {
                    document.querySelectorAll('input[type="hidden"][name="csrf_token"]').forEach(function (field) {
                        if (field.value === sentToken) field.value = payload.csrf_token;
                    });
                }
                config.csrfToken = payload.csrf_token;
                if (!payload.ok) {
                    stop('Zámek úprav se nepodařilo obnovit. Před uložením porovnejte změny s aktuální verzí v jiné kartě, abyste nepřepsali práci jiného redaktora.');
                    return;
                }
                failures = 0;
                warn('');
            } catch (error) {
                if (++failures >= 2) {
                    warn('Spojení se serverem se nedaří ověřit. Zkopírujte si rozepsané změny. Obnovu zámku zkusíme znovu.');
                }
            } finally {
                window.clearTimeout(timeout);
                busy = false;
            }
        }

        // Zrušený odchod ze stránky nesmí zastavit obnovování zámku.
        const timer = setInterval(refresh, 60000);
    })(document.currentScript.dataset);
    </script>
    <?php
}

function adminNavBadge(int $count, string $label): string
{
    if ($count <= 0) {
        return '';
    }

    return ' <span class="badge"><span aria-hidden="true">' . $count . '</span><span class="sr-only">'
        . h($label) . '</span></span>';
}

/**
 * @param list<array<string, mixed>> $items
 * @param array<string, bool> $knownUrls
 */
function adminRegisterNavUrls(array $items, array &$knownUrls): void
{
    foreach ($items as $item) {
        if (($item['type'] ?? 'link') === 'details') {
            $children = $item['items'] ?? [];
            if (is_array($children)) {
                adminRegisterNavUrls($children, $knownUrls);
            }
            continue;
        }

        $url = (string)($item['url'] ?? '');
        if ($url !== '') {
            $knownUrls[$url] = true;
        }
    }
}

function adminHeader(string $pageTitle, ?int $pendingReviewTotal = null): void
{
    // Callers supply plain text, including titles entered by editors.
    $pageTitle = h($pageTitle);
    $siteName = h(getSetting('site_name', 'Kora CMS'));
    $baseUrl = BASE_URL;
    $pdo = db_connect();

    $canManageComments = currentUserHasCapability('comments_manage');
    $canManageMessages = currentUserHasCapability('messages_manage');
    $canManageNewsletter = currentUserHasCapability('newsletter_manage');

    $pendingComments = $canManageComments ? pendingCommentCount() : 0;
    $unreadContactMessages = ($canManageMessages && isModuleEnabled('contact')) ? unreadContactCount() : 0;
    $unreadChatMessages = ($canManageMessages && isModuleEnabled('chat')) ? unreadChatCount() : 0;
    $newsletterCounts = ($canManageNewsletter && isModuleEnabled('newsletter'))
        ? newsletterSubscriberCounts($pdo)
        : ['confirmed' => 0, 'pending' => 0];
    $pendingNewsletterSubscribers = $newsletterCounts['pending'];
    $pendingReviewTotal ??= canAccessReviewQueue() ? pendingReviewTotalCount($pdo) : 0;
    $pendingCommentsLabel = $pendingComments === 1
        ? 'čekající komentář'
        : ($pendingComments < 5 ? 'čekající komentáře' : 'čekajících komentářů');

    $renderItem = static function (array $item): string {
        return '    <li><a href="' . h((string)$item['url']) . '">' . $item['label'] . '</a></li>' . "\n";
    };

    $renderNestedItem = static function (array $item): string {
        return '          <li><a class="nav-link--nested" href="' . h((string)$item['url']) . '">' . $item['label'] . '</a></li>' . "\n";
    };

    $renderNavSection = static function (string $id, string $heading, array $items) use ($renderItem, $renderNestedItem): string {
        if ($items === []) {
            return '';
        }

        $html = '  <section class="nav-section" aria-labelledby="' . $id . '">' . "\n"
            . '    <h3 id="' . $id . '">' . $heading . '</h3>' . "\n"
            . '    <ul>' . "\n";

        foreach ($items as $item) {
            if (($item['type'] ?? 'link') !== 'details') {
                $html .= $renderItem($item);
                continue;
            }

            $html .= '      <li>' . "\n"
                . '        <details>' . "\n"
                . '          <summary class="nav-summary">' . $item['label'] . '</summary>' . "\n"
                . '          <ul class="nav-list--nested">' . "\n";

            foreach ($item['items'] as $childItem) {
                $html .= $renderNestedItem($childItem);
            }

            $html .= '          </ul>' . "\n"
                . '        </details>' . "\n"
                . '      </li>' . "\n";
        }

        $html .= '    </ul>' . "\n"
            . '  </section>' . "\n";

        return $html;
    };

    $topItems = [
        ['url' => $baseUrl . '/admin/index.php', 'label' => 'Přehled'],
        ['url' => $baseUrl . '/admin/profile.php', 'label' => 'Můj profil'],
    ];
    if (canAccessReviewQueue() && pendingReviewSources() !== []) {
        $topItems[] = [
            'url' => $baseUrl . '/admin/review_queue.php',
            'label' => 'Ke schválení'
                . adminNavBadge($pendingReviewTotal, $pendingReviewTotal . ' čekajících položek'),
        ];
    }

    $contentItems = [];
    if (isModuleEnabled('blog') && (currentUserHasCapability('blog_manage_own') || canCurrentUserManageAnyBlogTaxonomies())) {
        $blogItems = [];
        if (currentUserHasCapability('blog_taxonomies_manage')) {
            $blogItems[] = ['url' => $baseUrl . '/admin/blogs.php', 'label' => 'Správa blogů'];
        }
        if (canCurrentUserManageAnyBlogTaxonomies()) {
            $blogItems[] = ['url' => $baseUrl . '/admin/blog_members.php', 'label' => 'Týmy blogů'];
        }
        if (currentUserHasCapability('blog_manage_own')) {
            $blogItems[] = ['url' => $baseUrl . '/admin/blog.php', 'label' => 'Články'];
        }
        if (canCurrentUserManageAnyBlogTaxonomies() && hasAnyBlogs()) {
            $blogItems[] = ['url' => $baseUrl . '/admin/blog_cats.php', 'label' => 'Kategorie'];
            $blogItems[] = ['url' => $baseUrl . '/admin/blog_tags.php', 'label' => 'Štítky'];
        }
        if ($blogItems !== []) {
            $contentItems[] = [
                'type' => 'details',
                'label' => 'Blogy',
                'label_plain' => 'Blogy',
                'items' => $blogItems,
            ];
        }
    }
    if (isModuleEnabled('news') && currentUserHasCapability('news_manage_own')) {
        $contentItems[] = ['url' => $baseUrl . '/admin/news.php', 'label' => 'Novinky'];
    }
    if (currentUserHasCapability('content_manage_shared')) {
        $contentItems[] = ['url' => $baseUrl . '/admin/media.php', 'label' => 'Knihovna médií'];
        $contentItems[] = ['url' => $baseUrl . '/admin/pages.php', 'label' => 'Stránky'];
        if (isModuleEnabled('events')) {
            $contentItems[] = ['url' => $baseUrl . '/admin/events.php', 'label' => 'Události'];
        }
        if (isModuleEnabled('gallery')) {
            $contentItems[] = ['url' => $baseUrl . '/admin/gallery_albums.php', 'label' => 'Galerie'];
        }
        if (isModuleEnabled('podcast')) {
            $contentItems[] = ['url' => $baseUrl . '/admin/podcast_shows.php', 'label' => 'Podcasty'];
        }
        if (isModuleEnabled('places')) {
            $contentItems[] = ['url' => $baseUrl . '/admin/places.php', 'label' => 'Zajímavá místa'];
        }
        if (isModuleEnabled('downloads')) {
            $contentItems[] = [
                'type' => 'details',
                'label' => 'Ke stažení',
                'label_plain' => 'Ke stažení',
                'items' => [
                    ['url' => $baseUrl . '/admin/downloads.php', 'label' => 'Soubory a položky'],
                    ['url' => $baseUrl . '/admin/dl_cats.php', 'label' => 'Kategorie'],
                    ['url' => $baseUrl . '/admin/download_series.php', 'label' => 'Série a verze'],
                ],
            ];
        }
        if (isModuleEnabled('faq')) {
            $contentItems[] = [
                'type' => 'details',
                'label' => 'Znalostní báze',
                'label_plain' => 'Znalostní báze',
                'items' => [
                    ['url' => $baseUrl . '/admin/faq.php', 'label' => 'Otázky'],
                    ['url' => $baseUrl . '/admin/faq_cats.php', 'label' => 'Kategorie'],
                ],
            ];
        }
        if (isModuleEnabled('forms')) {
            $contentItems[] = ['url' => $baseUrl . '/admin/forms.php', 'label' => 'Formuláře'];
        }
        if (isModuleEnabled('board')) {
            $contentItems[] = [
                'type' => 'details',
                'label' => 'Vývěska a oznámení',
                'label_plain' => 'Vývěska a oznámení',
                'items' => [
                    ['url' => $baseUrl . '/admin/board.php', 'label' => 'Dokumenty a oznámení'],
                    ['url' => $baseUrl . '/admin/board_cats.php', 'label' => 'Kategorie'],
                ],
            ];
        }
        if (isModuleEnabled('food')) {
            $contentItems[] = ['url' => $baseUrl . '/admin/food.php', 'label' => 'Jídelní lístek'];
        }
        if (isModuleEnabled('recipes')) {
            $contentItems[] = [
                'type' => 'details',
                'label' => 'Recepty',
                'label_plain' => 'Recepty',
                'items' => [
                    ['url' => $baseUrl . '/admin/recipes.php', 'label' => 'Přehled receptů'],
                    ['url' => $baseUrl . '/admin/recipe_categories.php', 'label' => 'Kategorie'],
                ],
            ];
        }
        if (isModuleEnabled('polls')) {
            $contentItems[] = ['url' => $baseUrl . '/admin/polls.php', 'label' => 'Ankety'];
        }
    }

    $communicationItems = [];
    if (isModuleEnabled('blog') && $canManageComments) {
        $communicationItems[] = [
            'url' => $baseUrl . '/admin/comments.php',
            'label' => 'Komentáře'
                . adminNavBadge($pendingComments, $pendingComments . ' ' . $pendingCommentsLabel),
        ];
    }
    if ($canManageMessages && isModuleEnabled('contact')) {
        $communicationItems[] = [
            'url' => $baseUrl . '/admin/contact.php',
            'label' => 'Kontakt'
                . adminNavBadge($unreadContactMessages, $unreadContactMessages . ' nových kontaktních zpráv'),
        ];
    }
    if ($canManageMessages && isModuleEnabled('chat')) {
        $communicationItems[] = [
            'url' => $baseUrl . '/admin/chat.php',
            'label' => 'Chat'
                . adminNavBadge($unreadChatMessages, $unreadChatMessages . ' nových chat zpráv'),
        ];
        $communicationItems[] = [
            'url' => $baseUrl . '/admin/chat_topics.php',
            'label' => 'Témata chatu',
        ];
    }
    if ($canManageNewsletter && isModuleEnabled('newsletter')) {
        $communicationItems[] = [
            'url' => $baseUrl . '/admin/newsletter.php',
            'label' => 'Newsletter'
                . adminNavBadge($pendingNewsletterSubscribers, $pendingNewsletterSubscribers . ' odběratelů čeká na potvrzení'),
        ];
    }

    $reservationItems = [];
    if (isModuleEnabled('reservations') && currentUserHasCapability('bookings_manage')) {
        $reservationItems[] = ['url' => $baseUrl . '/admin/res_bookings.php', 'label' => 'Rezervace'];
        $reservationItems[] = ['url' => $baseUrl . '/admin/res_resources.php', 'label' => 'Zdroje rezervací'];
        $reservationItems[] = ['url' => $baseUrl . '/admin/res_categories.php', 'label' => 'Kategorie zdrojů rezervací'];
        $reservationItems[] = ['url' => $baseUrl . '/admin/res_locations.php', 'label' => 'Lokality rezervací'];
    }

    $settingsItems = [];
    if (currentUserHasCapability('settings_manage')) {
        $settingsItems[] = ['url' => $baseUrl . '/admin/settings.php', 'label' => 'Obecná nastavení'];
        $settingsItems[] = ['url' => $baseUrl . '/admin/settings_modules.php', 'label' => 'Správa modulů'];
        $settingsItems[] = ['url' => $baseUrl . '/admin/menu.php', 'label' => 'Navigace webu'];
    }
    if (isSuperAdmin()) {
        $settingsItems[] = ['url' => $baseUrl . '/admin/themes.php', 'label' => 'Vzhled a šablony'];
    }
    if (isModuleEnabled('statistics') && currentUserHasCapability('statistics_view')) {
        $settingsItems[] = ['url' => $baseUrl . '/admin/statistics.php', 'label' => 'Statistiky'];
    }
    if (currentUserHasCapability('users_manage')) {
        $settingsItems[] = ['url' => $baseUrl . '/admin/users.php', 'label' => 'Uživatelé a role'];
    }
    if (currentUserHasCapability('import_export_manage')) {
        $settingsItems[] = ['url' => $baseUrl . '/admin/import.php', 'label' => 'Export a import'];
        $settingsItems[] = ['url' => $baseUrl . '/admin/wp_import.php', 'label' => 'Import z WordPressu'];
        $settingsItems[] = ['url' => $baseUrl . '/admin/estranky_import.php', 'label' => 'Import z eStránek'];
        $settingsItems[] = ['url' => $baseUrl . '/admin/estranky_download_photos.php', 'label' => 'Stažení fotek z eStránek'];
        $settingsItems[] = ['url' => $baseUrl . '/admin/integrity.php', 'label' => 'Kontrola integrity'];
        $settingsItems[] = ['url' => $baseUrl . '/admin/backup.php', 'label' => 'Záloha databáze'];
    }
    if (currentUserHasCapability('settings_manage')) {
        $settingsItems[] = ['url' => $baseUrl . '/admin/widgets.php', 'label' => 'Widgety'];
        $settingsItems[] = ['url' => $baseUrl . '/admin/redirects.php', 'label' => 'Přesměrování'];
        $settingsItems[] = ['url' => $baseUrl . '/admin/audit_log.php', 'label' => 'Audit log'];
        $settingsItems[] = ['url' => $baseUrl . '/admin/trash.php', 'label' => 'Koš'];
    }

    $knownNavUrls = [];
    foreach ([$topItems, $contentItems, $communicationItems, $reservationItems, $settingsItems] as $navItems) {
        adminRegisterNavUrls($navItems, $knownNavUrls);
    }

    $moduleFallbackItems = [];
    foreach (array_keys(coreModuleDefinitions()) as $moduleKey) {
        if (!isModuleEnabled((string)$moduleKey) || !currentUserHasCapability(moduleAdminCapability((string)$moduleKey))) {
            continue;
        }

        $adminPath = modulePrimaryAdminPath((string)$moduleKey);
        if ($adminPath === '') {
            continue;
        }

        $url = $baseUrl . $adminPath;
        if (isset($knownNavUrls[$url])) {
            continue;
        }

        $moduleFallbackItems[] = [
            'url' => $url,
            'label' => h(moduleAdminLabel((string)$moduleKey)),
        ];
        $knownNavUrls[$url] = true;
    }

    $bottomItems = [
        ['url' => $baseUrl . '/admin/help.php', 'label' => 'Nápověda a podpora'],
        ['url' => $baseUrl . '/index.php', 'label' => '<span aria-hidden="true">←</span> Web'],
    ];
    $adminStylesheetPath = __DIR__ . '/assets/layout.css';
    $adminStylesheetVersion = (string)((int)@filemtime($adminStylesheetPath) ?: KORA_VERSION);
    $adminStylesheetUrl = BASE_URL . '/admin/assets/layout.css?v=' . rawurlencode($adminStylesheetVersion);

    echo '<!DOCTYPE html>' . "\n"
       . '<html lang="cs">' . "\n"
       . '<head>' . "\n"
       . '  <meta charset="utf-8">' . "\n"
       . '  <meta name="viewport" content="width=device-width, initial-scale=1">' . "\n"
       . '  <title>' . $pageTitle . ' – ' . $siteName . ' Admin</title>' . "\n"
       . '  <link rel="stylesheet" href="' . h($adminStylesheetUrl) . '">' . "\n"
       . '</head>' . "\n"
       . '<body>' . "\n"
       . '<a href="#obsah" class="skip-link">Přeskočit na obsah</a>' . "\n"
       . '<nav aria-labelledby="admin-nav-heading">' . "\n"
       . '  <h2 id="admin-nav-heading">Administrace</h2>' . "\n"
       . '  <p class="admin-nav-site">' . $siteName . '</p>' . "\n";

    $userName = h(currentUserDisplayName());
    if ($userName !== '') {
        echo '  <p class="admin-nav-user"><span aria-hidden="true">&#9786;</span> ' . $userName . '</p>' . "\n";
    }

    echo '  <form action="' . h(BASE_URL . '/admin/command.php') . '" method="get" class="admin-command-nav-search" role="search" aria-labelledby="admin-command-nav-heading">' . "\n"
       . '    <h3 id="admin-command-nav-heading">Hledání v administraci</h3>' . "\n"
       . '    <fieldset class="admin-filter-fieldset"><legend class="sr-only">Vyhledávání</legend>' . "\n"
       . '    <label for="admin-command-nav-q" class="sr-only">Hledat v administraci</label>' . "\n"
       . '    <input type="search" id="admin-command-nav-q" name="q" maxlength="200" placeholder="Hledat v administraci" autocomplete="off">' . "\n"
       . '    <div class="admin-command-nav-actions">' . "\n"
       . '      <button type="submit" class="btn btn-muted">Hledat</button>' . "\n"
       . '      <button type="button" class="btn btn-muted" id="admin-command-open" aria-haspopup="dialog" aria-controls="admin-command-dialog" aria-expanded="false">Paleta <span class="admin-command-shortcut" aria-hidden="true">Ctrl+K</span></button>' . "\n"
       . '    </div></fieldset>' . "\n"
       . '  </form>' . "\n";

    echo '  <ul>' . "\n";
    foreach ($topItems as $item) {
        echo $renderItem($item);
    }
    echo '  </ul>' . "\n";

    echo $renderNavSection('nav-content', 'Obsah webu', $contentItems);
    echo $renderNavSection('nav-communication', 'Komunikace', $communicationItems);
    echo $renderNavSection('nav-reservations', 'Rezervace', $reservationItems);
    echo $renderNavSection('nav-modules', 'Další moduly', $moduleFallbackItems);
    echo $renderNavSection('nav-settings', 'Nastavení a správa', $settingsItems);

    echo '  <ul class="admin-nav-bottom">' . "\n";
    foreach ($bottomItems as $item) {
        echo $renderItem($item);
    }
    echo '    <li>' . accountLogoutForm('admin-logout-button') . '</li>' . "\n";
    echo '  </ul>' . "\n"
       . '</nav>' . "\n"
       . '<div id="admin-command-overlay" class="admin-command-overlay" hidden></div>' . "\n"
       . '<section id="admin-command-dialog" class="admin-command-dialog" role="dialog" aria-modal="true" aria-labelledby="admin-command-dialog-title" aria-describedby="admin-command-dialog-description" data-search-url="' . h(BASE_URL . '/admin/command_search.php') . '" data-shortcut-url="' . h(BASE_URL . '/admin/shortcut.php') . '" data-csrf-token="' . h(csrfToken()) . '" hidden>' . "\n"
       . '  <div class="admin-command-dialog__header">' . "\n"
       . '    <div>' . "\n"
       . '      <h2 id="admin-command-dialog-title" class="admin-command-dialog__title">Command centrum</h2>' . "\n"
       . '      <p id="admin-command-dialog-description" class="admin-command-dialog__description">Hledejte obrazovky administrace, rychlé akce a obsah k úpravě.</p>' . "\n"
       . '    </div>' . "\n"
       . '    <button type="button" class="btn btn-muted" id="admin-command-close">Zavřít<span class="sr-only"> command centrum</span></button>' . "\n"
       . '  </div>' . "\n"
       . '  <form action="' . h(BASE_URL . '/admin/command.php') . '" method="get" class="admin-command-dialog__search" role="search" aria-labelledby="admin-command-dialog-search-heading">' . "\n"
       . '    <h3 id="admin-command-dialog-search-heading" class="sr-only">Hledat v command centru</h3>' . "\n"
       . '    <fieldset class="admin-filter-fieldset"><legend class="sr-only">Vyhledávání</legend>' . "\n"
       . '    <label for="admin-command-dialog-q">Hledaný výraz</label>' . "\n"
       . '    <input type="search" id="admin-command-dialog-q" name="q" maxlength="200" aria-describedby="admin-command-dialog-help" autocomplete="off" placeholder="Například článek, média nebo nastavení">' . "\n"
       . '    <button type="submit" class="btn">Otevřít výsledky</button>' . "\n"
       . '    <small id="admin-command-dialog-help" class="field-help">Pro hledání v obsahu zadejte alespoň 2 znaky. Enter otevře stránku výsledků.</small></fieldset>' . "\n"
       . '  </form>' . "\n"
       . '  <p id="admin-command-status" class="sr-only" role="status" aria-live="polite" aria-atomic="true"></p>' . "\n"
       . '  <ul id="admin-command-results" class="admin-command-dialog__results" aria-labelledby="admin-command-dialog-title"></ul>' . "\n"
       . '</section>' . "\n"
       . '<main id="obsah" tabindex="-1">' . "\n"
       . '  <div id="a11y-live" role="status" aria-live="polite" aria-atomic="true" class="sr-only"></div>' . "\n"
       . '  <h1>' . $pageTitle . '</h1>' . "\n";
    if (isset($_SESSION['admin_content_error'])) {
        echo '<p class="error" role="alert" aria-atomic="true">' . h($_SESSION['admin_content_error']) . '</p>';
        unset($_SESSION['admin_content_error']);
    }
    if (isset($_SESSION['admin_content_status'])) {
        echo '<p class="success" role="status">' . h($_SESSION['admin_content_status']) . '</p>';
        unset($_SESSION['admin_content_status']);
    }
}

function adminFooter(): void
{
    $version = KORA_VERSION;
    $nonce = cspNonce();
    echo '<script src="' . h(BASE_URL . '/admin/assets/command.js?v=' . rawurlencode(KORA_VERSION)) . '" nonce="' . $nonce . '"></script>'
       . '<script src="' . h(BASE_URL . '/assets/table-scroll.js?v=' . rawurlencode(KORA_VERSION)) . '" nonce="' . $nonce . '"></script>'
       . '<script nonce="' . $nonce . '">document.addEventListener("click",function(e){'
       . 'var b=e.target.closest("[data-confirm]");'
       . 'if(b&&b.tagName!=="FORM"&&!confirm(b.dataset.confirm)){e.preventDefault();e.stopPropagation();return;}'
       . 'var once=e.target.closest("[data-submit-once]");'
       . 'if(once){document.querySelectorAll("[data-submit-once-clicked]").forEach(function(el){el.removeAttribute("data-submit-once-clicked");});once.setAttribute("data-submit-once-clicked","1");}'
       . '});document.addEventListener("submit",function(e){'
       . 'var f=e.target.closest("form[data-confirm]");'
       . 'if(f&&!confirm(f.dataset.confirm)){e.preventDefault();e.stopPropagation();return;}'
       . 'var s=e.submitter&&e.submitter.matches&&e.submitter.matches("[data-submit-once]")?e.submitter:e.target.querySelector("[data-submit-once-clicked]");'
       . 'if(s){var t=s.getAttribute("data-submit-once")||s.textContent;setTimeout(function(){s.disabled=true;s.textContent=t;},0);}'
       . '});</script>'
       . '<script nonce="' . $nonce . '">'
       . '(function(){'
       . 'var form=Array.from(document.querySelectorAll(\'form[method="post"]\')).find(function(candidate){return candidate.querySelector(\'textarea\');});'
       . 'if(!form||!form.querySelector(\'textarea\'))return;'
       . 'var key=\'kora_autosave_\'+location.pathname+(new URLSearchParams(location.search).get(\'id\')||\'_new\');'
       . 'var recoveryKey=key+"_submitted";'
       . 'var revision=form.querySelector("input[type=hidden][data-autosave-revision]");'
       . 'function isConfirmationField(el){'
       . 'return (el.type==="checkbox"||el.type==="radio")&&((el.name||"").indexOf("confirm_")===0||el.hasAttribute("data-autosave-confirmation"));'
       . '}'
       . 'function editorFields(){'
       . 'return Array.from(form.querySelectorAll(\'.ql-container\')).map(function(container){'
       . 'var field=container.nextElementSibling;'
       . 'var editor=container.querySelector(\'.ql-editor\');'
       . 'return editor&&field&&field.matches(\'textarea[name],input[type="hidden"][name]\')?{field:field,editor:editor}:null;'
       . '}).filter(Boolean);'
       . '}'
       . 'function gather(){'
       . 'var d={};'
       . 'editorFields().forEach(function(pair){'
       . 'pair.field.value=pair.editor.innerHTML;'
       . 'd[pair.field.name]=pair.field.value;'
       . '});'
       . 'form.querySelectorAll(\'input[type="text"][name],input[type="email"][name],input[type="url"][name],input[type="number"][name],input[type="date"][name],input[type="time"][name],input[type="datetime-local"][name],input[type="search"][name],textarea[name],select[name]\').forEach(function(el){'
       . 'if(el.name===\'csrf_token\')return;'
       . 'd[el.name]=el.multiple?Array.from(el.selectedOptions,function(option){return option.value;}):el.value;'
       . '});'
       . 'form.querySelectorAll(\'input[type="checkbox"][name],input[type="radio"][name]\').forEach(function(el){'
       . 'if(el.name===\'csrf_token\'||isConfirmationField(el))return;'
       . 'd[\'__chk_\'+el.name+\'_\'+el.value]=el.checked?\'1\':\'0\';'
       . '});'
       . 'if(revision)d._revision=revision.value;'
       . 'd._ts=Date.now();'
       . 'return d;'
       . '}'
       . 'function differs(d,current){return Object.keys(current).some(function(k){return k!=="_ts"&&k!=="_revision"&&JSON.stringify(d[k])!==JSON.stringify(current[k]);});}'
       . 'var initial=revision?gather():null;'
       . 'function saveDraft(targetKey){try{var d=gather();if(initial&&!differs(d,initial))return;localStorage.setItem(targetKey,JSON.stringify(d));}catch(e){}}'
       . 'function restore(d){'
       . 'if(revision&&d._revision!==revision.value)return;'
       . 'var needsConfirmation=false;'
       . 'Array.from(form.elements).forEach(function(el){'
       . 'if(isConfirmationField(el)){el.checked=false;needsConfirmation=true;}'
       . '});'
       . 'Object.keys(d).forEach(function(k){'
       . 'if(k==="_ts"||k==="_revision")return;'
       . 'if(k.indexOf(\'__chk_\')===0){'
       . 'var parts=k.substring(6);'
       . 'var lastUnderscore=parts.lastIndexOf(\'_\');'
       . 'var name=parts.substring(0,lastUnderscore);'
       . 'var val=parts.substring(lastUnderscore+1);'
       . 'var el=form.querySelector(\'input[name="\'+CSS.escape(name)+\'"][value="\'+CSS.escape(val)+\'"]\');'
       . 'if(el&&!isConfirmationField(el))el.checked=(d[k]===\'1\');'
       . 'return;'
       . '}'
       . 'var el=form.querySelector(\'[name="\'+CSS.escape(k)+\'"]\');'
       . 'if(revision&&el&&el.type==="hidden")return;'
       . 'if(el&&isConfirmationField(el))return;'
       . 'if(el&&el.multiple){var values=Array.isArray(d[k])?d[k]:[d[k]];Array.from(el.options).forEach(function(option){option.selected=values.includes(option.value);});}'
       . 'else if(el){el.value=d[k];if(el.hasAttribute("data-editor-restore"))el.dispatchEvent(new Event("kora:restore"));}'
       . '});'
       . 'editorFields().forEach(function(pair){'
       . 'pair.editor.innerHTML=pair.field.value;'
       . '});'
       . 'var live=document.getElementById("a11y-live");'
       . 'if(needsConfirmation&&live){live.textContent="Koncept byl obnoven. Před odesláním znovu potvrďte kontrolu akce.";}'
       . '}'
       . 'try{'
       . 'var raw=localStorage.getItem(key);'
       . 'var recoveryRaw=localStorage.getItem(recoveryKey);'
       . 'var saved=raw?JSON.parse(raw):null;'
       . 'var recovery=recoveryRaw?JSON.parse(recoveryRaw):null;'
       . 'var fromRecovery=false;'
       . 'if(recovery&&(!saved||((recovery._ts||0)>(saved._ts||0)))){saved=recovery;fromRecovery=true;}'
       . 'if(saved&&initial&&!differs(saved,initial)){localStorage.removeItem(key);localStorage.removeItem(recoveryKey);saved=null;}'
       . 'if(saved){'
       . 'if(saved._ts&&(Date.now()-saved._ts)<86400000){'
       . 'var banner=document.createElement(\'div\');'
       . 'banner.setAttribute(\'role\',\'status\');'
       . 'banner.className=\'autosave-banner\';'
       . 'var message=fromRecovery?\'Nalezen záložní koncept z posledního odeslání \':\'Nalezen neuložený koncept z \';'
       . 'banner.innerHTML=\'<span>\'+message+new Date(saved._ts).toLocaleString(\'cs-CZ\')+\'.</span>\''
       . '+\'<button type="button" class="autosave-banner__button">Obnovit</button>\''
       . '+\'<button type="button" class="autosave-banner__button">Zahodit</button>\';'
       . 'var btns=banner.querySelectorAll(\'button\');'
       . 'if(revision&&saved._revision!==revision.value){'
       . 'btns[0].textContent="Zobrazit starší texty";'
       . 'banner.querySelector("span").textContent="Údaje se změnily. Starší koncept můžete porovnat a potřebný text zkopírovat. ";'
       . 'btns[0].addEventListener("click",function(){'
       . 'var preview=banner.querySelector("textarea");'
       . 'if(!preview){'
       . 'var lines=[];'
       . 'Array.from(form.elements).forEach(function(el){'
       . 'if(!el.name||!el.labels||!el.labels.length||typeof saved[el.name]!=="string"||!saved[el.name])return;'
       . 'if(el.tagName==="TEXTAREA"||["text","url","date"].includes(el.type))lines.push(el.labels[0].textContent.trim()+": "+saved[el.name]);'
       . '});'
       . 'var label=document.createElement("label");label.textContent="Starší texty konceptu ke zkopírování";'
       . 'preview=document.createElement("textarea");preview.readOnly=true;preview.rows=8;preview.value=lines.join("\n\n")||"Koncept neobsahuje vyplněné texty.";'
       . 'label.append(preview);banner.append(label);'
       . '}preview.focus();'
       . '});'
       . '}else{btns[0].addEventListener(\'click\',function(){restore(saved);localStorage.removeItem(recoveryKey);banner.remove();});}'
       . 'btns[1].addEventListener(\'click\',function(){localStorage.removeItem(key);localStorage.removeItem(recoveryKey);banner.remove();});'
       . 'form.parentNode.insertBefore(banner,form);'
       . '}else{localStorage.removeItem(key);localStorage.removeItem(recoveryKey);}'
       . '}'
       . '}catch(e){}'
       . 'setInterval(function(){saveDraft(key);},30000);'
       . 'form.addEventListener(\'submit\',function(){saveDraft(recoveryKey);});'
       . '})();'
       . '</script>'
       . '<script nonce="' . $nonce . '">'
       . '(function(){'
       . 'var ta=document.querySelector(\'textarea[name="content"]\');'
       . 'if(!ta)return;'
       . 'var info=document.createElement(\'small\');'
       . 'info.className=\'editor-count\';'
       . 'info.setAttribute(\'data-editor-count\',\'content\');'
       . 'ta.parentNode.insertBefore(info,ta.nextSibling);'
       . 'function update(){'
       . 'var text=ta.value.replace(/<[^>]*>/g,\' \');'
       . 'var words=text.trim()===\'\'?0:(text.trim().match(/\\S+/g)||[]).length;'
       . 'var chars=ta.value.length;'
       . 'var mins=Math.max(1,Math.round(words/200));'
       . 'info.textContent=words+\' slov, \'+chars+\' znaků, ~\'+mins+\' min čtení\';'
       . '}'
       . 'ta.addEventListener(\'input\',update);'
       . 'update();'
       . '})();'
       . '</script>'
       . '<script nonce="' . $nonce . '">'
       . '(function(){'
       . 'var mt=document.getElementById("meta_title");'
       . 'var md=document.getElementById("meta_description");'
       . 'if(!mt||!md)return;'
       . 'var title=document.getElementById("title");'
       . 'var slug=document.getElementById("slug");'
       . 'var box=document.createElement("div");'
       . 'box.className="seo-preview";'
       . 'box.innerHTML=\'<div class="seo-preview__title" id="seo-prev-title"></div>\''
       . '+\'<div class="seo-preview__url" id="seo-prev-url"></div>\''
       . '+\'<div class="seo-preview__desc" id="seo-prev-desc"></div>\''
       . '+\'<small class="seo-preview__counts" id="seo-prev-counts"></small>\';'
       . 'md.parentNode.insertBefore(box,md.nextSibling);'
       . 'var pt=document.getElementById("seo-prev-title");'
       . 'var pu=document.getElementById("seo-prev-url");'
       . 'var pd=document.getElementById("seo-prev-desc");'
       . 'var pc=document.getElementById("seo-prev-counts");'
       . 'function upd(){'
       . 'var t=mt.value||(title?title.value:"")||"";'
       . 'var d=md.value||"";'
       . 'var s=slug?slug.value:"";'
       . 'pt.textContent=t||"(bez titulku)";'
       . 'pu.textContent=location.origin+"/"+s;'
       . 'pd.textContent=d||"(bez popisu)";'
       . 'var tl=t.length,dl=d.length;'
       . 'pc.textContent="Titulek: "+tl+"/60 znak\xc5\xaf"+(tl>60?" \xe2\x9a\xa0":"")+"  \xc2\xb7  Popis: "+dl+"/160 znak\xc5\xaf"+(dl>160?" \xe2\x9a\xa0":"");'
       . '}'
       . 'mt.addEventListener("input",upd);'
       . 'md.addEventListener("input",upd);'
       . 'if(title)title.addEventListener("input",upd);'
       . 'if(slug)slug.addEventListener("input",upd);'
       . 'upd();'
       . '})();'
       . '</script>'
       . '</main>'
       . '<footer class="admin-footer">'
       . 'Kora CMS ' . $version
       . '</footer>'
       . '</body></html>';
}
