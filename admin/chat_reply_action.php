<?php

require_once __DIR__ . '/../db.php';
requireCapability('messages_manage', 'Přístup odepřen. Pro správu chat zpráv nemáte potřebné oprávnění.');
requireModuleEnabled('chat');
requireHttpMethods(['POST']);
verifyCsrf();

$postedText = static fn (string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
$redirect = internalRedirectTarget($postedText('redirect'), BASE_URL . '/admin/chat.php');
$replyId = inputInt('post', 'id');
$chatId = inputInt('post', 'chat_id');
$action = $postedText('action');
if ($replyId === null || $chatId === null || !in_array($action, ['approve', 'hide', 'delete'], true)) {
    header('Location: ' . $redirect);
    exit;
}
if ($action === 'delete') {
    $confirmFieldName = 'confirm_chat_reply_delete_' . $replyId;
    if (($_POST[$confirmFieldName] ?? null) !== '1') {
        header('Location: ' . appendUrlQuery($redirect, [
            'error' => 'chat_reply_delete_confirm_required',
            'delete_reply_id' => $replyId,
        ]));
        exit;
    }
}

$pdo = db_connect();
$selection = chatThreadSelection([$chatId], [$chatId => $_POST['thread_revision'] ?? null]);
$changed = false;
try {
    $pdo->beginTransaction();
    $thread = lockChatThreads($pdo, $selection)[$chatId] ?? null;
    $reply = $pdo->prepare('SELECT status FROM cms_chat_replies WHERE chat_id = ? AND id = ? FOR UPDATE');
    $reply->execute([$chatId, $replyId]);
    $status = $reply->fetchColumn();
    $approve = $action === 'approve';
    if (!$thread || $status === false || ($approve && ($thread['conversation_type'] !== 'public' || $thread['public_visibility'] !== 'approved'))) {
        $pdo->rollBack();
        $_SESSION['admin_content_error'] = 'Zkontrolujte aktuální vlákno. Odpověď lze schválit jen u zveřejněné zprávy.';
    } elseif ($action !== 'delete' && $status === ($approve ? 'approved' : 'hidden')) {
        $pdo->rollBack();
        $_SESSION['admin_content_status'] = 'Odpověď už má požadovaný stav.';
    } else {
        if ($action === 'delete') {
            $pdo->prepare('DELETE FROM cms_chat_replies WHERE chat_id = ? AND id = ?')->execute([$chatId, $replyId]);
            $text = 'Veřejná odpověď byla smazána.';
        } else {
            $pdo->prepare('UPDATE cms_chat_replies SET status = ?, approved_at = ?, approved_by_user_id = ?, updated_at = NOW()
                WHERE chat_id = ? AND id = ?')->execute([
                    $approve ? 'approved' : 'hidden', $approve ? date('Y-m-d H:i:s') : null, $approve ? currentUserId() : null, $chatId, $replyId,
                ]);
            $text = $approve ? 'Veřejná odpověď byla schválena.' : 'Veřejná odpověď byla skryta.';
        }
        chatHistoryCreate($pdo, $chatId, currentUserId(), 'reply', $text);
        $pdo->prepare('UPDATE cms_chat SET thread_revision = thread_revision + 1, updated_at = NOW() WHERE id = ?')->execute([$chatId]);
        $pdo->commit();
        $changed = true;
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    koraLog('warning', 'chat reply moderation failed', ['code' => $e->getCode()]);
    $_SESSION['admin_content_error'] = 'Změnu odpovědi se nepodařilo potvrdit. Zkontrolujte vlákno.';
}
if ($changed) {
    logAction($action === 'delete' ? 'chat_reply_delete' : 'chat_reply_status', 'id=' . $replyId . ';chat_id=' . $chatId . ';action=' . $action);
    $redirect = appendUrlQuery($redirect, ['ok' => $action === 'delete' ? 'reply_deleted' : 1]);
}
header('Location: ' . $redirect);
exit;
