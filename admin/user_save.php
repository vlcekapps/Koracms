<?php

require_once __DIR__ . '/../db.php';
requireLogin(BASE_URL . '/admin/login.php');
require_once __DIR__ . '/../lib/admin_accounts.php';
requireHttpMethods(['POST']);
verifyCsrf();

$pdo = db_connect();
$accountId = inputInt('post', 'id');
$listUrl = adminAccountListUrl($_POST);
$formUrl = adminAccountFormUrl($accountId, $_POST);
if ((isset($_POST['id']) || isset($_POST['account_review'])) && $accountId === null) {
    header('Location: ' . appendUrlQuery($listUrl, ['edit_error' => 'invalid']));
    exit;
}
$review = is_string($_POST['account_review'] ?? null) ? $_POST['account_review'] : '';
$email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
$firstName = is_string($_POST['first_name'] ?? null) ? trim($_POST['first_name']) : '';
$lastName = is_string($_POST['last_name'] ?? null) ? trim($_POST['last_name']) : '';
$nickname = is_string($_POST['nickname'] ?? null) ? trim($_POST['nickname']) : '';
$newPass = is_string($_POST['new_pass'] ?? null) ? $_POST['new_pass'] : '';
$newPass2 = is_string($_POST['new_pass2'] ?? null) ? $_POST['new_pass2'] : '';
$submittedRole = is_string($_POST['role'] ?? null) ? trim($_POST['role']) : '';

$existingAccount = null;
if ($accountId === null && !publicRegistrationEnabled()) {
    requireSuperAdmin();
}

if ($accountId !== null) {
    $existingStmt = $pdo->prepare("SELECT * FROM cms_users WHERE id = ? AND is_superadmin = 0");
    $existingStmt->execute([$accountId]);
    $existingAccount = $existingStmt->fetch() ?: null;
    if (!$existingAccount) {
        header('Location: ' . appendUrlQuery($listUrl, ['edit_error' => 'invalid']));
        exit;
    }
}

$rejectChanged = static function () use ($accountId, $formUrl): void {
    $_SESSION['account_edit_errors'][$accountId ?? 0] = [
        'errors' => ['Účet se mezitím změnil nebo vypršela platnost formuláře. Zkontrolujte aktuální údaje a změny zadejte znovu.'],
    ];
    header('Location: ' . $formUrl);
    exit;
};
if ($existingAccount && !hash_equals(adminAccountReview($existingAccount), $review)) {
    $rejectChanged();
}

$accountRole = normalizeUserRole($submittedRole);
$authorFieldsAllowed = $accountRole !== 'public';
$errors = [];
$errorFields = [];
if (!isset(staffRoleOptions($existingAccount['role'] ?? null)[$submittedRole])) {
    $errors[] = 'Vyberte platnou roli účtu.';
    $errorFields[] = 'role';
    $accountRole = (string)($existingAccount['role'] ?? 'author');
    $authorFieldsAllowed = $accountRole !== 'public';
}

foreach (['first_name' => $firstName, 'last_name' => $lastName, 'nickname' => $nickname] as $key => $value) {
    if (!is_string($_POST[$key] ?? '') || mb_strlen($value, 'UTF-8') > 100) {
        $errors[] = 'Zkontrolujte jméno, příjmení a přezdívku. Každé pole může mít nejvýše 100 znaků.';
        $errorFields[] = $key;
    }
}
if ($email === '' || strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'Uživatelský účet nejde uložit bez úplné e-mailové adresy ve tvaru jmeno@example.cz.';
    $errorFields[] = 'email';
}
if ($accountId === null && mb_strlen($newPass, 'UTF-8') < 8) {
    $errors[] = 'Nový účet nejde vytvořit bez hesla dlouhého alespoň 8 znaků.';
    $errorFields[] = 'new_pass';
}
if ($accountId !== null && $newPass !== '' && mb_strlen($newPass, 'UTF-8') < 8) {
    $errors[] = 'Nové heslo není dostatečně dlouhé. U pole Heslo je konkrétní nápověda.';
    $errorFields[] = 'new_pass';
}
if (!is_string($_POST['new_pass'] ?? '') || !is_string($_POST['new_pass2'] ?? '')) {
    $errors[] = 'Zadejte heslo a jeho kontrolu jako text.';
    $errorFields[] = 'new_pass';
    $errorFields[] = 'new_pass2';
} elseif (mb_strlen($newPass, 'UTF-8') >= 8 && accountPasswordError($newPass) !== '') {
    $errors[] = accountPasswordError($newPass);
    $errorFields[] = 'new_pass';
}
if ($newPass !== $newPass2) {
    $errors[] = 'Kontrolní heslo se neshoduje. U obou polí hesla je konkrétní nápověda.';
    $errorFields[] = 'new_pass';
    $errorFields[] = 'new_pass2';
}
if ($existingAccount !== null) {
    $existingRole = normalizeUserRole((string)($existingAccount['role'] ?? 'author'));
    $roleChangesPermissions = $existingRole !== $accountRole;
    $permissionChangeConfirmed = ($_POST['confirm_permission_change'] ?? null) === '1';
    if ($roleChangesPermissions && !$permissionChangeConfirmed) {
        $errors[] = 'Změna role účtu vyžaduje potvrzení po kontrole aktuální a nové role. U pole Role je konkrétní nápověda.';
        $errorFields[] = 'role';
        $errorFields[] = 'confirm_permission_change';
    }
}

if (empty($errors)) {
    if ($accountId !== null) {
        $duplicateStmt = $pdo->prepare("SELECT id FROM cms_users WHERE email = ? AND id != ?");
        $duplicateStmt->execute([$email, $accountId]);
    } else {
        $duplicateStmt = $pdo->prepare("SELECT id FROM cms_users WHERE email = ?");
        $duplicateStmt->execute([$email]);
    }
    if ($duplicateStmt->fetch()) {
        $errors[] = 'Tento e-mail už používá jiný účet. Zadejte jinou přihlašovací adresu.';
        $errorFields[] = 'email';
    }
}

$authorPublicEnabled = (int)($existingAccount['author_public_enabled'] ?? 0);
$authorSlug = (string)($existingAccount['author_slug'] ?? '');
$authorBio = (string)($existingAccount['author_bio'] ?? '');
$previousAvatar = $authorAvatarFilename = (string)($existingAccount['author_avatar'] ?? '');
$authorWebsite = (string)($existingAccount['author_website'] ?? '');

if ($authorFieldsAllowed) {
    $authorPublicEnabled = isset($_POST['author_public_enabled']) ? 1 : 0;
    $submittedAuthorSlug = is_string($_POST['author_slug'] ?? null) ? trim($_POST['author_slug']) : '';
    $authorBio = is_string($_POST['author_bio'] ?? null) ? trim($_POST['author_bio']) : '';
    $authorWebsiteInput = is_string($_POST['author_website'] ?? null) ? trim($_POST['author_website']) : '';
    $deleteAuthorAvatar = isset($_POST['author_avatar_delete']);

    if ($authorWebsiteInput !== '') {
        $authorWebsite = normalizeAuthorWebsite($authorWebsiteInput);
        if ($authorWebsite === '') {
            $errors[] = 'Web autora není použitelný. U pole Web autora je konkrétní nápověda.';
            $errorFields[] = 'author_website';
        }
    } else {
        $authorWebsite = '';
    }

    $authorSlugSource = $submittedAuthorSlug !== ''
        ? $submittedAuthorSlug
        : authorSlugCandidate([
            'nickname' => $nickname,
            'first_name' => $firstName,
            'last_name' => $lastName,
        ]);
    $authorSlug = authorSlug($authorSlugSource);
    if ($authorSlug === '' || strlen($authorSlug) > 255) {
        $errors[] = 'Veřejný autorský profil potřebuje použitelný slug. U pole Slug veřejného autora je konkrétní nápověda.';
        $errorFields[] = 'author_slug';
    }

    if (empty($errors)) {
        $uniqueAuthorSlug = uniqueAuthorSlug($pdo, $authorSlug, $accountId);
        if ($submittedAuthorSlug !== '' && $uniqueAuthorSlug !== $authorSlug) {
            $errors[] = 'Zvolený slug veřejného autora už používá jiný účet. U pole Slug veřejného autora je konkrétní nápověda.';
            $errorFields[] = 'author_slug';
        } else {
            $authorSlug = $uniqueAuthorSlug;
        }
    }

    if (empty($errors)) {
        $avatarUpload = storeUploadedAuthorAvatar(
            $_FILES['author_avatar'] ?? []
        );
        if ($avatarUpload['error'] !== '') {
            $errors[] = 'Avatar autora se nepodařilo uložit. U pole Avatar autora je konkrétní nápověda.';
            $errorFields[] = 'author_avatar';
        } elseif ($avatarUpload['uploaded']) {
            $authorAvatarFilename = (string)$avatarUpload['filename'];
        }
    }

    if (empty($errors) && $deleteAuthorAvatar && $authorAvatarFilename !== '' && empty($_FILES['author_avatar']['name'])) {
        $authorAvatarFilename = '';
    }
} else {
    $authorPublicEnabled = 0;
}

$savedId = $accountId;
if (!$errors) {
    try {
        $pdo->beginTransaction();
        if ($accountId !== null) {
            $locked = adminLockAccount($pdo, $accountId);
            if (!$locked || !hash_equals(adminAccountReview($locked), $review)) {
                $pdo->rollBack();
                if ($authorAvatarFilename !== $previousAvatar) {
                    adminCleanupAccountAvatar($pdo, $authorAvatarFilename);
                }
                $rejectChanged();
            }
            $setClauses = "email=?, first_name=?, last_name=?, nickname=?, role=?, author_public_enabled=?, author_slug=?, author_bio=?, author_avatar=?, author_website=?";
            $params = [
                $email,
                $firstName,
                $lastName,
                $nickname,
                $accountRole,
                $authorPublicEnabled,
                $authorSlug !== '' ? $authorSlug : null,
                $authorBio,
                $authorAvatarFilename,
                $authorWebsite,
            ];
            if ($newPass !== '') {
                $setClauses .= ", password=?";
                $params[] = password_hash($newPass, PASSWORD_BCRYPT);
            }
            if ($newPass !== '' || $email !== $existingAccount['email'] || $accountRole !== $existingAccount['role']) {
                $setClauses .= ", reset_token='', reset_expires=NULL";
                if (!$existingAccount['is_confirmed']) {
                    $setClauses .= ", confirmation_expires=NOW()";
                }
            }
            $params[] = $accountId;
            $pdo->prepare("UPDATE cms_users SET {$setClauses} WHERE id=? AND is_superadmin=0")->execute($params);
            if ($accountRole === 'public' && $locked['role'] !== 'public') {
                adminReleaseStaffAssignments($pdo, $accountId);
            }
        } else {
            $pdo->prepare(
                "INSERT INTO cms_users (
                    email, password, first_name, last_name, nickname, role, is_superadmin,
                    author_public_enabled, author_slug, author_bio, author_avatar, author_website
                 ) VALUES (?,?,?,?,?,?,0,?,?,?,?,?)"
            )->execute([
                $email,
                password_hash($newPass, PASSWORD_BCRYPT),
                $firstName,
                $lastName,
                $nickname,
                $accountRole,
                $authorPublicEnabled,
                $authorSlug !== '' ? $authorSlug : null,
                $authorBio,
                $authorAvatarFilename,
                $authorWebsite,
            ]);
            $savedId = (int)$pdo->lastInsertId();
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($authorAvatarFilename !== $previousAvatar) {
            adminCleanupAccountAvatar($pdo, $authorAvatarFilename);
        }
        koraLog('warning', 'user save failed', ['user_id' => $accountId, 'exception_class' => get_class($e)]);
        $errors[] = 'Účet se nepodařilo uložit. Zkontrolujte jedinečnost e-mailu a adresy autora a zkuste akci znovu.';
    }
}

if (!empty($errors)) {
    // Keep only editable data for this account, never credentials or approvals.
    $_SESSION['account_edit_errors'][$accountId ?? 0] = [
        'review' => $review,
        'errors' => $errors,
        'fields' => array_values(array_unique($errorFields)),
        'data' => [
            'email' => $email, 'first_name' => $firstName, 'last_name' => $lastName,
            'nickname' => $nickname, 'role' => $accountRole,
            'author_public_enabled' => $authorPublicEnabled, 'author_bio' => $authorBio,
            'author_slug' => $submittedAuthorSlug ?? $authorSlug,
            'author_website' => $authorWebsiteInput ?? $authorWebsite,
        ],
    ];
    $_SESSION['account_edit_errors'] = array_slice($_SESSION['account_edit_errors'], -8, null, true);
    header('Location: ' . $formUrl);
    exit;
}

unset($_SESSION['account_edit_errors'][$accountId ?? 0]);
if ($authorAvatarFilename !== $previousAvatar) {
    adminCleanupAccountAvatar($pdo, $previousAvatar);
}
logAction($accountId !== null ? 'user_edit' : 'user_add', 'id=' . $savedId . ' role=' . $accountRole);
$_SESSION['account_save_notice'] = $accountId === null ? 'Uživatelský účet byl vytvořen.' : 'Změny účtu byly uloženy.';
header('Location: ' . $listUrl);
exit;
