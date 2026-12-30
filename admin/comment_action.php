<?php

require_once __DIR__ . '/../db.php';
requireLogin(BASE_URL . '/admin/login.php');
requireHttpMethods(['POST']);
requireModuleEnabled('blog');
verifyCsrf();

$id = inputInt('post', 'id');
$filter = is_string($_POST['filter'] ?? null) ? trim($_POST['filter']) : 'pending';
$action = is_string($_POST['action'] ?? null) ? trim($_POST['action']) : '';

$redirect = internalRedirectTarget(
    is_string($_POST['redirect'] ?? null) ? trim($_POST['redirect']) : '',
    BASE_URL . '/admin/comments.php?filter=' . urlencode($filter)
);
if ($id === null || (string)$id !== (string)$_POST['id']) {
    $_SESSION['admin_content_error'] = 'Chybí platné číslo komentáře. Obnovte seznam a vyberte komentář znovu.';
    header('Location: ' . $redirect);
    exit;
}

if ($action === 'delete') {
    $confirmFieldName = 'confirm_comment_delete_' . $id;
    $confirmedDelete = ($_POST[$confirmFieldName] ?? null) === '1';
    if (!$confirmedDelete) {
        header('Location: ' . appendUrlQuery($redirect, [
            'error' => 'delete_confirm_required',
            'delete_id' => $id,
        ]));
        exit;
    }
}

$selection = commentReviewSelection([$id], [$id => $_POST['expected_status'] ?? null]);
$changed = applyCommentReview(db_connect(), $selection, $action);
if ($changed === null) {
    $_SESSION['admin_content_error'] = 'Komentář už není dostupný, mezitím změnil jeho stav jiný moderátor nebo článek není veřejný. Zkontrolujte aktuální seznam.';
} elseif ($changed === []) {
    $_SESSION['admin_content_status'] = 'Komentář č. ' . $id . ' už má požadovaný stav.';
} elseif ($action === 'delete') {
    logAction('comment_delete', "id={$id}");
    $redirect = appendUrlQuery($redirect, ['ok' => 'deleted']);
} else {
    $status = $action === 'approve' ? 'approved' : $action;
    logAction('comment_status', "id={$id} status={$status}");
    $_SESSION['admin_content_status'] = 'Komentář č. ' . $id . ': ' . commentStatusLabel($status) . '.';
}

header('Location: ' . $redirect);
exit;
