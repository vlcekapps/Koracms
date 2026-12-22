<?php

require_once __DIR__ . '/../db.php';
requireCapability('content_manage_shared', 'Přístup odepřen.');
requireModuleEnabled('forms');
requireHttpMethods(['POST']);
verifyCsrf();

$formId = inputInt('post', 'form_id');
$redirect = internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? $_POST['redirect'] : '', BASE_URL . '/admin/forms.php');
$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$selection = formInboxSelection($_POST['ids'] ?? null, $_POST['submission_review'] ?? null);
$bulkActionConfirmed = isset($_POST['confirm_form_submissions_bulk_action'])
    && $_POST['confirm_form_submissions_bulk_action'] === '1';

if (!$bulkActionConfirmed) {
    header('Location: ' . appendUrlQuery($redirect, ['error' => 'bulk_confirm_required']));
    exit;
}
if (!$selection || !$formId || ($action !== 'delete' && !isset(formSubmissionStatusDefinitions()[$action]))) {
    $_SESSION['admin_content_error'] = 'Zkontrolujte výběr odpovědí na aktuální stránce a zvolenou akci. Nic se nezměnilo.';
    header('Location: ' . $redirect);
    exit;
}

$pdo = db_connect();
$changed = [];
try {
    $pdo->beginTransaction();
    $inbox = lockFormInbox($pdo, $formId, $selection);
    if ($inbox === null) {
        $pdo->rollBack();
        $_SESSION['admin_content_error'] = 'Některá odpověď se změnila, není dostupná nebo patří jinému formuláři. Nic se nezměnilo. Vyberte odpovědi znovu.';
        header('Location: ' . $redirect);
        exit;
    }
    if ($action === 'delete') {
        $changed = $inbox['rows'];
        $ids = array_keys($changed);
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("DELETE FROM cms_form_submission_history WHERE submission_id IN ($marks)")->execute($ids);
        $stmt = $pdo->prepare("DELETE FROM cms_form_submissions WHERE form_id = ? AND id IN ($marks)");
        $stmt->execute([$formId, ...$ids]);
        if ($stmt->rowCount() !== count($ids)) {
            throw new RuntimeException('Unexpected form delete count');
        }
        logAction('form_submission_bulk_delete', 'form_id=' . $formId . ' ids=' . implode(',', $ids));
    } else {
        $stmt = $pdo->prepare('UPDATE cms_form_submissions SET status = ?, updated_at = NOW() WHERE id = ? AND form_id = ?');
        foreach ($inbox['rows'] as $id => $row) {
            if ($row['status'] === $action) {
                continue;
            }
            $stmt->execute([$action, $id, $formId]);
            formSubmissionHistoryCreate(
                $pdo,
                $id,
                currentUserId(),
                'bulk_workflow',
                'Stav odpovědi byl hromadně změněn na „' . formSubmissionStatusLabel($action) . '“.'
            );
            $changed[$id] = array_merge($row, ['status' => $action, 'updated_at' => date('Y-m-d H:i:s')]);
        }
        if ($changed) {
            logAction('form_submission_bulk_update', 'status=' . $action . ' ids=' . implode(',', array_keys($changed)));
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION['admin_content_error'] = 'Hromadnou akci se nepodařilo dokončit. Zkontrolujte stav odpovědí.';
    header('Location: ' . $redirect);
    exit;
}

foreach ($changed as $row) {
    if ($action === 'delete') {
        formDeleteUploadedFilesFromSubmissionData(json_decode((string)$row['data'], true));
    } else {
        formInboxNotify($inbox['form'], 'workflow_updated', $row, $inbox['fields'], ['bulk' => true, 'status' => $action]);
    }
}
$_SESSION['admin_content_status'] = !$changed ? 'Všechny vybrané odpovědi už mají zvolený stav.'
    : ($action === 'delete' ? 'Počet smazaných odpovědí: ' : 'Počet změněných odpovědí: ') . count($changed) . '.';
header('Location: ' . appendUrlQuery($redirect, ['ok' => 1]));
exit;
