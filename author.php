<?php

require_once __DIR__ . '/db.php';
checkMaintenanceMode();
requireHttpMethods(['GET', 'HEAD']);

$slug = publicRouteSlug($_GET['slug'] ?? null);
$pdo = db_connect();
$author = fetchPublicAuthorBySlug($pdo, $slug);

if (!$author || $author['author_public_path'] === '') {
    renderPublicNotFoundPage([
        'title' => 'Autor nenalezen',
        'meta' => [
            'url' => BASE_URL . '/author/' . rawurlencode($slug),
        ],
        'body_class' => 'page-author-not-found',
    ]);
}

$contentType = normalizeAuthorContentType(is_string($_GET['typ'] ?? null) ? $_GET['typ'] : '');
$contentCounts = fetchPublicAuthorContentCounts($pdo, (int)$author['id']);
$contentFilterOptions = authorContentFilterOptions($contentCounts);
$filterLabels = array_column($contentFilterOptions, 'label', 'type');
$requestedPage = inputInt('get', 'strana') ?? 1;
$requestedType = $_GET['typ'] ?? 'vse';
if (!isset($filterLabels[$contentType]) || !is_string($requestedType) || slugify($requestedType) !== $contentType) {
    $contentType = 'vse';
    $requestedPage = 1;
}
$blogEnabled = $contentCounts['articles_enabled'];
$newsOnly = $contentType === 'novinky' || (!$blogEnabled && $contentCounts['news_enabled']);
$perPage = max(1, min(100, (int)getSetting($newsOnly ? 'news_per_page' : 'blog_per_page', '10')));
$contentTotal = authorContentCountForType($contentCounts, $contentType);
$pagination = paginateArray($contentTotal, $perPage, $requestedPage);
['totalPages' => $pages, 'page' => $page, 'offset' => $offset] = $pagination;
$authorContentItems = fetchPublicAuthorContent($pdo, (int)$author['id'], $contentType, $perPage, $offset);

$visibleBlogs = $blogEnabled ? getPublicBlogNavigationBlogs() : [];
$blogsById = array_column($visibleBlogs, null, 'id');
$backBlog = null;
// Číslo smíšené stránky neodpovídá stránce ve výpisu novinek autora.
$newsQuery = ['autor' => $slug];
if ($newsOnly && $page > 1) {
    $newsQuery['strana'] = $page;
}
foreach ($authorContentItems as $index => $item) {
    if ($item['content_type'] === 'news') {
        $authorContentItems[$index]['public_path'] = appendUrlQuery($item['public_path'], $newsQuery);
    } elseif ($item['content_type'] === 'article' && $backBlog === null) {
        $backBlog = $blogsById[(int)($item['blog_id'] ?? 0)] ?? null;
    }
}
$backBlog ??= $visibleBlogs[0] ?? null;
$filterQuery = $contentType === 'vse' ? [] : ['typ' => $contentType];
$pageQuery = $filterQuery;
$pageTitle = (string)$author['author_display_name'];
if ($contentType !== 'vse') {
    $pageTitle .= ' – ' . $filterLabels[$contentType];
}
if ($page > 1) {
    $pageQuery['strana'] = $page;
    $pageTitle .= ' – strana ' . $page . ' z ' . $pages;
}
$siteName = getSetting('site_name', 'Kora CMS');
$metaImage = '';
if (!empty($author['author_avatar'])) {
    $metaImage = siteUrl('/uploads/authors/' . rawurlencode((string)$author['author_avatar']));
}

renderPublicPage([
    'title' => $pageTitle . ' – ' . $siteName,
    'meta' => [
        'title' => $pageTitle . ' – ' . $siteName,
        'description' => normalizePlainText((string)($author['author_bio'] ?? '')),
        'image' => $metaImage,
        'url' => appendUrlQuery(authorPublicUrl($author), $pageQuery),
        'type' => 'profile',
    ],
    'view' => 'account/author',
    'view_data' => [
        'author' => $author,
        'contentItems' => $authorContentItems,
        'contentCounts' => $contentCounts,
        'contentType' => $contentType,
        'contentFilterOptions' => $contentFilterOptions,
        'pages' => $pages,
        'page' => $page,
        'pagerBaseUrl' => authorPublicPath($author) . '?' . ($filterQuery ? http_build_query($filterQuery) . '&' : ''),
        'blogEnabled' => $blogEnabled,
        'backBlogPath' => $backBlog ? blogIndexPath($backBlog) : '',
        'backBlogLabel' => $backBlog ? 'Přejít na blog: ' . $backBlog['name'] : '',
    ],
    'body_class' => 'page-author',
    'page_kind' => 'detail',
]);
