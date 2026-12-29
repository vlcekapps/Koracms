<?php

require_once __DIR__ . '/db.php';
sendNoStoreNoIndexHeaders();
requireHttpMethods(['GET', 'POST']);
checkMaintenanceMode();

if (isLoggedIn()) {
    if (isPublicUser()) {
        header('Location: ' . BASE_URL . '/public_profile.php');
    } else {
        header('Location: ' . BASE_URL . '/admin/index.php');
    }
    exit;
}

$siteName     = getSetting('site_name', 'Kora CMS');
$errors       = [];
if (!empty($_SESSION['auth_session_notice'])) {
    $errors[] = (string)$_SESSION['auth_session_notice'];
    unset($_SESSION['auth_session_notice']);
}
$passwordChanged = !empty($_SESSION['password_changed']);
unset($_SESSION['password_changed']);
$notConfirmed = false;
$publicRegistrationEnabled = publicRegistrationEnabled();
$requestedRedirect = $_GET['redirect'] ?? $_POST['redirect'] ?? '';
$redirect = internalRedirectTarget(is_string($requestedRedirect) ? $requestedRedirect : '', '');
$email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    rateLimit('public_login', 5, 300);
    verifyCsrf();

    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    rateLimitSubject('public_login_email', $email, 5, 900);

    if ($email === '' || $password === '') {
        $errors[] = 'Vyplňte e-mail a heslo.';
    } else {
        $pdo  = db_connect();
        $stmt = $pdo->prepare(
            "SELECT *
             FROM cms_users
             WHERE email = ? AND role = 'public'"
        );
        $stmt->execute([$email]);
        $userRow = $stmt->fetch();

        // Valid bcrypt hash keeps password_verify() work comparable even for unknown accounts.
        $storedHash = $userRow ? $userRow['password'] : '$2y$12$/6yvhn9vu9UsOxpa0hp/4eptlAKyrXvFpcDWCHNm9UDf1Xi/QvPTu';
        $passwordOk = password_verify($password, $storedHash);

        if ($userRow && $passwordOk) {
            if (!userSessionAccountIsConfirmed($userRow)) {
                $notConfirmed = true;
            } else {
                $displayName = trim($userRow['first_name'] . ' ' . $userRow['last_name']);
                if ($displayName === '') {
                    $displayName = $userRow['email'];
                }

                loginUser(
                    (int)$userRow['id'],
                    $userRow['email'],
                    (bool)$userRow['is_superadmin'],
                    $displayName,
                    'public',
                    userSessionFingerprint($userRow)
                );

                $target = internalRedirectTarget($redirect, BASE_URL . '/public_profile.php');
                header('Location: ' . $target);
                exit;
            }
        } else {
            sleep(1);
            $errors[] = 'Nesprávný e-mail nebo heslo.';
        }
    }
}

$pageTitle = 'Přihlášení pro návštěvníky – ' . $siteName;
renderPublicPage([
    'title' => $pageTitle,
    'meta' => [
        'title' => $pageTitle,
    ],
    'view' => 'auth/login',
    'view_data' => [
        'errors' => $errors,
        'notConfirmed' => $notConfirmed,
        'publicRegistrationEnabled' => $publicRegistrationEnabled,
        'redirect' => $redirect,
        'postedEmail' => $email,
        'passwordChanged' => $passwordChanged,
    ],
    'body_class' => 'page-auth page-login',
    'page_kind' => 'utility',
]);
