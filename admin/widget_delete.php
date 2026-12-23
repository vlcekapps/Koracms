<?php

require_once __DIR__ . '/../db.php';
requireCapability('settings_manage', 'Přístup odepřen.');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/admin/widgets.php');
    exit;
}

require_once dirname(__DIR__) . '/lib/widget_admin.php';
verifyCsrf();

$id = inputInt('post', 'widget_id');
$redirectWithDeleteState = static function (array $params): void {
    header('Location: ' . appendUrlQuery(BASE_URL . '/admin/widgets.php', $params));
    exit;
};

if ($id === null) {
    $redirectWithDeleteState(['delete_error' => 'invalid']);
}

$confirmFieldName = 'confirm_widget_delete_' . $id;
if (($_POST[$confirmFieldName] ?? null) !== '1') {
    $redirectWithDeleteState(['delete_error' => 'confirm_required', 'delete_error_id' => $id]);
}

$pdo = db_connect();
try {
    $pdo->beginTransaction();
    $widget = lockedWidget($pdo, $id, $_POST['widget_review'] ?? null);
    $pdo->prepare("DELETE FROM cms_widgets WHERE id = ?")->execute([$id]);
    logAction(
        'widget_delete',
        'id=' . $id
        . ';zone=' . (string)$widget['zone']
        . ';type=' . (string)$widget['widget_type']
        . ';active=' . (int)$widget['is_active']
    );
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (!$e instanceof DomainException) {
        widgetLogError('delete', 'admin', $e, $id);
    }
    $redirectWithDeleteState(['delete_error' => $e instanceof DomainException ? 'changed' : 'failed']);
}
$redirectWithDeleteState(['deleted' => '1']);
