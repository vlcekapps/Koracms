<?php

declare(strict_types=1);

/** @return list<string> */
function rcWidgetsHttp(PDO $pdo, string $baseUrl, string $cookie): array
{
    $issues = [];
    $root = $baseUrl . BASE_URL . '/admin/';
    $get = static fn (string $path): string => fetchUrl($root . $path, $cookie, 0)['body'];
    $submit = static fn (string $path, string $html, array $fields): array => postUrl($root . $path, [
        'csrf_token' => extractHiddenInputValue($html, 'csrf_token'),
    ] + $fields, $cookie, 0);
    $form = static function (string $html, string $id): string {
        if (preg_match('~<form\b[^>]*id="' . preg_quote($id, '~') . '"[^>]*>.*?</form>~s', $html, $match)) {
            return $match[0];
        }
        throw new RuntimeException('Missing form ' . $id);
    };
    $prefix = 'rc-w-' . bin2hex(random_bytes(6));
    $ids = $blogs = [];
    $logo = $prefix . '.png';
    $logoPath = dirname(__DIR__) . '/uploads/blogs/' . $logo;
    $original = $pdo->query("SELECT id,sort_order FROM cms_widgets WHERE zone='footer'")->fetchAll(PDO::FETCH_KEY_PAIR);
    $rows = static fn (): array => $pdo->query("SELECT id FROM cms_widgets WHERE zone='footer' ORDER BY sort_order,id")->fetchAll(PDO::FETCH_COLUMN);
    $read = static function (int $id) use ($pdo): array {
        $stmt = $pdo->prepare('SELECT * FROM cms_widgets WHERE id=?');
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    };
    $blogSetting = getSetting('module_blog', '1');
    try {
        saveSetting('module_blog', '1');
        $addHtml = $get('widgets.php');
        if (!str_contains($addHtml, 'id="widget-add-zone" name="zone"') || !str_contains($addHtml, 'name="widget_type" value="custom_html"')) {
            $issues[] = 'Widget target zone and add action must work without JavaScript.';
        }
        $add = $submit('widget_add.php', $addHtml, ['widget_type' => 'custom_html', 'zone' => 'footer']);
        if (!preg_match('/[?&]added=(\d+)/', responseLocationHeaderValue($add['headers']), $m)) {
            return ['Widget add failed'];
        }
        $a = $ids[] = (int)$m[1];
        if ($read($a)['zone'] !== 'footer') {
            $issues[] = 'Widget added outside selected zone.';
        }
        $insert = $pdo->prepare("INSERT INTO cms_widgets (zone,widget_type,title,settings,sort_order,is_active) VALUES (?,'latest_articles',?,?,?,0)");
        $insert->execute(['footer', $prefix, '{"blog_id":2147483647,"count":3}', (int)$read($a)['sort_order'] + 1]);
        $b = $ids[] = (int)$pdo->lastInsertId();
        $insert->execute(['sidebar', $prefix, '{}', 0]);
        $foreign = $ids[] = (int)$pdo->lastInsertId();
        $page = $get('widgets.php');
        $orderForm = $form($page, 'order-footer');
        $order = ['order_scope' => 'footer', 'order_review' => extractHiddenInputValue($orderForm, 'order_review'),
            'order' => extractHiddenInputValue($orderForm, 'order')];
        $before = $rows();
        $bad = $submit('widgets.php', $orderForm, ['order' => implode(',', [...array_slice($before, 0, -1), $foreign])] + $order);
        $preview = $submit('widgets.php', $orderForm, ['move' => 'up:' . $b] + $order);
        $moved = extractHiddenInputValue($form($preview['body'], 'order-footer'), 'order');
        if (!str_contains($bad['body'], 'Pořadí není úplné') || $before !== $rows() || $read($foreign)['zone'] !== 'sidebar'
            || !str_ends_with($moved, "$b,$a") || !str_contains($page, 'form="order-footer"')) {
            $issues[] = 'Foreign widget accepted or preview persisted.';
        }
        $save = $submit('widgets.php', $orderForm, ['order' => $moved] + $order);
        $stale = $submit('widgets.php', $orderForm, $order);
        $legacy = $submit('reorder_ajax.php', $orderForm, ['module' => 'widgets', 'zone' => 'missing', 'order' => [$a]]);
        if (httpIntegrationStatusCode($save) !== 303 || !str_contains($stale['body'], 'pořadí položek se mezitím změnilo')
            || httpIntegrationStatusCode($legacy) !== 409 || implode(',', $rows()) !== $moved) {
            $issues[] = 'Order did not persist safely or old AJAX bypassed it.';
        }

        $edit = $form($get('widgets.php?edit=' . $b), 'widget-dialog-form');
        $fields = ['widget_review' => extractHiddenInputValue($edit, 'widget_review'), 'widget_id' => $b,
            'zone' => 'footer', 'title' => $prefix . ' draft', 'widget_count' => 3];
        $invalid = $submit('widget_save.php', $edit, ['widget_count' => '99'] + $fields);
        $retryPath = responseLocationHeaderValue($invalid['headers']);
        if (!preg_match('/retry=([a-f0-9]+)/', $retryPath, $retry)) {
            $issues[] = 'No widget validation retry';
        } else {
            $retryHtml = $form($get('widgets.php?edit=' . $b . '&retry=' . $retry[1]), 'widget-dialog-form');
            if (!str_contains($retryHtml, 'aria-invalid="true" aria-describedby="widget_count-error"')
                || !str_contains($retryHtml, 'id="widget_count-error"') || !str_contains($retryHtml, $prefix . ' draft')
                || !str_contains($retryHtml, 'value="2147483647" selected>Nedostupná') || $read($b)['title'] !== $prefix) {
                $issues[] = 'Widget retry lost fields, accessibility or scope.';
            }
        }
        $submit('widget_save.php', $edit, ['zone' => 'sidebar'] + $fields);
        $submit('widget_save.php', $edit, ['title' => 'stale'] + $fields);
        $delete = $submit('widget_delete.php', $edit, ['confirm_widget_delete_' . $b => '1'] + $fields);
        $stored = $read($b);
        if (!str_contains(responseLocationHeaderValue($delete['headers']), 'delete_error=changed')
            || ($stored['zone'] ?? '') !== 'sidebar' || $stored['title'] !== $prefix . ' draft'
            || json_decode($stored['settings'], true)['blog_id'] !== 2147483647) {
            $issues[] = 'Widget move, original source, stale edit or stale deletion failed.';
        }

        if (!is_dir(dirname($logoPath))) {
            mkdir(dirname($logoPath), 0755, true);
        }
        file_put_contents($logoPath, 'temporary logo');
        $create = $pdo->prepare('INSERT INTO cms_blogs (name,slug,logo_file,sort_order) VALUES (?,?,?,9999)');
        foreach (['one','two'] as $name) {
            $create->execute([$name, $prefix . $name, $logo]);
            $blogs[] = (int)$pdo->lastInsertId();
        }
        $blogPage = $get('blogs.php');
        $blogForm = $form($blogPage, 'order-blogs');
        $blogOrder = extractHiddenInputValue($blogForm, 'order');
        $blogMove = $submit('blogs.php', $blogForm, ['order_scope' => 'blogs', 'order' => $blogOrder,
            'order_review' => extractHiddenInputValue($blogForm, 'order_review'), 'move' => 'up:' . $blogs[1]]);
        if (extractHiddenInputValue($form($blogMove['body'], 'order-blogs'), 'order') === $blogOrder
            || !preg_match('/data-blog-id="' . $blogs[0] . '"\s+data-blog-review="([a-f0-9]+)"/', $blogPage, $review)) {
            $issues[] = 'Blog order preview or settings review missing.';
        } else {
            $standalone = $form($get('blogs.php?edit=' . $blogs[0]), 'blog-editor-form');
            if (extractHiddenInputValue($standalone, 'update_id') !== (string)$blogs[0]
                || extractHiddenInputValue($standalone, 'blog_review') !== $review[1]
                || !str_contains($standalone, 'value="' . $prefix . 'one"')) {
                $issues[] = 'Standalone blog editor did not select the linked blog.';
            }
            $update = ['update_id' => $blogs[0], 'blog_review' => $review[1], 'name' => 'Changed', 'logo_file_delete' => '1',
                'intro_content' => 'Úvod <b>rozepsaný</b>', 'comments_default' => '1'];
            $duplicate = $submit('blogs.php', $blogPage, ['slug' => $prefix . 'two'] + $update);
            $retry = $form($duplicate['body'], 'blog-editor-form');
            if (!str_contains($retry, 'Úvod &lt;b&gt;rozepsaný&lt;/b&gt;')
                || !str_contains($retry, 'id="slug-error"') || !str_contains($retry, 'aria-invalid="true"')
                || !str_contains($retry, 'name="comments_default" value="1" checked')
                || preg_match('/name="logo_file_delete"[^>]*checked/', $retry)
                || extractHiddenInputValue($retry, 'blog_review') !== $review[1]) {
                $issues[] = 'Blog edit retry lost the draft, error binding or review, or restored logo deletion.';
            }
            $check = $pdo->prepare('SELECT logo_file FROM cms_blogs WHERE id=?');
            $check->execute([$blogs[0]]);
            clearstatcache();
            if (!str_contains($duplicate['body'], 'Slug blogu už používá') || $check->fetchColumn() !== $logo || !is_file($logoPath)) {
                $issues[] = 'Rejected blog edit lost the current logo.';
            }
            $submit('blogs.php', $blogPage, ['slug' => $prefix . 'one'] + $update);
            $changed = $submit('blogs.php', $blogPage, ['slug' => $prefix . 'one'] + $update);
            $check->execute([$blogs[0]]);
            clearstatcache();
            if ($check->fetchColumn() !== '' || !is_file($logoPath) || !str_contains($changed['body'], 'Blog se mezitím změnil')
                || str_contains($form($changed['body'], 'blog-editor-form'), 'Uložit změny blogu')) {
                $issues[] = 'Shared logo or stale blog settings not protected.';
            }
        }
    } finally {
        foreach ($ids as $id) {
            $pdo->prepare('DELETE FROM cms_widgets WHERE id=?')->execute([$id]);
        }
        $restore = $pdo->prepare("UPDATE cms_widgets SET sort_order=? WHERE id=? AND zone='footer'");
        foreach ($original as $id => $sort) {
            $restore->execute([$sort, $id]);
        }
        foreach ($blogs as $id) {
            $pdo->prepare('DELETE FROM cms_blogs WHERE id=?')->execute([$id]);
        }
        if (is_file($logoPath)) {
            unlink($logoPath);
        }
        saveSetting('module_blog', $blogSetting);
    }
    return $issues;
}
