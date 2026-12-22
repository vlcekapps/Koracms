<?php

require_once __DIR__ . '/db.php';
sendNoStoreNoIndexHeaders();
$method = requireHttpMethods(['GET', 'POST']);
$path = BASE_URL . '/reset_password.php';
$hasToken = array_key_exists('token', $_GET);
$token = is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '';
prepareEmailActionPage($path);
checkMaintenanceMode();

$siteName = getSetting('site_name', 'Kora CMS');
$errors = [];
$success = false;
$reviewKey = '';
$email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
$mode = $hasToken || isset($_POST['email_review']) || isset($_POST['new_pass']) ? 'reset' : 'request';

if ($method === 'POST') {
    verifyCsrf();
}
try {
    if ($mode === 'request' && $method === 'GET' && isset($_SESSION['password_reset_done'])) {
        $success = $_SESSION['password_reset_done'] > time();
        unset($_SESSION['password_reset_done']);
        if ($success) {
            $mode = 'reset';
        }
    } elseif ($mode === 'request' && $method === 'POST') {
        rateLimit('password_reset', 3, 300);
        if (honeypotTriggered()) {
            $success = true;
        } elseif (strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Zadejte platnou e-mailovou adresu.';
        } else {
            rateLimitSubject('password_reset_email', $email, 3, 900);
            $link = publicPasswordResetRequest(db_connect(), $email);
            // Do not distinguish unknown accounts and mail transport errors in the response.
            $success = true;
            if ($link) {
                $resetUrl = siteUrl('/reset_password.php?token=' . rawurlencode($link['token']));
                $expires = date('j. n. Y H:i T', $link['expires']);
                $body = "Dobrý den,\n\nobdrželi jsme žádost o obnovení hesla na webu {$siteName}.\n"
                    . "Pro nastavení nového hesla otevřete odkaz:\n{$resetUrl}\n\n"
                    . "Odkaz platí do {$expires}. Další žádost jeho platnost neprodlouží.\n\n"
                    . "Pokud jste o obnovení nežádali, tento e-mail ignorujte.\n\n" . $siteName;
                if (!sendMail($link['email'], 'Obnovení hesla – ' . $siteName, $body)) {
                    mailLogFailure('notification_failed', ['notification' => 'password_reset', 'user_id' => $link['id']]);
                }
            }
        }
    } elseif ($mode === 'reset') {
        $pdo = db_connect();
        $row = null;
        if ($method === 'GET') {
            rateLimit('password_reset_review', 30, 300);
            $row = publicPasswordResetRow($pdo, $token);
        } elseif (!$hasToken) {
            $review = takeEmailActionReview($path, $_POST['email_review'] ?? null);
            if ($review) {
                $row = publicPasswordResetRow($pdo, '', $review['id']);
                if ($row && hash_equals($review['snapshot'], emailActionSnapshot($row))) {
                    $token = (string)$row['token'];
                    rateLimitSubject('password_reset_token', $token, 5, 300);
                    $newPass = is_string($_POST['new_pass'] ?? null) ? $_POST['new_pass'] : '';
                    $newPass2 = is_string($_POST['new_pass2'] ?? null) ? $_POST['new_pass2'] : '';
                    $errors = publicPasswordErrors($newPass, $newPass2);
                    if (!$errors) {
                        if (changePublicPassword($pdo, $row, $newPass, true)) {
                            if (isLoggedIn() && currentUserId() === (int)$row['id']) {
                                $_SESSION = [];
                                session_regenerate_id(true);
                            }
                            $_SESSION['password_reset_done'] = time() + 120;
                            header('Location: ' . $path, true, 303);
                            exit;
                        }
                        $row = null;
                    }
                } else {
                    $row = null;
                }
            }
        }
        if ($row) {
            $reviewKey = issueEmailActionReview($path, $row);
        } else {
            $errors['link'] = 'Odkaz již není platný nebo vypršela platnost formuláře. Otevřete odkaz z e-mailu znovu nebo požádejte o nový.';
        }
    }
} catch (Throwable $e) {
    koraLog('warning', 'password reset failed', ['exception_class' => get_class($e)]);
    if (!$success) {
        $errors['service'] = 'Obnovení hesla se nepodařilo dokončit. Zkuste to prosím později.';
    }
}

renderPublicPage([
    'title' => 'Obnovení hesla – ' . $siteName,
    'view' => 'auth/reset-password',
    'view_data' => [
        'mode' => $mode,
        'reviewKey' => $reviewKey,
        'errors' => $errors,
        'success' => $success,
        'requestEmail' => $email,
    ],
    'body_class' => 'page-auth page-reset-password',
    'page_kind' => 'utility',
]);
