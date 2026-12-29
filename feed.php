<?php
require_once __DIR__ . '/db.php';

$isHeadRequest = requireReadOnlyHttpMethod();
checkMaintenanceMode('text');

$siteName = trim(getSetting('site_name', 'Kora CMS'));
if ($siteName === '') {
    $siteName = 'Kora CMS';
}
$siteDesc = getSetting('site_description', '');
$pdo = db_connect();

foreach (['blog', 'category', 'tag'] as $parameter) {
    if (array_key_exists($parameter, $_GET) && (!is_string($_GET[$parameter]) || trim($_GET[$parameter]) === '')) {
        sendReadOnlyNotFoundResponse('Požadovaný RSS kanál nebyl nalezen.', $isHeadRequest);
    }
}
$feedBlogSlug = trim($_GET['blog'] ?? '');
$feedCategoryInput = trim($_GET['category'] ?? '');
$feedTagInput = trim($_GET['tag'] ?? '');
$feedCategorySlug = blogCategorySlug($feedCategoryInput);
$feedTagSlug = blogTagSlug($feedTagInput);
$feedBlog = null;
$feedBlogId = null;
$feedCategory = null;
$feedTag = null;

$hasInvalidTaxonomyInput = ($feedCategoryInput !== '' && $feedCategorySlug === '')
    || ($feedTagInput !== '' && $feedTagSlug === '')
    || ($feedCategorySlug !== '' && $feedTagSlug !== '')
    || (($feedCategorySlug !== '' || $feedTagSlug !== '') && $feedBlogSlug === '');
if ($hasInvalidTaxonomyInput) {
    sendReadOnlyNotFoundResponse('Požadovaný RSS kanál nebyl nalezen.', $isHeadRequest);
}

if ($feedBlogSlug !== '') {
    if (!isModuleEnabled('blog')) {
        sendReadOnlyNotFoundResponse('Blog nebyl nalezen.', $isHeadRequest);
    }
    $feedBlog = getBlogBySlug($feedBlogSlug);
    if (!$feedBlog) {
        $legacyBlog = getBlogByLegacySlug($feedBlogSlug);
        if ($legacyBlog) {
            $target = internalRedirectTarget(blogFeedPath($legacyBlog, $feedCategorySlug, $feedTagSlug));
            if ($target !== '') {
                header('Location: ' . $target, true, 301);
                exit;
            }
        }

        sendReadOnlyNotFoundResponse('Blog nebyl nalezen.', $isHeadRequest);
    }

    $feedBlogId = (int)$feedBlog['id'];
}

if ($feedBlogId !== null && $feedCategorySlug !== '') {
    $categoryStmt = $pdo->prepare(
        'SELECT id, name, slug, description, meta_title, meta_description
         FROM cms_categories
         WHERE blog_id = ? AND slug = ?
         LIMIT 1'
    );
    $categoryStmt->execute([$feedBlogId, $feedCategorySlug]);
    $feedCategory = $categoryStmt->fetch();
    if (!$feedCategory) {
        sendReadOnlyNotFoundResponse('Kategorie nebyla nalezena.', $isHeadRequest);
    }
}

if ($feedBlogId !== null && $feedTagSlug !== '') {
    $tagStmt = $pdo->prepare(
        'SELECT id, name, slug, description, meta_title, meta_description
         FROM cms_tags
         WHERE blog_id = ? AND slug = ?
         LIMIT 1'
    );
    $tagStmt->execute([$feedBlogId, $feedTagSlug]);
    $feedTag = $tagStmt->fetch();
    if (!$feedTag) {
        sendReadOnlyNotFoundResponse('Štítek nebyl nalezen.', $isHeadRequest);
    }
}

$isBlogFeed = $feedBlogId !== null;
$feedItemLimit = $isBlogFeed
    ? max(1, min(100, (int)($feedBlog['feed_item_limit'] ?? 20)))
    : 20;
$channelTitle = $isBlogFeed
    ? trim((string)($feedBlog['meta_title'] ?? '')) ?: ((string)$feedBlog['name'] . ' – ' . $siteName)
    : $siteName;
$channelLink = $isBlogFeed ? blogIndexUrl($feedBlog) : siteUrl('/index.php');
$channelDescription = $isBlogFeed
    ? trim((string)($feedBlog['rss_subtitle'] ?? ''))
    : trim((string)$siteDesc);
if ($channelDescription === '') {
    $channelDescription = $isBlogFeed
        ? trim((string)($feedBlog['meta_description'] ?? ''))
        : trim((string)$siteDesc);
}
if ($channelDescription === '') {
    $channelDescription = $isBlogFeed
        ? trim((string)($feedBlog['description'] ?? ''))
        : $channelTitle;
}
if ($channelDescription === '') {
    $channelDescription = $channelTitle;
}
$selfUrl = $isBlogFeed ? blogFeedUrl($feedBlog) : siteUrl('/feed.php');

if (is_array($feedCategory)) {
    $channelTitle = 'Kategorie ' . (string)$feedCategory['name'] . ' – ' . (string)$feedBlog['name'];
    $channelLink = blogCategoryUrl($feedBlog, $feedCategory);
    $taxonomyDescription = trim((string)($feedCategory['meta_description'] ?? ''));
    if ($taxonomyDescription === '') {
        $taxonomyDescription = normalizePlainText((string)($feedCategory['description'] ?? ''));
    }
    if ($taxonomyDescription !== '') {
        $channelDescription = $taxonomyDescription;
    }
    $selfUrl = blogCategoryFeedUrl($feedBlog, $feedCategory);
} elseif (is_array($feedTag)) {
    $channelTitle = 'Štítek #' . (string)$feedTag['name'] . ' – ' . (string)$feedBlog['name'];
    $channelLink = blogTagUrl($feedBlog, $feedTag);
    $taxonomyDescription = trim((string)($feedTag['meta_description'] ?? ''));
    if ($taxonomyDescription === '') {
        $taxonomyDescription = normalizePlainText((string)($feedTag['description'] ?? ''));
    }
    if ($taxonomyDescription !== '') {
        $channelDescription = $taxonomyDescription;
    }
    $selfUrl = blogTagFeedUrl($feedBlog, $feedTag);
}
sendContentTypeNoSniffHeaders('application/rss+xml; charset=UTF-8');
if ($isHeadRequest) {
    exit;
}

// Před odstraněním značek oddělíme odstavce a řádky, nikoli slova uvnitř zvýraznění.
$separateBlocks = static function (string $html): string {
    return preg_replace('~</(?:p|div|li|h[1-6]|blockquote|td|th|tr)>|<br\s*/?>~i', ' ', $html) ?? $html;
};
$feedItems = [];
if (isModuleEnabled('blog')) {
    $articleWhere = [
        "a.status = 'published'",
        'a.deleted_at IS NULL',
        "TRIM(b.slug) <> ''",
        '(a.publish_at IS NULL OR a.publish_at <= NOW()) AND (a.unpublish_at IS NULL OR a.unpublish_at > NOW())',
    ];
    $articleParams = [];

    if ($feedBlogId !== null) {
        $articleWhere[] = 'a.blog_id = ?';
        $articleParams[] = $feedBlogId;
    }

    if (is_array($feedCategory)) {
        $categoryIds = categoryWithChildrenIds($pdo, (int)$feedCategory['id']);
        if ($categoryIds === []) {
            $categoryIds = [(int)$feedCategory['id']];
        }
        $categoryPlaceholders = implode(',', array_fill(0, count($categoryIds), '?'));
        $articleWhere[] = "a.category_id IN (
            SELECT c.id FROM cms_categories c
            WHERE c.blog_id = a.blog_id AND c.id IN ({$categoryPlaceholders})
        )";
        foreach ($categoryIds as $categoryId) {
            $articleParams[] = $categoryId;
        }
    } elseif (is_array($feedTag)) {
        $articleWhere[] = 'EXISTS (
            SELECT 1
            FROM cms_article_tags at2
            WHERE at2.article_id = a.id AND at2.tag_id = ?
        )';
        $articleParams[] = (int)$feedTag['id'];
    }

    $articleStmt = $pdo->prepare(
        "SELECT a.id, a.title, a.slug, a.perex, a.content, a.blog_id, b.slug AS blog_slug,
                UNIX_TIMESTAMP(COALESCE(a.publish_at, a.created_at)) AS published_ts
         FROM cms_articles a
         INNER JOIN cms_blogs b ON b.id = a.blog_id
         WHERE " . implode(' AND ', $articleWhere) . "
         ORDER BY COALESCE(a.publish_at, a.created_at) DESC, a.id DESC
         LIMIT ?"
    );
    $articleParams[] = $feedItemLimit;
    $articleStmt->execute($articleParams);
    foreach ($articleStmt as $article) {
        $perex = trim((string)($article['perex'] ?? ''));
        $title = trim((string)$article['title']);
        $feedItems[] = [
            'title' => $title !== '' ? $title : 'Článek č. ' . (int)$article['id'],
            'link' => articlePublicUrl($article),
            'published' => (int)$article['published_ts'],
            'description' => $perex !== '' ? $perex : articleExcerpt($separateBlocks((string)$article['content']), 300),
        ];
    }
}

if (!$isBlogFeed && isModuleEnabled('news')) {
    $newsStmt = $pdo->prepare(
        "SELECT id, title, slug, content, UNIX_TIMESTAMP(COALESCE(publish_at, created_at)) AS published_ts
         FROM cms_news
         WHERE " . newsPublicVisibilitySql() . "
         ORDER BY COALESCE(publish_at, created_at) DESC, id DESC
         LIMIT ?"
    );
    $newsStmt->execute([20]);
    foreach ($newsStmt as $newsItem) {
        $content = $separateBlocks((string)$newsItem['content']);
        $feedItems[] = [
            'title' => newsTitleCandidate((string)$newsItem['title'], $content),
            'link' => newsPublicUrl($newsItem),
            'published' => (int)$newsItem['published_ts'],
            'description' => newsExcerpt($content, 300),
        ];
    }
    // Limit platí pro každý modul zvlášť. Při shodě času zachová PHP 8 pořadí z SQL.
    usort($feedItems, static fn (array $a, array $b): int => $b['published'] <=> $a['published']);
}

echo '<?xml version="1.0" encoding="UTF-8"?>';
?><rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
<channel>
  <title><?= feedXml($channelTitle) ?></title>
  <link><?= feedXml($channelLink) ?></link>
  <description><?= feedXml($channelDescription) ?></description>
  <language>cs</language>
  <atom:link href="<?= feedXml($selfUrl) ?>" rel="self" type="application/rss+xml"/>

<?php foreach ($feedItems as $item): ?>
  <item>
    <title><?= feedXml($item['title']) ?></title>
    <link><?= feedXml($item['link']) ?></link>
    <guid isPermaLink="true"><?= feedXml($item['link']) ?></guid>
    <?php if ($item['published'] > 0): ?>
    <pubDate><?= gmdate(DATE_RSS, $item['published']) ?></pubDate>
    <?php endif; ?>
    <?php if ($item['description'] !== ''): ?>
    <description><?= feedXml($item['description']) ?></description>
    <?php endif; ?>
  </item>
<?php endforeach; ?>

</channel>
</rss>
