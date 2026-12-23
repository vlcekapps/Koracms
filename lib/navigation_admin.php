<?php

declare(strict_types=1);

/** @param array<string,mixed> $link */
function navigationLinkReview(array $link): string
{
    return hash('sha256', serialize([
        (int)$link['id'], (int)($link['blog_id'] ?? 0), (string)$link['title'], (string)$link['url'],
        (string)$link['alt_text'], (int)$link['is_active'], (int)$link['target_blank'],
    ]));
}

/** @return array<string,mixed>|null */
function navigationLinkRecord(PDO $pdo, ?int $blogId, int $id, bool $lock = false): ?array
{
    $scope = $blogId === null ? 'blog_id IS NULL' : 'blog_id = ?';
    $stmt = $pdo->prepare("SELECT id, title, url, blog_id, alt_text, target_blank, is_active FROM cms_nav_links
        WHERE id = ? AND {$scope}" . ($lock ? ' FOR UPDATE' : ''));
    $stmt->execute($blogId === null ? [$id] : [$id, $blogId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Serialize order writes and link mutations even before the first unified menu has been saved.
function lockNavigationScope(PDO $pdo, ?int $blogId): string
{
    if ($blogId !== null) {
        $stmt = $pdo->prepare('SELECT id FROM cms_blogs WHERE id = ? FOR UPDATE');
        $stmt->execute([$blogId]);
        if (!$stmt->fetchColumn()) {
            throw new DomainException('Blog už neexistuje.');
        }
        return '';
    }
    $pdo->exec("INSERT INTO cms_settings (`key`, value) VALUES ('nav_order_unified', '')
        ON DUPLICATE KEY UPDATE `key` = `key`");
    return (string)$pdo->query("SELECT value FROM cms_settings WHERE `key` = 'nav_order_unified' FOR UPDATE")->fetchColumn();
}

function checkNavigationLink(PDO $pdo, ?int $blogId, int $id, string $review): void
{
    $current = navigationLinkRecord($pdo, $blogId, $id, true);
    if (!$current || !hash_equals(navigationLinkReview($current), $review)) {
        throw new DomainException('Odkaz se mezitím změnil nebo již neexistuje. Nic se neuložilo. Otevřete odkaz znovu a zkontrolujte aktuální údaje.');
    }
}

/** @param array<string,mixed> $link */
function saveNavigationLink(PDO $pdo, ?int $blogId, array $link, string $review): void
{
    $id = (int)$link['id'];
    $values = [$link['title'], $link['url'], $link['alt_text'], $link['target_blank'], $link['is_active']];
    $pdo->beginTransaction();
    try {
        lockNavigationScope($pdo, $blogId);
        if ($id > 0) {
            checkNavigationLink($pdo, $blogId, $id, $review);
            $stmt = $pdo->prepare('UPDATE cms_nav_links SET title = ?, url = ?, alt_text = ?, target_blank = ?, is_active = ?
                WHERE id = ? AND blog_id <=> ?');
            $stmt->execute([...$values, $id, $blogId]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO cms_nav_links (blog_id, title, url, alt_text, target_blank, is_active, nav_order)
                VALUES (?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$blogId, ...$values, nextNavigationLinkOrder($pdo, $blogId)]);
            $id = (int)$pdo->lastInsertId();
        }
        logAction(
            ($blogId ? 'blog_' : '') . ((int)$link['id'] > 0 ? 'nav_link_edit' : 'nav_link_add'),
            ($blogId ? 'blog_id=' . $blogId . ', ' : '') . 'id=' . $id
        );
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** @param list<string> $keys */
function navigationOrderReview(array $keys, int|string|null $scope): string
{
    return hash('sha256', serialize([$scope, $keys]));
}

/**
 * A button move without JS is a preview, not a save. Never repair incomplete input silently.
 * @param list<string> $keys
 * @param array<string,mixed> $post
 * @return list<string>
 */
function navigationOrderRequest(array $keys, int|string|null $scope, array $post): array
{
    $review = $post['order_review'] ?? null;
    if (!is_string($review) || !hash_equals(navigationOrderReview($keys, $scope), $review)) {
        throw new DomainException('Seznam nebo pořadí položek se mezitím změnilo. Nic se neuložilo. Zkontrolujte aktuální pořadí a opakujte přesun.');
    }
    $order = is_string($post['order'] ?? null) ? explode(',', $post['order']) : [];
    if (count($keys) !== count($order) || count(array_unique($order)) !== count($keys) || array_diff($keys, $order)) {
        throw new DomainException('Pořadí není úplné nebo obsahuje neplatné položky. Nic se neuložilo. Zkontrolujte seznam.');
    }
    if (array_key_exists('move', $post)) {
        [$direction, $key] = array_pad(explode(':', is_string($post['move']) ? $post['move'] : '', 2), 2, '');
        $from = array_search($key, $order, true);
        $to = $from === false ? -1 : $from + ($direction === 'up' ? -1 : 1);
        if (!in_array($direction, ['up', 'down'], true) || $from === false || !isset($order[$to])) {
            throw new DomainException('Položku nelze tímto směrem přesunout. Nic se neuložilo.');
        }
        [$order[$from], $order[$to]] = [$order[$to], $order[$from]];
    }
    return $order;
}

/**
 * Blogs and widget zones use separate order forms so row actions never nest forms.
 * The caller checks capability, method and CSRF before passing a submitted form.
 * @param list<array<string,mixed>> $rows
 * @param array<string,mixed> $post
 * @return array{items:list<array<string,mixed>>,review:string,error:string,notice:string}
 */
function adminListOrder(PDO $pdo, string $scope, array $rows, array $post): array
{
    $blogs = $scope === 'blogs';
    if (!$blogs && !isset(widgetZoneDefinitions()[$scope])) {
        throw new InvalidArgumentException('Neznámá zóna.');
    }
    $keys = array_map(static fn (array $row): string => (string)$row['id'], $rows);
    $review = navigationOrderReview($keys, $scope);
    $result = ['items' => $rows, 'review' => $review, 'error' => '', 'notice' => ''];
    if ($post === []) {
        return $result;
    }
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare($blogs
            ? 'SELECT id FROM cms_blogs ORDER BY sort_order, name, id FOR UPDATE'
            : 'SELECT id FROM cms_widgets WHERE zone = ? ORDER BY sort_order, id FOR UPDATE');
        $stmt->execute($blogs ? [] : [$scope]);
        if ($keys !== array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN))) {
            throw new DomainException('Pořadí se mezitím změnilo. Obnovte seznam a opakujte přesun.');
        }
        $order = navigationOrderRequest($keys, $scope, $post);
        if (isset($post['move'])) {
            $pdo->rollBack();
            $map = array_column($rows, null, 'id');
            $result['items'] = array_map(static fn (string $key): array => $map[$key], $order);
            $id = explode(':', $post['move'], 2)[1];
            $label = $blogs ? $map[$id]['name'] : ($map[$id]['title'] ?: 'Widget');
            $result['notice'] = $label . ': pozice ' . ((int)array_search($id, $order, true) + 1)
                . ' z ' . count($order) . '. Změnu potvrďte tlačítkem Uložit pořadí.';
            return $result;
        }
        if ($order !== $keys) {
            $update = $pdo->prepare($blogs
                ? 'UPDATE cms_blogs SET sort_order = ? WHERE id = ?'
                : 'UPDATE cms_widgets SET sort_order = ? WHERE id = ? AND zone = ?');
            foreach ($order as $i => $id) {
                $update->execute($blogs ? [$i + 1, $id] : [$i + 1, $id, $scope]);
            }
            logAction('reorder', ($blogs ? 'module=blogs' : 'module=widgets zone=' . $scope) . ' count=' . count($keys));
        }
        $pdo->commit();
        $target = $blogs ? '/admin/blogs.php?ordered=1#blogs-order'
            : '/admin/widgets.php?ordered=' . rawurlencode($scope) . '#widget-zone-' . rawurlencode($scope);
        header('Location: ' . internalRedirectTarget(BASE_URL . $target, BASE_URL . '/admin/index.php'), true, 303);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $result['error'] = $e instanceof DomainException ? $e->getMessage() : 'Pořadí se nepodařilo uložit. Obnovte seznam a zkuste to znovu.';
        if (!$e instanceof DomainException) {
            koraLog('error', 'admin order save failed', ['scope' => $scope, 'exception_class' => get_class($e)]);
        }
        return $result;
    }
}

/**
 * @param array{items:list<array<string,mixed>>,review:string,error:string,notice:string} $editor
 */
function adminListOrderForm(string $scope, string $label, array $editor): void
{
    $formId = 'order-' . $scope;
    $blogs = $scope === 'blogs';
    $anchor = $blogs ? 'blogs-order' : 'widget-zone-' . $scope;
    $saved = $_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['ordered'] ?? '') === ($blogs ? '1' : $scope);
    ?>
    <form method="post" id="<?= h($formId) ?>" data-navigation-order data-list="<?= h($formId) ?>-list"
          action="<?= $blogs ? 'blogs.php' : 'widgets.php' ?>#<?= h($anchor) ?>">
      <fieldset class="admin-inline-fieldset">
        <legend>Pořadí: <?= h($label) ?></legend>
        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
        <input type="hidden" name="order_scope" value="<?= h($scope) ?>">
        <input type="hidden" name="order_review" value="<?= h($editor['review']) ?>">
        <input type="hidden" name="order" value="<?= h(implode(',', array_column($editor['items'], 'id'))) ?>">
        <p class="field-help">Použijte Nahoru a Dolů, s JavaScriptem také přetažení nebo Ctrl a šipky. Změny potvrďte před jinou akcí nebo odchodem ze stránky.</p>
        <?php if ($editor['error'] !== ''): ?><p class="error" role="alert"><?= h($editor['error']) ?></p><?php endif; ?>
        <p data-order-status role="status" aria-atomic="true"><?= $saved ? 'Pořadí bylo uloženo.' : h($editor['notice']) ?></p>
        <button type="submit" class="btn">Uložit pořadí<span class="sr-only">: <?= h($label) ?></span></button>
      </fieldset>
    </form>
    <?php
}

/**
 * @param callable():list<array<string,mixed>> $loadItems
 * @return array{items:list<array<string,mixed>>,review:string,error:string,notice:string}
 */
function navigationOrderEditor(PDO $pdo, ?int $blogId, callable $loadItems, bool $submitted, string $successUrl): array
{
    $error = '';
    $notice = '';
    $items = null;
    $keys = [];
    if ($submitted) {
        try {
            $pdo->beginTransaction();
            lockNavigationScope($pdo, $blogId);
            clearSettingsCache();
            clearBlogCache();
            $items = $loadItems();
            $keys = array_column($items, 'key');
            $order = navigationOrderRequest($keys, $blogId, $_POST);
            if (isset($_POST['move'])) {
                $pdo->rollBack();
                $map = array_column($items, null, 'key');
                $items = array_map(static fn (string $key): array => $map[$key], $order);
                $key = explode(':', $_POST['move'], 2)[1];
                $position = array_search($key, $order, true);
                $notice = ($map[$key]['label'] ?? $map[$key]['title']) . ': pozice ' . ((int)$position + 1)
                    . ' z ' . count($order) . '. Změnu potvrďte tlačítkem Uložit pořadí.';
            } else {
                if ($blogId === null) {
                    $value = implode(',', $order);
                    if (strlen($value) > 65535) {
                        throw new DomainException('Pořadí přesahuje kapacitu nastavení. Nic se neuložilo.');
                    }
                    saveSetting('nav_order_unified', $value);
                    logAction('nav_reorder_unified', 'count=' . count($order));
                } else {
                    $page = $pdo->prepare('UPDATE cms_pages SET blog_nav_order = ? WHERE id = ? AND blog_id = ? AND deleted_at IS NULL');
                    $link = $pdo->prepare('UPDATE cms_nav_links SET nav_order = ? WHERE id = ? AND blog_id = ?');
                    foreach ($order as $position => $key) {
                        [$type, $id] = explode(':', $key, 2);
                        ($type === 'page' ? $page : $link)->execute([$position + 1, (int)$id, $blogId]);
                    }
                    logAction('blog_page_reorder', 'blog_id=' . $blogId . ', count=' . count($order));
                }
                $pdo->commit();
                header('Location: ' . internalRedirectTarget($successUrl, BASE_URL . '/admin/index.php'));
                exit;
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $e instanceof DomainException ? $e->getMessage() : 'Pořadí se nepodařilo uložit. Obnovte seznam a zkuste to znovu.';
            if (!$e instanceof DomainException) {
                koraLog('error', 'navigation order save failed', ['blog_id' => $blogId, 'exception_class' => get_class($e)]);
            }
        }
    }
    if ($items === null) {
        $items = $loadItems();
        $keys = array_column($items, 'key');
    }
    return ['items' => $items, 'review' => navigationOrderReview($keys, $blogId), 'error' => $error, 'notice' => $notice];
}
