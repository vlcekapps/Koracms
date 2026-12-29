<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const BASE_URL = '/kora';
const KORA_VERSION = '5.0.0-rc.1';

final class AdminHelpFixture
{
    /** @var list<string> */
    public static array $capabilities = [];
    /** @var list<string> */
    public static array $modules = [];
    /** @var list<string> */
    public static array $guards = [];
}

function helpCheck(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function requireLogin(string $loginUrl = '/admin/login.php'): void
{
    AdminHelpFixture::$guards[] = $loginUrl;
}

/** @param list<string> $allowedMethods */
function requireHttpMethods(array $allowedMethods): string
{
    AdminHelpFixture::$guards[] = implode(',', $allowedMethods);
    return 'GET';
}

function currentUserHasCapability(string $capability): bool
{
    return in_array($capability, AdminHelpFixture::$capabilities, true);
}

function isModuleEnabled(string $module): bool
{
    return in_array($module, AdminHelpFixture::$modules, true);
}

function h(?string $s): string
{
    return htmlspecialchars($s ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function adminHeader(string $pageTitle, ?int $pendingReviewTotal = null): void
{
    helpCheck(AdminHelpFixture::$guards === ['/kora/admin/login.php', 'GET,HEAD'], 'Missing login or read-only guard');
    echo '<!doctype html><html lang="cs"><head><meta charset="UTF-8"></head><body><main><h1>' . h($pageTitle) . '</h1>';
}

function adminFooter(): void
{
    echo '</main></body></html>';
}

/** @param list<string> $destinations */
function checkHelpHtml(string $html, string $ref, bool $editorial, array $destinations): void
{
    $document = new DOMDocument();
    $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    helpCheck($xpath->evaluate('string(//h1)') === 'Nápověda a podpora', 'Wrong page title');
    helpCheck($xpath->evaluate('count(//section[not(h2) or not(@aria-labelledby)] | //ul[not(li)] | //ol[not(li)] | //li[not(normalize-space())])') === 0.0, 'Empty or unnamed content');
    helpCheck($xpath->evaluate('count(//*[@role="list"]/*[@role="listitem"]/h3)') === ($editorial ? 3.0 : 2.0), 'Wrong orientation cards');
    foreach ($xpath->query('//*[@aria-labelledby]') ?: [] as $element) {
        $id = $xpath->evaluate('string(@aria-labelledby)', $element);
        helpCheck($xpath->evaluate('count(//*[self::h2 or self::h3][@id="' . $id . '"])') === 1.0, 'Missing or duplicate heading: ' . $id);
    }
    helpCheck($xpath->evaluate('boolean(//h3[@id="admin-help-editorial-heading"])') === $editorial, 'Editorial guidance does not match access');
    helpCheck($xpath->evaluate('boolean(//section[@aria-labelledby="admin-help-contact-heading"])') === ($destinations !== []), 'Empty or missing visitor section');
    $support = $xpath->evaluate('string(//section[@aria-labelledby="admin-help-support-heading"])');
    foreach (['čas chyby', 'Kód požadavku pro podporu', 'správci soukromě', 'hesla', 'osobní údaje', 'soukromých zpráv'] as $hint) {
        helpCheck(str_contains($support, $hint), 'Missing offline advice: ' . $hint);
    }
    $docs = $xpath->evaluate('string(//section[@aria-labelledby="admin-help-docs-heading"])');
    foreach ([$ref, 'nestahují automaticky', 'adresu administrace', 'Bez internetu', 'admin-guide.md'] as $hint) {
        helpCheck(str_contains($docs, $hint), 'Missing documentation context: ' . $hint);
    }
    helpCheck(str_contains($docs, 'vývojové větve') === ($ref === 'main'), 'Branch confused with release');
    helpCheck($xpath->evaluate('count(//script | //iframe | //form | //code | //*[@download or @target])') === 0.0, 'Unexpected automatic action or local document path');

    $paths = ['docs/admin-guide.md', 'docs/accessibility/wcag-22-aa-conformance.md',
        'docs/accessibility/manual-test-protocol.md', 'docs/developer-modules.md'];
    if ($editorial) {
        $paths[] = 'docs/accessibility/author-content-checklist.md';
    }
    $external = [];
    foreach ($paths as $path) {
        helpCheck(is_file(dirname(__DIR__) . '/' . $path), 'Missing source document: ' . $path);
        $external[] = 'https://github.com/vlcekapps/Koracms/blob/' . $ref . '/' . $path;
    }
    $internal = array_map(static fn (string $name): string => '/kora/admin/' . $name . '.php', ['command', 'profile', ...$destinations]);
    $seen = [];
    foreach ($xpath->query('//a') ?: [] as $link) {
        $url = $xpath->evaluate('string(@href)', $link);
        $text = trim($link->textContent);
        helpCheck($text !== '' && !isset($seen[$url]), 'Unnamed or duplicate link: ' . $url);
        $seen[$url] = true;
        if (in_array($url, $external, true)) {
            helpCheck($xpath->evaluate('string(@referrerpolicy)', $link) === 'no-referrer'
                && $xpath->evaluate('string(@rel)', $link) === 'noopener noreferrer'
                && str_contains($text, 'externí odkaz na GitHub') && !str_contains($text, '.md'), 'Unclear or unprotected document link');
        } else {
            helpCheck(in_array($url, $internal, true), 'Unexpected destination: ' . $url);
        }
    }
    helpCheck(count($seen) === count($internal) + count($external), 'Incomplete link set for ' . $ref);
}

set_error_handler(static function (int $severity, string $message): void {
    throw new RuntimeException($message);
});

// Run the actual entry point with only a layout stub, without db.php or packaged docs.
$fixture = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kora-help-' . bin2hex(random_bytes(10));
helpCheck(mkdir($fixture, 0700), 'Cannot create isolated dashboard');
$allModules = ['blog', 'news', 'chat', 'contact', 'forms', 'reservations'];
AdminHelpFixture::$modules = $allModules;
AdminHelpFixture::$capabilities = ['content_manage_shared', 'messages_manage', 'bookings_manage', 'settings_manage'];
try {
    touch($fixture . '/layout.php');
    copy(dirname(__DIR__) . '/admin/help.php', $fixture . '/help.php');
    ob_start();
    require $fixture . '/help.php';
    $html = (string)ob_get_clean();
    checkHelpHtml($html, 'v5.0.0-rc.1', true, ['contact', 'chat', 'forms', 'res_bookings', 'settings']);
} finally {
    foreach (['help.php', 'layout.php'] as $name) {
        if (is_file($fixture . '/' . $name)) {
            unlink($fixture . '/' . $name);
        }
    }
    rmdir($fixture);
}

foreach ([
    [[], $allModules, false, []],
    [['news_manage_own'], ['news'], true, []],
    [['blog_manage_own'], ['blog'], true, []],
    [['news_manage_own', 'blog_manage_own'], ['forms'], false, []],
    [['content_manage_shared'], [], true, []],
    [['content_manage_shared'], $allModules, true, ['forms']],
    [['messages_manage'], ['chat'], false, ['chat']],
    [['messages_manage'], ['contact'], false, ['contact']],
    [['messages_manage', 'bookings_manage'], [], false, []],
    [['bookings_manage'], $allModules, false, ['res_bookings']],
    [['settings_manage'], [], false, ['settings']],
] as [$capabilities, $modules, $editorial, $destinations]) {
    AdminHelpFixture::$capabilities = $capabilities;
    AdminHelpFixture::$modules = $modules;
    ob_start();
    adminRenderHelp('4.0.1');
    checkHelpHtml((string)ob_get_clean(), 'v4.0.1', $editorial, $destinations);
}

AdminHelpFixture::$capabilities = [];
foreach (['0.0.0', 'vývojová kopie', '5.0', 'v5.0.0', "5.0.0\n"] as $version) {
    ob_start();
    adminRenderHelp($version);
    checkHelpHtml((string)ob_get_clean(), 'main', false, []);
}
echo "Admin help OK (offline HTML, roles, modules, release docs)\n";
