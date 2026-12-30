<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
requireHttpMethods(['GET', 'HEAD']);

if (!isModuleEnabled('downloads')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

/**
 * @param list<array<string, mixed>> $items
 * @return array<int, list<array<string, mixed>>>
 */
function groupDownloadsByCategory(array $items): array
{
    $grouped = [];
    foreach ($items as $item) {
        $grouped[(int)($item['dl_category_id'] ?? 0)][] = $item;
    }
    uasort($grouped, static fn (array $a, array $b): int => strcmp($a[0]['category_name'] ?: 'Ostatní', $b[0]['category_name'] ?: 'Ostatní'));
    return $grouped;
}

function downloadsCountLabel(int $count): string
{
    if ($count === 1) {
        return '1 položka ke stažení';
    }
    if ($count >= 2 && $count <= 4) {
        return $count . ' položky ke stažení';
    }

    return $count . ' položek ke stažení';
}

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');
$perPage = 12;

$filters = downloadListingContext($_GET);
$q = $filters['q'] ?? '';
$categoryId = $filters['kat'] ?? null;
$categorySlug = publicRouteSlug($_GET['category_slug'] ?? null);
$typeFilter = $filters['typ'] ?? 'all';
$platformFilter = $filters['platform'] ?? '';
$sourceFilter = $filters['source'] ?? 'all';
$featuredOnly = isset($filters['featured']);

$categories = $pdo->query(
    "SELECT c.id, c.name, c.slug, c.description, c.meta_title, c.meta_description, c.updated_at, COUNT(d.id) AS item_count
     FROM cms_dl_categories c
     INNER JOIN cms_downloads d
       ON d.dl_category_id = c.id
      AND d.deleted_at IS NULL
      AND d.status = 'published'
      AND d.is_published = 1
     GROUP BY c.id, c.name, c.slug, c.description, c.meta_title, c.meta_description, c.updated_at
     ORDER BY c.name"
)->fetchAll();
$activeCategory = null;
if (isset($_GET['category_slug']) || ($_GET['kat'] ?? '') !== '') {
    foreach ($categories as $category) {
        $matches = isset($_GET['category_slug'])
            ? $categorySlug !== '' && downloadCategorySlug((string)$category['slug']) === $categorySlug
            : (int)$category['id'] === $categoryId;
        if ($matches) {
            $activeCategory = $category;
            $categoryId = (int)$category['id'];
            break;
        }
    }
    if ($activeCategory === null) {
        renderPublicNotFoundPage([
            'title' => 'Kategorie nenalezena',
            'meta' => [
                'url' => $categorySlug !== ''
                    ? BASE_URL . '/downloads/kategorie/' . rawurlencode($categorySlug)
                    : BASE_URL . '/downloads/index.php?kat=' . (int)$categoryId,
            ],
            'body_class' => 'page-download-category-not-found',
        ]);
    }
}
$platformOptions = $pdo->query(
    "SELECT DISTINCT TRIM(platform_label) AS platform_label
     FROM cms_downloads
     WHERE deleted_at IS NULL
       AND status = 'published'
       AND is_published = 1
       AND TRIM(COALESCE(platform_label, '')) <> ''
     ORDER BY platform_label"
)->fetchAll(PDO::FETCH_COLUMN);
$platformOptions = array_values(array_filter(array_map(static fn ($value): string => trim((string)$value), $platformOptions), static fn (string $value): bool => $value !== ''));
$filterErrors = [];
if (!is_string($_GET['q'] ?? '')) {
    $filterErrors['q'] = 'Zadejte jeden hledaný výraz.';
}
if (!in_array($_GET['typ'] ?? '', ['', 'all', $typeFilter], true)) {
    $filterErrors['typ'] = 'Tento typ není dostupný. Vyberte typ z nabídky.';
}
if (!is_string($_GET['platform'] ?? '') || ($platformFilter !== '' && !in_array($platformFilter, $platformOptions, true))) {
    $filterErrors['platform'] = 'Tato platforma není dostupná. Vyberte platformu z nabídky.';
    $platformFilter = '';
}
if (!in_array($_GET['source'] ?? '', ['', 'all', $sourceFilter], true)) {
    $filterErrors['source'] = 'Tento zdroj není dostupný. Vyberte zdroj z nabídky.';
}
if (!in_array($_GET['featured'] ?? '', ['', '0', '1'], true)) {
    $filterErrors['featured'] = 'Zvolte, zda zobrazit jen doporučené položky.';
}

$whereParts = [downloadPublicVisibilitySql('d')];
$params = [];
if ($filterErrors !== []) {
    $whereParts[] = '1 = 0';
}

if ($q !== '') {
    $searchParts = [];
    foreach (['d.title', 'd.excerpt', 'd.description', 'c.name', 'd.version_label', 'd.platform_label', 'd.license_label', 'd.requirements'] as $field) {
        $searchParts[] = "{$field} LIKE ? ESCAPE '!'";
    }
    $whereParts[] = '(' . implode(' OR ', $searchParts) . ')';
    $params = array_fill(0, count($searchParts), siteSearchLikePattern($q));
}

if ($categoryId !== null) {
    $whereParts[] = 'd.dl_category_id = ?';
    $params[] = $categoryId;
}

if ($typeFilter !== 'all') {
    $whereParts[] = 'd.download_type = ?';
    $params[] = $typeFilter;
}

if ($platformFilter !== '') {
    $whereParts[] = 'TRIM(d.platform_label) = ?';
    $params[] = $platformFilter;
}

if ($sourceFilter === 'local' || $sourceFilter === 'hybrid') {
    $whereParts[] = "d.filename <> ''";
}
if ($sourceFilter === 'external' || $sourceFilter === 'hybrid') {
    $whereParts[] = "d.external_url <> ''";
}

if ($featuredOnly) {
    $whereParts[] = 'd.is_featured = 1';
}

$fromSql = 'FROM cms_downloads d LEFT JOIN cms_dl_categories c ON c.id = d.dl_category_id WHERE ' . implode(' AND ', $whereParts);
$orderSql = 'ORDER BY d.is_featured DESC, COALESCE(d.release_date, DATE(d.created_at)) DESC, d.created_at DESC, d.id DESC';
if ($sourceFilter === 'all') {
    $pagination = paginate($pdo, "SELECT COUNT(*) {$fromSql}", $params, $perPage);
    $offset = $pagination['offset'];
} else {
    // Po obnově může mít položka s oběma zdroji už jen externí odkaz.
    // Ověřit před stránkováním, ale plné popisy načíst jen pro výslednou stránku.
    $candidates = $pdo->prepare("SELECT d.id, d.filename, d.file_size, d.external_url {$fromSql} {$orderSql}");
    $candidates->execute($params);
    $matchingIds = [];
    while ($candidate = $candidates->fetch()) {
        if (downloadPublicSources($candidate)['kind'] === $sourceFilter) {
            $matchingIds[] = (int)$candidate['id'];
        }
    }
    $pagination = paginateArray(count($matchingIds), $perPage);
    $pageIds = array_slice($matchingIds, $pagination['offset'], $perPage);
    $fromSql .= $pageIds === [] ? ' AND 1 = 0' : ' AND d.id IN (' . implode(',', array_fill(0, count($pageIds), '?')) . ')';
    $params = array_merge($params, $pageIds);
    $offset = 0;
}
['total' => $totalItems, 'totalPages' => $pages, 'page' => $page] = $pagination;

$stmt = $pdo->prepare(
    "SELECT d.id, d.title, d.slug, d.download_type, d.dl_category_id, COALESCE(c.name, '') AS category_name,
            d.excerpt, d.description, d.image_file, d.version_label, d.platform_label, d.license_label,
            d.project_url, d.release_date, d.requirements, d.checksum_sha256, d.series_key,
            d.external_url, d.filename, d.original_name, d.file_size, d.download_count, d.external_click_count, d.is_featured,
            d.created_at, d.updated_at
     {$fromSql}
     {$orderSql}
     LIMIT ? OFFSET ?"
);
$stmt->execute(array_merge($params, [$perPage, $offset]));
$items = array_map(
    static fn (array $download): array => hydratePublicDownloadPresentation($download),
    $stmt->fetchAll()
);

$grouped = groupDownloadsByCategory($items);
$showCategoryHeadings = count($grouped) > 1 || ($activeCategory === null && ($items[0]['category_name'] ?? '') !== '');

$catalogQuery = downloadListingContext([
    'q' => $q,
    'kat' => $categoryId,
    'typ' => $typeFilter,
    'platform' => $platformFilter,
    'source' => $sourceFilter,
    'featured' => $featuredOnly ? '1' : '0',
    'strana' => $page,
]);
$listingQuery = $catalogQuery;
if ($activeCategory !== null) {
    unset($listingQuery['kat']);
}
$listingBase = $activeCategory !== null ? downloadCategoryPath($activeCategory) : BASE_URL . '/downloads/index.php';
$listingCanonical = appendUrlQuery($listingBase, $listingQuery);
unset($listingQuery['strana']);

$filterSummary = [];
if ($q !== '') {
    $filterSummary[] = 'hledání: „' . $q . '“';
}
if ($activeCategory !== null) {
    $filterSummary[] = 'kategorie: ' . (string)$activeCategory['name'];
}
if ($typeFilter !== 'all') {
    $filterSummary[] = 'typ: ' . downloadTypeDefinitions()[$typeFilter]['label'];
}
if ($platformFilter !== '') {
    $filterSummary[] = 'platforma: ' . $platformFilter;
}
if ($sourceFilter === 'local') {
    $filterSummary[] = 'zdroj: lokální soubor';
} elseif ($sourceFilter === 'external') {
    $filterSummary[] = 'zdroj: externí odkaz';
} elseif ($sourceFilter === 'hybrid') {
    $filterSummary[] = 'zdroj: soubor i externí odkaz';
}
if ($featuredOnly) {
    $filterSummary[] = 'jen doporučené';
}

$metaTitle = 'Ke stažení - ' . $siteName;
if ($activeCategory !== null) {
    $categoryTitle = trim((string)($activeCategory['meta_title'] ?? ''));
    $metaTitle = ($categoryTitle !== '' ? $categoryTitle : (string)$activeCategory['name'] . ' - Ke stažení') . ' - ' . $siteName;
}
if ($filterSummary !== [] && $activeCategory === null) {
    $metaTitle = 'Ke stažení - ' . implode(', ', $filterSummary) . ' - ' . $siteName;
}
$metaDescription = '';
if ($activeCategory !== null) {
    $metaDescription = trim((string)($activeCategory['meta_description'] ?? ''));
    if ($metaDescription === '') {
        $metaDescription = downloadExcerpt(['excerpt' => (string)($activeCategory['description'] ?? '')], 180);
    }
}

$paginBase = appendUrlQuery($listingBase, $listingQuery);
$paginBase .= str_contains($paginBase, '?') ? '&' : '?';

$pageHeading = $activeCategory !== null ? (string)$activeCategory['name'] : 'Ke stažení';
$pageKicker = $activeCategory !== null ? 'Kategorie ke stažení' : 'Dokumenty, software a materiály';

renderPublicPage([
    'title' => $metaTitle,
    'meta' => [
        'title' => $metaTitle,
        'description' => $metaDescription,
        'url' => siteUrl(substr($listingCanonical, strlen(BASE_URL))),
    ],
    'view' => 'modules/downloads-index',
    'view_data' => [
        'catalogQuery' => $catalogQuery,
        'items' => $items,
        'grouped' => $grouped,
        'showCategoryHeadings' => $showCategoryHeadings,
        'searchQuery' => $q,
        'categories' => $categories,
        'activeCategory' => $activeCategory,
        'selectedCategoryId' => $categoryId,
        'selectedType' => $typeFilter,
        'selectedPlatform' => $platformFilter,
        'selectedSource' => $sourceFilter,
        'featuredOnly' => $featuredOnly,
        'platformOptions' => $platformOptions,
        'filterErrors' => $filterErrors,
        'filterSummary' => $filterSummary,
        'resultCountLabel' => downloadsCountLabel($totalItems),
        'pagerHtml' => renderPager($page, $pages, $paginBase, 'Stránkování sekce ke stažení', 'Předchozí stránka', 'Další stránka'),
        'hasActiveFilters' => $filterErrors !== [] || $filterSummary !== [],
        'clearUrl' => BASE_URL . '/downloads/index.php',
        'pageHeading' => $pageHeading,
        'pageKicker' => $pageKicker,
    ],
    'current_nav' => 'downloads',
    'body_class' => 'page-downloads-index',
    'page_kind' => 'listing',
    'admin_edit_url' => BASE_URL . '/admin/downloads.php',
]);
