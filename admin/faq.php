<?php
require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu FAQ nemáte potřebné oprávnění.');
requireModuleEnabled('faq');

$pdo = db_connect();
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$statusFilter = is_string($_GET['status'] ?? null) ? trim($_GET['status']) : 'all';
$categoryFilter = inputInt('get', 'kat');
$feedbackFilter = is_string($_GET['feedback'] ?? null) ? trim($_GET['feedback']) : 'all';
$allowedStatusFilters = ['all', 'draft', 'pending', 'published', 'hidden'];
if (!in_array($statusFilter, $allowedStatusFilters, true)) {
    $statusFilter = 'all';
}
if (!in_array($feedbackFilter, ['all', 'needs'], true)) {
    $feedbackFilter = 'all';
}

$faqCategories = $pdo->query(
    "SELECT id, name, slug, parent_id, sort_order
     FROM cms_faq_categories
     ORDER BY sort_order, name"
)->fetchAll();
$categoryLabels = faqCategoryLabels($faqCategories);

$whereParts = ['f.deleted_at IS NULL'];
$params = [];

if ($q !== '') {
    $whereParts[] = '(f.question LIKE ? OR f.excerpt LIKE ? OR f.answer LIKE ? OR c.name LIKE ?)';
    for ($i = 0; $i < 4; $i++) {
        $params[] = '%' . $q . '%';
    }
}

if (in_array($statusFilter, ['draft', 'pending'], true)) {
    $whereParts[] = 'f.status = ?';
    $params[] = $statusFilter;
} elseif ($statusFilter === 'published') {
    $whereParts[] = "COALESCE(f.status,'published') = 'published' AND f.is_published = 1";
} elseif ($statusFilter === 'hidden') {
    $whereParts[] = "COALESCE(f.status,'published') = 'published' AND f.is_published = 0";
}

if ($categoryFilter !== null && $categoryFilter > 0) {
    $whereParts[] = 'f.category_id = ?';
    $params[] = $categoryFilter;
}

if ($feedbackFilter === 'needs') {
    $whereParts[] = '(COALESCE(ff.not_helpful_count, 0) > 0 AND COALESCE(ff.not_helpful_count, 0) >= COALESCE(ff.helpful_count, 0))';
}

$whereSql = 'WHERE ' . implode(' AND ', $whereParts);

$stmt = $pdo->prepare(
    "SELECT f.id, f.question, f.slug, f.excerpt, f.answer, f.is_published,
            COALESCE(f.status,'published') AS status, f.created_at, f.updated_at,
            f.category_id,
            COALESCE(ff.helpful_count, 0) AS helpful_count,
            COALESCE(ff.not_helpful_count, 0) AS not_helpful_count
     FROM cms_faqs f
     LEFT JOIN cms_faq_categories c ON c.id = f.category_id
     LEFT JOIN (
        SELECT faq_id,
               SUM(vote = 'helpful') AS helpful_count,
               SUM(vote = 'not_helpful') AS not_helpful_count
        FROM cms_faq_feedback
        GROUP BY faq_id
     ) ff ON ff.faq_id = f.id
     {$whereSql}
     ORDER BY c.sort_order, c.name, COALESCE(f.updated_at, f.created_at) DESC, f.id DESC"
);
$stmt->execute($params);
$faqs = array_map(
    static fn (array $faq): array => hydrateFaqPresentation($faq),
    $stmt->fetchAll()
);

$canApproveFaq = currentUserHasCapability('content_approve_shared');
$deleteError = $_GET['delete_error'] ?? '';
$deleteErrorId = inputInt('get', 'delete_error_id');
$deleteErrorMessage = match ($deleteError) {
    'confirm_required' => 'Otázka nebyla smazána. Potvrďte přesun vybrané otázky do Koše.',
    'invalid' => 'Otázka už není dostupná. Nebyla provedena nová změna.',
    'save' => 'Otázku se nepodařilo přesunout do Koše. Zkontrolujte seznam a zkuste akci znovu.',
    default => '',
};

adminHeader('Znalostní báze');
?>
<?php if ($deleteErrorMessage !== ''): ?><p class="error" role="alert" aria-atomic="true"><?= h($deleteErrorMessage) ?></p><?php endif; ?>
<?php if (($_GET['msg'] ?? '') === 'deleted'): ?><p class="success" role="status">Otázka byla přesunuta do Koše.</p><?php endif; ?>
<p class="button-row button-row--start">
  <a href="faq_form.php" class="btn">+ Přidat otázku</a>
  <a href="faq_cats.php">Kategorie FAQ</a>
</p>

<form method="get" class="admin-stack-sm">
  <fieldset class="admin-filter-fieldset button-row button-row--baseline">
  <legend class="sr-only">Filtrování otázek FAQ</legend>
  <div>
    <label for="q" class="visually-hidden">Hledat ve FAQ</label>
    <input type="search" id="q" name="q" placeholder="Hledat ve FAQ…"
           value="<?= h($q) ?>" class="admin-search-input">
  </div>
  <div>
    <label for="status">Stav</label>
    <select id="status" name="status">
      <option value="all"<?= $statusFilter === 'all' ? ' selected' : '' ?>>Vše</option>
      <option value="draft"<?= $statusFilter === 'draft' ? ' selected' : '' ?>>Koncept</option>
      <option value="published"<?= $statusFilter === 'published' ? ' selected' : '' ?>>Publikováno</option>
      <option value="pending"<?= $statusFilter === 'pending' ? ' selected' : '' ?>>Čekající</option>
      <option value="hidden"<?= $statusFilter === 'hidden' ? ' selected' : '' ?>>Skryté</option>
    </select>
  </div>
  <div>
    <label for="kat">Kategorie</label>
    <select id="kat" name="kat">
      <option value="">Všechny kategorie</option>
      <?php foreach ($faqCategories as $category): ?>
        <option value="<?= (int)$category['id'] ?>"<?= $categoryFilter !== null && $categoryFilter === (int)$category['id'] ? ' selected' : '' ?>>
          <?= h($categoryLabels[(int)$category['id']]) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label for="feedback">Zpětná vazba</label>
    <select id="feedback" name="feedback">
      <option value="all"<?= $feedbackFilter === 'all' ? ' selected' : '' ?>>Vše</option>
      <option value="needs"<?= $feedbackFilter === 'needs' ? ' selected' : '' ?>>Potřebuje doplnit</option>
    </select>
  </div>
  <button type="submit" class="btn">Použít filtr</button>
  <?php if ($q !== '' || $statusFilter !== 'all' || $categoryFilter !== null || $feedbackFilter !== 'all'): ?>
    <a href="faq.php" class="btn">Zrušit filtr</a>
  <?php endif; ?>
  </fieldset>
</form>

<?php if (empty($faqs)): ?>
  <p>
    <?php if ($q !== '' || $statusFilter !== 'all' || $categoryFilter !== null || $feedbackFilter !== 'all'): ?>
      Pro zvolený filtr tu teď nejsou žádné otázky.
    <?php else: ?>
      Zatím tu nejsou žádné otázky. <a href="faq_form.php">Přidat první otázku</a>.
    <?php endif; ?>
  </p>
<?php else: ?>
  <?= bulkActions('faq', BASE_URL . '/admin/faq.php', 'Hromadné akce se znalostní bází', 'položka', $canApproveFaq) ?>
  <table>
    <caption>Přehled otázek FAQ</caption>
    <thead>
      <tr>
        <th scope="col"><label for="check-all" class="sr-only">Vybrat vše</label><input type="checkbox" id="check-all"></th>
        <th scope="col">Otázka</th>
        <th scope="col">Kategorie</th>
        <th scope="col">Užitečnost</th>
        <th scope="col">Stav</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($faqs as $faq): ?>
      <tr<?= $faq['status'] === 'pending' ? ' class="table-row--pending"' : '' ?>>
        <td><label for="faq-select-<?= (int)$faq['id'] ?>" class="sr-only">Vybrat <?= h((string)$faq['question']) ?></label><input type="checkbox" id="faq-select-<?= (int)$faq['id'] ?>" name="ids[]" value="<?= (int)$faq['id'] ?>" form="bulk-form"></td>
        <td>
          <strong><?= h((string)$faq['question']) ?></strong><br>
          <small class="table-meta">/faq/<?= h((string)$faq['slug']) ?></small>
          <?php if ($faq['excerpt'] !== ''): ?>
            <br><small class="table-meta"><?= h((string)$faq['excerpt']) ?></small>
          <?php endif; ?>
        </td>
        <td><?= h($categoryLabels[(int)$faq['category_id']] ?? '–') ?></td>
        <td>
          <?php
            $helpfulCount = (int)($faq['helpful_count'] ?? 0);
        $notHelpfulCount = (int)($faq['not_helpful_count'] ?? 0);
        ?>
          <span class="table-meta">Pomohlo: <?= $helpfulCount ?></span><br>
          <span class="table-meta">Potřebuje doplnit: <?= $notHelpfulCount ?></span>
        </td>
        <td>
          <?php if ($faq['status'] === 'pending'): ?>
            <strong class="status-badge status-badge--pending">Čeká na schválení</strong>
          <?php elseif ($faq['status'] === 'draft'): ?>
            Koncept
          <?php elseif ((int)$faq['is_published'] === 1): ?>
            Publikováno
          <?php else: ?>
            <strong>Skryto</strong>
          <?php endif; ?>
        </td>
        <td class="actions">
          <a href="faq_form.php?id=<?= (int)$faq['id'] ?>" class="btn">Upravit<span class="sr-only">: <?= h($faq['question']) ?></span></a>
          <?php if ($faq['is_publicly_visible']): ?>
            <a href="<?= h(faqPublicPath($faq)) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<span class="sr-only">: <?= h((string)$faq['question']) ?></span><?= newWindowLinkSrOnlySuffix() ?></a>
          <?php endif; ?>
          <?php if ($faq['status'] === 'pending' && $canApproveFaq): ?>
            <form action="approve.php" method="post">
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="module" value="faq">
              <input type="hidden" name="id" value="<?= (int)$faq['id'] ?>">
              <input type="hidden" name="redirect" value="<?= h(BASE_URL) ?>/admin/faq.php">
              <button type="submit" class="btn btn-success">Schválit<span class="sr-only">: <?= h($faq['question']) ?></span></button>
            </form>
          <?php endif; ?>
          <?php
            $confirmField = 'confirm_faq_delete_' . (int)$faq['id'];
        $deleteFields = $deleteError === 'confirm_required' && $deleteErrorId === (int)$faq['id'] ? [$confirmField] : [];
        ?>
          <form action="faq_delete.php" method="post" novalidate>
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= (int)$faq['id'] ?>">
            <fieldset class="admin-inline-fieldset">
              <legend class="sr-only">Přesun do Koše: <?= h($faq['question']) ?></legend>
              <label for="<?= h($confirmField) ?>" class="admin-checkbox-label">
                <input type="checkbox" id="<?= h($confirmField) ?>" name="<?= h($confirmField) ?>" value="1" required
                       <?= adminFieldAttributes($confirmField, $deleteFields) ?>>
                Potvrzuji přesun do Koše<span class="sr-only">: <?= h($faq['question']) ?></span>
              </label>
              <?php adminRenderFieldError($confirmField, $deleteFields, [], 'Zaškrtněte potvrzení u otázky, kterou chcete přesunout do Koše.'); ?>
              <button type="submit" class="btn btn-danger">Přesunout do Koše<span class="sr-only">: <?= h($faq['question']) ?></span></button>
            </fieldset>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?= bulkCheckboxJs() ?>
<?php endif; ?>

<?php adminFooter(); ?>
