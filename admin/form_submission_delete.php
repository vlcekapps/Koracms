<?php

require_once __DIR__ . '/../db.php';
requireCapability('content_manage_shared', 'Přístup odepřen.');

requireModuleEnabled('forms');
requireHttpMethods(['POST']);
verifyCsrf();

$id = inputInt('post', 'id');
$formId = inputInt('post', 'form_id');
$defaultRedirect = $formId !== null
    ? BASE_URL . '/admin/form_submissions.php?id=' . $formId
    : BASE_URL . '/admin/forms.php';
$redirect = internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? $_POST['redirect'] : '', $defaultRedirect);
$errorRedirect = internalRedirectTarget(is_string($_POST['error_redirect'] ?? null) ? $_POST['error_redirect'] : '', $redirect);

$redirectWithDeleteState = static function (string $target, array $params): void {
    header('Location: ' . appendUrlQuery($target, $params));
    exit;
};

if (!$id || !$formId) {
    $redirectWithDeleteState($errorRedirect, ['delete_error' => 'invalid']);
}

$pdo = db_connect();
$confirmFieldName = 'confirm_form_submission_delete_' . $id;
$confirmedSubmissionDelete = isset($_POST[$confirmFieldName])
    && $_POST[$confirmFieldName] === '1';
if (!$confirmedSubmissionDelete) {
    $redirectWithDeleteState($errorRedirect, ['delete_error' => 'confirm_required', 'delete_error_id' => $id]);
}

$selection = formInboxSelection([$id], [$id => $_POST['submission_review'] ?? null]);
$pdo->beginTransaction();
try {
    $inbox = lockFormInbox($pdo, (int)$formId, $selection);
    if ($inbox === null) {
        $pdo->rollBack();
        $redirectWithDeleteState($errorRedirect, ['delete_error' => 'changed', 'delete_error_id' => $id]);
    }
    $submission = $inbox['rows'][$id];
    $submissionData = json_decode((string)$submission['data'], true);
    $uploadedFileCount = count(formCollectUploadedFilesFromSubmissionData($submissionData));
    $history = $pdo->prepare("DELETE FROM cms_form_submission_history WHERE submission_id = ?");
    $history->execute([$id]);
    $historyCount = $history->rowCount();
    $delete = $pdo->prepare("DELETE FROM cms_form_submissions WHERE id = ? AND form_id = ?");
    $delete->execute([$id, $formId]);
    if ($delete->rowCount() !== 1) {
        throw new RuntimeException('Unexpected form submission delete count');
    }
    logAction(
        'form_submission_delete',
        'id=' . $id
        . ';form_id=' . (int)$submission['form_id']
        . ';history_count=' . $historyCount
        . ';uploaded_file_count=' . $uploadedFileCount
    );
    $pdo->commit();
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $redirectWithDeleteState($errorRedirect, ['delete_error' => 'failed', 'delete_error_id' => $id]);
}

formDeleteUploadedFilesFromSubmissionData($submissionData);

$_SESSION['admin_content_status'] = 'Odpověď formuláře byla smazána.';
$redirectWithDeleteState($redirect, ['deleted' => '1']);
