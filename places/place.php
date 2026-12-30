<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
$requestMethod = requireHttpMethods(['GET', 'HEAD']);

if (!isModuleEnabled('places')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

if (!isset($_GET['id']) && !isset($_GET['slug'])) {
    header('Location: ' . BASE_URL . '/places/index.php');
    exit;
}

$id = inputInt('get', 'id');
$slug = publicRouteSlug($_GET['slug'] ?? null);
if ($slug === '' && (isset($_GET['slug']) || $id === null)) {
    renderPublicNotFoundPage([
        'title' => 'Místo nenalezeno',
        'body_class' => 'page-place-not-found',
    ]);
}

$pdo = db_connect();

if ($slug !== '') {
    $stmt = $pdo->prepare(
        "SELECT *
         FROM cms_places
         WHERE slug = ? AND " . placePublicVisibilitySql() . "
         LIMIT 1"
    );
    $stmt->execute([$slug]);
} else {
    $stmt = $pdo->prepare(
        "SELECT *
         FROM cms_places
         WHERE id = ? AND " . placePublicVisibilitySql() . "
         LIMIT 1"
    );
    $stmt->execute([$id]);
}

$place = $stmt->fetch() ?: null;
if (!$place || ($slug !== '' && publicRouteSlug($place['slug']) !== $slug)) {
    $missingPath = $slug !== ''
        ? BASE_URL . '/places/' . rawurlencode($slug)
        : BASE_URL . '/places/place.php?id=' . urlencode((string)$id);

    renderPublicNotFoundPage([
        'title' => 'Místo nenalezeno',
        'meta' => [
            'url' => $missingPath,
        ],
        'body_class' => 'page-place-not-found',
    ]);
}

if (placeStoredImagePath(trim((string)($place['image_file'] ?? ''))) === '') {
    $place['image_file'] = '';
}
$place = hydratePlacePresentation($place);

$listingQuery = [];
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
if ($q !== '' && mb_check_encoding($q, 'UTF-8') && mb_strlen($q, 'UTF-8') <= 200) {
    $listingQuery['q'] = $q;
}
$kind = is_string($_GET['kind'] ?? null) ? trim($_GET['kind']) : '';
if (isset(placeKindOptions()[$kind])) {
    $listingQuery['kind'] = $kind;
}
foreach (['category', 'locality'] as $key) {
    $value = is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
    if ($value === '' || !mb_check_encoding($value, 'UTF-8')) {
        continue;
    }
    // Po změně místa může původní filtr stále platit pro jiná veřejná místa.
    if ($value !== $place[$key]) {
        $check = $pdo->prepare("SELECT 1 FROM cms_places WHERE " . placePublicVisibilitySql() . " AND TRIM({$key}) = ? LIMIT 1");
        $check->execute([$value]);
        if (!$check->fetchColumn()) {
            continue;
        }
    }
    $listingQuery[$key] = $value;
}
$listingPage = inputInt('get', 'strana');
if ($listingPage !== null && $listingPage > 1) {
    $listingQuery['strana'] = (string)$listingPage;
}

if ($slug === '' && $place['slug'] !== '') {
    header('Location: ' . internalRedirectTarget(placePublicPath($place, $listingQuery), BASE_URL . '/places/index.php'), true, 302);
    exit;
}

if ($requestMethod === 'GET' && !isset($_SESSION['cms_user_id'])) {
    trackPageView('place', (int)$place['id']);
}

$siteName = getSetting('site_name', 'Kora CMS');
$metaTitleBase = $place['meta_title'] !== '' ? $place['meta_title'] : (string)$place['name'];
$metaDescription = $place['meta_description'] !== '' ? $place['meta_description'] : placeExcerpt($place, 180);
if ($metaDescription === '') {
    $metaDescription = 'Detail místa ' . (string)$place['name'];
}

$backUrl = appendUrlQuery(BASE_URL . '/places/index.php', $listingQuery);
if (!is_numeric($place['latitude']) || !is_numeric($place['longitude'])
    || abs((float)$place['latitude']) > 90 || abs((float)$place['longitude']) > 180) {
    $place['has_coordinates'] = false;
    $place['map_url'] = '';
}

$phone = (string)preg_replace('/[\s().-]+/u', '', $place['contact_phone']);
$place['phone_href'] = preg_match('/^\+?[0-9]+$/D', $phone) ? 'tel:' . $phone : '';
$place['email_href'] = filter_var($place['contact_email'], FILTER_VALIDATE_EMAIL)
    ? 'mailto:' . str_replace('%40', '@', rawurlencode($place['contact_email'])) : '';
$structuredPlace = $place;
if ($place['phone_href'] === '') {
    $structuredPlace['contact_phone'] = '';
}
if ($place['email_href'] === '') {
    $structuredPlace['contact_email'] = '';
}

renderPublicPage([
    'title' => $metaTitleBase . ' - ' . $siteName,
    'meta' => [
        'title' => $metaTitleBase . ' - ' . $siteName,
        'description' => $metaDescription,
        'url' => placePublicUrl($place),
        'type' => 'article',
    ],
    'view' => 'modules/places-article',
    'view_data' => [
        'place' => $place,
        'backUrl' => $backUrl,
    ],
    'current_nav' => 'places',
    'body_class' => 'page-places-article',
    'page_kind' => 'detail',
    'admin_edit_url' => BASE_URL . '/admin/place_form.php?id=' . (int)$place['id'],
    'extra_head_html' => placeStructuredData($structuredPlace),
]);
