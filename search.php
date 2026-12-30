<?php

require_once __DIR__ . '/db.php';
checkMaintenanceMode();

$siteName = getSetting('site_name', 'Kora CMS');
$searchData = publicSearchViewData();
$searchTitle = 'Vyhledávání';
if ($searchData['searchError'] !== '' || $searchData['typeError'] !== '') {
    $searchTitle .= ' – opravte zadání';
} elseif ($searchData['pagination']['totalPages'] > 1) {
    $searchTitle .= ' – strana ' . $searchData['pagination']['page'] . ' z ' . $searchData['pagination']['totalPages'];
}

renderPublicPage([
    'title' => $searchTitle . ' – ' . $siteName,
    'meta' => [
        'title' => $searchTitle . ' – ' . $siteName,
    ],
    'view' => 'search',
    'view_data' => $searchData,
    'body_class' => 'page-search',
    'page_kind' => 'utility',
]);

function searchLogSourceError(string $source, \Throwable $e, bool &$partial): void
{
    $partial = true;
    koraLog('warning', 'search source query failed', ['source' => $source, 'exception' => $e]);
}

/**
 * Pořadí zdrojů určuje pořadí výsledků. Každé řazení končí jedinečným klíčem.
 *
 * @return array<string, array{select:string, from:string|Closure, columns:string, order:string, fulltext?:bool, search?:Closure}>
 */
function publicSearchSources(): array
{
    $sources = [];
    if (isModuleEnabled('blog')) {
        $articleVisible = "a.deleted_at IS NULL AND a.status = 'published'
                   AND (a.publish_at IS NULL OR a.publish_at <= NOW())
                   AND (a.unpublish_at IS NULL OR a.unpublish_at > NOW())";
        $sources['blog'] = [
            'select' => "SELECT a.id, a.blog_id, a.title, a.slug, a.perex, " . contentPublicationDateSql('a') . " AS created_at, 'blog' AS type, b.slug AS blog_slug, b.name AS blog_name",
            'from' => "FROM cms_articles a INNER JOIN cms_blogs b ON b.id = a.blog_id
                 WHERE {$articleVisible}",
            'columns' => 'a.title, a.perex, a.content',
            'order' => 'created_at DESC, a.id DESC',
        ];
        $sources['blog_category'] = [
            'select' => "SELECT c.id, c.name AS title, c.slug, c.description AS perex,
                        'blog_category' AS type, b.slug AS blog_slug, b.name AS blog_name",
            'from' => "FROM cms_categories c INNER JOIN cms_blogs b ON b.id = c.blog_id
                 WHERE c.slug <> '' AND EXISTS (
                    SELECT 1 FROM cms_articles a
                    LEFT JOIN cms_categories child ON child.id = a.category_id AND child.blog_id = a.blog_id
                    WHERE a.blog_id = c.blog_id AND (a.category_id = c.id OR child.parent_id = c.id)
                      AND {$articleVisible}
                 )",
            'columns' => 'c.name, c.description',
            'order' => 'c.name, c.id DESC',
            'fulltext' => false,
        ];
        $sources['blog_tag'] = [
            'select' => "SELECT t.id, t.name AS title, t.slug, t.description AS perex,
                        'blog_tag' AS type, b.slug AS blog_slug, b.name AS blog_name",
            'from' => "FROM cms_tags t INNER JOIN cms_blogs b ON b.id = t.blog_id
                 WHERE t.slug <> '' AND EXISTS (
                    SELECT 1 FROM cms_article_tags at2 INNER JOIN cms_articles a ON a.id = at2.article_id
                    WHERE at2.tag_id = t.id AND a.blog_id = t.blog_id AND {$articleVisible}
                 )",
            'columns' => 't.name, t.description',
            'order' => 't.name, t.id DESC',
            'fulltext' => false,
        ];
        $sources['blog_series'] = [
            'select' => "SELECT s.id, s.title, s.slug, s.description AS perex,
                        'blog_series' AS type, b.slug AS blog_slug, b.name AS blog_name",
            'from' => "FROM cms_blog_series s INNER JOIN cms_blogs b ON b.id = s.blog_id
                 WHERE s.is_active = 1 AND s.slug <> '' AND EXISTS (
                    SELECT 1 FROM cms_blog_series_items si INNER JOIN cms_articles a ON a.id = si.article_id
                    WHERE si.series_id = s.id AND a.blog_id = s.blog_id AND {$articleVisible}
                 )",
            'columns' => 's.title, s.description',
            'order' => 's.title, s.id DESC',
            'fulltext' => false,
        ];
    }
    if (isModuleEnabled('news')) {
        $sources['news'] = [
            'select' => "SELECT id, title, slug, content AS perex, " . contentPublicationDateSql() . " AS created_at, 'news' AS type",
            'from' => "FROM cms_news WHERE " . newsPublicVisibilitySql(),
            'columns' => 'title, content',
            'order' => 'created_at DESC, id DESC',
        ];
    }
    $sources['page'] = [
        'select' => "SELECT p.id, p.title, '' AS perex, " . contentPublicationDateSql('p') . " AS created_at, 'page' AS type, p.slug, p.blog_id, b.slug AS blog_slug, b.name AS blog_name",
        'from' => "FROM cms_pages p LEFT JOIN cms_blogs b ON b.id = p.blog_id
             WHERE TRIM(p.slug) <> '' AND p.is_published = 1 AND p.status = 'published' AND p.deleted_at IS NULL
               AND (p.publish_at IS NULL OR p.publish_at <= NOW())
               AND (p.unpublish_at IS NULL OR p.unpublish_at > NOW())
               AND (p.blog_id IS NULL OR b.id IS NOT NULL)"
               . (isModuleEnabled('blog') ? '' : ' AND p.blog_id IS NULL'),
        'columns' => 'p.title, p.content',
        'order' => 'p.title, p.id DESC',
    ];
    if (isModuleEnabled('events')) {
        $sources['event'] = [
            'select' => "SELECT id, title, slug, COALESCE(NULLIF(excerpt, ''), description) AS perex, event_date AS created_at, 'event' AS type",
            'from' => "FROM cms_events WHERE " . eventPublicVisibilitySql(),
            'columns' => 'title, excerpt, description, program_note, location, organizer_name',
            'order' => 'event_date DESC, id DESC',
        ];
    }
    if (isModuleEnabled('podcast')) {
        $sources['podcast_show'] = [
            'select' => "SELECT id, title, slug, description AS perex,
                        COALESCE(updated_at, created_at) AS created_at, 'podcast_show' AS type",
            'from' => "FROM cms_podcast_shows
                 WHERE " . podcastShowPublicVisibilitySql(),
            'columns' => 'title, description, author, category',
            'order' => 'updated_at DESC, title ASC, id DESC',
            'fulltext' => false,
        ];
        $sources['podcast_episode'] = [
            'select' => "SELECT p.id, p.title, p.slug, p.description AS perex,
                        " . contentPublicationDateSql('p') . " AS created_at,
                        'podcast_episode' AS type, s.slug AS show_slug, s.title AS show_title",
            'from' => "FROM cms_podcasts p
                 INNER JOIN cms_podcast_shows s ON s.id = p.show_id
                 WHERE " . podcastEpisodePublicVisibilitySql('p', 's'),
            'columns' => 'p.title, p.description, p.transcript, s.title',
            'order' => 'created_at DESC, p.id DESC',
            'fulltext' => false,
        ];
    }
    if (isModuleEnabled('faq')) {
        $sources['faq'] = [
            'select' => "SELECT id, question AS title, slug, COALESCE(NULLIF(excerpt, ''), answer) AS perex,
                        COALESCE(updated_at, created_at) AS created_at, 'faq' AS type",
            'from' => "FROM cms_faqs WHERE " . faqPublicVisibilitySql(),
            'columns' => 'question, excerpt, answer',
            'order' => 'created_at DESC, id DESC',
        ];
    }
    if (isModuleEnabled('gallery')) {
        // Kontrola předků načítá strom alb. Patří až do dotazu vybraného zdroje.
        $sources['gallery_album'] = [
            'select' => "SELECT a.id, a.name AS title, a.slug,
                        COALESCE(NULLIF(a.description, ''), a.name) AS perex,
                        COALESCE(a.updated_at, a.created_at) AS created_at,
                        'gallery_album' AS type",
            'from' => static fn (): string => "FROM cms_gallery_albums a
                 WHERE " . galleryAlbumPublicVisibilitySql('a'),
            'columns' => 'a.name, a.slug, a.description',
            'order' => 'a.updated_at DESC, a.name ASC, a.id DESC',
            'fulltext' => false,
        ];
        $sources['gallery_photo'] = [
            'select' => "SELECT p.id, p.title, p.caption, p.alt_text, p.slug, a.name AS perex,
                        p.created_at, 'gallery_photo' AS type",
            'from' => static fn (): string => "FROM cms_gallery_photos p
                 INNER JOIN cms_gallery_albums a ON a.id = p.album_id
                 WHERE " . galleryPhotoPublicVisibilitySql('p', 'a'),
            'columns' => 'p.title, p.slug, a.name, p.caption, p.alt_text, p.description',
            'order' => 'p.created_at DESC, p.id DESC',
            'fulltext' => false,
        ];
    }
    if (isModuleEnabled('food')) {
        $sources['food_card'] = [
            'select' => "SELECT id, title, slug, COALESCE(NULLIF(description, ''), title) AS perex,
                        COALESCE(valid_from, updated_at, created_at) AS created_at, 'food_card' AS type",
            'from' => "FROM cms_food_cards WHERE " . foodCardPublicVisibilitySql(),
            'columns' => 'title, description, content',
            'search' => static fn (string $q): array => foodStructuredFilterExistsSql([], 'cms_food_cards', '', $q),
            'order' => 'COALESCE(valid_from, created_at) DESC, id DESC',
        ];
    }
    if (isModuleEnabled('recipes')) {
        $sources['recipe'] = [
            'select' => "SELECT r.id, r.title, r.slug, r.summary AS perex,
                        COALESCE(r.publish_at, r.updated_at, r.created_at) AS created_at, 'recipe' AS type",
            'from' => "FROM cms_recipes r
                 INNER JOIN cms_recipe_categories c ON c.id = r.category_id AND c.is_active = 1
                 WHERE " . recipePublicVisibilitySql('r'),
            'columns' => 'r.title, r.summary, r.notes',
            'search' => static fn (string $q): array => recipeSearchSql($q),
            'order' => 'COALESCE(r.publish_at, r.created_at) DESC, r.id DESC',
        ];
    }
    if (isModuleEnabled('board')) {
        $sources['board'] = [
            'select' => "SELECT id, title, slug, COALESCE(NULLIF(excerpt, ''), description) AS perex,
                        posted_date AS created_at, 'board' AS type",
            'from' => "FROM cms_board WHERE " . boardPublicVisibilitySql(),
            'columns' => 'title, excerpt, description',
            'order' => 'posted_date DESC, id DESC',
        ];
    }
    if (isModuleEnabled('downloads')) {
        $sources['download'] = [
            'select' => "SELECT id, title, slug, COALESCE(NULLIF(excerpt, ''), description) AS perex,
                        COALESCE(release_date, created_at) AS created_at, 'download' AS type",
            'from' => "FROM cms_downloads WHERE " . downloadPublicVisibilitySql(),
            'columns' => 'title, excerpt, description',
            'order' => 'is_featured DESC, COALESCE(release_date, created_at) DESC, id DESC',
        ];
    }
    if (isModuleEnabled('appmarket')) {
        $sources['appmarket_app'] = [
            'select' => "SELECT a.id, a.name AS title, a.slug, a.short_description AS perex,
                        COALESCE(a.published_at, a.updated_at, a.created_at) AS created_at,
                        'appmarket_app' AS type",
            'from' => "FROM cms_appmarket_apps a
                 WHERE " . appmarketAppPublicVisibilitySql('a') . "
                   AND EXISTS (
                       SELECT 1
                       FROM cms_appmarket_releases r
                       WHERE r.app_id = a.id
                         AND " . appmarketReleasePublicVisibilitySql('r') . "
                   )",
            'columns' => 'a.name, a.short_description, a.description, a.package_id',
            'fulltext' => false,
            'order' => 'a.is_featured DESC, a.sort_order, a.name, a.id DESC',
        ];
    }
    if (isModuleEnabled('places')) {
        $sources['place'] = [
            'select' => "SELECT id, name AS title, slug, COALESCE(NULLIF(excerpt, ''), description) AS perex,
                         created_at, 'place' AS type",
            'from' => "FROM cms_places WHERE " . placePublicVisibilitySql(),
            'columns' => 'name, excerpt, description',
            'order' => 'name ASC, id DESC',
        ];
    }
    if (isModuleEnabled('polls')) {
        $sources['poll'] = [
            'select' => "SELECT id, question AS title, slug, COALESCE(NULLIF(description, ''), question) AS perex,
                        COALESCE(updated_at, created_at) AS created_at, 'poll' AS type",
            'from' => "FROM cms_polls WHERE " . pollPublicVisibilitySql(),
            'columns' => 'question, description',
            'order' => 'COALESCE(start_date, created_at) DESC, id DESC',
        ];
    }
    if (isModuleEnabled('reservations')) {
        $sources['reservation_resource'] = [
            'select' => "SELECT r.id, r.name AS title, r.slug,
                        COALESCE(NULLIF(r.description, ''), r.name) AS perex,
                        'reservation_resource' AS type",
            'from' => "FROM cms_res_resources r
                 LEFT JOIN cms_res_categories c ON c.id = r.category_id
                 WHERE r.is_active = 1",
            'columns' => 'r.name, r.slug, r.description, c.name',
            'order' => 'r.name, r.id DESC',
            'fulltext' => false,
        ];
    }
    return $sources;
}

/**
 * @param array<string, mixed> $result
 */
function resultUrl(array $result): string
{
    $baseUrl = BASE_URL;
    return match($result['type']) {
        'blog' => articlePublicPath($result),
        'blog_category' => blogCategoryPath([], $result),
        'blog_tag' => blogTagPath([], $result),
        'blog_series' => blogSeriesPath([], $result),
        'news' => newsPublicPath($result),
        'page' => pagePublicPath($result),
        'event' => eventPublicPath($result),
        'podcast_show' => podcastShowPublicPath($result),
        'podcast_episode' => podcastEpisodePublicPath($result),
        'faq' => faqPublicPath($result),
        'food_card' => foodCardPublicPath($result),
        'recipe' => recipePublicPath($result),
        'gallery_album' => galleryAlbumPublicPath($result),
        'gallery_photo' => galleryPhotoPublicPath($result),
        'download' => downloadPublicPath($result),
        'appmarket_app' => appmarketAppPath($result),
        'place' => placePublicPath($result),
        'board' => boardPublicPath($result),
        'poll' => pollPublicPath($result),
        'reservation_resource' => reservationResourcePublicPath($result),
        default => $baseUrl . '/',
    };
}

function typeLabel(string $type): string
{
    static $labels = null;
    if ($labels === null) {
        $labels = ['page' => 'Stránka'];
        foreach (moduleSearchResultTypeLabels() as $typeLabels) {
            $labels += $typeLabels;
        }
    }

    return $labels[$type] ?? '';
}

/**
 * @param array{select:string, from:string|Closure, columns:string, order:string, fulltext?:bool, search?:Closure} $source
 * @return array{count:int, sql:string, params:list<string>}
 */
function publicSearchPlan(PDO $pdo, array $source, string $query): array
{
    $columns = $source['columns'];
    $from = $source['from'] instanceof Closure ? $source['from']() : $source['from'];
    $select = $source['select'];
    $order = $source['order'];
    // Samotný FULLTEXT na rodiči by vynechal shody v položkách nebo surovinách.
    $search = isset($source['search']) ? $source['search']($query) : null;

    // Rozhodnutí mezi FULLTEXT a LIKE platí pro celý zdroj, ne jen pro jednu stranu.
    if (($source['fulltext'] ?? true) && mb_strlen($query) >= 3 && strpbrk($query, '%_!\\') === false) {
        $match = "MATCH({$columns}) AGAINST(? IN NATURAL LANGUAGE MODE)";
        $where = $search === null ? "{$from} AND {$match}" : "{$from} AND ({$match} OR {$search['sql']})";
        $params = array_merge([$query], $search['params'] ?? []);
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) {$where}");
            $stmt->execute($params);
            $count = (int)$stmt->fetchColumn();
            if ($count > 0) {
                return [
                    'count' => $count,
                    'sql' => "{$select} {$where} ORDER BY {$match} DESC, {$order}",
                    'params' => array_merge($params, [$query]),
                ];
            }
        } catch (PDOException $e) {
            // Instalace bez odpovídajícího FULLTEXT indexu používají LIKE.
        }
    }

    if ($search !== null) {
        $params = $search['params'];
        $where = $from . ' AND ' . $search['sql'];
    } else {
        $conditions = array_map(static fn (string $column): string => trim($column) . " LIKE ? ESCAPE '!'", explode(',', $columns));
        $params = array_fill(0, count($conditions), siteSearchLikePattern($query));
        $where = $from . ' AND (' . implode(' OR ', $conditions) . ')';
    }
    $stmt = $pdo->prepare("SELECT COUNT(*) {$where}");
    $stmt->execute($params);
    return [
        'count' => (int)$stmt->fetchColumn(),
        'sql' => "{$select} {$where} ORDER BY {$order}",
        'params' => $params,
    ];
}

/** @return array<string, mixed> */
function publicSearchViewData(): array
{
    $searchInput = array_key_exists('q', $_GET) ? siteSearchInput($_GET['q']) : ['query' => '', 'error' => ''];
    $q = $searchInput['query'];
    $sources = publicSearchSources();
    $searchTypes = [];
    foreach (array_keys($sources) as $type) {
        $searchTypes[$type] = typeLabel($type);
    }

    $searchType = $_GET['type'] ?? 'all';
    $typeError = '';
    if (!is_string($searchType) || ($searchType !== 'all' && !isset($sources[$searchType]))) {
        $typeError = 'Tento typ obsahu není dostupný. Vyberte jiný typ nebo všechny typy.';
        $searchType = 'all';
    }

    $searchPartial = false;
    $results = [];
    $total = 0;
    $plans = [];
    if ($q !== '' && $searchInput['error'] === '' && $typeError === '') {
        rateLimit('search', 30, 60);
        $pdo = db_connect();
        foreach ($sources as $type => $source) {
            if ($searchType !== 'all' && $searchType !== $type) {
                continue;
            }
            try {
                $plan = publicSearchPlan($pdo, $source, $q);
                if ($plan['count'] > 0) {
                    $plans[$type] = $plan;
                    $total += $plan['count'];
                }
            } catch (PDOException $e) {
                searchLogSourceError($type, $e, $searchPartial);
            }
        }
    }

    $pagination = paginateArray($total, 10, inputInt('get', 'strana') ?? 1);
    $offset = $pagination['offset'];
    $remaining = $pagination['perPage'];
    // Načteme jen průnik stránky s jednotlivými zdroji, včetně stránky přes hranici dvou typů.
    foreach ($plans as $type => $plan) {
        if ($offset >= $plan['count']) {
            $offset -= $plan['count'];
            continue;
        }
        $limit = min($remaining, $plan['count'] - $offset);
        try {
            $stmt = db_connect()->prepare($plan['sql'] . " LIMIT {$limit} OFFSET {$offset}");
            $stmt->execute($plan['params']);
            $rows = $stmt->fetchAll();
            if (count($rows) !== $limit) {
                $searchPartial = true;
            }
            foreach ($rows as $row) {
                if ($type === 'gallery_photo') {
                    $row['title'] = galleryPhotoLabel($row);
                } elseif ($type === 'news') {
                    $row['title'] = newsTitleCandidate((string)$row['title'], (string)$row['perex']);
                }
                $results[] = $row;
            }
        } catch (PDOException $e) {
            searchLogSourceError($type, $e, $searchPartial);
        }
        $offset = 0;
        $remaining -= $limit;
        if ($remaining === 0) {
            break;
        }
    }

    $url = BASE_URL . '/search.php?' . http_build_query(['q' => $q], '', '&', PHP_QUERY_RFC3986);
    return [
        'q' => $q,
        'searchError' => $searchInput['error'],
        'searchTypes' => $searchTypes,
        'searchType' => $searchType,
        'typeError' => $typeError,
        'searchPartial' => $searchPartial,
        'results' => $results,
        'pagination' => $pagination,
        'pagerBaseUrl' => $url . ($searchType !== 'all' ? '&type=' . rawurlencode($searchType) : '') . '&',
        'allTypesUrl' => $url . '#search-results-title',
        'resultCountLabel' => match (true) {
            $total === 1 => '1 výsledek',
            $total >= 2 && $total <= 4 => $total . ' výsledky',
            default => $total . ' výsledků',
        },
    ];
}
