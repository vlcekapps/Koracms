<?php

require_once __DIR__ . '/../db.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu galerie nemáte potřebné oprávnění.');
requireModuleEnabled('gallery');
requireHttpMethods(['POST']);
verifyCsrf();

$id = inputInt('post', 'id');
$pdo = db_connect();
if ($id === null || ($_POST['confirm_gallery_album_delete_' . $id] ?? '') !== '1') {
    $_SESSION['admin_content_error'] = 'Album nebylo přesunuto. Vyberte je a potvrďte přesun v přehledu alb.';
} else {
    try {
        $pdo->beginTransaction();
        $remove = $pdo->prepare('UPDATE cms_gallery_albums SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL');
        $remove->execute([$id]);
        if ($remove->rowCount() !== 1) {
            $pdo->rollBack();
            $_SESSION['admin_content_error'] = 'Album už není dostupné. Nic se nezměnilo.';
        } else {
            galleryTrashAlbumContents($pdo, [$id]);
            $pdo->commit();
            logAction('gallery_album_delete', 'id=' . $id . ' soft=true');
            $_SESSION['admin_content_status'] = 'Album včetně podalb a fotografií bylo přesunuto do Koše.';
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        koraLog('warning', 'gallery album trash failed', ['exception' => $exception, 'id' => $id]);
        $_SESSION['admin_content_error'] = 'Album se nepodařilo přesunout do Koše. Zkuste to znovu.';
    }
}

header('Location: ' . BASE_URL . '/admin/gallery_albums.php');
exit;
