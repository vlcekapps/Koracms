<?php
/**
 * WordPress importér – importuje z WordPress XML exportu (WXR formát).
 * WordPress admin → Nástroje → Export → Veškerý obsah → Stáhnout soubor exportu.
 */
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/../lib/wp_import.php';
requireCapability('import_export_manage', 'Přístup odepřen. Pro import z WordPressu nemáte potřebné oprávnění.');

$pdo = db_connect();
$log = $_SESSION['import_log'] ?? null;
unset($_SESSION['import_log']);
$wpImportFieldErrors = $_SESSION['wp_import_field_errors'] ?? [];
unset($_SESSION['wp_import_field_errors']);
if (!is_array($wpImportFieldErrors)) {
    $wpImportFieldErrors = [];
}
$wpImportFieldErrors = array_filter(array_map('strval', $wpImportFieldErrors));
$wpImportFieldErrorNames = array_keys($wpImportFieldErrors);
$wpWxrRequiredErrorMessage = 'Vyberte WordPress XML export ve formátu WXR (.xml), stažený z administrace WordPressu přes Nástroje → Export → Veškerý obsah.';
$wpWxrInvalidErrorMessage = 'WordPress XML export se nepodařilo načíst. Nahrajte platný WXR/XML soubor exportovaný z WordPressu; prázdný nebo poškozený soubor import nepřijme.';
$wpImportConfirmErrorMessage = 'Před importem potvrďte, že jste zkontroloval(a) náhled obsahu, vybraný blog a rozsah importovaných kategorií.';
$wpImportConfirmFields = [];
$preview = null;
$previewToken = '';
$wpImportSelectedCats = null;
$wpImportUncategorizedChecked = false;
$wpImportPagesChecked = true;
$wpImportSiteInfoChecked = true;
$wpImportTargetBlogId = 0;

// ── Krok 2: Samotný import ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_import'])) {
    verifyCsrf();
    $previewToken = is_string($_POST['wxr_preview'] ?? null) ? $_POST['wxr_preview'] : '';
    if (isset($_POST['cancel_import'])) {
        if ($previewToken !== '' && hash_equals($_SESSION['wp_import_preview']['token'] ?? '', $previewToken)) {
            wpImportForgetPreview();
        }
        header('Location: wp_import.php');
        exit;
    }

    set_time_limit(600);
    $wpImportConfirmed = isset($_POST['confirm_wp_import'])
        && $_POST['confirm_wp_import'] === '1';
    $data = wpImportReadPreview($previewToken);
    if ($data === null) {
        $_SESSION['import_log'] = ['<span aria-hidden="true">✗</span> Náhled už není platný. Nahrajte export znovu. Nic se neimportovalo.'];
        header('Location: wp_import.php');
        exit;
    }

    $target = $_POST['target_blog_id'] ?? null;
    $selectedCats = array_values(array_filter((array)($_POST['import_cats'] ?? []), 'is_string'));
    if (!is_string($target) || (string)(int)$target !== $target || (int)$target < 0
        || array_diff($selectedCats, array_keys($data['categories'])) !== []) {
        $_SESSION['import_log'] = ['<span aria-hidden="true">✗</span> Neplatný výběr blogu nebo kategorií. Nahrajte export znovu. Nic se neimportovalo.'];
        header('Location: wp_import.php');
        exit;
    }
    $targetBlogId = (int)$target;
    if (!$wpImportConfirmed) {
        $log = ['<span aria-hidden="true">✗</span> ' . h($wpImportConfirmErrorMessage)];
        $wpImportConfirmFields = ['confirm_wp_import'];
        $preview = $data;
        $wpImportSelectedCats = $selectedCats;
        $wpImportUncategorizedChecked = isset($_POST['import_uncategorized']);
        $wpImportPagesChecked = isset($_POST['import_pages']);
        $wpImportSiteInfoChecked = isset($_POST['import_site_info']);
        $wpImportTargetBlogId = $targetBlogId;
    } else {
        $importUncategorized = isset($_POST['import_uncategorized']);
        $importPages = isset($_POST['import_pages']);
        $importSiteInfo = isset($_POST['import_site_info']);

        $failure = 'Import se nezdařil. Žádné změny nebyly uloženy. Zkontrolujte export a zkuste to znovu.';
        try {
            $pdo->beginTransaction();
            if ($targetBlogId > 0) {
                $targetQuery = $pdo->prepare("SELECT id FROM cms_blogs WHERE id = ? FOR UPDATE");
                $targetQuery->execute([$targetBlogId]);
                if (!$targetQuery->fetchColumn()) {
                    $failure = 'Vybraný blog již neexistuje. Nic se neimportovalo. Nahrajte export znovu a vyberte jiný blog.';
                    throw new RuntimeException($failure);
                }
                $blogId = $targetBlogId;
            } else {
                $creatorUserId = (int)currentUserId();
                if (trim($data['title']) === '' || $creatorUserId <= 0) {
                    $failure = 'Nový blog nelze založit bez názvu a správce. Zkontrolujte název webu v exportu a přihlášení.';
                    throw new RuntimeException($failure);
                }
                $blogSlug = wpImportBlogSlug($pdo, $data['title']);
                $pdo->prepare("INSERT INTO cms_blogs (name, slug, description, sort_order, team_restricted, created_by_user_id) VALUES (?, ?, ?, ?, 1, ?)")
                    ->execute([
                        $data['title'],
                        $blogSlug,
                        $data['description'] ?? '',
                        (int)$pdo->query("SELECT COALESCE(MAX(sort_order),0)+1 FROM cms_blogs")->fetchColumn(),
                        $creatorUserId,
                    ]);
                $blogId = (int)$pdo->lastInsertId();
                $pdo->prepare("INSERT INTO cms_blog_members (blog_id, user_id, member_role) VALUES (?, ?, 'manager')")
                    ->execute([$blogId, $creatorUserId]);
            }

            $log = [];
            $log[] = '<span aria-hidden="true">✓</span> WXR načten: ' . h($data['title']);

            // Název a popis blogu
            if ($targetBlogId > 0 && $importSiteInfo && trim($data['title']) !== '') {
                $pdo->prepare("UPDATE cms_blogs SET name = ?, description = ? WHERE id = ?")
                    ->execute([$data['title'], $data['description'] ?? '', $blogId]);
                $log[] = '<span aria-hidden="true">✓</span> Blog: ' . h($data['title']) . " (id={$blogId})";
            }

            // Kategorie
            $catMap = [];
            $insertedCats = 0;
            foreach ($data['categories'] as $slug => $name) {
                if (!in_array((string)$slug, $selectedCats, true)) {
                    continue;
                }
                $ex = $pdo->prepare("SELECT id FROM cms_categories WHERE name = ? AND blog_id = ?");
                $ex->execute([$name, $blogId]);
                if ($eid = $ex->fetchColumn()) {
                    $catMap[$slug] = (int)$eid;
                } else {
                    $categorySlug = uniqueBlogCategorySlug($pdo, (string)$name, $blogId);
                    $pdo->prepare("INSERT INTO cms_categories (name, slug, blog_id) VALUES (?, ?, ?)")->execute([$name, $categorySlug, $blogId]);
                    $catMap[$slug] = (int)$pdo->lastInsertId();
                    $insertedCats++;
                }
            }
            $log[] = "<span aria-hidden=\"true\">✓</span> Kategorie: {$insertedCats} nových";

            // Tagy
            $tagMap = [];
            $insertedTags = 0;
            foreach ($data['tags'] as $slug => $name) {
                $cmsSlug = slugify($name) ?: $slug;
                $ex = $pdo->prepare("SELECT id FROM cms_tags WHERE slug = ? AND blog_id = ?");
                $ex->execute([$cmsSlug, $blogId]);
                if ($eid = $ex->fetchColumn()) {
                    $tagMap[$slug] = (int)$eid;
                } else {
                    $pdo->prepare("INSERT INTO cms_tags (name, slug, blog_id) VALUES (?, ?, ?)")->execute([$name, $cmsSlug, $blogId]);
                    $tagMap[$slug] = (int)$pdo->lastInsertId();
                    $insertedTags++;
                }
            }
            $log[] = "<span aria-hidden=\"true\">✓</span> Tagy: {$insertedTags} nových";

            // Články
            $insertedArticles = 0;
            $skippedArticles = 0;
            $insertedComments = 0;
            foreach ($data['posts'] as $post) {
                // Filtr: článek musí patřit do vybrané kategorie, nebo být nekategorizovaný (pokud zapnuto)
                $postCats = $post['categories'];
                $matchesCat = array_intersect($postCats, $selectedCats) !== [];
                $isUncategorized = empty($postCats);

                if (!$matchesCat && !($isUncategorized && $importUncategorized)) {
                    $skippedArticles++;
                    continue;
                }

                $title = $post['title'];
                $dup = $pdo->prepare("SELECT id FROM cms_articles WHERE blog_id = ? AND title = ? AND DATE(created_at) = DATE(?)");
                $dup->execute([$blogId, $title, $post['date']]);
                if ($dup->fetchColumn()) {
                    $skippedArticles++;
                    continue;
                }

                $content = $post['content'];
                $excerpt = $post['excerpt'];
                if (str_contains($content, '<!--more-->')) {
                    $parts = explode('<!--more-->', $content, 2);
                    if ($excerpt === '') {
                        $excerpt = trim(strip_tags($parts[0]));
                    }
                    $content = trim($parts[1]);
                }
                $content = preg_replace('/<!-- \/?wp:[a-z\/\-]+[^>]*-->/', '', $content);
                $content = trim($content);

                $slug = uniqueArticleSlug($pdo, articleSlug($post['slug'] !== '' ? $post['slug'] : $title), null, $blogId);
                $status = $post['status'] === 'publish' ? 'published' : 'pending';

                $pdo->prepare("INSERT INTO cms_articles (title, slug, perex, content, comments_enabled, blog_id, status, created_at) VALUES (?,?,?,?,?,?,?,?)")
                    ->execute([$title, $slug, mb_substr($excerpt, 0, 500), $content, $post['comment_status'] === 'open' ? 1 : 0, $blogId, $status, $post['date']]);
                $articleId = (int)$pdo->lastInsertId();
                $insertedArticles++;

                foreach ($postCats as $catSlug) {
                    if (isset($catMap[$catSlug])) {
                        $pdo->prepare("UPDATE cms_articles SET category_id = ? WHERE id = ? AND (category_id IS NULL OR category_id = 0)")
                            ->execute([$catMap[$catSlug], $articleId]);
                    }
                }
                $articleTags = array_intersect_key($tagMap, array_flip($post['tags']));
                foreach (array_unique($articleTags) as $tagId) {
                    $pdo->prepare("INSERT INTO cms_article_tags (article_id, tag_id) VALUES (?,?)")->execute([$articleId, $tagId]);
                }
                foreach ($post['comments'] as $cm) {
                    $commentStatus = $cm['approved'] === 1 ? 'approved' : 'pending';
                    $pdo->prepare("INSERT INTO cms_comments (article_id, author_name, author_email, content, status, is_approved, created_at)
                                   VALUES (?,?,?,?,?,?,?)")
                        ->execute([$articleId, $cm['author'], $cm['email'], $cm['content'], $commentStatus, $cm['approved'], $cm['date']]);
                    $insertedComments++;
                }
            }
            $log[] = "<span aria-hidden=\"true\">✓</span> Články: {$insertedArticles} importováno, {$skippedArticles} přeskočeno (filtr/duplikát)";
            $log[] = "<span aria-hidden=\"true\">✓</span> Komentáře: {$insertedComments} importováno";

            // Stránky
            $insertedPages = 0;
            if ($importPages) {
                foreach ($data['pages'] as $page) {
                    $dup = $pdo->prepare("SELECT id FROM cms_pages WHERE blog_id IS NULL AND title = ?");
                    $dup->execute([$page['title']]);
                    if ($dup->fetchColumn()) {
                        continue;
                    }
                    $content = preg_replace('/<!-- \/?wp:[a-z\/\-]+[^>]*-->/', '', $page['content']);
                    $slug = uniquePageSlug($pdo, pageSlug($page['slug'] !== '' ? $page['slug'] : $page['title']), null, null);
                    $pageStatus = $page['status'] === 'publish' ? 'published' : $page['status'];
                    $pdo->prepare("INSERT INTO cms_pages (title, slug, content, status, is_published, show_in_nav, nav_order, created_at) VALUES (?,?,?,?,?,1,?,?)")
                        ->execute([$page['title'], $slug, trim($content), $pageStatus, $pageStatus === 'published' ? 1 : 0, $page['menu_order'], $page['date']]);
                    $insertedPages++;
                }
            }
            $log[] = "<span aria-hidden=\"true\">✓</span> Stránky: {$insertedPages} importováno";
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            koraLog('warning', 'WordPress import failed', ['code' => $e->getCode(), 'target_blog_id' => $targetBlogId]);
            $_SESSION['import_log'] = ['<span aria-hidden="true">✗</span> ' . h($failure)];
            wpImportForgetPreview();
            header('Location: wp_import.php');
            exit;
        }

        wpImportForgetPreview();
        logAction('wp_import', 'wxr, blog=' . $blogId . ', articles=' . $insertedArticles);

        $_SESSION['import_log'] = $log;
        header('Location: wp_import.php');
        exit;
    }
}

// ── Krok 1: Náhled po uploadu ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['do_import'])) {
    verifyCsrf();
    /** @var array<string,mixed> $wxrFile */
    $wxrFile = is_array($_FILES['wxr_file'] ?? null) ? $_FILES['wxr_file'] : [];
    $upload = koraInspectUploadedFile($wxrFile, [
        'no_file_error' => $wpWxrRequiredErrorMessage,
        'invalid_upload_error' => $wpWxrInvalidErrorMessage,
        'empty_file_error' => $wpWxrInvalidErrorMessage,
    ]);
    if (!empty($upload['ok'])) {
        $tmpDir = wpImportPreviewDirectory();
        $cachedFilename = 'kora_wp_import_' . bin2hex(random_bytes(16)) . '.xml';
        $storedUpload = koraStoreInspectedUpload($upload, $tmpDir, $cachedFilename, [
            'move_error' => 'Dočasný soubor importu se nepodařilo uložit.',
        ]);
        if (empty($storedUpload['ok'])) {
            $_SESSION['import_log'] = ['<span aria-hidden="true">✗</span> ' . h((string)($storedUpload['error'] ?? 'Dočasný soubor importu se nepodařilo uložit.'))];
            header('Location: wp_import.php');
            exit;
        }
        $preview = wpImportCreatePreview($cachedFilename);
        $previewToken = $_SESSION['wp_import_preview']['token'] ?? '';
        if ($preview === null) {
            $wpImportFieldErrors['wxr_file'] = $wpWxrInvalidErrorMessage;
            $wpImportFieldErrorNames = array_keys($wpImportFieldErrors);
            $log = ['<span aria-hidden="true">✗</span> ' . h($wpWxrInvalidErrorMessage)];
        }
    } else {
        $uploadErrorMessage = (string)($upload['error'] ?? $wpWxrInvalidErrorMessage);
        $_SESSION['import_log'] = ['<span aria-hidden="true">✗</span> ' . h($uploadErrorMessage)];
        $_SESSION['wp_import_field_errors'] = ['wxr_file' => $uploadErrorMessage];
        header('Location: wp_import.php');
        exit;
    }
}

adminHeader('Import z WordPressu');
?>

<?php if ($log !== null): ?>
  <?php
    $wpImportLogHasError = false;
    $wpImportLogHasWarning = false;
    foreach ((array)$log as $line) {
        $wpImportLogHasError = $wpImportLogHasError || str_contains((string)$line, '✗');
        $wpImportLogHasWarning = $wpImportLogHasWarning || str_contains((string)$line, '⚠');
    }
    $wpImportPanelClass = $wpImportLogHasError ? 'admin-panel--danger' : ($wpImportLogHasWarning ? 'admin-panel--warning' : 'admin-panel--success');
    $wpImportHeadingIcon = $wpImportLogHasError ? '✗' : ($wpImportLogHasWarning ? '⚠' : '✓');
    $wpImportHeadingText = $wpImportLogHasError ? 'Import se nepodařilo připravit' : ($wpImportLogHasWarning ? 'Import vyžaduje pozornost' : 'Import dokončen');
    ?>
  <section class="admin-panel <?= h($wpImportPanelClass) ?>" aria-labelledby="import-result-heading"<?= $wpImportLogHasError ? ' role="alert"' : ' role="status"' ?>>
    <h2 id="import-result-heading" class="admin-panel__heading"><span aria-hidden="true"><?= h($wpImportHeadingIcon) ?></span> <?= h($wpImportHeadingText) ?></h2>
    <ul class="admin-panel__list">
      <?php foreach ($log as $line): ?>
        <li><?= $line ?></li>
      <?php endforeach; ?>
    </ul>
    <p class="admin-panel__footer"><a href="blog.php">Články</a> · <a href="pages.php">Stránky</a> · <a href="index.php">Dashboard</a></p>
  </section>
<?php endif; ?>

<?php if ($preview !== null): ?>
  <?php
    // Spočítáme články per kategorie
    $catCounts = [];
    $uncatCount = 0;
    foreach ($preview['posts'] as $p) {
        if (empty($p['categories'])) {
            $uncatCount++;
            continue;
        }
        foreach ($p['categories'] as $cs) {
            $catCounts[$cs] = ($catCounts[$cs] ?? 0) + 1;
        }
    }
    ?>
  <section class="admin-panel admin-panel--warning" aria-labelledby="preview-heading">
    <h2 id="preview-heading" class="admin-panel__heading">Náhled obsahu k importu</h2>
    <p>
      <strong>Web:</strong> <?= h($preview['title']) ?> ·
      <strong>Články:</strong> <?= count($preview['posts']) ?> ·
      <strong>Stránky:</strong> <?= count($preview['pages']) ?> ·
      <strong>Kategorie:</strong> <?= count($preview['categories']) ?> ·
      <strong>Tagy:</strong> <?= count($preview['tags']) ?>
    </p>

    <form method="post" novalidate>
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="do_import" value="1">
      <input type="hidden" name="wxr_preview" value="<?= h($previewToken) ?>">

      <fieldset>
        <legend>Vyberte kategorie k importu</legend>
        <p>Zaškrtněte kategorie, jejichž články chcete importovat. Články ze spamových kategorií můžete nechat odškrtnuté.</p>

        <?php foreach ($preview['categories'] as $slug => $name): ?>
          <div class="admin-check-row">
            <label>
              <input type="checkbox" name="import_cats[]" value="<?= h((string)$slug) ?>"<?= $wpImportSelectedCats === null || in_array((string)$slug, $wpImportSelectedCats, true) ? ' checked' : '' ?>>
              <?= h($name) ?>
              <small class="admin-inline-meta">(<?= $catCounts[$slug] ?? 0 ?> článků)</small>
            </label>
          </div>
        <?php endforeach; ?>

        <?php if ($uncatCount > 0): ?>
          <div class="admin-check-row admin-check-row--separated">
            <label>
              <input type="checkbox" name="import_uncategorized" value="1"<?= $wpImportUncategorizedChecked ? ' checked' : '' ?>>
              Nekategorizované články
              <small class="admin-inline-meta">(<?= $uncatCount ?> článků – může obsahovat spam)</small>
            </label>
          </div>
        <?php endif; ?>
      </fieldset>

      <fieldset class="admin-fieldset-spaced">
        <legend>Další volby</legend>
        <div class="admin-check-row">
          <label for="wp_target_blog">Importovat do blogu:</label>
          <select id="wp_target_blog" name="target_blog_id" class="admin-select-md" aria-describedby="wp-target-help">
            <option value="0"<?= $wpImportTargetBlogId === 0 ? ' selected' : '' ?>>Vytvořit nový blog z importu</option>
            <?php foreach (getAllBlogs() as $b): ?>
              <option value="<?= (int)$b['id'] ?>"<?= $wpImportTargetBlogId === (int)$b['id'] ? ' selected' : '' ?>><?= h((string)$b['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <p class="field-help" id="wp-target-help">Nový blog vždy převezme název a popis webu z exportu. U existujícího blogu je můžete přepsat volbou níže.</p>
        </div>
        <div class="admin-check-row">
          <label>
            <input type="checkbox" name="import_site_info" value="1"<?= $wpImportSiteInfoChecked ? ' checked' : '' ?>>
            Přepsat název a popis existujícího blogu
            <small class="admin-inline-meta">(<?= h($preview['title']) ?>)</small>
          </label>
        </div>
        <div class="admin-check-row">
          <label>
            <input type="checkbox" name="import_pages" value="1"<?= $wpImportPagesChecked ? ' checked' : '' ?>>
            Importovat statické stránky jako globální stránky webu (<?= count($preview['pages']) ?>)
          </label>
        </div>
      </fieldset>

      <fieldset class="admin-fieldset-spaced">
        <legend>Kontrola před importem</legend>
        <p id="wp-import-review-help" class="field-help">
          Zkontrolujte náhled webu, počet článků a stránek, vybrané kategorie a cílový blog. Import vytvoří nové články, stránky, kategorie, štítky a komentáře.
          Náhled platí 30 minut. Nový náhled v tomto přihlášení nahradí předchozí.
        </p>
        <label for="confirm_wp_import" class="admin-checkbox-label">
          <input type="checkbox" id="confirm_wp_import" name="confirm_wp_import" value="1" required
                 <?= adminFieldAttributes('confirm_wp_import', $wpImportConfirmFields, [], ['wp-import-review-help'], 'wp-import-confirm-error') ?>>
          Potvrzuji, že jsem zkontroloval(a) náhled a chci vybraný obsah importovat.
        </label>
        <?php adminRenderFieldError('confirm_wp_import', $wpImportConfirmFields, [], $wpImportConfirmFields !== [] ? $wpImportConfirmErrorMessage : '', 'wp-import-confirm-error'); ?>
      </fieldset>

      <div class="button-row admin-action-row">
        <button type="submit" class="btn btn-primary" data-submit-once="Importuji, čekejte prosím…">Importovat vybraný obsah</button>
        <button type="submit" name="cancel_import" value="1" class="btn" formnovalidate>Zrušit import</button>
      </div>
    </form>
  </section>
<?php else: ?>
  <p>Import obsahu z WordPress XML exportu. V administraci WordPressu přejděte na <strong>Nástroje → Export → Veškerý obsah</strong> a stáhněte XML soubor.</p>

  <form method="post" enctype="multipart/form-data" novalidate>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">

    <fieldset>
      <legend>Zdroj dat</legend>
      <div class="admin-field-row">
        <label for="wxr_file">WordPress XML export (WXR) <span aria-hidden="true">*</span></label>
        <input type="file" id="wxr_file" name="wxr_file" required aria-required="true"
               accept=".xml,application/xml,text/xml"
               <?= adminFieldAttributes('wxr_file', $wpImportFieldErrorNames, [], ['wxr-help'], 'wxr-error') ?>>
        <small id="wxr-help">XML soubor exportovaný z WordPress admin → Nástroje → Export.</small>
        <?php adminRenderFieldError('wxr_file', $wpImportFieldErrorNames, [], $wpImportFieldErrors['wxr_file'] ?? '', 'wxr-error'); ?>
      </div>
    </fieldset>

    <div class="button-row admin-action-row">
      <button type="submit" class="btn btn-primary" data-submit-once="Načítám náhled…">Načíst a zobrazit náhled</button>
      <a href="index.php" class="btn">Zpět</a>
    </div>
  </form>

  <section class="admin-panel admin-panel--warning admin-panel--spaced" aria-labelledby="import-info-heading">
    <h2 id="import-info-heading" class="admin-panel__heading">Jak získat export z WordPressu</h2>
    <ol>
      <li>Přihlaste se do administrace WordPressu</li>
      <li>Přejděte na <strong>Nástroje → Export</strong></li>
      <li>Vyberte <strong>Veškerý obsah</strong></li>
      <li>Klikněte na <strong>Stáhnout soubor exportu</strong></li>
      <li>Stažený XML soubor nahrajte sem</li>
    </ol>
    <h3>Co se importuje</h3>
    <ul>
      <li><strong>Články</strong> – s perex/content splittem na <code>&lt;!--more--&gt;</code>; WP bloky se odstraní</li>
      <li><strong>Stránky</strong> – statické stránky</li>
      <li><strong>Kategorie</strong> → kategorie blogu (vybíráte, které chcete)</li>
      <li><strong>Tagy</strong> → tagy článků s vazbami</li>
      <li><strong>Komentáře</strong> – schválené i čekající</li>
    </ul>
    <p>Po nahrání souboru se zobrazí náhled s možností vybrat kategorie. Duplicitní záznamy se přeskočí.</p>
  </section>
<?php endif; ?>

<?php adminFooter(); ?>
