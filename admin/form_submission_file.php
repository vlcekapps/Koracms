<?php

require_once __DIR__ . '/../db.php';
$isHeadRequest = requireReadOnlyHttpMethod();
requireCapability('content_manage_shared', 'Přístup odepřen.');
requireModuleEnabled('forms');

$submissionId = inputInt('get', 'id');
$fieldName = is_string($_GET['field'] ?? null) ? $_GET['field'] : '';
$hasIndex = array_key_exists('index', $_GET);
$rawIndex = $hasIndex ? $_GET['index'] : '0';
$fileIndex = filter_var($rawIndex, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

if ($submissionId === null || $fieldName === '' || trim($fieldName) !== $fieldName
    || $fileIndex === false || (!is_string($rawIndex) && !is_int($rawIndex)) || (string)$fileIndex !== (string)$rawIndex) {
    sendFileDownloadNotFound('Příloha nebyla nalezena.', $isHeadRequest);
}

$pdo = db_connect();
$submissionStmt = $pdo->prepare(
    'SELECT s.data, f.field_type FROM cms_form_submissions s
     INNER JOIN cms_forms parent ON parent.id = s.form_id
     LEFT JOIN cms_form_fields f ON f.form_id = s.form_id AND f.name = ?
     WHERE s.id = ?'
);
$submissionStmt->execute([$fieldName, $submissionId]);
$submission = $submissionStmt->fetch() ?: null;

// An older submission may outlive its field definition.
if (!$submission || ($submission['field_type'] !== null && normalizeFormFieldType($submission['field_type']) !== 'file')) {
    sendFileDownloadNotFound('Příloha nebyla nalezena.', $isHeadRequest);
}

$submissionData = json_decode((string)($submission['data'] ?? ''), true);
$value = is_array($submissionData) ? ($submissionData[$fieldName] ?? null) : null;
$fileItems = formSubmissionFileItems($value);
$fileItem = $fileItems[$fileIndex] ?? null;

if ($fileItem === null || (!$hasIndex && is_array($value) && isset($value[0]) && count($value) !== 1)) {
    sendFileDownloadNotFound('Příloha nebyla nalezena.', $isHeadRequest);
}

$file = formSubmissionAvailableFile($fileItem);
if ($file === null) {
    sendFileDownloadNotFound('Příloha nebyla nalezena.', $isHeadRequest);
}

$filePath = $file['path'];
$fileSize = $file['size'];
$originalName = safeDownloadName(str_replace('\\', '/', $fileItem['original_name'] ?? ''), 'priloha');
$mimeType = storedFileMimeType($filePath);
$handle = @fopen($filePath, 'rb');
if ($handle === false) {
    storedFileLogFailure('fopen', $filePath, ['endpoint' => 'admin/form_submission_file.php']);
    sendFileDownloadNotFound('Příloha nebyla nalezena.', $isHeadRequest);
}
if ((fstat($handle)['size'] ?? null) !== $fileSize) {
    fclose($handle);
    sendFileDownloadNotFound('Příloha nebyla nalezena.', $isHeadRequest);
}

sendAdminAttachmentHeaders($mimeType, $originalName, $fileSize);

if ($isHeadRequest) {
    fclose($handle);
    exit;
}

fpassthru($handle);
fclose($handle);
exit;
