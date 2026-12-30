<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();

if (!isModuleEnabled('chat')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$messageId = inputInt('get', 'id');
if ($messageId === null) {
    renderPublicNotFoundPage(['title' => 'Zpráva v chatu nenalezena', 'body_class' => 'page-chat-not-found']);
    exit;
}

header('Cache-Control: private, no-store, max-age=0');
$pdo = db_connect();
$stmt = $pdo->prepare(
    "SELECT c.id, c.name, c.message, c.created_at, c.topic_id, c.topic_label, c.is_pinned, c.pinned_until,
            t.name AS topic_name, t.slug AS topic_slug
     FROM cms_chat c
     LEFT JOIN cms_chat_topics t ON t.id = c.topic_id AND t.is_active = 1
     WHERE c.id = ?
       AND c.conversation_type = 'public'
       AND c.public_visibility = 'approved'
       AND LENGTH(c.reference_code) = 0
     LIMIT 1"
);
$stmt->execute([$messageId]);
$message = $stmt->fetch() ?: null;

$isPostRequest = $_SERVER['REQUEST_METHOD'] === 'POST';
$threadAvailable = $message !== null;
// Jen formulář dříve otevřený v této relaci pro toto vlákno může nabídnout vlastní koncept.
$challengeId = $_POST['captcha_id'] ?? null;
$hasReplyForm = is_string($challengeId)
    && ($_SESSION['captcha_challenges'][$challengeId]['scope'] ?? null) === 'chat-reply:' . $messageId;
if (!$threadAvailable && (!$isPostRequest || !$hasReplyForm || !csrfTokenMatchesSession($_POST['csrf_token'] ?? null)
    || !is_string($_POST['message'] ?? null) || trim($_POST['message']) === '')) {
    renderPublicNotFoundPage([
        'title' => 'Zpráva v chatu nenalezena',
        'meta' => [
            'url' => BASE_URL . '/chat/zprava/' . $messageId,
        ],
        'body_class' => 'page-chat-not-found',
    ]);
}

$errors = [];
$successState = '';
$listingParams = chatListingParams(
    chatSearchQuery($_GET['q'] ?? null),
    normalizeChatSort(is_string($_GET['razeni'] ?? null) ? $_GET['razeni'] : ''),
    inputInt('get', 'strana') ?? 1
);
$fromTopic = ($_GET['z'] ?? '') === 'tema' && publicRouteSlug($message['topic_slug'] ?? null) !== '';
$replyParams = $listingParams;
if ($fromTopic) {
    $replyParams['z'] = 'tema';
}
$messagePath = chatMessagePath(['id' => $messageId]);
$formUrl = appendUrlQuery($messagePath, $replyParams);
$contactDefaults = currentUserContactDefaults($pdo);
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['reply'] ?? '') === 'pending'
    && ($_SESSION['chat_reply_pending'][$messageId] ?? 0) >= time()) {
    $successState = 'pending';
    unset($_SESSION['chat_reply_pending'][$messageId]);
}
$formData = [
    'name' => $contactDefaults['name'],
    'email' => $contactDefaults['email'],
    'message' => '',
];

if ($isPostRequest) {
    rateLimit('chat_reply', 5, 120);

    if (honeypotTriggered()) {
        header('Location: ' . internalRedirectTarget($formUrl, $messagePath));
        exit;
    }

    verifyCsrf();
    $formData = [];
    foreach (['name', 'email', 'message'] as $field) {
        $formData[$field] = is_string($_POST[$field] ?? null) ? trim($_POST[$field]) : '';
        if (isset($_POST[$field]) && !is_string($_POST[$field])) {
            $errors[$field] = 'Zadejte textovou hodnotu.';
        }
    }

    if ($formData['name'] === '') {
        $errors['name'] = 'Jméno je povinný údaj.';
    } elseif (mb_strlen($formData['name']) > 100) {
        $errors['name'] = 'Zkraťte jméno na nejvýše 100 znaků.';
    }
    if ($formData['email'] !== '' && !filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Neplatná e-mailová adresa.';
    }
    if ($formData['message'] === '') {
        $errors['message'] = 'Odpověď je povinný údaj.';
    } elseif (strlen($formData['message']) > 65535) {
        $errors['message'] = 'Odpověď je příliš dlouhá. Zkraťte ji prosím.';
    } elseif (chatMessageContainsUrl($formData['message'])) {
        $errors['message'] = 'Do textu odpovědi nevkládejte webové adresy ani odkazy.';
    }
    if (!captchaVerify('chat-reply:' . $messageId)) {
        $errors['captcha'] = publicCaptchaErrorMessage();
    }
    if ($threadAvailable && $errors === []) {
        try {
            $replyStored = chatCreatePublicReply(
                $pdo,
                (int)$message['id'],
                $formData['name'],
                $formData['email'],
                $formData['message']
            );
            if ($replyStored) {
                $_SESSION['chat_reply_pending'][$messageId] = time() + 600;
                $_SESSION['chat_reply_pending'] = array_slice($_SESSION['chat_reply_pending'], -5, null, true);
                $target = appendUrlQuery($messagePath, ['reply' => 'pending'] + $replyParams);
                header('Location: ' . internalRedirectTarget($target, $messagePath));
                exit;
            }
            $threadAvailable = false;
        } catch (\Throwable $e) {
            koraLog('warning', 'chat reply insert failed', ['exception' => $e]);
            $errors[] = 'Odpověď se nepodařilo uložit. Rozepsaný obsah zůstal zachovaný; zkuste to prosím později.';
        }
    }
    if (!$threadAvailable) {
        http_response_code(409);
        $message = ['id' => $messageId];
        $errors = ['Na tuto zprávu již nelze odpovědět. Vlákno není dostupné. Rozepsanou odpověď si můžete zkopírovat.'];
    }
}

try {
    $replies = $threadAvailable ? chatPublicReplies($pdo, $messageId) : [];
} catch (PDOException $e) {
    koraLog('warning', 'chat replies fetch failed', ['exception' => $e]);
    $replies = null;
    if (!$isPostRequest && $successState === '') {
        http_response_code(503);
    }
}
[$captchaExpr, $captchaId] = captchaGenerate('chat-reply:' . $messageId, $threadAvailable);
$siteName = getSetting('site_name', 'Kora CMS');
$pageTitle = $threadAvailable ? 'Zpráva od ' . (string)$message['name'] : 'Vlákno chatu již není dostupné';
$backPath = $threadAvailable && $fromTopic
    ? chatTopicPath(['slug' => (string)$message['topic_slug']])
    : BASE_URL . '/chat/index.php';
$backUrl = appendUrlQuery($backPath, $listingParams) . ($threadAvailable ? '#chat-thread-' . $messageId : '');

renderPublicPage([
    'title' => $pageTitle . ' – Chat – ' . $siteName,
    'meta' => [
        'title' => $pageTitle . ' – Chat – ' . $siteName,
        'description' => $threadAvailable ? mb_strimwidth(normalizePlainText((string)$message['message']), 0, 180, '…', 'UTF-8') : $pageTitle,
        'url' => $messagePath,
        'type' => 'article',
    ],
    'view' => 'modules/chat-message',
    'view_data' => [
        'message' => $message,
        'threadAvailable' => $threadAvailable,
        'replies' => $replies,
        'errors' => $errors,
        'successState' => $successState,
        'captchaId' => $captchaId,
        'captchaExpr' => $captchaExpr,
        'formData' => $formData,
        'formUrl' => $formUrl,
        'backUrl' => $backUrl,
    ],
    'current_nav' => 'chat',
    'body_class' => 'page-chat-message',
    'page_kind' => 'detail',
    'admin_edit_url' => $threadAvailable ? BASE_URL . '/admin/chat_message.php?id=' . (int)$message['id'] : '',
]);
