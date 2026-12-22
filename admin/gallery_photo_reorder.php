<?php

require_once __DIR__ . '/../db.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu galerie nemáte potřebné oprávnění.');
requireModuleEnabled('gallery');
requireHttpMethods(['POST']);
verifyCsrf();

$photoId = inputInt('post', 'id');
$albumId = inputInt('post', 'album_id');
$direction = $_POST['direction'] ?? null;
$position = inputInt('post', 'position');
$target = BASE_URL . '/admin/gallery_albums.php';
$newPosition = null;
if ($albumId !== null) {
    $target = galleryAdminPhotosUrl($albumId, []);
}
if ($photoId !== null && $albumId !== null && $position !== null && in_array($direction, ['up', 'down'], true)
    && galleryAdminPhotoFilters($_POST) === []) {
    $neighborId = inputInt('post', 'neighbor_' . $direction);
    if ($neighborId !== null) {
        try {
            $newPosition = galleryMovePhoto(db_connect(), $albumId, $photoId, $neighborId, $position, $direction);
        } catch (Throwable $e) {
            koraLog('warning', 'gallery photo reorder failed', ['exception_class' => get_class($e), 'album_id' => $albumId]);
        }
    }
}

if ($newPosition !== null) {
    logAction('gallery_photo_reorder', 'album_id=' . $albumId . ';id=' . $photoId . ';direction=' . $direction);
    $_SESSION['admin_content_status'] = 'Fotografie byla přesunuta na pozici ' . $newPosition . '.';
    $page = intdiv($newPosition - 1, GALLERY_ADMIN_PAGE_SIZE) + 1;
    $target = galleryAdminPhotosUrl($albumId, ['strana' => $page]) . '#photo-' . $photoId;
} else {
    $_SESSION['admin_content_error'] = 'Fotografii se nepodařilo přesunout. Zkontrolujte aktuální pořadí v albu a zkuste to znovu.';
}
header('Location: ' . $target);
exit;
