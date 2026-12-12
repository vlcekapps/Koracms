<?php

require_once __DIR__ . '/../db.php';
requireLogin(BASE_URL . '/admin/login.php');
requireModuleEnabled('news');
requireHttpMethods(['POST']);
verifyCsrf();

$id = inputInt('post', 'id');
$deleteError = static function (string $error) use ($id): void {
    header('Location: ' . appendUrlQuery(BASE_URL . '/admin/news.php', ['delete_error' => $error, 'delete_error_id' => $id ?? 0]));
    exit;
};
if ($id === null) {
    $deleteError('invalid');
}
if (($_POST['confirm_news_delete_' . $id] ?? '') !== '1') {
    $deleteError('confirm_required');
}
try {
    $pdo = db_connect();
    if (canManageOwnNewsOnly()) {
        $stmt = $pdo->prepare("UPDATE cms_news SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL AND author_id = ?");
        $stmt->execute([$id, currentUserId()]);
    } else {
        $stmt = $pdo->prepare("UPDATE cms_news SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL");
        $stmt->execute([$id]);
    }
    if ($stmt->rowCount() !== 1) {
        $deleteError('invalid');
    }
} catch (PDOException $exception) {
    koraLog('warning', 'news delete failed', ['id' => $id, 'exception' => $exception]);
    $deleteError('save');
}
logAction('news_delete', "id={$id}");

header('Location: ' . BASE_URL . '/admin/news.php?msg=deleted');
exit;
