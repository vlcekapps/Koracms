<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/../lib/admin_audit_log.php';
requireCapability('settings_manage', 'Přístup odepřen.');

$isCsvExport = ($_GET['export'] ?? '') === 'csv';
$requestMethod = requireHttpMethods($isCsvExport ? ['GET', 'HEAD', 'POST'] : ['GET', 'HEAD']);
if ($isCsvExport) {
    requireCapability('import_export_manage', 'Přístup odepřen. Pro export dat nemáte potřebné oprávnění.');
}
sendAdminNoStoreHeaders();
if ($requestMethod === 'HEAD') {
    header('Content-Type: text/html; charset=UTF-8');
    exit;
}
if ($requestMethod === 'POST') {
    verifyCsrf();
}

$pdo = db_connect();
['filters' => $filterParams, 'errors' => $filterErrors, 'page' => $requestedPage] = adminAuditLogFilters($_GET);
$filterAction = $filterParams['action'] ?? '';
$filterUser = $filterParams['user'] ?? '';
$filterDate = $filterParams['date'] ?? '';
$invalidFields = array_keys($filterErrors);
$canViewDetails = currentUserHasCapability('users_manage');
$privacyNotice = 'Bez oprávnění ke správě uživatelů se místo jmen zobrazují pouze ID a podrobnosti akcí jsou skryté i v CSV.';
['join' => $actorJoin, 'name' => $actorName, 'select' => $projection] = adminAuditLogProjection($canViewDetails);
$perPage = 50;
$entries = [];
$page = $pages = 1;
$totalEntries = $offset = 0;
if ($filterErrors === []) {
    [$whereSql, $params] = adminAuditLogConditions($filterParams);
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM cms_log l {$whereSql}");
    $countStmt->execute($params);
    $pag = paginateArray((int)$countStmt->fetchColumn(), $perPage, $requestedPage);
    ['total' => $totalEntries, 'totalPages' => $pages, 'page' => $page, 'offset' => $offset] = $pag;
    $selectSql = "{$projection} {$whereSql} ORDER BY l.created_at DESC, l.id DESC";
    if (!$isCsvExport) {
        $stmt = $pdo->prepare($selectSql . ' LIMIT ? OFFSET ?');
        $stmt->execute(array_merge($params, [$perPage, $offset]));
        $entries = $stmt->fetchAll();
    }
}
$baseUrl = BASE_URL . '/admin/audit_log.php';
$paginBase = $baseUrl . ($filterParams !== [] ? '?' . http_build_query($filterParams) . '&' : '?');
$listParams = $filterParams + ($page > 1 ? ['strana' => $page] : []);
$exportUrl = appendUrlQuery('audit_log.php', $listParams + ['export' => 'csv']);
$returnUrl = appendUrlQuery('audit_log.php', $listParams) . '#audit-log-results';
$hasFilter = $filterParams !== [];

$renderAuditLogCsvExportForm = static function (bool $confirmExportError = false) use (
    $exportUrl,
    $returnUrl,
    $filterAction,
    $filterUser,
    $filterDate,
    $canViewDetails,
    $privacyNotice,
    $totalEntries
): void {
    $exportErrorFields = $confirmExportError ? ['confirm_audit_log_csv_export'] : [];
    $exportConfirmErrorMessage = 'CSV export audit logu nejde stáhnout bez potvrzení kontroly citlivosti provozních záznamů.';
    $filterSummaryParts = [];
    if ($filterAction !== '') {
        $filterSummaryParts[] = 'akce obsahuje "' . $filterAction . '"';
    }
    if ($filterUser !== '') {
        $filterSummaryParts[] = 'uživatel ID ' . $filterUser;
    }
    if ($filterDate !== '') {
        $filterSummaryParts[] = 'datum ' . $filterDate;
    }
    $filterSummary = $filterSummaryParts !== []
        ? 'Aktuální filtr: ' . implode(', ', $filterSummaryParts) . '.'
        : 'Export zahrne všechny záznamy audit logu.';

    adminHeader($confirmExportError ? 'Chybí potvrzení exportu audit logu' : 'Export audit logu');
    ?>
    <p class="admin-description">CSV zahrne všechny stránky výsledků podle použitého filtru.</p>

    <?php if ($confirmExportError): ?>
      <p id="audit-log-csv-export-form-error" class="error" role="alert" aria-atomic="true"><?= h($exportConfirmErrorMessage) ?>
        <a href="#confirm_audit_log_csv_export">Přejít k potvrzení stažení</a>
      </p>
    <?php endif; ?>

    <form method="post" action="<?= h($exportUrl) ?>" autocomplete="off" novalidate<?= $confirmExportError ? ' aria-describedby="audit-log-csv-export-form-error"' : '' ?>>
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <fieldset class="admin-fieldset-card">
        <legend>Export audit logu</legend>
        <p id="audit-log-csv-export-review-help" class="field-help field-help--flush">
          CSV export audit logu obsahuje administrační akce, časy a ID přiřazených uživatelů.
          <?= $canViewDetails ? 'Obsahuje také dostupná jména uživatelů a úplné provozní podrobnosti.' : h($privacyNotice) ?>
          Počet záznamů na všech stránkách: <?= (int)$totalEntries ?>. <?= h($filterSummary) ?>
          Soubor ukládejte jen do oprávněného a bezpečného úložiště.
        </p>
        <label for="confirm_audit_log_csv_export" class="admin-checkbox-label">
          <input type="checkbox" id="confirm_audit_log_csv_export" name="confirm_audit_log_csv_export" value="1" required aria-required="true"<?= adminFieldAttributes('confirm_audit_log_csv_export', $exportErrorFields, [], ['audit-log-csv-export-review-help'], 'confirm-audit-log-csv-export-error') ?>>
          Potvrzuji, že jsem zkontroloval(a) rozsah audit logu a mám oprávnění CSV stáhnout.
        </label>
        <?php adminRenderFieldError('confirm_audit_log_csv_export', $exportErrorFields, [], 'Před stažením CSV exportu potvrďte, že rozumíte citlivosti audit logu a máte oprávnění soubor stáhnout.', 'confirm-audit-log-csv-export-error'); ?>
        <div class="admin-field-row">
          <button type="submit" class="btn" data-confirm="Stáhnout CSV export audit logu? Soubor obsahuje provozní a bezpečnostní záznamy administrace.">Stáhnout CSV export</button>
        </div>
      </fieldset>
    </form>

    <p><a href="<?= h($returnUrl) ?>"><span aria-hidden="true">←</span> Zpět na audit log</a></p>
    <?php
    adminFooter();
};

if ($isCsvExport && $filterErrors === []) {
    if ($requestMethod !== 'POST') {
        $renderAuditLogCsvExportForm();
        exit;
    }

    $confirmAuditLogCsvExport = isset($_POST['confirm_audit_log_csv_export'])
        && $_POST['confirm_audit_log_csv_export'] === '1';
    if (!$confirmAuditLogCsvExport) {
        $renderAuditLogCsvExportForm(true);
        exit;
    }

    $exportStmt = $pdo->prepare($selectSql);
    $exportStmt->execute($params);
    $exportRows = $exportStmt->fetchAll();

    sendAdminAttachmentHeaders(
        'text/csv; charset=UTF-8',
        'audit-log-' . date('Y-m-d_His') . '.csv'
    );
    logAction(
        'audit_log_export_csv',
        'action_filter=' . rawurlencode($filterAction) . ';user_filter=' . $filterUser . ';date=' . $filterDate . ';count=' . count($exportRows)
    );

    $outputHandle = fopen('php://output', 'wb');
    if ($outputHandle !== false) {
        fwrite($outputHandle, "\xEF\xBB\xBF");
        writeAdminCsvRow($outputHandle, ['ID', 'Datum a čas', 'Uživatel', 'ID uživatele', 'Akce', 'Podrobnosti'], ';');
        foreach ($exportRows as $exportRow) {
            writeAdminCsvRow($outputHandle, [
                (int)$exportRow['id'],
                (string)$exportRow['created_at'],
                $exportRow['user_name'] ?? ($exportRow['user_id'] === null ? 'Bez přiřazeného uživatele' : 'Uživatel'),
                $exportRow['user_id'] !== null ? (int)$exportRow['user_id'] : '',
                (string)$exportRow['action'],
                (string)$exportRow['detail'],
            ], ';');
        }
    }
    exit;
}

$actors = [];
$actorRows = $pdo->query(
    "SELECT DISTINCT l.user_id, {$actorName} AS user_name
     FROM cms_log l {$actorJoin} WHERE l.user_id > 0 ORDER BY user_name, l.user_id"
);
foreach ($actorRows as $actorRow) {
    $actorId = (int)$actorRow['user_id'];
    $actors[$actorId] = adminAuditLogActor($actorId, $actorRow['user_name']);
}
if ($filterUser !== '' && !isset($actors[(int)$filterUser])) {
    $actors[(int)$filterUser] = adminAuditLogActor((int)$filterUser, null) . ' bez záznamů';
}

adminHeader($filterErrors === [] ? 'Audit log' : 'Chyba filtru audit logu');
?>

<p class="admin-description">Záznamy akcí v administraci od nejnovějších.
  <?php if (!$canViewDetails): ?><?= h($privacyNotice) ?><?php endif; ?>
</p>

<form method="get" action="audit_log.php" class="admin-filter-form" aria-labelledby="audit-log-filter-heading">
  <fieldset class="admin-fieldset-card">
    <legend id="audit-log-filter-heading">Filtr záznamů audit logu</legend>
    <?php if ($filterErrors !== []): ?>
      <p class="error" role="alert" aria-atomic="true">
        Záznamy nelze zobrazit ani exportovat.
        <?php if (isset($filterErrors['request'])): ?><?= h($filterErrors['request']) ?><?php endif; ?>
        <?php foreach (['action' => 'akci', 'user' => 'uživatele', 'date' => 'datum'] as $field => $label): ?>
          <?php if (isset($filterErrors[$field])): ?><a href="#<?= h($field) ?>">Opravit <?= h($label) ?></a><?php endif; ?>
        <?php endforeach; ?>
      </p>
    <?php endif; ?>
    <p id="audit-log-filter-help" class="field-help">Prázdná pole výběr neomezují. Změny použijte tlačítkem Filtrovat, a to i před exportem.</p>
    <div class="admin-form-grid admin-form-grid--start">
      <div class="admin-form-grid__cell">
        <label for="action">Název akce obsahuje</label>
        <input type="text" id="action" name="action" maxlength="100" value="<?= h($filterAction) ?>"
               class="admin-input-sm"<?= adminFieldAttributes('action', $invalidFields, [], ['audit-log-action-help']) ?>>
        <small id="audit-log-action-help" class="field-help">Nejvýše 100 znaků. Procento a podtržítko se hledají doslova.</small>
        <?php adminRenderFieldError('action', $invalidFields, [], $filterErrors['action'] ?? ''); ?>
      </div>
      <div class="admin-form-grid__cell">
        <label for="user">Uživatel</label>
        <select id="user" name="user" class="admin-select-sm"<?= adminFieldAttributes('user', $invalidFields) ?>>
          <option value="">Všichni uživatelé</option>
          <?php foreach ($actors as $actorId => $actorLabel): ?>
            <option value="<?= $actorId ?>"<?= $filterUser === (string)$actorId ? ' selected' : '' ?>><?= h($actorLabel) ?></option>
          <?php endforeach; ?>
        </select>
        <?php adminRenderFieldError('user', $invalidFields, [], $filterErrors['user'] ?? ''); ?>
      </div>
      <div class="admin-form-grid__cell">
        <label for="date">Datum akce</label>
        <input type="date" id="date" name="date" min="1000-01-01" max="9999-12-31" value="<?= h($filterDate) ?>"
               class="admin-input-auto"<?= adminFieldAttributes('date', $invalidFields) ?>>
        <?php adminRenderFieldError('date', $invalidFields, [], $filterErrors['date'] ?? ''); ?>
      </div>
    </div>
    <div class="button-row admin-stack-sm">
      <button type="submit" class="btn" aria-describedby="audit-log-filter-help">Filtrovat</button>
      <?php if ($hasFilter || $filterErrors !== []): ?>
        <a href="audit_log.php" class="btn">Zrušit filtr</a>
      <?php endif; ?>
    </div>
  </fieldset>
</form>

<?php
if ($filterErrors !== []) {
    adminFooter();
    return;
}
?>

<h2 id="audit-log-results" tabindex="-1">Výsledky audit logu</h2>
<?php if (empty($entries)): ?>
  <p role="status"><?= $hasFilter ? 'Žádné záznamy pro zadaný filtr.' : 'Audit log je prázdný.' ?></p>
<?php else: ?>
  <p role="status">
    <?php if (count($entries) === 1): ?>
      Záznam <?= $offset + 1 ?> z <?= $totalEntries ?>.
    <?php else: ?>
      Záznamy <?= $offset + 1 ?> až <?= $offset + count($entries) ?> z <?= $totalEntries ?>.
    <?php endif; ?>
    Stránka <?= $page ?> z <?= $pages ?>.
  </p>
  <?php if (currentUserHasCapability('import_export_manage')): ?>
    <p><a href="<?= h($exportUrl) ?>" class="btn">Zkontrolovat CSV export všech stránek výsledků</a></p>
  <?php endif; ?>
  <div class="table-responsive" tabindex="0" role="region" aria-labelledby="audit-log-caption">
    <table>
      <caption id="audit-log-caption">Audit log – záznamy akcí, stránka <?= $page ?> z <?= $pages ?></caption>
      <thead>
        <tr>
          <th scope="col">Akce</th>
          <th scope="col">Datum a čas</th>
          <th scope="col">Uživatel</th>
          <?php if ($canViewDetails): ?><th scope="col">Podrobnosti akce</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($entries as $entry): ?>
        <tr>
          <th scope="row"><code><?= h((string)$entry['action']) ?></code><span class="sr-only">, záznam <?= (int)$entry['id'] ?></span></th>
          <td><time datetime="<?= h(str_replace(' ', 'T', (string)$entry['created_at'])) ?>"><?= h((string)$entry['created_at']) ?></time></td>
          <td><?= h(adminAuditLogActor($entry['user_id'] === null ? null : (int)$entry['user_id'], $entry['user_name'])) ?></td>
          <?php if ($canViewDetails): ?>
            <?php $detail = (string)$entry['detail']; ?>
            <td class="table-cell--detail">
              <?php if (trim($detail) === ''): ?>
                Bez podrobností
              <?php elseif (mb_strlen($detail, 'UTF-8') <= 200): ?>
                <?= h($detail) ?>
              <?php elseif ($entry['action'] === 'cron'): ?>
                <?php $boundary = mb_strrpos(mb_substr($detail, 0, 200, 'UTF-8'), '; ', 0, 'UTF-8'); ?>
                <?php if ($boundary !== false): ?>
                  <?= h(mb_substr($detail, 0, $boundary, 'UTF-8')) ?>
                <?php endif; ?>
                <details>
                  <summary><?= $boundary === false ? 'Celý záznam cronu' : 'Další údaje cronu' ?>, záznam č. <?= (int)$entry['id'] ?></summary>
                  <p><?= h($boundary === false ? $detail : mb_substr($detail, $boundary + 2, null, 'UTF-8')) ?></p>
                </details>
              <?php else: ?>
                <?= h(mb_substr($detail, 0, 200, 'UTF-8')) ?>… (zkráceno)
              <?php endif; ?>
            </td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?= renderPager($page, $pages, $paginBase, 'Stránkování audit logu', 'Předchozí stránka audit logu', 'Další stránka audit logu', 'audit-log-results') ?>
<?php endif; ?>

<?php adminFooter(); ?>
