<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
requireHttpMethods(['GET', 'HEAD']);

if (!isModuleEnabled('podcast')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');
$perPage = 12;
// Pořad na rozdíl od epizody nemá náhradní veřejnou adresu podle ID.
$showWhere = podcastShowPublicVisibilitySql('s') . " AND s.slug REGEXP '^[a-zA-Z0-9]+(-[a-zA-Z0-9]+)*$'";
$categoryStmt = $pdo->query(
    "SELECT DISTINCT TRIM(s.category) AS category
     FROM cms_podcast_shows s
     WHERE {$showWhere}
       AND TRIM(COALESCE(s.category, '')) <> ''
     ORDER BY category ASC"
);
$categoryValues = [];
foreach ($categoryStmt->fetchAll(PDO::FETCH_COLUMN) as $rawCategory) {
    $label = normalizePodcastCategoryFilter((string)$rawCategory);
    if ($label !== '') {
        $categoryValues[$label][] = (string)$rawCategory;
    }
}
$categories = array_map('strval', array_keys($categoryValues));
$query = normalizePodcastDiscoveryQuery(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');
$requestedCategory = normalizePodcastCategoryFilter(is_string($_GET['kategorie'] ?? null) ? $_GET['kategorie'] : '');
$categoryFilter = isset($categoryValues[$requestedCategory]) ? $requestedCategory : '';
$whereParts = [$showWhere];
$params = [];
if ($query !== '') {
    $whereParts[] = "(s.title LIKE ? ESCAPE '!' OR s.author LIKE ? ESCAPE '!'
        OR s.description LIKE ? ESCAPE '!' OR s.category LIKE ? ESCAPE '!')";
    $searchTerm = siteSearchLikePattern($query);
    array_push($params, $searchTerm, $searchTerm, $searchTerm, $searchTerm);
}
if ($categoryFilter !== '') {
    $values = $categoryValues[$categoryFilter];
    $whereParts[] = 'TRIM(s.category) IN (' . implode(',', array_fill(0, count($values), '?')) . ')';
    array_push($params, ...$values);
}
$whereSql = implode(' AND ', $whereParts);

$pagination = paginate(
    $pdo,
    "SELECT COUNT(*) FROM cms_podcast_shows s WHERE {$whereSql}",
    $params,
    $perPage
);
['totalPages' => $pages, 'page' => $page, 'offset' => $offset, 'total' => $totalShows] = $pagination;

$stmt = $pdo->prepare(
    "SELECT s.*,
            COUNT(e.id) AS episode_count,
            MAX(" . contentPublicationDateSql('e') . ") AS latest_episode_at
     FROM cms_podcast_shows s
     LEFT JOIN cms_podcasts e ON e.show_id = s.id
         AND " . podcastEpisodePublicVisibilitySql('e') . "
     WHERE {$whereSql}
     GROUP BY s.id
     ORDER BY latest_episode_at DESC, s.title ASC, s.id ASC
     LIMIT ? OFFSET ?"
);
$stmt->execute([...$params, $perPage, $offset]);
$shows = $stmt->fetchAll();
$shows = array_map(
    static fn (array $show): array => hydratePodcastShowPresentation($show),
    $shows
);
$pagerQuery = [];
if ($query !== '') {
    $pagerQuery['q'] = $query;
}
if ($categoryFilter !== '') {
    $pagerQuery['kategorie'] = $categoryFilter;
}
$pagerBase = $pagerQuery === [] ? '?' : '?' . http_build_query($pagerQuery) . '&';
$pagerHtml = renderPager($page, $pages, $pagerBase, 'Stránkování podcastů');

renderPublicPage([
    'title' => 'Podcasty – ' . $siteName,
    'meta' => [
        'title' => 'Podcasty – ' . $siteName,
        'url' => siteUrl('/podcast/index.php'),
    ],
    'view' => 'modules/podcast-index',
    'view_data' => [
        'shows' => $shows,
        'indexQuery' => $pagerQuery + ($page > 1 ? ['prehled' => $page] : []),
        'pagerHtml' => $pagerHtml,
        'resultCount' => $totalShows,
        'query' => $query,
        'categories' => $categories,
        'categoryFilter' => $categoryFilter,
        'categoryUnavailable' => $categoryFilter !== $requestedCategory,
    ],
    'current_nav' => 'podcast',
    'body_class' => 'page-podcast-index',
    'page_kind' => 'listing',
    'admin_edit_url' => BASE_URL . '/admin/podcast_shows.php',
]);
