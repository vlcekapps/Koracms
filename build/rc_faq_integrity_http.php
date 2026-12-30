<?php

declare(strict_types=1);

/**
 * @param array{cookie:string,csrf:string} $adminSession
 * @return list<string>
 */
function rcFaqIntegrityHttpChecks(PDO $pdo, string $baseUrl, array $adminSession): array
{
    $prefix = 'rc-faq-' . bin2hex(random_bytes(8));
    $trigger = str_replace('-', '_', $prefix);
    $triggerCreated = false;
    $oldModule = getSetting('module_faq', '0');
    $oldEditor = getSetting('content_editor', 'html');
    $issues = [];
    $url = $baseUrl . BASE_URL . '/admin/';
    $cookie = $adminSession['cookie'];
    $get = static fn (string $path): array => fetchUrl($url . $path, $cookie, 0);
    $post = static fn (string $path, array $data): array => postUrl($url . $path, ['csrf_token' => $adminSession['csrf']] + $data, $cookie, 0);
    $check = static function (bool $ok, string $label): void {
        if (!$ok) {
            throw new RuntimeException($label);
        }
    };
    $rows = static function (string $query, array $params) use ($pdo): array {
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    };
    $read = static fn (int $id): array => $rows('SELECT * FROM cms_faqs WHERE id = ?', [$id])[0] ?? [];
    $snapshot = static fn (int $id): array => [
        $read($id),
        $rows("SELECT * FROM cms_revisions WHERE entity_type = 'faq' AND entity_id = ? ORDER BY id", [$id]),
        $rows('SELECT * FROM cms_redirects WHERE old_path = ?', [BASE_URL . '/faq/' . $prefix]),
        $rows('SELECT * FROM cms_faq_feedback WHERE faq_id = ?', [$id]),
    ];
    $dom = static function (array $response) use ($check): DOMXPath {
        $check(httpIntegrationStatusCode($response) === 200, 'FAQ editor or overview failed to load');
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $response['body']);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($doc);
        foreach (['aria-describedby', 'aria-labelledby'] as $attr) {
            foreach ($xpath->query('//*[@' . $attr . ']') as $node) {
                foreach (preg_split('/\s+/', trim($node->getAttribute($attr)), -1, PREG_SPLIT_NO_EMPTY) as $target) {
                    $check($xpath->query('//*[@id="' . $target . '"]')->length === 1, 'Missing or duplicate FAQ ARIA target: ' . $target);
                }
            }
        }
        return $xpath;
    };
    $failWrite = static function (string $operation, string $condition, callable $submit) use ($pdo, $trigger, &$triggerCreated): array {
        $pdo->exec("CREATE TRIGGER {$trigger} BEFORE {$operation} FOR EACH ROW BEGIN IF {$condition}
            THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='RC FAQ owned write failure'; END IF; END");
        $triggerCreated = true;
        $response = $submit();
        $pdo->exec("DROP TRIGGER {$trigger}");
        $triggerCreated = false;
        return $response;
    };
    try {
        saveSetting('module_faq', '1');
        saveSetting('content_editor', 'html');
        $insertCategory = $pdo->prepare('INSERT INTO cms_faq_categories (slug, name, parent_id, description, sort_order) VALUES (?,?,?,?,?)');
        $insertCategory->execute([$prefix, $prefix, null, 'Původní popis', 8]);
        $root = (int)$pdo->lastInsertId();
        $insertCategory->execute([$prefix . '-child', $prefix . '-child', $root, '', 1]);
        $child = (int)$pdo->lastInsertId();
        $catFields = ['update_id' => $root, 'name' => $prefix, 'slug' => $prefix . '-renamed', 'sort_order' => '0', 'description' => ''];
        $catState = static fn (): array => $rows('SELECT * FROM cms_faq_categories WHERE id IN (?,?) ORDER BY id', [$root, $child]);
        $beforeCats = $catState();
        $cycle = $dom($post('faq_cats.php', $catFields + ['parent_id' => $child]));
        $check($catState() === $beforeCats && $cycle->query('//select[@id="parent-' . $root . '" and @aria-invalid="true"]')->length === 1
            && $cycle->query('//input[@id="sort-' . $root . '" and @value="0"]')->length === 1
            && $cycle->query('//textarea[@id="description-' . $root . '" and not(text())]')->length === 1, 'FAQ cyclic parent accepted or form reset');
        $catFailure = $failWrite('INSERT ON cms_redirects', 'NEW.old_path = ' . $pdo->quote(faqCategoryPath($beforeCats[0])), static fn () => $post('faq_cats.php', $catFields));
        $check($catState() === $beforeCats && $dom($catFailure)->query('//*[@id="form-error" and @role="alert"]')->length === 1, 'FAQ category redirect failure not atomic');

        $reviewField = 'faq_category_review_' . $root;
        $firstReview = extractHiddenInputValue($get('faq_cats.php')['body'], $reviewField);
        $fields = ['question' => $prefix, 'answer' => 'Původní odpověď', 'slug' => $prefix, 'article_status' => 'draft', 'category_id' => $root, 'is_published' => '1'];
        $created = $post('faq_save.php', $fields);
        $id = (int)($rows('SELECT id FROM cms_faqs WHERE slug = ?', [$prefix])[0]['id'] ?? 0);
        $check(httpIntegrationStatusCode($created) === 302 && $id > 0, 'FAQ draft creation failed');
        $list = $dom($get('faq.php?status=draft&q=' . $prefix));
        $check($list->query('//main//form[@method="get"]/fieldset[legend[normalize-space(.)="Filtrování otázek FAQ"]]')->length === 1
            && $list->query('//tbody/tr/td[5][normalize-space(.)="Koncept"]')->length === 1, 'FAQ draft presented as published or filter unnamed');
        $fields = ['id' => $id, 'slug' => $prefix . '-new', 'answer' => '<p>Rozepsaná odpověď</p>'] + $fields;
        $fields['faq_review'] = extractHiddenInputValue($get('faq_form.php?id=' . $id)['body'], 'faq_review');
        $check($fields['faq_review'] === faqEditorReview($read($id)), 'FAQ editor did not sign the stored version');
        $before = $snapshot($id);
        $approve = ['id' => $id, 'module' => 'faq', 'redirect' => BASE_URL . '/admin/faq.php'];
        $post('approve.php', $approve);
        $check($snapshot($id) === $before && str_contains($get('faq.php')['body'], 'Položka už nečeká'), 'Approval of non-pending FAQ changed content or lacked error');
        $staleDelete = $post('faq_cat_delete.php', [
            'id' => $root, 'confirm_faq_category_delete_' . $root => '1', $reviewField => $firstReview,
        ]);
        $check($firstReview !== '' && $catState() === $beforeCats && $snapshot($id) === $before
            && responseHasLocationHeader($staleDelete['headers'], BASE_URL . '/admin/faq_cats.php?delete_error=changed', $baseUrl),
            'FAQ stale category review accepted');
        $reviewPage = $get('faq_cats.php?delete_error=changed');
        $check($dom($reviewPage)->query('//*[@id="form-error" and @role="alert"]')->length === 1, 'FAQ stale review alert missing');
        $freshReview = extractHiddenInputValue($reviewPage['body'], $reviewField);
        $categoryFailure = $failWrite('DELETE ON cms_faq_categories', "OLD.id = {$root}", static fn () => $post('faq_cat_delete.php', [
            'id' => $root, 'confirm_faq_category_delete_' . $root => '1', $reviewField => $freshReview,
        ]));
        $check($catState() === $beforeCats && $snapshot($id) === $before
            && responseHasLocationHeader($categoryFailure['headers'], BASE_URL . '/admin/faq_cats.php?delete_error=failed', $baseUrl), 'FAQ delete failed to restore category relationships');
        foreach ([
            'UPDATE ON cms_faqs' => "NEW.id = {$id}",
            'INSERT ON cms_revisions' => "NEW.entity_type = 'faq' AND NEW.entity_id = {$id}",
            'INSERT ON cms_redirects' => 'NEW.old_path = ' . $pdo->quote(faqPublicPath($read($id))),
        ] as $operation => $condition) {
            $failed = $failWrite($operation, $condition, static fn () => $post('faq_save.php', $fields));
            $check($snapshot($id) === $before, 'FAQ rollback failed: ' . $operation);
            $check(responseHasLocationHeader($failed['headers'], BASE_URL . '/admin/faq_form.php?err=save&id=' . $id, $baseUrl), 'FAQ save error redirect failed: ' . $operation);
            $form = $dom($get('faq_form.php?err=save&id=' . $id));
            $check($form->evaluate('string(//textarea[@id="answer"])') === $fields['answer']
                && $form->query('//*[@role="alert" and @id="form-error"]')->length === 1, 'FAQ failed save lost submitted answer');
        }
        $post('faq_save.php', ['category_id' => '2147483647'] + $fields);
        $invalid = $dom($get('faq_form.php?err=category&id=' . $id));
        $check($invalid->query('//select[@name="category_id" and @aria-invalid="true"]')->length === 1 && $snapshot($id) === $before, 'FAQ accepted missing category');
        saveSetting('content_editor', 'wysiwyg');
        $post('faq_save.php', ['answer' => '<p><br></p>'] + $fields);
        $invalid = $dom($get('faq_form.php?err=required&id=' . $id));
        $check($invalid->query('//textarea[@id="answer" and @aria-invalid="true" and not(@hidden)]')->length === 1
            && $invalid->query('//input[@id="question" and @aria-invalid]')->length === 0 && $snapshot($id) === $before, 'FAQ editor mislabels missing answer');
        $post('faq_save.php', ['question' => ''] + $fields);
        $invalid = $dom($get('faq_form.php?err=required&id=' . $id));
        $check($invalid->query('//*[@id="editor-answer"]/*')->length === 0 && $invalid->evaluate('string(//textarea[@id="answer"])') === $fields['answer'], 'FAQ editor embeds raw answer in markup');
        saveSetting('content_editor', 'html');
        $pdo->prepare('UPDATE cms_faqs SET meta_description = ? WHERE id = ?')->execute(['Jiný správce', $id]);
        $concurrent = $snapshot($id);
        $conflict = $post('faq_save.php?q=' . $prefix . '&redirect=ignored', $fields);
        $recovery = 'faq_form.php?err=changed&id=' . $id . '&q=' . $prefix;
        $check(responseHasLocationHeader($conflict['headers'], BASE_URL . '/admin/' . $recovery, $baseUrl)
            && $snapshot($id) === $concurrent, 'FAQ editor overwrote a concurrent metadata change or lost filters');
        $rescue = $dom($get($recovery));
        $check($rescue->evaluate('string(//textarea[@id="answer"])') === $fields['answer']
            && $rescue->query('//button[@disabled and @aria-describedby="form-error"]')->length === 1
            && $rescue->query('//input[@name="faq_review" and @value=""]')->length === 1
            && $rescue->query('//a[@target="_blank" and contains(@href,"faq_form.php?id=' . $id . '&q=' . $prefix . '")]')->length === 1,
            'Stale FAQ form lost the answer or offered to overwrite the new version');
        $fields['faq_review'] = extractHiddenInputValue($get('faq_form.php?id=' . $id)['body'], 'faq_review');
        $post('faq_save.php', $fields);
        $saved = $snapshot($id);
        $check($saved[0]['answer'] === $fields['answer'] && $saved[1] !== [] && $saved[2][0]['new_path'] === faqPublicPath($saved[0]), 'FAQ save missed revision or canonical redirect');
        $pdo->prepare("INSERT INTO cms_faq_feedback (faq_id,vote,visitor_hash) VALUES (?,'helpful',?)")->execute([$id, hash('sha256', $prefix)]);
        $pdo->prepare("UPDATE cms_faqs SET status = 'pending', is_published = 0, sort_order = -1 WHERE id = ?")->execute([$id]);
        $queue = $get('review_queue.php?scope=content');
        $queueReview = $dom($queue)->evaluate('string(//form[@action="approve.php" and input[@name="module" and @value="faq"] and input[@name="id" and @value="' . $id . '"]]/input[@name="faq_review"]/@value)');
        $check($queueReview === faqEditorReview($read($id)), 'FAQ review queue did not include current version');
        $check(str_contains($queue['body'], 'Schválit<span class="sr-only">: FAQ, ' . $prefix), 'Pending FAQ missing named approval in queue');
        $before = $snapshot($id);
        foreach (['approve.php', 'bulk.php', 'faq_save.php', 'faq_delete.php', 'faq_cat_delete.php'] as $endpoint) {
            $check(httpIntegrationStatusCode($get($endpoint)) === 405, 'Write endpoint allowed GET: ' . $endpoint);
            $bad = requestRawUrl('POST', $url . $endpoint, http_build_query(['csrf_token' => 'invalid'] + $approve), 'application/x-www-form-urlencoded', $cookie, 0);
            $check(httpIntegrationStatusCode($bad) === 403 && $snapshot($id) === $before, 'Invalid CSRF not rejected: ' . $endpoint);
        }
        $bulk = ['module' => 'faq', 'action' => 'delete', 'ids' => [$id], 'confirm_bulk_delete' => '1'];
        saveSetting('module_faq', '0');
        foreach (['bulk.php' => $bulk, 'approve.php' => $approve, 'faq_save.php' => $fields] as $endpoint => $payload) {
            $check(httpIntegrationStatusCode($post($endpoint, $payload)) === 403 && $snapshot($id) === $before, 'Disabled FAQ allowed ' . $endpoint);
        }
        saveSetting('module_faq', '1');
        $post('bulk.php', ['ids' => [$id, 'invalid']] + $bulk);
        $post('faq_delete.php', ['id' => $id, 'confirm_faq_delete_' . ($id + 1) => '1']);
        $confirm = $dom($get('faq.php?delete_error=confirm_required&delete_error_id=' . $id . '&q=' . $prefix));
        $check($snapshot($id) === $before && $confirm->query('//input[@name="confirm_faq_delete_' . $id . '" and @aria-invalid="true" and not(@checked)]')->length === 1, 'FAQ accepted mismatched consent or invalid bulk IDs');
        $delete = ['id' => $id, 'confirm_faq_delete_' . $id => '1'];
        foreach (['', $fields['faq_review']] as $obsolete) {
            $post('approve.php', ['faq_review' => $obsolete] + $approve);
            $post('bulk.php', ['faq_reviews' => [$id => $obsolete]] + $bulk);
            $post('faq_delete.php', ['faq_review' => $obsolete] + $delete);
            $check($snapshot($id) === $before, 'Unreviewed or stale FAQ approved or deleted');
        }
        $post('faq_delete.php', ['faq_review' => $queueReview] + $delete);
        $trashed = $snapshot($id);
        $check(!empty($trashed[0]['deleted_at']) && !str_contains($get('review_queue.php?scope=content')['body'], $prefix), 'Trash remained in FAQ queue');
        $post('approve.php', $approve);
        $post('bulk.php', ['action' => 'publish'] + $bulk);
        $post('faq_save.php', $fields);
        $rescue = $dom($get('faq_form.php?err=missing&id=' . $id));
        $check($snapshot($id) === $trashed && $rescue->query('//button[@disabled and @aria-describedby="form-error"]')->length === 1
            && $rescue->evaluate('string(//textarea[@id="answer"])') === $fields['answer'] && httpIntegrationStatusCode($get('faq_form.php?id=' . $id)) === 302, 'Stale FAQ changed trash or lost rescue text');
        $trash = ['module' => 'faq', 'id' => $id];
        $post('trash.php', ['action' => 'restore'] + $trash);
        $post('approve.php', ['faq_review' => $queueReview] + $approve);
        $check($read($id)['status'] === 'published' && (int)$read($id)['is_published'] === 1, 'Pending FAQ approval failed');
        foreach (['hide' => 0, 'publish' => 1] as $action => $expected) {
            $post('bulk.php', ['action' => $action, 'faq_reviews' => [$id => faqEditorReview($read($id))]] + $bulk);
            $check((int)$read($id)['is_published'] === $expected && $read($id)['status'] === 'published', 'Bulk FAQ visibility failed: ' . $action);
        }
        $post('bulk.php', ['faq_reviews' => [$id => faqEditorReview($read($id))]] + $bulk);
        $trashed = $snapshot($id);
        $check(!empty($trashed[0]['deleted_at']) && $trashed[1] !== [] && $trashed[2] !== [] && $trashed[3] !== [], 'Bulk FAQ trash lost dependencies');
        $post('trash.php', ['action' => 'purge', 'confirm_permanent_delete' => '1'] + $trash);
        $check($snapshot($id) === [[], [], [], []], 'FAQ purge left feedback, history or redirects');

        $term = 'dotaz' . bin2hex(random_bytes(5));
        $pdo->prepare('UPDATE cms_faq_categories SET name = ? WHERE id IN (?, ?)')->execute([$term, $root, $child]);
        $insertFaq = $pdo->prepare("INSERT INTO cms_faqs (category_id, slug, question, excerpt, answer, status, is_published)
            VALUES (?, ?, ?, '', 'Odpověď', 'published', 1)");
        $insertFaq->execute([null, $prefix . '-elsewhere', $term]);
        for ($i = 1; $i <= 13; $i++) {
            $insertFaq->execute([$child, $prefix . '-' . $i, $prefix . ' otázka ' . $i]);
        }
        $index = $baseUrl . BASE_URL . '/faq/index.php?kat=' . $root . '&q=' . $term;
        $public = $dom(fetchUrl($index . '&strana=2&zobrazeni=inline', '', 0));
        $check($public->query('//details[@open and contains(@class,"toggle-card")]')->length === 1
            && $public->query('//select[@id="faq-filter-category"]/option[normalize-space(.)="' . $term . ' / ' . $term . '"]')->length === 1,
            'FAQ category search, second page or duplicate navigation labels lost');
        $check($public->query('//a[contains(@href,"strana=2") and contains(.,"Přehled karet")]')->length === 1
            && $public->query('//a[contains(.,"Otevřít samostatný detail") and contains(.,"' . $prefix . '")]')->length === 1,
            'FAQ switch lost page or inline links have no question');
        $literal = $dom(fetchUrl($baseUrl . BASE_URL . '/faq/index.php?kat=' . $root . '&q=%25', '', 0));
        $check($literal->query('//main//a[contains(.,"Zobrazit odpověď")]')->length === 0, 'FAQ wildcard not literal');
        $check($public->evaluate('boolean(//title[contains(.,"strana 2")])')
            && $public->evaluate('boolean(//form[@role="search" and @aria-labelledby="faq-filter-title"]//input[@maxlength="200"])')
            && !$public->evaluate('boolean(//details//p[contains(@class,"article-shell__lead")])'),
            'FAQ page title, search landmark or duplicate answer in inline mode');
        $faqBase = BASE_URL . '/faq/index.php';
        foreach (['?kat[]=2' => 'faq-filter-category', '?kat=0' => 'faq-filter-category',
            '?q[]=x' => 'faq-search-q', '?q=' . str_repeat('a', 201) => 'faq-search-q'] as $suffix => $field) {
            $badFilter = $dom(fetchUrl($baseUrl . $faqBase . $suffix, '', 0));
            $check($badFilter->evaluate('boolean(//*[@id="' . $field . '" and @aria-invalid="true" and @autofocus and @aria-describedby])')
                && !$badFilter->evaluate('boolean(//main//*[@id="faq-results"] | //main//a[contains(.,"Zobrazit odpověď")])'),
                'Malformed FAQ filter silently broadened results: ' . $field);
        }
        foreach (['/faq/index.php?category_slug[]=' . $prefix, '/faq/item.php?slug=' . $prefix . '-1%21'] as $badPath) {
            $check(httpIntegrationStatusCode(fetchUrl($baseUrl . BASE_URL . $badPath, '', 0)) === 404, 'Malformed FAQ slug resolved to other content');
        }
        $inlineDetail = $public->evaluate('string(//details//a[contains(.,"Otevřít samostatný detail")]/@href)');
        $answerPage = $dom(fetchUrl($baseUrl . $inlineDetail, '', 0));
        $back = $answerPage->evaluate('string(//main//a[contains(.,"Zpět na znalostní bázi")]/@href)');
        parse_str((string)parse_url($back, PHP_URL_QUERY), $backFilters);
        $check(parse_url($back, PHP_URL_PATH) === BASE_URL . '/faq/kategorie/' . $prefix
            && ($backFilters['q'] ?? '') === $term && ($backFilters['zobrazeni'] ?? '') === 'inline'
            && ($backFilters['strana'] ?? '') === '2' && parse_url($back, PHP_URL_FRAGMENT) === 'faq-results'
            && $public->evaluate('boolean(//*[@id="faq-results" and @tabindex="-1"])'), 'FAQ return lost parent category, filters or target');

        $session = koraPrimeTestSession([], 'kora-' . $prefix);
        $tabs = [];
        foreach ([1, 2] as $i) {
            $detail = $baseUrl . BASE_URL . '/faq/' . $prefix . '-' . $i;
            $tab = fetchUrl($detail, $session['cookie'], 0);
            $detailDom = $dom($tab);
            $check(!$detailDom->evaluate('boolean(//main//p[contains(@class,"article-shell__lead")])')
                && $detailDom->evaluate('boolean(//main//a[@href="' . $faqBase . '#faq-results"])'),
                'FAQ duplicated the answer or narrowed the unfiltered return link');
            $tabs[$detail] = ['csrf_token' => extractHiddenInputValue($tab['body'], 'csrf_token'),
                'feedback_version' => extractHiddenInputValue($tab['body'], 'feedback_version'), 'vote' => 'helpful'];
        }
        foreach ($tabs as $detail => $fields) {
            $sent = postUrl($detail, $fields, $session['cookie'], 0);
            $check(httpIntegrationStatusCode($sent) === 302, 'Failed to send feedback from two FAQ tabs');
        }
        foreach (array_reverse(array_keys($tabs)) as $detail) {
            $thanks = $dom(fetchUrl($detail . '?feedback=thanks', $session['cookie'], 0));
            $check($thanks->evaluate('boolean(//*[@role="status" and @autofocus and @aria-labelledby="faq-feedback-success"])'),
                'Missing focused confirmation for an independently rated FAQ');
        }
        $visible = faqSitemapCategories($pdo);
        $check(isset($visible[$root], $visible[$child]), 'FAQ parent category missing from sitemap');
        for ($i = 14; $i <= 21; $i++) {
            $insertFaq->execute([$child, $prefix . '-' . $i, $prefix . ' otázka ' . $i . ($i === 21 ? ' 100%_!' : '')]);
        }
        $overview = 'faq.php?kat=' . $root . '&status=published&q=';
        $adminList = $dom($get($overview . $prefix . '&strana=2'));
        $check($adminList->query('//*[@tabindex="0" and @aria-labelledby="faq-overview-caption"]//tbody/tr')->length === 1
            && $adminList->query('//a[contains(@href,"faq_form.php?id=") and contains(@href,"strana=2") and contains(@href,"kat=' . $root . '") and contains(@href,"status=published") and contains(@href,"q=' . $prefix . '")]')->length === 1,
            'FAQ parent filter, pagination, responsive table or return context lost');
        $check($dom($get($overview . rawurlencode('%_!')))->query('//main//tbody/tr')->length === 1, 'FAQ admin wildcard not literal');
        $pair = $rows('SELECT * FROM cms_faqs WHERE category_id = ? ORDER BY id LIMIT 2', [$child]);
        $post('bulk.php', ['action' => 'hide', 'ids' => array_column($pair, 'id'),
            'faq_reviews' => [$pair[0]['id'] => faqEditorReview($pair[0]), $pair[1]['id'] => 'old']] + $bulk);
        $check($read((int)$pair[0]['id']) === $pair[0] && $read((int)$pair[1]['id']) === $pair[1], 'Stale selection changed part of the FAQ batch');
        $pdo->prepare("UPDATE cms_faqs SET status = 'pending' WHERE category_id = ?")->execute([$child]);
        $visible = faqSitemapCategories($pdo);
        $check(!isset($visible[$root]) && !isset($visible[$child]), 'FAQ hidden children leaked to sitemap');
    } catch (Throwable $exception) {
        $issues[] = $exception->getMessage();
    } finally {
        if ($triggerCreated) {
            $pdo->exec("DROP TRIGGER {$trigger}");
        }
        foreach ($rows('SELECT id FROM cms_faqs WHERE slug LIKE ?', [$prefix . '%']) as $row) {
            $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'faq' AND entity_id = ?")->execute([$row['id']]);
            $pdo->prepare('DELETE FROM cms_faq_feedback WHERE faq_id = ?')->execute([$row['id']]);
            $pdo->prepare('DELETE FROM cms_faqs WHERE id = ?')->execute([$row['id']]);
        }
        $pdo->prepare('DELETE FROM cms_faq_categories WHERE slug LIKE ?')->execute([$prefix . '%']);
        $pdo->prepare('DELETE FROM cms_redirects WHERE old_path IN (?,?)')->execute([BASE_URL . '/faq/' . $prefix, BASE_URL . '/faq/kategorie/' . $prefix]);
        saveSetting('content_editor', $oldEditor);
        saveSetting('module_faq', $oldModule);
    }
    return $issues;
}
