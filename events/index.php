<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();

if (!isModuleEnabled('events')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');
$perPage = max(1, min(100, (int)getSetting('events_per_page', '10')));

$queryString = static fn (mixed $value): string => is_string($value) ? trim($value) : '';
$q = $queryString($_GET['q'] ?? '');
$locationFilter = $queryString($_GET['misto'] ?? '');
$typeFilter = $queryString($_GET['typ'] ?? 'all');
$typeSlugFilter = eventTypeSlug($queryString($_GET['type_slug'] ?? ''));
$periodFilter = $queryString($_GET['period'] ?? 'all');
$scope = $queryString($_GET['scope'] ?? 'upcoming');
$eventTypes = loadEventTypes($pdo, true);
$eventTypeByFilter = [];
foreach ($eventTypes as $eventType) {
    $eventTypeByFilter[eventTypeFilterValue((string)$eventType['slug'])] = $eventType;
}
$activeEventType = null;
if (isset($_GET['type_slug'])) {
    $typeFilter = eventTypeFilterValue($typeSlugFilter);
    $activeEventType = $eventTypeByFilter[$typeFilter] ?? null;
    if ($activeEventType === null) {
        renderPublicNotFoundPage([
            'title' => 'Typ akce nenalezen',
            'meta' => [
                'url' => BASE_URL . '/events/typ/' . rawurlencode($typeSlugFilter),
            ],
            'body_class' => 'page-event-type-not-found',
        ]);
    }
}

$allowedScopes = ['upcoming', 'ongoing', 'past', 'all'];
if (!in_array($scope, $allowedScopes, true)) {
    $scope = 'upcoming';
}

$periodOptions = [
    'all' => 'Všechna období',
    'today' => 'Dnes',
    'this_week' => 'Tento týden',
    'this_month' => 'Tento měsíc',
    'next_30_days' => 'Následujících 30 dní',
    'this_year' => 'Tento rok',
];
if (!isset($periodOptions[$periodFilter])) {
    $periodFilter = 'all';
}
if ($typeFilter !== 'all' && !isset($eventTypeByFilter[$typeFilter]) && !isset(eventKindDefinitions()[$typeFilter])) {
    $typeFilter = 'all';
}

$placesEnabled = isModuleEnabled('places');
$locationsSql = "SELECT DISTINCT TRIM(e.location) AS location_label
                 FROM cms_events e
                 WHERE " . eventPublicVisibilitySql('e') . "
                   AND TRIM(COALESCE(e.location, '')) <> ''";
if ($placesEnabled) {
    $locationsSql .= " UNION SELECT TRIM(p.name) AS location_label
                       FROM cms_events e JOIN cms_places p ON p.id = e.place_id
                       WHERE " . eventPublicVisibilitySql('e') . "
                         AND " . placePublicVisibilitySql('p') . "
                         AND TRIM(COALESCE(p.name, '')) <> ''";
}
$locationOptions = $pdo->query($locationsSql . ' ORDER BY location_label')->fetchAll(PDO::FETCH_COLUMN);
$locationOptions = array_values(array_filter(array_map('trim', $locationOptions), static fn (string $value): bool => $value !== ''));
if ($locationFilter !== '' && !in_array($locationFilter, $locationOptions, true)) {
    $locationFilter = '';
}

$whereParts = [eventPublicVisibilitySql('e')];
$params = [];

if ($q !== '') {
    $searchParts = [];
    foreach (['title', 'excerpt', 'description', 'program_note', 'location', 'organizer_name', 'price_note'] as $column) {
        $searchParts[] = "e.{$column} LIKE ? ESCAPE '!'";
    }
    if ($placesEnabled) {
        $searchParts[] = 'e.place_id IN (SELECT p.id FROM cms_places p WHERE '
            . placePublicVisibilitySql('p') . " AND p.name LIKE ? ESCAPE '!')";
    }
    $whereParts[] = '(' . implode(' OR ', $searchParts) . ')';
    $params = array_fill(0, count($searchParts), siteSearchLikePattern($q));
}

if ($locationFilter !== '') {
    $locationSql = 'TRIM(e.location) = ?';
    $params[] = $locationFilter;
    if ($placesEnabled) {
        $locationSql .= ' OR e.place_id IN (SELECT p.id FROM cms_places p WHERE '
            . placePublicVisibilitySql('p') . ' AND TRIM(p.name) = ?)';
        $params[] = $locationFilter;
    }
    $whereParts[] = '(' . $locationSql . ')';
}

if ($typeFilter !== 'all') {
    if (isset($eventTypeByFilter[$typeFilter])) {
        [$typeSql, $typeParams] = eventTypeFilterSql($eventTypeByFilter[$typeFilter]);
        $whereParts[] = $typeSql;
        array_push($params, ...$typeParams);
    } else {
        $whereParts[] = 'e.event_kind = ?';
        $params[] = $typeFilter;
    }
}

$effectiveEndSql = eventEffectiveEndSql('e');
if ($periodFilter !== 'all') {
    // Stejný kalendářní den jako u NOW() v podmínkách zveřejnění a průběhu.
    $today = new DateTimeImmutable((string)$pdo->query('SELECT CURDATE()')->fetchColumn());
    $from = match ($periodFilter) {
        'this_week' => $today->modify('monday this week'),
        'this_month' => $today->modify('first day of this month'),
        'this_year' => $today->setDate((int)$today->format('Y'), 1, 1),
        default => $today,
    };
    $until = $from->modify(match ($periodFilter) {
        'this_week' => '+1 week',
        'this_month' => '+1 month',
        'this_year' => '+1 year',
        'next_30_days' => '+30 days',
        default => '+1 day',
    });
    $whereParts[] = "e.event_date < ? AND {$effectiveEndSql} >= ?";
    $params[] = $until->format('Y-m-d 00:00:00');
    $params[] = $from->format('Y-m-d 00:00:00');
}

$countEventsForScope = static function (string $scopeKey) use ($pdo, $whereParts, $params): int {
    $scopeWhereParts = $whereParts;
    if ($scopeKey !== 'all') {
        $scopeWhereParts[] = '(' . eventScopeVisibilitySql($scopeKey, 'e') . ')';
    }

    $whereSql = 'WHERE ' . implode(' AND ', $scopeWhereParts);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM cms_events e {$whereSql}");
    $stmt->execute($params);

    return (int)$stmt->fetchColumn();
};

$scopeCounts = [
    'upcoming' => $countEventsForScope('upcoming'),
    'ongoing' => $countEventsForScope('ongoing'),
    'past' => $countEventsForScope('past'),
    'all' => $countEventsForScope('all'),
];

$scopeWhereParts = $whereParts;
if ($scope !== 'all') {
    $scopeWhereParts[] = '(' . eventScopeVisibilitySql($scope, 'e') . ')';
}
$whereSql = 'WHERE ' . implode(' AND ', $scopeWhereParts);

$pagination = paginateArray($scopeCounts[$scope], $perPage);
['total' => $totalItems, 'totalPages' => $pages, 'page' => $page, 'offset' => $offset] = $pagination;

$orderSql = match ($scope) {
    'past' => "{$effectiveEndSql} DESC, e.event_date DESC, e.id DESC",
    'all' => "CASE
                WHEN e.event_date <= NOW() AND {$effectiveEndSql} >= NOW() THEN 0
                WHEN e.event_date > NOW() THEN 1
                ELSE 2
              END,
              CASE WHEN {$effectiveEndSql} >= NOW() THEN e.event_date END ASC,
              CASE WHEN {$effectiveEndSql} < NOW() THEN {$effectiveEndSql} END DESC,
              e.id DESC",
    default => "e.event_date ASC, e.id DESC",
};

$stmt = $pdo->prepare(
    "SELECT e.*, NOW() AS event_now,
            t.title AS event_type_title, t.slug AS event_type_slug, t.legacy_key AS event_type_legacy_key,
            t.description AS event_type_description, t.meta_title AS event_type_meta_title,
            t.meta_description AS event_type_meta_description, t.is_active AS event_type_is_active,
            p.name AS place_name, p.slug AS place_slug, p.address AS place_address, p.locality AS place_locality,
            p.latitude AS place_latitude, p.longitude AS place_longitude, p.status AS place_status,
            p.is_published AS place_is_published
     FROM cms_events e
     LEFT JOIN cms_event_types t ON t.id = e.event_type_id
     LEFT JOIN cms_places p ON p.id = e.place_id AND p.deleted_at IS NULL
     {$whereSql}
     ORDER BY {$orderSql}
     LIMIT ? OFFSET ?"
);
$stmt->execute(array_merge($params, [$perPage, $offset]));
$items = array_map(static function (array $row): array {
    $item = hydrateEventPresentation($row);
    $item['event_status_key'] = eventCurrentStatus($item, new DateTimeImmutable($row['event_now']));
    $item['event_status_label'] = match ($item['event_status_key']) {
        'ongoing' => 'Právě probíhá',
        'past' => 'Proběhlo',
        default => 'Připravujeme',
    };
    return $item;
}, $stmt->fetchAll());

$buildEventsIndexUrl = static function (array $overrides = []) use ($q, $locationFilter, $typeFilter, $periodFilter, $scope, $activeEventType): string {
    $query = [];
    $merged = array_merge([
        'q' => $q,
        'misto' => $locationFilter,
        'typ' => $typeFilter,
        'period' => $periodFilter,
        'scope' => $scope,
    ], $overrides);

    foreach ($merged as $key => $value) {
        if ($value === null || $value === '' || ($key === 'typ' && $value === 'all') || ($key === 'period' && $value === 'all') || ($key === 'scope' && $value === 'upcoming')) {
            continue;
        }
        $query[$key] = $value;
    }

    $baseUrl = is_array($activeEventType) ? eventTypePath($activeEventType) : BASE_URL . '/events/index.php';
    if (is_array($activeEventType)) {
        unset($query['typ']);
    }

    return $baseUrl . ($query !== [] ? '?' . http_build_query($query) : '');
};

$scopeLinks = [
    [
        'key' => 'ongoing',
        'label' => 'Právě probíhá',
        'count' => $scopeCounts['ongoing'],
        'active' => $scope === 'ongoing',
        'url' => $buildEventsIndexUrl(['scope' => 'ongoing', 'strana' => null]),
    ],
    [
        'key' => 'upcoming',
        'label' => 'Připravované',
        'count' => $scopeCounts['upcoming'],
        'active' => $scope === 'upcoming',
        'url' => $buildEventsIndexUrl(['scope' => 'upcoming', 'strana' => null]),
    ],
    [
        'key' => 'past',
        'label' => 'Archiv akcí',
        'count' => $scopeCounts['past'],
        'active' => $scope === 'past',
        'url' => $buildEventsIndexUrl(['scope' => 'past', 'strana' => null]),
    ],
    [
        'key' => 'all',
        'label' => 'Všechny akce',
        'count' => $scopeCounts['all'],
        'active' => $scope === 'all',
        'url' => $buildEventsIndexUrl(['scope' => 'all', 'strana' => null]),
    ],
];

$filterSummary = [];
if ($q !== '') {
    $filterSummary[] = 'hledání: „' . $q . '“';
}
if ($locationFilter !== '') {
    $filterSummary[] = 'místo: ' . $locationFilter;
}
if ($typeFilter !== 'all' && $activeEventType === null) {
    $filterSummary[] = 'typ: ' . (string)($eventTypeByFilter[$typeFilter]['title'] ?? eventKindDefinitions()[$typeFilter]['label'] ?? $typeFilter);
}
if ($periodFilter !== 'all') {
    $filterSummary[] = 'období: ' . (string)$periodOptions[$periodFilter];
}

$pageHeading = match ($scope) {
    'ongoing' => 'Právě probíhající akce',
    'past' => 'Archiv akcí',
    'all' => 'Všechny akce',
    default => 'Připravované akce',
};
if ($activeEventType !== null) {
    $pageHeading = (string)$activeEventType['title'];
}

$metaTitle = $pageHeading . ' - ' . $siteName;
if ($filterSummary !== []) {
    $metaTitle = $pageHeading . ' - ' . implode(', ', $filterSummary) . ' - ' . $siteName;
}
if ($activeEventType !== null && trim((string)($activeEventType['meta_title'] ?? '')) !== '' && $filterSummary === []) {
    $metaTitle = trim((string)$activeEventType['meta_title']) . ' - ' . $siteName;
}
$metaDescription = '';
if ($activeEventType !== null) {
    $metaDescription = trim((string)($activeEventType['meta_description'] ?? ''));
    if ($metaDescription === '') {
        $metaDescription = normalizePlainText((string)($activeEventType['description'] ?? ''));
    }
}

$pagerBase = $buildEventsIndexUrl(['strana' => null]);
$pagerBase .= str_contains($pagerBase, '?') ? '&' : '?';

$listingQuery = [];
foreach ([
    'q' => $q,
    'misto' => $locationFilter,
    'typ' => $typeFilter,
    'period' => $periodFilter,
    'scope' => $scope,
    'strana' => $page > 1 ? (string)$page : '',
] as $key => $value) {
    if ($value === '' || ($key === 'typ' && $value === 'all') || ($key === 'period' && $value === 'all') || ($key === 'scope' && $value === 'upcoming')) {
        continue;
    }
    $listingQuery[$key] = $value;
}
if ($activeEventType !== null) {
    unset($listingQuery['typ']);
    $listingQuery['type_slug'] = $typeSlugFilter;
}

renderPublicPage([
    'title' => $metaTitle,
    'meta' => [
        'title' => $metaTitle,
        'description' => $metaDescription,
        'url' => siteUrl(str_replace(BASE_URL, '', $buildEventsIndexUrl(['strana' => null]))),
    ],
    'view' => 'modules/events-index',
    'view_data' => [
        'items' => $items,
        'scope' => $scope,
        'scopeLinks' => $scopeLinks,
        'searchQuery' => $q,
        'locationOptions' => $locationOptions,
        'eventTypes' => $eventTypes,
        'activeEventType' => $activeEventType,
        'selectedLocation' => $locationFilter,
        'selectedType' => $typeFilter,
        'selectedPeriod' => $periodFilter,
        'periodOptions' => $periodOptions,
        'filterSummary' => $filterSummary,
        'resultCountLabel' => $totalItems . ($totalItems >= 1 && $totalItems <= 4 ? ' akce' : ' akcí'),
        'pagerHtml' => renderPager($page, $pages, $pagerBase, 'Stránkování akcí', 'Předchozí stránka', 'Další stránka'),
        'hasActiveFilters' => $q !== '' || $locationFilter !== '' || $typeFilter !== 'all' || $periodFilter !== 'all' || $scope !== 'upcoming',
        'clearUrl' => BASE_URL . '/events/index.php',
        'pageHeading' => $pageHeading,
        'listingQuery' => $listingQuery,
    ],
    'current_nav' => 'events',
    'body_class' => 'page-events-index',
    'page_kind' => 'listing',
    'admin_edit_url' => BASE_URL . '/admin/events.php',
]);
