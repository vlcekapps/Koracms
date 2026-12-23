<?php

declare(strict_types=1);

/** @return list<string> */
function rcNavigationHttp(PDO $pdo, string $baseUrl, string $cookie, int $blogId): array
{
    $issues = [];
    $menu = BASE_URL . '/admin/menu.php';
    $blog = BASE_URL . '/admin/blog_pages.php?blog_id=' . $blogId;
    $get = static fn (string $url): string => fetchUrl($baseUrl . $url, $cookie, 0)['body'];
    $submit = static fn (string $url, string $html, array $fields): array => postUrl($baseUrl . $url, [
        'csrf_token' => extractHiddenInputValue($html, 'csrf_token'),
    ] + $fields, $cookie, 0);
    $read = static function (PDO $pdo, string $name): string|false {
        $stmt = $pdo->prepare('SELECT value FROM cms_settings WHERE `key`=?');
        $stmt->execute([$name]);
        return $stmt->fetchColumn();
    };
    $restore = [];
    $ids = [];
    $prefix = 'rc-nav-' . bin2hex(random_bytes(6));
    $insert = $pdo->prepare('INSERT INTO cms_nav_links (blog_id,title,url,nav_order,is_active) VALUES (?,?,?,?,1)');
    try {
        foreach (['nav_order_unified' => '', 'board_public_label' => 'RC <test> & info', 'module_board' => '1'] as $name => $value) {
            $restore[$name] = $read($pdo, $name);
            saveSetting($name, $value);
        }
        foreach ([$menu => null, $blog => $blogId] as $screen => $scope) {
            $suffix = $scope === null ? '?' : '&';
            $confirm = $scope === null ? 'confirm_nav_link_delete_' : 'confirm_blog_nav_link_delete_';
            $insert->execute([$scope, $prefix . 'A', '/a', 1]);
            $first = (int)$pdo->lastInsertId();
            $ids[] = $first;
            $insert->execute([$scope, $prefix . 'B', '/b', 2]);
            $second = (int)$pdo->lastInsertId();
            $ids[] = $second;
            $html = $get($screen);
            $keys = explode(',', extractHiddenInputValue($html, 'order'));
            $review = extractHiddenInputValue($html, 'order_review');
            if (!$review || !in_array('link:' . $first, $keys, true) || !in_array('link:' . $second, $keys, true)
                || !str_contains($html, 'name="move"') || !str_contains($html, 'data-order-status')
                || !str_contains($html, '/admin/assets/navigation.js') || str_contains($html, 'name="order[]"')) {
                $issues[] = 'Incomplete navigation order form: ' . $screen;
                continue;
            }
            $post = ['action' => 'reorder', 'order_review' => $review, 'order' => implode(',', $keys)];
            $partial = $submit($screen, $html, ['order' => 'link:' . $second] + $post);
            $moved = $submit($screen, $get($screen), ['move' => 'up:link:' . $second] + $post);
            $preview = extractHiddenInputValue($moved['body'], 'order');
            if (!str_contains($partial['body'], 'Pořadí není úplné') || !str_contains($moved['body'], 'Změnu potvrďte')
                || $preview === $post['order'] || extractHiddenInputValue($get($screen), 'order') !== $post['order']) {
                $issues[] = 'An incomplete form or a move preview must not persist: ' . $screen;
            }
            $wanted = array_values(array_diff($keys, ['link:' . $first, 'link:' . $second]));
            array_unshift($wanted, 'link:' . $second, 'link:' . $first);
            $saved = $submit($screen, $get($screen), ['order' => implode(',', $wanted)] + $post);
            $stale = $submit($screen, $get($screen), $post);
            if (!responseHasLocationHeader($saved['headers'], $screen . $suffix . 'saved=1', $baseUrl)
                || !str_contains($stale['body'], 'pořadí položek se mezitím změnilo')
                || extractHiddenInputValue($get($screen), 'order') !== implode(',', $wanted)) {
                $issues[] = 'A stale tab must not overwrite a saved menu: ' . $screen;
            }
            if ($scope === null) {
                $public = $get(BASE_URL . '/index.php');
                if (!str_contains($public, 'RC &lt;test&gt; &amp; info') || !str_contains($public, $prefix . 'B')
                    || !str_contains($public, $prefix . 'A') || strpos($public, $prefix . 'B') > strpos($public, $prefix . 'A')) {
                    $issues[] = 'Public menu must respect saved order and escape module labels.';
                }
                foreach (['settings_display.php', 'nav_reorder.php'] as $legacy) {
                    $response = fetchUrl($baseUrl . BASE_URL . '/admin/' . $legacy, $cookie, 0);
                    if (!responseHasLocationHeader($response['headers'], $menu . '?module_positions=1', $baseUrl)) {
                        $issues[] = 'Legacy menu editor must point to the unified one.';
                    }
                }
            }

            $url = $screen . $suffix . 'edit_link=' . $first;
            $edit = $get($url);
            $linkReview = extractHiddenInputValue($edit, 'link_review');
            $fields = ['action' => 'save_link', 'link_id' => $first, 'link_review' => $linkReview,
                'title' => $prefix . 'A', 'url' => '/new', 'is_active' => '1'];
            $invalid = $submit($url, $edit, ['alt_text' => str_repeat('x', 256)] + $fields);
            if (!str_contains($invalid['body'], 'alt_text-error') || str_contains($invalid['body'], 'name="action" value="delete_link"')) {
                $issues[] = 'Invalid edit must not offer deletion based on unsaved data: ' . $screen;
            }
            $savedLink = $submit($url, $invalid['body'], $fields);
            $conflict = $submit($url, $get($url), ['url' => '/stale'] + $fields);
            $remove = $submit($url, $get($url), [
                'action' => 'delete_link', 'link_id' => $first, 'link_review' => $linkReview, $confirm . $first => '1',
            ]);
            $changedUrl = $screen . $suffix . 'delete_error=changed';
            $changedPage = $get($changedUrl);
            if (!responseHasLocationHeader($savedLink['headers'], $screen . $suffix . 'link_saved=1', $baseUrl)
                || !str_contains($conflict['body'], 'Odkaz se mezitím změnil')
                || !responseHasLocationHeader($remove['headers'], $changedUrl, $baseUrl)
                || !preg_match('/<p\b[^>]*role="alert"[^>]*>Odkaz se mezitím změnil\. Nic se nesmazalo\./u', $changedPage)
                || str_contains($changedPage, 'name="action" value="delete_link"')
                || $pdo->query("SELECT url FROM cms_nav_links WHERE id = $first")->fetchColumn() !== '/new') {
                $issues[] = 'Stale link edit or deletion was not safely rejected: ' . $screen;
            }
        }
    } finally {
        foreach ($ids as $id) {
            $pdo->prepare('DELETE FROM cms_nav_links WHERE id = ?')->execute([$id]);
        }
        foreach ($restore as $name => $value) {
            if ($value === false) {
                $pdo->prepare('DELETE FROM cms_settings WHERE `key` = ?')->execute([$name]);
            } else {
                saveSetting($name, $value);
            }
        }
        clearSettingsCache();
    }
    return $issues;
}
