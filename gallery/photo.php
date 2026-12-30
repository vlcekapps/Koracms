<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
requireHttpMethods(['GET', 'HEAD']);

if (!isModuleEnabled('gallery')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$photoId = inputInt('get', 'id');
$photoSlug = publicRouteSlug($_GET['slug'] ?? null);
if (!isset($_GET['id']) && !isset($_GET['slug'])) {
    header('Location: ' . BASE_URL . '/gallery/index.php');
    exit;
}
if ($photoSlug === '' && (isset($_GET['slug']) || $photoId === null)) {
    renderPublicNotFoundPage(['title' => 'Fotografie nenalezena', 'body_class' => 'page-gallery-not-found']);
}

$searchQuery = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$listingPage = max(1, inputInt('get', 'strana') ?? 1);
$galleryQuery = is_string($_GET['galerie_q'] ?? null) ? trim($_GET['galerie_q']) : '';
$galleryPage = inputInt('get', 'galerie_strana') ?? 1;
$galleryContext = ['galerie_q' => $galleryQuery, 'galerie_strana' => $galleryPage > 1 ? $galleryPage : null];

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');

if ($photoSlug !== '') {
    $stmt = $pdo->prepare(
        "SELECT p.*,
                a.id AS album_id,
                a.name AS album_name,
                a.slug AS album_slug,
                a.description AS album_description
         FROM cms_gallery_photos p
         INNER JOIN cms_gallery_albums a ON a.id = p.album_id
         WHERE p.slug = ?
           AND " . galleryPhotoPublicVisibilitySql('p', 'a') . "
         LIMIT 1"
    );
    $stmt->execute([$photoSlug]);
} else {
    $stmt = $pdo->prepare(
        "SELECT p.*,
                a.id AS album_id,
                a.name AS album_name,
                a.slug AS album_slug,
                a.description AS album_description
         FROM cms_gallery_photos p
         INNER JOIN cms_gallery_albums a ON a.id = p.album_id
         WHERE p.id = ?
           AND " . galleryPhotoPublicVisibilitySql('p', 'a') . "
         LIMIT 1"
    );
    $stmt->execute([$photoId]);
}
$photo = $stmt->fetch() ?: null;
$trail = $photo !== null ? gallery_breadcrumb((int)$photo['album_id']) : [];

if ($photo === null || $trail === [] || ($photoSlug !== '' && publicRouteSlug($photo['slug']) !== $photoSlug)) {
    $missingPath = $photoSlug !== ''
        ? BASE_URL . '/gallery/photo/' . rawurlencode($photoSlug)
        : BASE_URL . '/gallery/photo.php?id=' . urlencode((string)$photoId);

    renderPublicNotFoundPage([
        'title' => 'Fotografie nenalezena',
        'meta' => [
            'url' => $missingPath,
        ],
        'body_class' => 'page-gallery-not-found',
    ]);
}

$albumName = trim((string)$photo['album_name']);
$album = hydrateGalleryAlbumPresentation([
    'id' => $photo['album_id'],
    'name' => $albumName !== '' ? $albumName : 'Album č. ' . (int)$photo['album_id'],
    'slug' => $photo['album_slug'],
    'description' => $photo['album_description'],
]);
$albumId = (int)$album['id'];
foreach ($trail as &$crumb) {
    if (trim((string)$crumb['name']) === '') {
        $crumb['name'] = 'Album č. ' . (int)$crumb['id'];
    }
    if ((int)$crumb['id'] === $albumId) {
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

$requestedListing = [
    'q' => $searchQuery,
    'strana' => $listingPage > 1 ? $listingPage : null,
] + $galleryContext;
if ($photoSlug === '' && publicRouteSlug($photo['slug']) !== '') {
    $target = galleryPhotoPublicPath($photo, $requestedListing);
    header('Location: ' . internalRedirectTarget($target, BASE_URL . '/gallery/index.php'));
    exit;
}

$publicPhoto = static function (array $item) use ($galleryContext): array {
    $item['public_path'] = appendUrlQuery($item['public_path'], $galleryContext);
    return $item;
};
$photo = $publicPhoto(hydratePublicGalleryPhotoPresentation($photo));
$navigation = galleryPhotoNavigation($pdo, $photo, $searchQuery);
$photoPosition = $navigation['position'];
if ($photoPosition === null) {
    // Snímek už nepatří ani do celého veřejného alba.
    renderPublicNotFoundPage(['title' => 'Fotografie nenalezena', 'body_class' => 'page-gallery-not-found']);
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    trackPageView('gallery_photo', (int)$photo['id']);
}
$listingQuery = galleryPhotoListingQuery($navigation['search'], $photoPosition) + $galleryContext;
$backPath = galleryAlbumPublicPath($album, $listingQuery);
$searchExpired = $navigation['search'] !== $searchQuery;
$trail[array_key_last($trail)]['public_path'] = $backPath;
$photoTitle = (string)$photo['label'];
$copyUrl = galleryPhotoPublicUrl($photo);
$metaTitle = $photoTitle . ' – ' . $album['name'] . ' – ' . $siteName;
$metaDescription = (string)($photo['description'] !== ''
    ? $photo['description']
    : (($photo['caption_text'] ?? '') !== '' ? $photo['caption_text'] : $photoTitle));

renderPublicPage([
    'title' => $metaTitle,
    'meta' => [
        'title' => $metaTitle,
        'description' => $metaDescription,
        'image' => $photo['image_url'],
        'url' => $copyUrl,
    ],
    'view' => 'modules/gallery-photo',
    'view_data' => [
        'photo' => $photo,
        'album' => $album,
        'galleryPath' => appendUrlQuery(BASE_URL . '/gallery/index.php', ['q' => $galleryQuery, 'strana' => $galleryContext['galerie_strana']]),
        'wholeAlbumPath' => galleryAlbumPublicPath($album, $galleryContext),
        'trail' => $trail,
        'photoTitle' => $photoTitle,
        'prevPhoto' => $navigation['previous'] !== null ? $publicPhoto($navigation['previous']) : null,
        'nextPhoto' => $navigation['next'] !== null ? $publicPhoto($navigation['next']) : null,
        'relatedPhotos' => array_map($publicPhoto, $navigation['related']),
        'copyUrl' => $copyUrl,
        'backPath' => $backPath,
        'photoPosition' => $photoPosition,
        'photoCount' => $navigation['count'],
        'photoSearch' => $navigation['search'],
        'searchExpired' => $searchExpired,
        'expiredSearchPath' => $searchExpired ? galleryAlbumPublicPath($album, $requestedListing) : '',
    ],
    'current_nav' => 'gallery',
    'body_class' => 'page-gallery-photo',
    'page_kind' => 'detail',
    'admin_edit_url' => BASE_URL . '/admin/gallery_photo_form.php?id=' . (int)$photo['id'] . '&album_id=' . $albumId,
    'extra_head_html' => galleryPhotoStructuredData($photo, $album),
]);
