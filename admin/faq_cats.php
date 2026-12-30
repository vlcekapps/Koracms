<?php
require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu kategorií FAQ nemáte potřebné oprávnění.');
requireModuleEnabled('faq');

$pdo = db_connect();
$success = false;
$error = '';
$fieldErrors = [];
$fieldErrorMessages = [];
$editId = inputInt('get', 'edit');
$deleteConfirmError = ($_GET['delete_error'] ?? '') === 'confirm_required';
$deleteErrorId = inputInt('get', 'delete_error_id');
$emptyForm = [
    'name' => '',
    'slug' => '',
    'description' => '',
    'meta_title' => '',
    'meta_description' => '',
    'sort_order' => '0',
    'parent_id' => '',
];
$formState = $emptyForm;

/**
 * @param array<int, list<array<string, mixed>>> $tree
 */
function renderFaqCategoryOptions(array $tree, int $parentId = 0, int $depth = 0, ?int $excludeId = null, ?int $selectedId = null): string
{
    $out = '';
    foreach ($tree[$parentId] ?? [] as $cat) {
        $cid = (int)$cat['id'];
        if ($cid === $excludeId) {
            continue;
        }

        $prefix = str_repeat('— ', $depth);
        $out .= '<option value="' . $cid . '"' . ($selectedId === $cid ? ' selected' : '') . '>'
            . h($prefix . (string)$cat['name'])
            . '</option>';
        $out .= renderFaqCategoryOptions($tree, $cid, $depth + 1, $excludeId, $selectedId);
    }

    return $out;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $updateId = inputInt('post', 'update_id');
    $parentId = inputInt('post', 'parent_id');
    $textField = static fn (string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
    $formState = [
        'name' => $textField('name'),
        'slug' => $textField('slug'),
        'description' => $textField('description'),
        'meta_title' => $textField('meta_title'),
        'meta_description' => $textField('meta_description'),
        'sort_order' => (string)max(0, (int)$textField('sort_order')),
        'parent_id' => $parentId !== null ? (string)$parentId : '',
    ];
    $editId = $updateId;

    $submittedSlug = faqCategorySlug($formState['slug'] !== '' ? $formState['slug'] : $formState['name']);
    if ($updateId === null && array_key_exists('update_id', $_POST)) {
        $error = 'Upravovaná kategorie neexistuje.';
    } elseif ($formState['name'] === '') {
        $error = 'Kategorii FAQ nejde uložit bez názvu. U pole Název je konkrétní nápověda.';
        $fieldErrors[] = 'name';
        $fieldErrorMessages['name'] = 'Doplňte krátký název kategorie, například Účet a přihlášení.';
    } elseif (mb_strlen($formState['name'], 'UTF-8') > 255) {
        $error = 'Název kategorie FAQ je příliš dlouhý.';
        $fieldErrors[] = 'name';
        $fieldErrorMessages['name'] = 'Zkraťte název nejvýše na 255 znaků.';
    } elseif (mb_strlen($formState['meta_title'], 'UTF-8') > 160) {
        $error = 'Meta title kategorie FAQ je příliš dlouhý. U pole Meta title je konkrétní nápověda.';
        $fieldErrors[] = 'meta_title';
        $fieldErrorMessages['meta_title'] = 'Zkraťte meta title nejvýše na 160 znaků, nebo pole nechte prázdné.';
    } elseif ($submittedSlug === '' || ($formState['slug'] !== '' && strlen($submittedSlug) > 150)) {
        $error = 'Slug veřejné FAQ kategorie není možné vytvořit. U pole Slug je konkrétní nápověda.';
        $fieldErrors[] = 'slug';
        $fieldErrorMessages['slug'] = 'Použijte alespoň jedno písmeno nebo číslo. Vhodný slug může vypadat třeba ucet-prihlaseni.';
        if (strlen($submittedSlug) > 150) {
            $fieldErrorMessages['slug'] = 'Zkraťte slug na 150 znaků nebo jej nechte prázdný.';
        }
    } else {
        try {
            $pdo->beginTransaction();
            // Validate against one locked hierarchy, including simultaneous reparenting.
            $parents = [];
            $existingCategory = null;
            foreach ($pdo->query('SELECT id, parent_id, slug FROM cms_faq_categories ORDER BY id FOR UPDATE') as $row) {
                $rowId = (int)$row['id'];
                $parents[$rowId] = $row['parent_id'] === null ? null : (int)$row['parent_id'];
                if ($rowId === $updateId) {
                    $existingCategory = $row;
                }
            }
            $uniqueSlug = uniqueFaqCategorySlug($pdo, $submittedSlug, $updateId);
            if ($updateId !== null && !$existingCategory) {
                $error = 'Upravovaná kategorie neexistuje.';
            } elseif (($parentId === null && ($_POST['parent_id'] ?? '') !== '')
                || !faqCategoryParentAllowed($parents, $updateId, $parentId)) {
                $error = 'Nadřazená kategorie není dostupná nebo by vznikl kruh.';
                $fieldErrors[] = 'parent_id';
                $fieldErrorMessages['parent_id'] = 'Vyberte jinou nadřazenou kategorii mimo vlastní větev nebo kořenovou kategorii.';
            } elseif ($formState['slug'] !== '' && $uniqueSlug !== $submittedSlug) {
                $error = 'Slug veřejné FAQ kategorie už používá jiná kategorie. U pole Slug je konkrétní nápověda.';
                $fieldErrors[] = 'slug';
                $fieldErrorMessages['slug'] = 'Zadejte jiný unikátní slug, nebo pole nechte prázdné a CMS ho vytvoří z názvu.';
            }
            if ($error !== '') {
                $pdo->rollBack();
            } else {
                $values = [$formState['name'], $uniqueSlug, $formState['description'], $formState['meta_title'],
                    $formState['meta_description'], (int)$formState['sort_order'], $parentId];
                if ($existingCategory !== null) {
                    $pdo->prepare(
                        'UPDATE cms_faq_categories SET name = ?, slug = ?, description = ?, meta_title = ?, meta_description = ?,
                         sort_order = ?, parent_id = ?, updated_at = NOW() WHERE id = ?'
                    )->execute([...$values, $updateId]);
                    $updatedCategory = ['id' => $updateId, 'slug' => $uniqueSlug];
                    upsertPathRedirect($pdo, faqCategoryPath($existingCategory), faqCategoryPath($updatedCategory), 301, true);
                } else {
                    $pdo->prepare(
                        'INSERT INTO cms_faq_categories (name, slug, description, meta_title, meta_description, sort_order, parent_id)
                         VALUES (?, ?, ?, ?, ?, ?, ?)'
                    )->execute($values);
                }
                $savedCategoryId = $updateId ?? (int)$pdo->lastInsertId();
                $pdo->commit();
                $success = true;
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            koraLog('warning', 'faq category save failed', ['id' => $updateId, 'exception' => $exception]);
            $error = 'Kategorii se nepodařilo uložit. Zkontrolujte údaje a zkuste uložení znovu.';
        }
        if ($success && isset($savedCategoryId)) {
            logAction($updateId === null ? 'faq_cat_add' : 'faq_cat_edit', 'id=' . $savedCategoryId);
            $editId = null;
            $formState = $emptyForm;
        }
    }
}

$successMessage = $success ? 'Kategorie uložena.' : '';
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['deleted'] ?? '') === '1') {
    $successMessage = 'Kategorie FAQ byla smazána.';
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $deleteConfirmError) {
    $error = 'Kategorii FAQ nejde smazat bez potvrzení kontroly dopadu. U pole Potvrzení smazání je konkrétní nápověda.';
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['delete_error'] ?? '') === 'failed') {
    $error = 'Kategorii se nepodařilo smazat. Zkontrolujte seznam a zkuste akci znovu.';
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['delete_error'] ?? '') === 'changed') {
    $error = 'Kategorie nebo její vazby se mezitím změnily. Zkontrolujte znovu dopad smazání a potvrďte ho.';
}
$createFormHasError = $error !== '' && $editId === null && $_SERVER['REQUEST_METHOD'] === 'POST';

$categories = $pdo->query('SELECT * FROM cms_faq_categories ORDER BY sort_order, name, id')->fetchAll();
$categoryImpacts = faqCategoryImpacts($pdo);
$categoryLabels = faqCategoryLabels($categories);

$categoryTree = [];
foreach ($categories as $cat) {
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $editId === (int)$cat['id']) {
        foreach (array_keys($emptyForm) as $field) {
            $formState[$field] = (string)($cat[$field] ?? '');
        }
    }
    $pid = $cat['parent_id'] !== null ? (int)$cat['parent_id'] : 0;
    $cat['name'] = $categoryLabels[(int)$cat['id']];
    $categoryTree[$pid][] = $cat;
}

adminHeader('Kategorie znalostní báze');
?>
<?php if ($successMessage !== ''): ?><p class="success" role="status"><?= h($successMessage) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p id="form-error" class="error" role="alert" aria-atomic="true"><?= h($error) ?></p><?php endif; ?>

<form method="post" novalidate<?= $createFormHasError ? ' aria-describedby="form-error"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <fieldset>
    <legend>Nová kategorie</legend>
    <div class="form-grid">
      <div class="form-group">
        <label for="name">Název <span aria-hidden="true">*</span></label>
        <input type="text" id="name" name="name" class="admin-input-auto" required aria-required="true" maxlength="255"
               value="<?= h($editId === null ? $formState['name'] : '') ?>"
               <?= adminFieldAttributes('name', $editId === null ? $fieldErrors : [], [], ['faq-category-name-help']) ?>>
        <small id="faq-category-name-help" class="field-help">Zobrazuje se ve filtrech, na landing stránce i v drobečkové navigaci.</small>
        <?php adminRenderFieldError('name', $editId === null ? $fieldErrors : [], [], $fieldErrorMessages['name'] ?? ''); ?>
      </div>
      <div class="form-group">
        <label for="slug">Slug</label>
        <input type="text" id="slug" name="slug" class="admin-input-auto" maxlength="150" pattern="[a-z0-9\-]+"
               value="<?= h($editId === null ? $formState['slug'] : '') ?>"
               <?= adminFieldAttributes('slug', $editId === null ? $fieldErrors : [], [], ['faq-category-slug-help']) ?>>
        <small id="faq-category-slug-help" class="field-help">Volitelné. Veřejná adresa bude mít tvar <code>/faq/kategorie/slug-kategorie</code>.</small>
        <?php adminRenderFieldError('slug', $editId === null ? $fieldErrors : [], [], $fieldErrorMessages['slug'] ?? ''); ?>
      </div>
      <div class="form-group">
        <label for="parent_id">Nadřazená kategorie</label>
        <select id="parent_id" name="parent_id" <?= adminFieldAttributes('parent_id', $editId === null ? $fieldErrors : []) ?>>
          <option value="">Kořenová kategorie</option>
          <?= renderFaqCategoryOptions($categoryTree, 0, 0, null, $editId === null && $formState['parent_id'] !== '' ? (int)$formState['parent_id'] : null) ?>
        </select>
        <?php adminRenderFieldError('parent_id', $editId === null ? $fieldErrors : [], [], $fieldErrorMessages['parent_id'] ?? ''); ?>
      </div>
      <div class="form-group">
        <label for="sort_order">Pořadí</label>
        <input type="number" id="sort_order" name="sort_order" class="admin-input-auto" min="0"
               value="<?= h($editId === null ? $formState['sort_order'] : '0') ?>">
      </div>
    </div>

    <label for="description">Popis</label>
    <textarea id="description" name="description" rows="4" aria-describedby="faq-category-description-help"><?= h($editId === null ? $formState['description'] : '') ?></textarea>
    <small id="faq-category-description-help" class="field-help">Zobrazí se na veřejné stránce kategorie nad seznamem otázek.</small>

    <div class="form-grid">
      <div class="form-group">
        <label for="meta_title">Meta title</label>
        <input type="text" id="meta_title" name="meta_title" class="admin-input-auto" maxlength="160"
               value="<?= h($editId === null ? $formState['meta_title'] : '') ?>"
               <?= adminFieldAttributes('meta_title', $editId === null ? $fieldErrors : []) ?>>
        <?php adminRenderFieldError('meta_title', $editId === null ? $fieldErrors : [], [], $fieldErrorMessages['meta_title'] ?? ''); ?>
      </div>
      <div class="form-group">
        <label for="meta_description">Meta description</label>
        <textarea id="meta_description" name="meta_description" rows="3"><?= h($editId === null ? $formState['meta_description'] : '') ?></textarea>
      </div>
    </div>

    <div class="button-row button-row--baseline">
      <button type="submit" class="btn">Přidat kategorii</button>
    </div>
  </fieldset>
</form>

<h2>Přehled kategorií znalostní báze</h2>
<?php if (empty($categories)): ?>
  <p>Zatím tu nejsou žádné kategorie.</p>
<?php else: ?>
  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="faq-cats-table-caption">
  <table>
    <caption id="faq-cats-table-caption">Přehled kategorií znalostní báze</caption>
    <thead>
      <tr>
        <th scope="col">Název</th>
        <th scope="col">Slug</th>
        <th scope="col">Otázky</th>
        <th scope="col">Veřejná stránka</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($categories as $category): ?>
      <?php
        $categoryId = (int)$category['id'];
        $impact = $categoryImpacts[$categoryId] ?? [];
        $questionCount = count($impact['questions'] ?? []);
        $trashedCount = count(array_filter($impact['questions'] ?? []));
        $categoryLabel = $categoryLabels[$categoryId];
        $deleteConfirmField = 'confirm_faq_category_delete_' . $categoryId;
        $deleteConfirmId = 'confirm-faq-category-delete-' . $categoryId;
        $deleteReviewId = 'faq-category-delete-review-' . $categoryId;
        $deleteFieldErrorId = 'confirm-faq-category-delete-' . $categoryId . '-error';
        $deleteHasError = $deleteConfirmError && $deleteErrorId === $categoryId;
        $deleteErrorFields = $deleteHasError ? [$deleteConfirmField] : [];
        ?>
      <tr>
        <?php if ($editId === $categoryId): ?>
          <td colspan="4">
            <?php $categoryEditHasErrors = $error !== '' && $_SERVER['REQUEST_METHOD'] === 'POST'; ?>
            <form method="post" novalidate<?= $categoryEditHasErrors ? ' aria-describedby="form-error"' : '' ?>>
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="update_id" value="<?= $categoryId ?>">
              <fieldset>
                <legend>Upravit kategorii <?= h((string)$category['name']) ?></legend>
                <div class="form-grid">
                  <div class="form-group">
                    <label for="name-<?= (int)$category['id'] ?>">Název <span aria-hidden="true">*</span></label>
                    <input type="text" id="name-<?= (int)$category['id'] ?>" name="name" class="admin-input-auto" required aria-required="true" maxlength="255"
                           value="<?= h($formState['name']) ?>"
                           <?= adminFieldAttributes('name', $editId === (int)$category['id'] ? $fieldErrors : [], [], [], 'name-error-' . (int)$category['id']) ?>>
                    <?php adminRenderFieldError('name', $editId === (int)$category['id'] ? $fieldErrors : [], [], $fieldErrorMessages['name'] ?? '', 'name-error-' . (int)$category['id']); ?>
                  </div>
                  <div class="form-group">
                    <label for="slug-<?= (int)$category['id'] ?>">Slug</label>
                    <input type="text" id="slug-<?= (int)$category['id'] ?>" name="slug" class="admin-input-auto" maxlength="150" pattern="[a-z0-9\-]+"
                           value="<?= h($formState['slug']) ?>"
                           <?= adminFieldAttributes('slug', $editId === (int)$category['id'] ? $fieldErrors : [], [], [], 'slug-error-' . (int)$category['id']) ?>>
                    <?php adminRenderFieldError('slug', $editId === (int)$category['id'] ? $fieldErrors : [], [], $fieldErrorMessages['slug'] ?? '', 'slug-error-' . (int)$category['id']); ?>
                  </div>
                  <div class="form-group">
                    <label for="parent-<?= (int)$category['id'] ?>">Nadřazená kategorie</label>
                    <select id="parent-<?= $categoryId ?>" name="parent_id"
                            <?= adminFieldAttributes('parent_id', $fieldErrors, [], [], 'parent-error-' . $categoryId) ?>>
                      <option value="">Kořenová kategorie</option>
                      <?= renderFaqCategoryOptions($categoryTree, 0, 0, $categoryId, (int)$formState['parent_id']) ?>
                    </select>
                    <?php adminRenderFieldError('parent_id', $fieldErrors, [], $fieldErrorMessages['parent_id'] ?? '', 'parent-error-' . $categoryId); ?>
                  </div>
                  <div class="form-group">
                    <label for="sort-<?= (int)$category['id'] ?>">Pořadí</label>
                    <input type="number" id="sort-<?= (int)$category['id'] ?>" name="sort_order" class="admin-input-auto" min="0"
                           value="<?= h($formState['sort_order']) ?>">
                  </div>
                </div>
                <label for="description-<?= (int)$category['id'] ?>">Popis</label>
                <textarea id="description-<?= (int)$category['id'] ?>" name="description" rows="4"><?= h($formState['description']) ?></textarea>
                <div class="form-grid">
                  <div class="form-group">
                    <label for="meta-title-<?= (int)$category['id'] ?>">Meta title</label>
                    <input type="text" id="meta-title-<?= (int)$category['id'] ?>" name="meta_title" class="admin-input-auto" maxlength="160"
                           value="<?= h($formState['meta_title']) ?>"
                           <?= adminFieldAttributes('meta_title', $editId === (int)$category['id'] ? $fieldErrors : [], [], [], 'meta-title-error-' . (int)$category['id']) ?>>
                    <?php adminRenderFieldError('meta_title', $editId === (int)$category['id'] ? $fieldErrors : [], [], $fieldErrorMessages['meta_title'] ?? '', 'meta-title-error-' . (int)$category['id']); ?>
                  </div>
                  <div class="form-group">
                    <label for="meta-description-<?= (int)$category['id'] ?>">Meta description</label>
                    <textarea id="meta-description-<?= (int)$category['id'] ?>" name="meta_description" rows="3"><?= h($formState['meta_description']) ?></textarea>
                  </div>
                </div>
                <div class="button-row button-row--baseline button-row--start">
                  <button type="submit" class="btn">Uložit</button>
                  <a href="faq_cats.php" class="btn">Zrušit</a>
                </div>
              </fieldset>
            </form>
          </td>
        <?php else: ?>
          <td>
            <strong><?= h($categoryLabel) ?></strong>
            <?php if (trim((string)($category['description'] ?? '')) !== ''): ?>
              <br><small><?= h(mb_strimwidth(normalizePlainText((string)$category['description']), 0, 120, '…', 'UTF-8')) ?></small>
            <?php endif; ?>
          </td>
          <td><code><?= h((string)$category['slug']) ?></code></td>
          <td><?= $questionCount ?></td>
          <td><a href="<?= h(faqCategoryPath($category)) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<span class="sr-only">: <?= h($categoryLabel) ?></span><?= newWindowLinkSrOnlySuffix() ?></a></td>
        <?php endif; ?>
        <td class="actions">
          <?php if ($editId !== $categoryId): ?>
            <a href="faq_cats.php?edit=<?= $categoryId ?>" class="btn">Upravit<span class="sr-only">: <?= h($categoryLabel) ?></span></a>
          <?php endif; ?>
          <form action="faq_cat_delete.php" method="post" class="admin-inline-form" novalidate<?= $deleteHasError ? ' aria-describedby="form-error"' : '' ?>>
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= $categoryId ?>">
            <input type="hidden" name="faq_category_review_<?= $categoryId ?>" value="<?= h(faqCategoryReview($category, $impact)) ?>">
            <fieldset class="admin-inline-fieldset">
              <legend class="sr-only">Smazání FAQ kategorie <?= h($categoryLabel) ?></legend>
              <p id="<?= h($deleteReviewId) ?>" class="field-help field-help--flush">
                Počet otázek, které ztratí kategorii: <?= $questionCount ?> (v Koši: <?= $trashedCount ?>).
                Počet podkategorií přesunutých do kořene: <?= count($impact['children'] ?? []) ?>.
                Otázky i podkategorie zůstanou zachované bez této kategorie.
              </p>
              <label for="<?= h($deleteConfirmId) ?>" class="admin-checkbox-label">
                <input
                  type="checkbox"
                  id="<?= h($deleteConfirmId) ?>"
                  name="<?= h($deleteConfirmField) ?>"
                  value="1"
                  required
                  aria-required="true"<?= adminFieldAttributes($deleteConfirmField, $deleteErrorFields, [], [$deleteReviewId], $deleteFieldErrorId) ?>>
                Potvrzuji smazání této FAQ kategorie.
              </label>
              <?php adminRenderFieldError($deleteConfirmField, $deleteErrorFields, [], 'Před smazáním FAQ kategorie potvrďte, že jste zkontrolovali dopad na otázky a podkategorie.', $deleteFieldErrorId); ?>
              <button type="submit" class="btn btn-danger"
                      data-confirm="<?= h('Smazat kategorii? Otázky i podkategorie zůstanou zachované bez této kategorie.') ?>">Smazat<span class="sr-only">: <?= h($categoryLabel) ?></span></button>
            </fieldset>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>

<p><a href="faq.php"><span aria-hidden="true">&larr;</span> Zpět na znalostní bázi</a></p>

<?php adminFooter(); ?>
