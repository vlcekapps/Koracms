<?php

require_once __DIR__ . '/../db.php';
requireCapability('messages_manage', 'Přístup odepřen. Pro správu chat zpráv nemáte potřebné oprávnění.');
requireModuleEnabled('chat');
requireHttpMethods(['POST']);
verifyCsrf();

$postedText = static fn (string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
$redirect = internalRedirectTarget($postedText('redirect'), BASE_URL . '/admin/chat.php');
$messageId = inputInt('post', 'id');
if ($messageId === null) {
    header('Location: ' . $redirect);
    exit;
}

$subject = $postedText('subject');
$replyMessage = $postedText('message');
$confirmFieldName = 'confirm_chat_reply_send_' . $messageId;
$confirmed = isset($_POST[$confirmFieldName]) && $_POST[$confirmFieldName] === '1';
$errorFields = adminReplyValidationErrorFields($subject, $replyMessage, $confirmFieldName, $confirmed);
$history = chatEmailHistory($subject, $replyMessage);
$errorFields = array_values(array_unique(array_merge($errorFields, array_keys(inboxReplyErrors($subject, $history)))));
if ($errorFields !== []) {
    adminReplyFlashStore('chat', $messageId, $subject, $replyMessage, $errorFields);
    $errorCode = in_array('reply_subject', $errorFields, true) || in_array('reply_message', $errorFields, true)
        ? 'invalid'
        : 'confirm_required';
    header('Location: ' . appendUrlQuery($redirect, ['reply' => $errorCode]));
    exit;
}

$selection = chatThreadSelection([$messageId], [$messageId => $_POST['thread_revision'] ?? null]);
$pdo = db_connect();
$result = 'conflict';
$sent = false;
try {
    $pdo->beginTransaction();
    $thread = lockChatThreads($pdo, $selection)[$messageId] ?? null;
    if ($thread) {
        $recipient = trim((string)$thread['email']);
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            $pdo->prepare("UPDATE cms_chat SET replied_at = NOW(), replied_by_user_id = ?, replied_subject = ?,
                    replied_to_email = ?, replied_body = ?, updated_at = NOW(), thread_revision = thread_revision + 1
                WHERE id = ?")->execute([currentUserId(), $subject, $recipient, $replyMessage, $messageId]);
            chatHistoryCreate($pdo, $messageId, currentUserId(), 'reply', $history);
            $sent = sendChatReply($recipient, (string)$thread['name'], $subject, $replyMessage);
            $result = $sent ? 'sent' : 'failed';
        } else {
            $result = 'missing';
        }
    }
    if ($sent) {
        $pdo->commit();
        logAction('chat_reply', 'id=' . $messageId);
    } else {
        $pdo->rollBack();
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $result = $sent ? 'uncertain' : 'failed';
    koraLog('warning', 'chat reply failed', ['id' => $messageId, 'code' => $e->getCode(), 'result' => $result]);
}

if ($result !== 'sent') {
    adminReplyFlashStore('chat', $messageId, $subject, $replyMessage);
}
header('Location: ' . appendUrlQuery($redirect, ['reply' => $result]));
exit;
