<?php

declare(strict_types=1);

namespace KoraNewsletterAdminTest;

use DOMDocument;
use DOMXPath;
use RuntimeException;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const BASE_URL = '/kora';
const LIST_URL = BASE_URL . '/admin/newsletter.php';
const DETAIL_URL = BASE_URL . '/admin/newsletter_subscriber.php';

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
    $GLOBALS['checks']++;
}

// Use the production parsing, snapshot, redirect and accessibility helpers without app bootstrap.
foreach ([
    'db.php' => ['inputInt'],
    'auth.php' => ['internalRedirectTarget'],
    'lib/pagination.php' => ['paginateArray', 'renderPager'],
    'lib/presentation.php' => ['appendUrlQuery'],
    'lib/messages.php' => ['newsletterSubscriberReview', 'reviewedInboxSelection', 'newsletterSubscriberStatusLabel'],
    'admin/layout.php' => ['adminFieldHasError', 'adminFieldErrorId', 'adminFieldAttributes', 'adminRenderFieldError'],
] as $file => $helpers) {
    $source = (string)file_get_contents(dirname(__DIR__) . '/' . $file);
    foreach ($helpers as $helper) {
        if (!preg_match('/^function ' . $helper . '\b.*?^\}/ms', $source, $match)) {
            throw new RuntimeException('Missing production helper ' . $helper);
        }
        eval('namespace ' . __NAMESPACE__ . '; ' . $match[0]);
    }
}

final class Redirect extends RuntimeException
{
}

function header(string $value): void
{
    throw new Redirect(substr($value, strlen('Location: ')));
}

function run(string $file, array $get = [], array $post = []): string
{
    $_GET = $get;
    $_POST = $post;
    $GLOBALS['module'] = false;
    $GLOBALS['csrf'] = false;
    $source = (string)file_get_contents(dirname(__DIR__) . '/admin/' . $file . '.php');
    $code = preg_replace('/^require_once .*?;$/m', '', str_replace("\r\n", "\n", $source));
    ob_start();
    try {
        eval('namespace ' . __NAMESPACE__ . '; use \Throwable; ?>' . $code);
        return (string)ob_get_contents();
    } catch (Redirect $response) {
        return $response->getMessage();
    } finally {
        ob_end_clean();
        check($GLOBALS['module'] && (!$post || $GLOBALS['csrf']), 'Missing module or POST guard: ' . $file);
    }
}

function requireModuleEnabled(string $module): void
{
    $GLOBALS['module'] = $module === 'newsletter';
}
function requireCapability(string $capability): void
{
    check($capability === 'newsletter_manage', 'Capability');
}
function requireHttpMethods(array $methods): void
{
    check($methods === ['POST'], 'POST only');
}
function verifyCsrf(): void
{
    $GLOBALS['csrf'] = true;
}
function csrfToken(): string
{
    return 'csrf';
}
function cspNonce(): string
{
    return 'nonce';
}
function adminHeader(string $title): void
{
}
function adminFooter(): void
{
}
function h(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}
function formatCzechDate(string $date): string
{
    return $date;
}
function logAction(string $action, string $details): void
{
}
function newsletterSubscriberCounts(): array
{
    return ['pending' => 80, 'confirmed' => 10];
}

final class Fixture
{
    private string $sql = '';
    public function prepare(string $sql): self
    {
        $this->sql = $sql;
        return $this;
    }
    public function query(string $sql): self
    {
        return $this->prepare($sql);
    }
    public function execute(array $params): void
    {
        if (str_contains($this->sql, ' LIKE ')) {
            check(str_contains($this->sql, "ESCAPE '!'") && $params[0] === '%a!_!%+b%', 'Literal search');
        }
    }
    public function fetchColumn(): int
    {
        return 9;
    }
    public function fetch(): array|false
    {
        return $GLOBALS['rows'][$_GET['id']] ?? false;
    }
    public function fetchAll(): array
    {
        if (str_contains($this->sql, 'GROUP BY')) {
            return [['confirmed' => 0, 'cnt' => $GLOBALS['pending']], ['confirmed' => 1, 'cnt' => 2]];
        }
        if (str_contains($this->sql, 'cms_newsletters')) {
            return [];
        }
        if (str_contains($this->sql, 'OFFSET 25')) {
            return [$GLOBALS['rows'][1]];
        }
        if (str_contains($this->sql, 's.confirmed = 1')) {
            return [$GLOBALS['rows'][4]];
        }
        return array_values($GLOBALS['rows']);
    }
}

function db_connect(): Fixture
{
    return new Fixture();
}
function newsletterApplySelection(Fixture $pdo, array $selection, string $action): ?array
{
    $GLOBALS['actions'][] = $action;
    if (!$selection) {
        return null;
    }
    $rows = [];
    foreach ($selection as $id => $review) {
        $row = $GLOBALS['rows'][$id];
        if (newsletterSubscriberReview($row) !== $review) {
            return null;
        }
        if ($action === 'delete' || !$row['confirmed']) {
            $rows[] = $row;
        }
    }
    return $rows;
}
function newsletterSubscriberUnchanged(Fixture $pdo, array $row): bool
{
    return $row['id'] !== 3;
}
function sendNewsletterSubscriptionConfirmation(string $email, string $token): bool
{
    $GLOBALS['mail'][] = $token;
    if ($token === 'token2') {
        throw new RuntimeException('Transport failure');
    }
    return true;
}

function inspect(string $html): DOMXPath
{
    $doc = new DOMDocument();
    $doc->loadHTML('<!doctype html><meta charset="utf-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($doc);
    foreach ($xpath->query('//*[@aria-describedby or @aria-labelledby or @for or starts-with(@href,"#")]') as $node) {
        foreach (['aria-describedby', 'aria-labelledby', 'for', 'href'] as $name) {
            $value = $node->getAttribute($name);
            if ($value === '' || ($name === 'href' && !str_starts_with($value, '#'))) {
                continue;
            }
            foreach (explode(' ', ltrim($value, '#')) as $id) {
                check($xpath->query('//*[@id="' . $id . '"]')->length === 1, 'Unresolved or duplicate target: ' . $id);
            }
        }
    }
    check(!$xpath->query('//input[starts-with(@name,"confirm_") and @checked]')->length, 'Never restore approval');
    return $xpath;
}

function follow(string $url): string
{
    parse_str((string)parse_url($url, PHP_URL_QUERY), $params);
    return run(basename((string)parse_url($url, PHP_URL_PATH), '.php'), $params);
}

$checks = 0;
$pending = 26;
$_SESSION = $actions = $mail = $rows = $reviews = [];
foreach ([1, 2, 3, 4] as $id) {
    $rows[$id] = ['id' => $id, 'email' => "a_%+b$id@example.test", 'token' => "token$id",
        'confirmed' => (int)($id === 4), 'created_at' => '2026-01-15 12:00:00'];
    $reviews[$id] = newsletterSubscriberReview($rows[$id]);
}
$target = LIST_URL . '?status=pending&q=a_%25%2Bb&strana=2';
$html = follow($target);
$dom = inspect($html);
check(str_contains($html, 'Všichni (28)') && str_contains($html, 'Potvrzení (2)')
    && str_contains($html, 'Hledanému textu') && str_contains($html, 'Stránka 2 z 2.'), 'Filtered counts and empty history');
check($dom->evaluate('string(//input[@name="redirect"]/@value)') === $target, 'Filtered bulk return');
$detail = DETAIL_URL . '?id=1&redirect=' . rawurlencode($target);
check(str_contains($html, rawurlencode($target)), 'Nested return target');
check(str_contains(follow($detail), h($target)), 'Detail back link');
check(follow(DETAIL_URL . '?id=99&redirect=' . rawurlencode($target)) === $target . '&error=selection_changed', 'Missing detail');
$confirmed = inspect(follow(LIST_URL . '?status=confirmed&error=subscriber_delete_confirm_required&delete_error_id=1'));
check(!$confirmed->query('//button[@value="confirm" or @value="resend"] | //input[@name="confirm_newsletter_bulk_activation"]')->length
    && !$confirmed->query('//*[@aria-invalid="true"]')->length, 'Confirmed only, error row no longer visible');

$bulk = ['ids' => ['1'], 'subscriber_review' => $reviews, 'action' => 'confirm', 'redirect' => $target];
$errorUrl = run('newsletter_bulk', [], $bulk);
check($errorUrl === $target . '&error=bulk_confirm_required', 'Missing review preserves context');
$dom = inspect(follow($errorUrl));
check($dom->query('//input[@name="ids[]" and @checked and @value="1"]')->length === 1, 'Restore reviewed row');
check(!inspect(follow($errorUrl))->query('//input[@checked]')->length, 'Restore only once');
$bulk['confirm_newsletter_bulk_action'] = '1';
$errorUrl = run('newsletter_bulk', [], $bulk);
$rows[1]['token'] = 'replaced';
$dom = inspect(follow($errorUrl));
check(
    !$actions && !$dom->query('//input[@checked]')->length
    && $dom->query('//input[@name="confirm_newsletter_bulk_activation" and @aria-invalid="true"]')->length === 1,
    'Manual activation requires intent and must not restore stale rows'
);
$rows[1]['token'] = 'token1';
$bulk['confirm_newsletter_bulk_activation'] = '1';
$success = run('newsletter_bulk', [], $bulk);
check($actions === ['confirm'] && str_contains(follow($success), 'ručně potvrzených odběrů: 1'), 'Reviewed activation');
check(!str_contains(follow($success), 'role="status"'), 'Refreshing cannot replay success');

$bulk['action'] = 'resend';
$bulk['ids'] = ['2', '1', '3', '4'];
$bulk['redirect'] = LIST_URL;
unset($bulk['confirm_newsletter_bulk_activation']);
$html = follow(run('newsletter_bulk', [], $bulk));
$dom = inspect($html);
check($mail === ['token2', 'token1'] && str_contains($html, 'předaných k odeslání: 1')
    && str_contains($html, 'neodeslaných potvrzovacích e-mailů: 1') && str_contains($html, 'před odesláním: 1')
    && str_contains($html, 'Již potvrzené odběry'), 'Mixed outcome, continue after exception, skip changed and confirmed');
check($dom->query('//input[@checked]')->length === 1 && $dom->evaluate('string(//input[@checked]/@value)') === '2', 'Retry only failures');

$single = ['id' => '1', 'subscriber_review' => $reviews[1], 'action' => 'delete',
    'redirect' => $target, 'error_redirect' => $detail, 'confirm_newsletter_subscriber_delete_2' => '1'];
$dom = inspect(follow(run('newsletter_subscriber_action', [], $single)));
check(
    $dom->query('//input[@name="confirm_newsletter_subscriber_delete_1" and @aria-invalid="true"]')->length === 1,
    'Wrong row approval rejected on detail'
);
$single['confirm_newsletter_subscriber_delete_1'] = '1';
$deleted = run('newsletter_subscriber_action', [], $single);
check($deleted === $target . '&ok=deleted', 'Delete returns to list context');
$pending = 25;
unset($rows[1]);
$html = follow($deleted);
check(str_contains($html, 'Odběratel byl smazán.') && str_contains($html, 'Stránka 1 z 1.')
    && !str_contains($html, 'strana=2'), 'Clamped page keeps feedback but not stale page links');
$single = ['id' => '2', 'subscriber_review' => $reviews[2], 'action' => 'resend', 'redirect' => 'https://example.test/'];
check(run('newsletter_subscriber_action', [], $single) === LIST_URL . '?error=resend_failed', 'Transport exception and safe redirect');
check(!str_contains(follow(LIST_URL . '?ok=bulk_deleted&count=99'), 'role="status"'), 'No fabricated success');
echo 'Newsletter admin self-test OK: ' . $checks . " checks; no DB, HTTP or mail.\n";
