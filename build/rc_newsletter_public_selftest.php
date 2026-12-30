<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Exercise the real handlers and default views without the CMS bootstrap, HTTP, DB or mail.
const BASE_URL = '/kora';

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

final class NewsletterFixture extends PDO
{
    public ?array $row = null;
    public int $writes = 0;
    public bool $offline = false;

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement
    {
        if ($this->offline) {
            throw new PDOException('private storage detail');
        }
        return new class ($this, $query) extends PDOStatement {
            private ?array $selected = null;
            private int $affected = 0;

            public function __construct(private NewsletterFixture $fixture, private string $sql)
            {
            }

            public function execute(?array $params = null): bool
            {
                $row = $this->fixture->row;
                if (str_starts_with($this->sql, 'SELECT')) {
                    if ($row && (!str_contains($this->sql, 'WHERE id = ?') || $row['id'] === $params[0])
                        && (!str_contains($this->sql, 'AND confirmed = 0') || !$row['confirmed'])) {
                        $this->selected = $row;
                    }
                    return true;
                }
                $this->fixture->writes++;
                if (str_starts_with($this->sql, 'INSERT INTO cms_subscribers')) {
                    $this->fixture->row ??= ['id' => 1, 'email' => $params[0], 'token' => $params[1], 'confirmed' => 0];
                    return true;
                }
                $remove = str_starts_with($this->sql, 'DELETE FROM cms_subscribers');
                check($remove || str_starts_with($this->sql, 'UPDATE cms_subscribers SET confirmed = 1'), 'Unexpected write');
                check(str_contains($this->sql, 'id = ? AND BINARY email = ? AND BINARY token = ?')
                    && str_contains($this->sql, $remove ? 'AND confirmed = ?' : 'WHERE confirmed = 0'), 'Unconditional write');
                $expected = [$row['id'], $row['email'], $row['token']];
                if ($remove) {
                    $expected[] = (int)$row['confirmed'];
                }
                if ($params === $expected && ($remove || !$row['confirmed'])) {
                    $this->fixture->row = $remove ? null : ['confirmed' => 1] + $row;
                    $this->affected = 1;
                }
                return true;
            }

            public function rowCount(): int
            {
                return $this->affected;
            }

            public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
            {
                return $this->selected ?? false;
            }
        };
    }
}

function db_connect(): PDO
{
    return $GLOBALS['fixture'];
}

function sendNewsletterSubscriptionConfirmation(string $recipient, string $token): bool
{
    $GLOBALS['mail'][] = [$recipient, $token];
    return match ($GLOBALS['delivery']) {
        'exception' => throw new RuntimeException('private delivery detail'),
        'failed' => false,
        default => true,
    };
}

function koraLog(string $level, string $message, array $context = []): void
{
    $GLOBALS['logs'][] = [$message, $context];
}

function getSettings(): array
{
    return [];
}
function getSetting(string $key, string $default): string
{
    return $default;
}
function cspNonce(): string
{
    return 'nonce';
}
function checkMaintenanceMode(): void
{
}
function isModuleEnabled(string $name): bool
{
    return $GLOBALS['enabled'];
}
function rateLimit(string $action, int $max, int $window): void
{
    $GLOBALS['limits'][] = [$action, $max, $window];
}
function rateLimitSubject(string $action, string $subject, int $max, int $window): void
{
    $GLOBALS['limits'][] = [$action, $subject, $max, $window];
}
function sendNoStoreNoIndexHeaders(): void
{
    $GLOBALS['private'] = true;
}

function requireHttpMethods(array $methods): string
{
    check($GLOBALS['private'] && $methods === ['GET', 'POST'], 'Missing privacy or method guard');
    $GLOBALS['guarded'] = true;
    return $_SERVER['REQUEST_METHOD'];
}

function renderPublicPage(array $page): void
{
    check($GLOBALS['guarded'], 'Unguarded endpoint');
    extract($page['view_data'], EXTR_SKIP);
    echo '<title>' . h($page['title']) . '</title>';
    require __DIR__ . '/../themes/default/views/' . $page['view'] . '.php';
}

/** Load only the named production function, not the surrounding bootstrap. */
function loadHelper(string $source, string $name): string
{
    check(preg_match('/^function ' . $name . '\b.*?^\}/ms', $source, $match) === 1, 'Missing ' . $name);
    eval($match[0]);
    return str_replace($match[0], '', $source);
}

function page(string $endpoint, ?array $post = null, array $query = []): string
{
    static $handlers = [];
    if (!isset($handlers[$endpoint])) {
        $source = file_get_contents(dirname(__DIR__) . '/' . $endpoint);
        $source = preg_replace('~^<\?php\s+require_once __DIR__ \. \'/db\.php\';~', '', $source, 1, $count);
        check($count === 1, 'Unexpected bootstrap');
        if ($endpoint === 'subscribe.php') {
            $source = loadHelper($source, 'newsletterRequestSubscription');
        }
        $handlers[$endpoint] = eval('return static function () {' . $source . '};');
    }
    $_GET = $query;
    $_POST = $post ?? [];
    http_response_code(200);
    $_SERVER['REQUEST_URI'] = BASE_URL . '/' . $endpoint . ($query ? '?' . http_build_query($query) : '');
    $_SERVER['REQUEST_METHOD'] = $post === null ? 'GET' : 'POST';
    $GLOBALS['_CMS_SETTINGS'] = $GLOBALS['limits'] = [];
    $GLOBALS['private'] = $GLOBALS['guarded'] = false;
    ob_start();
    try {
        $handlers[$endpoint]();
        $html = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    check(str_contains($html, '<h1 '), 'Missing page heading');
    check($_SERVER['REQUEST_URI'] === BASE_URL . '/' . $endpoint && !isset($_GET['token'])
        && ($GLOBALS['_CMS_SETTINGS']['visitor_tracking_enabled'] ?? '') === '0'
        && ($GLOBALS['_CMS_SETTINGS']['custom_head_code'] ?? null) === ''
        && ($GLOBALS['_CMS_SETTINGS']['custom_footer_code'] ?? null) === '', 'Private page: ' . $endpoint);
    preg_match_all('/(?:aria-labelledby|aria-describedby|for)="([^"]+)"|href="#([^"]+)"/', $html, $refs, PREG_SET_ORDER);
    foreach ($refs as $ref) {
        foreach (explode(' ', $ref[2] ?? $ref[1]) as $id) {
            check(substr_count($html, ' id="' . $id . '"') === 1, 'Missing or duplicate target: ' . $id);
        }
    }
    return $html;
}

function hiddenValue(string $html, string $name): string
{
    check(preg_match('/type="hidden" name="' . $name . '" value="([^"]+)"/', $html, $field) === 1, 'Missing ' . $name);
    return $field[1];
}

function submission(mixed $email, ?string $form = null): array
{
    $form ??= page('subscribe.php');
    $id = hiddenValue($form, 'captcha_id');
    return ['email' => $email, 'csrf_token' => hiddenValue($form, 'csrf_token'), 'captcha_id' => $id,
        'captcha' => (string)$_SESSION['captcha_challenges'][$id]['answer']];
}

function confirmation(string $review): array
{
    return ['csrf_token' => hiddenValue($review, 'csrf_token'), 'email_review' => hiddenValue($review, 'email_review'),
        'confirm_email_action' => '1'];
}

$complete = false;
register_shutdown_function(static function () use (&$complete): void {
    if (!$complete) {
        fwrite(STDERR, "Newsletter checks did not complete.\n");
        exit(1);
    }
});
set_error_handler(static function (int $level, string $message): void {
    throw new ErrorException($message, 0, $level);
});

$auth = file_get_contents(__DIR__ . '/../auth.php');
foreach (['csrfToken', 'csrfRotate', 'csrfTokenMatchesSession', 'verifyCsrf', 'honeypotField', 'honeypotTriggered',
    'captchaGenerate', 'captchaVerify', 'publicCaptchaErrorMessage'] as $name) {
    loadHelper($auth, $name);
}
loadHelper(file_get_contents(__DIR__ . '/../db.php'), 'h');
$actions = file_get_contents(__DIR__ . '/../lib/email_actions.php');
// Follow the clean redirect in memory instead of exiting the CLI test on the first successful POST.
$redirect = preg_quote("header('Location: ' . \$path, true, 303);", '~');
$actions = preg_replace(
    '~(' . $redirect . ')\s*exit;~',
    '$1 return emailActionRequest($action, $path, "GET");',
    $actions, 1, $redirects
);
check($redirects === 1, 'Missing clean action redirect');
foreach (['prepareEmailActionPage', 'emailActionSnapshot', 'issueEmailActionReview', 'takeEmailActionReview',
    'emailActionRow', 'applyEmailAction', 'emailActionRequest', 'renderEmailActionPage'] as $name) {
    loadHelper($actions, $name);
}
$_SESSION = [];
$fixture = new NewsletterFixture();
$enabled = true;
$mail = $logs = [];
$email = 'Reader+news@example.test';
$form = page('subscribe.php', null, ['email' => $email, 'token' => 'private-token']);
check(str_contains($form, 'action="/kora/subscribe.php"') && str_contains($form, '<legend>')
    && str_contains($form, 'maxlength="254"') && str_contains($form, 'autocomplete="email"')
    && !str_contains($form, $email) && !str_contains($form, 'private-token')
    && str_contains($form, 'name="csrf_token"') && str_contains($form, 'name="captcha_id"'), 'Signup form');

$post = submission($email, $form);
$retry = page('subscribe.php', ['csrf_token' => []] + $post);
check(http_response_code() === 403 && str_contains($retry, 'role="alert"') && str_contains($retry, 'Platnost formuláře')
    && str_contains($retry, 'href="#captcha"') && !str_contains($retry, $email) && !str_contains($retry, $post['captcha_id'])
    && isset($_SESSION['captcha_challenges'][$post['captcha_id']]) && $limits === [['subscribe', 3, 300]], 'Invalid session recovery');

foreach (['', [$email], $email . "\0", "\r\n" . $email, str_repeat('a', 255), '"><b>oops</b>'] as $bad) {
    $post = submission($bad, $retry);
    $html = page('subscribe.php', $post);
    check(str_contains($html, 'role="alert"') && str_contains($html, 'href="#email"')
        && str_contains($html, 'aria-invalid="true" aria-describedby="newsletter-email-error"')
        && str_contains($html, 'href="#captcha"') && !isset($_SESSION['captcha_challenges'][$post['captcha_id']])
        && str_contains($html, 'nový příklad') && !str_contains($html, $post['captcha_id'])
        && !str_contains($html, '<b>oops') && !str_contains($html, str_repeat('a', 255)), 'Invalid email or stale challenge');
    $retry = $html;
}
$post = submission($email, $retry);
$html = page('subscribe.php', ['captcha' => []] + $post);
check(str_contains($html, 'href="#captcha"') && str_contains($html, 'value="' . $email . '"')
    && str_contains($html, 'nový příklad na násobení') && str_contains($html, '„Potvrdit odběr novinek“')
    && str_contains($html, 'aria-invalid="true" aria-describedby="newsletter-captcha-error"'), 'Correct CAPTCHA without losing email');
$retry = page('subscribe.php', $post);
check(str_contains($retry, 'role="alert"') && !str_contains($retry, $post['captcha_id']), 'Used challenge accepted');
$html = page('subscribe.php', ['captcha_id' => []] + submission('bad'));
check(substr_count($html, 'aria-invalid="true"') === 2 && $fixture->writes === 0 && !$mail, 'Both errors must block writes');

$delivery = 'failed';
$accepted = page('subscribe.php', submission(' ' . $email . ' ', $retry));
check($limits === [['subscribe', 3, 300], ['subscribe_email', $email, 3, 3600]], 'Missing signup limits');
$token = $fixture->row['token'];
check($mail === [[$email, $token]] && $fixture->row['confirmed'] === 0 && str_contains($accepted, 'role="status"')
    && str_contains($accepted, 'nevyžádanou poštu') && !str_contains($accepted, $email)
    && !str_contains($accepted, $token) && !str_contains($accepted, '<form'), 'Private acceptance, not proof of delivery');
foreach (['exception', 'sent'] as $delivery) {
    check(page('subscribe.php', submission($email)) === $accepted, 'Pending delivery exposed in response');
}
check($mail === array_fill(0, 3, [$email, $token]), 'Retry must reuse the persisted link');
$fixture->row['confirmed'] = '1';
check(page('subscribe.php', submission($email)) === $accepted && count($mail) === 3, 'Confirmed address exposed or mailed');
$writes = $fixture->writes;
check(page('subscribe.php', ['hp_website' => 'spam']) === $accepted && $fixture->writes === $writes, 'Honeypot');
$fixture->offline = true;
$html = page('subscribe.php', submission($email));
check(str_contains($html, 'role="alert"') && str_contains($html, 'value="' . $email . '"')
    && !str_contains($html, 'private storage detail') && !str_contains($html, 'aria-invalid'), 'Retryable storage error');
$fixture->offline = false;
check(str_contains($html, 'href="#captcha"') && page('subscribe.php', submission($email, $html)) === $accepted
    && count($mail) === 3, 'Storage retry failed or exposed membership');
check(count($logs) === 2 && !str_contains(serialize($logs), 'private ') && !str_contains(serialize($logs), $email), 'Exception privacy');

$fixture->row['confirmed'] = 0;
foreach (['subscribe_confirm.php' => 'Potvrdit odběr novinek', 'unsubscribe.php' => 'Odhlásit odběr novinek'] as $endpoint => $button) {
    $enabled = $endpoint === 'subscribe_confirm.php';
    $writes = $fixture->writes;
    $path = BASE_URL . '/' . $endpoint;
    $action = basename($endpoint, '.php');
    $start = time();
    $review = page($endpoint, null, ['token' => $token]);
    $post = confirmation($review);
    $reviewId = $post['email_review'];
    $expires = $_SESSION['email_action_reviews'][$reviewId]['expires'];
    check($expires >= $start + 1800 && $expires <= time() + 1800, 'Announced review lifetime');
    check(str_contains($review, 'method="post" action="' . $path . '"') && str_contains($review, 'name="confirm_email_action"')
        && str_contains($review, 'name="csrf_token"') && str_contains($review, 'name="email_review"')
        && str_contains($review, '30 minut') && $limits === [[$action . '_review', 30, 300]]
        && str_contains($review, 'Otevřením odkazu') && str_contains($review, '„' . $button . '“')
        && str_contains($review, 'aria-describedby="email-action-help"') && str_contains($review, '>' . $button . '</button>')
        && !str_contains($review, $token) && !str_contains($review, $email), 'Private action review: ' . $endpoint);
    foreach ([[], ['token' => [$token]], ['token' => str_repeat('x', 65)], ['token' => 'unknown']] as $query) {
        $html = page($endpoint, null, $query);
        check(str_contains($html, 'role="alert"') && !str_contains($html, '<form')
            && str_contains($html, $enabled ? 'href="/kora/subscribe.php"' : 'poslední zprávy'), 'Link recovery: ' . $endpoint);
    }
    $html = page($endpoint, ['csrf_token' => 'invalid'] + $post, ['token' => $token]);
    check(http_response_code() === 403 && str_contains($html, 'role="alert"') && str_contains($html, 'Potvrzení formuláře')
        && !str_contains($html, $token) && !str_contains($html, '<form') && isset($_SESSION['email_action_reviews'][$reviewId]),
        'Expired session must not echo or use the confirmation');
    if ($enabled) {
        check(str_contains(page('unsubscribe.php', $post), 'role="alert"')
            && isset($_SESSION['email_action_reviews'][$reviewId]), 'Review used for another action');
    }
    foreach ([['email_review' => $reviewId], ['email_review' => [$reviewId], 'confirm_email_action' => '1'],
        ['email_review' => $reviewId, 'confirm_email_action' => ['1']]] as $fields) {
        $html = page($endpoint, ['csrf_token' => csrfToken()] + $fields);
        check(
            str_contains($html, 'role="alert"') && isset($_SESSION['email_action_reviews'][$reviewId]),
            'Missing confirmation or malformed review must not consume the link: ' . $endpoint
        );
    }
    $post['csrf_token'] = csrfToken();
    check(str_contains(page($endpoint, $post, ['token' => $token]), 'role="alert"')
        && isset($_SESSION['email_action_reviews'][$reviewId]), 'Token in POST URL');
    $_SESSION['email_action_reviews'][$reviewId]['expires'] = time();
    $html = page($endpoint, $post);
    check(str_contains($html, 'role="alert"') && str_contains($html, '<title>Odběr novinek se nepodařilo')
        && str_contains($html, 'otevřete odkaz z e-mailu znovu') && !str_contains($html, '<form')
        && !isset($_SESSION['email_action_reviews'][$reviewId]), 'Expired confirmation');

    $post = confirmation(page($endpoint, null, ['token' => $token]));
    $fixture->row['email'] = 'changed@example.test';
    check(str_contains(page($endpoint, $post), 'role="alert"'), 'Stale subscriber accepted');
    $fixture->row['email'] = $email;
    $post = confirmation(page($endpoint, null, ['token' => $token]));
    $fixture->offline = true;
    $html = page($endpoint, $post);
    $fixture->offline = false;
    check(str_contains($html, 'role="alert"') && str_contains($html, 'znovu později')
        && !str_contains($html, 'private ') && !str_contains($html, $token) && !str_contains($html, $email)
        && str_contains(page($endpoint, $post), 'role="alert"'), 'Storage failure or reused confirmation');
    $post = confirmation(page($endpoint, null, ['token' => $token]));
    check($fixture->writes === $writes, 'Review and rejected POST must never write');
    $html = page($endpoint, $post);
    check(http_response_code() === 303 && $limits === [[$action, 5, 300]] && $fixture->writes === $writes + 1
        && ($enabled ? $fixture->row['confirmed'] === 1 : $fixture->row === null)
        && str_contains($html, $enabled ? '<title>Odběr novinek byl potvrzen' : '<title>Odběr novinek byl zrušen')
        && str_contains($html, 'role="status"') && !str_contains($html, $email) && !str_contains($html, $token)
        && !str_contains($html, '<form'), 'Explicit single action and clean redirect: ' . $endpoint);
    check(str_contains(page($endpoint), 'role="alert"') && str_contains(page($endpoint, $post), 'role="alert"')
        && str_contains(page($endpoint, null, ['token' => $token]), 'role="alert"')
        && $fixture->writes === $writes + 1, 'Result, POST and action link must not be reusable');
}
check(!str_contains(serialize($logs), $token) && !str_contains(serialize($logs), $email)
    && !str_contains(serialize($logs), 'private '), 'Action log privacy');
$complete = true;
echo "Newsletter public selftest OK\n";
