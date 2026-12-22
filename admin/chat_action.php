<?php

require_once __DIR__ . '/../db.php';
requireCapability('messages_manage', 'Přístup odepřen. Pro správu chat zpráv nemáte potřebné oprávnění.');
requireModuleEnabled('chat');
requireHttpMethods(['POST']);
verifyCsrf();

$postedText = static fn (string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
$redirect = internalRedirectTarget($postedText('redirect'), BASE_URL . '/admin/chat.php');
$messageId = inputInt('post', 'id');
$action = $postedText('action');
$successRedirect = internalRedirectTarget($postedText('success_redirect'), $redirect);
if ($messageId === null) {
    header('Location: ' . $redirect);
    exit;
}
if ($action === 'delete') {
    $confirmFieldName = 'confirm_chat_delete_' . $messageId;
    if (($_POST[$confirmFieldName] ?? null) !== '1') {
        header('Location: ' . appendUrlQuery($redirect, [
            'error' => 'chat_delete_confirm_required',
            'delete_id' => $messageId,
        ]));
        exit;
    }
}

$selection = chatThreadSelection([$messageId], [$messageId => $_POST['thread_revision'] ?? null]);
$changed = applyChatInboxAction(db_connect(), $selection, $action, currentUserId());
if ($changed === null) {
    $_SESSION['admin_content_error'] = 'Akci nelze provést. Zkontrolujte aktuální podobu a typ zprávy.';
} elseif ($changed === 0) {
    $_SESSION['admin_content_status'] = 'Zpráva už má požadovaný stav.';
} elseif ($action === 'delete') {
    logAction('chat_delete', 'id=' . $messageId);
    $redirect = appendUrlQuery($successRedirect, ['ok' => 'deleted']);
} else {
    $event = match ($action) {
        'approve', 'hide' => 'chat_visibility',
        'pin', 'unpin' => 'chat_pin',
        default => 'chat_status',
    };
    logAction($event, 'id=' . $messageId . ';action=' . $action);
    $_SESSION['admin_content_status'] = 'Zpráva č. ' . $messageId . ' byla aktualizována.';
}
header('Location: ' . $redirect);
exit;
