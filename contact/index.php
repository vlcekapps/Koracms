<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();

if (!isModuleEnabled('contact')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$pdo       = db_connect();
$siteName  = getSetting('site_name', 'Kora CMS');
$destEmail = getSetting('contact_email', '');
$topics = contactTopics($pdo, true);
$topicRequired = $topics !== [];
$contactDefaults = currentUserContactDefaults($pdo);
$isPostRequest = $_SERVER['REQUEST_METHOD'] === 'POST';

$errors        = [];
$fieldErrors   = [];
$success       = false;
$referenceCode = '';
$postedText = static fn (string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
$senderName = $isPostRequest ? $postedText('sender_name') : $contactDefaults['name'];
$from = $isPostRequest ? $postedText('from') : $contactDefaults['email'];
$subject = $postedText('subject');
$message = $postedText('message');

if ($isPostRequest) {
    rateLimit('contact', 3, 120);

    if (honeypotTriggered()) {
        $success = true;
    } else {
        verifyCsrf();

        $topicId    = inputInt('post', 'topic_id');
        $topic      = $topicId !== null ? contactTopicById($pdo, $topicId, true) : null;

        if (!is_string($_POST['sender_name'] ?? '') || mb_strlen($senderName) > 255 || preg_match('/[\r\n]/', $senderName)) {
            $fieldErrors['sender_name'] = 'Zadejte jméno na jednom řádku, nejvýše 255 znaků.';
        }
        if ($from === '' || strlen($from) > 255 || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $fieldErrors['from'] = 'Zadejte platnou e-mailovou adresu odesílatele.';
        }
        if ($topicRequired && $topic === null) {
            $fieldErrors['topic_id'] = 'Vyberte téma dotazu.';
        }
        if ($subject === '') {
            $fieldErrors['subject'] = 'Předmět je povinný.';
        } elseif (mb_strlen($subject) > 255 || preg_match('/[\r\n]/', $subject)) {
            $fieldErrors['subject'] = 'Zadejte předmět na jednom řádku, nejvýše 255 znaků.';
        }
        if ($message === '') {
            $fieldErrors['message'] = 'Zpráva je povinná.';
        } elseif (strlen($message) > 65535) {
            $fieldErrors['message'] = 'Zpráva je příliš dlouhá. Zkraťte ji nebo rozdělte do více zpráv.';
        }
        if (!captchaVerify('contact')) {
            $fieldErrors['captcha'] = publicCaptchaErrorMessage();
        }
        $errors = $fieldErrors;

        if (empty($errors)) {
            $referenceCode = uniqueContactReferenceCode($pdo);
            $topicLabel = is_array($topic) ? (string)($topic['name'] ?? '') : '';
            try {
                $pdo->prepare(
                    "INSERT INTO cms_contact
                     (sender_name, sender_email, topic_id, topic_label, reference_code, subject, message, is_read, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 0, 'new')"
                )->execute([
                    $senderName,
                    $from,
                    is_array($topic) ? (int)$topic['id'] : null,
                    $topicLabel,
                    $referenceCode,
                    $subject,
                    $message,
                ]);
            } catch (\PDOException $e) {
                koraLog('warning', 'contact submission insert failed', ['exception' => $e]);
                $errors[] = 'Zprávu se nepodařilo uložit. Zkuste to prosím později.';
            }

            if (empty($errors)) {
                $mailSent = true;
                $recipientEmail = contactNotificationRecipient($destEmail, $topic);
                if ($recipientEmail !== '') {
                    $senderLine = $senderName !== '' ? "{$senderName} <{$from}>" : $from;
                    $topicLine = $topicLabel !== '' ? $topicLabel : 'Bez tématu';
                    $mailBody = "Zpráva z kontaktního formuláře.\n\n"
                        . "Referenční kód: {$referenceCode}\n"
                        . "Od: {$senderLine}\n"
                        . "Téma: {$topicLine}\n"
                        . "Předmět: {$subject}\n\n"
                        . $message;
                    $mailSubject = 'Kontakt: ' . $subject . ' – ' . $siteName;
                    $mailSent = sendMail($recipientEmail, $mailSubject, $mailBody, [
                        'reply_to' => $from,
                    ]);
                }

                $success = true;
                if (!$mailSent) {
                    $errors[] = 'Zpráva byla uložena, ale e-mailové oznámení se nepodařilo odeslat.';
                }
            }
        }
    }
}

[$captchaExpr, $captchaId] = captchaGenerate('contact', !$success);

renderPublicPage([
    'title' => 'Kontakt – ' . $siteName,
    'meta' => [
        'title' => 'Kontakt – ' . $siteName,
        'url' => BASE_URL . '/contact/index.php',
    ],
    'view' => 'modules/contact',
    'view_data' => [
        'success' => $success,
        'errors' => $errors,
        'fieldErrors' => $fieldErrors,
        'referenceCode' => $referenceCode,
        'topics' => $topics,
        'topicRequired' => $topicRequired,
        'captchaId' => $captchaId,
        'captchaExpr' => $captchaExpr,
        'formData' => [
            'sender_name' => $senderName,
            'from' => $from,
            'topic_id' => $postedText('topic_id'),
            'subject' => $subject,
            'message' => $message,
        ],
    ],
    'current_nav' => 'contact',
    'body_class' => 'page-contact',
    'page_kind' => 'form',
    'admin_edit_url' => BASE_URL . '/admin/contact.php',
]);
