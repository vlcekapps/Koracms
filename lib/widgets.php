<?php

// Widget systém – definice typů, rendering do zón

/**
 * Vrátí definice všech widget typů.
 * Každý typ: name, default_title, settings_fields, requires_module, requires_setting
 *
 * @return array<string, array{name:string, default_title:string, requires_module:?string, requires_setting:?string}>
 */
function widgetTypeDefinitions(): array
{
    return [
        'intro' => [
            'name' => 'Úvodní text',
            'default_title' => 'Úvodní text',
            'requires_module' => null,
            'requires_setting' => null,
        ],
        'latest_articles' => [
            'name' => 'Nejnovější články',
            'default_title' => 'Nejnovější články',
            'requires_module' => 'blog',
            'requires_setting' => null,
        ],
        'latest_news' => [
            'name' => 'Nejnovější novinky',
            'default_title' => 'Nejnovější novinky',
            'requires_module' => 'news',
            'requires_setting' => null,
        ],
        'latest_downloads' => [
            'name' => 'Nejnovější položky ke stažení',
            'default_title' => 'Ke stažení',
            'requires_module' => 'downloads',
            'requires_setting' => null,
        ],
        'latest_faq' => [
            'name' => 'Nejnovější otázky',
            'default_title' => 'Nejčastější dotazy',
            'requires_module' => 'faq',
            'requires_setting' => null,
        ],
        'latest_places' => [
            'name' => 'Zajímavá místa',
            'default_title' => 'Zajímavá místa',
            'requires_module' => 'places',
            'requires_setting' => null,
        ],
        'latest_podcast_episodes' => [
            'name' => 'Nejnovější epizody podcastu',
            'default_title' => 'Nejnovější epizody',
            'requires_module' => 'podcast',
            'requires_setting' => null,
        ],
        'featured_article' => [
            'name' => 'Doporučený obsah',
            'default_title' => 'Doporučený obsah',
            'requires_module' => null,
            'requires_setting' => null,
        ],
        'board' => [
            'name' => boardModulePublicLabel(),
            'default_title' => boardModulePublicLabel(),
            'requires_module' => 'board',
            'requires_setting' => null,
        ],
        'upcoming_events' => [
            'name' => 'Nadcházející události',
            'default_title' => 'Nadcházející události',
            'requires_module' => 'events',
            'requires_setting' => null,
        ],
        'poll' => [
            'name' => 'Aktuální anketa',
            'default_title' => 'Aktuální anketa',
            'requires_module' => 'polls',
            'requires_setting' => null,
        ],
        'newsletter' => [
            'name' => 'Newsletter',
            'default_title' => 'Zůstaňte v kontaktu',
            'requires_module' => 'newsletter',
            'requires_setting' => null,
        ],
        'gallery_preview' => [
            'name' => 'Náhled galerie',
            'default_title' => 'Galerie',
            'requires_module' => 'gallery',
            'requires_setting' => null,
        ],
        'selected_form' => [
            'name' => 'Vybraný formulář',
            'default_title' => 'Vybraný formulář',
            'requires_module' => 'forms',
            'requires_setting' => null,
        ],
        'custom_html' => [
            'name' => 'Vlastní HTML',
            'default_title' => 'Vlastní blok',
            'requires_module' => null,
            'requires_setting' => null,
        ],
        'search' => [
            'name' => 'Vyhledávání',
            'default_title' => 'Vyhledávání',
            'requires_module' => null,
            'requires_setting' => null,
        ],
        'contact_info' => [
            'name' => 'Kontaktní údaje',
            'default_title' => 'Kontakt',
            'requires_module' => null,
            'requires_setting' => null,
        ],
        'social_links' => [
            'name' => 'Sociální sítě',
            'default_title' => 'Sociální sítě',
            'requires_module' => null,
            'requires_setting' => null,
        ],
        'visitor_stats' => [
            'name' => 'Statistiky návštěvnosti',
            'default_title' => 'Statistiky návštěvnosti',
            'requires_module' => null,
            'requires_setting' => null,
        ],
    ];
}

/**
 * @param array{name:string, default_title:string, requires_module:?string, requires_setting:?string} $definition
 */
function isWidgetTypeAvailable(string $type, array $definition): bool
{
    return widgetTypeAvailability($type, $definition)['displayable'];
}

/**
 * @param array{name:string, default_title:string, requires_module:?string, requires_setting:?string} $definition
 * @return array{displayable:bool,reasons:array<int,string>}
 */
function widgetTypeAvailability(string $type, array $definition): array
{
    $reasons = [];

    if ($definition['requires_module'] !== null && !isModuleEnabled($definition['requires_module'])) {
        $reasons[] = 'modul ' . widgetModuleDisplayName($definition['requires_module']) . ' je vypnutý';
    }
    if ($definition['requires_setting'] !== null && trim(getSetting($definition['requires_setting'], '')) === '') {
        $reasons[] = widgetSettingAvailabilityReason($type, $definition['requires_setting']);
    }
    if ($type === 'selected_form') {
        try {
            $hasActiveForms = (int)db_connect()->query("SELECT COUNT(*) FROM cms_forms WHERE is_active = 1")->fetchColumn() > 0;
        } catch (\PDOException $e) {
            $hasActiveForms = false;
        }
        if (!$hasActiveForms) {
            $reasons[] = 'není k dispozici žádný aktivní formulář';
        }
    }
    if ($type === 'visitor_stats') {
        if (!isModuleEnabled('statistics')) {
            $reasons[] = 'modul Statistiky je vypnutý';
        }
        if (getSetting('visitor_tracking_enabled', '0') !== '1') {
            $reasons[] = 'sledování návštěvnosti je vypnuté';
        }
    }

    return [
        'displayable' => $reasons === [],
        'reasons' => array_values(array_unique($reasons)),
    ];
}

function widgetModuleDisplayName(string $moduleKey): string
{
    return moduleWidgetLabel($moduleKey);
}

function widgetSettingAvailabilityReason(string $type, string $settingKey): string
{
    return 'chybí potřebné nastavení widgetu';
}

/**
 * @param array<int, mixed> $params
 */
function widgetCountByQuery(string $sql, array $params = []): int
{
    try {
        $stmt = db_connect()->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    } catch (\PDOException $e) {
        return 0;
    }
}

/** @param array<string,mixed> $settings */
function widgetArticleBlogId(array $settings): int
{
    $rawBlogId = (int)($settings['blog_id'] ?? 0);
    if ($rawBlogId === -1) {
        // Mimo blogové stránky zůstává původní výběr ze všech blogů.
        return max(0, (int)($GLOBALS['current_blog']['id'] ?? 0));
    }
    return $rawBlogId;
}

function widgetPublicArticleFromSql(): string
{
    return " FROM cms_articles a
             INNER JOIN cms_blogs b ON b.id = a.blog_id
             WHERE TRIM(b.slug) <> '' AND a.status = 'published' AND a.deleted_at IS NULL
               AND (a.publish_at IS NULL OR a.publish_at <= NOW())
               AND (a.unpublish_at IS NULL OR a.unpublish_at > NOW())";
}

/** @return array{email:string,siteName:string,form:bool} */
function widgetContactDetails(): array
{
    $email = trim(getSetting('contact_email', ''));
    return [
        'email' => filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : '',
        'siteName' => trim(getSetting('site_name', '')),
        'form' => isModuleEnabled('contact'),
    ];
}

/**
 * @param array<string,mixed> $widget
 * @return array{displayable:bool,reasons:array<int,string>}
 */
function widgetInstanceAvailability(array $widget): array
{
    $type = (string)($widget['widget_type'] ?? '');
    $definitions = widgetTypeDefinitions();
    if (!isset($definitions[$type])) {
        return [
            'displayable' => false,
            'reasons' => ['typ widgetu už není v systému dostupný'],
        ];
    }

    $definition = $definitions[$type];
    $reasons = [];

    if ($definition['requires_module'] !== null && !isModuleEnabled($definition['requires_module'])) {
        return ['displayable' => false, 'reasons' => ['modul ' . widgetModuleDisplayName($definition['requires_module']) . ' je vypnutý']];
    }
    $settings = widgetPublicSettings($widget);
    if ($settings === null) {
        return ['displayable' => false, 'reasons' => ['nastavení widgetu není platné']];
    }

    switch ($type) {
        case 'intro':
            $introContent = trim((string)($settings['content'] ?? ($settings['text'] ?? '')));
            if ($introContent === '') {
                $reasons[] = 'chybí obsah úvodního widgetu';
            }
            break;

        case 'latest_articles':
            $blogId = widgetArticleBlogId($settings);
            if ($blogId > 0 && widgetCountByQuery("SELECT COUNT(*) FROM cms_blogs WHERE id = ?", [$blogId]) === 0) {
                $reasons[] = 'vybraný blog už neexistuje';
            } elseif (widgetCountByQuery(
                'SELECT COUNT(*)' . widgetPublicArticleFromSql() . ($blogId > 0 ? ' AND a.blog_id = ?' : ''),
                $blogId > 0 ? [$blogId] : []
            ) === 0) {
                $reasons[] = $blogId > 0 ? 'vybraný blog zatím nemá veřejné články' : 'zatím nejsou žádné veřejné články';
            }
            break;

        case 'latest_news':
            if (widgetCountByQuery(
                "SELECT COUNT(*) FROM cms_news WHERE " . newsPublicVisibilitySql()
            ) === 0) {
                $reasons[] = 'zatím nejsou žádné veřejné novinky';
            }
            break;

        case 'latest_downloads':
            if (widgetCountByQuery(
                "SELECT COUNT(*)
                 FROM cms_downloads
                 WHERE " . downloadPublicVisibilitySql()
            ) === 0) {
                $reasons[] = 'zatím nejsou žádné veřejné položky ke stažení';
            }
            break;

        case 'latest_faq':
            if (widgetCountByQuery(
                "SELECT COUNT(*) FROM cms_faqs f WHERE " . faqPublicVisibilitySql('f')
            ) === 0) {
                $reasons[] = 'zatím nejsou žádné veřejné otázky';
            }
            break;

        case 'latest_places':
            if (widgetCountByQuery(
                "SELECT COUNT(*) FROM cms_places WHERE " . placePublicVisibilitySql()
            ) === 0) {
                $reasons[] = 'zatím nejsou žádná veřejná místa';
            }
            break;

        case 'latest_podcast_episodes':
            $showId = (int)($settings['show_id'] ?? 0);
            if ($showId > 0) {
                if (widgetCountByQuery("SELECT COUNT(*) FROM cms_podcast_shows WHERE id = ?", [$showId]) === 0) {
                    $reasons[] = 'vybraný pořad už neexistuje';
                    break;
                }
                if (widgetCountByQuery(
                    "SELECT COUNT(*)
                     FROM cms_podcasts p
                     INNER JOIN cms_podcast_shows s ON s.id = p.show_id
                     WHERE " . podcastEpisodePublicVisibilitySql('p', 's') . "
                       AND p.show_id = ?",
                    [$showId]
                ) === 0) {
                    $reasons[] = 'vybraný pořad nemá žádné veřejné epizody';
                }
                break;
            }
            if (widgetCountByQuery(
                "SELECT COUNT(*)
                 FROM cms_podcasts p
                 INNER JOIN cms_podcast_shows s ON s.id = p.show_id
                 WHERE " . podcastEpisodePublicVisibilitySql('p', 's')
            ) === 0) {
                $reasons[] = 'zatím nejsou žádné veřejné epizody podcastu';
            }
            break;

        case 'featured_article':
            $source = (string)($settings['source'] ?? 'blog');
            if ($source === 'blog') {
                if (!isModuleEnabled('blog')) {
                    $reasons[] = 'modul Blog je vypnutý';
                } elseif (widgetCountByQuery('SELECT COUNT(*)' . widgetPublicArticleFromSql()) === 0) {
                    $reasons[] = 'zdroj Blog zatím nemá žádný veřejný doporučený obsah';
                }
            } elseif ($source === 'board') {
                if (!isModuleEnabled('board')) {
                    $reasons[] = 'modul ' . widgetModuleDisplayName('board') . ' je vypnutý';
                } elseif (widgetCountByQuery(
                    "SELECT COUNT(*)
                     FROM cms_board
                     WHERE " . boardPublicVisibilitySql() . "
                       AND (removal_date IS NULL OR removal_date >= CURDATE())"
                ) === 0) {
                    $reasons[] = 'zdroj Vývěska zatím nemá žádnou veřejnou položku';
                }
            } elseif ($source === 'poll') {
                if (!isModuleEnabled('polls')) {
                    $reasons[] = 'modul Ankety je vypnutý';
                } elseif (widgetCountByQuery(
                    "SELECT COUNT(*)
                     FROM cms_polls
                     WHERE " . pollPublicVisibilitySql('', 'active')
                ) === 0) {
                    $reasons[] = 'zdroj Anketa zatím nemá aktivní veřejnou anketu';
                }
            } elseif ($source === 'newsletter') {
                if (!isModuleEnabled('newsletter')) {
                    $reasons[] = 'modul Newsletter je vypnutý';
                }
            } else {
                $reasons[] = 'vybraný zdroj doporučeného obsahu není podporovaný';
            }
            break;

        case 'poll':
            if (widgetCountByQuery(
                "SELECT COUNT(*)
                 FROM cms_polls
                 WHERE " . pollPublicVisibilitySql('', 'active')
            ) === 0) {
                $reasons[] = 'zatím není žádná aktivní veřejná anketa';
            }
            break;

        case 'board':
            if (widgetCountByQuery(
                "SELECT COUNT(*)
                 FROM cms_board
                 WHERE " . boardPublicVisibilitySql() . "
                   AND (removal_date IS NULL OR removal_date >= CURDATE())"
            ) === 0) {
                $reasons[] = 'zatím nejsou žádné veřejné položky vývěsky';
            }
            break;

        case 'upcoming_events':
            if (widgetCountByQuery(
                "SELECT COUNT(*)
                 FROM cms_events
                 WHERE " . eventPublicVisibilitySql() . "
                   AND " . eventEffectiveEndSql() . " >= NOW()"
            ) === 0) {
                $reasons[] = 'zatím nejsou žádné nadcházející veřejné události';
            }
            break;

        case 'custom_html':
            if (trim((string)($settings['content'] ?? '')) === '') {
                $reasons[] = 'chybí HTML obsah widgetu';
            }
            break;

        case 'gallery_preview':
            $albumId = (int)($settings['album_id'] ?? 0);
            if ($albumId > 0) {
                if (widgetCountByQuery("SELECT COUNT(*) FROM cms_gallery_albums WHERE id = ?", [$albumId]) === 0) {
                    $reasons[] = 'vybrané album už neexistuje';
                    break;
                }
                if (widgetCountByQuery("SELECT COUNT(*) FROM cms_gallery_albums WHERE id = ? AND " . galleryAlbumPublicVisibilitySql(), [$albumId]) === 0) {
                    $reasons[] = 'vybrané album nebo některé z nadřazených alb není veřejné';
                    break;
                }
                if (widgetCountByQuery(
                    "SELECT COUNT(*)
                     FROM cms_gallery_photos p
                     INNER JOIN cms_gallery_albums a ON a.id = p.album_id
                     WHERE " . galleryPhotoPublicVisibilitySql('p', 'a') . "
                       AND p.album_id = ?",
                    [$albumId]
                ) === 0) {
                    $reasons[] = 'vybrané album zatím nemá žádné veřejné fotografie';
                }
                break;
            }
            if (widgetCountByQuery(
                "SELECT COUNT(*)
                 FROM cms_gallery_photos p
                 INNER JOIN cms_gallery_albums a ON a.id = p.album_id
                 WHERE " . galleryPhotoPublicVisibilitySql('p', 'a')
            ) === 0) {
                $reasons[] = 'fotogalerie zatím nemá žádné veřejné fotografie';
            }
            break;

        case 'selected_form':
            $formId = (int)($settings['form_id'] ?? 0);
            if ($formId <= 0) {
                $reasons[] = 'není vybraný formulář';
                break;
            }
            if (widgetCountByQuery(
                "SELECT COUNT(*) FROM cms_forms WHERE id = ? AND is_active = 1",
                [$formId]
            ) === 0) {
                $reasons[] = 'vybraný formulář není aktivní nebo už neexistuje';
            }
            break;

        case 'social_links':
            $hasSocialLink = false;
            foreach (array_keys(widgetSocialLinkDefinitions()) as $socialSettingKey) {
                if (normalizeWidgetExternalUrl((string)($settings[$socialSettingKey] ?? '')) !== '') {
                    $hasSocialLink = true;
                    break;
                }
            }
            if (!$hasSocialLink) {
                $reasons[] = 'nejsou vyplněné žádné odkazy na sociální sítě';
            }
            break;

        case 'contact_info':
            $contact = widgetContactDetails();
            if ($contact['email'] === '' && $contact['siteName'] === '' && !$contact['form']) {
                $reasons[] = 'chybí kontaktní údaje webu i kontaktní formulář';
            }
            break;

        case 'visitor_stats':
            if (!isModuleEnabled('statistics')) {
                $reasons[] = 'modul Statistiky je vypnutý';
            }
            if (getSetting('visitor_tracking_enabled', '0') !== '1') {
                $reasons[] = 'sledování návštěvnosti je vypnuté';
            }
            break;
    }

    return [
        'displayable' => $reasons === [],
        'reasons' => array_values(array_unique($reasons)),
    ];
}

/**
 * @return array<string,string>
 */
function widgetSocialLinkDefinitions(): array
{
    return [
        'social_facebook' => 'Facebook',
        'social_youtube' => 'YouTube',
        'social_instagram' => 'Instagram',
        'social_twitter' => 'X / Twitter',
    ];
}

function normalizeWidgetExternalUrl(string $value): string
{
    return normalizeHttpExternalUrl($value);
}

/**
 * Vrátí widget typy dostupné k přidání (respektuje stav modulů a nastavení).
 *
 * @return array<string, array{name:string, default_title:string, requires_module:?string, requires_setting:?string}>
 */
function availableWidgetTypes(): array
{
    $all = widgetTypeDefinitions();
    $available = [];
    foreach ($all as $type => $def) {
        if (!widgetTypeAvailability($type, $def)['displayable']) {
            continue;
        }
        $available[$type] = $def;
    }
    return $available;
}

/**
 * Vrátí definice zón.
 *
 * @return array<string,string>
 */
function widgetZoneDefinitions(): array
{
    return [
        'homepage' => 'Homepage',
        'sidebar'  => 'Sidebar',
        'footer'   => 'Footer',
    ];
}

/**
 * Vrátí aktivní widgety pro zónu.
 *
 * @return list<array<string,mixed>>
 */
function getWidgetsForZone(string $zone): array
{
    try {
        $stmt = db_connect()->prepare(
            "SELECT * FROM cms_widgets WHERE zone = ? AND is_active = 1 ORDER BY sort_order, id"
        );
        $stmt->execute([$zone]);
        $widgets = $stmt->fetchAll();
        return array_filter($widgets, function (array $w) use ($zone) {
            try {
                return widgetInstanceAvailability($w)['displayable'];
            } catch (\Throwable $e) {
                widgetLogError('availability', $zone, $e, (int)$w['id'], (string)$w['widget_type']);
                return false;
            }
        });
    } catch (\PDOException $e) {
        widgetLogError('load_zone', $zone, $e);
        return [];
    }
}

/**
 * Vrátí všechny widgety seskupené dle zóny (pro admin).
 *
 * @return array<string, list<array<string,mixed>>>
 */
function getAllWidgetsByZone(): array
{
    $zones = [];
    foreach (array_keys(widgetZoneDefinitions()) as $zone) {
        $zones[$zone] = [];
    }
    try {
        $rows = db_connect()->query(
            "SELECT * FROM cms_widgets ORDER BY zone, sort_order, id"
        )->fetchAll();
        foreach ($rows as $row) {
            $zones[$row['zone']][] = $row;
        }
    } catch (\PDOException $e) {
        widgetLogError('load_admin_overview', 'admin', $e);
    }
    return $zones;
}

/**
 * Dekóduje widget settings JSON.
 *
 * @param array<string,mixed> $widget
 * @return array<string,mixed>
 */
function widgetSettings(array $widget): array
{
    return widgetDecodedSettings($widget) ?? [];
}

/**
 * @param array<string,mixed> $widget
 * @return array<string,mixed>|null
 */
function widgetDecodedSettings(array $widget): ?array
{
    $raw = $widget['settings'] ?? '{}';
    if (is_string($raw) && trim($raw) === '') {
        return [];
    }
    $settings = is_string($raw) ? json_decode($raw, true) : $raw;
    return is_array($settings) ? $settings : null;
}

/**
 * Neplatný filtr nesmí při přetypování vybrat první položku ani celý modul.
 * Administraci ponecháme původní hodnoty pro opravu.
 * @param array<string,mixed> $widget
 * @return array<string,mixed>|null
 */
function widgetPublicSettings(array $widget): ?array
{
    $settings = widgetDecodedSettings($widget);
    if ($settings === null) {
        return null;
    }
    foreach ($settings as $key => $value) {
        if ($value !== null && !is_scalar($value)) {
            return null;
        }
        if ($value !== null && in_array($key, ['blog_id', 'show_id', 'album_id', 'form_id'], true)) {
            $min = $key === 'blog_id' ? -1 : 0;
            if ((!is_string($value) && !is_int($value)) || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min]]) === false) {
                return null;
            }
        }
    }
    return $settings;
}

function widgetLogError(string $operation, string $zone, \Throwable $e, int $widgetId = 0, string $widgetType = ''): void
{
    $context = [
        'operation' => $operation,
        'zone' => $zone,
        'exception' => $e,
    ];
    if ($widgetId > 0) {
        $context['widget_id'] = $widgetId;
    }
    if ($widgetType !== '') {
        $context['widget_type'] = $widgetType;
    }

    koraLog('warning', 'widget operation failed', $context);
}

/**
 * Renderuje celou zónu.
 */
function renderZone(string $zone, string $wrapperClass = ''): string
{
    $widgets = getWidgetsForZone($zone);
    if ($widgets === []) {
        return '';
    }

    $out = '';
    foreach ($widgets as $widget) {
        try {
            $out .= renderWidget($widget, $zone);
        } catch (\Throwable $e) {
            widgetLogError(
                'render',
                $zone,
                $e,
                (int)($widget['id'] ?? 0),
                (string)($widget['widget_type'] ?? '')
            );
        }
    }

    if ($wrapperClass !== '' && $out !== '') {
        $out = '<div class="' . h($wrapperClass) . '">' . $out . '</div>';
    }
    return $out;
}

/**
 * Renderuje jeden widget.
 *
 * @param array<string,mixed> $widget
 */
function renderWidget(array $widget, string $zone = 'homepage'): string
{
    $type = (string)($widget['widget_type'] ?? '');
    $definition = widgetTypeDefinitions()[$type] ?? null;
    if (!$definition || ($definition['requires_module'] !== null && !isModuleEnabled($definition['requires_module']))) {
        return '';
    }
    $settings = widgetPublicSettings($widget);
    if ($settings === null) {
        return '';
    }
    $widget['title'] = trim((string)($widget['title'] ?? ''));

    $fn = 'renderWidget_' . $type;
    if (function_exists($fn)) {
        return $fn($widget, $settings, $zone);
    }
    return '';
}

/**
 * @param array<string,mixed> $widget
 */
function widgetHeadingId(array $widget): string
{
    $widgetId = (int)($widget['id'] ?? 0);
    if ($widgetId > 0) {
        return 'w-' . $widgetId . '-title';
    }

    $type = is_scalar($widget['widget_type'] ?? null) ? (string)$widget['widget_type'] : 'widget';
    $title = is_scalar($widget['title'] ?? null) ? (string)$widget['title'] : '';

    return 'w-auto-' . substr(hash('sha256', $type . '|' . $title), 0, 12) . '-title';
}

/**
 * @param array<string,mixed> $widget
 */
function widgetCardStart(array $widget): string
{
    return '<section class="widget-card" aria-labelledby="' . h(widgetHeadingId($widget)) . '">';
}

/**
 * @param array<string,mixed> $widget
 */
function widgetCardTitle(array $widget, string $titleHtml): string
{
    return '<h3 id="' . h(widgetHeadingId($widget)) . '" class="widget-card__title">' . $titleHtml . '</h3>';
}

/**
 * @param list<string> $items
 */
function widgetMetaText(array $items): string
{
    $parts = [];
    foreach ($items as $item) {
        $item = trim($item);
        if ($item !== '') {
            $parts[] = $item;
        }
    }

    return implode(' ', $parts);
}

/** @param array<string,mixed> $settings */
function widgetItemCount(array $settings): int
{
    return min(50, max(1, (int)($settings['count'] ?? 5)));
}

function widgetItemLabel(?string $value, string $fallback, int $id): string
{
    $name = trim((string)$value);
    return $name !== '' ? $name : $fallback . ' č. ' . $id;
}

function widgetActionSuffix(string $name): string
{
    return '<span class="sr-only">: ' . h($name) . '</span>';
}

/**
 * @param array<string,mixed> $item
 * @return array<string,mixed>
 */
function widgetNamedItem(array $item, string $fallback, string $field = 'title'): array
{
    $item[$field] = widgetItemLabel($item[$field] ?? null, $fallback, (int)$item['id']);
    return $item;
}

// ──────────────── Widget render funkce ───────────────────────────────────────

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $settings
 */
function renderWidget_intro(array $widget, array $settings, string $zone): string
{
    $content = (string)($settings['content'] ?? ($settings['text'] ?? ''));
    if (trim($content) === '') {
        return '';
    }
    $title = h($widget['title'] ?: 'Úvod');
    if ($zone === 'homepage') {
        $titleId = widgetHeadingId($widget);
        return '<section class="surface home-section" aria-labelledby="' . h($titleId) . '">'
             . '<h2 id="' . h($titleId) . '" class="sr-only">' . $title . '</h2>'
             . '<div class="prose">' . renderContent($content) . '</div></section>';
    }
    return widgetCardStart($widget)
         . widgetCardTitle($widget, $title)
         . '<div class="prose">' . renderContent($content) . '</div></section>';
}

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $settings
 */
function renderWidget_latest_articles(array $widget, array $settings, string $zone): string
{
    $blogId = widgetArticleBlogId($settings);
    $pdo = db_connect();
    $where = widgetPublicArticleFromSql();
    $params = [];
    if ($blogId > 0) {
        $where .= " AND a.blog_id = ?";
        $params[] = $blogId;
    }
    $params[] = widgetItemCount($settings);

    $stmt = $pdo->prepare(
        "SELECT a.id, a.title, a.slug, a.perex, a.content, a.image_file, " . contentPublicationDateSql('a') . " AS created_at, a.blog_id, a.view_count,
                b.slug AS blog_slug
         {$where}
         ORDER BY created_at DESC, a.id DESC LIMIT ?"
    );
    $stmt->execute($params);
    $articles = array_map(static fn (array $a): array => widgetNamedItem($a, 'Článek'), $stmt->fetchAll());

    if (empty($articles)) {
        return '';
    }

    $title = h($widget['title'] ?: 'Nejnovější články');

    if ($zone === 'sidebar' || $zone === 'footer') {
        $out = widgetCardStart($widget);
        $out .= widgetCardTitle($widget, $title) . '<ul class="widget-list">';
        foreach ($articles as $a) {
            $createdAt = (string)($a['created_at'] ?? '');
            $articleText = (string)($a['perex'] ?? '') . ' ' . (string)($a['content'] ?? '');
            $out .= '<li><a href="' . h(articlePublicPath($a)) . '">' . h($a['title']) . '</a> '
                . '<small class="widget-list__meta"><time datetime="' . h(str_replace(' ', 'T', $createdAt)) . '">'
                . h(formatCzechDate($createdAt)) . '</time>, '
                . h(articleReadingMeta($articleText, (int)($a['view_count'] ?? 0))) . '</small></li>';
        }
        $out .= '</ul></section>';
        return $out;
    }

    $out = '<section class="surface home-section" aria-labelledby="w-' . (int)$widget['id'] . '-title">';
    $out .= '<div class="section-heading"><div><h2 id="w-' . (int)$widget['id'] . '-title" class="section-title">' . $title . '</h2></div></div>';
    $out .= '<div class="card-grid">';
    foreach ($articles as $a) {
        $articleTitleId = 'w-' . (int)$widget['id'] . '-article-' . (int)$a['id'] . '-title';
        $out .= '<article class="card" aria-labelledby="' . h($articleTitleId) . '">';
        $filename = presentationStoredImageFilename((string)($a['image_file'] ?? ''));
        $thumb = articleImageThumbDirectory() . $filename;
        if ($filename !== '' && !is_link($thumb) && is_file($thumb) && is_readable($thumb) && filesize($thumb) > 0) {
            $out .= '<a class="card__media" href="' . h(articlePublicPath($a)) . '">'
                   . '<img src="' . BASE_URL . '/uploads/articles/thumbs/' . rawurlencode($filename) . '" alt="' . h($a['title']) . '" loading="lazy">'
                   . '</a>';
        }
        $out .= '<div class="card__body"><h3 id="' . h($articleTitleId) . '" class="card__title"><a href="' . h(articlePublicPath($a)) . '">' . h($a['title']) . '</a></h3>';
        $createdAt = (string)($a['created_at'] ?? '');
        $articleText = (string)($a['perex'] ?? '') . ' ' . (string)($a['content'] ?? '');
        $out .= '<p class="meta-row meta-row--tight"><time datetime="' . h(str_replace(' ', 'T', $createdAt)) . '">'
            . h(formatCzechDate($createdAt)) . '</time> <span>'
            . h(articleReadingMeta($articleText, (int)($a['view_count'] ?? 0))) . '</span></p>';
        if (!empty($a['perex'])) {
            $out .= '<p class="card__excerpt">' . h(mb_substr(normalizePlainText($a['perex']), 0, 150)) . '</p>';
        }
        $out .= '</div></article>';
    }
    $out .= '</div></section>';
    return $out;
}

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $settings
 */
function renderWidget_latest_news(array $widget, array $settings, string $zone): string
{
    $count = widgetItemCount($settings);
    $pdo = db_connect();
    $stmt = $pdo->prepare(
        "SELECT id, title, slug, content, " . contentPublicationDateSql() . " AS created_at FROM cms_news
         WHERE " . newsPublicVisibilitySql() . "
         ORDER BY created_at DESC, id DESC LIMIT ?"
    );
    $stmt->execute([$count]);
    $items = $stmt->fetchAll();

    if (empty($items)) {
        return '';
    }

    $title = h($widget['title'] ?: 'Novinky');

    if ($zone === 'sidebar' || $zone === 'footer') {
        $out = widgetCardStart($widget);
        $out .= widgetCardTitle($widget, $title) . '<ul class="widget-list">';
        foreach ($items as $n) {
            $out .= '<li><a href="' . h(newsPublicPath($n)) . '">' . h(newsTitleCandidate((string)$n['title'], (string)$n['content'])) . '</a></li>';
        }
        $out .= '</ul></section>';
        return $out;
    }

    $out = '<section class="surface home-section" aria-labelledby="w-' . (int)$widget['id'] . '-title">';
    $out .= '<div class="section-heading"><div><h2 id="w-' . (int)$widget['id'] . '-title" class="section-title">' . $title . '</h2></div></div>';
    $out .= '<ul class="link-list">';
    foreach ($items as $n) {
        $out .= '<li class="link-list__item"><a class="link-list__title" href="' . h(newsPublicPath($n)) . '">' . h(newsTitleCandidate((string)$n['title'], (string)$n['content'])) . '</a> '
               . '<time class="meta-row" datetime="' . h(str_replace(' ', 'T', $n['created_at'])) . '">' . formatCzechDate($n['created_at']) . '</time></li>';
    }
    $out .= '</ul></section>';
    return $out;
}

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $settings
 */
function renderWidget_latest_downloads(array $widget, array $settings, string $zone): string
{
    $count = widgetItemCount($settings);
    $pdo = db_connect();
    $stmt = $pdo->prepare(
        "SELECT d.id, d.title, d.slug, d.download_type, d.excerpt, d.description, d.image_file,
                d.version_label, d.platform_label, d.release_date, d.filename, d.original_name, d.file_size,
                d.external_url, d.is_featured, d.download_count, d.external_click_count
         FROM cms_downloads d
         WHERE " . downloadPublicVisibilitySql('d') . "
         ORDER BY d.is_featured DESC, COALESCE(d.release_date, DATE(d.created_at)) DESC, d.created_at DESC, d.id DESC
         LIMIT ?"
    );
    $stmt->execute([$count]);
    $items = array_map(
        static fn (array $download): array => widgetNamedItem(hydratePublicDownloadPresentation($download), 'Položka ke stažení'),
        $stmt->fetchAll()
    );

    if ($items === []) {
        return '';
    }

    $title = h($widget['title'] ?: 'Ke stažení');

    if ($zone === 'sidebar' || $zone === 'footer') {
        $out = widgetCardStart($widget);
        $out .= widgetCardTitle($widget, $title) . '<ul class="widget-list">';
        foreach ($items as $download) {
            $meta = [];
            if ($download['release_date_label'] !== '') {
                $meta[] = $download['release_date_label'];
            }
            if ($download['platform_label'] !== '') {
                $meta[] = $download['platform_label'];
            }
            $out .= '<li><a href="' . h(downloadPublicPath($download)) . '">' . h(downloadLinkLabel($download)) . '</a>';
            if ($meta !== []) {
                $out .= '<br><small>' . h(widgetMetaText($meta)) . '</small>';
            }
            if ($download['availability_notice'] !== '') {
                $out .= '<br><small>' . h($download['availability_notice']) . '</small>';
            }
            $out .= '</li>';
        }
        $out .= '</ul></section>';
        return $out;
    }

    $out = '<section class="surface home-section" aria-labelledby="w-' . (int)$widget['id'] . '-title">';
    $out .= '<div class="section-heading"><div><h2 id="w-' . (int)$widget['id'] . '-title" class="section-title">' . $title . '</h2></div></div>';
    $out .= '<div class="card-grid card-grid--compact">';
    foreach ($items as $download) {
        $downloadTitleId = 'w-' . (int)$widget['id'] . '-download-' . (int)$download['id'] . '-title';
        $out .= '<article class="card" aria-labelledby="' . h($downloadTitleId) . '">';
        if (!empty($download['image_url'])) {
            $out .= '<a class="card__media" href="' . h(downloadPublicPath($download)) . '">'
                  . '<img src="' . h((string)$download['image_url']) . '" alt="' . h(downloadLinkLabel($download)) . '" loading="lazy">'
                  . '</a>';
        }
        $out .= '<div class="card__body">';
        $out .= '<h3 id="' . h($downloadTitleId) . '" class="card__title"><a href="' . h(downloadPublicPath($download)) . '">' . h(downloadLinkLabel($download)) . '</a></h3>';
        $meta = [(string)$download['download_type_label']];
        if ((int)$download['is_featured'] === 1) {
            $meta[] = 'Doporučené';
        }
        if ($download['release_date_label'] !== '') {
            $meta[] = $download['release_date_label'];
        }
        if ($download['platform_label'] !== '') {
            $meta[] = $download['platform_label'];
        }
        $out .= '<p class="meta-row meta-row--tight">' . h(widgetMetaText($meta)) . '</p>';
        if ($download['availability_notice'] !== '') {
            $out .= '<p>' . h($download['availability_notice']) . '</p>';
        }
        if ($download['excerpt_plain'] !== '') {
            $out .= '<p>' . h(mb_substr((string)$download['excerpt_plain'], 0, 150)) . '</p>';
        }
        $out .= '<p><a class="section-link" href="' . h(downloadPublicPath($download)) . '">Zobrazit položku' . widgetActionSuffix(downloadLinkLabel($download)) . ' <span aria-hidden="true">→</span></a></p>';
        $out .= '</div></article>';
    }
    $out .= '</div></section>';
    return $out;
}

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $settings
 */
function renderWidget_latest_faq(array $widget, array $settings, string $zone): string
{
    $count = widgetItemCount($settings);
    $pdo = db_connect();
    $stmt = $pdo->prepare(
        "SELECT f.id, f.question, f.slug, f.excerpt, f.answer, f.updated_at,
                f.category_id, COALESCE(c.name, '') AS category_name, COALESCE(c.slug, '') AS category_slug
         FROM cms_faqs f
         LEFT JOIN cms_faq_categories c ON c.id = f.category_id
         WHERE " . faqPublicVisibilitySql('f') . "
         ORDER BY f.updated_at DESC, f.created_at DESC, f.id DESC
         LIMIT ?"
    );
    $stmt->execute([$count]);
    $items = array_map(
        static fn (array $faq): array => widgetNamedItem(hydrateFaqPresentation($faq), 'Otázka', 'question'),
        $stmt->fetchAll()
    );

    if ($items === []) {
        return '';
    }

    $title = h($widget['title'] ?: 'Nejčastější dotazy');

    if ($zone === 'sidebar' || $zone === 'footer') {
        $out = widgetCardStart($widget);
        $out .= widgetCardTitle($widget, $title) . '<ul class="widget-list">';
        foreach ($items as $faq) {
            $out .= '<li><a href="' . h(faqPublicPath($faq)) . '">' . h($faq['question']) . '</a></li>';
        }
        $out .= '</ul></section>';
        return $out;
    }

    $out = '<section class="surface home-section" aria-labelledby="w-' . (int)$widget['id'] . '-title">';
    $out .= '<div class="section-heading"><div><h2 id="w-' . (int)$widget['id'] . '-title" class="section-title">' . $title . '</h2></div></div>';
    $out .= '<ul class="link-list">';
    foreach ($items as $faq) {
        $out .= '<li class="link-list__item">';
        $out .= '<a class="link-list__title" href="' . h(faqPublicPath($faq)) . '">' . h($faq['question']) . '</a>';
        if (!empty($faq['category_name'])) {
            $out .= '<p class="meta-row meta-row--tight"><a href="'
                . h(faqCategoryPath(['id' => (int)($faq['category_id'] ?? 0), 'slug' => (string)($faq['category_slug'] ?? '')]))
                . '">' . h((string)$faq['category_name']) . '</a></p>';
        }
        if (!empty($faq['excerpt'])) {
            $out .= '<p>' . h(mb_substr((string)$faq['excerpt'], 0, 170)) . '</p>';
        }
        $out .= '</li>';
    }
    $out .= '</ul></section>';
    return $out;
}

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $settings
 */
function renderWidget_latest_places(array $widget, array $settings, string $zone): string
{
    $count = widgetItemCount($settings);
    $pdo = db_connect();
    $stmt = $pdo->prepare(
        "SELECT *
         FROM cms_places
         WHERE " . placePublicVisibilitySql() . "
         ORDER BY name ASC
         LIMIT ?"
    );
    $stmt->execute([$count]);
    $places = array_map(
        static fn (array $place): array => widgetNamedItem(hydratePlacePresentation($place), 'Místo', 'name'),
        $stmt->fetchAll()
    );

    if ($places === []) {
        return '';
    }

    $title = h($widget['title'] ?: 'Zajímavá místa');

    if ($zone === 'sidebar' || $zone === 'footer') {
        $out = widgetCardStart($widget);
        $out .= widgetCardTitle($widget, $title) . '<ul class="widget-list">';
        foreach ($places as $place) {
            $out .= '<li><a href="' . h(placePublicPath($place)) . '">' . h($place['name']) . '</a>';
            if ($place['locality'] !== '') {
                $out .= '<br><small>' . h($place['locality']) . '</small>';
            }
            $out .= '</li>';
        }
        $out .= '</ul></section>';
        return $out;
    }

    $out = '<section class="surface home-section" aria-labelledby="w-' . (int)$widget['id'] . '-title">';
    $out .= '<div class="section-heading"><div><h2 id="w-' . (int)$widget['id'] . '-title" class="section-title">' . $title . '</h2></div></div>';
    $out .= '<div class="card-grid card-grid--compact">';
    foreach ($places as $place) {
        $placeTitleId = 'w-' . (int)$widget['id'] . '-place-' . (int)$place['id'] . '-title';
        $out .= '<article class="card" aria-labelledby="' . h($placeTitleId) . '">';
        if (!empty($place['image_url']) && placeStoredImagePath((string)$place['image_file']) !== '') {
            $out .= '<a class="card__media" href="' . h(placePublicPath($place)) . '">'
                  . '<img src="' . h((string)$place['image_url']) . '" alt="' . h((string)$place['name']) . '" loading="lazy">'
                  . '</a>';
        }
        $out .= '<div class="card__body">';
        $out .= '<h3 id="' . h($placeTitleId) . '" class="card__title"><a href="' . h(placePublicPath($place)) . '">' . h($place['name']) . '</a></h3>';
        $out .= '<p class="meta-row meta-row--tight"><span>' . h((string)$place['place_kind_label']) . '</span>';
        if ($place['locality'] !== '') {
            $out .= ' <span>' . h($place['locality']) . '</span>';
        }
        $out .= '</p>';
        if ($place['excerpt_plain'] !== '') {
            $out .= '<p>' . h(mb_substr((string)$place['excerpt_plain'], 0, 150)) . '</p>';
        }
        $out .= '<p><a class="section-link" href="' . h(placePublicPath($place)) . '">Zobrazit místo' . widgetActionSuffix($place['name']) . ' <span aria-hidden="true">→</span></a></p>';
        $out .= '</div></article>';
    }
    $out .= '</div></section>';
    return $out;
}

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $settings
 */
function renderWidget_latest_podcast_episodes(array $widget, array $settings, string $zone): string
{
    $count = widgetItemCount($settings);
    $showId = (int)($settings['show_id'] ?? 0);
    $pdo = db_connect();

    $where = "WHERE " . podcastEpisodePublicVisibilitySql('p', 's');
    $params = [];
    if ($showId > 0) {
        $where .= " AND p.show_id = ?";
        $params[] = $showId;
    }
    $params[] = $count;

    $stmt = $pdo->prepare(
        "SELECT p.*, s.slug AS show_slug, s.title AS show_title
         FROM cms_podcasts p
         INNER JOIN cms_podcast_shows s ON s.id = p.show_id
         {$where}
         ORDER BY " . contentPublicationDateSql('p') . " DESC, COALESCE(p.episode_num, 0) DESC, p.id DESC
         LIMIT ?"
    );
    $stmt->execute($params);
    $episodes = array_map(
        static fn (array $episode): array => widgetNamedItem(hydratePodcastEpisodePresentation($episode), 'Epizoda'),
        $stmt->fetchAll()
    );

    if ($episodes === []) {
        return '';
    }

    $title = h($widget['title'] ?: 'Nejnovější epizody');

    if ($zone === 'sidebar' || $zone === 'footer') {
        $out = widgetCardStart($widget);
        $out .= widgetCardTitle($widget, $title) . '<ul class="widget-list">';
        foreach ($episodes as $episode) {
            $out .= '<li><a href="' . h(podcastEpisodePublicPath($episode)) . '">' . h($episode['title']) . '</a>';
            $out .= '<br><small>' . h(widgetMetaText([(string)$episode['show_title'], formatCzechDate((string)$episode['display_date'])])) . '</small>';
            if ($episode['audio_unavailable']) {
                $out .= '<br><small>Nahrávka teď není dostupná.</small>';
            }
            $out .= '</li>';
        }
        $out .= '</ul></section>';
        return $out;
    }

    $out = '<section class="surface home-section" aria-labelledby="w-' . (int)$widget['id'] . '-title">';
    $out .= '<div class="section-heading"><div><h2 id="w-' . (int)$widget['id'] . '-title" class="section-title">' . $title . '</h2></div></div>';
    $out .= '<ul class="link-list">';
    foreach ($episodes as $episode) {
        $out .= '<li class="link-list__item">';
        $out .= '<a class="link-list__title" href="' . h(podcastEpisodePublicPath($episode)) . '">' . h($episode['title']) . '</a>';
        $out .= '<p class="meta-row meta-row--tight"><span>' . h((string)$episode['show_title']) . '</span> <time datetime="' . h(str_replace(' ', 'T', (string)$episode['display_date'])) . '">' . formatCzechDate((string)$episode['display_date']) . '</time></p>';
        if ($episode['audio_unavailable']) {
            $out .= '<p>Nahrávka teď není dostupná.</p>';
        }
        if ($episode['excerpt'] !== '') {
            $out .= '<p>' . h(mb_substr((string)$episode['excerpt'], 0, 170)) . '</p>';
        }
        $out .= '</li>';
    }
    $out .= '</ul></section>';
    return $out;
}

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $settings
 */
function renderWidget_poll(array $widget, array $settings, string $zone): string
{
    $pdo = db_connect();
    try {
        $stmt = $pdo->prepare(
            "SELECT id, question, slug
             FROM cms_polls
             WHERE " . pollPublicVisibilitySql('', 'active') . "
             ORDER BY COALESCE(start_date, created_at) DESC, id DESC
             LIMIT 1"
        );
        $stmt->execute();
        $poll = $stmt->fetch();
    } catch (\PDOException $e) {
        return '';
    }
    if (!$poll) {
        return '';
    }

    $title = h($widget['title'] ?: 'Aktuální anketa');
    $path = pollPublicPath($poll);
    $question = widgetItemLabel($poll['question'], 'Anketa', (int)$poll['id']);
    $action = 'Hlasovat' . widgetActionSuffix($question);

    if ($zone === 'sidebar' || $zone === 'footer') {
        return widgetCardStart($widget)
             . widgetCardTitle($widget, $title)
             . '<p><strong>' . h($question) . '</strong></p>'
             . '<p><a href="' . h($path) . '">' . $action . '</a></p></section>';
    }

    return '<section class="surface surface--accent home-section" aria-labelledby="w-' . (int)$widget['id'] . '-title">'
         . '<h2 id="w-' . (int)$widget['id'] . '-title" class="section-title">' . $title . '</h2>'
         . '<p><strong>' . h($question) . '</strong></p>'
         . '<div class="button-row button-row--start"><a class="button-primary" href="' . h($path) . '">' . $action . '</a></div>'
         . '</section>';
}

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $settings
 */
function renderWidget_newsletter(array $widget, array $settings, string $zone): string
{
    $title = h($widget['title'] ?: 'Zůstaňte v kontaktu');
    $ctaText = h(trim((string)($settings['cta_text'] ?? '')) ?: 'Přihlaste se k odběru a dostávejte nové články přímo e-mailem.');
    $ctaId = 'newsletter-widget-description-' . (int)($widget['id'] ?? 0);
    $ctaHtml = '<p id="' . h($ctaId) . '">' . $ctaText . '</p>'
        . '<div class="button-row button-row--start"><a class="button-primary" href="' . BASE_URL . '/subscribe.php" aria-describedby="' . h($ctaId) . '">Přihlásit k odběru</a></div>';

    if ($zone === 'sidebar' || $zone === 'footer') {
        return widgetCardStart($widget)
             . widgetCardTitle($widget, $title)
             . $ctaHtml
             . '</section>';
    }

    return '<section class="surface surface--accent home-section" aria-labelledby="w-' . (int)$widget['id'] . '-title">'
         . '<h2 id="w-' . (int)$widget['id'] . '-title" class="section-title">' . $title . '</h2>'
         . $ctaHtml
         . '</section>';
}

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $settings
 */
function renderWidget_board(array $widget, array $settings, string $zone): string
{
    $count = widgetItemCount($settings);
    $pdo = db_connect();
    $stmt = $pdo->prepare(
        "SELECT id, title, slug, created_at, posted_date FROM cms_board
         WHERE " . boardPublicVisibilitySql() . "
           AND (removal_date IS NULL OR removal_date >= CURDATE())
         ORDER BY is_pinned DESC, posted_date DESC, created_at DESC LIMIT ?"
    );
    $stmt->execute([$count]);
    $items = array_map(static fn (array $item): array => widgetNamedItem($item, 'Položka vývěsky'), $stmt->fetchAll());

    if (empty($items)) {
        return '';
    }

    $title = h($widget['title'] ?: boardModulePublicLabel());

    if ($zone === 'sidebar' || $zone === 'footer') {
        $out = widgetCardStart($widget);
        $out .= widgetCardTitle($widget, $title) . '<ul class="widget-list">';
        foreach ($items as $b) {
            $out .= '<li><a href="' . h(boardPublicPath($b)) . '">' . h($b['title']) . '</a></li>';
        }
        $out .= '</ul></section>';
        return $out;
    }

    $out = '<section class="surface home-section" aria-labelledby="w-' . (int)$widget['id'] . '-title">';
    $out .= '<div class="section-heading"><div><h2 id="w-' . (int)$widget['id'] . '-title" class="section-title">' . $title . '</h2></div></div>';
    $out .= '<ul class="link-list">';
    foreach ($items as $b) {
        $out .= '<li class="link-list__item"><a class="link-list__title" href="' . h(boardPublicPath($b)) . '">' . h($b['title']) . '</a></li>';
    }
    $out .= '</ul></section>';
    return $out;
}

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $settings
 */
function renderWidget_upcoming_events(array $widget, array $settings, string $zone): string
{
    $count = widgetItemCount($settings);
    $pdo = db_connect();
    $stmt = $pdo->prepare(
        "SELECT id, title, slug, event_kind, excerpt, description, location, event_date, event_end
         FROM cms_events
         WHERE " . eventPublicVisibilitySql() . "
           AND " . eventEffectiveEndSql() . " >= NOW()
         ORDER BY
           CASE WHEN event_date <= NOW() AND " . eventEffectiveEndSql() . " >= NOW() THEN 0 ELSE 1 END,
           event_date ASC
         LIMIT ?"
    );
    $stmt->execute([$count]);
    $items = array_map(
        static fn (array $event): array => widgetNamedItem(hydrateEventPresentation($event), 'Událost'),
        $stmt->fetchAll()
    );

    if (empty($items)) {
        return '';
    }

    $title = h($widget['title'] ?: 'Nadcházející události');

    if ($zone === 'sidebar' || $zone === 'footer') {
        $out = widgetCardStart($widget);
        $out .= widgetCardTitle($widget, $title) . '<ul class="widget-list">';
        foreach ($items as $e) {
            $out .= '<li><a href="' . h(eventPublicPath($e)) . '">' . h($e['title']) . '</a>'
                   . '<br><small>' . h($e['event_status_label']) . ' ' . formatCzechDate($e['event_date']) . '</small></li>';
        }
        $out .= '</ul></section>';
        return $out;
    }

    $out = '<section class="surface home-section" aria-labelledby="w-' . (int)$widget['id'] . '-title">';
    $out .= '<div class="section-heading"><div><h2 id="w-' . (int)$widget['id'] . '-title" class="section-title">' . $title . '</h2></div></div>';
    $out .= '<ul class="link-list">';
    foreach ($items as $e) {
        $out .= '<li class="link-list__item"><a class="link-list__title" href="' . h(eventPublicPath($e)) . '">' . h($e['title']) . '</a>'
               . '<p class="meta-row meta-row--tight"><span class="pill">' . h($e['event_status_label']) . '</span> <time datetime="' . h(str_replace(' ', 'T', $e['event_date'])) . '">' . formatCzechDate($e['event_date']) . '</time></p></li>';
    }
    $out .= '</ul></section>';
    return $out;
}

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $settings
 */
function renderWidget_custom_html(array $widget, array $settings, string $zone): string
{
    $content = $settings['content'] ?? '';
    if (trim($content) === '') {
        return '';
    }
    $title = h($widget['title'] ?: 'Vlastní blok');

    if ($zone === 'sidebar' || $zone === 'footer') {
        return widgetCardStart($widget)
             . widgetCardTitle($widget, $title)
             . '<div class="prose">' . renderContent($content) . '</div></section>';
    }

    return '<section class="surface home-section" aria-labelledby="w-' . (int)$widget['id'] . '-title">'
         . '<h2 id="w-' . (int)$widget['id'] . '-title" class="section-title">' . $title . '</h2>'
         . '<div class="prose">' . renderContent($content) . '</div></section>';
}

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $settings
 */
function renderWidget_search(array $widget, array $settings, string $zone): string
{
    $title = h($widget['title'] ?: 'Vyhledávání');
    $ctaText = h(trim((string)($settings['cta_text'] ?? '')) ?: 'Najděte články, novinky, stránky a další obsah napříč celým webem.');
    $widgetId = (int)($widget['id'] ?? 0);
    $inputId = 'widget-search-q-' . $widgetId;
    $legendId = 'widget-search-legend-' . $widgetId;
    $descriptionId = 'widget-search-description-' . $widgetId;
    $formHtml = '<form action="' . BASE_URL . '/search.php" method="get" class="widget-form-stack" role="search" aria-labelledby="' . h($legendId) . '">'
         . '<fieldset class="widget-form-fieldset">'
         . '<legend id="' . h($legendId) . '" class="sr-only">Vyhledávání na webu</legend>'
         . '<p id="' . h($descriptionId) . '">' . $ctaText . ' Zadejte 2 až 200 znaků.</p>'
         . '<div class="field">'
         . '<label for="' . h($inputId) . '">Hledaný výraz</label>'
         . '<input type="search" id="' . h($inputId) . '" name="q" class="form-control" required minlength="2" maxlength="200" placeholder="Hledat na webu…" aria-describedby="' . h($descriptionId) . '">'
         . '</div>'
         . '<div class="button-row button-row--start"><button type="submit" class="button-primary">Hledat</button></div>'
         . '</fieldset>'
         . '</form>';

    if ($zone === 'homepage') {
        return '<section class="surface home-section" aria-labelledby="w-' . (int)$widget['id'] . '-title">'
             . '<div class="section-heading"><div><h2 id="w-' . (int)$widget['id'] . '-title" class="section-title">' . $title . '</h2></div></div>'
             . $formHtml
             . '</section>';
    }

    return widgetCardStart($widget)
         . widgetCardTitle($widget, $title)
         . $formHtml
         . '</section>';
}

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $settings
 */
function renderWidget_visitor_stats(array $widget, array $settings, string $zone): string
{
    if (!isModuleEnabled('statistics') || getSetting('visitor_tracking_enabled', '0') !== '1') {
        return '';
    }

    $stats = getVisitorStats();
    $formatNumber = static fn (int $value): string => number_format($value, 0, ',', "\u{00a0}");
    $items = [
        'Online' => $formatNumber($stats['online']),
        'Dnes' => $formatNumber($stats['today']),
        'Měsíc' => $formatNumber($stats['month']),
        'Celkem' => $formatNumber($stats['total']),
    ];
    $title = h($widget['title'] ?: 'Statistiky návštěvnosti');
    $counterClass = 'visitor-counter ' . ($zone === 'footer' ? 'visitor-counter--footer' : 'visitor-counter--surface');
    $titleId = widgetHeadingId($widget);

    if ($zone === 'homepage') {
        $out = '<section class="surface home-section" aria-labelledby="' . h($titleId) . '">';
        $out .= '<div class="section-heading"><div><h2 id="' . h($titleId) . '" class="section-title">' . $title . '</h2></div></div>';
        $out .= '<ul class="' . h($counterClass) . '">';
    } else {
        $out = widgetCardStart($widget);
        $out .= widgetCardTitle($widget, $title);
        $out .= '<ul class="' . h($counterClass) . '">';
    }

    foreach ($items as $label => $value) {
        $out .= '<li class="visitor-counter__item">'
             . '<span class="visitor-counter__label">' . h($label) . ':</span> '
             . '<strong class="visitor-counter__value">' . $value . '</strong>'
             . '</li>';
    }

    return $out . '</ul></section>';
}

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $settings
 */
function renderWidget_social_links(array $widget, array $settings, string $zone): string
{
    $links = [];
    foreach (widgetSocialLinkDefinitions() as $settingKey => $label) {
        $url = normalizeWidgetExternalUrl((string)($settings[$settingKey] ?? ''));
        if ($url === '') {
            continue;
        }

        $links[] = [
            'label' => $label,
            'url' => $url,
        ];
    }

    if ($links === []) {
        return '';
    }

    $title = h($widget['title'] ?: 'Sociální sítě');
    $listHtml = '<ul class="widget-list">';
    foreach ($links as $link) {
        $listHtml .= '<li><a href="' . h($link['url']) . '" rel="noopener noreferrer" target="_blank">'
            . h($link['label'])
            . newWindowLinkSrOnlySuffix()
            . '</a></li>';
    }
    $listHtml .= '</ul>';

    if ($zone === 'homepage') {
        return '<section class="surface home-section" aria-labelledby="w-' . (int)$widget['id'] . '-title">'
            . '<div class="section-heading"><div><h2 id="w-' . (int)$widget['id'] . '-title" class="section-title">' . $title . '</h2></div></div>'
            . $listHtml
            . '</section>';
    }

    return widgetCardStart($widget)
        . widgetCardTitle($widget, $title)
        . $listHtml
        . '</section>';
}

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $settings
 */
function renderWidget_contact_info(array $widget, array $settings, string $zone): string
{
    ['email' => $email, 'siteName' => $siteName, 'form' => $form] = widgetContactDetails();
    if ($email === '' && $siteName === '' && !$form) {
        return '';
    }
    $title = h($widget['title'] ?: 'Kontakt');
    if ($zone === 'homepage') {
        $out = '<section class="surface home-section" aria-labelledby="w-' . (int)$widget['id'] . '-title">';
        $out .= '<h2 id="w-' . (int)$widget['id'] . '-title" class="section-title">' . $title . '</h2>';
    } else {
        $out = widgetCardStart($widget);
        $out .= widgetCardTitle($widget, $title);
    }
    if ($siteName !== '') {
        $out .= '<p><strong>' . h($siteName) . '</strong></p>';
    }
    if ($email !== '') {
        $address = str_replace('%40', '@', rawurlencode($email));
        $out .= '<p><a href="mailto:' . h($address) . '">' . h($email) . '</a></p>';
    }
    if ($form) {
        $out .= '<p><a href="' . BASE_URL . '/contact/index.php">Kontaktní formulář</a></p>';
    }
    $out .= '</section>';
    return $out;
}

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $settings
 */
function renderWidget_featured_article(array $widget, array $settings, string $zone): string
{
    $source = $settings['source'] ?? 'blog';
    $pdo = db_connect();
    $rawWidgetTitle = trim((string)($widget['title'] ?? ''));
    $useSourceSpecificTitle = $rawWidgetTitle === '' || $rawWidgetTitle === 'Doporučený obsah';

    if ($source === 'poll' && isModuleEnabled('polls')) {
        $pollWidget = $widget;
        if ($useSourceSpecificTitle) {
            $pollWidget['title'] = 'Aktuální anketa';
        }
        return renderWidget_poll($pollWidget, $settings, $zone);
    }

    if ($source === 'newsletter' && isModuleEnabled('newsletter')) {
        $newsletterWidget = $widget;
        if ($useSourceSpecificTitle) {
            $newsletterWidget['title'] = 'Zůstaňte v kontaktu';
        }
        return renderWidget_newsletter($newsletterWidget, $settings, $zone);
    }

    if ($source === 'board' && isModuleEnabled('board')) {
        $stmt = $pdo->prepare(
            "SELECT b.id, b.title, b.slug, b.board_type, b.posted_date, b.created_at, b.excerpt, b.description,
                    b.image_file, b.filename, b.original_name, b.file_size, b.contact_name, b.contact_phone, b.contact_email,
                    b.is_pinned, COALESCE(c.name, '') AS category_name
             FROM cms_board b
             LEFT JOIN cms_board_categories c ON c.id = b.category_id
             WHERE " . boardPublicVisibilitySql('b') . "
               AND (b.removal_date IS NULL OR b.removal_date >= CURDATE())
             ORDER BY b.is_pinned DESC, b.posted_date DESC, b.created_at DESC
             LIMIT 1"
        );
        $stmt->execute();
        $document = $stmt->fetch();
        if (!$document) {
            return '';
        }
        $document = widgetNamedItem(hydrateBoardPresentation($document), 'Položka vývěsky');
        $action = 'Zobrazit detail' . widgetActionSuffix($document['title']);
        $title = h($useSourceSpecificTitle ? 'Zvýrazněná položka' : $rawWidgetTitle);

        if ($zone === 'sidebar' || $zone === 'footer') {
            $out = widgetCardStart($widget);
            $out .= widgetCardTitle($widget, $title);
            $out .= '<p><a href="' . h(boardPublicPath($document)) . '"><strong>' . h($document['title']) . '</strong></a></p>';
            if ($document['excerpt_plain'] !== '') {
                $out .= '<p>' . h(mb_substr((string)$document['excerpt_plain'], 0, 160)) . '</p>';
            }
            $out .= '<p><a href="' . h(boardPublicPath($document)) . '">' . $action . '</a></p>';
            $out .= '</section>';
            return $out;
        }

        return '<section class="surface surface--accent home-section" aria-labelledby="w-' . (int)$widget['id'] . '-title">'
             . '<div class="section-heading"><div><h2 id="w-' . (int)$widget['id'] . '-title" class="section-title">' . $title . '</h2></div></div>'
             . '<p class="meta-row meta-row--tight"><span class="pill">' . h((string)$document['board_type_label']) . '</span>'
             . ($document['category_name'] !== '' ? ' <span>' . h((string)$document['category_name']) . '</span>' : '')
             . ' <time datetime="' . h((string)$document['posted_date']) . '">' . formatCzechDate((string)$document['posted_date']) . '</time></p>'
             . '<h3 class="card__title card__title--feature"><a href="' . h(boardPublicPath($document)) . '">' . h($document['title']) . '</a></h3>'
             . ($document['excerpt_plain'] !== '' ? '<p>' . h(mb_substr((string)$document['excerpt_plain'], 0, 200)) . '</p>' : '')
             . '<div class="button-row button-row--start"><a class="button-primary" href="' . h(boardPublicPath($document)) . '">' . $action . '</a></div>'
             . '</section>';
    }

    if ($source === 'blog' && isModuleEnabled('blog')) {
        $article = $pdo->query(
            "SELECT a.id, a.title, a.slug, a.perex, a.blog_id, b.slug AS blog_slug"
             . widgetPublicArticleFromSql() . "
             ORDER BY a.view_count DESC, " . contentPublicationDateSql('a') . " DESC, a.id DESC LIMIT 1"
        )->fetch();
        if (!$article) {
            return '';
        }
        $article['title'] = widgetItemLabel($article['title'], 'Článek', (int)$article['id']);
        $title = h($useSourceSpecificTitle ? 'Doporučený článek' : $rawWidgetTitle);
        if ($zone === 'sidebar' || $zone === 'footer') {
            return widgetCardStart($widget)
                 . widgetCardTitle($widget, $title)
                 . '<p><a href="' . h(articlePublicPath($article)) . '"><strong>' . h($article['title']) . '</strong></a></p>'
                 . '</section>';
        }
        return '<section class="surface surface--accent home-section" aria-labelledby="w-' . (int)$widget['id'] . '-title">'
             . '<div class="section-heading"><div><h2 id="w-' . (int)$widget['id'] . '-title" class="section-title">' . $title . '</h2></div></div>'
             . '<p><a href="' . h(articlePublicPath($article)) . '"><strong>' . h($article['title']) . '</strong></a></p>'
             . (!empty($article['perex']) ? '<p>' . h(mb_substr(normalizePlainText($article['perex']), 0, 200)) . '</p>' : '')
             . '<div class="button-row button-row--start"><a class="button-primary" href="' . h(articlePublicPath($article)) . '">Číst článek' . widgetActionSuffix($article['title']) . '</a></div>'
             . '</section>';
    }

    return '';
}

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $settings
 */
function renderWidget_gallery_preview(array $widget, array $settings, string $zone): string
{
    $albumId = (int)($settings['album_id'] ?? 0);
    $pdo = db_connect();
    $where = "WHERE " . galleryPhotoPublicVisibilitySql('p', 'a');
    $params = [];
    if ($albumId > 0) {
        $where .= " AND p.album_id = ?";
        $params[] = $albumId;
    }
    $params[] = 6;

    $stmt = $pdo->prepare(
        "SELECT p.id, p.album_id, p.filename, p.title, p.slug, p.alt_text, p.caption,
                a.name AS album_name, a.slug AS album_slug
         FROM cms_gallery_photos p
         INNER JOIN cms_gallery_albums a ON a.id = p.album_id
         {$where}
         ORDER BY p.id DESC
         LIMIT ?"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    if ($rows === []) {
        return '';
    }
    $albumLink = '';
    if ($albumId > 0) {
        $album = ['id' => $albumId, 'slug' => $rows[0]['album_slug']];
        $label = widgetItemLabel($rows[0]['album_name'], 'Album', $albumId);
        $albumLink = '<a href="' . h(galleryAlbumPublicPath($album)) . '">Zobrazit album: ' . h($label) . '</a> ';
    }
    $images = '';
    $unavailable = '';
    foreach ($rows as $row) {
        $photo = hydratePublicGalleryPhotoPresentation($row);
        if ($photo['thumb_url'] === '') {
            $unavailable .= renderContentUnavailableGalleryPhoto($photo);
            continue;
        }
        $images .= '<img class="widget-gallery-grid__image" src="' . h((string)$photo['thumb_url']) . '" alt="' . h((string)$photo['alt_text_resolved']) . '" loading="lazy">';
    }
    $title = h($widget['title'] ?: 'Galerie');
    $compact = $zone === 'sidebar' || $zone === 'footer';
    $grid = $images !== ''
        ? '<div class="widget-gallery-grid widget-gallery-grid--' . ($compact ? 'compact' : 'wide') . '">' . $images . '</div>'
        : '';
    if ($compact) {
        $out = widgetCardStart($widget);
        $out .= widgetCardTitle($widget, $title);
        $out .= $grid . $unavailable;
        $out .= '<p class="widget-gallery-link">' . $albumLink . '<a href="' . BASE_URL . '/gallery/index.php">Celá galerie</a></p>';
        $out .= '</section>';
        return $out;
    }

    $out = '<section class="surface home-section" aria-labelledby="w-' . (int)$widget['id'] . '-title">';
    $out .= '<div class="section-heading"><div><h2 id="w-' . (int)$widget['id'] . '-title" class="section-title">' . $title . '</h2></div></div>';
    $out .= $grid . $unavailable;
    $out .= '<div class="button-row button-row--start widget-gallery-actions">' . $albumLink . '<a class="button-secondary" href="' . BASE_URL . '/gallery/index.php">Celá galerie</a></div>';
    $out .= '</section>';
    return $out;
}

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $settings
 */
function renderWidget_selected_form(array $widget, array $settings, string $zone): string
{
    $formId = (int)($settings['form_id'] ?? 0);
    if ($formId <= 0) {
        return '';
    }

    $stmt = db_connect()->prepare(
        "SELECT id, title, slug, description
         FROM cms_forms
         WHERE id = ? AND is_active = 1
         LIMIT 1"
    );
    $stmt->execute([$formId]);
    $form = $stmt->fetch();
    if (!$form) {
        return '';
    }

    $rawWidgetTitle = trim((string)($widget['title'] ?? ''));
    $formTitle = widgetItemLabel($form['title'], 'Formulář', $formId);
    $title = h(($rawWidgetTitle !== '' && $rawWidgetTitle !== 'Vybraný formulář') ? $rawWidgetTitle : $formTitle);
    $description = normalizePlainText((string)($form['description'] ?? ''));
    $action = 'Vyplnit formulář' . widgetActionSuffix($formTitle);

    if ($zone === 'sidebar' || $zone === 'footer') {
        $out = widgetCardStart($widget);
        $out .= widgetCardTitle($widget, $title);
        if ($description !== '') {
            $out .= '<p>' . h(mb_substr($description, 0, 180)) . '</p>';
        }
        $out .= '<p><a href="' . h(formPublicPath($form)) . '">' . $action . '</a></p>';
        $out .= '</section>';
        return $out;
    }

    $out = '<section class="surface home-section" aria-labelledby="w-' . (int)$widget['id'] . '-title">';
    $out .= '<div class="section-heading"><div><h2 id="w-' . (int)$widget['id'] . '-title" class="section-title">' . $title . '</h2></div></div>';
    if ($description !== '') {
        $out .= '<div class="prose"><p>' . h(mb_substr($description, 0, 260)) . '</p></div>';
    }
    $out .= '<div class="button-row button-row--start"><a class="button-primary" href="' . h(formPublicPath($form)) . '">' . $action . '</a></div>';
    $out .= '</section>';
    return $out;
}
