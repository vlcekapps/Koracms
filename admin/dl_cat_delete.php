<?php

require_once __DIR__ . '/../db.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu kategorií ke stažení nemáte potřebné oprávnění.');
requireModuleEnabled('downloads');
verifyCsrf();

$redirectToCategories = static function (array $params = []): void {
    $target = BASE_URL . '/admin/dl_cats.php';
    if ($params !== []) {
        $target .= '?' . http_build_query($params);
    }
    header('Location: ' . $target);
    exit;
};

$id = inputInt('post', 'id');
if ($id === null) {
    $redirectToCategories(['delete_error' => 'invalid']);
}

$confirmFieldName = 'confirm_download_category_delete_' . $id;
$confirmedCategoryDelete = ($_POST[$confirmFieldName] ?? '') === '1';
if (!$confirmedCategoryDelete) {
    $redirectToCategories(['delete_error' => 'confirm_required', 'delete_error_id' => $id]);
}

$pdo = db_connect();
try {
    $pdo->beginTransaction();
    $groupStmt = $pdo->prepare("SELECT id, name, slug FROM cms_dl_categories WHERE id = ? FOR UPDATE");
    $groupStmt->execute([$id]);
    $group = $groupStmt->fetch();
    $impact = downloadGroupImpacts($pdo, false, $id)[$id] ?? downloadEmptyImpact();
    if (!$group || ($_POST['download_category_review_' . $id] ?? '') !== downloadGroupReview($group, $impact['signature'])) {
        $pdo->rollBack();
        $redirectToCategories(['delete_error' => 'changed']);
    }
    $downloadCount = $impact['download_count'];
    $pdo->prepare("UPDATE cms_downloads SET dl_category_id = NULL WHERE dl_category_id = ?")->execute([$id]);
    deleteRedirectsTargetingPath($pdo, downloadCategoryPath($group), true);
    $pdo->prepare("DELETE FROM cms_dl_categories WHERE id = ?")->execute([$id]);
    logAction('dl_cat_delete', "id={$id};download_count={$downloadCount}");
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    koraLog('error', 'download category delete failed', ['exception' => $e]);
    $redirectToCategories(['delete_error' => 'failed']);
}

$redirectToCategories(['deleted' => '1']);
