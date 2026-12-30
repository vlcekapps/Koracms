<?php
require_once __DIR__ . '/layout.php';
requireCapability('settings_manage', 'Přístup odepřen. Pro správu přesměrování nemáte potřebné oprávnění.');
requireHttpMethods(['GET', 'HEAD', 'POST']);

$pdo = db_connect();
$base = BASE_URL . '/admin/redirects.php';
$rawSearch = $_GET['q'] ?? '';
$search = is_string($rawSearch) && mb_check_encoding($rawSearch, 'UTF-8') ? trim($rawSearch) : '';
$filterErrors = [];
if (!is_string($rawSearch) || !mb_check_encoding($rawSearch, 'UTF-8') || mb_strlen($search) > 500) {
    $filterErrors[] = 'redirect-search';
}
if (!in_array($_GET['typ'] ?? '', ['', '301', '302'], true)) {
    $filterErrors[] = 'redirect-type';
}
$type = in_array($_GET['typ'] ?? null, ['301', '302'], true) ? (int)$_GET['typ'] : 0;
$page = inputInt('get', 'strana') ?? 1;
$filters = ['q' => $search, 'typ' => $type ?: null];
$listUrlForPage = static fn (int $number): string => !$filterErrors
    ? internalRedirectTarget(appendUrlQuery($base, $filters + ['strana' => $number > 1 ? $number : null]), $base)
    : $base;
$listUrl = $listUrlForPage($page);
$editId = inputInt('get', 'edit');
$success = '';
$finish = static function (array $result) use ($listUrl, $base): void {
    $target = internalRedirectTarget(appendUrlQuery($listUrl, $result), $base);
    $_SESSION['redirects_saved'] = ['target' => $target, 'expires' => time() + 120];
    header('Location: ' . $target);
};
$error = '';
$redirectDeleteError = '';
$redirectDeleteErrorId = null;
$redirectDeleteErrorFields = [];
$redirectFieldErrors = [];
$redirectFieldErrorMessages = [
    'old_path' => 'Zadejte interní cestu bez domény, která začíná jedním lomítkem, například /stara-stranka.',
    'new_path' => 'Zadejte interní cestu začínající lomítkem, nebo úplnou http/https adresu bez přihlašovacích údajů.',
    'status_code' => 'Vyberte trvalé přesměrování 301 nebo dočasné 302.',
];
$emptyForm = ['old_path' => '', 'new_path' => '', 'status_code' => 301];
$redirectForm = $emptyForm;
$review = '';
$conflict = false;
$readRule = static function (int $id, bool $lock = false) use ($pdo): ?array {
    $stmt = $pdo->prepare('SELECT id, old_path, new_path, status_code FROM cms_redirects WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''));
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
};
$staleMessage = 'Přesměrování se mezitím změnilo nebo už neexistuje. Nic se neuložilo. Zkontrolujte aktuální pravidlo v přehledu.';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $read = static fn (string $field): string => is_string($_POST[$field] ?? null) ? trim($_POST[$field], ' ') : '';
    $formAction = $read('form_action');
    $editId = null;
    if ($formAction === 'delete_redirect') {
        $deleteId = inputInt('post', 'delete_id');
        $confirmFieldName = 'confirm_redirect_delete_' . $deleteId;
        if ($deleteId === null) {
            $redirectDeleteError = 'Přesměrování nejde smazat bez platného identifikátoru. Obnovte přehled.';
        } elseif (($_POST[$confirmFieldName] ?? null) !== '1') {
            $redirectDeleteError = 'Přesměrování nejde smazat bez potvrzení kontroly dopadu. U pole Potvrzení smazání je konkrétní nápověda.';
            $redirectDeleteErrorId = $deleteId;
            $redirectDeleteErrorFields[] = $confirmFieldName;
        } else {
            try {
                $pdo->beginTransaction();
                $current = $readRule($deleteId, true);
                if (!$current || !hash_equals(redirectRuleReview($current), $read('review_' . $deleteId))) {
                    $pdo->rollBack();
                    $redirectDeleteError = $staleMessage;
                } else {
                    $pdo->prepare('DELETE FROM cms_redirects WHERE id = ?')->execute([$deleteId]);
                    $pdo->commit();
                    logAction('redirect_delete', 'id=' . $deleteId . ' status=' . (int)$current['status_code']);
                    $finish(['deleted' => 1]);
                    exit;
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $redirectDeleteError = 'Přesměrování se nepodařilo smazat. Obnovte přehled a zkuste to znovu.';
            }
        }
    } elseif (in_array($formAction, ['save_redirect', 'update_redirect'], true)) {
        $updating = $formAction === 'update_redirect';
        $editId = $updating ? inputInt('post', 'update_id') : null;
        $review = $read('rule_review');
        $oldPathInput = $read('old_path');
        $newPathInput = $read('new_path');
        $statusCode = in_array($read('status_code'), ['301', '302'], true) ? (int)$read('status_code') : 0;
        $redirectForm = ['old_path' => $oldPathInput, 'new_path' => $newPathInput, 'status_code' => $statusCode];
        $oldPath = redirectSourcePath($oldPathInput);
        $newPath = storedRedirectTarget($newPathInput, '');
        if ($updating ? $editId === null || inputInt('get', 'edit') !== $editId : isset($_POST['update_id']) || isset($_GET['edit'])) {
            $error = $staleMessage;
            $redirectForm = $emptyForm;
            $editId = null;
        } elseif ($oldPathInput === '') {
            $error = 'Přesměrování nejde uložit bez staré cesty. U pole Stará cesta je konkrétní nápověda.';
            $redirectFieldErrors[] = 'old_path';
        } elseif ($oldPath === '' || mb_strlen($oldPathInput) > 500) {
            $error = 'Stará cesta přesměrování není použitelná. U pole Stará cesta je konkrétní nápověda.';
            $redirectFieldErrors[] = 'old_path';
        } elseif ($newPathInput === '') {
            $error = 'Přesměrování nejde uložit bez nové cesty. U pole Nová cesta je konkrétní nápověda.';
            $redirectFieldErrors[] = 'new_path';
        } elseif ($newPath === '' || mb_strlen($newPath) > 500) {
            $error = 'Nová cesta přesměrování není použitelná. U pole Nová cesta je konkrétní nápověda.';
            $redirectFieldErrors[] = 'new_path';
        } elseif ($oldPath === $newPath) {
            $error = 'Stará a nová cesta přesměrování se nesmí shodovat. U obou polí je konkrétní nápověda.';
            $redirectFieldErrors = ['old_path', 'new_path'];
        } elseif (!$statusCode) {
            $error = 'Typ přesměrování není platný.';
            $redirectFieldErrors[] = 'status_code';
        } else {
            try {
                $pdo->beginTransaction();
                $current = $editId !== null ? $readRule($editId, true) : null;
                if ($updating && (!$current || !hash_equals(redirectRuleReview($current), $review))) {
                    $pdo->rollBack();
                    $error = $staleMessage;
                    $conflict = true;
                    if (!$current) {
                        $editId = null;
                    }
                } elseif (redirectChainBlocked($pdo, $oldPath, $newPath, $editId ?? 0)) {
                    $pdo->rollBack();
                    $error = 'Přesměrování by vytvořilo smyčku nebo neplatnou řadu odkazů.';
                    $redirectFieldErrors = ['new_path'];
                    $redirectFieldErrorMessages['new_path'] = 'Zadejte přímo konečnou adresu, která nevede zpět na starou cestu.';
                } else {
                    if ($editId !== null) {
                        $pdo->prepare('UPDATE cms_redirects SET old_path = ?, new_path = ?, status_code = ? WHERE id = ?')
                            ->execute([$oldPath, $newPath, $statusCode, $editId]);
                        $savedId = $editId;
                    } else {
                        $pdo->prepare('INSERT INTO cms_redirects (old_path, new_path, status_code) VALUES (?, ?, ?)')
                            ->execute([$oldPath, $newPath, $statusCode]);
                        $savedId = (int)$pdo->lastInsertId();
                    }
                    $pdo->commit();
                    logAction($updating ? 'redirect_edit' : 'redirect_add', 'id=' . $savedId . ' status=' . $statusCode);
                    $finish(['saved' => $updating ? 'edit' : 'add']);
                    exit;
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) {
                    $error = 'Přesměrování pro tuto starou cestu už existuje. U pole Stará cesta je konkrétní nápověda.';
                    $redirectFieldErrorMessages['old_path'] = 'Zvolte jinou starou cestu nebo upravte existující přesměrování.';
                    $redirectFieldErrors[] = 'old_path';
                } else {
                    $error = 'Přesměrování se nepodařilo uložit. Zkontrolujte zadané cesty a zkuste to znovu.';
                }
            }
        }
    } else {
        $error = 'Akce formuláře není platná. Vraťte se na stránku přesměrování a použijte dostupné tlačítko.';
    }
} elseif (isset($_GET['edit'])) {
    $current = $editId !== null ? $readRule($editId) : null;
    if ($current) {
        $redirectForm = $current;
        $review = redirectRuleReview($current);
    } else {
        $error = $staleMessage;
        $editId = null;
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET' && !$filterErrors) {
    $receipt = $_SESSION['redirects_saved'] ?? [];
    if (($receipt['expires'] ?? 0) > time() && ($receipt['target'] ?? '') === ($_SERVER['REQUEST_URI'] ?? '')) {
        unset($_SESSION['redirects_saved']);
        $success = ($_GET['deleted'] ?? '') === '1' ? 'Přesměrování smazáno.' : match ($_GET['saved'] ?? '') {
            'edit' => 'Přesměrování uloženo.',
            'add' => 'Přesměrování přidáno.',
            default => '',
        };
    }
}

$conditions = [];
$params = [];
if ($search !== '') {
    $conditions[] = "(old_path LIKE ? ESCAPE '!' OR new_path LIKE ? ESCAPE '!')";
    $needle = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    $params = [$needle, $needle];
}
if ($type) {
    $conditions[] = 'status_code = ?';
    $params[] = $type;
}
$where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
$redirects = [];
if (!$filterErrors) {
    $pager = paginate($pdo, 'SELECT COUNT(*) FROM cms_redirects' . $where, $params, 25);
    $listUrl = $listUrlForPage($pager['page']);
    $list = $pdo->prepare("SELECT id, old_path, new_path, status_code, hit_count FROM cms_redirects{$where}
        ORDER BY old_path, id LIMIT 25 OFFSET {$pager['offset']}");
    $list->execute($params);
    $redirects = $list->fetchAll(PDO::FETCH_ASSOC);
}
$pagerUrl = appendUrlQuery($base, $filters);
$pagerUrl .= str_contains($pagerUrl, '?') ? '&' : '?';
$editUrl = appendUrlQuery($listUrl, ['edit' => $editId]);

adminHeader('Přesměrování (301/302)');
?>
<?php if ($success !== ''): ?><p class="success" role="status" tabindex="-1" autofocus><?= h($success) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p tabindex="-1" autofocus id="redirect-form-error" class="error" role="alert" aria-atomic="true"><?= h($error) ?></p><?php endif; ?>
<?php if ($redirectDeleteError !== ''): ?><p tabindex="-1" autofocus id="redirect-delete-error" class="error" role="alert" aria-atomic="true"><?= h($redirectDeleteError) ?></p><?php endif; ?>

<p class="admin-description">Spravujte přesměrování starých URL na nové. Užitečné po importu obsahu z jiného webu nebo po změně slug adresy.</p>

<?php if ($conflict): ?>
<section aria-labelledby="redirect-draft-heading">
  <h2 id="redirect-draft-heading">Neuložené změny</h2>
  <p>Než se vrátíte k přehledu, zkopírujte si potřebné údaje.</p>
  <dl>
    <dt>Stará cesta</dt><dd><code><?= h($redirectForm['old_path']) ?></code></dd>
    <dt>Nová cesta</dt><dd><code><?= h($redirectForm['new_path']) ?></code></dd>
    <dt>Typ přesměrování</dt><dd><?= (int)$redirectForm['status_code'] ?></dd>
  </dl>
  <?php if ($editId !== null): ?>
    <a href="<?= h($editUrl) ?>" target="_blank" rel="noopener noreferrer">Otevřít aktuální pravidlo č. <?= $editId ?><?= newWindowLinkSrOnlySuffix() ?></a>
  <?php endif; ?>
  <a href="<?= h($listUrl) ?>#redirect-list">Zpět na přehled přesměrování</a>
</section>
<?php else: ?>
<form method="post" action="<?= h($editUrl) ?>" novalidate<?= $error !== '' ? ' aria-describedby="redirect-form-error"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <?php if ($editId !== null): ?>
    <input type="hidden" name="form_action" value="update_redirect">
    <input type="hidden" name="update_id" value="<?= $editId ?>">
    <input type="hidden" name="rule_review" value="<?= h($review) ?>">
  <?php else: ?>
    <input type="hidden" name="form_action" value="save_redirect">
  <?php endif; ?>
  <fieldset>
    <legend><?= $editId === null ? 'Nové přesměrování' : 'Úprava přesměrování č. ' . $editId ?></legend>

    <label for="old_path">Stará cesta <span aria-hidden="true">*</span><span class="sr-only">(povinné)</span></label>
    <input type="text" id="old_path" name="old_path" required aria-required="true" maxlength="500"
           placeholder="/stara-stranka" value="<?= h((string)$redirectForm['old_path']) ?>"
           <?= adminFieldAttributes('old_path', $redirectFieldErrors, [], ['old-path-help']) ?>>
    <small id="old-path-help" class="field-help">Interní cesta bez domény a bez #kotvy, např. <code>/blog/stary-clanek</code>. S parametry se musí shodovat celý dotaz včetně pořadí. Bez parametrů platí pravidlo i pro ostatní dotazy. Nepoužívejte osobní údaje ani přístupové kódy.</small>
    <?php adminRenderFieldError('old_path', $redirectFieldErrors, [], $redirectFieldErrorMessages['old_path']); ?>

    <label for="new_path">Nová cesta <span aria-hidden="true">*</span><span class="sr-only">(povinné)</span></label>
    <input type="text" id="new_path" name="new_path" required aria-required="true" maxlength="500"
           placeholder="/nova-stranka" value="<?= h((string)$redirectForm['new_path']) ?>"
           <?= adminFieldAttributes('new_path', $redirectFieldErrors, [], ['new-path-help']) ?>>
    <small id="new-path-help" class="field-help">Interní cesta nebo úplná adresa začínající <code>http://</code> či <code>https://</code>, např. <code>/blog/novy-clanek</code>.</small>
    <?php adminRenderFieldError('new_path', $redirectFieldErrors, [], $redirectFieldErrorMessages['new_path']); ?>

    <label for="status_code">Typ přesměrování</label>
    <select id="status_code" name="status_code" class="admin-input-auto"<?= adminFieldAttributes('status_code', $redirectFieldErrors, [], ['status-code-help']) ?>>
      <?php if (!$redirectForm['status_code']): ?><option value="" selected>Vyberte typ</option><?php endif; ?>
      <option value="301"<?= (int)$redirectForm['status_code'] === 301 ? ' selected' : '' ?>>301 – Trvalé</option>
      <option value="302"<?= (int)$redirectForm['status_code'] === 302 ? ' selected' : '' ?>>302 – Dočasné</option>
    </select>
    <?php adminRenderFieldError('status_code', $redirectFieldErrors, [], $redirectFieldErrorMessages['status_code']); ?>
    <small id="status-code-help" class="field-help">301 je vhodné pro trvalý přesun obsahu (vyhledávače přenesou hodnocení). 302 pro dočasné přesměrování.</small>

    <button type="submit" class="btn admin-action-row"><?= $editId === null ? 'Přidat přesměrování' : 'Uložit změny' ?></button>
    <?php if ($editId !== null): ?><a href="<?= h($listUrl) ?>#redirect-list">Zrušit úpravu</a><?php endif; ?>
  </fieldset>
</form>
<?php endif; ?>

<h2 id="redirect-list" tabindex="-1">Přehled přesměrování</h2>
<form method="get" action="<?= h($base) ?>#redirect-list" role="search" aria-labelledby="redirect-filter-title">
  <fieldset class="admin-filter-fieldset button-row button-row--baseline admin-stack-sm">
    <legend id="redirect-filter-title">Filtrování přesměrování</legend>
    <label for="redirect-search">Hledat ve staré nebo nové cestě</label>
    <input type="search" name="q" id="redirect-search" maxlength="500" value="<?= h($search) ?>"<?= adminFieldAttributes('redirect-search', $filterErrors, []) ?>>
    <?php adminRenderFieldError('redirect-search', $filterErrors, [], 'Zadejte jeden hledaný výraz o délce nejvýše 500 znaků.'); ?>
    <label for="redirect-type">Typ</label>
    <select name="typ" id="redirect-type" class="admin-input-auto"<?= adminFieldAttributes('redirect-type', $filterErrors, []) ?>>
      <option value="">Všechny typy</option>
      <option value="301"<?= $type === 301 ? ' selected' : '' ?>>301 – Trvalé</option>
      <option value="302"<?= $type === 302 ? ' selected' : '' ?>>302 – Dočasné</option>
    </select>
    <?php adminRenderFieldError('redirect-type', $filterErrors, [], 'Vyberte typ 301, 302 nebo Všechny typy.'); ?>
    <button class="btn" type="submit">Použít filtr</button>
    <?php if ($search !== '' || $type || $filterErrors): ?><a href="<?= h($base) ?>#redirect-list">Zrušit filtr</a><?php endif; ?>
  </fieldset>
</form>
<?php if ($filterErrors): ?>
  <p class="error" role="alert">Pro zobrazení přesměrování opravte nebo zrušte filtr.</p>
<?php elseif (empty($redirects)): ?>
  <p><?= $search !== '' || $type ? 'Zvolenému filtru neodpovídá žádné přesměrování.' : 'Zatím tu nejsou žádná přesměrování.' ?></p>
<?php else: ?>
  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="redirects-table-caption">
  <table>
    <caption id="redirects-table-caption">Přehled přesměrování. Počet: <?= $pager['total'] ?>, strana <?= $pager['page'] ?> z <?= $pager['totalPages'] ?>.</caption>
    <thead>
      <tr>
        <th scope="col">Stará cesta</th>
        <th scope="col">Nová cesta</th>
        <th scope="col">Typ</th>
        <th scope="col">Přístupy</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($redirects as $r): ?>
      <?php
        $redirectId = (int)$r['id'];
        $redirectDeleteConfirmField = 'confirm_redirect_delete_' . $redirectId;
        $redirectDeleteConfirmId = 'confirm-redirect-delete-' . $redirectId;
        $redirectDeleteReviewId = 'redirect-delete-review-' . $redirectId;
        $redirectDeleteFieldErrorId = 'confirm-redirect-delete-' . $redirectId . '-error';
        $redirectDeleteHasError = $redirectDeleteErrorId === $redirectId;
        ?>
      <tr>
        <th scope="row"><code><?= h((string)$r['old_path']) ?></code></th>
        <td><code><?= h((string)$r['new_path']) ?></code></td>
        <td><?= (int)$r['status_code'] ?></td>
        <td><?= (int)$r['hit_count'] ?></td>
        <td class="actions">
          <?php if ($editId !== $redirectId): ?>
            <a href="<?= h(appendUrlQuery($listUrl, ['edit' => $redirectId])) ?>" class="btn">Upravit<span class="sr-only"> přesměrování <?= h((string)$r['old_path']) ?></span></a>
            <form method="post" action="<?= h($listUrl) ?>" class="admin-inline-form" novalidate<?= $redirectDeleteHasError ? ' aria-describedby="redirect-delete-error"' : '' ?>>
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="form_action" value="delete_redirect">
              <input type="hidden" name="review_<?= $redirectId ?>" value="<?= h(redirectRuleReview($r)) ?>">
              <input type="hidden" name="delete_id" value="<?= $redirectId ?>">
              <fieldset class="admin-inline-fieldset">
                <legend class="sr-only">Smazání přesměrování <?= h((string)$r['old_path']) ?></legend>
                <p id="<?= h($redirectDeleteReviewId) ?>" class="field-help field-help--flush">
                  Smazání ukončí přesměrování této staré cesty na novou. Zkontrolujte řádek před potvrzením.
                </p>
                <label for="<?= h($redirectDeleteConfirmId) ?>" class="admin-checkbox-label">
                  <input
                    type="checkbox"
                    id="<?= h($redirectDeleteConfirmId) ?>"
                    name="<?= h($redirectDeleteConfirmField) ?>"
                    value="1"
                    required
                    aria-required="true"<?= adminFieldAttributes($redirectDeleteConfirmField, $redirectDeleteErrorFields, [], [$redirectDeleteReviewId], $redirectDeleteFieldErrorId) ?>>
                  Potvrzuji smazání<span class="sr-only"> přesměrování <?= h((string)$r['old_path']) ?></span>.
                </label>
                <?php adminRenderFieldError($redirectDeleteConfirmField, $redirectDeleteErrorFields, [], 'Před smazáním přesměrování potvrďte, že jste zkontrolovali starou i novou cestu a dopad na veřejné URL.', $redirectDeleteFieldErrorId); ?>
                <button type="submit" class="btn btn-danger"
                        data-confirm="Smazat přesměrování? Veřejná stará URL přestane návštěvníky převádět na novou adresu.">Smazat<span class="sr-only"> přesměrování <?= h((string)$r['old_path']) ?></span></button>
              </fieldset>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?= renderPager($pager['page'], $pager['totalPages'], $pagerUrl, 'Stránkování přesměrování', 'Předchozí stránka', 'Další stránka', 'redirect-list') ?>
<?php endif; ?>

<?php adminFooter(); ?>
