<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/content_reference_picker.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu kategorií ke stažení nemáte potřebné oprávnění.');
requireModuleEnabled('downloads');

$pdo = db_connect();
$success = false;
$error = '';
$fieldErrors = [];
$fieldErrorMessages = [];
$deleteStatus = trim((string)($_GET['deleted'] ?? ''));
$deleteError = trim((string)($_GET['delete_error'] ?? ''));
$deleteErrorCategoryId = inputInt('get', 'delete_error_id');
$deleteErrorMessage = match ($deleteError) {
    'changed' => 'Zařazení nebo údaje se změnily. Zkontrolujte nový přehled před dalším potvrzením.',
    'failed' => 'Smazání se nepodařilo. Zkontrolujte stav v přehledu a zkuste to znovu.',
    'confirm_required' => 'Kategorii ke stažení nejde smazat bez potvrzení kontroly dopadu. U pole Potvrzení smazání je konkrétní nápověda.',
    'invalid' => 'Kategorii ke stažení nejde smazat, protože už není dostupná.',
    default => '',
};
$deleteSuccessMessage = $deleteStatus === '1' ? 'Kategorie byla smazána.' : '';

$editId = inputInt('get', 'edit');
$formState = [
    'name' => '',
    'slug' => '',
    'description' => '',
    'meta_title' => '',
    'meta_description' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $updateId = inputInt('post', 'update_id');
    $formState = [
        'name' => trim((string)($_POST['name'] ?? '')),
        'slug' => trim((string)($_POST['slug'] ?? '')),
        'description' => trim((string)($_POST['description'] ?? '')),
        'meta_title' => trim((string)($_POST['meta_title'] ?? '')),
        'meta_description' => trim((string)($_POST['meta_description'] ?? '')),
    ];
    $editId = $updateId;

    if ($formState['name'] === '') {
        $error = 'Kategorii ke stažení nejde uložit bez názvu. U pole Název je konkrétní nápověda.';
        $fieldErrors[] = 'name';
        $fieldErrorMessages['name'] = 'Doplňte krátký název kategorie, například Příručky.';
    } elseif (mb_strlen($formState['meta_title'], 'UTF-8') > 160) {
        $error = 'Meta title kategorie ke stažení je příliš dlouhý. U pole Meta title je konkrétní nápověda.';
        $fieldErrors[] = 'meta_title';
        $fieldErrorMessages['meta_title'] = 'Zkraťte meta title nejvýše na 160 znaků, nebo pole nechte prázdné.';
    } else {
        $submittedSlug = downloadCategorySlug($formState['slug'] !== '' ? $formState['slug'] : $formState['name']);
        if ($submittedSlug === '') {
            $error = 'Slug veřejné kategorie ke stažení není možné vytvořit. U pole Slug je konkrétní nápověda.';
            $fieldErrors[] = 'slug';
            $fieldErrorMessages['slug'] = 'Použijte alespoň jedno písmeno nebo číslo. Vhodný slug může vypadat třeba prirucky.';
        } else {
            $uniqueSlug = uniqueDownloadCategorySlug($pdo, $submittedSlug, $updateId);
            if ($formState['slug'] !== '' && $uniqueSlug !== $submittedSlug) {
                $error = 'Slug veřejné kategorie ke stažení už používá jiná kategorie. U pole Slug je konkrétní nápověda.';
                $fieldErrors[] = 'slug';
                $fieldErrorMessages['slug'] = 'Zadejte jiný unikátní slug, nebo pole nechte prázdné a CMS ho vytvoří z názvu.';
            } elseif ($updateId !== null) {
                try {
                    $pdo->beginTransaction();
                    $existingStmt = $pdo->prepare("SELECT * FROM cms_dl_categories WHERE id = ? FOR UPDATE");
                    $existingStmt->execute([$updateId]);
                    $existingCategory = $existingStmt->fetch() ?: null;
                    if (!$existingCategory) {
                        $pdo->rollBack();
                        $error = 'Upravovaná kategorie neexistuje.';
                    } else {
                        $pdo->prepare(
                            "UPDATE cms_dl_categories
                             SET name = ?, slug = ?, description = ?, meta_title = ?, meta_description = ?, updated_at = NOW()
                             WHERE id = ?"
                        )->execute([
                            $formState['name'],
                            $uniqueSlug,
                            $formState['description'],
                            $formState['meta_title'],
                            $formState['meta_description'],
                            $updateId,
                        ]);

                        $updatedCategoryForRedirect = ['id' => $updateId, 'slug' => $uniqueSlug];
                        if (downloadCategoryPath($existingCategory) !== downloadCategoryPath($updatedCategoryForRedirect)) {
                            upsertPathRedirect(
                                $pdo,
                                downloadCategoryPath($existingCategory),
                                downloadCategoryPath($updatedCategoryForRedirect),
                                301,
                                true
                            );
                        }
                        logAction('download_cat_edit', "id={$updateId} name={$formState['name']} slug={$uniqueSlug}");
                        $pdo->commit();
                        $success = true;
                        $editId = null;
                    }
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    koraLog('error', 'download category save failed', ['exception' => $e]);
                    $error = 'Změny se nepodařilo uložit. Zkontrolujte údaje a zkuste to znovu.';
                }
            } else {
                $pdo->prepare(
                    "INSERT INTO cms_dl_categories (name, slug, description, meta_title, meta_description)
                     VALUES (?, ?, ?, ?, ?)"
                )->execute([
                    $formState['name'],
                    $uniqueSlug,
                    $formState['description'],
                    $formState['meta_title'],
                    $formState['meta_description'],
                ]);
                logAction('download_cat_add', "name={$formState['name']} slug={$uniqueSlug}");
                $success = true;
                $formState = [
                    'name' => '',
                    'slug' => '',
                    'description' => '',
                    'meta_title' => '',
                    'meta_description' => '',
                ];
            }
        }
    }
}

$groupImpacts = downloadGroupImpacts($pdo, false);
$categories = $pdo->query("SELECT * FROM cms_dl_categories ORDER BY name")->fetchAll();

adminHeader('Ke stažení – kategorie');
?>
<?php if ($success): ?><p class="success" role="status">Kategorie uložena.</p><?php endif; ?>
<?php if ($deleteSuccessMessage !== ''): ?><p class="success" role="status"><?= h($deleteSuccessMessage) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p id="form-error" class="error" role="alert" aria-atomic="true"><?= h($error) ?></p><?php endif; ?>
<?php if ($deleteErrorMessage !== ''): ?><p id="download-category-delete-error" class="error" role="alert" aria-atomic="true"><?= h($deleteErrorMessage) ?></p><?php endif; ?>

<form method="post" novalidate<?= $error !== '' && $editId === null ? ' aria-describedby="form-error"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <fieldset>
    <legend>Nová kategorie</legend>
    <div class="form-grid">
      <div class="form-group">
        <label for="name">Název <span aria-hidden="true">*</span></label>
        <input type="text" id="name" name="name" class="admin-input-auto" required aria-required="true" maxlength="255"
               value="<?= h($editId === null ? $formState['name'] : '') ?>"
               <?= adminFieldAttributes('name', $editId === null ? $fieldErrors : [], [], ['download-category-name-help']) ?>>
        <small id="download-category-name-help" class="field-help">Zobrazuje se ve filtrech, na landing stránce i u položek ke stažení.</small>
        <?php adminRenderFieldError('name', $editId === null ? $fieldErrors : [], [], $fieldErrorMessages['name'] ?? ''); ?>
      </div>
      <div class="form-group">
        <label for="slug">Slug</label>
        <input type="text" id="slug" name="slug" class="admin-input-auto" maxlength="150" pattern="[a-z0-9\-]+"
               value="<?= h($editId === null ? $formState['slug'] : '') ?>"
               <?= adminFieldAttributes('slug', $editId === null ? $fieldErrors : [], [], ['download-category-slug-help']) ?>>
        <small id="download-category-slug-help" class="field-help">Volitelné. Veřejná adresa bude mít tvar <code>/downloads/kategorie/slug-kategorie</code>.</small>
        <?php adminRenderFieldError('slug', $editId === null ? $fieldErrors : [], [], $fieldErrorMessages['slug'] ?? ''); ?>
      </div>
    </div>

    <label for="description">Popis</label>
    <textarea id="description" name="description" rows="4" aria-describedby="download-category-description-help"><?= h($editId === null ? $formState['description'] : '') ?></textarea>
    <small id="download-category-description-help" class="field-help">Zobrazí se na veřejné stránce kategorie nad výpisem položek. <?= adminHtmlSnippetSupportMarkup() ?></small>
    <?php renderAdminContentReferencePicker('description'); ?>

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
      <button type="submit" class="btn admin-action-row">Přidat kategorii</button>
    </div>
  </fieldset>
</form>

<h2>Existující kategorie</h2>
<?php if (empty($categories)): ?>
  <p>Zatím tu nejsou žádné kategorie.</p>
<?php else: ?>
  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="dl-cats-table-caption">
  <table>
    <caption id="dl-cats-table-caption">Kategorie ke stažení</caption>
    <thead>
      <tr>
        <th scope="col">Název</th>
        <th scope="col">Slug</th>
        <th scope="col">Položky</th>
        <th scope="col">Veřejná stránka</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($categories as $category): ?>
      <?php
        $categoryId = (int)$category['id'];
        $category += $groupImpacts[$categoryId] ?? downloadEmptyImpact();
        $categoryDeleteConfirmField = 'confirm_download_category_delete_' . $categoryId;
        $categoryDeleteConfirmId = 'confirm-download-category-delete-' . $categoryId;
        $categoryDeleteReviewId = 'download-category-delete-review-' . $categoryId;
        $categoryDeleteFieldErrorId = 'confirm-download-category-delete-' . $categoryId . '-error';
        $categoryDeleteHasError = $deleteError === 'confirm_required' && $deleteErrorCategoryId === $categoryId;
        $categoryDeleteErrorFields = $categoryDeleteHasError ? [$categoryDeleteConfirmField] : [];
        ?>
      <tr>
        <?php if ($editId === $categoryId): ?>
          <?php $editCategoryHasError = $error !== '' && $editId === $categoryId; ?>
          <td colspan="4">
            <form method="post" novalidate<?= $editCategoryHasError ? ' aria-describedby="form-error"' : '' ?>>
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="update_id" value="<?= $categoryId ?>">
              <fieldset>
                <legend>Upravit kategorii <?= h((string)$category['name']) ?></legend>
                <div class="form-grid">
                  <div class="form-group">
                    <label for="name-<?= $categoryId ?>">Název <span aria-hidden="true">*</span></label>
                    <input type="text" id="name-<?= $categoryId ?>" name="name" class="admin-input-auto" required aria-required="true" maxlength="255"
                           value="<?= h($editCategoryHasError ? $formState['name'] : (string)$category['name']) ?>"
                           <?= adminFieldAttributes('name', $editCategoryHasError ? $fieldErrors : [], [], ['download-category-name-help-' . $categoryId], 'name-error-' . $categoryId) ?>>
                    <small id="download-category-name-help-<?= $categoryId ?>" class="field-help">Použijte krátký název, který správci i návštěvníci poznají ve filtrech ke stažení.</small>
                    <?php adminRenderFieldError('name', $editCategoryHasError ? $fieldErrors : [], [], $fieldErrorMessages['name'] ?? '', 'name-error-' . $categoryId); ?>
                  </div>
                  <div class="form-group">
                    <label for="slug-<?= $categoryId ?>">Slug</label>
                    <input type="text" id="slug-<?= $categoryId ?>" name="slug" class="admin-input-auto" maxlength="150" pattern="[a-z0-9\-]+"
                           value="<?= h($editCategoryHasError ? $formState['slug'] : (string)$category['slug']) ?>"
                           <?= adminFieldAttributes('slug', $editCategoryHasError ? $fieldErrors : [], [], ['download-category-slug-help-' . $categoryId], 'slug-error-' . $categoryId) ?>>
                    <small id="download-category-slug-help-<?= $categoryId ?>" class="field-help">Volitelné. Když pole necháte prázdné, CMS slug vytvoří z názvu.</small>
                    <?php adminRenderFieldError('slug', $editCategoryHasError ? $fieldErrors : [], [], $fieldErrorMessages['slug'] ?? '', 'slug-error-' . $categoryId); ?>
                  </div>
                </div>
                <label for="description-<?= $categoryId ?>">Popis</label>
                <textarea id="description-<?= $categoryId ?>" name="description" rows="4" aria-describedby="download-category-description-help-<?= $categoryId ?>"><?= h($editCategoryHasError ? $formState['description'] : (string)($category['description'] ?? '')) ?></textarea>
                <small id="download-category-description-help-<?= $categoryId ?>" class="field-help">Zobrazí se na veřejné stránce kategorie nad výpisem položek. <?= adminHtmlSnippetSupportMarkup() ?></small>
                <?php renderAdminContentReferencePicker('description-' . $categoryId); ?>
                <div class="form-grid">
                  <div class="form-group">
                    <label for="meta-title-<?= $categoryId ?>">Meta title</label>
                    <input type="text" id="meta-title-<?= $categoryId ?>" name="meta_title" class="admin-input-auto" maxlength="160"
                           value="<?= h($editCategoryHasError ? $formState['meta_title'] : (string)($category['meta_title'] ?? '')) ?>"
                           <?= adminFieldAttributes('meta_title', $editCategoryHasError ? $fieldErrors : [], [], [], 'meta-title-error-' . $categoryId) ?>>
                    <?php adminRenderFieldError('meta_title', $editCategoryHasError ? $fieldErrors : [], [], $fieldErrorMessages['meta_title'] ?? '', 'meta-title-error-' . $categoryId); ?>
                  </div>
                  <div class="form-group">
                    <label for="meta-description-<?= $categoryId ?>">Meta description</label>
                    <textarea id="meta-description-<?= $categoryId ?>" name="meta_description" rows="3"><?= h($editCategoryHasError ? $formState['meta_description'] : (string)($category['meta_description'] ?? '')) ?></textarea>
                  </div>
                </div>
                <div class="button-row button-row--baseline">
                  <button type="submit" class="btn">Uložit</button>
                  <a href="dl_cats.php" class="btn">Zrušit</a>
                </div>
              </fieldset>
            </form>
          </td>
        <?php else: ?>
          <td>
            <strong><?= h((string)$category['name']) ?></strong>
            <?php if (trim((string)($category['description'] ?? '')) !== ''): ?>
              <br><small class="field-help"><?= h(mb_strimwidth(normalizePlainText((string)$category['description']), 0, 120, '…', 'UTF-8')) ?></small>
            <?php endif; ?>
          </td>
          <td><code><?= h((string)$category['slug']) ?></code></td>
          <td><?= (int)$category['download_count'] ?></td>
          <td>
            <?php if ($category['public_count'] > 0): ?>
              <a href="<?= h(downloadCategoryPath($category)) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<span class="sr-only">: <?= h((string)$category['name']) ?></span><?= newWindowLinkSrOnlySuffix() ?></a>
            <?php else: ?>
              Bez veřejných položek
            <?php endif; ?>
          </td>
        <?php endif; ?>
        <td class="actions">
          <?php if ($editId !== $categoryId): ?>
            <a href="dl_cats.php?edit=<?= $categoryId ?>" class="btn">Upravit<span class="sr-only">: <?= h((string)$category['name']) ?></span></a>
          <?php endif; ?>
          <form action="dl_cat_delete.php" method="post" class="admin-inline-form" novalidate<?= $categoryDeleteHasError ? ' aria-describedby="download-category-delete-error"' : '' ?>>
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= $categoryId ?>">
            <input type="hidden" name="download_category_review_<?= $categoryId ?>" value="<?= h(downloadGroupReview($category, $category['signature'])) ?>">
            <fieldset class="admin-inline-fieldset">
              <legend class="sr-only">Smazání kategorie <?= h((string)$category['name']) ?></legend>
              <p id="<?= h($categoryDeleteReviewId) ?>" class="field-help field-help--flush">
                Smazání odebere kategorii z <?= (int)$category['download_count'] ?> položek ke stažení. Z celkového počtu je v koši: <?= (int)$category['trash_count'] ?>. Položky zůstanou zachované a zobrazí se bez kategorie.
              </p>
              <label for="<?= h($categoryDeleteConfirmId) ?>" class="admin-checkbox-label">
                <input
                  type="checkbox"
                  id="<?= h($categoryDeleteConfirmId) ?>"
                  name="<?= h($categoryDeleteConfirmField) ?>"
                  value="1"
                  required
                  aria-required="true"<?= adminFieldAttributes($categoryDeleteConfirmField, $categoryDeleteErrorFields, [], [$categoryDeleteReviewId], $categoryDeleteFieldErrorId) ?>>
                Potvrzuji smazání této kategorie.
              </label>
              <?php adminRenderFieldError($categoryDeleteConfirmField, $categoryDeleteErrorFields, [], 'Před smazáním kategorie potvrďte, že jste zkontrolovali počet navázaných položek.', $categoryDeleteFieldErrorId); ?>
              <button type="submit" class="btn btn-danger"
                      data-confirm="<?= h('Smazat kategorii? Soubory bez kategorie se zobrazí v sekci „Ostatní“.') ?>">Smazat</button>
            </fieldset>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>
<p><a href="downloads.php"><span aria-hidden="true">←</span> Zpět na soubory a položky</a></p>
<?php adminFooter(); ?>
