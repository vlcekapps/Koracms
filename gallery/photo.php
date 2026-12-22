<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();

if (!isModuleEnabled('gallery')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$photoId = inputInt('get', 'id');
$photoSlug = is_string($_GET['slug'] ?? null) ? galleryPhotoSlug(trim($_GET['slug'])) : '';
if ($photoId === null && $photoSlug === '') {
    header('Location: ' . BASE_URL . '/gallery/index.php');
    exit;
}

$searchQuery = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$listingPage = max(1, inputInt('get', 'strana') ?? 1);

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

if ($photo === null) {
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

$album = hydrateGalleryAlbumPresentation([
    'id' => $photo['album_id'],
    'name' => $photo['album_name'],
    'slug' => $photo['album_slug'],
    'description' => $photo['album_description'],
]);

$listingQuery = array_filter([
    'q' => $searchQuery !== '' ? $searchQuery : null,
    'strana' => $listingPage > 1 ? (string)$listingPage : null,
], static fn ($value): bool => $value !== null);

$photo = hydrateGalleryPhotoPresentation($photo);
if ($photoSlug === '') {
    header('Location: ' . galleryPhotoPublicPath($photo, $listingQuery));
    exit;
}

trackPageView('gallery_photo', (int)$photo['id']);

$albumId = (int)$album['id'];

$navigation = galleryPhotoNavigation($pdo, $photo, $searchQuery);
$photoPosition = $navigation['position'];
$listingQuery = galleryPhotoListingQuery($navigation['search'], $photoPosition ?? 1);
$relatedPhotos = $navigation['related'];

$trail = gallery_breadcrumb($albumId);
$photoTitle = (string)$photo['label'];
$copyUrl = galleryPhotoPublicUrl($photo);
$backPath = galleryAlbumPublicPath($album, $listingQuery);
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
        'url' => galleryPhotoPublicUrl($photo),
    ],
    'view' => 'modules/gallery-photo',
    'view_data' => [
        'photo' => $photo,
        'album' => $album,
        'trail' => $trail,
        'photoTitle' => $photoTitle,
        'prevPhoto' => $navigation['previous'],
        'nextPhoto' => $navigation['next'],
        'relatedPhotos' => $relatedPhotos,
        'copyUrl' => $copyUrl,
        'backPath' => $backPath,
        'photoPosition' => $photoPosition,
        'photoCount' => $navigation['count'],
        'photoSearch' => $navigation['search'],
        'searchExpired' => $navigation['search'] !== $searchQuery,
    ],
    'current_nav' => 'gallery',
    'body_class' => 'page-gallery-photo',
    'page_kind' => 'detail',
    'admin_edit_url' => BASE_URL . '/admin/gallery_photo_form.php?id=' . (int)$photo['id'] . '&album_id=' . $albumId,
    'extra_head_html' => galleryPhotoStructuredData($photo, $album),
]);
