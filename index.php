<?php

require_once __DIR__ . '/db.php';
checkMaintenanceMode();

$siteName = getSetting('site_name', 'Kora CMS');
$siteDesc = getSetting('site_description', '');

$latestNews = [];
$homeNewsCount = (int)getSetting('home_news_count', '5');
if (isModuleEnabled('news') && $homeNewsCount > 0) {
    $homeNewsFetchLimit = $homeNewsCount + 1;
    $stmt = db_connect()->prepare(
        "SELECT n.id, n.title, n.slug, n.content, " . contentPublicationDateSql('n') . " AS created_at,
                COALESCE(NULLIF(TRIM(u.nickname),''), NULLIF(TRIM(CONCAT_WS(' ',u.first_name,u.last_name)),'')) AS author_name,
                u.author_public_enabled, u.author_slug, u.role AS author_role
         FROM cms_news n
         LEFT JOIN cms_users u ON u.id = n.author_id AND u.is_confirmed = 1 AND u.role != 'public'
         WHERE " . newsPublicVisibilitySql('n') . "
         ORDER BY created_at DESC, n.id DESC
         LIMIT ?"
    );
    $stmt->execute([$homeNewsFetchLimit]);
    $latestNews = array_map(
        static fn (array $news): array => hydrateNewsPresentation($news),
        $stmt->fetchAll()
    );
}

$latestArticles = [];
$featuredBlogArticle = null;
$homeBlogCount = (int)getSetting('home_blog_count', '5');
if (isModuleEnabled('blog')) {
    $featuredBlogStmt = db_connect()->prepare(
        "SELECT a.id, a.title, a.slug, a.perex, a.content, a.image_file, " . contentPublicationDateSql('a') . " AS created_at, a.view_count, c.name AS category,
                COALESCE(NULLIF(u.nickname,''), NULLIF(TRIM(CONCAT(u.first_name,' ',u.last_name)),'')) AS author_name,
                u.author_public_enabled, u.author_slug, u.role AS author_role,
                b.slug AS blog_slug
         FROM cms_articles a
         LEFT JOIN cms_categories c ON c.id = a.category_id
         LEFT JOIN cms_users u ON u.id = a.author_id AND u.is_confirmed = 1 AND u.role != 'public'
         LEFT JOIN cms_blogs b ON b.id = a.blog_id
         WHERE a.deleted_at IS NULL AND a.status = 'published' AND (a.publish_at IS NULL OR a.publish_at <= NOW()) AND (a.unpublish_at IS NULL OR a.unpublish_at > NOW())
         ORDER BY a.view_count DESC, created_at DESC, a.id DESC
         LIMIT 1"
    );
    $featuredBlogStmt->execute();
    $featuredBlogArticle = $featuredBlogStmt->fetch() ?: null;
    if ($featuredBlogArticle !== null) {
        $featuredBlogArticle = hydrateAuthorPresentation($featuredBlogArticle);
    }
}
if (isModuleEnabled('blog') && $homeBlogCount > 0) {
    $stmt = db_connect()->prepare(
        "SELECT a.id, a.title, a.slug, a.perex, a.content, a.image_file, " . contentPublicationDateSql('a') . " AS created_at, c.name AS category,
                a.view_count,
                COALESCE(NULLIF(u.nickname,''), NULLIF(TRIM(CONCAT(u.first_name,' ',u.last_name)),'')) AS author_name,
                u.author_public_enabled, u.author_slug, u.role AS author_role,
                b.slug AS blog_slug
         FROM cms_articles a
         LEFT JOIN cms_categories c ON c.id = a.category_id
         LEFT JOIN cms_users u ON u.id = a.author_id AND u.is_confirmed = 1 AND u.role != 'public'
         LEFT JOIN cms_blogs b ON b.id = a.blog_id
         WHERE a.deleted_at IS NULL AND a.status = 'published' AND (a.publish_at IS NULL OR a.publish_at <= NOW()) AND (a.unpublish_at IS NULL OR a.unpublish_at > NOW())
         ORDER BY created_at DESC, a.id DESC LIMIT ?"
    );
    $stmt->execute([$homeBlogCount]);
    $latestArticles = $stmt->fetchAll();
    $latestArticles = array_map(
        static fn (array $article): array => hydrateAuthorPresentation($article),
        $latestArticles
    );
}

$latestBoard = [];
$homeBoardCount = (int)getSetting('home_board_count', '5');
if (isModuleEnabled('board') && $homeBoardCount > 0) {
    $homeBoardFetchLimit = $homeBoardCount + 1;
    $stmt = db_connect()->prepare(
        "SELECT b.id, b.title, b.slug, b.board_type, b.excerpt, b.description, b.posted_date, b.image_file,
                b.contact_name, b.contact_phone, b.contact_email, b.is_pinned,
                COALESCE(c.name, '') AS category_name,
                b.filename, b.original_name, b.file_size
         FROM cms_board b
         LEFT JOIN cms_board_categories c ON c.id = b.category_id
         WHERE " . boardPublicVisibilitySql('b') . "
           AND (b.removal_date IS NULL OR b.removal_date >= CURDATE())
         ORDER BY b.is_pinned DESC, b.posted_date DESC, b.created_at DESC, b.title
         LIMIT ?"
    );
    $stmt->execute([$homeBoardFetchLimit]);
    $latestBoard = array_map(
        static fn (array $document): array => hydrateBoardPresentation($document),
        $stmt->fetchAll()
    );
}

$homePoll = null;
if (isModuleEnabled('polls')) {
    $pollStmt = db_connect()->prepare(
        "SELECT p.*, (SELECT COUNT(DISTINCT ip_hash) FROM cms_poll_votes WHERE poll_id = p.id) AS voter_count
         FROM cms_polls p
         WHERE " . pollPublicVisibilitySql('p', 'active') . "
         ORDER BY p.created_at DESC LIMIT 1"
    );
    $pollStmt->execute();
    $homePoll = $pollStmt->fetch() ?: null;
    if ($homePoll !== null) {
        // The shared homepage must not depend on the visitor's voting history.
        $homePoll = pollPublicSummary(hydratePollPresentation($homePoll), false);
    }
}

$widgetHtml = renderZone('homepage');
$useWidgets = $widgetHtml !== '';

renderPublicPage([
    'title' => $siteName,
    'meta' => [
        'url' => BASE_URL . '/',
    ],
    'view' => 'home',
    'view_data' => [
        'widgetHtml' => $widgetHtml,
        'useWidgets' => $useWidgets,
        'homeIntro' => '',
        'latestNews' => $latestNews,
        'latestArticles' => $latestArticles,
        'featuredBlogArticle' => $featuredBlogArticle,
        'latestBoard' => $latestBoard,
        'homePoll' => $homePoll,
        'homeNewsCount' => $homeNewsCount,
        'homeBlogCount' => $homeBlogCount,
        'homeBoardCount' => $homeBoardCount,
    ],
    'current_nav' => 'home',
    'page_kind' => 'home',
    'body_class' => 'page-home',
    'show_site_description' => $siteDesc !== '',
]);
