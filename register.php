<?php

require_once __DIR__ . '/db.php';
checkMaintenanceMode();

if (isLoggedIn()) {
    if (isPublicUser()) {
        header('Location: ' . BASE_URL . '/public_profile.php');
    } else {
        header('Location: ' . BASE_URL . '/admin/index.php');
    }
    exit;
}

if (!publicRegistrationEnabled()) {
    http_response_code(403);

    renderPublicPage([
        'title' => 'Registrace je vypnutá – ' . getSetting('site_name', 'Kora CMS'),
        'meta' => [
            'title' => 'Registrace je vypnutá – ' . getSetting('site_name', 'Kora CMS'),
        ],
        'view' => 'utility/status',
        'view_data' => [
            'kicker' => 'Uživatelský účet',
            'title' => 'Veřejná registrace je momentálně vypnutá',
            'variant' => 'warning',
            'announceRole' => 'alert',
            'messages' => [
                'Nové veřejné účty se na tomto webu momentálně nevytvářejí.',
                'Pokud už účet máte, můžete se přihlásit. V opačném případě kontaktujte správce webu.',
            ],
            'actions' => [
                ['href' => BASE_URL . '/public_login.php', 'label' => 'Přejít na přihlášení', 'class' => 'button-primary'],
                ['href' => BASE_URL . '/', 'label' => 'Zpět na úvodní stránku', 'class' => 'button-secondary'],
            ],
        ],
        'body_class' => 'page-status page-register-disabled',
        'page_kind' => 'utility',
    ]);
    exit;
}

$siteName   = getSetting('site_name', 'Kora CMS');
$errors     = [];
$success    = false;
$resent     = false;
$fieldErrors = [];
$formData = [];
foreach (['first_name', 'last_name', 'email', 'phone'] as $name) {
    $formData[$name] = is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    rateLimit('register', 3, 300);

    if (honeypotTriggered()) {
        $success = true;
    } else {
        verifyCsrf();
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $password2 = is_string($_POST['password2'] ?? null) ? $_POST['password2'] : '';

        foreach (['first_name' => 'Jméno', 'last_name' => 'Příjmení', 'phone' => 'Telefon'] as $name => $label) {
            $limit = $name === 'phone' ? 20 : 100;
            if ($formData[$name] === '' || mb_strlen($formData[$name], 'UTF-8') > $limit) {
                $fieldErrors[$name] = $label . ': vyplňte 1 až ' . $limit . ' znaků.';
            }
        }
        if (strlen($formData['email']) > 255 || !filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
            $fieldErrors['email'] = 'Zadejte platnou e-mailovou adresu.';
        }
        if (mb_strlen($password, 'UTF-8') < 8) {
            $fieldErrors['password'] = 'Heslo musí mít alespoň 8 znaků.';
        } elseif (strlen($password) > 72 || str_contains($password, "\0")) {
            $fieldErrors['password'] = 'Zvolte heslo do 72 bajtů bez nulového znaku. Znaky s diakritikou zabírají více bajtů.';
        }
        if ($password !== $password2 || $password2 === '') {
            $fieldErrors['password2'] = 'Zopakujte stejné heslo.';
        }
        if (!$fieldErrors) {
            try {
                $registration = preparePublicRegistration(db_connect(), $formData, $password);
                if (!$registration) {
                    $fieldErrors['email'] = 'Účet s tímto e-mailem již existuje.';
                } else {
                    $confirmUrl = siteUrl('/confirm_email.php?token=' . rawurlencode($registration['token']));
                    $body = "Dobrý den,\n\n"
                        . "pro dokončení registrace na webu {$siteName} otevřete odkaz a na stránce zvolte „Potvrdit e-mail“:\n"
                        . $confirmUrl . "\n\n"
                        . "Pokud jste se neregistrovali, tento e-mail ignorujte.\n\n"
                        . $siteName;
                    if (sendMail($registration['email'], 'Potvrďte registraci – ' . $siteName, $body)) {
                        $resent = $registration['repeat'];
                        $success = !$resent;
                    } else {
                        $errors[] = 'Potvrzovací e-mail se nepodařilo odeslat. Zkuste to prosím později. Při opakování zůstanou v platnosti původní údaje a heslo.';
                    }
                }
            } catch (Throwable $e) {
                koraLog('warning', 'public registration failed', ['exception_class' => get_class($e)]);
                $errors[] = 'Registraci se nepodařilo dokončit. Zkuste to prosím později.';
            }
        }
        $errors = array_merge($errors, array_values($fieldErrors));
    }
}

renderPublicPage([
    'title' => 'Registrace – ' . $siteName,
    'meta' => [
        'title' => 'Registrace – ' . $siteName,
    ],
    'view' => 'auth/register',
    'view_data' => [
        'errors' => $errors,
        'success' => $success,
        'resent' => $resent,
        'formData' => $formData,
        'fieldErrors' => $fieldErrors,
    ],
    'body_class' => 'page-auth page-register',
    'page_kind' => 'utility',
]);
