<?php

require_once __DIR__ . '/../db.php';
requireCapability('messages_manage', 'Přístup odepřen. Pro správu chat zpráv nemáte potřebné oprávnění.');
requireModuleEnabled('chat');
requireHttpMethods(['POST']);
verifyCsrf();

$postedText = static fn (string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
$redirect = internalRedirectTarget($postedText('redirect'), BASE_URL . '/admin/chat.php');
$action = $postedText('action');
if ($action === 'delete' && ($_POST['confirm_chat_bulk_delete'] ?? null) !== '1') {
    header('Location: ' . appendUrlQuery($redirect, ['error' => 'chat_bulk_delete_confirm_required']));
    exit;
}

$selection = chatThreadSelection($_POST['ids'] ?? null, $_POST['thread_revision'] ?? null);
$changed = in_array($action, ['new', 'read', 'handled', 'approve', 'hide', 'delete'], true)
    ? applyChatInboxAction(db_connect(), $selection, $action, currentUserId())
    : null;
if ($changed === null) {
    $_SESSION['admin_content_error'] = !$selection
        ? 'Vyberte zprávy na aktuální stránce. Nic se nezměnilo.'
        : 'Výběr se změnil nebo akci nelze použít na všechny zprávy. Nic se nezměnilo. Soukromé dotazy nelze zveřejnit ani skrýt.';
} elseif ($changed === 0) {
    $_SESSION['admin_content_status'] = 'Vybrané zprávy už mají požadovaný stav.';
} elseif ($action === 'delete') {
    logAction('chat_bulk_delete', 'count=' . $changed);
    $redirect = appendUrlQuery($redirect, ['ok' => 'bulk_deleted', 'count' => $changed]);
} else {
    $event = in_array($action, ['approve', 'hide'], true) ? 'chat_bulk_visibility' : 'chat_bulk_status';
    logAction($event, 'count=' . $changed . ';action=' . $action);
    $_SESSION['admin_content_status'] = 'Počet změněných zpráv: ' . $changed . '.';
}
header('Location: ' . $redirect);
exit;
