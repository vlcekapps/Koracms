<?php

/**
 * Převod obsahu: článek -> stránka nebo stránka -> článek.
 * POST: direction (article_to_page | page_to_article), id, stage, redirect, csrf_token
 */
require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro převod článků a stránek nemáte potřebné oprávnění.');
requireModuleEnabled('blog');
requireHttpMethods(['POST']);
verifyCsrf();

/**
 * @param array{
 *   heading:string,
 *   description:string,
 *   source_type:string,
 *   source_title:string,
 *   target_type:string,
 *   target_context:string,
 *   source_path:string,
 *   target_path:string,
 *   publication:string,
 *   review_items:list<string>,
 *   direction:string,
 *   source_id:int,
 *   return_target:string,
 *   confirm_field:string,
 *   confirm_label:string,
 *   submit_label:string,
 *   confirm_error:bool,
 *   operation_error:string
 * } $review
 */
function renderContentConversionReview(array $review, string $fingerprint, string $blocked): void
{
    $toPage = $review['direction'] === 'article_to_page';
    $sourceEditPath = appendUrlQuery(BASE_URL . ($toPage ? '/admin/blog_form.php' : '/admin/page_form.php'), [
        'id' => $review['source_id'],
        'redirect' => $review['return_target'],
    ]);
    $reviewId = 'content-conversion-review';
    $formErrorId = 'content-conversion-form-error';
    $confirmId = 'content-conversion-confirm';
    $confirmErrorId = 'content-conversion-confirm-error';
    $confirmErrorFields = $review['confirm_error'] ? [$review['confirm_field']] : [];
    $hasFormError = $review['confirm_error'] || $review['operation_error'] !== '';

    adminHeader($review['heading']);
    ?>

    <?php if ($blocked !== ''): ?>
      <p class="error" role="alert" aria-atomic="true"><?= h($blocked) ?></p>
    <?php elseif ($review['confirm_error']): ?>
      <p id="<?= h($formErrorId) ?>" class="error" role="alert" aria-atomic="true">Převod nelze provést bez potvrzení kontroly dopadu. Zaškrtněte potvrzení pod přehledem změn.</p>
    <?php elseif ($review['operation_error'] !== ''): ?>
      <p id="<?= h($formErrorId) ?>" class="error" role="alert" aria-atomic="true"><?= h($review['operation_error']) ?></p>
    <?php endif; ?>
    <p class="admin-description"><?= h($review['description']) ?></p>

    <dl class="admin-summary-list">
      <dt>Zdroj</dt>
      <dd><?= h($review['source_type']) ?> „<?= h($review['source_title']) ?>“
        <a href="<?= h($sourceEditPath) ?>"><?= $toPage ? 'Upravit původní článek' : 'Upravit původní stránku' ?></a>
      </dd>
      <dt>Výsledek</dt>
      <dd><?= h($review['target_type']) ?> v <?= h($review['target_context']) ?></dd>
      <dt>Dosavadní veřejná cesta</dt>
      <dd><code><?= h($review['source_path']) ?></code></dd>
      <dt>Nová veřejná cesta</dt>
      <dd><code><?= h($review['target_path']) ?></code></dd>
      <dt>Stav po převodu</dt>
      <dd><?= h($review['publication']) ?></dd>
    </dl>

    <?php
    if ($blocked !== '') {
        echo '<p><a href="' . h($review['return_target']) . '">Zpět bez převodu</a></p>';
        adminFooter();
        return;
    }

    $tickets = array_filter($_SESSION['conversion_reviews'] ?? [], static fn (array $ticket): bool => $ticket['expires'] > time());
    $ticket = bin2hex(random_bytes(16));
    $tickets[$ticket] = ['expires' => time() + 900, 'fingerprint' => $fingerprint];
    $_SESSION['conversion_reviews'] = array_slice($tickets, -10, null, true);
    ?>
    <form method="post" action="<?= BASE_URL ?>/admin/convert_content.php" class="form-card" novalidate<?= $hasFormError ? ' aria-describedby="' . h($formErrorId) . '"' : '' ?>>
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="direction" value="<?= h($review['direction']) ?>">
      <input type="hidden" name="id" value="<?= $review['source_id'] ?>">
      <input type="hidden" name="stage" value="confirm">
      <input type="hidden" name="conversion_review" value="<?= h($ticket) ?>">
      <input type="hidden" name="redirect" value="<?= h($review['return_target']) ?>">

      <fieldset>
        <legend>Kontrola dopadu převodu</legend>

        <p id="<?= h($reviewId) ?>" class="field-help field-help--flush">Převod vytvoří nový obsahový záznam. Původní záznam se přesune do Koše, takže jej lze obnovit; obnovení ale samo neodstraní nově vytvořený záznam.</p>
        <ul aria-labelledby="<?= h($reviewId) ?>">
          <?php foreach ($review['review_items'] as $reviewItem): ?>
            <li><?= h($reviewItem) ?></li>
          <?php endforeach; ?>
        </ul>

        <label for="<?= h($confirmId) ?>" class="admin-checkbox-label">
          <input type="checkbox" id="<?= h($confirmId) ?>" name="<?= h($review['confirm_field']) ?>" value="1" required aria-required="true"<?= adminFieldAttributes($review['confirm_field'], $confirmErrorFields, [], [$reviewId], $confirmErrorId) ?>>
          <?= h($review['confirm_label']) ?>
        </label>
        <?php adminRenderFieldError($review['confirm_field'], $confirmErrorFields, [], 'Před převodem potvrďte, že jste zkontrolovali zdroj, cílový typ, zachovaná data a změnu veřejné adresy.', $confirmErrorId); ?>

        <div class="button-row admin-action-row">
          <button type="submit" class="btn" data-submit-once="Převádím…"><?= h($review['submit_label']) ?></button>
          <a href="<?= h($review['return_target']) ?>" class="button-secondary">Zrušit převod</a>
        </div>
      </fieldset>
    </form>

    <?php
    adminFooter();
}

$textField = static fn (string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
$direction = $textField('direction');
$sourceId = inputInt('post', 'id');
$stage = $textField('stage');

if ($sourceId === null || !in_array($direction, ['article_to_page', 'page_to_article'], true)) {
    $_SESSION['admin_content_error'] = 'Zopakujte výběr obsahu k převodu.';
    header('Location: ' . BASE_URL . '/admin/index.php');
    exit;
}

$toPage = $direction === 'article_to_page';
$returnTarget = internalRedirectTarget($textField('redirect'), BASE_URL . ($toPage ? '/admin/blog.php' : '/admin/pages.php'));
$confirmField = $toPage ? 'confirm_article_to_page_' . $sourceId : 'confirm_page_to_article_' . $sourceId;
$confirmError = $stage === 'confirm' && ($_POST[$confirmField] ?? null) !== '1';
$confirming = $stage === 'confirm' && !$confirmError;
$ticket = $textField('conversion_review');
$previous = $_SESSION['conversion_reviews'][$ticket] ?? null;
unset($_SESSION['conversion_reviews'][$ticket]);
$pdo = db_connect();

try {
    // Rebuild the same review under the source lock before making either conversion.
    if ($confirming) {
        $pdo->beginTransaction();
    }
    $lock = $confirming ? ' FOR UPDATE' : '';
    if ($toPage) {
        $source = adminEditableArticle($pdo, $sourceId, $confirming);
    } else {
        $stmt = $pdo->prepare("SELECT * FROM cms_pages WHERE id = ? AND deleted_at IS NULL" . $lock);
        $stmt->execute([$sourceId]);
        $source = $stmt->fetch() ?: null;
    }
    if (!$source) {
        throw new DomainException('Zdroj už není dostupný. Zkontrolujte výběr, oprávnění a Koš.');
    }

    $blogId = (int)($source['blog_id'] ?? 0);
    $blogStmt = $pdo->prepare('SELECT id, name, slug FROM cms_blogs '
        . ($blogId > 0 ? 'WHERE id = ?' : 'ORDER BY sort_order, name LIMIT 1') . $lock);
    $blogStmt->execute($blogId > 0 ? [$blogId] : []);
    $targetBlog = $blogStmt->fetch();
    if (!$targetBlog || ($toPage && $blogId <= 0)) {
        throw new DomainException('Blog pro převod není dostupný. Zkontrolujte přiřazení a existenci blogu.');
    }
    $targetBlogId = (int)$targetBlog['id'];
    clearBlogCache();
    if (!canCurrentUserWriteToBlog($targetBlogId)) {
        throw new DomainException('K zápisu do vybraného blogu nemáte oprávnění.');
    }

    $source['blog_slug'] = (string)$targetBlog['slug'];
    $status = (string)$source['status'];
    if (!$toPage && $status === 'published' && (int)$source['is_published'] !== 1) {
        $status = 'pending';
    }
    if ($status === 'published' && !currentUserHasCapability($toPage ? 'content_approve_shared' : 'blog_approve')) {
        $status = 'pending';
    }
    $content = (string)$source['content'];
    $candidate = (string)$source['slug'] ?: (string)$source['title'];
    if ($toPage) {
        $slug = uniquePageSlug($pdo, pageSlug($candidate), null, $targetBlogId);
        if (trim((string)$source['perex']) !== '') {
            $content = '<p><strong>' . h((string)$source['perex']) . "</strong></p>\n\n" . $content;
        }
        $counts = $pdo->prepare(
            'SELECT (SELECT COUNT(*) FROM cms_comments WHERE article_id = ?) AS comments,
                    (SELECT COUNT(*) FROM cms_article_tags WHERE article_id = ?) AS tags,
                    (SELECT COUNT(*) FROM cms_blog_series_items WHERE article_id = ?) AS series,
                    (SELECT COUNT(*) FROM cms_article_related WHERE article_id = ? OR related_article_id = ?) AS related'
        );
        $counts->execute(array_fill(0, 5, $sourceId));
        $links = $counts->fetch();
        $items = [
            'Stránka převezme název, perex s obsahem, blog, plánování, interní poznámku a původní časové údaje.',
            'Původní článek se přesune do Koše. Počet zachovaných komentářů: ' . $links['comments'] . ', vazeb na štítky: '
                . $links['tags'] . ', vazeb na série: ' . $links['series'] . ', vazeb na související články: ' . $links['related'] . '.',
            'Kategorie, autor, obrázek, SEO metadata, počet zobrazení a příznak doporučeného článku zůstanou jen u původního článku.',
            'Po zveřejnění se stránka automaticky zobrazí mezi stránkami blogu, nikoli v hlavní navigaci webu.',
        ];
    } else {
        $slug = uniqueArticleSlug($pdo, articleSlug($candidate), null, $targetBlogId);
        $items = [
            'Článek převezme název, obsah, plánování, interní poznámku a původní časové údaje.',
            'Původní stránka se přesune do Koše včetně přiřazení k blogu a pořadí v navigaci. Ve veřejné navigaci už nebude.',
            'Autorem budete vy. Komentáře budou povolené. Perex, kategorie, štítky, série a související články začnou prázdné.',
        ];
    }
    if ($slug !== $source['slug']) {
        $items[] = 'Slug se změní na „' . $slug . '“. Při výběru adresy se počítá i obsah v Koši.';
    }
    $items[] = 'Nový záznam dostane vlastní odkaz na náhled. Původní veřejná adresa se automaticky nepřesměruje.';
    $target = ['blog_id' => $targetBlogId, 'blog_slug' => $targetBlog['slug'], 'slug' => $slug];
    $targetPath = $toPage ? pagePublicPath($target) : articlePublicPath($target);
    $redirectStmt = $pdo->prepare('SELECT id FROM cms_redirects WHERE old_path = ?' . $lock);
    $redirectStmt->execute([$targetPath]);
    $blocked = '';
    if ($redirectStmt->fetchColumn() !== false) {
        $blocked = 'Na cílové adrese je přesměrování. Zkontrolujte přesměrování nebo změňte slug zdroje a spusťte kontrolu znovu.';
    } elseif (strlen($content) > 65535) {
        $blocked = 'Perex a obsah se do stránky společně nevejdou. Zkraťte je a spusťte kontrolu znovu.';
    } elseif (!$toPage && trim($content) === '') {
        $blocked = 'Článek musí mít obsah. Doplňte text na zdrojové stránce a spusťte kontrolu znovu.';
    }
    $now = (string)$pdo->query('SELECT NOW()')->fetchColumn();
    $state = $status;
    if ($status === 'published') {
        if ($source['unpublish_at'] !== null && $source['unpublish_at'] <= $now) {
            $state = 'expired';
        } elseif ($source['publish_at'] !== null && $source['publish_at'] > $now) {
            $state = 'scheduled';
        }
    }
    $review = [
        'heading' => $toPage ? 'Kontrola převodu článku na stránku' : 'Kontrola převodu stránky na článek',
        'description' => 'Převádí se poslední uložená verze. Neuložené úpravy z editoru se nepřenesou.',
        'source_type' => $toPage ? 'Článek' : 'Statická stránka',
        'source_title' => (string)$source['title'],
        'target_type' => $toPage ? 'Statická stránka' : 'Článek',
        'target_context' => 'blogu „' . $targetBlog['name'] . '“',
        'source_path' => $toPage ? articlePublicPath($source) : pagePublicPath($source),
        'target_path' => $targetPath,
        'publication' => pagePublicationLabel($state)
            . ($source['publish_at'] !== null ? ', od ' . $source['publish_at'] : '')
            . ($source['unpublish_at'] !== null ? ', do ' . $source['unpublish_at'] : ''),
        'review_items' => $items,
        'direction' => $direction,
        'source_id' => $sourceId,
        'return_target' => $returnTarget,
        'confirm_field' => $confirmField,
        'confirm_label' => 'Potvrzuji převod a přesun původního záznamu „' . $source['title'] . '“ do Koše.',
        'submit_label' => $toPage ? 'Převést článek na stránku' : 'Převést stránku na článek',
        'confirm_error' => $confirmError,
        'operation_error' => '',
    ];

    // Reading the article should not invalidate the review. Never store the body in the session.
    unset($source['view_count']);
    $fingerprint = hash('sha256', serialize([currentUserId(), $direction, $source, $target, $targetBlog['name'], $status, $state, $items]));
    if ($blocked !== '' || !$confirming || !is_array($previous) || $previous['expires'] <= time()
        || !hash_equals($previous['fingerprint'], $fingerprint)) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($confirming) {
            $review['operation_error'] = 'Kontrola už neplatí nebo se údaje změnily. Nic se nepřevedlo. Zkontrolujte aktuální údaje a potvrďte převod znovu.';
        }
        renderContentConversionReview($review, $fingerprint, $blocked);
        exit;
    }

    $metadata = [
        $source['publish_at'], $source['unpublish_at'], (string)($source['admin_note'] ?? ''),
        generateArticlePreviewToken(), $source['created_at'], $source['updated_at'] ?: $source['created_at'],
    ];
    if ($toPage) {
        $pdo->prepare(
            "INSERT INTO cms_pages
                (title, slug, content, blog_id, blog_nav_order, is_published, show_in_nav, nav_order,
                 status, publish_at, unpublish_at, admin_note, preview_token, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 0, 0, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $source['title'], $slug, $content, $targetBlogId, nextBlogPageNavigationOrder($pdo, $targetBlogId),
            $status === 'published' ? 1 : 0, $status, ...$metadata,
        ]);
    } else {
        $pdo->prepare(
            "INSERT INTO cms_articles
                (title, slug, perex, content, blog_id, status, comments_enabled, author_id,
                 publish_at, unpublish_at, admin_note, preview_token, created_at, updated_at)
             VALUES (?, ?, '', ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $source['title'], $slug, $content, $targetBlogId, $status, (int)currentUserId(), ...$metadata,
        ]);
    }
    $newId = (int)$pdo->lastInsertId();
    $softDeleteStmt = $pdo->prepare($toPage
        ? 'UPDATE cms_articles SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL'
        : 'UPDATE cms_pages SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL');
    $softDeleteStmt->execute([$sourceId]);
    if ($softDeleteStmt->rowCount() !== 1) {
        throw new RuntimeException('Zdroj se během převodu změnil.');
    }
    if (!$toPage) {
        if ($blogId > 0) {
            normalizeBlogPageNavigationOrder($pdo, $blogId);
        } else {
            normalizePageNavigationOrder($pdo);
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e instanceof DomainException) {
        $_SESSION['admin_content_error'] = $e->getMessage();
    } else {
        koraLog('error', 'content conversion failed', ['direction' => $direction, 'source_id' => $sourceId, 'exception' => $e]);
        $_SESSION['admin_content_error'] = 'Převod se nepodařilo uložit. Zkontrolujte seznam a spusťte kontrolu znovu.';
    }
    header('Location: ' . $returnTarget);
    exit;
}

releaseContentLock($toPage ? 'article' : 'page', $sourceId);
logAction(
    $toPage ? 'convert_article_to_page' : 'convert_page_to_article',
    'article_id=' . ($toPage ? $sourceId : $newId) . ' page_id=' . ($toPage ? $newId : $sourceId)
        . ' source_soft_deleted=true title=' . mb_substr((string)$source['title'], 0, 80)
);
header('Location: ' . appendUrlQuery(BASE_URL . ($toPage ? '/admin/page_form.php' : '/admin/blog_form.php'), [
    'id' => $newId,
    'converted' => $direction,
]));
exit;
