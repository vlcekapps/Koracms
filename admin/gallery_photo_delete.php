<?php

require_once __DIR__ . '/../db.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu galerie nemáte potřebné oprávnění.');
requireModuleEnabled('gallery');
requireHttpMethods(['POST']);
verifyCsrf();

$id = inputInt('post', 'id');
$redirect = internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? $_POST['redirect'] : '', BASE_URL . '/admin/gallery_albums.php');
if ($id === null) {
    $_SESSION['admin_content_error'] = 'Fotografii se nepodařilo určit. Zopakujte výběr.';
} elseif (($_POST['confirm_gallery_photo_delete_' . $id] ?? '') !== '1') {
    $_SESSION['admin_content_error'] = 'Fotografie nebyla přesunuta. Potvrďte přesun do Koše u vybrané fotografie.';
    $redirect = appendUrlQuery($redirect, ['delete_error' => 'confirm_required', 'delete_error_id' => $id]);
} else {
    try {
        $remove = db_connect()->prepare('UPDATE cms_gallery_photos SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL');
        $remove->execute([$id]);
        if ($remove->rowCount() === 1) {
            logAction('gallery_photo_delete', 'id=' . $id . ' soft=true');
            $_SESSION['admin_content_status'] = 'Fotografie byla přesunuta do Koše.';
        } else {
            $_SESSION['admin_content_error'] = 'Fotografie už není dostupná. Nic se nezměnilo.';
        }
    } catch (Throwable $exception) {
        koraLog('warning', 'gallery photo trash failed', ['exception' => $exception, 'id' => $id]);
        $_SESSION['admin_content_error'] = 'Fotografii se nepodařilo přesunout do Koše. Zkuste to znovu.';
    }
}

header('Location: ' . $redirect);
exit;
