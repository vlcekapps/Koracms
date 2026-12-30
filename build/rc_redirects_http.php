<?php

declare(strict_types=1);

/** @return list<string> */
function rcRedirectIndexChecks(): array
{
    // Use a dedicated connection. Its temporary table shadows only this connection's redirects.
    $db = new PDO(
        'mysql:host=' . $GLOBALS['server'] . ';dbname=' . $GLOBALS['database'] . ';charset=utf8mb4',
        $GLOBALS['user'],
        $GLOBALS['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
    $db->exec("CREATE TEMPORARY TABLE cms_redirects (
        id INT AUTO_INCREMENT PRIMARY KEY, old_path VARCHAR(500) NOT NULL, new_path VARCHAR(500) NOT NULL,
        status_code SMALLINT NOT NULL DEFAULT 301, hit_count INT NOT NULL DEFAULT 0,
        UNIQUE KEY uq_redirects_old_path (old_path(191))
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!str_contains((string)$db->query('SHOW CREATE TABLE cms_redirects')->fetchColumn(1), 'TEMPORARY TABLE')) {
        throw new RuntimeException('Expected an isolated temporary redirect table.');
    }
    $issues = [];
    $prefix = BASE_URL . '/' . str_repeat('a', 205);
    $one = $prefix . '1';
    $two = $prefix . '2';
    $end = BASE_URL . '/final';
    $db->prepare('INSERT INTO cms_redirects (old_path,new_path,hit_count) VALUES (?,?,7)')->execute([$one, $end]);
    try {
        upsertPathRedirect($db, $two, BASE_URL . '/other', 301, true);
        $issues[] = 'Legacy prefix collision was not rejected.';
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) !== 1062) {
            throw $e;
        }
    }

    require_once dirname(__DIR__) . '/lib/redirect_schema.php';
    if (!upgradeRedirectIndex($db) || upgradeRedirectIndex($db)) {
        $issues[] = 'Migration must upgrade the prefix index only once.';
    }
    upsertPathRedirect($db, $two, BASE_URL . '/other', 301, true);
    upsertPathRedirect($db, BASE_URL . strtoupper(substr($one, strlen(BASE_URL))), BASE_URL . '/upper', 301, true);
    $first = findPathRedirect($db, $one);
    if (!$first || $first['new_path'] !== $end || (int)$db->query('SELECT hit_count FROM cms_redirects WHERE id=1')->fetchColumn() !== 7
        || (int)$db->query('SELECT COUNT(*) FROM cms_redirects')->fetchColumn() !== 3) {
        $issues[] = 'Long and case-sensitive paths must coexist without altering existing rules or counts.';
    }
    $a = BASE_URL . '/a';
    $b = BASE_URL . '/b';
    $c = BASE_URL . '/c';
    upsertPathRedirect($db, $a, $b, 301, true);
    upsertPathRedirect($db, $b, $c, 301, true);
    if ((findPathRedirect($db, $a)['new_path'] ?? '') !== $c) {
        $issues[] = 'Earlier permanent aliases must skip the intermediate address.';
    }
    upsertPathRedirect($db, $c, $a, 301, true);
    if (findPathRedirect($db, $a) !== null || (findPathRedirect($db, $b)['new_path'] ?? '') !== $a
        || (findPathRedirect($db, $c)['new_path'] ?? '') !== $a) {
        $issues[] = 'Reverting a slug must not create a cycle or lose earlier aliases.';
    }
    $db->prepare('INSERT INTO cms_redirects (old_path, new_path) VALUES (?,?)')->execute([$a, BASE_URL . '/A']);
    deleteRedirectsTargetingPath($db, $a, true);
    if (findPathRedirect($db, $b) || findPathRedirect($db, $c) || !findPathRedirect($db, $a)) {
        $issues[] = 'Cleanup must remove only links to the exact target.';
    }
    return $issues;
}

/** @return list<string> */
function rcRedirectRulesHttp(PDO $pdo, string $baseUrl, string $cookie): array
{
    $issues = rcRedirectIndexChecks();
    $prefix = 'rc-redirect-' . bin2hex(random_bytes(6));
    $path = BASE_URL . '/news/' . $prefix;
    $admin = BASE_URL . '/admin/redirects.php?q=' . $prefix;
    $get = static fn (string $url): string => fetchUrl($baseUrl . $url, $cookie, 0)['body'];
    $submit = static fn (string $url, string $html, array $data): array => postUrl($baseUrl . $url, [
        'csrf_token' => extractHiddenInputValue($html, 'csrf_token'),
    ] + $data, $cookie, 0);
    $insert = $pdo->prepare('INSERT INTO cms_redirects (old_path, new_path, status_code) VALUES (?,?,?)');
    $general = BASE_URL . '/index.php';
    $specific = BASE_URL . '/changelog.php';
    $exact = $path . '?v=Two&lang=cs';

    try {
        $insert->execute([$path, $general, 301]);

        $new = ['form_action' => 'save_redirect', 'old_path' => $exact, 'new_path' => $specific, 'status_code' => '302'];
        $create = $submit($admin, $get($admin), $new);
        $rule = findPathRedirect($pdo, $exact);
        if (!responseHasLocationHeader($create['headers'], $admin . '&saved=add', $baseUrl) || !$rule || $rule['old_path'] !== $exact) {
            $issues[] = 'Exact rule creation must redirect to the filtered list.';
            return $issues;
        }
        $id = (int)$rule['id'];

        $edit = $admin . '&edit=' . $id;
        $original = $get($edit);
        $before = $get($admin);
        $review = extractHiddenInputValue($original, 'rule_review');
        foreach ([$exact => [$specific, 302], $path => [$general, 301], $path . '?other=1' => [$general, 301]] as $uri => [$destination, $code]) {
            $result = fetchUrl($baseUrl . $uri, '', 0);
            if (httpIntegrationStatusCode($result) !== $code || !responseHasLocationHeader($result['headers'], $destination, $baseUrl)) {
                $issues[] = 'Exact redirect must precede generic rule without forwarding extra parameters.';
            }
        }
        $head = requestRawUrl('HEAD', $baseUrl . $exact, '', 'text/plain', '', 0);
        if (httpIntegrationStatusCode($head) !== 302 || !responseHasLocationHeader($head['headers'], $specific, $baseUrl)
            || $head['body'] !== '' || (int)$pdo->query("SELECT hit_count FROM cms_redirects WHERE id = $id")->fetchColumn() !== 1) {
            $issues[] = 'HEAD must return the exact redirect without a body or an extra hit.';
        }
        $post = postUrl($baseUrl . $exact, [], '', 0);
        if (responseHasLocationHeader($post['headers'], $specific, $baseUrl)
            || (int)$pdo->query("SELECT hit_count FROM cms_redirects WHERE id = $id")->fetchColumn() !== 1) {
            $issues[] = 'A POST must not trigger or count as a public redirect.';
        }

        $update = ['form_action' => 'update_redirect', 'update_id' => $id, 'rule_review' => $review] + $new;
        $invalid = $submit($edit, $original, ['new_path' => 'bez-lomitka'] + $update)['body'];
        if (!str_contains($invalid, 'name="update_id" value="' . $id . '"') || !str_contains($invalid, 'value="bez-lomitka"')
            || !str_contains($invalid, 'aria-describedby="new-path-help new_path-error"')
            || str_contains($invalid, 'value="save_redirect"') || $review === '') {
            $issues[] = 'Failed update must keep values and accessible errors in edit mode.';
        }
        $saved = $submit($edit, $invalid, ['new_path' => $general . '#test'] + $update);
        $stale = $submit($edit, $original, ['new_path' => $path . '-draft?a=1&b=2'] + $update);
        $delete = $submit($admin, $before, [
            'form_action' => 'delete_redirect', 'delete_id' => $id, 'confirm_redirect_delete_' . $id => '1',
            'review_' . $id => extractHiddenInputValue($before, 'review_' . $id),
        ]);
        if (!responseHasLocationHeader($saved['headers'], $admin . '&saved=edit', $baseUrl)
            || !str_contains($stale['body'], 'mezitím změnilo') || !str_contains($delete['body'], 'mezitím změnilo')
            || !str_contains($stale['body'], 'aria-labelledby="redirect-draft-heading"')
            || !str_contains($stale['body'], $path . '-draft?a=1&amp;b=2')
            || !str_contains($stale['body'], 'href="' . h($edit) . '" target="_blank" rel="noopener noreferrer"')
            || !str_contains($stale['body'], 'aktuální pravidlo č. ' . $id . newWindowLinkSrOnlySuffix())
            || str_contains($stale['body'], 'value="save_redirect"') || str_contains($stale['body'], 'value="update_redirect"')
            || (findPathRedirect($pdo, $exact)['new_path'] ?? '') !== $general . '#test') {
            $issues[] = 'Visits must not block editing; an earlier version cannot override or delete the current one.';
        }

        $a = $path . '-a';
        $b = $path . '-b';
        $insert->execute([$a, $b, 302]);

        foreach ([$b => $a, $path . '-same' => $path . '-same?other=1', $path . '-fragment' => $path . '-fragment#test'] as $old => $target) {
            $cycle = $submit($admin, $get($admin), ['old_path' => $old, 'new_path' => $target] + $new);
            if (!str_contains($cycle['body'], 'smyčku') || findPathRedirect($pdo, $old)) {
                $issues[] = 'Cycle must be rejected before insertion.';
            }
        }
        $insert->execute([$b, $a, 302]);

        if (responseHasLocationHeader(fetchUrl($baseUrl . $a, '', 0)['headers'], $b, $baseUrl)) {
            $issues[] = 'Legacy loop must not redirect the public page.';
        }
        for ($i = 1; $i <= 26; $i++) {
            $insert->execute([$path . '-list-' . sprintf('%02d', $i), $specific, 301]);
        }
        $second = $get($admin . '-list&typ=301&strana=2');
        $outside = $get($admin . '-list&typ=301&strana=9999');
        if (!str_contains($outside, 'typ=301&amp;strana=2&amp;edit=') || str_contains($outside, 'strana=9999&amp;edit=')) {
            $issues[] = 'Redirect actions must return to the page actually shown.';
        }
        foreach (['?q[]=' . $prefix => 'redirect-search', '?q=' . str_repeat('x', 501) => 'redirect-search',
            '?q=' . $prefix . '&typ=303' => 'redirect-type'] as $query => $field) {
            $filtered = $get(BASE_URL . '/admin/redirects.php' . $query);
            if (!str_contains($filtered, 'aria-invalid="true" aria-describedby="' . $field . '-error"')
                || !str_contains($filtered, 'id="' . $field . '-error"') || str_contains($filtered, 'value="delete_redirect"')) {
                $issues[] = 'Bad redirect filter must show an accessible error instead of unrelated actions.';
            }
        }
        if (!str_contains($second, 'role="search" aria-labelledby="redirect-filter-title"')
            || !str_contains($second, 'Stránkování přesměrování') || !str_contains($second, 'strana 2 z 2')
            || !str_contains($second, 'Upravit<span class="sr-only"> přesměrování ' . $path . '-list-26')
            || !str_contains($second, 'typ=301&amp;strana=2&amp;edit=') || str_contains($second, $path . '-list-25')
            || !str_contains($get($admin . '-list&typ=302'), 'Zvolenému filtru neodpovídá')) {
            $issues[] = 'Filtered pagination and accessible row actions must preserve the selected list.';
        }
    } finally {
        $pdo->prepare('DELETE FROM cms_redirects WHERE old_path LIKE ?')->execute([$path . '%']);
    }
    return $issues;
}
