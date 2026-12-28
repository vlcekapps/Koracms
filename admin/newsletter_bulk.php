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

unset($_SESSION['newsletter_bulk_review'], $_SESSION['newsletter_subscriber_result']);
if (!in_array($action, ['confirm', 'resend', 'delete'], true)) {
    header('Location: ' . appendUrlQuery($redirect, ['error' => 'selection_changed']));
    exit;
}
if (empty($_POST['ids'])) {
    header('Location: ' . appendUrlQuery($redirect, ['error' => 'bulk_empty']));
    exit;
}

$selection = reviewedInboxSelection($_POST['ids'], $_POST['subscriber_review'] ?? null, 25);
$activationMissing = $action === 'confirm' && ($_POST['confirm_newsletter_bulk_activation'] ?? null) !== '1';
if (!$bulkActionConfirmed || $activationMissing) {
    // Keep only the reviewed identities, never a previous approval.
    $_SESSION['newsletter_bulk_review'] = ['target' => $redirect, 'selection' => $selection];
    $result = !$bulkActionConfirmed ? ['error' => 'bulk_confirm_required'] : ['error' => 'bulk_activation_required'];
    header('Location: ' . appendUrlQuery($redirect, $result));
    exit;
}

$pdo = db_connect();
$rows = newsletterApplySelection($pdo, $selection, $action);
if ($rows === null) {
    header('Location: ' . appendUrlQuery($redirect, ['error' => 'selection_changed']));
    exit;
}
if (!$rows) {
    $result = ['ok' => 'bulk_no_change'];
} elseif ($action === 'resend') {
    $sentCount = $changedCount = 0;
    $failed = [];
    foreach ($rows as $subscriber) {
        if (!newsletterSubscriberUnchanged($pdo, $subscriber)) {
            $changedCount++;
            continue;
        }
        $token = (string)$subscriber['token'];
        try {
            $accepted = sendNewsletterSubscriptionConfirmation((string)$subscriber['email'], $token);
        } catch (Throwable $e) {
            $accepted = false;
        }
        if ($accepted) {
            $sentCount++;
        } else {
            $id = (int)$subscriber['id'];
            $failed[$id] = $selection[$id];
        }
    }
    $failedCount = count($failed);
    logAction('newsletter_subscriber_bulk_resend', 'count=' . count($rows) . ';sent=' . $sentCount . ';failed=' . $failedCount . ';changed=' . $changedCount);
    $result = $sentCount ? ['ok' => 'bulk_resent', 'count' => (string)$sentCount] : [];
    if ($failedCount) {
        $result += ['error' => 'bulk_resend_failed', 'failed' => (string)$failedCount];
        $_SESSION['newsletter_bulk_review'] = ['target' => $redirect, 'selection' => $failed];
    }
    if ($changedCount) {
        $result += ['error' => 'bulk_resend_changed', 'changed' => (string)$changedCount];
    }
} else {
    logAction('newsletter_subscriber_bulk_' . $action, 'count=' . count($rows));
    $result = ['ok' => $action === 'confirm' ? 'bulk_confirmed' : 'bulk_deleted', 'count' => (string)count($rows)];
}
if ($rows && count($rows) < count($selection)) {
    $result['skipped'] = (string)(count($selection) - count($rows));
}
$_SESSION['newsletter_subscriber_result'] = ['target' => $redirect, 'result' => $result];
header('Location: ' . appendUrlQuery($redirect, $result));
exit;
