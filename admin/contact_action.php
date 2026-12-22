<?php

require_once __DIR__ . '/../db.php';
requireCapability('messages_manage', 'Přístup odepřen. Pro správu kontaktních zpráv nemáte potřebné oprávnění.');
requireModuleEnabled('contact');
requireHttpMethods(['POST']);
verifyCsrf();

$messageId = inputInt('post', 'id');
$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$redirect = internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? $_POST['redirect'] : '', BASE_URL . '/admin/contact.php');
$successRedirect = internalRedirectTarget(is_string($_POST['success_redirect'] ?? null) ? $_POST['success_redirect'] : '', $redirect);
if ($messageId === null) {
    header('Location: ' . $redirect);
    exit;
}

if ($action === 'delete') {
    $confirmFieldName = 'confirm_contact_delete_' . $messageId;
    if (($_POST[$confirmFieldName] ?? null) !== '1') {
        header('Location: ' . appendUrlQuery($redirect, [
            'error' => 'contact_delete_confirm_required',
            'delete_id' => $messageId,
        ]));
        exit;
    }
}

$selection = contactInboxSelection([$messageId], [$messageId => $_POST['inbox_revision'] ?? null]);
$changed = applyContactInboxAction(db_connect(), $selection, $action);
if ($changed === null) {
    $_SESSION['admin_content_error'] = 'Zprávu nelze změnit. Mohla být mezitím upravena nebo odstraněna. Zkontrolujte aktuální seznam.';
} elseif ($changed === 0) {
    $_SESSION['admin_content_status'] = 'Zpráva už má požadovaný stav.';
} elseif ($action === 'delete') {
    logAction('contact_delete', "id={$messageId}");
    $redirect = appendUrlQuery($successRedirect, ['ok' => 'deleted']);
} else {
    logAction('contact_status', "id={$messageId};status={$action}");
    $_SESSION['admin_content_status'] = 'Zpráva č. ' . $messageId . ' má nový stav: ' . messageStatusLabel($action) . '.';
}
header('Location: ' . $redirect);
exit;
