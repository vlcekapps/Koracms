<?php

/**
 * @return array{
 *     type:string,
 *     key:string,
 *     label:string,
 *     description:string,
 *     url:string,
 *     module:string,
 *     badge:string,
 *     pin_available:bool,
 *     pinned?:bool
 * }
 */
function adminCommandItem(
    string $type,
    string $key,
    string $label,
    string $description,
    string $url,
    string $module = '',
    string $badge = '',
    bool $pinAvailable = true
): array {
    return [
        'type' => $type,
        'key' => $key,
        'label' => $label,
        'description' => $description,
        'url' => $url,
        'module' => $module,
        'badge' => $badge,
        'pin_available' => $pinAvailable,
    ];
}

/** @param array<string,mixed> $item */
function adminCommandDisplayLabel(array $item): string
{
    return $item['label'] . (isset($item['context']) ? ', ' . $item['context'] : '');
}

function adminCommandCurrentUserId(): int
{
    return (int)(currentUserId() ?? 0);
}

function adminCommandCanUseItem(?string $capability = null, ?string $moduleKey = null): bool
{
    if ($moduleKey !== null && $moduleKey !== '' && !isModuleEnabled($moduleKey)) {
        return false;
    }

    if ($capability === null || $capability === '') {
        return true;
    }

    return currentUserHasCapability($capability);
}

/**
 * @return list<array<string,mixed>>
 */
function adminCommandBaseRegistry(): array
{
    $base = BASE_URL . '/admin/';
    $items = [
        ['screen', 'dashboard', 'Přehled administrace', 'Úvodní dashboard administrace.', $base . 'index.php', '', '', 'admin_access'],
        ['screen', 'profile', 'Můj profil', 'Úprava vlastního účtu, hesla a zabezpečení.', $base . 'profile.php', '', '', 'admin_access'],
        ['screen', 'review_queue', 'Ke schválení', 'Položky čekající na kontrolu.', $base . 'review_queue.php', '', '', null],
        ['screen', 'blog.articles', 'Články blogu', 'Správa článků, konceptů a publikace.', $base . 'blog.php', 'blog', '', 'blog_manage_own'],
        ['screen', 'blog.comments', 'Komentáře', 'Schvalování a správa komentářů u článků.', $base . 'comments.php', 'blog', '', 'comments_manage'],
        ['screen', 'blog.blogs', 'Správa blogů', 'Blogy, týmy, kategorie a nastavení blogů.', $base . 'blogs.php', 'blog', '', 'blog_taxonomies_manage'],
        ['screen', 'media', 'Knihovna médií', 'Nahrávání a správa obrázků, audia, videa a souborů.', $base . 'media.php', '', '', 'content_manage_shared'],
        ['screen', 'pages', 'Stránky webu', 'Globální i blogové statické stránky.', $base . 'pages.php', '', '', 'content_manage_shared'],
        ['screen', 'news', 'Novinky', 'Správa novinek a oznámení.', $base . 'news.php', 'news', '', 'news_manage_own'],
        ['screen', 'forms', 'Formuláře', 'Form builder, přijaté odpovědi a workflow.', $base . 'forms.php', 'forms', '', 'content_manage_shared'],
        ['screen', 'events', 'Události', 'Akce, kalendář a ICS export.', $base . 'events.php', 'events', '', 'content_manage_shared'],
        ['screen', 'events.types', 'Typy akcí', 'Správa veřejných typů akcí a jejich landing stránek.', $base . 'event_types.php', 'events', '', 'content_manage_shared'],
        ['screen', 'gallery', 'Galerie', 'Alba a fotografie.', $base . 'gallery_albums.php', 'gallery', '', 'content_manage_shared'],
        ['screen', 'downloads', 'Ke stažení', 'Soubory, verze a kategorie ke stažení.', $base . 'downloads.php', 'downloads', '', 'content_manage_shared'],
        ['screen', 'downloads.series', 'Série ke stažení', 'Správa verzovacích řad a aktuálních vydání.', $base . 'download_series.php', 'downloads', '', 'content_manage_shared'],
        ['screen', 'food', 'Jídelní a nápojové lístky', 'Lístky, strukturované položky, denní nabídky a výživové údaje.', $base . 'food.php', 'food', '', 'content_manage_shared'],
        ['screen', 'food.orders', 'Objednávkové poptávky', 'Nezávazné poptávky odeslané z jídelních a nápojových lístků.', $base . 'food_orders.php', 'food', '', 'content_manage_shared'],
        ['screen', 'recipes', 'Recepty', 'Recepty, ingredience, postupy a veřejná kuchařka.', $base . 'recipes.php', 'recipes', '', 'content_manage_shared'],
        ['screen', 'shop', 'Digitální obchod', 'Virtuální produkty a chráněné doručení.', $base . 'shop.php', 'shop', '', 'shop_manage'],
        ['screen', 'shop.orders', 'Objednávky obchodu', 'Úhrady, daňová kontrola a doručení.', $base . 'shop_orders.php', 'shop', '', 'shop_manage'],
        ['screen', 'shop.settings', 'Nastavení obchodu', 'Prodejce, podmínky, bankovní převody a Fio.', $base . 'shop_settings.php', 'shop', '', 'shop_manage'],
        ['screen', 'recipes.categories', 'Kategorie receptů', 'Kategorie, pořadí a SEO metadata receptů.', $base . 'recipe_categories.php', 'recipes', '', 'content_manage_shared'],
        ['screen', 'reservations', 'Rezervace', 'Rezervace, zdroje a lokality.', $base . 'res_bookings.php', 'reservations', '', 'bookings_manage'],
        ['screen', 'reservations.resources', 'Zdroje rezervací', 'Správa rezervovatelných zdrojů.', $base . 'res_resources.php', 'reservations', '', 'bookings_manage'],
        ['screen', 'reservations.categories', 'Kategorie zdrojů rezervací', 'Členění rezervačních zdrojů.', $base . 'res_categories.php', 'reservations', '', 'bookings_manage'],
        ['screen', 'reservations.locations', 'Lokality rezervací', 'Správa míst pro rezervace.', $base . 'res_locations.php', 'reservations', '', 'bookings_manage'],
        ['screen', 'newsletter', 'Newsletter', 'Odběratelé, rozesílky a historie newsletteru.', $base . 'newsletter.php', 'newsletter', '', 'newsletter_manage'],
        ['screen', 'contact.messages', 'Kontaktní zprávy', 'Zprávy z kontaktního formuláře, stav a odpovědi.', $base . 'contact.php', 'contact', '', 'messages_manage'],
        ['screen', 'contact.topics', 'Témata kontaktu', 'Směrování dotazů a popisy témat kontaktního formuláře.', $base . 'contact_topics.php', 'contact', '', 'messages_manage'],
        ['screen', 'chat.messages', 'Chat zprávy', 'Moderovaný veřejný chat, soukromé dotazy a odpovědi.', $base . 'chat.php', 'chat', '', 'messages_manage'],
        ['screen', 'chat.topics', 'Témata chatu', 'Témata, popisy a veřejné landing stránky chatu.', $base . 'chat_topics.php', 'chat', '', 'messages_manage'],
        ['screen', 'statistics', 'Statistiky', 'Návštěvnost, referrery a nejčtenější obsah.', $base . 'statistics.php', 'statistics', '', 'statistics_view'],
        ['screen', 'widgets', 'Widgety', 'Skládání homepage, sidebaru a footeru.', $base . 'widgets.php', '', '', 'settings_manage'],
        ['screen', 'settings', 'Nastavení webu', 'Obecná nastavení, moduly, navigace a provoz.', $base . 'settings.php', '', '', 'settings_manage'],
        ['screen', 'users', 'Uživatelé a role', 'Účty, role, autoři a veřejné profily.', $base . 'users.php', '', '', 'users_manage'],
        ['screen', 'audit_log', 'Audit log', 'Poslední akce uživatelů a systému.', $base . 'audit_log.php', '', '', 'settings_manage'],
        ['action', 'new.article', 'Nový článek', 'Začít psát nový blogový článek.', $base . 'blog_form.php', 'blog', 'Akce', 'blog_manage_own'],
        ['action', 'new.page', 'Nová stránka', 'Vytvořit globální nebo blogovou statickou stránku.', $base . 'page_form.php', '', 'Akce', 'content_manage_shared'],
        ['action', 'upload.media', 'Nahrát média', 'Otevřít knihovnu médií a nahrát soubory.', $base . 'media.php#media_files', '', 'Akce', 'content_manage_shared'],
        ['action', 'new.form', 'Nový formulář', 'Vytvořit formulář ručně nebo ze šablony.', $base . 'form_form.php', 'forms', 'Akce', 'content_manage_shared'],
        ['action', 'new.event', 'Nová událost', 'Založit novou akci nebo termín.', $base . 'event_form.php', 'events', 'Akce', 'content_manage_shared'],
        ['action', 'new.recipe', 'Nový recept', 'Založit nový recept a doplnit jeho ingredience a postup.', $base . 'recipe_form.php', 'recipes', 'Akce', 'content_manage_shared'],
        ['action', 'new.booking', 'Nová rezervace', 'Přidat rezervaci z administrace.', $base . 'res_booking_add.php', 'reservations', 'Akce', 'bookings_manage'],
    ];

    $knownCommandUrls = [];
    foreach ($items as $item) {
        $url = (string)($item[4] ?? '');
        if ($url !== '') {
            $knownCommandUrls[$url] = true;
        }
    }

    foreach (array_keys(coreModuleDefinitions()) as $moduleKey) {
        $primaryAdminPath = modulePrimaryAdminPath((string)$moduleKey);
        if ($primaryAdminPath === '') {
            continue;
        }

        $url = BASE_URL . $primaryAdminPath;
        if (isset($knownCommandUrls[$url])) {
            continue;
        }

        $label = moduleAdminLabel((string)$moduleKey);
        $items[] = [
            'screen',
            'module.' . (string)$moduleKey,
            $label,
            'Správa modulu ' . $label . '.',
            $url,
            (string)$moduleKey,
            '',
            moduleAdminCapability((string)$moduleKey),
        ];
        $knownCommandUrls[$url] = true;
    }

    $result = [];
    foreach ($items as $item) {
        [$type, $key, $label, $description, $url, $module, $badge, $capability] = array_pad($item, 8, null);
        if (!adminCommandCanUseItem($capability, $module)) {
            continue;
        }
        if ($key === 'review_queue' && (!canAccessReviewQueue() || pendingReviewSources() === [])) {
            continue;
        }
        if ($key === 'new.article' && (canManageOwnBlogOnly() ? getWritableBlogsForUser() === [] : !hasAnyBlogs())) {
            continue;
        }

        $result[] = adminCommandItem(
            (string)$type,
            (string)$key,
            (string)$label,
            (string)$description,
            (string)$url,
            (string)$module,
            (string)$badge
        );
    }

    return $result;
}

function adminCommandNormalizeSearchText(string $value): string
{
    $value = mb_strtolower(normalizePlainText($value), 'UTF-8');
    return strtr($value, [
        'á' => 'a',
        'č' => 'c',
        'ď' => 'd',
        'é' => 'e',
        'ě' => 'e',
        'í' => 'i',
        'ň' => 'n',
        'ó' => 'o',
        'ř' => 'r',
        'š' => 's',
        'ť' => 't',
        'ú' => 'u',
        'ů' => 'u',
        'ý' => 'y',
        'ž' => 'z',
    ]);
}

/**
 * @param array<string,mixed> $item
 */
function adminCommandItemMatches(array $item, string $query): bool
{
    $query = adminCommandNormalizeSearchText($query);
    if ($query === '') {
        return true;
    }

    $haystack = adminCommandNormalizeSearchText(
        implode(' ', [
            (string)($item['label'] ?? ''),
            (string)($item['description'] ?? ''),
            (string)($item['badge'] ?? ''),
            (string)($item['module'] ?? ''),
        ])
    );

    foreach (preg_split('/\s+/u', $query) ?: [] as $token) {
        $token = trim($token);
        if ($token !== '' && !str_contains($haystack, $token)) {
            return false;
        }
    }

    return true;
}

/**
 * @param list<array<string,mixed>> $items
 * @return list<array<string,mixed>>
 */
function adminCommandFilterItems(array $items, string $query, int $limit): array
{
    $filtered = [];
    foreach ($items as $item) {
        if (!adminCommandItemMatches($item, $query)) {
            continue;
        }
        $filtered[] = $item;
        if (count($filtered) >= $limit) {
            break;
        }
    }

    return $filtered;
}

/**
 * @param list<array<string,mixed>> $items
 * @return list<array<string,mixed>>
 */
function adminCommandDedupeItems(array $items): array
{
    $seen = [];
    $deduped = [];
    foreach ($items as $item) {
        $dedupeKey = (string)($item['type'] ?? '') . ':' . (string)($item['key'] ?? '');
        if ($dedupeKey === ':' || isset($seen[$dedupeKey])) {
            continue;
        }
        $seen[$dedupeKey] = true;
        $deduped[] = $item;
    }

    return $deduped;
}

/**
 * @param array<string,mixed> $row
 * @return array<string,mixed>
 */
function adminCommandContentItem(string $entityType, array $row): array
{
    $id = (int)($row['id'] ?? 0);
    $title = trim((string)($row['title'] ?? ''));
    if ($title === '') {
        $title = 'Položka #' . $id;
    }

    $base = BASE_URL . '/admin/';
    $item = match ($entityType) {
        'blog' => adminCommandItem('content', 'blog:' . $id, $title, 'Článek blogu' . adminCommandSuffix($row), $base . 'blog_form.php?id=' . $id, 'blog', 'Článek'),
        'page' => adminCommandItem('content', 'page:' . $id, $title, ((int)($row['blog_id'] ?? 0) > 0 ? 'Statická stránka blogu' : 'Statická stránka') . adminCommandSuffix($row), $base . 'page_form.php?id=' . $id, '', 'Stránka'),
        'news' => adminCommandItem('content', 'news:' . $id, $title, 'Novinka' . adminCommandSuffix($row), $base . 'news_form.php?id=' . $id, 'news', 'Novinka'),
        'event' => adminCommandItem('content', 'event:' . $id, $title, 'Událost' . adminCommandSuffix($row), $base . 'event_form.php?id=' . $id, 'events', 'Událost'),
        'form' => adminCommandItem('content', 'form:' . $id, $title, 'Formulář' . adminCommandSuffix($row), $base . 'form_form.php?id=' . $id, 'forms', 'Formulář'),
        'media' => adminCommandItem('content', 'media:' . $id, $title, 'Médium v knihovně' . adminCommandSuffix($row), $base . 'media.php?edit=' . $id . '#media-edit-title', '', 'Médium'),
        'recipe' => adminCommandItem('content', 'recipe:' . $id, $title, 'Recept' . adminCommandSuffix($row), $base . 'recipe_form.php?id=' . $id, 'recipes', 'Recept'),
        default => adminCommandItem('content', $entityType . ':' . $id, $title, 'Obsah webu' . adminCommandSuffix($row), $base . 'index.php', '', 'Obsah'),
    };
    $item['context'] = $item['badge'] . ' č. ' . $id;
    return $item;
}

/**
 * @param array<string,mixed> $row
 */
function adminCommandSuffix(array $row): string
{
    $status = trim((string)($row['status'] ?? ''));
    $createdAt = trim((string)($row['created_at'] ?? ''));
    $parts = [];
    if ($status !== '') {
        $parts[] = match ($status) {
            'active' => 'Aktivní',
            'inactive' => 'Neaktivní',
            'private' => 'Soukromé',
            'public' => 'Veřejné',
            'hidden_category' => 'Skryto kvůli kategorii',
            default => pagePublicationLabel($status),
        };
    }
    if ($createdAt !== '') {
        $parts[] = formatCzechDate($createdAt);
    }

    return $parts === [] ? '' : ' · ' . implode(', ', $parts);
}

/**
 * Search and saved shortcuts must check the same live edit scope. Only these
 * fixed column names enter SQL; search text and identifiers are bound below.
 * @return array<string,array{enabled:bool,sql:string,params?:list<int>,fields:list<string>,order?:string}>
 */
function adminCommandContentSources(): array
{
    $articleScope = adminEditableArticleScope();
    $pageState = pagePublicationStateSql(isModuleEnabled('blog'));
    $allNews = currentUserHasCapability('news_manage_all');
    $userId = adminCommandCurrentUserId();
    $timedState = "CASE
        WHEN status IN ('draft', 'pending') THEN status
        WHEN unpublish_at IS NOT NULL AND unpublish_at <= NOW() THEN 'expired'
        WHEN publish_at IS NOT NULL AND publish_at > NOW() THEN 'scheduled'
        ELSE status END";

    return [
        'blog' => [
            'enabled' => adminCommandCanUseItem('blog_manage_own', 'blog'),
            'sql' => "SELECT id, title, {$timedState} AS status, created_at FROM cms_articles a WHERE " . $articleScope['sql'],
            'params' => $articleScope['params'],
            'fields' => ['title', 'slug', 'perex', 'content'],
        ],
        'page' => [
            'enabled' => adminCommandCanUseItem('content_manage_shared'),
            'sql' => "SELECT id, title, {$pageState} AS status, blog_id, created_at FROM cms_pages p WHERE deleted_at IS NULL",
            'fields' => ['title', 'slug', 'content'],
        ],
        'news' => [
            'enabled' => adminCommandCanUseItem('news_manage_own', 'news') && ($allNews || $userId > 0),
            'sql' => "SELECT id, title, {$timedState} AS status, created_at FROM cms_news WHERE deleted_at IS NULL"
                . ($allNews ? '' : ' AND author_id = ?'),
            'params' => $allNews ? [] : [$userId],
            'fields' => ['title', 'slug', 'content'],
        ],
        'event' => [
            'enabled' => adminCommandCanUseItem('content_manage_shared', 'events'),
            'sql' => "SELECT id, title, CASE WHEN status = 'published' AND is_published <> 1 THEN 'hidden'
                      ELSE {$timedState} END AS status, created_at FROM cms_events WHERE deleted_at IS NULL",
            'fields' => ['title', 'slug', 'description', 'location'],
        ],
        'form' => [
            'enabled' => adminCommandCanUseItem('content_manage_shared', 'forms'),
            'sql' => "SELECT id, title, CASE WHEN is_active = 1 THEN 'active' ELSE 'inactive' END AS status,
                      created_at FROM cms_forms WHERE id > 0",
            'fields' => ['title', 'slug', 'description'],
        ],
        'media' => [
            'enabled' => adminCommandCanUseItem('content_manage_shared'),
            'sql' => "SELECT id, COALESCE(NULLIF(original_name, ''), filename) AS title, visibility AS status,
                      created_at FROM cms_media WHERE id > 0",
            'fields' => ['filename', 'original_name', 'alt_text', 'caption', 'credit'],
            'order' => 'created_at',
        ],
        'recipe' => [
            'enabled' => adminCommandCanUseItem('content_manage_shared', 'recipes'),
            'sql' => "SELECT id, title, CASE
                        WHEN status <> 'published' THEN status
                        WHEN NOT EXISTS (SELECT 1 FROM cms_recipe_categories c WHERE c.id = r.category_id AND c.is_active = 1) THEN 'hidden_category'
                        WHEN publish_at > NOW() THEN 'scheduled'
                        ELSE status END AS status, created_at FROM cms_recipes r WHERE deleted_at IS NULL",
            'fields' => ['title', 'slug', 'summary', 'notes'],
        ],
    ];
}

/**
 * @return list<array<string,mixed>>
 */
function adminCommandSearchContent(PDO $pdo, string $query, int $limit, bool &$partial = false): array
{
    $query = trim($query);
    if (mb_strlen($query, 'UTF-8') < 2) {
        return [];
    }

    $items = [];
    $like = siteSearchLikePattern($query);
    $sources = adminCommandContentSources();

    foreach ($sources as $entityType => $source) {
        if (!$source['enabled']) {
            continue;
        }
        try {
            $conditions = array_map(static fn (string $field): string => $field . " LIKE ? ESCAPE '!'", $source['fields']);
            $stmt = $pdo->prepare($source['sql'] . ' AND (' . implode(' OR ', $conditions) . ') ORDER BY '
                . ($source['order'] ?? 'updated_at') . ' DESC, id DESC LIMIT ?');
            $stmt->execute([...($source['params'] ?? []), ...array_fill(0, count($conditions), $like), max(1, min(10, $limit))]);
            foreach ($stmt->fetchAll() as $row) {
                $items[] = adminCommandContentItem($entityType, $row);
                if (count($items) >= $limit) {
                    return $items;
                }
            }
        } catch (\PDOException $e) {
            $partial = true;
            koraLog('warning', 'admin command search source failed', ['source' => $entityType, 'exception' => $e]);
        }
    }

    return $items;
}

function adminCommandShortcutTableAvailable(PDO $pdo): bool
{
    static $available;
    $available ??= new WeakMap();
    if (isset($available[$pdo])) {
        return $available[$pdo];
    }

    try {
        $pdo->query('SELECT 1 FROM cms_admin_shortcuts LIMIT 1');
        $available[$pdo] = true;
    } catch (\PDOException) {
        $available[$pdo] = false;
    }

    return $available[$pdo];
}

function adminCommandCanPin(PDO $pdo, int $userId): bool
{
    return $userId > 0 && $userId === adminCommandCurrentUserId() && adminCommandShortcutTableAvailable($pdo);
}

/** @return list<array{item_type:string,item_key:string}> */
function adminCommandShortcutRows(PDO $pdo, int $userId, bool &$available): array
{
    $available = adminCommandCanPin($pdo, $userId);
    if (!$available) {
        return [];
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT item_type, item_key FROM cms_admin_shortcuts WHERE user_id = ? ORDER BY sort_order, id'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    } catch (PDOException) {
        $available = false;
        koraLog('warning', 'admin command shortcuts unavailable');
        return [];
    }
}

/** @return array<string,bool> */
function adminCommandPinnedLookup(PDO $pdo, int $userId, bool &$available = false): array
{
    $lookup = [];
    foreach (adminCommandShortcutRows($pdo, $userId, $available) as $row) {
        $lookup[(string)$row['item_type'] . ':' . (string)$row['item_key']] = true;
    }

    return $lookup;
}

/**
 * @param list<array<string,mixed>> $items
 * @param array<string,bool> $pinnedLookup
 * @return list<array<string,mixed>>
 */
function adminCommandDecoratePinned(array $items, array $pinnedLookup, bool $canPin = true): array
{
    foreach ($items as &$item) {
        $item['pin_available'] = $canPin && !empty($item['pin_available']);
        $item['pinned'] = isset($pinnedLookup[(string)$item['type'] . ':' . (string)$item['key']]);
    }
    unset($item);

    return $items;
}

/**
 * @return list<array<string,mixed>>
 */
function adminCommandSearch(PDO $pdo, string $query, int $limit = 20, bool &$partial = false, bool &$shortcutsAvailable = false): array
{
    $partial = false;
    $limit = max(1, min(50, $limit));
    $baseItems = adminCommandFilterItems(adminCommandBaseRegistry(), $query, $limit);
    $remaining = max(0, $limit - count($baseItems));
    $contentItems = $remaining > 0 ? adminCommandSearchContent($pdo, $query, $remaining, $partial) : [];

    $lookup = adminCommandPinnedLookup($pdo, adminCommandCurrentUserId(), $shortcutsAvailable);
    return adminCommandDecoratePinned(
        adminCommandDedupeItems([...$baseItems, ...$contentItems]),
        $lookup,
        $shortcutsAvailable
    );
}

/**
 * @return array<string,mixed>|null
 */
function adminCommandResolveContentItem(PDO $pdo, string $itemKey): ?array
{
    if (!preg_match('/^([a-z_]+):([1-9][0-9]*)$/D', $itemKey, $matches) || (string)(int)$matches[2] !== $matches[2]) {
        return null;
    }

    $entityType = $matches[1];
    $id = (int)$matches[2];
    $source = adminCommandContentSources()[$entityType] ?? null;
    if (!$source || !$source['enabled']) {
        return null;
    }

    $stmt = $pdo->prepare($source['sql'] . ' AND id = ?');
    $stmt->execute([...($source['params'] ?? []), $id]);
    $row = $stmt->fetch();
    return $row ? adminCommandContentItem($entityType, $row) : null;
}

/**
 * @return array<string,mixed>|null
 */
function adminCommandResolveItem(PDO $pdo, string $itemType, string $itemKey): ?array
{
    if (!in_array($itemType, ['screen', 'action', 'content'], true) || $itemKey === '') {
        return null;
    }

    if ($itemType === 'content') {
        return adminCommandResolveContentItem($pdo, $itemKey);
    }

    foreach (adminCommandBaseRegistry() as $item) {
        if ((string)$item['type'] === $itemType && (string)$item['key'] === $itemKey) {
            return $item;
        }
    }

    return null;
}

/**
 * @return list<array<string,mixed>>
 */
function adminCommandPinnedItems(PDO $pdo, int $userId, bool &$incomplete = false, bool &$available = false): array
{
    $incomplete = false;
    $items = [];
    $registry = null;
    foreach (adminCommandShortcutRows($pdo, $userId, $available) as $row) {
        $type = (string)$row['item_type'];
        $key = (string)$row['item_key'];
        if ($type === 'content') {
            try {
                $item = adminCommandResolveContentItem($pdo, $key);
            } catch (PDOException) {
                if (!$incomplete) {
                    koraLog('warning', 'admin command shortcut target unavailable');
                }
                $incomplete = true;
                continue;
            }
        } else {
            if ($registry === null) {
                $registry = [];
                foreach (adminCommandBaseRegistry() as $entry) {
                    $registry[$entry['type']][$entry['key']] = $entry;
                }
            }
            $item = $registry[$type][$key] ?? null;
        }
        if ($item !== null) {
            $item['pinned'] = true;
            $items[] = $item;
        }
    }

    return $items;
}

/**
 * @return array<string,mixed>|null
 */
function adminCommandPinItem(PDO $pdo, int $userId, string $itemType, string $itemKey): ?array
{
    if (!adminCommandCanPin($pdo, $userId)) {
        return null;
    }

    $item = adminCommandResolveItem($pdo, $itemType, $itemKey);
    if ($item === null || empty($item['pin_available'])) {
        return null;
    }

    $nextOrderStmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM cms_admin_shortcuts WHERE user_id = ?');
    $nextOrderStmt->execute([$userId]);
    $sortOrder = (int)$nextOrderStmt->fetchColumn();

    $pdo->prepare(
        "INSERT INTO cms_admin_shortcuts (user_id, item_type, item_key, label, url, sort_order)
         VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE label = VALUES(label), url = VALUES(url)"
    )->execute([
        $userId,
        (string)$item['type'],
        (string)$item['key'],
        // Content titles (including draft and private file names) are resolved live.
        $itemType === 'content' ? '' : (string)$item['label'],
        (string)$item['url'],
        $sortOrder,
    ]);

    $item['pinned'] = true;
    return $item;
}

function adminCommandUnpinItem(PDO $pdo, int $userId, string $itemType, string $itemKey): bool
{
    if (!adminCommandCanPin($pdo, $userId)) {
        return false;
    }

    $stmt = $pdo->prepare('DELETE FROM cms_admin_shortcuts WHERE user_id = ? AND item_type = ? AND item_key = ?');
    $stmt->execute([$userId, $itemType, $itemKey]);
    return $stmt->rowCount() > 0;
}
