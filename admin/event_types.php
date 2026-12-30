<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/content_reference_picker.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu typů akcí nemáte potřebné oprávnění.');
requireModuleEnabled('events');

requireHttpMethods(['GET', 'HEAD', 'POST']);

/** @param array<string,mixed> $type */
function eventTypeReview(array $type, string $links = ''): string
{
    return hash('sha256', serialize([
        (int)$type['id'], (string)$type['title'], (string)$type['slug'], (string)$type['description'],
        (string)$type['meta_title'], (string)$type['meta_description'], (string)$type['legacy_key'],
        (int)$type['is_active'], (int)$type['sort_order'], (string)$type['updated_at'], $links,
    ]));
}

/** @return array<int,array{active:int,trash:int,review:string}> */
function eventTypeImpacts(PDO $pdo, ?int $lockedId = null): array
{
    $filter = $lockedId === null ? 'IS NOT NULL' : '= ?';
    $stmt = $pdo->prepare("SELECT event_type_id, id, deleted_at IS NOT NULL AS trashed FROM cms_events
        WHERE event_type_id {$filter} ORDER BY event_type_id, id" . ($lockedId === null ? '' : ' FOR UPDATE'));
    $stmt->execute($lockedId === null ? [] : [$lockedId]);
    $impacts = $hashes = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $id = (int)$row['event_type_id'];
        $key = (int)$row['trashed'] === 1 ? 'trash' : 'active';
        $impacts[$id] ??= ['active' => 0, 'trash' => 0, 'review' => ''];
        $hashes[$id] ??= hash_init('sha256');
        ++$impacts[$id][$key];
        hash_update($hashes[$id], $key . ':' . (int)$row['id'] . ';');
    }
    foreach ($hashes as $id => $hash) {
        $impacts[$id]['review'] = hash_final($hash);
    }
    return $impacts;
}

$pdo = db_connect();
$editReview = is_string($_POST['edit_review'] ?? null) ? $_POST['edit_review'] : '';
$staleEdit = false;
$error = '';
$fieldErrors = [];
$fieldErrorMessages = [];
$deleteError = is_string($_GET['delete_error'] ?? null) ? $_GET['delete_error'] : '';
$deleteConfirmError = $deleteError === 'confirm_required';
$deleteErrorId = inputInt('get', 'delete_error_id');
$editId = inputInt('get', 'edit');
$formState = [
    'title' => '',
    'slug' => '',
    'description' => '',
    'meta_title' => '',
    'meta_description' => '',
    'is_active' => '1',
    'sort_order' => '0',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? 'save';

    if (!in_array($action, ['delete', 'save'], true) || count(array_filter($_POST, 'is_string')) !== count($_POST)) {
        $error = 'Formulář není platný. Otevřete správu typů znovu.';
    } elseif ($action === 'delete') {
        $deleteId = inputInt('post', 'id');
        if ($deleteId !== null) {
            $confirmFieldName = 'confirm_event_type_delete_' . $deleteId;
            $deleteConfirmed = isset($_POST[$confirmFieldName])
                && (string)$_POST[$confirmFieldName] === '1';
            if (!$deleteConfirmed) {
                header('Location: ' . BASE_URL . '/admin/event_types.php?delete_error=confirm_required&delete_error_id=' . $deleteId);
                exit;
            }

            try {
                $pdo->beginTransaction();
                $typeStmt = $pdo->prepare('SELECT * FROM cms_event_types WHERE id = ? FOR UPDATE');
                $typeStmt->execute([$deleteId]);
                $type = $typeStmt->fetch(PDO::FETCH_ASSOC);
                $impact = eventTypeImpacts($pdo, $deleteId)[$deleteId] ?? null;
                if (!$type || !hash_equals(eventTypeReview($type, $impact['review'] ?? ''), $_POST['type_review_' . $deleteId] ?? '')) {
                    $pdo->rollBack();
                    header('Location: ' . BASE_URL . '/admin/event_types.php?delete_error=changed');
                    exit;
                }
                $pdo->prepare("UPDATE cms_events SET event_type_id = NULL, event_kind = '' WHERE event_type_id = ?")->execute([$deleteId]);
                deleteRedirectsTargetingPath($pdo, eventTypePath($type), true);
                $pdo->prepare('DELETE FROM cms_event_types WHERE id = ?')->execute([$deleteId]);
                logAction('event_type_delete', "id={$deleteId};event_count=" . ($impact['active'] ?? 0) . ';trash_count=' . ($impact['trash'] ?? 0));
                $pdo->commit();
                header('Location: ' . BASE_URL . '/admin/event_types.php?ok=delete');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                koraLog('warning', 'event type delete failed', ['exception' => $e]);
                header('Location: ' . BASE_URL . '/admin/event_types.php?delete_error=failed');
                exit;
            }
        }
        $error = 'Typ akce se nepodařilo najít.';
    } else {
        $updateId = inputInt('post', 'update_id');
        $formState = [
            'title' => trim((string)($_POST['title'] ?? '')),
            'slug' => trim((string)($_POST['slug'] ?? '')),
            'description' => trim((string)($_POST['description'] ?? '')),
            'meta_title' => trim((string)($_POST['meta_title'] ?? '')),
            'meta_description' => trim((string)($_POST['meta_description'] ?? '')),
            'is_active' => isset($_POST['is_active']) ? '1' : '0',
            'sort_order' => trim($_POST['sort_order'] ?? '0'),
        ];
        $editId = $updateId;

        if (array_key_exists('update_id', $_POST) && $updateId === null) {
            $error = 'Upravovaný typ akce neexistuje.';
        } elseif (filter_var($formState['sort_order'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]) === false) {
            $error = 'Pořadí typu není platné.';
            $fieldErrors[] = 'sort_order';
            $fieldErrorMessages['sort_order'] = 'Zadejte celé číslo od 0 do 2147483647.';
        } elseif (mb_strlen($formState['title']) > 255) {
            $error = 'Název typu je příliš dlouhý.';
            $fieldErrors[] = 'title';
            $fieldErrorMessages['title'] = 'Zkraťte název na nejvýše 255 znaků.';
        } elseif (strlen($formState['description']) > 65535 || strlen($formState['meta_description']) > 65535) {
            $field = strlen($formState['description']) > 65535 ? 'description' : 'meta_description';
            $error = 'Popis typu je příliš dlouhý.';
            $fieldErrors[] = $field;
            $fieldErrorMessages[$field] = 'Zkraťte text tak, aby v UTF-8 nepřesáhl 65 535 bajtů.';
        } elseif ($formState['title'] === '') {
            $error = 'Typ akce nejde uložit bez názvu. U pole Název je konkrétní nápověda.';
            $fieldErrors[] = 'title';
            $fieldErrorMessages['title'] = 'Doplňte krátký název typu akce, například Workshop.';
        } elseif (mb_strlen($formState['meta_title'], 'UTF-8') > 160) {
            $error = 'Meta title typu akce je příliš dlouhý. U pole Meta titulek je konkrétní nápověda.';
            $fieldErrors[] = 'meta_title';
            $fieldErrorMessages['meta_title'] = 'Zkraťte meta titulek nejvýše na 160 znaků, nebo pole nechte prázdné.';
        } else {
            $submittedSlug = eventTypeSlug($formState['slug'] !== '' ? $formState['slug'] : $formState['title']);
            if ($submittedSlug === '') {
                $error = 'Slug veřejného typu akce není možné vytvořit. U pole Slug je konkrétní nápověda.';
                $fieldErrors[] = 'slug';
                $fieldErrorMessages['slug'] = 'Použijte alespoň jedno písmeno nebo číslo. Vhodný slug může vypadat třeba workshop.';
            } else {
                try {
                    $pdo->beginTransaction();
                    if ($updateId !== null) {
                        $existingStmt = $pdo->prepare('SELECT * FROM cms_event_types WHERE id = ? FOR UPDATE');
                        $existingStmt->execute([$updateId]);
                        $existingType = $existingStmt->fetch(PDO::FETCH_ASSOC);
                        if (!$existingType || !hash_equals(eventTypeReview($existingType), $editReview)) {
                            throw new DomainException('stale_type');
                        }
                    }
                    $uniqueSlug = uniqueEventTypeSlug($pdo, $submittedSlug, $updateId);
                    if ($formState['slug'] !== '' && $uniqueSlug !== $submittedSlug) {
                        if ($updateId === null && publicPathReserved($pdo, eventTypePath(['slug' => $submittedSlug]))) {
                            throw new DomainException('article_redirect_conflict');
                        }
                        throw new DomainException('duplicate_slug');
                    }
                    $params = [$formState['title'], $uniqueSlug, $formState['description'], $formState['meta_title'],
                        $formState['meta_description'], (int)$formState['is_active'], (int)$formState['sort_order']];
                    if ($updateId !== null) {
                        $pdo->prepare('UPDATE cms_event_types SET title = ?, slug = ?, description = ?, meta_title = ?,
                            meta_description = ?, is_active = ?, sort_order = ?, updated_at = NOW() WHERE id = ?')
                            ->execute([...$params, $updateId]);
                        upsertPathRedirect($pdo, eventTypePath($existingType), eventTypePath(['slug' => $uniqueSlug]), 301, true);
                        logAction('event_type_edit', "id={$updateId} title={$formState['title']} slug={$uniqueSlug}");
                    } else {
                        $pdo->prepare('INSERT INTO cms_event_types
                            (title, slug, description, meta_title, meta_description, is_active, sort_order) VALUES (?,?,?,?,?,?,?)')
                            ->execute($params);
                        logAction('event_type_add', "title={$formState['title']} slug={$uniqueSlug}");
                    }
                    $pdo->commit();
                    header('Location: ' . BASE_URL . '/admin/event_types.php?ok=save');
                    exit;
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    if ($e->getMessage() === 'stale_type') {
                        $staleEdit = true;
                        $error = 'Typ akce se mezitím změnil nebo byl smazán. Nic se neuložilo. Porovnejte rozepsané hodnoty s aktuálními.';
                    } elseif ($e->getMessage() === 'article_redirect_conflict' || strlen($submittedSlug) > 255) {
                        $error = 'Adresu nelze použít.';
                        $fieldErrors[] = 'slug';
                        $fieldErrorMessages['slug'] = 'Použijte slug do 255 znaků, který není obsazen přesměrováním.';
                    } elseif ($e->getMessage() === 'duplicate_slug' || ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062)) {
                        $error = 'Slug veřejného typu akce už používá jiný typ. U pole Slug je konkrétní nápověda.';
                        $fieldErrors[] = 'slug';
                        $fieldErrorMessages['slug'] = 'Zadejte jiný unikátní slug z malých písmen, číslic a pomlček, nebo upravte název typu.';
                    } else {
                        koraLog('warning', 'event type save failed', ['exception' => $e]);
                        $error = 'Typ se nepodařilo uložit. Zkontrolujte údaje a zkuste to znovu.';
                    }
                }
            }
        }
    }
}

if ($editId !== null && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $editStmt = $pdo->prepare("SELECT * FROM cms_event_types WHERE id = ?");
    $editStmt->execute([$editId]);
    $editType = $editStmt->fetch() ?: null;
    if ($editType) {
        $editReview = eventTypeReview($editType);
        $formState = [
            'title' => (string)($editType['title'] ?? ''),
            'slug' => (string)($editType['slug'] ?? ''),
            'description' => (string)($editType['description'] ?? ''),
            'meta_title' => (string)($editType['meta_title'] ?? ''),
            'meta_description' => (string)($editType['meta_description'] ?? ''),
            'is_active' => (string)(int)($editType['is_active'] ?? 1),
            'sort_order' => (string)(int)($editType['sort_order'] ?? 0),
        ];
    } else {
        $editId = null;
    }
}

$success = match ($_GET['ok'] ?? '') {
    'save' => 'Typ akce byl uložen.',
    'delete' => 'Typ akce byl smazán.',
    default => '',
};
if ($deleteConfirmError) {
    $error = 'Typ akce nejde smazat bez potvrzení kontroly dopadu. U pole Potvrzení smazání je konkrétní nápověda.';
}
if ($deleteError === 'changed') {
    $error = 'Typ nebo jeho vazby se mezitím změnily. Zkontrolujte aktuální počty a případně smazání znovu potvrďte.';
} elseif ($deleteError === 'failed') {
    $error = 'Smazání se nezdařilo. Typ i jeho vazby zůstaly zachované.';
}
if ($error !== '') {
    $success = '';
}
$saveFormHasError = $error !== '' && $deleteError === '';
$types = $pdo->query('SELECT * FROM cms_event_types ORDER BY sort_order, title, id')->fetchAll(PDO::FETCH_ASSOC);
$impacts = eventTypeImpacts($pdo);

adminHeader('Události – typy akcí');
?>

<?php if ($success !== ''): ?><p class="success" role="status"><?= h($success) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p id="form-error" class="error" role="alert" aria-atomic="true"><?= h($error) ?></p><?php endif; ?>

<p class="button-row button-row--start">
  <a href="events.php"><span aria-hidden="true">←</span> Zpět na události</a>
</p>

<form method="post" novalidate<?= $saveFormHasError ? ' aria-describedby="form-error"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <?php if ($editId !== null): ?>
    <input type="hidden" name="update_id" value="<?= (int)$editId ?>">
    <input type="hidden" name="edit_review" value="<?= h($editReview) ?>">
  <?php endif; ?>
  <fieldset>
    <legend><?= $editId !== null ? 'Upravit typ akce' : 'Nový typ akce' ?></legend>
    <p id="event-type-help" class="field-help field-help--flush">Aktivní typy se zobrazují ve filtrech a mají veřejnou stránku <code>/events/typ/slug</code>.</p>

    <div class="form-grid">
      <div class="form-group">
        <label for="title">Název <span aria-hidden="true">*</span></label>
        <input type="text" id="title" name="title" required aria-required="true" maxlength="255"
               value="<?= h($formState['title']) ?>"
               <?= adminFieldAttributes('title', $fieldErrors, [], ['event-type-help']) ?>>
        <?php adminRenderFieldError('title', $fieldErrors, [], $fieldErrorMessages['title'] ?? ''); ?>
      </div>
      <div class="form-group">
        <label for="slug">Slug</label>
        <input type="text" id="slug" name="slug" maxlength="255" pattern="[a-z0-9\-]+"
               value="<?= h($formState['slug']) ?>"
               <?= adminFieldAttributes('slug', $fieldErrors, [], ['event-type-slug-help']) ?>>
        <small id="event-type-slug-help" class="field-help">Volitelné. Pokud zůstane prázdný, vytvoří se automaticky z názvu.</small>
        <?php adminRenderFieldError('slug', $fieldErrors, [], $fieldErrorMessages['slug'] ?? ''); ?>
      </div>
      <div class="form-group">
        <label for="sort_order">Pořadí</label>
        <input type="number" id="sort_order" name="sort_order" min="0" max="2147483647" value="<?= h($formState['sort_order']) ?>"<?= adminFieldAttributes('sort_order', $fieldErrors) ?>>
        <?php adminRenderFieldError('sort_order', $fieldErrors, [], $fieldErrorMessages['sort_order'] ?? ''); ?>
      </div>
    </div>

    <div class="form-group">
      <label for="description">Popis</label>
      <textarea id="description" name="description" rows="4" <?= adminFieldAttributes('description', $fieldErrors, [], ['event-type-description-help']) ?>><?= h($formState['description']) ?></textarea>
      <?php adminRenderFieldError('description', $fieldErrors, [], $fieldErrorMessages['description'] ?? ''); ?>
      <small id="event-type-description-help" class="field-help">Zobrazí se na veřejné stránce typu nad výpisem akcí. <?= adminHtmlSnippetSupportMarkup() ?></small>
      <?php renderAdminContentReferencePicker('description'); ?>
    </div>

    <div class="form-grid">
      <div class="form-group">
        <label for="meta_title">Meta titulek</label>
        <input type="text" id="meta_title" name="meta_title" maxlength="160" value="<?= h($formState['meta_title']) ?>"
               <?= adminFieldAttributes('meta_title', $fieldErrors) ?>>
        <?php adminRenderFieldError('meta_title', $fieldErrors, [], $fieldErrorMessages['meta_title'] ?? ''); ?>
      </div>
      <div class="form-group">
        <label for="meta_description">Meta description</label>
        <textarea id="meta_description" name="meta_description" rows="3"<?= adminFieldAttributes('meta_description', $fieldErrors) ?>><?= h($formState['meta_description']) ?></textarea>
        <?php adminRenderFieldError('meta_description', $fieldErrors, [], $fieldErrorMessages['meta_description'] ?? ''); ?>
      </div>
    </div>

    <label class="checkbox-label">
      <input type="checkbox" name="is_active" value="1"<?= $formState['is_active'] === '1' ? ' checked' : '' ?>>
      Aktivní typ zobrazit veřejně
    </label>

    <div class="button-row button-row--start">
      <?php if ($staleEdit): ?>
        <a href="event_types.php?edit=<?= (int)$editId ?>" target="_blank" rel="noopener noreferrer">Otevřít aktuální údaje<?= newWindowLinkSrOnlySuffix() ?></a>
      <?php else: ?>
        <button type="submit" class="btn"><?= $editId !== null ? 'Uložit typ' : 'Přidat typ' ?></button>
      <?php endif; ?>
      <?php if ($editId !== null): ?><a href="event_types.php" class="btn">Zrušit úpravu</a><?php endif; ?>
    </div>
  </fieldset>
</form>

<h2>Existující typy akcí</h2>
<?php if ($types === []): ?>
  <p>Zatím tu nejsou žádné typy akcí.</p>
<?php else: ?>
  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="event-types-table-caption">
  <table>
    <caption id="event-types-table-caption">Správa typů akcí</caption>
    <thead>
      <tr>
        <th scope="col">Název</th>
        <th scope="col">Slug</th>
        <th scope="col">Stav</th>
        <th scope="col">Události</th>
        <th scope="col">Veřejná stránka</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($types as $type): ?>
        <?php
          $typeId = (int)$type['id'];
          $impact = $impacts[$typeId] ?? null;
          $deleteConfirmField = 'confirm_event_type_delete_' . $typeId;
          $deleteConfirmId = 'confirm-event-type-delete-' . $typeId;
          $deleteReviewId = 'event-type-delete-review-' . $typeId;
          $deleteFieldErrorId = 'confirm-event-type-delete-' . $typeId . '-error';
          $deleteHasError = $deleteConfirmError && $deleteErrorId === $typeId;
          $deleteErrorFields = $deleteHasError ? [$deleteConfirmField] : [];
          ?>
        <tr>
          <th scope="row">
            <?= h((string)$type['title']) ?>
            <?php if (trim((string)($type['description'] ?? '')) !== ''): ?>
              <br><small class="table-meta"><?= h(mb_strimwidth(normalizePlainText((string)$type['description']), 0, 120, '…', 'UTF-8')) ?></small>
            <?php endif; ?>
          </th>
          <td><code><?= h((string)$type['slug']) ?></code></td>
          <td><?= (int)$type['is_active'] === 1 ? 'Aktivní' : 'Vypnutý' ?></td>
          <td><?= (int)($impact['active'] ?? 0) ?></td>
          <td>
            <?php if ((int)$type['is_active'] === 1): ?>
              <a href="<?= h(eventTypePath($type)) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<span class="sr-only">: <?= h((string)$type['title']) ?></span><?= newWindowLinkSrOnlySuffix() ?></a>
            <?php else: ?>
              <span class="table-meta">Typ je vypnutý.</span>
            <?php endif; ?>
          </td>
          <td class="actions">
            <a href="event_types.php?edit=<?= $typeId ?>" class="btn">Upravit<span class="sr-only">: <?= h((string)$type['title']) ?></span></a>
            <form method="post" action="<?= BASE_URL ?>/admin/event_types.php"
                  class="admin-inline-form"
                  novalidate<?= $deleteHasError ? ' aria-describedby="form-error"' : '' ?>
                  data-confirm="Smazat tento typ akce? Události zůstanou zachované bez typu.">
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= $typeId ?>">
              <input type="hidden" name="type_review_<?= $typeId ?>" value="<?= eventTypeReview($type, $impact['review'] ?? '') ?>">
              <fieldset class="admin-inline-fieldset">
                <legend class="sr-only">Smazání typu akce <?= h((string)$type['title']) ?></legend>
                <p id="<?= h($deleteReviewId) ?>" class="field-help field-help--flush">
                  Dotčené události mimo koš: <?= (int)($impact['active'] ?? 0) ?>. V koši: <?= (int)($impact['trash'] ?? 0) ?>. Události zůstanou zachované bez tohoto typu.
                </p>
                <label for="<?= h($deleteConfirmId) ?>" class="admin-checkbox-label">
                  <input
                    type="checkbox"
                    id="<?= h($deleteConfirmId) ?>"
                    name="<?= h($deleteConfirmField) ?>"
                    value="1"
                    required
                    aria-required="true"<?= adminFieldAttributes($deleteConfirmField, $deleteErrorFields, [], [$deleteReviewId], $deleteFieldErrorId) ?>>
                  Potvrzuji smazání tohoto typu akce.
                </label>
                <?php adminRenderFieldError($deleteConfirmField, $deleteErrorFields, [], 'Před smazáním typu akce potvrďte, že jste zkontrolovali dopad na navázané události.', $deleteFieldErrorId); ?>
                <button type="submit" class="btn btn-danger">Smazat<span class="sr-only">: <?= h((string)$type['title']) ?></span></button>
              </fieldset>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>

<?php adminFooter(); ?>
