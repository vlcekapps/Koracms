<?php

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../lib/mail.php';
requireCapability('content_manage_shared', 'Přístup odepřen.');
requireModuleEnabled('forms');
requireHttpMethods(['POST']);
verifyCsrf();

$submissionId = inputInt('post', 'id');
$redirect = internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? $_POST['redirect'] : '', BASE_URL . '/admin/forms.php');

if ($submissionId === null) {
    header('Location: ' . appendUrlQuery($redirect, ['reply' => 'missing']));
    exit;
}

$subject = is_string($_POST['subject'] ?? null) ? trim($_POST['subject']) : '';
$message = is_string($_POST['message'] ?? null) ? trim($_POST['message']) : '';
$confirmFieldName = 'confirm_form_submission_reply_send_' . $submissionId;
$confirmed = isset($_POST[$confirmFieldName]) && $_POST[$confirmFieldName] === '1';
$errorFields = adminReplyValidationErrorFields($subject, $message, $confirmFieldName, $confirmed);
$errorFields = array_unique(array_merge($errorFields, array_keys(inboxReplyErrors($subject, $message))));
if ($errorFields !== []) {
    adminReplyFlashStore('form_submission', $submissionId, $subject, $message, $errorFields);
    $errorCode = in_array('reply_subject', $errorFields, true) || in_array('reply_message', $errorFields, true)
        ? 'invalid'
        : 'confirm_required';
    header('Location: ' . appendUrlQuery($redirect, ['reply' => $errorCode]));
    exit;
}

$formId = inputInt('post', 'form_id');
$selection = formInboxSelection([$submissionId], [$submissionId => $_POST['reply_review'] ?? null]);
$pdo = db_connect();
$deliveryStarted = false;
try {
    $pdo->beginTransaction();
    $inbox = lockFormInbox($pdo, (int)$formId, $selection, true);
    if ($inbox === null) {
        $pdo->rollBack();
        adminReplyFlashStore('form_submission', $submissionId, $subject, $message);
        header('Location: ' . appendUrlQuery($redirect, ['reply' => 'conflict']));
        exit;
    }
    $recipient = $inbox['recipient'];
    formSubmissionHistoryCreate(
        $pdo,
        $submissionId,
        currentUserId(),
        'reply',
        'Odeslána odpověď odesílateli „' . $recipient . '“ s předmětem „' . $subject . '“.'
    );
    $deliveryStarted = true;
    if (!sendFormSubmissionReply($recipient, $subject, $message)) {
        $deliveryStarted = false;
        throw new RuntimeException('Mail delivery failed');
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    adminReplyFlashStore('form_submission', $submissionId, $subject, $message);
    header('Location: ' . appendUrlQuery($redirect, ['reply' => $deliveryStarted ? 'uncertain' : 'failed']));
    exit;
}
logAction('form_submission_reply', 'id=' . $submissionId);
formInboxNotify($inbox['form'], 'reply_sent', $inbox['rows'][$submissionId], $inbox['fields'], [
    'recipient' => $recipient, 'subject' => $subject, 'message' => $message,
]);
header('Location: ' . appendUrlQuery($redirect, ['reply' => 'sent']));
exit;
