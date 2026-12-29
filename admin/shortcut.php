<?php

declare(strict_types=1);

require_once __DIR__ . '/../db.php';

$wantsJson = ($_POST['json'] ?? '') === '1'
    || str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
if ($wantsJson) {
    sendAdminJsonHeaders();
}
requireLogin(BASE_URL . '/admin/login.php');
if ($wantsJson) {
    requireJsonHttpMethods(['POST']);
} else {
    requireHttpMethods(['POST']);
}
verifyCsrf();

$pdo = db_connect();
$action = is_string($_POST['action'] ?? null) ? trim($_POST['action']) : '';
$itemType = is_string($_POST['item_type'] ?? null) ? trim($_POST['item_type']) : '';
$itemKey = is_string($_POST['item_key'] ?? null) ? trim($_POST['item_key']) : '';

$success = false;
$message = 'Zkratku se nepodařilo upravit.';
$item = null;

$userId = adminCommandCurrentUserId();
try {
    if (!adminCommandCanPin($pdo, $userId)) {
        $message = 'Osobní zkratky nejsou nyní dostupné.';
    } elseif ($action === 'pin') {
        $item = adminCommandPinItem($pdo, $userId, $itemType, $itemKey);
        $success = $item !== null;
        $message = $success ? 'Zkratka byla připnuta.' : 'Položka není dostupná. Zopakujte hledání.';
    } elseif ($action === 'unpin') {
        $item = adminCommandResolveItem($pdo, $itemType, $itemKey);
        if ($item === null) {
            $message = 'Položka není dostupná. Zopakujte hledání.';
        } else {
            $success = adminCommandUnpinItem($pdo, $userId, $item['type'], $item['key']);
            $item['pinned'] = false;
            $message = $success ? 'Zkratka byla odepnuta.' : 'Zkratka už nebyla připnutá.';
        }
    }
} catch (PDOException $e) {
    koraLog('warning', 'admin shortcut update failed', ['exception' => $e]);
    $item = null;
    $message = 'Zkratku se nepodařilo upravit. Zkuste to později.';
}

if ($success) {
    logAction('admin_shortcut_' . $action, "type={$itemType} key={$itemKey}");
}

if ($wantsJson) {
    sendJsonResponse([
        'success' => $success,
        'message' => $message,
        'item' => $item,
        'csrf_token' => csrfToken(),
    ], $success ? 200 : 422);
}

$_SESSION[$success ? 'admin_content_status' : 'admin_content_error'] = $message;
$redirect = internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? $_POST['redirect'] : '', BASE_URL . '/admin/command.php');
header('Location: ' . $redirect);
exit;
