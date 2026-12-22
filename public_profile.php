<?php

require_once __DIR__ . '/db.php';
sendNoStoreNoIndexHeaders();
$method = requireHttpMethods(['GET', 'POST']);
checkMaintenanceMode();
requirePublicLogin(BASE_URL . '/public_profile.php');
if (!isPublicUser()) {
    header('Location: ' . BASE_URL . '/admin/profile.php');
    exit;
}

$pdo = db_connect();
$userId = currentUserId();
$siteName = getSetting('site_name', 'Kora CMS');
$profileSuccess = false;
$profileErrors = [];
$passwordErrors = [];
$phoneRequired = isModuleEnabled('reservations');

$stmt = $pdo->prepare("SELECT * FROM cms_users WHERE id = ? AND role = 'public' AND is_confirmed = 1 AND is_superadmin = 0");
$stmt->execute([$userId]);
$profileRow = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$profileRow || !authenticatedAccountMatchesSession($_SESSION, $profileRow)) {
    refreshAuthenticatedSession();
    header('Location: ' . BASE_URL . '/public_login.php');
    exit;
}

if ($method === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'password') {
        $currentPass = is_string($_POST['current_pass'] ?? null) ? $_POST['current_pass'] : '';
        $newPass = is_string($_POST['new_pass'] ?? null) ? $_POST['new_pass'] : '';
        $newPass2 = is_string($_POST['new_pass2'] ?? null) ? $_POST['new_pass2'] : '';
        if ($currentPass === '' || !password_verify($currentPass, $profileRow['password'])) {
            $passwordErrors['current_pass'] = 'Současné heslo není správné.';
        }
        $passwordErrors += publicPasswordErrors($newPass, $newPass2);
        if (!$passwordErrors) {
            try {
                if (changePublicPassword($pdo, $profileRow, $newPass, false)) {
                    $_SESSION = [];
                    session_regenerate_id(true);
                    $_SESSION['password_changed'] = true;
                    header('Location: ' . BASE_URL . '/public_login.php', true, 303);
                    exit;
                }
                $passwordErrors[] = 'Účet byl mezitím změněn. Přihlaste se znovu a opakujte změnu hesla.';
            } catch (Throwable $e) {
                koraLog('warning', 'public password update failed', ['exception_class' => get_class($e)]);
                $passwordErrors[] = 'Heslo se nepodařilo změnit. Zkuste to prosím později.';
            }
        }
    } elseif ($action === 'profile') {
        foreach (['first_name', 'last_name', 'phone'] as $name) {
            $profileRow[$name] = is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';
        }
        $phone = is_string($_POST['phone'] ?? '') ? $profileRow['phone'] : null;
        $profileErrors = publicContactErrors($profileRow['first_name'], $profileRow['last_name'], $phone, $phoneRequired);
        if (!$profileErrors) {
            try {
                $pdo->prepare("UPDATE cms_users SET first_name = ?, last_name = ?, phone = ?
                    WHERE id = ? AND role = 'public' AND is_confirmed = 1 AND is_superadmin = 0 AND BINARY password = ? AND BINARY email = ?")
                    ->execute([$profileRow['first_name'], $profileRow['last_name'], $profileRow['phone'],
                        $userId, $profileRow['password'], $profileRow['email']]);
                $stmt->execute([$userId]);
                $saved = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($saved && authenticatedAccountMatchesSession($_SESSION, $saved)
                    && $saved['first_name'] === $profileRow['first_name'] && $saved['last_name'] === $profileRow['last_name']
                    && $saved['phone'] === $profileRow['phone']) {
                    $_SESSION['cms_user_name'] = userSessionDisplayName($saved);
                    $profileSuccess = true;
                } else {
                    $profileErrors[] = 'Účet byl mezitím změněn. Načtěte profil znovu.';
                }
            } catch (Throwable $e) {
                koraLog('warning', 'public profile update failed', ['exception_class' => get_class($e)]);
                $profileErrors[] = 'Údaje se nepodařilo uložit. Zkuste to prosím později.';
            }
        }
    } else {
        $profileErrors[] = 'Neznámá akce. Vyberte, zda chcete uložit profil, nebo změnit heslo.';
    }
}

renderPublicPage([
    'title' => 'Můj profil – ' . $siteName,
    'view' => 'account/profile',
    'view_data' => [
        'profileRow' => array_intersect_key($profileRow, array_flip(['first_name', 'last_name', 'phone', 'email'])),
        'profileSuccess' => $profileSuccess,
        'profileErrors' => $profileErrors,
        'passwordErrors' => $passwordErrors,
        'showReservationsLink' => $phoneRequired,
        'phoneRequired' => $phoneRequired,
        'showShopLink' => isModuleEnabled('shop'),
    ],
    'body_class' => 'page-account page-public-profile',
    'page_kind' => 'utility',
]);
