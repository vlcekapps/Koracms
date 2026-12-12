<?php

require_once __DIR__ . '/../db.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu anket nemáte potřebné oprávnění.');
requireModuleEnabled('polls');
requireHttpMethods(['POST']);
verifyCsrf();

$id = inputInt('post', 'id');
$redirectTarget = internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? $_POST['redirect'] : '', BASE_URL . '/admin/polls.php');
if ($id === null) {
    $_SESSION['admin_content_error'] = 'Anketu se nepodařilo určit. Zopakujte výběr.';
} elseif (($_POST['confirm_poll_delete_' . $id] ?? '') !== '1') {
    $_SESSION['admin_content_error'] = 'Anketa nebyla přesunuta. Potvrďte přesun do Koše u vybrané ankety.';
    $redirectTarget = appendUrlQuery($redirectTarget, ['delete_error' => 'confirm_required', 'delete_error_id' => $id]);
} else {
    try {
        $delete = db_connect()->prepare("UPDATE cms_polls SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL");
        $delete->execute([$id]);
        if ($delete->rowCount() === 1) {
            logAction('poll_delete', "id={$id} soft=true");
            $_SESSION['admin_content_status'] = 'Anketa byla přesunuta do Koše. Hlasy jsou zachovány.';
        } else {
            $_SESSION['admin_content_error'] = 'Anketa už není dostupná. Nic se nezměnilo.';
        }
    } catch (Throwable $exception) {
        koraLog('warning', 'poll trash failed', ['id' => $id, 'exception' => $exception]);
        $_SESSION['admin_content_error'] = 'Anketu se nepodařilo přesunout do Koše. Zkuste to znovu.';
    }
}

header('Location: ' . $redirectTarget);
exit;
