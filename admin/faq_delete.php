<?php

require_once __DIR__ . '/../db.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu FAQ nemáte potřebné oprávnění.');
requireModuleEnabled('faq');
requireHttpMethods(['POST']);
verifyCsrf();

$id = inputInt('post', 'id');
$path = BASE_URL . '/admin/faq.php';
$listUrl = internalRedirectTarget(appendUrlQuery($path, faqAdminListingContext($_GET)), $path);
$deleteError = static function (string $error) use ($id, $listUrl): void {
    header('Location: ' . appendUrlQuery($listUrl, ['delete_error' => $error, 'delete_error_id' => $id ?? 0]));
    exit;
};
if ($id === null) {
    $deleteError('invalid');
}
if (($_POST['confirm_faq_delete_' . $id] ?? '') !== '1') {
    $deleteError('confirm_required');
}
$pdo = db_connect();
try {
    $pdo->beginTransaction();
    $check = $pdo->prepare('SELECT * FROM cms_faqs WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
    $check->execute([$id]);
    $current = $check->fetch(PDO::FETCH_ASSOC);
    if (!$current || ($_POST['faq_review'] ?? null) !== faqEditorReview($current)) {
        $pdo->rollBack();
        $deleteError($current ? 'changed' : 'invalid');
    }
    $stmt = $pdo->prepare("UPDATE cms_faqs SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL");
    $stmt->execute([$id]);
    if ($stmt->rowCount() !== 1) {
        $pdo->rollBack();
        $deleteError('invalid');
    }
    $pdo->commit();
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    koraLog('warning', 'faq delete failed', ['id' => $id, 'exception' => $exception]);
    $deleteError('save');
}
logAction('faq_delete', "id={$id}");

$_SESSION['admin_content_status'] = 'Otázka byla přesunuta do Koše.';
header('Location: ' . $listUrl);
exit;
