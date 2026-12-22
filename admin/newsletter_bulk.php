<?php

require_once __DIR__ . '/../db.php';
requireCapability('newsletter_manage', 'Přístup odepřen. Pro správu odběratelů newsletteru nemáte potřebné oprávnění.');
requireModuleEnabled('newsletter');
requireHttpMethods(['POST']);
verifyCsrf();

$redirect = internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? $_POST['redirect'] : '', BASE_URL . '/admin/newsletter.php');
$action = $_POST['action'] ?? '';
$bulkActionConfirmed = isset($_POST['confirm_newsletter_bulk_action'])
    && $_POST['confirm_newsletter_bulk_action'] === '1';

if (!$bulkActionConfirmed) {
    header('Location: ' . appendUrlQuery($redirect, ['error' => 'bulk_confirm_required']));
    exit;
}
if (empty($_POST['ids'])) {
    header('Location: ' . appendUrlQuery($redirect, ['error' => 'bulk_empty']));
    exit;
}

$pdo = db_connect();
$selection = reviewedInboxSelection($_POST['ids'], $_POST['subscriber_review'] ?? null, 25);
$rows = newsletterApplySelection($pdo, $selection, is_string($action) ? $action : '');
if ($rows === null) {
    header('Location: ' . appendUrlQuery($redirect, ['error' => 'selection_changed']));
    exit;
}
if (!$rows) {
    header('Location: ' . appendUrlQuery($redirect, ['ok' => 'bulk_no_change']));
    exit;
}

if ($action === 'resend') {
    $sentCount = $failedCount = 0;
    foreach ($rows as $subscriber) {
        $token = (string)$subscriber['token'];
        if (newsletterSubscriberUnchanged($pdo, $subscriber)
            && sendNewsletterSubscriptionConfirmation((string)$subscriber['email'], $token)) {
            $sentCount++;
        } else {
            $failedCount++;
        }
    }
    logAction('newsletter_subscriber_bulk_resend', 'count=' . count($rows) . ';sent=' . $sentCount . ';failed=' . $failedCount);
    $result = $sentCount ? ['ok' => 'bulk_resent', 'count' => (string)$sentCount] : [];
    if ($failedCount) {
        $result += ['error' => 'bulk_resend_failed', 'failed' => (string)$failedCount];
    }
} else {
    logAction('newsletter_subscriber_bulk_' . $action, 'count=' . count($rows));
    $result = ['ok' => $action === 'confirm' ? 'bulk_confirmed' : 'bulk_deleted', 'count' => (string)count($rows)];
}
header('Location: ' . appendUrlQuery($redirect, $result));
exit;
