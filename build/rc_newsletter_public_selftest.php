<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Exercise the real handlers and default views without the CMS bootstrap, HTTP, DB or mail.
const BASE_URL = '/kora';
require_once __DIR__ . '/../lib/email_actions.php';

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
            public function __construct(private NewsletterFixture $fixture, private string $sql)
            {
            }

            public function execute(?array $params = null): bool
            {
                if (!str_starts_with($this->sql, 'SELECT')) {
                    $this->fixture->writes++;
                    check(str_starts_with($this->sql, 'INSERT INTO cms_subscribers'), 'Unexpected write');
                    $this->fixture->row ??= ['id' => 1, 'email' => $params[0], 'token' => $params[1], 'confirmed' => 0];
                }
                return true;
            }

            public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
            {
                return $this->fixture->row ?? false;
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
}
function rateLimitSubject(string $action, string $subject, int $max, int $window): void
{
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
    $_SERVER['REQUEST_METHOD'] = $post === null ? 'GET' : 'POST';
    $GLOBALS['private'] = $GLOBALS['guarded'] = false;
    ob_start();
    try {
        $handlers[$endpoint]();
        $html = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    check(str_contains($html, '<h1 '), 'Missing page heading');
    preg_match_all('/(?:aria-labelledby|aria-describedby|for)="([^"]+)"|href="#([^"]+)"/', $html, $refs, PREG_SET_ORDER);
    foreach ($refs as $ref) {
        foreach (explode(' ', $ref[2] ?? $ref[1]) as $id) {
            check(substr_count($html, ' id="' . $id . '"') === 1, 'Missing or duplicate target: ' . $id);
        }
    }
    return $html;
}

function submission(mixed $email): array
{
    [, $id] = captchaGenerate('newsletter');
    return ['email' => $email, 'csrf_token' => csrfToken(), 'captcha_id' => $id,
        'captcha' => (string)$_SESSION['captcha_challenges'][$id]['answer']];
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
$_SESSION = [];
$fixture = new NewsletterFixture();
$enabled = true;
$mail = $logs = [];
$email = 'Reader+news@example.test';
$form = page('subscribe.php');
check(str_contains($form, 'action="/kora/subscribe.php"') && str_contains($form, '<legend>')
    && str_contains($form, 'maxlength="254"') && str_contains($form, 'autocomplete="email"')
    && str_contains($form, 'name="csrf_token"') && str_contains($form, 'name="captcha_id"'), 'Signup form');

foreach (['', [$email], $email . "\0", "\r\n" . $email, str_repeat('a', 255), '"><b>oops</b>'] as $bad) {
    $post = submission($bad);
    $html = page('subscribe.php', $post);
    check(str_contains($html, 'role="alert"') && str_contains($html, 'href="#email"')
        && str_contains($html, 'aria-invalid="true" aria-describedby="newsletter-email-error"')
        && str_contains($html, 'nový příklad') && !str_contains($html, $post['captcha_id'])
        && !str_contains($html, '<b>oops') && !str_contains($html, str_repeat('a', 255)), 'Invalid email or stale challenge');
}
$html = page('subscribe.php', ['captcha' => []] + submission($email));
check(str_contains($html, 'href="#captcha"') && str_contains($html, 'value="' . $email . '"')
    && str_contains($html, 'aria-invalid="true" aria-describedby="newsletter-captcha-error"'), 'Correct CAPTCHA without losing email');
$html = page('subscribe.php', ['captcha_id' => []] + submission('bad'));
check(substr_count($html, 'aria-invalid="true"') === 2 && $fixture->writes === 0 && !$mail, 'Both errors must block writes');

$delivery = 'failed';
$accepted = page('subscribe.php', submission(' ' . $email . ' '));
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
check(count($logs) === 2 && !str_contains(serialize($logs), 'private ') && !str_contains(serialize($logs), $email), 'Exception privacy');

foreach (['subscribe_confirm.php' => 'Potvrdit odběr novinek', 'unsubscribe.php' => 'Odhlásit odběr novinek'] as $endpoint => $button) {
    $enabled = $endpoint === 'subscribe_confirm.php';
    $fixture->row['confirmed'] = $enabled ? 0 : 1;
    $path = BASE_URL . '/' . $endpoint;
    $review = page($endpoint, null, ['token' => $token]);
    check(str_contains($review, 'method="post" action="' . $path . '"') && str_contains($review, 'name="confirm_email_action"')
        && str_contains($review, 'name="csrf_token"') && str_contains($review, 'name="email_review"')
        && str_contains($review, 'Otevřením odkazu') && str_contains($review, '„' . $button . '“')
        && str_contains($review, 'aria-describedby="email-action-help"') && str_contains($review, '>' . $button . '</button>')
        && !str_contains($review, $token) && !str_contains($review, $email), 'Private action review: ' . $endpoint);
    foreach ([[], ['token' => [$token]], ['token' => str_repeat('x', 65)], ['token' => 'unknown']] as $query) {
        $html = page($endpoint, null, $query);
        check(str_contains($html, 'role="alert"') && !str_contains($html, '<form')
            && str_contains($html, $enabled ? 'href="/kora/subscribe.php"' : 'poslední zprávy'), 'Link recovery: ' . $endpoint);
    }
    $reviewId = array_key_last($_SESSION['email_action_reviews']);
    foreach ([['email_review' => $reviewId], ['email_review' => [$reviewId], 'confirm_email_action' => '1']] as $fields) {
        $html = page($endpoint, ['csrf_token' => csrfToken()] + $fields);
        check(
            str_contains($html, 'role="alert"') && isset($_SESSION['email_action_reviews'][$reviewId]),
            'Missing confirmation or malformed review must not consume the link: ' . $endpoint
        );
    }
    $_SESSION['email_action_done'][$path] = time() + 60;
    check(str_contains(page($endpoint), 'role="status"') && str_contains(page($endpoint), 'role="alert"'), 'One-time result');
}
check($fixture->writes === $writes, 'Link review and rejected POST must never write');
$complete = true;
echo "Newsletter public selftest OK\n";
