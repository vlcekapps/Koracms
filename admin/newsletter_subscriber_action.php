<?php

require_once __DIR__ . '/../db.php';
requireCapability('newsletter_manage', 'Přístup odepřen. Pro správu odběratelů newsletteru nemáte potřebné oprávnění.');
requireModuleEnabled('newsletter');
requireHttpMethods(['POST']);
verifyCsrf();

$redirect = internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? $_POST['redirect'] : '', BASE_URL . '/admin/newsletter.php');
$subscriberId = inputInt('post', 'id');
$action = $_POST['action'] ?? '';
$errorRedirect = internalRedirectTarget(is_string($_POST['error_redirect'] ?? null) ? $_POST['error_redirect'] : '', $redirect);
unset($_SESSION['newsletter_subscriber_result']);

if ($subscriberId === null || !in_array($action, ['confirm', 'resend', 'delete'], true)) {
    header('Location: ' . appendUrlQuery($errorRedirect, ['error' => 'selection_changed']));
    exit;
}
$confirmFieldName = 'confirm_newsletter_subscriber_delete_' . $subscriberId;
if ($action === 'delete' && ($_POST[$confirmFieldName] ?? null) !== '1') {
    header('Location: ' . appendUrlQuery($errorRedirect, [
        'error' => 'subscriber_delete_confirm_required', 'delete_error_id' => (string)$subscriberId,
    ]));
    exit;
}
if ($action === 'confirm' && ($_POST['confirm_newsletter_activation'] ?? null) !== '1') {
    header('Location: ' . appendUrlQuery($errorRedirect, ['error' => 'activation_required']));
    exit;
}

$pdo = db_connect();
$selection = reviewedInboxSelection([$_POST['id']], [$subscriberId => $_POST['subscriber_review'] ?? null], 1);
$rows = newsletterApplySelection($pdo, $selection, $action);
if (!$rows) {
    header('Location: ' . appendUrlQuery($errorRedirect, ['error' => 'selection_changed']));
    exit;
}

if ($action === 'resend') {
    $subscriber = $rows[0];
    if (!newsletterSubscriberUnchanged($pdo, $subscriber)) {
        header('Location: ' . appendUrlQuery($errorRedirect, ['error' => 'selection_changed']));
        exit;
    }
    $token = (string)$subscriber['token'];
    try {
        $mailSent = sendNewsletterSubscriptionConfirmation((string)$subscriber['email'], $token);
    } catch (Throwable $e) {
        $mailSent = false;
    }
    logAction('newsletter_subscriber_resend', 'id=' . $subscriberId . ' ok=' . ($mailSent ? '1' : '0'));
    if (!$mailSent) {
        header('Location: ' . appendUrlQuery($errorRedirect, ['error' => 'resend_failed']));
        exit;
    }
    $result = ['ok' => 'resent'];
} elseif ($action === 'confirm') {
    logAction('newsletter_subscriber_confirm', 'id=' . $subscriberId);
    $result = ['ok' => 'confirmed'];
} else {
    logAction('newsletter_subscriber_delete', 'id=' . $subscriberId);
    $result = ['ok' => 'deleted'];
}
$_SESSION['newsletter_subscriber_result'] = ['target' => $redirect, 'result' => $result];
header('Location: ' . appendUrlQuery($redirect, $result));
exit;
