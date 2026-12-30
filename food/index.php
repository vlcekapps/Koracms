<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
requireHttpMethods(['GET', 'HEAD']);

if (!isModuleEnabled('food')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');
$foodFilters = normalizeFoodStructuredFilters($_GET);
$rawDay = $_GET['den'] ?? '';
$servingDateFilter = is_string($rawDay) ? normalizeFoodServingDate($rawDay) : '';
$dayError = $rawDay !== '' && $servingDateFilter === '' ? 'Zadejte platný den podávání, nebo datum vymažte.' : '';
if (foodStructuredFiltersAreActive($foodFilters) || $dayError !== '') {
    sendNoStoreNoIndexHeaders();
}

$foodCardRow = $dayError === '' ? $pdo->query(
    "SELECT * FROM cms_food_cards
     WHERE type = 'food' AND is_current = 1
       AND " . foodCardPublicVisibilitySql() . "
       AND " . foodCardCurrentWindowSql() . "
     ORDER BY COALESCE(valid_from, created_at) DESC, id DESC
     LIMIT 1"
)->fetch() : null;
$beverageCardRow = $dayError === '' ? $pdo->query(
    "SELECT * FROM cms_food_cards
     WHERE type = 'beverage' AND is_current = 1
       AND " . foodCardPublicVisibilitySql() . "
       AND " . foodCardCurrentWindowSql() . "
     ORDER BY COALESCE(valid_from, created_at) DESC, id DESC
     LIMIT 1"
)->fetch() : null;

$currentCard = static function (array $row) use ($pdo, $foodFilters, $servingDateFilter): array {
    $row['slug'] = publicRouteSlug($row['slug']);
    $row['sections'] = foodLoadCardSections($pdo, (int)$row['id']);
    $card = foodApplyStructuredFiltersToCard(hydrateFoodCardPresentation($row), $foodFilters);
    return foodApplyServingDateToCard($card, $servingDateFilter);
};

renderPublicPage([
    'title' => 'Jídelní a nápojový lístek – ' . $siteName,
    'meta' => [
        'title' => 'Jídelní a nápojový lístek – ' . $siteName,
        'url' => BASE_URL . '/food/index.php',
    ],
    'view' => 'modules/food-index',
    'view_data' => [
        'foodCard' => $foodCardRow ? $currentCard($foodCardRow) : null,
        'beverageCard' => $beverageCardRow ? $currentCard($beverageCardRow) : null,
        'foodFilters' => $foodFilters,
        'servingDateFilter' => $servingDateFilter,
        'dayError' => $dayError,
    ],
    'current_nav' => 'food',
    'body_class' => 'page-food-index',
    'page_kind' => 'listing',
    'admin_edit_url' => BASE_URL . '/admin/food.php',
]);
