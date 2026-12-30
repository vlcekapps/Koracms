<?php

// Statistiky návštěvnosti, navigace – extrahováno z db.php

// ─────────────────────────────── Statistiky ──────────────────────────────────

function statsNormalizeReferrerHost(string $host): string
{
    $host = strtolower(trim($host));
    if (str_contains($host, ':') && !str_starts_with($host, '[')) {
        $host = (string)preg_replace('/:\d+\z/', '', $host);
    }

    return trim($host, ". \t\n\r\0\x0B");
}

/**
 * @return list<string>
 */
function statsOwnReferrerHosts(): array
{
    $hosts = [];

    $baseHost = parse_url(defined('BASE_URL') ? BASE_URL : '', PHP_URL_HOST);
    if (is_string($baseHost)) {
        $hosts[] = $baseHost;
    }

    $requestHost = $_SERVER['HTTP_HOST'] ?? '';
    if (is_string($requestHost) && $requestHost !== '') {
        $hosts[] = $requestHost;
    }

    $normalizedHosts = [];
    foreach ($hosts as $host) {
        $host = statsNormalizeReferrerHost($host);
        if ($host === '') {
            continue;
        }

        $normalizedHosts[] = $host;
        if (str_starts_with($host, 'www.')) {
            $normalizedHosts[] = substr($host, 4);
        } elseif (!str_contains($host, ':')) {
            $normalizedHosts[] = 'www.' . $host;
        }
    }

    return array_values(array_unique($normalizedHosts));
}

function statsNormalizeReferrer(string $referrer): string
{
    $referrer = trim($referrer);
    if ($referrer === '' || str_contains($referrer, '\\') || preg_match('/[\x00-\x1F\x7F]/', $referrer) === 1) {
        return '';
    }

    $parts = parse_url($referrer);
    if (!is_array($parts)) {
        return '';
    }

    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    if ($scheme !== 'http' && $scheme !== 'https') {
        return '';
    }

    if (isset($parts['user']) || isset($parts['pass'])) {
        return '';
    }

    $host = isset($parts['host'])
        ? statsNormalizeReferrerHost($parts['host'])
        : '';
    if ($host === '' || in_array($host, statsOwnReferrerHosts(), true)
        || (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            && !filter_var(trim($host, '[]'), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6))) {
        return '';
    }

    $path = isset($parts['path']) && $parts['path'] !== ''
        ? $parts['path']
        : '/';
    if (!str_starts_with($path, '/')) {
        $path = '/' . $path;
    }

    $port = isset($parts['port']) ? ':' . $parts['port'] : '';

    return mb_substr($scheme . '://' . $host . $port . $path, 0, 500);
}

function statsReferrerDisplayLabel(string $referrer): string
{
    $normalized = statsNormalizeReferrer($referrer);
    if ($normalized === '') {
        return '';
    }

    $parts = parse_url($normalized);
    if (!is_array($parts) || !isset($parts['host'])) {
        return '';
    }

    $host = statsNormalizeReferrerHost($parts['host']);
    $path = $parts['path'] ?? '';

    $port = isset($parts['port']) ? ':' . $parts['port'] : '';
    return $host . $port . ($path === '' || $path === '/' ? '' : $path);
}

function statsNormalizePagePath(string $pageUrl): string
{
    $pageUrl = trim($pageUrl);
    if ($pageUrl === '' || preg_match('/[\x00-\x1F\x7F]/', $pageUrl) === 1) {
        return '/';
    }

    $parts = parse_url($pageUrl);
    if (is_array($parts)) {
        $path = (string)($parts['path'] ?? '/');
    } else {
        $path = preg_replace('/[?#].*$/', '', $pageUrl) ?? '/';
    }

    $path = trim($path);
    if ($path === '') {
        $path = '/';
    }
    if (!str_starts_with($path, '/')) {
        $path = '/' . $path;
    }

    return mb_substr($path, 0, 500);
}

function statsContentPathHash(string $path): string
{
    return hash('sha256', statsNormalizePagePath($path));
}

function statsPageTypeModuleKey(string $pageType): string
{
    $pageType = trim($pageType);
    if ($pageType === 'page') {
        return 'pages';
    }

    return moduleStatsPageTypeMap()[$pageType] ?? '';
}

function statsContentModuleLabel(string $moduleKey): string
{
    if ($moduleKey === 'pages') {
        return 'Statické stránky';
    }

    $definition = coreModuleDefinitions()[$moduleKey] ?? null;
    if (is_array($definition)) {
        $label = trim((string)$definition['admin_label']);
        if ($label !== '') {
            return $label;
        }
    }

    return $moduleKey;
}

function statsContentModuleIsVisible(string $moduleKey): bool
{
    if ($moduleKey === 'pages') {
        return true;
    }

    return $moduleKey !== '' && isset(coreModuleDefinitions()[$moduleKey]) && isModuleEnabled($moduleKey);
}

/**
 * @return array<string,string>
 */
function statsContentModuleOptions(): array
{
    $modules = ['pages' => 'Statické stránky'];
    foreach (array_keys(moduleStatsPageTypes()) as $moduleKey) {
        $modules[$moduleKey] = statsContentModuleLabel($moduleKey);
    }

    return array_filter(
        $modules,
        static fn (string $label, string $moduleKey): bool => $label !== '' && statsContentModuleIsVisible($moduleKey),
        ARRAY_FILTER_USE_BOTH
    );
}

function statsNormalizeContentModuleFilter(string $moduleKey): string
{
    $moduleKey = trim($moduleKey);

    return isset(statsContentModuleOptions()[$moduleKey]) ? $moduleKey : 'all';
}

const STATS_REPORT_MAX_DAYS = 3650;

/**
 * @param array<string,mixed> $query
 * @param array<string,string> $modules
 * @return array{from:string,to:string,module:string,errors:array<string,string>}
 */
function statsReportFilters(array $query, array $modules, DateTimeImmutable $today): array
{
    $lastDay = $today->format('Y-m-d');
    $dates = ['from' => $today->modify('-29 days')->format('Y-m-d'), 'to' => $lastDay];
    $errors = [];
    foreach (array_keys($dates) as $field) {
        if (!array_key_exists($field, $query)) {
            continue;
        }
        $value = $query[$field];
        if (!is_string($value) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts)
            || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) || (int)$parts[1] < 1000) {
            $dates[$field] = '';
            $errors[$field] = 'Zadejte platné datum od roku 1000.';
            continue;
        }
        $dates[$field] = $value;
        if ($value > $lastDay) {
            $errors[$field] = 'Vyberte dnešní nebo dřívější datum.';
        }
    }
    if (!$errors) {
        if ($dates['from'] > $dates['to']) {
            $errors['to'] = 'Konec období nesmí být před začátkem.';
        } elseif ((new DateTimeImmutable($dates['from']))->diff(new DateTimeImmutable($dates['to']))->days >= STATS_REPORT_MAX_DAYS) {
            $errors['to'] = 'Zkraťte období na nejvýše ' . STATS_REPORT_MAX_DAYS . ' dní včetně obou mezí.';
        }
    }

    $module = array_key_exists('module', $query) ? $query['module'] : 'all';
    if (!is_string($module) || ($module !== 'all' && !isset($modules[$module]))) {
        $module = '';
        $errors['module'] = 'Tento modul není dostupný. Vyberte jiný modul nebo výslovně zvolte všechny moduly.';
    }

    return ['from' => $dates['from'], 'to' => $dates['to'], 'module' => $module, 'errors' => $errors];
}

/**
 * @return array{0:string,1:string}
 */
function statsPreviousDateRange(string $dateFrom, string $dateTo): array
{
    try {
        $from = new \DateTimeImmutable($dateFrom);
        $to = new \DateTimeImmutable($dateTo);
    } catch (\Exception $e) {
        $to = new \DateTimeImmutable();
        $from = $to->modify('-29 days');
    }

    if ($from > $to) {
        [$from, $to] = [$to, $from];
    }

    $days = $from->diff($to)->days + 1;
    $previousTo = $from->modify('-1 day');
    $previousFrom = $previousTo->modify('-' . ($days - 1) . ' days');

    return [$previousFrom->format('Y-m-d'), $previousTo->format('Y-m-d')];
}

/**
 * @return array{title:string,path:string}
 */
function statsContentResolve(PDO $pdo, string $pageType, int $pageRefId): array
{
    // Původní adresa ani historický titulek nejsou dokladem současné veřejné dostupnosti.
    $fallback = [
        'title' => 'Nedostupný obsah' . ($pageRefId > 0 ? ' č. ' . $pageRefId : ''),
        'path' => '',
    ];

    if ($pageRefId <= 0) {
        return $fallback;
    }

    static $cache = [];
    $cacheKey = $pageType . ':' . $pageRefId;
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }

    try {
        $row = null;
        switch ($pageType) {
            case 'article':
                $stmt = $pdo->prepare(
                    "SELECT a.id, a.title, a.slug, b.slug AS blog_slug
                     FROM cms_articles a
                     LEFT JOIN cms_blogs b ON b.id = a.blog_id
                     WHERE a.id = ? AND " . commentArticlePublicSql() . "
                     LIMIT 1"
                );
                $stmt->execute([$pageRefId]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    $cache[$cacheKey] = [
                        'title' => trim((string)$row['title']),
                        'path' => articlePublicPath($row),
                    ];
                    return $cache[$cacheKey];
                }
                break;

            case 'page':
                $stmt = $pdo->prepare(
                    "SELECT p.id, p.title, p.slug, p.blog_id, b.slug AS blog_slug
                     FROM cms_pages p
                     LEFT JOIN cms_blogs b ON b.id = p.blog_id
                     WHERE p.id = ? AND (" . pagePublicationStateSql(isModuleEnabled('blog')) . ") = 'published'
                     LIMIT 1"
                );
                $stmt->execute([$pageRefId]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    $cache[$cacheKey] = [
                        'title' => trim((string)$row['title']),
                        'path' => pagePublicPath($row),
                    ];
                    return $cache[$cacheKey];
                }
                break;

            case 'news':
                $stmt = $pdo->prepare("SELECT id, title, slug FROM cms_news WHERE id = ? AND " . newsPublicVisibilitySql() . " LIMIT 1");
                $stmt->execute([$pageRefId]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    $cache[$cacheKey] = ['title' => trim((string)$row['title']), 'path' => newsPublicPath($row)];
                    return $cache[$cacheKey];
                }
                break;

            case 'board':
                $stmt = $pdo->prepare("SELECT id, title, slug FROM cms_board WHERE id = ? AND " . boardPublicVisibilitySql() . " LIMIT 1");
                $stmt->execute([$pageRefId]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    $cache[$cacheKey] = ['title' => trim((string)$row['title']), 'path' => boardPublicPath($row)];
                    return $cache[$cacheKey];
                }
                break;

            case 'event':
                $stmt = $pdo->prepare("SELECT id, title, slug FROM cms_events WHERE id = ? AND " . eventPublicVisibilitySql() . " LIMIT 1");
                $stmt->execute([$pageRefId]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    $cache[$cacheKey] = ['title' => trim((string)$row['title']), 'path' => eventPublicPath($row)];
                    return $cache[$cacheKey];
                }
                break;

            case 'faq':
                $stmt = $pdo->prepare("SELECT id, question, slug FROM cms_faqs WHERE id = ? AND " . faqPublicVisibilitySql() . " LIMIT 1");
                $stmt->execute([$pageRefId]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    $cache[$cacheKey] = ['title' => trim((string)$row['question']), 'path' => faqPublicPath($row)];
                    return $cache[$cacheKey];
                }
                break;

            case 'poll':
                $stmt = $pdo->prepare("SELECT id, question, slug FROM cms_polls WHERE id = ? AND " . pollPublicVisibilitySql() . " LIMIT 1");
                $stmt->execute([$pageRefId]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    $cache[$cacheKey] = ['title' => trim((string)$row['question']), 'path' => pollPublicPath($row)];
                    return $cache[$cacheKey];
                }
                break;

            case 'download':
                $stmt = $pdo->prepare("SELECT id, title, slug FROM cms_downloads WHERE id = ? AND " . downloadPublicVisibilitySql() . " LIMIT 1");
                $stmt->execute([$pageRefId]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    $cache[$cacheKey] = ['title' => trim((string)$row['title']), 'path' => downloadPublicPath($row)];
                    return $cache[$cacheKey];
                }
                break;

            case 'appmarket_app':
                $stmt = $pdo->prepare("SELECT id, name, slug FROM cms_appmarket_apps WHERE id = ? AND " . appmarketAppPublicVisibilitySql('') . " LIMIT 1");
                $stmt->execute([$pageRefId]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    $cache[$cacheKey] = [
                        'title' => trim((string)$row['name']),
                        'path' => appmarketAppPath($row),
                    ];
                    return $cache[$cacheKey];
                }
                break;

            case 'appmarket_release':
                $stmt = $pdo->prepare(
                    "SELECT r.id, r.version_name, r.version_code, a.name, a.slug
                     FROM cms_appmarket_releases r
                     INNER JOIN cms_appmarket_apps a ON a.id = r.app_id
                     WHERE r.id = ?
                       AND " . appmarketAppPublicVisibilitySql('a') . "
                       AND " . appmarketReleasePublicVisibilitySql('r') . "
                     LIMIT 1"
                );
                $stmt->execute([$pageRefId]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    $cache[$cacheKey] = [
                        'title' => trim((string)$row['name'] . ' ' . (string)$row['version_name']),
                        'path' => appmarketReleasePath($row, (int)$row['version_code']),
                    ];
                    return $cache[$cacheKey];
                }
                break;

            case 'food_card':
                $stmt = $pdo->prepare("SELECT id, title, slug FROM cms_food_cards WHERE id = ? AND " . foodCardPublicVisibilitySql() . " LIMIT 1");
                $stmt->execute([$pageRefId]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    $cache[$cacheKey] = ['title' => trim((string)$row['title']), 'path' => foodCardPublicPath($row)];
                    return $cache[$cacheKey];
                }
                break;

            case 'recipe':
                $stmt = $pdo->prepare(
                    "SELECT r.id, r.title, r.slug FROM cms_recipes r
                     INNER JOIN cms_recipe_categories c ON c.id = r.category_id AND c.is_active = 1
                     WHERE r.id = ? AND " . recipePublicVisibilitySql('r') . " LIMIT 1"
                );
                $stmt->execute([$pageRefId]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    $cache[$cacheKey] = ['title' => trim((string)$row['title']), 'path' => recipePublicPath($row)];
                    return $cache[$cacheKey];
                }
                break;

            case 'gallery_album':
                $stmt = $pdo->prepare("SELECT id, name, slug FROM cms_gallery_albums WHERE id = ? AND " . galleryAlbumPublicVisibilitySql() . " LIMIT 1");
                $stmt->execute([$pageRefId]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    $cache[$cacheKey] = ['title' => trim((string)$row['name']), 'path' => galleryAlbumPublicPath($row)];
                    return $cache[$cacheKey];
                }
                break;

            case 'gallery_photo':
                $stmt = $pdo->prepare(
                    "SELECT p.id, p.title, p.slug FROM cms_gallery_photos p
                     INNER JOIN cms_gallery_albums a ON a.id = p.album_id
                     WHERE p.id = ? AND " . galleryPhotoPublicVisibilitySql('p', 'a') . " LIMIT 1"
                );
                $stmt->execute([$pageRefId]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    $title = trim((string)($row['title'] ?? ''));
                    $cache[$cacheKey] = [
                        'title' => $title !== '' ? $title : 'Fotografie #' . $pageRefId,
                        'path' => galleryPhotoPublicPath($row),
                    ];
                    return $cache[$cacheKey];
                }
                break;

            case 'podcast_show':
                $stmt = $pdo->prepare("SELECT id, title, slug FROM cms_podcast_shows WHERE id = ? AND " . podcastShowPublicVisibilitySql() . " LIMIT 1");
                $stmt->execute([$pageRefId]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    $cache[$cacheKey] = ['title' => trim((string)$row['title']), 'path' => podcastShowPublicPath($row)];
                    return $cache[$cacheKey];
                }
                break;

            case 'podcast_episode':
                $stmt = $pdo->prepare(
                    "SELECT e.id, e.title, e.slug, s.slug AS show_slug
                     FROM cms_podcasts e
                     INNER JOIN cms_podcast_shows s ON s.id = e.show_id
                     WHERE e.id = ? AND " . podcastEpisodePublicVisibilitySql('e', 's') . "
                     LIMIT 1"
                );
                $stmt->execute([$pageRefId]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    $cache[$cacheKey] = ['title' => trim((string)$row['title']), 'path' => podcastEpisodePublicPath($row)];
                    return $cache[$cacheKey];
                }
                break;

            case 'place':
                $stmt = $pdo->prepare("SELECT id, name, slug FROM cms_places WHERE id = ? AND " . placePublicVisibilitySql() . " LIMIT 1");
                $stmt->execute([$pageRefId]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    $cache[$cacheKey] = ['title' => trim((string)$row['name']), 'path' => placePublicPath($row)];
                    return $cache[$cacheKey];
                }
                break;

            case 'form':
                $stmt = $pdo->prepare("SELECT id, title, slug FROM cms_forms WHERE id = ? AND is_active = 1 LIMIT 1");
                $stmt->execute([$pageRefId]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    $cache[$cacheKey] = ['title' => trim((string)$row['title']), 'path' => formPublicPath($row)];
                    return $cache[$cacheKey];
                }
                break;
        }
    } catch (\PDOException $e) {
    }

    $cache[$cacheKey] = $fallback;
    return $fallback;
}

/**
 * @return list<array{stat_date:string,page_type:string,page_ref_id:int,normalized_path:string,path_hash:string,module_key:string,title_snapshot:string,total_views:int,unique_visitors:int}>
 */
function statsBuildRawContentDailyRows(PDO $pdo, string $dateFrom, string $dateTo): array
{
    $stmt = $pdo->prepare(
        "SELECT DATE(created_at) AS stat_date,
                page_url, page_type, COALESCE(page_ref_id, 0) AS page_ref_id, ip_hash
         FROM cms_page_views
         WHERE created_at >= ?
           AND created_at < DATE_ADD(?, INTERVAL 1 DAY)
         ORDER BY created_at, id"
    );
    $stmt->execute([$dateFrom, $dateTo]);

    /** @var array<string,array{stat_date:string,page_type:string,page_ref_id:int,normalized_path:string,path_hash:string,module_key:string,total_views:int,visitor_hashes:array<string,bool>}> $buckets */
    $buckets = [];
    while ($row = $stmt->fetch()) {
        if (!is_array($row)) {
            continue;
        }

        $pageType = trim((string)($row['page_type'] ?? ''));
        $moduleKey = statsPageTypeModuleKey($pageType);
        if ($moduleKey === '') {
            continue;
        }

        $normalizedPath = statsNormalizePagePath((string)($row['page_url'] ?? ''));
        $pathHash = statsContentPathHash($normalizedPath);
        $pageRefId = max(0, (int)($row['page_ref_id'] ?? 0));
        $statDate = (string)($row['stat_date'] ?? '');
        if ($statDate === '') {
            continue;
        }

        // Jedna položka může mít několik adres i během jednoho dne.
        $bucketKey = implode('|', [$statDate, $pageType, (string)$pageRefId, $pageRefId > 0 ? '' : $pathHash]);
        if (!isset($buckets[$bucketKey])) {
            $buckets[$bucketKey] = [
                'stat_date' => $statDate,
                'page_type' => $pageType,
                'page_ref_id' => $pageRefId,
                'normalized_path' => $normalizedPath,
                'path_hash' => $pathHash,
                'module_key' => $moduleKey,
                'total_views' => 0,
                'visitor_hashes' => [],
            ];
        }

        $buckets[$bucketKey]['total_views']++;
        $ipHash = trim((string)($row['ip_hash'] ?? ''));
        if ($ipHash !== '') {
            $buckets[$bucketKey]['visitor_hashes'][$ipHash] = true;
        }
    }

    $dailyRows = [];
    foreach ($buckets as $bucket) {
        $content = statsContentResolve($pdo, $bucket['page_type'], $bucket['page_ref_id']);
        $title = trim($content['title']);
        if ($title === '') {
            $title = 'Obsah bez názvu';
        }

        $dailyRows[] = [
            'stat_date' => $bucket['stat_date'],
            'page_type' => $bucket['page_type'],
            'page_ref_id' => $bucket['page_ref_id'],
            'normalized_path' => $bucket['normalized_path'],
            'path_hash' => $bucket['path_hash'],
            'module_key' => $bucket['module_key'],
            'title_snapshot' => mb_substr($title, 0, 255),
            'total_views' => $bucket['total_views'],
            'unique_visitors' => count($bucket['visitor_hashes']),
        ];
    }

    return $dailyRows;
}

/**
 * @param list<array{stat_date:string,page_type:string,page_ref_id:int,normalized_path:string,path_hash:string,module_key:string,title_snapshot:string,total_views:int,unique_visitors:int}> $dailyRows
 */
function statsUpsertContentDailyRows(PDO $pdo, array $dailyRows): void
{
    if ($dailyRows === []) {
        return;
    }

    $stmt = $pdo->prepare(
        "INSERT INTO cms_stats_content_daily
            (stat_date, page_type, page_ref_id, normalized_path, path_hash, module_key, title_snapshot, total_views, unique_visitors)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            normalized_path = VALUES(normalized_path),
            module_key = VALUES(module_key),
            title_snapshot = VALUES(title_snapshot),
            total_views = VALUES(total_views),
            unique_visitors = VALUES(unique_visitors),
            updated_at = NOW()"
    );

    foreach ($dailyRows as $row) {
        $stmt->execute([
            $row['stat_date'],
            $row['page_type'],
            $row['page_ref_id'],
            $row['normalized_path'],
            $row['path_hash'],
            $row['module_key'],
            $row['title_snapshot'],
            $row['total_views'],
            $row['unique_visitors'],
        ]);
    }
}

// Stejná podmínka pro výběr dávky i pro souhrn po jejím zápisu.
function statsContentMismatchQuery(PDO $pdo, ?int $limit): PDOStatement
{
    $pageTypes = array_values(array_unique(array_merge(['page'], array_keys(moduleStatsPageTypeMap()))));
    $pageTypePlaceholders = implode(',', array_fill(0, count($pageTypes), '?'));
    $sql = "SELECT DISTINCT raw_stats.stat_date
         FROM (
            SELECT DATE(created_at) AS stat_date,
                   page_type, GREATEST(COALESCE(page_ref_id, 0), 0) AS ref_id,
                   COUNT(*) AS raw_views
            FROM cms_page_views
            WHERE created_at < CURDATE()
              AND page_type IN ({$pageTypePlaceholders})
            GROUP BY DATE(created_at), page_type, GREATEST(COALESCE(page_ref_id, 0), 0)
         ) raw_stats
         LEFT JOIN cms_stats_content_daily content_stats
             ON content_stats.stat_date = raw_stats.stat_date
            AND content_stats.page_type = raw_stats.page_type
            AND content_stats.page_ref_id = raw_stats.ref_id
         GROUP BY raw_stats.stat_date, raw_stats.page_type, raw_stats.ref_id, raw_stats.raw_views
         HAVING COALESCE(SUM(content_stats.total_views), 0) < raw_stats.raw_views";
    if ($limit === null) {
        $sql = "SELECT MIN(stat_date) AS first_pending, COUNT(*) AS remaining FROM ({$sql}) pending_days";
    } else {
        $sql .= ' ORDER BY raw_stats.stat_date ASC LIMIT ' . max(1, min(30, $limit));
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($pageTypes);
    return $stmt;
}

/** @return list<string> */
function statsContentDailyMismatchDates(PDO $pdo, int $limit = 7): array
{
    $stmt = statsContentMismatchQuery($pdo, $limit);
    return array_values(array_filter(
        array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)),
        static fn (string $statDate): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $statDate) === 1
    ));
}

function statsAggregateContentDaily(PDO $pdo): int
{
    $processed = 0;
    // Raw retention can leave only part of a day. Never replace a complete
    // bucket with a smaller sample, or forget other pages from the same day.
    $read = $pdo->prepare('SELECT page_type, page_ref_id, path_hash, total_views FROM cms_stats_content_daily WHERE stat_date = ? FOR UPDATE');
    $deleteAliases = $pdo->prepare('DELETE FROM cms_stats_content_daily WHERE stat_date = ? AND page_type = ? AND page_ref_id = ? AND path_hash <> ?');
    $key = static fn (array $row): string => $row['page_type'] . '|' . $row['page_ref_id'] . '|' . ((int)$row['page_ref_id'] > 0 ? '' : $row['path_hash']);
    foreach (statsContentDailyMismatchDates($pdo) as $statDate) {
        $dailyRows = statsBuildRawContentDailyRows($pdo, $statDate, $statDate);
        if ($dailyRows === []) {
            continue;
        }
        $pdo->beginTransaction();
        try {
            $read->execute([$statDate]);
            $archived = [];
            while ($stored = $read->fetch(PDO::FETCH_ASSOC)) {
                $bucket = $key($stored);
                $archived[$bucket] = ($archived[$bucket] ?? 0) + (int)$stored['total_views'];
            }
            $updates = [];
            foreach ($dailyRows as $row) {
                $prior = $archived[$key($row)] ?? 0;
                if ($row['total_views'] <= $prior) {
                    continue;
                }
                if ($prior > 0 && $row['page_ref_id'] > 0) {
                    $deleteAliases->execute([$statDate, $row['page_type'], $row['page_ref_id'], $row['path_hash']]);
                }
                $updates[] = $row;
            }
            statsUpsertContentDailyRows($pdo, $updates);
            $pdo->commit();
            if ($updates !== []) {
                $processed++;
            }
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
    return $processed;
}

/**
 * @return list<array{key:string,module_key:string,module_label:string,page_type:string,page_ref_id:int,normalized_path:string,title:string,path:string,views:int,unique_visitors:int}>
 */
function statsLoadContentTrendRows(PDO $pdo, string $dateFrom, string $dateTo, string $moduleFilter = 'all'): array
{
    /** @var array<string,array{key:string,module_key:string,module_label:string,page_type:string,page_ref_id:int,normalized_path:string,title:string,path:string,views:int,unique_visitors:int}> $rows */
    $rows = [];
    $addRow = static function (
        string $pageType,
        int $pageRefId,
        string $moduleKey,
        string $normalizedPath,
        int $views,
        int $uniqueVisitors
    ) use (&$rows, $moduleFilter): void {
        if ($moduleKey !== statsPageTypeModuleKey($pageType) || !statsContentModuleIsVisible($moduleKey)) {
            return;
        }
        if ($moduleFilter !== 'all' && $moduleFilter !== $moduleKey) {
            return;
        }

        $normalizedPath = statsNormalizePagePath($normalizedPath);
        $key = implode('|', [$pageType, (string)$pageRefId, $pageRefId > 0 ? '' : statsContentPathHash($normalizedPath)]);
        if (!isset($rows[$key])) {
            $rows[$key] = [
                'key' => $key,
                'module_key' => $moduleKey,
                'module_label' => statsContentModuleLabel($moduleKey),
                'page_type' => $pageType,
                'page_ref_id' => $pageRefId,
                'normalized_path' => $normalizedPath,
                'title' => '',
                'path' => '',
                'views' => 0,
                'unique_visitors' => 0,
            ];
        }

        $rows[$key]['views'] += max(0, $views);
        $rows[$key]['unique_visitors'] += max(0, $uniqueVisitors);
    };

    $today = date('Y-m-d');
    if ($dateFrom < $today) {
        $stmt = $pdo->prepare(
            "SELECT page_type,
                    page_ref_id,
                    normalized_path,
                    module_key,
                    SUM(total_views) AS views,
                    SUM(unique_visitors) AS unique_visitors
             FROM cms_stats_content_daily
             WHERE stat_date >= ?
               AND stat_date <= ?
               AND stat_date < ?
             GROUP BY page_type, page_ref_id, normalized_path, path_hash, module_key"
        );
        $stmt->execute([$dateFrom, $dateTo, $today]);
        foreach ($stmt->fetchAll() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $addRow(
                (string)($row['page_type'] ?? ''),
                (int)($row['page_ref_id'] ?? 0),
                (string)($row['module_key'] ?? ''),
                (string)($row['normalized_path'] ?? '/'),
                (int)($row['views'] ?? 0),
                (int)($row['unique_visitors'] ?? 0)
            );
        }
    }

    if ($dateFrom <= $today && $dateTo >= $today) {
        foreach (statsBuildRawContentDailyRows($pdo, $today, $today) as $row) {
            $addRow(
                $row['page_type'],
                $row['page_ref_id'],
                $row['module_key'],
                $row['normalized_path'],
                $row['total_views'],
                $row['unique_visitors']
            );
        }
    }

    foreach ($rows as $key => $row) {
        $resolved = statsContentResolve($pdo, $row['page_type'], $row['page_ref_id']);
        $rows[$key]['title'] = $resolved['title'] !== '' ? $resolved['title'] : 'Obsah bez názvu č. ' . $row['page_ref_id'];
        $rows[$key]['path'] = $resolved['path'];
    }

    uasort(
        $rows,
        static fn (array $a, array $b): int => $b['views'] <=> $a['views']
            ?: strcmp($a['title'], $b['title']) ?: strcmp($a['key'], $b['key'])
    );

    return array_values($rows);
}

function trackPageView(string $pageType = 'other', ?int $refId = null): void
{
    static $done = false;
    if ($done || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return;
    }
    $done = true;

    if (getSetting('visitor_tracking_enabled', '0') !== '1') {
        return;
    }
    if (!isModuleEnabled('statistics')) {
        return;
    }
    if (isset($_SESSION['cms_user_id'])) {
        return;
    } // admin/spolupracovník

    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    if ($ua === '' || preg_match('/bot|crawl|spider|slurp|wget|curl/i', $ua)) {
        return;
    }

    $ip      = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $ipHash  = hash('sha256', $ip . '|' . date('Y-m-d'));
    $pageUrl = statsNormalizePagePath((string)($_SERVER['REQUEST_URI'] ?? '/'));
    $ref     = statsNormalizeReferrer(is_string($_SERVER['HTTP_REFERER'] ?? null) ? $_SERVER['HTTP_REFERER'] : '');

    try {
        db_connect()->prepare(
            "INSERT INTO cms_page_views (page_url, page_type, page_ref_id, ip_hash, user_agent, referrer)
             VALUES (?, ?, ?, ?, ?, ?)"
        )->execute([
            $pageUrl,
            $pageType,
            $refId,
            $ipHash,
            mb_substr($ua, 0, 500),
            $ref,
        ]);
    } catch (\PDOException $e) {
        // Tabulka nemusí existovat
    }
}

/**
 * Počet unikátních návštěvníků online (za posledních 5 minut).
 */
function getOnlineCount(): int
{
    try {
        return (int)db_connect()->query(
            "SELECT COUNT(DISTINCT ip_hash) FROM cms_page_views
             WHERE created_at >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)"
        )->fetchColumn();
    } catch (\PDOException $e) {
        return 0;
    }
}

/**
 * Vrátí statistiky návštěvnosti: online, today, month, total.
 *
 * @return array{online:int, today:int, month:int, total:int}
 */
function getVisitorStats(bool $throwOnError = false): array
{
    $stats = ['online' => 0, 'today' => 0, 'month' => 0, 'total' => 0];
    try {
        $pdo = db_connect();

        // Online (posledních 5 min)
        $stats['online'] = (int)$pdo->query(
            "SELECT COUNT(DISTINCT ip_hash) FROM cms_page_views
             WHERE created_at >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)"
        )->fetchColumn();

        // Dnes (unikátní IP)
        $stats['today'] = (int)$pdo->query(
            "SELECT COUNT(DISTINCT ip_hash) FROM cms_page_views
             WHERE DATE(created_at) = CURDATE()"
        )->fetchColumn();

        // Měsíc = agregáty z cms_stats_daily + dnešní live data
        $monthAgg = (int)$pdo->query(
            "SELECT COALESCE(SUM(unique_visitors), 0) FROM cms_stats_daily
             WHERE stat_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
               AND stat_date < CURDATE()"
        )->fetchColumn();
        $stats['month'] = $monthAgg + $stats['today'];

        // Celkem = agregáty + dnešní live data
        $totalAgg = (int)$pdo->query(
            "SELECT COALESCE(SUM(unique_visitors), 0) FROM cms_stats_daily
             WHERE stat_date < CURDATE()"
        )->fetchColumn();
        $stats['total'] = $totalAgg + $stats['today'];

    } catch (\PDOException $e) {
        if ($throwOnError) {
            throw $e;
        }
        // Tabulky nemusí existovat
    }
    return $stats;
}
/**
 * Nejstarší nezpracovaný den chráníme před smazáním včetně všech novějších.
 * @return array{processed:int, remaining:int}
 */
function statsRetentionBatch(PDO $pdo, int $days): array
{
    $processed = statsAggregateContentDaily($pdo);

    $pdo->exec(
        "INSERT INTO cms_stats_daily (stat_date, total_views, unique_visitors)
         SELECT DATE(created_at), COUNT(*), COUNT(DISTINCT ip_hash)
         FROM cms_page_views
         WHERE created_at < CURDATE()
         GROUP BY DATE(created_at)
         ON DUPLICATE KEY UPDATE total_views = GREATEST(total_views, VALUES(total_views)),
                                 unique_visitors = GREATEST(unique_visitors, VALUES(unique_visitors))"
    );

    $pending = statsContentMismatchQuery($pdo, null)->fetch(PDO::FETCH_ASSOC);
    if ($pending === false || !isset($pending['remaining'])
        || ((int)$pending['remaining'] > 0 && !isset($pending['first_pending']))) {
        throw new PDOException('Missing statistics retention boundary');
    }
    $pdo->prepare(
        "DELETE FROM cms_page_views
         WHERE created_at < DATE_SUB(CURDATE(), INTERVAL ? DAY)
           AND created_at < ?"
    )->execute([max(1, $days), $pending['first_pending'] ?? '9999-12-31']);

    return ['processed' => $processed, 'remaining' => (int)$pending['remaining']];
}

function statsProcessRetention(PDO $pdo, int $days): bool
{
    return statsRetentionBatch($pdo, $days)['remaining'] === 0;
}

/** @return array{processed:int, remaining:int}|null Při chybě není počet zbývajících dnů znám. */
function statsCleanupReport(): ?array
{
    static $checked = false;
    static $report = null;
    if (!$checked) {
        $checked = true;
        try {
            $report = statsRetentionBatch(db_connect(), (int)getSetting('stats_retention_days', '90'));
        } catch (PDOException $e) {
            koraLog('warning', 'statistics aggregation failed', ['code' => $e->getCode()]);
        }
    }
    return $report;
}

function statsCleanup(): bool
{
    return (statsCleanupReport()['remaining'] ?? null) === 0;
}

/** @param array{processed:int, remaining:int}|null $report */
function statsCleanupMessage(?array $report): string
{
    if ($report === null) {
        return 'Přepočet návštěvnosti selhal. Zkontrolujte provozní log PHP.';
    }
    if ($report['remaining'] === 0) {
        return 'Přepočet návštěvnosti byl dokončen.';
    }
    if ($report['processed'] === 0) {
        return 'Přepočet návštěvnosti nepostoupil. Zbývá dní: ' . $report['remaining'] . '. Zkontrolujte statistiky a další běh cronu.';
    }
    return 'Přepočet návštěvnosti probíhá. Počet dní zpracovaných v této dávce: ' . $report['processed']
        . '. Počet zbývajících dní: ' . $report['remaining'] . '. Pokračování při dalším spuštění.';
}

/**
 * Výchozí pořadí modulů v navigaci.
 *
 * @return array<string, array{0:string, 1:string}>
 */
function navModuleDefaults(): array
{
    return moduleNavigationDefaults();
}

/**
 * Vrátí aktuální pořadí klíčů modulů dle nastavení (nebo výchozí).
 *
 * @return list<string>
 */
function navModuleOrder(): array
{
    $defaults = array_keys(navModuleDefaults());
    $saved    = getSetting('nav_module_order', '');
    if ($saved === '') {
        return $defaults;
    }

    $order = array_filter(explode(',', $saved), fn ($k) => isset(navModuleDefaults()[$k]));
    $order = array_values($order);
    // Přidej nové moduly, které v uloženém pořadí chybí
    foreach ($defaults as $k) {
        if (!in_array($k, $order, true)) {
            $order[] = $k;
        }
    }
    return $order;
}

/**
 * @param array<string,mixed> $form
 * @return string[]
 */
function formPublicNavigationStatusParts(array $form): array
{
    $parts = ['Formulář'];

    if ((int)($form['show_in_nav'] ?? 0) !== 1) {
        $parts[] = 'mimo navigaci';
    }
    if ((int)($form['is_active'] ?? 0) !== 1) {
        $parts[] = 'nezveřejněný';
    }
    if (!isModuleEnabled('forms')) {
        $parts[] = 'modul vypnutý';
    }
    if (trim((string)($form['title'] ?? '')) === '') {
        $parts[] = 'bez názvu';
    }

    return $parts;
}

/**
 * @param array<string,mixed> $form
 */
function formVisibleInPublicNavigation(array $form): bool
{
    if (!isModuleEnabled('forms')) {
        return false;
    }

    if ((int)($form['show_in_nav'] ?? 0) !== 1) {
        return false;
    }

    if ((int)($form['is_active'] ?? 0) !== 1) {
        return false;
    }

    return trim((string)($form['title'] ?? '')) !== '';
}

/**
 * @return array<int, array<string,mixed>>
 */
function loadPublicNavigationForms(): array
{
    if (!isModuleEnabled('forms')) {
        return [];
    }

    try {
        $rows = db_connect()->query(
            "SELECT id, title, slug, is_active, show_in_nav
             FROM cms_forms
             ORDER BY title, id"
        )->fetchAll();
    } catch (\PDOException $e) {
        return [];
    }

    $visibleForms = [];
    foreach ($rows as $row) {
        if (!is_array($row) || !formVisibleInPublicNavigation($row)) {
            continue;
        }

        $visibleForms[(int)($row['id'] ?? 0)] = $row;
    }

    return $visibleForms;
}

/**
 * Expand the legacy module:blog placeholder at its original position.
 * @param list<string> $available
 * @param list<string> $legacyModules
 * @return list<string>
 */
function siteNavigationOrder(array $available, string $saved, array $legacyModules): array
{
    $blogs = [];
    $requested = [];
    foreach ($available as $key) {
        if (str_starts_with($key, 'blog:')) {
            $blogs[] = $key;
        } elseif ($saved === '' && str_starts_with($key, 'page:')) {
            $requested[] = $key;
        }
    }
    $entries = $saved === '' ? array_map(static fn (string $key): string => 'module:' . $key, $legacyModules) : explode(',', $saved);
    foreach ($entries as $entry) {
        if (trim($entry) === 'module:blog') {
            array_push($requested, ...$blogs);
            $blogs = [];
        } else {
            $requested[] = $entry;
        }
    }
    return orderedNavigationKeys($available, $requested);
}

/** Navigace webu – zobrazí jen povolené moduly v nastavitelném pořadí */
function siteNav(string $current = ''): string
{
    $cur = static fn (string $key): string => $current === $key ? ' aria-current="page"' : '';
    $li = static function (string $href, string $label, string $key) use ($cur): string {
        return '<li><a href="' . h($href) . '"' . $cur($key) . '>' . h($label) . '</a></li>' . "\n";
    };

    $navHeadingId = 'site-nav-heading';
    $nav = '<nav aria-labelledby="' . $navHeadingId . '">';
    $nav .= '<h2 id="' . $navHeadingId . '" class="sr-only">Hlavní navigace</h2><ul>' . "\n";
    $nav .= $li(BASE_URL . '/index.php', 'Domů', 'home');

    $entries = [];
    foreach (navModuleDefaults() as $key => [$href, $label]) {
        if (!isModuleEnabled($key)) {
            continue;
        }
        if ($key === 'blog') {
            foreach (getAllBlogs() as $blog) {
                if ((int)($blog['show_in_nav'] ?? 1) === 1) {
                    $entries['blog:' . (int)$blog['id']] = $li(blogIndexPath($blog), (string)$blog['name'], 'blog:' . $blog['slug']);
                }
            }
        } else {
            $entries['module:' . $key] = $li(BASE_URL . $href, $label, $key);
        }
    }
    try {
        $pages = db_connect()->query(
            "SELECT id, title, slug FROM cms_pages
             WHERE blog_id IS NULL AND show_in_nav = 1 AND is_published = 1
               AND COALESCE(status, 'published') = 'published' AND deleted_at IS NULL
               AND (publish_at IS NULL OR publish_at <= NOW())
               AND (unpublish_at IS NULL OR unpublish_at > NOW())
             ORDER BY nav_order, title, id"
        )->fetchAll();
        foreach ($pages as $page) {
            $entries['page:' . (int)$page['id']] = $li(pagePublicPath($page), (string)$page['title'], 'page:' . $page['slug']);
        }
    } catch (\PDOException $e) {
        koraLog('warning', 'public navigation pages unavailable', ['error_code' => $e->getCode()]);
    }
    foreach (loadPublicNavigationForms() as $formId => $form) {
        $key = 'form:' . $formId;
        $entries[$key] = $li(formPublicPath($form), (string)$form['title'], $key);
    }
    foreach (loadNavigationLinks(db_connect(), null, true) as $linkEntry) {
        $attributes = navigationLinkAnchorAttributes($linkEntry);
        if ($attributes !== '') {
            $entries['link:' . (int)$linkEntry['id']] = '<li><a ' . $attributes . '>' . h((string)$linkEntry['title'])
                . navigationLinkAccessibleSuffix($linkEntry) . '</a></li>' . "\n";
        }
    }
    foreach (siteNavigationOrder(array_keys($entries), getSetting('nav_order_unified', ''), navModuleOrder()) as $key) {
        $nav .= $entries[$key];
    }
    if (showAdminNavigation()) {
        $nav .= $li(BASE_URL . '/admin/index.php', 'Administrace', 'admin');
    }

    return $nav . '</ul></nav>';
}
