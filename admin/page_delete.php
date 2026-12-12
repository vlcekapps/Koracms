<?php

require_once __DIR__ . '/../db.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu statických stránek nemáte potřebné oprávnění.');
requireHttpMethods(['POST']);
verifyCsrf();

$id = inputInt('post', 'id');
$redirect = internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? $_POST['redirect'] : '', BASE_URL . '/admin/pages.php');
if ($id === null) {
    $_SESSION['admin_content_error'] = 'Stránku se nepodařilo určit. Zopakujte výběr.';
} elseif (($_POST['confirm_page_delete_' . $id] ?? '') !== '1') {
    $_SESSION['admin_content_error'] = 'Stránka nebyla přesunuta. Potvrďte přesun do Koše u vybrané stránky.';
    $redirect = appendUrlQuery($redirect, ['delete_error' => 'confirm_required', 'delete_error_id' => $id]);
} else {
    $pdo = db_connect();
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT blog_id FROM cms_pages WHERE id = ? AND deleted_at IS NULL FOR UPDATE");
        $stmt->execute([$id]);
        $page = $stmt->fetch();
        $delete = $pdo->prepare("UPDATE cms_pages SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL");
        $delete->execute([$id]);
        if (!$page || $delete->rowCount() !== 1) {
            $pdo->rollBack();
            $_SESSION['admin_content_error'] = 'Stránka už není dostupná. Nic se nezměnilo.';
        } else {
            if (!empty($page['blog_id'])) {
                normalizeBlogPageNavigationOrder($pdo, (int)$page['blog_id']);
            } else {
                normalizePageNavigationOrder($pdo);
            }
            $pdo->commit();
            logAction('page_delete', 'id=' . $id . ' soft=true');
            $_SESSION['admin_content_status'] = 'Stránka byla přesunuta do Koše.';
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        koraLog('warning', 'page trash failed', ['id' => $id, 'exception' => $exception]);
        $_SESSION['admin_content_error'] = 'Stránku se nepodařilo přesunout do Koše. Zkuste to znovu.';
    }
}

header('Location: ' . $redirect);
exit;
