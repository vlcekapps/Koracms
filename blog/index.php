<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();

if (!isModuleEnabled('blog')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');
$siteDesc = getSetting('site_description', '');
$perPage = max(1, min(100, (int)getSetting('blog_per_page', '10')));

$blogId = inputInt('get', 'blog_id');
$blog = isset($_GET['blog_id'])
    ? ($blogId !== null ? getBlogById($blogId) : null)
    : ($GLOBALS['current_blog'] ?? getBlogBySlug('blog') ?? getDefaultBlog());
if (!$blog) {
    renderPublicNotFoundPage(['body_class' => 'page-not-found']);
}
$blogId = (int)$blog['id'];
$blogName = (string)$blog['name'];
$blogPages = [];
$blogSeries = [];

try {
    $blogPageStmt = $pdo->prepare(
        "SELECT id, title, slug, blog_id, blog_nav_order
         FROM cms_pages
         WHERE blog_id = ?
           AND deleted_at IS NULL
           AND status = 'published'
           AND is_published = 1
           AND (publish_at IS NULL OR publish_at <= NOW())
           AND (unpublish_at IS NULL OR unpublish_at > NOW())
         ORDER BY blog_nav_order, title, id"
    );
    $blogPageStmt->execute([$blogId]);
    $blogPages = $blogPageStmt->fetchAll();
    foreach ($blogPages as &$blogPage) {
        $blogPage['item_type'] = 'page';
        $blogPage['sort_order'] = (int)($blogPage['blog_nav_order'] ?? 0);
        $blogPage['blog_slug'] = $blog['slug'];
    }
    unset($blogPage);
    foreach (loadNavigationLinks($pdo, $blogId, true) as $blogLink) {
        $blogLink['item_type'] = 'link';
        $blogLink['sort_order'] = (int)($blogLink['nav_order'] ?? 0);
        $blogPages[] = $blogLink;
    }
    usort($blogPages, static function (array $left, array $right): int {
        $leftOrder = (int)($left['sort_order'] ?? 0);
        $rightOrder = (int)($right['sort_order'] ?? 0);
        if ($leftOrder !== $rightOrder) {
            return $leftOrder <=> $rightOrder;
        }

        return strcasecmp((string)($left['title'] ?? ''), (string)($right['title'] ?? ''));
    });
} catch (\PDOException $e) {
    koraLog('warning', 'blog index pages query failed', ['blog_id' => $blogId, 'exception' => $e]);
}

$blogSeries = publicBlogSeries($pdo, $blogId, 6);

$katId = inputInt('get', 'kat');
$categoryPathSlug = publicRouteSlug($_GET['category_slug'] ?? null);
$tagPathSlug = publicRouteSlug($_GET['tag_slug'] ?? null);
$tagSlug = $tagPathSlug !== '' ? $tagPathSlug : publicRouteSlug($_GET['tag'] ?? null);
$authorSlug = publicRouteSlug($_GET['autor'] ?? null);
['query' => $searchQuery, 'error' => $searchError] = siteSearchInput($_GET['q'] ?? '', true);
$archiveInput = $_GET['archiv'] ?? '';
$archiveFilter = is_string($archiveInput) ? normalizeBlogArchiveKey($archiveInput) : '';
if ((isset($_GET['category_slug']) && $categoryPathSlug === '')
    || (isset($_GET['tag_slug']) && $tagPathSlug === '')
    || (($_GET['tag'] ?? '') !== '' && $tagSlug === '')
    || (($_GET['autor'] ?? '') !== '' && $authorSlug === '')
    || ($archiveInput !== '' && $archiveFilter === '')
    || (($_GET['kat'] ?? '') !== '' && $katId === null)) {
    renderPublicNotFoundPage(['body_class' => 'page-not-found']);
}

$taxonomyLandingColumnsAvailable = true;
try {
    $catStmt = $pdo->prepare(
        "SELECT id, name, slug, parent_id, description, meta_title, meta_description
         FROM cms_categories
         WHERE blog_id = ?
         ORDER BY name"
    );
    $catStmt->execute([$blogId]);
    $categories = $catStmt->fetchAll();
} catch (\PDOException $e) {
    $taxonomyLandingColumnsAvailable = false;
    koraLog('warning', 'blog index categories query failed', ['blog_id' => $blogId, 'exception' => $e]);
    $catStmt = $pdo->prepare("SELECT id, name, parent_id FROM cms_categories WHERE blog_id = ? ORDER BY name");
    $catStmt->execute([$blogId]);
    $categories = array_map(static function (array $category): array {
        $category['slug'] = '';
        $category['description'] = '';
        $category['meta_title'] = '';
        $category['meta_description'] = '';
        return $category;
    }, $catStmt->fetchAll());
}

$activeAuthor = $authorSlug !== '' ? fetchPublicAuthorBySlug($pdo, $authorSlug) : null;
$showAuthorsIndexLink = false;
$publicBlogs = isMultiBlog() ? getPublicBlogNavigationBlogs($blog) : [];
if (getSetting('blog_authors_index_enabled', '0') === '1') {
    try {
        $showAuthorsIndexLink = (int)$pdo->query(
            "SELECT COUNT(*) FROM cms_users WHERE " . authorPublicVisibilitySql()
        )->fetchColumn() > 0;
    } catch (\PDOException $e) {
        $showAuthorsIndexLink = false;
    }
}

$allTags = [];
try {
    $tagStmt = $pdo->prepare(
        "SELECT id, name, slug, description, meta_title, meta_description
         FROM cms_tags
         WHERE blog_id = ?
         ORDER BY name"
    );
    $tagStmt->execute([$blogId]);
    $allTags = $tagStmt->fetchAll();
} catch (\PDOException $e) {
    koraLog('warning', 'blog index tags query failed', ['blog_id' => $blogId, 'exception' => $e]);
    try {
        $tagStmt = $pdo->prepare("SELECT id, name, slug FROM cms_tags WHERE blog_id = ? ORDER BY name");
        $tagStmt->execute([$blogId]);
        $allTags = array_map(static function (array $tag): array {
            $tag['description'] = '';
            $tag['meta_title'] = '';
            $tag['meta_description'] = '';
            return $tag;
        }, $tagStmt->fetchAll());
    } catch (\PDOException $fallbackException) {
        koraLog('warning', 'blog index tags fallback query failed', ['blog_id' => $blogId, 'exception' => $fallbackException]);
    }
}

$activeCategory = null;
if ($categoryPathSlug !== '') {
    foreach ($categories as $categoryRow) {
        if (blogCategorySlug((string)($categoryRow['slug'] ?? '')) === $categoryPathSlug) {
            $activeCategory = $categoryRow;
            $katId = (int)$categoryRow['id'];
            break;
        }
    }

    if ($activeCategory === null) {
        renderPublicNotFoundPage([
            'body_class' => 'page-not-found',
        ]);
    }
} elseif ($katId !== null) {
    foreach ($categories as $categoryRow) {
        if ((int)$categoryRow['id'] === $katId) {
            $activeCategory = $categoryRow;
            break;
        }
    }
}

if ($katId !== null && $activeCategory === null) {
    renderPublicNotFoundPage(['body_class' => 'page-not-found']);
}

$activeTag = null;
if ($tagSlug !== '') {
    foreach ($allTags as $tagRow) {
        if (blogTagSlug((string)($tagRow['slug'] ?? '')) === $tagSlug) {
            $activeTag = $tagRow;
            break;
        }
    }

    if ($activeTag === null) {
        renderPublicNotFoundPage([
            'body_class' => 'page-not-found',
        ]);
    }
}

$articleDateSql = contentPublicationDateSql('a');
$where = "WHERE a.status = 'published' AND a.deleted_at IS NULL AND (a.publish_at IS NULL OR a.publish_at <= NOW()) AND (a.unpublish_at IS NULL OR a.unpublish_at > NOW()) AND a.blog_id = ?";
$params = [$blogId];
$categorySlugSelect = $taxonomyLandingColumnsAvailable ? 'c.slug AS category_slug' : "'' AS category_slug";

if ($katId !== null) {
    $catIds = [$katId];
    foreach ($categories as $category) {
        if ((int)$category['parent_id'] === $katId) {
            $catIds[] = (int)$category['id'];
        }
    }
    $catPlaceholders = implode(',', array_fill(0, count($catIds), '?'));
    $where .= " AND a.category_id IN ({$catPlaceholders})";
    foreach ($catIds as $cid) {
        $params[] = $cid;
    }
}

if ($tagSlug !== '') {
    $where .= " AND EXISTS (
        SELECT 1 FROM cms_article_tags at2
        JOIN cms_tags t ON t.id = at2.tag_id
        WHERE at2.article_id = a.id AND t.blog_id = ? AND t.slug = ?
    )";
    $params[] = $blogId;
    $params[] = $tagSlug;
}

if ($authorSlug !== '') {
    if ($activeAuthor) {
        $where .= " AND a.author_id = ?";
        $params[] = (int)$activeAuthor['id'];
    } else {
        $where .= " AND 1 = 0";
    }
}

if ($searchError !== '') {
    $where .= " AND 1 = 0";
} elseif ($searchQuery !== '') {
    $where .= " AND (a.title LIKE ? ESCAPE '!' OR a.perex LIKE ? ESCAPE '!' OR a.content LIKE ? ESCAPE '!')";
    $searchLike = siteSearchLikePattern($searchQuery);
    $params[] = $searchLike;
    $params[] = $searchLike;
    $params[] = $searchLike;
}

// Counts follow all other filters, but retain the choice of a different month.
$blogArchives = [];
try {
    $archiveStmt = $pdo->prepare(
        "SELECT DATE_FORMAT({$articleDateSql}, '%Y-%m') AS archive_key,
                COUNT(*) AS item_count
         FROM cms_articles a
         {$where}
         GROUP BY archive_key
         ORDER BY archive_key DESC"
    );
    $archiveStmt->execute($params);
    foreach ($archiveStmt->fetchAll() as $archiveRow) {
        $archiveKey = (string)($archiveRow['archive_key'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}$/', $archiveKey)) {
            continue;
        }
        $archiveDate = DateTimeImmutable::createFromFormat('!Y-m', $archiveKey);
        $blogArchives[] = [
            'key' => $archiveKey,
            'label' => $archiveDate ? formatCzechMonthYear($archiveDate) : $archiveKey,
            'count' => (int)($archiveRow['item_count'] ?? 0),
        ];
    }
} catch (\PDOException $e) {
    koraLog('warning', 'blog index archives query failed', ['blog_id' => $blogId, 'exception' => $e]);
}

if ($archiveFilter !== '') {
    $archiveStart = $archiveFilter . '-01 00:00:00';
    $archiveEnd = (new DateTimeImmutable($archiveStart))->format('Y-m-t 23:59:59');
    $where .= " AND {$articleDateSql} BETWEEN ? AND ?";
    $params[] = $archiveStart;
    $params[] = $archiveEnd;
}

$showFeaturedArticle = $katId === null
    && $tagSlug === ''
    && $authorSlug === ''
    && $searchError === ''
    && $searchQuery === ''
    && $archiveFilter === '';
$featuredArticle = null;
$featuredArticleId = 0;

if ($showFeaturedArticle) {
    try {
        $featuredStmt = $pdo->prepare(
            "SELECT a.id, a.title, a.slug, a.perex, a.content, a.image_file, {$articleDateSql} AS created_at, a.category_id, a.blog_id,
                    c.name AS category, {$categorySlugSelect}, b.slug AS blog_slug,
                    a.view_count,
                    COALESCE(NULLIF(u.nickname,''), NULLIF(TRIM(CONCAT(u.first_name,' ',u.last_name)),'')) AS author_name,
                    u.author_public_enabled, u.author_slug, u.role AS author_role
             FROM cms_articles a
             LEFT JOIN cms_categories c ON c.id = a.category_id AND c.blog_id = a.blog_id
             LEFT JOIN cms_blogs b ON b.id = a.blog_id
             LEFT JOIN cms_users u ON u.id = a.author_id AND u.is_confirmed = 1 AND u.role != 'public'
             WHERE a.status = 'published'
               AND a.deleted_at IS NULL
               AND (a.publish_at IS NULL OR a.publish_at <= NOW()) AND (a.unpublish_at IS NULL OR a.unpublish_at > NOW())
               AND a.blog_id = ?
               AND a.is_featured_in_blog = 1
             ORDER BY {$articleDateSql} DESC, a.id DESC
             LIMIT 1"
        );
        $featuredStmt->execute([$blogId]);
        $featuredArticle = $featuredStmt->fetch() ?: null;
        if ($featuredArticle) {
            $featuredArticle = hydrateAuthorPresentation($featuredArticle);
            $featuredArticleId = (int)$featuredArticle['id'];
            $where .= " AND a.id <> ?";
            $params[] = $featuredArticleId;
        }
    } catch (\PDOException $e) {
        koraLog('warning', 'blog index featured query failed', ['blog_id' => $blogId, 'exception' => $e]);
    }
}

$pag = paginate($pdo, "SELECT COUNT(*) FROM cms_articles a {$where}", $params, $perPage);
['totalPages' => $pages, 'page' => $page, 'offset' => $offset] = $pag;

$stmt = $pdo->prepare(
    "SELECT a.id, a.title, a.slug, a.perex, a.content, a.image_file, {$articleDateSql} AS created_at, a.category_id, a.blog_id,
            c.name AS category, {$categorySlugSelect}, b.slug AS blog_slug,
            a.view_count,
            COALESCE(NULLIF(u.nickname,''), NULLIF(TRIM(CONCAT(u.first_name,' ',u.last_name)),'')) AS author_name,
            u.author_public_enabled, u.author_slug, u.role AS author_role
     FROM cms_articles a
     LEFT JOIN cms_categories c ON c.id = a.category_id AND c.blog_id = a.blog_id
     LEFT JOIN cms_blogs b ON b.id = a.blog_id
     LEFT JOIN cms_users u ON u.id = a.author_id AND u.is_confirmed = 1 AND u.role != 'public'
     {$where}
     ORDER BY {$articleDateSql} DESC, a.id DESC
     LIMIT ? OFFSET ?"
);
$stmt->execute(array_merge($params, [$perPage, $offset]));
$articles = array_map(
    static fn (array $article): array => hydrateAuthorPresentation($article),
    $stmt->fetchAll()
);

$pageHeading = $blogName;
if ($activeCategory) {
    $pageHeading = $blogName . ' – ' . (string)$activeCategory['name'];
} elseif ($activeTag) {
    $pageHeading = $blogName . ' – #' . (string)$activeTag['name'];
} elseif ($activeAuthor) {
    $pageHeading = $blogName . ' – ' . $activeAuthor['author_display_name'];
} elseif ($archiveFilter !== '') {
    $archiveDate = DateTimeImmutable::createFromFormat('!Y-m', $archiveFilter);
    $pageHeading = $blogName . ' – archiv ' . ($archiveDate ? formatCzechMonthYear($archiveDate) : $archiveFilter);
} elseif ($searchQuery !== '') {
    $pageHeading = $blogName . ' – hledání';
} elseif ($authorSlug !== '') {
    $pageHeading = $blogName . ' – autor';
}

$filterQuery = array_filter([
    'kat' => $katId,
    'tag' => $tagSlug,
    'autor' => $authorSlug,
    'q' => $searchError === '' ? $searchQuery : '',
    'archiv' => $archiveFilter,
], static fn ($value): bool => $value !== null && $value !== '');
$queryBase = $filterQuery;

$blogIndexBase = blogIndexPath($blog);
if ($activeCategory) {
    $blogIndexBase = blogCategoryPath($blog, $activeCategory);
    unset($queryBase['kat']);
} elseif ($activeTag) {
    $blogIndexBase = blogTagPath($blog, $activeTag);
    unset($queryBase['tag']);
} elseif ($archiveFilter !== '') {
    $blogIndexBase = blogArchivePath($blog, $archiveFilter);
    unset($queryBase['archiv']);
}
$paginBase = $blogIndexBase . (str_contains($blogIndexBase, '?') ? '&' : '?');
if ($queryBase !== []) {
    $paginBase .= http_build_query($queryBase) . '&';
}

$blogMetaTitle = trim((string)($blog['meta_title'] ?? ''));
$blogMetaDescription = trim((string)($blog['meta_description'] ?? ''));
$metaTitle = $blogMetaTitle !== '' ? $blogMetaTitle : $blogName;
$metaDescription = $blogMetaDescription !== '' ? $blogMetaDescription : trim((string)($blog['description'] ?? ''));
$metaUrl = blogIndexUrl($blog);

if ($activeCategory) {
    $categoryMetaTitle = trim((string)($activeCategory['meta_title'] ?? ''));
    $categoryMetaDescription = trim((string)($activeCategory['meta_description'] ?? ''));
    $categoryDescription = trim((string)($activeCategory['description'] ?? ''));
    $metaTitle = $categoryMetaTitle !== '' ? $categoryMetaTitle : $pageHeading;
    $metaDescription = $categoryMetaDescription !== ''
        ? $categoryMetaDescription
        : ($categoryDescription !== '' ? normalizePlainText($categoryDescription) : $metaDescription);
    $metaUrl = blogCategoryUrl($blog, $activeCategory);
} elseif ($activeTag) {
    $tagMetaTitle = trim((string)($activeTag['meta_title'] ?? ''));
    $tagMetaDescription = trim((string)($activeTag['meta_description'] ?? ''));
    $tagDescription = trim((string)($activeTag['description'] ?? ''));
    $metaTitle = $tagMetaTitle !== '' ? $tagMetaTitle : $pageHeading;
    $metaDescription = $tagMetaDescription !== ''
        ? $tagMetaDescription
        : ($tagDescription !== '' ? normalizePlainText($tagDescription) : $metaDescription);
    $metaUrl = blogTagUrl($blog, $activeTag);
} elseif ($archiveFilter !== '') {
    $metaTitle = $pageHeading;
    $metaUrl = blogArchiveUrl($blog, $archiveFilter);
}

if ($searchQuery !== '' && !$activeCategory && !$activeTag) {
    $metaTitle = 'Hledání v blogu ' . $blogName;
}
if ($activeAuthor && !$activeCategory && !$activeTag) {
    $metaTitle = $pageHeading;
}
if ($metaDescription === '') {
    $metaDescription = $siteDesc !== '' ? $siteDesc : $blogName;
}

$pageTitle = $pageHeading;
if ($searchError !== '') {
    $pageTitle .= ' – opravte hledání';
} elseif ($pages > 1) {
    $pageTitle .= ' – strana ' . $page . ' z ' . $pages;
}
if ($page > 1 && $queryBase === []) {
    $metaUrl = appendUrlQuery($metaUrl, ['strana' => $page]);
}

$blogLogoPath = blogLogoUrl($blog);
$blogMetaImage = $blogLogoPath !== '' ? siteUrl(str_replace(BASE_URL, '', $blogLogoPath)) : '';
$feedPath = blogFeedPath($blog);
$feedUrl = blogFeedUrl($blog);
$feedLinkLabel = 'RSS feed celého blogu';
$feedTitle = $blogName . ' – RSS feed';
$showFullBlogFeedLink = false;

if ($activeCategory) {
    $feedPath = blogCategoryFeedPath($blog, $activeCategory);
    $feedUrl = blogCategoryFeedUrl($blog, $activeCategory);
    $feedLinkLabel = 'RSS této kategorie';
    $feedTitle = $blogName . ' – kategorie ' . (string)$activeCategory['name'] . ' – RSS feed';
    $showFullBlogFeedLink = true;
} elseif ($activeTag) {
    $feedPath = blogTagFeedPath($blog, $activeTag);
    $feedUrl = blogTagFeedUrl($blog, $activeTag);
    $feedLinkLabel = 'RSS tohoto štítku';
    $feedTitle = $blogName . ' – štítek ' . (string)$activeTag['name'] . ' – RSS feed';
    $showFullBlogFeedLink = true;
}

$extraHeadHtml = '  <link rel="alternate" type="application/rss+xml" title="'
    . h($feedTitle) . '" href="' . h($feedUrl) . '">' . PHP_EOL;

renderPublicPage([
    'title' => $pageTitle . ' – ' . $siteName,
    'meta' => [
        'title' => $metaTitle . ' – ' . $siteName,
        'description' => $metaDescription,
        'image' => $blogMetaImage,
        'url' => $metaUrl,
        'type' => 'website',
    ],
    'extra_head_html' => $extraHeadHtml,
    'view' => 'modules/blog-index',
    'view_data' => [
        'pageHeading' => $pageHeading,
        'categories' => $categories,
        'allTags' => $allTags,
        'articles' => $articles,
        'featuredArticle' => $page === 1 ? $featuredArticle : null,
        'pages' => $pages,
        'page' => $page,
        'katId' => $katId,
        'tagSlug' => $tagSlug,
        'activeCategory' => $activeCategory,
        'activeTag' => $activeTag,
        'activeAuthor' => $activeAuthor,
        'showAuthorsIndexLink' => $showAuthorsIndexLink,
        'publicBlogs' => $publicBlogs,
        'paginBase' => $paginBase,
        'blog' => $blog,
        'searchQuery' => $searchQuery,
        'searchError' => $searchError,
        'filterQuery' => $filterQuery,
        'archiveFilter' => $archiveFilter,
        'blogArchives' => $blogArchives,
        'blogPages' => $blogPages,
        'blogSeries' => $blogSeries,
        'feedPath' => $feedPath,
        'feedLinkLabel' => $feedLinkLabel,
        'showFullBlogFeedLink' => $showFullBlogFeedLink,
    ],
    'current_nav' => 'blog:' . $blog['slug'],
    'body_class' => 'page-blog-index',
    'page_kind' => 'listing',
]);
