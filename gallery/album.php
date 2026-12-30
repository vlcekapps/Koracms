<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
requireHttpMethods(['GET', 'HEAD']);

if (!isModuleEnabled('gallery')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$albumId = inputInt('get', 'id');
$albumSlug = publicRouteSlug($_GET['slug'] ?? null);
if (!isset($_GET['id']) && !isset($_GET['slug'])) {
    header('Location: ' . BASE_URL . '/gallery/index.php');
    exit;
}
if ($albumSlug === '' && (isset($_GET['slug']) || $albumId === null)) {
    renderPublicNotFoundPage(['title' => 'Album nenalezeno', 'body_class' => 'page-gallery-not-found']);
}

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');
$searchQuery = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$galleryQuery = is_string($_GET['galerie_q'] ?? null) ? trim($_GET['galerie_q']) : '';
$galleryPage = inputInt('get', 'galerie_strana') ?? 1;
$galleryContext = ['galerie_q' => $galleryQuery, 'galerie_strana' => $galleryPage > 1 ? $galleryPage : null];
$perPage = GALLERY_ALBUM_PAGE_SIZE;

if ($albumSlug !== '') {
    $stmt = $pdo->prepare(
        "SELECT a.*
         FROM cms_gallery_albums a
         WHERE a.slug = ?
           AND " . galleryAlbumPublicVisibilitySql('a') . "
         LIMIT 1"
    );
    $stmt->execute([$albumSlug]);
} else {
    $stmt = $pdo->prepare(
        "SELECT a.*
         FROM cms_gallery_albums a
         WHERE a.id = ?
           AND " . galleryAlbumPublicVisibilitySql('a') . "
         LIMIT 1"
    );
    $stmt->execute([$albumId]);
}
$album = $stmt->fetch() ?: null;
$trail = $album !== null ? gallery_breadcrumb((int)$album['id']) : [];

if ($album === null || $trail === [] || ($albumSlug !== '' && publicRouteSlug($album['slug']) !== $albumSlug)) {
    $missingPath = $albumSlug !== ''
        ? BASE_URL . '/gallery/album/' . rawurlencode($albumSlug)
        : BASE_URL . '/gallery/album.php?id=' . urlencode((string)$albumId);

    renderPublicNotFoundPage([
        'title' => 'Album nenalezeno',
        'meta' => [
            'url' => $missingPath,
        ],
        'body_class' => 'page-gallery-not-found',
    ]);
}

if (trim((string)$album['name']) === '') {
    $album['name'] = 'Album č. ' . (int)$album['id'];
}
$album = hydrateGalleryAlbumPresentation($album);
// Obnovujeme jen filtry skutečných předků, ne aktuálního alba ani cizí větve.
foreach ($trail as &$crumb) {
    if (trim((string)$crumb['name']) === '') {
        $crumb['name'] = 'Album č. ' . (int)$crumb['id'];
    }
    if ((int)$crumb['id'] === (int)$album['id']) {
        $crumb['public_path'] = galleryAlbumPublicPath($crumb, $galleryContext);
        continue;
    }
    $key = 'album_' . (int)$crumb['id'] . '_';
    $query = is_string($_GET[$key . 'q'] ?? null) ? trim($_GET[$key . 'q']) : '';
    $number = inputInt('get', $key . 'strana') ?? 1;
    $crumb['public_path'] = galleryAlbumPublicPath($crumb, ['q' => $query] + $galleryContext + ['strana' => $number > 1 ? $number : null]);
    if ($query !== '') {
        $galleryContext[$key . 'q'] = $query;
    }
    if ($number > 1) {
        $galleryContext[$key . 'strana'] = $number;
    }
}
unset($crumb);

$requestedPage = inputInt('get', 'strana') ?? 1;
if ($albumSlug === '' && $album['slug'] !== '') {
    $target = galleryAlbumPublicPath($album, [
        'q' => $searchQuery,
        'strana' => $requestedPage > 1 ? $requestedPage : null,
    ] + $galleryContext);
    header('Location: ' . internalRedirectTarget($target, BASE_URL . '/gallery/index.php'));
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    trackPageView('gallery_album', (int)$album['id']);
}

$subAlbumWhereParts = [
    'a.parent_id = ?',
    galleryAlbumPublicVisibilitySql('a'),
];
$subAlbumParams = [(int)$album['id']];
if ($searchQuery !== '') {
    $subAlbumWhereParts[] = "(a.name LIKE ? ESCAPE '!' OR a.description LIKE ? ESCAPE '!')";
    $subAlbumParams[] = siteSearchLikePattern($searchQuery);
    $subAlbumParams[] = siteSearchLikePattern($searchQuery);
}
$subAlbumsStmt = $pdo->prepare(
    "SELECT a.id, a.name, a.slug, a.description, a.parent_id,
            (SELECT COUNT(*)
             FROM cms_gallery_photos p
             WHERE p.album_id = a.id
               AND " . galleryPhotoPublicVisibilitySql('p') . ") AS photo_count,
            (SELECT COUNT(*)
             FROM cms_gallery_albums s
             WHERE s.parent_id = a.id
               AND " . galleryAlbumPublicVisibilitySql('s') . ") AS sub_count
     FROM cms_gallery_albums a
     WHERE " . implode(' AND ', $subAlbumWhereParts) . "
     ORDER BY a.name, a.id"
);
$subAlbumsStmt->execute($subAlbumParams);
$subAlbums = $subAlbumsStmt->fetchAll();

$selection = galleryPhotoSelection((int)$album['id'], $searchQuery);
$photoWhereSql = 'WHERE ' . $selection['sql'];
$photoParams = $selection['params'];
$photoPagination = paginate(
    $pdo,
    "SELECT COUNT(*)
     FROM cms_gallery_photos p
     {$photoWhereSql}",
    $photoParams,
    $perPage
);
['total' => $totalPhotos, 'totalPages' => $pages, 'page' => $page, 'offset' => $offset] = $photoPagination;

$photosStmt = $pdo->prepare(
    "SELECT id, album_id, filename, title, slug, alt_text, caption, description, credit,
            license_label, license_url, taken_at, location_label, sort_order, created_at
     FROM cms_gallery_photos p
     {$photoWhereSql}
     ORDER BY sort_order, id
     LIMIT ? OFFSET ?"
);
$photosStmt->execute(array_merge($photoParams, [$perPage, $offset]));
$photos = $photosStmt->fetchAll();

$albumListingQuery = array_filter([
    'q' => $searchQuery !== '' ? $searchQuery : null,
    'strana' => $page > 1 ? (string)$page : null,
], static fn ($value): bool => $value !== null);

$subAlbumContext = $galleryContext;
foreach ($albumListingQuery as $field => $value) {
    $subAlbumContext['album_' . (int)$album['id'] . '_' . $field] = $value;
}
foreach ($subAlbums as &$subAlbum) {
    if (trim((string)$subAlbum['name']) === '') {
        $subAlbum['name'] = 'Album č. ' . (int)$subAlbum['id'];
    }
    $subAlbum = hydrateGalleryAlbumPresentation($subAlbum);
    $subAlbum['public_path'] = galleryAlbumPublicPath($subAlbum, $subAlbumContext);
    $subAlbum['photo_count_label'] = galleryCountLabel((int)$subAlbum['photo_count'], 'fotka', 'fotky', 'fotek');
    $subAlbum['sub_count_label'] = galleryCountLabel((int)$subAlbum['sub_count'], 'podalbum', 'podalba', 'podalb');
}
unset($subAlbum);

foreach ($photos as &$photo) {
    $photo = hydratePublicGalleryPhotoPresentation($photo);
    $photo['public_path'] = galleryPhotoPublicPath($photo, $albumListingQuery + $galleryContext);
}
unset($photo);

$pagerBase = galleryAlbumPublicPath($album, ['q' => $searchQuery] + $galleryContext);
$pagerBase .= str_contains($pagerBase, '?') ? '&' : '?';
$filterSummary = [];
if ($searchQuery !== '') {
    $filterSummary[] = 'hledání: „' . $searchQuery . '“';
}

$resultParts = [];
if (!empty($subAlbums)) {
    $resultParts[] = galleryCountLabel(count($subAlbums), 'podalbum', 'podalba', 'podalb');
}
if ($totalPhotos > 0) {
    $resultParts[] = galleryCountLabel($totalPhotos, 'fotografie', 'fotografie', 'fotografií');
}
$resultCountLabel = $resultParts !== [] ? implode(' · ', $resultParts) : 'Žádné položky';

$metaTitle = $album['name'] . ' – Galerie – ' . $siteName;
if ($searchQuery !== '') {
    $metaTitle = $album['name'] . ' – hledání „' . $searchQuery . '“ – ' . $siteName;
}

renderPublicPage([
    'title' => $metaTitle,
    'meta' => [
        'title' => $metaTitle,
        'description' => $album['excerpt'] !== '' ? $album['excerpt'] : '',
        'url' => galleryAlbumPublicUrl($album, $albumListingQuery),
    ],
    'view' => 'modules/gallery-album',
    'view_data' => [
        'album' => $album,
        'galleryContext' => $galleryContext,
        'galleryPath' => appendUrlQuery(BASE_URL . '/gallery/index.php', ['q' => $galleryQuery, 'strana' => $galleryContext['galerie_strana']]),
        'trail' => $trail,
        'subAlbums' => $subAlbums,
        'photos' => $photos,
        'searchQuery' => $searchQuery,
        'filterSummary' => $filterSummary,
        'resultCountLabel' => $resultCountLabel,
        'pagerHtml' => renderPager($page, $pages, $pagerBase, 'Stránkování alba galerie', 'Předchozí stránka', 'Další stránka'),
        'hasActiveFilters' => $searchQuery !== '',
        'clearUrl' => galleryAlbumPublicPath($album, $galleryContext),
    ],
    'current_nav' => 'gallery',
    'body_class' => 'page-gallery-album',
    'page_kind' => 'detail',
    'admin_edit_url' => BASE_URL . '/admin/gallery_album_form.php?id=' . (int)$album['id'],
    'extra_head_html' => galleryAlbumStructuredData($album, $photos),
]);
