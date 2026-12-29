<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();

/**
 * @param array<string, mixed> $field
 */
function publicFormFieldAcceptsUpload(array $field, string $originalName, string $mimeType): bool
{
    $acceptTypes = trim((string)($field['accept_types'] ?? ''));
    if ($acceptTypes === '') {
        return true;
    }

    $extension = '.' . strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    foreach (array_map('trim', explode(',', $acceptTypes)) as $allowed) {
        if ($allowed === '') {
            continue;
        }
        if (str_ends_with($allowed, '/*')) {
            $prefix = strtolower(substr($allowed, 0, -1));
            if (str_starts_with(strtolower($mimeType), $prefix)) {
                return true;
            }
            continue;
        }
        if (str_starts_with($allowed, '.')) {
            if ($extension === strtolower($allowed)) {
                return true;
            }
            continue;
        }
        if (strcasecmp($allowed, $mimeType) === 0) {
            return true;
        }
    }

    return false;
}

/**
 * @param array<string, mixed> $field
 * @param array<string, mixed> $file
 * @return array{error?: string, value?: array{original_name: string, stored_name: string, mime_type: string, file_size: int}}
 */
function storePublicFormUpload(array $field, array $file): array
{
    $maxFileSizeBytes = max(1, (int)($field['max_file_size_mb'] ?? koraDefaultUploadMaxSizeMb())) * 1024 * 1024;
    $upload = koraInspectUploadedFile($file, [
        'upload_error' => 'Soubor se nepodařilo nahrát. Zkuste to prosím znovu.',
        'invalid_upload_error' => 'Nahraný soubor se nepodařilo ověřit.',
        'too_large_error' => 'Vybraný soubor je větší, než tento formulář dovoluje. Nahrajte menší soubor podle limitu uvedeného u pole.',
        'max_bytes' => $maxFileSizeBytes,
    ]);
    if (empty($upload['ok'])) {
        return ['error' => (string)($upload['error'] ?? 'Soubor se nepodařilo nahrát.')];
    }

    $originalName = (string)$upload['original_name'];
    $mimeType = (string)$upload['mime_type'];
    if (!publicFormFieldAcceptsUpload($field, $originalName, $mimeType)) {
        return ['error' => 'Vybraný typ souboru není v tomto poli povolený.'];
    }

    $uploadDir = formUploadDirectory();
    $extension = (string)$upload['extension'];
    $storedName = 'form_' . bin2hex(random_bytes(16)) . ($extension !== '' ? '.' . $extension : '');
    $storedUpload = koraStoreInspectedUpload($upload, $uploadDir, $storedName, [
        'mkdir_error' => 'Soubor se nepodařilo připravit pro uložení na serveru.',
        'move_error' => 'Soubor se nepodařilo uložit na server.',
    ]);
    if (empty($storedUpload['ok'])) {
        return ['error' => (string)($storedUpload['error'] ?? 'Soubor se nepodařilo uložit na server.')];
    }

    return [
        'value' => [
            'original_name' => $originalName,
            'stored_name' => $storedName,
            'mime_type' => $mimeType,
            'file_size' => (int)$upload['file_size'],
        ],
    ];
}

/**
 * @return list<array<string, mixed>>
 */
function publicFormUploadEntries(mixed $fileInput): array
{
    if (!is_array($fileInput) || !isset($fileInput['error'])) {
        return [];
    }

    if (!is_array($fileInput['error'])) {
        return [$fileInput];
    }

    $entries = [];
    $names = (array)($fileInput['name'] ?? []);
    $types = (array)($fileInput['type'] ?? []);
    $tmpNames = (array)($fileInput['tmp_name'] ?? []);
    $errors = (array)$fileInput['error'];
    $sizes = (array)($fileInput['size'] ?? []);

    foreach ($errors as $index => $errorCode) {
        $entries[] = [
            'name' => $names[$index] ?? '',
            'type' => $types[$index] ?? '',
            'tmp_name' => $tmpNames[$index] ?? '',
            'error' => $errorCode,
            'size' => $sizes[$index] ?? 0,
        ];
    }

    return $entries;
}

function publicFormUploadInputHasFile(mixed $fileInput): bool
{
    foreach (publicFormUploadEntries($fileInput) as $entry) {
        if ((int)$entry['error'] !== UPLOAD_ERR_NO_FILE) {
            return true;
        }
    }

    return false;
}

/**
 * @param array<string, mixed> $field
 * @return array{error?: string, value?: mixed}
 */
function storePublicFormUploads(array $field, mixed $fileInput): array
{
    $entries = [];
    foreach (publicFormUploadEntries($fileInput) as $entry) {
        if (!is_int($entry['error']) || !is_string($entry['name'] ?? null) || !is_string($entry['tmp_name'] ?? null)) {
            return ['error' => 'Zvolte přílohy přímo ve formuláři.'];
        }
        if ($entry['error'] !== UPLOAD_ERR_NO_FILE) {
            $entries[] = $entry;
        }
    }
    if (!formFieldAllowsMultipleFiles($field) && count($entries) > 1) {
        return ['error' => 'Zvolte pouze jeden soubor.'];
    }

    $uploadedFiles = [];
    foreach ($entries as $entry) {
        $uploadResult = storePublicFormUpload($field, $entry);
        if (isset($uploadResult['error'])) {
            foreach ($uploadedFiles as $uploadedFile) {
                foreach (formCollectUploadedFilesFromSubmissionData([$uploadedFile]) as $storedName) {
                    formDeleteUploadedFile($storedName);
                }
            }
            return $uploadResult;
        }

        $uploadedFiles[] = $uploadResult['value'] ?? '';
    }

    if (formFieldAllowsMultipleFiles($field)) {
        return ['value' => $uploadedFiles];
    }

    return ['value' => $uploadedFiles[0] ?? ''];
}

/**
 * Skrytá větev nesmí aktivovat další pole ani při odeslání bez JavaScriptu.
 * @param array<string, mixed> $field
 * @param array<string, array<string, mixed>> $fieldsByName
 * @param array<string, mixed> $previewData
 */
function publicFormFieldIsActive(array $field, array $fieldsByName, array $previewData): bool
{
    $visited = [];
    while (($controller = trim((string)($field['show_if_field'] ?? ''))) !== '') {
        if (isset($visited[$controller]) || !isset($fieldsByName[$controller])
            || !formFieldStoresSubmissionValue($fieldsByName[$controller])
            || !formFieldConditionMatches($field, $previewData)) {
            return false;
        }
        $visited[$controller] = true;
        $field = $fieldsByName[$controller];
    }
    return true;
}

if (!isModuleEnabled('forms')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');
$isEmbedded = ($_GET['embed'] ?? '') === '1';

$slug = formSlug(is_string($_GET['slug'] ?? null) ? trim($_GET['slug']) : '');
$id = inputInt('get', 'id');

if ($slug === '' && $id === null) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

if ($slug !== '') {
    $stmt = $pdo->prepare("SELECT * FROM cms_forms WHERE slug = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$slug]);
} else {
    $stmt = $pdo->prepare("SELECT * FROM cms_forms WHERE id = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$id]);
}

$form = $stmt->fetch() ?: null;
if (!$form) {
    renderPublicNotFoundPage([
        'title' => 'Formulář nenalezen',
        'body_class' => 'page-form-not-found',
    ]);
}

// Přesměrování na slug URL
if ($slug === '' && !empty($form['slug'])) {
    header('Location: ' . formPublicPath($form, $isEmbedded ? ['embed' => '1'] : []));
    exit;
}

if (!$isEmbedded && $_SERVER['REQUEST_METHOD'] === 'GET') {
    trackPageView('form', (int)$form['id']);
}

$fields = $pdo->prepare("SELECT * FROM cms_form_fields WHERE form_id = ? ORDER BY sort_order, id");
$fields->execute([(int)$form['id']]);
$fields = $fields->fetchAll();
$fieldsByName = [];
foreach ($fields as $fieldRow) {
    $fieldName = trim((string)($fieldRow['name'] ?? ''));
    if ($fieldName !== '') {
        $fieldsByName[$fieldName] = $fieldRow;
    }
}

$errors = [];
$fieldErrors = [];
$errorFields = [];
$retryFields = [];
$success = false;
$formData = [];
$storedUploads = [];
$successActions = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    rateLimit('form_submit_' . (int)$form['id'], 5, 300);
    $addFieldError = static function (string $fieldName, string $message) use (&$errors, &$fieldErrors, &$errorFields): void {
        $errorFields[count($errors)] = $fieldName;
        $errors[] = $message;
        if (!is_array($fieldErrors[$fieldName] ?? null)) {
            $fieldErrors[$fieldName] = [];
        }
        $fieldErrors[$fieldName][] = $message;
    };

    if ((int)($form['use_honeypot'] ?? 1) === 1 && honeypotTriggered()) {
        $success = true;
    } else {
        verifyCsrf();

        $captchaValid = captchaVerify('form:' . (int)$form['id']);

        $previewData = [];
        foreach ($fields as $field) {
            $name = (string)$field['name'];
            $inputName = publicFormInputName($name);
            $fieldType = normalizeFormFieldType((string)($field['field_type'] ?? 'text'));
            $defaultValue = trim((string)($field['default_value'] ?? ''));

            if (!formFieldStoresSubmissionValue($field)) {
                continue;
            }

            if ($fieldType === 'hidden') {
                $previewData[$name] = $defaultValue;
                continue;
            }

            if ($fieldType === 'checkbox_group') {
                $rawValues = $_POST[$inputName] ?? [];
                $previewData[$name] = is_array($rawValues)
                    ? array_values(array_filter(array_map(static fn ($item): string => is_string($item) ? trim($item) : '', $rawValues), static fn (string $item): bool => $item !== ''))
                    : [];
                continue;
            }

            if (in_array($fieldType, ['checkbox', 'consent'], true)) {
                $previewData[$name] = ($_POST[$inputName] ?? null) === '1' ? '1' : '';
                continue;
            }

            if ($fieldType === 'file') {
                $previewData[$name] = publicFormUploadInputHasFile($_FILES[$inputName] ?? null) ? '__uploaded__' : '';
                continue;
            }

            $rawValue = $_POST[$inputName] ?? '';
            $previewData[$name] = is_array($rawValue) ? '' : trim((string)$rawValue);
        }

        $submissionData = [];
        $notificationData = [];
        foreach ($fields as $field) {
            $name = (string)$field['name'];
            $inputName = publicFormInputName($name);
            $label = (string)$field['label'];
            $fieldType = normalizeFormFieldType((string)($field['field_type'] ?? 'text'));
            $required = (int)($field['is_required'] ?? 0) === 1;
            $defaultValue = trim((string)($field['default_value'] ?? ''));
            $value = '';

            if (!formFieldStoresSubmissionValue($field)) {
                continue;
            }

            if (!publicFormFieldIsActive($field, $fieldsByName, $previewData)) {
                $submissionData[$name] = $fieldType === 'checkbox_group' ? [] : '';
                $notificationData[$label] = '';
                continue;
            }

            if ($fieldType === 'hidden') {
                $submissionData[$name] = $defaultValue;
                $notificationData[$label] = formSubmissionDisplayValueForField($field, $defaultValue);
                continue;
            }

            if ($fieldType === 'checkbox_group') {
                $value = $previewData[$name];
                $formData[$name] = $value;

                if ($required && $value === []) {
                    $addFieldError($inputName, publicFormRequiredFieldErrorMessage($label, $fieldType));
                }

                $allowedOptions = formFieldOptionsList((string)($field['options'] ?? ''));
                foreach ($value as $selectedOption) {
                    if (!in_array($selectedOption, $allowedOptions, true)) {
                        $addFieldError($inputName, publicFormOptionFieldErrorMessage($label));
                        break;
                    }
                }

                $submissionData[$name] = $value;
                $notificationData[$label] = formSubmissionDisplayValueForField($field, $value);
                continue;
            }

            if (in_array($fieldType, ['checkbox', 'consent'], true)) {
                $value = $previewData[$name];
                if ($fieldType === 'consent') {
                    if ($value === '1') {
                        $retryFields[$inputName] = 'Souhlas je třeba potvrdit znovu.';
                    }
                } else {
                    $formData[$name] = $value;
                }
                if ($required && $value !== '1') {
                    $addFieldError($inputName, publicFormRequiredFieldErrorMessage($label, $fieldType));
                }
                $submissionData[$name] = $value;
                $notificationData[$label] = formSubmissionDisplayValueForField($field, $value);
                continue;
            } elseif ($fieldType === 'file') {
                $hasUpload = $previewData[$name] !== '';
                if (!$hasUpload) {
                    if ($required) {
                        $addFieldError($inputName, publicFormRequiredFieldErrorMessage($label, $fieldType));
                    }
                    $emptyFileValue = formFieldAllowsMultipleFiles($field) ? [] : '';
                    $submissionData[$name] = $emptyFileValue;
                    $notificationData[$label] = '';
                    continue;
                }

                $retryFields[$inputName] = 'Soubory je třeba vybrat znovu.';
                if (!$captchaValid) {
                    continue;
                }
                $uploadResult = storePublicFormUploads($field, $_FILES[$inputName] ?? null);
                if (isset($uploadResult['error'])) {
                    $addFieldError($inputName, publicFormUploadFieldErrorMessage($label, (string)$uploadResult['error']));
                    $submissionData[$name] = formFieldAllowsMultipleFiles($field) ? [] : '';
                    $notificationData[$label] = '';
                    continue;
                }

                $storedValue = $uploadResult['value'] ?? '';
                $submissionData[$name] = $storedValue;
                $notificationData[$label] = formSubmissionDisplayValueForField($field, $storedValue);
                foreach (formCollectUploadedFilesFromSubmissionData([$storedValue]) as $storedName) {
                    $storedUploads[] = $storedName;
                }
                continue;
            } else {
                $value = $previewData[$name];
                $formData[$name] = $value;
            }

            if ($required && $value === '') {
                $addFieldError($inputName, publicFormRequiredFieldErrorMessage($label, $fieldType));
            }

            if ($fieldType === 'email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $addFieldError($inputName, publicFormEmailFieldErrorMessage($label));
            }

            if ($fieldType === 'date' && $value !== '') {
                if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $dateParts)
                    || !checkdate((int)$dateParts[2], (int)$dateParts[3], (int)$dateParts[1])) {
                    $addFieldError($inputName, 'Vyberte v poli „' . $label . '“ platné datum.');
                }
            }

            if ($fieldType === 'number' && $value !== '' && (!is_numeric($value) || !is_finite((float)$value))) {
                $addFieldError($inputName, 'Zadejte v poli „' . $label . '“ platné číslo.');
            }

            if ($fieldType === 'url' && $value !== '') {
                $normalizedUrlValue = normalizePublicFormUrlFieldValue($value);
                if ($normalizedUrlValue === '') {
                    $addFieldError($inputName, publicFormUrlFieldErrorMessage($label));
                } else {
                    $value = $normalizedUrlValue;
                }
            }

            if (in_array($fieldType, ['select', 'radio'], true) && $value !== '') {
                $allowedOptions = formFieldOptionsList((string)($field['options'] ?? ''));
                if (!in_array($value, $allowedOptions, true)) {
                    $addFieldError($inputName, publicFormOptionFieldErrorMessage($label));
                }
            }

            $submissionData[$name] = $value;
            $notificationData[$label] = formSubmissionDisplayValueForField($field, $value);
        }

        if (!$captchaValid) {
            $addFieldError('captcha', publicCaptchaErrorMessage());
        }

        if (empty($errors)) {
            $ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0') . '|form_' . (int)$form['id']);
            $submissionId = 0;
            $submissionReference = '';
            $savedSubmission = null;
            $submissionPriority = formSubmissionInferPriority($fieldsByName, $submissionData);
            try {
                $pdo->beginTransaction();
                $currentForm = $pdo->prepare("SELECT * FROM cms_forms WHERE id = ? AND is_active = 1 FOR UPDATE");
                $currentForm->execute([(int)$form['id']]);
                $currentFields = $pdo->prepare("SELECT * FROM cms_form_fields WHERE form_id = ? ORDER BY sort_order, id FOR UPDATE");
                $currentFields->execute([(int)$form['id']]);
                if ($currentForm->fetch() !== $form || $currentFields->fetchAll() !== $fields) {
                    throw new DomainException('Form changed during submission');
                }
                $pdo->prepare(
                    "INSERT INTO cms_form_submissions (form_id, data, ip_hash, priority, labels) VALUES (?, ?, ?, ?, '')"
                )->execute([
                    (int)$form['id'],
                    json_encode($submissionData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                    $ipHash,
                    $submissionPriority,
                ]);
                $submissionId = (int)$pdo->lastInsertId();
                $submissionReference = formSubmissionBuildReference($form, $submissionId);
                $pdo->prepare(
                    "UPDATE cms_form_submissions
                     SET reference_code = ?
                     WHERE id = ?"
                )->execute([
                    $submissionReference,
                    $submissionId,
                ]);
                $savedSubmissionStmt = $pdo->prepare("SELECT * FROM cms_form_submissions WHERE id = ?");
                $savedSubmissionStmt->execute([$submissionId]);
                $savedSubmission = $savedSubmissionStmt->fetch() ?: null;
                formSubmissionHistoryCreate(
                    $pdo,
                    $submissionId,
                    null,
                    'created',
                    'Odpověď byla přijata přes veřejný formulář.'
                );
                $pdo->commit();
            } catch (DomainException $e) {
                $pdo->rollBack();
                $errors[] = 'Formulář se mezitím změnil nebo již není dostupný. Odpověď se neuložila. Před obnovením stránky si zkopírujte rozepsaný text.';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                koraLog('warning', 'public form submission insert failed', [
                    'form_id' => (int)$form['id'],
                    'exception' => $e,
                ]);
                $errors[] = 'Odeslání formuláře se nezdařilo. Zkuste to prosím později.';
            }

            if (empty($errors)) {
                $detailUrl = siteUrl('/admin/form_submission.php?id=' . $submissionId . '&form_id=' . (int)$form['id']);
                notifyFormSubmission(
                    (string)$form['title'],
                    $notificationData,
                    trim((string)($form['notification_email'] ?? '')),
                    trim((string)($form['notification_subject'] ?? '')),
                    $submissionReference,
                    $detailUrl
                );
                sendFormSubmitterConfirmation($form, $fieldsByName, $submissionData, [
                    '{{submission_reference}}' => $submissionReference,
                ]);
                if (is_array($savedSubmission)) {
                    dispatchFormWebhook(
                        $form,
                        'submission_created',
                        $savedSubmission,
                        $fieldsByName,
                        $submissionData,
                        [
                            'source' => 'public_form',
                            'detail_url' => $detailUrl,
                            'notification_email' => trim((string)($form['notification_email'] ?? '')),
                        ]
                    );
                }

                $effectiveSuccessBehavior = normalizeFormSuccessBehavior(
                    (string)($form['success_behavior'] ?? ''),
                    (string)($form['redirect_url'] ?? '')
                );
                $redirectUrl = internalRedirectTarget((string)($form['redirect_url'] ?? ''), '');
                if (!$isEmbedded && $effectiveSuccessBehavior === 'redirect' && $redirectUrl !== '') {
                    header('Location: ' . $redirectUrl);
                    exit;
                }

                $success = true;
                // Běžná cílová stránka v rámečku nesmí běžet. Pokračování
                // nabídneme až po potvrzení úspěchu jako odkaz mimo rámec.
                $successActions = $isEmbedded && $effectiveSuccessBehavior === 'redirect' && $redirectUrl !== ''
                    ? [['url' => $redirectUrl, 'label' => 'Pokračovat', 'variant' => 'primary']]
                    : formResolveSuccessActions($form);
            }
        }
    }

    if (!empty($errors) && $storedUploads !== []) {
        foreach ($storedUploads as $storedName) {
            formDeleteUploadedFile($storedName);
        }
    }
}

[$captchaExpr, $captchaId] = captchaGenerate('form:' . (int)$form['id'], !$success);

$pageData = [
    'title' => (string)$form['title'] . ' – ' . $siteName,
    'meta' => [
        'title' => (string)$form['title'] . ' – ' . $siteName,
        'url' => formPublicUrl($form),
    ],
    'view' => 'modules/forms-show',
    'view_data' => [
        'form' => $form,
        'fields' => $fields,
        'errors' => $errors,
        'fieldErrors' => $fieldErrors,
        'errorFields' => $errorFields,
        'retryFields' => $retryFields,
        'success' => $success,
        'successActions' => $successActions,
        'formData' => $formData,
        'captchaId' => $captchaId,
        'captchaExpr' => $captchaExpr,
        'isEmbedded' => $isEmbedded,
    ],
    'body_class' => 'page-form',
    'page_kind' => 'detail',
    'current_nav' => 'form:' . (int)$form['id'],
];

if ($isEmbedded) {
    renderPublicEmbedPage($pageData);
    exit;
}

renderPublicPage($pageData);
