<?php

declare(strict_types=1);

/**
 * @param array{cookie:string,csrf:string} $adminSession
 * @return list<string>
 */
function rcNewsIntegrityHttpChecks(PDO $pdo, string $baseUrl, array $adminSession): array
{
    $prefix = 'rc-news-' . bin2hex(random_bytes(8));
    $trigger = 'rc_news_' . bin2hex(random_bytes(8));
    $oldModule = getSetting('module_news', '0');
    $ids = $issues = [];
    $triggerCreated = false;
    $authorId = null;
    $authorSessionId = '';
    $originalSessionId = session_id();
    $cookie = $adminSession['cookie'];
    $check = static function (bool $ok, string $label): void {
        if (!$ok) {
            throw new RuntimeException($label);
        }
    };
    $get = static function (string $path) use ($baseUrl, &$cookie): array {
        return fetchUrl($baseUrl . BASE_URL . $path, $cookie, 0);
    };
    $send = static function (string $endpoint, array $fields) use ($get, $baseUrl, &$cookie, $check): array {
        $page = $get('/admin/news_form.php');
        $token = extractHiddenInputValue($page['body'], 'csrf_token');
        $check(httpIntegrationStatusCode($page) === 200 && $token !== '', 'Cannot obtain news CSRF');
        return postUrl($baseUrl . BASE_URL . '/admin/' . $endpoint, ['csrf_token' => $token] + $fields, $cookie, 0);
    };
    $read = static function (int $id) use ($pdo): array {
        $stmt = $pdo->prepare('SELECT * FROM cms_news WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: [];
    };
    $snapshot = static function () use ($pdo, &$ids, $prefix): array {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = $pdo->prepare('SELECT * FROM cms_news WHERE id IN (' . $placeholders . ') ORDER BY id');
        $rows->execute($ids);
        $revisions = $pdo->prepare("SELECT * FROM cms_revisions WHERE entity_type = 'news' AND entity_id IN ({$placeholders}) ORDER BY id");
        $revisions->execute($ids);
        $redirects = $pdo->prepare('SELECT * FROM cms_redirects WHERE old_path LIKE ? ORDER BY id');
        $redirects->execute([BASE_URL . '/news/' . $prefix . '%']);
        return [$rows->fetchAll(), $revisions->fetchAll(), $redirects->fetchAll()];
    };
    $aria = static function (string $html) use ($check): DOMXPath {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);
        foreach ($xpath->query('//*[@aria-describedby or @aria-labelledby]') as $element) {
            foreach (['aria-describedby', 'aria-labelledby'] as $attribute) {
                foreach (preg_split('/\s+/', trim($element->getAttribute($attribute)), -1, PREG_SPLIT_NO_EMPTY) as $target) {
                    $check($xpath->query('//*[@id="' . $target . '"]')->length === 1, 'Missing/duplicate news ARIA target ' . $target);
                }
            }
        }
        return $xpath;
    };
    $expectError = static function (array $response, string $error, ?int $id) use ($baseUrl, $check): void {
        $path = BASE_URL . '/admin/news_form.php' . ($id !== null ? '?id=' . $id . '&' : '?') . 'err=' . $error;
        $check(httpIntegrationStatusCode($response) === 302 && responseHasLocationHeader($response['headers'], $path, $baseUrl), 'News did not return expected error: ' . $error);
    };
    try {
        saveSetting('module_news', '1');
        $insert = $pdo->prepare("INSERT INTO cms_news (title,slug,content,status,preview_token) VALUES (?,?,?,'draft','')");
        foreach (['edited', 'other'] as $suffix) {
            $insert->execute([$prefix . '-' . $suffix, $prefix . '-' . $suffix, 'Původní česká novinka']);
            $ids[] = (int)$pdo->lastInsertId();
        }
        $id = $ids[0];
        $fields = ['id' => (string)$id, 'title' => $prefix . '-changed', 'slug' => $prefix . '-changed',
            'content' => '<p>Zachovaný český obsah novinky</p>', 'admin_note' => 'Zachovaná poznámka',
            'publish_at' => '2026-02-01T10:00', 'unpublish_at' => '2090-02-01T10:00',
            'meta_title' => 'Zachovaný titulek', 'meta_description' => 'Zachovaný popis', 'article_status' => 'draft'];
        $before = $snapshot();
        foreach (['update', 'revision', 'redirect', 'insert'] as $failure) {
            $sql = match ($failure) {
                'update' => "BEFORE UPDATE ON cms_news FOR EACH ROW BEGIN IF NEW.id = {$id} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Owned news update failure'; END IF; END",
                'revision' => "BEFORE INSERT ON cms_revisions FOR EACH ROW BEGIN IF NEW.entity_type = 'news' AND NEW.entity_id = {$id} THEN SIGNAL SQLSTATE '23000' SET MYSQL_ERRNO = 1644, MESSAGE_TEXT = 'Owned news revision failure'; END IF; END",
                'redirect' => "BEFORE INSERT ON cms_redirects FOR EACH ROW BEGIN IF NEW.old_path = " . $pdo->quote(newsPublicPath($read($id))) . " THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Owned news redirect failure'; END IF; END",
                'insert' => "BEFORE INSERT ON cms_news FOR EACH ROW BEGIN IF NEW.title = " . $pdo->quote($prefix . '-new') . " THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Owned news insert failure'; END IF; END",
            };
            $pdo->exec('CREATE TRIGGER ' . $trigger . ' ' . $sql);
            $triggerCreated = true;
            $attempt = $fields;
            $targetId = $id;
            if ($failure === 'insert') {
                unset($attempt['id']);
                $attempt['title'] = $attempt['slug'] = $prefix . '-new';
                $targetId = null;
            }
            $expectError($send('news_save.php', $attempt), 'save', $targetId);
            $check($snapshot() === $before, 'News failure changed content, preview token, history or redirects: ' . $failure);
            $pdo->exec('DROP TRIGGER ' . $trigger);
            $triggerCreated = false;
            $other = $get('/admin/news_form.php?id=' . $ids[1]);
            $check(!str_contains($other['body'], $fields['admin_note']), 'News draft leaked into another editor');
            $page = $get('/admin/news_form.php?' . ($targetId !== null ? 'id=' . $targetId . '&' : '') . 'err=save');
            $xpath = $aria($page['body']);
            $check(str_contains($page['body'], 'role="alert"') && str_contains($page['body'], 'Zachovaný český obsah novinky')
                && $xpath->query('//input[@name="publish_at" and @value="2026-02-01T10:00"]')->length === 1, 'News save failure lost accessible draft');
        }
        $expectError($send('news_save.php', array_replace($fields, ['slug' => $prefix . '-other'])), 'slug', $id);
        $check($snapshot() === $before, 'Duplicate news slug changed storage');
        $page = $get('/admin/news_form.php?id=' . $id . '&err=slug');
        $check($aria($page['body'])->query('//input[@name="slug" and @aria-invalid="true"]')->length === 1, 'News slug error is not field linked');
        $response = $send('news_save.php', $fields);
        $check(httpIntegrationStatusCode($response) === 302 && $read($id)['slug'] === $fields['slug'], 'News successful edit failed');
        $check((string)$read($id)['preview_token'] !== '', 'News edit did not create preview token');
        $redirect = $pdo->prepare('SELECT new_path FROM cms_redirects WHERE old_path = ?');
        $redirect->execute([newsPublicPath($before[0][0])]);
        $check($redirect->fetchColumn() === newsPublicPath($read($id)), 'News canonical redirect was not committed');
        $revision = $pdo->prepare("SELECT field_name FROM cms_revisions WHERE entity_type = 'news' AND entity_id = ?");
        $revision->execute([$id]);
        $check(in_array('publish_at', $revision->fetchAll(PDO::FETCH_COLUMN), true), 'News scheduled publication missing from revisions');
        $list = $get('/admin/news.php?' . http_build_query(['q' => $prefix, 'status' => 'draft']));
        $xpath = $aria($list['body']);
        $check($xpath->query('//option[@value="draft" and @selected]')->length === 1
            && $xpath->query('//tbody/tr/td[5][normalize-space(.)="Koncept"]')->length === 2, 'News list mislabels drafts or ignores draft filter');
        $check($xpath->query('//main//form[@method="get"]/fieldset[legend[normalize-space(.)="Filtrování novinek"]]')->length === 1, 'News filter is missing its named fieldset');

        $newFields = $fields;
        unset($newFields['id']);
        $newFields['title'] = $newFields['slug'] = $prefix . '-new';
        $response = $send('news_save.php', $newFields);
        $created = $pdo->prepare('SELECT id FROM cms_news WHERE slug = ?');
        $created->execute([$newFields['slug']]);
        $newId = (int)$created->fetchColumn();
        if ($newId > 0) {
            $ids[] = $newId;
        }
        $check(httpIntegrationStatusCode($response) === 302 && $newId > 0
            && $read($newId)['status'] === 'draft', 'News successful draft creation failed');

        $pdo->prepare("INSERT INTO cms_users (email,password,role,is_superadmin) VALUES (?,?,'author',0)")
            ->execute([$prefix . '@example.invalid', password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT)]);
        $authorId = (int)$pdo->lastInsertId();
        $authorSession = koraPrimeTestSession(['cms_logged_in' => true, 'cms_user_id' => $authorId,
            'cms_user_role' => 'author', 'cms_superadmin' => false, 'cms_user_name' => 'News audit author']);
        $authorSessionId = $authorSession['id'];
        $cookie = $authorSession['cookie'];
        $ownId = $ids[1];
        $pdo->prepare("UPDATE cms_news SET author_id = ?, status = 'published' WHERE id = ?")->execute([$authorId, $ownId]);
        $page = $get('/admin/news_form.php?id=' . $ownId);
        $xpath = $aria($page['body']);
        $check(
            $xpath->query('//select[@name="article_status"]/option[@value="published" and @selected]')->length === 1,
            'Author editor silently resets an existing published news status'
        );
        $before = $snapshot();
        $expectError($send('news_save.php', $fields), 'missing', $id);
        $check($snapshot() === $before, 'Author changed another author news');
        $denied = $send('news_delete.php', ['id' => (string)$id, 'confirm_news_delete_' . $id => '1']);
        $check(httpIntegrationStatusCode($denied) === 302 && $snapshot() === $before, 'Author deleted another author news');
        $ownFields = array_replace($fields, ['id' => (string)$ownId, 'slug' => $prefix . '-other', 'article_status' => 'published']);
        $response = $send('news_save.php', $ownFields);
        $check(httpIntegrationStatusCode($response) === 302 && $read($ownId)['status'] === 'published'
            && $read($ownId)['content'] === $ownFields['content'], 'Author cannot preserve an already published own news');
        $pdo->prepare("UPDATE cms_news SET status = 'draft' WHERE id = ?")->execute([$ownId]);
        $response = $send('news_save.php', $ownFields);
        $check(httpIntegrationStatusCode($response) === 302 && $read($ownId)['status'] === 'pending', 'Author bypassed news approval');
        $authorList = $aria($get('/admin/news.php?q=' . $prefix)['body']);
        $check($authorList->query('//form[@id="bulk-form"]//button[@value="publish" or @value="hide"]')->length === 0, 'Author offered unauthorized news publication');
        $selection = ['module' => 'news', 'ids' => [$ownId, $id], 'confirm_bulk_delete' => '1'];
        $before = $snapshot();
        foreach (['publish', 'hide'] as $action) {
            $denied = $send('bulk.php', $selection + ['action' => $action]);
            $check(httpIntegrationStatusCode($denied) === 403 && $snapshot() === $before, 'Author allowed bulk news status change');
        }
        $denied = $send('bulk.php', $selection + ['action' => 'delete']);
        $check(httpIntegrationStatusCode($denied) === 302 && $snapshot() === $before, 'Mixed author selection changed news');
        $ownTrash = $send('bulk.php', ['module' => 'news', 'action' => 'delete', 'ids' => [$ownId], 'confirm_bulk_delete' => '1']);
        $check(httpIntegrationStatusCode($ownTrash) === 302 && !empty($read($ownId)['deleted_at']), 'Own bulk deletion bypassed news trash');
        $cookie = $adminSession['cookie'];
        $before = $snapshot();
        $send('approve.php', ['module' => 'news', 'id' => $ownId]);
        $check($snapshot() === $before, 'Approval changed trashed news');
        $send('trash.php', ['module' => 'news', 'id' => $ownId, 'action' => 'restore']);
        $send('approve.php', ['module' => 'news', 'id' => $ownId]);
        $check($read($ownId)['status'] === 'published' && $read($ownId)['deleted_at'] === null, 'Confirmed editor approval of restored news failed');
        $before = $snapshot();
        foreach ([[], ['confirm_news_delete_' . $id => 'yes'], ['confirm_news_delete_' . $ids[1] => '1']] as $confirmation) {
            $denied = $send('news_delete.php', ['id' => (string)$id] + $confirmation);
            $check(httpIntegrationStatusCode($denied) === 302 && $snapshot() === $before, 'News accepted absent/invalid deletion confirmation');
        }
        $list = $get('/admin/news.php?' . http_build_query(['q' => $prefix, 'delete_error' => 'confirm_required', 'delete_error_id' => $id]));
        $xpath = $aria($list['body']);
        $check($xpath->query('//input[@name="confirm_news_delete_' . $id . '" and @aria-invalid="true" and not(@checked)]')->length === 1
            && $xpath->query('//form[@action="news_delete.php"]/fieldset[legend]')->length > 0, 'News delete error is inaccessible or restored consent');
        foreach (['news_save.php', 'news_delete.php'] as $endpoint) {
            $bad = requestRawUrl('POST', $baseUrl . BASE_URL . '/admin/' . $endpoint, http_build_query(['id' => $id, 'csrf_token' => 'invalid']), 'application/x-www-form-urlencoded', $adminSession['cookie'], 0);
            $check(httpIntegrationStatusCode($bad) === 403 && $snapshot() === $before, 'News accepted invalid CSRF');
            $check(httpIntegrationStatusCode($get('/admin/' . $endpoint)) === 405, 'News write endpoint accepted GET');
        }
        $deleted = $send('news_delete.php', ['id' => (string)$id, 'confirm_news_delete_' . $id => '1']);
        $check(httpIntegrationStatusCode($deleted) === 302 && $read($id)['deleted_at'] !== null, 'News confirmed trash failed');
        $before = $snapshot();
        $repeated = $send('news_delete.php', ['id' => (string)$id, 'confirm_news_delete_' . $id => '1']);
        $check(responseHasLocationHeader($repeated['headers'], BASE_URL . '/admin/news.php?delete_error=invalid&delete_error_id=' . $id, $baseUrl)
            && $snapshot() === $before, 'News repeated deletion claimed success');
        $check(httpIntegrationStatusCode($get('/admin/news_form.php?id=' . $id)) === 302, 'News editor opened a trashed item');
        $expectError($send('news_save.php', $fields), 'missing', $id);
        $check($snapshot() === $before, 'News stale save modified trash');
        $page = $get('/admin/news_form.php?id=' . $id . '&err=missing');
        $xpath = $aria($page['body']);
        $check(str_contains($page['body'], 'Zachovaný český obsah novinky')
            && $xpath->query('//button[@type="submit" and @disabled and @aria-describedby="form-error"]')->length === 1, 'News missing item lost rescue text or allowed save');
        saveSetting('module_news', '0');
        foreach (['news_save.php', 'news_delete.php'] as $endpoint) {
            $response = postUrl($baseUrl . BASE_URL . '/admin/' . $endpoint, ['csrf_token' => $adminSession['csrf'], 'id' => (string)$id], $adminSession['cookie'], 0);
            $check(httpIntegrationStatusCode($response) === 403 && $snapshot() === $before, 'Disabled news allowed write');
        }
    } catch (Throwable $exception) {
        $issues[] = $exception->getMessage();
    } finally {
        if ($triggerCreated) {
            $pdo->exec('DROP TRIGGER ' . $trigger);
        }
        // Also remove our uniquely named insert if a regressed handler inserted it before returning an error.
        $created = $pdo->prepare('SELECT id FROM cms_news WHERE slug = ?');
        $created->execute([$prefix . '-new']);
        $ids = array_unique([...$ids, ...array_map('intval', $created->fetchAll(PDO::FETCH_COLUMN))]);
        foreach ($ids as $id) {
            $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'news' AND entity_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM cms_content_locks WHERE entity_type = 'news' AND entity_id = ?")->execute([$id]);
            $pdo->prepare('DELETE FROM cms_news WHERE id = ?')->execute([$id]);
        }
        $pdo->prepare('DELETE FROM cms_redirects WHERE old_path LIKE ?')->execute([BASE_URL . '/news/' . $prefix . '%']);
        if ($authorSessionId !== '') {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            session_id($authorSessionId);
            session_start();
            session_destroy();
            if ($originalSessionId !== '') {
                session_id($originalSessionId);
                session_start();
                session_write_close();
            }
        }
        if ($authorId !== null) {
            $pdo->prepare('DELETE FROM cms_users WHERE id = ?')->execute([$authorId]);
        }
        saveSetting('module_news', $oldModule);
    }
    return $issues;
}
