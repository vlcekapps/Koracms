<?php

// REQUEST_URI, not rewritten $_GET, is the public address. Keep query order and escaping exact.
function redirectSourcePath(string $uri): string
{
    if ($uri === '' || str_contains($uri, '#') || preg_match('/[\x00-\x20\x7f\\\\]/', $uri)
        || !mb_check_encoding($uri, 'UTF-8') || internalRedirectTarget($uri, '') === '') {
        return '';
    }
    [$path, $query] = array_pad(explode('?', $uri, 2), 2, '');
    // Preserve escaped separators: a filename containing %3F is not a query.
    $path = (string)preg_replace_callback('/%[0-9a-f]{2}/i', static function (array $match): string {
        $byte = rawurldecode($match[0]);
        return ord($byte) >= 128 || preg_match('/[a-zA-Z0-9._~-]/', $byte) ? $byte : strtoupper($match[0]);
    }, $path);
    if (!mb_check_encoding($path, 'UTF-8') || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $path)) {
        return '';
    }
    $route = BASE_URL . strtolower(substr($path, strlen(BASE_URL)));
    if (isAdminRequestPath($route) || isSensitiveNoStoreNoIndexRequestPath($route)
        || in_array($route, [
            BASE_URL . '/admin', BASE_URL . '/install.php', BASE_URL . '/cron.php',
            BASE_URL . '/shop/download.php', BASE_URL . '/shop/invoice.php', BASE_URL . '/shop/order.php',
        ], true)) {
        return '';
    }
    return $path . ($query !== '' ? '?' . $query : '');
}

/** @return array<string,mixed>|null */
function findPathRedirect(PDO $pdo, string $address): ?array
{
    $path = explode('?', $address, 2)[0];
    $keys = [$path];
    if ($address !== $path && mb_strlen($address) <= 500) {
        $keys[] = $address;
    }
    $marks = implode(',', array_fill(0, count($keys), '?'));
    $stmt = $pdo->prepare("SELECT id, old_path, new_path, status_code FROM cms_redirects WHERE old_path IN ($marks)");
    $stmt->execute($keys);
    $fallback = null;
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if ($row['old_path'] === $address) {
            return $row;
        }
        if ($row['old_path'] === $path) {
            $fallback = $row;
        }
    }
    return $fallback;
}

// Follow internal rules locally only. Never fetch the target, forward extra parameters or log URLs.
function redirectChainBlocked(PDO $pdo, string $source, string $target, int $excludeId = 0): bool
{
    $visited = [$source => true];
    for ($step = 0; $step < 12; $step++) {
        $target = storedRedirectTarget($target);
        if ($target === '') {
            return true;
        }
        if ($target[0] !== '/') {
            $parts = parse_url($target);
            $authority = strtolower((string)($parts['host'] ?? '')) . (isset($parts['port']) ? ':' . $parts['port'] : '');
            $configured = parse_url(getSetting('site_url', ''));
            $site = strtolower((string)($configured['host'] ?? '')) . (isset($configured['port']) ? ':' . $configured['port'] : '');
            if (!in_array($authority, [$site, strtolower((string)($_SERVER['HTTP_HOST'] ?? ''))], true)) {
                return false;
            }
            $target = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        }
        $next = redirectSourcePath(explode('#', $target, 2)[0]);
        if ($next === '') {
            return false;
        }
        if (isset($visited[$next])) {
            return true;
        }
        $row = findPathRedirect($pdo, $next);
        if ($row && $row['old_path'] === $next && (int)$row['id'] !== $excludeId) {
            $key = $next;
        } else {
            // A new generic rule will match its own path even when the target adds a query.
            $key = explode('?', $next, 2)[0];
        }
        if (isset($visited[$key])) {
            return true;
        }
        if (!$row || (int)$row['id'] === $excludeId) {
            return false;
        }
        $visited[$key] = true;
        $target = (string)$row['new_path'];
    }
    return true;
}

/** @param array<string,mixed> $rule */
function redirectRuleReview(array $rule): string
{
    // Visits are not edits and must not invalidate an open editor.
    return hash('sha256', serialize([(int)$rule['id'], (string)$rule['old_path'], (string)$rule['new_path'], (int)$rule['status_code']]));
}
