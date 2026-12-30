<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();

if (!isModuleEnabled('blog')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$id = inputInt('get', 'id');
$slug = publicRouteSlug($_GET['slug'] ?? null);
if (isset($_GET['slug']) && $slug === '') {
    renderPublicNotFoundPage(['body_class' => 'page-not-found']);
}
if ($id === null && $slug === '') {
    header('Location: index.php');
    exit;
}

$pdo = db_connect();
$currentBlog = is_array($GLOBALS['current_blog'] ?? null) ? $GLOBALS['current_blog'] : [];
$slugBlogId = (int)($currentBlog['id'] ?? 0);
if ($slug !== '' && $slugBlogId === 0) {
    // Older rewrites and direct article.php?slug= links have no router context.
    $lookup = $pdo->prepare('SELECT blog_id FROM cms_articles WHERE slug = ? AND deleted_at IS NULL LIMIT 2');
    $lookup->execute([$slug]);
    $matches = $lookup->fetchAll(PDO::FETCH_COLUMN);
    $slugBlogId = count($matches) === 1 ? (int)$matches[0] : (int)(getBlogBySlug('blog')['id'] ?? 0);
}

$previewInput = $_GET['preview'] ?? '';
$previewToken = is_string($previewInput) ? trim($previewInput) : '__invalid_preview_token__';
if ($previewToken !== '') {
    sendNoStoreNoIndexHeaders();
    if (!isValidArticlePreviewToken($previewToken)) {
        $previewToken = '__invalid_preview_token__';
    }

    if ($slug !== '') {
        $stmt = $pdo->prepare(
            "SELECT a.*, c.name AS category, c.id AS category_id, c.slug AS category_slug, b.slug AS blog_slug,
                    COALESCE(NULLIF(u.nickname,''), NULLIF(TRIM(CONCAT(u.first_name,' ',u.last_name)),'')) AS author_name,
                    u.author_public_enabled, u.author_slug, u.author_bio, u.author_avatar, u.author_website, u.role AS author_role
             FROM cms_articles a
             LEFT JOIN cms_categories c ON c.id = a.category_id AND c.blog_id = a.blog_id
             LEFT JOIN cms_blogs b ON b.id = a.blog_id
             LEFT JOIN cms_users u ON u.id = a.author_id AND u.is_confirmed = 1 AND u.role != 'public'
             WHERE a.blog_id = ? AND a.slug = ? AND a.preview_token = ? AND a.deleted_at IS NULL"
        );
        $stmt->execute([$slugBlogId, $slug, $previewToken]);
    } else {
        $stmt = $pdo->prepare(
            "SELECT a.*, c.name AS category, c.id AS category_id, c.slug AS category_slug, b.slug AS blog_slug,
                    COALESCE(NULLIF(u.nickname,''), NULLIF(TRIM(CONCAT(u.first_name,' ',u.last_name)),'')) AS author_name,
                    u.author_public_enabled, u.author_slug, u.author_bio, u.author_avatar, u.author_website, u.role AS author_role
             FROM cms_articles a
             LEFT JOIN cms_categories c ON c.id = a.category_id AND c.blog_id = a.blog_id
             LEFT JOIN cms_blogs b ON b.id = a.blog_id
             LEFT JOIN cms_users u ON u.id = a.author_id AND u.is_confirmed = 1 AND u.role != 'public'
             WHERE a.id = ? AND a.preview_token = ? AND a.deleted_at IS NULL"
        );
        $stmt->execute([$id, $previewToken]);
    }
} else {
    if ($slug !== '') {
        $stmt = $pdo->prepare(
            "SELECT a.*, c.name AS category, c.id AS category_id, c.slug AS category_slug, b.slug AS blog_slug,
                    COALESCE(NULLIF(u.nickname,''), NULLIF(TRIM(CONCAT(u.first_name,' ',u.last_name)),'')) AS author_name,
                    u.author_public_enabled, u.author_slug, u.author_bio, u.author_avatar, u.author_website, u.role AS author_role
             FROM cms_articles a
             LEFT JOIN cms_categories c ON c.id = a.category_id AND c.blog_id = a.blog_id
             LEFT JOIN cms_blogs b ON b.id = a.blog_id
             LEFT JOIN cms_users u ON u.id = a.author_id AND u.is_confirmed = 1 AND u.role != 'public'
             WHERE a.blog_id = ? AND a.slug = ? AND a.deleted_at IS NULL AND a.status = 'published' AND (a.publish_at IS NULL OR a.publish_at <= NOW()) AND (a.unpublish_at IS NULL OR a.unpublish_at > NOW())"
        );
        $stmt->execute([$slugBlogId, $slug]);
    } else {
        $stmt = $pdo->prepare(
            "SELECT a.*, c.name AS category, c.id AS category_id, c.slug AS category_slug, b.slug AS blog_slug,
                    COALESCE(NULLIF(u.nickname,''), NULLIF(TRIM(CONCAT(u.first_name,' ',u.last_name)),'')) AS author_name,
                    u.author_public_enabled, u.author_slug, u.author_bio, u.author_avatar, u.author_website, u.role AS author_role
             FROM cms_articles a
             LEFT JOIN cms_categories c ON c.id = a.category_id AND c.blog_id = a.blog_id
             LEFT JOIN cms_blogs b ON b.id = a.blog_id
             LEFT JOIN cms_users u ON u.id = a.author_id AND u.is_confirmed = 1 AND u.role != 'public'
             WHERE a.id = ? AND a.deleted_at IS NULL AND a.status = 'published' AND (a.publish_at IS NULL OR a.publish_at <= NOW()) AND (a.unpublish_at IS NULL OR a.unpublish_at > NOW())"
        );
        $stmt->execute([$id]);
    }
}
$article = $stmt->fetch();
if (!$article) {
    $missingPath = $slug !== ''
        ? articlePublicPath([
            'slug' => $slug,
            'blog_slug' => (string)($currentBlog['slug'] ?? 'blog'),
        ])
        : BASE_URL . '/blog/article.php?id=' . urlencode((string)$id);

    renderPublicNotFoundPage([
        'title' => 'Článek nenalezen',
        'meta' => [
            'url' => $missingPath,
        ],
        'view_data' => [
            'message' => 'Požadovaný článek se nepodařilo najít nebo už není veřejně dostupný.',
        ],
        'current_nav' => 'blog',
        'body_class' => 'page-blog-article-not-found',
    ]);
}
$article = hydrateAuthorPresentation($article);
if ($previewToken === '') {
    $article['created_at'] = contentPublicationDate($article);
    if (isset($article['updated_at']) && $article['updated_at'] < $article['created_at']) {
        $article['updated_at'] = $article['created_at'];
    }
}
$isPostRequest = $_SERVER['REQUEST_METHOD'] === 'POST';
$commentResult = !$isPostRequest && in_array($_GET['komentar'] ?? null, ['approved', 'pending'], true) ? $_GET['komentar'] : '';
$commentPage = inputInt('get', 'strana');

if (!$isPostRequest && $previewToken === '' && $slug === '' && !empty($article['slug'])) {
    header('Location: ' . articlePublicPath($article, ['komentar' => $commentResult, 'strana' => $commentPage]));
    exit;
}

$articleId = (int)$article['id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $commentPage === null && $commentResult === '' && $previewToken === '' && !isset($_SESSION['cms_user_id'])) {
    trackPageView('article', (int)$article['id']);
    try {
        // Reading is not an edit: suppress the automatic timestamp update.
        $pdo->prepare("UPDATE cms_articles SET view_count = view_count + 1, updated_at = updated_at WHERE id = ?")->execute([$articleId]);
        $article['view_count'] = (int)($article['view_count'] ?? 0) + 1;
    } catch (\PDOException $e) {
        koraLog('warning', 'article view count update failed', ['article_id' => $articleId, 'exception' => $e]);
    }
}

$tags = [];
try {
    $ts = $pdo->prepare(
        "SELECT t.name, t.slug FROM cms_tags t
         JOIN cms_article_tags at2 ON at2.tag_id = t.id
         WHERE at2.article_id = ? AND t.blog_id = ? ORDER BY t.name"
    );
    $ts->execute([$articleId, (int)$article['blog_id']]);
    $tags = $ts->fetchAll();
} catch (\PDOException $e) {
    koraLog('warning', 'article tags query failed', ['article_id' => $articleId, 'exception' => $e]);
}

$siteName = getSetting('site_name', 'Kora CMS');
$commentErrors = [];
$commentFieldErrors = [];
$commentContactDefaults = currentUserContactDefaults($pdo);
$authorName = $isPostRequest ? (is_string($_POST['author_name'] ?? null) ? trim($_POST['author_name']) : '') : $commentContactDefaults['name'];
$authorEmail = $isPostRequest ? (is_string($_POST['author_email'] ?? null) ? trim($_POST['author_email']) : '') : $commentContactDefaults['email'];
$content = is_string($_POST['comment'] ?? null) ? trim($_POST['comment']) : '';
if ($isPostRequest || isLoggedIn()) {
    header('Cache-Control: private, no-store');
}
$addCommentError = static function (string $field, string $message) use (&$commentErrors, &$commentFieldErrors): void {
    $commentErrors[] = $message;
    $commentFieldErrors[$field] = $message;
};
$commentsState = articleCommentsState($article);
if ($previewToken !== '') {
    $commentsState = [
        'enabled' => false,
        'reason' => 'preview',
        'message' => 'V náhledu článku nejsou komentáře dostupné.',
    ];
}

if ($isPostRequest) {
    if (!$commentsState['enabled']) {
        $commentErrors[] = $commentsState['message'];
    } else {
        rateLimit('comment', 5, 120);

        if (honeypotTriggered()) {
            header('Location: ' . articlePublicPath($article, ['komentar' => 'pending']) . '#komentare-nadpis');
            exit;
        }

        verifyCsrf();

        if (!captchaVerify('comment:' . $articleId)) {
            $addCommentError('captcha', publicCaptchaErrorMessage());
        }

        if ($authorName === '') {
            $addCommentError('author_name', 'Doplňte jméno, pod kterým se má komentář zobrazit.');
        }
        if (mb_strlen($authorName) > 100) {
            $addCommentError('author_name', 'Zkraťte jméno na nejvýše 100 znaků.');
        }
        if (!is_string($_POST['author_email'] ?? '') || ($authorEmail !== '' && !filter_var($authorEmail, FILTER_VALIDATE_EMAIL))) {
            $addCommentError('author_email', 'Zadejte úplnou e-mailovou adresu ve tvaru jmeno@example.cz, nebo pole nechte prázdné.');
        }
        if ($content === '') {
            $addCommentError('comment', 'Napište text komentáře.');
        } elseif (mb_strlen($content) > 10000) {
            $addCommentError('comment', 'Zkraťte komentář na nejvýše 10 000 znaků.');
        }

        if (empty($commentErrors)) {
            $commentDecision = determineCommentStatus($pdo, $authorName, $authorEmail, $content);
            $commentStatus = $commentDecision['status'];
            try {
                $pdo->prepare(
                    "INSERT INTO cms_comments (article_id, author_name, author_email, content, status, is_approved)
                     VALUES (?, ?, ?, ?, ?, ?)"
                )->execute([
                    $articleId,
                    $authorName,
                    $authorEmail,
                    $content,
                    $commentStatus,
                    commentStatusApprovalValue($commentStatus),
                ]);
            } catch (\PDOException $e) {
                if ($e->getCode() !== '42S22') {
                    throw $e;
                }
                $pdo->prepare(
                    "INSERT INTO cms_comments (article_id, author_name, author_email, content, is_approved)
                     VALUES (?, ?, ?, ?, ?)"
                )->execute([
                    $articleId,
                    $authorName,
                    $authorEmail,
                    $content,
                    commentStatusApprovalValue($commentStatus),
                ]);
            }

            if ($commentStatus === 'pending') {
                notifyAdminAboutPendingComment($article, $authorName, $authorEmail, $content);
            }

            header('Location: ' . articlePublicPath($article, ['komentar' => $commentDecision['public_result']]) . '#komentare-nadpis');
            exit;
        }
    }
}

$commentWhere = "article_id = ? AND status = 'approved'";
try {
    $countComments = $pdo->prepare("SELECT COUNT(*) FROM cms_comments WHERE {$commentWhere}");
    $countComments->execute([$articleId]);
} catch (\PDOException $e) {
    if ($e->getCode() !== '42S22') {
        throw $e;
    }
    $commentWhere = 'article_id = ? AND is_approved = 1';
    $countComments = $pdo->prepare("SELECT COUNT(*) FROM cms_comments WHERE {$commentWhere}");
    $countComments->execute([$articleId]);
}
$commentTotal = (int)$countComments->fetchColumn();
$discussion = paginateArray($commentTotal, 20, $commentResult === 'approved' ? PHP_INT_MAX : ($commentPage ?? 1));
$commentsStmt = $pdo->prepare(
    "SELECT id, author_name, content, created_at FROM cms_comments WHERE {$commentWhere}
     ORDER BY created_at ASC, id ASC LIMIT {$discussion['perPage']} OFFSET {$discussion['offset']}"
);
$commentsStmt->execute([$articleId]);
$comments = $commentsStmt->fetchAll();
$discussionPath = articlePublicPath($article, ['preview' => $previewToken]);
$commentPager = renderPager(
    $discussion['page'],
    $discussion['totalPages'],
    $discussionPath . (str_contains($discussionPath, '?') ? '&' : '?'),
    'Stránkování komentářů',
    fragment: 'komentare-nadpis'
);

[$captchaExpr, $captchaId] = captchaGenerate('comment:' . $articleId, !empty($commentsState['enabled']));

$articleContent = buildBlogArticleTableOfContents(renderContent((string)($article['content'] ?? '')));
$articleSeries = ($previewToken === '') ? articleSeriesNavigation($pdo, $article) : [];
$related = ($previewToken === '') ? relatedArticles($pdo, $article, 3) : [];
$articleBlog = $GLOBALS['current_blog'] ?? getBlogById((int)($article['blog_id'] ?? 1));
$articleSeoTitle = trim((string)(!empty($article['meta_title']) ? $article['meta_title'] : $article['title']));
if ($articleSeoTitle === '') {
    $articleSeoTitle = 'Článek';
}
$articleSeoDescription = trim((string)($article['meta_description'] ?? ''));
if ($articleSeoDescription === '') {
    $articleSeoDescription = trim((string)($article['perex'] ?? ''));
}
if ($articleSeoDescription === '') {
    $articleSeoDescription = articleExcerpt((string)($article['content'] ?? ''), 220);
}
$articleSeoImage = !empty($article['image_file'])
    ? BASE_URL . '/uploads/articles/' . rawurlencode($article['image_file'])
    : '';
if ($articleSeoImage === '' && is_array($articleBlog)) {
    $articleSeoImage = blogLogoUrl($articleBlog);
}

renderPublicPage([
    'title' => $articleSeoTitle . ' – ' . $siteName,
    'meta' => [
        'title' => $articleSeoTitle,
        'description' => $articleSeoDescription,
        'image' => $articleSeoImage,
        'image_alt' => $articleSeoTitle,
        'url' => articlePublicUrl($article),
        'type' => 'article',
        'published_time' => contentPublicationDate($article),
        'modified_time' => (string)($article['updated_at'] ?? $article['created_at'] ?? ''),
    ],
    'view' => 'modules/blog-article',
    'view_data' => [
        'article' => $article,
        'articleContentHtml' => $articleContent['html'],
        'articleToc' => $articleContent['items'],
        'blog' => $articleBlog,
        'tags' => $tags,
        'articleSeries' => $articleSeries,
        'comments' => $comments,
        'commentTotal' => $commentTotal,
        'commentPager' => $commentPager,
        'commentFormAction' => articlePublicPath($article, ['strana' => $commentPage]) . '#pridat-komentar-nadpis',
        'commentErrors' => $commentErrors,
        'commentFieldErrors' => $commentFieldErrors,
        'commentResult' => $commentResult,
        'commentsState' => $commentsState,
        'captchaId' => $captchaId,
        'captchaExpr' => $captchaExpr,
        'related' => $related,
        'formData' => [
            'author_name' => $authorName,
            'author_email' => $authorEmail,
            'comment' => $content,
        ],
    ],
    'current_nav' => 'blog:' . articleBlogSlug($article),
    'body_class' => 'page-blog-article',
    'page_kind' => 'detail',
    'admin_edit_url' => BASE_URL . '/admin/blog_form.php?id=' . $articleId,
]);
