<?php

require_once __DIR__ . '/../db.php';
requireCapability('users_manage', 'Přístup odepřen. Pro mazání uživatelských účtů nemáte potřebné oprávnění.');
require_once __DIR__ . '/../lib/admin_accounts.php';
requireHttpMethods(['POST']);
verifyCsrf();

$id = inputInt('post', 'id');
$redirectToUsers = static function (array $params = []): void {
    $target = appendUrlQuery(adminAccountListUrl($_POST), $params);
    header('Location: ' . $target);
    exit;
};

if ($id === null) {
    $redirectToUsers(['delete_error' => 'invalid']);
}

if ($id === currentUserId()) {
    $redirectToUsers(['delete_error' => 'self', 'delete_error_id' => $id]);
}

$pdo = db_connect();
$confirmFieldName = 'confirm_user_delete_' . $id;
$deleteConfirmed = isset($_POST[$confirmFieldName])
    && $_POST[$confirmFieldName] === '1';
if (!$deleteConfirmed) {
    $redirectToUsers(['delete_error' => 'confirm_required', 'delete_error_id' => $id]);
}

$review = $_POST['delete_review_' . $id] ?? null;
try {
    $result = adminDeleteReviewedAccount($pdo, $id, is_string($review) ? $review : '');
} catch (Throwable $e) {
    koraLog('warning', 'user delete failed', ['user_id' => $id, 'exception_class' => get_class($e)]);
    $redirectToUsers(['delete_error' => 'failed', 'delete_error_id' => $id]);
}
if ($result['error'] !== '') {
    $redirectToUsers(['delete_error' => $result['error'], 'delete_error_id' => $id]);
}
unset($_SESSION['account_edit_errors'][$id]);
adminCleanupAccountAvatar($pdo, $result['avatar']);
logAction('user_delete', 'id=' . $id . ' role=' . $result['role']);
$redirectToUsers(['deleted' => '1']);
