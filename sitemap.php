<?php
require_once __DIR__ . '/db.php';

$isHeadRequest = requireReadOnlyHttpMethod();
checkMaintenanceMode('text');

function sitemapUnavailable(bool $isHeadRequest): void
{
    http_response_code(503);
    sendNoStoreNoIndexHeaders();
    sendReadOnlyContentHeaders('text/plain; charset=UTF-8', $isHeadRequest);
    echo 'Mapa webu není dočasně dostupná. Zkuste to prosím později.';
}

try {
    $pdo = db_connect();
} catch (\PDOException $e) {
    koraLog('error', 'sitemap connection failed', ['exception' => $e]);
    sitemapUnavailable($isHeadRequest);
    return;
}

// Základ se opakuje v každé adrese. Ani při chybné konfiguraci nezveřejnit údaje z něj.
$sitemapRoot = siteUrl('/');
$rootParts = parse_url($sitemapRoot);
if ($rootParts === false || !in_array(strtolower($rootParts['scheme'] ?? ''), ['http', 'https'], true)
    || ($rootParts['host'] ?? '') === '' || isset($rootParts['user']) || isset($rootParts['pass'])
    || isset($rootParts['query']) || isset($rootParts['fragment'])
    || preg_match('/[\x00-\x20\x7f\\\\]/', $sitemapRoot)) {
    koraLog('error', 'sitemap invalid site URL', []);
    sitemapUnavailable($isHeadRequest);
    return;
}
sendReadOnlyContentHeaders('application/xml; charset=UTF-8', $isHeadRequest);

function sitemapLastmod(?string $value): string
{
    // Databázové DATE a DATETIME: nenormalizovat nulová či neplatná data na jiný den.
    $value = trim((string)$value);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?: (?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d{1,6})?)?$/D', $value, $parts) !== 1
        || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) {
        return '';
    }
    return substr($value, 0, 10);
}

function sitemapHasRouteSlug(string $slug): bool
{
    return $slug !== '' && slugify($slug) === $slug;
}

/** @param array<string, mixed> $row Pouze detaily, které skutečně obslouží i ?id=. */
function sitemapHasDetailRoute(array $row): bool
{
    $slug = (string)($row['slug'] ?? '');
    if ($slug !== '') {
        return sitemapHasRouteSlug($slug);
    }
    return filter_var($row['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false;
}

/** @param array<string, mixed> $blog */
function sitemapBlogScriptUrl(string $url, array $blog): string
{
    // Skripty /blog/index.php a /blog/series.php bez kontextu otevřou první blog podle řazení.
    if ($blog['slug'] === 'blog' && (int)$blog['id'] !== (int)(getDefaultBlog()['id'] ?? 0)) {
        return appendUrlQuery($url, ['blog_id' => (int)$blog['id']]);
    }
    return $url;
}

function sitemapWriteUrl(string $location, string $changefreq, string $priority, string $lastmod = ''): void
{
    static $seen = [];
    if ($location === '' || isset($seen[$location])) {
        return;
    }
    $seen[$location] = true;
    echo "  <url>\n";
    echo '    <loc>' . h($location) . "</loc>\n";
    if ($lastmod !== '') {
        echo '    <lastmod>' . h($lastmod) . "</lastmod>\n";
    }
    echo '    <changefreq>' . h($changefreq) . "</changefreq>\n";
    echo '    <priority>' . h($priority) . "</priority>\n";
    echo "  </url>\n";
}

function sitemapLogSectionError(string $section, \Throwable $e): void
{
    koraLog('warning', 'sitemap section query failed', ['section' => $section, 'exception' => $e]);
}

echo '<?xml version="1.0" encoding="UTF-8"?>';
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php
sitemapWriteUrl($sitemapRoot, 'daily', '1.0');

$sitemapBlogs = [];
if (isModuleEnabled('blog')) {
    // Přepis /aplikace má stejně jako adresáře modulů přednost před blog_router.php.
    $reservedSlugs = reservedBlogSlugs();
    foreach (getAllBlogs() as $sitemapBlog) {
        if ((int)$sitemapBlog['id'] > 0 && sitemapHasRouteSlug((string)$sitemapBlog['slug'])
            && !in_array($sitemapBlog['slug'], $reservedSlugs, true)) {
            $sitemapBlogs[(int)$sitemapBlog['id']] = $sitemapBlog;
        }
    }
}

try {
    // Bez ID stránky se pagePublicUrl() nepokouší znovu dohledat blog globální stránky.
    $pages = $pdo->query(
        "SELECT p.slug, p.blog_id, " . contentModifiedDateSql('p') . " AS sitemap_lastmod
         FROM cms_pages p
         WHERE p.status = 'published' AND p.is_published = 1 AND p.deleted_at IS NULL
           AND (p.publish_at IS NULL OR p.publish_at <= NOW())
           AND (p.unpublish_at IS NULL OR p.unpublish_at > NOW())"
         . ($sitemapBlogs === [] ? ' AND p.blog_id IS NULL' : '') . "
         ORDER BY p.nav_order, p.title"
    )->fetchAll();
    foreach ($pages as $page) {
        if (!sitemapHasRouteSlug((string)$page['slug'])
            || ($page['blog_id'] !== null && !isset($sitemapBlogs[(int)$page['blog_id']]))) {
            continue;
        }
        sitemapWriteUrl(pagePublicUrl($page), 'monthly', '0.8', sitemapLastmod((string)($page['sitemap_lastmod'] ?? '')));
    }
} catch (\PDOException $e) {
    sitemapLogSectionError('pages', $e);
}

try {
    // updated_at účtu se mění i při změnách hesla a dalších neveřejných údajů.
    $authors = $pdo->query(
        "SELECT author_slug, author_public_enabled, is_confirmed, role
         FROM cms_users
         WHERE " . authorPublicVisibilitySql() . "
         ORDER BY author_slug"
    )->fetchAll();
    $hasAuthorIndex = false;
    foreach ($authors as $author) {
        $authorUrl = authorPublicUrl($author);
        if ($authorUrl === '' || !sitemapHasRouteSlug((string)$author['author_slug'])) {
            continue;
        }
        if (!$hasAuthorIndex) {
            sitemapWriteUrl(authorIndexUrl(), 'weekly', '0.6');
            $hasAuthorIndex = true;
        }
        sitemapWriteUrl($authorUrl, 'monthly', '0.5');
    }
} catch (\PDOException $e) {
    sitemapLogSectionError('authors', $e);
}

if ($sitemapBlogs !== []) {
    try {
        $articles = $pdo->query(
            "SELECT a.id, a.slug, a.blog_id, " . contentModifiedDateSql('a') . " AS sitemap_lastmod, b.slug AS blog_slug
             FROM cms_articles a
             INNER JOIN cms_blogs b ON b.id = a.blog_id
             WHERE a.deleted_at IS NULL AND a.status = 'published' AND (a.publish_at IS NULL OR a.publish_at <= NOW()) AND (a.unpublish_at IS NULL OR a.unpublish_at > NOW())
             ORDER BY " . contentPublicationDateSql('a') . " DESC, a.id DESC"
        )->fetchAll();
        foreach ($sitemapBlogs as $sitemapBlog) {
            sitemapWriteUrl(sitemapBlogScriptUrl(blogIndexUrl($sitemapBlog), $sitemapBlog), 'daily', '0.8');
        }
        foreach ($articles as $article) {
            if (!isset($sitemapBlogs[(int)$article['blog_id']]) || !sitemapHasRouteSlug((string)$article['slug'])) {
                continue;
            }
            sitemapWriteUrl(articlePublicUrl($article), 'weekly', '0.7', sitemapLastmod((string)($article['sitemap_lastmod'] ?? '')));
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('blog', $e);
    }

    try {
        $categoryList = $pdo->query(
            "SELECT c.id, c.name, c.slug, c.blog_id,
                    GREATEST(
                        COALESCE(c.updated_at, c.created_at),
                        COALESCE(MAX(" . contentModifiedDateSql('a') . "), c.updated_at, c.created_at)
                    ) AS sitemap_lastmod
             FROM cms_categories c
             INNER JOIN cms_blogs b ON b.id = c.blog_id
             LEFT JOIN cms_categories child ON child.parent_id = c.id AND child.blog_id = c.blog_id
             INNER JOIN cms_articles a ON a.blog_id = c.blog_id
                AND (a.category_id = c.id OR a.category_id = child.id)
                AND a.deleted_at IS NULL
                AND a.status = 'published'
                AND (a.publish_at IS NULL OR a.publish_at <= NOW()) AND (a.unpublish_at IS NULL OR a.unpublish_at > NOW())
             WHERE c.slug <> ''
             GROUP BY c.id, c.name, c.slug, c.blog_id, b.sort_order, c.created_at, c.updated_at
             ORDER BY b.sort_order ASC, c.name ASC"
        )->fetchAll();
        foreach ($categoryList as $category) {
            $categoryBlog = $sitemapBlogs[(int)$category['blog_id']] ?? null;
            if ($categoryBlog === null || !sitemapHasRouteSlug((string)$category['slug'])) {
                continue;
            }
            sitemapWriteUrl(
                blogCategoryUrl($categoryBlog, $category),
                'weekly',
                '0.5',
                sitemapLastmod((string)($category['sitemap_lastmod'] ?? ''))
            );
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('blog_categories', $e);
    }

    try {
        $tagList = $pdo->query(
            "SELECT t.id, t.name, t.slug, t.blog_id,
                    GREATEST(
                        COALESCE(t.updated_at, t.created_at),
                        COALESCE(MAX(" . contentModifiedDateSql('a') . "), t.updated_at, t.created_at)
                    ) AS sitemap_lastmod
             FROM cms_tags t
             INNER JOIN cms_blogs b ON b.id = t.blog_id
             INNER JOIN cms_article_tags at2 ON at2.tag_id = t.id
             INNER JOIN cms_articles a ON a.id = at2.article_id
                AND a.blog_id = t.blog_id
                AND a.deleted_at IS NULL
                AND a.status = 'published'
                AND (a.publish_at IS NULL OR a.publish_at <= NOW()) AND (a.unpublish_at IS NULL OR a.unpublish_at > NOW())
             WHERE t.slug <> ''
             GROUP BY t.id, t.name, t.slug, t.blog_id, b.sort_order, t.created_at, t.updated_at
             ORDER BY b.sort_order ASC, t.name ASC"
        )->fetchAll();
        foreach ($tagList as $tag) {
            $tagBlog = $sitemapBlogs[(int)$tag['blog_id']] ?? null;
            if ($tagBlog === null || !sitemapHasRouteSlug((string)$tag['slug'])) {
                continue;
            }
            sitemapWriteUrl(
                blogTagUrl($tagBlog, $tag),
                'weekly',
                '0.5',
                sitemapLastmod((string)($tag['sitemap_lastmod'] ?? ''))
            );
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('blog_tags', $e);
    }

    try {
        $seriesList = $pdo->query(
            "SELECT s.id, s.slug, s.blog_id, COALESCE(s.updated_at, s.created_at) AS sitemap_lastmod
             FROM cms_blog_series s
             INNER JOIN cms_blogs b ON b.id = s.blog_id
             WHERE s.is_active = 1
               AND EXISTS (
                   SELECT 1
                   FROM cms_blog_series_items si
                   INNER JOIN cms_articles a ON a.id = si.article_id
                   WHERE si.series_id = s.id
                     AND a.blog_id = s.blog_id
                     AND a.deleted_at IS NULL
                     AND a.status = 'published'
                     AND (a.publish_at IS NULL OR a.publish_at <= NOW()) AND (a.unpublish_at IS NULL OR a.unpublish_at > NOW())
               )
             ORDER BY b.sort_order ASC, s.sort_order ASC, s.title ASC"
        )->fetchAll();
        foreach ($seriesList as $series) {
            $seriesBlog = $sitemapBlogs[(int)$series['blog_id']] ?? null;
            if ($seriesBlog === null || !sitemapHasRouteSlug((string)$series['slug'])) {
                continue;
            }
            sitemapWriteUrl(
                sitemapBlogScriptUrl(blogSeriesUrl($seriesBlog, $series), $seriesBlog),
                'weekly',
                '0.6',
                sitemapLastmod((string)($series['sitemap_lastmod'] ?? ''))
            );
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('blog_series', $e);
    }

    try {
        $archiveList = $pdo->query(
            "SELECT DATE_FORMAT(" . contentPublicationDateSql('a') . ", '%Y-%m') AS archive_key,
                    a.blog_id,
                    MAX(" . contentModifiedDateSql('a') . ") AS sitemap_lastmod
             FROM cms_articles a
             INNER JOIN cms_blogs b ON b.id = a.blog_id
             WHERE a.deleted_at IS NULL
               AND a.status = 'published'
               AND (a.publish_at IS NULL OR a.publish_at <= NOW()) AND (a.unpublish_at IS NULL OR a.unpublish_at > NOW())
             GROUP BY archive_key, a.blog_id, b.sort_order
             ORDER BY b.sort_order ASC, archive_key DESC"
        )->fetchAll();
        foreach ($archiveList as $archive) {
            $archiveBlog = $sitemapBlogs[(int)$archive['blog_id']] ?? null;
            $archiveKey = normalizeBlogArchiveKey((string)($archive['archive_key'] ?? ''));
            if ($archiveBlog === null || $archiveKey === '') {
                continue;
            }
            sitemapWriteUrl(
                blogArchiveUrl($archiveBlog, $archiveKey),
                'monthly',
                '0.4',
                sitemapLastmod((string)($archive['sitemap_lastmod'] ?? ''))
            );
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('blog_archives', $e);
    }
}

if (isModuleEnabled('news')) {
    try {
        $newsItems = $pdo->query(
            "SELECT id, slug, " . contentModifiedDateSql() . " AS sitemap_lastmod
             FROM cms_news
             WHERE " . newsPublicVisibilitySql() . "
             ORDER BY created_at DESC"
        )->fetchAll();
        sitemapWriteUrl(siteUrl('/news/'), 'weekly', '0.6');
        foreach ($newsItems as $newsItem) {
            if (!sitemapHasDetailRoute($newsItem)) {
                continue;
            }
            sitemapWriteUrl(newsPublicUrl($newsItem), 'monthly', '0.5', sitemapLastmod((string)($newsItem['sitemap_lastmod'] ?? '')));
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('news', $e);
    }
}

if (isModuleEnabled('chat')) {
    try {
        $chatTopics = $pdo->query(
            "SELECT t.id, t.slug,
                    GREATEST(
                        COALESCE(t.updated_at, t.created_at),
                        COALESCE(MAX(COALESCE(c.updated_at, c.created_at)), t.updated_at, t.created_at)
                    ) AS sitemap_lastmod
             FROM cms_chat_topics t
             INNER JOIN cms_chat c ON c.topic_id = t.id
                AND c.conversation_type = 'public'
                AND c.public_visibility = 'approved'
                AND LENGTH(c.reference_code) = 0
             WHERE t.is_active = 1
             GROUP BY t.id, t.name, t.slug, t.sort_order, t.created_at, t.updated_at
             ORDER BY t.sort_order ASC, t.name ASC"
        )->fetchAll();
        sitemapWriteUrl(siteUrl('/chat/'), 'weekly', '0.5');
        foreach ($chatTopics as $topic) {
            if (!sitemapHasRouteSlug((string)$topic['slug'])) {
                continue;
            }
            sitemapWriteUrl(
                siteUrl('/chat/tema/' . rawurlencode((string)$topic['slug'])),
                'weekly',
                '0.4',
                sitemapLastmod((string)($topic['sitemap_lastmod'] ?? ''))
            );
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('chat_topics', $e);
    }
}

if (isModuleEnabled('board')) {
    try {
        $documents = $pdo->query(
            "SELECT id, slug, COALESCE(created_at, CONCAT(posted_date, ' 00:00:00')) AS sitemap_lastmod
             FROM cms_board
             WHERE " . boardPublicVisibilitySql() . "
             ORDER BY posted_date DESC, id DESC"
        )->fetchAll();
        sitemapWriteUrl(siteUrl('/board/'), 'weekly', '0.6');
        foreach ($documents as $document) {
            if (!sitemapHasDetailRoute($document)) {
                continue;
            }
            sitemapWriteUrl(boardPublicUrl($document), 'monthly', '0.5', sitemapLastmod((string)($document['sitemap_lastmod'] ?? '')));
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('board', $e);
    }

    try {
        $boardCategories = $pdo->query(
            "SELECT c.id, c.name, c.slug,
                    GREATEST(
                        COALESCE(c.updated_at, c.created_at),
                        COALESCE(MAX(b.created_at), COALESCE(c.updated_at, c.created_at))
                    ) AS sitemap_lastmod
             FROM cms_board_categories c
             INNER JOIN cms_board b ON b.category_id = c.id
                AND " . boardPublicVisibilitySql('b') . "
             WHERE c.slug <> ''
             GROUP BY c.id, c.name, c.slug, c.sort_order, c.created_at, c.updated_at
             ORDER BY c.sort_order ASC, c.name ASC"
        )->fetchAll();
        foreach ($boardCategories as $category) {
            if (!sitemapHasRouteSlug((string)$category['slug'])) {
                continue;
            }
            sitemapWriteUrl(
                boardCategoryUrl($category),
                'weekly',
                '0.5',
                sitemapLastmod((string)($category['sitemap_lastmod'] ?? ''))
            );
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('board_categories', $e);
    }
}

if (isModuleEnabled('downloads')) {
    try {
        $downloads = $pdo->query(
            "SELECT id, slug, COALESCE(updated_at, created_at) AS sitemap_lastmod
             FROM cms_downloads
             WHERE " . downloadPublicVisibilitySql() . "
             ORDER BY created_at DESC, id DESC"
        )->fetchAll();
        sitemapWriteUrl(siteUrl('/downloads/'), 'weekly', '0.6');
        foreach ($downloads as $download) {
            if (!sitemapHasDetailRoute($download)) {
                continue;
            }
            sitemapWriteUrl(downloadPublicUrl($download), 'monthly', '0.5', sitemapLastmod((string)($download['sitemap_lastmod'] ?? '')));
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('downloads', $e);
    }

    try {
        $downloadCategories = $pdo->query(
            "SELECT c.id, c.slug, COALESCE(c.updated_at, c.created_at) AS sitemap_lastmod
             FROM cms_dl_categories c
             WHERE c.slug <> ''
               AND EXISTS (
                   SELECT 1
                   FROM cms_downloads d
                   WHERE d.dl_category_id = c.id
                     AND " . downloadPublicVisibilitySql('d') . "
               )
             ORDER BY c.name"
        )->fetchAll();
        foreach ($downloadCategories as $category) {
            if (!sitemapHasRouteSlug((string)$category['slug'])) {
                continue;
            }
            sitemapWriteUrl(downloadCategoryUrl($category), 'weekly', '0.5', sitemapLastmod((string)($category['sitemap_lastmod'] ?? '')));
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('download_categories', $e);
    }

    try {
        $downloadSeries = $pdo->query(
            "SELECT s.id, s.slug, COALESCE(s.updated_at, s.created_at) AS sitemap_lastmod
             FROM cms_download_series s
             WHERE s.is_active = 1
               AND s.slug <> ''
               AND EXISTS (
                   SELECT 1
                   FROM cms_downloads d
                   WHERE d.download_series_id = s.id
                     AND " . downloadPublicVisibilitySql('d') . "
               )
             ORDER BY s.sort_order, s.title"
        )->fetchAll();
        foreach ($downloadSeries as $series) {
            if (!sitemapHasRouteSlug((string)$series['slug'])) {
                continue;
            }
            sitemapWriteUrl(downloadSeriesUrl($series), 'weekly', '0.5', sitemapLastmod((string)($series['sitemap_lastmod'] ?? '')));
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('download_series', $e);
    }
}

if (isModuleEnabled('appmarket')) {
    try {
        $appmarketApps = $pdo->query(
            "SELECT a.id, a.slug, COALESCE(a.updated_at, a.published_at, a.created_at) AS sitemap_lastmod
             FROM cms_appmarket_apps a
             WHERE " . appmarketAppPublicVisibilitySql('a') . "
               AND EXISTS (
                   SELECT 1
                   FROM cms_appmarket_releases r
                   WHERE r.app_id = a.id
                     AND " . appmarketReleasePublicVisibilitySql('r') . "
               )
             ORDER BY a.is_featured DESC, a.sort_order, a.name"
        )->fetchAll();
        sitemapWriteUrl(siteUrl('/aplikace'), 'weekly', '0.6');
        foreach ($appmarketApps as $appmarketApp) {
            if (!sitemapHasRouteSlug((string)$appmarketApp['slug'])) {
                continue;
            }
            sitemapWriteUrl(
                seoCanonicalUrl(appmarketAppPath($appmarketApp)),
                'weekly',
                '0.6',
                sitemapLastmod((string)($appmarketApp['sitemap_lastmod'] ?? ''))
            );
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('appmarket_apps', $e);
    }

    try {
        $appmarketReleases = $pdo->query(
            "SELECT r.version_code,
                    a.slug,
                    COALESCE(r.updated_at, r.published_at, r.created_at) AS sitemap_lastmod
             FROM cms_appmarket_releases r
             INNER JOIN cms_appmarket_apps a ON a.id = r.app_id
             WHERE " . appmarketAppPublicVisibilitySql('a') . "
               AND " . appmarketReleasePublicVisibilitySql('r') . "
             ORDER BY r.published_at DESC, r.id DESC"
        )->fetchAll();
        foreach ($appmarketReleases as $appmarketRelease) {
            $versionCode = filter_var($appmarketRelease['version_code'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!sitemapHasRouteSlug((string)$appmarketRelease['slug']) || $versionCode === false) {
                continue;
            }
            sitemapWriteUrl(
                seoCanonicalUrl(appmarketReleasePath(
                    (string)$appmarketRelease['slug'],
                    $versionCode
                )),
                'monthly',
                '0.5',
                sitemapLastmod((string)($appmarketRelease['sitemap_lastmod'] ?? ''))
            );
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('appmarket_releases', $e);
    }
}

if (isModuleEnabled('faq')) {
    try {
        $faqCategories = faqSitemapCategories($pdo);
        sitemapWriteUrl(siteUrl('/faq/'), 'weekly', '0.6');
        foreach ($faqCategories as $category) {
            if (!sitemapHasRouteSlug((string)$category['slug'])) {
                continue;
            }
            sitemapWriteUrl(
                faqCategoryUrl($category),
                'weekly',
                '0.5',
                sitemapLastmod((string)($category['sitemap_lastmod'] ?? ''))
            );
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('faq_categories', $e);
    }

    try {
        $faqs = $pdo->query(
            "SELECT id, slug, COALESCE(updated_at, created_at) AS sitemap_lastmod
             FROM cms_faqs
             WHERE " . faqPublicVisibilitySql() . "
             ORDER BY created_at DESC, id DESC"
        )->fetchAll();
        foreach ($faqs as $faq) {
            if (!sitemapHasDetailRoute($faq)) {
                continue;
            }
            sitemapWriteUrl(faqPublicUrl($faq), 'monthly', '0.5', sitemapLastmod((string)($faq['sitemap_lastmod'] ?? '')));
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('faq', $e);
    }
}

if (isModuleEnabled('food')) {
    try {
        $foodCards = $pdo->query(
            "SELECT id, slug, COALESCE(updated_at, created_at, valid_from) AS sitemap_lastmod
             FROM cms_food_cards
             WHERE " . foodCardPublicVisibilitySql() . "
             ORDER BY COALESCE(valid_from, created_at) DESC, id DESC"
        )->fetchAll();
        sitemapWriteUrl(siteUrl('/food/'), 'weekly', '0.6');
        sitemapWriteUrl(siteUrl('/food/archive.php'), 'weekly', '0.5');
        foreach ($foodCards as $foodCard) {
            if (!sitemapHasDetailRoute($foodCard)) {
                continue;
            }
            sitemapWriteUrl(foodCardPublicUrl($foodCard), 'monthly', '0.5', sitemapLastmod((string)($foodCard['sitemap_lastmod'] ?? '')));
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('food', $e);
    }
}

if (isModuleEnabled('recipes')) {
    try {
        $recipeCategories = $pdo->query(
            "SELECT c.id, c.slug,
                    GREATEST(COALESCE(c.updated_at, c.created_at), MAX(COALESCE(r.updated_at, r.created_at))) AS sitemap_lastmod
             FROM cms_recipe_categories c
             INNER JOIN cms_recipes r ON r.category_id = c.id
                AND " . recipePublicVisibilitySql('r') . "
             WHERE c.is_active = 1
             GROUP BY c.id, c.slug, c.created_at, c.updated_at
             ORDER BY c.sort_order, c.name"
        )->fetchAll();
        sitemapWriteUrl(siteUrl('/recipes/'), 'weekly', '0.6');
        foreach ($recipeCategories as $category) {
            if (!sitemapHasRouteSlug((string)$category['slug'])) {
                continue;
            }
            sitemapWriteUrl(
                seoCanonicalUrl(recipeCategoryPublicPath($category)),
                'weekly',
                '0.5',
                sitemapLastmod((string)($category['sitemap_lastmod'] ?? ''))
            );
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('recipe_categories', $e);
    }

    try {
        $recipeRows = $pdo->query(
            "SELECT r.id, r.slug, COALESCE(r.updated_at, r.publish_at, r.created_at) AS sitemap_lastmod
             FROM cms_recipes r
             INNER JOIN cms_recipe_categories c ON c.id = r.category_id AND c.is_active = 1
             WHERE " . recipePublicVisibilitySql('r') . "
             ORDER BY COALESCE(r.publish_at, r.created_at) DESC, r.id DESC"
        )->fetchAll();
        foreach ($recipeRows as $recipe) {
            if (!sitemapHasRouteSlug((string)$recipe['slug']) || $recipe['slug'] === 'nakupni-seznam') {
                continue;
            }
            sitemapWriteUrl(
                recipePublicUrl($recipe),
                'monthly',
                '0.6',
                sitemapLastmod((string)($recipe['sitemap_lastmod'] ?? ''))
            );
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('recipes', $e);
    }
}

if (isModuleEnabled('reservations')) {
    try {
        $reservationResources = $pdo->query(
            "SELECT id, slug
             FROM cms_res_resources
             WHERE is_active = 1
             ORDER BY name"
        )->fetchAll();
        sitemapWriteUrl(siteUrl('/reservations/'), 'weekly', '0.6');
        foreach ($reservationResources as $reservationResource) {
            if (!sitemapHasRouteSlug((string)$reservationResource['slug'])) {
                continue;
            }
            sitemapWriteUrl(reservationResourcePublicUrl($reservationResource), 'weekly', '0.5');
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('reservations', $e);
    }
}

if (isModuleEnabled('events')) {
    try {
        $eventTypes = $pdo->query(
            "SELECT t.id, t.slug,
                    GREATEST(
                        COALESCE(t.updated_at, t.created_at),
                        COALESCE(MAX(COALESCE(e.updated_at, e.created_at)), t.updated_at, t.created_at)
                    ) AS sitemap_lastmod
             FROM cms_event_types t
             INNER JOIN cms_events e ON e.event_type_id = t.id
             WHERE t.is_active = 1
               AND " . eventPublicVisibilitySql('e') . "
             GROUP BY t.id, t.title, t.slug, t.sort_order, t.updated_at, t.created_at
             ORDER BY t.sort_order, t.title"
        )->fetchAll();
        sitemapWriteUrl(siteUrl('/events/'), 'weekly', '0.6');
        foreach ($eventTypes as $eventType) {
            if (!sitemapHasRouteSlug((string)$eventType['slug'])) {
                continue;
            }
            sitemapWriteUrl(eventTypeUrl($eventType), 'weekly', '0.5', sitemapLastmod((string)($eventType['sitemap_lastmod'] ?? '')));
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('event_types', $e);
    }

    try {
        $events = $pdo->query(
            "SELECT id, slug, COALESCE(updated_at, created_at, event_date) AS sitemap_lastmod
             FROM cms_events
             WHERE " . eventPublicVisibilitySql() . "
             ORDER BY event_date DESC"
        )->fetchAll();
        foreach ($events as $event) {
            if (!sitemapHasDetailRoute($event)) {
                continue;
            }
            sitemapWriteUrl(eventPublicUrl($event), 'monthly', '0.5', sitemapLastmod((string)($event['sitemap_lastmod'] ?? '')));
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('events', $e);
    }
}

if (isModuleEnabled('podcast')) {
    try {
        $podcastShows = $pdo->query(
            "SELECT id, slug, COALESCE(updated_at, created_at) AS sitemap_lastmod
             FROM cms_podcast_shows
             WHERE " . podcastShowPublicVisibilitySql() . "
             ORDER BY updated_at DESC, title ASC"
        )->fetchAll();
        sitemapWriteUrl(siteUrl('/podcast/'), 'weekly', '0.6');
        foreach ($podcastShows as $podcastShow) {
            if (!sitemapHasRouteSlug((string)$podcastShow['slug'])) {
                continue;
            }
            sitemapWriteUrl(podcastShowPublicUrl($podcastShow), 'weekly', '0.5', sitemapLastmod((string)($podcastShow['sitemap_lastmod'] ?? '')));
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('podcast_shows', $e);
    }

    try {
        $podcastEpisodes = $pdo->query(
            "SELECT p.id, p.slug, s.slug AS show_slug,
                    " . contentModifiedDateSql('p') . " AS sitemap_lastmod
             FROM cms_podcasts p
             INNER JOIN cms_podcast_shows s ON s.id = p.show_id
             WHERE " . podcastEpisodePublicVisibilitySql('p', 's') . "
             ORDER BY " . contentPublicationDateSql('p') . " DESC, p.id DESC"
        )->fetchAll();
        foreach ($podcastEpisodes as $podcastEpisode) {
            if (!sitemapHasRouteSlug((string)$podcastEpisode['slug']) || !sitemapHasRouteSlug((string)$podcastEpisode['show_slug'])) {
                continue;
            }
            sitemapWriteUrl(podcastEpisodePublicUrl($podcastEpisode), 'monthly', '0.5', sitemapLastmod((string)($podcastEpisode['sitemap_lastmod'] ?? '')));
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('podcast_episodes', $e);
    }
}

if (isModuleEnabled('gallery')) {
    try {
        $galleryAlbums = $pdo->query(
            "SELECT id, slug, COALESCE(updated_at, created_at) AS sitemap_lastmod
             FROM cms_gallery_albums
             WHERE " . galleryAlbumPublicVisibilitySql() . "
             ORDER BY updated_at DESC, id DESC"
        )->fetchAll();
        sitemapWriteUrl(siteUrl('/gallery/'), 'weekly', '0.6');
        foreach ($galleryAlbums as $galleryAlbum) {
            if (!sitemapHasDetailRoute($galleryAlbum)) {
                continue;
            }
            sitemapWriteUrl(galleryAlbumPublicUrl($galleryAlbum), 'monthly', '0.5', sitemapLastmod((string)($galleryAlbum['sitemap_lastmod'] ?? '')));
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('gallery_albums', $e);
    }

    try {
        $galleryPhotos = $pdo->query(
            "SELECT p.id, p.slug, p.created_at AS sitemap_lastmod
             FROM cms_gallery_photos p
             INNER JOIN cms_gallery_albums a ON a.id = p.album_id
             WHERE " . galleryPhotoPublicVisibilitySql('p', 'a') . "
             ORDER BY p.created_at DESC, p.id DESC"
        )->fetchAll();
        foreach ($galleryPhotos as $galleryPhoto) {
            if (!sitemapHasDetailRoute($galleryPhoto)) {
                continue;
            }
            sitemapWriteUrl(galleryPhotoPublicUrl($galleryPhoto), 'monthly', '0.4', sitemapLastmod((string)($galleryPhoto['sitemap_lastmod'] ?? '')));
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('gallery_photos', $e);
    }
}

if (isModuleEnabled('places')) {
    try {
        $places = $pdo->query(
            "SELECT id, slug, COALESCE(updated_at, created_at) AS sitemap_lastmod
             FROM cms_places
             WHERE " . placePublicVisibilitySql() . "
             ORDER BY name ASC"
        )->fetchAll();
        sitemapWriteUrl(siteUrl('/places/'), 'weekly', '0.6');
        foreach ($places as $place) {
            if (!sitemapHasDetailRoute($place)) {
                continue;
            }
            sitemapWriteUrl(placePublicUrl($place), 'monthly', '0.5', sitemapLastmod((string)($place['sitemap_lastmod'] ?? '')));
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('places', $e);
    }
}

if (isModuleEnabled('polls')) {
    try {
        $polls = $pdo->query(
            "SELECT id, slug, COALESCE(updated_at, created_at) AS sitemap_lastmod
             FROM cms_polls
             WHERE " . pollPublicVisibilitySql() . "
             ORDER BY COALESCE(start_date, created_at) DESC, id DESC"
        )->fetchAll();
        sitemapWriteUrl(siteUrl('/polls/'), 'weekly', '0.6');
        foreach ($polls as $poll) {
            if (!sitemapHasDetailRoute($poll)) {
                continue;
            }
            sitemapWriteUrl(pollPublicUrl($poll), 'monthly', '0.5', sitemapLastmod((string)($poll['sitemap_lastmod'] ?? '')));
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('polls', $e);
    }
}

if (isModuleEnabled('forms')) {
    try {
        $forms = $pdo->query(
            "SELECT id, slug, COALESCE(updated_at, created_at) AS sitemap_lastmod
             FROM cms_forms
             WHERE is_active = 1
             ORDER BY updated_at DESC, id DESC"
        )->fetchAll();
        foreach ($forms as $form) {
            if (!sitemapHasDetailRoute($form)) {
                continue;
            }
            sitemapWriteUrl(formPublicUrl($form), 'monthly', '0.5', sitemapLastmod((string)($form['sitemap_lastmod'] ?? '')));
        }
    } catch (\PDOException $e) {
        sitemapLogSectionError('forms', $e);
    }
}
?>
</urlset>
