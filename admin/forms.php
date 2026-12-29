<?php
require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu formulářů nemáte potřebné oprávnění.');
requireModuleEnabled('forms');

$query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$statusFilter = is_string($_GET['status'] ?? null) ? trim($_GET['status']) : 'all';
$statusLabels = ['all' => 'Všechny formuláře', 'active' => 'Jen aktivní', 'inactive' => 'Jen neaktivní'];
if (!isset($statusLabels[$statusFilter])) {
    $statusFilter = 'all';
}

$filters = [];
if ($query !== '') {
    $filters['q'] = $query;
}
if ($statusFilter !== 'all') {
    $filters['status'] = $statusFilter;
}
$requestedPage = inputInt('get', 'strana') ?? 1;
$listPath = BASE_URL . '/admin/forms.php';
$requestedRedirect = appendUrlQuery($listPath, $filters + ['strana' => $requestedPage > 1 ? $requestedPage : null]);
$currentRedirect = $requestedRedirect;
$counts = array_fill_keys(array_keys($statusLabels), 0);
$forms = [];
$loadFailed = false;
try {
    $pdo = db_connect();
    $where = 'WHERE 1';
    $params = [];
    if (preg_match('/^#([1-9][0-9]*)$/D', $query, $matches)) {
        $where .= ' AND f.id = ?';
        $params[] = $matches[1];
    } elseif ($query !== '') {
        $where .= " AND (f.title LIKE ? ESCAPE '!' OR f.slug LIKE ? ESCAPE '!' OR f.description LIKE ? ESCAPE '!')";
        $params = array_fill(0, 3, siteSearchLikePattern($query));
    }

    $countStmt = $pdo->prepare("SELECT f.is_active, COUNT(*) AS cnt FROM cms_forms f {$where} GROUP BY f.is_active");
    $countStmt->execute($params);
    foreach ($countStmt->fetchAll() as $row) {
        $counts[(int)$row['is_active'] === 1 ? 'active' : 'inactive'] += (int)$row['cnt'];
        $counts['all'] += (int)$row['cnt'];
    }
    $pagination = paginateArray($counts[$statusFilter], 25, $requestedPage);
    $currentRedirect = appendUrlQuery($listPath, $filters + ['strana' => $pagination['page'] > 1 ? $pagination['page'] : null]);
    if ($statusFilter === 'active') {
        $where .= ' AND f.is_active = 1';
    } elseif ($statusFilter === 'inactive') {
        $where .= ' AND f.is_active <> 1';
    }

    $stmt = $pdo->prepare(
        "SELECT f.id, f.title, f.slug, f.is_active, f.show_in_nav, f.created_at, f.updated_at,
                " . formDeleteImpactSql() . ",
                (SELECT COUNT(*) FROM cms_form_submissions WHERE form_id = f.id AND status = 'new') AS new_submission_count,
                (SELECT COUNT(*) FROM cms_form_submissions WHERE form_id = f.id AND status IN ('new', 'in_progress')) AS open_submission_count
         FROM cms_forms f
         {$where}
         ORDER BY f.created_at DESC, f.id DESC
         LIMIT {$pagination['perPage']} OFFSET {$pagination['offset']}"
    );
    $stmt->execute($params);
    $forms = $stmt->fetchAll();
} catch (\PDOException $e) {
    $loadFailed = true;
    koraLog('warning', 'admin forms overview query failed', [
        'status_filter' => $statusFilter,
        'has_query' => $query !== '',
        'exception' => $e,
    ]);
}

$returnParams = $currentRedirect !== $listPath ? ['redirect' => $currentRedirect] : [];
$createUrl = appendUrlQuery('form_form.php', $returnParams);
$pagerBase = 'forms.php?' . ($filters ? http_build_query($filters) . '&' : '');
$deleteError = is_string($_GET['delete_error'] ?? null) ? trim($_GET['delete_error']) : '';
$deleteErrorFormId = inputInt('get', 'delete_error_id');
$deleteErrorVisible = in_array($deleteErrorFormId, array_map('intval', array_column($forms, 'id')), true);
$deleteErrorMessage = match ($deleteError) {
    'confirm_required' => 'Formulář nejde smazat bez potvrzení kontroly dopadu.',
    'changed' => 'Formulář, odpovědi nebo historie se mezitím změnily. Nic nebylo smazáno. Zkontrolujte aktuální počty a znovu potvrďte smazání.',
    'failed' => 'Smazání se nepodařilo dokončit. Zkontrolujte aktuální stav formuláře.',
    'invalid' => 'Formulář nejde smazat, protože už není dostupný. Vyberte formulář ze seznamu znovu.',
    default => '',
};
// Match the posted page, even if its last row was just removed.
$deleteSuccessMessage = '';
if (($_GET['deleted'] ?? null) === '1' && ($_SESSION['form_deleted_target'] ?? null) === $requestedRedirect) {
    unset($_SESSION['form_deleted_target']);
    if ($deleteErrorMessage === '') {
        $deleteSuccessMessage = 'Formulář byl smazán.';
    }
}

adminHeader('Formuláře');
?>
<?php if ($deleteSuccessMessage !== ''): ?><p class="success" role="status"><?= h($deleteSuccessMessage) ?></p><?php endif; ?>
<?php if ($deleteErrorMessage !== ''): ?>
  <p id="form-delete-error" class="error" role="alert" aria-atomic="true"><?= h($deleteErrorMessage) ?>
    <?php if ($deleteErrorVisible && $deleteError !== 'invalid'): ?>
      <a href="#confirm-form-delete-<?= $deleteErrorFormId ?>">Přejít k potvrzení smazání formuláře č. <?= $deleteErrorFormId ?></a>
    <?php elseif (!$loadFailed && $deleteErrorFormId !== null && $deleteError !== 'invalid'): ?>
      Formulář není na této stránce. <a href="forms.php?q=%23<?= $deleteErrorFormId ?>">Vyhledat formulář č. <?= $deleteErrorFormId ?></a>
    <?php endif; ?>
  </p>
<?php endif; ?>

<p class="section-subtitle">Na jednom místě připravíte veřejné formuláře, jejich pole i přehled doručených odpovědí.</p>
<div class="button-row">
  <a href="<?= h($createUrl) ?>" class="btn btn-primary">Vytvořit formulář</a>
  <details>
    <summary>Vytvořit ze šablony</summary>
    <ul>
      <?php foreach (formPresetDefinitions() as $key => $preset): ?>
        <li><a href="<?= h(appendUrlQuery('form_form.php', ['preset' => $key] + $returnParams)) ?>"><?= h($key === 'contact_basic' ? 'Kontaktní formulář' : $preset['label']) ?></a></li>
      <?php endforeach; ?>
    </ul>
  </details>
</div>

<form method="get" action="forms.php">
  <fieldset class="admin-fieldset-card">
    <legend>Výběr formulářů</legend>
    <div class="button-row button-row--baseline admin-stack-sm">
      <label for="forms-q">Hledat formuláře</label>
      <input type="search" id="forms-q" name="q" value="<?= h($query) ?>" aria-describedby="forms-search-help">
      <label for="forms-status">Stav</label>
      <select id="forms-status" name="status">
        <?php foreach ($statusLabels as $value => $label): ?>
          <option value="<?= h($value) ?>"<?= $statusFilter === $value ? ' selected' : '' ?>><?= h($label) ?><?= $loadFailed ? '' : ' (' . $counts[$value] . ')' ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn">Použít filtr</button>
      <?php if ($filters): ?>
        <a href="forms.php" class="btn">Zrušit filtr</a>
      <?php endif; ?>
    </div>
    <p class="field-help field-help--flush" id="forms-search-help">Zadejte část názvu, adresy za /forms/ nebo popisu. Podle čísla hledejte například #12.</p>
  </fieldset>
</form>

<?php if ($loadFailed): ?>
  <p class="error" role="alert">Přehled formulářů se nepodařilo načíst. <a href="<?= h($currentRedirect) ?>">Zkusit znovu</a></p>
<?php elseif (!$forms): ?>
  <?php if ($pagination['total'] > 0): ?>
    <p role="status">Seznam se mezitím změnil. <a href="<?= h($currentRedirect) ?>">Obnovit přehled</a>.</p>
  <?php elseif ($filters): ?>
    <p role="status">Pro zadaný filtr se nenašel žádný formulář.
      <?php if ($counts['all'] > 0): ?>
        <a href="<?= h(appendUrlQuery('forms.php', ['q' => $query])) ?>">Zobrazit všechny stavy (<?= $counts['all'] ?>)</a>.
      <?php else: ?>
        <a href="forms.php">Zobrazit všechny formuláře</a>.
      <?php endif; ?>
    </p>
  <?php else: ?>
    <p>Zatím tu nejsou žádné formuláře. <a href="<?= h($createUrl) ?>">Vytvořit první formulář</a>.</p>
  <?php endif; ?>
<?php else: ?>
  <p id="forms-results" role="status" tabindex="-1">
    Zobrazeno <?= $pagination['offset'] + 1 ?> až <?= $pagination['offset'] + count($forms) ?> z <?= $pagination['total'] ?>.
    Stránka <?= $pagination['page'] ?> z <?= $pagination['totalPages'] ?>.
  </p>
  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="forms-table-caption">
    <table>
      <caption id="forms-table-caption">Přehled formulářů</caption>
      <thead>
        <tr>
          <th scope="col">Název</th>
          <th scope="col">Pole</th>
          <th scope="col">Odpovědi</th>
          <th scope="col">Otevřené</th>
          <th scope="col">Stav</th>
          <th scope="col">Akce</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($forms as $form): ?>
        <?php
          $formId = (int)$form['id'];
          $formTitle = trim((string)$form['title']);
          $formLabel = ($formTitle !== '' ? $formTitle : 'Bez názvu') . ' (#' . $formId . ')';
          $isActive = (int)$form['is_active'] === 1;
          $publicPath = formPublicPath($form);
          $editUrl = appendUrlQuery('form_form.php', ['id' => $formId] + $returnParams);
          $inboxUrl = static fn (string $status): string => appendUrlQuery('form_submissions.php', ['id' => $formId, 'status' => $status] + $returnParams);
          $openCount = (int)$form['open_submission_count'];
          $newCount = (int)$form['new_submission_count'];
          $inProgressCount = $openCount - $newCount;
          $deleteConfirmField = 'confirm_form_delete_' . $formId;
          $deleteConfirmId = 'confirm-form-delete-' . $formId;
          $deleteReviewId = 'form-delete-review-' . $formId;
          $deleteFieldErrorId = 'confirm-form-delete-' . $formId . '-error';
          $deleteHasError = $deleteErrorFormId === $formId && in_array($deleteError, ['confirm_required', 'changed', 'failed'], true);
          $deleteErrorFields = $deleteHasError && $deleteError === 'confirm_required' ? [$deleteConfirmField] : [];
          ?>
        <tr>
          <th scope="row">
            <?= h($formLabel) ?><br>
            <small class="table-meta"><?= h($publicPath) ?></small>
          </th>
          <td><?= (int)$form['field_count'] ?></td>
          <td>
            <a href="<?= h($inboxUrl('all')) ?>">Odpovědi (<?= (int)$form['submission_count'] ?>)<span class="sr-only">: <?= h($formLabel) ?></span></a>
          </td>
          <td>
            <?php if ($openCount > 0): ?>
              <strong><?= $openCount ?></strong>
              <?php if ($newCount > 0): ?>
                <br><a class="text-pending" href="<?= h($inboxUrl('new')) ?>">Nové (<?= $newCount ?>)<span class="sr-only">: <?= h($formLabel) ?></span></a>
              <?php endif; ?>
              <?php if ($inProgressCount > 0): ?>
                <br><a href="<?= h($inboxUrl('in_progress')) ?>">Rozpracované (<?= $inProgressCount ?>)<span class="sr-only">: <?= h($formLabel) ?></span></a>
              <?php endif; ?>
            <?php else: ?>
              0
            <?php endif; ?>
          </td>
          <td>
            <?= $isActive ? 'Aktivní' : 'Neaktivní' ?>
            <br><small class="table-meta"><?= formVisibleInPublicNavigation($form) ? 'v navigaci webu' : 'mimo navigaci' ?></small>
          </td>
          <td class="actions">
            <a href="<?= h($editUrl) ?>" class="btn">Upravit<span class="sr-only">: <?= h($formLabel) ?></span></a>
            <?php if ($isActive): ?>
              <a href="<?= h($publicPath) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<span class="sr-only">: <?= h($formLabel) ?></span><?= newWindowLinkSrOnlySuffix() ?></a>
            <?php endif; ?>
            <details class="form-delete-review"<?= $deleteHasError ? ' open' : '' ?>>
              <summary>Smazat formulář<span class="sr-only">: <?= h($formLabel) ?></span></summary>
              <form action="form_delete.php" method="post" class="admin-inline-form" autocomplete="off"
                    data-confirm="Smazat formulář <?= h($formLabel) ?> včetně všech odpovědí, historie a příloh?"<?= $deleteHasError ? ' aria-describedby="form-delete-error"' : '' ?>>
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="id" value="<?= $formId ?>">
                <input type="hidden" name="form_delete_review_<?= $formId ?>" value="<?= h(formDeleteReview($form)) ?>">
                <input type="hidden" name="redirect" value="<?= h($currentRedirect) ?>">
                <fieldset class="admin-inline-fieldset">
                  <legend>Smazání formuláře <?= h($formLabel) ?></legend>
                  <p id="<?= h($deleteReviewId) ?>" class="field-help field-help--flush">
                    <?= $isActive ? 'Smazání odstraní veřejný formulář' : 'Smazání odstraní neaktivní formulář' ?> <?= h($publicPath) ?>
                    včetně všech polí, odpovědí, jejich historie a nahraných příloh.
                    Počet polí: <?= (int)$form['field_count'] ?>,
                    počet odpovědí: <?= (int)$form['submission_count'] ?>,
                    počet záznamů historie odpovědí: <?= (int)$form['history_count'] ?>.
                    Tuto akci nejde vrátit zpět.
                  </p>
                  <label for="<?= h($deleteConfirmId) ?>" class="admin-checkbox-label">
                    <input
                      type="checkbox"
                      id="<?= h($deleteConfirmId) ?>"
                      name="<?= h($deleteConfirmField) ?>"
                      value="1"
                      required
                      aria-required="true"<?= adminFieldAttributes($deleteConfirmField, $deleteErrorFields, [], [$deleteReviewId], $deleteFieldErrorId) ?>>
                    Potvrzuji smazání formuláře <?= h($formLabel) ?> a jeho odpovědí.
                  </label>
                  <?php adminRenderFieldError($deleteConfirmField, $deleteErrorFields, [], 'Před smazáním formuláře potvrďte, že jste zkontrolovali počet polí, odpovědí, historii odpovědí a případné přílohy.', $deleteFieldErrorId); ?>
                  <button type="submit" class="btn btn-danger">Trvale smazat<span class="sr-only">: <?= h($formLabel) ?></span></button>
                </fieldset>
              </form>
            </details>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= renderPager($pagination['page'], $pagination['totalPages'], $pagerBase, 'Stránkování formulářů', 'Předchozí', 'Další', 'forms-results') ?>
  <script nonce="<?= h(cspNonce()) ?>">
  document.querySelectorAll('.form-delete-review').forEach((review) => {
      const reset = () => { review.querySelector('input[type="checkbox"]').checked = false; };
      review.addEventListener('toggle', () => { if (!review.open) reset(); });
      window.addEventListener('pageshow', reset);
  });
  </script>
<?php endif; ?>

<?php adminFooter(); ?>
