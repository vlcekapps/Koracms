<?php

require_once __DIR__ . '/lib/session_security.php';
require_once __DIR__ . '/lib/redirects.php';

function isSocialPreviewCrawler(): bool
{
    $userAgent = strtolower(trim((string)($_SERVER['HTTP_USER_AGENT'] ?? '')));
    if ($userAgent === '') {
        return false;
    }

    return preg_match(
        '/facebookexternalhit|facebot|twitterbot|linkedinbot|slackbot|discordbot|whatsapp|telegrambot|pinterest|vkshare|skypeuripreview|embedly|quora link preview|outbrain|applebot/',
        $userAgent
    ) === 1;
}

function koraRequestId(): string
{
    $cachedRequestId = $GLOBALS['_KORA_REQUEST_ID'] ?? null;
    if (is_string($cachedRequestId) && $cachedRequestId !== '') {
        return $cachedRequestId;
    }

    $incomingRequestId = trim((string)($_SERVER['HTTP_X_REQUEST_ID'] ?? ''));
    if ($incomingRequestId !== '' && preg_match('/\A[A-Za-z0-9._:-]{8,128}\z/', $incomingRequestId) === 1) {
        $requestId = $incomingRequestId;
    } else {
        $requestId = bin2hex(random_bytes(12));
    }

    $GLOBALS['_KORA_REQUEST_ID'] = $requestId;
    return $requestId;
}

function koraLogValue(mixed $value): string|int|float|bool|null
{
    if ($value === null || is_bool($value) || is_int($value) || is_float($value)) {
        return $value;
    }

    if (is_string($value)) {
        return mb_substr($value, 0, 1000);
    }

    if ($value instanceof \Throwable) {
        // Zpráva může obsahovat osobní údaje, SQL nebo token. Anonymní třída má v názvu cestu.
        $class = explode("\0", get_class($value), 2)[0];
        $code = (string)$value->getCode();
        return preg_match('/\A[A-Z0-9-]{1,12}\z/', $code) === 1 ? $class . ' (' . $code . ')' : $class;
    }

    if (is_array($value)) {
        return '[array:' . count($value) . ']';
    }

    return '[' . get_debug_type($value) . ']';
}

/**
 * @param array<string,mixed> $context
 */
function koraLog(string $level, string $message, array $context = []): void
{
    $normalizedContext = [];
    foreach ($context as $key => $value) {
        if ($key === '') {
            continue;
        }
        $normalizedContext[$key] = koraLogValue($value);
    }

    $requestPath = parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    $record = [
        'time' => date(DATE_ATOM),
        'level' => $level,
        'message' => $message,
        'request_id' => koraRequestId(),
        'method' => (string)($_SERVER['REQUEST_METHOD'] ?? 'CLI'),
        'path' => is_string($requestPath) ? $requestPath : '',
    ];
    if ($normalizedContext !== []) {
        $record['context'] = $normalizedContext;
    }

    $encodedRecord = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    error_log($encodedRecord !== false ? $encodedRecord : '[koraLog] ' . $level . ': ' . $message);
}

$requestId = koraRequestId();
if (!headers_sent()) {
    header('X-Request-ID: ' . $requestId);
}

$isSocialPreviewCrawler = isSocialPreviewCrawler();
if ($isSocialPreviewCrawler && session_status() === PHP_SESSION_NONE) {
    session_cache_limiter('');
}

function sendSocialPreviewCacheHeaders(): void
{
    if (
        !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)
        || http_response_code() >= 400
        || isAdminRequestPath()
        || isLoggedIn()
        || (defined('KORA_FORCE_NO_STORE_NO_INDEX') && KORA_FORCE_NO_STORE_NO_INDEX === true)
        || isSensitiveNoStoreNoIndexRequestPath()
    ) {
        return;
    }

    if (headers_sent()) {
        return;
    }

    header_remove('Set-Cookie');
    header_remove('Cache-Control');
    header_remove('Pragma');
    header_remove('Expires');
    header('Cache-Control: public, max-age=300, s-maxage=300', true);
    header('Vary: User-Agent', false);
}

function isSensitiveNoStoreNoIndexRequestPath(?string $requestUri = null): bool
{
    $requestPath = (string)(parse_url($requestUri ?? (string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? '');
    if ($requestPath === '') {
        return false;
    }

    return in_array($requestPath, [
        BASE_URL . '/csp-report.php',
        BASE_URL . '/health.php',
        BASE_URL . '/confirm_email.php',
        BASE_URL . '/subscribe_confirm.php',
        BASE_URL . '/unsubscribe.php',
        BASE_URL . '/board/subscribe_confirm.php',
        BASE_URL . '/board/unsubscribe.php',
        BASE_URL . '/newsletter_widget_subscribe.php',
        BASE_URL . '/reset_password.php',
        BASE_URL . '/reservations/calendar.php',
        BASE_URL . '/reservations/cancel_booking.php',
        BASE_URL . '/public_logout.php',
        BASE_URL . '/admin/logout.php',
    ], true);
}

function isAdminRequestPath(?string $requestUri = null): bool
{
    $requestPath = (string)(parse_url($requestUri ?? (string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? '');
    if ($requestPath === '') {
        return false;
    }

    return str_starts_with($requestPath, BASE_URL . '/admin/')
        || $requestPath === BASE_URL . '/migrate.php';
}

function sendNoStoreNoIndexHeaders(): void
{
    $GLOBALS['_KORA_FORCE_NO_STORE_NO_INDEX'] = true;
    if (!defined('KORA_FORCE_NO_STORE_NO_INDEX')) {
        define('KORA_FORCE_NO_STORE_NO_INDEX', true);
    }

    if (headers_sent()) {
        return;
    }

    header('Cache-Control: no-store, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('Referrer-Policy: no-referrer');
}

function sendAdminNoStoreHeaders(): void
{
    sendNoStoreNoIndexHeaders();
}

function sendNoSniffHeader(): void
{
    if (headers_sent()) {
        return;
    }

    header('X-Content-Type-Options: nosniff');
}

function sendContentTypeNoSniffHeaders(string $contentType, string $contentDisposition = '', string $robotsTag = ''): void
{
    if (headers_sent()) {
        return;
    }

    header('Content-Type: ' . $contentType);
    if ($contentDisposition !== '') {
        header('Content-Disposition: ' . $contentDisposition);
    }
    sendNoSniffHeader();
    if ($robotsTag !== '') {
        header('X-Robots-Tag: ' . $robotsTag);
    }
}

function sendReadOnlyContentHeaders(
    string $contentType,
    bool $isHeadRequest,
    string $contentDisposition = '',
    string $robotsTag = ''
): void {
    sendContentTypeNoSniffHeaders($contentType, $contentDisposition, $robotsTag);

    if ($isHeadRequest) {
        exit;
    }
}

function sendReadOnlyNotFoundResponse(string $message = 'Obsah nebyl nalezen.', bool $isHeadRequest = false): void
{
    http_response_code(404);
    sendNoStoreNoIndexHeaders();
    sendContentTypeNoSniffHeaders('text/plain; charset=UTF-8');

    if (!$isHeadRequest) {
        echo $message;
    }

    exit;
}

function sendOperationalJsonHeaders(): void
{
    if (headers_sent()) {
        return;
    }

    header('Content-Type: application/json; charset=UTF-8');
    sendNoSniffHeader();
    sendNoStoreNoIndexHeaders();
}

function sendAdminJsonHeaders(): void
{
    if (headers_sent()) {
        return;
    }

    header('Content-Type: application/json; charset=UTF-8');
    sendNoSniffHeader();
    sendAdminNoStoreHeaders();
}

function koraResponseIsJson(): bool
{
    foreach (headers_list() as $header) {
        if (preg_match('~^Content-Type:\s*application/json\s*(?:;|$)~i', $header) === 1) {
            return true;
        }
    }
    return false;
}

function koraErrorPageHtml(string $title, string $message, bool $admin): string
{
    $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $target = $admin ? '/admin/index.php' : '/';
    $label = $admin ? 'Na přehled administrace' : 'Na úvodní stránku webu';
    return '<!DOCTYPE html><html lang="cs"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . $escape($title) . '</title>'
        . '<link rel="stylesheet" href="' . $escape(BASE_URL . '/assets/error.css') . '"></head>'
        . '<body class="error-page"><a class="skip-link" href="#obsah">Přeskočit na obsah</a>'
        . '<main id="obsah" tabindex="-1"><h1>' . $escape($title) . '</h1>'
        . '<p>' . $escape($message) . '</p>'
        . '<p class="error-page__request">Kód požadavku pro podporu: <code>' . $escape(koraRequestId()) . '</code></p>'
        . '<p><a href="' . $escape(BASE_URL . $target) . '">' . $label . '</a></p></main></body></html>';
}

function koraErrorResponse(int $status, string $title, string $message, string $reason, bool $admin = false): void
{
    // Do rozběhnutého přenosu souboru už nepřidáváme HTML ani JSON.
    if (headers_sent()) {
        return;
    }
    $json = koraResponseIsJson();
    foreach (['Location', 'Content-Disposition', 'Content-Length', 'Content-Range', 'ETag', 'Last-Modified'] as $name) {
        header_remove($name);
    }
    http_response_code($status);
    sendNoStoreNoIndexHeaders();
    sendContentTypeNoSniffHeaders($json ? 'application/json; charset=UTF-8' : 'text/html; charset=UTF-8');
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'HEAD') {
        return;
    }
    echo $json ? jsonResponsePayload([
        'ok' => false,
        'success' => false,
        'error' => $reason,
        'message' => $message,
    ]) : koraErrorPageHtml($title, $message, $admin);
}

function sendAdminDownloadHeaders(): void
{
    if (headers_sent()) {
        return;
    }

    sendAdminNoStoreHeaders();
    sendNoSniffHeader();
}

/**
 * @param array<string,mixed> $payload
 */
function jsonResponsePayload(array $payload, bool $withRequestId = true): string
{
    if ($withRequestId) {
        $payload += ['request_id' => koraRequestId()];
    }

    $encodedPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return $encodedPayload !== false ? $encodedPayload : '{}';
}

/**
 * @param array<string,mixed> $payload
 */
function sendJsonResponse(array $payload, int $statusCode = 200, bool $withRequestId = true): void
{
    http_response_code($statusCode);
    echo jsonResponsePayload($payload, $withRequestId);
    exit;
}

/**
 * @param list<string> $allowedMethods
 * @return list<string>
 */
function normalizeHttpMethods(array $allowedMethods): array
{
    $normalizedAllowedMethods = [];
    foreach ($allowedMethods as $allowedMethod) {
        $normalizedAllowedMethod = strtoupper(trim($allowedMethod));
        if ($normalizedAllowedMethod !== '' && preg_match('/\A[A-Z]+\z/', $normalizedAllowedMethod) === 1) {
            $normalizedAllowedMethods[] = $normalizedAllowedMethod;
        }
    }
    $normalizedAllowedMethods = array_values(array_unique($normalizedAllowedMethods));
    if ($normalizedAllowedMethods === []) {
        $normalizedAllowedMethods = ['GET'];
    }

    return $normalizedAllowedMethods;
}

/**
 * @param list<string> $allowedMethods
 */
function requireHttpMethods(array $allowedMethods): string
{
    $normalizedAllowedMethods = normalizeHttpMethods($allowedMethods);
    $requestMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (!in_array($requestMethod, $normalizedAllowedMethods, true)) {
        sendNoStoreNoIndexHeaders();
        header('Content-Type: text/plain; charset=UTF-8');
        sendNoSniffHeader();
        header('Allow: ' . implode(', ', $normalizedAllowedMethods));
        http_response_code(405);
        echo "Method not allowed\n";
        exit;
    }

    return $requestMethod;
}

/**
 * @param list<string> $allowedMethods
 * @param array<string,mixed> $payload
 */
function requireJsonHttpMethods(array $allowedMethods, array $payload = ['status' => 'method_not_allowed']): string
{
    $normalizedAllowedMethods = normalizeHttpMethods($allowedMethods);
    $requestMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (!in_array($requestMethod, $normalizedAllowedMethods, true)) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
            sendNoSniffHeader();
            sendNoStoreNoIndexHeaders();
            header('Allow: ' . implode(', ', $normalizedAllowedMethods));
        }
        sendJsonResponse($payload, 405);
    }

    return $requestMethod;
}

if ($isSocialPreviewCrawler && function_exists('header_register_callback')) {
    header_register_callback('sendSocialPreviewCacheHeaders');
} elseif ($isSocialPreviewCrawler) {
    register_shutdown_function('sendSocialPreviewCacheHeaders');
}

if (session_status() === PHP_SESSION_NONE) {
    if ($isSocialPreviewCrawler) {
        $_SESSION = [];
    } else {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => isset($_SERVER['HTTPS']),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        session_start();
    }
}

sendNoSniffHeader();
header('X-XSS-Protection: 0');
header('X-Download-Options: noopen');
header('X-Permitted-Cross-Domain-Policies: none');
header('Referrer-Policy: same-origin');
header('Cross-Origin-Opener-Policy: same-origin');
header('Origin-Agent-Cluster: ?1');
header('Permissions-Policy: accelerometer=(), browsing-topics=(), camera=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=()');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}
if (isAdminRequestPath()) {
    sendAdminNoStoreHeaders();
}

// CSP nonce – per-request nonce pro inline skripty a styly.
// 'unsafe-inline' zůstává jako fallback pro prohlížeče bez podpory nonce
// a pro inline style atributy (nonce nepokrývá style="...").
$_CSP_NONCE = base64_encode(random_bytes(16));
function pageContentSecurityPolicy(): string
{
    $_CSP_NONCE = cspNonce();
    // CSP se skládá dřív, než jsou dostupná nastavení z DB, proto allowlist drží
    // jen externí zdroje, které první CMS šablony samy umí vložit.
    $_CSP_EXTRA_SCRIPT = ' https://www.googletagmanager.com https://cdn.jsdelivr.net https://cdn.quilljs.com';
    $_CSP_EXTRA_STYLE = ' https://cdn.jsdelivr.net https://cdn.quilljs.com';
    $_CSP_EXTRA_FONT = ' https://cdn.jsdelivr.net https://cdn.quilljs.com';
    $_CSP_EXTRA_CONNECT = ' https://www.google-analytics.com https://*.google-analytics.com https://*.analytics.google.com';
    $cspStylePolicy = "style-src 'self' 'nonce-{$_CSP_NONCE}' 'unsafe-inline'{$_CSP_EXTRA_STYLE}; style-src-elem 'self' 'nonce-{$_CSP_NONCE}' 'unsafe-inline'{$_CSP_EXTRA_STYLE}; style-src-attr 'unsafe-inline'";
    return "default-src 'self'; script-src 'self' 'nonce-{$_CSP_NONCE}' 'unsafe-inline'{$_CSP_EXTRA_SCRIPT}; {$cspStylePolicy}; img-src 'self' data:; font-src 'self'{$_CSP_EXTRA_FONT}; connect-src 'self'{$_CSP_EXTRA_CONNECT}; media-src 'self' https: data: blob:; frame-src 'self' https:";
}

// Obě politiky i starší X-Frame-Options musí popisovat tentýž dokument.
function sendFramePolicyHeaders(string $policy, bool $sameOrigin = false): void
{
    header($sameOrigin ? 'X-Frame-Options: SAMEORIGIN' : 'X-Frame-Options: DENY');
    $cspPolicy = $policy . ($sameOrigin ? "; frame-ancestors 'self'" : "; frame-ancestors 'none'");
    header('Content-Security-Policy: ' . $cspPolicy);
    header('Content-Security-Policy-Report-Only: ' . $cspPolicy . '; report-uri ' . BASE_URL . '/csp-report.php');
}

sendFramePolicyHeaders(pageContentSecurityPolicy());
if ($isSocialPreviewCrawler) {
    sendSocialPreviewCacheHeaders();
}

// ── 301/302 přesměrování z tabulky cms_redirects ─────────────────────────────
(function () {
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
        return;
    }
    $requestPath = redirectSourcePath((string)($_SERVER['REQUEST_URI'] ?? ''));
    if ($requestPath === '') {
        return;
    }
    try {
        $pdo = db_connect();
        $redirect = findPathRedirect($pdo, $requestPath);
        if ($redirect) {
            $redirectTarget = storedRedirectTarget((string)($redirect['new_path'] ?? ''), '');
            if ($redirectTarget === '') {
                koraLog('warning', 'stored redirect skipped unsafe target', [
                    'redirect_id' => (int)($redirect['id'] ?? 0),
                    'new_path_hash' => hash('sha256', (string)($redirect['new_path'] ?? '')),
                ]);

                return;
            }

            if (redirectChainBlocked($pdo, (string)$redirect['old_path'], $redirectTarget)) {
                return;
            }
            $statusCode = in_array((int)($redirect['status_code'] ?? 301), [301, 302], true)
                ? (int)$redirect['status_code']
                : 301;
            if ($_SERVER['REQUEST_METHOD'] === 'GET') {
                $pdo->prepare("UPDATE cms_redirects SET hit_count = hit_count + 1 WHERE id = ?")->execute([$redirect['id']]);
            }
            header('Location: ' . $redirectTarget, true, $statusCode);
            exit;
        }
    } catch (\PDOException $e) {
        // Tabulka ještě neexistuje – přeskočit
    }
})();

/**
 * Vrátí CSP nonce pro aktuální request.
 * Použití: <script nonce="<?= cspNonce() ?>"> nebo <style nonce="<?= cspNonce() ?>">
 */
function cspNonce(): string
{
    global $_CSP_NONCE;
    return $_CSP_NONCE ?? '';
}

function isLoggedIn(): bool
{
    return !empty($_SESSION['cms_logged_in']);
}

function isSuperAdmin(): bool
{
    return !empty($_SESSION['cms_superadmin']);
}

/**
 * @return array<string, array{label:string, staff:bool, capabilities:list<string>, legacy?:bool}>
 */
function roleDefinitions(): array
{
    return [
        'public' => [
            'label' => 'Veřejný uživatel',
            'staff' => false,
            'capabilities' => [],
        ],
        'author' => [
            'label' => 'Autor',
            'staff' => true,
            'capabilities' => [
                'admin_access',
                'blog_manage_own',
                'news_manage_own',
            ],
        ],
        'editor' => [
            'label' => 'Editor',
            'staff' => true,
            'capabilities' => [
                'admin_access',
                'blog_manage_own',
                'blog_manage_all',
                'blog_taxonomies_manage',
                'blog_approve',
                'news_manage_own',
                'news_manage_all',
                'news_approve',
                'content_manage_shared',
                'content_approve_shared',
            ],
        ],
        'moderator' => [
            'label' => 'Moderátor',
            'staff' => true,
            'capabilities' => [
                'admin_access',
                'comments_manage',
                'messages_manage',
            ],
        ],
        'booking_manager' => [
            'label' => 'Správce rezervací',
            'staff' => true,
            'capabilities' => [
                'admin_access',
                'bookings_manage',
            ],
        ],
        'admin' => [
            'label' => 'Admin',
            'staff' => true,
            'capabilities' => [
                'admin_access',
                'blog_manage_own',
                'blog_manage_all',
                'blog_taxonomies_manage',
                'blog_approve',
                'news_manage_own',
                'news_manage_all',
                'news_approve',
                'content_manage_shared',
                'content_approve_shared',
                'comments_manage',
                'messages_manage',
                'bookings_manage',
                'newsletter_manage',
                'appmarket_manage',
                'settings_manage',
                'users_manage',
                'statistics_view',
                'import_export_manage',
            ],
        ],
        'collaborator' => [
            'label' => 'Správce obsahu',
            'legacy' => true,
            'staff' => true,
            'capabilities' => [
                'admin_access',
                'blog_manage_own',
                'blog_manage_all',
                'blog_taxonomies_manage',
                'blog_approve',
                'news_manage_own',
                'news_manage_all',
                'news_approve',
                'content_manage_shared',
                'content_approve_shared',
                'comments_manage',
                'messages_manage',
                'bookings_manage',
                'newsletter_manage',
                'settings_manage',
                'statistics_view',
                'import_export_manage',
            ],
        ],
    ];
}

function normalizeUserRole(?string $role): string
{
    $normalized = trim((string)$role);
    $definitions = roleDefinitions();
    return isset($definitions[$normalized]) ? $normalized : 'public';
}

function userRoleLabel(string $role): string
{
    $definitions = roleDefinitions();
    $normalized = normalizeUserRole($role);
    return $definitions[$normalized]['label'] ?? 'Neznámá role';
}

/**
 * @return array<string, string>
 */
function staffRoleOptions(?string $currentRole = null): array
{
    $currentRole = normalizeUserRole($currentRole);
    $options = [];
    foreach (roleDefinitions() as $roleKey => $definition) {
        if ($roleKey === 'public') {
            $options[$roleKey] = $definition['label'];
            continue;
        }
        if (!empty($definition['legacy']) && $currentRole !== $roleKey) {
            continue;
        }
        $options[$roleKey] = $definition['label'];
    }
    return $options;
}

function roleHasCapability(string $role, string $capability, bool $superadmin = false): bool
{
    if ($superadmin) {
        return true;
    }

    $definitions = roleDefinitions();
    $normalized = normalizeUserRole($role);
    return in_array($capability, $definitions[$normalized]['capabilities'] ?? [], true);
}

function currentUserHasCapability(string $capability): bool
{
    return roleHasCapability(currentUserRole(), $capability, isSuperAdmin());
}

function currentUserRoleIs(string $role): bool
{
    return currentUserRole() === normalizeUserRole($role);
}

function adminForbidden(string $message): void
{
    koraErrorResponse(403, 'Přístup odepřen', $message, 'forbidden', true);
    exit;
}

function requireCapability(string $capability, string $message = ''): void
{
    requireLogin(BASE_URL . '/admin/login.php');
    if (!currentUserHasCapability($capability)) {
        adminForbidden($message !== '' ? $message : 'Přístup odepřen. Pro tuto část administrace nemáte potřebné oprávnění.');
    }
}

function requireModuleEnabled(string $moduleKey, string $message = ''): void
{
    requireLogin(BASE_URL . '/admin/login.php');
    if (!isModuleEnabled($moduleKey)) {
        adminForbidden($message !== '' ? $message : adminRouteModuleDisabledMessage($moduleKey));
    }
}

function canManageOwnBlogOnly(): bool
{
    return currentUserHasCapability('blog_manage_own') && !currentUserHasCapability('blog_manage_all');
}

function canManageOwnNewsOnly(): bool
{
    return currentUserHasCapability('news_manage_own') && !currentUserHasCapability('news_manage_all');
}

// Shared action endpoints have no single module in the route registry.
function adminContentModuleKey(string $entity): ?string
{
    return match ($entity) {
        'articles', 'blog_categories' => 'blog',
        'gallery_albums', 'gallery_photos' => 'gallery',
        'podcasts', 'podcast_shows' => 'podcast',
        'pages' => null,
        default => $entity,
    };
}

function adminContentApprovalCapability(string $entity): string
{
    return match ($entity) {
        'articles' => 'blog_approve',
        'news' => 'news_approve',
        default => 'content_approve_shared',
    };
}

function canAccessReviewQueue(): bool
{
    return currentUserHasCapability('blog_approve')
        || currentUserHasCapability('news_approve')
        || currentUserHasCapability('content_approve_shared')
        || currentUserHasCapability('comments_manage')
        || currentUserHasCapability('bookings_manage');
}

function adminRouteCapability(?string $scriptPath = null): ?string
{
    $path = strtolower(str_replace('\\', '/', $scriptPath ?? ($_SERVER['SCRIPT_NAME'] ?? '')));
    if ($path === '' || !str_contains($path, '/admin/')) {
        return null;
    }

    $file = basename($path);

    if (in_array($file, ['index.php', 'profile.php', 'logout.php'], true)) {
        return 'admin_access';
    }

    if (in_array($file, ['users.php', 'user_form.php', 'user_save.php', 'user_delete.php'], true)) {
        return 'users_manage';
    }

    if (in_array($file, ['themes.php', 'theme_preview.php'], true)) {
        return null;
    }

    if (in_array($file, ['settings.php', 'settings_modules.php', 'settings_display.php', 'nav_reorder.php', 'menu.php'], true)) {
        return 'settings_manage';
    }

    if ($file === 'statistics.php') {
        return 'statistics_view';
    }

    if (in_array($file, ['comments.php', 'comment_action.php', 'comment_bulk.php', 'comment_approve.php', 'comment_delete.php'], true)) {
        return 'comments_manage';
    }

    if (in_array($file, [
        'chat.php',
        'chat_bulk.php',
        'chat_delete.php',
        'chat_action.php',
        'chat_message.php',
        'chat_reply_action.php',
        'chat_update.php',
        'chat_reply.php',
        'chat_topics.php',
        'contact.php',
        'contact_delete.php',
        'contact_action.php',
        'contact_bulk.php',
        'contact_message.php',
        'contact_reply.php',
        'contact_topics.php',
    ], true)) {
        return 'messages_manage';
    }

    if (str_starts_with($file, 'res_')) {
        return 'bookings_manage';
    }

    if (in_array($file, [
        'newsletter.php',
        'newsletter_form.php',
        'newsletter_send.php',
        'newsletter_bulk.php',
        'newsletter_subscriber.php',
        'newsletter_subscriber_action.php',
        'newsletter_subscriber_delete.php',
        'newsletter_history.php',
    ], true)) {
        return 'newsletter_manage';
    }

    if (in_array($file, ['export.php', 'import.php'], true)) {
        return 'import_export_manage';
    }

    if (str_starts_with($file, 'appmarket')) {
        return 'appmarket_manage';
    }
    if (str_starts_with($file, 'shop')) {
        return 'shop_manage';
    }

    if (in_array($file, ['blog.php', 'blog_form.php', 'blog_save.php', 'blog_delete.php', 'blog_clone.php', 'blog_bulk.php', 'blog_transfer.php', 'blog_series.php', 'blog_preview_token.php'], true)) {
        return 'blog_manage_own';
    }

    if (in_array($file, ['blog_cats.php', 'blog_tags.php', 'blog_cat_delete.php', 'blog_tag_delete.php'], true)) {
        return 'blog_taxonomies_manage';
    }

    if (in_array($file, ['news.php', 'news_form.php', 'news_save.php', 'news_delete.php', 'news_clone.php'], true)) {
        return 'news_manage_own';
    }

    if (
        str_starts_with($file, 'board') ||
        str_starts_with($file, 'download') ||
        str_starts_with($file, 'dl_') ||
        str_starts_with($file, 'event') ||
        in_array($file, ['events.php'], true) ||
        str_starts_with($file, 'faq') ||
        str_starts_with($file, 'food') ||
        str_starts_with($file, 'gallery_') ||
        str_starts_with($file, 'page') ||
        str_starts_with($file, 'place') ||
        in_array($file, ['places.php'], true) ||
        str_starts_with($file, 'recipe') ||
        str_starts_with($file, 'podcast') ||
        str_starts_with($file, 'poll') ||
        $file === 'convert_content.php'
    ) {
        return 'content_manage_shared';
    }

    return 'admin_access';
}

function adminRouteModuleDisabledMessage(string $moduleKey): string
{
    $label = $moduleKey;
    if (function_exists('moduleAdminLabel')) {
        $label = moduleAdminLabel($moduleKey);
    } elseif (function_exists('coreModuleDefinitions')) {
        $definition = coreModuleDefinitions()[$moduleKey] ?? null;
        if ($definition !== null) {
            $adminLabel = trim($definition['admin_label']);
            $label = $adminLabel !== '' ? $adminLabel : $definition['label'];
        }
    }

    $label = trim($label);
    if ($label === '') {
        $label = $moduleKey;
    }

    return 'Přístup odepřen. Modul ' . $label . ' není povolen.';
}

/**
 * @return array<string,array{message:string,files:list<string>}>
 */
function adminRouteModuleRequirements(): array
{
    return [
        'blog' => [
            'message' => adminRouteModuleDisabledMessage('blog'),
            'files' => [
                'blog.php', 'blogs.php', 'blog_form.php', 'blog_save.php', 'blog_delete.php',
                'blog_clone.php', 'blog_bulk.php', 'blog_transfer.php', 'blog_content_reference_search.php',
                'blog_preview_token.php',
                'blog_members.php', 'blog_pages.php', 'blog_series.php', 'blog_blog_delete.php', 'convert_content.php',
                'blog_cats.php', 'blog_cat_delete.php', 'blog_tags.php', 'blog_tag_delete.php',
                'comments.php', 'comment_action.php', 'comment_approve.php', 'comment_bulk.php', 'comment_delete.php',
            ],
        ],
        'news' => [
            'message' => adminRouteModuleDisabledMessage('news'),
            'files' => ['news.php', 'news_form.php', 'news_save.php', 'news_delete.php', 'news_clone.php'],
        ],
        'chat' => [
            'message' => adminRouteModuleDisabledMessage('chat'),
            'files' => ['chat.php', 'chat_action.php', 'chat_bulk.php', 'chat_delete.php', 'chat_message.php', 'chat_reply.php', 'chat_reply_action.php', 'chat_update.php', 'chat_topics.php'],
        ],
        'contact' => [
            'message' => adminRouteModuleDisabledMessage('contact'),
            'files' => ['contact.php', 'contact_action.php', 'contact_bulk.php', 'contact_delete.php', 'contact_message.php', 'contact_reply.php', 'contact_topics.php'],
        ],
        'gallery' => [
            'message' => adminRouteModuleDisabledMessage('gallery'),
            'files' => [
                'gallery_albums.php', 'gallery_album_form.php', 'gallery_album_save.php', 'gallery_album_delete.php',
                'gallery_photos.php', 'gallery_photo_form.php', 'gallery_photo_save.php', 'gallery_photo_delete.php',
                'gallery_photo_reorder.php', 'gallery_export_zip.php',
            ],
        ],
        'events' => [
            'message' => adminRouteModuleDisabledMessage('events'),
            'files' => ['events.php', 'event_types.php', 'event_form.php', 'event_save.php', 'event_delete.php', 'event_clone.php'],
        ],
        'podcast' => [
            'message' => adminRouteModuleDisabledMessage('podcast'),
            'files' => [
                'podcast_shows.php', 'podcast_show_form.php', 'podcast_show_save.php', 'podcast_show_delete.php',
                'podcast.php', 'podcast_form.php', 'podcast_save.php', 'podcast_delete.php', 'podcast_feed_health.php', 'podcast_chapters.php', 'podcast_people.php', 'podcast_platforms.php',
            ],
        ],
        'places' => [
            'message' => adminRouteModuleDisabledMessage('places'),
            'files' => ['places.php', 'place_form.php', 'place_save.php', 'place_delete.php'],
        ],
        'newsletter' => [
            'message' => adminRouteModuleDisabledMessage('newsletter'),
            'files' => [
                'newsletter.php', 'newsletter_form.php', 'newsletter_send.php', 'newsletter_bulk.php',
                'newsletter_history.php', 'newsletter_subscriber.php', 'newsletter_subscriber_action.php', 'newsletter_subscriber_delete.php',
            ],
        ],
        'downloads' => [
            'message' => adminRouteModuleDisabledMessage('downloads'),
            'files' => ['downloads.php', 'download_form.php', 'download_save.php', 'download_delete.php', 'dl_cats.php', 'dl_cat_delete.php', 'download_series.php'],
        ],
        'appmarket' => [
            'message' => adminRouteModuleDisabledMessage('appmarket'),
            'files' => [
                'appmarket.php',
                'appmarket_form.php',
                'appmarket_save.php',
                'appmarket_release_form.php',
                'appmarket_release_save.php',
                'appmarket_release_review.php',
                'appmarket_release_action.php',
                'appmarket_certificates.php',
                'appmarket_tokens.php',
            ],
        ],
        'food' => [
            'message' => adminRouteModuleDisabledMessage('food'),
            'files' => ['food.php', 'food_form.php', 'food_save.php', 'food_delete.php', 'food_items.php', 'food_variants.php', 'food_orders.php', 'food_order.php'],
        ],
        'recipes' => [
            'message' => adminRouteModuleDisabledMessage('recipes'),
            'files' => [
                'recipes.php', 'recipe_form.php', 'recipe_save.php', 'recipe_action.php',
                'recipe_content.php', 'recipe_history.php', 'recipe_clone.php', 'recipe_categories.php',
            ],
        ],
        'shop' => [
            'message' => adminRouteModuleDisabledMessage('shop'),
            'files' => ['shop.php','shop_product.php','shop_categories.php','shop_settings.php','shop_orders.php','shop_order.php','shop_invoice.php'],
        ],
        'polls' => [
            'message' => adminRouteModuleDisabledMessage('polls'),
            'files' => ['polls.php', 'polls_form.php', 'polls_save.php', 'polls_delete.php', 'polls_results_export.php'],
        ],
        'faq' => [
            'message' => adminRouteModuleDisabledMessage('faq'),
            'files' => ['faq.php', 'faq_form.php', 'faq_save.php', 'faq_delete.php', 'faq_cats.php', 'faq_cat_delete.php'],
        ],
        'board' => [
            'message' => adminRouteModuleDisabledMessage('board'),
            'files' => ['board.php', 'board_form.php', 'board_save.php', 'board_delete.php', 'board_clone.php', 'board_cats.php', 'board_cat_delete.php'],
        ],
        'forms' => [
            'message' => adminRouteModuleDisabledMessage('forms'),
            'files' => [
                'forms.php', 'form_form.php', 'form_save.php', 'form_delete.php',
                'form_submissions.php', 'form_submission.php', 'form_submission_action.php', 'form_submission_bulk.php',
                'form_submission_delete.php', 'form_submission_file.php', 'form_submission_issue.php', 'form_submission_reply.php',
            ],
        ],
        'reservations' => [
            'message' => adminRouteModuleDisabledMessage('reservations'),
            'files' => [
                'res_bookings.php', 'res_booking_add.php', 'res_booking_detail.php', 'res_booking_save.php',
                'res_resources.php', 'res_resource_form.php', 'res_resource_save.php', 'res_resource_delete.php',
                'res_categories.php', 'res_cat_delete.php', 'res_locations.php', 'res_location_delete.php',
            ],
        ],
        'statistics' => [
            'message' => adminRouteModuleDisabledMessage('statistics'),
            'files' => ['statistics.php'],
        ],
    ];
}

/**
 * @return array{module:string,message:string}|null
 */
function adminRouteModuleRequirement(?string $scriptPath = null): ?array
{
    $path = strtolower(str_replace('\\', '/', $scriptPath ?? ($_SERVER['SCRIPT_NAME'] ?? '')));
    if ($path === '' || !str_contains($path, '/admin/')) {
        return null;
    }

    $file = basename($path);

    foreach (adminRouteModuleRequirements() as $moduleKey => $requirement) {
        if (in_array($file, $requirement['files'], true)) {
            return [
                'module' => $moduleKey,
                'message' => $requirement['message'],
            ];
        }
    }

    return null;
}

function currentUserId(): ?int
{
    return isset($_SESSION['cms_user_id']) ? (int)$_SESSION['cms_user_id'] : null;
}

function currentUserDisplayName(): string
{
    return $_SESSION['cms_user_name'] ?? '';
}

/**
 * @return array{name:string,email:string,phone:string}
 */
function currentUserContactDefaults(?PDO $pdo = null): array
{
    $defaults = [
        'name' => '',
        'email' => '',
        'phone' => '',
    ];
    $userId = currentUserId();
    if ($userId === null || $userId <= 0) {
        return $defaults;
    }

    try {
        $connection = $pdo ?? db_connect();
        $stmt = $connection->prepare(
            "SELECT email, first_name, last_name, nickname, phone
             FROM cms_users
             WHERE id = ?
             LIMIT 1"
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
    } catch (\PDOException $e) {
        return $defaults;
    }

    if (!is_array($row)) {
        return $defaults;
    }

    $firstName = trim((string)($row['first_name'] ?? ''));
    $lastName = trim((string)($row['last_name'] ?? ''));
    $fullName = trim($firstName . ' ' . $lastName);
    $nickname = trim((string)($row['nickname'] ?? ''));

    return [
        'name' => $fullName !== '' ? $fullName : $nickname,
        'email' => trim((string)($row['email'] ?? '')),
        'phone' => trim((string)($row['phone'] ?? '')),
    ];
}

/**
 * Vrátí pouze bezpečný interní redirect v rámci tohoto webu.
 * Zahazuje externí URL, protocol-relative URL i neplatné cesty.
 */
function internalRedirectTarget(string $target, string $default = ''): string
{
    $target = trim(str_replace(["\r", "\n"], '', $target));
    if ($target === '' || str_contains(explode('?', explode('#', $target, 2)[0], 2)[0], '\\')) {
        return $default;
    }

    if (preg_match('/[\x00-\x1F\x7F]/', $target)) {
        return $default;
    }

    $parts = parse_url($target);
    if ($parts === false) {
        return $default;
    }

    if (isset($parts['scheme']) || isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
        return $default;
    }

    $path = $parts['path'] ?? '';
    if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//')) {
        return $default;
    }

    if (BASE_URL !== '' && $path !== BASE_URL && !str_starts_with($path, BASE_URL . '/')) {
        return $default;
    }

    $query    = isset($parts['query']) ? '?' . $parts['query'] : '';
    $fragment = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';
    return $path . $query . $fragment;
}

function safePublicReturnTarget(string $target, string $default = ''): string
{
    $safeDefault = internalRedirectTarget($default, BASE_URL . '/index.php');
    $safeTarget = internalRedirectTarget($target, '');
    if ($safeTarget === '') {
        return $safeDefault;
    }

    if (isSensitiveNoStoreNoIndexRequestPath($safeTarget)) {
        return $safeDefault;
    }

    return $safeTarget;
}

/**
 * Vrátí bezpečný cíl pro ručně uložené 301/302 přesměrování.
 * Na rozdíl od návratových URL dovoluje i záměrnou úplnou http/https adresu.
 */
function storedRedirectTarget(string $target, string $default = ''): string
{
    if (preg_match('/[\x00-\x1F\x7F]/', $target) || str_contains($target, '\\')) {
        return $default;
    }
    $target = trim($target);
    if ($target === '' || str_contains($target, ' ')) {
        return $default;
    }

    $parts = parse_url($target);
    if ($parts === false) {
        return $default;
    }

    if (!isset($parts['scheme']) && !isset($parts['host'])) {
        if (preg_match('~(?:^|/)\.{1,2}(?:/|$)~', rawurldecode((string)($parts['path'] ?? '')))) {
            return $default;
        }
        return internalRedirectTarget($target, $default);
    }

    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true) || !isset($parts['host'])) {
        return $default;
    }

    if (isset($parts['user']) || isset($parts['pass'])) {
        return $default;
    }

    return $target;
}

function normalizeHttpExternalUrl(string $target, bool $prependScheme = true): string
{
    $target = trim($target);
    if ($target === '') {
        return '';
    }

    if (preg_match('/[\x00-\x1F\x7F]/', $target)) {
        return '';
    }

    if (!preg_match('#^https?://#i', $target)) {
        if (!$prependScheme || str_starts_with($target, '/')) {
            return '';
        }

        $target = 'https://' . $target;
    }

    $validated = filter_var($target, FILTER_VALIDATE_URL);
    if (!is_string($validated)) {
        return '';
    }

    $parts = parse_url($validated);
    if (!is_array($parts)) {
        return '';
    }

    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    $host = trim((string)($parts['host'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
        return '';
    }

    if (isset($parts['user']) || isset($parts['pass'])) {
        return '';
    }

    return $validated;
}

function serverFetchMappedIpv4Address(string $ip): ?string
{
    if (!function_exists('inet_pton') || !function_exists('inet_ntop')) {
        return null;
    }

    $packed = @inet_pton(trim($ip));
    $mappedPrefix = str_repeat("\0", 10) . "\xff\xff";
    if (!is_string($packed) || strlen($packed) !== 16 || substr($packed, 0, 12) !== $mappedPrefix) {
        return null;
    }

    $mappedAddress = @inet_ntop(substr($packed, 12, 4));
    if (!is_string($mappedAddress)
        || filter_var($mappedAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
        return null;
    }

    return $mappedAddress;
}

function serverFetchIpAllowed(string $ip): bool
{
    $ip = trim($ip);
    $mappedIpv4 = serverFetchMappedIpv4Address($ip);
    if ($mappedIpv4 !== null) {
        $ip = $mappedIpv4;
    }

    return filter_var(
        $ip,
        FILTER_VALIDATE_IP,
        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
    ) !== false;
}

/**
 * Přeloží host na veřejné IP adresy. Pokud DNS vrátí byť jedinou interní
 * nebo rezervovanou adresu, host se odmítne kvůli ochraně proti SSRF.
 *
 * @return list<string>
 */
function serverFetchResolvedAddresses(string $host): array
{
    $host = trim(strtolower(rtrim(trim($host), '.')), '[]');
    if ($host === '' || $host === 'localhost' || preg_match('/(^|\.)localhost$/', $host)) {
        return [];
    }

    foreach (['.local', '.localdomain', '.internal', '.lan', '.home', '.home.arpa', '.test', '.invalid'] as $suffix) {
        if (str_ends_with($host, $suffix)) {
            return [];
        }
    }

    if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
        return serverFetchIpAllowed($host) ? [$host] : [];
    }

    if (!str_contains($host, '.')) {
        return [];
    }

    $addresses = [];
    if (function_exists('dns_get_record')) {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                $address = trim((string)($record['ip'] ?? $record['ipv6'] ?? ''));
                if ($address !== '') {
                    $addresses[] = $address;
                }
            }
        }
    }

    if ($addresses === [] && function_exists('gethostbynamel')) {
        $ipv4Addresses = @gethostbynamel($host);
        if (is_array($ipv4Addresses)) {
            $addresses = array_merge($addresses, $ipv4Addresses);
        }
    }

    $addresses = array_values(array_unique(array_filter(array_map('trim', $addresses))));
    if ($addresses === []) {
        return [];
    }

    foreach ($addresses as $address) {
        if (!serverFetchIpAllowed($address)) {
            return [];
        }
    }

    return $addresses;
}

/**
 * Validace URL určené pro serverové stažení. Na rozdíl od běžného externího
 * odkazu vyžaduje veřejně resolvovatelný host a standardní port.
 */
function normalizeServerFetchUrl(string $target, bool $prependScheme = true): string
{
    $validated = normalizeHttpExternalUrl($target, $prependScheme);
    if ($validated === '') {
        return '';
    }

    $parts = parse_url($validated);
    if (!is_array($parts)) {
        return '';
    }

    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    $host = trim((string)($parts['host'] ?? ''));
    $port = isset($parts['port']) ? (int)$parts['port'] : null;
    if ($host === '' || ($port !== null && $port !== ($scheme === 'https' ? 443 : 80))) {
        return '';
    }

    return serverFetchResolvedAddresses($host) !== [] ? $validated : '';
}

function adminLoginRedirectTarget(string $target, string $default = ''): string
{
    $safeTarget = internalRedirectTarget($target, '');
    if ($safeTarget === '') {
        return $default;
    }

    $safePath = (string)(parse_url($safeTarget, PHP_URL_PATH) ?? '');
    if ($safePath === BASE_URL . '/admin/login.php' || $safePath === BASE_URL . '/admin/login_2fa.php') {
        return $default;
    }

    if (
        str_starts_with($safePath, BASE_URL . '/admin/')
        || $safePath === BASE_URL . '/migrate.php'
    ) {
        return $safeTarget;
    }

    return $default;
}

function requireLogin(string $loginUrl = '/admin/login.php'): void
{
    if (!isLoggedIn()) {
        if (koraResponseIsJson()) {
            koraErrorResponse(401, 'Přihlášení je nutné', 'Přihlaste se znovu a potom akci opakujte.', 'unauthenticated');
            exit;
        }
        $target = $loginUrl;
        if (str_contains($loginUrl, '/admin/')) {
            $requestUri = (string)($_SERVER['REQUEST_URI'] ?? '');
            $parsedPath = (string)(parse_url($requestUri, PHP_URL_PATH) ?? '');
            $parsedQuery = (string)(parse_url($requestUri, PHP_URL_QUERY) ?? '');
            $currentTarget = $parsedPath !== ''
                ? $parsedPath . ($parsedQuery !== '' ? '?' . $parsedQuery : '')
                : '';
            $safeRedirect = adminLoginRedirectTarget($currentTarget, '');
            if (
                $safeRedirect !== ''
                && $safeRedirect !== BASE_URL . '/admin/login.php'
                && $safeRedirect !== BASE_URL . '/admin/login_2fa.php'
            ) {
                $separator = str_contains($loginUrl, '?') ? '&' : '?';
                $target .= $separator . 'redirect=' . urlencode($safeRedirect);
            }
        }
        header('Location: ' . $target);
        exit;
    }

    // Veřejní uživatelé nemají přístup do administrace
    if (isPublicUser() && str_contains($loginUrl, '/admin/')) {
        if (koraResponseIsJson()) {
            adminForbidden('Pro tuto akci je nutný účet s přístupem do administrace.');
        }
        header('Location: ' . BASE_URL . '/public_profile.php');
        exit;
    }

    if (str_contains($loginUrl, '/admin/')) {
        $requiredCapability = adminRouteCapability();
        if ($requiredCapability !== null && !currentUserHasCapability($requiredCapability)) {
            adminForbidden('Přístup odepřen. Pro tuto část administrace nemáte potřebné oprávnění.');
        }

        $requiredModule = adminRouteModuleRequirement();
        if ($requiredModule !== null && !isModuleEnabled($requiredModule['module'])) {
            adminForbidden($requiredModule['message']);
        }
    }
}

function requireSuperAdmin(): void
{
    requireLogin(BASE_URL . '/admin/login.php');
    if (!isSuperAdmin()) {
        adminForbidden('Přístup odepřen. Tato funkce je vyhrazena hlavnímu administrátorovi.');
    }
}

/**
 * Přihlásí uživatele – uloží data do session.
 */
function loginUser(int $id, string $email, bool $superadmin, string $displayName, string $role = 'admin', string $credentialFingerprint = ''): void
{
    if ($credentialFingerprint === '') {
        throw new InvalidArgumentException('Login requires verified account credentials.');
    }
    session_regenerate_id(true);
    clearPendingTwoFactorSession();
    $_SESSION['cms_logged_in']  = true;
    $_SESSION['cms_user_id']    = $id;
    $_SESSION['cms_user_email'] = $email;
    $_SESSION['cms_superadmin'] = $superadmin;
    $_SESSION['cms_user_name']  = $displayName;
    $_SESSION['cms_user_role']  = normalizeUserRole($role);
    $_SESSION['cms_auth_fingerprint'] = $credentialFingerprint;
}

function isPublicUser(): bool
{
    return currentUserRole() === 'public';
}

function currentUserRole(): string
{
    return normalizeUserRole($_SESSION['cms_user_role'] ?? 'public');
}

/**
 * Vyžaduje přihlášení veřejného uživatele.
 * Pokud není přihlášen, přesměruje na veřejný login.
 */
function requirePublicLogin(string $redirect = ''): void
{
    if (!isLoggedIn()) {
        $url = BASE_URL . '/public_login.php';
        $safeRedirect = internalRedirectTarget($redirect, '');
        if ($safeRedirect !== '') {
            $url .= '?redirect=' . urlencode($safeRedirect);
        }
        header('Location: ' . $url);
        exit;
    }
}

function logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires' => time() - 42000,
                'path' => $p['path'],
                'domain' => $p['domain'],
                'secure' => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'],
            ]
        );
    }
    if (!headers_sent()) {
        header('Clear-Site-Data: "cache"');
    }
    session_destroy();
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Interní: rotuje CSRF token a uchová předchozí pro podporu multi-tab.
 */
function csrfRotate(): void
{
    $_SESSION['csrf_token_prev'] = $_SESSION['csrf_token'] ?? '';
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Každý zobrazený formulář má vlastní jednorázový příklad, i na dalších kartách.
 * @return array{string, string} Text příkladu a neprůhledné ID pro skryté pole.
 */
function captchaGenerate(string $scope, bool $visible = true): array
{
    if (!$visible || ($_SERVER['REQUEST_METHOD'] ?? '') === 'HEAD') {
        return ['', ''];
    }

    $a = random_int(2, 9);
    $b = random_int(2, 9);
    $id = bin2hex(random_bytes(16));
    $challenges = $_SESSION['captcha_challenges'] ?? [];
    // Omezíme velikost session, ne dobu vyhrazenou na vyplnění formuláře.
    while (count($challenges) >= 32) {
        array_shift($challenges);
    }
    $challenges[$id] = ['scope' => $scope, 'answer' => $a * $b];
    $_SESSION['captcha_challenges'] = $challenges;
    return ["{$a} × {$b}", $id];
}

/**
 * Spotřebuje jen příklad příslušného formuláře, i při chybné odpovědi.
 */
function captchaVerify(string $scope): bool
{
    $id = $_POST['captcha_id'] ?? null;
    if (!is_string($id) || preg_match('/^[a-f0-9]{32}$/D', $id) !== 1) {
        return false;
    }
    $challenge = $_SESSION['captcha_challenges'][$id] ?? null;
    if (($challenge['scope'] ?? null) !== $scope) {
        return false;
    }
    unset($_SESSION['captcha_challenges'][$id]);
    $input = $_POST['captcha'] ?? null;
    if (!is_string($input)) {
        return false;
    }
    $answer = trim($input);
    if (preg_match('/^[0-9]{1,3}$/D', $answer) !== 1) {
        return false;
    }
    return (int)$answer === $challenge['answer'];
}

/**
 * Sdílený field-level text pro veřejné matematické ověření proti spamu.
 */
function publicCaptchaErrorMessage(): string
{
    return 'Ověření se nezdařilo. Spočítejte aktuální příklad a zadejte jen číslo.';
}

/**
 * Rate limiting – přeruší požadavek s HTTP 429, pokud IP překročí limit.
 * $action  – identifikátor akce (login, comment, contact, chat)
 * $max     – maximální počet pokusů v časovém okně
 * $window  – délka okna v sekundách
 */
function rateLimitKey(string $action, string $identifier): string
{
    return hash('sha256', $identifier . '|' . $action);
}

function rateLimitRetryAfter(int $window): int
{
    return max(1, $window);
}

/**
 * @param null|callable():void $onExceeded
 */
function rateLimitApply(string $key, int $max, int $window, ?callable $onExceeded = null): void
{
    try {
        $pdo = db_connect();

        $retryAfter = rateLimitRetryAfter($window);
        if (rateLimitRecordAttempt($pdo, $key, $window, $retryAfter) > $max) {
            if ($onExceeded !== null) {
                $onExceeded();
                exit;
            }

            header('Retry-After: ' . $retryAfter);
            koraErrorResponse(
                429,
                'Příliš mnoho pokusů',
                'Zkuste to prosím později. Zbývající doba čekání v sekundách: ' . $retryAfter . '.',
                'rate_limited',
                isAdminRequestPath()
            );
            exit;
        }
    } catch (\PDOException $e) {
        koraLog('warning', 'rateLimit failed', ['exception' => $e]);
    }
}

/**
 * @param null|callable():void $onExceeded
 */
function rateLimit(string $action, int $max = 10, int $window = 60, ?callable $onExceeded = null): void
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    rateLimitApply(rateLimitKey($action, $ip), $max, $window, $onExceeded);
}

function rateLimitRecordAttempt(PDO $pdo, string $key, int $window, int &$retryAfter = 0): int
{
    $window = max(1, $window);
    try {
        // Update only this key; a short window must never reset another counter.
        $pdo->prepare(
            "INSERT INTO cms_rate_limit (id, attempts, window_start, expires_at)
             VALUES (?, 1, NOW(), DATE_ADD(NOW(), INTERVAL ? SECOND))
             ON DUPLICATE KEY UPDATE
                attempts = IF(window_start <= DATE_SUB(NOW(), INTERVAL ? SECOND), 1, attempts + 1),
                expires_at = IF(window_start <= DATE_SUB(NOW(), INTERVAL ? SECOND),
                    DATE_ADD(NOW(), INTERVAL ? SECOND), DATE_ADD(window_start, INTERVAL ? SECOND)),
                window_start = IF(window_start <= DATE_SUB(NOW(), INTERVAL ? SECOND), NOW(), window_start)"
        )->execute([$key, $window, $window, $window, $window, $window, $window]);
    } catch (PDOException $e) {
        if ((string)$e->getCode() !== '42S22' || !str_contains($e->getMessage(), 'expires_at')) {
            throw $e;
        }
        // Keep rate limiting active before the administrator runs the schema migration.
        $pdo->prepare(
            "INSERT INTO cms_rate_limit (id, attempts, window_start) VALUES (?, 1, NOW())
             ON DUPLICATE KEY UPDATE
                attempts = IF(window_start <= DATE_SUB(NOW(), INTERVAL ? SECOND), 1, attempts + 1),
                window_start = IF(window_start <= DATE_SUB(NOW(), INTERVAL ? SECOND), NOW(), window_start)"
        )->execute([$key, $window, $window]);
    }
    $stmt = $pdo->prepare(
        'SELECT attempts, TIMESTAMPDIFF(SECOND, window_start, NOW()) AS elapsed FROM cms_rate_limit WHERE id = ?'
    );
    $stmt->execute([$key]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $retryAfter = rateLimitRetryAfter($window - max(0, (int)($row['elapsed'] ?? 0)));
    return (int)($row['attempts'] ?? 0);
}

/**
 * @param null|callable():void $onExceeded
 */
function rateLimitSubject(string $action, string $subject, int $max = 10, int $window = 60, ?callable $onExceeded = null): void
{
    $normalizedSubject = strtolower(trim($subject));
    if ($normalizedSubject === '') {
        return;
    }

    // Subject limit chrání konkrétní účet/token napříč IP adresami, aniž by ukládal e-mail v databázi.
    rateLimitApply(rateLimitKey($action, 'subject:' . $normalizedSubject), $max, $window, $onExceeded);
}

/**
 * Vrátí HTML skrytého honeypot pole.
 */
function honeypotField(): string
{
    static $honeypotCounter = 0;
    $honeypotCounter++;
    $honeypotId = 'hp_website_' . $honeypotCounter;

    return '<div class="honeypot-field" aria-hidden="true">'
         . '<label for="' . h($honeypotId) . '">Website</label>'
         . '<input type="text" id="' . h($honeypotId) . '" name="hp_website" tabindex="-1" autocomplete="off">'
         . '</div>';
}

/**
 * Vrátí true, pokud bot vyplnil honeypot pole (= spam).
 */
function honeypotTriggered(): bool
{
    return ($_POST['hp_website'] ?? '') !== '';
}

function csrfTokenMatchesSession(mixed $token): bool
{
    if (!is_string($token) || $token === '') {
        return false;
    }

    // Předchozí token je platný i pro formulář otevřený v další kartě.
    $current = $_SESSION['csrf_token'] ?? '';
    $previous = $_SESSION['csrf_token_prev'] ?? '';

    return (is_string($current) && hash_equals($current, $token))
        || (is_string($previous) && hash_equals($previous, $token));
}

function verifyCsrf(bool $rotate = true): void
{
    if (csrfTokenMatchesSession($_POST['csrf_token'] ?? null)) {
        if ($rotate) {
            csrfRotate();
        }
        return;
    }

    koraErrorResponse(
        403,
        'Neplatný bezpečnostní token',
        koraResponseIsJson()
            ? 'Akce nebyla provedena. Před obnovením stránky si zkopírujte rozepsaný text.'
            : 'Formulář se nepodařilo odeslat. Vraťte se v prohlížeči zpět a zkopírujte si rozepsaný text. '
                . 'Potom otevřete nový formulář, vložte text a odešlete jej znovu.',
        'invalid_csrf',
        isAdminRequestPath()
    );
    exit;
}
