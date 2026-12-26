<?php

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../lib/board_categories.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu kategorií úřední desky nemáte potřebné oprávnění.');
requireModuleEnabled('board');

$redirectToCategories = static function (array $params = []): void {
    $target = BASE_URL . '/admin/board_cats.php';
    if ($params !== []) {
        $target .= '?' . http_build_query($params);
    }
    header('Location: ' . $target);
    exit;
};

requireHttpMethods(['POST']);

verifyCsrf();

$id = inputInt('post', 'id');
if ($id === null) {
    $redirectToCategories();
}

$confirmFieldName = 'confirm_board_category_delete_' . $id;
$confirmedCategoryDelete = ($_POST[$confirmFieldName] ?? null) === '1';
if (!$confirmedCategoryDelete) {
    $redirectToCategories(['delete_error' => 'confirm_required', 'delete_error_id' => $id]);
}

$pdo = db_connect();
try {
    $pdo->beginTransaction();
    $categoryStmt = $pdo->prepare('SELECT * FROM cms_board_categories WHERE id = ? FOR UPDATE');
    $categoryStmt->execute([$id]);
    $category = $categoryStmt->fetch(PDO::FETCH_ASSOC);
    $impact = boardCategoryImpacts($pdo, $id)[$id] ?? null;
    $review = $_POST['category_review_' . $id] ?? null;
    if (!$category || !is_string($review) || !hash_equals(boardCategoryDeletionReview($category, $impact['review'] ?? ''), $review)) {
        $pdo->rollBack();
        $redirectToCategories(['delete_error' => 'changed', 'delete_error_id' => $id]);
    }
    $boardCount = $impact['active'] ?? 0;
    $trashCount = $impact['trash'] ?? 0;
    $subscriberCount = $impact['subscribers'] ?? 0;
    $pdo->prepare("DELETE FROM cms_board_subscriber_categories WHERE category_id = ?")->execute([$id]);
    $pdo->prepare("UPDATE cms_board SET category_id = NULL WHERE category_id = ?")->execute([$id]);
    deleteRedirectsTargetingPath($pdo, boardCategoryPath($category), true);
    $pdo->prepare("DELETE FROM cms_board_categories WHERE id = ?")->execute([$id]);
    logAction('board_cat_delete', "id={$id};board_count={$boardCount};trash_count={$trashCount};subscriber_count={$subscriberCount}");
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    koraLog('warning', 'board category deletion failed', ['category_id' => $id, 'exception' => $e]);
    $redirectToCategories(['delete_error' => 'failed', 'delete_error_id' => $id]);
}

$redirectToCategories(['deleted' => '1']);
