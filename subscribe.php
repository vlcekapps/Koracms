<?php

require_once __DIR__ . '/db.php';
sendNoStoreNoIndexHeaders();
$method = requireHttpMethods(['GET', 'POST']);
prepareEmailActionPage(BASE_URL . '/subscribe.php');
checkMaintenanceMode();

function newsletterRequestSubscription(PDO $pdo, string $email): string
{
    $token = bin2hex(random_bytes(32));
    $pdo->prepare(
        "INSERT INTO cms_subscribers (email, token, confirmed) VALUES (?, ?, 0)
         ON DUPLICATE KEY UPDATE email = cms_subscribers.email"
    )->execute([$email, $token]);
    $statement = $pdo->prepare('SELECT email, token, confirmed FROM cms_subscribers WHERE email = ?');
    $statement->execute([$email]);
    $subscriber = $statement->fetch();
    if (!is_array($subscriber)) {
        throw new RuntimeException('Registrovanou adresu se nepodařilo načíst.');
    }
    if ((int)$subscriber['confirmed'] === 1) {
        return 'ok';
    }

    // Reuse the persisted token: retries must not invalidate links already sent.
    try {
        return sendNewsletterSubscriptionConfirmation((string)$subscriber['email'], (string)$subscriber['token'])
            ? 'ok' : 'mail_error';
    } catch (\Throwable $e) {
        koraLog('warning', 'newsletter confirmation delivery failed', ['exception_class' => get_class($e)]);
        return 'mail_error';
    }
}

if (!isModuleEnabled('newsletter')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$siteName = getSetting('site_name', 'Kora CMS');
$state    = 'form';
$errors = [];
$errorFields = [];
$email = '';

if ($method === 'POST') {
    rateLimit('subscribe', 3, 300);

    if (honeypotTriggered()) {
        $state = 'ok';
    } elseif (!csrfTokenMatchesSession($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $state = 'error';
        $errors[] = 'Platnost formuláře se nepodařilo ověřit. Zadejte e-mail znovu do nového formuláře níže.';
    } else {
        verifyCsrf();
        $email = is_string($_POST['email'] ?? null) ? trim($_POST['email'], ' ') : '';

        if (strlen($email) > 254 || preg_match('/[\x00-\x1F\x7F]/', $email)) {
            $errors['email'] = 'Zadejte e-mailovou adresu na jednom řádku, nejvýše 254 znaků.';
            $email = '';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Zadejte platnou e-mailovou adresu. Příklad: jmeno@example.cz.';
        }
        if (isset($errors['email'])) {
            $errorFields[] = 'email';
        }
        if (!captchaVerify('newsletter')) {
            $errors['captcha'] = publicCaptchaErrorMessage();
            $errorFields[] = 'captcha';
        }

        if ($errors === []) {
            rateLimitSubject('subscribe_email', $email, 3, 3600);
            try {
                $pdo = db_connect();
                $state = newsletterRequestSubscription($pdo, $email);
                // Only pending subscriptions send mail. Delivery must not reveal that distinction.
                if ($state === 'mail_error') {
                    $state = 'ok';
                }
            } catch (\Throwable $e) {
                koraLog('warning', 'newsletter subscription save failed', ['exception_class' => get_class($e)]);
                $state = 'error';
                $errors[] = 'Přihlášení se nepodařilo dokončit. Zkuste to prosím později.';
            }
        } else {
            $state = 'error';
        }
    }
}

[$captchaExpr, $captchaId] = captchaGenerate('newsletter', $state === 'form' || $state === 'error');
$pageTitle = match ($state) {
    'ok' => 'Žádost o odběr jsme přijali',
    'error' => 'Přihlášení k odběru se nepodařilo',
    default => 'Odběr novinek',
} . ' – ' . $siteName;

renderPublicPage([
    'title' => $pageTitle,
    'meta' => [
        'title' => $pageTitle,
    ],
    'view' => 'newsletter/subscribe',
    'view_data' => [
        'state' => $state,
        'errors' => $errors,
        'errorFields' => $errorFields,
        'captchaId' => $captchaId,
        'captchaExpr' => $captchaExpr,
        'postedEmail' => $state === 'error' ? $email : '',
    ],
    'body_class' => 'page-newsletter page-subscribe',
    'page_kind' => 'utility',
]);
