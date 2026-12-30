<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
$method = requireHttpMethods(['GET', 'HEAD']);

if (!isModuleEnabled('board')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$id = inputInt('get', 'id');
$slug = publicRouteSlug($_GET['slug'] ?? null);
$isPreview = array_key_exists('preview', $_GET);
if ($isPreview) {
    sendNoStoreNoIndexHeaders();
}
if (!$isPreview && !array_key_exists('id', $_GET) && !array_key_exists('slug', $_GET)) {
    header('Location: ' . BASE_URL . '/board/index.php');
    exit;
}

$pdo = db_connect();
$previewToken = is_string($_GET['preview'] ?? null) ? $_GET['preview'] : '';
$validTarget = array_key_exists('slug', $_GET) ? $slug !== '' : $id !== null;
$document = null;
if ($validTarget && (!$isPreview || (trim($previewToken) !== '' && mb_check_encoding($previewToken, 'UTF-8')))) {
    $where = $slug !== '' ? 'b.slug = ?' : 'b.id = ?';
    $params = [$slug !== '' ? $slug : $id];
    if ($isPreview) {
        $where .= ' AND b.preview_token = ? AND b.deleted_at IS NULL';
        $params[] = $previewToken;
    } else {
        $where .= ' AND ' . boardPublicVisibilitySql('b');
    }
    $stmt = $pdo->prepare(
        "SELECT b.*, NOW() AS visibility_now, COALESCE(c.name, '') AS category_name, COALESCE(c.slug, '') AS category_slug
         FROM cms_board b
         LEFT JOIN cms_board_categories c ON c.id = b.category_id
         WHERE {$where}
         LIMIT 1"
    );
    $stmt->execute($params);
    $document = $stmt->fetch() ?: null;
}

if (!$document || ($slug !== '' && publicRouteSlug($document['slug']) !== $slug)
    || ($isPreview && !hash_equals((string)$document['preview_token'], $previewToken))) {
    renderPublicNotFoundPage([
        'title' => 'Položka nenalezena',
        'body_class' => 'page-board-not-found',
    ]);
}

$canDownload = boardIsPubliclyReachable($document, (string)$document['visibility_now'])
    || currentUserHasCapability('content_manage_shared')
    || currentUserHasCapability('content_approve_shared');
$document['slug'] = publicRouteSlug($document['slug']);
$document['category_slug'] = publicRouteSlug($document['category_slug']);
$currentDate = substr((string)$document['visibility_now'], 0, 10);
unset($document['preview_token'], $document['visibility_now']);
$archived = !empty($document['removal_date']) && $document['removal_date'] < $currentDate;
$listingQuery = [];
if (!$isPreview) {
    $search = siteSearchInput($_GET['q'] ?? '', true);
    $sameFilters = $search['error'] === '';
    if ($sameFilters && $search['query'] !== '') {
        $listingQuery['q'] = $search['query'];
    }
    if (($_GET['month'] ?? '') !== '') {
        if ($_GET['month'] === substr((string)$document['posted_date'], 0, 7)) {
            $listingQuery['month'] = $_GET['month'];
        } else {
            $sameFilters = false;
        }
    }
    if (isset($_GET['scope'])) {
        $scope = $_GET['scope'];
        if ($scope !== 'all' && $scope !== ($archived ? 'archive' : 'current')) {
            $sameFilters = false;
        } elseif ($scope !== 'current') {
            $listingQuery['scope'] = $scope;
        }
    }
    if (($_GET['kat'] ?? '') !== '') {
        $categoryId = inputInt('get', 'kat');
        if ($categoryId !== null && $categoryId === (int)$document['category_id'] && $document['category_name'] !== '') {
            $listingQuery['kat'] = $categoryId;
        } else {
            $sameFilters = false;
        }
    }
    $page = inputInt('get', 'strana') ?? 1;
    if ($sameFilters && $page > 1) {
        $listingQuery['strana'] = $page;
    }
}

if (!$isPreview && $slug === '' && $document['slug'] !== '') {
    $target = internalRedirectTarget(boardPublicPath($document, $listingQuery), BASE_URL . '/board/index.php');
    header('Location: ' . $target);
    exit;
}

$category = ['id' => (int)($document['category_id'] ?? 0), 'slug' => $document['category_slug']];
if ($archived) {
    $listingQuery['scope'] ??= 'archive';
}
$backBase = isset($listingQuery['kat']) ? boardCategoryPath($category) : BASE_URL . '/board/index.php';
unset($listingQuery['kat']);
$backUrl = appendUrlQuery($backBase, $listingQuery);
$document = hydrateBoardPresentation($document, $canDownload);
$publicationEvents = boardPublicationEvents($pdo, (int)$document['id']);

if (!$isPreview && $method === 'GET' && !isset($_SESSION['cms_user_id'])) {
    trackPageView('board', (int)$document['id']);
}

$siteName = getSetting('site_name', 'Kora CMS');
$boardLabel = boardModulePublicLabel();
$metaDescription = boardExcerpt($document, 180);
if ($metaDescription === '') {
    $metaDescription = 'Detail položky modulu ' . $boardLabel . '.';
}

renderPublicPage([
    'title' => ($isPreview ? 'Náhled položky' : (string)$document['title']) . ' - ' . $siteName,
    'meta' => $isPreview ? ['description' => 'Neveřejný náhled položky vývěsky.'] : [
        'title' => (string)$document['title'] . ' - ' . $siteName,
        'description' => $metaDescription,
        'url' => boardPublicUrl($document),
        'type' => 'article',
    ],
    'view' => 'modules/board-article',
    'view_data' => [
        'boardLabel' => $boardLabel,
        'isPreview' => $isPreview,
        'currentDate' => $currentDate,
        'backUrl' => $backUrl,
        'categoryScope' => $listingQuery['scope'] ?? 'current',
        'document' => $document,
        'publicationEvents' => $publicationEvents,
    ],
    'current_nav' => 'board',
    'body_class' => 'page-board-article',
    'page_kind' => 'detail',
    'admin_edit_url' => BASE_URL . '/admin/board_form.php?id=' . (int)$document['id'],
]);
