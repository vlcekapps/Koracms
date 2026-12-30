<?php
require_once __DIR__ . '/db.php';

$isHeadRequest = requireReadOnlyHttpMethod();
checkMaintenanceMode('text');

$pdo = db_connect();
$isFeedBlogSlug = static fn (string $slug): bool => $slug !== '' && slugify($slug) === $slug
    && !in_array($slug, reservedBlogSlugs(), true);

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
$legacyBlog = null;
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
    if (!isModuleEnabled('blog') || !$isFeedBlogSlug($feedBlogSlug)) {
        sendReadOnlyNotFoundResponse('Blog nebyl nalezen.', $isHeadRequest);
    }
    $feedBlog = getBlogBySlug($feedBlogSlug);
    if (!$feedBlog) {
        $legacyBlog = getBlogByLegacySlug($feedBlogSlug);
        if (!$legacyBlog || !$isFeedBlogSlug((string)$legacyBlog['slug']) || $legacyBlog['slug'] === $feedBlogSlug) {
            sendReadOnlyNotFoundResponse('Blog nebyl nalezen.', $isHeadRequest);
        }
        $feedBlog = $legacyBlog;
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
    if (!$feedCategory || $feedCategory['slug'] !== $feedCategorySlug) {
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
    if (!$feedTag || $feedTag['slug'] !== $feedTagSlug) {
        sendReadOnlyNotFoundResponse('Štítek nebyl nalezen.', $isHeadRequest);
    }
}

if ($legacyBlog !== null) {
    $target = internalRedirectTarget(blogFeedPath($legacyBlog, $feedCategorySlug, $feedTagSlug));
    if ($target === '') {
        sendReadOnlyNotFoundResponse('Blog nebyl nalezen.', $isHeadRequest);
    }
    header('Location: ' . $target, true, 301);
    exit;
}

sendContentTypeNoSniffHeaders('application/rss+xml; charset=UTF-8');
if ($isHeadRequest) {
    exit;
}

$feedLabel = static function (string $value, string $fallback = ''): string {
    $label = trim(preg_replace('/[\s\p{Cc}\x{200B}\x{FEFF}]+/u', ' ', $value) ?? '');
    return $label !== '' ? $label : $fallback;
};

// Stejný Markdown jako na detailu, ale bez spouštění formulářů a dalších dynamických vložek.
require_once __DIR__ . '/lib/Parsedown.php';
$markdown = new Parsedown();
$feedMarkup = static function (string $source) use ($markdown): string {
    if ($source === '') {
        return '';
    }
    $source = preg_replace('~<(script|style|template|iframe)\b[^>]*>.*?(?:</\1\s*>|\z)~is', ' ', $source) ?? '';
    $source = preg_replace(
        '~\[(audio|video|gallery|pdf|form|poll|download|podcast|podcast_episode|place|event|board|recipe)(?:\s+[^\]]*)?\].*?\[/\1\]~is',
        ' ',
        $source
    ) ?? '';
    $source = preg_replace('~\[/?code(?:\s+[^\]]*)?\]~i', ' ', $source) ?? '';
    $html = $markdown->text($source);
    // Oddělit bloky i řádky, nikoli slabiky uvnitř zvýraznění.
    return preg_replace('~</?(?:p|div|li|h[1-6]|blockquote|td|th|tr|br|hr|pre|section|dt|dd|figcaption)\b~i', ' $0', $html) ?? '';
};

$siteName = $feedLabel(getSetting('site_name', 'Kora CMS'), 'Kora CMS');
$isBlogFeed = $feedBlogId !== null;
$feedItemLimit = $isBlogFeed
    ? max(1, min(100, (int)($feedBlog['feed_item_limit'] ?? 20)))
    : 20;
$blogName = $feedLabel((string)($feedBlog['name'] ?? ''), $feedBlogSlug);
$channelTitle = $isBlogFeed
    ? $feedLabel((string)($feedBlog['meta_title'] ?? ''), $blogName . ' – ' . $siteName)
    : $siteName;
$channelLink = $isBlogFeed ? blogIndexUrl($feedBlog) : siteUrl('/index.php');
if ($feedBlogSlug === 'blog' && $feedBlogId !== (int)(getDefaultBlog()['id'] ?? 0)) {
    $channelLink = appendUrlQuery($channelLink, ['blog_id' => $feedBlogId]);
}
$selfUrl = $isBlogFeed ? blogFeedUrl($feedBlog) : siteUrl('/feed.php');

if (is_array($feedCategory)) {
    $channelTitle = 'Kategorie ' . $feedLabel((string)$feedCategory['name'], $feedCategorySlug) . ' – ' . $blogName;
    $channelLink = blogCategoryUrl($feedBlog, $feedCategory);
    $selfUrl = blogCategoryFeedUrl($feedBlog, $feedCategory);
} elseif (is_array($feedTag)) {
    $channelTitle = 'Štítek #' . $feedLabel((string)$feedTag['name'], $feedTagSlug) . ' – ' . $blogName;
    $channelLink = blogTagUrl($feedBlog, $feedTag);
    $selfUrl = blogTagFeedUrl($feedBlog, $feedTag);
}

$taxonomy = $feedCategory ?? $feedTag;
$channelDescription = $channelTitle;
$descriptions = $isBlogFeed
    ? [
        $taxonomy['meta_description'] ?? '',
        $taxonomy['description'] ?? '',
        $feedBlog['rss_subtitle'] ?? '',
        $feedBlog['meta_description'] ?? '',
        $feedBlog['description'] ?? '',
    ]
    : [getSetting('site_description', '')];
foreach ($descriptions as $description) {
    if ($description !== '') {
        $plain = $feedLabel(normalizePlainText($feedMarkup((string)$description)));
        if ($plain !== '') {
            $channelDescription = $plain;
            break;
        }
    }
}

// Prázdný slug dovoluje odkaz přes ID. Přepsání vadného slugu může otevřít jinou položku.
// Další dávku čteme jen tehdy, když vyřazené řádky zabraly místo v limitu.
$feedRows = static function (PDOStatement $stmt, array $params, int $limit) use ($isFeedBlogSlug): Generator {
    $remaining = $limit;
    $offset = 0;
    do {
        $stmt->execute([...$params, $limit, $offset]);
        $count = 0;
        foreach ($stmt as $row) {
            $count++;
            $slug = (string)($row['slug'] ?? '');
            if ((int)$row['id'] <= 0 || ($slug !== '' && slugify($slug) !== $slug)
                || (isset($row['blog_slug']) && !$isFeedBlogSlug((string)$row['blog_slug']))) {
                continue;
            }
            yield $row;
            if (--$remaining === 0) {
                $stmt->closeCursor();
                return;
            }
        }
        $offset += $count;
    } while ($count === $limit);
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
         LIMIT ? OFFSET ?"
    );
    foreach ($feedRows($articleStmt, $articleParams, $feedItemLimit) as $article) {
        $perex = $feedLabel(articleExcerpt($feedMarkup((string)($article['perex'] ?? '')), 300));
        $feedItems[] = [
            'title' => $feedLabel((string)$article['title'], 'Článek č. ' . (int)$article['id']),
            'link' => articlePublicUrl($article),
            'published' => (int)$article['published_ts'],
            'description' => $perex !== '' ? $perex : $feedLabel(articleExcerpt($feedMarkup((string)$article['content']), 300)),
        ];
    }
}

if (!$isBlogFeed && isModuleEnabled('news')) {
    $newsStmt = $pdo->prepare(
        "SELECT id, title, slug, content, UNIX_TIMESTAMP(COALESCE(publish_at, created_at)) AS published_ts
         FROM cms_news
         WHERE " . newsPublicVisibilitySql() . "
         ORDER BY COALESCE(publish_at, created_at) DESC, id DESC
         LIMIT ? OFFSET ?"
    );
    foreach ($feedRows($newsStmt, [], $feedItemLimit) as $newsItem) {
        $content = $feedMarkup((string)$newsItem['content']);
        $description = $feedLabel(newsExcerpt($content, 300));
        $title = $feedLabel((string)$newsItem['title']);
        if ($title === '' && $description === '') {
            $title = 'Novinka č. ' . (int)$newsItem['id'];
        }
        $feedItems[] = [
            'title' => $feedLabel(newsTitleCandidate($title, $content), 'Novinka č. ' . (int)$newsItem['id']),
            'link' => newsPublicUrl($newsItem),
            'published' => (int)$newsItem['published_ts'],
            'description' => $description,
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
    <?php // Čtečky zpracovávají popis položky po dekódování XML ještě jako HTML.?>
    <description><?= feedXml(htmlspecialchars($item['description'], ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8')) ?></description>
    <?php endif; ?>
  </item>
<?php endforeach; ?>

</channel>
</rss>
