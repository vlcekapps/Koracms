<?php

require_once __DIR__ . '/../db.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu kategorií FAQ nemáte potřebné oprávnění.');
requireModuleEnabled('faq');

$redirectToCategories = static function (array $params = []): void {
    $target = BASE_URL . '/admin/faq_cats.php';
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
    $redirectToCategories(['delete_error' => 'failed']);
}
$confirmFieldName = 'confirm_faq_category_delete_' . $id;
if (($_POST[$confirmFieldName] ?? '') !== '1') {
    $redirectToCategories(['delete_error' => 'confirm_required', 'delete_error_id' => $id]);
}

$pdo = db_connect();
try {
    $pdo->beginTransaction();
    $categoryStmt = $pdo->prepare('SELECT id, name, slug, parent_id FROM cms_faq_categories WHERE id = ? FOR UPDATE');
    $categoryStmt->execute([$id]);
    $category = $categoryStmt->fetch();
    if (!$category) {
        $pdo->rollBack();
        $redirectToCategories(['delete_error' => 'failed']);
    }
    $impact = faqCategoryImpacts($pdo, $id)[$id] ?? [];
    if (($_POST['faq_category_review_' . $id] ?? null) !== faqCategoryReview($category, $impact)) {
        $pdo->rollBack();
        $redirectToCategories(['delete_error' => 'changed']);
    }
    $questions = $pdo->prepare('UPDATE cms_faqs SET category_id = NULL WHERE category_id = ?');
    $questions->execute([$id]);
    $children = $pdo->prepare('UPDATE cms_faq_categories SET parent_id = NULL WHERE parent_id = ?');
    $children->execute([$id]);
    deleteRedirectsTargetingPath($pdo, faqCategoryPath($category), true);
    $pdo->prepare('DELETE FROM cms_faq_categories WHERE id = ?')->execute([$id]);
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    koraLog('warning', 'faq category delete failed', ['id' => $id, 'exception' => $exception]);
    $redirectToCategories(['delete_error' => 'failed']);
}
logAction('faq_cat_delete', "id={$id};faq_count=" . $questions->rowCount() . ';child_count=' . $children->rowCount());
$redirectToCategories(['deleted' => '1']);
