<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();

if (!isModuleEnabled('chat')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

header('Cache-Control: private, no-store, max-age=0');
$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');
$errors = [];
$contactDefaults = currentUserContactDefaults($pdo);
$isPostRequest = $_SERVER['REQUEST_METHOD'] === 'POST';
$successState = '';
$successReference = '';
$receipt = is_string($_GET['odeslano'] ?? null) ? $_GET['odeslano'] : '';
if (!$isPostRequest && isset($_SESSION['chat_receipts'][$receipt])) {
    $result = $_SESSION['chat_receipts'][$receipt];
    if ($result['expires'] >= time()) {
        $successState = 'support';
        $successReference = $result['reference'];
    }
} elseif (!$isPostRequest && ($_GET['ok'] ?? '') === 'pending' && ($_SESSION['chat_pending_until'] ?? 0) >= time()) {
    $successState = 'pending';
    unset($_SESSION['chat_pending_until']);
}
$searchQuery = chatSearchQuery($_GET['q'] ?? null);
$sortOrder = normalizeChatSort(is_string($_GET['razeni'] ?? null) ? $_GET['razeni'] : '');
$topicSlug = is_string($_GET['topic_slug'] ?? null) ? chatTopicSlug($_GET['topic_slug']) : '';
$topics = chatTopics($pdo, true);
$activeTopic = null;
if ($topicSlug !== '') {
    $activeTopic = chatTopicBySlug($pdo, $topicSlug, true);
    if ($activeTopic === null) {
        renderPublicNotFoundPage([
            'title' => 'Téma chatu nenalezeno',
            'meta' => [
                'url' => BASE_URL . '/chat/tema/' . rawurlencode($topicSlug),
            ],
            'body_class' => 'page-chat-not-found',
        ]);
    }
}

if ($isPostRequest) {
    rateLimit('chat', 5, 120);

    if (honeypotTriggered()) {
        header('Location: ' . BASE_URL . '/chat/index.php');
        exit;
    }

    verifyCsrf();

    if (!captchaVerify('chat')) {
        $errors['captcha'] = 'Nesprávná odpověď na ověřovací příklad.';
    }

    $field = static fn (string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
    $name = $field('name');
    $email = $field('email');
    $message = $field('message');
    $conversationType = array_key_exists('conversation_type', $_POST) ? $field('conversation_type') : 'public';
    if (!isset(chatConversationTypeDefinitions()[$conversationType])) {
        $errors['type'] = 'Zvolte veřejnou zprávu nebo soukromý dotaz.';
    }
    $topicId = inputInt('post', 'topic_id');
    $selectedTopic = $topicId !== null ? chatTopicById($pdo, $topicId, true) : null;

    if ($name === '') {
        $errors['name'] = 'Jméno je povinný údaj.';
    } elseif (mb_strlen($name) > 100) {
        $errors['name'] = 'Zkraťte jméno na nejvýše 100 znaků.';
    }
    if ($message === '') {
        $errors['message'] = 'Zpráva je povinný údaj.';
    } elseif (strlen($message) > 65535) {
        $errors['message'] = 'Zpráva je příliš dlouhá. Zkraťte ji prosím.';
    }
    if (!is_string($_POST['email'] ?? '') || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
        $errors['email'] = 'Neplatná e-mailová adresa.';
    }
    if ($conversationType === 'support' && ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
        $errors['email'] = 'U soukromého dotazu zadejte platnou e-mailovou adresu pro odpověď.';
    }
    if (($_POST['topic_id'] ?? '') !== '' && $selectedTopic === null) {
        $errors['topic'] = 'Vybrané téma chatu není dostupné.';
    }
    if ($message !== '' && chatMessageContainsUrl($message)) {
        $errors['message'] = 'Do textu zprávy nevkládejte webové adresy ani odkazy.';
    }

    if (empty($errors)) {
        $submission = null;
        try {
            $topicLabel = is_array($selectedTopic) ? (string)($selectedTopic['name'] ?? '') : '';
            $submission = chatCreateSubmission(
                $pdo,
                is_array($selectedTopic) ? (int)$selectedTopic['id'] : null,
                $topicLabel,
                $conversationType,
                $name,
                $email,
                $message
            );
        } catch (DomainException $e) {
            $errors['topic'] = 'Vybrané téma chatu není dostupné.';
        } catch (\Throwable $e) {
            koraLog('warning', 'chat submission insert failed', ['exception' => $e]);
            $errors[] = 'Zprávu se nepodařilo uložit. Zkuste to prosím později.';
        }
        if ($submission !== null) {
            // Notification failure must not turn a committed message into a retry prompt.
            try {
                notifyChatMessage($name, $message);
            } catch (\Throwable $e) {
                koraLog('warning', 'chat notification failed', ['exception' => $e]);
            }
            $targetPath = $activeTopic !== null ? chatTopicPath($activeTopic) : BASE_URL . '/chat/index.php';
            if ($conversationType === 'support') {
                // A receipt only resolves within this session, even when two tabs submit at once.
                $receipt = bin2hex(random_bytes(16));
                $_SESSION['chat_receipts'][$receipt] = [
                    'expires' => time() + 600,
                    'reference' => $submission['reference_code'],
                ];
                $_SESSION['chat_receipts'] = array_slice($_SESSION['chat_receipts'], -5, null, true);
                header('Location: ' . BASE_URL . '/chat/index.php?odeslano=' . $receipt . '#chat-title', true, 303);
                exit;
            }
            $_SESSION['chat_pending_until'] = time() + 600;
            $targetQuery = ['ok' => 'pending'];
            header('Location: ' . appendUrlQuery($targetPath, $targetQuery));
            exit;
        }
    }
}

$whereSql = "WHERE c.conversation_type = 'public' AND c.public_visibility = 'approved'";
$queryParams = [];
if ($activeTopic !== null) {
    $whereSql .= ' AND c.topic_id = ?';
    $queryParams[] = (int)$activeTopic['id'];
}
if ($searchQuery !== '') {
    $whereSql .= " AND (c.name LIKE ? OR c.message LIKE ?)";
    $searchNeedle = '%' . $searchQuery . '%';
    $queryParams[] = $searchNeedle;
    $queryParams[] = $searchNeedle;
}

$pagination = paginate(
    $pdo,
    "SELECT COUNT(*) FROM cms_chat c {$whereSql}",
    $queryParams,
    chatPublicMessagesPerPage()
);
$orderSql = $sortOrder === 'oldest'
    ? "(c.is_pinned = 1 AND (c.pinned_until IS NULL OR c.pinned_until >= NOW())) DESC, c.created_at ASC, c.id ASC"
    : "(c.is_pinned = 1 AND (c.pinned_until IS NULL OR c.pinned_until >= NOW())) DESC, c.created_at DESC, c.id DESC";
$messagesStmt = $pdo->prepare(
    "SELECT c.id, c.name, c.message, c.created_at, c.topic_id, c.topic_label, c.is_pinned, c.pinned_until,
            t.slug AS topic_slug, t.name AS topic_name,
            (SELECT COUNT(*) FROM cms_chat_replies r WHERE r.chat_id = c.id AND r.status = 'approved') AS reply_count
     FROM cms_chat c
     LEFT JOIN cms_chat_topics t ON t.id = c.topic_id AND t.is_active = 1
     {$whereSql}
     ORDER BY {$orderSql}
     LIMIT ? OFFSET ?"
);
$messagesStmt->execute(array_merge(
    $queryParams,
    [$pagination['perPage'], $pagination['offset']]
));
$messages = $messagesStmt->fetchAll();
[$captchaExpr, $captchaId] = captchaGenerate('chat');

$pagerParams = chatListingParams($searchQuery, $sortOrder);
$threadParams = chatListingParams($searchQuery, $sortOrder, $pagination['page']);
if ($activeTopic !== null) {
    $threadParams['z'] = 'tema';
}
$baseListingPath = $activeTopic !== null ? chatTopicPath($activeTopic) : BASE_URL . '/chat/index.php';
$pagerBaseUrl = $baseListingPath . '?' . ($pagerParams !== [] ? http_build_query($pagerParams) . '&' : '');
$pageHeading = $activeTopic !== null ? 'Chat: ' . (string)$activeTopic['name'] : 'Chat';
$pageDescription = $activeTopic !== null && trim((string)($activeTopic['description'] ?? '')) !== ''
    ? normalizePlainText((string)$activeTopic['description'])
    : 'Moderovaný veřejný chat webu ' . $siteName . '.';

renderPublicPage([
    'title' => $pageHeading . ' – ' . $siteName,
    'meta' => [
        'title' => $pageHeading . ' – ' . $siteName,
        'description' => $pageDescription,
        'url' => $baseListingPath,
    ],
    'view' => 'modules/chat',
    'view_data' => [
        'messages' => $messages,
        'errors' => $errors,
        'successState' => $successState,
        'successReference' => $successReference,
        'captchaId' => $captchaId,
        'captchaExpr' => $captchaExpr,
        'searchQuery' => $searchQuery,
        'sortOrder' => $sortOrder,
        'topics' => $topics,
        'activeTopic' => $activeTopic,
        'pagination' => $pagination,
        'pagerBaseUrl' => $pagerBaseUrl,
        'baseListingPath' => $baseListingPath,
        'threadParams' => $threadParams,
        'formData' => [
            'name' => $isPostRequest ? $name : $contactDefaults['name'],
            'email' => $isPostRequest ? $email : $contactDefaults['email'],
            'message' => $message ?? '',
            'conversation_type' => $conversationType ?? 'public',
            'topic_id' => $isPostRequest ? $field('topic_id') : (string)($activeTopic['id'] ?? ''),
        ],
    ],
    'current_nav' => 'chat',
    'body_class' => 'page-chat',
    'page_kind' => 'listing',
    'admin_edit_url' => BASE_URL . '/admin/chat.php',
]);
