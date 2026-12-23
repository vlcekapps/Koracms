<?php

declare(strict_types=1);

/**
 * @param array<string,mixed> $input
 * @return array{q:string,filter_role:string,filter_status:string,strana:?int}
 */
function adminAccountFilters(array $input): array
{
    $q = is_string($input['q'] ?? null) ? trim($input['q']) : '';
    $role = $input['filter_role'] ?? '';
    $state = $input['filter_status'] ?? '';
    $page = filter_var($input['strana'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2]]);
    return [
        'q' => mb_substr($q, 0, 255, 'UTF-8'),
        'filter_role' => is_string($role) && isset(roleDefinitions()[$role]) ? $role : '',
        'filter_status' => in_array($state, ['active', 'pending'], true) ? $state : '',
        'strana' => $page === false ? null : $page,
    ];
}

/** @param array<string,mixed> $input */
function adminAccountListUrl(array $input): string
{
    $base = BASE_URL . '/admin/users.php';
    return internalRedirectTarget(appendUrlQuery($base, adminAccountFilters($input)), $base);
}

/** @param array<string,mixed> $input */
function adminAccountFormUrl(?int $id, array $input): string
{
    $base = BASE_URL . '/admin/user_form.php';
    return internalRedirectTarget(appendUrlQuery($base, ['id' => $id] + adminAccountFilters($input)), $base);
}

/**
 * Compare what the administrator reviewed, including changes in the same second.
 * Bind the opaque value to this session; credentials never go into the form.
 * Exclude updated_at: requesting a password reset also updates that timestamp.
 * @param array<string,mixed> $account
 * @param array<int,string>|null $memberships
 */
function adminAccountReview(array $account, ?array $memberships = null): string
{
    $_SESSION['admin_account_review_key'] ??= bin2hex(random_bytes(32));
    $state = [userSessionFingerprint($account)];
    foreach (['first_name', 'last_name', 'nickname', 'phone', 'author_public_enabled', 'author_slug',
        'author_bio', 'author_avatar', 'author_website', 'created_at'] as $name) {
        $state[] = (string)($account[$name] ?? '');
    }
    if ($memberships !== null) {
        ksort($memberships, SORT_NUMERIC);
    }
    return hash_hmac('sha256', serialize([$state, $memberships]), $_SESSION['admin_account_review_key']);
}

/** @return array<string,mixed>|null */
function adminLockAccount(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM cms_users WHERE id = ? AND is_superadmin = 0 FOR UPDATE');
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function adminReleaseStaffAssignments(PDO $pdo, int $id): void
{
    // Also cover membership rows created before the explicit restriction was introduced.
    $pdo->prepare('UPDATE cms_blogs SET team_restricted = 1
        WHERE team_restricted = 0 AND id IN (SELECT blog_id FROM cms_blog_members WHERE user_id = ?)')->execute([$id]);
    $pdo->prepare('DELETE FROM cms_blog_members WHERE user_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM cms_content_locks WHERE user_id = ?')->execute([$id]);
    $pdo->prepare('UPDATE cms_form_submissions SET assigned_user_id = NULL WHERE assigned_user_id = ?')->execute([$id]);
}

/** Call inside the same transaction as adminLockAccount(). */
function adminRemoveAccount(PDO $pdo, int $id): void
{
    adminReleaseStaffAssignments($pdo, $id);
    $pdo->prepare('UPDATE cms_shop_orders SET user_id=NULL WHERE user_id=?')->execute([$id]);
    $pdo->prepare('UPDATE cms_res_bookings SET user_id = NULL WHERE user_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM cms_admin_shortcuts WHERE user_id = ?')->execute([$id]);
    $delete = $pdo->prepare('DELETE FROM cms_users WHERE id = ? AND is_superadmin = 0');
    $delete->execute([$id]);
    if ($delete->rowCount() !== 1) {
        throw new RuntimeException('Account changed while deleting.');
    }
}

/** @return array{error:string,role?:string,avatar?:string} */
function adminDeleteReviewedAccount(PDO $pdo, int $id, string $review): array
{
    $pdo->beginTransaction();
    try {
        $account = adminLockAccount($pdo, $id);
        if (!$account) {
            return ['error' => 'invalid'];
        }
        $teams = $pdo->prepare('SELECT blog_id, member_role FROM cms_blog_members WHERE user_id = ? FOR UPDATE');
        $teams->execute([$id]);
        $memberships = $teams->fetchAll(PDO::FETCH_KEY_PAIR);
        if (!hash_equals(adminAccountReview($account, $memberships), $review)) {
            return ['error' => 'changed'];
        }
        $booking = $pdo->prepare("SELECT id FROM cms_res_bookings
            WHERE user_id = ? AND booking_date >= ? AND status IN ('pending', 'confirmed') LIMIT 1 FOR UPDATE");
        $booking->execute([$id, date('Y-m-d')]);
        if ($booking->fetchColumn() !== false) {
            return ['error' => 'bookings'];
        }

        adminRemoveAccount($pdo, $id);
        $pdo->commit();
        return ['error' => '', 'role' => (string)$account['role'], 'avatar' => (string)$account['author_avatar']];
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}

function adminCleanupAccountAvatar(PDO $pdo, string $filename): void
{
    if (presentationStoredImageFilename($filename) === '') {
        return;
    }
    try {
        $stem = pathinfo($filename, PATHINFO_FILENAME);
        $stmt = $pdo->prepare("SELECT 1 FROM cms_users WHERE author_avatar LIKE ? ESCAPE '!' LIMIT 1");
        $stmt->execute([strtr($stem, ['!' => '!!', '%' => '!%', '_' => '!_']) . '.%']);
        if (!$stmt->fetchColumn()) {
            deleteAuthorAvatarFile($filename);
            deleteAuthorAvatarFile(presentationWebpVariantPath($filename));
        }
    } catch (Throwable $e) {
        koraLog('warning', 'account avatar cleanup failed', ['exception_class' => get_class($e)]);
    }
}
