<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/content_reference_picker.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu úřední desky nemáte potřebné oprávnění.');

$pdo = db_connect();
$id = inputInt('get', 'id');
$document = null;

if ($id !== null) {
    $stmt = $pdo->prepare("SELECT * FROM cms_board WHERE id = ?");
    $stmt->execute([$id]);
    $document = $stmt->fetch() ?: null;
    if (!$document) {
        header('Location: board.php');
        exit;
    }
}

// Content locking – pokus o získání zámku při editaci existující položky
$contentLockWarning = null;
if ($document !== null) {
    $contentLockWarning = acquireContentLock('board', $id);
}

$document = $document ?: [
    'title' => '',
    'slug' => '',
    'board_type' => 'document',
    'excerpt' => '',
    'description' => '',
    'category_id' => null,
    'posted_date' => date('Y-m-d'),
    'removal_date' => '',
    'image_file' => '',
    'contact_name' => '',
    'contact_phone' => '',
    'contact_email' => '',
    'filename' => '',
    'original_name' => '',
    'file_size' => 0,
    'is_pinned' => 0,
    'is_published' => 1,
    'status' => 'published',
];
$storedDocument = $document;
$document = array_merge($document, adminEditorFormFlashTake('board', $id));

$categories = $pdo->query("SELECT id, name FROM cms_board_categories ORDER BY sort_order, name")->fetchAll();
$useWysiwyg = getSetting('content_editor', 'html') === 'wysiwyg';
$publicLabel = boardModulePublicLabel();
$currentBoardType = normalizeBoardType((string)($document['board_type'] ?? 'document'));
$boardTypeHelpMap = [];
foreach (boardTypeDefinitions() as $typeKey => $typeMeta) {
    $boardTypeHelpMap[$typeKey] = (string)$typeMeta['help'];
}
$err = trim($_GET['err'] ?? '');
$boardContactEmailErrorMessage = 'Kontaktní e-mail musí být úplná adresa ve tvaru jmeno@example.cz, nebo pole nechte prázdné.';
$boardPostedDateErrorMessage = 'Datum vyvěšení musí být platné kalendářní datum. Vyberte datum v poli Datum vyvěšení.';
$boardRemovalDateErrorMessage = 'Datum sejmutí musí být platné kalendářní datum. Vyberte datum v poli Datum sejmutí nebo pole nechte prázdné.';
$boardDateRangeErrorMessage = 'Datum sejmutí nesmí být dříve než datum vyvěšení. Upravte jedno z dat nebo datum sejmutí nechte prázdné.';
$boardImageUploadErrorMessage = 'Obrázek oznámení se nepodařilo nahrát. Nahrajte JPEG, PNG, GIF nebo WebP; SVG a jiné formáty CMS nepřijímá. Pokud obrázek nechcete měnit, nechte pole prázdné.';
$boardAttachmentUploadErrorMessage = 'Přílohu se nepodařilo nahrát. Nahrajte PDF, DOC/DOCX, XLS/XLSX, PPT/PPTX, ODT/ODS/ODP, ZIP nebo TXT. Pokud přílohu nechcete měnit, nechte pole prázdné.';
$formError = match ($err) {
    'required' => 'Položku vývěsky nejde uložit bez nadpisu a data vyvěšení. U obou polí je konkrétní nápověda.',
    'posted_date' => $boardPostedDateErrorMessage,
    'removal_date' => $boardRemovalDateErrorMessage,
    'dates' => $boardDateRangeErrorMessage,
    'slug' => 'Slug položky vývěsky není použitelný nebo už existuje. U pole Slug veřejné stránky je konkrétní nápověda.',
    'category' => 'Vybraná kategorie vývěsky není použitelná. U pole Kategorie je konkrétní nápověda.',
    'contact_email' => $boardContactEmailErrorMessage,
    'image' => $boardImageUploadErrorMessage,
    'file' => $boardAttachmentUploadErrorMessage,
    'image_confirm' => 'Obrázek nebyl odebrán. Zkontrolujte změnu a znovu potvrďte odebrání obrázku z této položky.',
    'publish_at' => 'Zadejte platné datum a čas plánovaného publikování, nebo pole nechte prázdné.',
    'unpublish_at' => 'Zadejte platné datum a čas plánovaného sejmutí, nebo pole nechte prázdné.',
    'publish_range' => 'Plánované sejmutí musí být později než plánované publikování.',
    'save' => 'Položku vývěsky se nepodařilo uložit. Zadané údaje zůstaly zachované; zkuste to prosím později.',
    default => '',
};
$fieldErrorMap = [
    'required' => ['title', 'posted_date'],
    'posted_date' => ['posted_date'],
    'removal_date' => ['removal_date'],
    'dates' => ['posted_date', 'removal_date'],
    'slug' => ['slug'],
    'category' => ['category_id'],
    'contact_email' => ['contact_email'],
    'image' => ['board_image'],
    'file' => ['file'],
    'image_confirm' => ['confirm_board_image_delete'],
    'publish_at' => ['publish_at'],
    'unpublish_at' => ['unpublish_at'],
    'publish_range' => ['publish_at', 'unpublish_at'],
];
$fieldErrorMessages = [
    'title' => 'Doplňte krátký nadpis položky, například Zápis ze zastupitelstva.',
    'posted_date' => 'Vyberte datum vyvěšení, od kterého se má položka zobrazovat.',
    'posted_date_invalid' => $boardPostedDateErrorMessage,
    'removal_date' => $boardRemovalDateErrorMessage,
    'dates' => $boardDateRangeErrorMessage,
    'slug' => 'Použijte jedinečný slug z malých písmen, číslic a pomlček, nebo upravte nadpis pro automatické vytvoření.',
    'category' => 'Vyberte existující kategorii vývěsky, nebo ponechte položku bez kategorie.',
    'contact_email' => $boardContactEmailErrorMessage,
    'image' => $boardImageUploadErrorMessage,
    'file' => $boardAttachmentUploadErrorMessage,
];

adminHeader($id ? 'Upravit položku sekce ' . $publicLabel : 'Nová položka sekce ' . $publicLabel);
?>

<?php if ($contentLockWarning !== null): ?>
  <div role="alert" class="admin-warning-box">
    <strong>Upozornění:</strong>
    Tuto položku právě upravuje <?= h((string)$contentLockWarning['locked_by']) ?>
    (od <?= h(date('H:i', strtotime((string)$contentLockWarning['locked_at']))) ?>).
    Vaše změny mohou přepsat jejich práci.
  </div>
<?php endif; ?>

<?php if ($formError !== ''): ?>
  <p role="alert" class="error" id="form-error" aria-atomic="true"><?= h($formError) ?></p>
  <p class="field-help">Po chybě vyberte případný nový obrázek nebo přílohu znovu. Původní soubory zůstaly zachované; potvrzení odebrání obrázku je nutné udělit znovu.</p>
<?php endif; ?>

<?php if ($id): ?>
  <p><a href="revisions.php?type=board&amp;id=<?= (int)$id ?>">Historie revizí</a></p>
<?php endif; ?>

<p class="admin-description admin-description--flush admin-description--muted">
  Na veřejném webu se modul aktuálně zobrazuje jako <strong><?= h($publicLabel) ?></strong>.
</p>
<p class="admin-description admin-description--flush">
  Vyplňte potřebné údaje k položce a zvolte, jestli se má zveřejnit na webu. Pole označená <span aria-hidden="true">*</span><span class="sr-only">hvězdičkou</span> jsou povinná.
</p>

<p><a href="board.php"><span aria-hidden="true">←</span> Zpět na přehled sekce <?= h($publicLabel) ?></a></p>

<form method="post" action="board_save.php" enctype="multipart/form-data" novalidate<?= $formError !== '' ? ' aria-describedby="form-error"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <?php if ($id): ?>
    <input type="hidden" name="id" value="<?= (int)$id ?>">
  <?php endif; ?>

  <fieldset>
    <legend>Položka sekce <?= h($publicLabel) ?></legend>

    <label for="title">Nadpis <span aria-hidden="true">*</span><span class="sr-only">(povinné)</span></label>
    <input type="text" id="title" name="title" required aria-required="true" maxlength="255"
           <?= adminFieldAttributes('title', $err, $fieldErrorMap) ?>
           value="<?= h((string)$document['title']) ?>">
    <?php adminRenderFieldError('title', $err, $fieldErrorMap, $fieldErrorMessages['title']); ?>

    <label for="slug">Slug veřejné stránky <span aria-hidden="true">*</span></label>
    <input type="text" id="slug" name="slug" required aria-required="true" maxlength="255" pattern="[a-z0-9\-]+"
           <?= adminFieldAttributes('slug', $err, $fieldErrorMap, ['board-slug-help']) ?>
           value="<?= h((string)$document['slug']) ?>">
    <small id="board-slug-help" class="field-help">Adresa se vyplní automaticky, dokud ji neupravíte ručně. Použijte malá písmena, číslice a pomlčky.</small>
    <?php adminRenderFieldError('slug', $err, $fieldErrorMap, $fieldErrorMessages['slug']); ?>

    <label for="board_type">Typ oznámení</label>
    <select id="board_type" name="board_type" aria-describedby="board-type-help">
      <?php foreach (boardTypeDefinitions() as $typeKey => $typeMeta): ?>
        <option value="<?= h($typeKey) ?>"<?= $currentBoardType === $typeKey ? ' selected' : '' ?>>
          <?= h($typeMeta['label']) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <small id="board-type-help" class="field-help"><?= h($boardTypeHelpMap[$currentBoardType] ?? '') ?></small>

    <label for="category_id">Kategorie</label>
    <select id="category_id" name="category_id"
            <?= adminFieldAttributes('category_id', $err, $fieldErrorMap) ?>>
      <option value="">- bez kategorie -</option>
      <?php foreach ($categories as $category): ?>
        <option value="<?= (int)$category['id'] ?>"<?= ((int)($document['category_id'] ?? 0) === (int)$category['id']) ? ' selected' : '' ?>>
          <?= h((string)$category['name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <?php adminRenderFieldError('category_id', $err, $fieldErrorMap, $fieldErrorMessages['category']); ?>

    <label for="excerpt">Krátký text / perex</label>
    <textarea id="excerpt" name="excerpt" rows="3" aria-describedby="board-excerpt-help"><?= h((string)($document['excerpt'] ?? '')) ?></textarea>
    <small id="board-excerpt-help" class="field-help">Zobrazí se ve výpisu a na homepage. Hodí se pro parte, ztráty a nálezy i krátká oznámení.</small>

    <label for="description">Detailní popis</label>
    <?php if ($useWysiwyg): ?>
      <div id="editor-description" class="admin-rich-editor-sm"><?= (string)($document['description'] ?? '') ?></div>
      <input type="hidden" id="description" name="description" aria-describedby="board-description-help" value="<?= h((string)($document['description'] ?? '')) ?>">
      <small id="board-description-help" class="field-help">Vyplňte, když chcete na detailu doplnit delší text.</small>
    <?php else: ?>
      <textarea id="description" name="description" rows="6" aria-describedby="board-description-help"><?= h((string)($document['description'] ?? '')) ?></textarea>
      <small id="board-description-help" class="field-help">Vyplňte, když chcete na detailu doplnit delší text. <?= adminHtmlSnippetSupportMarkup() ?></small>
      <?php renderAdminContentReferencePicker('description'); ?>
    <?php endif; ?>
  </fieldset>

  <fieldset>
    <legend>Termín a zvýraznění</legend>

    <label for="posted_date">Datum vyvěšení <span aria-hidden="true">*</span><span class="sr-only">(povinné)</span></label>
    <input type="date" id="posted_date" name="posted_date" required aria-required="true"
           <?= adminFieldAttributes('posted_date', $err, $fieldErrorMap, ['board-posted-date-help'], 'board-posted-date-error') ?>
           value="<?= h((string)$document['posted_date']) ?>">
    <small id="board-posted-date-help" class="field-help">Položka se na veřejném webu zobrazí od tohoto dne. Budoucí datum vytvoří naplánovanou položku.</small>
    <?php if (adminFieldHasError('posted_date', $err, $fieldErrorMap)): ?>
      <small id="board-posted-date-error" class="field-help field-error">
        <?= h(match ($err) {
            'dates' => $fieldErrorMessages['dates'],
            'posted_date' => $fieldErrorMessages['posted_date_invalid'],
            default => $fieldErrorMessages['posted_date'],
        }) ?>
      </small>
    <?php endif; ?>

    <label for="removal_date">Datum sejmutí</label>
    <input type="date" id="removal_date" name="removal_date"
           <?= adminFieldAttributes('removal_date', $err, $fieldErrorMap, ['board-removal-date-help'], 'board-removal-date-error') ?>
           value="<?= h((string)($document['removal_date'] ?? '')) ?>">
    <small id="board-removal-date-help" class="field-help">Nechte prázdné, pokud má položka zůstat bez data stažení.</small>
    <?php if (adminFieldHasError('removal_date', $err, $fieldErrorMap)): ?>
      <small id="board-removal-date-error" class="field-help field-error">
        <?= h($err === 'removal_date' ? $fieldErrorMessages['removal_date'] : $fieldErrorMessages['dates']) ?>
      </small>
    <?php endif; ?>

    <label for="publish_at">Plánované publikování (přesný čas)</label>
    <input type="datetime-local" id="publish_at" name="publish_at"
           class="admin-input-auto" value="<?= h(adminEditorDateTimeValue($document['publish_at'] ?? null)) ?>"<?= adminFieldAttributes('publish_at', $err, $fieldErrorMap) ?>>
    <?php adminRenderFieldError('publish_at', $err, $fieldErrorMap, $formError); ?>
    <small class="field-help">Volitelné. Pokud je vyplněné, položka se na veřejném webu zobrazí až v zadaný čas (přesnější než datum vyvěšení).</small>

    <label for="unpublish_at">Plánované sejmutí (přesný čas)</label>
    <input type="datetime-local" id="unpublish_at" name="unpublish_at"
           class="admin-input-auto" value="<?= h(adminEditorDateTimeValue($document['unpublish_at'] ?? null)) ?>"<?= adminFieldAttributes('unpublish_at', $err, $fieldErrorMap) ?>>
    <?php adminRenderFieldError('unpublish_at', $err, $fieldErrorMap, $formError); ?>
    <small class="field-help">Volitelné. Přesnější alternativa k datu sejmutí výše.</small>

    <label for="article_status">Stav</label>
    <select id="article_status" name="article_status" aria-describedby="board-status-help">
      <option value="draft"<?= ($document['status'] ?? '') === 'draft' ? ' selected' : '' ?>>Koncept</option>
      <?php if (currentUserHasCapability('content_approve_shared')): ?>
        <option value="published"<?= ($document['status'] ?? 'published') === 'published' ? ' selected' : '' ?>>Publikováno</option>
      <?php endif; ?>
      <option value="pending"<?= ($document['status'] ?? '') === 'pending' ? ' selected' : '' ?>>Čeká na schválení</option>
    </select>
    <small id="board-status-help" class="field-help">Koncept je viditelný jen v administraci.</small>

    <div class="admin-field-row">
      <label class="admin-checkbox-label">
        <input type="checkbox" name="is_pinned" value="1" aria-describedby="board-pinned-help"<?= (int)($document['is_pinned'] ?? 0) === 1 ? ' checked' : '' ?>>
        Připnout mezi důležité položky
      </label>
    </div>
    <small id="board-pinned-help" class="field-help">Připnuté položky se zobrazují výš ve výpisu a mohou lépe fungovat i v homepage bloku.</small>
  </fieldset>

  <fieldset>
    <legend>Obrázek a kontakt</legend>

    <label for="board_image">Obrázek oznámení</label>
    <?php if (!empty($document['image_file'])): ?>
      <div class="admin-preview-block">
        <img src="<?= h(boardImageUrl($document)) ?>" alt="Náhled obrázku"
             class="admin-image-preview admin-image-preview--wide">
      </div>
    <?php endif; ?>
    <input type="file" id="board_image" name="board_image" accept=".jpg,.jpeg,.png,.gif,.webp,image/jpeg,image/png,image/gif,image/webp"
           <?= adminFieldAttributes('board_image', $err, $fieldErrorMap, array_filter(['board-image-help', !empty($document['image_file']) ? 'board-image-current' : ''])) ?>
           >
    <small id="board-image-help" class="field-help">Hodí se pro parte, ztracené zvíře, plakát nebo ilustrační fotku oznámení. Nahrajte JPEG, PNG, GIF nebo WebP; SVG a jiné formáty CMS nepřijímá.</small>
    <?php adminRenderFieldError('board_image', $err, $fieldErrorMap, $fieldErrorMessages['image']); ?>
    <?php if (!empty($document['image_file'])): ?>
      <small id="board-image-current" class="field-help">Aktuální obrázek je nahraný. Nahrajte nový, pokud ho chcete nahradit.</small>
    <?php endif; ?>
    <?php if (!empty($document['image_file'])): ?>
      <div class="admin-field-row">
        <label for="confirm_board_image_delete" class="admin-checkbox-label">
          <input type="checkbox" id="confirm_board_image_delete" name="confirm_board_image_delete" value="1"<?= adminFieldAttributes('confirm_board_image_delete', $err, $fieldErrorMap, ['board-image-delete-help']) ?>>
          Odebrat obrázek z této položky
        </label>
        <small id="board-image-delete-help" class="field-help">Potvrzuji odebrání obrázku při uložení. Pokud jej používá jiná položka nebo kopie včetně Koše, soubor pro ni zůstane zachovaný.</small>
        <?php adminRenderFieldError('confirm_board_image_delete', $err, $fieldErrorMap, 'Pro odebrání obrázku je nutné nové potvrzení.'); ?>
      </div>
    <?php endif; ?>

    <label for="contact_name">Kontaktní osoba</label>
    <input type="text" id="contact_name" name="contact_name" maxlength="255"
           value="<?= h((string)($document['contact_name'] ?? '')) ?>">

    <label for="contact_phone">Telefon</label>
    <input type="text" id="contact_phone" name="contact_phone" maxlength="100"
           value="<?= h((string)($document['contact_phone'] ?? '')) ?>">

    <label for="contact_email">E-mail</label>
    <input type="email" id="contact_email" name="contact_email" maxlength="255"
           <?= adminFieldAttributes('contact_email', $err, $fieldErrorMap) ?>
           value="<?= h((string)($document['contact_email'] ?? '')) ?>">
    <?php adminRenderFieldError('contact_email', $err, $fieldErrorMap, $fieldErrorMessages['contact_email']); ?>
  </fieldset>

  <fieldset>
    <legend>Příloha a zveřejnění</legend>

    <label for="file">Soubor přílohy</label>
    <input type="file" id="file" name="file"
           accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.ods,.odp,.zip,.txt"
           <?= adminFieldAttributes('file', $err, $fieldErrorMap, array_filter(['board-file-help', !empty($document['original_name']) ? 'board-file-current' : ''])) ?>
           >
    <small id="board-file-help" class="field-help">Můžete nahrát běžný dokument nebo archiv: PDF, DOC/DOCX, XLS/XLSX, PPT/PPTX, ODT/ODS/ODP, ZIP nebo TXT.</small>
    <?php adminRenderFieldError('file', $err, $fieldErrorMap, $fieldErrorMessages['file']); ?>
    <?php if (!empty($document['original_name'])): ?>
      <small id="board-file-current" class="field-help">Aktuální příloha: <strong><?= h((string)$document['original_name']) ?></strong><?php if ((int)$document['file_size'] > 0): ?> (<?= h(formatFileSize((int)$document['file_size'])) ?>)<?php endif; ?>. Nahrajte nový soubor, pokud ji chcete nahradit.</small>
    <?php endif; ?>

    <div class="admin-field-row">
      <label class="admin-checkbox-label">
        <input type="checkbox" name="is_published" value="1" aria-describedby="board-published-help"
               <?= (int)($document['is_published'] ?? 1) === 1 ? 'checked' : '' ?>>
        Zveřejnit na webu
      </label>
    </div>
    <small id="board-published-help" class="field-help">Když volbu vypnete, položka zůstane uložená jen v administraci.</small>
  </fieldset>

  <div class="button-row admin-fieldset-spaced">
    <button type="submit" class="btn"><?= $id ? 'Uložit změny' : 'Přidat položku sekce' ?></button>
    <a href="board.php">Zrušit</a>
    <?php if ($id !== null && boardIsPubliclyReachable($storedDocument, (string)$pdo->query('SELECT NOW()')->fetchColumn())): ?>
      <a href="<?= h(boardPublicPath($storedDocument)) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<?= newWindowLinkSrOnlySuffix() ?></a>
    <?php endif; ?>
    <?php if ($id && !empty($document['preview_token'])): ?>
      <a href="<?= h(boardPreviewPath($document)) ?>" target="_blank" rel="noopener noreferrer">Náhled<?= newWindowLinkSrOnlySuffix() ?></a>
    <?php elseif ($id): ?>
      <small class="field-help field-help--flush">(Uložte pro aktivaci odkazu „Náhled")</small>
    <?php endif; ?>
  </div>
</form>

<script nonce="<?= cspNonce() ?>">
(function () {
    const titleInput = document.getElementById('title');
    const slugInput = document.getElementById('slug');
    const boardTypeInput = document.getElementById('board_type');
    const boardTypeHelp = document.getElementById('board-type-help');
    const boardTypeHelpMap = <?= json_encode($boardTypeHelpMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    let slugManual = <?= !empty($document['slug']) ? 'true' : 'false' ?>;

    const slugify = (value) => value
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

    slugInput?.addEventListener('input', function () {
        slugManual = this.value.trim() !== '';
    });

    titleInput?.addEventListener('input', function () {
        if (slugManual || !slugInput) {
            return;
        }
        slugInput.value = slugify(this.value);
    });

    const syncBoardTypeHelp = function () {
        if (!boardTypeInput || !boardTypeHelp) {
            return;
        }
        boardTypeHelp.textContent = boardTypeHelpMap[boardTypeInput.value] || '';
    };

    boardTypeInput?.addEventListener('change', syncBoardTypeHelp);
    syncBoardTypeHelp();
})();
</script>

<?php if ($id !== null): ?>
<?php if ($contentLockWarning === null) {
    adminRenderContentLockRefreshScript('board', $id);
} ?>
<?php endif; ?>

<?php if ($useWysiwyg): ?>
<link href="https://cdn.quilljs.com/1.3.7/quill.snow.css" rel="stylesheet">
<script nonce="<?= cspNonce() ?>" src="https://cdn.quilljs.com/1.3.7/quill.min.js"></script>
<script nonce="<?= cspNonce() ?>">
(function () {
    const textarea = document.getElementById('description');
    const wrapper = document.getElementById('editor-description');
    const quill = new Quill(wrapper, {
        theme: 'snow',
        modules: {
            toolbar: [[{'header': [2, 3, false]}], 'bold', 'italic', 'underline', {'list': 'ordered'}, {'list': 'bullet'}, 'link', 'clean']
        }
    });
    quill.root.innerHTML = textarea.value;
    textarea.closest('form')?.addEventListener('submit', function () {
        textarea.value = quill.root.innerHTML;
    });
})();
</script>
<?php endif; ?>

<?php adminFooter(); ?>
