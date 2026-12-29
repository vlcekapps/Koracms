<?php

require_once __DIR__ . '/db.php';
checkMaintenanceMode();
requireHttpMethods(['GET', 'HEAD']);

$slug = is_string($_GET['slug'] ?? null) ? authorSlug($_GET['slug']) : '';
$pdo = db_connect();
$author = fetchPublicAuthorBySlug($pdo, $slug);

if (!$author) {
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
if (!isset($filterLabels[$contentType])) {
    $contentType = 'vse';
}
$blogEnabled = $contentCounts['articles_enabled'];
$newsOnly = $contentType === 'novinky' || (!$blogEnabled && $contentCounts['news_enabled']);
$perPage = max(1, (int)getSetting($newsOnly ? 'news_per_page' : 'blog_per_page', '10'));
$contentTotal = authorContentCountForType($contentCounts, $contentType);
$pagination = paginateArray($contentTotal, $perPage);
['totalPages' => $pages, 'page' => $page, 'offset' => $offset] = $pagination;
$authorContentItems = fetchPublicAuthorContent($pdo, (int)$author['id'], $contentType, $perPage, $offset);

$visibleBlogs = $blogEnabled ? getPublicBlogNavigationBlogs() : [];
$blogsById = array_column($visibleBlogs, null, 'id');
$backBlog = $visibleBlogs[0] ?? null;
foreach ($authorContentItems as $item) {
    $blogId = (int)($item['blog_id'] ?? 0);
    if ($item['content_type'] === 'article' && isset($blogsById[$blogId])) {
        $backBlog = $blogsById[$blogId];
        break;
    }
}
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
