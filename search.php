<?php

require_once __DIR__ . '/db.php';
checkMaintenanceMode();

$siteName = getSetting('site_name', 'Kora CMS');
$q        = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$results  = [];

function searchLogSourceError(string $source, \Throwable $e): void
{
    koraLog('warning', 'search source query failed', ['source' => $source, 'exception' => $e]);
}

if ($q !== '' && mb_strlen($q) >= 2) {
    rateLimit('search', 30, 60);
    $pdo  = db_connect();
    $like = '%' . $q . '%';

    // Pomocná funkce: fulltextový dotaz s fallback na LIKE
    $ftSearch = static function (
        PDO $pdo,
        string $query,
        string $like,
        string $selectSql,
        string $fromWhere,
        string $ftColumns,
        array $extraParams,
        string $orderBy,
        int $limit
    ): array {
        // Zkusíme FULLTEXT (NATURAL LANGUAGE MODE, min 3 znaky v MySQL)
        if (mb_strlen($query) >= 3) {
            try {
                $sql = "{$selectSql}, MATCH({$ftColumns}) AGAINST(? IN NATURAL LANGUAGE MODE) AS _relevance"
                     . " {$fromWhere} AND MATCH({$ftColumns}) AGAINST(? IN NATURAL LANGUAGE MODE)"
                     . " ORDER BY _relevance DESC LIMIT {$limit}";
                $stmt = $pdo->prepare($sql);
                $stmt->execute(array_merge($extraParams, [$query, $query]));
                $rows = $stmt->fetchAll();
                if (!empty($rows)) {
                    return $rows;
                }
            } catch (\PDOException $e) {
                // FULLTEXT index nemusí existovat – fallback na LIKE
            }
        }

        // Fallback: LIKE
        $likeColumns = array_map('trim', explode(',', $ftColumns));
        $likeConds = implode(' OR ', array_map(fn (string $col) => "{$col} LIKE ?", $likeColumns));
        $sql = $selectSql . " {$fromWhere} AND ({$likeConds}) ORDER BY {$orderBy} LIMIT {$limit}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge($extraParams, array_fill(0, count($likeColumns), $like)));
        return $stmt->fetchAll();
    };

    if (isModuleEnabled('blog')) {
        try {
            foreach ($ftSearch(
                $pdo,
                $q,
                $like,
                "SELECT a.id, a.title, a.slug, a.perex, a.created_at, 'blog' AS type, b.slug AS blog_slug",
                "FROM cms_articles a LEFT JOIN cms_blogs b ON b.id = a.blog_id WHERE a.deleted_at IS NULL AND a.status = 'published' AND (a.publish_at IS NULL OR a.publish_at <= NOW()) AND (a.unpublish_at IS NULL OR a.unpublish_at > NOW())",
                'a.title, a.perex, a.content',
                [],
                'a.created_at DESC',
                10
            ) as $row) {
                $results[] = $row;
            }
        } catch (\PDOException $e) {
            searchLogSourceError('blog', $e);
        }
    }

    if (isModuleEnabled('news')) {
        try {
            foreach ($ftSearch(
                $pdo,
                $q,
                $like,
                "SELECT id, title, slug, content AS perex, created_at, 'news' AS type",
                "FROM cms_news WHERE " . newsPublicVisibilitySql(),
                'title, content',
                [],
                'created_at DESC',
                5
            ) as $row) {
                $results[] = $row;
            }
        } catch (\PDOException $e) {
            searchLogSourceError('news', $e);
        }
    }

    try {
        foreach ($ftSearch(
            $pdo,
            $q,
            $like,
            "SELECT p.id, p.title, '' AS perex, p.created_at, 'page' AS type, p.slug, p.blog_id, b.slug AS blog_slug",
            "FROM cms_pages p LEFT JOIN cms_blogs b ON b.id = p.blog_id
             WHERE p.is_published = 1 AND p.status = 'published' AND p.deleted_at IS NULL
               AND (p.publish_at IS NULL OR p.publish_at <= NOW())
               AND (p.unpublish_at IS NULL OR p.unpublish_at > NOW())
               AND (p.blog_id IS NULL OR b.id IS NOT NULL)"
               . (isModuleEnabled('blog') ? '' : ' AND p.blog_id IS NULL'),
            'p.title, p.content',
            [],
            'p.title',
            5
        ) as $row) {
            $results[] = $row;
        }
    } catch (\PDOException $e) {
        searchLogSourceError('pages', $e);
    }

    if (isModuleEnabled('events')) {
        try {
            foreach ($ftSearch(
                $pdo,
                $q,
                $like,
                "SELECT id, title, slug, COALESCE(NULLIF(excerpt, ''), description) AS perex, event_date AS created_at, 'event' AS type",
                "FROM cms_events WHERE " . eventPublicVisibilitySql(),
                'title, excerpt, description, program_note, location, organizer_name',
                [],
                'event_date DESC',
                5
            ) as $row) {
                $results[] = $row;
            }
        } catch (\PDOException $e) {
            searchLogSourceError('events', $e);
        }
    }

    if (isModuleEnabled('podcast')) {
        try {
            $stmt = $pdo->prepare(
                "SELECT id, title, slug, description AS perex,
                        COALESCE(updated_at, created_at) AS created_at, 'podcast_show' AS type
                 FROM cms_podcast_shows
                 WHERE " . podcastShowPublicVisibilitySql() . "
                   AND (title LIKE ? OR description LIKE ? OR author LIKE ? OR category LIKE ?)
                 ORDER BY updated_at DESC, title ASC LIMIT 5"
            );
            $stmt->execute([$like, $like, $like, $like]);
            foreach ($stmt->fetchAll() as $row) {
                $results[] = $row;
            }
        } catch (\PDOException $e) {
            searchLogSourceError('podcast_shows', $e);
        }

        try {
            $stmt = $pdo->prepare(
                "SELECT p.id, p.title, p.slug, p.description AS perex,
                        COALESCE(p.publish_at, p.updated_at, p.created_at) AS created_at,
                        'podcast_episode' AS type, s.slug AS show_slug, s.title AS show_title
                 FROM cms_podcasts p
                 INNER JOIN cms_podcast_shows s ON s.id = p.show_id
                 WHERE " . podcastEpisodePublicVisibilitySql('p', 's') . "
                   AND (p.title LIKE ? OR p.description LIKE ? OR s.title LIKE ?)
                 ORDER BY COALESCE(p.publish_at, p.created_at) DESC LIMIT 8"
            );
            $stmt->execute([$like, $like, $like]);
            foreach ($stmt->fetchAll() as $row) {
                $results[] = $row;
            }
        } catch (\PDOException $e) {
            searchLogSourceError('podcast_episodes', $e);
        }
    }

    if (isModuleEnabled('faq')) {
        try {
            foreach ($ftSearch(
                $pdo,
                $q,
                $like,
                "SELECT id, question AS title, slug, COALESCE(NULLIF(excerpt, ''), answer) AS perex,
                        COALESCE(updated_at, created_at) AS created_at, 'faq' AS type",
                "FROM cms_faqs WHERE " . faqPublicVisibilitySql(),
                'question, excerpt, answer',
                [],
                'created_at DESC, id DESC',
                10
            ) as $row) {
                $results[] = $row;
            }
        } catch (\PDOException $e) {
            searchLogSourceError('faq', $e);
        }
    }

    if (isModuleEnabled('gallery')) {
        try {
            $stmt = $pdo->prepare(
                "SELECT a.id, a.name AS title, a.slug,
                        COALESCE(NULLIF(a.description, ''), a.name) AS perex,
                        COALESCE(a.updated_at, a.created_at) AS created_at,
                        'gallery_album' AS type
                 FROM cms_gallery_albums a
                 WHERE " . galleryAlbumPublicVisibilitySql('a') . "
                   AND (a.name LIKE ? OR a.slug LIKE ? OR a.description LIKE ?)
                 ORDER BY a.updated_at DESC, a.name ASC
                 LIMIT 8"
            );
            $stmt->execute([$like, $like, $like]);
            foreach ($stmt->fetchAll() as $row) {
                $results[] = $row;
            }
        } catch (\PDOException $e) {
            searchLogSourceError('gallery_albums', $e);
        }

        try {
            $stmt = $pdo->prepare(
                "SELECT p.id, p.title AS title, p.slug, a.name AS perex,
                        p.created_at, 'gallery_photo' AS type
                 FROM cms_gallery_photos p
                 INNER JOIN cms_gallery_albums a ON a.id = p.album_id
                 WHERE " . galleryPhotoPublicVisibilitySql('p', 'a') . "
                   AND p.title <> ''
                   AND (p.title LIKE ? OR p.slug LIKE ? OR a.name LIKE ?)
                 ORDER BY p.created_at DESC, p.id DESC
                 LIMIT 8"
            );
            $stmt->execute([$like, $like, $like]);
            foreach ($stmt->fetchAll() as $row) {
                $results[] = $row;
            }
        } catch (\PDOException $e) {
            searchLogSourceError('gallery_photos', $e);
        }
    }

    if (isModuleEnabled('food')) {
        try {
            foreach ($ftSearch(
                $pdo,
                $q,
                $like,
                "SELECT id, title, slug, COALESCE(NULLIF(description, ''), title) AS perex,
                        COALESCE(valid_from, updated_at, created_at) AS created_at, 'food_card' AS type",
                "FROM cms_food_cards WHERE " . foodCardPublicVisibilitySql(),
                'title, description, content',
                [],
                'COALESCE(valid_from, created_at) DESC, id DESC',
                10
            ) as $row) {
                $results[] = $row;
            }
        } catch (\PDOException $e) {
            searchLogSourceError('food', $e);
        }
    }

    if (isModuleEnabled('recipes')) {
        try {
            foreach ($ftSearch(
                $pdo,
                $q,
                $like,
                "SELECT r.id, r.title, r.slug, r.summary AS perex,
                        COALESCE(r.publish_at, r.updated_at, r.created_at) AS created_at, 'recipe' AS type",
                "FROM cms_recipes r
                 INNER JOIN cms_recipe_categories c ON c.id = r.category_id AND c.is_active = 1
                 WHERE " . recipePublicVisibilitySql('r'),
                'r.title, r.summary, r.notes',
                [],
                'COALESCE(r.publish_at, r.created_at) DESC, r.id DESC',
                10
            ) as $row) {
                $results[] = $row;
            }
        } catch (\PDOException $e) {
            searchLogSourceError('recipes', $e);
        }
    }

    if (isModuleEnabled('board')) {
        try {
            foreach ($ftSearch(
                $pdo,
                $q,
                $like,
                "SELECT id, title, slug, COALESCE(NULLIF(excerpt, ''), description) AS perex,
                        posted_date AS created_at, 'board' AS type",
                "FROM cms_board WHERE " . boardPublicVisibilitySql(),
                'title, excerpt, description',
                [],
                'posted_date DESC',
                10
            ) as $row) {
                $results[] = $row;
            }
        } catch (\PDOException $e) {
            searchLogSourceError('board', $e);
        }
    }

    if (isModuleEnabled('downloads')) {
        try {
            foreach ($ftSearch(
                $pdo,
                $q,
                $like,
                "SELECT id, title, slug, COALESCE(NULLIF(excerpt, ''), description) AS perex,
                        COALESCE(release_date, created_at) AS created_at, 'download' AS type",
                "FROM cms_downloads WHERE " . downloadPublicVisibilitySql(),
                'title, excerpt, description',
                [],
                'is_featured DESC, COALESCE(release_date, created_at) DESC, id DESC',
                10
            ) as $row) {
                $results[] = $row;
            }
        } catch (\PDOException $e) {
            searchLogSourceError('downloads', $e);
        }
    }

    if (isModuleEnabled('appmarket')) {
        try {
            foreach ($ftSearch(
                $pdo,
                $q,
                $like,
                "SELECT a.id, a.name AS title, a.slug, a.short_description AS perex,
                        COALESCE(a.published_at, a.updated_at, a.created_at) AS created_at,
                        'appmarket_app' AS type",
                "FROM cms_appmarket_apps a
                 WHERE " . appmarketAppPublicVisibilitySql('a') . "
                   AND EXISTS (
                       SELECT 1
                       FROM cms_appmarket_releases r
                       WHERE r.app_id = a.id
                         AND " . appmarketReleasePublicVisibilitySql('r') . "
                   )",
                'a.name, a.short_description, a.description, a.package_id',
                [],
                'a.is_featured DESC, a.sort_order, a.name',
                10
            ) as $row) {
                $results[] = $row;
            }
        } catch (\PDOException $e) {
            searchLogSourceError('appmarket', $e);
        }
    }

    if (isModuleEnabled('places')) {
        try {
            foreach ($ftSearch(
                $pdo,
                $q,
                $like,
                "SELECT id, name AS title, slug, COALESCE(NULLIF(excerpt, ''), description) AS perex,
                         created_at, 'place' AS type",
                "FROM cms_places WHERE " . placePublicVisibilitySql(),
                'name, excerpt, description',
                [],
                'name ASC',
                10
            ) as $row) {
                $results[] = $row;
            }
        } catch (\PDOException $e) {
            searchLogSourceError('places', $e);
        }
    }

    if (isModuleEnabled('polls')) {
        try {
            foreach ($ftSearch(
                $pdo,
                $q,
                $like,
                "SELECT id, question AS title, slug, COALESCE(NULLIF(description, ''), question) AS perex,
                        COALESCE(updated_at, created_at) AS created_at, 'poll' AS type",
                "FROM cms_polls WHERE " . pollPublicVisibilitySql(),
                'question, description',
                [],
                'COALESCE(start_date, created_at) DESC, id DESC',
                10
            ) as $row) {
                $results[] = $row;
            }
        } catch (\PDOException $e) {
            searchLogSourceError('polls', $e);
        }
    }

    if (isModuleEnabled('reservations')) {
        try {
            $stmt = $pdo->prepare(
                "SELECT r.id, r.name AS title, r.slug,
                        COALESCE(NULLIF(r.description, ''), r.name) AS perex,
                        'reservation_resource' AS type
                 FROM cms_res_resources r
                 LEFT JOIN cms_res_categories c ON c.id = r.category_id
                 WHERE r.is_active = 1
                   AND (r.name LIKE ? OR r.slug LIKE ? OR r.description LIKE ? OR c.name LIKE ?)
                 ORDER BY r.name
                 LIMIT 10"
            );
            $stmt->execute([$like, $like, $like, $like]);
            foreach ($stmt->fetchAll() as $row) {
                $results[] = $row;
            }
        } catch (\PDOException $e) {
            searchLogSourceError('reservations', $e);
        }
    }
}

/**
 * @param array<string, mixed> $result
 */
function resultUrl(array $result): string
{
    $baseUrl = BASE_URL;
    return match($result['type']) {
        'blog' => articlePublicPath($result),
        'news' => newsPublicPath($result),
        'page' => pagePublicPath($result),
        'event' => eventPublicPath($result),
        'podcast_show' => podcastShowPublicPath($result),
        'podcast_episode' => podcastEpisodePublicPath($result),
        'faq' => faqPublicPath($result),
        'food_card' => foodCardPublicPath($result),
        'recipe' => recipePublicPath($result),
        'gallery_album' => galleryAlbumPublicPath($result),
        'gallery_photo' => galleryPhotoPublicPath($result),
        'download' => downloadPublicPath($result),
        'appmarket_app' => appmarketAppPath($result),
        'place' => placePublicPath($result),
        'board' => boardPublicPath($result),
        'poll' => pollPublicPath($result),
        'reservation_resource' => reservationResourcePublicPath($result),
        default => $baseUrl . '/',
    };
}

function typeLabel(string $type): string
{
    static $labels = null;
    if ($labels === null) {
        $labels = ['page' => 'Stránka'];
        foreach (moduleSearchResultTypeLabels() as $typeLabels) {
            $labels += $typeLabels;
        }
    }

    return $labels[$type] ?? '';
}

$resultCount = count($results);
$resultCountLabel = match (true) {
    $resultCount === 1 => '1 výsledek',
    $resultCount >= 2 && $resultCount <= 4 => $resultCount . ' výsledky',
    default => $resultCount . ' výsledků',
};

renderPublicPage([
    'title' => 'Vyhledávání – ' . $siteName,
    'meta' => [
        'title' => 'Vyhledávání – ' . $siteName,
    ],
    'view' => 'search',
    'view_data' => [
        'q' => $q,
        'results' => $results,
        'resultCountLabel' => $resultCountLabel,
    ],
    'body_class' => 'page-search',
    'page_kind' => 'utility',
]);
