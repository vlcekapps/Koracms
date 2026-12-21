<?php

declare(strict_types=1);

/**
 * @param array{cookie:string,csrf:string} $admin
 * @return list<string>
 */
function rcPageIntegrityHttpChecks(PDO $pdo, string $baseUrl, array $admin, int $blog, string $blogSlug): array
{
    $prefix = 'rc-page-' . bin2hex(random_bytes(6));
    $url = $baseUrl . BASE_URL . '/admin/';
    $get = static fn (string $route): array => fetchUrl($url . $route, $admin['cookie'], 0);
    $post = static fn (string $route, array $fields): array => postUrl($url . $route, ['csrf_token' => $admin['csrf']] + $fields, $admin['cookie'], 0);
    $follow = static function (array $response) use ($get): string {
        $location = responseLocationHeaderValue($response['headers']);
        $query = parse_url($location, PHP_URL_QUERY);
        return $get('page_form.php?' . $query)['body'];
    };
    $issues = [];
    $check = static function (bool $ok, string $message) use (&$issues): void {
        if (!$ok) {
            $issues[] = $message;
        }
    };
    $trigger = str_replace('-', '_', $prefix);
    $triggerCreated = false;
    try {
        $add = $pdo->prepare("INSERT INTO cms_pages
            (blog_id, blog_nav_order, title, slug, content, status, is_published, show_in_nav, preview_token, publish_at, unpublish_at, deleted_at)
            VALUES (?, 1, ?, ?, 'Text', 'published', 1, 0, ?, IF(?, NOW() + INTERVAL 1 DAY, NULL),
                IF(?, NOW() - INTERVAL 1 DAY, NULL), IF(?, NOW(), NULL))");
        $ids = [];
        foreach (['active', 'scheduled', 'expired', 'trash', 'global', 'global2', 'long'] as $name) {
            $slug = $prefix . '-' . $name;
            $title = $slug;
            if ($name === 'long') {
                $title .= str_repeat('ž', 255 - strlen($slug));
                $slug = str_pad($slug, 255, 'x');
            }
            $add->execute([str_starts_with($name, 'global') ? null : $blog, $title, $slug, generateArticlePreviewToken(),
                (int)($name === 'scheduled'), (int)($name === 'expired'), (int)($name === 'trash')]);
            $ids[$name] = (int)$pdo->lastInsertId();
        }
        $id = $ids['active'];
        $globalId = $ids['global2'];
        $pdo->prepare('UPDATE cms_pages SET show_in_nav = 1 WHERE id = ?')->execute([$globalId]);
        preg_match_all('/data-sort-id="([^"]+)"/', $get('menu.php')['body'], $keys);
        $position = array_search('page:' . $globalId, $keys[1], true);
        foreach ([$prefix, $prefix . '-global2'] as $term) {
            $rows = explode('</tr>', $get('pages.php?q=' . $term)['body']);
            $target = array_filter($rows, static fn (string $row): bool => str_contains($row, 'id="page-select-' . $globalId . '"'));
            $check($position !== false && count($target) === 1 && preg_match('/<td>\s*' . ($position + 1) . '\s*<\/td>/', implode('', $target)) === 1,
                'Filtr stránek nesmí měnit pozici v hlavní navigaci: ' . $term);
        }
        $public = BASE_URL . '/' . $blogSlug . '/stranka/' . $prefix . '-';
        foreach (['scheduled' => 'Naplánováno', 'expired' => 'Publikace skončila'] as $state => $label) {
            $list = $get('pages.php?q=' . $prefix . '&status=' . $state)['body'];
            $check(str_contains($list, $prefix . '-' . $state) && str_contains($list, '<strong>' . $label . '</strong>')
                && !str_contains($list, $prefix . '-active') && !str_contains($list, 'href="' . $public . $state . '"'),
                'Časový filtr a veřejný odkaz: ' . $state);
        }
        $order = $get('blog_pages.php?blog_id=' . $blog)['body'];
        $check(str_contains($order, 'href="' . $public . 'active"') && !str_contains($order, 'href="' . $public . 'expired"')
            && str_contains($order, 'Naplánováno'), 'Pořadí stránek blogu nerozlišuje dostupnost.');
        $check(httpIntegrationStatusCode($get('page_form.php?id=' . $ids['trash'])) === 302, 'Editor stránky v koši.');
        $edit = ['id' => (string)$id, 'blog_id' => (string)$blog, 'title' => $prefix . '-active',
            'slug' => $prefix . '-active', 'content' => 'Text', 'article_status' => 'published', 'is_published' => '1'];
        $first = $post('page_save.php', ['slug' => $prefix . '-scheduled', 'content' => 'První karta'] + $edit);
        $second = $post('page_save.php', ['id' => (string)$ids['global'], 'blog_id' => '', 'content' => 'Druhá karta',
            'publish_at' => '2030-01-02T10:00', 'unpublish_at' => '2030-01-02T10:00'] + $edit);
        $secondForm = $follow($second);
        $firstForm = $follow($first);
        $check(httpIntegrationFieldHasAriaInvalid($secondForm, 'unpublish_at') && str_contains($secondForm, 'Druhá karta')
            && !str_contains($secondForm, 'První karta'), 'Konec publikace a obnova druhé karty.');
        $check(httpIntegrationFieldHasAriaInvalid($firstForm, 'slug') && str_contains($firstForm, 'První karta')
            && str_contains($firstForm, 'href="' . $public . 'active"') && !str_contains($follow($first), 'První karta'),
            'Jednorázová obnova první karty a odkaz na uloženou verzi.');
        foreach (['' => 'Doplňte název stránky.', str_repeat('ž', 256) => 'Zkraťte název stránky'] as $title => $hint) {
            $rejected = $follow($post('page_save.php', ['title' => $title] + $edit));
            $check(httpIntegrationFieldHasAriaInvalid($rejected, 'title') && str_contains($rejected, $hint), 'Nápověda u názvu: ' . $hint);
        }
        $post('page_save.php', ['id' => ['bad'], 'slug' => $prefix . '-invalid'] + $edit);
        $post('page_save.php', ['id' => (string)$ids['trash'], 'slug' => $prefix . '-invalid'] + $edit);
        $post('page_save.php', ['blog_id' => 'bad', 'slug' => $prefix . '-invalid'] + $edit);
        $check(!$pdo->query("SELECT id FROM cms_pages WHERE slug = '{$prefix}-invalid'")->fetchColumn(), 'Zápis s neplatným cílem.');

        $pdo->exec("CREATE TRIGGER {$trigger} BEFORE UPDATE ON cms_pages FOR EACH ROW BEGIN IF OLD.id = {$id}
            THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='RC page write failure'; END IF; END");
        $triggerCreated = true;
        $failed = $post('page_save.php', ['content' => 'Zachovat po chybě zápisu'] + $edit);
        $pdo->exec("DROP TRIGGER {$trigger}");
        $triggerCreated = false;
        $where = "entity_type = 'page' AND entity_id = {$id}";
        $check(str_contains(responseLocationHeaderValue($failed['headers']), 'err=save_failed')
            && str_contains($follow($failed), 'Zachovat po chybě zápisu')
            && !$pdo->query("SELECT id FROM cms_revisions WHERE {$where}")->fetchColumn(), 'Neúspěšný zápis a vrácení revize.');
        $post('page_save.php', ['article_status' => 'draft', 'publish_at' => '2030-02-01T10:00'] + $edit);
        $fields = $pdo->query("SELECT field_name FROM cms_revisions WHERE {$where} ORDER BY field_name")->fetchAll(PDO::FETCH_COLUMN);
        $check($fields === ['publish_at', 'status'], 'Revize má evidovat jen změněná redakční pole: ' . implode(', ', $fields));
        $pdo->exec("INSERT INTO cms_revisions (entity_type, entity_id, field_name) VALUES ('page', {$id}, 'preview_token')");
        $check(count(loadRevisions($pdo, 'page', $id)) === 2, 'Historie musí skrýt starý náhledový token.');

        for ($i = 0; $i < 2; $i++) {
            $post('page_clone.php', ['id' => (string)$ids['long']]);
        }
        $copies = $pdo->query("SELECT * FROM cms_pages WHERE slug LIKE '{$prefix}-long%' AND status = 'draft'")->fetchAll();
        $check(count($copies) === 2 && $copies[0]['slug'] !== $copies[1]['slug']
            && $copies[0]['preview_token'] !== $copies[1]['preview_token'] && (int)$copies[0]['blog_id'] === $blog
            && (int)$copies[0]['is_published'] === 0 && mb_strlen($copies[0]['title']) === 255, 'Kopie stránky s maximální délkou názvu a slugu.');
    } catch (Throwable $e) {
        $issues[] = $e->getMessage();
    } finally {
        if ($triggerCreated) {
            $pdo->exec("DROP TRIGGER {$trigger}");
        }
        foreach ($pdo->query("SELECT id FROM cms_pages WHERE slug LIKE '{$prefix}-%'")->fetchAll(PDO::FETCH_COLUMN) as $pageId) {
            $pdo->prepare("DELETE FROM cms_content_locks WHERE entity_type = 'page' AND entity_id = ?")->execute([$pageId]);
            $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'page' AND entity_id = ?")->execute([$pageId]);
            $pdo->prepare("DELETE FROM cms_pages WHERE id = ?")->execute([$pageId]);
        }
    }
    return $issues;
}
