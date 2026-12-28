<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
requireHttpMethods(['GET', 'HEAD']);

if (!isModuleEnabled('gallery')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

function galleryAlbumsCountLabel(int $count): string
{
    if ($count === 1) {
        return '1 album';
    }
    if ($count >= 2 && $count <= 4) {
        return $count . ' alba';
    }

    return $count . ' alb';
}

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');
$searchQuery = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$perPage = 12;

$whereParts = [galleryAlbumPublicVisibilitySql('a')];
$params = [];
if ($searchQuery === '') {
    $whereParts[] = 'a.parent_id IS NULL';
} else {
    $whereParts[] = "(a.name LIKE ? ESCAPE '!' OR a.slug LIKE ? ESCAPE '!' OR a.description LIKE ? ESCAPE '!')";
    $params = array_fill(0, 3, siteSearchLikePattern($searchQuery));
}

$whereSql = 'WHERE ' . implode(' AND ', $whereParts);
$pagination = paginate(
    $pdo,
    "SELECT COUNT(*)
     FROM cms_gallery_albums a
     {$whereSql}",
    $params,
    $perPage
);
['total' => $totalAlbums, 'totalPages' => $pages, 'page' => $page, 'offset' => $offset] = $pagination;

$orderSql = $searchQuery === ''
    ? 'ORDER BY a.name, a.id'
    : 'ORDER BY COALESCE(a.updated_at, a.created_at) DESC, a.name, a.id';

$stmt = $pdo->prepare(
    "SELECT a.id, a.name, a.slug, a.description, a.parent_id,
            COALESCE(a.updated_at, a.created_at) AS updated_at,
            (SELECT COUNT(*)
             FROM cms_gallery_photos p
             WHERE p.album_id = a.id
               AND " . galleryPhotoPublicVisibilitySql('p') . ") AS photo_count,
            (SELECT COUNT(*)
             FROM cms_gallery_albums s
             WHERE s.parent_id = a.id
               AND " . galleryAlbumPublicVisibilitySql('s') . ") AS sub_count
     FROM cms_gallery_albums a
     {$whereSql}
     {$orderSql}
     LIMIT ? OFFSET ?"
);
$stmt->execute(array_merge($params, [$perPage, $offset]));
$albums = $stmt->fetchAll();

// Hledání alb nesmí po otevření alba filtrovat i jeho fotografie.
$galleryContext = ['galerie_q' => $searchQuery, 'galerie_strana' => $page > 1 ? $page : null];
foreach ($albums as &$album) {
    if (trim((string)$album['name']) === '') {
        $album['name'] = 'Album č. ' . (int)$album['id'];
    }
    $album = hydrateGalleryAlbumPresentation($album);
    $album['public_path'] = galleryAlbumPublicPath($album, $galleryContext);
    $album['photo_count_label'] = galleryCountLabel((int)$album['photo_count'], 'fotka', 'fotky', 'fotek');
    $album['sub_count_label'] = galleryCountLabel((int)$album['sub_count'], 'podsložka', 'podsložky', 'podsložek');
}
unset($album);

$pagerBase = BASE_URL . appendUrlQuery('/gallery/index.php', ['q' => $searchQuery]);
$pagerBase .= str_contains($pagerBase, '?') ? '&' : '?';

$metaTitle = $searchQuery !== ''
    ? 'Galerie – hledání „' . $searchQuery . '“ – ' . $siteName
    : 'Galerie – ' . $siteName;

renderPublicPage([
    'title' => $metaTitle,
    'meta' => [
        'title' => $metaTitle,
        'url' => siteUrl(appendUrlQuery('/gallery/index.php', ['q' => $searchQuery, 'strana' => $page > 1 ? $page : null])),
    ],
    'view' => 'modules/gallery-index',
    'view_data' => [
        'albums' => $albums,
        'searchQuery' => $searchQuery,
        'resultCountLabel' => galleryAlbumsCountLabel($totalAlbums),
        'pagerHtml' => renderPager($page, $pages, $pagerBase, 'Stránkování galerie', 'Předchozí stránka', 'Další stránka'),
        'hasActiveFilters' => $searchQuery !== '',
        'clearUrl' => BASE_URL . '/gallery/index.php',
    ],
    'current_nav' => 'gallery',
    'body_class' => 'page-gallery-index',
    'page_kind' => 'listing',
    'admin_edit_url' => BASE_URL . '/admin/gallery_albums.php',
]);
