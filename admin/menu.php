<?php
/**
 * Správa navigace – jednotné řazení modulů, statických stránek, blogů a formulářů.
 */
require_once __DIR__ . '/layout.php';
requireCapability('settings_manage', 'Přístup odepřen.');

require_once dirname(__DIR__) . '/lib/navigation_admin.php';
requireHttpMethods(['GET', 'HEAD', 'POST']);
$pdo = db_connect();

$linkError = '';
$linkFieldErrors = [];
$linkFieldErrorMessages = [
    'title' => 'Doplňte krátký název odkazu, například Kontakt.',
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
            $linkError = 'Externí odkaz navigace nejde uložit bez názvu. U pole Název odkazu je konkrétní nápověda.';
            $linkFieldErrors[] = 'title';
        } elseif ($safeUrl === '') {
            $linkError = 'Adresa externího odkazu navigace není použitelná. U pole Adresa odkazu je konkrétní nápověda.';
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
                    saveNavigationLink($pdo, null, $linkForm, $linkReview);
                    header('Location: ' . BASE_URL . '/admin/menu.php' . '?link_saved=1');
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
        if ($linkId === null) {
            header('Location: ' . BASE_URL . '/admin/menu.php?delete_error=not_found');
            exit;
        }

        $deleteLinkStmt = $pdo->prepare(
            "SELECT id, title, url
             FROM cms_nav_links
             WHERE id = ? AND blog_id IS NULL
             LIMIT 1"
        );
        $deleteLinkStmt->execute([$linkId]);
        $linkForDelete = $deleteLinkStmt->fetch() ?: null;
        if (!$linkForDelete) {
            header('Location: ' . BASE_URL . '/admin/menu.php?delete_error=not_found');
            exit;
        }

        $confirmFieldName = 'confirm_nav_link_delete_' . $linkId;
        $deleteConfirmed = ($_POST[$confirmFieldName] ?? null) === '1';
        if (!$deleteConfirmed) {
            header('Location: ' . appendUrlQuery(BASE_URL . '/admin/menu.php', [
                'edit_link' => $linkId,
                'delete_error' => 'confirm_required',
                'delete_error_id' => $linkId,
            ]) . '#nav-link-delete-form');
            exit;
        }

        try {
            $pdo->beginTransaction();
            $savedOrder = lockNavigationScope($pdo, null);
            checkNavigationLink($pdo, null, $linkId, $linkReview);
            $deleteStmt = $pdo->prepare("DELETE FROM cms_nav_links WHERE id = ? AND blog_id IS NULL");
            $deleteStmt->execute([$linkId]);
            if ($deleteStmt->rowCount() !== 1) {
                throw new RuntimeException('Externí odkaz hlavní navigace se během mazání změnil.');
            }

            if ($savedOrder !== '') {
                $filteredOrder = array_values(array_filter(
                    explode(',', $savedOrder),
                    static fn (string $key): bool => $key !== 'link:' . $linkId
                ));
                saveSetting('nav_order_unified', implode(',', $filteredOrder));
            }
            logAction('nav_link_delete', 'id=' . $linkId);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e instanceof DomainException) {
                header('Location: ' . BASE_URL . '/admin/menu.php' . '?delete_error=changed');
                exit;
            }
            koraLog('error', 'main navigation link deletion failed', [
                'link_id' => $linkId,
                'exception' => $e,
            ]);
            header('Location: ' . appendUrlQuery(BASE_URL . '/admin/menu.php', [
                'edit_link' => $linkId,
                'delete_error' => 'failed',
                'delete_error_id' => $linkId,
            ]) . '#nav-link-delete-form');
            exit;
        }

        header('Location: ' . BASE_URL . '/admin/menu.php?link_deleted=1');
        exit;
    } elseif ($action !== 'reorder') {
        $linkError = 'Neznámá akce. Nic se neuložilo. Obnovte seznam.';
    }
}

$editLinkId = inputInt('get', 'edit_link');
if ($linkError === '' && isset($_GET['edit_link']) && $action === '') {
    $editLink = $editLinkId === null ? null : navigationLinkRecord($pdo, null, $editLinkId);
    if ($editLink) {
        $linkForm = $editLink;
        $linkReview = navigationLinkReview($editLink);
    } else {
        $linkError = 'Odkaz v této navigaci neexistuje. Obnovte seznam.';
    }
}

$linkDeleteConfirmField = 'confirm_nav_link_delete_' . (int)$linkForm['id'];
$linkDeleteConfirmId = 'confirm-nav-link-delete-' . (int)$linkForm['id'];
$linkDeleteReviewId = 'nav-link-delete-review-' . (int)$linkForm['id'];
$linkDeleteFieldErrorId = 'confirm-nav-link-delete-' . (int)$linkForm['id'] . '-error';
$linkDeleteErrorMessage = match ($linkDeleteErrorCode) {
    'confirm_required' => 'Externí odkaz nelze trvale smazat bez potvrzení. U pole Potvrzení trvalého smazání je konkrétní nápověda.',
    'failed' => 'Externí odkaz se nepodařilo smazat. Odkaz i pořadí navigace zůstaly beze změny; zkontrolujte údaje a zkuste akci znovu.',
    'changed' => 'Odkaz se mezitím změnil. Nic se nesmazalo. Zkontrolujte aktuální údaje v seznamu.',
    'not_found' => 'Externí odkaz pro smazání nebyl nalezen v hlavní navigaci. Obnovte přehled a vyberte existující odkaz.',
    default => '',
};
$linkDeleteErrorVisible = $linkDeleteErrorMessage !== ''
    && ($linkDeleteErrorCode === 'not_found' || $linkDeleteErrorId === (int)$linkForm['id']);
$linkDeleteConfirmError = $linkDeleteErrorVisible && $linkDeleteErrorCode === 'confirm_required';
$linkDeleteErrorFields = $linkDeleteConfirmError ? [$linkDeleteConfirmField] : [];

$loadItems = static function () use ($pdo): array {
    $navItems = [];

    $moduleMap = navModuleDefaults();
    foreach (array_keys($moduleMap) as $mKey) {
        if ($mKey === 'blog') {
            foreach (getAllBlogs() as $blogEntry) {
                $blogId = (int)($blogEntry['id'] ?? 0);
                $blogNav = (int)($blogEntry['show_in_nav'] ?? 1) === 1;
                $navItems[] = [
                    'key' => 'blog:' . $blogId,
                    'type' => 'blog',
                    'id' => $blogId,
                    'label' => (string)$blogEntry['name'],
                    'sublabel' => 'Blog' . (!$blogNav ? ' · mimo navigaci' : ''),
                    'enabled' => isModuleEnabled('blog') && $blogNav,
                    'manage_url' => BASE_URL . '/admin/blogs.php',
                    'manage_label' => 'Správa blogů',
                ];
            }
            continue;
        }

        $navItems[] = [
            'key' => 'module:' . $mKey,
            'type' => 'module',
            'id' => $mKey,
            'label' => $moduleMap[$mKey][1],
            'sublabel' => 'Modul',
            'enabled' => isModuleEnabled($mKey),
            'manage_url' => BASE_URL . '/admin/settings_modules.php',
            'manage_label' => 'Správa modulů',
        ];
    }

    $pageStateSql = pagePublicationStateSql(true);
    $pages = $pdo->query(
        "SELECT id, title, slug, show_in_nav, {$pageStateSql} AS publication_state
         FROM cms_pages p
         WHERE blog_id IS NULL AND deleted_at IS NULL
         ORDER BY nav_order, title, id"
    )->fetchAll();
    foreach ($pages as $pageRow) {
        $pageId = (int)$pageRow['id'];
        $enabled = (int)$pageRow['show_in_nav'] === 1 && $pageRow['publication_state'] === 'published';
        $navItems[] = [
            'key' => 'page:' . $pageId,
            'type' => 'page',
            'id' => $pageId,
            'label' => (string)$pageRow['title'],
            'sublabel' => 'Stránka'
                . ((int)$pageRow['show_in_nav'] !== 1 ? ' · mimo navigaci' : '')
                . ($pageRow['publication_state'] !== 'published' ? ' · ' . pagePublicationLabel((string)$pageRow['publication_state']) : ''),
            'enabled' => $enabled,
            'manage_url' => BASE_URL . '/admin/page_form.php?id=' . $pageId
                . '&redirect=' . rawurlencode(BASE_URL . '/admin/menu.php'),
            'manage_label' => 'Upravit stránku',
        ];
    }

    $forms = $pdo->query(
        "SELECT id, title, slug, show_in_nav, is_active
         FROM cms_forms
         ORDER BY title, id"
    )->fetchAll();
    foreach ($forms as $formRow) {
        $formId = (int)$formRow['id'];
        $enabled = formVisibleInPublicNavigation($formRow);
        $navItems[] = [
            'key' => 'form:' . $formId,
            'type' => 'form',
            'id' => $formId,
            'label' => (string)$formRow['title'],
            'sublabel' => implode(' · ', formPublicNavigationStatusParts($formRow)),
            'enabled' => $enabled,
            'manage_url' => BASE_URL . '/admin/form_form.php?id=' . $formId,
            'manage_label' => 'Upravit formulář',
        ];
    }

    $navigationLinks = loadNavigationLinks($pdo, null, false, $pdo->inTransaction());
    foreach ($navigationLinks as $linkRow) {
        $linkId = (int)$linkRow['id'];
        $safeUrl = navigationLinkHref($linkRow);
        $enabled = (int)($linkRow['is_active'] ?? 0) === 1 && $safeUrl !== '' && trim((string)$linkRow['title']) !== '';
        $navItems[] = [
            'key' => 'link:' . $linkId,
            'type' => 'link',
            'id' => $linkId,
            'label' => trim((string)$linkRow['title']) !== '' ? (string)$linkRow['title'] : 'Odkaz bez názvu',
            'sublabel' => 'Externí odkaz · ' . (string)$linkRow['url']
                . ((int)($linkRow['is_active'] ?? 0) !== 1 ? ' · vypnutý' : '')
                . ($safeUrl === '' ? ' · neplatná adresa' : '')
                . ((int)($linkRow['target_blank'] ?? 0) === 1 ? ' · nové okno' : ''),
            'enabled' => $enabled,
            'manage_url' => BASE_URL . '/admin/menu.php?edit_link=' . $linkId . '#nav-link-form',
            'manage_label' => 'Upravit odkaz',
        ];
    }

    $itemsByKey = array_column($navItems, null, 'key');
    $orderedKeys = siteNavigationOrder(array_keys($itemsByKey), getSetting('nav_order_unified', ''), navModuleOrder());
    return array_map(static fn (string $key): array => $itemsByKey[$key], $orderedKeys);
};

$editor = navigationOrderEditor(
    $pdo,
    null,
    $loadItems,
    $action === 'reorder',
    BASE_URL . '/admin/menu.php?saved=1'
);
$navItems = $editor['items'];

adminHeader('Navigace webu');
?>

<?php if ($action === '' && isset($_GET['saved'])): ?>
  <p class="success" role="status">Pořadí navigace bylo uloženo.</p>
<?php endif; ?>
<?php if ($action === '' && isset($_GET['link_saved'])): ?>
  <p class="success" role="status">Externí odkaz byl uložen.</p>
<?php endif; ?>
<?php if ($action === '' && isset($_GET['link_deleted'])): ?>
  <p class="success" role="status" aria-atomic="true">Externí odkaz byl smazán.</p>
<?php endif; ?>
<?php if (isset($_GET['module_positions'])): ?>
  <p class="success" role="status">Pozice modulů se nyní spravují společně s celou navigací. Původní formulář pořadí nezměnil.</p>
<?php endif; ?>
<?php if (isset($_GET['page_positions'])): ?>
  <p class="success" role="status">Pořadí statických stránek se nyní spravuje tady společně s moduly a blogy.</p>
<?php endif; ?>
<?php if ($linkDeleteErrorMessage !== '' && (int)$linkForm['id'] === 0): ?>
  <p class="error" role="alert" aria-atomic="true"><?= h($linkDeleteErrorMessage) ?></p>
<?php endif; ?>

<p class="admin-description">Tady určujete skutečné pořadí hlavní navigace webu napříč moduly, blogy, formuláři, externími odkazy a statickými stránkami. Položky označené jako mimo navigaci nebo nezveřejněné tu zůstávají kvůli přehledu, ale návštěvníkům se teď nezobrazí.</p>

<form method="post" id="nav-link-form" tabindex="-1" class="form-card" novalidate<?= $linkError !== '' ? ' aria-describedby="nav-link-error"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <input type="hidden" name="action" value="save_link">
  <input type="hidden" name="link_id" value="<?= (int)$linkForm['id'] ?>">
  <input type="hidden" name="link_review" value="<?= h($linkReview) ?>">
  <fieldset>
    <legend><?= (int)$linkForm['id'] > 0 ? 'Upravit externí odkaz' : 'Přidat externí odkaz' ?></legend>
    <?php if ($linkError !== ''): ?>
      <p id="nav-link-error" class="error" role="alert" aria-atomic="true"><?= h($linkError) ?></p>
    <?php endif; ?>

    <label for="nav-link-title">Název odkazu <span aria-hidden="true">*</span><span class="sr-only">(povinné)</span></label>
    <input type="text" id="nav-link-title" name="title" value="<?= h((string)$linkForm['title']) ?>" required aria-required="true" maxlength="255"
           <?= adminFieldAttributes('title', $linkFieldErrors, [], ['nav-link-title-help']) ?>>
    <small id="nav-link-title-help" class="field-help">Název se zobrazí v hlavní navigaci jako text odkazu.</small>
    <?php adminRenderFieldError('title', $linkFieldErrors, [], $linkFieldErrorMessages['title']); ?>

    <label for="nav-link-url">Adresa odkazu <span aria-hidden="true">*</span><span class="sr-only">(povinné)</span></label>
    <input type="text" inputmode="url" id="nav-link-url" name="url" value="<?= h((string)$linkForm['url']) ?>" required aria-required="true" maxlength="1000"
           <?= adminFieldAttributes('url', $linkFieldErrors, [], ['nav-link-url-help']) ?>>
    <small id="nav-link-url-help" class="field-help">Použijte úplnou adresu začínající <code>https://</code> nebo interní cestu webu, například <code>/kontakt</code>.</small>
    <?php adminRenderFieldError('url', $linkFieldErrors, [], $linkFieldErrorMessages['url']); ?>

    <label for="nav-link-alt">Popis pro čtečky obrazovky</label>
    <input type="text" id="nav-link-alt" name="alt_text" value="<?= h((string)$linkForm['alt_text']) ?>" maxlength="255" <?= adminFieldAttributes('alt_text', $linkFieldErrors, [], ['nav-link-alt-help']) ?>>
    <small id="nav-link-alt-help" class="field-help">Volitelné. Použije se jako přístupný popis odkazu, ne jako HTML <code>alt</code> atribut.</small>
    <?php adminRenderFieldError('alt_text', $linkFieldErrors, [], $linkFieldErrorMessages['alt_text'] ?? 'Zkontrolujte popis odkazu.'); ?>

    <label><input type="checkbox" name="target_blank" value="1"<?= (int)$linkForm['target_blank'] === 1 ? ' checked' : '' ?>> Otevřít v novém okně</label>
    <label><input type="checkbox" name="is_active" value="1"<?= (int)$linkForm['is_active'] === 1 ? ' checked' : '' ?>> Zobrazit odkaz v navigaci</label>

    <div class="button-row admin-action-row">
      <button type="submit" class="btn"><?= (int)$linkForm['id'] > 0 ? 'Uložit odkaz' : 'Přidat odkaz' ?></button>
      <?php if ((int)$linkForm['id'] > 0): ?>
        <a href="<?= BASE_URL ?>/admin/menu.php#nav-link-form" class="button-secondary">Zrušit úpravu</a>
      <?php endif; ?>
    </div>
  </fieldset>
</form>

<?php if ((int)$linkForm['id'] > 0 && $linkError === ''): ?>
  <form method="post" id="nav-link-delete-form" class="form-card" novalidate<?= $linkDeleteErrorVisible ? ' aria-describedby="nav-link-delete-error"' : '' ?>>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="action" value="delete_link">
    <input type="hidden" name="link_id" value="<?= (int)$linkForm['id'] ?>">
    <input type="hidden" name="link_review" value="<?= h($linkReview) ?>">
    <fieldset>
      <legend>Kontrola trvalého smazání externího odkazu</legend>

      <?php if ($linkDeleteErrorVisible): ?>
        <p id="nav-link-delete-error" class="error" role="alert" aria-atomic="true"><?= h($linkDeleteErrorMessage) ?></p>
      <?php endif; ?>

      <dl class="admin-summary-list">
        <dt>Odkaz</dt>
        <dd><?= h((string)$linkForm['title']) ?></dd>
        <dt>Cílová adresa</dt>
        <dd><code><?= h((string)$linkForm['url']) ?></code></dd>
        <dt>Stav v navigaci</dt>
        <dd><?= (int)$linkForm['is_active'] === 1 ? 'Zobrazený' : 'Vypnutý' ?><?= (int)$linkForm['target_blank'] === 1 ? ', otevírá se v novém okně' : '' ?></dd>
      </dl>

      <p id="<?= h($linkDeleteReviewId) ?>" class="admin-description admin-description--muted">Odkaz bude trvale odstraněn z hlavní navigace i uloženého pořadí. Tato akce nepoužívá Koš a nelze ji obnovit.</p>
      <label for="<?= h($linkDeleteConfirmId) ?>" class="admin-checkbox-label">
        <input type="checkbox" id="<?= h($linkDeleteConfirmId) ?>" name="<?= h($linkDeleteConfirmField) ?>" value="1" required aria-required="true"<?= adminFieldAttributes($linkDeleteConfirmField, $linkDeleteErrorFields, [], [$linkDeleteReviewId], $linkDeleteFieldErrorId) ?>>
        Potvrzuji trvalé smazání tohoto externího odkazu z hlavní navigace.
      </label>
      <?php adminRenderFieldError($linkDeleteConfirmField, $linkDeleteErrorFields, [], 'Před smazáním potvrďte, že jste zkontrolovali název, cílovou adresu a dopad na hlavní navigaci.', $linkDeleteFieldErrorId); ?>

      <div class="button-row admin-action-row">
        <button type="submit" class="btn btn-danger">Trvale smazat externí odkaz</button>
        <a href="<?= BASE_URL ?>/admin/menu.php#nav-link-form" class="button-secondary">Zrušit smazání</a>
      </div>
    </fieldset>
  </form>
<?php endif; ?>

<form method="post" novalidate data-navigation-order action="<?= h(BASE_URL . '/admin/menu.php') ?>#nav-order">
  <fieldset aria-describedby="nav-order-help">
    <legend id="nav-order" tabindex="-1">Pořadí hlavní navigace</legend>
    <input type="hidden" name="order_review" value="<?= h($editor['review']) ?>">
    <input type="hidden" name="order" value="<?= h(implode(',', array_column($navItems, 'key'))) ?>">
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <input type="hidden" name="action" value="reorder">
  <p id="nav-order-help" class="field-help field-help--flush">Použijte tlačítka Nahoru a Dolů. S JavaScriptem můžete také přetahovat myší nebo použít Ctrl a šipku nahoru či dolů. Změny se na webu projeví až po volbě Uložit pořadí.</p>
  <?php if ($editor['error'] !== ''): ?><p class="error" role="alert"><?= h($editor['error']) ?></p><?php endif; ?>
  <p id="nav-order-status" data-order-status role="status" aria-atomic="true"><?= h($editor['notice']) ?></p>
  <ol class="admin-sort-list" id="nav-list" data-sortable="nav_unified">
    <?php $total = count($navItems); ?>
    <?php foreach ($navItems as $index => $item): ?>
      <li class="admin-sort-item<?= !$item['enabled'] ? ' admin-sort-item--muted' : '' ?>"
          data-sort-id="<?= h($item['key']) ?>"
          tabindex="-1">
        <div class="admin-sort-item__body">
          <strong><?= h($item['label']) ?></strong>
          <br><small class="table-meta"><?= h($item['sublabel']) ?><?= !$item['enabled'] ? ' · na webu se teď nezobrazí' : '' ?></small>
        </div>

        <button type="submit" class="btn nav-move-up" name="move" value="up:<?= h((string)$item['key']) ?>" data-move="up"
                <?= $index === 0 ? 'disabled aria-disabled="true"' : 'aria-disabled="false"' ?>>
          <span aria-hidden="true">↑</span> Nahoru<span class="sr-only"> v pořadí: <?= h($item['label']) ?></span>
        </button>
        <button type="submit" class="btn nav-move-down" name="move" value="down:<?= h((string)$item['key']) ?>" data-move="down"
                <?= $index === $total - 1 ? 'disabled aria-disabled="true"' : 'aria-disabled="false"' ?>>
          <span aria-hidden="true">↓</span> Dolů<span class="sr-only"> v pořadí: <?= h($item['label']) ?></span>
        </button>
        <a href="<?= h($item['manage_url']) ?>" class="btn"><?= h($item['manage_label']) ?><span class="sr-only">: <?= h($item['label']) ?></span></a>
      </li>
    <?php endforeach; ?>
  </ol>

  <div class="button-row admin-action-row">
    <button type="submit" class="btn">Uložit pořadí</button>
  </div>
  </fieldset>
</form>

<script src="<?= h(BASE_URL . '/admin/assets/navigation.js?v=' . rawurlencode(KORA_VERSION)) ?>" nonce="<?= cspNonce() ?>"></script>
<?php adminFooter(); ?>
