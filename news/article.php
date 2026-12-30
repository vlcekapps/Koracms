<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
requireHttpMethods(['GET', 'HEAD']);

if (!isModuleEnabled('news')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$id = inputInt('get', 'id');
$slug = publicRouteSlug($_GET['slug'] ?? null);
$isPreview = array_key_exists('preview', $_GET);
$previewToken = is_string($_GET['preview'] ?? null) ? trim($_GET['preview']) : '';
if ($isPreview) {
    sendNoStoreNoIndexHeaders();
}

// Vadný slug nesmí přepnout na hledání podle ID, ani vadný náhled na veřejný detail.
$validTarget = array_key_exists('slug', $_GET) ? $slug !== '' : $id !== null;
$news = null;
if ($validTarget && (!$isPreview || isValidArticlePreviewToken($previewToken))) {
    $where = $slug !== '' ? 'n.slug = ?' : 'n.id = ?';
    $params = [$slug !== '' ? $slug : $id];
    if ($isPreview) {
        $where .= ' AND n.preview_token = ? AND n.deleted_at IS NULL';
        $params[] = $previewToken;
    } else {
        $where .= ' AND ' . newsPublicVisibilitySql('n');
    }

    $stmt = db_connect()->prepare(
        "SELECT n.id, n.title, n.slug, n.content, n.meta_title, n.meta_description, n.updated_at,
                " . contentPublicationDateSql('n') . " AS created_at,
                COALESCE(NULLIF(TRIM(u.nickname),''), NULLIF(TRIM(CONCAT_WS(' ',u.first_name,u.last_name)),'')) AS author_name,
                u.author_public_enabled, u.author_slug, u.role AS author_role
         FROM cms_news n
         LEFT JOIN cms_users u ON u.id = n.author_id AND u.is_confirmed = 1 AND u.role != 'public'
         WHERE {$where}
         LIMIT 1"
    );
    $stmt->execute($params);
    $news = $stmt->fetch() ?: null;
}

if (!$news || ($slug !== '' && publicRouteSlug($news['slug']) !== $slug)) {
    renderPublicNotFoundPage([
        'title' => 'Novinka nenalezena',
        'body_class' => 'page-news-not-found',
    ]);
}

$news['author_slug'] = publicRouteSlug($news['author_slug']);
if ($news['author_role'] !== null && normalizeUserRole($news['author_role']) === 'public') {
    $news['author_name'] = null;
}
$news = hydrateNewsPresentation($news);
if (!empty($news['author_public_path'])) {
    $news['author_name'] = $news['author_display_name'];
}
if ($news['updated_at'] !== null && $news['updated_at'] < $news['created_at']) {
    $news['updated_at'] = $news['created_at'];
}
$listingQuery = [];
if (!$isPreview) {
    $sameFilters = !isset($_GET['autor']);
    $author = publicRouteSlug($_GET['autor'] ?? null);
    if ($author !== '' && $author === $news['author_slug'] && $news['author_public_path'] !== '') {
        $listingQuery['autor'] = $author;
        $sameFilters = true;
    }
    if (isset($_GET['q'])) {
        $search = siteSearchInput($_GET['q'], true);
        if ($search['error'] !== '') {
            $sameFilters = false;
        } elseif ($search['query'] !== '') {
            $listingQuery['q'] = $search['query'];
        }
    }
    // Po vyřazení vadného nebo cizího filtru by stránka patřila jinému výpisu.
    $page = inputInt('get', 'strana') ?? 1;
    if ($sameFilters && $page > 1) {
        $listingQuery['strana'] = $page;
    }
}

if (!$isPreview && $slug === '' && $news['slug'] !== '') {
    $target = internalRedirectTarget(newsPublicPath($news, $listingQuery), BASE_URL . '/news/index.php');
    header('Location: ' . $target, true, 302);
    exit;
}

if (!$isPreview && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !isset($_SESSION['cms_user_id'])) {
    trackPageView('news', (int)$news['id']);
}

$siteName = getSetting('site_name', 'Kora CMS');
$metaTitleBase = $isPreview ? 'Náhled novinky' : ($news['meta_title'] !== '' ? $news['meta_title'] : $news['title']);
$metaDescription = $news['meta_description'] !== '' ? $news['meta_description'] : newsExcerpt((string)$news['content'], 180);

renderPublicPage([
    'title' => $metaTitleBase . ' – ' . $siteName,
    'meta' => $isPreview ? ['description' => 'Neveřejný náhled novinky.'] : [
        'title' => $metaTitleBase . ' – ' . $siteName,
        'description' => $metaDescription,
        'url' => newsPublicUrl($news),
        'type' => 'article',
        'published_time' => $news['created_at'],
        'modified_time' => $news['updated_at'],
    ],
    'view' => 'modules/news-article',
    'view_data' => [
        'news' => $news,
        'isPreview' => $isPreview,
        'listingQuery' => $listingQuery,
    ],
    'current_nav' => 'news',
    'body_class' => 'page-news-article',
    'page_kind' => 'detail',
    'admin_edit_url' => BASE_URL . '/admin/news_form.php?id=' . (int)$news['id'],
]);
