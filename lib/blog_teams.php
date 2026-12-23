<?php

declare(strict_types=1);

/** @param array<string,mixed> $account */
function blogTeamName(array $account, bool $showEmail, bool $includeId = false): string
{
    $nickname = trim((string)($account['nickname'] ?? ''));
    $fullName = trim((string)($account['first_name'] ?? '') . ' ' . (string)($account['last_name'] ?? ''));
    $name = $nickname !== '' ? $nickname : $fullName;
    if ($name === '' && $showEmail) {
        $name = trim((string)($account['email'] ?? ''));
    }
    if ($name === '') {
        return 'Uživatel #' . (int)$account['id'];
    }
    return $includeId ? $name . ' (ID ' . (int)$account['id'] . ')' : $name;
}

/**
 * Bind a review to the actual choices, not merely the roles of the current members.
 * @param array<string,mixed> $blog
 * @param array<int,string> $members
 * @param array<int,array<string,mixed>> $accounts
 */
function blogTeamReview(array $blog, array $members, array $accounts): string
{
    $_SESSION['blog_team_review_key'] ??= bin2hex(random_bytes(32));
    ksort($members, SORT_NUMERIC);
    $directory = [];
    foreach ($accounts as $account) {
        $directory[(int)$account['id']] = [(string)$account['role'], (int)$account['is_superadmin'],
            (string)$account['email'], (string)$account['first_name'], (string)$account['last_name'],
            (string)$account['nickname'], (string)$account['created_at']];
    }
    ksort($directory, SORT_NUMERIC);
    $state = [(int)$blog['id'], (string)$blog['name'], (string)$blog['slug'], (int)$blog['team_restricted'],
        (int)$blog['created_by_user_id'], (string)$blog['created_at'], $members, $directory];
    return hash_hmac('sha256', serialize($state), $_SESSION['blog_team_review_key']);
}

/** @return array<int,array<string,mixed>> */
function blogTeamDirectory(PDO $pdo): array
{
    $accounts = [];
    $sql = "SELECT id, email, first_name, last_name, nickname, role, is_superadmin, created_at
            FROM cms_users WHERE role <> 'public' ORDER BY id";
    foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $accounts[(int)$row['id']] = $row;
    }
    return $accounts;
}

/**
 * Lock only the accounts affected by this change, in a consistent order.
 * @param array<int,array<string,mixed>> $directory
 * @param list<int> $ids
 * @return array<int,array<string,mixed>>
 */
function blogTeamLockAccounts(PDO $pdo, array $directory, array $ids): array
{
    if (!$ids) {
        return $directory;
    }
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id, email, first_name, last_name, nickname, role, is_superadmin, created_at
        FROM cms_users WHERE id IN ({$marks}) AND role <> 'public' ORDER BY id FOR UPDATE");
    $stmt->execute($ids);
    $directory = array_diff_key($directory, array_flip($ids));
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $directory[(int)$row['id']] = $row;
    }
    return $directory;
}

/** @return array<int,string> */
function blogTeamRoles(PDO $pdo, int $blogId, bool $lock = false): array
{
    $stmt = $pdo->prepare('SELECT user_id, member_role FROM cms_blog_members
        WHERE blog_id = ? ORDER BY user_id' . ($lock ? ' FOR UPDATE' : ''));
    $stmt->execute([$blogId]);
    return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}

/**
 * An unchecked checkbox is absent, but its adjacent role select must still be sent.
 * @param array<string,mixed> $post
 * @param array<int,array<string,mixed>> $accounts
 * @param array<int,string> $stored
 * @return array{members:array<int,string>,errors:list<string>,invalid:bool}
 */
function blogTeamSelection(array $post, array $accounts, array $stored): array
{
    $members = [];
    $errors = [];
    $invalid = false;
    foreach ($post as $name => $value) {
        if (!str_starts_with((string)$name, 'member_')) {
            continue;
        }
        if (!preg_match('/^member_(role_)?([1-9][0-9]*)$/D', $name, $match)
            || !isset($accounts[$match[2]]) || ($match[1] === '' && $value !== '1')) {
            $invalid = true;
        }
    }
    foreach ($accounts as $id => $account) {
        $field = 'member_role_' . $id;
        if (!isset($post['member_' . $id])) {
            if (isset($stored[$id]) && (!is_string($post[$field] ?? null) || !isset(blogMembershipRoleDefinitions()[$post[$field]]))) {
                $invalid = true;
            }
            continue;
        }
        $role = $post[$field] ?? null;
        if (!is_string($role) || !isset(blogMembershipRoleDefinitions()[$role])) {
            $errors[] = $field;
            $members[$id] = $stored[$id] ?? 'author';
        } else {
            $members[$id] = $role;
        }
    }
    return ['members' => $members, 'errors' => $errors, 'invalid' => $invalid];
}

/**
 * JSON does not transfer accounts. Membership IDs from another installation cannot grant rights.
 * @param array<string,mixed> $row
 * @param array<int,true> $legacyTeams
 */
function importedBlogRestricted(array $row, array $legacyTeams): bool
{
    if (isset($legacyTeams[(int)($row['id'] ?? 0)])) {
        return true;
    }
    return !in_array($row['team_restricted'] ?? 0, [0, '0', false], true);
}
