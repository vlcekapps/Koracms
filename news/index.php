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
// Modulový filtr na rozdíl od hledání napříč webem přijímá i jeden znak (např. „0“).
$search = siteSearchInput($_GET['q'] ?? '', true);
$q = $search['query'];
$searchError = $search['error'];
$authorSlug = authorSlug(publicRouteSlug($_GET['autor'] ?? null));
$activeAuthor = $authorSlug !== '' ? fetchPublicAuthorBySlug($pdo, $authorSlug) : null;
if ($activeAuthor && ($activeAuthor['author_public_path'] === '' || publicRouteSlug($activeAuthor['author_slug']) !== $authorSlug)) {
    $activeAuthor = null;
}
$authorUnavailable = array_key_exists('autor', $_GET) && !$activeAuthor;

$whereParts = [newsPublicVisibilitySql('n')];
$countParams = [];

if ($authorUnavailable || $searchError !== '') {
    sendNoStoreNoIndexHeaders();
    $whereParts[] = '1 = 0';
} elseif ($activeAuthor) {
    $whereParts[] = 'n.author_id = ?';
    $countParams[] = (int)$activeAuthor['id'];
}

if ($q !== '' && $searchError === '') {
    $like = siteSearchLikePattern($q);
    $whereParts[] = "(n.title LIKE ? ESCAPE '!' OR n.content LIKE ? ESCAPE '!')";
    $countParams[] = $like;
    $countParams[] = $like;
}

$whereSql = 'WHERE ' . implode(' AND ', $whereParts);
$count = $pdo->prepare("SELECT COUNT(*) FROM cms_news n {$whereSql}");
$count->execute($countParams);
$pagination = paginateArray((int)$count->fetchColumn(), $perPage, inputInt('get', 'strana') ?? 1);
['totalPages' => $pages, 'page' => $page, 'offset' => $offset] = $pagination;

// Do průchodu cronu odpovídá datum vydání pozdějšímu z časů založení a publikace.
$stmt = $pdo->prepare(
    "SELECT n.id, n.title, n.slug, n.content, n.meta_title, n.meta_description, n.updated_at,
            " . contentPublicationDateSql('n') . " AS created_at,
            COALESCE(NULLIF(TRIM(u.nickname),''), NULLIF(TRIM(CONCAT_WS(' ',u.first_name,u.last_name)),'')) AS author_name,
            u.author_public_enabled, u.author_slug, u.role AS author_role
     FROM cms_news n
     LEFT JOIN cms_users u ON u.id = n.author_id AND u.is_confirmed = 1 AND u.role != 'public'
     {$whereSql}
     ORDER BY created_at DESC, n.id DESC
     LIMIT ? OFFSET ?"
);
$stmt->execute(array_merge($countParams, [$perPage, $offset]));
$items = [];
foreach ($stmt->fetchAll() as $item) {
    $item['author_slug'] = publicRouteSlug($item['author_slug']);
    if (normalizeUserRole($item['author_role']) === 'public') {
        $item['author_name'] = null;
    }
    $items[] = hydrateNewsPresentation($item);
}

$pageHeading = $activeAuthor ? 'Novinky autora ' . $activeAuthor['author_display_name'] : 'Novinky';
$pageTitleBase = $pageHeading;
$metaDescription = $activeAuthor
    ? 'Veřejné novinky autora ' . $activeAuthor['author_display_name'] . '.'
    : 'Přehled nejnovějších aktualit a krátkých zpráv.';
if ($authorUnavailable) {
    $pageTitleBase = 'Nedostupný autor – Novinky';
    $metaDescription = 'Zvolený autor není veřejně dostupný.';
} elseif ($searchError !== '') {
    $pageTitleBase = 'Chyba hledání – ' . $pageHeading;
    $metaDescription = $searchError;
} elseif ($q !== '') {
    $pageTitleBase = 'Hledání „' . $q . '“ – ' . $pageHeading;
    $metaDescription = $pageHeading . ': výsledky hledání pro dotaz „' . $q . '“.';
}
$queryBase = [];
if ($activeAuthor) {
    $queryBase['autor'] = $authorSlug;
}
if ($q !== '' && $searchError === '') {
    $queryBase['q'] = $q;
}
$detailQuery = $queryBase;
if ($page > 1) {
    $detailQuery['strana'] = $page;
    $pageTitleBase .= ' – strana ' . $page . ' z ' . $pages;
}
$fullTitle = $pageTitleBase . ' – ' . $siteName;
$metaUrl = $authorUnavailable || $searchError !== '' ? '' : siteUrl(appendUrlQuery('/news/', $detailQuery));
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
        'searchError' => $searchError,
        'activeAuthor' => $activeAuthor,
        'authorSlug' => $authorSlug,
        'authorUnavailable' => $authorUnavailable,
        'pageHeading' => $pageHeading,
        'pager_base_url' => $pagerBaseUrl,
    ],
    'current_nav' => 'news',
    'body_class' => 'page-news-index',
    'page_kind' => 'listing',
]);
