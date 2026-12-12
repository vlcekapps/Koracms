<?php

declare(strict_types=1);

/**
 * @param array{cookie:string,csrf:string} $session
 * @return list<string>
 */
function rcBulkTrashHttpChecks(PDO $pdo, string $baseUrl, array $session): array
{
    $prefix = 'rc-bulk-' . bin2hex(random_bytes(7));
    $trigger = str_replace('-', '_', $prefix);
    $triggerActive = false;
    $root = $baseUrl . BASE_URL;
    $tables = ['events' => 'cms_events', 'downloads' => 'cms_downloads', 'board' => 'cms_board',
        'food' => 'cms_food_cards', 'pages' => 'cms_pages', 'polls' => 'cms_polls'];
    $ids = $settings = $issues = [];
    $orderId = $blogId = 0;
    $filePath = dirname(__DIR__) . '/uploads/downloads/' . $prefix . '.txt';
    $fileCreated = false;
    $check = static function (bool $ok, string $message): void {
        if (!$ok) {
            throw new RuntimeException($message);
        }
    };
    $post = static fn (string $endpoint, array $data): array => postUrl($root . '/admin/' . $endpoint,
        $data + ['csrf_token' => $session['csrf']], $session['cookie'], 0);
    $get = static fn (string $path): array => fetchUrl($root . '/admin/' . $path, $session['cookie'], 0);
    $rows = static function (string $sql, array $params) use ($pdo): array {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    };
    $dom = static function (array $response) use ($check): DOMXPath {
        $check(httpIntegrationStatusCode($response) === 200, 'Overview HTTP failed');
        $doc = new DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8">' . $response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($doc);
        foreach ($xpath->query('//*[@aria-describedby or @aria-labelledby]') as $node) {
            foreach (['aria-describedby', 'aria-labelledby'] as $attr) {
                foreach (preg_split('/\s+/', trim($node->getAttribute($attr)), -1, PREG_SPLIT_NO_EMPTY) as $target) {
                    $check($xpath->query('//*[@id="' . $target . '"]')->length === 1, 'Invalid bulk or trash ARIA target: ' . $target);
                }
            }
        }
        return $xpath;
    };
    try {
        foreach (['polls', 'events', 'board', 'food', 'blog', 'downloads'] as $key) {
            $settings[$key] = getSetting('module_' . $key, '0');
            saveSetting('module_' . $key, '1');
        }
        $check(httpIntegrationStatusCode(fetchUrl($root . '/search.php?q%5B%5D=ignored', '', 0)) === 200, 'Non-text search must not crash');
        $check(getBlogBySlug($prefix) === null, 'Unexpected test blog collision');
        $pdo->prepare('INSERT INTO cms_blogs (name, slug) VALUES (?,?)')->execute([$prefix, $prefix]);
        $blogId = (int)$pdo->lastInsertId();
        clearBlogCache();
        $check((int)(getBlogBySlug($prefix)['id'] ?? 0) === $blogId, 'Blog cache stayed stale after refresh');
        $check(koraEnsureDirectory(dirname($filePath)), 'Cannot create download test directory');
        $handle = fopen($filePath, 'xb');
        $check($handle !== false, 'Cannot create download test file');
        $fileCreated = true;
        fwrite($handle, $prefix);
        fclose($handle);
        foreach ($tables as $module => $table) {
            $slug = $prefix . '-' . $module;
            // Schedule the board fixture in the future: no subscriber mail, even on restore.
            [$fields, $params] = match ($module) {
                'pages' => ['title, slug, blog_id, status', [$slug, $slug, $blogId, 'draft']],
                'events' => ['title, slug, event_date, status', [$slug, $slug, '2037-01-01 09:00:00', 'draft']],
                'board' => ['title, slug, posted_date, status', [$slug, $slug, date('Y-m-d', strtotime('+1 month')), 'draft']],
                'downloads' => ['title, slug, filename, status, is_featured, release_date', [$slug, $slug, basename($filePath), 'draft', 1, '2037-01-01']],
                'polls' => ['question, slug', [$slug, $slug]],
                'food' => ['title, slug', [$slug, $slug]],
            };
            $marks = implode(',', array_fill(0, count($params), '?'));
            $pdo->prepare("INSERT INTO {$table} ({$fields}) VALUES ({$marks})")->execute($params);
            $ids[$module] = $id = (int)$pdo->lastInsertId();
            $read = static fn (): array => $rows("SELECT * FROM {$table} WHERE id = ? AND slug = ?", [$id, $slug])[0] ?? [];
            $draft = in_array($module, ['pages', 'events', 'downloads', 'board'], true);
            $list = $module . '.php?q=' . $slug . ($draft ? '&status=draft' : '');
            $overview = $dom($get($list));
            $check($overview->query('//form[@method="get"]/fieldset[legend]')->length >= 1
                && $overview->query('//form[@id="bulk-form"]//button[@value="delete" and contains(., "do Koše")]')->length === 1,
                $module . ': missing named filters or trash action');
            $redirect = BASE_URL . '/admin/' . $list;
            $check($overview->evaluate('string(//form[@id="bulk-form"]/input[@name="redirect"]/@value)') === $redirect, $module . ': filter lost');
            if ($draft) {
                $check($overview->query('//tbody/tr[.//input[@name="ids[]"]]/td/strong[.="Koncept"]')->length === 1, $module . ': wrong draft state');
            }
            $trash = ['module' => $module === 'food' ? 'food_cards' : $module, 'id' => $id];
            $bulk = ['module' => $module, 'ids' => [$id], 'redirect' => $redirect, 'confirm_bulk_delete' => '1'];
            $delete = $bulk + ['action' => 'delete'];
            $before = $read();
            $post('bulk.php', ['ids' => [$id, 2147483647]] + $delete);
            $check($before === $read(), $module . ': partial selection changed data');
            if (in_array($module, ['polls', 'pages'], true)) {
                $entity = $module === 'polls' ? 'poll' : 'page';
                $endpoint = $module === 'polls' ? 'polls_delete.php' : 'page_delete.php';
                $field = 'confirm_' . $entity . '_delete_' . $id;
                $single = ['id' => $id, 'redirect' => $redirect];
                $invalidCsrf = requestRawUrl('POST', $root . '/admin/' . $endpoint, http_build_query(['csrf_token' => 'invalid', $field => '1'] + $single),
                    'application/x-www-form-urlencoded', $session['cookie'], 0);
                $check(httpIntegrationStatusCode($get($endpoint)) === 405 && httpIntegrationStatusCode($invalidCsrf) === 403,
                    $module . ': method or CSRF protection failed');
                $reject = $post($endpoint, [$field . '0' => '1'] + $single);
                $suffix = '&delete_error=confirm_required&delete_error_id=' . $id;
                $check(responseHasLocationHeader($reject['headers'], $redirect . $suffix, $baseUrl) && $before === $read(),
                    $module . ': wrong consent changed data or lost return path');
                $error = $dom($get($list . $suffix));
                $check($error->query('//fieldset[legend]//input[@id="' . $field . '" and @aria-invalid="true" and not(@checked)]')->length === 1
                    && $error->query('//label[@for="' . $field . '"]')->length === 1 && $error->query('//*[@role="alert"]')->length >= 1,
                    $module . ': missing accessible confirmation error');
                $post($endpoint, [$field => '1'] + $single);
                $check(!empty($read()['deleted_at']), $module . ': confirmed single trash failed');
                $post('trash.php', ['action' => 'restore'] + $trash);
            }
            if ($module === 'food') {
                $pdo->prepare("INSERT INTO cms_food_orders (card_id,card_title,reference_code,customer_name,customer_email) VALUES (?,?,?,'RC','test@example.invalid')")
                    ->execute([$id, $slug, $prefix]);
                $orderId = (int)$pdo->lastInsertId();
                $pdo->prepare('INSERT INTO cms_food_order_items (order_id,item_title) VALUES (?,?)')->execute([$orderId, $prefix]);
            }
            if ($module !== 'polls') {
                $post('bulk.php', ['action' => 'publish'] + $bulk);
                $check($read()['status'] === 'published' && (int)$read()['is_published'] === 1, $module . ': publish failed');
                $post('bulk.php', ['action' => 'hide'] + $bulk);
                $check($read()['status'] === 'published' && (int)$read()['is_published'] === 0, $module . ': hide submitted to approval');
                $post('bulk.php', ['action' => 'publish'] + $bulk);
                $check((int)$read()['is_published'] === 1, $module . ': republish did not enable visibility');
            }
            if ($module === 'board') {
                $pdo->exec("CREATE TRIGGER {$trigger} BEFORE INSERT ON cms_board_publication_events FOR EACH ROW
                    BEGIN IF NEW.board_id = {$id} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='RC owned event failure'; END IF; END");
                $triggerActive = true;
                $post('bulk.php', $delete);
                $check($read()['deleted_at'] === null, 'Board trash failed to roll back on event failure');
                $pdo->exec("DROP TRIGGER {$trigger}");
                $triggerActive = false;
            }
            $publicFile = $root . '/downloads/file.php?id=' . $id;
            $checkListing = static function (bool $visible) use ($module, $slug, $root, $check): void {
                if (!in_array($module, ['downloads', 'food'], true)) {
                    return;
                }
                $path = $module === 'food' ? foodCardPublicPath(['slug' => $slug]) : downloadPublicPath(['slug' => $slug]);
                $sitemap = fetchUrl($root . '/sitemap.php', '', 0);
                $check(httpIntegrationStatusCode($sitemap) === 200 && str_contains($sitemap['body'], $path . '</loc>') === $visible,
                    $module . ': sitemap ignored trash state, expected visible=' . (int)$visible);
                $response = fetchUrl($root . '/search.php?q=' . $slug, '', 0);
                $check(httpIntegrationStatusCode($response) === 200 && str_contains($response['body'], 'href="' . $path . '"') === $visible,
                    $module . ': search ignored trash state, expected visible=' . (int)$visible);
                if ($module === 'downloads') {
                    $widget = renderWidget_latest_downloads(['id' => 1, 'title' => 'Ke stažení'], ['count' => 10], 'footer');
                    $check(str_contains($widget, $path) === $visible, 'Downloads widget ignored trash state');
                    $check(str_contains(renderContentDownloadShortcode($slug), $path) === $visible, 'Download embed ignored trash state');
                }
            };
            $checkListing(true);
            $response = $post('bulk.php', $delete);
            $check(responseHasLocationHeader($response['headers'], $redirect, $baseUrl) && !empty($read()['deleted_at']), $module . ': bulk trash failed');
            $checkListing(false);
            if ($module === 'downloads') {
                $check(is_file($filePath) && httpIntegrationStatusCode(fetchUrl($publicFile, '', 0)) === 404, 'Trashed file not preserved privately');
            }
            if ($module === 'food') {
                $trashPage = $dom($get('trash.php'));
                $check($trashPage->query('//tr[contains(., "' . $slug . '")]//p[contains(., "objednávky")]')->length === 1, 'Missing Food order impact');
            }
            $post('trash.php', ['action' => 'restore'] + $trash);
            $check($read()['deleted_at'] === null, $module . ': restore failed');
            $checkListing(true);
            if ($module === 'board') {
                $check(array_column($rows('SELECT event_type FROM cms_board_publication_events WHERE board_id=? ORDER BY id', [$id]), 'event_type')
                    === ['deleted', 'restored'], 'Unexpected board publication events');
            } elseif ($module === 'food') {
                $check(count($rows('SELECT i.id FROM cms_food_orders o JOIN cms_food_order_items i ON i.order_id=o.id WHERE o.id=?', [$orderId])) === 1,
                    'Bulk trash lost food order');
            } elseif ($module === 'downloads') {
                $check(fetchUrl($publicFile, '', 0)['body'] === $prefix, 'Restored public file unavailable');
            }
            $post('bulk.php', $delete);
            $post('trash.php', ['action' => 'purge', 'confirm_permanent_delete' => '1'] + $trash);
            $check($read() === [], $module . ': permanent removal failed');
            if ($module === 'downloads') {
                clearstatcache(true, $filePath);
                $check(!file_exists($filePath), 'Download file remained after purge');
            } elseif ($module === 'food') {
                $check(!$rows('SELECT id FROM cms_food_orders WHERE id=?', [$orderId])
                    && !$rows('SELECT id FROM cms_food_order_items WHERE order_id=?', [$orderId]), 'Food purge left order data');
            }
        }
    } catch (Throwable $exception) {
        $issues[] = $exception->getMessage();
    } finally {
        if ($triggerActive) {
            $pdo->exec("DROP TRIGGER {$trigger}");
        }
        if ($orderId > 0) {
            $pdo->prepare('DELETE FROM cms_food_order_items WHERE order_id=?')->execute([$orderId]);
            $pdo->prepare('DELETE FROM cms_food_orders WHERE id=? AND reference_code=?')->execute([$orderId, $prefix]);
        }
        if (isset($ids['board'])) {
            $pdo->prepare('DELETE FROM cms_board_publication_events WHERE board_id=?')->execute([$ids['board']]);
        }
        foreach ($ids as $module => $id) {
            $pdo->prepare("DELETE FROM {$tables[$module]} WHERE id=? AND slug=?")->execute([$id, $prefix . '-' . $module]);
        }
        if ($blogId > 0) {
            $pdo->prepare('DELETE FROM cms_blogs WHERE id=? AND slug=?')->execute([$blogId, $prefix]);
            clearBlogCache();
        }
        if ($fileCreated && is_file($filePath) && file_get_contents($filePath) === $prefix) {
            unlink($filePath);
        }
        foreach ($settings as $key => $value) {
            saveSetting('module_' . $key, $value);
        }
    }
    return $issues;
}
