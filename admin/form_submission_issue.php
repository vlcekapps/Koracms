<?php

require_once __DIR__ . '/../db.php';
requireCapability('settings_manage', 'Přístup odepřen. GitHub bridge mohou spravovat jen správci webu.');
requireModuleEnabled('forms');
requireHttpMethods(['POST']);
verifyCsrf();

$submissionId = inputInt('post', 'id');
$redirect = internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? trim($_POST['redirect']) : '', BASE_URL . '/admin/forms.php');
$issueAction = is_string($_POST['issue_action'] ?? null) ? trim($_POST['issue_action']) : '';

if (!in_array($issueAction, ['create', 'link'], true)) {
    header('Location: ' . appendUrlQuery($redirect, ['issue' => 'invalid_action']));
    exit;
}

if ($submissionId === null) {
    header('Location: ' . appendUrlQuery($redirect, ['issue' => 'missing']));
    exit;
}

$pdo = db_connect();
$existingIssueUrl = is_string($_POST['existing_issue_url'] ?? null) ? trim($_POST['existing_issue_url']) : '';
$issueDraft = githubIssueDraftValues($_POST);

$saveIssue = static function () use ($pdo, $submissionId, $issueAction, $existingIssueUrl, $issueDraft): string {
    $submissionStmt = $pdo->prepare("SELECT * FROM cms_form_submissions WHERE id = ?");
    $submissionStmt->execute([$submissionId]);
    $submission = $submissionStmt->fetch();
    if (!$submission) {
        return 'missing';
    }
    if (formSubmissionHasGitHubIssueData($submission)) {
        return 'exists';
    }

    $formStmt = $pdo->prepare("SELECT * FROM cms_forms WHERE id = ?");
    $formStmt->execute([(int)$submission['form_id']]);
    $form = $formStmt->fetch();
    if (!$form) {
        return 'missing';
    }

    $created = $issueAction === 'create';
    $event = $created ? 'github_issue_created' : 'github_issue_linked';
    $review = githubIssueWebhookReview($form, $event, $submissionId);
    $reviewMatches = $review === ($_POST['issue_webhook_review'] ?? '');
    $labels = [];
    if (!$created) {
        $issue = githubIssueParseUrl($existingIssueUrl);
        $linkConfirmField = 'confirm_form_submission_issue_link_' . $submissionId;
        if ($issue === null || !$reviewMatches || ($review !== '' && ($_POST[$linkConfirmField] ?? null) !== '1')) {
            githubIssueLinkDraftStore($submissionId, $existingIssueUrl);
            if ($issue === null) {
                return 'invalid_link';
            }
            return $reviewMatches ? 'link_confirm_required' : 'link_review_changed';
        }
    } else {
        $issueConfirmField = 'confirm_form_submission_issue_create_' . $submissionId;
        $issueErrorFields = githubIssueDraftErrorFields($issueDraft, $issueConfirmField, $_POST[$issueConfirmField] ?? null);
        if ($issueErrorFields !== []) {
            githubIssueDraftStore($submissionId, $issueDraft, $issueErrorFields);
            return array_diff($issueErrorFields, [$issueConfirmField]) !== [] ? 'invalid' : 'confirm_required';
        }
        if (!$reviewMatches) {
            githubIssueDraftStore($submissionId, $issueDraft);
            return 'review_changed';
        }
        if (!githubIssueBridgeReady()) {
            githubIssueDraftStore($submissionId, $issueDraft);
            return 'not_ready';
        }
        $labels = array_values(array_filter(
            array_map('trim', explode(',', $issueDraft['labels'])),
            static fn (string $label): bool => $label !== ''
        ));
        githubIssueDraftStore($submissionId, $issueDraft);
        $result = githubIssueCreate(
            normalizeGitHubRepository($issueDraft['repository']),
            trim($issueDraft['title']),
            trim($issueDraft['body']),
            $labels
        );
        if (!$result['ok']) {
            return 'failed';
        }
        $issue = ['repository' => $result['repository'], 'number' => $result['number'], 'url' => $result['url']];
    }

    try {
        $saved = githubIssueSaveLink($pdo, $submissionId, $issue, $created);
    } catch (\Throwable $e) {
        koraLog('warning', 'GitHub issue link not committed', ['submission_id' => $submissionId, 'created' => $created]);
        githubIssueLinkDraftStore($submissionId, $issue['url']);
        return $created ? 'created_unlinked' : 'link_failed';
    }
    if (!$saved) {
        if ($created) {
            githubIssueLinkDraftStore($submissionId, $issue['url']);
            return 'created_unlinked';
        }
        return 'exists';
    }

    githubIssueDraftPull($submissionId);
    githubIssueLinkDraftPull($submissionId);
    logAction(
        'form_submission_github_issue_' . $issueAction,
        'id=' . $submissionId . ' repo=' . $issue['repository'] . ' number=' . $issue['number']
    );

    if ($review !== '') {
        try {
            $fieldsStmt = $pdo->prepare("SELECT * FROM cms_form_fields WHERE form_id = ? ORDER BY sort_order, id");
            $fieldsStmt->execute([(int)$submission['form_id']]);
            $fieldsByName = array_column($fieldsStmt->fetchAll(), null, 'name');
            $submissionData = json_decode((string)($submission['data'] ?? ''), true);
            $sent = dispatchFormWebhook(
                $form,
                $event,
                array_merge($submission, [
                    'github_issue_repository' => $issue['repository'],
                    'github_issue_number' => $issue['number'],
                    'github_issue_url' => $issue['url'],
                    'updated_at' => date('Y-m-d H:i:s'),
                ]),
                $fieldsByName,
                is_array($submissionData) ? $submissionData : [],
                $created ? $issue + ['labels' => $labels] : $issue
            );
        } catch (\Throwable $e) {
            koraLog('warning', 'GitHub issue webhook failed', ['submission_id' => $submissionId]);
            $sent = false;
        }
        if (!$sent) {
            return 'webhook_failed';
        }
    }
    return $created ? 'created' : 'linked';
};

if (!githubIssueSubmissionLock($pdo, $submissionId, true)) {
    if ($issueAction === 'link') {
        githubIssueLinkDraftStore($submissionId, $existingIssueUrl);
        $issueStatus = 'link_busy';
    } else {
        githubIssueDraftStore($submissionId, $issueDraft);
        $issueStatus = 'busy';
    }
} else {
    try {
        $issueStatus = $saveIssue();
    } finally {
        githubIssueSubmissionLock($pdo, $submissionId, false);
    }
}
header('Location: ' . appendUrlQuery($redirect, ['issue' => $issueStatus]));
exit;
