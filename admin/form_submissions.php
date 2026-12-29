<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/../lib/form_definition.php';

$isCsvExport = isset($_GET['export']) && $_GET['export'] === 'csv';
$requestMethod = requireHttpMethods($isCsvExport ? ['GET', 'HEAD', 'POST'] : ['GET', 'HEAD']);
$pdo = db_connect();
$formId = inputInt('get', 'id');
requireCapability('content_manage_shared', 'Přístup odepřen.');
requireModuleEnabled('forms');

if ($formId === null) {
    header('Location: ' . BASE_URL . '/admin/forms.php');
    exit;
}

$formStmt = $pdo->prepare("SELECT * FROM cms_forms WHERE id = ?");
$formStmt->execute([$formId]);
$form = $formStmt->fetch() ?: null;

if (!$form) {
    header('Location: ' . BASE_URL . '/admin/forms.php');
    exit;
}

$fieldsStmt = $pdo->prepare("SELECT * FROM cms_form_fields WHERE form_id = ? ORDER BY sort_order, id");
$fieldsStmt->execute([$formId]);
$fields = $fieldsStmt->fetchAll();

$fieldDefinitions = [];
foreach ($fields as $field) {
    if (!formFieldStoresSubmissionValue($field)) {
        continue;
    }
    $fieldDefinitions[(string)$field['name']] = $field;
}

$statusDefinitions = formSubmissionStatusDefinitions();
$priorityDefinitions = formSubmissionPriorityDefinitions();
$allowedStatusFilters = array_merge(['all'], array_keys($statusDefinitions));
$statusFilter = is_string($_GET['status'] ?? null) ? trim($_GET['status']) : 'new';
if (!in_array($statusFilter, $allowedStatusFilters, true)) {
    $statusFilter = 'new';
}
$allowedPriorityFilters = array_merge(['all'], array_keys($priorityDefinitions));
$priorityFilter = is_string($_GET['priority'] ?? null) ? trim($_GET['priority']) : 'all';
if (!in_array($priorityFilter, $allowedPriorityFilters, true)) {
    $priorityFilter = 'all';
}
$assignedFilter = is_string($_GET['assigned'] ?? null) ? trim($_GET['assigned']) : 'all';
if (!in_array($assignedFilter, ['all', 'mine', 'unassigned'], true)) {
    $assignedFilter = 'all';
}
$githubFilter = is_string($_GET['github'] ?? null) ? trim($_GET['github']) : 'all';
if (!in_array($githubFilter, ['all', 'linked', 'unlinked'], true)) {
    $githubFilter = 'all';
}

$query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$statusCounts = formSubmissionStatusCounts($pdo, $formId);
$allSubmissionCount = array_sum($statusCounts);

$where = 'WHERE s.form_id = ?';
$params = [$formId];
if ($priorityFilter !== 'all') {
    $where .= ' AND s.priority = ?';
    $params[] = $priorityFilter;
}
if ($assignedFilter === 'mine' && currentUserId() !== null) {
    $where .= ' AND s.assigned_user_id = ?';
    $params[] = currentUserId();
} elseif ($assignedFilter === 'unassigned') {
    $where .= ' AND s.assigned_user_id IS NULL';
}
if ($githubFilter === 'linked') {
    $where .= " AND (s.github_issue_url <> '' OR s.github_issue_repository <> '' OR s.github_issue_number IS NOT NULL)";
} elseif ($githubFilter === 'unlinked') {
    $where .= " AND s.github_issue_url = '' AND s.github_issue_repository = '' AND s.github_issue_number IS NULL";
}
if ($query !== '') {
    $where .= " AND (
        s.reference_code LIKE ?
        OR s.data LIKE ?
        OR COALESCE(s.internal_note, '') LIKE ?
    )";
    $needle = '%' . $query . '%';
    $params[] = $needle;
    $params[] = $needle;
    $params[] = $needle;
}

$countStmt = $pdo->prepare("SELECT s.status, COUNT(*) AS cnt FROM cms_form_submissions s {$where} GROUP BY s.status");
$countStmt->execute($params);
$statusCounts = array_fill_keys(array_keys($statusDefinitions), 0);
foreach ($countStmt->fetchAll() as $row) {
    $statusCounts[$row['status']] = (int)$row['cnt'];
}
$filteredTotal = array_sum($statusCounts);
$submissionCount = $statusFilter === 'all' ? $filteredTotal : $statusCounts[$statusFilter];
if ($statusFilter !== 'all') {
    $where .= ' AND s.status = ?';
    $params[] = $statusFilter;
}

$pagination = paginateArray($submissionCount, FORM_INBOX_PAGE_SIZE);
$loadSubmissions = static function () use ($pdo, $where, $params, $isCsvExport, $pagination): PDOStatement {
    $sql = "SELECT s.*,
            (SELECT COALESCE(MAX(h.id),0) FROM cms_form_submission_history h WHERE h.submission_id = s.id) AS history_revision,
            (SELECT COUNT(*) FROM cms_form_submission_history WHERE submission_id = s.id) AS history_count,
            u.email AS assigned_email,
            u.first_name AS assigned_first_name,
            u.last_name AS assigned_last_name,
            u.nickname AS assigned_nickname,
            u.role AS assigned_role,
            u.is_superadmin AS assigned_is_superadmin
     FROM cms_form_submissions s
     LEFT JOIN cms_users u ON u.id = s.assigned_user_id
     {$where}
     ORDER BY FIELD(s.status, 'new', 'in_progress', 'resolved', 'closed'),
              FIELD(s.priority, 'critical', 'high', 'medium', 'low'),
              s.created_at DESC,
              s.id DESC";
    if (!$isCsvExport) {
        $sql .= ' LIMIT ' . FORM_INBOX_PAGE_SIZE . ' OFFSET ' . (int)$pagination['offset'];
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt;
};

$listReturn = formOverviewReturn(internalRedirectTarget(is_string($_GET['redirect'] ?? null) ? $_GET['redirect'] : '', BASE_URL . '/admin/forms.php'));
$returnParams = $listReturn === BASE_URL . '/admin/forms.php' ? [] : ['redirect' => $listReturn];
$currentParams = ['id' => $formId, 'status' => $statusFilter] + $returnParams;
if ($priorityFilter !== 'all') {
    $currentParams['priority'] = $priorityFilter;
}
if ($assignedFilter !== 'all') {
    $currentParams['assigned'] = $assignedFilter;
}
if ($githubFilter !== 'all') {
    $currentParams['github'] = $githubFilter;
}
if ($query !== '') {
    $currentParams['q'] = $query;
}
$pagerPath = appendUrlQuery('form_submissions.php', $currentParams) . '&';
if ($pagination['page'] > 1) {
    $currentParams['strana'] = $pagination['page'];
}
$currentRedirect = BASE_URL . appendUrlQuery('/admin/form_submissions.php', $currentParams);

$renderCsvExportForm = static function (bool $confirmExportError = false) use (
    $currentParams,
    $form,
    $submissionCount,
    $allSubmissionCount,
    $statusFilter,
    $priorityFilter,
    $assignedFilter,
    $githubFilter,
    $query
): void {
    $exportErrorFields = $confirmExportError ? ['confirm_form_submissions_csv_export'] : [];
    $exportConfirmErrorMessage = 'CSV export odpovědí formuláře nejde stáhnout bez potvrzení kontroly citlivosti exportu. U pole Potvrzení stažení je konkrétní nápověda.';
    $activeFilters = [];
    if ($statusFilter !== 'all') {
        $activeFilters[] = 'stav ' . formSubmissionStatusLabel($statusFilter);
    }
    if ($priorityFilter !== 'all') {
        $activeFilters[] = 'priorita ' . formSubmissionPriorityLabel($priorityFilter);
    }
    if ($assignedFilter === 'mine') {
        $activeFilters[] = 'jen moje přiřazené odpovědi';
    } elseif ($assignedFilter === 'unassigned') {
        $activeFilters[] = 'jen nepřiřazené odpovědi';
    }
    if ($githubFilter === 'linked') {
        $activeFilters[] = 'jen odpovědi s GitHub issue';
    } elseif ($githubFilter === 'unlinked') {
        $activeFilters[] = 'jen odpovědi bez GitHub issue';
    }
    if ($query !== '') {
        $activeFilters[] = 'vyhledávání „' . $query . '“';
    }
    $filterSummary = $activeFilters !== []
        ? 'Aktivní filtr: ' . implode(', ', $activeFilters) . '.'
        : 'Export zahrne aktuálně zobrazený základní výběr odpovědí.';

    adminHeader('Export odpovědí formuláře');
    ?>
    <p class="admin-description">
      Připraví CSV export odpovědí formuláře <strong><?= h((string)$form['title']) ?></strong>.
    </p>

    <?php if ($confirmExportError): ?>
      <p id="form-submissions-csv-export-form-error" class="error" role="alert" aria-atomic="true"><?= h($exportConfirmErrorMessage) ?></p>
    <?php endif; ?>

    <form method="post" action="<?= h(appendUrlQuery('form_submissions.php', array_merge($currentParams, ['export' => 'csv']))) ?>" novalidate<?= $confirmExportError ? ' aria-describedby="form-submissions-csv-export-form-error"' : '' ?>>
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <fieldset class="admin-fieldset-card">
        <legend>Export odpovědí formuláře</legend>
        <p id="form-submissions-csv-export-review-help" class="field-help field-help--flush">
          CSV export může obsahovat jména, e-maily, telefony, zprávy, interní poznámky, štítky, přiřazení a další údaje z odpovědí návštěvníků.
          Export zahrne <?= (int)$submissionCount ?> z <?= (int)$allSubmissionCount ?> odpovědí tohoto formuláře. <?= h($filterSummary) ?>
          Export zahrnuje všechny stránky vybraného filtru, nikoli jen zaškrtnuté řádky. Soubor ukládejte jen do oprávněného a bezpečného úložiště.
        </p>
        <label for="confirm_form_submissions_csv_export" class="admin-checkbox-label">
          <input type="checkbox" id="confirm_form_submissions_csv_export" name="confirm_form_submissions_csv_export" value="1" required aria-required="true"<?= adminFieldAttributes('confirm_form_submissions_csv_export', $exportErrorFields, [], ['form-submissions-csv-export-review-help'], 'confirm-form-submissions-csv-export-error') ?>>
          Potvrzuji, že jsem zkontroloval(a) citlivost CSV exportu odpovědí a mám oprávnění jej stáhnout.
        </label>
        <?php adminRenderFieldError('confirm_form_submissions_csv_export', $exportErrorFields, [], 'Před stažením CSV exportu potvrďte, že rozumíte citlivosti odpovědí formuláře a máte oprávnění soubor stáhnout.', 'confirm-form-submissions-csv-export-error'); ?>
        <div class="admin-field-row">
          <button type="submit" class="btn" data-confirm="Stáhnout CSV export odpovědí formuláře? Soubor může obsahovat osobní nebo provozní údaje.">Stáhnout CSV export</button>
        </div>
      </fieldset>
    </form>

    <p><a href="<?= h(appendUrlQuery('form_submissions.php', $currentParams)) ?>"><span aria-hidden="true">←</span> Zpět na odpovědi formuláře</a></p>
    <?php
    adminFooter();
};

if ($isCsvExport) {
    if ($requestMethod === 'HEAD') {
        header('Content-Type: text/html; charset=UTF-8');
        sendAdminNoStoreHeaders();
        exit;
    }

    if ($requestMethod !== 'POST') {
        $renderCsvExportForm();
        exit;
    }

    verifyCsrf();
    $confirmCsvExport = isset($_POST['confirm_form_submissions_csv_export'])
        && $_POST['confirm_form_submissions_csv_export'] === '1';
    if (!$confirmCsvExport) {
        $renderCsvExportForm(true);
        exit;
    }

    $submissionsStmt = $loadSubmissions();
    sendAdminAttachmentHeaders(
        'text/csv; charset=utf-8',
        'formular-' . (string)$form['slug'] . '-' . date('Y-m-d') . '.csv'
    );
    logAction('form_submissions_export_csv', 'form_id=' . $formId . ' count=' . $submissionCount);

    $out = fopen('php://output', 'w');
    if ($out === false) {
        exit;
    }
    fprintf($out, "\xEF\xBB\xBF");

    $headerRow = ['Reference', 'Datum', 'Stav', 'Priorita', 'Štítky', 'Přiřazeno', 'Interní poznámka'];
    foreach ($fieldDefinitions as $field) {
        $headerRow[] = (string)($field['label'] ?? '');
    }
    writeAdminCsvRow($out, $headerRow, ';');

    while ($submission = $submissionsStmt->fetch()) {
        $data = json_decode((string)($submission['data'] ?? ''), true) ?: [];
        $assigneeLabel = trim((string)($submission['assigned_email'] ?? '')) !== ''
            ? formSubmissionAssigneeDisplayName([
                'email' => (string)($submission['assigned_email'] ?? ''),
                'first_name' => (string)($submission['assigned_first_name'] ?? ''),
                'last_name' => (string)($submission['assigned_last_name'] ?? ''),
                'nickname' => (string)($submission['assigned_nickname'] ?? ''),
                'role' => (string)($submission['assigned_role'] ?? ''),
                'is_superadmin' => (int)($submission['assigned_is_superadmin'] ?? 0),
            ])
            : '';

        $row = [
            formSubmissionReference($form, $submission),
            formatCzechDate((string)$submission['created_at']),
            formSubmissionStatusLabel((string)($submission['status'] ?? 'new')),
            formSubmissionPriorityLabel((string)($submission['priority'] ?? 'medium')),
            formSubmissionNormalizeLabels((string)($submission['labels'] ?? '')),
            $assigneeLabel,
            trim((string)($submission['internal_note'] ?? '')),
        ];

        foreach ($fieldDefinitions as $fieldName => $fieldDefinition) {
            $row[] = formSubmissionDisplayValueForField($fieldDefinition, $data[$fieldName] ?? '');
        }

        writeAdminCsvRow($out, $row, ';');
    }

    fclose($out);
    exit;
}

$submissions = $loadSubmissions()->fetchAll();
$workflowWebhook = githubIssueWebhookReview($form, 'workflow_updated', 0) !== '';
$bulkOptions = [
    'new' => 'Označit jako nové',
    'in_progress' => 'Označit jako rozpracované',
    'resolved' => 'Označit jako vyřešené',
    'closed' => 'Označit jako uzavřené',
    'delete' => 'Smazat trvale',
];
$hasAdditionalFilters = $query !== '' || $priorityFilter !== 'all' || $assignedFilter !== 'all' || $githubFilter !== 'all';
$bulkConfirmError = ($_GET['error'] ?? '') === 'bulk_confirm_required';
$bulkErrorFields = $bulkConfirmError ? ['confirm_form_submissions_bulk_action'] : [];
$bulkConfirmErrorMessage = 'Hromadnou akci s odpověďmi formuláře nejde provést bez potvrzení kontroly vybraných odpovědí a zvolené akce.';
$deleteError = is_string($_GET['delete_error'] ?? null) ? trim($_GET['delete_error']) : '';
$deleteErrorSubmissionId = inputInt('get', 'delete_error_id');
$deleteErrorMessage = match ($deleteError) {
    'confirm_required' => 'Odpověď formuláře nejde smazat bez potvrzení kontroly dopadu. U pole Potvrzení smazání je konkrétní nápověda.',
    'changed' => 'Odpověď se změnila nebo už není dostupná. Nic nebylo smazáno. Zkontrolujte aktuální údaje.',
    'failed' => 'Smazání se nepodařilo dokončit. Zkontrolujte aktuální stav odpovědi.',
    'invalid' => 'Odpověď formuláře nejde smazat, protože už není dostupná. Vyberte odpověď ze seznamu znovu.',
    default => '',
};
$deleteSuccessMessage = ($_GET['deleted'] ?? '') === '1'
    ? 'Odpověď formuláře byla smazána.'
    : '';

$emptyStateText = match ($statusFilter) {
    'new' => 'Zatím tu nejsou žádné nové odpovědi tohoto formuláře.',
    'in_progress' => 'Zatím tu nejsou žádné rozpracované odpovědi tohoto formuláře.',
    'resolved' => 'Zatím tu nejsou žádné vyřešené odpovědi tohoto formuláře.',
    'closed' => 'Zatím tu nejsou žádné uzavřené odpovědi tohoto formuláře.',
    default => 'Tento formulář zatím nemá žádné odpovědi.',
};

adminHeader('Odpovědi formuláře – ' . mb_strimwidth((string)$form['title'], 0, 50, '…', 'UTF-8'));
?>

<?php if ($bulkConfirmError): ?>
  <p id="form-submissions-bulk-form-error" class="error" role="alert" aria-atomic="true"><?= h($bulkConfirmErrorMessage) ?></p>
<?php endif; ?>
<?php if ($deleteSuccessMessage !== ''): ?>
  <p class="success" role="status"><?= h($deleteSuccessMessage) ?></p>
<?php endif; ?>
<?php if ($deleteErrorMessage !== ''): ?>
  <p id="form-submission-delete-error" class="error" role="alert" aria-atomic="true"><?= h($deleteErrorMessage) ?></p>
<?php endif; ?>

<div class="button-row">
  <a href="<?= h(appendUrlQuery('form_form.php', ['id' => $formId] + $returnParams)) ?>" class="btn">Upravit formulář</a>
  <a href="<?= h($listReturn) ?>" class="btn">Zpět na formuláře</a>
  <?php if ((int)($form['is_active'] ?? 0) === 1): ?>
    <a href="<?= h(formPublicPath($form)) ?>" class="btn" target="_blank" rel="noopener noreferrer">Zobrazit na webu<?= newWindowLinkSrOnlySuffix() ?></a>
  <?php endif; ?>
  <?php if ($submissionCount > 0): ?>
    <a href="<?= h(appendUrlQuery('form_submissions.php', array_merge($currentParams, ['export' => 'csv']))) ?>" class="btn btn-primary">Přejít na kontrolu CSV exportu</a>
  <?php endif; ?>
</div>

<p>
  <strong>Formulář:</strong> <?= h((string)$form['title']) ?> ·
  <strong>Na stránce:</strong> <?= count($submissions) ?> ·
  <strong>Odpovědí podle filtru:</strong> <?= $submissionCount ?>
  <?php if ($hasAdditionalFilters || $statusFilter !== 'all'): ?>
    · <strong>Celkem odpovědí:</strong> <?= $allSubmissionCount ?>
  <?php endif; ?>
</p>

<p class="section-subtitle">Z přijatých odpovědí můžete udělat skutečný pracovní inbox: přiřadit řešitele, přidat interní poznámku, měnit stav a otevřít detail jednotlivého hlášení.</p>

<nav aria-labelledby="form-submissions-filter-heading" class="button-row admin-stack-sm">
  <h2 id="form-submissions-filter-heading" class="sr-only">Filtr odpovědí formuláře</h2>
  <a href="<?= h(appendUrlQuery('form_submissions.php', ['id' => $formId, 'status' => 'new', 'priority' => $priorityFilter !== 'all' ? $priorityFilter : null, 'assigned' => $assignedFilter !== 'all' ? $assignedFilter : null, 'github' => $githubFilter !== 'all' ? $githubFilter : null, 'q' => $query !== '' ? $query : null] + $returnParams)) ?>"<?= $statusFilter === 'new' ? ' aria-current="page"' : '' ?>>
    Nové (<?= $statusCounts['new'] ?>)
  </a>
  <a href="<?= h(appendUrlQuery('form_submissions.php', ['id' => $formId, 'status' => 'in_progress', 'priority' => $priorityFilter !== 'all' ? $priorityFilter : null, 'assigned' => $assignedFilter !== 'all' ? $assignedFilter : null, 'github' => $githubFilter !== 'all' ? $githubFilter : null, 'q' => $query !== '' ? $query : null] + $returnParams)) ?>"<?= $statusFilter === 'in_progress' ? ' aria-current="page"' : '' ?>>
    Rozpracované (<?= $statusCounts['in_progress'] ?>)
  </a>
  <a href="<?= h(appendUrlQuery('form_submissions.php', ['id' => $formId, 'status' => 'resolved', 'priority' => $priorityFilter !== 'all' ? $priorityFilter : null, 'assigned' => $assignedFilter !== 'all' ? $assignedFilter : null, 'github' => $githubFilter !== 'all' ? $githubFilter : null, 'q' => $query !== '' ? $query : null] + $returnParams)) ?>"<?= $statusFilter === 'resolved' ? ' aria-current="page"' : '' ?>>
    Vyřešené (<?= $statusCounts['resolved'] ?>)
  </a>
  <a href="<?= h(appendUrlQuery('form_submissions.php', ['id' => $formId, 'status' => 'closed', 'priority' => $priorityFilter !== 'all' ? $priorityFilter : null, 'assigned' => $assignedFilter !== 'all' ? $assignedFilter : null, 'github' => $githubFilter !== 'all' ? $githubFilter : null, 'q' => $query !== '' ? $query : null] + $returnParams)) ?>"<?= $statusFilter === 'closed' ? ' aria-current="page"' : '' ?>>
    Uzavřené (<?= $statusCounts['closed'] ?>)
  </a>
  <a href="<?= h(appendUrlQuery('form_submissions.php', ['id' => $formId, 'status' => 'all', 'priority' => $priorityFilter !== 'all' ? $priorityFilter : null, 'assigned' => $assignedFilter !== 'all' ? $assignedFilter : null, 'github' => $githubFilter !== 'all' ? $githubFilter : null, 'q' => $query !== '' ? $query : null] + $returnParams)) ?>"<?= $statusFilter === 'all' ? ' aria-current="page"' : '' ?>>
    Všechny (<?= $filteredTotal ?>)
  </a>
</nav>

<form method="get" class="button-row button-row--baseline admin-stack-sm">
  <input type="hidden" name="id" value="<?= (int)$formId ?>">
  <?php if ($returnParams): ?>
    <input type="hidden" name="redirect" value="<?= h($listReturn) ?>">
  <?php endif; ?>
  <input type="hidden" name="status" value="<?= h($statusFilter) ?>">
  <label for="submissions-q">Hledat v odpovědích</label>
  <input type="search" id="submissions-q" name="q" value="<?= h($query) ?>" placeholder="Reference, obsah odpovědi nebo interní poznámka" class="admin-search-input">
  <label for="submissions-priority">Priorita</label>
  <select id="submissions-priority" name="priority">
    <option value="all">Všechny priority</option>
    <?php foreach ($priorityDefinitions as $priorityKey => $priorityDefinition): ?>
      <option value="<?= h($priorityKey) ?>"<?= $priorityFilter === $priorityKey ? ' selected' : '' ?>><?= h((string)$priorityDefinition['label']) ?></option>
    <?php endforeach; ?>
  </select>
  <label for="submissions-assigned">Přiřazení</label>
  <select id="submissions-assigned" name="assigned">
    <option value="all"<?= $assignedFilter === 'all' ? ' selected' : '' ?>>Všechna přiřazení</option>
    <option value="mine"<?= $assignedFilter === 'mine' ? ' selected' : '' ?>>Jen moje</option>
    <option value="unassigned"<?= $assignedFilter === 'unassigned' ? ' selected' : '' ?>>Jen nepřiřazené</option>
  </select>
  <label for="submissions-github">GitHub issue</label>
  <select id="submissions-github" name="github">
    <option value="all"<?= $githubFilter === 'all' ? ' selected' : '' ?>>Všechna hlášení</option>
    <option value="linked"<?= $githubFilter === 'linked' ? ' selected' : '' ?>>Jen s GitHub issue</option>
    <option value="unlinked"<?= $githubFilter === 'unlinked' ? ' selected' : '' ?>>Jen bez GitHub issue</option>
  </select>
  <button type="submit" class="btn">Použít filtr</button>
  <?php if ($query !== '' || $priorityFilter !== 'all' || $assignedFilter !== 'all' || $githubFilter !== 'all'): ?>
    <a href="<?= h(appendUrlQuery('form_submissions.php', ['id' => $formId, 'status' => $statusFilter] + $returnParams)) ?>" class="btn">Zrušit filtr</a>
  <?php endif; ?>
</form>

<?php if (empty($submissions)): ?>
  <?php if ($hasAdditionalFilters): ?>
    <p>Pro zadaný filtr se nenašla žádná odpověď. <a href="<?= h(appendUrlQuery('form_submissions.php', ['id' => $formId, 'status' => $statusFilter] + $returnParams)) ?>">Zobrazit odpovědi bez dalších filtrů</a>.</p>
  <?php else: ?>
    <p><?= h($emptyStateText) ?></p>
  <?php endif; ?>
<?php else: ?>
  <form method="post" action="<?= BASE_URL ?>/admin/form_submission_bulk.php" id="form-submission-bulk-form" tabindex="-1"<?= $bulkConfirmError ? ' aria-describedby="form-submissions-bulk-form-error"' : '' ?>>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="form_id" value="<?= (int)$formId ?>">
    <input type="hidden" name="redirect" value="<?= h($currentRedirect) ?>">
    <fieldset class="admin-fieldset-card">
      <legend>Hromadné akce s vybranými odpověďmi</legend>
      <p id="form-selection-help" class="field-help">Akce platí jen pro odpovědi vybrané na této stránce.</p>
      <p data-selection-status="form-submissions" class="field-help field-help--flush" aria-live="polite" aria-atomic="true"></p>
      <div class="admin-stack-sm">
        <p id="form-submissions-bulk-review-help" class="field-help field-help--flush">
          Před hromadnou akcí zkontrolujte vybrané odpovědi a zvolenou akci. Potvrzení chrání před nechtěnou změnou workflow nebo trvalým smazáním odpovědí včetně nahraných příloh a historie.
          <?php if ($workflowWebhook): ?>
            Při změně stavu odešle webhook údaje z odpovědi na server <?= h((string)parse_url((string)$form['webhook_url'], PHP_URL_HOST)) ?>.
          <?php endif; ?>
        </p>
        <label for="confirm_form_submissions_bulk_action" class="admin-checkbox-label">
          <input type="checkbox" id="confirm_form_submissions_bulk_action" name="confirm_form_submissions_bulk_action" value="1" required aria-required="true"<?= adminFieldAttributes('confirm_form_submissions_bulk_action', $bulkErrorFields, [], ['form-submissions-bulk-review-help'], 'confirm-form-submissions-bulk-action-error') ?>>
          Potvrzuji, že jsem zkontroloval(a) vybrané odpovědi formuláře a zvolenou hromadnou akci.
        </label>
        <?php adminRenderFieldError('confirm_form_submissions_bulk_action', $bulkErrorFields, [], 'Před spuštěním hromadné akce zaškrtněte potvrzení kontroly vybraných odpovědí a zvolené akce.', 'confirm-form-submissions-bulk-action-error'); ?>
      </div>
      <div class="button-row">
        <?php foreach ($bulkOptions as $bulkAction => $bulkLabel): ?>
          <?php if ($statusFilter === $bulkAction): ?>
            <?php continue; ?>
          <?php endif; ?>
          <button type="submit"
                  form="form-submission-bulk-form"
                  name="action"
                  value="<?= h($bulkAction) ?>"
                  class="btn bulk-action-btn<?= $bulkAction === 'delete' ? ' btn-danger' : '' ?>"
                  <?php if ($bulkAction === 'delete'): ?>data-confirm="Smazat vybrané odpovědi formuláře trvale?"<?php endif; ?>>
            <?= h($bulkLabel) ?>
          </button>
        <?php endforeach; ?>
      </div>
    </fieldset>
  </form>

  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="form-inbox-caption">
  <table>
    <caption id="form-inbox-caption">Přehled odpovědí formuláře</caption>
    <thead>
      <tr>
        <th scope="col">Výběr <span id="form-check-control" hidden><label for="form-submissions-check-all" class="sr-only">Vybrat všechny odpovědi formuláře na této stránce</label><input type="checkbox" id="form-submissions-check-all" form="form-submission-bulk-form" aria-describedby="form-selection-help"></span></th>
        <th scope="col">Reference</th>
        <th scope="col">Shrnutí</th>
        <th scope="col">Přijato</th>
        <th scope="col">Priorita</th>
        <th scope="col">Štítky</th>
        <th scope="col">Přiřazeno</th>
        <th scope="col">Stav</th>
        <th scope="col">GitHub</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($submissions as $submission): ?>
        <?php
          $submissionId = (int)$submission['id'];
          $review = formInboxReview($form, $submission);
          $submissionData = json_decode((string)($submission['data'] ?? ''), true) ?: [];
          $submissionReference = formSubmissionReference($form, $submission);
          $submissionSummary = formSubmissionSummary($fieldDefinitions, $submissionData, 2);
          if ($submissionSummary === '') {
              $submissionSummary = 'Bez vyplněných hodnot, které by šly zobrazit v přehledu.';
          }
          $assigneeLabel = trim((string)($submission['assigned_email'] ?? '')) !== ''
              ? formSubmissionAssigneeDisplayName([
                  'email' => (string)($submission['assigned_email'] ?? ''),
                  'first_name' => (string)($submission['assigned_first_name'] ?? ''),
                  'last_name' => (string)($submission['assigned_last_name'] ?? ''),
                  'nickname' => (string)($submission['assigned_nickname'] ?? ''),
                  'role' => (string)($submission['assigned_role'] ?? ''),
                  'is_superadmin' => (int)($submission['assigned_is_superadmin'] ?? 0),
              ])
              : 'Nepřiřazeno';
          $detailHref = 'form_submission.php?id=' . $submissionId
              . '&form_id=' . (int)$formId
              . '&redirect=' . rawurlencode($currentRedirect);
          $deleteConfirmField = 'confirm_form_submission_delete_' . $submissionId;
          $deleteConfirmId = 'confirm-form-submission-delete-' . $submissionId;
          $deleteReviewId = 'form-submission-delete-review-' . $submissionId;
          $deleteFieldErrorId = 'confirm-form-submission-delete-' . $submissionId . '-error';
          $deleteHasError = $deleteError === 'confirm_required' && $deleteErrorSubmissionId === $submissionId;
          $deleteErrorFields = $deleteHasError ? [$deleteConfirmField] : [];
          $deleteUploadedFileCount = count(formCollectUploadedFilesFromSubmissionData($submissionData));
          $deleteHistoryCount = (int)($submission['history_count'] ?? 0);
          ?>
        <tr>
          <td>
            <input type="hidden" name="submission_review[<?= $submissionId ?>]" value="<?= h($review) ?>" form="form-submission-bulk-form">
            <label for="form-submission-select-<?= $submissionId ?>" class="sr-only">Vybrat odpověď <?= h($submissionReference) ?></label>
            <input type="checkbox"
                   id="form-submission-select-<?= $submissionId ?>"
                   name="ids[]"
                   value="<?= $submissionId ?>"
                   form="form-submission-bulk-form">
          </td>
          <td>
            <strong><?= h($submissionReference) ?></strong>
          </td>
          <td>
            <?= h($submissionSummary) ?>
            <?php if (trim((string)($submission['internal_note'] ?? '')) !== ''): ?>
              <br><small class="table-meta">Interní poznámka: <?= h(mb_strimwidth(trim((string)$submission['internal_note']), 0, 110, '…', 'UTF-8')) ?></small>
            <?php endif; ?>
          </td>
          <td>
            <time datetime="<?= h(str_replace(' ', 'T', (string)$submission['created_at'])) ?>">
              <?= formatCzechDate((string)$submission['created_at']) ?>
            </time>
          </td>
          <td><strong><?= h(formSubmissionPriorityLabel((string)($submission['priority'] ?? 'medium'))) ?></strong></td>
          <td><?= h(($normalizedSubmissionLabels = formSubmissionNormalizeLabels((string)($submission['labels'] ?? ''))) !== '' ? $normalizedSubmissionLabels : '–') ?></td>
          <td><?= h($assigneeLabel) ?></td>
          <td><strong><?= h(formSubmissionStatusLabel((string)($submission['status'] ?? 'new'))) ?></strong></td>
          <td>
            <?php $linkedIssue = formSubmissionGitHubIssue($submission); ?>
            <?php if ($linkedIssue !== null): ?>
              <a href="<?= h($linkedIssue['url']) ?>" target="_blank" rel="noopener noreferrer"><?= h($linkedIssue['label']) ?><?= newWindowLinkSrOnlySuffix() ?></a>
            <?php elseif (formSubmissionHasGitHubIssueData($submission)): ?>
              Neplatná vazba na GitHub issue
            <?php else: ?>
              –
            <?php endif; ?>
          </td>
          <td class="actions">
            <a href="<?= h($detailHref) ?>" class="btn">Zobrazit detail<span class="sr-only"> odpovědi <?= h($submissionReference) ?></span></a>
            <form action="form_submission_delete.php" method="post" class="admin-inline-form" novalidate<?= $deleteHasError ? ' aria-describedby="form-submission-delete-error"' : '' ?>>
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="submission_review" value="<?= h($review) ?>">
              <input type="hidden" name="id" value="<?= $submissionId ?>">
              <input type="hidden" name="form_id" value="<?= (int)$formId ?>">
              <input type="hidden" name="redirect" value="<?= h($currentRedirect) ?>">
              <input type="hidden" name="error_redirect" value="<?= h($currentRedirect) ?>">
              <fieldset class="admin-inline-fieldset">
                <legend class="sr-only">Smazání odpovědi <?= h($submissionReference) ?></legend>
                <p id="<?= h($deleteReviewId) ?>" class="field-help field-help--flush">
                  Smazání odstraní odpověď <?= h($submissionReference) ?>,
                  stav <?= h(formSubmissionStatusLabel((string)($submission['status'] ?? 'new'))) ?>,
                  <?= $deleteHistoryCount ?> záznamů interní historie
                  a <?= $deleteUploadedFileCount ?> nahraných souborů uložených v odpovědi. Tuto akci nejde vrátit zpět.
                </p>
                <label for="<?= h($deleteConfirmId) ?>" class="admin-checkbox-label">
                  <input type="checkbox" id="<?= h($deleteConfirmId) ?>" name="<?= h($deleteConfirmField) ?>" value="1" required aria-required="true"<?= adminFieldAttributes($deleteConfirmField, $deleteErrorFields, [], [$deleteReviewId], $deleteFieldErrorId) ?>>
                  Potvrzuji smazání této odpovědi formuláře.
                </label>
                <?php adminRenderFieldError($deleteConfirmField, $deleteErrorFields, [], 'Před smazáním odpovědi potvrďte, že jste zkontrolovali referenci, stav, interní historii a případné přílohy.', $deleteFieldErrorId); ?>
                <button type="submit" class="btn btn-danger" data-confirm="Smazat tuto odpověď formuláře včetně historie a příloh trvale?">Smazat<span class="sr-only"> odpověď <?= h($submissionReference) ?></span></button>
              </fieldset>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  </div>
  <p class="table-note"><a href="#form-submission-bulk-form">Zpět k hromadným akcím</a></p>
  <?= renderPager($pagination['page'], $pagination['totalPages'], $pagerPath, 'Stránkování odpovědí formuláře') ?>

  <script nonce="<?= cspNonce() ?>">
  (() => {
      const checkAll = document.getElementById('form-submissions-check-all');
      const confirmation = document.getElementById('confirm_form_submissions_bulk_action');
      document.getElementById('form-check-control').hidden = false;
      const checkboxes = Array.from(document.querySelectorAll('input[form="form-submission-bulk-form"][name="ids[]"]'));
      const actionButtons = Array.from(document.querySelectorAll('#form-submission-bulk-form .bulk-action-btn'));
      const status = document.querySelector('[data-selection-status="form-submissions"]');

      const updateBulkUi = () => {
          confirmation.checked = false;
          const selectedCount = checkboxes.filter((checkbox) => checkbox.checked).length;
          if (status) {
              status.textContent = 'Počet vybraných odpovědí: ' + selectedCount + '.';
          }
          actionButtons.forEach((button) => {
              button.disabled = selectedCount === 0;
          });
          if (checkAll) {
              checkAll.checked = selectedCount > 0 && selectedCount === checkboxes.length;
              checkAll.indeterminate = selectedCount > 0 && selectedCount < checkboxes.length;
          }
      };

      checkAll?.addEventListener('change', function () {
          checkboxes.forEach((checkbox) => {
              checkbox.checked = this.checked;
          });
          updateBulkUi();
      });

      checkboxes.forEach((checkbox) => {
          checkbox.addEventListener('change', updateBulkUi);
      });

      window.addEventListener('pageshow', updateBulkUi);
      updateBulkUi();
  })();
  </script>
<?php endif; ?>

<?php adminFooter(); ?>
