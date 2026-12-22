<?php

require_once __DIR__ . '/../db.php';
requireCapability('newsletter_manage', 'Přístup odepřen. Pro rozesílání newsletteru nemáte potřebné oprávnění.');
requireModuleEnabled('newsletter');
requireHttpMethods(['POST']);
verifyCsrf();

$review = is_string($_POST['newsletter_review'] ?? null) ? $_POST['newsletter_review'] : '';
$expected = $_SESSION['newsletter_reviews'][$review] ?? null;
unset($_SESSION['newsletter_reviews'][$review]);

$subject = is_string($_POST['subject'] ?? null) ? trim($_POST['subject']) : '';
$body = is_string($_POST['body'] ?? null) ? trim($_POST['body']) : '';
$confirmNewsletterSend = isset($_POST['confirm_newsletter_send'])
    && $_POST['confirm_newsletter_send'] === '1';

$_SESSION['newsletter_form_state'] = [
    'subject' => $subject,
    'body' => $body,
];
$_SESSION['newsletter_form_error_fields'] = [];

$contentMissing = $subject === '' || $body === '';
$errorFields = array_values(array_filter([
    $subject === '' || !mb_check_encoding($subject, 'UTF-8') || mb_strlen($subject, 'UTF-8') > 255 || preg_match('/[\r\n\x00]/', $subject) ? 'subject' : null,
    $body === '' || strlen($body) > 65535 || !mb_check_encoding($body, 'UTF-8') ? 'body' : null,
    !$confirmNewsletterSend ? 'confirm_newsletter_send' : null,
]));

if ($errorFields !== []) {
    if ($contentMissing && !$confirmNewsletterSend) {
        $_SESSION['newsletter_form_error'] = 'Newsletter nejde odeslat, dokud nejsou vyplněná povinná pole a potvrzená kontrola rozesílky. U zvýrazněných polí je konkrétní nápověda.';
    } elseif ($contentMissing) {
        $_SESSION['newsletter_form_error'] = 'Newsletter nejde odeslat bez předmětu nebo textu. U zvýrazněných polí je konkrétní nápověda.';
    } elseif (in_array('subject', $errorFields, true) || in_array('body', $errorFields, true)) {
        $_SESSION['newsletter_form_error'] = 'Zkontrolujte formát a délku zvýrazněných polí. Nic se neodeslalo.';
    } else {
        $_SESSION['newsletter_form_error'] = 'Newsletter nejde odeslat bez potvrzení kontroly příjemců a obsahu. U pole Potvrzení odeslání je konkrétní nápověda.';
    }
    $_SESSION['newsletter_form_error_fields'] = $errorFields;
    header('Location: ' . BASE_URL . '/admin/newsletter_form.php');
    exit;
}

$pdo = db_connect();
$subscribers = newsletterConfirmedRecipients($pdo)->fetchAll(PDO::FETCH_ASSOC);
if ($subscribers === [] || !is_string($expected) || !hash_equals($expected, newsletterAudience($subscribers)['hash'])) {
    $_SESSION['newsletter_form_error'] = $subscribers === []
        ? 'Nejsou žádní potvrzení odběratelé. Newsletter nelze odeslat.'
        : 'Seznam příjemců se změnil nebo byla kontrola již použita či vypršela. Tento požadavek nic neodeslal. Zkontrolujte historii a příjemce před dalším odesláním.';
    header('Location: ' . BASE_URL . '/admin/newsletter_form.php');
    exit;
}

// Reserve history before the first irreversible mail transport call.
$pdo->prepare('INSERT INTO cms_newsletters (subject, body, recipient_count, sent_at) VALUES (?, ?, 0, NULL)')
    ->execute([$subject, $body]);
$newsletterId = (int)$pdo->lastInsertId();
$sent = $failed = $skipped = 0;
foreach ($subscribers as $subscriber) {
    if (!newsletterSubscriberUnchanged($pdo, $subscriber)) {
        $skipped++;
        continue;
    }
    $unsubscribeUrl = siteUrl('/unsubscribe.php?token=' . rawurlencode((string)$subscriber['token']));
    $personalBody = $body . "\n\n---\nPro odhlášení otevřete odkaz a na stránce zvolte „Odhlásit odběr novinek“: {$unsubscribeUrl}";
    try {
        $accepted = sendMail((string)$subscriber['email'], $subject, $personalBody);
    } catch (Throwable $e) {
        $accepted = false;
    }
    if ($accepted) {
        $sent++;
    } else {
        $failed++;
    }
}
$pdo->prepare('UPDATE cms_newsletters SET recipient_count = ?, sent_at = NOW() WHERE id = ?')
    ->execute([$sent, $newsletterId]);
logAction('newsletter_send', "id={$newsletterId} sent={$sent} failed={$failed} skipped={$skipped}");
unset($_SESSION['newsletter_form_state'], $_SESSION['newsletter_form_error'], $_SESSION['newsletter_form_error_fields']);
$_SESSION['newsletter_delivery'] = ['id' => $newsletterId, 'sent' => $sent, 'failed' => $failed, 'skipped' => $skipped];

header('Location: ' . BASE_URL . '/admin/newsletter_history.php?id=' . $newsletterId);
exit;
