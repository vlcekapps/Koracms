<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/content_reference_picker.php';
requireCapability('blog_taxonomies_manage', 'Přístup odepřen. Pro správu blogů nemáte potřebné oprávnění.');
requireModuleEnabled('blog');
require_once dirname(__DIR__) . '/lib/navigation_admin.php';
require_once dirname(__DIR__) . '/lib/blog_teams.php';
requireHttpMethods(['GET', 'HEAD', 'POST']);

$pdo = db_connect();
$success = '';
$error   = '';
$message = is_string($_GET['msg'] ?? null) ? trim($_GET['msg']) : '';
$deleteConfirmError = ($_GET['delete_error'] ?? '') === 'confirm_required';
$deleteErrorBlogId = inputInt('get', 'delete_error_id');
$fieldErrors = [];
$blogFormHasError = false;
$editingBlog = null;
$editConflict = false;
$fieldErrorMessages = [
    'name' => 'Doplňte krátký název blogu, například Novinky školy.',
    'slug' => 'Použijte jedinečný slug z malých písmen, číslic a pomlček, například novinky-skoly.',
];
$blogFormValues = [
    'name' => '',
    'slug' => '',
    'description' => '',
    'intro_content' => '',
    'meta_title' => '',
    'meta_description' => '',
    'rss_subtitle' => '',
    'feed_item_limit' => 20,
    'logo_alt_text' => '',
    'comments_default' => 1,
    'show_in_nav' => 1,
];

$ordering = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_scope']);
if ($ordering) {
    verifyCsrf();
    if ($_POST['order_scope'] !== 'blogs') {
        $error = 'Neplatný seznam blogů. Pořadí se nezměnilo.';
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    foreach (['name', 'slug', 'description', 'intro_content', 'meta_title', 'meta_description', 'rss_subtitle', 'logo_alt_text', 'feed_item_limit', 'update_id'] as $field) {
        if (isset($_POST[$field]) && !is_string($_POST[$field])) {
            http_response_code(400);
            exit('Neplatný formát údajů blogu. Nic se neuložilo.');
        }
    }
    $name      = trim($_POST['name'] ?? '');
    $slug      = slugify(trim($_POST['slug'] ?? ''));
    $desc      = trim($_POST['description'] ?? '');
    $introContent = trim($_POST['intro_content'] ?? '');
    $metaTitle = trim($_POST['meta_title'] ?? '');
    $metaDescription = trim($_POST['meta_description'] ?? '');
    $rssSubtitle = trim($_POST['rss_subtitle'] ?? '');
    $commentsDefault = isset($_POST['comments_default']) ? 1 : 0;
    $feedItemLimit = max(1, min(100, (int)($_POST['feed_item_limit'] ?? 20)));
    $showInNav = isset($_POST['show_in_nav']) ? 1 : 0;
    $updateId  = inputInt('post', 'update_id');
    $submittedBlogFormValues = [
        'name' => $name,
        'slug' => trim((string)($_POST['slug'] ?? '')),
        'description' => $desc,
        'intro_content' => $introContent,
        'meta_title' => $metaTitle,
        'meta_description' => $metaDescription,
        'rss_subtitle' => $rssSubtitle,
        'feed_item_limit' => $feedItemLimit,
        'logo_alt_text' => trim((string)($_POST['logo_alt_text'] ?? '')),
        'comments_default' => $commentsDefault,
        'show_in_nav' => $showInNav,
    ];

    $existingBlog = null;
    if ($updateId === null && (isset($_POST['update_id']) || isset($_POST['blog_review']))) {
        $error = 'Neplatný výběr blogu. Otevřete nastavení znovu.';
    }
    if ($updateId !== null) {
        $existingStmt = $pdo->prepare("SELECT * FROM cms_blogs WHERE id = ?");
        $existingStmt->execute([$updateId]);
        $existingBlog = $existingStmt->fetch() ?: null;
        if (!$existingBlog) {
            $error = 'Vybraný blog nebyl nalezen.';
        }
    }

    if ($error === '') {
        if ($name === '') {
            $error = 'Blog nejde uložit bez názvu. U pole Název blogu je konkrétní nápověda.';
            $fieldErrors[] = 'name';
        } elseif ($slug === '') {
            $error = 'Slug blogu není možné vytvořit. U pole Slug (URL) je konkrétní nápověda.';
            $fieldErrors[] = 'slug';
        } elseif (in_array($slug, reservedBlogSlugs(), true)) {
            $error = 'Slug blogu je vyhrazený pro systémovou stránku. U pole Slug (URL) je konkrétní nápověda.';
            $fieldErrors[] = 'slug';
        } elseif (is_dir(__DIR__ . '/../' . $slug) && ($updateId === null || getBlogBySlug($slug) === null || (int)getBlogBySlug($slug)['id'] !== $updateId)) {
            $error = 'Slug blogu koliduje s existujícím adresářem na serveru. U pole Slug (URL) je konkrétní nápověda.';
            $fieldErrors[] = 'slug';
        }
    }

    $oldLogo = (string)($existingBlog['logo_file'] ?? '');
    $logoFile = $oldLogo;
    $logoAltText = trim((string)($_POST['logo_alt_text'] ?? ($existingBlog['logo_alt_text'] ?? '')));
    $logoAltText = mb_substr($logoAltText, 0, 255);
    if ($error === '') {
        $logoUpload = uploadBlogLogo($_FILES['logo_file'] ?? []);
        if ($logoUpload['error'] !== '') {
            $error = $logoUpload['error'];
        } else {
            if ($logoUpload['uploaded']) {
                $logoFile = $logoUpload['filename'];
            } elseif (($_POST['logo_file_delete'] ?? '') === '1') {
                $logoFile = '';
            }
            if ($logoFile === '') {
                $logoAltText = '';
            }
        }
    }

    if ($error === '' && $updateId !== null) {
        try {
            $pdo->beginTransaction();
            $locked = $pdo->prepare('SELECT * FROM cms_blogs WHERE id = ? FOR UPDATE');
            $locked->execute([$updateId]);
            $current = $locked->fetch();
            if (!$current || !is_string($_POST['blog_review'] ?? null)
                || !hash_equals(blogSettingsReview($current), $_POST['blog_review'])) {
                $editConflict = true;
                throw new DomainException('Blog se mezitím změnil. Nic se neuložilo. Otevřete jeho aktuální nastavení.');
            }
            $oldSlug = (string)$current['slug'];
            $pdo->prepare("UPDATE cms_blogs SET name = ?, slug = ?, description = ?, intro_content = ?, logo_file = ?, logo_alt_text = ?, meta_title = ?, meta_description = ?, rss_subtitle = ?, comments_default = ?, feed_item_limit = ?, show_in_nav = ? WHERE id = ?")
                ->execute([$name, $slug, $desc, $introContent, $logoFile, $logoAltText, $metaTitle, $metaDescription, $rssSubtitle, $commentsDefault, $feedItemLimit, $showInNav, $updateId]);
            if ($oldSlug !== '' && $oldSlug !== $slug) {
                saveBlogSlugRedirect($pdo, $updateId, $oldSlug);
            }
            $pdo->commit();
            if ($oldLogo !== $logoFile) {
                deleteUnusedBlogLogo($pdo, $oldLogo);
            }
            clearBlogCache();
            $success = 'Blog upraven.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (!empty($logoUpload['uploaded'])) {
                deleteUnusedBlogLogo($pdo, $logoFile);
            }
            $error = $e instanceof DomainException ? $e->getMessage() : (str_contains($e->getMessage(), 'Duplicate')
                ? 'Slug blogu už používá jiný blog. U pole Slug (URL) je konkrétní nápověda.'
                : 'Blog se nepodařilo uložit. Zkontrolujte zadané hodnoty a zkuste to znovu.');
            $fieldErrors = str_contains($e->getMessage(), 'Duplicate') ? ['slug'] : [];
        }
    } elseif ($error === '') {
        $sortOrder = (int)$pdo->query("SELECT COALESCE(MAX(sort_order),0)+1 FROM cms_blogs")->fetchColumn();
        $creatorUserId = (int)(currentUserId() ?? 0);
        try {
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO cms_blogs (name, slug, description, intro_content, logo_file, logo_alt_text, meta_title, meta_description, rss_subtitle, comments_default, feed_item_limit, sort_order, show_in_nav, team_restricted, created_by_user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)")
                ->execute([$name, $slug, $desc, $introContent, $logoFile, $logoAltText, $metaTitle, $metaDescription, $rssSubtitle, $commentsDefault, $feedItemLimit, $sortOrder, $showInNav, $creatorUserId > 0 ? $creatorUserId : null]);
            $newBlogId = (int)$pdo->lastInsertId();
            if ($creatorUserId > 0 && $newBlogId > 0) {
                $pdo->prepare(
                    "INSERT INTO cms_blog_members (blog_id, user_id, member_role)
                     VALUES (?, ?, 'manager')
                     ON DUPLICATE KEY UPDATE member_role = VALUES(member_role)"
                )->execute([$newBlogId, $creatorUserId]);
            }
            $pdo->commit();
            clearBlogCache();
            $success = 'Blog vytvořen.';
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (!empty($logoUpload['uploaded']) && $logoFile !== '') {
                deleteUnusedBlogLogo($pdo, $logoFile);
            }
            $error = str_contains($e->getMessage(), 'Duplicate')
                ? 'Slug blogu už používá jiný blog. U pole Slug (URL) je konkrétní nápověda.'
                : 'Blog se nepodařilo uložit. Zkontrolujte zadané hodnoty a zkuste to znovu.';
            $fieldErrors = str_contains($e->getMessage(), 'Duplicate') ? ['slug'] : ['name', 'slug'];
        }
    }

    if ($error !== '' && ($updateId === null || $existingBlog)) {
        $blogFormValues = $submittedBlogFormValues;
        $blogFormHasError = true;
        $editingBlog = $existingBlog;
        if ($editingBlog) {
            $editConflict = $editConflict || !is_string($_POST['blog_review'] ?? null)
                || !hash_equals(blogSettingsReview($editingBlog), $_POST['blog_review']);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && ($_GET['deleted'] ?? '') === '1') {
    $success = 'Blog byl smazán.';
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $deleteConfirmError) {
    $error = 'Blog nejde smazat bez potvrzení kontroly dopadu. U pole Potvrzení smazání je konkrétní nápověda.';
}

$canSeeAccounts = currentUserHasCapability('users_manage');
$blogs = $pdo->query(
    "SELECT b.*,
            u.email AS creator_email, u.nickname AS creator_nickname,
            u.first_name AS creator_first_name, u.last_name AS creator_last_name,
            (SELECT COUNT(*) FROM cms_articles WHERE blog_id = b.id) AS article_count,
            (SELECT COUNT(*) FROM cms_categories WHERE blog_id = b.id) AS category_count,
            (SELECT COUNT(*) FROM cms_tags WHERE blog_id = b.id) AS tag_count,
            (SELECT COUNT(*) FROM cms_blog_series WHERE blog_id = b.id) AS series_count,
            (SELECT COUNT(*) FROM cms_blog_members WHERE blog_id = b.id) AS member_count
     FROM cms_blogs b
     LEFT JOIN cms_users u ON u.id = b.created_by_user_id AND u.role <> 'public'
     ORDER BY b.sort_order, b.name, b.id"
)->fetchAll();
$blogOrder = adminListOrder($pdo, 'blogs', $blogs, $ordering && $error === '' ? $_POST : []);
$blogs = $blogOrder['items'];
$defaultBlogId = (int)(getDefaultBlog()['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($_GET['edit']) && !$deleteConfirmError) {
    $editId = inputInt('get', 'edit');
    foreach ($blogs as $candidate) {
        if ((int)$candidate['id'] === $editId) {
            $editingBlog = $candidate;
            $blogFormValues = $candidate;
            break;
        }
    }
    if (!$editingBlog) {
        $error = 'Vybraný blog nebyl nalezen.';
    }
}

adminHeader('Správa blogů');
?>
<?php if ($message === 'no_blog'): ?>
  <p role="status"><strong>Nejdřív vytvořte blog.</strong> Kategorie, štítky i články se spravují až uvnitř existujícího blogu.</p>
<?php endif; ?>
<?php if ($success !== ''): ?><p class="success" role="status"><?= h($success) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p id="blog-form-error" class="error" role="alert" aria-atomic="true"><?= h($error) ?></p><?php endif; ?>

<p class="button-row button-row--start">
  <a href="blog.php"><span aria-hidden="true">←</span> Zpět na články</a>
</p>

<h2 id="blog-editor" tabindex="-1"><?= $editingBlog ? 'Upravit blog: ' . h((string)$editingBlog['name']) : 'Nový blog' ?></h2>
<form id="blog-editor-form" method="post" action="blogs.php" enctype="multipart/form-data" novalidate aria-labelledby="blog-editor"<?= $blogFormHasError ? ' aria-describedby="blog-form-error"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <?php if ($editingBlog): ?>
    <input type="hidden" name="update_id" value="<?= (int)$editingBlog['id'] ?>">
    <input type="hidden" name="blog_review" value="<?= $editConflict ? '' : h(blogSettingsReview($editingBlog)) ?>">
    <?php if ($editConflict): ?>
      <p>Rozepsané hodnoty si můžete zkopírovat. Před další úpravou <a href="blogs.php?edit=<?= (int)$editingBlog['id'] ?>#blog-editor">načtěte aktuální nastavení blogu</a>.</p>
    <?php endif; ?>
  <?php endif; ?>
  <fieldset class="blog-admin-fieldset">
    <legend>Základní údaje blogu</legend>
    <label for="name">Název blogu <span aria-hidden="true">*</span><span class="sr-only">(povinné)</span></label>
    <input type="text" id="name" name="name" required aria-required="true" maxlength="255"
           value="<?= h((string)$blogFormValues['name']) ?>"<?= adminFieldAttributes('name', $fieldErrors) ?>>
    <?php adminRenderFieldError('name', $fieldErrors, [], $fieldErrorMessages['name']); ?>

    <label for="slug">Slug (URL) <span aria-hidden="true">*</span><span class="sr-only">(povinné)</span></label>
    <input type="text" id="slug" name="slug" required aria-required="true" maxlength="100"
           pattern="[a-z0-9\-]+"
           value="<?= h((string)$blogFormValues['slug']) ?>"<?= adminFieldAttributes('slug', $fieldErrors, [], ['blog-slug-help']) ?>>
    <small id="blog-slug-help" class="field-help">Slug se použije jako adresa blogu, např. <code>/recepty/</code>. U nového blogu se předvyplní z názvu. Použijte malá písmena, číslice a pomlčky.</small>
    <?php adminRenderFieldError('slug', $fieldErrors, [], $fieldErrorMessages['slug']); ?>

    <label for="description">Popis</label>
    <textarea id="description" name="description" rows="2" aria-describedby="blog-description-help"><?= h((string)$blogFormValues['description']) ?></textarea>
    <small id="blog-description-help" class="field-help">Popis se zobrazí jako úvod blogu na veřejném webu.</small>
  </fieldset>

  <fieldset class="blog-admin-fieldset">
    <legend>Obsah a metadata blogu</legend>
    <label for="intro_content">Rozšířený úvod blogu</label>
    <textarea id="intro_content" name="intro_content" rows="5" aria-describedby="blog-intro-help"><?= h((string)$blogFormValues['intro_content']) ?></textarea>
    <small id="blog-intro-help" class="field-help">Volitelné. Delší text nebo HTML blok pod názvem a popisem blogu, vhodný třeba pro úvod, CTA nebo vysvětlení zaměření blogu. <?= adminHtmlSnippetSupportMarkup() ?></small>
    <?php renderAdminContentReferencePicker('intro_content'); ?>

    <label for="meta_title">Meta titulek</label>
    <input type="text" id="meta_title" name="meta_title" maxlength="160" aria-describedby="blog-meta-help"
           value="<?= h((string)$blogFormValues['meta_title']) ?>">

    <label for="meta_description">Meta popis</label>
    <textarea id="meta_description" name="meta_description" rows="2" aria-describedby="blog-meta-help"><?= h((string)$blogFormValues['meta_description']) ?></textarea>
    <small id="blog-meta-help" class="field-help">Volitelně. Když je nevyplníte, blog použije svůj název a popis.</small>

    <label for="rss_subtitle">Podtitulek RSS feedu</label>
    <input type="text" id="rss_subtitle" name="rss_subtitle" maxlength="255" aria-describedby="blog-feed-help"
           value="<?= h((string)$blogFormValues['rss_subtitle']) ?>">

    <label for="feed_item_limit">Počet článků v RSS feedu</label>
    <input type="number" id="feed_item_limit" class="blog-admin-control-auto" name="feed_item_limit" min="1" max="100" value="<?= (int)$blogFormValues['feed_item_limit'] ?>" aria-describedby="blog-feed-help">
    <small id="blog-feed-help" class="field-help">Použije se pro samostatný feed konkrétního blogu.</small>
  </fieldset>

  <fieldset class="blog-admin-fieldset blog-admin-fieldset--flush">
    <legend>Logo a zobrazení blogu</legend>
    <label for="logo_file">Logo blogu</label>
    <input type="file" id="logo_file" name="logo_file" accept="image/jpeg,image/png,image/gif,image/webp" aria-describedby="blog-logo-help">
    <small id="blog-logo-help" class="field-help">Volitelné. Logo se zobrazí nad popisem blogu na jeho veřejném indexu. Podporované jsou JPEG, PNG, GIF a WebP; pevný rozměr není nutný.</small>
    <?php if ($blogFormHasError): ?>
      <p class="field-help">Pokud chcete logo změnit, vyberte soubor nebo potvrďte odebrání znovu.</p>
    <?php endif; ?>
    <?php if (!empty($editingBlog['logo_file'])): ?>
      <label><input type="checkbox" name="logo_file_delete" value="1" data-autosave-confirmation> Odebrat aktuální logo</label>
    <?php endif; ?>

    <label for="logo_alt_text">Alternativní text loga</label>
    <input type="text" id="logo_alt_text" name="logo_alt_text" maxlength="255" aria-describedby="blog-logo-alt-help"
           value="<?= h((string)$blogFormValues['logo_alt_text']) ?>">
    <small id="blog-logo-alt-help" class="field-help">Volitelné. Pokud pole necháte prázdné, logo zůstane dekorativní a čtečky obrazovek ho přeskočí. Vyplňte ho jen tehdy, když logo nese smysluplnou informaci.</small>

    <div class="blog-admin-check-row">
      <label><input type="checkbox" name="comments_default" value="1"<?= (int)$blogFormValues['comments_default'] === 1 ? ' checked' : '' ?>> Ve výchozím stavu povolit komentáře u nových článků</label>
    </div>

    <div class="blog-admin-check-row">
      <label><input type="checkbox" name="show_in_nav" value="1"<?= (int)$blogFormValues['show_in_nav'] === 1 ? ' checked' : '' ?>> Zobrazit v navigaci webu</label>
    </div>
  </fieldset>
  <div class="button-row blog-admin-form-actions">
    <?php if (!$editConflict): ?>
      <button type="submit" class="btn"><?= $editingBlog ? 'Uložit změny blogu' : 'Vytvořit blog' ?></button>
    <?php endif; ?>
    <?php if ($editingBlog): ?><a href="blogs.php#blogs-order" class="btn">Zrušit úpravy</a><?php endif; ?>
  </div>
</form>

<h2 id="blogs-order" tabindex="-1">Přehled blogů</h2>
<?php if (count($blogs) > 1 || $ordering): ?>
  <p>Po uložení bude první blog výchozí. Vlastní pořadí v hlavní navigaci se nastavuje v Navigaci webu.</p>
  <?php adminListOrderForm('blogs', 'blogy', $blogOrder); ?>
<?php endif; ?>
<?php if (empty($blogs)): ?>
  <p>Zatím tu nejsou žádné blogy.</p>
<?php else: ?>
  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="blogs-table-caption">
  <table>
    <caption id="blogs-table-caption">Přehled blogů</caption>
    <thead>
      <tr>
        <th scope="col">Název</th>
        <th scope="col">Slug</th>
        <th scope="col">Články</th>
        <th scope="col">Tým</th>
        <th scope="col">Zakladatel</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody id="order-blogs-list">
    <?php foreach ($blogs as $blogIndex => $blog): ?>
      <?php
        $blogId = (int)$blog['id'];
        $blogDeleteConfirmField = 'confirm_blog_delete_' . $blogId;
        $blogDeleteConfirmId = 'confirm-blog-delete-' . $blogId;
        $blogDeleteReviewId = 'blog-delete-review-' . $blogId;
        $blogDeleteFieldErrorId = 'confirm-blog-delete-' . $blogId . '-error';
        $blogDeleteHasError = $deleteConfirmError && $deleteErrorBlogId === $blogId;
        $blogDeleteErrorFields = $blogDeleteHasError ? [$blogDeleteConfirmField] : [];
        $isLastBlog = count($blogs) === 1;
        ?>
      <tr data-sort-id="<?= $blogId ?>" tabindex="-1" class="blog-sort-row">
        <td>
          <strong><?= h((string)$blog['name']) ?></strong>
          <?php if (count($blogs) > 1): ?>
            <?php adminOrderButtons('order-blogs', (string)$blogId, (string)$blog['name'], $blogIndex, count($blogs)); ?>
          <?php endif; ?>
          <?php if ($blogId === $defaultBlogId): ?>
            <small class="field-help">(výchozí blog)</small>
          <?php endif; ?>
          <?php if (!(int)($blog['show_in_nav'] ?? 1)): ?>
            <small class="field-help">(mimo navigaci)</small>
          <?php endif; ?>
          <?php if ((string)($blog['description'] ?? '') !== ''): ?>
            <br><small class="field-help"><?= h((string)$blog['description']) ?></small>
          <?php endif; ?>
        </td>
        <td><code><?= h((string)$blog['slug']) ?></code></td>
        <td><?= (int)$blog['article_count'] ?></td>
        <td>
          <?= (int)($blog['member_count'] ?? 0) ?>
          <?php if ((int)($blog['member_count'] ?? 0) > 0): ?>
            <br><small class="field-help">Přiřazených autorů a správců</small>
          <?php elseif (!empty($blog['team_restricted'])): ?>
            <br><small class="field-help">Bez členů, zápis jen pro globální správce článků</small>
          <?php else: ?>
            <br><small class="field-help">Zápis pro všechny autory</small>
          <?php endif; ?>
        </td>
        <td>
          <?php if (!empty($blog['created_by_user_id'])): ?>
            <?php $blogCreatorLabel = blogTeamName([
                'id' => $blog['created_by_user_id'],
                'nickname' => $blog['creator_nickname'],
                'first_name' => $blog['creator_first_name'],
                'last_name' => $blog['creator_last_name'],
                'email' => $blog['creator_email'],
            ], $canSeeAccounts); ?>
            <?= h($blogCreatorLabel) ?>
            <?php if ($canSeeAccounts && !empty($blog['creator_email']) && (string)$blog['creator_email'] !== $blogCreatorLabel): ?>
              <br><small class="field-help"><?= h((string)$blog['creator_email']) ?></small>
            <?php endif; ?>
          <?php else: ?>
            <span class="field-help">Neevidován</span>
            <br><small class="field-help">Doplníte na stránce Tým blogu.</small>
          <?php endif; ?>
        </td>
        <td class="actions">
          <a href="<?= h(blogIndexPath($blog)) ?>" class="btn" target="_blank" rel="noopener noreferrer">Zobrazit na webu<?= newWindowLinkSrOnlySuffix() ?></a>
          <a href="<?= h(blogFeedPath($blog)) ?>" class="btn" target="_blank" rel="noopener noreferrer">RSS feed<?= newWindowLinkSrOnlySuffix() ?></a>
          <a href="blogs.php?edit=<?= $blogId ?>#blog-editor" class="btn blog-button--compact blog-edit-btn"
                  data-blog-id="<?= (int)$blog['id'] ?>"
                  data-blog-review="<?= h(blogSettingsReview($blog)) ?>"
                  data-blog-name="<?= h((string)$blog['name']) ?>"
                  data-blog-slug="<?= h((string)$blog['slug']) ?>"
                  data-blog-desc="<?= h((string)($blog['description'] ?? '')) ?>"
                  data-blog-intro-content="<?= h((string)($blog['intro_content'] ?? '')) ?>"
                  data-blog-meta-title="<?= h((string)($blog['meta_title'] ?? '')) ?>"
                  data-blog-meta-description="<?= h((string)($blog['meta_description'] ?? '')) ?>"
                  data-blog-rss-subtitle="<?= h((string)($blog['rss_subtitle'] ?? '')) ?>"
                  data-blog-comments-default="<?= (int)($blog['comments_default'] ?? 1) ?>"
                  data-blog-feed-item-limit="<?= (int)($blog['feed_item_limit'] ?? 20) ?>"
                  data-blog-nav="<?= (int)($blog['show_in_nav'] ?? 1) ?>"
                  data-blog-logo-alt="<?= h((string)($blog['logo_alt_text'] ?? '')) ?>"
                  data-blog-logo-url="<?= h(blogLogoUrl($blog)) ?>">Upravit<span class="sr-only"> blog <?= h((string)$blog['name']) ?></span></a>
          <a href="blog.php?blog=<?= $blogId ?>" class="btn">Články blogu</a>
          <a href="blog_series.php?blog_id=<?= $blogId ?>" class="btn">Série článků</a>
          <a href="blog_cats.php?blog_id=<?= $blogId ?>" class="btn">Kategorie blogu</a>
          <a href="blog_tags.php?blog_id=<?= $blogId ?>" class="btn">Štítky blogu</a>
          <a href="blog_pages.php?blog_id=<?= $blogId ?>" class="btn">Stránky a odkazy blogu</a>
          <a href="blog_members.php?blog_id=<?= $blogId ?>" class="btn">Tým blogu</a>
          <form action="blog_blog_delete.php" method="post" class="blog-inline-form admin-inline-form" novalidate<?= $blogDeleteHasError ? ' aria-describedby="blog-form-error"' : '' ?>>
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= $blogId ?>">
            <fieldset class="admin-inline-fieldset">
              <legend class="sr-only">Smazání blogu <?= h((string)$blog['name']) ?></legend>
              <p id="<?= h($blogDeleteReviewId) ?>" class="field-help field-help--flush">
                <?php if (!$isLastBlog): ?>
                  Smazání přesune <?= (int)$blog['article_count'] ?> článků, <?= (int)$blog['category_count'] ?> kategorií a <?= (int)$blog['tag_count'] ?> štítků do prvního zbývajícího blogu podle pořadí. <?= (int)$blog['series_count'] ?> sérií článků tohoto blogu bude odstraněno a <?= (int)$blog['member_count'] ?> přiřazení týmu skončí.
                <?php else: ?>
                  Toto je poslední blog. Smazání trvale odstraní <?= (int)$blog['article_count'] ?> článků, <?= (int)$blog['category_count'] ?> kategorií, <?= (int)$blog['tag_count'] ?> štítků a <?= (int)$blog['series_count'] ?> sérií článků; obsah nebude přesunut do koše a <?= (int)$blog['member_count'] ?> přiřazení týmu skončí.
                <?php endif; ?>
              </p>
              <label for="<?= h($blogDeleteConfirmId) ?>" class="admin-checkbox-label">
                <input
                  type="checkbox"
                  id="<?= h($blogDeleteConfirmId) ?>"
                  name="<?= h($blogDeleteConfirmField) ?>"
                  value="1"
                  required
                  aria-required="true"<?= adminFieldAttributes($blogDeleteConfirmField, $blogDeleteErrorFields, [], [$blogDeleteReviewId], $blogDeleteFieldErrorId) ?>>
                Potvrzuji smazání tohoto blogu a kontrolu dopadu na obsah.
              </label>
              <?php adminRenderFieldError($blogDeleteConfirmField, $blogDeleteErrorFields, [], 'Před smazáním blogu potvrďte, že jste zkontrolovali dopad na články, taxonomie, série a tým.', $blogDeleteFieldErrorId); ?>
            <?php if (!$isLastBlog): ?>
              <button type="submit" class="btn btn-danger"
                      data-confirm="<?= h('Smazat blog „' . (string)$blog['name'] . '“? Články, kategorie a štítky budou přesunuty do jiného blogu.') ?>">Smazat</button>
            <?php else: ?>
              <button type="submit" class="btn btn-danger"
                      data-confirm="POZOR: Toto je poslední blog! Smazáním nenávratně odstraníte VŠECHNY články (<?= (int)$blog['article_count'] ?>), kategorie i tagy. Opravdu chcete pokračovat?">Smazat</button>
            <?php endif; ?>
            </fieldset>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>

<div id="blog-overlay" class="blog-dialog-overlay" hidden></div>
<section id="blog-dialog" class="blog-dialog" role="dialog" aria-modal="true" aria-labelledby="blog-dialog-title" aria-describedby="blog-dialog-description" hidden>
  <div class="blog-dialog__header">
    <h2 id="blog-dialog-title" class="blog-dialog__title">Upravit blog</h2>
    <button type="button" id="blog-dialog-close" class="btn"><span aria-hidden="true">✕</span><span class="sr-only">Zavřít dialog</span></button>
  </div>
  <p id="blog-dialog-description" class="field-help blog-dialog__description">Upravte název, adresu, logo a viditelnost blogu v navigaci webu.</p>
  <form method="post" enctype="multipart/form-data" novalidate id="blog-dialog-form">
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="update_id" id="bd-id">
    <input type="hidden" name="blog_review" id="bd-review">

    <fieldset class="blog-admin-fieldset">
      <legend>Základní údaje blogu</legend>

      <label for="bd-name">Název blogu <span aria-hidden="true">*</span></label>
      <input type="text" id="bd-name" name="name" required aria-required="true" maxlength="255">

      <label for="bd-slug">Slug (URL) <span aria-hidden="true">*</span></label>
      <input type="text" id="bd-slug" name="slug" required aria-required="true" maxlength="100"
             pattern="[a-z0-9\-]+" aria-describedby="bd-slug-help">
      <small id="bd-slug-help" class="field-help">Slug se použije jako veřejná adresa blogu. Použijte malá písmena, číslice a pomlčky.</small>

      <label for="bd-desc">Popis</label>
      <textarea id="bd-desc" name="description" rows="2" aria-describedby="bd-description-help"></textarea>
      <small id="bd-description-help" class="field-help">Krátký úvod blogu zobrazený na jeho veřejném indexu.</small>
    </fieldset>

    <fieldset class="blog-admin-fieldset">
      <legend>Obsah a metadata blogu</legend>

      <label for="bd-intro-content">Rozšířený úvod blogu</label>
      <textarea id="bd-intro-content" name="intro_content" rows="5" aria-describedby="bd-intro-help"></textarea>
      <small id="bd-intro-help" class="field-help">Volitelné. Delší text nebo HTML blok pod názvem a popisem blogu. <?= adminHtmlSnippetSupportMarkup() ?></small>
      <?php renderAdminContentReferencePicker('bd-intro-content'); ?>

      <label for="bd-meta-title">Meta titulek</label>
      <input type="text" id="bd-meta-title" name="meta_title" maxlength="160" aria-describedby="bd-meta-help">

      <label for="bd-meta-description">Meta popis</label>
      <textarea id="bd-meta-description" name="meta_description" rows="2" aria-describedby="bd-meta-help"></textarea>
      <small id="bd-meta-help" class="field-help">Volitelné. Když pole necháte prázdná, blog použije svůj název a popis.</small>

      <label for="bd-rss-subtitle">Podtitulek RSS feedu</label>
      <input type="text" id="bd-rss-subtitle" name="rss_subtitle" maxlength="255" aria-describedby="bd-feed-help">

      <label for="bd-feed-item-limit">Počet článků v RSS feedu</label>
      <input type="number" id="bd-feed-item-limit" class="blog-admin-control-auto" name="feed_item_limit" min="1" max="100" aria-describedby="bd-feed-help">
      <small id="bd-feed-help" class="field-help">Použije se pro samostatný feed konkrétního blogu.</small>
    </fieldset>

    <fieldset class="blog-admin-fieldset blog-admin-fieldset--flush">
      <legend>Logo a zobrazení blogu</legend>

      <div id="bd-logo-current" class="blog-logo-current" hidden>
        <span class="field-help">Aktuální logo</span><br>
        <img id="bd-logo-preview" class="blog-logo-preview" src="" alt="">
      </div>

      <label for="bd-logo-file" class="blog-dialog-label-spaced">Logo blogu</label>
      <input type="file" id="bd-logo-file" name="logo_file" accept="image/jpeg,image/png,image/gif,image/webp" aria-describedby="bd-logo-help">
      <small id="bd-logo-help" class="field-help">Volitelné. Logo se zobrazí nad popisem blogu na jeho veřejném indexu.</small>

      <label for="bd-logo-alt-text" class="blog-dialog-label-spaced">Alternativní text loga</label>
      <input type="text" id="bd-logo-alt-text" name="logo_alt_text" maxlength="255" aria-describedby="bd-logo-alt-help">
      <small id="bd-logo-alt-help" class="field-help">Volitelné. Když pole necháte prázdné, logo zůstane dekorativní a čtečky ho přeskočí.</small>

      <div id="bd-logo-delete-wrap" class="blog-admin-check-row" hidden>
        <label><input type="checkbox" name="logo_file_delete" value="1" id="bd-logo-delete" data-autosave-confirmation> Odebrat aktuální logo</label>
      </div>

      <div class="blog-admin-check-row">
        <label><input type="checkbox" name="comments_default" value="1" id="bd-comments-default"> Ve výchozím stavu povolit komentáře u nových článků</label>
      </div>

      <div class="blog-admin-check-row">
        <label><input type="checkbox" name="show_in_nav" value="1" id="bd-nav"> Zobrazit v navigaci webu</label>
      </div>
    </fieldset>

    <div class="button-row blog-admin-form-actions--dialog">
      <button type="submit" class="btn">Uložit změny</button>
      <button type="button" id="blog-dialog-cancel" class="btn">Zrušit</button>
    </div>
  </form>
</section>

<script nonce="<?= cspNonce() ?>">
(function () {
    var overlay = document.getElementById('blog-overlay');
    var dialog = document.getElementById('blog-dialog');
    var closeBtn = document.getElementById('blog-dialog-close');
    var cancelBtn = document.getElementById('blog-dialog-cancel');
    var lastTrigger = null;
    var logoPreviewWrap = document.getElementById('bd-logo-current');
    var logoPreview = document.getElementById('bd-logo-preview');
    var logoDeleteWrap = document.getElementById('bd-logo-delete-wrap');
    var logoDelete = document.getElementById('bd-logo-delete');
    var logoFileInput = document.getElementById('bd-logo-file');
    var logoAltInput = document.getElementById('bd-logo-alt-text');
    var dialogTitle = document.getElementById('blog-dialog-title');

    function getDialogFocusableElements() {
        return Array.from(dialog.querySelectorAll('a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'))
            .filter(function (el) {
                return !el.hidden && el.offsetParent !== null;
            });
    }

    function openDialog(btn) {
        lastTrigger = btn;
        dialogTitle.textContent = 'Upravit blog: ' + (btn.dataset.blogName || 'Blog');
        document.getElementById('bd-id').value = btn.dataset.blogId;
        document.getElementById('bd-review').value = btn.dataset.blogReview;
        document.getElementById('bd-name').value = btn.dataset.blogName;
        document.getElementById('bd-slug').value = btn.dataset.blogSlug;
        document.getElementById('bd-desc').value = btn.dataset.blogDesc;
        document.getElementById('bd-intro-content').value = btn.dataset.blogIntroContent || '';
        document.getElementById('bd-meta-title').value = btn.dataset.blogMetaTitle || '';
        document.getElementById('bd-meta-description').value = btn.dataset.blogMetaDescription || '';
        document.getElementById('bd-rss-subtitle').value = btn.dataset.blogRssSubtitle || '';
        document.getElementById('bd-comments-default').checked = btn.dataset.blogCommentsDefault !== '0';
        document.getElementById('bd-feed-item-limit').value = btn.dataset.blogFeedItemLimit || '20';
        document.getElementById('bd-nav').checked = btn.dataset.blogNav === '1';
        logoDelete.checked = false;
        logoFileInput.value = '';
        logoAltInput.value = btn.dataset.blogLogoAlt || '';
        if (btn.dataset.blogLogoUrl) {
            logoPreview.src = btn.dataset.blogLogoUrl;
            logoPreview.alt = btn.dataset.blogLogoAlt || '';
            logoPreviewWrap.hidden = false;
            logoDeleteWrap.hidden = false;
        } else {
            logoPreview.src = '';
            logoPreview.alt = '';
            logoPreviewWrap.hidden = true;
            logoDeleteWrap.hidden = true;
        }
        document.body.classList.add('admin-modal-open');
        overlay.hidden = false;
        dialog.hidden = false;
        btn.setAttribute('aria-expanded', 'true');
        window.requestAnimationFrame(function () {
            document.getElementById('bd-name').focus();
        });
    }

    function closeDialog() {
        if (lastTrigger) {
            lastTrigger.setAttribute('aria-expanded', 'false');
        }
        document.body.classList.remove('admin-modal-open');
        overlay.hidden = true;
        dialog.hidden = true;
        if (lastTrigger) lastTrigger.focus();
    }

    document.querySelectorAll('.blog-edit-btn').forEach(function(btn) {
        btn.setAttribute('aria-haspopup', 'dialog');
        btn.setAttribute('aria-controls', 'blog-dialog');
        btn.setAttribute('aria-expanded', 'false');
        btn.addEventListener('click', function(event) {
            if (event.ctrlKey || event.shiftKey || event.altKey || event.metaKey || event.button) return;
            openDialog(this);
            event.preventDefault();
        });
    });
    closeBtn.addEventListener('click', closeDialog);
    cancelBtn.addEventListener('click', closeDialog);
    overlay.addEventListener('click', closeDialog);
    dialog.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') { e.preventDefault(); closeDialog(); }
        if (e.key === 'Tab') {
            var focusable = getDialogFocusableElements();
            if (focusable.length === 0) return;
            if (e.shiftKey && document.activeElement === focusable[0]) { e.preventDefault(); focusable[focusable.length-1].focus(); }
            else if (!e.shiftKey && document.activeElement === focusable[focusable.length-1]) { e.preventDefault(); focusable[0].focus(); }
        }
    });

    var nameInput = document.getElementById('name');
    var slugInput = document.getElementById('slug');
    var slugManuallyEdited = slugInput.value !== '' || !!document.querySelector('#blog-editor-form [name="update_id"]');
    slugInput.addEventListener('input', function () { slugManuallyEdited = true; });
    nameInput.addEventListener('input', function () {
        if (slugManuallyEdited) return;
        slugInput.value = this.value
            .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-|-$/g, '');
    });
})();
</script>

<script src="<?= h(BASE_URL . '/admin/assets/navigation.js?v=' . rawurlencode(KORA_VERSION)) ?>" nonce="<?= cspNonce() ?>"></script>
<?php adminFooter(); ?>
