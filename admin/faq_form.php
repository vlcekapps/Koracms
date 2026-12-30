<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/content_reference_picker.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu FAQ nemáte potřebné oprávnění.');
requireModuleEnabled('faq');

$pdo = db_connect();
$context = faqAdminListingContext($_GET);
$listUrl = appendUrlQuery(BASE_URL . '/admin/faq.php', $context);
$id = inputInt('get', 'id');
$err = is_string($_GET['err'] ?? null) ? trim($_GET['err']) : '';
$formValues = $err === '' ? [] : adminEditorFormFlashTake('faq', $id);
$faq = null;
$feedbackSummary = ['helpful' => 0, 'not_helpful' => 0];
$feedbackNotes = [];

if ($id !== null) {
    $stmt = $pdo->prepare("SELECT * FROM cms_faqs WHERE id = ? AND deleted_at IS NULL");
    $stmt->execute([$id]);
    $faq = $stmt->fetch() ?: null;
    if (!$faq && $formValues === []) {
        header('Location: ' . internalRedirectTarget($listUrl, BASE_URL . '/admin/faq.php'));
        exit;
    }
}
$review = $faq ? faqEditorReview($faq) : '';
$conflict = $faq && ($err === 'changed' || ($formValues !== [] && ($formValues['faq_review'] ?? null) !== $review));
$formUnavailable = $conflict || ($id !== null && !$faq) || ($id === null && $err === 'missing');
if ($conflict) {
    $err = 'changed';
} elseif ($formUnavailable) {
    $err = 'missing';
}
$publicPath = $faq && $faq['status'] === 'published' && (int)$faq['is_published'] === 1 ? faqPublicPath($faq) : '';
if ($faq) {
    $feedbackStmt = $pdo->prepare(
        "SELECT
            SUM(vote = 'helpful') AS helpful_count,
            SUM(vote = 'not_helpful') AS not_helpful_count
         FROM cms_faq_feedback
         WHERE faq_id = ?"
    );
    $feedbackStmt->execute([$id]);
    $feedbackRow = $feedbackStmt->fetch() ?: [];
    $feedbackSummary = [
        'helpful' => (int)($feedbackRow['helpful_count'] ?? 0),
        'not_helpful' => (int)($feedbackRow['not_helpful_count'] ?? 0),
    ];

    $notesStmt = $pdo->prepare(
        "SELECT note, created_at
         FROM cms_faq_feedback
         WHERE faq_id = ? AND vote = ? AND TRIM(COALESCE(note, '')) <> ''
         ORDER BY created_at DESC, id DESC
         LIMIT 5"
    );
    foreach (['not_helpful' => 'Potřebuje doplnit', 'helpful' => 'Pomohlo'] as $vote => $label) {
        $notesStmt->execute([$id, $vote]);
        $notes = $notesStmt->fetchAll();
        if ($notes !== []) {
            $feedbackNotes[$label] = $notes;
        }
    }
}

$faq = $faq ?: [
    'question' => '',
    'slug' => '',
    'excerpt' => '',
    'answer' => '',
    'category_id' => null,
    'meta_title' => '',
    'meta_description' => '',
    'is_published' => 1,
    'status' => 'published',
];

$faq = array_replace($faq, $formValues);
$categories = $pdo->query("SELECT id, name, slug, parent_id FROM cms_faq_categories ORDER BY sort_order, name")->fetchAll();
$categoryLabels = faqCategoryLabels($categories);
$canApprove = currentUserHasCapability('content_approve_shared');
$approvalNotice = !$canApprove && $publicPath !== '';
if (!$canApprove && ($faq['status'] ?? '') === 'published') {
    $faq['status'] = 'pending';
}
$useWysiwyg = !$formUnavailable && getSetting('content_editor', 'html') === 'wysiwyg';
$formError = match ($err) {
    'required' => 'FAQ položku nejde uložit bez otázky a odpovědi. Doplňte označená pole.',
    'slug' => 'Slug veřejné FAQ stránky není možné použít. U pole Slug veřejné stránky je konkrétní nápověda.',
    'category' => 'Vybraná kategorie už není dostupná. Zkontrolujte pole Kategorie.',
    'question_length' => 'Otázka je příliš dlouhá. Zkraťte ji na nejvýše 500 znaků.',
    'meta_length' => 'Meta titulek je příliš dlouhý. Zkraťte jej na nejvýše 160 znaků.',
    'missing' => 'Otázka už není dostupná. Změny nebyly uloženy. Rozepsaný text můžete zkopírovat.',
    'changed' => 'Otázka se mezitím změnila nebo nelze ověřit její verzi. Nic se neuložilo. Zkopírujte rozepsaný text a porovnejte jej s aktuální verzí.',
    'save' => 'Otázku se nepodařilo uložit. Zkontrolujte údaje a zkuste uložení znovu.',
    default => '',
};
$fieldErrorMap = [
    'required' => array_filter(['question', 'answer'], static fn (string $field): bool => in_array(trim((string)$faq[$field]), ['', '<p><br></p>'], true)),
    'slug' => ['slug'],
    'category' => ['category_id'],
    'question_length' => ['question'],
    'meta_length' => ['meta_title'],
];
$fieldErrorMessages = [
    'question' => 'Doplňte otázku tak, jak ji má návštěvník hledat ve znalostní bázi.',
    'answer' => 'Doplňte odpověď. Stačí stručný text, ale pole nesmí zůstat prázdné.',
    'slug' => 'Zadejte unikátní slug z malých písmen, číslic a pomlček, například reset-hesla.',
];
if ($err === 'question_length') {
    $fieldErrorMessages['question'] = $formError;
}

adminHeader($id ? 'Upravit položku znalostní báze' : 'Nová položka znalostní báze');
?>

<?php if ($id && !$formUnavailable): ?>
  <p><a href="revisions.php?type=faq&amp;id=<?= (int)$id ?>">Historie revizí</a></p>
  <section class="admin-card" aria-labelledby="faq-feedback-admin-heading">
    <h2 id="faq-feedback-admin-heading">Zpětná vazba k odpovědi</h2>
    <p class="admin-description">
      Pomohlo: <?= (int)$feedbackSummary['helpful'] ?>,
      potřebuje doplnit: <?= (int)$feedbackSummary['not_helpful'] ?>.
    </p>
    <?php foreach ($feedbackNotes as $label => $notes): ?>
      <h3>Poslední poznámky: <?= h($label) ?></h3>
      <ul>
        <?php foreach ($notes as $feedbackNote): ?>
          <li>
            <time datetime="<?= h(str_replace(' ', 'T', (string)$feedbackNote['created_at'])) ?>"><?= h(formatCzechDate((string)$feedbackNote['created_at'])) ?></time>:
            <?= h((string)$feedbackNote['note']) ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endforeach; ?>
    <?php if ($feedbackNotes === []): ?>
      <p class="admin-description">Zatím tu nejsou žádné poznámky.</p>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($formError !== ''): ?>
  <p role="alert" class="error" id="form-error" aria-atomic="true"><?= h($formError) ?></p>
  <?php if ($conflict): ?>
    <p><a href="<?= h(appendUrlQuery('faq_form.php', ['id' => $id] + $context)) ?>" target="_blank" rel="noopener noreferrer">Otevřít aktuální verzi otázky<?= newWindowLinkSrOnlySuffix() ?></a></p>
  <?php endif; ?>
<?php endif; ?>

<p class="admin-description admin-description--flush">
  Vyplňte potřebné údaje k otázce a odpovědi. Pole označená <span aria-hidden="true">*</span><span class="sr-only">hvězdičkou</span> jsou povinná.
</p>

<p><a href="<?= h($listUrl) ?>"><span aria-hidden="true">←</span> Zpět na FAQ</a></p>

<form method="post" action="<?= h(appendUrlQuery('faq_save.php', $context)) ?>" novalidate<?= $formError !== '' ? ' aria-describedby="form-error"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <?php if ($id): ?>
    <input type="hidden" name="id" value="<?= (int)$id ?>">
    <input type="hidden" name="faq_review" value="<?= h($formUnavailable ? '' : $review) ?>" data-autosave-revision>
  <?php endif; ?>

  <fieldset>
    <legend>Otázka a odpověď</legend>

    <label for="question">Otázka <span aria-hidden="true">*</span><span class="sr-only">(povinné)</span></label>
    <input type="text" id="question" name="question" required aria-required="true" maxlength="500"
           <?= adminFieldAttributes('question', $err, $fieldErrorMap) ?>
           value="<?= h((string)$faq['question']) ?>">
    <?php adminRenderFieldError('question', $err, $fieldErrorMap, $fieldErrorMessages['question']); ?>

    <label for="slug">Slug veřejné stránky</label>
    <input type="text" id="slug" name="slug" maxlength="255" pattern="[a-z0-9\-]+"
           <?= adminFieldAttributes('slug', $err, $fieldErrorMap, ['faq-slug-help']) ?>
           value="<?= h((string)$faq['slug']) ?>">
    <small id="faq-slug-help" class="field-help">Používejte malá písmena, číslice a pomlčky. Prázdný slug se vytvoří z otázky.</small>
    <?php adminRenderFieldError('slug', $err, $fieldErrorMap, $fieldErrorMessages['slug']); ?>

    <label for="excerpt">Krátké shrnutí / perex</label>
    <textarea id="excerpt" name="excerpt" rows="3" aria-describedby="faq-excerpt-help"><?= h((string)($faq['excerpt'] ?? '')) ?></textarea>
    <small id="faq-excerpt-help" class="field-help">Zobrazí se ve výpisu FAQ, ve vyhledávání a jako úvod detailu.</small>

    <label for="meta_title">Meta titulek</label>
    <input type="text" id="meta_title" name="meta_title" maxlength="160"
           <?= adminFieldAttributes('meta_title', $err, $fieldErrorMap, ['faq-seo-help']) ?>
           value="<?= h((string)($faq['meta_title'] ?? '')) ?>">
    <?php adminRenderFieldError('meta_title', $err, $fieldErrorMap, $formError); ?>

    <label for="meta_description">Meta popis</label>
    <textarea id="meta_description" name="meta_description" rows="2" aria-describedby="faq-seo-help" class="admin-textarea-compact"><?= h((string)($faq['meta_description'] ?? '')) ?></textarea>
    <small id="faq-seo-help" class="field-help">Volitelné. Pokud je nevyplníte, použije se otázka a shrnutí FAQ.</small>

    <label id="faq-answer-label" for="answer">Odpověď <span aria-hidden="true">*</span><span class="sr-only">(povinné)</span></label>
    <textarea id="answer" name="answer" rows="8" required aria-required="true"
              <?= adminFieldAttributes('answer', $err, $fieldErrorMap, ['faq-answer-help']) ?>><?= h((string)$faq['answer']) ?></textarea>
    <?php if ($useWysiwyg): ?>
      <div id="editor-answer" class="admin-rich-editor-lg"></div>
    <?php endif; ?>
    <small id="faq-answer-help" class="field-help"><?= adminHtmlSnippetSupportMarkup() ?></small>
    <?php adminRenderFieldError('answer', $err, $fieldErrorMap, $fieldErrorMessages['answer']); ?>
    <?php if (!$useWysiwyg && !$formUnavailable): ?>
      <?php renderAdminContentReferencePicker('answer'); ?>
    <?php endif; ?>

    <label for="category_id">Kategorie</label>
    <select id="category_id" name="category_id" <?= adminFieldAttributes('category_id', $err, $fieldErrorMap) ?>>
      <option value="">– bez kategorie –</option>
      <?php foreach ($categories as $category): ?>
        <option value="<?= (int)$category['id'] ?>"<?= (string)($faq['category_id'] ?? '') === (string)$category['id'] ? ' selected' : '' ?>>
          <?= h($categoryLabels[(int)$category['id']]) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <?php adminRenderFieldError('category_id', $err, $fieldErrorMap, 'Vyberte existující kategorii nebo ponechte otázku bez kategorie.'); ?>

    <div class="admin-field-row">
      <label class="admin-checkbox-label">
        <input type="checkbox" name="is_published" value="1" aria-describedby="faq-published-help"
               <?= (int)($faq['is_published'] ?? 1) === 1 ? 'checked' : '' ?>>
        Zveřejnit na webu
      </label>
      <small id="faq-published-help" class="field-help">Když volbu vypnete, otázka zůstane uložená jen v administraci.</small>
    </div>

    <div class="admin-field-row">
      <label for="article_status">Stav</label>
      <select id="article_status" name="article_status"<?= $approvalNotice ? ' aria-describedby="faq-approval-notice"' : '' ?>>
        <option value="draft"<?= ($faq['status'] ?? '') === 'draft' ? ' selected' : '' ?>>Koncept</option>
        <?php if ($canApprove): ?>
          <option value="published"<?= ($faq['status'] ?? 'published') === 'published' ? ' selected' : '' ?>>Publikováno</option>
        <?php endif; ?>
        <option value="pending"<?= ($faq['status'] ?? '') === 'pending' ? ' selected' : '' ?>>Čeká na schválení</option>
      </select>
      <?php if ($approvalNotice): ?>
        <p id="faq-approval-notice" class="field-help">Uložením změn se tato otázka skryje z webu. Znovu ji může zveřejnit schvalovatel.</p>
      <?php endif; ?>
    </div>

    <div class="button-row admin-fieldset-spaced">
      <button type="submit" class="btn"<?= $formUnavailable ? ' disabled aria-describedby="form-error"' : '' ?>><?= $id ? 'Uložit změny' : 'Přidat otázku FAQ' ?></button>
      <a href="<?= h($listUrl) ?>">Zrušit</a>
      <?php if ($publicPath !== ''): ?>
        <a href="<?= h($publicPath) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<?= newWindowLinkSrOnlySuffix() ?></a>
      <?php endif; ?>
    </div>
  </fieldset>
</form>

<script nonce="<?= cspNonce() ?>">
(function () {
    const questionInput = document.getElementById('question');
    const slugInput = document.getElementById('slug');
    let slugManual = <?= $faq['slug'] !== '' ? 'true' : 'false' ?>;

    const slugify = (value) => value
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

    slugInput?.addEventListener('input', function () {
        slugManual = this.value.trim() !== '';
    });

    questionInput?.addEventListener('input', function () {
        if (slugManual || !slugInput) {
            return;
        }
        slugInput.value = slugify(this.value).slice(0, slugInput.maxLength).replace(/-+$/, '');
    });
})();
</script>

<?php if ($useWysiwyg): ?>
<link href="https://cdn.jsdelivr.net/npm/quill@2/dist/quill.snow.css" rel="stylesheet">
<script nonce="<?= cspNonce() ?>" src="https://cdn.jsdelivr.net/npm/quill@2/dist/quill.js"></script>
<script nonce="<?= cspNonce() ?>">
(function () {
    const textarea = document.getElementById('answer');
    const wrapper = document.getElementById('editor-answer');
    if (!window.Quill) return;
    const quill = new Quill(wrapper, { theme: 'snow' });
    quill.setContents(quill.clipboard.convert({ html: textarea.value }), 'silent');
    quill.root.setAttribute('role', 'textbox');
    quill.root.setAttribute('aria-multiline', 'true');
    quill.root.setAttribute('aria-labelledby', 'faq-answer-label');
    for (const attr of ['aria-required', 'aria-invalid', 'aria-describedby']) {
        if (textarea.hasAttribute(attr)) quill.root.setAttribute(attr, textarea.getAttribute(attr));
    }
    document.getElementById('faq-answer-label').addEventListener('click', () => quill.focus());
    textarea.hidden = true;
    textarea.setAttribute('data-editor-restore', '');
    quill.on('text-change', function () {
        textarea.value = quill.root.innerHTML;
        textarea.dispatchEvent(new Event('input', { bubbles: true }));
    });
    textarea.addEventListener('kora:restore', function () {
        quill.setContents(quill.clipboard.convert({ html: textarea.value }), 'silent');
    });
})();
</script>
<?php endif; ?>

<?php adminFooter(); ?>
