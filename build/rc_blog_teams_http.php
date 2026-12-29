<?php

declare(strict_types=1);

/** @return list<string> */
function rcBlogTeamPolicyHttp(PDO $pdo, string $baseUrl, string $adminCookie, string $managerCookie, int $managerId): array
{
    $issues = [];
    $root = $baseUrl . BASE_URL . '/admin/';
    $prefix = 'team' . bin2hex(random_bytes(6));
    $ids = [];
    $articleId = null;
    $page = static fn (int $id, string $cookie): string => fetchUrl($root . 'blog_members.php?blog_id=' . $id, $cookie, 0)['body'];
    $submit = static function (int $id, string $cookie, string $html, array $fields) use ($root): array {
        return postUrl($root . 'blog_members.php?blog_id=' . $id, $fields + [
            'csrf_token' => extractHiddenInputValue($html, 'csrf_token'),
            'team_membership_snapshot' => extractHiddenInputValue($html, 'team_membership_snapshot'),
            'blog_id' => $id,
            'action' => 'save_team',
            'confirm_blog_members_save' => '1',
        ], $cookie, 0);
    };
    $members = static function (int $id) use ($pdo): array {
        $stmt = $pdo->prepare('SELECT user_id, member_role FROM cms_blog_members WHERE blog_id = ? ORDER BY user_id');
        $stmt->execute([$id]);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    };
    try {
        foreach (['one', 'two'] as $suffix) {
            $pdo->prepare('INSERT INTO cms_blogs (name,slug,team_restricted) VALUES (?,?,1)')
                ->execute([$prefix . $suffix, $prefix . $suffix]);
            $ids[] = $createdId = (int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO cms_blog_members (blog_id,user_id,member_role,created_at) VALUES (?,?,'manager','2020-01-02 00:00:00')")
                ->execute([$createdId, $managerId]);
        }
        [$first, $second] = $ids;
        $pdo->prepare("INSERT INTO cms_articles (title,slug,blog_id,author_id,content,status)
            VALUES (?,?,?,?,'Test','published')")->execute([$prefix, $prefix, $first, $managerId]);
        $articleId = (int)$pdo->lastInsertId();
        $role = ['member_role_' . $managerId => 'manager'];
        $keep = $role + ['member_' . $managerId => '1'];
        $original = [$managerId => 'manager'];
        $firstPage = $page($first, $managerCookie);
        if (substr_count($firstPage, 'href="blog.php?blog=' . $first . '"') !== 1) {
            $issues[] = 'Místní správce má mít jediný odkaz zpět na články spravovaného blogu.';
        }
        $submit($second, $managerCookie, $firstPage, $role);
        $submit($first, $managerCookie, $page($first, $managerCookie), []);
        $submit($first, $managerCookie, $page($first, $managerCookie), $role + ['confirm_open_to_authors' => '1']);
        $submit($first, $managerCookie, $page($first, $managerCookie), $role + ['member_2147483647' => '1']);
        if ($members($first) !== $original || $members($second) !== $original) {
            $issues[] = 'Podvržený účet, neúplný tým, záměna blogů nebo místní otevření zápisu změnily práva.';
        }
        $submit($first, $adminCookie, $page($first, $adminCookie), $keep + ['confirm_open_to_authors' => '1']);
        $conflict = $page($first, $adminCookie);
        if (!str_contains($conflict, 'id="confirm_open_to_authors-error"')
            || !str_contains($conflict, 'aria-describedby="open-authors-help confirm_open_to_authors-error"')
            || preg_match('/name="confirm_open_to_authors"[^>]*checked/', $conflict)) {
            $issues[] = 'Rozpor otevřeného zápisu a týmu musí mít chybu u volby bez obnoveného souhlasu.';
        }
        $submit($first, $adminCookie, $conflict, $keep);
        if ($pdo->query('SELECT created_at FROM cms_blog_members WHERE blog_id=' . $first)->fetchColumn() !== '2020-01-02 00:00:00') {
            $issues[] = 'Uložení beze změn nesmí přepsat datum členství.';
        }
        $leave = $submit($first, $managerCookie, $page($first, $managerCookie), $role);
        if (httpIntegrationStatusCode($leave) !== 303 || $members($first) !== []
            || !str_contains(fetchUrl($root . 'index.php', $managerCookie, 0)['body'], 'Tento tým už nespravujete.')) {
            $issues[] = 'Po ztrátě správy vlastního týmu musí být dostupné potvrzení změny.';
        }
        $restricted = $page($first, $adminCookie);
        if (!str_contains($restricted, 'Tým je prázdný') || !str_contains($restricted, 'name="confirm_open_to_authors"')) {
            $issues[] = 'Prázdný tým musí nadále omezovat zápis.';
        }
        foreach ([false, true] as $opened) {
            if ($opened) {
                $submit($first, $adminCookie, $restricted, ['confirm_open_to_authors' => '1']);
            }
            foreach (['command.php?q=', 'blog.php?q='] as $path) {
                $response = fetchUrl($root . $path . $prefix, $managerCookie, 0);
                $label = $path === 'command.php?q=' ? $prefix . ', Článek č. ' . $articleId : $prefix;
                if (httpIntegrationStatusCode($response) !== 200 || str_contains($response['body'], '>' . $label . '<') !== $opened
                    || (!$opened && str_contains($response['body'], 'blog_form.php?id=' . $articleId . '"'))) {
                    $issues[] = 'Rozsah autora neodpovídá režimu týmu ' . ($opened ? 'otevřený' : 'omezený') . ': ' . $path;
                }
            }
        }
        $foreign = fetchUrl($root . 'blog_members.php?blog_id=' . $first, $managerCookie, 0);
        if (httpIntegrationStatusCode($foreign) !== 403) {
            $issues[] = 'Nedostupný tým nesmí otevřít formulář jiného blogu.';
        }
    } finally {
        if ($articleId) {
            $pdo->prepare('DELETE FROM cms_articles WHERE id = ? AND slug = ?')->execute([$articleId, $prefix]);
        }
        foreach ($ids as $id) {
            $pdo->prepare('DELETE FROM cms_blog_members WHERE blog_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM cms_blogs WHERE id = ?')->execute([$id]);
        }
    }
    return $issues;
}
