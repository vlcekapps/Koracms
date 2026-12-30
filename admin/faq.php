<?php
require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu FAQ nemáte potřebné oprávnění.');
requireModuleEnabled('faq');

$pdo = db_connect();
$context = faqAdminListingContext($_GET);
$q = $context['q'] ?? '';
$statusFilter = $context['status'] ?? 'all';
$categoryFilter = $context['kat'] ?? null;
$feedbackFilter = $context['feedback'] ?? 'all';
unset($context['strana']);

$faqCategories = $pdo->query(
    "SELECT id, name, slug, parent_id, sort_order
     FROM cms_faq_categories
     ORDER BY sort_order, name"
)->fetchAll();
$categoryLabels = faqCategoryLabels($faqCategories);

$whereParts = ['f.deleted_at IS NULL'];
$params = [];

if ($q !== '') {
    $whereParts[] = "(f.question LIKE ? ESCAPE '!' OR f.excerpt LIKE ? ESCAPE '!'
        OR f.answer LIKE ? ESCAPE '!' OR c.name LIKE ? ESCAPE '!')";
    $params = array_fill(0, 4, siteSearchLikePattern($q));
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
    $children = [];
    foreach ($faqCategories as $category) {
        $children[(int)$category['parent_id']][] = $category;
    }
    $ids = faqCategoryDescendantIds($children, $categoryFilter);
    $whereParts[] = 'f.category_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
    array_push($params, ...$ids);
}

if ($feedbackFilter === 'needs') {
    $whereParts[] = '(COALESCE(ff.not_helpful_count, 0) > 0 AND COALESCE(ff.not_helpful_count, 0) >= COALESCE(ff.helpful_count, 0))';
}

$from = ' FROM cms_faqs f LEFT JOIN cms_faq_categories c ON c.id = f.category_id';
$feedbackJoin = " LEFT JOIN (
        SELECT faq_id, SUM(vote = 'helpful') AS helpful_count, SUM(vote = 'not_helpful') AS not_helpful_count
        FROM cms_faq_feedback GROUP BY faq_id
     ) ff ON ff.faq_id = f.id";
$whereSql = ' WHERE ' . implode(' AND ', $whereParts);
$countSql = 'SELECT COUNT(*)' . $from . ($feedbackFilter === 'needs' ? $feedbackJoin : '') . $whereSql;
$pagination = paginate($pdo, $countSql, $params, 20);
$pagerBase = appendUrlQuery(BASE_URL . '/admin/faq.php', $context) . ($context === [] ? '?' : '&');
if ($pagination['page'] > 1) {
    $context['strana'] = $pagination['page'];
}
$listUrl = appendUrlQuery(BASE_URL . '/admin/faq.php', $context);
$stmt = $pdo->prepare(
    "SELECT f.*, COALESCE(ff.helpful_count, 0) AS helpful_count,
            COALESCE(ff.not_helpful_count, 0) AS not_helpful_count
     {$from}{$feedbackJoin}{$whereSql}
     ORDER BY c.sort_order, c.name, COALESCE(f.updated_at, f.created_at) DESC, f.id DESC LIMIT ? OFFSET ?"
);
$stmt->execute([...$params, $pagination['perPage'], $pagination['offset']]);
$faqs = array_map(static function (array $faq): array {
    $faq['review'] = faqEditorReview($faq);
    return hydrateFaqPresentation($faq);
}, $stmt->fetchAll());

$canApproveFaq = currentUserHasCapability('content_approve_shared');
$deleteError = $_GET['delete_error'] ?? '';
$deleteErrorId = inputInt('get', 'delete_error_id');
$deleteErrorMessage = match ($deleteError) {
    'confirm_required' => 'Otázka nebyla smazána. Potvrďte přesun vybrané otázky do Koše.',
    'changed' => 'Otázka se mezitím změnila. Před přesunem do Koše znovu zkontrolujte její obsah.',
    'invalid' => 'Otázka už není dostupná. Nebyla provedena nová změna.',
    'save' => 'Otázku se nepodařilo přesunout do Koše. Zkontrolujte seznam a zkuste akci znovu.',
    default => '',
};

adminHeader('Znalostní báze');
?>
<?php if ($deleteErrorMessage !== ''): ?><p class="error" role="alert" aria-atomic="true"><?= h($deleteErrorMessage) ?></p><?php endif; ?>

<p class="button-row button-row--start">
  <a href="<?= h(appendUrlQuery('faq_form.php', $context)) ?>" class="btn">+ Přidat otázku</a>
  <a href="faq_cats.php">Kategorie FAQ</a>
</p>

<form method="get" class="admin-stack-sm">
  <fieldset class="admin-filter-fieldset button-row button-row--baseline">
  <legend class="sr-only">Filtrování otázek FAQ</legend>
  <div>
    <label for="q">Hledat ve FAQ</label>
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
    <label for="kat">Kategorie včetně podkategorií</label>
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
    <select id="feedback" name="feedback" aria-describedby="faq-feedback-filter-help">
      <option value="all"<?= $feedbackFilter === 'all' ? ' selected' : '' ?>>Vše</option>
      <option value="needs"<?= $feedbackFilter === 'needs' ? ' selected' : '' ?>>Potřebuje doplnit</option>
    </select>
  </div>
  <button type="submit" class="btn">Použít filtr</button>
  <?php if ($q !== '' || $statusFilter !== 'all' || $categoryFilter !== null || $feedbackFilter !== 'all'): ?>
    <a href="faq.php" class="btn">Zrušit filtr</a>
  <?php endif; ?>
  </fieldset>
  <small id="faq-feedback-filter-help" class="field-help">Potřebuje doplnit: alespoň jeden záporný hlas a záporných hlasů je stejně nebo více než kladných.</small>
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
  <?= bulkActions('faq', $listUrl, 'Hromadné akce se znalostní bází', 'položka', $canApproveFaq) ?>
  <div class="table-responsive" tabindex="0" role="region" aria-labelledby="faq-overview-caption">
  <table>
    <caption id="faq-overview-caption">Přehled otázek FAQ (celkem <?= $pagination['total'] ?>)</caption>
    <thead>
      <tr>
        <th scope="col"><label for="check-all" class="sr-only">Vybrat vše na této stránce</label><input type="checkbox" id="check-all"></th>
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
        <td>
          <input type="hidden" name="faq_reviews[<?= (int)$faq['id'] ?>]" value="<?= h($faq['review']) ?>" form="bulk-form">
          <label for="faq-select-<?= (int)$faq['id'] ?>" class="sr-only">Vybrat <?= h((string)$faq['question']) ?></label><input type="checkbox" id="faq-select-<?= (int)$faq['id'] ?>" name="ids[]" value="<?= (int)$faq['id'] ?>" form="bulk-form"></td>
        <td>
          <strong><?= h((string)$faq['question']) ?></strong><br>
          <small class="table-meta"><?= h($faq['public_path']) ?></small>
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
          <a href="<?= h(appendUrlQuery('faq_form.php', ['id' => (int)$faq['id']] + $context)) ?>" class="btn">Upravit<span class="sr-only">: <?= h($faq['question']) ?></span></a>
          <?php if ($faq['is_publicly_visible']): ?>
            <a href="<?= h(faqPublicPath($faq)) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<span class="sr-only">: <?= h((string)$faq['question']) ?></span><?= newWindowLinkSrOnlySuffix() ?></a>
          <?php endif; ?>
          <?php if ($faq['status'] === 'pending' && $canApproveFaq): ?>
            <form action="approve.php" method="post">
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="module" value="faq">
              <input type="hidden" name="id" value="<?= (int)$faq['id'] ?>">
              <input type="hidden" name="redirect" value="<?= h($listUrl) ?>">
              <input type="hidden" name="faq_review" value="<?= h($faq['review']) ?>">
              <fieldset class="admin-inline-fieldset">
                <legend class="sr-only">Schválení otázky</legend>
                <button type="submit" class="btn btn-success">Schválit<span class="sr-only">: <?= h($faq['question']) ?></span></button>
              </fieldset>
            </form>
          <?php endif; ?>
          <?php
            $confirmField = 'confirm_faq_delete_' . (int)$faq['id'];
        $deleteFields = $deleteError === 'confirm_required' && $deleteErrorId === (int)$faq['id'] ? [$confirmField] : [];
        ?>
          <form action="<?= h(appendUrlQuery('faq_delete.php', $context)) ?>" method="post" novalidate>
            <input type="hidden" name="faq_review" value="<?= h($faq['review']) ?>">
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= (int)$faq['id'] ?>">
            <fieldset class="admin-inline-fieldset">
              <legend class="sr-only">Přesun do Koše: <?= h($faq['question']) ?></legend>
              <label for="<?= h($confirmField) ?>" class="admin-checkbox-label">
                <input type="checkbox" id="<?= h($confirmField) ?>" name="<?= h($confirmField) ?>" value="1" required autocomplete="off"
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
  </div>
  <?= renderPager($pagination['page'], $pagination['totalPages'], $pagerBase, 'Stránkování otázek FAQ') ?>
  <?= bulkCheckboxJs() ?>
<?php endif; ?>

<?php adminFooter(); ?>
