<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();

if (!isModuleEnabled('food')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');
$foodFilters = normalizeFoodStructuredFilters($_GET);
$servingDateFilter = normalizeFoodServingDate(is_string($_GET['den'] ?? null) ? $_GET['den'] : '');

$foodCardRow = $pdo->query(
    "SELECT * FROM cms_food_cards
     WHERE type = 'food' AND is_current = 1
       AND " . foodCardPublicVisibilitySql() . "
       AND " . foodCardCurrentWindowSql() . "
     ORDER BY COALESCE(valid_from, created_at) DESC, id DESC
     LIMIT 1"
)->fetch() ?: null;
$beverageCardRow = $pdo->query(
    "SELECT * FROM cms_food_cards
     WHERE type = 'beverage' AND is_current = 1
       AND " . foodCardPublicVisibilitySql() . "
       AND " . foodCardCurrentWindowSql() . "
     ORDER BY COALESCE(valid_from, created_at) DESC, id DESC
     LIMIT 1"
)->fetch() ?: null;

$foodCard = $foodCardRow ? hydrateFoodCardPresentation($foodCardRow) : null;
if ($foodCard !== null) {
    $foodCard['sections'] = foodLoadCardSections($pdo, (int)$foodCard['id']);
    $foodCard = hydrateFoodCardPresentation($foodCard);
    $foodCard = foodApplyStructuredFiltersToCard($foodCard, $foodFilters);
    $foodCard = foodApplyServingDateToCard($foodCard, $servingDateFilter);
}
$beverageCard = $beverageCardRow ? hydrateFoodCardPresentation($beverageCardRow) : null;
if ($beverageCard !== null) {
    $beverageCard['sections'] = foodLoadCardSections($pdo, (int)$beverageCard['id']);
    $beverageCard = hydrateFoodCardPresentation($beverageCard);
    $beverageCard = foodApplyStructuredFiltersToCard($beverageCard, $foodFilters);
    $beverageCard = foodApplyServingDateToCard($beverageCard, $servingDateFilter);
}

renderPublicPage([
    'title' => 'Jídelní a nápojový lístek – ' . $siteName,
    'meta' => [
        'title' => 'Jídelní a nápojový lístek – ' . $siteName,
        'url' => BASE_URL . '/food/index.php',
    ],
    'view' => 'modules/food-index',
    'view_data' => [
        'foodCard' => $foodCard,
        'beverageCard' => $beverageCard,
        'foodFilters' => $foodFilters,
        'servingDateFilter' => $servingDateFilter,
    ],
    'current_nav' => 'food',
    'body_class' => 'page-food-index',
    'page_kind' => 'listing',
    'admin_edit_url' => BASE_URL . '/admin/food.php',
]);
