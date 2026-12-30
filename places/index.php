<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
requireHttpMethods(['GET', 'HEAD']);

if (!isModuleEnabled('places')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

function placesCountLabel(int $count): string
{
    if ($count === 1) {
        return '1 místo';
    }
    if ($count >= 2 && $count <= 4) {
        return $count . ' místa';
    }

    return $count . ' míst';
}

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');
$perPage = 12;

$filterErrors = [];
$validQuery = is_string($_GET['q'] ?? '') && mb_check_encoding($_GET['q'] ?? '', 'UTF-8');
$q = $validQuery ? trim((string)($_GET['q'] ?? '')) : '';
if (!$validQuery) {
    $filterErrors['q'] = 'Zadejte jeden hledaný výraz.';
} elseif (mb_strlen($q, 'UTF-8') > 200) {
    $filterErrors['q'] = 'Zkraťte hledaný výraz na nejvýše 200 znaků.';
}

$kindOptions = placeKindOptions();
$kindFilter = is_string($_GET['kind'] ?? null) ? trim($_GET['kind']) : 'all';
if ($kindFilter === '') {
    $kindFilter = 'all';
}
if (!is_string($_GET['kind'] ?? '') || ($kindFilter !== 'all' && !isset($kindOptions[$kindFilter]))) {
    $filterErrors['kind'] = 'Vyberte typ místa z nabídky.';
    $kindFilter = 'all';
}

$categoryOptions = $pdo->query(
    "SELECT DISTINCT TRIM(category) AS category_label
     FROM cms_places
     WHERE " . placePublicVisibilitySql() . "
       AND TRIM(COALESCE(category, '')) <> ''
     ORDER BY category_label"
)->fetchAll(PDO::FETCH_COLUMN);
$categoryOptions = array_values(array_filter(array_map('trim', $categoryOptions), static fn (string $value): bool => $value !== ''));
$categoryFilter = is_string($_GET['category'] ?? null) ? trim($_GET['category']) : '';
if (!is_string($_GET['category'] ?? '') || ($categoryFilter !== '' && !in_array($categoryFilter, $categoryOptions, true))) {
    $filterErrors['category'] = 'Tato kategorie není dostupná. Vyberte kategorii z nabídky.';
    $categoryFilter = '';
}

$localityOptions = $pdo->query(
    "SELECT DISTINCT TRIM(locality) AS locality_label
     FROM cms_places
     WHERE " . placePublicVisibilitySql() . "
       AND TRIM(COALESCE(locality, '')) <> ''
     ORDER BY locality_label"
)->fetchAll(PDO::FETCH_COLUMN);
$localityOptions = array_values(array_filter(array_map('trim', $localityOptions), static fn (string $value): bool => $value !== ''));
$localityFilter = is_string($_GET['locality'] ?? null) ? trim($_GET['locality']) : '';
if (!is_string($_GET['locality'] ?? '') || ($localityFilter !== '' && !in_array($localityFilter, $localityOptions, true))) {
    $filterErrors['locality'] = 'Tato lokalita není dostupná. Vyberte lokalitu z nabídky.';
    $localityFilter = '';
}

$whereParts = [placePublicVisibilitySql('p')];
$params = [];

if ($filterErrors !== []) {
    $whereParts[] = '1 = 0';
} elseif ($q !== '') {
    $searchParts = [];
    foreach (['name', 'excerpt', 'description', 'address', 'locality', 'category'] as $column) {
        $searchParts[] = "p.{$column} LIKE ? ESCAPE '!'";
    }
    $whereParts[] = '(' . implode(' OR ', $searchParts) . ')';
    $params = array_fill(0, count($searchParts), siteSearchLikePattern($q));
}

if ($kindFilter !== 'all') {
    $whereParts[] = 'p.place_kind = ?';
    $params[] = $kindFilter;
}

if ($categoryFilter !== '') {
    $whereParts[] = 'TRIM(p.category) = ?';
    $params[] = $categoryFilter;
}

if ($localityFilter !== '') {
    $whereParts[] = 'TRIM(p.locality) = ?';
    $params[] = $localityFilter;
}

$whereSql = 'WHERE ' . implode(' AND ', $whereParts);
$pagination = paginate(
    $pdo,
    "SELECT COUNT(*) FROM cms_places p {$whereSql}",
    $params,
    $perPage
);
['total' => $totalItems, 'totalPages' => $pages, 'page' => $page, 'offset' => $offset] = $pagination;

$stmt = $pdo->prepare(
    "SELECT *
     FROM cms_places p
     {$whereSql}
     ORDER BY p.name ASC, p.id ASC
     LIMIT ? OFFSET ?"
);
$stmt->execute(array_merge($params, [$perPage, $offset]));
$places = array_map(static function (array $place): array {
    if (placeStoredImagePath(trim((string)($place['image_file'] ?? ''))) === '') {
        $place['image_file'] = '';
    }
    return hydratePlacePresentation($place);
}, $stmt->fetchAll());

$listingQuery = [];
$filterSummary = [];
if ($q !== '' && !isset($filterErrors['q'])) {
    $listingQuery['q'] = $q;
    $filterSummary[] = 'hledání: „' . $q . '“';
}
if ($kindFilter !== 'all') {
    $listingQuery['kind'] = $kindFilter;
    $filterSummary[] = 'typ: ' . (string)($kindOptions[$kindFilter]['label'] ?? $kindFilter);
}
if ($categoryFilter !== '') {
    $listingQuery['category'] = $categoryFilter;
    $filterSummary[] = 'kategorie: ' . $categoryFilter;
}
if ($localityFilter !== '') {
    $listingQuery['locality'] = $localityFilter;
    $filterSummary[] = 'lokalita: ' . $localityFilter;
}

$pagerBase = appendUrlQuery(BASE_URL . '/places/index.php', $listingQuery);
$pagerBase .= str_contains($pagerBase, '?') ? '&' : '?';
if ($page > 1) {
    $listingQuery['strana'] = (string)$page;
}
$metaTitle = 'Zajímavá místa' . ($filterSummary !== [] ? ' - ' . implode(', ', $filterSummary) : '')
    . ($page > 1 ? ' - strana ' . $page : '') . ' - ' . $siteName;

renderPublicPage([
    'title' => $metaTitle,
    'meta' => [
        'title' => $metaTitle,
        'url' => siteUrl(appendUrlQuery('/places/index.php', $listingQuery)),
    ],
    'view' => 'modules/places-index',
    'view_data' => [
        'places' => $places,
        'searchQuery' => $q,
        'kindOptions' => $kindOptions,
        'selectedKind' => $kindFilter,
        'categoryOptions' => $categoryOptions,
        'selectedCategory' => $categoryFilter,
        'localityOptions' => $localityOptions,
        'selectedLocality' => $localityFilter,
        'filterErrors' => $filterErrors,
        'filterSummary' => $filterErrors === [] ? $filterSummary : [],
        'resultCountLabel' => placesCountLabel($totalItems),
        'pagerHtml' => renderPager($page, $pages, $pagerBase, 'Stránkování míst', 'Předchozí stránka', 'Další stránka'),
        'hasActiveFilters' => $filterErrors !== [] || $filterSummary !== [],
        'clearUrl' => BASE_URL . '/places/index.php',
        'listingQuery' => $listingQuery,
    ],
    'current_nav' => 'places',
    'body_class' => 'page-places-index',
    'page_kind' => 'listing',
    'admin_edit_url' => BASE_URL . '/admin/places.php',
]);
