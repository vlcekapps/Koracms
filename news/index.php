<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
requireHttpMethods(['GET', 'HEAD']);

if (!isModuleEnabled('news')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');
$perPage = max(1, min(100, (int)getSetting('news_per_page', '10')));
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$like = siteSearchLikePattern($q);
$authorSlug = authorSlug(is_string($_GET['autor'] ?? null) ? trim($_GET['autor']) : '');
$activeAuthor = $authorSlug !== '' ? fetchPublicAuthorBySlug($pdo, $authorSlug) : null;

$whereParts = [newsPublicVisibilitySql('n')];
$countParams = [];

if ($authorSlug !== '') {
    if ($activeAuthor) {
        $whereParts[] = 'n.author_id = ?';
        $countParams[] = (int)$activeAuthor['id'];
    } else {
        $whereParts[] = '1 = 0';
    }
}

if ($q !== '') {
    $whereParts[] = "(n.title LIKE ? ESCAPE '!' OR n.content LIKE ? ESCAPE '!')";
    $countParams[] = $like;
    $countParams[] = $like;
}

$whereSql = 'WHERE ' . implode(' AND ', $whereParts);
$pagination = paginate(
    $pdo,
    "SELECT COUNT(*) FROM cms_news n {$whereSql}",
    $countParams,
    $perPage
);
['totalPages' => $pages, 'page' => $page, 'offset' => $offset] = $pagination;

$stmt = $pdo->prepare(
    "SELECT n.id, n.title, n.slug, n.content, n.meta_title, n.meta_description, n.created_at, n.updated_at,
            COALESCE(NULLIF(TRIM(u.nickname),''), NULLIF(TRIM(CONCAT_WS(' ',u.first_name,u.last_name)),'')) AS author_name,
            u.author_public_enabled, u.author_slug, u.role AS author_role
     FROM cms_news n
     LEFT JOIN cms_users u ON u.id = n.author_id AND u.is_confirmed = 1 AND u.role != 'public'
     {$whereSql}
     ORDER BY n.created_at DESC, n.id DESC
     LIMIT ? OFFSET ?"
);
$stmt->execute(array_merge($countParams, [$perPage, $offset]));
$items = array_map(
    static fn (array $item): array => hydrateNewsPresentation($item),
    $stmt->fetchAll()
);

$pageTitleBase = $q !== '' ? 'Hledání v novinkách' : 'Novinky';
if ($activeAuthor) {
    $pageTitleBase = $q !== '' ? 'Hledání v novinkách autora' : 'Novinky autora';
}
$fullTitle = $pageTitleBase . ' – ' . $siteName;
$metaDescription = $activeAuthor
    ? 'Veřejné novinky autora ' . $activeAuthor['author_display_name'] . '.'
    : 'Přehled nejnovějších aktualit a krátkých zpráv.';
if ($q !== '') {
    $metaDescription = 'Výsledky hledání v novinkách pro dotaz „' . $q . '“.';
}
$queryBase = [];
if ($authorSlug !== '') {
    $queryBase['autor'] = $authorSlug;
}
if ($q !== '') {
    $queryBase['q'] = $q;
}
$detailQuery = $queryBase;
if ($page > 1) {
    $detailQuery['strana'] = $page;
}
$metaUrl = siteUrl(appendUrlQuery('/news/', $detailQuery));
$pagerBaseUrl = '?' . ($queryBase !== [] ? http_build_query($queryBase) . '&' : '');

renderPublicPage([
    'title' => $fullTitle,
    'meta' => [
        'title' => $fullTitle,
        'description' => $metaDescription,
        'url' => $metaUrl,
    ],
    'view' => 'modules/news-index',
    'view_data' => [
        'items' => $items,
        'detailQuery' => $detailQuery,
        'pages' => $pages,
        'page' => $page,
        'q' => $q,
        'activeAuthor' => $activeAuthor,
        'authorSlug' => $authorSlug,
        'pageHeading' => $activeAuthor ? 'Novinky autora ' . $activeAuthor['author_display_name'] : 'Novinky',
        'pager_base_url' => $pagerBaseUrl,
    ],
    'current_nav' => 'news',
    'body_class' => 'page-news-index',
    'page_kind' => 'listing',
]);
