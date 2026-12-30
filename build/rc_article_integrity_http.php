<?php

declare(strict_types=1);

/**
 * @param array{cookie:string,csrf:string} $author
 * @param array{cookie:string,csrf:string} $admin
 * @return list<string>
 */
function rcArticleIntegrityHttpChecks(
    PDO $pdo,
    string $baseUrl,
    array $author,
    array $admin,
    int $ownerId,
    int $otherAuthorId,
    int $blog,
    int $otherTeam,
    int $target
): array {
    $prefix = 'rc-article-' . bin2hex(random_bytes(7));
    $filename = $prefix . '.png';
    $path = articleImageDirectory() . $filename;
    $url = $baseUrl . BASE_URL . '/admin/';
    $get = static fn (string $route): array => fetchUrl($url . $route, $author['cookie'], 0);
    $post = static fn (string $route, array $fields): array => postUrl($url . $route, ['csrf_token' => $author['csrf']] + $fields, $author['cookie'], 0);
    $read = static function (int $id) use ($pdo): array {
        $stmt = $pdo->prepare('SELECT * FROM cms_articles WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: [];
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
        if (!is_dir(articleImageDirectory()) && !mkdir(articleImageDirectory(), 0755, true)) {
            throw new RuntimeException('Nelze připravit obrázek článku.');
        }
        file_put_contents($path, 'RC article image fixture');
        $insert = $pdo->prepare("INSERT INTO cms_articles
            (blog_id, author_id, title, slug, content, status, image_file, deleted_at)
            VALUES (?, ?, ?, ?, 'Text', 'published', ?, ?)");
        $ids = [];
        foreach (['own', 'foreign', 'former', 'trash', 'expired'] as $name) {
            $insert->execute([
                $name === 'former' ? $otherTeam : $blog, $name === 'foreign' ? $otherAuthorId : $ownerId,
                $prefix . ' ' . $name, $prefix . '-' . $name, $name === 'own' ? $filename : '',
                $name === 'trash' ? '2026-01-01 00:00:00' : null,
            ]);
            $ids[$name] = (int)$pdo->lastInsertId();
        }
        $own = $ids['own'];
        $pdo->prepare('UPDATE cms_articles SET unpublish_at = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE id = ?')->execute([$ids['expired']]);
        $pdo->prepare('INSERT INTO cms_categories (blog_id, name, slug) VALUES (?, ?, ?)')->execute([$blog, $prefix, $prefix]);
        $category = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE cms_articles SET category_id = ? WHERE id = ?')->execute([$category, $own]);
        $pdo->prepare('INSERT INTO cms_tags (blog_id, name, slug) VALUES (?, ?, ?)')->execute([$blog, $prefix . ' <štítek>', $prefix]);
        $tag = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO cms_article_tags (article_id, tag_id) VALUES (?, ?)')->execute([$own, $tag]);
        $slugQuery = $pdo->prepare('SELECT slug FROM cms_blogs WHERE id = ?');
        $slugQuery->execute([$blog]);
        $firstBlog = (string)$slugQuery->fetchColumn();
        $slugQuery->execute([$otherTeam]);
        $restrictedBlog = (string)$slugQuery->fetchColumn();
        $listing = fetchUrl($baseUrl . BASE_URL . '/' . $firstBlog . '/?q=' . $prefix, $author['cookie'], 0);
        foreach (['own', 'foreign', 'former'] as $name) {
            $articlePath = '/' . ($name === 'former' ? $restrictedBlog : $firstBlog) . '/' . $prefix . '-' . $name;
            $detail = fetchUrl($baseUrl . BASE_URL . $articlePath, $author['cookie'], 0);
            $link = '/admin/blog_form.php?id=' . $ids[$name] . '"';
            $check(httpIntegrationStatusCode($detail) === 200 && str_contains($detail['body'], $link) === ($name === 'own'),
                'Article edit link ignores author or team on detail: ' . $name);
            if ($name !== 'former') {
                $check(str_contains($listing['body'], $prefix . ' ' . $name)
                    && str_contains($listing['body'], $link) === ($name === 'own'), 'Article edit link in listing: ' . $name);
            }
        }
        $check(str_contains($listing['body'], 'Upravit<span class="sr-only"> článek ' . $prefix . ' own'), 'Unnamed article edit link');
        $slugQuery->execute([$target]);
        $secondBlog = (string)$slugQuery->fetchColumn();
        $sharedSlug = $prefix . '-shared';
        $firstUrl = $baseUrl . BASE_URL . '/' . $firstBlog . '/' . $sharedSlug;
        $secondUrl = $baseUrl . BASE_URL . '/' . $secondBlog . '/' . $sharedSlug;
        $insert->execute([$blog, $ownerId, $prefix . ' first', $sharedSlug, '', null]);
        $firstId = (int)$pdo->lastInsertId();
        $insert->execute([$target, $ownerId, $prefix . ' second', $sharedSlug, '', null]);
        $secondId = (int)$pdo->lastInsertId();
        foreach ([$firstUrl => 'first', $secondUrl => 'second'] as $address => $label) {
            $detail = fetchUrl($address, '', 0);
            $check(httpIntegrationStatusCode($detail) === 200 && str_contains($detail['body'], $prefix . ' ' . $label)
                && str_contains($detail['body'], '/' . $sharedSlug . '"'), 'Článek se shodným slugem v blogu: ' . $label);
        }
        $preview = generateArticlePreviewToken();
        $pdo->prepare("UPDATE cms_articles SET status = 'draft', preview_token = ? WHERE id = ?")->execute([$preview, $secondId]);
        $check(httpIntegrationStatusCode(fetchUrl($secondUrl, '', 0)) === 404
            && httpIntegrationStatusCode(fetchUrl($firstUrl . '?preview=' . $preview, '', 0)) === 404
            && httpIntegrationStatusCode(fetchUrl($secondUrl . '?preview=' . $preview, '', 0)) === 200,
            'Veřejný detail ani náhled nesmějí převzít článek z jiného blogu.');
        $post('blog_bulk.php', ['action' => 'move', 'ids' => [$firstId]]);
        $conflict = $post('blog_transfer.php', ['target_blog_id' => $target]);
        $check(httpIntegrationFieldHasAriaInvalid($conflict['body'], 'target_blog_id')
            && str_contains($conflict['body'], 'Slug „' . $sharedSlug . '“')
            && (int)$read($firstId)['blog_id'] === $blog, 'Obsazený slug musí přesun zastavit s konkrétní chybou.');

        $moving = [];
        foreach (['move-a', 'move-b'] as $name) {
            $insert->execute([$blog, $ownerId, $prefix . ' ' . $name, $prefix . '-' . $name, '', null]);
            $moving[] = (int)$pdo->lastInsertId();
        }
        [$firstMove, $secondMove] = $moving;
        $pdo->prepare("INSERT INTO cms_blog_series (blog_id, title, slug) VALUES (?, ?, ?)")->execute([$blog, $prefix, $prefix]);
        $series = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO cms_blog_series_items (series_id, article_id) VALUES (?, ?)')->execute([$series, $firstMove]);
        $link = $pdo->prepare('INSERT INTO cms_article_related (article_id, related_article_id) VALUES (?, ?)');
        $link->execute([$firstMove, $secondMove]);
        $link->execute([$firstMove, $firstId]);
        $link->execute([$firstId, $secondMove]);
        $post('blog_bulk.php', ['action' => 'move', 'ids' => $moving]);
        $review = $get('blog_transfer.php?target_blog_id=' . $target);
        $check(str_contains($review['body'], 'aria-describedby="transfer-impact"') && str_contains($review['body'], 'id="transfer-impact"'),
            'Přesun má před potvrzením popsat dopad na vazby.');
        $post('blog_transfer.php', ['target_blog_id' => $target]);
        $check((int)$read($firstMove)['blog_id'] === $target && (int)$read($secondMove)['blog_id'] === $target
            && (int)$pdo->query("SELECT COUNT(*) FROM cms_blog_series_items WHERE series_id = {$series}")->fetchColumn() === 0
            && (int)$pdo->query("SELECT COUNT(*) FROM cms_article_related WHERE article_id IN ({$firstMove}, {$firstId})")->fetchColumn() === 1
            && (int)$pdo->query("SELECT related_article_id FROM cms_article_related WHERE article_id = {$firstMove}")->fetchColumn() === $secondMove,
            'Přesun má zachovat vazby uvnitř výběru a odstranit staré série a vazby mezi blogy.');
        $oldAddress = fetchUrl($baseUrl . BASE_URL . '/' . $firstBlog . '/' . $prefix . '-move-a', '', 0);
        $check(httpIntegrationStatusCode($oldAddress) === 301
            && responseHasLocationHeader($oldAddress['headers'], BASE_URL . '/' . $secondBlog . '/' . $prefix . '-move-a', $baseUrl),
            'Po hromadném přesunu veřejného článku musí stará URL směřovat na novou.');
        $post('blog_bulk.php', ['action' => 'move', 'ids' => $moving]);
        $post('blog_transfer.php', ['target_blog_id' => $blog]);
        $check((int)$read($firstMove)['blog_id'] === $blog && httpIntegrationStatusCode(fetchUrl(
            $baseUrl . BASE_URL . '/' . $firstBlog . '/' . $prefix . '-move-a', '', 0
        )) === 200, 'Přesun zpět nesmí vytvořit smyčku přesměrování.');
        $blockedPath = BASE_URL . '/' . $secondBlog . '/' . $prefix . '-move-b';
        $pdo->prepare('UPDATE cms_redirects SET new_path = ? WHERE old_path = ?')->execute([BASE_URL . '/index.php', $blockedPath]);
        $post('blog_bulk.php', ['action' => 'move', 'ids' => $moving]);
        $blocked = $post('blog_transfer.php', ['target_blog_id' => $target]);
        $check(str_contains($blocked['body'], 'cílová adresa je již přesměrovaná')
            && (int)$read($firstMove)['blog_id'] === $blog && (int)$read($secondMove)['blog_id'] === $blog,
            'Nesouvisející přesměrování musí zastavit celý přesun.');
        $pdo->prepare("UPDATE cms_articles SET created_at='2025-01-01 10:00:00', updated_at='2025-01-02 12:00:00',
            publish_at='2025-02-03 14:15:00' WHERE id = ?")->execute([$own]);
        $publicUrl = $baseUrl . BASE_URL . '/blog/article.php?slug=' . $prefix . '-own';
        $head = requestRawUrl('HEAD', $publicUrl);
        $check(httpIntegrationStatusCode($head) === 200 && (int)$read($own)['view_count'] === 0,
            'Kontrola hlaviček článku nesmí navýšit počet přečtení.');
        $public = fetchUrl($publicUrl);
        $original = $read($own);
        $check(httpIntegrationStatusCode($public) === 200 && (int)$original['view_count'] === 1 && $original['updated_at'] === '2025-01-02 12:00:00',
            'Přečtení má zvýšit čítač, nikoli změnit čas poslední editace.');
        $check(str_contains($public['body'], '<time datetime="2025-02-03T14:15:00"')
            && str_contains($public['body'], 'property="article:published_time" content="2025-02-03T14:15:00')
            && str_contains($public['body'], 'property="article:modified_time" content="2025-02-03T14:15:00'),
            'Detail a metadata před cronem musí uvádět datum vydání, nikoli datum vytvoření konceptu.');
        $pdo->prepare('UPDATE cms_articles SET created_at=publish_at, publish_at=NULL, updated_at=updated_at WHERE id=?')->execute([$own]);
        $original = $read($own);
        $save = [
            'id' => (string)$own, 'blog_id' => (string)$blog, 'title' => $original['title'], 'slug' => $original['slug'],
            'content' => 'Rozepsaný článek', 'article_status' => 'published', 'tags' => [(string)$tag],
        ];
        $page = $get('blog_form.php?id=' . $own)['body'];
        $check(httpIntegrationSelectHasSelectedValue($page, 'article_status', 'published')
            && str_contains($page, 'Ponechat publikováno') && !str_contains($page, $prefix . ' expired')
            && !str_contains($page, '<štítek>'), 'Editor musí zachovat publikaci, vynechat ukončený obsah a názvy vložit jako text.');
        $list = $get('blog.php?q=' . $prefix)['body'];
        $check(str_contains($list, 'Publikace skončila:') && str_contains($list, 'Duplikovat<span class="sr-only"> článek ' . $original['title'])
            && !str_contains($list, $prefix . ' former'), 'Stav, dostupné články a názvy akcí přehledu.');
        $filtered = 'blog.php?q=' . $prefix . '&blog=' . $blog;
        $publicList = $get($filtered . '&status=published&cat=' . $category)['body'];
        $expiredList = $get($filtered . '&status=expired')['body'];
        $check(httpIntegrationSelectHasSelectedValue($publicList, 'article-status', 'published')
            && str_contains($publicList, 'id="article-select-' . $own . '"')
            && !str_contains($publicList, 'id="article-select-' . $ids['expired'] . '"')
            && str_contains($expiredList, 'id="article-select-' . $ids['expired'] . '"')
            && !str_contains($expiredList, 'id="article-select-' . $own . '"'), 'Veřejné a ukončené články se nesmí míchat.');
        $targetList = $get('blog.php?q=' . $prefix . '&blog=' . $target . '&cat=' . $category . '&status=draft')['body'];
        $check(str_contains($targetList, 'id="article-select-' . $secondId . '"')
            && !str_contains($targetList, '&amp;cat=' . $category . '&amp;'), 'Po změně blogu se musí zrušit filtr cizí kategorie.');

        $schedule = $pdo->prepare("INSERT INTO cms_articles
            (blog_id, author_id, title, slug, content, status, publish_at, created_at)
            VALUES (?, ?, ?, ?, 'Text', 'published', DATE_ADD(NOW(), INTERVAL 1 DAY), '2025-01-01 10:00:00')");
        $batch = [];
        for ($i = 1; $i <= 27; $i++) {
            $schedule->execute([$blog, $i === 27 ? $otherAuthorId : $ownerId, $prefix . ' plan ' . $i, $prefix . '-plan-' . $i]);
            $batch[$i] = (int)$pdo->lastInsertId();
        }
        $schedulePath = $filtered . '&status=scheduled';
        $firstPage = $get($schedulePath)['body'];
        $lastPage = $get($schedulePath . '&strana=999')['body'];
        $returnPath = h(BASE_URL . '/admin/' . $schedulePath . '&strana=2');
        $check(str_contains($firstPage, 'Počet článků: 26. Strana 1 z 2.')
            && str_contains($firstPage, 'Stránkování článků v administraci')
            && str_contains($firstPage, 'aria-describedby="article-selection-help"')
            && str_contains($firstPage, 'id="article-selection-help"')
            && str_contains($firstPage, 'id="article-select-' . $batch[26] . '"')
            && !str_contains($firstPage, 'id="article-select-' . $batch[27] . '"')
            && !str_contains($firstPage, 'id="article-select-' . $batch[1] . '"')
            && str_contains($lastPage, 'id="article-select-' . $batch[1] . '"')
            && str_contains($lastPage, 'name="redirect" value="' . $returnPath . '"')
            && substr_count($lastPage, 'id="article-select-') === 1,
            'Stránkování musí zachovat oprávnění, filtry, návrat z akce a stabilní pořadí při shodě času.');
        foreach (['foreign', 'former', 'trash'] as $name) {
            $other = $ids[$name];
            $before = $read($other);
            $check(httpIntegrationStatusCode($get('blog_form.php?id=' . $other)) === 302, 'Nepřístupný editor: ' . $name);
            $copyDenied = $post('blog_clone.php', ['id' => (string)$other]);
            $check(!str_contains(responseLocationHeaderValue($copyDenied['headers']), 'blog_form.php'), 'Kopie nepřístupného článku: ' . $name);
            $post('blog_save.php', ['id' => (string)$other, 'slug' => $prefix . '-changed'] + $save);
            $post('blog_bulk.php', ['ids' => [$own, $other], 'action' => 'set_draft']);
            $check($read($own) === $original && $read($other) === $before, 'Částečný zápis při nepřístupném článku: ' . $name);
        }
        $post('blog_bulk.php', ['ids' => [$own, ['bad']], 'action' => 'set_draft']);
        $check($read($own) === $original && str_contains($get('blog.php')['body'], 'Vyberte znovu alespoň jeden článek.'), 'Neplatný výběr se musí odmítnout celý.');
        $post('blog_save.php', ['slug' => $prefix . '-foreign', 'title' => 'Neuložený titulek', 'image_delete' => '1'] + $save);
        $recovered = $get('blog_form.php?id=' . $own . '&err=slug')['body'];
        $check(httpIntegrationInputHasAttributes($recovered, 'title', ['value' => 'Neuložený titulek'])
            && str_contains($recovered, 'Rozepsaný článek') && httpIntegrationFieldHasAriaInvalid($recovered, 'slug')
            && httpIntegrationSelectHasSelectedValue($recovered, 'article_status', 'published')
            && !str_contains($recovered, 'name="image_delete" value="1" checked'), 'Obnova rozepsaného článku po duplicitním slugu.');
        $check(!str_contains($get('blog_form.php?id=' . $own . '&err=slug')['body'], 'Neuložený titulek'), 'Obnova článku musí být jednorázová.');
        $missing = $post('blog_save.php', ['title' => ''] + $save);
        $recovered = $get('blog_form.php?id=' . $own . '&err=title_required')['body'];
        $check(str_contains(responseLocationHeaderValue($missing['headers']), 'err=title_required')
            && httpIntegrationFieldHasAriaInvalid($recovered, 'title') && !httpIntegrationFieldHasAriaInvalid($recovered, 'content')
            && str_contains($recovered, 'Rozepsaný článek'), 'Chybějící titulek nesmí označit vyplněný text článku za chybný.');
        $post('blog_save.php', ['blog_id' => $target, 'category_selection_mode' => 'auto', 'missing_category_action' => 'create',
            'tags' => [], 'missing_tags_action' => 'create', 'publish_at' => 'invalid'] + $save);
        foreach (['cms_categories', 'cms_tags'] as $table) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE blog_id = ? AND slug = ?");
            $stmt->execute([$target, $prefix]);
            $check((int)$stmt->fetchColumn() === 0, 'Chyba data nesmí zanechat taxonomii v ' . $table);
        }
        $post('blog_save.php', ['related_article_ids' => [$ids['expired']]] + $save);
        $check($read($own) === $original, 'Ukončený článek se nesmí nově přiřadit jako související.');
        $pdo->exec("CREATE TRIGGER {$trigger} BEFORE UPDATE ON cms_articles FOR EACH ROW BEGIN IF OLD.id = {$own}
            THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='RC article owned write failure'; END IF; END");
        $triggerCreated = true;
        $failed = $post('blog_save.php', ['image_delete' => '1'] + $save);
        $pdo->exec("DROP TRIGGER {$trigger}");
        $triggerCreated = false;
        $check(str_contains(responseLocationHeaderValue($failed['headers']), 'err=save_failed') && $read($own) === $original && is_file($path),
            'Neúspěšný zápis nesmí změnit obsah ani odstranit obrázek.');
        $copy = $post('blog_clone.php', ['id' => $own]);
        $copyId = (int)$pdo->query("SELECT id FROM cms_articles WHERE slug = '{$prefix}-own-kopie'")->fetchColumn();
        $clone = $read($copyId);
        $check($copyId > 0 && str_contains(responseLocationHeaderValue($copy['headers']), 'blog_form.php?id=' . $copyId)
            && $clone['status'] === 'draft' && $clone['image_file'] === $filename
            && (int)$pdo->query("SELECT tag_id FROM cms_article_tags WHERE article_id = {$copyId}")->fetchColumn() === $tag, 'Kopie musí být koncept se štítkem a obrázkem.');
        if ($copyId > 0) {
            $post('blog_bulk.php', ['action' => 'set_published', 'ids' => [$copyId]]);
            $check($read($copyId)['status'] === 'draft', 'Autor nesmí hromadně publikovat ani nechtěně předat koncept.');
            $post('blog_bulk.php', ['action' => 'set_pending', 'ids' => [$copyId, $copyId]]);
            $check($read($copyId)['status'] === 'pending' && str_contains($get('blog.php')['body'], 'Vybráno: 1. Změněno: 1.'), 'Změna stavu musí přiznat skutečný počet změn.');
            $post('blog_bulk.php', ['action' => 'delete', 'ids' => [$copyId], 'confirm_article_bulk_delete' => '1']);
            $post('blog_save.php', ['image_delete' => '1'] + $save);
            clearstatcache(true, $path);
            $check($read($own)['image_file'] === '' && $read($own)['status'] === 'published' && is_file($path), 'Kopie v Koši musí zachovat obrázek.');
            postUrl($url . 'trash.php', ['csrf_token' => $admin['csrf'], 'module' => 'articles',
                'id' => (string)$copyId, 'action' => 'purge', 'confirm_permanent_delete' => '1'], $admin['cookie'], 0);
            clearstatcache(true, $path);
            $check($read($copyId) === [] && !is_file($path), 'Po odstranění poslední kopie se má obrázek uklidit.');
        }
    } catch (Throwable $e) {
        $issues[] = $e->getMessage();
    } finally {
        if ($triggerCreated) {
            $pdo->exec("DROP TRIGGER {$trigger}");
        }
        foreach ($pdo->query("SELECT id FROM cms_articles WHERE slug LIKE '{$prefix}-%'")->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $pdo->prepare("DELETE FROM cms_page_views WHERE page_type = 'article' AND page_ref_id = ?")->execute([$id]);
            foreach (['cms_article_tags', 'cms_article_related', 'cms_blog_series_items'] as $table) {
                $pdo->prepare("DELETE FROM {$table} WHERE article_id = ?")->execute([$id]);
            }
            foreach (['cms_content_locks', 'cms_revisions'] as $table) {
                $pdo->prepare("DELETE FROM {$table} WHERE entity_type = 'article' AND entity_id = ?")->execute([$id]);
            }
            $pdo->prepare('DELETE FROM cms_articles WHERE id = ?')->execute([$id]);
        }
        $pdo->prepare('DELETE FROM cms_tags WHERE slug = ?')->execute([$prefix]);
        $pdo->prepare('DELETE FROM cms_blog_series WHERE slug = ?')->execute([$prefix]);
        $pdo->prepare('DELETE FROM cms_redirects WHERE old_path LIKE ?')->execute(['%/' . $prefix . '-move-%']);
        $pdo->prepare('DELETE FROM cms_categories WHERE slug = ?')->execute([$prefix]);
        if (is_file($path)) {
            unlink($path);
        }
    }
    return $issues;
}
