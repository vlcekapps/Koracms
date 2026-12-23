<?php
require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu blogových stránek nemáte potřebné oprávnění.');

require_once dirname(__DIR__) . '/lib/navigation_admin.php';
requireHttpMethods(['GET', 'HEAD', 'POST']);
$pdo = db_connect();
$blogId = inputInt('get', 'blog_id');
$blog = $blogId !== null ? getBlogById($blogId) : null;
if (!$blog) {
    header('Location: ' . BASE_URL . '/admin/blogs.php');
    exit;
}

$returnUrl = internalRedirectTarget(
    is_string($_REQUEST['redirect'] ?? null) ? trim($_REQUEST['redirect']) : '',
    BASE_URL . '/admin/blog_pages.php?blog_id=' . (int)$blog['id']
);

$linkError = '';
$linkFieldErrors = [];
$linkFieldErrorMessages = [
    'title' => 'Doplňte krátký název odkazu, například Ceník služeb.',
    'url' => 'Zadejte interní cestu začínající lomítkem, například /kontakt, nebo úplnou http/https adresu bez přihlašovacích údajů.',
];
$linkForm = [
    'id' => 0,
    'title' => '',
    'url' => '',
    'alt_text' => '',
    'target_blank' => 0,
    'is_active' => 1,
];
$linkDeleteErrorCode = is_string($_GET['delete_error'] ?? null) ? $_GET['delete_error'] : '';
$linkDeleteErrorId = inputInt('get', 'delete_error_id');

$linkReview = '';
$action = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $linkReview = is_string($_POST['link_review'] ?? null) ? $_POST['link_review'] : '';
    if ($action === 'save_link') {
        $linkId = inputInt('post', 'link_id') ?? 0;
        $read = static fn (string $field): string => is_string($_POST[$field] ?? null) ? trim($_POST[$field], ' ') : '';
        $linkForm = [
            'id' => $linkId,
            'title' => $read('title'),
            'url' => $read('url'),
            'alt_text' => $read('alt_text'),
            'target_blank' => ($_POST['target_blank'] ?? '') === '1' ? 1 : 0,
            'is_active' => ($_POST['is_active'] ?? '') === '1' ? 1 : 0,
        ];
        $safeUrl = navigationLinkUrl((string)$linkForm['url']);

        if (($linkId === 0 && (($_POST['link_id'] ?? '0') !== '0' || isset($_GET['edit_link']) || $linkReview !== ''))
            || ($linkId > 0 && inputInt('get', 'edit_link') !== $linkId)) {
            $linkError = 'Neplatný výběr odkazu. Nic se neuložilo. Otevřete odkaz znovu z přehledu.';
        } elseif (trim($linkForm['title']) === '') {
            $linkError = 'Externí odkaz blogu nejde uložit bez názvu. U pole Název odkazu je konkrétní nápověda.';
            $linkFieldErrors[] = 'title';
        } elseif ($safeUrl === '') {
            $linkError = 'Adresa externího odkazu blogu není použitelná. U pole Adresa odkazu je konkrétní nápověda.';
            $linkFieldErrors[] = 'url';
        } elseif (!is_string($_POST['alt_text'] ?? '')) {
            $linkError = 'Popis odkazu musí být text.';
            $linkFieldErrors[] = 'alt_text';
            $linkFieldErrorMessages['alt_text'] = $linkError;
        } else {
            foreach (['title' => 255, 'url' => 1000, 'alt_text' => 255] as $field => $limit) {
                if (!mb_check_encoding($linkForm[$field], 'UTF-8') || mb_strlen($linkForm[$field]) > $limit
                    || preg_match('/[\x00-\x1f\x7f]/', $linkForm[$field])) {
                    $linkError = 'Opravte označená pole odkazu.';
                    $linkFieldErrors[] = $field;
                    $linkFieldErrorMessages[$field] = 'Zadejte jeden řádek textu, nejvýše ' . $limit . ' znaků.';
                }
            }
            if ($linkError === '') {
                $linkForm['url'] = $safeUrl;
                try {
                    saveNavigationLink($pdo, (int)$blog['id'], $linkForm, $linkReview);
                    header('Location: ' . BASE_URL . '/admin/blog_pages.php?blog_id=' . (int)$blog['id'] . '&link_saved=1');
                    exit;
                } catch (DomainException $e) {
                    $linkError = $e->getMessage();
                } catch (Throwable $e) {
                    $linkError = 'Odkaz se nepodařilo uložit. Zkontrolujte údaje a zkuste to znovu.';
                    koraLog('error', 'navigation link save failed', ['exception_class' => get_class($e)]);
                }
            }
        }
    } elseif ($action === 'delete_link') {
        $linkId = inputInt('post', 'link_id');
        $blogPagesUrl = BASE_URL . '/admin/blog_pages.php?blog_id=' . (int)$blog['id'];
        if ($linkId === null) {
            header('Location: ' . $blogPagesUrl . '&delete_error=not_found');
            exit;
        }

        $deleteLinkStmt = $pdo->prepare(
            "SELECT id, title, url
             FROM cms_nav_links
             WHERE id = ? AND blog_id = ?
             LIMIT 1"
        );
        $deleteLinkStmt->execute([$linkId, (int)$blog['id']]);
        $linkForDelete = $deleteLinkStmt->fetch() ?: null;
        if (!$linkForDelete) {
            header('Location: ' . $blogPagesUrl . '&delete_error=not_found');
            exit;
        }

        $confirmFieldName = 'confirm_blog_nav_link_delete_' . $linkId;
        $deleteConfirmed = ($_POST[$confirmFieldName] ?? null) === '1';
        if (!$deleteConfirmed) {
            header('Location: ' . appendUrlQuery($blogPagesUrl, [
                'edit_link' => $linkId,
                'delete_error' => 'confirm_required',
                'delete_error_id' => $linkId,
            ]) . '#blog-nav-link-delete-form');
            exit;
        }

        try {
            $pdo->beginTransaction();
            lockNavigationScope($pdo, (int)$blog['id']);
            checkNavigationLink($pdo, (int)$blog['id'], $linkId, $linkReview);
            $deleteStmt = $pdo->prepare("DELETE FROM cms_nav_links WHERE id = ? AND blog_id = ?");
            $deleteStmt->execute([$linkId, (int)$blog['id']]);
            if ($deleteStmt->rowCount() !== 1) {
                throw new RuntimeException('Externí odkaz blogové navigace se během mazání změnil.');
            }

            normalizeBlogPageNavigationOrder($pdo, (int)$blog['id']);
            logAction('blog_nav_link_delete', 'blog_id=' . (int)$blog['id'] . ', id=' . $linkId);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e instanceof DomainException) {
                header('Location: ' . BASE_URL . '/admin/blog_pages.php?blog_id=' . (int)$blog['id'] . '&delete_error=changed');
                exit;
            }
            koraLog('error', 'blog navigation link deletion failed', [
                'blog_id' => (int)$blog['id'],
                'link_id' => $linkId,
                'exception' => $e,
            ]);
            header('Location: ' . appendUrlQuery($blogPagesUrl, [
                'edit_link' => $linkId,
                'delete_error' => 'failed',
                'delete_error_id' => $linkId,
            ]) . '#blog-nav-link-delete-form');
            exit;
        }

        header('Location: ' . BASE_URL . '/admin/blog_pages.php?blog_id=' . (int)$blog['id'] . '&link_deleted=1');
        exit;
    } elseif ($action !== 'reorder') {
        $linkError = 'Neznámá akce. Nic se neuložilo. Obnovte seznam.';
    }
}

$editLinkId = inputInt('get', 'edit_link');
if ($linkError === '' && isset($_GET['edit_link']) && $action === '') {
    $editLink = $editLinkId === null ? null : navigationLinkRecord($pdo, (int)$blog['id'], $editLinkId);
    if ($editLink) {
        $linkForm = $editLink;
        $linkReview = navigationLinkReview($editLink);
    } else {
        $linkError = 'Odkaz v této navigaci neexistuje. Obnovte seznam.';
    }
}

$linkDeleteConfirmField = 'confirm_blog_nav_link_delete_' . (int)$linkForm['id'];
$linkDeleteConfirmId = 'confirm-blog-nav-link-delete-' . (int)$linkForm['id'];
$linkDeleteReviewId = 'blog-nav-link-delete-review-' . (int)$linkForm['id'];
$linkDeleteFieldErrorId = 'confirm-blog-nav-link-delete-' . (int)$linkForm['id'] . '-error';
$linkDeleteErrorMessage = match ($linkDeleteErrorCode) {
    'confirm_required' => 'Externí odkaz blogu nelze trvale smazat bez potvrzení. U pole Potvrzení trvalého smazání je konkrétní nápověda.',
    'failed' => 'Externí odkaz blogu se nepodařilo smazat. Odkaz i pořadí zůstaly beze změny; zkontrolujte údaje a zkuste akci znovu.',
    'changed' => 'Odkaz se mezitím změnil. Nic se nesmazalo. Zkontrolujte aktuální údaje v seznamu.',
    'not_found' => 'Externí odkaz pro smazání nebyl v tomto blogu nalezen. Obnovte přehled a vyberte existující odkaz.',
    default => '',
};
$linkDeleteErrorVisible = $linkDeleteErrorMessage !== ''
    && ($linkDeleteErrorCode === 'not_found' || $linkDeleteErrorId === (int)$linkForm['id']);
$linkDeleteConfirmError = $linkDeleteErrorVisible && $linkDeleteErrorCode === 'confirm_required';
$linkDeleteErrorFields = $linkDeleteConfirmError ? [$linkDeleteConfirmField] : [];

$loadItems = static function () use ($pdo, $blog): array {
    $stateSql = pagePublicationStateSql(isModuleEnabled('blog'));
    $stmt = $pdo->prepare(
        "SELECT id, title, slug, blog_nav_order, is_published, COALESCE(status, 'published') AS status, {$stateSql} AS publication_state
         FROM cms_pages p
         WHERE blog_id = ? AND deleted_at IS NULL
         ORDER BY blog_nav_order, title, id" . ($pdo->inTransaction() ? ' FOR UPDATE' : '')
    );
    $stmt->execute([(int)$blog['id']]);
    $pages = $stmt->fetchAll();
    $links = loadNavigationLinks($pdo, (int)$blog['id'], false, $pdo->inTransaction());
    $items = [];
    foreach ($pages as $page) {
        $items[] = [
            'type' => 'page',
            'key' => 'page:' . (int)$page['id'],
            'sort_order' => (int)($page['blog_nav_order'] ?? 0),
            'title' => (string)$page['title'],
            'row' => $page,
        ];
    }
    foreach ($links as $link) {
        $items[] = [
            'type' => 'link',
            'key' => 'link:' . (int)$link['id'],
            'sort_order' => (int)($link['nav_order'] ?? 0),
            'title' => trim((string)$link['title']) !== '' ? (string)$link['title'] : 'Odkaz bez názvu',
            'row' => $link,
        ];
    }
    usort($items, static function (array $left, array $right): int {
        $leftOrder = (int)$left['sort_order'];
        $rightOrder = (int)$right['sort_order'];
        if ($leftOrder !== $rightOrder) {
            return $leftOrder <=> $rightOrder;
        }

        return strcasecmp((string)$left['title'], (string)$right['title']);
    });

    return $items;
};

$editor = navigationOrderEditor(
    $pdo,
    (int)$blog['id'],
    $loadItems,
    $action === 'reorder',
    BASE_URL . '/admin/blog_pages.php?blog_id=' . (int)$blog['id'] . '&saved=1'
);
$items = $editor['items'];

adminHeader('Pořadí stránek blogu');
?>

<?php if ($action === '' && isset($_GET['saved'])): ?>
  <p class="success" role="status">Pořadí blogových stránek bylo uloženo.</p>
<?php endif; ?>
<?php if ($action === '' && isset($_GET['link_saved'])): ?>
  <p class="success" role="status">Externí odkaz blogu byl uložen.</p>
<?php endif; ?>
<?php if ($action === '' && isset($_GET['link_deleted'])): ?>
  <p class="success" role="status" aria-atomic="true">Externí odkaz blogu byl smazán.</p>
<?php endif; ?>
<?php if ($linkDeleteErrorMessage !== '' && (int)$linkForm['id'] === 0): ?>
  <p class="error" role="alert" aria-atomic="true"><?= h($linkDeleteErrorMessage) ?></p>
<?php endif; ?>

<p class="button-row button-row--start">
  <a href="<?= BASE_URL ?>/admin/blogs.php"><span aria-hidden="true">←</span> Zpět na blogy</a>
  <a href="<?= BASE_URL ?>/admin/pages.php">Všechny statické stránky</a>
  <a href="<?= BASE_URL ?>/admin/page_form.php?blog_id=<?= (int)$blog['id'] ?>&amp;redirect=<?= rawurlencode($returnUrl) ?>" class="btn">+ Nová stránka blogu</a>
</p>

<p class="admin-description">Tady určujete pořadí statických stránek a externích odkazů blogu <strong><?= h((string)$blog['name']) ?></strong>. Toto pořadí je oddělené od globální hlavní navigace webu.</p>

<form method="post" id="blog-nav-link-form" tabindex="-1" class="form-card" novalidate<?= $linkError !== '' ? ' aria-describedby="blog-nav-link-error"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <input type="hidden" name="action" value="save_link">
  <input type="hidden" name="link_id" value="<?= (int)$linkForm['id'] ?>">
  <input type="hidden" name="link_review" value="<?= h($linkReview) ?>">
  <fieldset>
    <legend><?= (int)$linkForm['id'] > 0 ? 'Upravit externí odkaz blogu' : 'Přidat externí odkaz blogu' ?></legend>
    <?php if ($linkError !== ''): ?>
      <p id="blog-nav-link-error" class="error" role="alert" aria-atomic="true"><?= h($linkError) ?></p>
    <?php endif; ?>

    <label for="blog-nav-link-title">Název odkazu <span aria-hidden="true">*</span><span class="sr-only">(povinné)</span></label>
    <input type="text" id="blog-nav-link-title" name="title" value="<?= h((string)$linkForm['title']) ?>" required aria-required="true" maxlength="255"
           <?= adminFieldAttributes('title', $linkFieldErrors, [], ['blog-nav-link-title-help']) ?>>
    <small id="blog-nav-link-title-help" class="field-help">Název se zobrazí v navigaci blogu jako text odkazu.</small>
    <?php adminRenderFieldError('title', $linkFieldErrors, [], $linkFieldErrorMessages['title']); ?>

    <label for="blog-nav-link-url">Adresa odkazu <span aria-hidden="true">*</span><span class="sr-only">(povinné)</span></label>
    <input type="text" inputmode="url" id="blog-nav-link-url" name="url" value="<?= h((string)$linkForm['url']) ?>" required aria-required="true" maxlength="1000"
           <?= adminFieldAttributes('url', $linkFieldErrors, [], ['blog-nav-link-url-help']) ?>>
    <small id="blog-nav-link-url-help" class="field-help">Použijte úplnou adresu začínající <code>https://</code> nebo interní cestu webu, například <code>/kontakt</code>.</small>
    <?php adminRenderFieldError('url', $linkFieldErrors, [], $linkFieldErrorMessages['url']); ?>

    <label for="blog-nav-link-alt">Popis pro čtečky obrazovky</label>
    <input type="text" id="blog-nav-link-alt" name="alt_text" value="<?= h((string)$linkForm['alt_text']) ?>" maxlength="255" <?= adminFieldAttributes('alt_text', $linkFieldErrors, [], ['blog-nav-link-alt-help']) ?>>
    <small id="blog-nav-link-alt-help" class="field-help">Volitelné. Použije se jako přístupný popis odkazu, ne jako HTML <code>alt</code> atribut.</small>
    <?php adminRenderFieldError('alt_text', $linkFieldErrors, [], $linkFieldErrorMessages['alt_text'] ?? 'Zkontrolujte popis odkazu.'); ?>

    <label><input type="checkbox" name="target_blank" value="1"<?= (int)$linkForm['target_blank'] === 1 ? ' checked' : '' ?>> Otevřít v novém okně</label>
    <label><input type="checkbox" name="is_active" value="1"<?= (int)$linkForm['is_active'] === 1 ? ' checked' : '' ?>> Zobrazit odkaz v blogu</label>

    <div class="button-row admin-action-row">
      <button type="submit" class="btn"><?= (int)$linkForm['id'] > 0 ? 'Uložit odkaz' : 'Přidat odkaz' ?></button>
      <?php if ((int)$linkForm['id'] > 0): ?>
        <a href="<?= BASE_URL ?>/admin/blog_pages.php?blog_id=<?= (int)$blog['id'] ?>#blog-nav-link-form" class="button-secondary">Zrušit úpravu</a>
      <?php endif; ?>
    </div>
  </fieldset>
</form>

<?php if ((int)$linkForm['id'] > 0 && $linkError === ''): ?>
  <form method="post" id="blog-nav-link-delete-form" class="form-card" novalidate<?= $linkDeleteErrorVisible ? ' aria-describedby="blog-nav-link-delete-error"' : '' ?>>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="action" value="delete_link">
    <input type="hidden" name="link_id" value="<?= (int)$linkForm['id'] ?>">
    <input type="hidden" name="link_review" value="<?= h($linkReview) ?>">
    <fieldset>
      <legend>Kontrola trvalého smazání externího odkazu blogu</legend>

      <?php if ($linkDeleteErrorVisible): ?>
        <p id="blog-nav-link-delete-error" class="error" role="alert" aria-atomic="true"><?= h($linkDeleteErrorMessage) ?></p>
      <?php endif; ?>

      <dl class="admin-summary-list">
        <dt>Blog</dt>
        <dd><?= h((string)$blog['name']) ?></dd>
        <dt>Odkaz</dt>
        <dd><?= h((string)$linkForm['title']) ?></dd>
        <dt>Cílová adresa</dt>
        <dd><code><?= h((string)$linkForm['url']) ?></code></dd>
        <dt>Stav v navigaci</dt>
        <dd><?= (int)$linkForm['is_active'] === 1 ? 'Zobrazený' : 'Vypnutý' ?><?= (int)$linkForm['target_blank'] === 1 ? ', otevírá se v novém okně' : '' ?></dd>
      </dl>

      <p id="<?= h($linkDeleteReviewId) ?>" class="admin-description admin-description--muted">Odkaz bude trvale odstraněn z navigace tohoto blogu a zbývající položky se znovu seřadí. Tato akce nepoužívá Koš a nelze ji obnovit.</p>
      <label for="<?= h($linkDeleteConfirmId) ?>" class="admin-checkbox-label">
        <input type="checkbox" id="<?= h($linkDeleteConfirmId) ?>" name="<?= h($linkDeleteConfirmField) ?>" value="1" required aria-required="true"<?= adminFieldAttributes($linkDeleteConfirmField, $linkDeleteErrorFields, [], [$linkDeleteReviewId], $linkDeleteFieldErrorId) ?>>
        Potvrzuji trvalé smazání tohoto externího odkazu z navigace blogu.
      </label>
      <?php adminRenderFieldError($linkDeleteConfirmField, $linkDeleteErrorFields, [], 'Před smazáním potvrďte, že jste zkontrolovali blog, název, cílovou adresu a dopad na navigaci.', $linkDeleteFieldErrorId); ?>

      <div class="button-row admin-action-row">
        <button type="submit" class="btn btn-danger">Trvale smazat externí odkaz blogu</button>
        <a href="<?= BASE_URL ?>/admin/blog_pages.php?blog_id=<?= (int)$blog['id'] ?>#blog-nav-link-form" class="button-secondary">Zrušit smazání</a>
      </div>
    </fieldset>
  </form>
<?php endif; ?>

<?php if ($items === []): ?>
  <p>Blog zatím nemá žádné vlastní statické stránky ani externí odkazy. <a href="<?= BASE_URL ?>/admin/page_form.php?blog_id=<?= (int)$blog['id'] ?>&amp;redirect=<?= rawurlencode($returnUrl) ?>">Vytvořit první stránku blogu</a>.</p>
<?php else: ?>
  <form method="post" novalidate data-navigation-order action="<?= h(BASE_URL . '/admin/blog_pages.php?blog_id=' . (int)$blog['id']) ?>#blog-page-order">
    <fieldset aria-describedby="blog-page-order-help">
      <legend id="blog-page-order" tabindex="-1">Pořadí stránek a odkazů blogu</legend>
      <input type="hidden" name="order_review" value="<?= h($editor['review']) ?>">
      <input type="hidden" name="order" value="<?= h(implode(',', array_column($items, 'key'))) ?>">
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="action" value="reorder">
    <p id="blog-page-order-help" class="field-help field-help--flush">Použijte tlačítka Nahoru a Dolů. S JavaScriptem můžete také přetahovat myší nebo použít Ctrl a šipku nahoru či dolů. Změny se na webu projeví až po volbě Uložit pořadí.</p>
    <?php if ($editor['error'] !== ''): ?><p class="error" role="alert"><?= h($editor['error']) ?></p><?php endif; ?>
    <p id="blog-page-order-status" data-order-status role="status" aria-atomic="true"><?= h($editor['notice']) ?></p>

    <ol id="blog-page-list" class="admin-sort-list">
      <?php $total = count($items); ?>
      <?php foreach ($items as $index => $item): ?>
        <?php $row = $item['row']; ?>
        <?php if ($item['type'] === 'page'): ?>
          <?php $isMuted = $row['publication_state'] !== 'published'; ?>
          <?php $publicPath = $isMuted ? '' : pagePublicPath($row + ['blog_id' => $blog['id'], 'blog_slug' => $blog['slug']]); ?>
        <?php else: ?>
          <?php $publicPath = navigationLinkHref($row); ?>
          <?php $isMuted = (int)($row['is_active'] ?? 0) !== 1 || $publicPath === '' || trim((string)$row['title']) === ''; ?>
        <?php endif; ?>
        <li class="admin-sort-item<?= $isMuted ? ' admin-sort-item--muted' : '' ?>"
            data-sort-id="<?= h((string)$item['key']) ?>"
            tabindex="-1">
          <div class="admin-sort-item__body">
            <strong><?= h((string)$item['title']) ?></strong>
            <?php if ($item['type'] === 'page'): ?>
              <br><small class="table-meta">Statická stránka · <?= h((string)$row['slug']) ?></small>
              <?php if ($isMuted): ?>
                <br><small class="table-meta"><?= h(pagePublicationLabel((string)$row['publication_state'])) ?></small>
              <?php endif; ?>
            <?php else: ?>
              <br><small class="table-meta">Externí odkaz · <?= h((string)$row['url']) ?></small>
              <?php if ((int)($row['is_active'] ?? 0) !== 1): ?>
                <br><small class="table-meta">Vypnutý odkaz</small>
              <?php elseif ($publicPath === ''): ?>
                <br><small class="table-meta">Neplatná adresa odkazu</small>
              <?php endif; ?>
              <?php if ((int)($row['target_blank'] ?? 0) === 1): ?>
                <br><small class="table-meta">Otevírá se v novém okně</small>
              <?php endif; ?>
            <?php endif; ?>
          </div>
          <button type="submit" class="btn blog-page-move-up" name="move" value="up:<?= h((string)$item['key']) ?>" data-move="up"<?= $index === 0 ? ' disabled aria-disabled="true"' : ' aria-disabled="false"' ?>>
            <span aria-hidden="true">↑</span> Nahoru<span class="sr-only"> v pořadí: <?= h((string)$item['title']) ?></span>
          </button>
          <button type="submit" class="btn blog-page-move-down" name="move" value="down:<?= h((string)$item['key']) ?>" data-move="down"<?= $index === $total - 1 ? ' disabled aria-disabled="true"' : ' aria-disabled="false"' ?>>
            <span aria-hidden="true">↓</span> Dolů<span class="sr-only"> v pořadí: <?= h((string)$item['title']) ?></span>
          </button>
          <?php if ($item['type'] === 'page'): ?>
            <a href="<?= BASE_URL ?>/admin/page_form.php?id=<?= (int)$row['id'] ?>&amp;redirect=<?= rawurlencode($returnUrl) ?>" class="btn">Upravit stránku<span class="sr-only">: <?= h((string)$item['title']) ?></span></a>
          <?php else: ?>
            <a href="<?= BASE_URL ?>/admin/blog_pages.php?blog_id=<?= (int)$blog['id'] ?>&amp;edit_link=<?= (int)$row['id'] ?>#blog-nav-link-form" class="btn">Upravit odkaz<span class="sr-only">: <?= h((string)$item['title']) ?></span></a>
          <?php endif; ?>
          <?php if ($publicPath !== ''): ?>
            <a href="<?= h($publicPath) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<span class="sr-only">: <?= h((string)$item['title']) ?></span><?= newWindowLinkSrOnlySuffix() ?></a>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ol>

    <div class="admin-action-row">
      <button type="submit" class="btn">Uložit pořadí</button>
    </div>
    </fieldset>
  </form>
<?php endif; ?>

<script src="<?= h(BASE_URL . '/admin/assets/navigation.js?v=' . rawurlencode(KORA_VERSION)) ?>" nonce="<?= cspNonce() ?>"></script>
<?php adminFooter(); ?>
