<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
requireHttpMethods(['GET', 'HEAD']);

if (!isModuleEnabled('news')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$id = inputInt('get', 'id');
$slug = newsSlug(is_string($_GET['slug'] ?? null) ? trim($_GET['slug']) : '');
if ($id === null && $slug === '') {
    header('Location: ' . BASE_URL . '/news/index.php');
    exit;
}

$pdo = db_connect();

$previewInput = $_GET['preview'] ?? '';
$previewToken = is_string($previewInput) ? trim($previewInput) : '__invalid_preview_token__';
if ($previewToken !== '') {
    sendNoStoreNoIndexHeaders();
    if (!isValidArticlePreviewToken($previewToken)) {
        $previewToken = '__invalid_preview_token__';
    }
    if ($slug !== '') {
        $stmt = $pdo->prepare(
            "SELECT n.id, n.title, n.slug, n.content, n.meta_title, n.meta_description, n.created_at, n.updated_at,
                    COALESCE(NULLIF(TRIM(u.nickname),''), NULLIF(TRIM(CONCAT_WS(' ',u.first_name,u.last_name)),'')) AS author_name,
                    u.author_public_enabled, u.author_slug, u.role AS author_role
             FROM cms_news n
             LEFT JOIN cms_users u ON u.id = n.author_id AND u.is_confirmed = 1 AND u.role != 'public'
             WHERE n.slug = ? AND n.preview_token = ? AND n.deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute([$slug, $previewToken]);
    } else {
        $stmt = $pdo->prepare(
            "SELECT n.id, n.title, n.slug, n.content, n.meta_title, n.meta_description, n.created_at, n.updated_at,
                    COALESCE(NULLIF(TRIM(u.nickname),''), NULLIF(TRIM(CONCAT_WS(' ',u.first_name,u.last_name)),'')) AS author_name,
                    u.author_public_enabled, u.author_slug, u.role AS author_role
             FROM cms_news n
             LEFT JOIN cms_users u ON u.id = n.author_id AND u.is_confirmed = 1 AND u.role != 'public'
             WHERE n.id = ? AND n.preview_token = ? AND n.deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute([$id, $previewToken]);
    }
} else {
    if ($slug !== '') {
        $stmt = $pdo->prepare(
            "SELECT n.id, n.title, n.slug, n.content, n.meta_title, n.meta_description, n.created_at, n.updated_at,
                    COALESCE(NULLIF(TRIM(u.nickname),''), NULLIF(TRIM(CONCAT_WS(' ',u.first_name,u.last_name)),'')) AS author_name,
                    u.author_public_enabled, u.author_slug, u.role AS author_role
             FROM cms_news n
             LEFT JOIN cms_users u ON u.id = n.author_id AND u.is_confirmed = 1 AND u.role != 'public'
             WHERE n.slug = ? AND " . newsPublicVisibilitySql('n') . "
             LIMIT 1"
        );
        $stmt->execute([$slug]);
    } else {
        $stmt = $pdo->prepare(
            "SELECT n.id, n.title, n.slug, n.content, n.meta_title, n.meta_description, n.created_at, n.updated_at,
                    COALESCE(NULLIF(TRIM(u.nickname),''), NULLIF(TRIM(CONCAT_WS(' ',u.first_name,u.last_name)),'')) AS author_name,
                    u.author_public_enabled, u.author_slug, u.role AS author_role
             FROM cms_news n
             LEFT JOIN cms_users u ON u.id = n.author_id AND u.is_confirmed = 1 AND u.role != 'public'
             WHERE n.id = ? AND " . newsPublicVisibilitySql('n') . "
             LIMIT 1"
        );
        $stmt->execute([$id]);
    }
}

$news = $stmt->fetch() ?: null;
if (!$news) {
    renderPublicNotFoundPage([
        'title' => 'Novinka nenalezena',
        'meta' => [
            'url' => $slug !== ''
                ? siteUrl('/news/' . rawurlencode($slug))
                : siteUrl('/news/article.php?id=' . urlencode((string)$id)),
        ],
        'body_class' => 'page-news-not-found',
    ]);
}

$news = hydrateNewsPresentation($news);
$listingQuery = [];
if ($previewToken === '') {
    $author = is_string($_GET['autor'] ?? null) ? authorSlug($_GET['autor']) : '';
    $query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
    $page = inputInt('get', 'strana') ?? 1;
    $listingQuery = array_filter([
        'autor' => $author,
        'q' => $query,
        'strana' => $page > 1 ? $page : '',
    ], static fn ($value): bool => $value !== '');
}

if ($previewToken === '' && $slug === '' && !empty($news['slug'])) {
    header('Location: ' . newsPublicPath($news, $listingQuery), true, 302);
    exit;
}

if ($previewToken === '' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !isset($_SESSION['cms_user_id'])) {
    trackPageView('news', (int)$news['id']);
}

$siteName = getSetting('site_name', 'Kora CMS');
$metaTitleBase = $news['meta_title'] !== '' ? $news['meta_title'] : $news['title'];
$metaDescription = $news['meta_description'] !== '' ? $news['meta_description'] : newsExcerpt((string)$news['content'], 180);

renderPublicPage([
    'title' => $metaTitleBase . ' – ' . $siteName,
    'meta' => [
        'title' => $metaTitleBase . ' – ' . $siteName,
        'description' => $metaDescription,
        'url' => newsPublicUrl($news),
        'type' => 'article',
    ],
    'view' => 'modules/news-article',
    'view_data' => [
        'news' => $news,
        'listingQuery' => $listingQuery,
    ],
    'current_nav' => 'news',
    'body_class' => 'page-news-article',
    'page_kind' => 'detail',
    'admin_edit_url' => BASE_URL . '/admin/news_form.php?id=' . (int)$news['id'],
]);
