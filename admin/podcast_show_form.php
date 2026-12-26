<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/content_reference_picker.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu podcastů nemáte potřebné oprávnění.');

$pdo = db_connect();
$id = inputInt('get', 'id');
$show = [
    'id' => null,
    'title' => '',
    'slug' => '',
    'description' => '',
    'author' => '',
    'subtitle' => '',
    'cover_image' => '',
    'language' => 'cs',
    'category' => '',
    'owner_name' => '',
    'owner_email' => '',
    'explicit_mode' => 'no',
    'show_type' => 'episodic',
    'feed_complete' => 0,
    'feed_episode_limit' => 100,
    'website_url' => '',
    'is_published' => 1,
    'status' => 'published',
];

if ($id !== null) {
    $stmt = $pdo->prepare("SELECT * FROM cms_podcast_shows WHERE id = ? AND deleted_at IS NULL");
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        header('Location: podcast_shows.php');
        exit;
    }
    $show = array_merge($show, $existing);
}

$show = hydratePodcastShowPresentation($show);
$formValues = adminEditorFormFlashTake('podcast_show', $id);
$show = array_replace($show, $formValues);
$backUrl = internalRedirectTarget((string)($_GET['redirect'] ?? ''), BASE_URL . '/admin/podcast_shows.php');
$categories = $pdo->query(
    "SELECT DISTINCT category FROM cms_podcast_shows WHERE category <> '' ORDER BY category"
)->fetchAll(\PDO::FETCH_COLUMN);
$useWysiwyg = getSetting('content_editor', 'html') === 'wysiwyg';
$err = trim((string)($_GET['err'] ?? ''));
$podcastShowWebsiteUrlErrorMessage = 'Web pořadu musí být platná http/https adresa. Lze zadat i doménu bez schématu; CMS ji uloží jako https://. Pokud web pořadu nechcete vyplnit, nechte pole prázdné.';
$podcastShowOwnerEmailErrorMessage = 'E-mail vlastníka feedu musí být úplná adresa ve tvaru jmeno@example.cz, nebo pole nechte prázdné.';
$formError = match ($err) {
    'required' => 'Podcastový pořad nejde uložit bez názvu. U pole Název pořadu je konkrétní nápověda.',
    'slug' => 'Slug podcastového pořadu není možné vytvořit. U pole Slug veřejné stránky je konkrétní nápověda.',
    'slug_taken' => 'Slug podcastového pořadu už používá jiný pořad. U pole Slug veřejné stránky je konkrétní nápověda.',
    'url' => $podcastShowWebsiteUrlErrorMessage,
    'owner_email' => $podcastShowOwnerEmailErrorMessage,
    'feed_limit' => 'Počet epizod v RSS feedu není použitelný. U pole Počet epizod v RSS feedu je konkrétní nápověda.',
    'cover' => 'Cover obrázek podcastu není použitelný. U pole Cover obrázek je konkrétní nápověda.',
    'save' => 'Pořad se nepodařilo uložit. Zkontrolujte aktuální údaje a případný nový obrázek vyberte znovu.',
    default => '',
};
$fieldErrorMap = [
    'required' => ['title'],
    'slug' => ['slug'],
    'slug_taken' => ['slug'],
    'url' => ['website_url'],
    'owner_email' => ['owner_email'],
    'feed_limit' => ['feed_episode_limit'],
    'cover' => ['cover_image'],
];
$fieldErrorMessages = [
    'title' => 'Doplňte název pořadu tak, jak se má zobrazit na webu a v podcastových aplikacích.',
    'slug' => 'Použijte jedinečný slug z malých písmen, číslic a pomlček, například rozhovory-o-obci.',
    'website_url' => $podcastShowWebsiteUrlErrorMessage,
    'owner_email' => $podcastShowOwnerEmailErrorMessage,
    'feed_episode_limit' => 'Zadejte celé číslo od 1 do 1000; běžně stačí počet posledních epizod, které chcete držet ve feedu.',
    'cover_image' => 'Nahrajte čtvercový JPG nebo PNG v rozmezí 1024×1024 až 3000×3000 px, nebo pole nechte beze změny.',
];
$coverHelpIds = (string)$show['cover_url'] !== ''
    ? 'podcast-show-cover-current podcast-show-cover-help'
    : 'podcast-show-cover-help';

adminHeader($id !== null ? 'Upravit podcast' : 'Nový podcast');
?>

<?php if ($formError !== ''): ?>
  <p role="alert" class="error" id="form-error" aria-atomic="true"><?= h($formError) ?></p>
<?php endif; ?>

<p class="admin-description admin-description--flush">
  Vyplňte základní údaje o podcastu. Pole označená <span aria-hidden="true">*</span><span class="sr-only">hvězdičkou</span> jsou povinná.
</p>

<p><a href="<?= h($backUrl) ?>"><span aria-hidden="true">&larr;</span> Zpět na přehled podcastů</a></p>

<form method="post" action="podcast_show_save.php" enctype="multipart/form-data" novalidate<?= $formError !== '' ? ' aria-describedby="form-error"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <input type="hidden" name="redirect" value="<?= h($backUrl) ?>">
  <?php if ($id !== null): ?>
    <input type="hidden" name="id" value="<?= (int)$id ?>">
  <?php endif; ?>

  <fieldset>
    <legend>Základní údaje podcastu</legend>

    <label for="title">Název pořadu <span aria-hidden="true">*</span><span class="sr-only">(povinné)</span></label>
    <input type="text" id="title" name="title" required aria-required="true" maxlength="255"
           <?= adminFieldAttributes('title', $err, $fieldErrorMap) ?>
           value="<?= h((string)$show['title']) ?>">
    <?php adminRenderFieldError('title', $err, $fieldErrorMap, $fieldErrorMessages['title']); ?>

    <label for="slug">Slug veřejné stránky <span aria-hidden="true">*</span></label>
    <input type="text" id="slug" name="slug" required aria-required="true" maxlength="100" pattern="[a-z0-9\-]+"
           <?= adminFieldAttributes('slug', $err, $fieldErrorMap, ['podcast-show-slug-help']) ?>
           value="<?= h((string)$show['slug']) ?>">
    <small id="podcast-show-slug-help" class="field-help">Adresa se vyplní automaticky, dokud ji neupravíte ručně. Použijte malá písmena, číslice a pomlčky.</small>
    <?php adminRenderFieldError('slug', $err, $fieldErrorMap, $fieldErrorMessages['slug']); ?>

    <label for="author">Autor / vydavatel</label>
    <input type="text" id="author" name="author" maxlength="255"
           value="<?= h((string)$show['author']) ?>">

    <label for="subtitle">Krátký podtitul pro katalogy</label>
    <input type="text" id="subtitle" name="subtitle" maxlength="255" aria-describedby="podcast-show-subtitle-help"
           value="<?= h((string)$show['subtitle']) ?>">
    <small id="podcast-show-subtitle-help" class="field-help">Volitelné. Hodí se pro Apple Podcasts a další aplikace jako krátké shrnutí pořadu.</small>

    <label for="language">Jazyk</label>
    <input type="text" id="language" name="language" maxlength="10" class="admin-input-compact"
           aria-describedby="podcast-show-language-help"
           value="<?= h((string)$show['language']) ?>">
    <small id="podcast-show-language-help" class="field-help">Použijte kód dle IETF, například <code>cs</code> nebo <code>en</code>.</small>

    <label for="category">Kategorie</label>
    <input type="text" id="category" name="category" maxlength="100" list="podcast-categories"
           value="<?= h((string)$show['category']) ?>">
    <datalist id="podcast-categories">
      <?php foreach ($categories as $category): ?>
        <option value="<?= h((string)$category) ?>">
      <?php endforeach; ?>
    </datalist>

    <label for="website_url">Web pořadu</label>
    <input type="url" id="website_url" name="website_url" maxlength="500"
           <?= adminFieldAttributes('website_url', $err, $fieldErrorMap, ['podcast-show-website-url-help']) ?>
           placeholder="https://example.com/podcast"
           value="<?= h((string)$show['website_url']) ?>">
    <small id="podcast-show-website-url-help" class="field-help">Volitelné. Zadejte http/https adresu nebo doménu bez schématu; CMS ji uloží jako https://.</small>
    <?php adminRenderFieldError('website_url', $err, $fieldErrorMap, $fieldErrorMessages['website_url']); ?>
  </fieldset>

  <fieldset>
    <legend>Feed a katalogy podcastů</legend>

    <div class="admin-form-grid admin-form-grid--start">
      <div class="admin-form-grid__cell">
        <label for="feed_episode_limit">Počet epizod v RSS feedu</label>
        <input type="number" id="feed_episode_limit" name="feed_episode_limit" min="1" max="1000"
               <?= adminFieldAttributes('feed_episode_limit', $err, $fieldErrorMap, ['podcast-show-feed-limit-help']) ?>
               value="<?= h($formValues['feed_episode_limit'] ?? (string)(int)$show['feed_episode_limit']) ?>">
        <small id="podcast-show-feed-limit-help" class="field-help">Běžné podcast hostingy omezují feed na poslední epizody. Zadejte počet od 1 do 1000.</small>
        <?php adminRenderFieldError('feed_episode_limit', $err, $fieldErrorMap, $fieldErrorMessages['feed_episode_limit']); ?>
      </div>

      <div class="admin-form-grid__cell">
        <label for="show_type">Typ pořadu</label>
        <select id="show_type" name="show_type" aria-describedby="podcast-show-type-help">
          <option value="episodic"<?= (string)$show['show_type'] === 'episodic' ? ' selected' : '' ?>>Epizodický</option>
          <option value="serial"<?= (string)$show['show_type'] === 'serial' ? ' selected' : '' ?>>Seriálový</option>
        </select>
        <small id="podcast-show-type-help" class="field-help">Apple Podcasts používá typ pořadu pro lepší řazení a zobrazování epizod.</small>
      </div>

      <div class="admin-form-grid__cell">
        <label for="explicit_mode">Explicitní obsah</label>
        <select id="explicit_mode" name="explicit_mode">
          <option value="no"<?= (string)$show['explicit_mode'] === 'no' ? ' selected' : '' ?>>Ne</option>
          <option value="clean"<?= (string)$show['explicit_mode'] === 'clean' ? ' selected' : '' ?>>Clean</option>
          <option value="yes"<?= (string)$show['explicit_mode'] === 'yes' ? ' selected' : '' ?>>Ano</option>
        </select>
      </div>
    </div>

    <div class="admin-form-grid admin-form-grid--start">
      <div class="admin-form-grid__cell admin-form-grid__cell--wide">
        <label for="owner_name">Vlastník feedu</label>
        <input type="text" id="owner_name" name="owner_name" maxlength="255"
               value="<?= h((string)$show['owner_name']) ?>">
      </div>

      <div class="admin-form-grid__cell admin-form-grid__cell--wide">
        <label for="owner_email">E-mail vlastníka feedu</label>
        <input type="email" id="owner_email" name="owner_email" maxlength="255"
               <?= adminFieldAttributes('owner_email', $err, $fieldErrorMap, ['podcast-show-owner-email-help']) ?>
               value="<?= h((string)$show['owner_email']) ?>">
        <small id="podcast-show-owner-email-help" class="field-help">Používá se v RSS feedu jako kontakt pro podcast katalogy.</small>
        <?php adminRenderFieldError('owner_email', $err, $fieldErrorMap, $fieldErrorMessages['owner_email']); ?>
      </div>
    </div>

    <div class="admin-field-row">
      <label for="feed_complete" class="admin-checkbox-label">
        <input type="checkbox" id="feed_complete" name="feed_complete" value="1"<?= !empty($show['feed_complete']) ? ' checked' : '' ?>>
        Označit feed jako dokončený
      </label>
    </div>

    <div class="admin-field-row">
      <label for="is_published" class="admin-checkbox-label">
        <input type="checkbox" id="is_published" name="is_published" value="1"<?= !empty($show['is_published']) ? ' checked' : '' ?>>
        Zobrazit pořad veřejně na webu
      </label>
    </div>
    <small class="field-help">Když volbu vypnete, pořad zůstane v administraci, ale nebude veřejně dostupný ani se neobjeví ve vyhledávání, sitemapě a indexu podcastů.</small>

    <?php if ((string)$show['status'] === 'pending'): ?>
      <p class="field-help admin-preview-block">Tento pořad aktuálně čeká na schválení.</p>
    <?php endif; ?>
  </fieldset>

  <fieldset>
    <legend>Popis a titulní obrázek</legend>

    <label for="description">Popis pořadu</label>
    <?php if ($useWysiwyg): ?>
      <div id="description_editor" class="quill-editor admin-rich-editor-md"></div>
      <textarea id="description" name="description" rows="8" class="visually-hidden" aria-describedby="podcast-show-description-help"><?= h((string)$show['description']) ?></textarea>
      <small id="podcast-show-description-help" class="field-help">HTML textarea je přístupnější varianta; WYSIWYG je jen volitelný vizuální režim.</small>
    <?php else: ?>
      <textarea id="description" name="description" rows="8" aria-describedby="podcast-show-description-help"><?= h((string)$show['description']) ?></textarea>
      <small id="podcast-show-description-help" class="field-help"><?= adminHtmlSnippetSupportMarkup() ?></small>
      <?php renderAdminContentReferencePicker('description'); ?>
    <?php endif; ?>

    <label for="cover_image">Cover obrázek</label>
    <?php if ((string)$show['cover_url'] !== ''): ?>
      <div class="admin-preview-block">
        <img src="<?= h((string)$show['cover_url']) ?>" alt="Náhled obalu podcastu" class="admin-image-preview admin-image-preview--podcast">
      </div>
      <small id="podcast-show-cover-current" class="field-help">Aktuální titulní obrázek je nahraný. Nahrajte nový, pokud ho chcete nahradit.</small>
    <?php endif; ?>
    <input type="file" id="cover_image" name="cover_image" accept=".jpg,.jpeg,.png,image/jpeg,image/png"
           <?= adminFieldAttributes('cover_image', $err, $fieldErrorMap, array_filter(explode(' ', $coverHelpIds))) ?>>
    <small id="podcast-show-cover-help" class="field-help">Volitelné, ale doporučené. Pro podcastové aplikace a Apple Podcasts nahrajte čtvercový JPG nebo PNG v rozmezí 1024×1024 až 3000×3000 px.</small>
    <?php adminRenderFieldError('cover_image', $err, $fieldErrorMap, $fieldErrorMessages['cover_image']); ?>
    <?php if ((string)$show['cover_image'] !== ''): ?>
      <div class="admin-field-row">
        <label for="confirm_cover_image_delete" class="admin-checkbox-label">
          <input type="checkbox" id="confirm_cover_image_delete" name="confirm_cover_image_delete" value="1">
          Odebrat stávající cover obrázek
        </label>
      </div>
    <?php endif; ?>
  </fieldset>

  <fieldset class="admin-fieldset-card admin-action-row">
    <legend>Stav publikace</legend>
    <?php $needsReview = !currentUserHasCapability('content_approve_shared') && ($show['status'] ?? '') === 'published'; ?>
    <?php if ($needsReview && $id !== null): ?>
      <p id="podcast-review-help">Po uložení nebude pořad ani jeho epizody na webu ani v RSS až do nového schválení.</p>
    <?php endif; ?>
    <label for="article_status">Stav</label>
    <select id="article_status" name="article_status"<?= $needsReview && $id !== null ? ' aria-describedby="podcast-review-help"' : '' ?>>
      <option value="draft"<?= ($show['status'] ?? '') === 'draft' ? ' selected' : '' ?>>Koncept</option>
      <?php if (currentUserHasCapability('content_approve_shared')): ?>
        <option value="published"<?= ($show['status'] ?? 'published') === 'published' ? ' selected' : '' ?>>Publikováno</option>
      <?php endif; ?>
      <option value="pending"<?= $needsReview || ($show['status'] ?? '') === 'pending' ? ' selected' : '' ?>>Čeká na schválení</option>
    </select>
  </fieldset>

  <div class="button-row admin-fieldset-spaced">
    <button type="submit" class="btn"><?= $id !== null ? 'Uložit změny' : 'Vytvořit podcast' ?></button>
    <a href="<?= h($backUrl) ?>">Zrušit</a>
    <?php if ($id !== null && (string)$show['slug'] !== ''): ?>
      <?php if (!empty($show['is_public'])): ?>
        <a href="<?= h((string)$show['public_path']) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<?= newWindowLinkSrOnlySuffix() ?></a>
      <?php endif; ?>
      <a href="<?= h(BASE_URL . '/podcast/feed.php?slug=' . rawurlencode((string)$show['slug'])) ?>" target="_blank" rel="noopener noreferrer">RSS feed<?= newWindowLinkSrOnlySuffix() ?></a>
      <a href="<?= h(BASE_URL . '/admin/podcast_people.php?show_id=' . (int)$show['id']) ?>">Spravovat tvůrce pořadu</a>
      <a href="<?= h(BASE_URL . '/admin/podcast_platforms.php?show_id=' . (int)$show['id']) ?>">Spravovat platformy</a>
      <a href="<?= h(BASE_URL . '/admin/revisions.php?type=podcast_show&id=' . (int)$show['id']) ?>">Historie změn</a>
    <?php endif; ?>
  </div>
</form>

<script nonce="<?= cspNonce() ?>">
(function () {
    const titleInput = document.getElementById('title');
    const slugInput = document.getElementById('slug');
    let slugManual = <?= !empty($show['slug']) ? 'true' : 'false' ?>;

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

<?php if ($useWysiwyg): ?>
  <link href="https://cdn.jsdelivr.net/npm/quill@2/dist/quill.snow.css" rel="stylesheet">
  <script nonce="<?= cspNonce() ?>" src="https://cdn.jsdelivr.net/npm/quill@2/dist/quill.js"></script>
  <script nonce="<?= cspNonce() ?>">
  (() => {
    const descriptionField = document.getElementById('description');
    const host = document.getElementById('description_editor');
    if (!descriptionField || !host || typeof Quill === 'undefined') {
      return;
    }

    const quill = new Quill(host, {
      theme: 'snow',
      modules: {
        toolbar: [
          [{ header: [1, 2, 3, false] }],
          ['bold', 'italic', 'underline', 'link'],
          [{ list: 'ordered' }, { list: 'bullet' }],
          ['blockquote', 'code-block'],
          ['clean']
        ]
      }
    });

    quill.root.innerHTML = descriptionField.value;
    quill.on('text-change', () => {
      descriptionField.value = quill.root.innerHTML;
    });
  })();
  </script>
<?php endif; ?>

<?php adminFooter(); ?>
