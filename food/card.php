<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
$method = requireHttpMethods(['GET', 'HEAD']);

if (!isModuleEnabled('food')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');

$cardId = inputInt('get', 'id');
$slug = publicRouteSlug($_GET['slug'] ?? null);
if (!array_key_exists('slug', $_GET) && !array_key_exists('id', $_GET)) {
    header('Location: ' . BASE_URL . '/food/archive.php');
    exit;
}

$cardRow = null;
if (array_key_exists('slug', $_GET) ? $slug !== '' : $cardId !== null) {
    $target = $slug !== '' ? 'slug = ?' : 'id = ?';
    $stmt = $pdo->prepare(
        "SELECT * FROM cms_food_cards WHERE {$target} AND " . foodCardPublicVisibilitySql() . " LIMIT 1"
    );
    $stmt->execute([$slug !== '' ? $slug : $cardId]);
    $cardRow = $stmt->fetch() ?: null;
}
if (!$cardRow || ($slug !== '' && publicRouteSlug($cardRow['slug']) !== $slug)) {
    renderPublicNotFoundPage([
        'title' => 'Lístek nebyl nalezen',
        'view_data' => [
            'title' => 'Lístek nebyl nalezen',
            'message' => 'Požadovaný jídelní nebo nápojový lístek už není dostupný.',
        ],
        'current_nav' => 'food',
        'body_class' => 'page-food-card page-not-found',
        'page_kind' => 'utility',
    ]);
}
$cardRow['slug'] = publicRouteSlug($cardRow['slug']);
$card = hydrateFoodCardPresentation($cardRow);

$archiveContext = [];
$search = siteSearchInput($_GET['q'] ?? '', true);
if ($search['error'] === '' && $search['query'] !== '') {
    $archiveContext['q'] = $search['query'];
}
if (($_GET['typ'] ?? null) === $card['type']) {
    $archiveContext['typ'] = $_GET['typ'];
}
if (in_array($_GET['scope'] ?? null, ['all', $card['state_key']], true)) {
    $archiveContext['scope'] = $_GET['scope'];
}
$archivePage = inputInt('get', 'strana');
if (isset($archiveContext['scope']) && $archivePage !== null && $archivePage > 1
    && $search['error'] === '' && (!isset($_GET['typ']) || isset($archiveContext['typ']))) {
    $archiveContext['strana'] = $archivePage;
}
$foodFilters = normalizeFoodStructuredFilters($_GET);
$rawDay = $_GET['den'] ?? '';
$servingDateFilter = is_string($rawDay) ? normalizeFoodServingDate($rawDay) : '';
$dayError = $rawDay !== '' && $servingDateFilter === '' ? 'Neplatný den podávání. Vyberte den nebo celý lístek.' : '';
$itemQuery = foodStructuredFilterQueryParams($foodFilters) + foodServingDateQueryParams($servingDateFilter);

// Změna dne či položek v detailu nesmí přepsat původní výběr na stránce archivu.
$originFilters = $foodFilters;
$originDay = $servingDateFilter;
if ($archiveContext !== [] && is_array($_GET['z_archivu'] ?? null)) {
    $origin = $_GET['z_archivu'];
    $originFilters = normalizeFoodStructuredFilters($origin);
    $originDay = is_string($origin['den'] ?? null) ? normalizeFoodServingDate($origin['den']) : '';
}
$listingQuery = $archiveContext + foodStructuredFilterQueryParams($originFilters) + foodServingDateQueryParams($originDay);
if ($archiveContext !== []) {
    $archiveContext['z_archivu'] = array_filter([
        'den' => $originDay,
        'dieta' => implode(',', $originFilters['dietary_flags']),
        'bez_alergenu' => implode(',', $originFilters['excluded_allergens']),
        'pouze_dostupne' => $originFilters['available_only'] ? '1' : '0',
    ], static fn (string $value): bool => $value !== '');
}
if (isset($archiveContext['q']) || foodStructuredFiltersAreActive($foodFilters)
    || foodStructuredFiltersAreActive($originFilters) || $dayError !== '') {
    sendNoStoreNoIndexHeaders();
}
$canonicalPath = foodCardPublicPath($card);
if ($slug === '' && $card['slug'] !== '' && $dayError === '') {
    if (!is_array($_GET['z_archivu'] ?? null)) {
        unset($archiveContext['z_archivu']);
    }
    header('Location: ' . internalRedirectTarget(foodCardPublicPath($card, $archiveContext + $itemQuery), $canonicalPath), true, 302);
    exit;
}

$card['sections'] = foodLoadCardSections($pdo, (int)$card['id']);
$card = foodApplyStructuredFiltersToCard($card, $foodFilters);
$card = foodApplyServingDateToCard($card, $servingDateFilter);
if ($method === 'GET' && $dayError === '' && !isset($_SESSION['cms_user_id'])) {
    trackPageView('food_card', (int)$card['id']);
}

$description = trim((string)($card['description'] ?? ''));
if ($description === '') {
    $description = trim($card['type_label'] . ($card['validity_label'] !== '' ? ', ' . $card['validity_label'] : ''));
}

$currentUrl = appendUrlQuery(BASE_URL . '/food/index.php', $itemQuery) . '#' . $card['type'];
$backUrl = BASE_URL . '/food/archive.php';
$backLabel = 'Zpět do archivu';
if ($archiveContext !== []) {
    $backUrl .= '?' . http_build_query($listingQuery);
} elseif ($card['state_key'] === 'current' && !empty($card['is_current'])) {
    $backUrl = $currentUrl;
    $backLabel = 'Zpět na aktuální lístek';
} else {
    $backUrl = appendUrlQuery($backUrl, ['scope' => $card['state_key']] + $itemQuery);
}

renderPublicPage([
    'title' => $card['title'] . ' - ' . $siteName,
    'meta' => [
        'title' => $card['title'] . ' - ' . $siteName,
        'description' => $description,
        'url' => $canonicalPath,
        'type' => 'article',
    ],
    'view' => 'modules/food-card',
    'view_data' => [
        'card' => $card,
        'typeLabel' => $card['type_label'],
        'validityLabel' => $card['validity_label'],
        'backUrl' => $backUrl,
        'backLabel' => $backLabel,
        'currentUrl' => $currentUrl,
        'dayError' => $dayError,
        'archiveContext' => $archiveContext,
        'foodFilters' => $foodFilters,
        'servingDateFilter' => $servingDateFilter,
    ],
    'current_nav' => 'food',
    'body_class' => 'page-food-card',
    'page_kind' => 'detail',
    'admin_edit_url' => BASE_URL . '/admin/food_form.php?id=' . (int)$card['id'],
    'extra_head_html' => $dayError === '' ? foodCardStructuredData($card) : '',
]);
