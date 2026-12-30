<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
requireHttpMethods(['GET', 'HEAD']);

if (!isModuleEnabled('board')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');
$boardLabel = boardModulePublicLabel();
$archiveTitle = boardModuleArchiveTitle();
$allItemsLabel = boardModuleAllItemsLabel();
$emptyState = boardModuleListingEmptyState();
$perPage = max(1, (int)getSetting('board_per_page', '10'));

$filterErrors = [];
$search = siteSearchInput(is_string($_GET['q'] ?? '') ? trim((string)($_GET['q'] ?? '')) : null, true);
$q = $search['query'];
if ($search['error'] !== '') {
    $filterErrors['q'] = $search['error'];
}
$categoryId = inputInt('get', 'kat');
$categorySlug = publicRouteSlug($_GET['category_slug'] ?? null);
$monthFilter = is_string($_GET['month'] ?? '') ? trim((string)($_GET['month'] ?? '')) : '';
$scope = $_GET['scope'] ?? 'current';
if (!in_array($scope, ['current', 'archive', 'all'], true)) {
    $filterErrors['scope'] = 'Neplatný rozsah výpisu. Vyberte rozsah v nabídce nebo použijte filtr pro aktuální položky.';
    $scope = 'current';
}
$monthPattern = '/\A[1-9][0-9]{3}-(?:0[1-9]|1[0-2])\z/';
if (!is_string($_GET['month'] ?? '') || ($monthFilter !== '' && !preg_match($monthPattern, $monthFilter))) {
    $filterErrors['month'] = 'Neplatné období vyvěšení. Vyberte měsíc z nabídky nebo všechna období.';
    $monthFilter = '';
}

$categories = $pdo->query(
    "SELECT c.id, c.name, c.slug, c.description, c.meta_title, c.meta_description, c.updated_at
     FROM cms_board_categories c
     WHERE EXISTS (SELECT 1 FROM cms_board b WHERE b.category_id = c.id AND " . boardPublicVisibilitySql('b') . ")
     ORDER BY c.sort_order, c.name, c.id"
)->fetchAll();
$activeCategory = null;
$hasSlug = array_key_exists('category_slug', $_GET);
$hasCategoryId = ($_GET['kat'] ?? '') !== '';
foreach ($categories as $key => $category) {
    $category['slug'] = publicRouteSlug($category['slug']);
    $categories[$key] = $category;
    if (($hasSlug || $hasCategoryId)
        && (!$hasSlug || ($categorySlug !== '' && $category['slug'] === $categorySlug))
        && (!$hasCategoryId || (int)$category['id'] === $categoryId)) {
        $activeCategory = $category;
        $categoryId = (int)$category['id'];
    }
}
if (($hasSlug || $hasCategoryId) && $activeCategory === null) {
    renderPublicNotFoundPage([
        'title' => 'Kategorie nenalezena',
        'body_class' => 'page-board-category-not-found',
    ]);
}

$monthOptions = [];
$monthsUnavailable = false;
try {
    $monthStmt = $pdo->query(
        "SELECT DATE_FORMAT(posted_date, '%Y-%m') AS month_key, COUNT(*) AS item_count
         FROM cms_board
         WHERE " . boardPublicVisibilitySql() . "
         GROUP BY month_key
         ORDER BY month_key DESC"
    );
    foreach ($monthStmt->fetchAll() as $monthRow) {
        $monthKey = (string)($monthRow['month_key'] ?? '');
        if (!preg_match($monthPattern, $monthKey)) {
            continue;
        }
        $monthDate = DateTimeImmutable::createFromFormat('!Y-m', $monthKey);
        $monthOptions[$monthKey] = [
            'key' => $monthKey,
            'label' => $monthDate ? formatCzechMonthYear($monthDate) : $monthKey,
            'count' => (int)($monthRow['item_count'] ?? 0),
        ];
    }
} catch (\PDOException $e) {
    $monthsUnavailable = true;
    koraLog('warning', 'board archive months query failed', ['exception' => $e]);
}

$whereParts = [boardPublicVisibilitySql('b')];
$params = [];

if ($filterErrors !== []) {
    $whereParts[] = '1 = 0';
} elseif ($q !== '') {
    $searchParts = [];
    foreach (['b.title', 'b.excerpt', 'b.description', 'b.original_name', 'b.contact_name', 'b.contact_phone', 'b.contact_email', 'c.name'] as $field) {
        $searchParts[] = "{$field} LIKE ? ESCAPE '!'";
    }
    $whereParts[] = '(' . implode(' OR ', $searchParts) . ')';
    $params = array_fill(0, count($searchParts), siteSearchLikePattern($q));
}

if ($categoryId !== null) {
    $whereParts[] = 'b.category_id = ?';
    $params[] = $categoryId;
}

if ($monthFilter !== '') {
    $selectedDate = new DateTimeImmutable($monthFilter . '-01');
    // I měsíc bez výsledků musí jít ve formuláři poznat a zrušit.
    $monthOptions[$monthFilter] ??= ['key' => $monthFilter, 'label' => formatCzechMonthYear($selectedDate), 'count' => 0];
    $whereParts[] = 'b.posted_date BETWEEN ? AND ?';
    $params[] = $selectedDate->format('Y-m-d');
    $params[] = $selectedDate->format('Y-m-t');
}

$countBoardItemsForScope = static function (string $scopeKey) use ($pdo, $whereParts, $params): int {
    $scopeWhereParts = $whereParts;
    if ($scopeKey !== 'all') {
        $scopeWhereParts[] = '(' . boardScopeVisibilitySql($scopeKey, 'b') . ')';
    }

    $whereSql = 'WHERE ' . implode(' AND ', $scopeWhereParts);
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM cms_board b
         LEFT JOIN cms_board_categories c ON c.id = b.category_id
         {$whereSql}"
    );
    $stmt->execute($params);

    return (int)$stmt->fetchColumn();
};

$scopeCounts = [
    'current' => $countBoardItemsForScope('current'),
    'archive' => $countBoardItemsForScope('archive'),
    'all' => $countBoardItemsForScope('all'),
];

$scopeWhereParts = $whereParts;
if ($scope !== 'all') {
    $scopeWhereParts[] = '(' . boardScopeVisibilitySql($scope, 'b') . ')';
}
$whereSql = 'WHERE ' . implode(' AND ', $scopeWhereParts);

$pagination = paginateArray($scopeCounts[$scope], $perPage, inputInt('get', 'strana') ?? 1);
['total' => $totalItems, 'totalPages' => $pages, 'page' => $page, 'offset' => $offset] = $pagination;

$stmt = $pdo->prepare(
    "SELECT b.*, NOW() AS visibility_now, COALESCE(c.name, '') AS category_name, COALESCE(c.slug, '') AS category_slug
     FROM cms_board b
     LEFT JOIN cms_board_categories c ON c.id = b.category_id
     {$whereSql}
     ORDER BY b.is_pinned DESC, b.posted_date DESC, b.created_at DESC, b.title, b.id DESC
     LIMIT ? OFFSET ?"
);
$stmt->execute(array_merge($params, [$perPage, $offset]));
$items = $itemsGrouped = [];
foreach ($stmt->fetchAll() as $document) {
    $canDownload = boardIsPubliclyReachable($document, (string)$document['visibility_now']);
    $document['board_today'] = substr((string)$document['visibility_now'], 0, 10);
    $document['slug'] = publicRouteSlug($document['slug']);
    $document['category_slug'] = publicRouteSlug($document['category_slug']);
    unset($document['preview_token'], $document['visibility_now']);
    $document = hydrateBoardPresentation($document, $canDownload);
    $items[] = $document;
    $itemsGrouped[$document['category_name'] !== '' ? $document['category_name'] : 'Ostatní'][] = $document;
}
ksort($itemsGrouped);
$showCategoryHeadings = count($itemsGrouped) > 1;

$listingBase = $activeCategory !== null ? boardCategoryPath($activeCategory) : BASE_URL . '/board/index.php';
$filters = ['q' => isset($filterErrors['q']) ? '' : $q, 'month' => $monthFilter];
$scopeUrl = static fn (string $key): string => appendUrlQuery($listingBase, $filters + ['scope' => $key !== 'current' ? $key : null]);
$listingQuery = array_filter($filters + [
    'scope' => $scope !== 'current' ? $scope : null,
    'kat' => $categoryId,
    'strana' => $page > 1 ? $page : null,
], static fn ($value): bool => $value !== null && $value !== '');
$listingCanonical = appendUrlQuery($listingBase, array_diff_key($listingQuery, ['kat' => true]));

$scopeLinks = [
    [
        'key' => 'current',
        'label' => $boardLabel,
        'count' => $scopeCounts['current'],
        'active' => $scope === 'current',
        'url' => $scopeUrl('current'),
    ],
    [
        'key' => 'archive',
        'label' => $archiveTitle,
        'count' => $scopeCounts['archive'],
        'active' => $scope === 'archive',
        'url' => $scopeUrl('archive'),
    ],
    [
        'key' => 'all',
        'label' => $allItemsLabel,
        'count' => $scopeCounts['all'],
        'active' => $scope === 'all',
        'url' => $scopeUrl('all'),
    ],
];

$filterSummary = [];
if ($filters['q'] !== '') {
    $filterSummary[] = 'hledání: „' . $q . '“';
}
if ($monthFilter !== '') {
    $filterSummary[] = 'období: ' . $monthOptions[$monthFilter]['label'];
}

$scopeHeading = match ($scope) {
    'archive' => $archiveTitle,
    'all' => $allItemsLabel,
    default => $boardLabel,
};
$pageHeading = $activeCategory !== null ? 'Kategorie: ' . $activeCategory['name'] : $scopeHeading;
$metaTitle = trim((string)($activeCategory['meta_title'] ?? ''));
if ($metaTitle === '') {
    $metaTitle = $pageHeading;
}
if ($activeCategory !== null && $scope !== 'current') {
    $metaTitle .= ' - ' . $scopeHeading;
}
if ($filterSummary !== []) {
    $metaTitle .= ' - ' . implode(', ', $filterSummary);
}
if ($page > 1) {
    $metaTitle .= ' - Strana ' . $page;
}
$metaTitle .= ' - ' . $siteName;
if ($activeCategory !== null) {
    array_unshift($filterSummary, 'kategorie: ' . $activeCategory['name']);
}

$paginBase = $scopeUrl($scope);
$paginBase .= str_contains($paginBase, '?') ? '&' : '?';
$canonicalPath = substr($listingCanonical, strlen(BASE_URL));
$metaDescription = '';
if ($activeCategory !== null) {
    $metaDescription = trim((string)($activeCategory['meta_description'] ?? ''));
    if ($metaDescription === '') {
        $metaDescription = normalizePlainText((string)($activeCategory['description'] ?? ''));
    }
}

renderPublicPage([
    'title' => $metaTitle,
    'meta' => [
        'title' => $metaTitle,
        'description' => $metaDescription,
        'url' => siteUrl($canonicalPath),
    ],
    'view' => 'modules/board-index',
    'view_data' => [
        'boardLabel' => $boardLabel,
        'pageHeading' => $pageHeading,
        'items' => $items,
        'itemsGrouped' => $itemsGrouped,
        'showCategoryHeadings' => $showCategoryHeadings,
        'emptyState' => $emptyState,
        'scope' => $scope,
        'scopeLinks' => $scopeLinks,
        'searchQuery' => $q,
        'selectedCategoryId' => $categoryId,
        'activeCategory' => $activeCategory,
        'selectedMonth' => $monthFilter,
        'categories' => $categories,
        'monthOptions' => array_values($monthOptions),
        'monthsUnavailable' => $monthsUnavailable,
        'listingQuery' => $listingQuery,
        'filterErrors' => $filterErrors,
        'filterSummary' => $filterSummary,
        'resultCountLabel' => $totalItems . ' ' . match ($totalItems) {
            1 => 'položka',
            2, 3, 4 => 'položky',
            default => 'položek',
        },
        'pagerHtml' => renderPager($page, $pages, $paginBase, 'Stránkování sekce ' . $boardLabel, 'Předchozí stránka', 'Další stránka'),
        'hasActiveFilters' => $filterErrors !== [] || $filterSummary !== [] || $scope !== 'current',
        'otherScopeUrl' => $totalItems === 0 && $scopeCounts['all'] > 0
            ? $scopeUrl($scope === 'current' ? 'archive' : 'current') : '',
        'clearUrl' => BASE_URL . '/board/index.php',
    ],
    'current_nav' => 'board',
    'body_class' => 'page-board-index',
    'page_kind' => 'listing',
    'admin_edit_url' => BASE_URL . '/admin/board.php',
]);
