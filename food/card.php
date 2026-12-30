<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();

if (!isModuleEnabled('food')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');

$cardId = inputInt('get', 'id');
$slug = foodCardSlug(is_string($_GET['slug'] ?? null) ? $_GET['slug'] : '');

$archiveContext = [];
$search = siteSearchInput($_GET['q'] ?? '', true);
if ($search['error'] === '' && $search['query'] !== '') {
    $archiveContext['q'] = $search['query'];
}
if (in_array($_GET['typ'] ?? null, ['food', 'beverage'], true)) {
    $archiveContext['typ'] = $_GET['typ'];
}
if (in_array($_GET['scope'] ?? null, ['all', 'current', 'upcoming', 'archive'], true)) {
    $archiveContext['scope'] = $_GET['scope'];
}
$archivePage = inputInt('get', 'strana');
if ($archivePage !== null && $archivePage > 1) {
    $archiveContext['strana'] = $archivePage;
}
$foodFilters = normalizeFoodStructuredFilters($_GET);
$servingDateFilter = normalizeFoodServingDate(is_string($_GET['den'] ?? null) ? $_GET['den'] : '');
$itemQuery = foodStructuredFilterQueryParams($foodFilters) + foodServingDateQueryParams($servingDateFilter);
$listingQuery = $archiveContext + $itemQuery;

if ($slug !== '') {
    $stmt = $pdo->prepare(
        "SELECT * FROM cms_food_cards
         WHERE slug = ? AND " . foodCardPublicVisibilitySql() . "
         LIMIT 1"
    );
    $stmt->execute([$slug]);
} elseif ($cardId !== null) {
    $stmt = $pdo->prepare(
        "SELECT * FROM cms_food_cards
         WHERE id = ? AND " . foodCardPublicVisibilitySql() . "
         LIMIT 1"
    );
    $stmt->execute([$cardId]);
} else {
    header('Location: ' . BASE_URL . '/food/archive.php');
    exit;
}

$cardRow = $stmt->fetch() ?: null;
if (!$cardRow) {
    $missingPath = $slug !== ''
        ? BASE_URL . '/food/card/' . rawurlencode($slug)
        : BASE_URL . '/food/card.php?id=' . urlencode((string)$cardId);

    renderPublicNotFoundPage([
        'title' => 'Lístek nebyl nalezen',
        'meta' => [
            'url' => $missingPath,
        ],
        'view_data' => [
            'title' => 'Lístek nebyl nalezen',
            'message' => 'Požadovaný jídelní nebo nápojový lístek už není dostupný.',
        ],
        'current_nav' => 'food',
        'body_class' => 'page-food-card page-not-found',
        'page_kind' => 'utility',
    ]);
}

$card = hydrateFoodCardPresentation($cardRow);
$card['sections'] = foodLoadCardSections($pdo, (int)$card['id']);
$card = hydrateFoodCardPresentation($card);
$card = foodApplyStructuredFiltersToCard($card, $foodFilters);
$card = foodApplyServingDateToCard($card, $servingDateFilter);
$canonicalPath = foodCardPublicPath($card);
$legacyPath = $cardId !== null ? BASE_URL . '/food/card.php?id=' . urlencode((string)$cardId) : '';
if ($cardId !== null && $canonicalPath !== '' && $canonicalPath !== $legacyPath) {
    header('Location: ' . internalRedirectTarget(foodCardPublicPath($card, $listingQuery), $canonicalPath), true, 302);
    exit;
}

trackPageView('food_card', (int)$card['id']);

$description = trim((string)($card['description'] ?? ''));
if ($description === '') {
    $description = trim($card['type_label'] . ($card['validity_label'] !== '' ? ', ' . $card['validity_label'] : ''));
}

$backUrl = BASE_URL . '/food/archive.php';
$backLabel = 'Zpět do archivu';
if ($archiveContext !== []) {
    $backUrl .= '?' . http_build_query($listingQuery);
} elseif ((string)($card['state_key'] ?? 'current') === 'current') {
    $backUrl = appendUrlQuery(BASE_URL . '/food/index.php', $itemQuery) . ((string)$card['type'] === 'beverage' ? '#beverage' : '#food');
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
        'archiveContext' => $archiveContext,
        'foodFilters' => $foodFilters,
        'servingDateFilter' => $servingDateFilter,
    ],
    'current_nav' => 'food',
    'body_class' => 'page-food-card',
    'page_kind' => 'detail',
    'admin_edit_url' => BASE_URL . '/admin/food_form.php?id=' . (int)$card['id'],
    'extra_head_html' => foodCardStructuredData($card),
]);
