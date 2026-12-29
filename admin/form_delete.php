<?php

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../lib/form_definition.php';
requireCapability('content_manage_shared', 'Přístup odepřen.');
requireModuleEnabled('forms');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/admin/forms.php');
    exit;
}

verifyCsrf();

$id = inputInt('post', 'id');
$redirect = formOverviewReturn(internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? $_POST['redirect'] : '', BASE_URL . '/admin/forms.php'));

$redirectWithDeleteState = static function (array $params) use ($redirect): void {
    header('Location: ' . appendUrlQuery($redirect, $params));
    exit;
};

if ($id === null) {
    $redirectWithDeleteState(['delete_error' => 'invalid']);
}

$confirmFieldName = 'confirm_form_delete_' . $id;
$confirmedFormDelete = isset($_POST[$confirmFieldName])
    && $_POST[$confirmFieldName] === '1';
if (!$confirmedFormDelete) {
    $redirectWithDeleteState(['delete_error' => 'confirm_required', 'delete_error_id' => $id]);
}

$review = $_POST['form_delete_review_' . $id] ?? null;
$pdo = db_connect();
try {
    $pdo->beginTransaction();
    $lock = $pdo->prepare('SELECT id FROM cms_forms WHERE id = ? FOR UPDATE');
    $lock->execute([$id]);
    if (!$lock->fetchColumn()) {
        $pdo->rollBack();
        $redirectWithDeleteState(['delete_error' => 'invalid', 'delete_error_id' => $id]);
    }
    $submissionIdsStmt = $pdo->prepare("SELECT id, data FROM cms_form_submissions WHERE form_id = ? ORDER BY id FOR UPDATE");
    $submissionIdsStmt->execute([$id]);
    $submissionRows = $submissionIdsStmt->fetchAll();
    $formStmt = $pdo->prepare("SELECT f.id, f.title, f.slug, f.updated_at, " . formDeleteImpactSql() . " FROM cms_forms f WHERE f.id = ?");
    $formStmt->execute([$id]);
    $form = $formStmt->fetch();
    if (!$form || !is_string($review) || !hash_equals(formDeleteReview($form), $review)) {
        $pdo->rollBack();
        $redirectWithDeleteState(['delete_error' => 'changed', 'delete_error_id' => $id]);
    }
    $pdo->prepare('DELETE h FROM cms_form_submission_history h INNER JOIN cms_form_submissions s ON s.id = h.submission_id WHERE s.form_id = ?')->execute([$id]);
    $pdo->prepare("DELETE FROM cms_form_submissions WHERE form_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM cms_form_fields WHERE form_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM cms_forms WHERE id = ?")->execute([$id]);
    logAction(
        'form_delete',
        'id=' . $id
        . ';field_count=' . (int)($form['field_count'] ?? 0)
        . ';submission_count=' . (int)($form['submission_count'] ?? 0)
        . ';history_count=' . (int)($form['history_count'] ?? 0)
    );
    $pdo->commit();
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $redirectWithDeleteState(['delete_error' => 'failed', 'delete_error_id' => $id]);
}

foreach ($submissionRows as $submission) {
    $submissionData = json_decode((string)($submission['data'] ?? ''), true);
    formDeleteUploadedFilesFromSubmissionData($submissionData);
}

$_SESSION['form_deleted_target'] = $redirect;
$redirectWithDeleteState(['deleted' => '1']);
