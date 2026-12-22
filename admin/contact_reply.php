<?php

require_once __DIR__ . '/../db.php';
requireCapability('messages_manage', 'Přístup odepřen. Pro odpověď na kontaktní zprávu nemáte potřebné oprávnění.');
requireModuleEnabled('contact');
requireHttpMethods(['POST']);
verifyCsrf();

$messageId = inputInt('post', 'id');
$postedText = static fn (string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
$redirect = internalRedirectTarget($postedText('redirect'), BASE_URL . '/admin/contact.php');
if ($messageId === null) {
    header('Location: ' . $redirect);
    exit;
}

$subject = $postedText('subject');
$replyMessage = $postedText('message');
$confirmFieldName = 'confirm_contact_reply_send_' . $messageId;
$confirmed = isset($_POST[$confirmFieldName]) && $_POST[$confirmFieldName] === '1';
$errorFields = adminReplyValidationErrorFields($subject, $replyMessage, $confirmFieldName, $confirmed);
$errorFields = array_values(array_unique(array_merge($errorFields, array_keys(contactReplyErrors($subject, $replyMessage)))));
if ($errorFields !== []) {
    adminReplyFlashStore('contact', $messageId, $subject, $replyMessage, $errorFields);
    $errorCode = in_array('reply_subject', $errorFields, true) || in_array('reply_message', $errorFields, true)
        ? 'invalid'
        : 'confirm_required';
    header('Location: ' . appendUrlQuery($redirect, ['reply' => $errorCode]));
    exit;
}

$revision = inputInt('post', 'inbox_revision');
$pdo = db_connect();
$result = 'conflict';
$sent = false;
try {
    // Reserve this revision before SMTP; only the winner may send. Failure restores the previous reply.
    $pdo->beginTransaction();
    $reserve = $pdo->prepare(
        "UPDATE cms_contact SET replied_at = NOW(), replied_by_user_id = ?, reply_subject = ?, reply_body = ?,
                status = 'handled', is_read = 1, inbox_revision = inbox_revision + 1
         WHERE id = ? AND inbox_revision = ?"
    );
    $reserve->execute([currentUserId(), $subject, $replyMessage, $messageId, $revision]);
    if ($reserve->rowCount() === 1) {
        $stmt = $pdo->prepare('SELECT sender_email, sender_name, reference_code FROM cms_contact WHERE id = ?');
        $stmt->execute([$messageId]);
        $message = $stmt->fetch();
        $recipient = trim((string)($message['sender_email'] ?? ''));
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            $sent = sendContactReply($recipient, (string)$message['sender_name'], (string)$message['reference_code'], $subject, $replyMessage);
            $result = $sent ? 'sent' : 'failed';
        } else {
            $result = 'missing';
        }
    }
    if ($sent) {
        $pdo->commit();
        logAction('contact_reply', 'id=' . $messageId);
    } else {
        $pdo->rollBack();
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $result = $sent ? 'uncertain' : 'failed';
    koraLog('warning', 'contact reply failed', ['id' => $messageId, 'code' => $e->getCode(), 'result' => $result]);
}

if ($result !== 'sent') {
    adminReplyFlashStore('contact', $messageId, $subject, $replyMessage);
}
header('Location: ' . appendUrlQuery($redirect, ['reply' => $result]));
exit;
