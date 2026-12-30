<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();

if (!isModuleEnabled('contact')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

requireHttpMethods(['GET', 'HEAD', 'POST']);
header('Cache-Control: private, no-store, max-age=0');
$pdo       = db_connect();
$siteName  = getSetting('site_name', 'Kora CMS');
$destEmail = getSetting('contact_email', '');
$isPostRequest = $_SERVER['REQUEST_METHOD'] === 'POST';

$errors        = [];
$fieldErrors   = [];
$success       = false;
$referenceCode = '';
$receiptRequested = !$isPostRequest && array_key_exists('odeslano', $_GET);
if ($receiptRequested) {
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex');
    $receipt = is_string($_GET['odeslano']) ? $_GET['odeslano'] : '';
    $result = $_SESSION['contact_receipts'][$receipt] ?? null;
    if ($result !== null && $result['expires'] >= time()) {
        $success = true;
        $referenceCode = $result['reference'];
        $errors = $result['warnings'];
    }
}

$routeKey = static fn (?array $row): string => hash('sha256', serialize([
    (string)($row['name'] ?? ''), (string)($row['description'] ?? ''), contactNotificationRecipient($destEmail, $row),
]));
$topics = $receiptRequested ? [] : loadContactTopics($pdo, true);
$topicRequired = !empty($topics);
$contactDefaults = ['name' => '', 'email' => ''];
if (!$isPostRequest && !$receiptRequested && $topics !== null) {
    $contactDefaults = currentUserContactDefaults($pdo);
}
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

        $topicId = inputInt('post', 'topic_id');
        $challenge = $postedText('captcha_id');
        $routes = $_SESSION['captcha_challenges'][$challenge]['contact_routes'] ?? [];
        $topic = $topics !== null && $topicId !== null ? (array_column($topics, null, 'id')[$topicId] ?? null) : null;
        $topicError = $topics === null ? '' : contactTopicSelectionError($topics, $topicId, array_key_exists('topic_id', $_POST));
        $changedTopic = 'Výběr tématu už neplatí. Zkontrolujte aktuální nabídku a vyberte téma znovu.';
        if ($topics !== null && $topicError === '' && ($routes[$topicId ?? 0] ?? null) !== $routeKey($topic)) {
            $topicError = $topicRequired
                ? $changedTopic
                : 'Původní nabídku už nelze použít. Zkontrolujte zprávu před odesláním bez tématu.';
        }

        if (!is_string($_POST['sender_name'] ?? '') || mb_strlen($senderName) > 255 || preg_match('/[\r\n]/', $senderName)) {
            $fieldErrors['sender_name'] = 'Zadejte jméno na jednom řádku, nejvýše 255 znaků.';
        }
        if ($from === '' || strlen($from) > 255 || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $fieldErrors['from'] = 'Zadejte platnou e-mailovou adresu odesílatele.';
        }
        if ($topicRequired && $topicError !== '') {
            $fieldErrors['topic_id'] = $topicError;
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
        if (!captchaVerify('contact') && $topics !== null) {
            $fieldErrors['captcha'] = publicCaptchaErrorMessage();
        }
        $errors = $fieldErrors;
        if (!$topicRequired && $topicError !== '') {
            $errors[] = $topicError;
        }

        if (empty($errors) && $topics !== null) {
            $topicLabel = '';
            try {
                $pdo->beginTransaction();
                // Lock the selection, or check that no topic has become mandatory.
                $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
                $current = $pdo->prepare(
                    'SELECT id, name, description, recipient_email FROM cms_contact_topics WHERE is_active = 1'
                    . ($topicId === null ? ' LIMIT 1' : ' AND id = ?') . $lock
                );
                $current->execute($topicId === null ? [] : [$topicId]);
                $topic = $current->fetch(PDO::FETCH_ASSOC) ?: null;
                if (($topicId === null) !== ($topic === null) || $routeKey($topic) !== $routes[$topicId ?? 0]) {
                    $pdo->rollBack();
                    $topics = loadContactTopics($pdo, true);
                    $topicRequired = !empty($topics);
                    if ($topicRequired) {
                        $fieldErrors['topic_id'] = contactTopicSelectionError($topics, $topicId, true) ?: $changedTopic;
                        $errors = $fieldErrors;
                    } elseif ($topics !== null) {
                        $errors[] = contactTopicSelectionError([], $topicId, true);
                    }
                } else {
                    $referenceCode = uniqueContactReferenceCode($pdo);
                    $topicLabel = (string)($topic['name'] ?? '');
                    $pdo->prepare(
                        "INSERT INTO cms_contact
                         (sender_name, sender_email, topic_id, topic_label, reference_code, subject, message, is_read, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, 0, 'new')"
                    )->execute([$senderName, $from, $topicId, $topicLabel, $referenceCode, $subject, $message]);
                    $pdo->commit();
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $referenceCode = '';
                koraLog('warning', 'contact submission insert failed', ['code' => $e->getCode()]);
                $errors[] = 'Zprávu se nepodařilo uložit. Zkuste to prosím později.';
            }

            if ($referenceCode !== '') {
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
                    try {
                        $mailSent = sendMail($recipientEmail, $mailSubject, $mailBody, [
                            'reply_to' => $from,
                        ]);
                    } catch (Throwable $e) {
                        $mailSent = false;
                        koraLog('warning', 'contact notification failed', ['code' => $e->getCode()]);
                    }
                }

                $success = true;
                if (!$mailSent) {
                    $errors[] = 'Zpráva byla uložena, ale e-mailové oznámení se nepodařilo odeslat.';
                }
            }
        }
    }
}

if ($isPostRequest && $success) {
    // Keep references out of URLs and separate confirmations opened in multiple tabs.
    $receipt = bin2hex(random_bytes(16));
    $_SESSION['contact_receipts'][$receipt] = [
        'expires' => time() + 600,
        'reference' => $referenceCode,
        'warnings' => $errors,
    ];
    $_SESSION['contact_receipts'] = array_slice($_SESSION['contact_receipts'], -5, null, true);
    header('Location: ' . BASE_URL . '/contact/index.php?odeslano=' . $receipt . '#contact-title', true, 303);
    exit;
}

if ($topics === null) {
    http_response_code(503);
    $errors[] = 'Nabídku témat se nepodařilo načíst. Zkuste to prosím později.';
}
[$captchaExpr, $captchaId] = captchaGenerate('contact', !$receiptRequested && $topics !== null);
if ($captchaId !== '' && $topics !== null) {
    // The per-tab challenge bounds the lifetime of the routing snapshot. Never expose addresses in HTML.
    $routes = [];
    foreach ($topics as $row) {
        $routes[(int)$row['id']] = $routeKey($row);
    }
    $_SESSION['captcha_challenges'][$captchaId]['contact_routes'] = $routes ?: [0 => $routeKey(null)];
}

$contactTitle = $success ? 'Potvrzení zprávy' : ($receiptRequested ? 'Potvrzení není dostupné' : 'Kontakt');
renderPublicPage([
    'title' => $contactTitle . ' – ' . $siteName,
    'meta' => [
        'title' => $contactTitle . ' – ' . $siteName,
        'url' => BASE_URL . '/contact/index.php',
    ],
    'view' => 'modules/contact',
    'view_data' => [
        'success' => $success,
        'receiptUnavailable' => $receiptRequested && !$success,
        'topicsUnavailable' => $topics === null,
        'hasDraft' => $isPostRequest,
        'errors' => $errors,
        'fieldErrors' => $fieldErrors,
        'referenceCode' => $referenceCode,
        'topics' => array_map(static fn (array $row): array => [
            'id' => (int)$row['id'], 'name' => $row['name'], 'description' => $row['description'],
        ], $topics ?? []),
        'topicRequired' => $topicRequired,
        'captchaId' => $captchaId,
        'captchaExpr' => $captchaExpr,
        'formData' => [
            'sender_name' => $senderName,
            'from' => $from,
            'topic_id' => isset($fieldErrors['topic_id']) ? '' : $postedText('topic_id'),
            'subject' => $subject,
            'message' => $message,
        ],
    ],
    'current_nav' => 'contact',
    'body_class' => 'page-contact',
    'page_kind' => 'form',
    'admin_edit_url' => BASE_URL . '/admin/contact.php',
]);
