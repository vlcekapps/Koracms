<?php

require_once __DIR__ . '/../db.php';
requireCapability('messages_manage', 'Přístup odepřen. Pro správu kontaktních zpráv nemáte potřebné oprávnění.');
requireModuleEnabled('contact');
requireHttpMethods(['POST']);
verifyCsrf();

$redirect = internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? $_POST['redirect'] : '', BASE_URL . '/admin/contact.php');
$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
if ($action === 'delete' && ($_POST['confirm_contact_bulk_delete'] ?? null) !== '1') {
    header('Location: ' . appendUrlQuery($redirect, ['error' => 'contact_bulk_delete_confirm_required']));
    exit;
}

$selection = contactInboxSelection($_POST['ids'] ?? null, $_POST['inbox_revision'] ?? null);
$changed = applyContactInboxAction(db_connect(), $selection, $action);
if ($changed === null) {
    $_SESSION['admin_content_error'] = $selection === []
        ? 'Vyberte zprávy na aktuální stránce. Nic se nezměnilo.'
        : 'Výběr se mezitím změnil nebo jej nelze zpracovat. Nic se nezměnilo. Zkontrolujte seznam a vyberte zprávy znovu.';
} elseif ($changed === 0) {
    $_SESSION['admin_content_status'] = 'Vybrané zprávy už mají požadovaný stav.';
} elseif ($action === 'delete') {
    logAction('contact_bulk_delete', 'count=' . $changed);
    $redirect = appendUrlQuery($redirect, ['ok' => 'bulk_deleted', 'count' => $changed]);
} else {
    logAction('contact_bulk_status', 'count=' . $changed . ';status=' . $action);
    $_SESSION['admin_content_status'] = 'Počet změněných zpráv: ' . $changed . '. Nový stav: ' . messageStatusLabel($action) . '.';
}
header('Location: ' . $redirect);
exit;
