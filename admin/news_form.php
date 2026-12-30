<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/content_reference_picker.php';
requireLogin(BASE_URL . '/admin/login.php');
requireModuleEnabled('news');

$pdo = db_connect();
$id = inputInt('get', 'id');
$item = null;
$formValues = adminEditorFormFlashTake('news', $id);
$formUnavailable = $id === null && (isset($_GET['id']) || ($_GET['err'] ?? '') === 'missing');

if ($id !== null) {
    if (canManageOwnNewsOnly()) {
        $stmt = $pdo->prepare("SELECT *, (" . newsPublicVisibilitySql() . ") AS publicly_visible FROM cms_news WHERE id = ? AND author_id = ? AND deleted_at IS NULL");
        $stmt->execute([$id, currentUserId()]);
    } else {
        $stmt = $pdo->prepare("SELECT *, (" . newsPublicVisibilitySql() . ") AS publicly_visible FROM cms_news WHERE id = ? AND deleted_at IS NULL");
        $stmt->execute([$id]);
    }
    $item = $stmt->fetch() ?: null;
    if (!$item) {
        if ($formValues === []) {
            header('Location: news.php');
            exit;
        }
        $formUnavailable = true;
    }
}

// Content locking – pokus o získání zámku při editaci existující novinky
$contentLockWarning = null;
if ($item) {
    $contentLockWarning = acquireContentLock('news', $id);
}

$storedStatus = $item['status'] ?? 'draft';
$publicPath = !empty($item['publicly_visible']) ? newsPublicPath($item) : '';
$previewPath = !empty($item['preview_token']) ? newsPreviewPath($item) : '';
$canPublish = currentUserHasCapability('news_approve') || ($storedStatus === 'published' && $publicPath !== '');
$err = $formUnavailable ? 'missing' : (is_string($_GET['err'] ?? null) ? trim($_GET['err']) : '');
$newsPublishAtErrorMessage = 'Plánované publikování musí být platné datum a čas. Vyberte hodnotu v poli datum a čas nebo pole nechte prázdné pro okamžité zveřejnění.';
$newsUnpublishAtErrorMessage = 'Plánované zrušení publikace musí být platné datum a čas. Vyberte hodnotu v poli datum a čas nebo pole nechte prázdné.';
$formError = match ($err) {
    'schedule' => 'Zrušení publikace musí následovat po jejím začátku. Opravte čas publikování nebo zrušení.',
    'title' => 'Zkraťte titulek novinky na nejvýše 255 znaků.',
    'meta_title' => 'Zkraťte meta titulek na nejvýše 160 znaků.',
    'required' => 'Novinku nejde uložit bez titulku a textu. U obou polí je konkrétní nápověda.',
    'slug' => 'Slug novinky není použitelný nebo už existuje. U pole Slug (URL novinky) je konkrétní nápověda.',
    'unpublish_at' => $newsUnpublishAtErrorMessage,
    'publish_at' => $newsPublishAtErrorMessage,
    'save' => 'Novinku se nepodařilo uložit. Zadané hodnoty zůstaly ve formuláři; zkuste uložení znovu.',
    'missing' => 'Novinka už není dostupná nebo k ní nemáte oprávnění. Zadané texty můžete zachránit, ale tuto novinku nelze uložit.',
    default => '',
};
$fieldErrorMap = [
    'schedule' => ['publish_at', 'unpublish_at'],
    'title' => ['title'],
    'meta_title' => ['meta_title'],
    'required' => ['title', 'content'],
    'slug' => ['slug'],
    'unpublish_at' => ['unpublish_at'],
    'publish_at' => ['publish_at'],
];
$fieldErrorMessages = [
    'title' => $err === 'title' ? $formError : 'Doplňte krátký titulek novinky, například Uzavírka knihovny.',
    'meta_title' => $formError,
    'content' => 'Doplňte text novinky. Pokud ještě není hotová, uložte ji jako koncept.',
    'slug' => 'Použijte jedinečný slug z malých písmen, číslic a pomlček, nebo upravte titulek pro automatické vytvoření.',
    'unpublish_at' => $err === 'schedule' ? 'Zvolte pozdější konec, nebo ho nechte prázdný.' : $newsUnpublishAtErrorMessage,
    'publish_at' => $err === 'schedule' ? 'Zvolte dřívější začátek, nebo ho nechte prázdný.' : $newsPublishAtErrorMessage,
];

$authorName = '';
if ($item && !empty($item['author_id'])) {
    $authorStmt = $pdo->prepare(
        "SELECT first_name, last_name, nickname, email
         FROM cms_users
         WHERE id = ?"
    );
    $authorStmt->execute([(int)$item['author_id']]);
    $authorRow = $authorStmt->fetch() ?: null;
    if ($authorRow) {
        $authorName = trim((string)($authorRow['nickname'] ?? ''));
        if ($authorName === '') {
            $authorName = trim(
                trim((string)($authorRow['first_name'] ?? '')) . ' ' . trim((string)($authorRow['last_name'] ?? ''))
            );
        }
        if ($authorName === '') {
            $authorName = trim((string)($authorRow['email'] ?? ''));
        }
    }
} elseif ($item === null) {
    $authorName = currentUserDisplayName();
}

$item = array_replace($item ?? ['id' => $id], $formValues);
if (!$canPublish && ($item['status'] ?? '') === 'published') {
    $item['status'] = 'pending';
}
adminHeader($id !== null ? 'Upravit novinku' : 'Přidat novinku');
?>

<?php if ($contentLockWarning !== null): ?>
  <div role="alert" class="admin-warning-box">
    <strong>Upozornění:</strong>
    Tuto novinku právě upravuje <?= h((string)$contentLockWarning['locked_by']) ?>
    (od <?= h(date('H:i', strtotime((string)$contentLockWarning['locked_at']))) ?>).
    Vaše změny mohou přepsat jejich práci.
  </div>
<?php endif; ?>

<?php if ($id !== null && !$formUnavailable): ?>
  <p><a href="revisions.php?type=news&amp;id=<?= (int)$item['id'] ?>">Historie revizí</a></p>
<?php endif; ?>

<?php if ($formError !== ''): ?>
  <p role="alert" class="error" id="form-error" aria-atomic="true"><?= h($formError) ?></p>
<?php endif; ?>

<?php if ($authorName !== ''): ?>
  <p class="admin-description admin-description--muted admin-stack-sm">
    Autor: <strong><?= h($authorName) ?></strong>
  </p>
<?php endif; ?>

<form method="post" action="news_save.php" novalidate<?= $formError !== '' ? ' aria-describedby="form-error"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <?php if ($id !== null): ?>
    <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
  <?php endif; ?>

  <fieldset>
    <legend>Novinka</legend>

    <label for="title">Titulek <span aria-hidden="true">*</span></label>
    <input
      type="text"
      id="title"
      name="title"
      required
      aria-required="true"
      maxlength="255"
      <?= adminFieldAttributes('title', $err, $fieldErrorMap) ?>
      value="<?= h((string)($item['title'] ?? '')) ?>"
    >
    <?php adminRenderFieldError('title', $err, $fieldErrorMap, $fieldErrorMessages['title']); ?>

    <label for="slug">Slug (URL novinky)</label>
    <input
      type="text"
      id="slug"
      name="slug"
      maxlength="255"
      pattern="[a-z0-9\-]+"
      <?= adminFieldAttributes('slug', $err, $fieldErrorMap, ['news-slug-help']) ?>
      value="<?= h((string)($item['slug'] ?? '')) ?>"
    >
    <small id="news-slug-help" class="field-help">Adresa se vyplní automaticky, dokud ji neupravíte ručně. Používejte malá písmena, číslice a pomlčky.</small>
    <?php adminRenderFieldError('slug', $err, $fieldErrorMap, $fieldErrorMessages['slug']); ?>

    <label for="content">Text novinky <span aria-hidden="true">*</span></label>
    <textarea
      id="content"
      name="content"
      rows="8"
      required
      aria-required="true"
      <?= adminFieldAttributes('content', $err, $fieldErrorMap, ['news-content-help']) ?>
    ><?= h((string)($item['content'] ?? '')) ?></textarea>
    <small id="news-content-help" class="field-help"><?= adminHtmlSnippetSupportMarkup() ?></small>
    <?php adminRenderFieldError('content', $err, $fieldErrorMap, $fieldErrorMessages['content']); ?>
    <?php renderAdminContentReferencePicker('content'); ?>
  </fieldset>

  <fieldset class="admin-fieldset-card admin-action-row">
    <legend>Zveřejnění</legend>

    <p>
      <small>
        Novinka se po uložení zobrazí pod vlastním odkazem. Datum vytvoření se ukládá automaticky
        <?= $id !== null ? '(původní datum zůstane zachované).' : '(datum a čas přidání).' ?>
      </small>
    </p>

    <label for="article_status">Stav</label>
    <select id="article_status" name="article_status" aria-describedby="news-status-help">
      <option value="draft"<?= ($item['status'] ?? '') === 'draft' ? ' selected' : '' ?>>Koncept</option>
      <?php if ($canPublish): ?>
        <option value="published"<?= ($item['status'] ?? 'published') === 'published' ? ' selected' : '' ?>>Publikováno</option>
      <?php endif; ?>
      <option value="pending"<?= ($item['status'] ?? '') === 'pending' ? ' selected' : '' ?>>Čeká na schválení</option>
    </select>
    <small id="news-status-help" class="field-help">Koncept ani novinku čekající na schválení samotné datum nezveřejní.<?php if (!$canPublish && $storedStatus === 'published'): ?> Uložením této skryté novinky ji předáte k novému schválení, nebo zvolte Koncept.<?php endif; ?></small>

    <label for="publish_at">Plánované publikování</label>
    <input
      type="datetime-local"
      id="publish_at"
      name="publish_at"
      <?= adminFieldAttributes('publish_at', $err, $fieldErrorMap, ['publish-at-help']) ?>
      class="admin-input-auto"
      value="<?= h(adminEditorDateTimeValue($item['publish_at'] ?? '')) ?>"
    >
    <small id="publish-at-help" class="field-help">Nechte prázdné, pokud se má novinka zveřejnit hned.</small>
    <?php adminRenderFieldError('publish_at', $err, $fieldErrorMap, $fieldErrorMessages['publish_at']); ?>

    <label for="unpublish_at">Plánované zrušení publikace</label>
    <input
      type="datetime-local"
      id="unpublish_at"
      name="unpublish_at"
      <?= adminFieldAttributes('unpublish_at', $err, $fieldErrorMap, ['unpublish-at-help']) ?>
      class="admin-input-auto"
      value="<?= h(adminEditorDateTimeValue($item['unpublish_at'] ?? '')) ?>"
    >
    <small id="unpublish-at-help" class="field-help">Volitelné. Obsah se v zadaný čas automaticky skryje z veřejného webu.</small>
    <?php adminRenderFieldError('unpublish_at', $err, $fieldErrorMap, $fieldErrorMessages['unpublish_at']); ?>

    <label for="admin_note">Interní poznámka</label>
    <textarea
      id="admin_note"
      name="admin_note"
      rows="2"
      aria-describedby="admin-note-help"
      class="admin-textarea-compact"
    ><?= h((string)($item['admin_note'] ?? '')) ?></textarea>
    <small id="admin-note-help" class="field-help">Viditelná jen v administraci. Na veřejném webu se nezobrazuje.</small>
  </fieldset>

  <fieldset class="admin-fieldset-card admin-action-row">
    <legend>Vyhledávače a sdílení</legend>

    <label for="meta_title">Meta titulek</label>
    <input
      type="text"
      id="meta_title"
      name="meta_title"
      maxlength="160"
      value="<?= h((string)($item['meta_title'] ?? '')) ?>"
      <?= adminFieldAttributes('meta_title', $err, $fieldErrorMap, ['meta-title-help']) ?>
    >
    <small id="meta-title-help" class="field-help">Volitelné. Pokud pole nevyplníte, použije se titulek novinky.</small>
    <?php adminRenderFieldError('meta_title', $err, $fieldErrorMap, $fieldErrorMessages['meta_title']); ?>

    <label for="meta_description">Meta popis</label>
    <textarea
      id="meta_description"
      name="meta_description"
      rows="3"
      maxlength="320"
      aria-describedby="meta-description-help"
    ><?= h((string)($item['meta_description'] ?? '')) ?></textarea>
    <small id="meta-description-help" class="field-help">Volitelné. Pokud pole nevyplníte, použije se automatický výtah z textu novinky.</small>
  </fieldset>

  <div class="button-row admin-fieldset-spaced">
    <button type="submit"<?= $formUnavailable ? ' disabled aria-describedby="form-error"' : '' ?>><?= $id !== null ? 'Uložit změny' : 'Přidat novinku' ?></button>
    <a href="news.php">Zrušit</a>
    <?php if ($publicPath !== ''): ?>
      <a href="<?= h($publicPath) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<?= newWindowLinkSrOnlySuffix() ?></a>
    <?php endif; ?>
    <?php if ($previewPath !== ''): ?>
      <a href="<?= h($previewPath) ?>" target="_blank" rel="noopener noreferrer">Náhled<?= newWindowLinkSrOnlySuffix() ?></a>
    <?php elseif ($id !== null && !$formUnavailable): ?>
      <small class="field-help field-help--flush">(Uložte pro aktivaci odkazu „Náhled")</small>
    <?php endif; ?>
  </div>
</form>

<script nonce="<?= cspNonce() ?>">
(function () {
    const titleInput = document.getElementById('title');
    const slugInput = document.getElementById('slug');
    let slugManual = <?= $item && !empty($item['slug']) ? 'true' : 'false' ?>;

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
})();
</script>

<?php if ($id !== null && !$formUnavailable): ?>
<?php if ($contentLockWarning === null) {
    adminRenderContentLockRefreshScript('news', $id);
} ?>
<?php endif; ?>

<?php adminFooter(); ?>
