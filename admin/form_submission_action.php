<?php

require_once __DIR__ . '/../db.php';
requireCapability('content_manage_shared', 'Přístup odepřen.');
requireModuleEnabled('forms');
requireHttpMethods(['POST']);
verifyCsrf();

$submissionId = inputInt('post', 'id');
$redirect = internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? $_POST['redirect'] : '', BASE_URL . '/admin/forms.php');
$formId = inputInt('post', 'form_id');
$selection = formInboxSelection([$submissionId], [$submissionId => $_POST['submission_review'] ?? null]);
$pdo = db_connect();
$quickAction = $_POST['quick_action'] ?? '';
$failure = 'Zkontrolujte stav, prioritu, řešitele a délku štítků a poznámky. Změny nebyly uloženy.';
try {
    $pdo->beginTransaction();
    $inbox = lockFormInbox($pdo, (int)$formId, $selection);
    if ($inbox === null || !$submissionId) {
        $failure = 'Odpověď nebo nastavení formuláře se mezitím změnily. Změny nebyly uloženy. Zkontrolujte aktuální údaje.';
        throw new InvalidArgumentException();
    }
    $submission = $inbox['rows'][$submissionId];
    $form = $inbox['form'];
    $currentStatus = normalizeFormSubmissionStatus((string)($submission['status'] ?? 'new'));
    $currentPriority = normalizeFormSubmissionPriority((string)($submission['priority'] ?? 'medium'));
    $currentLabels = formSubmissionNormalizeLabels((string)($submission['labels'] ?? ''));
    $currentAssignedUserId = (int)($submission['assigned_user_id'] ?? 0) > 0 ? (int)$submission['assigned_user_id'] : null;
    $currentInternalNote = trim((string)($submission['internal_note'] ?? ''));
    $status = $currentStatus;
    $priority = $currentPriority;
    $labels = $currentLabels;
    $assignedUserId = $currentAssignedUserId;
    $internalNote = $currentInternalNote;
    if ($quickAction === '') {
        foreach (['status', 'priority', 'labels', 'assigned_user_id', 'internal_note'] as $key) {
            if (!is_string($_POST[$key] ?? null)) {
                throw new InvalidArgumentException();
            }
        }
        $status = $_POST['status'];
        $priority = $_POST['priority'];
        $labels = formSubmissionNormalizeLabels($_POST['labels']);
        $internalNote = trim($_POST['internal_note']);
        $assignedUserId = inputInt('post', 'assigned_user_id');
        if (!isset(formSubmissionStatusDefinitions()[$status], formSubmissionPriorityDefinitions()[$priority])
            || mb_strlen($labels) > 500 || strlen($internalNote) > 65535
            || ($_POST['assigned_user_id'] !== '' && (!$assignedUserId || (string)$assignedUserId !== $_POST['assigned_user_id']))) {
            throw new InvalidArgumentException();
        }
    } elseif ($quickAction === 'take' && currentUserId() !== null) {
        $assignedUserId = currentUserId();
        $status = 'in_progress';
    } elseif (in_array($quickAction, ['start', 'resolve', 'close'], true)) {
        $status = ['start' => 'in_progress', 'resolve' => 'resolved', 'close' => 'closed'][$quickAction];
    } else {
        throw new InvalidArgumentException();
    }
    if ($assignedUserId !== null && $assignedUserId !== $currentAssignedUserId) {
        $stmt = $pdo->prepare("SELECT id FROM cms_users WHERE id = ? AND is_confirmed = 1 AND role <> 'public' FOR UPDATE");
        $stmt->execute([$assignedUserId]);
        if (!$stmt->fetchColumn()) {
            throw new InvalidArgumentException();
        }
    }

    $historyParts = [];
    if ($quickAction === 'take' && $currentAssignedUserId !== $assignedUserId) {
        $historyParts[] = 'Hlášení bylo převzato k řešení.';
    }
    if ($status !== $currentStatus) {
        $historyParts[] = 'Stav změněn na „' . formSubmissionStatusLabel($status) . '“.';
    }
    if ($priority !== $currentPriority) {
        $historyParts[] = 'Priorita změněna na „' . formSubmissionPriorityLabel($priority) . '“.';
    }
    if ($labels !== $currentLabels) {
        $historyParts[] = $labels !== ''
            ? 'Štítky upraveny na „' . $labels . '“.'
            : 'Štítky byly vyčištěny.';
    }
    if (($assignedUserId ?? 0) !== ($currentAssignedUserId ?? 0)) {
        if ($assignedUserId === null) {
            $historyParts[] = 'Přiřazení řešiteli bylo zrušeno.';
        } elseif ($quickAction !== 'take') {
            $historyParts[] = 'Změněn přiřazený řešitel.';
        }
    }
    if ($internalNote !== $currentInternalNote) {
        $historyParts[] = $internalNote !== ''
            ? 'Interní poznámka byla upravena.'
            : 'Interní poznámka byla smazána.';
    }
    if ($historyParts) {
        $reference = formSubmissionReference($form, $submission);
        $pdo->prepare('UPDATE cms_form_submissions
            SET reference_code = ?, status = ?, priority = ?, labels = ?, assigned_user_id = ?, internal_note = ?, updated_at = NOW()
            WHERE id = ? AND form_id = ?')
            ->execute([$reference, $status, $priority, $labels, $assignedUserId, $internalNote, $submissionId, $formId]);
        formSubmissionHistoryCreate($pdo, $submissionId, currentUserId(), 'workflow', implode(' ', $historyParts));
        logAction('form_submission_update', 'id=' . $submissionId . ' status=' . $status . ' priority=' . $priority);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($quickAction === '' && $submissionId) {
        $_SESSION['form_inbox_draft'][$submissionId] = [
            'labels' => is_string($_POST['labels'] ?? null) ? mb_substr($_POST['labels'], 0, 1000) : '',
            'note' => is_string($_POST['internal_note'] ?? null) ? mb_substr($_POST['internal_note'], 0, 65535) : '',
        ];
    }
    $_SESSION['admin_content_error'] = $e instanceof InvalidArgumentException ? $failure : 'Uložení selhalo. Zkontrolujte aktuální stav odpovědi.';
    header('Location: ' . $redirect);
    exit;
}

if ($historyParts) {
    $_SESSION['admin_content_status'] = 'Workflow odpovědi formuláře byl aktualizován.';
    formInboxNotify($form, 'workflow_updated', array_merge($submission, [
        'reference_code' => $reference, 'status' => $status, 'priority' => $priority, 'labels' => $labels,
        'assigned_user_id' => $assignedUserId, 'updated_at' => date('Y-m-d H:i:s'),
    ]), $inbox['fields'], ['quick_action' => $quickAction, 'changes' => $historyParts]);
} else {
    $_SESSION['admin_content_status'] = 'Údaje se nezměnily.';
}
header('Location: ' . ($historyParts ? appendUrlQuery($redirect, ['ok' => 1]) : $redirect));
exit;
