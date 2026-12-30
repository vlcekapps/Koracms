<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/../lib/form_definition.php';
requireCapability('content_manage_shared', 'Přístup odepřen.');
requireModuleEnabled('forms');

/**
 * @param array<string, mixed> $field
 */
function renderAdminFormSubmissionValue(array $field, mixed $value): string
{
    $displayValue = trim(formSubmissionDisplayValueForField($field, $value));
    if ($displayValue === '') {
        return '–';
    }

    return nl2br(h($displayValue));
}

/**
 * @param array<string,mixed> $field
 * @return array{html:string,available:array<int,array<string,mixed>>}
 */
function adminFormSubmissionFiles(array $field, mixed $value, int $submissionId): array
{
    if ($value === null || $value === '' || $value === []) {
        return ['html' => '–', 'available' => []];
    }

    $fieldName = (string)($field['name'] ?? '');
    $label = trim((string)($field['label'] ?? '')) ?: $fieldName;
    $unavailable = 'Příloha není dostupná. Požádejte správce o kontrolu souboru v záloze.';
    $rows = [];
    $available = [];
    foreach (formSubmissionFileItems($value) as $index => $item) {
        $name = safeDownloadName(str_replace('\\', '/', $item['original_name'] ?? ''), 'Soubor bez názvu');
        $number = $index + 1;
        $path = formSubmissionFileDownloadPath($submissionId, $fieldName, $index);
        if ($path === '' || formSubmissionAvailableFile($item) === null) {
            $rows[] = '<li>' . h($name) . ' (příloha č. ' . $number . '): <strong>' . $unavailable . '</strong></li>';
            continue;
        }

        $available[$index] = ['original_name' => $name] + $item;
        $rows[] = '<li><a href="' . h(BASE_URL . $path) . '">Stáhnout ' . h($name)
            . ' (<span class="sr-only">' . h($label) . ', </span>příloha č. ' . $number . ')</a></li>';
    }

    return ['html' => $rows === [] ? $unavailable : '<ul>' . implode('', $rows) . '</ul>', 'available' => $available];
}

$pdo = db_connect();
$submissionId = inputInt('get', 'id');
$formId = inputInt('get', 'form_id');
$inboxPath = BASE_URL . '/admin/form_submissions.php';
$returnTarget = internalRedirectTarget(is_string($_GET['redirect'] ?? null) ? $_GET['redirect'] : '', '');
$inboxParams = [];
if (parse_url($returnTarget, PHP_URL_PATH) === $inboxPath) {
    parse_str((string)parse_url($returnTarget, PHP_URL_QUERY), $inboxParams);
}
$inboxReturn = static function (?int $id) use ($inboxParams, $inboxPath): string {
    if ($id === null) {
        return BASE_URL . '/admin/forms.php';
    }
    if (($inboxParams['id'] ?? null) !== (string)$id) {
        return appendUrlQuery($inboxPath, ['id' => $id, 'status' => 'all']);
    }
    // Keep filters, not a stale export, error or success state.
    $keys = ['id', 'status', 'redirect', 'priority', 'assigned', 'github', 'q', 'strana'];
    return appendUrlQuery($inboxPath, array_filter(array_intersect_key($inboxParams, array_flip($keys)), 'is_string'));
};

if ($submissionId === null) {
    header('Location: ' . $inboxReturn($formId));
    exit;
}

$submissionStmt = $pdo->prepare(
    "SELECT s.*,
            (SELECT COALESCE(MAX(h.id),0) FROM cms_form_submission_history h WHERE h.submission_id = s.id) AS history_revision,
            f.title AS form_title,
            f.slug AS form_slug,
            f.is_active AS form_is_active,
            f.submitter_email_field AS form_submitter_email_field,
            f.webhook_enabled AS form_webhook_enabled,
            f.webhook_url AS form_webhook_url,
            f.webhook_events AS form_webhook_events,
            u.email AS assigned_email,
            u.first_name AS assigned_first_name,
            u.last_name AS assigned_last_name,
            u.nickname AS assigned_nickname,
            u.role AS assigned_role,
            u.is_superadmin AS assigned_is_superadmin
     FROM cms_form_submissions s
     INNER JOIN cms_forms f ON f.id = s.form_id
     LEFT JOIN cms_users u ON u.id = s.assigned_user_id
     WHERE s.id = ?"
);
$submissionStmt->execute([$submissionId]);
$submission = $submissionStmt->fetch() ?: null;

if (!$submission || (isset($_GET['form_id']) && (int)$submission['form_id'] !== $formId)) {
    $_SESSION['admin_content_error'] = 'Odpověď není v tomto formuláři dostupná. Vyberte odpověď znovu.';
    header('Location: ' . $inboxReturn($formId));
    exit;
}

$formId = (int)$submission['form_id'];
$redirect = $inboxReturn($formId);
$overview = ($inboxParams['id'] ?? null) === (string)$formId && is_string($inboxParams['redirect'] ?? null)
    ? formOverviewReturn(internalRedirectTarget($inboxParams['redirect'], ''))
    : BASE_URL . '/admin/forms.php';
$editUrl = appendUrlQuery('form_form.php', ['id' => $formId, 'redirect' => $overview !== BASE_URL . '/admin/forms.php' ? $overview : null]);
$selfRedirect = BASE_URL . '/admin/form_submission.php?id=' . (int)$submission['id']
    . '&form_id=' . $formId
    . '&redirect=' . rawurlencode($redirect);

$fieldsStmt = $pdo->prepare("SELECT * FROM cms_form_fields WHERE form_id = ? ORDER BY sort_order, id");
$fieldsStmt->execute([$formId]);
$fields = $fieldsStmt->fetchAll();
$fieldsByName = [];
foreach ($fields as $field) {
    $fieldName = trim((string)($field['name'] ?? ''));
    if ($fieldName !== '') {
        $fieldsByName[$fieldName] = $field;
    }
}
$submissionData = json_decode((string)($submission['data'] ?? ''), true);
$submissionDataInvalid = !is_array($submissionData);
if ($submissionDataInvalid) {
    $submissionData = [];
}
// Older submissions can contain attachments from a field that has since been removed.
$displayFields = $fields;
foreach ($submissionData as $fieldName => $value) {
    if (!is_string($fieldName) || isset($fieldsByName[$fieldName])) {
        continue;
    }
    foreach (formSubmissionFileItems($value) as $item) {
        if (array_key_exists('stored_name', $item) || array_key_exists('url', $item)) {
            $displayFields[] = ['field_type' => 'file', 'name' => $fieldName, 'label' => 'Původní přílohy: ' . $fieldName];
            break;
        }
    }
}
$fileHtml = [];
$issueData = $submissionData;
foreach ($displayFields as $field) {
    if (normalizeFormFieldType((string)($field['field_type'] ?? '')) === 'file') {
        $fieldName = (string)$field['name'];
        $files = adminFormSubmissionFiles($field, $submissionData[$fieldName] ?? null, $submissionId);
        $fileHtml[$fieldName] = $files['html'];
        $issueData[$fieldName] = $files['available'];
    }
}
$assignableUsers = formSubmissionAssignableUsers($pdo);
$assignedId = (int)($submission['assigned_user_id'] ?? 0);
$unavailableAssignee = $assignedId > 0 && !in_array($assignedId, array_map('intval', array_column($assignableUsers, 'id')), true);
$assigneeLabel = trim((string)($submission['assigned_email'] ?? '')) !== ''
    ? formSubmissionAssigneeDisplayName([
        'email' => (string)($submission['assigned_email'] ?? ''),
        'first_name' => (string)($submission['assigned_first_name'] ?? ''),
        'last_name' => (string)($submission['assigned_last_name'] ?? ''),
        'nickname' => (string)($submission['assigned_nickname'] ?? ''),
        'role' => (string)($submission['assigned_role'] ?? ''),
        'is_superadmin' => (int)($submission['assigned_is_superadmin'] ?? 0),
    ])
    : ($assignedId > 0 ? 'Řešitel č. ' . $assignedId : 'Nepřiřazeno');
$statusDefinitions = formSubmissionStatusDefinitions();
$priorityDefinitions = formSubmissionPriorityDefinitions();
$normalizedLabels = formSubmissionNormalizeLabels((string)($submission['labels'] ?? ''));
$historyEntries = formSubmissionHistoryEntries($pdo, $submissionId);
$replyRecipient = formSubmissionRecipient([
    'submitter_email_field' => (string)($submission['form_submitter_email_field'] ?? ''),
], $fieldsByName, $submissionData);
$replySubject = trim((string)($submission['form_title'] ?? '')) !== ''
    ? 'Re: ' . trim((string)$submission['form_title']) . ' (' . formSubmissionReference([
        'title' => (string)($submission['form_title'] ?? ''),
        'slug' => (string)($submission['form_slug'] ?? ''),
    ], $submission) . ')'
    : 'Re: odpověď formuláře';
$replyMessage = "Dobrý den,\n\nreagujeme na vaše hlášení "
    . formSubmissionReference([
        'title' => (string)($submission['form_title'] ?? ''),
        'slug' => (string)($submission['form_slug'] ?? ''),
    ], $submission)
    . ".\n\n";
$formMeta = [
    'id' => $formId,
    'title' => (string)($submission['form_title'] ?? ''),
    'slug' => (string)($submission['form_slug'] ?? ''),
    'webhook_enabled' => (int)($submission['form_webhook_enabled'] ?? 0),
    'webhook_url' => (string)($submission['form_webhook_url'] ?? ''),
    'webhook_events' => (string)($submission['form_webhook_events'] ?? ''),
];
$review = formInboxReview($formMeta, $submission);
$workflowDraft = $_SESSION['form_inbox_draft'][$submissionId] ?? null;
unset($_SESSION['form_inbox_draft'][$submissionId]);
$replyWebhookEnabled = githubIssueWebhookReview($formMeta, 'reply_sent', $submissionId) !== '';
$replyReview = formInboxReview($formMeta, $submission, (string)($replyRecipient['email'] ?? ''));
$githubIssueDraftRepository = githubIssueBridgeRepository();
$githubIssueDraftLabels = githubIssueLabelsCsv(githubIssueLabelsFromSubmission($submission));
$githubIssueDraftTitle = githubIssueDefaultTitle($formMeta, $submission, $fieldsByName, $issueData);
$githubIssueDraftBody = githubIssueDefaultBody($formMeta, $submission, $fieldsByName, $issueData);
$linkedIssue = formSubmissionGitHubIssue($submission);
$invalidIssueLink = $linkedIssue === null && formSubmissionHasGitHubIssueData($submission);
$currentAdminUserId = currentUserId();
$canManageFormIntegrations = currentUserHasCapability('settings_manage');
$replyStatus = is_string($_GET['reply'] ?? null) ? $_GET['reply'] : '';
$replyConfirmField = 'confirm_form_submission_reply_send_' . $submissionId;
$replyConfirmId = 'confirm-form-submission-reply-send-' . $submissionId;
$replyReviewId = 'form-submission-reply-review-' . $submissionId;
$replyConfirmErrorId = 'confirm-form-submission-reply-send-' . $submissionId . '-error';
$replyFormErrorId = 'form-submission-reply-form-error';
$replyFlash = adminReplyFlashPull('form_submission', $submissionId);
$replyHasFlash = in_array($replyStatus, ['invalid', 'confirm_required', 'failed', 'conflict', 'uncertain'], true) && $replyFlash !== [];
$replyFlashErrorFields = $replyHasFlash ? $replyFlash['error_fields'] : [];
$replyFieldErrors = match ($replyStatus) {
    'invalid' => $replyFlashErrorFields !== [] ? $replyFlashErrorFields : ['reply_subject', 'reply_message'],
    'confirm_required' => $replyFlashErrorFields !== [] ? $replyFlashErrorFields : [$replyConfirmField],
    default => [],
};
if ($replyHasFlash) {
    $replySubject = (string)$replyFlash['subject'];
    $replyMessage = (string)$replyFlash['message'];
}
$replyHasFormError = in_array($replyStatus, ['invalid', 'confirm_required', 'failed', 'conflict', 'uncertain'], true);
$issueStatus = is_string($_GET['issue'] ?? null) ? trim($_GET['issue']) : '';
$issueConfirmField = 'confirm_form_submission_issue_create_' . $submissionId;
$issueConfirmId = 'confirm-form-submission-issue-create-' . $submissionId;
$issueReviewId = 'form-submission-issue-review-' . $submissionId;
$issueConfirmErrorId = $issueConfirmId . '-error';
$issueFormErrorId = 'github-issue-form-error';
$issueHasFormError = in_array($issueStatus, ['invalid', 'confirm_required', 'not_ready', 'failed', 'invalid_action', 'busy', 'review_changed'], true);
$issueFlash = $canManageFormIntegrations && ($issueHasFormError || $issueStatus === 'created_unlinked') ? githubIssueDraftPull($submissionId) : [];
$issueHasFlash = $issueFlash !== [];
$issueFieldErrors = $issueHasFlash ? $issueFlash['error_fields'] : match ($issueStatus) {
    'invalid' => ['github_issue_repository', 'github_issue_title', 'github_issue_body'],
    'confirm_required' => [$issueConfirmField],
    default => [],
};
if ($issueHasFlash) {
    $githubIssueDraftRepository = $issueFlash['draft']['repository'];
    $githubIssueDraftTitle = $issueFlash['draft']['title'];
    $githubIssueDraftBody = $issueFlash['draft']['body'];
    $githubIssueDraftLabels = $issueFlash['draft']['labels'];
}
$issueCreateReview = githubIssueWebhookReview($formMeta, 'github_issue_created', $submissionId);
$issueLinkReview = githubIssueWebhookReview($formMeta, 'github_issue_linked', $submissionId);
$issueWebhookHost = (string)parse_url($formMeta['webhook_url'], PHP_URL_HOST);
$linkConfirmField = 'confirm_form_submission_issue_link_' . $submissionId;
$linkConfirmId = 'confirm-form-submission-issue-link-' . $submissionId;
$linkConfirmErrorId = $linkConfirmId . '-error';
$linkHasFormError = in_array($issueStatus, ['invalid_link', 'link_confirm_required', 'link_review_changed', 'link_failed', 'link_busy', 'created_unlinked'], true);
$existingIssueUrl = $canManageFormIntegrations && $linkHasFormError ? githubIssueLinkDraftPull($submissionId) : '';
$existingIssueFieldErrors = match ($issueStatus) {
    'invalid_link' => ['existing_issue_url'],
    'link_confirm_required' => [$linkConfirmField],
    default => [],
};
$replyFieldErrorMessages = inboxReplyErrors($replySubject, $replyMessage) + [
    'reply_subject' => 'Zadejte předmět odpovědi, aby příjemce poznal, k jakému hlášení se vracíte.',
    'reply_message' => 'Doplňte text odpovědi. Nestačí prázdná zpráva.',
    $replyConfirmField => 'Před odesláním potvrďte, že jste zkontrolovali příjemce, předmět, text a uvedené externí účinky.',
];
$issueFieldErrorMessages = [
    'github_issue_repository' => 'Zadejte repozitář ve formátu owner/repo, například vlcekapps/Koracms.',
    'github_issue_title' => 'Doplňte název issue, aby šlo problém na GitHubu rychle rozpoznat.',
    'github_issue_body' => 'Doplňte text issue s popisem problému, očekávaným chováním nebo dalším krokem.',
    'existing_issue_url' => 'Zadejte úplnou adresu issue ve tvaru https://github.com/owner/repo/issues/123.',
    $linkConfirmField => 'Potvrďte kontrolu adresy a odeslání údajů externí službě.',
    $issueConfirmField => 'Před přímým odesláním potvrďte kontrolu repozitáře, názvu, textu, štítků a uvedených externích účinků.',
];
$deleteError = is_string($_GET['delete_error'] ?? null) ? trim($_GET['delete_error']) : '';
if (isset($_GET['delete_error_id']) && inputInt('get', 'delete_error_id') !== $submissionId) {
    $deleteError = '';
}
$deleteConfirmError = $deleteError === 'confirm_required';
$deleteErrorMessage = match ($deleteError) {
    'confirm_required' => 'Odpověď formuláře nejde smazat bez potvrzení kontroly dopadu. U pole Potvrzení smazání je konkrétní nápověda.',
    'changed' => 'Odpověď se změnila nebo už není dostupná. Nic nebylo smazáno. Zkontrolujte aktuální údaje.',
    'failed' => 'Smazání se nepodařilo dokončit. Zkontrolujte aktuální stav odpovědi.',
    'invalid' => 'Odpověď formuláře nejde smazat, protože už není dostupná. Vraťte se na seznam odpovědí a vyberte položku znovu.',
    default => '',
};
$deleteConfirmField = 'confirm_form_submission_delete_' . (int)$submission['id'];
$deleteConfirmId = 'confirm-form-submission-delete-' . (int)$submission['id'];
$deleteReviewId = 'form-submission-delete-review-' . (int)$submission['id'];
$deleteFieldErrorId = 'confirm-form-submission-delete-' . (int)$submission['id'] . '-error';
$deleteErrorFields = $deleteConfirmError ? [$deleteConfirmField] : [];
$deleteReference = formSubmissionReference($formMeta, $submission);
$deleteUploadedFileCount = count(formCollectUploadedFilesFromSubmissionData($submissionData));
$deleteHistoryCount = count($historyEntries);

adminHeader('Detail odpovědi formuláře');
?>

<?php if ($replyStatus === 'sent'): ?>
  <p class="success" role="status" aria-atomic="true">Odpověď odesílateli byla úspěšně odeslána.</p>
<?php elseif ($replyStatus === 'missing'): ?>
  <p class="error" role="alert" aria-atomic="true">U této odpovědi není dostupná žádná platná e-mailová adresa pro odpověď.</p>
<?php elseif ($replyStatus === 'invalid'): ?>
  <p id="<?= h($replyFormErrorId) ?>" class="error" role="alert" aria-atomic="true">Odpověď nejde odeslat, protože chybí povinný obsah nebo potvrzení kontroly. U zvýrazněných polí je konkrétní nápověda.</p>
<?php elseif ($replyStatus === 'confirm_required'): ?>
  <p id="<?= h($replyFormErrorId) ?>" class="error" role="alert" aria-atomic="true">Odpověď nejde odeslat bez potvrzení kontroly příjemce, obsahu a uvedených externích účinků. U pole Potvrzení odeslání je konkrétní nápověda.</p>
<?php elseif ($replyStatus === 'conflict'): ?>
  <p id="<?= h($replyFormErrorId) ?>" class="error" role="alert" aria-atomic="true">Odpověď, příjemce nebo nastavení formuláře se změnily. E-mail nebyl odeslán. Než odeslání znovu potvrdíte, zkontrolujte historii a příjemce.</p>
<?php elseif ($replyStatus === 'uncertain'): ?>
  <p id="<?= h($replyFormErrorId) ?>" class="error" role="alert" aria-atomic="true">E-mail již mohl odejít. Před opakováním ověřte doručení u příjemce.</p>
<?php elseif ($replyStatus === 'failed'): ?>
  <p id="<?= h($replyFormErrorId) ?>" class="error" role="alert" aria-atomic="true">Odpověď se nepodařilo odeslat. Rozepsaný obsah zůstal zachovaný; před dalším pokusem jej zkontrolujte a znovu potvrďte odeslání.</p>
<?php endif; ?>
<?php if (isset($_GET['issue']) && $_GET['issue'] === 'created'): ?>
  <p class="success" role="status">GitHub issue bylo úspěšně vytvořeno a připojeno k tomuto hlášení.</p>
<?php elseif (isset($_GET['issue']) && $_GET['issue'] === 'linked'): ?>
  <p class="success" role="status">Existující GitHub issue bylo k tomuto hlášení úspěšně připojeno.</p>
<?php elseif (isset($_GET['issue']) && $_GET['issue'] === 'exists'): ?>
  <p class="error" role="alert">Toto hlášení už má GitHub issue připojené.</p>
<?php elseif (isset($_GET['issue']) && $_GET['issue'] === 'invalid'): ?>
  <p id="<?= h($issueFormErrorId) ?>" class="error" role="alert" aria-atomic="true">Před vytvořením GitHub issue doplňte repozitář, název i text. U dotčených polí a případného chybějícího potvrzení je konkrétní nápověda.</p>
<?php elseif ($issueStatus === 'confirm_required'): ?>
  <p id="<?= h($issueFormErrorId) ?>" class="error" role="alert" aria-atomic="true">GitHub issue nebylo odesláno. Potvrďte kontrolu návrhu a externích účinků; rozepsaná pole zůstala zachovaná.</p>
<?php elseif ($issueStatus === 'invalid_action'): ?>
  <p id="<?= h($issueFormErrorId) ?>" class="error" role="alert" aria-atomic="true">Neplatná akce GitHub bridge. Vraťte se k návrhu a použijte tlačítko pro vytvoření nebo připojení issue.</p>
<?php elseif (isset($_GET['issue']) && $_GET['issue'] === 'invalid_link'): ?>
  <p id="github-link-error" class="error" role="alert" aria-atomic="true">Zadejte platnou adresu existujícího GitHub issue. U pole je doplněná konkrétní nápověda.</p>
<?php elseif ($issueStatus === 'link_confirm_required'): ?>
  <p id="github-link-error" class="error" role="alert" aria-atomic="true">Issue nebylo připojeno. Potvrďte kontrolu údajů pro externí službu.</p>
<?php elseif ($issueStatus === 'link_review_changed'): ?>
  <p id="github-link-error" class="error" role="alert" aria-atomic="true">Nastavení webhooku se změnilo. Před připojením issue zkontrolujte aktuální údaje.</p>
<?php elseif ($issueStatus === 'review_changed'): ?>
  <p id="<?= h($issueFormErrorId) ?>" class="error" role="alert" aria-atomic="true">Nastavení webhooku se změnilo. Zkontrolujte návrh a nové podmínky odeslání.</p>
<?php elseif ($issueStatus === 'link_busy' || $issueStatus === 'busy'): ?>
  <p id="<?= $issueStatus === 'busy' ? h($issueFormErrorId) : 'github-link-error' ?>" class="error" role="alert" aria-atomic="true">Toto hlášení už někdo zpracovává. Před dalším pokusem ověřte, zda již není připojené issue.</p>
<?php elseif ($issueStatus === 'link_failed'): ?>
  <p id="github-link-error" class="error" role="alert" aria-atomic="true">Připojení issue se nepodařilo uložit. Zkontrolujte adresu a zkuste to znovu.</p>
<?php elseif ($issueStatus === 'created_unlinked'): ?>
  <p id="github-link-error" class="error" role="alert" aria-atomic="true">
    Issue na GitHubu vzniklo, ale uložení odkazu se nepodařilo potvrdit. Nevytvářejte další issue.
    <?php if ($existingIssueUrl !== ''): ?>Adresa: <?= h($existingIssueUrl) ?>.<?php endif; ?>
    Zkontrolujte vazbu v hlášení a případně použijte formulář pro připojení existujícího issue.
  </p>
<?php elseif ($issueStatus === 'webhook_failed'): ?>
  <p class="error" role="alert" aria-atomic="true">Odkaz na issue je uložený, doručení webhooku se nepodařilo potvrdit. Akci neopakujte, zkontrolujte externí službu.</p>
<?php elseif (isset($_GET['issue']) && $_GET['issue'] === 'not_ready'): ?>
  <p id="<?= h($issueFormErrorId) ?>" class="error" role="alert" aria-atomic="true">Přímé vytvoření GitHub issue teď není dostupné. Zkontrolujte nastavení mostu a přístupový token. Návrh zůstal zachovaný; odeslání je nutné znovu potvrdit.</p>
<?php elseif (isset($_GET['issue']) && $_GET['issue'] === 'failed'): ?>
  <p id="<?= h($issueFormErrorId) ?>" class="error" role="alert" aria-atomic="true">
    Vytvoření GitHub issue se nepodařilo potvrdit. Návrh zůstal zachovaný. Před dalším pokusem zkontrolujte repozitář na GitHubu, zda issue už nevzniklo, a případně připojte jeho adresu níže. Zabráníte tak duplicitě po přerušení spojení.
  </p>
<?php elseif (isset($_GET['issue']) && $_GET['issue'] === 'missing'): ?>
  <p class="error" role="alert">Požadované hlášení se nepodařilo najít.</p>
<?php endif; ?>
<?php if ($deleteErrorMessage !== ''): ?>
  <p id="form-submission-delete-error" class="error" role="alert" aria-atomic="true"><?= h($deleteErrorMessage) ?>
    <?php if ($deleteError !== 'invalid'): ?><a href="#<?= h($deleteConfirmId) ?>">Přejít ke kontrole smazání odpovědi <?= h($deleteReference) ?></a><?php endif; ?>
  </p>
<?php endif; ?>

<div class="button-row">
  <a href="<?= h($redirect) ?>" class="btn">Zpět na odpovědi formuláře</a>
  <a href="<?= h($editUrl) ?>" class="btn">Upravit formulář</a>
  <?php if ((int)($submission['form_is_active'] ?? 0) === 1): ?>
    <a href="<?= h(formPublicPath(['id' => $formId, 'slug' => (string)$submission['form_slug']])) ?>" class="btn" target="_blank" rel="noopener noreferrer">Zobrazit formulář na webu<?= newWindowLinkSrOnlySuffix() ?></a>
  <?php endif; ?>
</div>

<div class="table-responsive" role="region" tabindex="0" aria-labelledby="submission-detail-caption">
<table>
  <caption id="submission-detail-caption" class="sr-only">Detail odpovědi formuláře</caption>
  <tbody>
    <tr>
      <th scope="row">Referenční kód</th>
      <td><strong><?= h(formSubmissionReference([
          'title' => (string)($submission['form_title'] ?? ''),
          'slug' => (string)($submission['form_slug'] ?? ''),
      ], $submission)) ?></strong></td>
    </tr>
    <tr>
      <th scope="row">Formulář</th>
      <td><?= h((string)$submission['form_title']) ?> (#<?= $formId ?>)</td>
    </tr>
    <tr>
      <th scope="row">Stav</th>
      <td><strong><?= h(formSubmissionStatusLabel((string)($submission['status'] ?? 'new'))) ?></strong></td>
    </tr>
    <tr>
      <th scope="row">Priorita</th>
      <td><strong><?= h(formSubmissionPriorityLabel((string)($submission['priority'] ?? 'medium'))) ?></strong></td>
    </tr>
    <tr>
      <th scope="row">Štítky</th>
      <td><?= h($normalizedLabels !== '' ? $normalizedLabels : '–') ?></td>
    </tr>
    <tr>
      <th scope="row">Přiřazeno</th>
      <td><?= h($assigneeLabel) ?></td>
    </tr>
    <tr>
      <th scope="row">Přijato</th>
      <td><time datetime="<?= h(str_replace(' ', 'T', (string)$submission['created_at'])) ?>"><?= formatCzechDate((string)$submission['created_at']) ?></time></td>
    </tr>
    <tr>
      <th scope="row">Aktualizováno</th>
      <td><time datetime="<?= h(str_replace(' ', 'T', (string)$submission['updated_at'])) ?>"><?= formatCzechDate((string)$submission['updated_at']) ?></time></td>
    </tr>
    <tr>
      <th scope="row">Otisk IP</th>
      <td><code><?= h((string)$submission['ip_hash']) ?></code></td>
    </tr>
    <tr>
      <th scope="row">Interní poznámka</th>
      <td><?= nl2br(h(trim((string)($submission['internal_note'] ?? '')) !== '' ? (string)$submission['internal_note'] : '–')) ?></td>
    </tr>
    <tr>
      <th scope="row">GitHub issue</th>
      <td>
        <?php if ($linkedIssue !== null): ?>
          <a href="<?= h($linkedIssue['url']) ?>" target="_blank" rel="noopener noreferrer"><?= h($linkedIssue['label']) ?><?= newWindowLinkSrOnlySuffix() ?></a>
        <?php elseif ($invalidIssueLink): ?>
          Neplatná vazba na GitHub issue
        <?php else: ?>
          –
        <?php endif; ?>
      </td>
    </tr>
  </tbody>
</table>
</div>

<h2>Odeslané údaje</h2>
<?php if ($submissionDataInvalid): ?>
  <p class="error">Údaje odpovědi nelze přečíst. Před dalším zpracováním požádejte správce o kontrolu zálohy.</p>
<?php endif; ?>
<div class="table-responsive" role="region" tabindex="0" aria-labelledby="submission-fields-caption">
<table>
  <caption id="submission-fields-caption" class="sr-only">Vyplněná pole odpovědi formuláře</caption>
  <tbody>
    <?php foreach ($displayFields as $field): ?>
      <?php if (!formFieldStoresSubmissionValue($field)): ?>
        <?php continue; ?>
      <?php endif; ?>
      <?php $fieldName = (string)($field['name'] ?? ''); ?>
      <tr>
        <th scope="row"><?= h((string)($field['label'] ?? $fieldName)) ?></th>
        <td>
          <?php if (isset($fileHtml[$fieldName])): ?>
            <?= $fileHtml[$fieldName] ?>
          <?php else: ?>
            <?= renderAdminFormSubmissionValue($field, $submissionData[$fieldName] ?? '') ?>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>

<h2>Rychlé kroky</h2>
<?php if (githubIssueWebhookReview($formMeta, 'workflow_updated', $submissionId) !== ''): ?>
  <p>Při změně údajů v rychlých krocích nebo ve workflow odešle webhook údaje z odpovědi na server <?= h($issueWebhookHost) ?>. Interní poznámka se nepřenáší.</p>
<?php endif; ?>
<?php if ($workflowDraft !== null): ?>
  <section aria-labelledby="workflow-draft-heading">
    <h3 id="workflow-draft-heading">Neuložený text pro porovnání</h3>
    <p>V editačních polích jsou aktuální uložené údaje. Před odchodem ze stránky si zkopírujte vlastní úpravy.</p>
    <p>Štítky: <?= h($workflowDraft['labels']) ?></p>
    <p>Interní poznámka: <?= nl2br(h($workflowDraft['note'])) ?></p>
  </section>
<?php endif; ?>
<form method="post" action="<?= BASE_URL ?>/admin/form_submission_action.php" class="admin-inline-form">
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <input type="hidden" name="id" value="<?= $submissionId ?>">
  <input type="hidden" name="form_id" value="<?= $formId ?>">
  <input type="hidden" name="submission_review" value="<?= h($review) ?>">
  <input type="hidden" name="redirect" value="<?= h($selfRedirect) ?>">
  <fieldset class="admin-inline-fieldset">
    <legend class="sr-only">Rychlé kroky pro odpověď <?= h($deleteReference) ?></legend>
    <div class="button-row">
      <?php $currentStatus = normalizeFormSubmissionStatus((string)($submission['status'] ?? 'new')); ?>
      <?php if ($currentAdminUserId !== null && $assignedId !== $currentAdminUserId): ?>
        <button type="submit" name="quick_action" value="take" class="btn">Převzít řešení<?= $currentStatus !== 'in_progress' ? ' a označit jako rozpracované' : '' ?></button>
      <?php endif; ?>
      <?php if ($currentStatus !== 'in_progress'): ?>
        <button type="submit" name="quick_action" value="start" class="btn">Označit jako rozpracované</button>
      <?php endif; ?>
      <?php if ($currentStatus !== 'resolved'): ?>
        <button type="submit" name="quick_action" value="resolve" class="btn">Označit jako vyřešené</button>
      <?php endif; ?>
      <?php if ($currentStatus !== 'closed'): ?>
        <button type="submit" name="quick_action" value="close" class="btn">Uzavřít hlášení</button>
      <?php endif; ?>
    </div>
  </fieldset>
</form>

<h2>Co můžete udělat</h2>
<form method="post" action="<?= BASE_URL ?>/admin/form_submission_action.php">
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <input type="hidden" name="id" value="<?= (int)$submission['id'] ?>">
  <input type="hidden" name="form_id" value="<?= (int)$formId ?>">
  <input type="hidden" name="submission_review" value="<?= h($review) ?>">
  <input type="hidden" name="redirect" value="<?= h($selfRedirect) ?>">
  <fieldset>
    <legend>Workflow hlášení</legend>
    <div class="form-submission-grid">
      <div>
        <label for="submission-status">Stav odpovědi</label>
        <select id="submission-status" name="status" class="form-submission-control">
          <?php foreach ($statusDefinitions as $statusKey => $statusDefinition): ?>
            <option value="<?= h($statusKey) ?>"<?= normalizeFormSubmissionStatus((string)($submission['status'] ?? 'new')) === $statusKey ? ' selected' : '' ?>>
              <?= h((string)$statusDefinition['label']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="submission-assigned-user">Přiřadit řešiteli</label>
        <select id="submission-assigned-user" name="assigned_user_id" class="form-submission-control">
          <option value="">Nepřiřazeno</option>
          <?php if ($unavailableAssignee): ?>
            <option value="<?= $assignedId ?>" selected><?= h($assigneeLabel) ?> (již není v nabídce, ponechat přiřazení)</option>
          <?php endif; ?>
          <?php foreach ($assignableUsers as $assigneeUser): ?>
            <option value="<?= (int)$assigneeUser['id'] ?>"<?= (int)($submission['assigned_user_id'] ?? 0) === (int)$assigneeUser['id'] ? ' selected' : '' ?>>
              <?= h(formSubmissionAssigneeDisplayName($assigneeUser)) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="submission-priority">Priorita</label>
        <select id="submission-priority" name="priority" class="form-submission-control">
          <?php foreach ($priorityDefinitions as $priorityKey => $priorityDefinition): ?>
            <option value="<?= h($priorityKey) ?>"<?= normalizeFormSubmissionPriority((string)($submission['priority'] ?? 'medium')) === $priorityKey ? ' selected' : '' ?>>
              <?= h((string)$priorityDefinition['label']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="submission-labels">Štítky</label>
        <input type="text" id="submission-labels" name="labels" maxlength="500" value="<?= h($normalizedLabels) ?>" class="form-submission-control" aria-describedby="submission-labels-help">
        <small id="submission-labels-help" class="field-help">Nejvýše 500 znaků. Oddělujte je čárkou. Hodí se třeba pro modul, oblast nebo typ požadavku.</small>
      </div>
    </div>
    <div class="form-submission-field--top">
      <label for="submission-internal-note">Interní poznámka</label>
      <textarea id="submission-internal-note" name="internal_note" rows="6" class="form-submission-control form-submission-control--md" aria-describedby="submission-internal-note-help"><?= h((string)($submission['internal_note'] ?? '')) ?></textarea>
      <small id="submission-internal-note-help" class="field-help">Sem patří interní postup, doplnění pro tým nebo třeba stručné shrnutí dalšího kroku. Na veřejném webu se nikdy nezobrazí.</small>
    </div>
  </fieldset>
  <div class="button-row form-submission-actions">
    <button type="submit" class="btn btn-primary">Uložit změny workflow</button>
    <a href="<?= h($redirect) ?>" class="btn">Zrušit</a>
  </div>
</form>

<?php if ($canManageFormIntegrations): ?>
<h2>GitHub issue</h2>
<?php if ($linkedIssue !== null): ?>
  <p>Toto hlášení už má připojené issue <a href="<?= h($linkedIssue['url']) ?>" target="_blank" rel="noopener noreferrer"><?= h($linkedIssue['label']) ?><?= newWindowLinkSrOnlySuffix() ?></a>.</p>
<?php elseif ($invalidIssueLink): ?>
  <p class="error">Údaje o propojení s GitHubem jsou neúplné nebo si neodpovídají. Nechte správce prověřit vazbu podle historie hlášení. Nevytvářejte další issue.</p>
<?php else: ?>
  <p class="field-help form-submission-help--spaced">
    Z tohoto hlášení si můžete připravit GitHub issue. Návrh lze otevřít ručně na GitHubu, zkopírovat do schránky
    a při zapnutém issue bridge i vytvořit přímo z administrace.
  </p>

  <?php if (!githubIssueBridgeEnabled()): ?>
    <p class="field-help">Přímé vytváření issue je zatím vypnuté v <a href="settings.php#settings-integrations">nastavení integrací</a>. Ruční otevření návrhu ale funguje i bez něj.</p>
  <?php elseif (!githubIssueBridgeHasToken()): ?>
    <p class="field-help">Přímé vytvoření issue bude dostupné po doplnění konstanty <code>GITHUB_ISSUES_TOKEN</code> do <code>config.php</code>.</p>
  <?php endif; ?>

  <form method="post" action="<?= BASE_URL ?>/admin/form_submission_issue.php" id="github-issue-form" novalidate<?= $issueHasFormError ? ' aria-describedby="' . h($issueFormErrorId) . '"' : '' ?>>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="id" value="<?= (int)$submission['id'] ?>">
    <input type="hidden" name="redirect" value="<?= h($selfRedirect) ?>">
    <fieldset>
      <legend>Připravit issue</legend>
      <input type="hidden" name="issue_webhook_review" value="<?= h($issueCreateReview) ?>">

      <div class="form-submission-field">
        <label for="github-issue-repository">Repozitář</label>
        <input type="text"
               id="github-issue-repository"
               name="repository"
               required aria-required="true"
               value="<?= h($githubIssueDraftRepository) ?>"
               placeholder="owner/repo"
               class="form-submission-control form-submission-control--sm"<?= adminFieldAttributes('github_issue_repository', $issueFieldErrors, [], ['github-issue-repository-help'], 'github-issue-repository-error') ?>>
        <small id="github-issue-repository-help" class="field-help">Můžete ponechat výchozí repozitář z nastavení webu, nebo sem zadat jiný ve formátu <code>owner/repo</code>.</small>
        <?php adminRenderFieldError('github_issue_repository', $issueFieldErrors, [], $issueFieldErrorMessages['github_issue_repository'], 'github-issue-repository-error'); ?>
      </div>

      <div class="form-submission-field">
        <label for="github-issue-title">Název issue</label>
        <input type="text"
               id="github-issue-title"
               name="title"
               required aria-required="true"
               value="<?= h($githubIssueDraftTitle) ?>"
               maxlength="180"
               class="form-submission-control form-submission-control--md"<?= adminFieldAttributes('github_issue_title', $issueFieldErrors, [], [], 'github-issue-title-error') ?>>
        <?php adminRenderFieldError('github_issue_title', $issueFieldErrors, [], $issueFieldErrorMessages['github_issue_title'], 'github-issue-title-error'); ?>
      </div>

      <div class="form-submission-field">
        <label for="github-issue-labels">GitHub štítky</label>
        <input type="text"
               id="github-issue-labels"
               name="labels"
               value="<?= h($githubIssueDraftLabels) ?>"
               class="form-submission-control form-submission-control--md"
               aria-describedby="github-issue-labels-help">
        <small id="github-issue-labels-help" class="field-help">Priorita z hlášení je do návrhu doplněná automaticky jako štítek <code>priority:…</code>. Štítky můžete před vytvořením issue upravit.</small>
      </div>

      <div class="form-submission-field">
        <label for="github-issue-body">Tělo issue</label>
        <textarea id="github-issue-body"
                  name="body"
                  required aria-required="true"
                  rows="18"
                  class="form-submission-control form-submission-control--lg"<?= adminFieldAttributes('github_issue_body', $issueFieldErrors, [], ['github-issue-body-help'], 'github-issue-body-error') ?>><?= h($githubIssueDraftBody) ?></textarea>
        <small id="github-issue-body-help" class="field-help">Interní poznámka správce se do issue nevkládá automaticky. Pokud ji chcete zveřejnit, přidejte ji sem ručně.</small>
        <?php adminRenderFieldError('github_issue_body', $issueFieldErrors, [], $issueFieldErrorMessages['github_issue_body'], 'github-issue-body-error'); ?>
      </div>

      <fieldset>
        <legend>Kontrola přímého odeslání</legend>
        <p id="<?= h($issueReviewId) ?>" class="field-help">
          Zkontrolujte repozitář, název, text a štítky v polích výše. Přímé vytvoření odešle tento obsah na GitHub;
          ve veřejném repozitáři bude veřejně dostupný. Odstraňte osobní údaje a tajné informace, které se nemají sdílet.
          CMS uloží odkaz a záznam do historie, ale neumí odvolat odeslání ani případná oznámení GitHubu.
          <?php if ($issueCreateReview !== ''): ?>
            Po vytvoření se navíc odešle webhook události <code>github_issue_created</code> na server
            <strong><?= h($issueWebhookHost) ?></strong>. Obsahuje i původní odpovědi včetně kontaktních údajů a údajů o přílohách, bez ohledu na úpravy návrhu.
          <?php endif; ?>
        </p>
        <label for="<?= h($issueConfirmId) ?>" class="checkbox-label">
          <input type="checkbox" id="<?= h($issueConfirmId) ?>" name="<?= h($issueConfirmField) ?>" value="1" required aria-required="true"<?= adminFieldAttributes($issueConfirmField, $issueFieldErrors, [], [$issueReviewId], $issueConfirmErrorId) ?>>
          Potvrzuji kontrolu návrhu a externích účinků přímého odeslání
        </label>
        <?php adminRenderFieldError($issueConfirmField, $issueFieldErrors, [], $issueFieldErrorMessages[$issueConfirmField], $issueConfirmErrorId); ?>
      </fieldset>

      <p id="github-issue-open-help" class="field-help">Otevřením návrhu předáte GitHubu název, text a štítky v adrese nové karty. Údaje mohou zůstat v historii prohlížeče. Pokud je nechcete předat, návrh pouze zkopírujte.</p>
      <div class="button-row">
        <?php if (githubIssueBridgeReady()): ?>
          <button type="submit" name="issue_action" value="create" class="btn btn-primary">Vytvořit GitHub issue</button>
        <?php endif; ?>
        <button type="button" class="btn" id="github-issue-open" aria-describedby="github-issue-open-help">Otevřít návrh na GitHubu</button>
        <button type="button" class="btn" id="github-issue-copy">Zkopírovat jako GitHub issue</button>
      </div>
      <p id="github-issue-copy-status" class="field-help form-submission-help--top" aria-live="polite"></p>
    </fieldset>
  </form>

  <form method="post" action="<?= BASE_URL ?>/admin/form_submission_issue.php" id="github-link-form" class="form-submission-actions" novalidate<?= $linkHasFormError ? ' aria-describedby="github-link-error"' : '' ?>>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="id" value="<?= (int)$submission['id'] ?>">
    <input type="hidden" name="redirect" value="<?= h($selfRedirect) ?>">
    <fieldset>
      <legend>Připojit existující issue</legend>
      <input type="hidden" name="issue_webhook_review" value="<?= h($issueLinkReview) ?>">
      <label for="existing-issue-url">Adresa existující GitHub issue</label>
      <input type="url"
             id="existing-issue-url"
             name="existing_issue_url" required maxlength="2048"
             value="<?= h($existingIssueUrl) ?>"
             placeholder="https://github.com/owner/repo/issues/123"
             class="form-submission-control form-submission-control--md"<?= adminFieldAttributes('existing_issue_url', $existingIssueFieldErrors, [], ['existing-issue-url-help'], 'existing-issue-url-error') ?>>
      <small id="existing-issue-url-help" class="field-help">Vložte adresu existujícího issue. CMS uloží odkaz k hlášení, na GitHubu nic nevytváří ani nemění. Uloženou vazbu nelze přepsat.</small>
      <?php adminRenderFieldError('existing_issue_url', $existingIssueFieldErrors, [], $issueFieldErrorMessages['existing_issue_url'], 'existing-issue-url-error'); ?>
      <?php if ($issueLinkReview !== ''): ?>
        <p id="github-link-review" class="field-help">
          Po připojení se odešle webhook události <code>github_issue_linked</code> na server <strong><?= h($issueWebhookHost) ?></strong>.
          Předá odkaz, údaje hlášení i původní odpovědi včetně kontaktních údajů a údajů o přílohách. Odeslání nelze odvolat.
        </p>
        <label for="<?= h($linkConfirmId) ?>" class="checkbox-label">
          <input type="checkbox" id="<?= h($linkConfirmId) ?>" name="<?= h($linkConfirmField) ?>" value="1" required<?= adminFieldAttributes($linkConfirmField, $existingIssueFieldErrors, [], ['github-link-review'], $linkConfirmErrorId) ?>>
          Zkontroloval jsem adresu issue a potvrzuji odeslání údajů externí službě
        </label>
        <?php adminRenderFieldError($linkConfirmField, $existingIssueFieldErrors, [], $issueFieldErrorMessages[$linkConfirmField], $linkConfirmErrorId); ?>
      <?php endif; ?>
      <div class="button-row form-submission-actions--compact">
        <button type="submit" name="issue_action" value="link" class="btn">Připojit issue</button>
      </div>
    </fieldset>
  </form>

  <script nonce="<?= h(cspNonce()) ?>">
  (() => {
      const repositoryInput = document.getElementById('github-issue-repository');
      const titleInput = document.getElementById('github-issue-title');
      const labelsInput = document.getElementById('github-issue-labels');
      const bodyInput = document.getElementById('github-issue-body');
      const openButton = document.getElementById('github-issue-open');
      const copyButton = document.getElementById('github-issue-copy');
      const copyStatus = document.getElementById('github-issue-copy-status');

      const getDraft = () => ({
          repository: (repositoryInput?.value || '').trim(),
          title: (titleInput?.value || '').trim(),
          labels: (labelsInput?.value || '').trim(),
          body: (bodyInput?.value || '').trim(),
      });

      const repositoryPattern = /^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/;

      openButton?.addEventListener('click', () => {
          const draft = getDraft();
          if (!repositoryPattern.test(draft.repository) || draft.repository.length > 255 || draft.repository.split('/').some(part => part === '.' || part === '..')) {
              copyStatus.textContent = 'Nejdřív zadejte repozitář ve formátu owner/repo.';
              repositoryInput?.focus();
              return;
          }
          if (draft.title === '' || draft.body === '') {
              copyStatus.textContent = 'Pro otevření návrhu na GitHubu vyplňte název i text issue.';
              if (draft.title === '') {
                  titleInput?.focus();
              } else {
                  bodyInput?.focus();
              }
              return;
          }

          const query = new URLSearchParams({
              title: draft.title,
              body: draft.body,
          });
          if (draft.labels !== '') {
              query.set('labels', draft.labels);
          }
          window.open('https://github.com/' + draft.repository + '/issues/new?' + query.toString(), '_blank', 'noopener,noreferrer');
          copyStatus.textContent = 'Návrh issue byl otevřen na GitHubu v novém panelu.';
      });

      copyButton?.addEventListener('click', async () => {
          const draft = getDraft();
          const payload = [
              'Repozitář: ' + (draft.repository !== '' ? draft.repository : 'owner/repo'),
              'Název: ' + draft.title,
              draft.labels !== '' ? 'Štítky: ' + draft.labels : '',
              '',
              draft.body,
          ].filter((line) => line !== '').join('\n');

          try {
              await navigator.clipboard.writeText(payload);
              copyStatus.textContent = 'Návrh GitHub issue byl zkopírován do schránky.';
          } catch (error) {
              copyStatus.textContent = 'Návrh issue se nepodařilo zkopírovat. Zkuste to prosím ručně.';
          }
      });
  })();
  </script>
<?php endif; ?>
<?php endif; ?>

<?php if ($replyRecipient !== []): ?>
  <h2>Odpověď odesílateli</h2>
  <form method="post" action="<?= BASE_URL ?>/admin/form_submission_reply.php" novalidate<?= $replyHasFormError ? ' aria-describedby="' . h($replyFormErrorId) . '"' : '' ?>>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="id" value="<?= (int)$submission['id'] ?>">
    <input type="hidden" name="form_id" value="<?= (int)$formId ?>">
    <input type="hidden" name="reply_review" value="<?= h($replyReview) ?>">
    <input type="hidden" name="redirect" value="<?= h($selfRedirect) ?>">
    <fieldset>
      <legend>Obsah e-mailové odpovědi</legend>
      <p class="field-help">Odpověď odejde na <strong><?= h((string)$replyRecipient['email']) ?></strong><?php if (trim((string)$replyRecipient['field_label']) !== ''): ?> z pole „<?= h((string)$replyRecipient['field_label']) ?>“<?php endif; ?>.</p>
      <div class="form-submission-field">
        <label for="reply-subject">Předmět odpovědi</label>
        <input type="text" id="reply-subject" name="subject" value="<?= h($replySubject) ?>" maxlength="255" required aria-required="true" class="form-submission-control form-submission-control--md"<?= adminFieldAttributes('reply_subject', $replyFieldErrors, [], [], 'reply-subject-error') ?>>
        <?php adminRenderFieldError('reply_subject', $replyFieldErrors, [], $replyFieldErrorMessages['reply_subject'], 'reply-subject-error'); ?>
      </div>
      <div class="form-submission-field">
        <label for="reply-message">Text odpovědi</label>
        <textarea id="reply-message" name="message" rows="8" required aria-required="true" class="form-submission-control form-submission-control--md"<?= adminFieldAttributes('reply_message', $replyFieldErrors, [], ['reply-message-help'], 'reply-message-error') ?>><?= h($replyMessage) ?></textarea>
        <small id="reply-message-help" class="field-help">Do interní historie se uloží příjemce a předmět, nikoli text odpovědi.</small>
        <?php adminRenderFieldError('reply_message', $replyFieldErrors, [], $replyFieldErrorMessages['reply_message'], 'reply-message-error'); ?>
      </div>
    </fieldset>

    <fieldset class="admin-fieldset-card admin-fieldset-spaced" aria-describedby="<?= h($replyReviewId) ?>">
      <legend>Kontrola odeslání</legend>
      <p id="<?= h($replyReviewId) ?>" class="field-help field-help--flush">E-mail se po potvrzení nevratně odešle na <strong><?= h((string)$replyRecipient['email']) ?></strong> a do interní historie se uloží příjemce a předmět.<?php if ($replyWebhookEnabled): ?> Současně se do nastavené externí služby odešle webhook události <code>reply_sent</code> včetně e-mailu příjemce, předmětu a textu odpovědi na server <?= h($issueWebhookHost) ?>.<?php endif; ?> Před odesláním zkontrolujte všechny uvedené účinky.</p>
      <label for="<?= h($replyConfirmId) ?>" class="admin-checkbox-label">
        <input type="checkbox" id="<?= h($replyConfirmId) ?>" name="<?= h($replyConfirmField) ?>" value="1" required aria-required="true"<?= adminFieldAttributes($replyConfirmField, $replyFieldErrors, [], [$replyReviewId], $replyConfirmErrorId) ?>>
        Potvrzuji, že jsem zkontroloval(a) příjemce, předmět, text a uvedené externí účinky.
      </label>
      <?php adminRenderFieldError($replyConfirmField, $replyFieldErrors, [], $replyFieldErrorMessages[$replyConfirmField], $replyConfirmErrorId); ?>
    </fieldset>

    <div class="button-row admin-action-row">
      <button type="submit" class="btn btn-primary" data-confirm="Opravdu odeslat tuto odpověď na <?= h((string)$replyRecipient['email']) ?>?">Poslat odpověď</button>
    </div>
  </form>
<?php elseif ($replyHasFlash): ?>
  <h2>Rozepsaná odpověď bez dostupného příjemce</h2>
  <p>Předmět: <?= h($replySubject) ?></p>
  <p><?= nl2br(h($replyMessage)) ?></p>
<?php endif; ?>

<h2>Interní historie</h2>
<?php if ($historyEntries === []): ?>
  <p>Zatím tu není žádná interní historie tohoto hlášení.</p>
<?php else: ?>
  <ul class="form-submission-history">
    <?php foreach ($historyEntries as $historyEntry): ?>
      <li class="form-submission-history__item">
        <strong><?= h(formSubmissionHistoryActorLabel($historyEntry)) ?></strong>
        <span class="field-help">· <time datetime="<?= h(str_replace(' ', 'T', (string)$historyEntry['created_at'])) ?>"><?= formatCzechDate((string)$historyEntry['created_at']) ?></time></span><br>
        <?= nl2br(h((string)($historyEntry['message'] ?? ''))) ?>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>

<form method="post" action="<?= BASE_URL ?>/admin/form_submission_delete.php" class="form-submission-delete-form" novalidate<?= $deleteConfirmError ? ' aria-describedby="form-submission-delete-error"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <input type="hidden" name="id" value="<?= (int)$submission['id'] ?>">
  <input type="hidden" name="submission_review" value="<?= h($review) ?>">
  <input type="hidden" name="form_id" value="<?= (int)$formId ?>">
  <input type="hidden" name="redirect" value="<?= h($redirect) ?>">
  <input type="hidden" name="error_redirect" value="<?= h($selfRedirect) ?>">
  <fieldset class="admin-fieldset-card">
    <legend>Smazání odpovědi formuláře</legend>
    <p id="<?= h($deleteReviewId) ?>" class="field-help field-help--flush">
      Smazání odstraní odpověď <?= h($deleteReference) ?>,
      stav <?= h(formSubmissionStatusLabel((string)($submission['status'] ?? 'new'))) ?>,
      <?= $deleteHistoryCount ?> záznamů interní historie
      a <?= $deleteUploadedFileCount ?> nahraných souborů uložených v odpovědi. Tuto akci nejde vrátit zpět.
    </p>
    <label for="<?= h($deleteConfirmId) ?>" class="admin-checkbox-label">
      <input type="checkbox" id="<?= h($deleteConfirmId) ?>" name="<?= h($deleteConfirmField) ?>" value="1" required aria-required="true"<?= adminFieldAttributes($deleteConfirmField, $deleteErrorFields, [], [$deleteReviewId], $deleteFieldErrorId) ?>>
      Potvrzuji smazání odpovědi <?= h($deleteReference) ?>.
    </label>
    <?php adminRenderFieldError($deleteConfirmField, $deleteErrorFields, [], 'Před smazáním odpovědi potvrďte, že jste zkontrolovali referenci, stav, interní historii a případné přílohy.', $deleteFieldErrorId); ?>
    <div class="admin-field-row">
      <button type="submit" class="btn btn-danger" data-confirm="Trvale smazat odpověď <?= h($deleteReference) ?> včetně historie a příloh?">Smazat odpověď <?= h($deleteReference) ?></button>
    </div>
  </fieldset>
</form>

<script nonce="<?= h(cspNonce()) ?>">
window.addEventListener('pageshow', () => {
    document.querySelectorAll('input[type="checkbox"][name^="confirm_form_submission_"]').forEach((input) => {
        input.checked = false;
    });
});
</script>
<?php adminFooter(); ?>
