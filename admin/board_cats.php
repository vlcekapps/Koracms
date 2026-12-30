<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/content_reference_picker.php';
require_once __DIR__ . '/../lib/board_categories.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu kategorií úřední desky nemáte potřebné oprávnění.');
requireModuleEnabled('board');

requireHttpMethods(['GET', 'HEAD', 'POST']);
$pdo = db_connect();
$staleEdit = false;
$error = '';
$fieldErrors = [];
$fieldErrorMessages = [];
$deleteError = is_string($_GET['delete_error'] ?? null) ? $_GET['delete_error'] : '';
$deleteConfirmError = $deleteError === 'confirm_required';
$deleteErrorId = inputInt('get', 'delete_error_id');

$editId = inputInt('get', 'edit');
$formState = [
    'name' => '',
    'slug' => '',
    'description' => '',
    'meta_title' => '',
    'meta_description' => '',
    'sort_order' => '0',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $updateId = inputInt('post', 'update_id');
    $invalidInput = false;
    foreach (array_keys($formState) as $field) {
        if (isset($_POST[$field]) && !is_string($_POST[$field])) {
            $invalidInput = true;
            continue;
        }
        $formState[$field] = trim($_POST[$field] ?? $formState[$field]);
    }
    $editId = $updateId;
    $order = filter_var($formState['sort_order'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
    if ($invalidInput || (array_key_exists('update_id', $_POST) && $updateId === null)) {
        $error = 'Formulář není platný. Otevřete správu kategorií znovu.';
    } elseif (mb_strlen($formState['name']) > 255) {
        $error = 'Název kategorie je příliš dlouhý.';
        $fieldErrors[] = 'name';
        $fieldErrorMessages['name'] = 'Zkraťte název na nejvýše 255 znaků.';
    } elseif ($order === false) {
        $error = 'Pořadí kategorie není platné.';
        $fieldErrors[] = 'sort_order';
        $fieldErrorMessages['sort_order'] = 'Zadejte celé číslo od 0 do 2147483647.';
    } elseif (strlen($formState['description']) > 65535 || strlen($formState['meta_description']) > 65535) {
        $field = strlen($formState['description']) > 65535 ? 'description' : 'meta_description';
        $error = 'Popis kategorie je příliš dlouhý.';
        $fieldErrors[] = $field;
        $fieldErrorMessages[$field] = 'Zkraťte text tak, aby v UTF-8 nepřesáhl 65 535 bajtů.';
    } elseif ($formState['name'] === '') {
        $error = 'Kategorii vývěsky nejde uložit bez názvu. U pole Název je konkrétní nápověda.';
        $fieldErrors[] = 'name';
        $fieldErrorMessages['name'] = 'Doplňte krátký název kategorie, například Úřední oznámení.';
    } elseif (mb_strlen($formState['meta_title'], 'UTF-8') > 160) {
        $error = 'Meta title kategorie vývěsky je příliš dlouhý. U pole Meta title je konkrétní nápověda.';
        $fieldErrors[] = 'meta_title';
        $fieldErrorMessages['meta_title'] = 'Zkraťte meta title nejvýše na 160 znaků, nebo pole nechte prázdné.';
    } else {
        $submittedSlug = boardCategorySlug($formState['slug'] !== '' ? $formState['slug'] : $formState['name']);
        if ($submittedSlug === '') {
            $error = 'Slug veřejné kategorie vývěsky není možné vytvořit. U pole Slug je konkrétní nápověda.';
            $fieldErrors[] = 'slug';
            $fieldErrorMessages['slug'] = 'Použijte alespoň jedno písmeno nebo číslo. Vhodný slug může vypadat třeba uredni-oznameni.';
        } elseif ($formState['slug'] !== '' && strlen($submittedSlug) > 150) {
            $error = 'Slug veřejné kategorie vývěsky je příliš dlouhý.';
            $fieldErrors[] = 'slug';
            $fieldErrorMessages['slug'] = 'Zkraťte slug na 150 znaků, nebo ho nechte prázdný.';
        } else {
            try {
                $pdo->beginTransaction();
                $existingCategory = null;
                if ($updateId !== null) {
                    $existingStmt = $pdo->prepare('SELECT * FROM cms_board_categories WHERE id = ? FOR UPDATE');
                    $existingStmt->execute([$updateId]);
                    $existingCategory = $existingStmt->fetch(PDO::FETCH_ASSOC);
                    $review = $_POST['edit_review'] ?? null;
                    if (!$existingCategory || !is_string($review) || !hash_equals(boardCategoryReview($existingCategory), $review)) {
                        throw new DomainException('stale_category');
                    }
                }
                $slug = uniqueBoardCategorySlug($pdo, $submittedSlug, $updateId);
                if ($formState['slug'] !== '' && $slug !== $submittedSlug) {
                    if ($updateId === null && publicPathReserved($pdo, boardCategoryPath(['slug' => $submittedSlug]))) {
                        throw new DomainException('article_redirect_conflict');
                    }
                    throw new DomainException('duplicate_slug');
                }
                $params = [$formState['name'], $slug, $formState['description'], $formState['meta_title'], $formState['meta_description'], $order];
                if ($updateId !== null) {
                    $pdo->prepare('UPDATE cms_board_categories SET name = ?, slug = ?, description = ?, meta_title = ?, meta_description = ?, sort_order = ? WHERE id = ?')
                        ->execute([...$params, $updateId]);
                    upsertPathRedirect($pdo, boardCategoryPath($existingCategory), boardCategoryPath(['id' => $updateId, 'slug' => $slug]), 301, true);
                    logAction('board_cat_edit', "id={$updateId} name={$formState['name']} slug={$slug}");
                } else {
                    $pdo->prepare('INSERT INTO cms_board_categories (name, slug, description, meta_title, meta_description, sort_order) VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute($params);
                    logAction('board_cat_add', "name={$formState['name']} slug={$slug}");
                }
                $pdo->commit();
                header('Location: ' . BASE_URL . '/admin/board_cats.php?saved=1');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e->getMessage() === 'stale_category') {
                    $staleEdit = true;
                    $error = 'Kategorie se mezitím změnila nebo byla smazána. Nic se neuložilo. Otevřete aktuální údaje a zkontrolujte je.';
                } elseif ($e->getMessage() === 'article_redirect_conflict') {
                    $error = 'Adresu používá přesměrování. Kategorie se nezměnila.';
                    $fieldErrors[] = 'slug';
                    $fieldErrorMessages['slug'] = 'Vyberte jiný slug nebo zkontrolujte přesměrování.';
                } elseif ($e->getMessage() === 'duplicate_slug' || ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062)) {
                    $error = 'Slug veřejné kategorie vývěsky už používá jiná kategorie. U pole Slug je konkrétní nápověda.';
                    $fieldErrors[] = 'slug';
                    $fieldErrorMessages['slug'] = 'Zadejte jiný unikátní slug, nebo pole nechte prázdné a CMS ho vytvoří z názvu.';
                } else {
                    koraLog('warning', 'board category save failed', ['exception' => $e]);
                    $error = 'Kategorii se nepodařilo uložit. Zkontrolujte údaje a zkuste to znovu.';
                }
            }
        }
    }
}

if ($deleteConfirmError) {
    $error = 'Kategorii vývěsky nejde smazat bez potvrzení kontroly dopadu. U pole Potvrzení smazání je konkrétní nápověda.';
}
if ($deleteError === 'changed') {
    $error = 'Kategorie nebo její vazby se mezitím změnily. Nic se nesmazalo. Zkontrolujte aktuální počty a případně smazání znovu potvrďte.';
} elseif ($deleteError === 'failed') {
    $error = 'Smazání se nezdařilo. Kategorie i vazby zůstaly zachované. Zkuste to znovu.';
}
$successMessage = '';
if ($error === '' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    if (($_GET['saved'] ?? '') === '1') {
        $successMessage = 'Kategorie uložena.';
    } elseif (($_GET['deleted'] ?? '') === '1') {
        $successMessage = 'Kategorie byla smazána.';
    }
}
$createFormHasError = $error !== '' && $editId === null && $deleteError === '';
$categories = $pdo->query('SELECT * FROM cms_board_categories ORDER BY sort_order, name, id')->fetchAll(PDO::FETCH_ASSOC);
$impacts = boardCategoryImpacts($pdo);
if ($editId !== null && !in_array($editId, array_map('intval', array_column($categories, 'id')), true)) {
    $error = 'Upravovaná kategorie už neexistuje. Nic se neuložilo.';
    $successMessage = '';
}

adminHeader('Vývěska a oznámení – kategorie');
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
        <input type="text" id="name" name="name" required aria-required="true" maxlength="255"
               value="<?= h($editId === null ? $formState['name'] : '') ?>"
               <?= adminFieldAttributes('name', $editId === null ? $fieldErrors : [], [], ['name-help']) ?>>
        <small id="name-help" class="field-help">Zobrazuje se ve filtrech, na landing stránce i v detailu položky.</small>
        <?php adminRenderFieldError('name', $editId === null ? $fieldErrors : [], [], $fieldErrorMessages['name'] ?? ''); ?>
      </div>
      <div class="form-group">
        <label for="slug">Slug</label>
        <input type="text" id="slug" name="slug" maxlength="150"
               value="<?= h($editId === null ? $formState['slug'] : '') ?>"
               <?= adminFieldAttributes('slug', $editId === null ? $fieldErrors : [], [], ['slug-help']) ?>>
        <small id="slug-help" class="field-help">Volitelné. Pokud zůstane prázdný, vytvoří se automaticky z názvu.</small>
        <?php adminRenderFieldError('slug', $editId === null ? $fieldErrors : [], [], $fieldErrorMessages['slug'] ?? ''); ?>
      </div>
      <div class="form-group">
        <label for="sort_order">Pořadí</label>
        <input type="number" id="sort_order" name="sort_order" min="0" max="2147483647"
               <?= adminFieldAttributes('sort_order', $editId === null ? $fieldErrors : []) ?>
               value="<?= h($editId === null ? $formState['sort_order'] : '0') ?>">
        <?php adminRenderFieldError('sort_order', $editId === null ? $fieldErrors : [], [], $fieldErrorMessages['sort_order'] ?? ''); ?>
      </div>
    </div>

    <div class="form-group">
      <label for="description">Popis</label>
      <textarea id="description" name="description" rows="4" <?= adminFieldAttributes('description', $editId === null ? $fieldErrors : [], [], ['description-help'], 'description-error') ?>><?= h($editId === null ? $formState['description'] : '') ?></textarea>
        <?php adminRenderFieldError('description', $editId === null ? $fieldErrors : [], [], $fieldErrorMessages['description'] ?? '', 'description-error'); ?>
      <small id="description-help" class="field-help">Zobrazí se na veřejné stránce kategorie nad výpisem položek. <?= adminHtmlSnippetSupportMarkup() ?></small>
      <?php renderAdminContentReferencePicker('description'); ?>
    </div>

    <div class="form-grid">
      <div class="form-group">
        <label for="meta_title">Meta title</label>
        <input type="text" id="meta_title" name="meta_title" maxlength="160"
               value="<?= h($editId === null ? $formState['meta_title'] : '') ?>"
               <?= adminFieldAttributes('meta_title', $editId === null ? $fieldErrors : []) ?>>
        <?php adminRenderFieldError('meta_title', $editId === null ? $fieldErrors : [], [], $fieldErrorMessages['meta_title'] ?? ''); ?>
      </div>
      <div class="form-group">
        <label for="meta_description">Meta description</label>
        <textarea id="meta_description" name="meta_description" rows="3" <?= adminFieldAttributes('meta_description', $editId === null ? $fieldErrors : []) ?>><?= h($editId === null ? $formState['meta_description'] : '') ?></textarea>
        <?php adminRenderFieldError('meta_description', $editId === null ? $fieldErrors : [], [], $fieldErrorMessages['meta_description'] ?? ''); ?>
      </div>
    </div>

    <button type="submit">Přidat kategorii</button>
  </fieldset>
</form>

<h2>Existující kategorie</h2>
<?php if (empty($categories)): ?>
  <p>Zatím tu nejsou žádné kategorie.</p>
<?php else: ?>
  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="board-cats-table-caption">
  <table>
    <caption id="board-cats-table-caption">Kategorie úřední desky</caption>
    <thead>
      <tr>
        <th scope="col">Název</th>
        <th scope="col">Slug</th>
        <th scope="col">Pořadí</th>
        <th scope="col">Veřejná stránka</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($categories as $category): ?>
      <?php
        $categoryId = (int)$category['id'];
        $impact = $impacts[$categoryId] ?? null;
        $deleteConfirmField = 'confirm_board_category_delete_' . $categoryId;
        $deleteConfirmId = 'confirm-board-category-delete-' . $categoryId;
        $deleteReviewId = 'board-category-delete-review-' . $categoryId;
        $deleteFieldErrorId = 'confirm-board-category-delete-' . $categoryId . '-error';
        $deleteHasError = $deleteConfirmError && $deleteErrorId === $categoryId;
        $deleteErrorFields = $deleteHasError ? [$deleteConfirmField] : [];
        ?>
      <tr>
        <?php if ($editId === $categoryId): ?>
          <?php $editCategoryHasError = $error !== '' && $editId === $categoryId && !$deleteConfirmError; ?>
          <td colspan="4">
            <form method="post" novalidate<?= $editCategoryHasError ? ' aria-describedby="form-error"' : '' ?>>
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="update_id" value="<?= $categoryId ?>">
              <input type="hidden" name="edit_review" value="<?= h($editCategoryHasError ? (is_string($_POST['edit_review'] ?? null) ? $_POST['edit_review'] : '') : boardCategoryReview($category)) ?>">
              <fieldset>
                <legend>Upravit kategorii <?= h((string)$category['name']) ?></legend>
                <div class="form-grid">
                  <div class="form-group">
                    <label for="name-<?= $categoryId ?>">Název <span aria-hidden="true">*</span></label>
                    <input type="text" id="name-<?= $categoryId ?>" name="name" required aria-required="true" maxlength="255"
                           value="<?= h($editCategoryHasError ? $formState['name'] : (string)$category['name']) ?>"
                           <?= adminFieldAttributes('name', $editCategoryHasError ? $fieldErrors : [], [], ['name-help-' . $categoryId], 'name-error-' . $categoryId) ?>>
                    <small id="name-help-<?= $categoryId ?>" class="field-help">Použijte krátký název, který správci i návštěvníci poznají ve filtrech vývěsky.</small>
                    <?php adminRenderFieldError('name', $editCategoryHasError ? $fieldErrors : [], [], $fieldErrorMessages['name'] ?? '', 'name-error-' . $categoryId); ?>
                  </div>
                  <div class="form-group">
                    <label for="slug-<?= $categoryId ?>">Slug</label>
                    <input type="text" id="slug-<?= $categoryId ?>" name="slug" maxlength="150"
                           value="<?= h($editCategoryHasError ? $formState['slug'] : (string)$category['slug']) ?>"
                           <?= adminFieldAttributes('slug', $editCategoryHasError ? $fieldErrors : [], [], ['slug-help-' . $categoryId], 'slug-error-' . $categoryId) ?>>
                    <small id="slug-help-<?= $categoryId ?>" class="field-help">Volitelné. Když pole necháte prázdné, CMS slug vytvoří z názvu.</small>
                    <?php adminRenderFieldError('slug', $editCategoryHasError ? $fieldErrors : [], [], $fieldErrorMessages['slug'] ?? '', 'slug-error-' . $categoryId); ?>
                  </div>
                  <div class="form-group">
                    <label for="sort-<?= $categoryId ?>">Pořadí</label>
                    <input type="number" id="sort-<?= $categoryId ?>" name="sort_order" min="0" max="2147483647" <?= adminFieldAttributes('sort_order', $editCategoryHasError ? $fieldErrors : [], [], [], 'sort-error-' . $categoryId) ?>
                           value="<?= h($editCategoryHasError ? $formState['sort_order'] : (string)$category['sort_order']) ?>">
                    <?php adminRenderFieldError('sort_order', $editCategoryHasError ? $fieldErrors : [], [], $fieldErrorMessages['sort_order'] ?? '', 'sort-error-' . $categoryId); ?>
                  </div>
                </div>
                <div class="form-group">
                  <label for="description-<?= $categoryId ?>">Popis</label>
                  <textarea id="description-<?= $categoryId ?>" name="description" rows="4" <?= adminFieldAttributes('description', $editCategoryHasError ? $fieldErrors : [], [], ['description-help' . '-' . $categoryId], 'description-error-' . $categoryId) ?>><?= h($editCategoryHasError ? $formState['description'] : (string)($category['description'] ?? '')) ?></textarea>
                    <?php adminRenderFieldError('description', $editCategoryHasError ? $fieldErrors : [], [], $fieldErrorMessages['description'] ?? '', 'description-error-' . $categoryId); ?>
                  <small id="description-help-<?= $categoryId ?>" class="field-help">Zobrazí se na veřejné stránce kategorie nad výpisem položek. <?= adminHtmlSnippetSupportMarkup() ?></small>
                  <?php renderAdminContentReferencePicker('description-' . $categoryId); ?>
                </div>
                <div class="form-grid">
                  <div class="form-group">
                    <label for="meta-title-<?= $categoryId ?>">Meta title</label>
                    <input type="text" id="meta-title-<?= $categoryId ?>" name="meta_title" maxlength="160"
                           value="<?= h($editCategoryHasError ? $formState['meta_title'] : (string)($category['meta_title'] ?? '')) ?>"
                           <?= adminFieldAttributes('meta_title', $editCategoryHasError ? $fieldErrors : [], [], [], 'meta-title-error-' . $categoryId) ?>>
                    <?php adminRenderFieldError('meta_title', $editCategoryHasError ? $fieldErrors : [], [], $fieldErrorMessages['meta_title'] ?? '', 'meta-title-error-' . $categoryId); ?>
                  </div>
                  <div class="form-group">
                    <label for="meta-description-<?= $categoryId ?>">Meta description</label>
                    <textarea id="meta-description-<?= $categoryId ?>" name="meta_description" rows="3" <?= adminFieldAttributes('meta_description', $editCategoryHasError ? $fieldErrors : [], [], [], 'meta-description-error-' . $categoryId) ?>><?= h($editCategoryHasError ? $formState['meta_description'] : (string)($category['meta_description'] ?? '')) ?></textarea>
                    <?php adminRenderFieldError('meta_description', $editCategoryHasError ? $fieldErrors : [], [], $fieldErrorMessages['meta_description'] ?? '', 'meta-description-error-' . $categoryId); ?>
                  </div>
                </div>
                <div class="button-row button-row--start">
                  <?php if ($staleEdit): ?>
                    <a href="board_cats.php?edit=<?= $categoryId ?>" class="btn">Načíst aktuální kategorii místo rozepsaných údajů</a>
                  <?php else: ?>
                    <button type="submit" class="btn">Uložit</button>
                  <?php endif; ?>
                  <a href="board_cats.php" class="btn">Zrušit</a>
                </div>
              </fieldset>
            </form>
          </td>
        <?php else: ?>
          <th scope="row">
            <strong><?= h((string)$category['name']) ?></strong>
            <?php if (trim((string)($category['description'] ?? '')) !== ''): ?>
              <br><small><?= h(mb_substr(normalizePlainText((string)$category['description']), 0, 120)) ?></small>
            <?php endif; ?>
          </th>
          <td><code><?= h((string)$category['slug']) ?></code></td>
          <td><?= (int)$category['sort_order'] ?></td>
          <td><a href="<?= h(boardCategoryPath($category)) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<span class="sr-only">: <?= h((string)$category['name']) ?></span><?= newWindowLinkSrOnlySuffix() ?></a></td>
        <?php endif; ?>
        <td class="actions">
          <?php if ($editId !== $categoryId): ?>
            <a href="board_cats.php?edit=<?= $categoryId ?>" class="btn">Upravit<span class="sr-only">: <?= h((string)$category['name']) ?></span></a>
          <?php endif; ?>
          <form action="board_cat_delete.php" method="post"
                class="admin-inline-form"
                novalidate<?= $deleteHasError ? ' aria-describedby="form-error"' : '' ?>>
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= $categoryId ?>">
            <input type="hidden" name="category_review_<?= $categoryId ?>" value="<?= boardCategoryDeletionReview($category, $impact['review'] ?? '') ?>">
            <fieldset class="admin-inline-fieldset">
              <legend class="sr-only">Smazání kategorie vývěsky <?= h((string)$category['name']) ?></legend>
              <p id="<?= h($deleteReviewId) ?>" class="field-help field-help--flush">
                Položky mimo koš: <?= (int)($impact['active'] ?? 0) ?>. V koši: <?= (int)($impact['trash'] ?? 0) ?>. Dotčené odběry: <?= (int)($impact['subscribers'] ?? 0) ?>.
                Položky zůstanou bez kategorie. Odběr bez poslední vybrané kategorie přestane dostávat upozornění. Odběr všech kategorií se nemění.
              </p>
              <label for="<?= h($deleteConfirmId) ?>" class="admin-checkbox-label">
                <input
                  type="checkbox"
                  id="<?= h($deleteConfirmId) ?>"
                  name="<?= h($deleteConfirmField) ?>"
                  value="1"
                  required
                  aria-required="true"<?= adminFieldAttributes($deleteConfirmField, $deleteErrorFields, [], [$deleteReviewId], $deleteFieldErrorId) ?>>
                Potvrzuji smazání této kategorie vývěsky.
              </label>
              <?php adminRenderFieldError($deleteConfirmField, $deleteErrorFields, [], 'Před smazáním kategorie potvrďte, že jste zkontrolovali dopad na položky vývěsky a odběry.', $deleteFieldErrorId); ?>
              <button type="submit" class="btn btn-danger"
                      data-confirm="Smazat kategorii? Dokumenty bez kategorie zůstanou na desce.">Smazat<span class="sr-only">: <?= h((string)$category['name']) ?></span></button>
            </fieldset>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>
<p><a href="board.php"><span aria-hidden="true">&larr;</span> Zpět na dokumenty a oznámení</a></p>
<?php adminFooter(); ?>
