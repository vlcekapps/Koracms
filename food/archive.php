<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
requireHttpMethods(['GET', 'HEAD']);

if (!isModuleEnabled('food')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$foodCardsCountLabel = static function (int $count): string {
    if ($count === 1) {
        return '1 lístek';
    }
    if ($count >= 2 && $count <= 4) {
        return $count . ' lístky';
    }

    return $count . ' lístků';
};

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');
$perPage = 12;

$input = siteSearchInput($_GET['q'] ?? '', true);
$q = $input['query'];
$filterType = is_string($_GET['typ'] ?? null) ? trim($_GET['typ']) : 'vse';
$scope = is_string($_GET['scope'] ?? null) ? trim($_GET['scope']) : 'all';
$foodFilters = normalizeFoodStructuredFilters($_GET);
$rawDay = $_GET['den'] ?? '';
$servingDateFilter = is_string($rawDay) ? normalizeFoodServingDate($rawDay) : '';
$dayError = $rawDay !== '' && $servingDateFilter === '' ? 'Zadejte platný den podávání, nebo datum vymažte.' : '';
$typeError = $scopeError = '';
if ((isset($_GET['typ']) && !is_string($_GET['typ'])) || !in_array($filterType, ['food', 'beverage', 'vse'], true)) {
    $typeError = 'Vyberte některý z nabízených typů lístku.';
    $filterType = 'vse';
}
if ((isset($_GET['scope']) && !is_string($_GET['scope'])) || !in_array($scope, ['current', 'upcoming', 'archive', 'all'], true)) {
    $scopeError = 'Neplatný rozsah výpisu. Zvolte období lístků.';
    $scope = 'all';
}
$invalidFilter = $input['error'] !== '' || $dayError !== '' || $typeError !== '' || $scopeError !== '';
$privateFilter = $q !== '' || foodStructuredFiltersAreActive($foodFilters);
if ($invalidFilter || $privateFilter) {
    sendNoStoreNoIndexHeaders();
}

$whereParts = [foodCardPublicVisibilitySql()];
$params = [];
if ($q !== '' && !$invalidFilter) {
    rateLimit('food_search', 30, 60);
}

if ($filterType !== 'vse') {
    $whereParts[] = 'type = ?';
    $params[] = $filterType;
}

$scopeCounts = ['current' => 0, 'upcoming' => 0, 'archive' => 0, 'all' => 0];
if (!$invalidFilter) {
    $filter = foodStructuredFilterExistsSql($foodFilters, 'cms_food_cards', $servingDateFilter, $q);
    if ($filter['sql'] !== '') {
        $whereParts[] = $filter['sql'];
        $params = array_merge($params, $filter['params']);
    }

    $counts = $pdo->prepare(
        'SELECT COUNT(*) AS total,
            SUM(' . foodCardScopeVisibilitySql('current') . ') AS current_count,
            SUM(' . foodCardScopeVisibilitySql('upcoming') . ') AS upcoming_count,
            SUM(' . foodCardScopeVisibilitySql('archive') . ') AS archive_count
         FROM cms_food_cards WHERE ' . implode(' AND ', $whereParts)
    );
    $counts->execute($params);
    $countsRow = $counts->fetch(PDO::FETCH_ASSOC);
    foreach ($scopeCounts as $key => $_count) {
        $scopeCounts[$key] = (int)$countsRow[$key === 'all' ? 'total' : $key . '_count'];
    }
}
if ($scope !== 'all') {
    $whereParts[] = '(' . foodCardScopeVisibilitySql($scope) . ')';
}
$whereSql = 'WHERE ' . implode(' AND ', $whereParts);
$pagination = paginateArray($scopeCounts[$scope], $perPage, inputInt('get', 'strana') ?? 1);
['total' => $totalItems, 'totalPages' => $pages, 'page' => $page, 'offset' => $offset] = $pagination;

$stateOrderSql = "CASE
    WHEN valid_from IS NOT NULL AND valid_from > CURDATE() THEN 1
    WHEN valid_to IS NOT NULL AND valid_to < CURDATE() THEN 2
    ELSE 0
  END";
$orderSql = match ($scope) {
    'upcoming' => 'COALESCE(valid_from, created_at) ASC, id DESC',
    'archive' => 'COALESCE(valid_to, valid_from, created_at) DESC, id DESC',
    'current' => 'is_current DESC, COALESCE(valid_from, created_at) DESC, id DESC',
    default => "{$stateOrderSql},
        CASE WHEN valid_from IS NOT NULL AND valid_from > CURDATE() THEN COALESCE(valid_from, created_at) END ASC,
        CASE WHEN valid_to IS NOT NULL AND valid_to < CURDATE() THEN COALESCE(valid_to, valid_from, created_at) END DESC,
        is_current DESC,
        COALESCE(valid_from, created_at) DESC,
        id DESC",
};

$cards = [];
if ($totalItems > 0) {
    $cardsStmt = $pdo->prepare(
        "SELECT id, type, title, slug, description, valid_from, valid_to, is_current,
                is_published, status, created_at, updated_at
         FROM cms_food_cards
         {$whereSql}
         ORDER BY {$orderSql}
         LIMIT {$perPage} OFFSET {$offset}"
    );
    $cardsStmt->execute($params);
    $cards = array_map(
        static function (array $card) use ($foodFilters, $servingDateFilter): array {
            $card['slug'] = publicRouteSlug($card['slug']);
            $card = foodApplyStructuredFiltersToCard(hydrateFoodCardPresentation($card), $foodFilters);
            return foodApplyServingDateToCard($card, $servingDateFilter);
        },
        foodAttachSectionsToCards($pdo, $cardsStmt->fetchAll())
    );
}

$buildFoodArchiveUrl = static function (array $overrides = []) use ($q, $filterType, $scope, $foodFilters, $servingDateFilter): string {
    $query = [];
    $merged = array_merge([
        'q' => $q,
        'typ' => $filterType,
        'scope' => $scope,
    ], foodStructuredFilterQueryParams($foodFilters), foodServingDateQueryParams($servingDateFilter), $overrides);

    foreach ($merged as $key => $value) {
        if ($value === null || $value === '' || ($key === 'typ' && $value === 'vse') || ($key === 'scope' && $value === 'all')) {
            continue;
        }
        $query[$key] = $value;
    }

    return BASE_URL . '/food/archive.php' . ($query !== [] ? '?' . http_build_query($query) : '');
};

$scopeLinks = [
    [
        'key' => 'current',
        'label' => 'Platí nyní',
        'count' => $scopeCounts['current'],
        'active' => $scope === 'current',
        'url' => $buildFoodArchiveUrl(['scope' => 'current', 'strana' => null]),
    ],
    [
        'key' => 'upcoming',
        'label' => 'Připravujeme',
        'count' => $scopeCounts['upcoming'],
        'active' => $scope === 'upcoming',
        'url' => $buildFoodArchiveUrl(['scope' => 'upcoming', 'strana' => null]),
    ],
    [
        'key' => 'archive',
        'label' => 'Archivní',
        'count' => $scopeCounts['archive'],
        'active' => $scope === 'archive',
        'url' => $buildFoodArchiveUrl(['scope' => 'archive', 'strana' => null]),
    ],
    [
        'key' => 'all',
        'label' => 'Všechny lístky',
        'count' => $scopeCounts['all'],
        'active' => $scope === 'all',
        'url' => $buildFoodArchiveUrl(['scope' => 'all', 'strana' => null]),
    ],
];

$filterSummary = [];
if ($q !== '') {
    $filterSummary[] = 'hledání: „' . $q . '“';
}
if ($filterType !== 'vse') {
    $filterSummary[] = 'typ: ' . foodCardTypeLabel($filterType);
}
foreach (foodStructuredFilterSummary($foodFilters) as $structuredFilterLabel) {
    $filterSummary[] = $structuredFilterLabel;
}
if ($servingDateFilter !== '') {
    $filterSummary[] = 'den: ' . foodServingDateLabel($servingDateFilter);
}

$pageHeading = match ($scope) {
    'current' => 'Právě platné lístky',
    'upcoming' => 'Připravované lístky',
    'archive' => 'Archiv lístků',
    default => 'Všechny jídelní a nápojové lístky',
};

$metaTitle = $pageHeading;
if ($invalidFilter) {
    $metaTitle .= ' – opravte filtr';
} elseif ($filterSummary !== []) {
    $metaTitle .= $privateFilter ? ' – filtrovaný výpis' : ' - ' . implode(', ', $filterSummary);
}
if ($pages > 1) {
    $metaTitle .= ' – strana ' . $page . ' z ' . $pages;
}
$metaTitle .= ' - ' . $siteName;
$canonicalUrl = $invalidFilter ? BASE_URL . '/food/archive.php' : $buildFoodArchiveUrl([
    'q' => null, 'dieta' => null, 'bez_alergenu' => null, 'pouze_dostupne' => null,
    'strana' => $page > 1 ? $page : null,
]);

$pagerBase = $buildFoodArchiveUrl(['strana' => null]);
$pagerBase .= str_contains($pagerBase, '?') ? '&' : '?';

$listingQuery = ['scope' => $scope] + foodStructuredFilterQueryParams($foodFilters);
if ($q !== '') {
    $listingQuery['q'] = $q;
}
if ($filterType !== 'vse') {
    $listingQuery['typ'] = $filterType;
}
if ($servingDateFilter !== '') {
    $listingQuery['den'] = $servingDateFilter;
}
if ($page > 1) {
    $listingQuery['strana'] = (string)$page;
}

foreach ($cards as &$card) {
    if ((string)$card['validity_label'] === '') {
        $card['validity_label'] = 'Přidáno ' . formatCzechDate((string)$card['created_at']);
    }
    $card['listing_path'] = foodCardPublicPath($card, $listingQuery);
}
unset($card);

renderPublicPage([
    'title' => $metaTitle,
    'meta' => [
        'title' => $metaTitle,
        'url' => $canonicalUrl,
    ],
    'view' => 'modules/food-archive',
    'view_data' => [
        'cards' => $cards,
        'filterType' => $filterType,
        'searchQuery' => $q,
        'searchError' => $input['error'],
        'dayError' => $dayError,
        'typeError' => $typeError,
        'scopeError' => $scopeError,
        'scope' => $scope,
        'foodFilters' => $foodFilters,
        'foodFilterHiddenFields' => [
            'q' => $q,
            'typ' => $filterType !== 'vse' ? $filterType : '',
            'scope' => $scope !== 'all' ? $scope : '',
            'den' => $servingDateFilter,
        ],
        'foodFilterClearUrl' => $buildFoodArchiveUrl([
            'dieta' => null,
            'bez_alergenu' => null,
            'pouze_dostupne' => null,
            'strana' => null,
        ]),
        'scopeLinks' => $scopeLinks,
        'filterSummary' => $filterSummary,
        'resultCountLabel' => $foodCardsCountLabel($totalItems),
        'pagerHtml' => renderPager($page, $pages, $pagerBase, 'Stránkování archivu lístků', 'Předchozí stránka', 'Další stránka', 'food-archive-results'),
        'hasActiveFilters' => $q !== '' || $filterType !== 'vse' || $scope !== 'all' || $servingDateFilter !== '' || foodStructuredFiltersAreActive($foodFilters),
        'clearUrl' => BASE_URL . '/food/archive.php',
        'pageHeading' => $pageHeading,
        'servingDateFilter' => $servingDateFilter,
    ],
    'current_nav' => 'food',
    'body_class' => 'page-food-archive',
    'page_kind' => 'listing',
    'admin_edit_url' => BASE_URL . '/admin/food.php',
]);
