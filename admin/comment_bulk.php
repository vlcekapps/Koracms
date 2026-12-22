<?php

require_once __DIR__ . '/../db.php';
requireLogin(BASE_URL . '/admin/login.php');
requireHttpMethods(['POST']);
requireModuleEnabled('blog');
verifyCsrf();

$action = is_string($_POST['action'] ?? null) ? trim($_POST['action']) : '';
$redirect = internalRedirectTarget(
    is_string($_POST['redirect'] ?? null) ? $_POST['redirect'] : '',
    BASE_URL . '/admin/comments.php?filter=pending'
);
if ($action === 'delete' && ($_POST['confirm_comment_bulk_delete'] ?? null) !== '1') {
    header('Location: ' . appendUrlQuery($redirect, ['error' => 'bulk_delete_confirm_required']));
    exit;
}

$selection = commentReviewSelection($_POST['ids'] ?? null, $_POST['expected_status'] ?? null);
if ($selection === []) {
    $_SESSION['admin_content_error'] = 'Vyberte komentáře na jedné stránce aktuálního seznamu. Nic se nezměnilo.';
    header('Location: ' . $redirect);
    exit;
}
$changed = applyCommentReview(db_connect(), $selection, $action);
if ($changed === null) {
    $_SESSION['admin_content_error'] = 'Výběr se mezitím změnil nebo jej nelze zpracovat. Nic se nezměnilo. Zkontrolujte stav komentářů a před schválením také dostupnost článků.';
} elseif ($changed === []) {
    $_SESSION['admin_content_status'] = 'Všechny vybrané komentáře už mají požadovaný stav.';
} elseif ($action === 'delete') {
    logAction('comment_bulk_delete', 'ids=' . implode(',', $changed));
    $redirect = appendUrlQuery($redirect, ['ok' => 'bulk_deleted', 'count' => count($changed)]);
} else {
    $status = $action === 'approve' ? 'approved' : $action;
    logAction('comment_bulk_status', 'status=' . $status . ' ids=' . implode(',', $changed));
    $_SESSION['admin_content_status'] = 'Počet změněných komentářů: ' . count($changed) . '. Nový stav: ' . commentStatusLabel($status) . '.';
}

header('Location: ' . $redirect);
exit;
