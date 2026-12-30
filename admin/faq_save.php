<?php

require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu FAQ nemáte potřebné oprávnění.');
requireModuleEnabled('faq');
requireHttpMethods(['POST']);
verifyCsrf();

$pdo = db_connect();
$context = faqAdminListingContext($_GET);
$id = inputInt('post', 'id');
$textField = static fn (string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
$question = $textField('question');
$submittedSlug = $textField('slug');
$excerpt = $textField('excerpt');
$metaTitle = $textField('meta_title');
$metaDescription = $textField('meta_description');
$answer = is_string($_POST['answer'] ?? null) ? $_POST['answer'] : '';
$categoryId = inputInt('post', 'category_id');
$isPublished = ($_POST['is_published'] ?? '') === '1' ? 1 : 0;

$redirectToForm = static function (string $errorCode) use ($id, $context): void {
    adminEditorFormFlashStore('faq', $id, $_POST);
    $path = BASE_URL . '/admin/faq_form.php';
    header('Location: ' . internalRedirectTarget(appendUrlQuery($path, ['err' => $errorCode, 'id' => $id] + $context), $path));
    exit;
};

if ($id === null && array_key_exists('id', $_POST)) {
    $redirectToForm('missing');
}
if ($question === '' || trim($answer) === '' || trim($answer) === '<p><br></p>') {
    $redirectToForm('required');
}
if (mb_strlen($question, 'UTF-8') > 500) {
    $redirectToForm('question_length');
}
if (mb_strlen($metaTitle, 'UTF-8') > 160) {
    $redirectToForm('meta_length');
}
if ($categoryId === null && ($_POST['category_id'] ?? '') !== '') {
    $redirectToForm('category');
}
$slug = faqSlug($submittedSlug !== '' ? $submittedSlug : $question);
if ($slug === '' || ($submittedSlug !== '' && strlen($slug) > 255)) {
    $redirectToForm('slug');
}

$wasNew = $id === null;
try {
    $pdo->beginTransaction();
    $categoryNames = [];
    if ($categoryId !== null) {
        $category = $pdo->prepare('SELECT name FROM cms_faq_categories WHERE id = ? FOR UPDATE');
        $category->execute([$categoryId]);
        $name = $category->fetchColumn();
        if ($name === false) {
            $pdo->rollBack();
            $redirectToForm('category');
        }
        $categoryNames[$categoryId] = (string)$name;
    }
    $oldData = null;
    if ($id !== null) {
        $existing = $pdo->prepare('SELECT * FROM cms_faqs WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
        $existing->execute([$id]);
        $oldData = $existing->fetch() ?: null;
        if ($oldData === null) {
            $pdo->rollBack();
            $redirectToForm('missing');
        }
        if (($_POST['faq_review'] ?? null) !== faqEditorReview($oldData)) {
            $pdo->rollBack();
            $redirectToForm('changed');
        }
        $oldCategoryId = (int)($oldData['category_id'] ?? 0);
        if ($oldCategoryId > 0 && !isset($categoryNames[$oldCategoryId])) {
            $oldCategory = $pdo->prepare('SELECT name FROM cms_faq_categories WHERE id = ?');
            $oldCategory->execute([$oldCategoryId]);
            $categoryNames[$oldCategoryId] = (string)$oldCategory->fetchColumn();
        }
    }

    $uniqueSlug = uniqueFaqSlug($pdo, $slug, $id);
    if ($submittedSlug !== '' && $uniqueSlug !== $slug) {
        $pdo->rollBack();
        $redirectToForm('slug');
    }
    $status = $textField('article_status');
    if (!in_array($status, ['draft', 'pending', 'published'], true)) {
        $status = $oldData['status'] ?? 'draft';
    }
    if (!currentUserHasCapability('content_approve_shared')) {
        if ($status === 'published') {
            $status = 'pending';
        }
        $isPublished = min($isPublished, (int)($oldData['is_published'] ?? 0));
    }
    $values = [$question, $uniqueSlug, $excerpt, $answer, $categoryId, $metaTitle, $metaDescription, $isPublished, $status];
    if ($id !== null) {
        $createdAtClause = $status === 'published' && $oldData['status'] !== 'published' ? ', created_at = NOW()' : '';
        $pdo->prepare(
            "UPDATE cms_faqs SET question = ?, slug = ?, excerpt = ?, answer = ?, category_id = ?, meta_title = ?,
             meta_description = ?, is_published = ?, status = ?, updated_at = NOW(){$createdAtClause}
             WHERE id = ? AND deleted_at IS NULL"
        )->execute([...$values, $id]);
        $existing->execute([$id]);
        $savedData = $existing->fetch();
        saveRevision($pdo, 'faq', $id, faqRevisionSnapshot($oldData, $categoryNames), faqRevisionSnapshot($savedData, $categoryNames), true);
        upsertPathRedirect($pdo, faqPublicPath($oldData), faqPublicPath($savedData), 301, true);
    } else {
        $pdo->prepare(
            'INSERT INTO cms_faqs (question, slug, excerpt, answer, category_id, meta_title, meta_description, is_published, status)
             VALUES (?,?,?,?,?,?,?,?,?)'
        )->execute($values);
        $id = (int)$pdo->lastInsertId();
    }
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    koraLog('warning', 'faq save failed', ['id' => $id, 'exception' => $exception]);
    $isSlugConflict = $exception instanceof PDOException && (int)($exception->errorInfo[1] ?? 0) === 1062;
    $redirectToForm($isSlugConflict ? 'slug' : 'save');
}

adminEditorFormFlashTake('faq', $wasNew ? null : $id);
logAction($wasNew ? 'faq_add' : 'faq_edit', "id={$id} slug={$uniqueSlug} status={$status}");
if ($status === 'pending' && ($oldData['status'] ?? '') !== 'pending') {
    try {
        notifyPendingContent('Znalostní báze', $question, '/admin/faq.php');
    } catch (Throwable $exception) {
        koraLog('warning', 'faq pending notification failed', ['id' => $id, 'exception' => $exception]);
    }
}

$_SESSION['admin_content_status'] = $wasNew ? 'Otázka byla přidána.' : 'Změny otázky byly uloženy.';
$path = BASE_URL . '/admin/faq.php';
header('Location: ' . internalRedirectTarget(appendUrlQuery($path, $context), $path));
exit;
