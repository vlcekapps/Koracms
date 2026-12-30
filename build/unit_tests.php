<?php

declare(strict_types=1);

/**
 * Kora CMS – Unit testy pro kritické funkce.
 * Spuštění: php build/unit_tests.php
 */

require_once __DIR__ . '/unit_test_bootstrap.php';
require_once dirname(__DIR__) . '/lib/admin_accounts.php';
require_once dirname(__DIR__) . '/lib/navigation_admin.php';
require_once dirname(__DIR__) . '/lib/widget_admin.php';

// ─── Assertion helpers ──────────────────────────────────────────────────────

$_TEST_PASS = 0;
$_TEST_FAIL = 0;
$_TEST_SECTION = '';

function test_section(string $name): void
{
    global $_TEST_SECTION;
    $_TEST_SECTION = $name;
    echo "\n--- {$name} ---\n";
}

function assert_equals(mixed $expected, mixed $actual, string $label): void
{
    global $_TEST_PASS, $_TEST_FAIL, $_TEST_SECTION;
    if ($expected === $actual) {
        $_TEST_PASS++;
    } else {
        $_TEST_FAIL++;
        $expStr = var_export($expected, true);
        $actStr = var_export($actual, true);
        echo "  FAIL [{$_TEST_SECTION}] {$label}\n";
        echo "    expected: {$expStr}\n";
        echo "    actual:   {$actStr}\n";
    }
}

function assert_true(mixed $value, string $label): void
{
    assert_equals(true, $value, $label);
}

function assert_false(mixed $value, string $label): void
{
    assert_equals(false, $value, $label);
}

function assert_contains(string $needle, string $haystack, string $label): void
{
    global $_TEST_PASS, $_TEST_FAIL, $_TEST_SECTION;
    if (str_contains($haystack, $needle)) {
        $_TEST_PASS++;
    } else {
        $_TEST_FAIL++;
        echo "  FAIL [{$_TEST_SECTION}] {$label}\n";
        echo "    expected to contain: {$needle}\n";
        echo "    in: " . mb_substr($haystack, 0, 200) . "\n";
    }
}

function assert_admin_route_module_requirement(
    string $scriptPath,
    string $expectedModule,
    string $expectedMessageFragment,
    string $label
): void {
    $requirement = adminRouteModuleRequirement($scriptPath);

    assert_true($requirement !== null, $label . ' requirement exists');
    assert_equals($expectedModule, $requirement['module'] ?? null, $label . ' module key');
    assert_contains($expectedMessageFragment, (string)($requirement['message'] ?? ''), $label . ' message');
}

function assert_admin_route_module_requirement_map_entry(
    string $file,
    string $expectedModule,
    string $expectedMessage
): void {
    $requirement = adminRouteModuleRequirement('/admin/' . $file);
    $label = 'admin route map ' . $expectedModule . '/' . $file;

    assert_true($requirement !== null, $label . ' requirement exists');
    assert_equals($expectedModule, $requirement['module'] ?? null, $label . ' module key');
    assert_equals($expectedMessage, $requirement['message'] ?? null, $label . ' message');
}

function test_session_string(string $key): string
{
    return isset($_SESSION[$key]) && is_string($_SESSION[$key]) ? $_SESSION[$key] : '';
}

function test_failure_count(): int
{
    global $_TEST_FAIL;

    return is_int($_TEST_FAIL) ? $_TEST_FAIL : 0;
}

// ═══════════════════════════════════════════════════════════════════════════
// TESTY
// ═══════════════════════════════════════════════════════════════════════════

// ─── 1. h() – XSS escaping ──────────────────────────────────────────────────

test_section('h()');

assert_equals('&lt;script&gt;alert(1)&lt;/script&gt;', h('<script>alert(1)</script>'), 'XSS script tag escaped');
assert_equals('&quot;onmouseover=&quot;alert(1)&quot;', h('"onmouseover="alert(1)"'), 'double quotes escaped');
assert_contains('&#039;', h("it's"), 'single quotes escaped');
assert_equals('', h(null), 'null returns empty string');
assert_equals('', h(''), 'empty string returns empty');
assert_equals('Příliš žluťoučký kůň', h('Příliš žluťoučký kůň'), 'UTF-8 passes through');
assert_equals('a &amp; b', h('a & b'), 'ampersand escaped');

test_section('publicCaptchaErrorMessage()');

$publicCaptchaErrorMessage = publicCaptchaErrorMessage();
assert_contains('Ověření se nezdařilo.', $publicCaptchaErrorMessage, 'captcha error identifies failed verification');
assert_contains('Spočítejte aktuální příklad a zadejte jen číslo.', $publicCaptchaErrorMessage, 'captcha error suggests how to fix the answer');

test_section('captchaVerify() strict one-time answer');
$captchaOriginalPost = $_POST;
$captchaOriginalSession = $_SESSION;
$captchaOriginalMethod = $_SERVER['REQUEST_METHOD'] ?? null;
$_SERVER['REQUEST_METHOD'] = 'POST';
foreach (['42' => true, ' 42 ' => true, '042' => true, '42spam' => false,
    '42.5' => false, '4.2e1' => false, '+42' => false, '-42' => false,
    '' => false, '999999999999999999999999999999' => false] as $answer => $valid) {
    [, $captchaId] = captchaGenerate('contact');
    $_SESSION['captcha_challenges'][$captchaId]['answer'] = 42;
    $_POST = ['captcha_id' => $captchaId, 'captcha' => (string)$answer];
    assert_equals($valid, captchaVerify('contact'), 'captcha answer ' . var_export($answer, true));
    $_POST['captcha'] = '42';
    assert_false(captchaVerify('contact'), 'even rejected answers cannot be replayed');
}
$_POST = ['captcha' => '0'];
assert_false(captchaVerify('contact'), 'missing captcha does not accept zero');
[$exercise, $firstCaptcha] = captchaGenerate('comment:1');
[, $secondCaptcha] = captchaGenerate('comment:2');
[$left, $right] = explode(' × ', $exercise);
$_POST = ['captcha_id' => [$firstCaptcha], 'captcha' => (string)((int)$left * (int)$right)];
assert_false(captchaVerify('comment:1'), 'reject malformed challenge id');
$_POST['captcha_id'] = $firstCaptcha;
assert_false(captchaVerify('comment:2'), 'another article cannot consume the first challenge');
assert_true(captchaVerify('comment:1'), 'original article still accepts its own answer');
assert_false(captchaVerify('comment:1'), 'a correct answer works only once');
$_POST = ['captcha_id' => $secondCaptcha, 'captcha' => ['unexpected']];
assert_false(captchaVerify('comment:2'), 'array answer rejected');
assert_false(isset($_SESSION['captcha_challenges'][$secondCaptcha]), 'malformed answer consumed its own challenge');
[, $oldestCaptcha] = captchaGenerate('contact');
for ($i = 0; $i < 31; $i++) {
    captchaGenerate('newsletter');
}
assert_equals(['', ''], captchaGenerate('contact', false), 'hidden form needs no captcha');
$_SERVER['REQUEST_METHOD'] = 'HEAD';
assert_equals(['', ''], captchaGenerate('contact'), 'HEAD needs no captcha');
assert_true(isset($_SESSION['captcha_challenges'][$oldestCaptcha]), 'hidden forms do not evict real challenges');
$_SERVER['REQUEST_METHOD'] = 'GET';
captchaGenerate('newsletter');
assert_equals(32, count($_SESSION['captcha_challenges']), 'session size bounded');
assert_false(isset($_SESSION['captcha_challenges'][$oldestCaptcha]), 'oldest challenge evicted first');
$_POST = $captchaOriginalPost;
$_SESSION = $captchaOriginalSession;
if ($captchaOriginalMethod === null) {
    unset($_SERVER['REQUEST_METHOD']);
} else {
    $_SERVER['REQUEST_METHOD'] = $captchaOriginalMethod;
}

// ─── 2. inputInt() ──────────────────────────────────────────────────────────

test_section('inputInt()');

$_GET['test_id'] = '42';
assert_equals(42, inputInt('get', 'test_id'), 'valid integer from GET');

$_GET['test_id'] = '0';
assert_equals(null, inputInt('get', 'test_id'), 'zero returns null (min_range=1)');

$_GET['test_id'] = '-5';
assert_equals(null, inputInt('get', 'test_id'), 'negative returns null');

$_GET['test_id'] = 'abc';
assert_equals(null, inputInt('get', 'test_id'), 'non-numeric returns null');

assert_equals(null, inputInt('get', 'nonexistent'), 'missing key returns null');

// ─── 3. internalRedirectTarget() ────────────────────────────────────────────

test_section('internalRedirectTarget()');

assert_equals('/fallback', internalRedirectTarget('', '/fallback'), 'empty string returns default');
assert_equals('/admin/index.php', internalRedirectTarget('/admin/index.php'), 'valid internal path accepted');
assert_equals('', internalRedirectTarget('https://evil.com/phish'), 'absolute external URL rejected');
assert_equals('', internalRedirectTarget('//evil.com/phish'), 'protocol-relative URL rejected');
assert_equals('', internalRedirectTarget('javascript:alert(1)'), 'javascript: scheme rejected');
assert_equals('', internalRedirectTarget('http://user:pass@evil.com'), 'URL with credentials rejected');
// Po stripnuti \r\n zbude validni interni cesta – to je ok, CRLF injekce je eliminovana
assert_equals('/adminSet-Cookie: evil=1', internalRedirectTarget("/admin\r\nSet-Cookie: evil=1"), 'CRLF stripped from redirect');
assert_equals('', internalRedirectTarget("/admin\x00evil"), 'null byte rejected');
assert_equals('/page.php?id=5#section', internalRedirectTarget('/page.php?id=5#section'), 'query and fragment preserved');
assert_equals('', internalRedirectTarget('admin/index.php'), 'relative path (no leading /) rejected');

test_section('Účty: hesla, kontakty a obnova');
assert_equals('', accountPasswordError(str_repeat('č', 36)), 'Accept 72 UTF-8 bytes');
assert_true(accountPasswordError(str_repeat('č', 37)) !== '', 'Reject overlong bcrypt input');
assert_true(accountPasswordError('čččč') !== '', 'Count characters, not bytes, for minimum length');
assert_true(accountPasswordError("Password\0test") !== '', 'Reject embedded zero before hashing');
assert_equals(['new_pass', 'new_pass2'], array_keys(publicPasswordErrors('abc', 'xyz')), 'Both invalid fields are identified');
$directoryFilters = adminAccountFilters(['q' => '  Čeněk  ', 'filter_role' => 'public', 'filter_status' => 'pending', 'strana' => '2']);
assert_equals(['q' => 'Čeněk', 'filter_role' => 'public', 'filter_status' => 'pending', 'strana' => 2], $directoryFilters, 'Account search retains only valid filters');
assert_equals(['q' => '', 'filter_role' => '', 'filter_status' => '', 'strana' => null], adminAccountFilters(['q' => [], 'filter_role' => ['admin'], 'filter_status' => 'x', 'strana' => -5]), 'Malformed directory filters reset safely');
assert_equals(BASE_URL . '/admin/users.php', adminAccountListUrl(['redirect' => 'https://example.test/', 'id' => 72]), 'Account return URL ignores arbitrary redirect and id');
$reviewFixture = ['id' => 11, 'role' => 'editor', 'email' => 'editor@example.test', 'is_confirmed' => 1];
$reviewTeams = [3 => 'author', 7 => 'manager'];
$deleteReview = adminAccountReview($reviewFixture, $reviewTeams);
assert_equals($deleteReview, adminAccountReview(['updated_at' => '2026-01-01', 'reset_token' => 'pending'] + $reviewFixture, $reviewTeams), 'Requesting a password reset does not change profile fields');
assert_equals(false, $deleteReview === adminAccountReview(['password' => 'changed'] + $reviewFixture, $reviewTeams), 'Changing a password does change account review');
assert_equals($deleteReview, adminAccountReview($reviewFixture, array_reverse($reviewTeams, true)), 'Review ignores membership ordering');
assert_equals(false, $deleteReview === adminAccountReview($reviewFixture, [3 => 'manager', 7 => 'manager']), 'Review detects blog role changes');
assert_equals(false, $deleteReview === adminAccountReview($reviewFixture), 'Edit review cannot confirm deletion');
assert_equals(false, $deleteReview === adminAccountReview(['nickname' => 'Eva'] + $reviewFixture, $reviewTeams), 'Review detects changes within the same second');
assert_equals(false, $deleteReview === adminAccountReview(['id' => 12] + $reviewFixture, $reviewTeams), 'Review is account-specific');
assert_equals([], publicContactErrors('Jiří', 'Test', '123456789', true), 'Ordinary profile fields accepted');
assert_equals(['last_name', 'phone'], array_keys(publicContactErrors('Jiří', '', str_repeat('2', 21), false)), 'Reject missing or too long contacts');
assert_equals([], publicContactErrors('Jiří', 'Test', '', false), 'No phone required without reservations');
assert_equals(['phone'], array_keys(publicContactErrors('Jiří', 'Test', '', true)), 'Reservations require a contact phone');
assert_equals(['phone'], array_keys(publicContactErrors('Jiří', 'Test', null, false)), 'Optional phone rejects malformed input');
$resetRow = ['id' => 7, 'token' => bin2hex(random_bytes(32)), 'email' => 'review@example.test', 'confirmed' => 1,
    'password' => 'old-hash', 'reset_expires' => '2030-01-01 09:00:00'];
foreach (['email', 'token', 'password', 'reset_expires'] as $changedField) {
    assert_false(
        emailActionSnapshot($resetRow) === emailActionSnapshot([$changedField => 'changed'] + $resetRow),
        'Stale password reset review after change: ' . $changedField
    );
}
assert_equals(null, publicPasswordResetRow(new class () extends PDO {
    public function __construct()
    {
    }
}, 'invalid'), 'Malformed reset token requires no database query');

test_section('safePublicReturnTarget()');

foreach (['/confirm_email.php', '/subscribe_confirm.php', '/unsubscribe.php', '/board/subscribe_confirm.php', '/board/unsubscribe.php'] as $link) {
    assert_equals('/index.php', safePublicReturnTarget($link . '?token=secret', '/index.php'), $link . ' cannot become a public return target');
}
$mailRow = ['id' => 42, 'token' => bin2hex(random_bytes(32)), 'email' => 'review@example.test', 'confirmed' => 0];
$firstReview = issueEmailActionReview('/subscribe_confirm.php', $mailRow);
$secondReview = issueEmailActionReview('/subscribe_confirm.php', $mailRow);
assert_false(str_contains(serialize($_SESSION['email_action_reviews']), $mailRow['token']), 'No raw token stored in review');
assert_false(str_contains(serialize($_SESSION['email_action_reviews']), $mailRow['email']), 'No address stored in review');
assert_equals(null, takeEmailActionReview('/unsubscribe.php', $firstReview), 'Different action rejected');
assert_equals(42, takeEmailActionReview('/subscribe_confirm.php', $secondReview)['id'] ?? null, 'Independent second tab');
assert_equals(null, takeEmailActionReview('/subscribe_confirm.php', $secondReview), 'Consumed review cannot be reused');
assert_equals(emailActionSnapshot($mailRow), takeEmailActionReview('/subscribe_confirm.php', $firstReview)['snapshot'] ?? null, 'First tab remains valid');
$expiredReview = issueEmailActionReview('/subscribe_confirm.php', $mailRow);
$_SESSION['email_action_reviews'][$expiredReview]['expires'] = time() - 1;
assert_equals(null, takeEmailActionReview('/subscribe_confirm.php', $expiredReview), 'Expired review rejected');
unset($_SESSION['email_action_reviews']);

assert_equals('/clanek?foo=1', safePublicReturnTarget('/clanek?foo=1', '/subscribe.php'), 'safe public return keeps ordinary internal URL');
assert_equals('/subscribe.php', safePublicReturnTarget('https://evil.example/phish', '/subscribe.php'), 'safe public return rejects external URL');
assert_equals('/subscribe.php', safePublicReturnTarget('/reset_password.php?token=secret', '/subscribe.php'), 'safe public return rejects password reset token URL');
assert_equals('/subscribe.php', safePublicReturnTarget('/reservations/calendar.php?token=0123456789abcdef0123456789abcdef', '/subscribe.php'), 'safe public return rejects reservation calendar token URL');
assert_equals('/subscribe.php', safePublicReturnTarget('/reservations/cancel_booking.php?token=0123456789abcdef0123456789abcdef', '/subscribe.php'), 'safe public return rejects reservation cancellation token URL');

test_section('storedRedirectTarget()');

assert_equals('/page.php?slug=ClAnek', redirectSourcePath('/page.php?slug=ClAnek'), 'Redirect preserves full query, including case');
assert_equals('/článek?tag=a%2Bb', redirectSourcePath('/%C4%8Dl%C3%A1nek?tag=a%2Bb'), 'Decode path UTF-8 but not query');
assert_equals('/a%3Fb', redirectSourcePath('/a%3fb'), 'Escaped question mark does not start query');
assert_equals('/a%2Fb', redirectSourcePath('/a%2fb'), 'Escaped slash does not change hierarchy');
assert_equals('', redirectSourcePath('/a#b'), 'Fragment cannot identify an incoming request');
assert_equals('', redirectSourcePath('/admin/settings.php?tab=x'), 'Admin excluded from redirects');
assert_equals('', redirectSourcePath('/reset_password.php?token=x'), 'Email action excluded from redirects');
assert_equals('', redirectSourcePath('/shop/invoice.php'), 'Order documents excluded from redirects');
assert_equals('', storedRedirectTarget('/a/%2e%2e/b'), 'Do not store dot segments');
assert_equals('', internalRedirectTarget('/\\other'), 'Internal paths use URL separators');
assert_equals('', storedRedirectTarget('http://other\\path'), 'Reject ambiguous external path');
$redirectSample = ['id' => 1, 'old_path' => '/a', 'new_path' => '/b', 'status_code' => 302];
assert_equals(redirectRuleReview($redirectSample), redirectRuleReview(['id' => '1', 'status_code' => '302', 'hit_count' => 9] + $redirectSample), 'Visits do not invalidate review');
assert_true(redirectRuleReview($redirectSample) !== redirectRuleReview(['new_path' => '/c'] + $redirectSample), 'Target changes invalidate review');
unset($redirectSample);

assert_equals('/nova-stranka', storedRedirectTarget('/nova-stranka'), 'stored redirect accepts internal path');
assert_equals('https://example.com/nova-stranka', storedRedirectTarget('https://example.com/nova-stranka'), 'stored redirect accepts https URL');
assert_equals('http://example.com/nova-stranka', storedRedirectTarget('http://example.com/nova-stranka'), 'stored redirect accepts http URL');
assert_equals('', storedRedirectTarget('//example.com/nova-stranka'), 'stored redirect rejects protocol-relative URL');
assert_equals('', storedRedirectTarget('javascript:alert(1)'), 'stored redirect rejects javascript scheme');
assert_equals('', storedRedirectTarget('https://user:pass@example.com/private'), 'stored redirect rejects URL credentials');
assert_equals('', storedRedirectTarget("https://example.com\r\nSet-Cookie: evil=1"), 'stored redirect rejects CRLF injection');

test_section('Public account navigation');
$navigationSession = $_SESSION;
$_SESSION = [];
assert_equals(null, visitorAccountLink(), 'guest without account services has no profile link');
assert_equals('', adminBar('/admin/blog.php'), 'guest has no administration controls');
$_SESSION = ['cms_logged_in' => true, 'cms_user_role' => 'public'];
assert_equals(['url' => BASE_URL . '/public_profile.php', 'label' => 'Můj profil'], visitorAccountLink(), 'visitor retains profile without account services');
assert_equals('', adminBar('/admin/blog.php'), 'public account cannot see the edit link');
$_SESSION['cms_user_role'] = 'author';
assert_equals(null, visitorAccountLink(), 'author does not receive another login link');
assert_true(str_contains(adminBar(), '/admin/logout.php'), 'staff navigation does not require superadmin');
assert_equals('content_manage_shared', adminRouteCapability('/admin/recipes.php'), 'recipes use shared content permissions');
assert_equals('', publicAdminEditUrl(BASE_URL . '/admin/recipe_form.php?id=1'), 'author cannot edit recipes');
assert_equals('', publicAdminEditUrl('https://example.org/admin/index.php'), 'no external admin bar destinations');
assert_equals('', publicAdminEditUrl(BASE_URL . '/admin/settings.php'), 'author cannot edit settings');
assert_true(!csrfTokenMatchesSession([]) && !csrfTokenMatchesSession(''), 'reject malformed logout tokens');
assert_true(csrfTokenMatchesSession(csrfToken()), 'current session token works for logout');
$_SESSION = $navigationSession;

test_section('adminLoginRedirectTarget()');

assert_equals('/admin/widgets.php', adminLoginRedirectTarget('/admin/widgets.php'), 'admin login redirect accepts admin path');
assert_equals('/admin/widgets.php?tab=footer', adminLoginRedirectTarget('/admin/widgets.php?tab=footer'), 'admin login redirect keeps query string');
assert_equals('/migrate.php', adminLoginRedirectTarget('/migrate.php'), 'admin login redirect accepts migrate confirmation');
assert_equals('/admin/index.php', adminLoginRedirectTarget('/page.php', '/admin/index.php'), 'admin login redirect rejects public internal path');
assert_equals('/admin/index.php', adminLoginRedirectTarget('/admin/login.php', '/admin/index.php'), 'admin login redirect rejects login loop');
assert_equals('/admin/index.php', adminLoginRedirectTarget('/admin/login_2fa.php', '/admin/index.php'), 'admin login redirect rejects 2FA loop');
assert_equals('/admin/index.php', adminLoginRedirectTarget('https://evil.example/phish', '/admin/index.php'), 'admin login redirect rejects external URL');
assert_equals('/admin/index.php', adminLoginRedirectTarget('//evil.example/phish', '/admin/index.php'), 'admin login redirect rejects protocol-relative URL');
assert_equals('/admin/index.php', adminLoginRedirectTarget("/admin/widgets.php\x00evil", '/admin/index.php'), 'admin login redirect rejects control characters');

test_section('adminRouteModuleRequirement()');
assert_equals('blog', adminContentModuleKey('articles'), 'Approval of articles checks the blog module');
assert_equals('blog', adminContentModuleKey('blog_categories'), 'Bulk categories use the blog module');
assert_equals('gallery', adminContentModuleKey('gallery_photos'), 'Bulk photos use the gallery module');
assert_equals('podcast', adminContentModuleKey('podcast_shows'), 'Approval of podcast shows checks the podcast module');
assert_equals(null, adminContentModuleKey('pages'), 'Global pages do not require a separate pages module');
assert_equals('faq', adminContentModuleKey('faq'), 'Approval of FAQ requires FAQ enabled');
foreach (['news', 'faq', 'pages', 'events', 'board', 'food', 'downloads', 'polls', 'gallery_albums', 'gallery_photos'] as $trashEntity) {
    assert_true(adminBulkUsesTrash($trashEntity), $trashEntity . ' selection must move to trash');
}
assert_false(adminBulkUsesTrash('blog_categories'), 'Categories are not promised an unsupported restore');
assert_false(adminBulkUsesTrash('unknown'), 'Unknown entities cannot opt into bulk trash');
assert_equals('příručka.PDF', downloadStoredFilename('příručka.PDF'), 'Valid legacy download name preserved');
assert_equals('cover.jpg', downloadStoredFilename('cover.jpg', true), 'Valid download image name preserved');
foreach (['images/cover.jpg', '../guide.pdf', 'folder\\guide.pdf', '.htaccess', 'file.zip ', "x\0.pdf", 'CON.zip', 'invalid.php'] as $badReference) {
    assert_equals('', downloadStoredFilename($badReference), 'Invalid download reference is not normalized into another file');
}
assert_equals('', downloadStoredFilename('guide.pdf', true), 'Download cannot become a cover');
assert_equals('', downloadImageUrl(['image_file' => 'folder/cover.jpg']), 'Invalid cover cannot be linked');
assert_false(roleHasCapability('author', adminContentApprovalCapability('news')), 'Author cannot bulk approve news');
assert_true(roleHasCapability('editor', adminContentApprovalCapability('news')), 'Editor can approve news');
assert_equals('content_approve_shared', adminContentApprovalCapability('faq'), 'FAQ approval requires shared approval');

foreach (adminRouteModuleRequirements() as $moduleKey => $requirement) {
    foreach ($requirement['files'] as $file) {
        assert_admin_route_module_requirement_map_entry($file, $moduleKey, $requirement['message']);
    }
}

assert_equals('Podcasty', moduleAdminLabel('podcast'), 'module admin label keeps admin wording');
assert_equals(
    'Přístup odepřen. Modul Podcasty není povolen.',
    adminRouteModuleDisabledMessage('podcast'),
    'admin disabled module message uses admin label'
);
assert_equals(
    'Přístup odepřen. Modul neznamy není povolen.',
    adminRouteModuleDisabledMessage('neznamy'),
    'admin disabled module message falls back to module key'
);

assert_admin_route_module_requirement('/admin/form_save.php', 'forms', 'Formuláře', 'forms save route is guarded');
assert_admin_route_module_requirement('/admin/form_submission_action.php', 'forms', 'Formuláře', 'forms submission action route is guarded');
assert_admin_route_module_requirement('/admin/blog_save.php', 'blog', 'Blog', 'blog save route is guarded');
foreach (['blog_clone.php', 'blog_bulk.php', 'blog_save.php', 'blog_transfer.php'] as $articleRoute) {
    assert_admin_route_module_requirement('/admin/' . $articleRoute, 'blog', 'Blog', 'article route is guarded');
    assert_equals('blog_manage_own', adminRouteCapability('/admin/' . $articleRoute), 'article route needs blog capability');
}
assert_equals([2, 1], blogSelectionIds(['2', 1, '1']), 'article selection deduplicates and preserves order');
assert_equals([], blogSelectionIds([]), 'empty article selection is valid for optional fields');
foreach (['2', [2, '0'], [2, -1], [2, '4x'], [2, true], [2, ['1']], [2, str_repeat('9', 26)]] as $badSelection) {
    assert_equals(null, blogSelectionIds($badSelection), 'invalid article selection fails as one unit');
}
assert_equals('foto.1.png', presentationStoredImageFilename('foto.1.png'), 'legitimate article image');
foreach (['.htaccess', 'other/foo.png', '..\\foto.png', 'hidden.php', 'foto.jpg '] as $invalidName) {
    assert_equals('', presentationStoredImageFilename($invalidName), 'reject invalid stored article image names');
}
assert_admin_route_module_requirement('/admin/comment_bulk.php', 'blog', 'Blog', 'blog comment bulk route is guarded');
assert_admin_route_module_requirement('/ADMIN/NEWS_SAVE.PHP', 'news', 'Novinky', 'news route matching is case-insensitive');
assert_admin_route_module_requirement('C:\\laragon\\www\\admin\\gallery_photo_reorder.php', 'gallery', 'Galerie', 'windows path separators are normalized');
assert_admin_route_module_requirement('/admin/newsletter_send.php', 'newsletter', 'Newsletter', 'newsletter send route is guarded');
foreach (['newsletter_bulk.php', 'newsletter_send.php', 'newsletter_subscriber_action.php', 'newsletter_subscriber_delete.php'] as $newsletterRoute) {
    assert_equals('newsletter_manage', adminRouteCapability('/admin/' . $newsletterRoute), 'newsletter writes use the dedicated capability: ' . $newsletterRoute);
}
assert_admin_route_module_requirement('/admin/res_booking_save.php', 'reservations', 'Rezervace', 'reservation save route is guarded');
assert_admin_route_module_requirement('/admin/appmarket.php', 'appmarket', 'Appmarket', 'Appmarket admin route is guarded');
assert_admin_route_module_requirement('/admin/recipe_save.php', 'recipes', 'Recepty', 'recipe save route is guarded');
assert_equals(null, adminRouteModuleRequirement('/admin/index.php'), 'admin dashboard is not tied to a module');
assert_equals(null, adminRouteModuleRequirement('/forms/index.php'), 'public module path is ignored');
assert_equals('content_manage_shared', adminRouteCapability('/admin/convert_content.php'), 'content conversion requires shared content management');
assert_equals('appmarket_manage', adminRouteCapability('/admin/appmarket.php'), 'Appmarket uses its dedicated capability');
assert_true(roleHasCapability('admin', 'appmarket_manage'), 'admin role can manage Appmarket');
assert_false(roleHasCapability('collaborator', 'appmarket_manage'), 'legacy collaborator cannot manage Appmarket');

test_section('Newsletter audience review');
$sampleSubscriber = ['id' => 17, 'email' => 'reader@example.test', 'confirmed' => 1, 'token' => 'test-only'];
$sampleAudience = newsletterAudience([$sampleSubscriber]);
assert_equals(1, $sampleAudience['count'], 'one reviewed subscriber');
assert_equals($sampleAudience, newsletterAudience([array_map('strval', $sampleSubscriber)]), 'PDO numeric fetch mode does not change the review');
foreach (['id' => 18, 'email' => 'changed@example.test', 'confirmed' => 0, 'token' => 'renewed'] as $field => $changed) {
    $different = newsletterAudience([[$field => $changed] + $sampleSubscriber]);
    assert_false($different['hash'] === $sampleAudience['hash'], 'subscriber review changes with ' . $field);
}
assert_equals([], reviewedInboxSelection([17, 18], [17 => $sampleAudience['hash']], 25), 'incomplete selection rejected');
assert_equals([], reviewedInboxSelection([17, 17], [17 => $sampleAudience['hash']], 25), 'repeated subscriber rejected');
assert_equals([], reviewedInboxSelection(['17x'], [17 => $sampleAudience['hash']], 25), 'malformed subscriber ID rejected');

test_section('module public entrypoints');

$modulePublicEntryPoints = modulePublicEntryPoints();
$modulePublicPathMap = modulePublicPathModuleMap();
assert_true(knownModuleKey('blog'), 'known module key recognizes blog');
assert_false(knownModuleKey('unknown_module'), 'known module key rejects unknown module');
assert_equals('Blog', moduleDefinition('blog')['label'] ?? null, 'module definition returns blog metadata');
assert_equals(null, moduleDefinition('unknown_module'), 'module definition returns null for unknown module');
assert_equals('module_blog', moduleSettingKey('blog'), 'module setting key uses the shared module_ prefix');
assert_equals('module_blog', moduleSettingKey(' blog '), 'module setting key trims accidental whitespace');
assert_true(in_array('/blog/article.php', $modulePublicEntryPoints['blog'] ?? [], true), 'blog article route is declared as a public module entrypoint');
assert_true(in_array('/blog/series.php', $modulePublicEntryPoints['blog'] ?? [], true), 'blog series route is declared as a public module entrypoint');
assert_true(in_array('/board/subscribe.php', $modulePublicEntryPoints['board'] ?? [], true), 'board subscription route is declared as a public module entrypoint');
assert_true(in_array('/podcast/audio.php', $modulePublicEntryPoints['podcast'] ?? [], true), 'podcast audio endpoint is declared as a public module entrypoint');
assert_true(in_array('/subscribe.php', $modulePublicEntryPoints['newsletter'] ?? [], true), 'newsletter subscribe route is declared as a public module entrypoint');
assert_true(in_array('/forms/index.php', $modulePublicEntryPoints['forms'] ?? [], true), 'forms public route is declared even without main navigation');
assert_true(in_array('/reservations/calendar.php', $modulePublicEntryPoints['reservations'] ?? [], true), 'reservation calendar route is declared as a public module entrypoint');
assert_equals([], $modulePublicEntryPoints['statistics'] ?? null, 'statistics has no standalone public entrypoint');
assert_true(in_array('/appmarket/index.php', $modulePublicEntryPoints['appmarket'] ?? [], true), 'Appmarket catalog is declared as a public module entrypoint');
assert_true(in_array('/appmarket/update.php', $modulePublicEntryPoints['appmarket'] ?? [], true), 'Appmarket update API is declared as a public module entrypoint');
assert_true(in_array('/appmarket/update_v2.php', $modulePublicEntryPoints['appmarket'] ?? [], true), 'Appmarket V2 update API is declared as a public module entrypoint');
assert_true(in_array('/appmarket/update_v3.php', $modulePublicEntryPoints['appmarket'] ?? [], true), 'Appmarket V3 update API is declared as a public module entrypoint');
assert_true(in_array('/appmarket/publish.php', $modulePublicEntryPoints['appmarket'] ?? [], true), 'Appmarket publisher API is declared as a guarded public module entrypoint');
assert_true(in_array('/recipes/cookbook.php', $modulePublicEntryPoints['recipes'] ?? [], true), 'recipe cookbook is declared as a public module entrypoint');
assert_true(in_array('/recipes/shopping.php', $modulePublicEntryPoints['recipes'] ?? [], true), 'recipe shopping list is declared as a public module entrypoint');
assert_equals('blog', $modulePublicPathMap['/blog/page.php'] ?? null, 'blog static page public path maps to blog module');
assert_equals('board', $modulePublicPathMap['/board/subscribe.php'] ?? null, 'board subscribe public path maps to board module');
assert_equals('newsletter', $modulePublicPathMap['/subscribe.php'] ?? null, 'newsletter subscribe public path maps to newsletter module');
assert_equals('appmarket', $modulePublicPathMap['/appmarket/download.php'] ?? null, 'Appmarket download path maps to Appmarket module');

test_section('module admin entrypoints');

$moduleAdminEntryPoints = moduleAdminEntryPoints();
$moduleAdminPathMap = moduleAdminPathModuleMap();
assert_true(in_array('/admin/blogs.php', $moduleAdminEntryPoints['blog'] ?? [], true), 'blog overview is declared as an admin module entrypoint');
assert_true(in_array('/admin/blog_series.php', $moduleAdminEntryPoints['blog'] ?? [], true), 'blog series admin is declared as an admin module entrypoint');
assert_true(in_array('/admin/res_resources.php', $moduleAdminEntryPoints['reservations'] ?? [], true), 'reservation resources are declared as admin module entrypoints');
assert_true(in_array('/admin/appmarket.php', $moduleAdminEntryPoints['appmarket'] ?? [], true), 'Appmarket overview is declared as an admin module entrypoint');
assert_true(in_array('/admin/recipe_content.php', $moduleAdminEntryPoints['recipes'] ?? [], true), 'recipe content editor is declared as an admin module entrypoint');
assert_true(in_array('/admin/recipe_history.php', $moduleAdminEntryPoints['recipes'] ?? [], true), 'recipe structure history is declared as an admin module entrypoint');
assert_equals('blog', $moduleAdminPathMap['/admin/blogs.php'] ?? null, 'blog admin path maps to blog module');
assert_equals('statistics', $moduleAdminPathMap['/admin/statistics.php'] ?? null, 'statistics admin path maps to statistics module');
assert_equals('/admin/blog.php', modulePrimaryAdminPath('blog'), 'blog primary admin path comes from first manifest admin path');
assert_equals('/admin/statistics.php', modulePrimaryAdminPath('statistics'), 'statistics primary admin path comes from module manifest');
assert_equals('', modulePrimaryAdminPath('unknown_module'), 'unknown module has no primary admin path');
assert_equals('blog_manage_own', moduleAdminCapability('blog'), 'blog admin capability comes from module manifest');
assert_equals('bookings_manage', moduleAdminCapability('reservations'), 'reservation admin capability comes from module manifest');
assert_equals('appmarket_manage', moduleAdminCapability('appmarket'), 'Appmarket admin capability comes from module manifest');
assert_equals('admin_access', moduleAdminCapability('unknown_module'), 'unknown module admin capability falls back safely');

test_section('public and admin search input');
assert_equals('Žů', siteSearchInput(" \tŽů\u{00a0}")['query'], 'trim surrounding whitespace including NBSP');
foreach (['', " \n ", 'ž', ['text'], "\xFF", str_repeat('ž', 201)] as $invalidSearch) {
    assert_true(siteSearchInput($invalidSearch)['error'] !== '', 'invalid public search has actionable error');
}
assert_equals('', siteSearchInput('žů')['error'], 'two Czech characters accepted');
assert_equals('', siteSearchInput(str_repeat('ž', 200))['error'], 'maximum query accepted');
assert_equals('', siteSearchInput('', true)['error'], 'empty admin query displays recommendations');
assert_equals('', siteSearchInput('a', true)['error'], 'one-letter admin query still searches the registry');
assert_true(siteSearchInput(['q'], true)['error'] !== '', 'malformed admin query does not request suggestions');
assert_equals('%10!%!!a!_b\\c%', siteSearchLikePattern('10%!a_b\\c'), 'LIKE escapes special input, not backslashes');
(static function (): void {
    $q = 'galerie';
    $searchError = '';
    $results = [];
    foreach ([true, false] as $searchPartial) {
        ob_start();
        require dirname(__DIR__) . '/themes/default/views/search.php';
        $html = (string)ob_get_clean();
        assert_equals($searchPartial, str_contains($html, 'nepodařilo prohledat'), 'incomplete search is announced');
        assert_equals(!$searchPartial, str_contains($html, 'Žádné výsledky'), 'only completed searches can report no matches');
    }
})();

test_section('admin command helpers');

$commandArticleItem = adminCommandItem(
    'screen',
    'blog.articles',
    'Články blogu',
    'Správa článků, konceptů a publikace.',
    '/admin/blog.php',
    'blog',
    ''
);
$commandMediaItem = adminCommandItem(
    'screen',
    'media',
    'Knihovna médií',
    'Nahrávání a správa obrázků.',
    '/admin/media.php',
    '',
    ''
);
assert_true(adminCommandItemMatches($commandArticleItem, 'clanky publikace'), 'command search normalizes diacritics and multiple tokens');
assert_false(adminCommandItemMatches($commandArticleItem, 'rezervace'), 'command search rejects unrelated token');
assert_equals([$commandMediaItem], adminCommandFilterItems([$commandArticleItem, $commandMediaItem], 'knihovna', 5), 'command filter returns matching item');
assert_equals([$commandArticleItem], adminCommandFilterItems([$commandArticleItem, $commandMediaItem], '', 1), 'command filter respects limit');
assert_equals([$commandArticleItem, $commandMediaItem], adminCommandDedupeItems([$commandArticleItem, $commandArticleItem, $commandMediaItem]), 'command dedupe keeps first item per type/key');

test_section('module content reference types');

$contentReferenceTypes = moduleContentReferenceTypeLabels();
$contentReferenceTypeMap = contentReferenceTypeModuleMap();
assert_equals('Články blogu', $contentReferenceTypes['blog']['blog'] ?? null, 'blog picker label comes from manifest');
assert_equals('blog', $contentReferenceTypeMap['blog'] ?? null, 'blog picker type maps to blog module');
assert_equals('events', $contentReferenceTypeMap['event'] ?? null, 'event picker type maps to events module');
assert_equals('downloads', $contentReferenceTypeMap['download'] ?? null, 'download picker type maps to downloads module');
assert_equals('forms', $contentReferenceTypeMap['forms'] ?? null, 'forms picker type maps to forms module');
assert_equals('recipes', $contentReferenceTypeMap['recipe'] ?? null, 'recipe picker type maps to recipes module');
assert_false(isset($contentReferenceTypes['statistics']), 'statistics module has no content picker source');

test_section('module search result types');

$searchResultTypes = moduleSearchResultTypeLabels();
$searchResultTypeMap = searchResultTypeModuleMap();
assert_equals('Článek', $searchResultTypes['blog']['blog'] ?? null, 'blog search label comes from manifest');
assert_equals('blog', $searchResultTypeMap['blog'] ?? null, 'blog search result type maps to blog module');
assert_equals('gallery', $searchResultTypeMap['gallery_album'] ?? null, 'gallery album search result type maps to gallery module');
assert_equals('podcast', $searchResultTypeMap['podcast_episode'] ?? null, 'podcast episode search result type maps to podcast module');
assert_equals('reservations', $searchResultTypeMap['reservation_resource'] ?? null, 'reservation resource search result type maps to reservations module');
assert_equals('appmarket', $searchResultTypeMap['appmarket_app'] ?? null, 'Appmarket search result type maps to Appmarket module');
assert_equals('recipes', $searchResultTypeMap['recipe'] ?? null, 'recipe search result type maps to recipes module');
assert_false(isset($searchResultTypes['statistics']), 'statistics module has no public search result type');

test_section('module sitemap sections');

$sitemapSections = moduleSitemapSections();
$sitemapSectionMap = sitemapSectionModuleMap();
assert_equals('Blogy a články', $sitemapSections['blog']['blog'] ?? null, 'blog sitemap section label comes from manifest');
assert_equals('Kategorie blogu', $sitemapSections['blog']['blog_categories'] ?? null, 'blog category sitemap section label comes from manifest');
assert_equals('Štítky blogu', $sitemapSections['blog']['blog_tags'] ?? null, 'blog tag sitemap section label comes from manifest');
assert_equals('Měsíční archivy blogu', $sitemapSections['blog']['blog_archives'] ?? null, 'blog archive sitemap section label comes from manifest');
assert_equals('blog', $sitemapSectionMap['blog'] ?? null, 'blog sitemap section maps to blog module');
assert_equals('blog', $sitemapSectionMap['blog_categories'] ?? null, 'blog category sitemap section maps to blog module');
assert_equals('blog', $sitemapSectionMap['blog_tags'] ?? null, 'blog tag sitemap section maps to blog module');
assert_equals('blog', $sitemapSectionMap['blog_archives'] ?? null, 'blog archive sitemap section maps to blog module');
assert_equals('board', $sitemapSectionMap['board_categories'] ?? null, 'board category sitemap section maps to board module');
assert_equals('gallery', $sitemapSectionMap['gallery_photos'] ?? null, 'gallery photos sitemap section maps to gallery module');
assert_equals('podcast', $sitemapSectionMap['podcast_episodes'] ?? null, 'podcast episodes sitemap section maps to podcast module');
assert_equals('forms', $sitemapSectionMap['forms'] ?? null, 'forms sitemap section maps to forms module');
assert_equals('appmarket', $sitemapSectionMap['appmarket_apps'] ?? null, 'Appmarket application sitemap section maps to Appmarket module');
assert_equals('appmarket', $sitemapSectionMap['appmarket_releases'] ?? null, 'Appmarket release sitemap section maps to Appmarket module');
assert_equals('recipes', $sitemapSectionMap['recipe_categories'] ?? null, 'recipe category sitemap section maps to recipes module');
assert_false(isset($sitemapSections['statistics']), 'statistics module has no sitemap section');

test_section('module stats page types');

$statsPageTypes = moduleStatsPageTypes();
$statsPageTypeMap = moduleStatsPageTypeMap();
assert_equals(['article'], $statsPageTypes['blog'] ?? null, 'blog stats page type comes from manifest');
assert_equals('blog', $statsPageTypeMap['article'] ?? null, 'article stats page type maps to blog module');
assert_equals('gallery', $statsPageTypeMap['gallery_photo'] ?? null, 'gallery photo stats page type maps to gallery module');
assert_equals('podcast', $statsPageTypeMap['podcast_episode'] ?? null, 'podcast episode stats page type maps to podcast module');
assert_equals('food', $statsPageTypeMap['food_card'] ?? null, 'food card stats page type maps to food module');
assert_equals('forms', $statsPageTypeMap['form'] ?? null, 'form stats page type maps to forms module');
assert_equals('appmarket', $statsPageTypeMap['appmarket_app'] ?? null, 'Appmarket application stats type maps to Appmarket module');
assert_equals('appmarket', $statsPageTypeMap['appmarket_release'] ?? null, 'Appmarket release stats type maps to Appmarket module');
assert_equals('recipes', $statsPageTypeMap['recipe'] ?? null, 'recipe stats type maps to recipes module');
assert_false(isset($statsPageTypes['statistics']), 'statistics module has no measured public content type');

test_section('module database tables');

$moduleDatabaseTables = moduleDatabaseTables();
$moduleDatabaseTableMap = moduleDatabaseTableModuleMap();
assert_true(in_array('cms_articles', $moduleDatabaseTables['blog'] ?? [], true), 'blog database tables come from manifest');
assert_true(in_array('cms_board_publication_events', $moduleDatabaseTables['board'] ?? [], true), 'board supporting table comes from manifest');
assert_true(in_array('cms_res_booking_events', $moduleDatabaseTables['reservations'] ?? [], true), 'reservation history table comes from manifest');
assert_true(in_array('cms_appmarket_publish_tokens', $moduleDatabaseTables['appmarket'] ?? [], true), 'Appmarket token table comes from manifest');
assert_true(in_array('cms_recipe_steps', $moduleDatabaseTables['recipes'] ?? [], true), 'recipe supporting tables come from manifest');
assert_true(in_array('cms_recipe_structure_snapshots', $moduleDatabaseTables['recipes'] ?? [], true), 'recipe structure snapshots come from manifest');
assert_equals('blog', $moduleDatabaseTableMap['cms_blog_series'] ?? null, 'blog series table maps to blog module');
assert_equals('food', $moduleDatabaseTableMap['cms_food_order_items'] ?? null, 'food order item table maps to food module');
assert_equals('statistics', $moduleDatabaseTableMap['cms_stats_content_daily'] ?? null, 'content statistics table maps to statistics module');
assert_equals('appmarket', $moduleDatabaseTableMap['cms_appmarket_releases'] ?? null, 'Appmarket release table maps to Appmarket module');
assert_equals('recipes', $moduleDatabaseTableMap['cms_recipe_ingredients'] ?? null, 'recipe ingredient table maps to recipes module');
assert_false(isset($moduleDatabaseTableMap['cms_users']), 'shared core user table has no module owner');

test_section('Appmarket helpers');

assert_equals('cz.vlcekapps.minirec', appmarketNormalizePackageId(' cz.vlcekapps.minirec '), 'Appmarket accepts a valid Android package ID');
assert_equals('', appmarketNormalizePackageId('minirec'), 'Appmarket rejects package IDs without a namespace');
assert_equals('', appmarketNormalizePackageId('cz.vlcek-apps.minirec'), 'Appmarket rejects invalid package ID characters');
assert_equals('', appmarketNormalizePackageId('cz.' . str_repeat('a', 253)), 'Appmarket rejects oversized package IDs');
assert_equals('1.2.3', appmarketNormalizeVersionName(' 1.2.3 '), 'Appmarket trims a valid version name');
assert_equals('', appmarketNormalizeVersionName("1.2\n3"), 'Appmarket rejects control characters in version names');
assert_equals(42, appmarketNormalizeVersionCode('42'), 'Appmarket accepts a positive version code');
assert_equals(null, appmarketNormalizeVersionCode('0'), 'Appmarket rejects a zero version code');
assert_equals(35, appmarketNormalizeSdkLevel('35'), 'Appmarket accepts an Android SDK level');
assert_equals(null, appmarketNormalizeSdkLevel('invalid'), 'Appmarket rejects an invalid SDK level');
assert_equals('critical', appmarketNormalizeUpdatePriority('critical'), 'Appmarket accepts a critical update priority');
assert_equals('normal', appmarketNormalizeUpdatePriority('unknown'), 'Appmarket falls back to normal update priority');
assert_equals('beta', appmarketNormalizeReleaseChannel(' BETA '), 'Appmarket normalizes the beta release channel');
assert_equals('stable', appmarketNormalizeReleaseChannel('unknown'), 'Appmarket falls back to the stable channel');
assert_equals(0, appmarketNormalizeRolloutPercentage('0'), 'Appmarket allows a paused rollout');
assert_equals(100, appmarketNormalizeRolloutPercentage('100'), 'Appmarket allows a complete rollout');
assert_equals(null, appmarketNormalizeRolloutPercentage('101'), 'Appmarket rejects rollout above one hundred percent');
assert_equals(24, appmarketNormalizeRolloutBucket('24'), 'Appmarket accepts an anonymous rollout bucket');
assert_equals(null, appmarketNormalizeRolloutBucket('100'), 'Appmarket rejects an out-of-range rollout bucket');
assert_equals(
    ['arm64-v8a', 'x86_64'],
    appmarketNormalizeSupportedAbis(['x86_64', 'arm64-v8a', 'x86_64', 'unknown']),
    'Appmarket normalizes and deduplicates supported Android ABIs'
);
assert_true(
    appmarketSupportedAbiListValid(['arm64-v8a', 'x86_64']),
    'Appmarket accepts a signed list containing only supported Android ABIs'
);
assert_true(
    appmarketSupportedAbiListValid([]),
    'Appmarket accepts an empty signed ABI list for a universal APK'
);
assert_false(
    appmarketSupportedAbiListValid(['arm64-v8a', 'unknown']),
    'Appmarket rejects an unknown ABI instead of broadening compatibility'
);
assert_false(
    appmarketSupportedAbiListValid(['abi' => 'arm64-v8a']),
    'Appmarket rejects an object-shaped ABI manifest value'
);
assert_equals(
    'ARM 64-bit (arm64-v8a)',
    appmarketSupportedAbiLabel('arm64-v8a'),
    'Appmarket exposes a readable ABI label together with its technical identifier'
);
$validAppmarketPolicy = appmarketNormalizeReleasePolicy('important', '210', 210, 'beta', '25');
assert_equals([], $validAppmarketPolicy['errors'], 'Appmarket accepts a valid update policy');
assert_equals(210, $validAppmarketPolicy['required_below_version_code'], 'Appmarket keeps a valid mandatory-update boundary');
assert_equals('beta', $validAppmarketPolicy['channel'], 'Appmarket keeps a valid beta channel');
assert_equals(25, $validAppmarketPolicy['rollout_percentage'], 'Appmarket keeps a valid staged rollout');
$invalidAppmarketPolicy = appmarketNormalizeReleasePolicy('unknown', '211', 210);
assert_equals(2, count($invalidAppmarketPolicy['errors']), 'Appmarket rejects an unknown priority and an excessive mandatory-update boundary');
assert_true($invalidAppmarketPolicy['priority_error'] !== '', 'Appmarket associates an invalid priority with its field');
assert_true($invalidAppmarketPolicy['required_below_error'] !== '', 'Appmarket associates an invalid mandatory-update boundary with its field');
$invalidAppmarketDistribution = appmarketNormalizeReleasePolicy('normal', '', 210, 'preview', '101');
assert_equals(2, count($invalidAppmarketDistribution['errors']), 'Appmarket rejects an unknown channel and invalid rollout');
assert_true($invalidAppmarketDistribution['channel_error'] !== '', 'Appmarket associates an invalid channel with its field');
assert_true($invalidAppmarketDistribution['rollout_error'] !== '', 'Appmarket associates an invalid rollout with its field');
$appmarketHash = str_repeat('a1', 32);
assert_equals($appmarketHash, appmarketNormalizeSha256(strtoupper($appmarketHash)), 'Appmarket normalizes SHA-256 to lowercase');
assert_equals('', appmarketNormalizeSha256('abc'), 'Appmarket rejects incomplete SHA-256 values');
assert_equals($appmarketHash . '.apk', appmarketApkStorageName($appmarketHash), 'Appmarket derives a safe content-addressed APK filename');
assert_equals('', appmarketPrivateApkPath('../outside.apk'), 'Appmarket rejects a traversing private APK storage name');

assert_equals(
    ['windows', 'linux', 'macos', 'android', 'cross_platform', 'other'],
    array_keys(appmarketPlatformDefinitions()),
    'Appmarket exposes every supported software platform'
);
foreach (array_keys(appmarketPlatformDefinitions()) as $softwarePlatform) {
    assert_equals($softwarePlatform, appmarketNormalizePlatform(' ' . strtoupper($softwarePlatform) . ' '), 'Appmarket normalizes platform ' . $softwarePlatform);
}
foreach (['', 'ios', 'windows/linux', "linux\nandroid"] as $invalidPlatform) {
    assert_equals('', appmarketNormalizePlatform($invalidPlatform), 'Appmarket rejects an unsupported platform');
}
foreach (['zip', 'exe', 'msi', 'dmg', 'deb', 'rpm', 'appimage', 'apk', 'tar.gz', 'tar.xz', 'tar.bz2', 'tar.zst'] as $softwareExtension) {
    assert_equals($softwareExtension, appmarketSoftwareExtension('Software.2026.' . strtoupper($softwareExtension)), 'Appmarket allows software extension ' . $softwareExtension);
}
foreach (['archive.gz', 'archive.tar.gz.php', 'setup.exe.html', 'setup.exe.', 'setup.exe ', 'file.php', 'file.phtml', 'file.svg', 'file.js', 'file', '../file.zip', 'dir/file.exe', 'dir\\file.zip', "file\0.zip", "file\r\n.zip", "file\x7f.zip"] as $invalidSoftwareName) {
    assert_equals('', appmarketSoftwareExtension($invalidSoftwareName), 'Appmarket rejects unsafe or unsupported software filename ' . json_encode($invalidSoftwareName));
}
assert_equals($appmarketHash . '.bin', appmarketSoftwareStorageName(strtoupper($appmarketHash)), 'Appmarket stores every format under an immutable SHA-256 bin name');
assert_equals('', appmarketSoftwareStorageName('bad-hash'), 'Appmarket rejects invalid software content hashes');
$softwareUploadShape = ['name' => 'software.zip', 'tmp_name' => __FILE__, 'error' => UPLOAD_ERR_OK, 'size' => 1];
$malformedSoftwareUploads = [
    'missing metadata' => [],
    'array filename' => array_replace($softwareUploadShape, ['name' => []]),
    'array temporary path' => array_replace($softwareUploadShape, ['tmp_name' => []]),
    'array upload error' => array_replace($softwareUploadShape, ['error' => []]),
    'array file size' => array_replace($softwareUploadShape, ['size' => []]),
    'numeric filename' => array_replace($softwareUploadShape, ['name' => 42]),
    'null temporary path' => array_replace($softwareUploadShape, ['tmp_name' => null]),
    'string upload error' => array_replace($softwareUploadShape, ['error' => '0']),
    'string file size' => array_replace($softwareUploadShape, ['size' => '1']),
];
$softwareUploadWarnings = [];
set_error_handler(static function (int $severity, string $message) use (&$softwareUploadWarnings): bool {
    $softwareUploadWarnings[] = $severity . ': ' . $message;
    return true;
});
try {
    foreach ($malformedSoftwareUploads as $malformedCase => $malformedSoftwareUpload) {
        $softwareUploadWarnings = [];
        try {
            $malformedSoftwareResult = appmarketStoreSoftwareUpload($malformedSoftwareUpload);
            assert_false($malformedSoftwareResult['ok'], 'Appmarket rejects malformed upload metadata: ' . $malformedCase);
            assert_equals([], $malformedSoftwareResult['file'], 'Appmarket malformed upload returns no stored artifact: ' . $malformedCase);
            assert_true($malformedSoftwareResult['error'] !== '', 'Appmarket malformed upload returns a validation error: ' . $malformedCase);
        } catch (Throwable $e) {
            assert_true(false, 'Appmarket malformed upload must not throw: ' . $malformedCase . ' (' . get_class($e) . ')');
        }
        assert_equals([], $softwareUploadWarnings, 'Appmarket malformed upload emits no PHP warnings: ' . $malformedCase);
    }
} finally {
    restore_error_handler();
}
assert_equals(koraStoragePath('appmarket/software/' . $appmarketHash . '.bin'), appmarketSoftwarePath($appmarketHash . '.bin'), 'Appmarket resolves software inside private storage');
foreach (['../' . $appmarketHash . '.bin', '..\\' . $appmarketHash . '.bin', '/tmp/' . $appmarketHash . '.bin', 'C:\\tmp\\' . $appmarketHash . '.bin', $appmarketHash . '.exe', strtoupper($appmarketHash) . '.bin', $appmarketHash . ".bin\n", $appmarketHash . ".bin\0", $appmarketHash . '.bin:payload'] as $invalidSoftwarePath) {
    assert_equals('', appmarketSoftwarePath($invalidSoftwarePath), 'Appmarket rejects noncanonical or traversing software paths');
}
$manualSoftwareRelease = [
    'id' => '42', 'version_code' => '7', 'version_name' => ' 2026.09 ',
    'metadata_source' => 'manual', 'platform' => ' LINUX ',
    'system_requirements' => '  Linux x86_64, 4 GB RAM  ', 'release_notes' => 'New release',
    'file_storage_name' => $appmarketHash . '.bin', 'file_original_name' => 'software.tar.gz',
    'file_extension' => 'tar.gz', 'file_size' => '2048', 'file_sha256' => strtoupper($appmarketHash),
    'apk_storage_name' => str_repeat('b', 64) . '.apk', 'apk_original_name' => 'legacy.apk',
    'apk_size' => '512', 'apk_sha256' => str_repeat('b', 64),
    'status' => 'published', 'release_channel' => 'stable', 'updated_at' => '2026-09-05 12:00:00',
];
$hydratedSoftwareRelease = appmarketHydrateReleasePresentation($manualSoftwareRelease);
assert_equals('2026.09', $hydratedSoftwareRelease['version_name'], 'Appmarket hydrates a generic version name');
assert_equals('linux', $hydratedSoftwareRelease['platform'], 'Appmarket hydrates a generic platform');
assert_equals('Linux', $hydratedSoftwareRelease['platform_label'], 'Appmarket provides a readable platform label');
assert_equals('Linux x86_64, 4 GB RAM', $hydratedSoftwareRelease['system_requirements'], 'Appmarket trims system requirements');
assert_equals(2048, $hydratedSoftwareRelease['file_size'], 'Appmarket uses software size rather than legacy APK size');
assert_equals($appmarketHash, $hydratedSoftwareRelease['file_sha256'], 'Appmarket uses normalized software SHA-256 rather than legacy APK hash');
assert_equals('software.tar.gz', $hydratedSoftwareRelease['file_original_name'], 'Appmarket retains the generic original filename');
assert_equals('tar.gz', $hydratedSoftwareRelease['file_extension'], 'Appmarket preserves compound extensions when hydrating');
assert_equals(appmarketSoftwarePath($appmarketHash . '.bin'), appmarketReleaseFilePath($manualSoftwareRelease), 'Appmarket manual download never falls back to a legacy APK');
assert_equals('', appmarketReleaseFilePath(array_replace($manualSoftwareRelease, ['file_storage_name' => '../bad.bin'])), 'Appmarket rejects an invalid manual path even with a valid legacy APK path');
assert_equals('software-2026.09.tar.gz', appmarketReleaseDownloadName(['slug' => 'software'], $hydratedSoftwareRelease), 'Appmarket download name preserves tar.gz');
assert_equals('software-2026.09.bin', appmarketReleaseDownloadName(['slug' => 'software'], array_replace($hydratedSoftwareRelease, ['file_extension' => 'php'])), 'Appmarket download name cannot acquire a non-whitelisted extension');
foreach (['apk', 'publisher_attestation'] as $legacyMetadataSource) {
    $legacySoftwareRelease = array_replace($manualSoftwareRelease, ['metadata_source' => $legacyMetadataSource, 'platform' => 'android']);
    $legacySoftwarePresentation = appmarketHydrateReleasePresentation($legacySoftwareRelease);
    assert_equals(512, $legacySoftwarePresentation['file_size'], 'Appmarket legacy hydration retains APK size');
    assert_equals(str_repeat('b', 64), $legacySoftwarePresentation['file_sha256'], 'Appmarket legacy hydration retains APK hash');
    assert_equals('legacy.apk', $legacySoftwarePresentation['file_original_name'], 'Appmarket legacy hydration retains APK filename');
    assert_equals('apk', $legacySoftwarePresentation['file_extension'], 'Appmarket legacy hydration remains an APK');
    assert_equals(appmarketPrivateApkPath(str_repeat('b', 64) . '.apk'), appmarketReleaseFilePath($legacySoftwareRelease), 'Appmarket legacy download still resolves private APK storage');
}
assert_equals('', appmarketHydrateAppPresentation(['package_id' => null])['package_id'], 'Appmarket presentation supports apps without an Android package ID');
$softwareRevision = appmarketCatalogRevision($manualSoftwareRelease);
assert_true(preg_match('/\A[a-f0-9]{64}\z/', $softwareRevision) === 1, 'Appmarket edit revision is a SHA-256 token');
assert_equals($softwareRevision, appmarketCatalogRevision(array_reverse($manualSoftwareRelease, true)), 'Appmarket edit revision is independent of input key ordering');
assert_equals($softwareRevision, appmarketCatalogRevision(array_replace($manualSoftwareRelease, ['id' => 42, 'file_size' => 2048])), 'Appmarket edit revision is stable across PDO scalar types');
assert_equals($softwareRevision, appmarketCatalogRevision(array_replace($manualSoftwareRelease, ['download_count' => 99])), 'Appmarket edit revision ignores download counters');
assert_equals($softwareRevision, appmarketCatalogRevision(array_replace($manualSoftwareRelease, ['updated_at' => '2026-09-06 12:00:00', 'download_count' => 100])), 'Appmarket downloads may update the timestamp without invalidating an open editor');
foreach (['id', 'version_name', 'platform', 'system_requirements', 'release_notes', 'file_storage_name', 'file_original_name', 'file_size', 'file_sha256', 'file_extension', 'status', 'release_channel'] as $revisionField) {
    assert_false(hash_equals($softwareRevision, appmarketCatalogRevision(array_replace($manualSoftwareRelease, [$revisionField => 'changed']))), 'Appmarket revision detects a concurrent change to ' . $revisionField);
}
foreach (['r', 'candidate', ''] as $visibilityAlias) {
    $visibilityPrefix = $visibilityAlias !== '' ? $visibilityAlias . '.' : '';
    $publicSoftwareSql = appmarketReleasePublicVisibilitySql($visibilityAlias);
    $legacyArtifactSql = appmarketLegacyArtifactVisibilitySql($visibilityAlias);
    $legacyUpdateSql = appmarketReleaseLegacyUpdateVisibilitySql($visibilityAlias);
    assert_contains($visibilityPrefix . "metadata_source = 'manual'", $publicSoftwareSql, 'Appmarket catalog visibility includes manual software');
    assert_contains($visibilityPrefix . "file_storage_name <> ''", $publicSoftwareSql, 'Appmarket catalog visibility requires a software artifact');
    assert_contains($visibilityPrefix . "metadata_source IN ('apk','publisher_attestation')", $legacyArtifactSql, 'Appmarket Android API uses an explicit trusted metadata-source allowlist');
    assert_false(str_contains($legacyArtifactSql, "'manual'"), 'Appmarket manual metadata is not Android API evidence');
    assert_contains('appmarket_certificate.is_active = 1', $legacyArtifactSql, 'Appmarket legacy visibility still requires active certificates');
    assert_contains('appmarket_certificate.app_id = ' . $visibilityPrefix . 'app_id', $legacyArtifactSql, 'Appmarket legacy visibility still scopes certificates to the app');
    assert_contains(' AND ' . $legacyArtifactSql, $legacyUpdateSql, 'Appmarket V1/V2 require legacy artifact evidence outside the public catalog OR');
    assert_contains($visibilityPrefix . "release_channel = 'stable'", $legacyUpdateSql, 'Appmarket V1/V2 retain stable-channel filtering');
    assert_contains($visibilityPrefix . 'rollout_percentage = 100', $legacyUpdateSql, 'Appmarket V1/V2 retain complete-rollout filtering');
}
assert_true(appmarketReleaseVersionIsNewer(2, 1), 'Appmarket accepts a greater version code');
assert_false(appmarketReleaseVersionIsNewer(1, 1), 'Appmarket rejects a duplicate version code');
assert_equals([], appmarketNormalizeTokenScopes('unknown'), 'Appmarket rejects unknown publisher token scopes');
assert_equals(
    ['release:create'],
    appmarketNormalizeTokenScopes('release:create,release:create'),
    'Appmarket accepts and deduplicates the supported publisher scope'
);
assert_equals(
    "První řádek\nDruhý řádek",
    appmarketNormalizeReleaseNotes(" \r\nPrvní řádek\r\nDruhý řádek\r\n "),
    'Appmarket canonicalizes release-note line endings before signing'
);
assert_equals(
    hash('sha256', "První řádek\nDruhý řádek"),
    appmarketReleaseNotesSha256("První řádek\r\nDruhý řádek\r\n"),
    'Appmarket binds publisher attestations to canonical release notes'
);
assert_true(
    appmarketAttestationIssuedAtValid(gmdate('Y-m-d\TH:i:s\Z')),
    'Appmarket accepts a fresh publisher attestation timestamp'
);
assert_false(
    appmarketAttestationIssuedAtValid(
        gmdate('Y-m-d\TH:i:s\Z', time() - appmarketAttestationMaxAgeSeconds() - 60)
    ),
    'Appmarket rejects an expired publisher attestation timestamp'
);
assert_true(appmarketAttestationOpenSslAvailable(), 'Appmarket publisher attestation requires PHP OpenSSL');
$appmarketUnitOpenSslConfig = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR
    . 'extras' . DIRECTORY_SEPARATOR . 'ssl' . DIRECTORY_SEPARATOR . 'openssl.cnf';
$appmarketPublisherKeyOptions = [
    'private_key_bits' => 3072,
    'private_key_type' => OPENSSL_KEYTYPE_RSA,
];
if (is_file($appmarketUnitOpenSslConfig)) {
    $appmarketPublisherKeyOptions['config'] = $appmarketUnitOpenSslConfig;
}
$appmarketPublisherKey = openssl_pkey_new($appmarketPublisherKeyOptions);
assert_true($appmarketPublisherKey !== false, 'Appmarket test can generate an RSA publisher key');
if ($appmarketPublisherKey !== false) {
    $appmarketPublisherKeyDetails = openssl_pkey_get_details($appmarketPublisherKey);
    assert_true(is_array($appmarketPublisherKeyDetails), 'Appmarket reads publisher public-key details');
    if (is_array($appmarketPublisherKeyDetails)) {
        $appmarketPublisherPublicKey = appmarketNormalizeAttestationPublicKey(
            is_string($appmarketPublisherKeyDetails['key'] ?? null)
                ? $appmarketPublisherKeyDetails['key']
                : ''
        );
        $appmarketPublisherFingerprint = appmarketAttestationKeyFingerprint($appmarketPublisherPublicKey);
        assert_true(
            preg_match('/\A[a-f0-9]{64}\z/', $appmarketPublisherFingerprint) === 1,
            'Appmarket derives a stable SHA-256 fingerprint from an RSA publisher key'
        );
        $appmarketSignedManifest = '{"schema_version":2}';
        $appmarketPublisherSignature = '';
        $appmarketPublisherSigned = openssl_sign(
            appmarketAttestationMessage($appmarketSignedManifest),
            $appmarketPublisherSignature,
            $appmarketPublisherKey,
            OPENSSL_ALGO_SHA256
        );
        assert_true($appmarketPublisherSigned, 'Appmarket test signs the exact publisher manifest');
        assert_equals(
            1,
            openssl_verify(
                appmarketAttestationMessage($appmarketSignedManifest),
                $appmarketPublisherSignature,
                $appmarketPublisherPublicKey,
                OPENSSL_ALGO_SHA256
            ),
            'Appmarket verifies an unchanged publisher manifest'
        );
        assert_equals(
            0,
            openssl_verify(
                appmarketAttestationMessage($appmarketSignedManifest . ' '),
                $appmarketPublisherSignature,
                $appmarketPublisherPublicKey,
                OPENSSL_ALGO_SHA256
            ),
            'Appmarket rejects any publisher manifest byte change'
        );
    }
}
assert_true(
    appmarketReleaseNotesValid(str_repeat('a', appmarketReleaseNotesMaxLength())),
    'Appmarket accepts release notes at the configured limit'
);
assert_false(
    appmarketReleaseNotesValid(str_repeat('a', appmarketReleaseNotesMaxLength() + 1)),
    'Appmarket rejects release notes above the configured limit'
);
$appmarketToken = appmarketGeneratePublishToken();
assert_true(str_starts_with($appmarketToken['token'], 'kam_'), 'Appmarket publish token has a recognizable prefix');
assert_equals(substr($appmarketToken['token'], 0, 12), $appmarketToken['prefix'], 'Appmarket stores only a display-safe token prefix');
assert_equals(appmarketHashPublishToken($appmarketToken['token']), $appmarketToken['hash'], 'Appmarket stores a one-way token hash');
$appmarketOriginalServer = $_SERVER;
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $appmarketToken['token'];
unset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
assert_equals(
    $appmarketToken['token'],
    appmarketBearerToken(),
    'Appmarket reads a direct Authorization bearer token'
);
unset($_SERVER['HTTP_AUTHORIZATION']);
$_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = 'Bearer ' . $appmarketToken['token'];
assert_equals(
    $appmarketToken['token'],
    appmarketBearerToken(),
    'Appmarket reads an Apache/FastCGI forwarded bearer token'
);
$_SERVER = $appmarketOriginalServer;
assert_equals('/aplikace/moje-aplikace', appmarketAppPath('Moje aplikace'), 'Appmarket app path uses a canonical slug');
assert_equals('/aplikace/moje-aplikace/verze/42', appmarketReleasePath('Moje aplikace', 42), 'Appmarket release path includes versionCode');
assert_equals('/aplikace/moje-aplikace/stahnout/42', appmarketDownloadPath('Moje aplikace', 42), 'Appmarket download path includes versionCode');
assert_equals('/api/appmarket/v2/update', appmarketUpdateApiV2Path(), 'Appmarket exposes the stable V2 update API path');
assert_equals('/api/appmarket/v3/update', appmarketUpdateApiV3Path(), 'Appmarket exposes the V3 update API path');
assert_equals('https://example.cz/aplikace', appmarketNormalizeHttpUrl(' https://example.cz/aplikace '), 'Appmarket accepts an HTTPS project URL');
assert_equals('', appmarketNormalizeHttpUrl('//example.cz/aplikace'), 'Appmarket rejects protocol-relative URLs');
assert_equals('', appmarketNormalizeHttpUrl('javascript:alert(1)'), 'Appmarket rejects non-HTTP URLs');
$appmarketMetadata = appmarketNormalizeReleaseMetadata([
    'package_id' => 'cz.vlcekapps.minirec',
    'version_name' => '2.0.0',
    'version_code' => 200,
    'min_sdk' => 26,
    'target_sdk' => 35,
    'certificate_sha256' => $appmarketHash,
    'debuggable' => false,
    'build_type' => 'release',
    'permissions' => ['android.permission.INTERNET', 'android.permission.INTERNET'],
    'supported_abis' => ['arm64-v8a', 'arm64-v8a'],
    'apk_sha256' => $appmarketHash,
]);
assert_equals(200, $appmarketMetadata['version_code'], 'Appmarket normalizes release versionCode metadata');
assert_equals(['android.permission.INTERNET'], $appmarketMetadata['permissions'], 'Appmarket deduplicates release permissions');
assert_equals(['arm64-v8a'], $appmarketMetadata['supported_abis'], 'Appmarket stores ABI compatibility from trusted metadata');
assert_true($appmarketMetadata['supported_abis_known'], 'Appmarket distinguishes known ABI metadata from legacy releases');
assert_false($appmarketMetadata['debuggable'], 'Appmarket keeps a production release non-debuggable');
$manyAppmarketPermissions = [];
for ($permissionIndex = 0; $permissionIndex < appmarketMaxPermissions() + 20; $permissionIndex++) {
    $manyAppmarketPermissions[] = 'cz.koracms.permission.P' . $permissionIndex;
}
$limitedAppmarketMetadata = appmarketNormalizeReleaseMetadata(['permissions' => $manyAppmarketPermissions]);
assert_equals(
    appmarketMaxPermissions(),
    count($limitedAppmarketMetadata['permissions']),
    'Appmarket caps normalized permission metadata'
);
$appmarketDebugMetadata = appmarketNormalizeReleaseMetadata([
    'package_id' => 'cz.vlcekapps.minirec',
    'version_name' => '2.0.0-debug',
    'version_code' => 201,
    'certificate_sha256' => $appmarketHash,
    'debuggable' => true,
    'build_type' => 'debug',
]);
assert_true($appmarketDebugMetadata['debuggable'], 'Appmarket recognizes debug metadata for later rejection');
$noUpdatePayload = appmarketUpdatePayload(
    ['slug' => 'minirec', 'package_id' => 'cz.vlcekapps.minirec'],
    null,
    200
);
assert_false((bool)$noUpdatePayload['update_available'], 'Appmarket update payload reports no newer release');
$updatePayload = appmarketUpdatePayload(
    ['slug' => 'minirec', 'package_id' => 'cz.vlcekapps.minirec'],
    [
        'version_name' => '2.1.0',
        'version_code' => 210,
        'release_notes' => 'Bezpečnostní opravy.',
        'published_at' => '2026-07-23 10:00:00',
        'min_sdk' => 26,
        'target_sdk' => 35,
        'apk_size' => 1024,
        'apk_sha256' => $appmarketHash,
        'certificate_fingerprint_sha256' => $appmarketHash,
    ],
    200
);
assert_true((bool)$updatePayload['update_available'], 'Appmarket update payload announces a newer release');
assert_equals(210, $updatePayload['latest']['version_code'] ?? null, 'Appmarket update payload exposes the latest versionCode');
$permissionDiff = appmarketPermissionDiff(
    ['permissions_json' => '["android.permission.INTERNET","android.permission.CAMERA"]'],
    ['permissions_json' => '["android.permission.INTERNET","android.permission.RECORD_AUDIO"]']
);
assert_equals(
    ['android.permission.RECORD_AUDIO'],
    $permissionDiff['added'],
    'Appmarket permission diff reports newly declared permissions'
);
assert_equals(
    ['android.permission.CAMERA'],
    $permissionDiff['removed'],
    'Appmarket permission diff reports removed permissions'
);
$appmarketV2Release = [
    'version_name' => '2.1.0',
    'version_code' => 210,
    'release_notes' => 'Důležitá aktualizace.',
    'published_at' => '2026-07-23 10:00:00',
    'min_sdk' => 26,
    'target_sdk' => 35,
    'apk_size' => 1024,
    'apk_sha256' => $appmarketHash,
    'certificate_fingerprint_sha256' => $appmarketHash,
    'update_priority' => 'critical',
    'required_below_version_code' => 205,
    'permissions_json' => '["android.permission.INTERNET","android.permission.RECORD_AUDIO"]',
];
assert_true(
    appmarketReleaseUpdateRequired($appmarketV2Release, 200),
    'Appmarket marks clients below the configured boundary as requiring an update'
);
assert_false(
    appmarketReleaseUpdateRequired($appmarketV2Release, 205),
    'Appmarket does not require an update at the configured boundary'
);
$updatePayloadV2 = appmarketUpdatePayloadV2(
    ['slug' => 'minirec', 'package_id' => 'cz.vlcekapps.minirec'],
    $appmarketV2Release,
    200,
    34,
    ['permissions_json' => '["android.permission.INTERNET"]']
);
assert_equals(2, $updatePayloadV2['schema_version'], 'Appmarket V2 update payload has a stable schema version');
assert_true((bool)$updatePayloadV2['update_required'], 'Appmarket V2 exposes a mandatory update decision');
assert_equals(
    ['android.permission.RECORD_AUDIO'],
    $updatePayloadV2['latest']['permission_changes']['added'] ?? null,
    'Appmarket V2 exposes permission changes against a known installed release'
);
$appmarketV3Release = $appmarketV2Release + [
    'release_channel' => 'beta',
    'rollout_percentage' => 25,
    'supported_abis_json' => '["arm64-v8a"]',
];
assert_true(
    appmarketReleaseChannelEligible($appmarketV3Release, 'beta'),
    'Appmarket beta clients accept beta releases'
);
assert_false(
    appmarketReleaseChannelEligible($appmarketV3Release, 'stable'),
    'Appmarket stable clients reject beta releases'
);
assert_true(
    appmarketReleaseRolloutEligible($appmarketV3Release, 24),
    'Appmarket includes the last anonymous bucket inside a staged rollout'
);
assert_false(
    appmarketReleaseRolloutEligible($appmarketV3Release, 25),
    'Appmarket excludes the first anonymous bucket outside a staged rollout'
);
assert_true(
    appmarketReleaseSupportsAbi($appmarketV3Release, 'arm64-v8a'),
    'Appmarket offers a release to a compatible ABI'
);
assert_false(
    appmarketReleaseSupportsAbi($appmarketV3Release, 'x86_64'),
    'Appmarket withholds a release from an incompatible ABI'
);
assert_false(
    appmarketReleaseSupportsAbi([], 'arm64-v8a'),
    'Appmarket V3 does not guess compatibility for legacy releases without ABI metadata'
);
assert_true(
    appmarketReleaseSupportsAbi(['supported_abis_json' => '[]'], ''),
    'Appmarket treats a known empty ABI list as a universal APK'
);
$updatePayloadV3 = appmarketUpdatePayloadV3(
    ['slug' => 'minirec', 'package_id' => 'cz.vlcekapps.minirec'],
    $appmarketV3Release,
    200,
    34,
    'beta',
    'arm64-v8a',
    24,
    ['permissions_json' => '["android.permission.INTERNET"]']
);
assert_equals(3, $updatePayloadV3['schema_version'], 'Appmarket V3 update payload has a stable schema version');
assert_equals('beta', $updatePayloadV3['latest']['release_channel'] ?? null, 'Appmarket V3 exposes the selected release channel');
assert_equals(25, $updatePayloadV3['latest']['rollout_percentage'] ?? null, 'Appmarket V3 exposes the active rollout percentage');
assert_equals(['arm64-v8a'], $updatePayloadV3['latest']['supported_abis'] ?? null, 'Appmarket V3 exposes supported ABIs');
assert_equals(
    ['start' => 0, 'end' => 99],
    storedFileParseSingleRange('bytes=0-99', 1000),
    'single range parser accepts a bounded byte range'
);
assert_equals(
    ['start' => 900, 'end' => 999],
    storedFileParseSingleRange('bytes=-100', 1000),
    'single range parser accepts a suffix byte range'
);
assert_equals(
    ['start' => 900, 'end' => 999],
    storedFileParseSingleRange('bytes=900-', 1000),
    'single range parser accepts an open-ended byte range'
);
assert_equals(false, storedFileParseSingleRange('bytes=0-1,4-5', 1000), 'single range parser rejects multiple ranges');
assert_equals(false, storedFileParseSingleRange('bytes=1000-', 1000), 'single range parser rejects an unsatisfiable range');

test_section('blog taxonomy landing links');

assert_equals('linuxovy-koutek', blogCategorySlug('Linuxový koutek'), 'category slug normalizes Czech diacritics');
assert_equals('nvda-tip', blogTagSlug('NVDA tip'), 'tag slug uses shared blog taxonomy normalization');
$taxonomyFeedBlog = ['slug' => 'Technický blog'];
assert_equals(
    '/feed.php?blog=technicky-blog&category=linuxovy-koutek',
    str_replace(BASE_URL, '', blogCategoryFeedPath($taxonomyFeedBlog, ['slug' => 'Linuxový koutek'])),
    'category feed path keeps canonical blog and category scope'
);
assert_equals(
    '/feed.php?blog=technicky-blog&tag=nvda-tip',
    str_replace(BASE_URL, '', blogTagFeedPath($taxonomyFeedBlog, ['slug' => 'NVDA tip'])),
    'tag feed path keeps canonical blog and tag scope'
);
test_section('Contact inbox revisions and replies');
assert_equals([2 => 1, 5 => 3], contactInboxSelection(['5', '2'], [5 => '3', 2 => '1']), 'sort selected inbox revisions by ID');
foreach ([[2, 2], [2, '5x'], [2, true], [[2]], ['+2'], [0], [1], '2'] as $invalidInboxIds) {
    assert_equals([], contactInboxSelection($invalidInboxIds, [2 => 1, 5 => 3]), 'refuse malformed or incomplete selection');
}
foreach ([0, '1x', false, [1], null, '-1'] as $invalidRevision) {
    assert_equals([], contactInboxSelection([2], [2 => $invalidRevision]), 'refuse invalid revision');
}
assert_equals([], contactInboxSelection(range(1, 21), array_fill(1, 21, 1)), 'do not act on more than one inbox page');
assert_equals([], contactReplyErrors(str_repeat('ř', 255), str_repeat('a', 65535)), 'reply fits varchar characters and text bytes');
assert_true(isset(contactReplyErrors("A\nB", 'Text')['reply_subject']), 'reject multiline subject before delivery');
assert_true(isset(contactReplyErrors(str_repeat('ř', 256), 'Text')['reply_subject']), 'reject overlong subject');
assert_true(isset(contactReplyErrors('A', str_repeat('ř', 32768))['reply_message']), 'reject overlong message before delivery');
assert_equals('', contactTopicSelectionError([], null, false), 'a site without topics accepts a message without a topic');
assert_true(str_contains(contactTopicSelectionError([], 2, true), 'znovu odeslat bez tématu'), 'never silently reroute a message after removal of the last topic');
assert_equals('', contactTopicSelectionError([['id' => '2']], 2, true), 'topic selection accepts PDO string IDs');
assert_true(str_contains(contactTopicSelectionError([['id' => 3]], 2, true), 'jiné téma'), 'ask for a new selection when another topic remains');

foreach (['admin/login.php' => 1, 'admin/login_2fa.php' => 1, 'install.php' => 1, 'migrate.php' => 2, 'themes/default/layouts/not-found.php' => 1] as $skipPath => $expectedTargets) {
    $skipSource = (string)file_get_contents(dirname(__DIR__) . '/' . $skipPath);
    assert_equals($expectedTargets, substr_count($skipSource, 'href="#obsah"'), $skipPath . ' has a skip link for each layout');
    assert_equals($expectedTargets, preg_match_all('~<main\b(?=[^>]*\bid="obsah")(?=[^>]*\btabindex="-1")[^>]*>~', $skipSource), $skipPath . ' skip target can receive focus without an extra tab stop');
}
assert_equals('technicka-podpora', contactTopicSlug('Technická podpora'), 'contact topic slug normalizes Czech diacritics');
assert_equals(
    'KNT-20260401-AB12',
    contactReferenceCode(new DateTimeImmutable('2026-04-01 09:23:56'), 'ab-12'),
    'contact reference code uses date and normalized suffix'
);
assert_equals(
    'tema@example.test',
    contactNotificationRecipient('global@example.test', ['recipient_email' => 'tema@example.test']),
    'contact topic recipient overrides global contact email'
);
assert_equals(
    'global@example.test',
    contactNotificationRecipient('global@example.test', ['recipient_email' => 'neplatny-email']),
    'contact topic recipient falls back to global contact email'
);
assert_equals('', contactNotificationRecipient('neplatny-email', ['recipient_email' => '']), 'invalid contact email fallback stays empty');
assert_equals('obecna-diskuze', chatTopicSlug('Obecná diskuze'), 'chat topic slug normalizes Czech diacritics');
assert_equals(
    'CHT-20260401-AB12',
    chatReferenceCode(new DateTimeImmutable('2026-04-01 09:23:56'), 'ab-12'),
    'chat reference code uses date and normalized suffix'
);
assert_equals('public', normalizeChatConversationType('bad-value'), 'invalid chat conversation type falls back to public');
assert_equals('support', normalizeChatConversationType('support'), 'support chat conversation type accepted');
assert_equals('pending', normalizeChatReplyStatus('bad-value'), 'invalid chat reply status falls back to pending');
assert_equals('approved', normalizeChatReplyStatus('approved'), 'approved chat reply status accepted');
assert_true(chatMessageIsPinned(['is_pinned' => 1, 'pinned_until' => null]), 'chat pinned message without expiration is pinned');
assert_false(chatActionAllowed(['conversation_type' => 'support'], 'approve'), 'Private chat cannot be made public');
assert_true(chatImportedType([]) === 'public' && chatImportedType(['conversation_type' => 'public']) === 'public', 'Public legacy chat import');
assert_true(chatImportedType(['reference_code' => 'CHT-123']) === 'support' && chatImportedType(['conversation_type' => 'unknown']) === 'support', 'Never assume public for private or unknown chat imports');
assert_false(chatActionAllowed(['conversation_type' => 'public', 'public_visibility' => 'pending'], 'pin'), 'Chat pin requires approval');
assert_true(chatThreadSelection(['7','9'], [7 => '3', 9 => '1', 18 => '1']) === [7 => 3, 9 => 1], 'Only selected chat revisions are used');
assert_true(chatThreadSelection(['7','9'], [7 => '3']) === [], 'Missing revision rejects the entire selection');
assert_true(chatPinUntil('2027-02-29T11:00', new DateTimeImmutable('2026-04-01')) === null, 'Invalid chat pin date is not silently shifted');
assert_true(chatPinUntil('2026-04-01T11:00', new DateTimeImmutable('2026-04-01 11:00')) === null, 'Pin expiry must be in the future');
assert_true(chatWebsiteUrl('https://example.test/a') === 'https://example.test/a' && chatWebsiteUrl('https://sender@example.test') === '', 'Only web links without credentials are offered');
assert_true(chatMessageIsPinned(['is_pinned' => 1, 'pinned_until' => '2026-04-02 12:00:00'], new DateTimeImmutable('2026-04-01 12:00:00')), 'chat pinned message before expiration is pinned');
assert_false(chatMessageIsPinned(['is_pinned' => 1, 'pinned_until' => '2026-04-01 11:00:00'], new DateTimeImmutable('2026-04-01 12:00:00')), 'chat pinned message after expiration is not pinned');
assert_equals('/chat/tema/obecne', str_replace(BASE_URL, '', chatTopicPath(['slug' => 'obecne'])), 'chat topic path uses clean URL');
assert_equals('/chat/zprava/42', str_replace(BASE_URL, '', chatMessagePath(['id' => 42])), 'chat message path uses clean URL');
assert_equals('prednasky-a-workshopy', eventTypeSlug('Přednášky a workshopy'), 'event type slug normalizes Czech diacritics');
assert_equals(
    '/events/typ/prednasky',
    str_replace(BASE_URL, '', eventTypePath(['id' => 3, 'title' => 'Přednášky', 'slug' => 'prednasky'])),
    'event type canonical path uses clean URL'
);
assert_equals(
    'daily',
    normalizeEventRecurrenceFrequency('daily'),
    'event recurrence accepts daily frequency'
);
assert_equals(
    'none',
    normalizeEventRecurrenceFrequency('yearly'),
    'event recurrence rejects unsupported frequency'
);
assert_equals(
    '2026-04-15 18:00',
    eventRecurrenceShift(new DateTimeImmutable('2026-04-01 18:00'), 'weekly', 2)->format('Y-m-d H:i'),
    'event recurrence shifts weekly dates'
);
assert_equals(
    '2026-06-01 09:30',
    eventRecurrenceShift(new DateTimeImmutable('2026-04-01 09:30'), 'monthly', 2)->format('Y-m-d H:i'),
    'event recurrence shifts monthly dates'
);

test_section('poll voting helpers');

assert_equals('single', pollVoteMode(''), 'empty poll vote mode falls back to single');
assert_equals('multiple', pollVoteMode('multiple'), 'multiple poll vote mode accepted');
assert_equals('after_vote', pollResultsVisibility('bad-value'), 'invalid poll result visibility falls back');
assert_equals('closed', pollResultsVisibility('closed'), 'closed poll result visibility accepted');
assert_false(pollAllowsMultipleChoices(['vote_mode' => 'single']), 'single poll does not allow multiple choices');
assert_true(pollAllowsMultipleChoices(['vote_mode' => 'multiple']), 'multiple poll allows multiple choices');
assert_equals(1, pollConfiguredMaxChoices(['vote_mode' => 'single', 'max_choices' => 5], 8), 'single poll max choices is one');
assert_equals(3, pollConfiguredMaxChoices(['vote_mode' => 'multiple', 'max_choices' => 3], 8), 'multiple poll uses configured max choices');
assert_equals(2, pollConfiguredMaxChoices(['vote_mode' => 'multiple', 'max_choices' => null], 5), 'multiple poll empty max choices defaults to two');
assert_equals(4, pollConfiguredMaxChoices(['vote_mode' => 'multiple', 'max_choices' => 10], 4), 'multiple poll max choices is capped by options');
assert_equals([2, 4], pollSelectedOptionIds(['2', 'bad', 4, '2', '0']), 'selected poll option ids normalize and deduplicate');
assert_equals(hash('sha256', '127.0.0.1|poll_7'), pollVoterHash('127.0.0.1', 7), 'poll voter hash preserves legacy format');
assert_false(pollResultsAreVisible(['results_visibility' => 'hidden', 'state' => 'closed'], true, true), 'hidden poll results stay hidden');
assert_true(pollResultsAreVisible(['results_visibility' => 'always', 'state' => 'active'], false, false), 'always-visible poll results are public');
assert_true(pollResultsAreVisible(['results_visibility' => 'closed', 'state' => 'closed'], false, false), 'closed visibility shows closed poll results');
assert_false(pollResultsAreVisible(['results_visibility' => 'closed', 'state' => 'active'], true, true), 'closed visibility hides active poll results');
assert_true(pollResultsAreVisible(['results_visibility' => 'after_vote', 'state' => 'active'], true, false), 'after-vote visibility shows results to voter');
assert_equals(33.3, pollResultPercentage(1, 3), 'poll result percentage rounds to one decimal');
assert_equals(0.0, pollResultPercentage(1, 0), 'poll result percentage handles zero voters');
assert_equals('1 výběr', pollVoteSelectionLabel(1, true), 'poll multi selection singular label');
assert_equals('3 výběry', pollVoteSelectionLabel(3, true), 'poll multi selection Czech plural label');
assert_equals('5 hlasů', pollVoteSelectionLabel(5, false), 'poll single vote label');
assert_equals('3 hlasy', pollVoteSelectionLabel(3, false), 'poll single Czech plural');
$reviewedPoll = ['id' => 15, 'question' => 'Otázka', 'vote_mode' => 'multiple', 'max_choices' => 2];
$ballotOptions = [['id' => 1, 'option_text' => 'A'], ['id' => 2, 'option_text' => 'B'], ['id' => 3, 'option_text' => 'C']];
$reviewedBallot = pollBallotReview($reviewedPoll, $ballotOptions);
assert_true($reviewedBallot !== pollBallotReview(['id' => 16] + $reviewedPoll, $ballotOptions), 'Different poll identity');
assert_true($reviewedBallot !== pollBallotReview(['max_choices' => 3] + $reviewedPoll, $ballotOptions), 'Voting limit matters');
assert_true($reviewedBallot !== pollBallotReview($reviewedPoll, array_reverse($ballotOptions)), 'Option order matters');
assert_equals($reviewedBallot, pollBallotReview(['id' => '15', 'vote_count' => 3] + $reviewedPoll, $ballotOptions), 'PDO numeric strings and other votes do not stale a ballot');
assert_true(pollEditorReview($reviewedPoll, $ballotOptions) !== pollEditorReview(['status' => 'closed'] + $reviewedPoll, $ballotOptions), 'Editor also checks settings');

test_section('reservation reminders and calendar');

$reservationTestBooking = [
    'id' => 42,
    'resource_name' => 'Masáž zad',
    'resource_slug' => 'masaz-zad',
    'booking_date' => '2026-04-02',
    'start_time' => '09:00:00',
    'end_time' => '10:00:00',
    'calendar_token' => '0123456789abcdef0123456789abcdef',
    'confirmation_token' => 'fedcba9876543210fedcba9876543210',
    'party_size' => 2,
    'guest_name' => 'Pavel Vlček',
    'reminders_enabled' => 1,
    'reminder_hours_before' => 2,
    'reminder_sent_at' => null,
    'status' => 'confirmed',
];
$reservationIcs = str_replace("\r\n ", '', reservationBuildIcs($reservationTestBooking));
assert_equals('rezervace-masaz-zad-20260402.ics', reservationIcsFilename($reservationTestBooking), 'reservation ICS filename is stable');
assert_contains('BEGIN:VCALENDAR', $reservationIcs, 'reservation ICS starts calendar');
assert_contains('SUMMARY:Rezervace: Masáž zad', $reservationIcs, 'reservation ICS contains resource summary');
assert_contains('Zákazník: Pavel Vlček', $reservationIcs, 'reservation ICS contains customer name');
assert_contains('/reservations/cancel_booking.php?token=', $reservationIcs, 'reservation ICS contains safe cancellation link when token exists');
assert_false(
    reservationReminderIsDue($reservationTestBooking, new DateTimeImmutable('2026-04-02 06:59:00')),
    'reservation reminder is not due before reminder window'
);
assert_true(
    reservationReminderIsDue($reservationTestBooking, new DateTimeImmutable('2026-04-02 07:00:00')),
    'reservation reminder is due at reminder window'
);
$reservationTestBooking['reminder_sent_at'] = '2026-04-02 07:00:00';
assert_false(
    reservationReminderIsDue($reservationTestBooking, new DateTimeImmutable('2026-04-02 07:30:00')),
    'reservation reminder is not due after it was sent'
);
assert_equals(
    'linuxovy-koutek-3',
    nextBlogTaxonomySlug('Linuxový koutek', ['linuxovy-koutek', 'linuxovy-koutek-2'], 'kategorie'),
    'taxonomy slug helper deduplicates within existing slugs'
);
assert_equals(
    'kategorie',
    nextBlogTaxonomySlug('', [], 'Kategorie'),
    'taxonomy slug helper uses fallback for empty input'
);
assert_equals(
    '/snd/kategorie/linuxovy-koutek',
    blogCategoryRequestPath(['slug' => 'snd'], ['id' => 12, 'name' => 'Linuxový koutek', 'slug' => 'linuxovy-koutek']),
    'category landing request path uses clean blog URL'
);
assert_equals(
    '/snd/stitky/nvda-tip?q=screenreader',
    blogTagRequestPath(['slug' => 'snd'], ['id' => 8, 'name' => 'NVDA tip', 'slug' => 'nvda-tip'], ['q' => 'screenreader']),
    'tag landing request path keeps compatible query filters'
);
assert_equals(
    '/blog/index.php?kat=5',
    blogCategoryRequestPath(['slug' => 'blog'], ['id' => 5, 'name' => 'Starší kategorie', 'slug' => '']),
    'category landing path falls back to legacy query filter without slug'
);
assert_equals(
    '/snd/jak-cist-web',
    articlePublicRequestPath(['id' => 7, 'slug' => 'jak-cist-web', 'blog_id' => 3, 'blog_slug' => 'snd']),
    'article canonical request path uses blog slug and article slug'
);
assert_equals('enable', normalizeArticlePreviewAction(' Enable '), 'article preview enable action normalized');
assert_equals('rotate', normalizeArticlePreviewAction('ROTATE'), 'article preview rotate action normalized');
assert_equals('revoke', normalizeArticlePreviewAction(' revoke '), 'article preview revoke action normalized');
assert_equals('', normalizeArticlePreviewAction('delete'), 'unknown article preview action rejected');
$generatedArticlePreviewToken = generateArticlePreviewToken();
assert_true(isValidArticlePreviewToken($generatedArticlePreviewToken), 'generated article preview token has safe format');
assert_equals(32, strlen($generatedArticlePreviewToken), 'generated article preview token has expected length');
assert_false(isValidArticlePreviewToken('not-a-valid-preview-token'), 'invalid article preview token rejected');
assert_false(isValidArticlePreviewToken(strtoupper($generatedArticlePreviewToken)), 'noncanonical uppercase preview token rejected');
assert_contains(
    'preview=' . $generatedArticlePreviewToken,
    articlePreviewPath([
        'id' => 7,
        'slug' => 'jak-cist-web',
        'blog_id' => 3,
        'blog_slug' => 'snd',
        'preview_token' => $generatedArticlePreviewToken,
    ]),
    'active article preview path contains generated token'
);
assert_equals(
    '/snd/serie/prvni-serie',
    str_replace(BASE_URL, '', blogSeriesPath(['slug' => 'snd'], ['id' => 4, 'slug' => 'prvni-serie'])),
    'series canonical path uses clean blog route'
);
assert_equals('2026-07', normalizeBlogArchiveKey(' 2026-07 '), 'blog archive key normalized');
assert_equals('', normalizeBlogArchiveKey('2026-13'), 'invalid blog archive month rejected');
assert_equals('', normalizeBlogArchiveKey('0999-12'), 'unsupported blog archive year rejected');
assert_equals(
    '/snd/archiv/2026/07',
    str_replace(BASE_URL, '', blogArchivePath(['slug' => 'snd'], '2026-07')),
    'blog archive canonical path uses clean blog route'
);
assert_equals(
    '/snd/archiv/2026/07?q=test',
    str_replace(BASE_URL, '', blogArchivePath(['slug' => 'snd'], '2026-07', ['q' => 'test'])),
    'blog archive canonical path preserves optional filters'
);
assert_true(
    blogArticleIsPubliclyReachable(['slug' => 'verejny-clanek', 'status' => 'published', 'deleted_at' => null, 'publish_at' => null, 'unpublish_at' => null]),
    'published article with slug is publicly reachable'
);
assert_false(
    blogArticleIsPubliclyReachable(['slug' => 'koncept', 'status' => 'draft', 'deleted_at' => null, 'publish_at' => null, 'unpublish_at' => null]),
    'draft article is not publicly reachable'
);
assert_false(
    blogArticleIsPubliclyReachable(['slug' => 'budouci-clanek', 'status' => 'published', 'deleted_at' => null, 'publish_at' => date('Y-m-d H:i:s', time() + 3600), 'unpublish_at' => null]),
    'future article is not publicly reachable yet'
);
assert_false(
    blogArticleIsPubliclyReachable(['slug' => 'stazeny-clanek', 'status' => 'published', 'deleted_at' => null, 'publish_at' => null, 'unpublish_at' => date('Y-m-d H:i:s', time() - 3600)]),
    'unpublished article is no longer publicly reachable'
);
assert_false(
    blogArticleIsPubliclyReachable(['slug' => '', 'status' => 'published', 'deleted_at' => null, 'publish_at' => null, 'unpublish_at' => null]),
    'article without slug is not a canonical public redirect target'
);
assert_equals('dulezita-oznameni', boardCategorySlug('Důležitá oznámení'), 'board category slug normalizes Czech diacritics');
assert_equals('/board/kategorie/dulezita-oznameni', boardCategoryRequestPath(['id' => 4, 'slug' => 'dulezita-oznameni']), 'board category clean request path uses slug');
assert_equals('/board/index.php?kat=4', boardCategoryRequestPath(['id' => 4, 'slug' => '']), 'board category request path falls back to legacy filter');
assert_equals('/board/index.php?kat=4', boardCategoryRequestPath(['id' => 4, 'slug' => 'zpravy!']), 'a malformed board category slug cannot alias another category');
assert_equals('/board/document.php?id=4', boardPublicRequestPath(['id' => 4, 'slug' => 'oznameni!']), 'a malformed board slug cannot alias another document');
assert_equals('casto-kladene-dotazy', faqCategorySlug('Často kladené dotazy'), 'FAQ category slug normalizes Czech diacritics');
assert_equals('/faq/0', faqPublicRequestPath(['slug' => '0']), 'FAQ accepts zero as a slug');
assert_equals('/polls/0', pollPublicRequestPath(['slug' => '0']), 'Poll accepts zero as a slug');
$faqRaw = ['id' => 17, 'slug' => 'zdroj', 'question' => 'Kde?', 'answer' => 'Zde.', 'excerpt' => '', 'category_id' => 9, 'status' => 'pending', 'is_published' => 0];
$faqReview = faqEditorReview($faqRaw);
assert_equals($faqReview, faqEditorReview(['id' => '17', 'category_id' => '9', 'is_published' => '0'] + $faqRaw), 'FAQ review is independent of PDO integer casts');
foreach (['id' => 18, 'question' => 'Kdy?', 'answer' => 'Jinde.', 'excerpt' => 'Jiný souhrn'] as $field => $value) {
    $different = [$field => $value] + $faqRaw;
    assert_true(faqAnswerVersion($different) !== faqAnswerVersion($faqRaw) && faqEditorReview($different) !== $faqReview, 'FAQ review includes ' . $field);
}
foreach (['slug' => 'zmena', 'category_id' => 8, 'meta_title' => 'SEO', 'meta_description' => 'Popis', 'status' => 'draft', 'is_published' => 1] as $field => $value) {
    $different = [$field => $value] + $faqRaw;
    assert_true(faqAnswerVersion($different) === faqAnswerVersion($faqRaw) && faqEditorReview($different) !== $faqReview, 'Only admin review includes ' . $field);
}
assert_equals(['q' => '0', 'kat' => 7, 'strana' => 2, 'status' => 'draft', 'feedback' => 'needs'], faqAdminListingContext([
    'q' => ' 0 ', 'kat' => '7', 'strana' => '2', 'status' => 'draft', 'feedback' => 'needs', 'zobrazeni' => 'inline', 'redirect' => '/ignored',
]), 'FAQ admin list retains only its own filters');
assert_equals([], faqAdminListingContext(['q' => [], 'kat' => -5, 'status' => [], 'strana' => '1', 'feedback' => 'bad']), 'FAQ ignores malformed admin filters');
assert_equals('/faq/kategorie/instalace', faqCategoryRequestPath(['id' => 9, 'slug' => 'instalace']), 'FAQ category clean request path uses slug');
assert_equals('/faq/index.php?kat=9', faqCategoryRequestPath(['id' => 9, 'slug' => '']), 'FAQ category request path falls back to legacy filter');
assert_equals(
    [
        ['id' => 1, 'name' => 'Rodič', 'parent_id' => null],
        ['id' => 2, 'name' => 'Potomek', 'parent_id' => 1],
    ],
    faqCategoryBreadcrumbs([
        1 => ['id' => 1, 'name' => 'Rodič', 'parent_id' => null],
        2 => ['id' => 2, 'name' => 'Potomek', 'parent_id' => 1],
    ], 2),
    'FAQ category breadcrumbs walk parent chain'
);
assert_equals(
    [1, 2, 3],
    faqCategoryDescendantIds([
        1 => [['id' => 2], ['id' => 3]],
        2 => [['id' => 0]],
    ], 1),
    'FAQ category descendant helper returns selected category and valid children'
);
assert_equals([1, 2, 3], faqCategoryDescendantIds([1 => [['id' => 2], ['id' => 2]], 2 => [['id' => 1], ['id' => 3]]], 1), 'FAQ category traversal terminates on repeated and cyclic nodes');
assert_equals([2, 1], array_column(faqCategoryBreadcrumbs([1 => ['id' => 1, 'parent_id' => 2], 2 => ['id' => 2, 'parent_id' => 1]], 1), 'id'), 'FAQ cyclic breadcrumbs show each node once');
assert_true(faqCategoryParentAllowed([1 => null, 2 => 1], null, 2), 'FAQ accepts a valid parent chain');
assert_true(faqCategoryParentAllowed([1 => 2, 2 => 1], 2, null), 'FAQ allows a cycle to be repaired at the root');
assert_false(faqCategoryParentAllowed([1 => null, 2 => 1, 3 => 2], 1, 3), 'FAQ rejects a descendant as parent');
assert_false(faqCategoryParentAllowed([1 => 2, 2 => 1], null, 2), 'FAQ rejects attachment to an existing cycle');
assert_false(faqCategoryParentAllowed([1 => null], 1, 1), 'FAQ rejects self parenting');
assert_false(faqCategoryParentAllowed([1 => null], null, 3), 'FAQ rejects missing parent');
assert_equals('1 otázka', faqCountLabel(1), 'FAQ count label handles singular');
assert_equals('3 otázky', faqCountLabel(3), 'FAQ count label handles Czech plural 2-4');
assert_equals('12 otázek', faqCountLabel(12), 'FAQ count label handles Czech plural exception');
$previousRemoteAddr = $_SERVER['REMOTE_ADDR'] ?? null;
$previousUserAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'KoraUnitTest/1.0';
$faqFeedbackHash = faqFeedbackVisitorHash(11);
assert_equals($faqFeedbackHash, faqFeedbackVisitorHash(11), 'FAQ feedback visitor hash is stable for same visitor and FAQ');
assert_false($faqFeedbackHash === faqFeedbackVisitorHash(12), 'FAQ feedback visitor hash changes per FAQ');
if ($previousRemoteAddr === null) {
    unset($_SERVER['REMOTE_ADDR']);
} else {
    $_SERVER['REMOTE_ADDR'] = $previousRemoteAddr;
}
if ($previousUserAgent === null) {
    unset($_SERVER['HTTP_USER_AGENT']);
} else {
    $_SERVER['HTTP_USER_AGENT'] = $previousUserAgent;
}
assert_equals('ceske-navody', downloadCategorySlug('České návody'), 'download category slug normalizes Czech diacritics');
assert_equals('kora-cms-4-x', downloadSeriesSlug('Kora CMS 4.x'), 'download series slug normalizes version-like titles');
assert_equals(
    '/downloads/kategorie/ceske-navody',
    str_replace(BASE_URL, '', downloadCategoryPath(['id' => 7, 'name' => 'České návody', 'slug' => 'ceske-navody'])),
    'download category canonical path uses clean URL'
);
assert_equals(
    '/downloads/index.php?kat=7',
    str_replace(BASE_URL, '', downloadCategoryPath(['id' => 7, 'name' => 'Starší kategorie', 'slug' => ''])),
    'download category path falls back to legacy query filter without slug'
);
assert_equals(
    '/downloads/serie/kora-cms-4-x',
    str_replace(BASE_URL, '', downloadSeriesPath(['id' => 3, 'title' => 'Kora CMS 4.x', 'slug' => 'kora-cms-4-x'])),
    'download series canonical path uses clean URL'
);
assert_equals(
    '/downloads/index.php',
    str_replace(BASE_URL, '', downloadSeriesPath(['id' => 3, 'title' => 'Bez slugu', 'slug' => ''])),
    'download series path falls back to downloads index without slug'
);
assert_equals([2, 5], normalizeBoardSubscriberCategoryIds(['5', 2, 2, 99, 0, -1], [2, 5, 8]), 'board subscriber category IDs are valid, positive and deduplicated');
assert_equals(['ids' => [2, 5], 'all' => false, 'error' => ''], boardSubscriptionScope(['5', '2'], null, [2, 5]), 'explicit board selection');
assert_equals(['ids' => [], 'all' => true, 'error' => ''], boardSubscriptionScope([], '1', []), 'explicit full board scope');
foreach ([[[], null], [['2'], '1'], [['2', '99'], null], [['2abc'], null], [['2', '2'], null], [[[2]], null], ['2', null], [[], ['1']]] as [$ids, $all]) {
    assert_true(boardSubscriptionScope($ids, $all, [2, 5])['error'] !== '', 'invalid scope must never expand a board subscription');
}
assert_true(
    boardIsPubliclyReachable([
        'slug' => 'verejna-polozka',
        'status' => 'published',
        'is_published' => 1,
        'deleted_at' => null,
        'posted_date' => date('Y-m-d'),
        'publish_at' => null,
        'unpublish_at' => null,
    ]),
    'published board item is publicly reachable'
);
assert_false(
    boardIsPubliclyReachable([
        'slug' => 'budouci-polozka',
        'status' => 'published',
        'is_published' => 1,
        'deleted_at' => null,
        'posted_date' => date('Y-m-d', time() + 86400),
        'publish_at' => null,
        'unpublish_at' => null,
    ]),
    'future board item is not publicly reachable'
);
assert_true(
    shouldSendBoardPublicationNotice(
        ['slug' => 'polozka', 'status' => 'draft', 'is_published' => 0, 'deleted_at' => null, 'posted_date' => date('Y-m-d')],
        ['slug' => 'polozka', 'status' => 'published', 'is_published' => 1, 'deleted_at' => null, 'posted_date' => date('Y-m-d')]
    ),
    'board notice is sent when item becomes public'
);
assert_false(
    shouldSendBoardPublicationNotice(
        ['slug' => 'polozka', 'status' => 'published', 'is_published' => 1, 'deleted_at' => null, 'posted_date' => date('Y-m-d')],
        ['slug' => 'polozka', 'status' => 'published', 'is_published' => 1, 'deleted_at' => null, 'posted_date' => date('Y-m-d')]
    ),
    'board notice is not sent for ordinary edit of public item'
);

test_section('navigation links');

test_section('Shared menu and blog ordering');
$navKeys = ['module:news', 'blog:2', 'blog:3', 'page:1', 'form:4', 'link:5'];
assert_equals(['page:1', 'blog:2', 'blog:3', 'module:news', 'form:4', 'link:5'], siteNavigationOrder($navKeys, '', ['blog', 'news']), 'No first-save jump from legacy order');
assert_equals(['blog:3', 'blog:2', 'page:1', 'module:news', 'form:4', 'link:5'], siteNavigationOrder($navKeys, 'blog:3,module:blog,page:1,blog:3,form:999', []), 'Legacy placeholder expands in place exactly once');
$orderPost = ['order' => implode(',', $navKeys), 'order_review' => navigationOrderReview($navKeys, null)];
assert_equals($navKeys, navigationOrderRequest($navKeys, null, $orderPost), 'Exact order accepted');
assert_equals('blog:2', navigationOrderRequest($navKeys, null, ['move' => 'down:module:news'] + $orderPost)[0], 'No-JS move swaps one pair');
foreach (['', [], 'module:news', 'module:news,blog:2,blog:2,page:1,form:4,link:5', 'module:news,blog:2,blog:3,page:1,form:4,link:999'] as $badOrder) {
    try {
        navigationOrderRequest($navKeys, null, ['order' => $badOrder] + $orderPost);
        assert_true(false, 'Invalid navigation order accepted');
    } catch (DomainException $e) {
        assert_contains('neuložilo', $e->getMessage(), 'Reject incomplete, foreign or duplicate items');
    }
}
assert_true(navigationOrderReview($navKeys, null) !== navigationOrderReview($navKeys, 1), 'Reviews are scoped');
assert_true(navigationOrderReview($navKeys, null) !== navigationOrderReview(array_reverse($navKeys), null), 'Order changes invalidate reviews');
$sampleNavLink = ['id' => 4, 'title' => 'Test', 'url' => '/test', 'alt_text' => '', 'target_blank' => 0, 'is_active' => 1];
assert_equals(navigationLinkReview($sampleNavLink), navigationLinkReview(['id' => '4', 'target_blank' => '0'] + $sampleNavLink), 'Navigation review supports both PDO modes');
assert_true(navigationLinkReview($sampleNavLink) !== navigationLinkReview(['url' => '/other'] + $sampleNavLink), 'Destination change invalidates deletion');
unset($navKeys, $orderPost, $badOrder, $sampleNavLink);
assert_equals('/kontakt', navigationLinkUrl('/kontakt'), 'navigation link accepts internal path');
assert_equals('https://example.com', navigationLinkUrl('https://example.com'), 'navigation link accepts https URL');
assert_equals('', navigationLinkUrl('javascript:alert(1)'), 'navigation link rejects unsafe scheme');
assert_equals(
    'Externí – otevře se v novém okně',
    newWindowLinkLabel('Externí'),
    'newWindowLinkLabel announces a new window'
);
assert_equals(
    'Externí – Přístupný popis – otevře se v novém okně',
    newWindowLinkLabel('Externí', 'Přístupný popis'),
    'newWindowLinkLabel keeps supplemental accessible text'
);
assert_equals(
    'Odkaz – otevře se v novém okně',
    newWindowLinkLabel(''),
    'newWindowLinkLabel has a safe fallback label'
);
assert_equals(
    '<span class="sr-only"> – otevře se v novém okně</span>',
    newWindowLinkSrOnlySuffix(),
    'newWindowLinkSrOnlySuffix renders hidden DOM text for visible links'
);
assert_contains(
    'target="_blank"',
    navigationLinkAnchorAttributes(['url' => 'https://example.com', 'title' => 'Externí', 'target_blank' => 1]),
    'navigation link can open in new window'
);
assert_contains(
    'rel="noopener noreferrer"',
    navigationLinkAnchorAttributes(['url' => 'https://example.com', 'title' => 'Externí', 'target_blank' => 1]),
    'navigation link new window uses noopener noreferrer'
);
assert_equals(
    false,
    str_contains(
        navigationLinkAnchorAttributes(['url' => 'https://example.com', 'title' => 'Externí', 'alt_text' => 'Přístupný popis']),
        'aria-label'
    ),
    'navigation link attributes do not override visible text with aria-label'
);
assert_equals(
    false,
    str_contains(
        navigationLinkAnchorAttributes(['url' => 'https://example.com', 'title' => 'Externí', 'target_blank' => 1]),
        'aria-label'
    ),
    'navigation link new window announcement is rendered as hidden text'
);
assert_equals(
    '<span class="sr-only"> – Přístupný popis</span>',
    navigationLinkAccessibleSuffix(['alt_text' => 'Přístupný popis']),
    'navigation link optional accessible description is rendered as hidden text'
);
assert_equals(
    '<span class="sr-only"> – Přístupný popis</span><span class="sr-only"> – otevře se v novém okně</span>',
    navigationLinkAccessibleSuffix(['alt_text' => 'Přístupný popis', 'target_blank' => 1]),
    'navigation link hidden suffix combines description and new-window announcement'
);

test_section('theme portable package guardrails');

assert_false(
    in_array('php', themePortablePackageAllowedExtensions(), true),
    'portable theme package does not allow PHP files'
);
$themeLayoutOverrideValidation = themePortablePackageFileValidation('layouts/base.php', '<?php echo "override";');
assert_false(
    $themeLayoutOverrideValidation['valid'],
    'portable theme package rejects layout overrides'
);
assert_contains(
    'jen `theme.json` a soubory v `assets/`',
    $themeLayoutOverrideValidation['error'],
    'layout override rejection explains portable static scope'
);
$themePartialOverrideValidation = themePortablePackageFileValidation('partials/footer.php', '<?php echo "override";');
assert_false(
    $themePartialOverrideValidation['valid'],
    'portable theme package rejects footer partial overrides'
);
$themeViewOverrideValidation = themePortablePackageFileValidation('views/home.php', '<?php echo "override";');
assert_false(
    $themeViewOverrideValidation['valid'],
    'portable theme package rejects view overrides'
);
$themePhpAssetValidation = themePortablePackageFileValidation('assets/footer.php', '<?php echo "override";');
assert_false(
    $themePhpAssetValidation['valid'],
    'portable theme package rejects PHP assets'
);
assert_contains(
    'nepovolený typ assetu',
    $themePhpAssetValidation['error'],
    'PHP asset rejection explains forbidden asset type'
);
$themeCssAssetValidation = themePortablePackageFileValidation('assets/public.css', '.site-footer { display: block; }');
assert_true(
    $themeCssAssetValidation['valid'],
    'portable theme package still allows CSS assets'
);
$nonDefaultThemeKeys = array_values(array_filter(
    availableThemes(),
    static fn (string $themeKey): bool => $themeKey !== defaultThemeName()
));
if ($nonDefaultThemeKeys !== []) {
    $sampleThemeKey = $nonDefaultThemeKeys[0];
    assert_equals(
        themeLayoutPath('base', defaultThemeName()),
        themeLayoutPath('base', $sampleThemeKey),
        'non-default portable theme inherits default base layout'
    );
    assert_equals(
        themePartialPath('footer', defaultThemeName()),
        themePartialPath('footer', $sampleThemeKey),
        'non-default portable theme inherits default footer partial'
    );
    assert_equals(
        themeViewPath('home', defaultThemeName()),
        themeViewPath('home', $sampleThemeKey),
        'non-default portable theme inherits default homepage view'
    );
}

// ─── 4. Rate-limit keys ─────────────────────────────────────────────────────

test_section('external URL normalizers');

assert_equals('https://example.com/path', normalizeHttpExternalUrl('example.com/path'), 'external URL helper prepends https');
assert_equals('http://example.com/path', normalizeHttpExternalUrl('http://example.com/path'), 'external URL helper accepts http');
assert_equals('https://example.com/path', normalizeHttpExternalUrl(' https://example.com/path '), 'external URL helper trims whitespace');
assert_equals('', normalizeHttpExternalUrl('/kontakt'), 'external URL helper rejects internal path');
assert_equals('', normalizeHttpExternalUrl('//example.com/path'), 'external URL helper rejects protocol-relative URL');
assert_equals('', normalizeHttpExternalUrl('javascript:alert(1)'), 'external URL helper rejects unsafe scheme');
assert_equals('', normalizeHttpExternalUrl('https://user:pass@example.com/path'), 'external URL helper rejects credentials');
assert_equals('', normalizeHttpExternalUrl("https://example.com\npath"), 'external URL helper rejects control characters');
assert_equals('', normalizeHttpExternalUrl('example.com/path', false), 'external URL helper can require explicit scheme');
assert_true(serverFetchIpAllowed('8.8.8.8'), 'server fetch allows a public IP address');
assert_false(serverFetchIpAllowed('127.0.0.1'), 'server fetch rejects loopback IPv4');
assert_false(serverFetchIpAllowed('169.254.169.254'), 'server fetch rejects link-local metadata IPv4');
assert_false(serverFetchIpAllowed('::1'), 'server fetch rejects loopback IPv6');
assert_false(serverFetchIpAllowed('::ffff:127.0.0.1'), 'server fetch rejects IPv4-mapped loopback IPv6');
assert_false(serverFetchIpAllowed('::ffff:7f00:1'), 'server fetch rejects hexadecimal IPv4-mapped loopback IPv6');
assert_true(serverFetchIpAllowed('::ffff:8.8.8.8'), 'server fetch validates a public IPv4-mapped IPv6 address by its embedded IPv4');
assert_equals(['8.8.8.8'], serverFetchResolvedAddresses('8.8.8.8'), 'server fetch keeps a public literal address');
assert_equals([], serverFetchResolvedAddresses('::ffff:127.0.0.1'), 'server fetch rejects mapped loopback literal address');
assert_equals([], serverFetchResolvedAddresses('localhost'), 'server fetch rejects localhost');
assert_equals([], serverFetchResolvedAddresses('service.internal'), 'server fetch rejects internal host suffix');
assert_equals('https://8.8.8.8/photo.jpg', normalizeServerFetchUrl('https://8.8.8.8/photo.jpg', false), 'server fetch accepts explicit public HTTPS URL');
assert_equals('', normalizeServerFetchUrl('http://127.0.0.1/photo.jpg', false), 'server fetch rejects private target');
assert_equals('', normalizeServerFetchUrl('http://[::ffff:127.0.0.1]/photo.jpg', false), 'server fetch rejects mapped loopback URL');
assert_equals('', normalizeServerFetchUrl('https://8.8.8.8:8443/photo.jpg', false), 'server fetch rejects non-standard port');
assert_equals('https://podcast.example/show', normalizePodcastWebsiteUrl('podcast.example/show'), 'podcast website URL uses shared external helper');
assert_equals('', normalizePodcastWebsiteUrl('https://user:pass@example.com/show'), 'podcast website URL rejects credentials');
assert_true(str_starts_with(newPodcastFeedGuid(), 'urn:uuid:'), 'podcast feed GUID generator uses immutable UUID URN');
assert_equals('legacy-guid-42', normalizePodcastFeedGuid(" legacy-guid-42\n"), 'podcast feed GUID normalizer preserves imported identifiers');
assert_equals('audio/mpeg', normalizePodcastAudioMimeType(' Audio/MPEG '), 'podcast audio MIME normalizer accepts audio types');
assert_equals('', normalizePodcastAudioMimeType('text/html'), 'podcast audio MIME normalizer rejects non-audio types');
assert_equals(123456, normalizePodcastAudioFileSize('123456'), 'podcast enclosure size accepts whole bytes');
assert_equals(0, normalizePodcastAudioFileSize('-1'), 'podcast enclosure size rejects negative values');
assert_equals(0.0, podcastChapterStartSeconds('0:00'), 'podcast chapter parser accepts zero timestamp');
assert_equals(3723.5, podcastChapterStartSeconds('1:02:03.500'), 'podcast chapter parser accepts hours and milliseconds');
assert_equals(90.0, podcastChapterStartSeconds('90'), 'podcast chapter parser accepts seconds');
assert_equals(null, podcastChapterStartSeconds('1:99'), 'podcast chapter parser rejects invalid time');
assert_equals('1:02:03.5', podcastChapterTimeLabel(3723.5), 'podcast chapter formatter keeps useful milliseconds');
$podcastChapterPayload = podcastChaptersPayload([
    ['start_time_seconds' => '60', 'title' => 'Druhá část', 'url' => 'example.test/topic'],
    ['start_time_seconds' => '0', 'title' => 'Úvod', 'image_url' => 'https://cdn.example.test/chapter.jpg'],
]);
assert_equals('1.2.0', $podcastChapterPayload['version'], 'podcast chapters use current JSON schema version');
assert_equals('Úvod', $podcastChapterPayload['chapters'][0]['title'], 'podcast chapters are ordered by start time');
assert_equals('https://example.test/topic', $podcastChapterPayload['chapters'][1]['url'], 'podcast chapter links use external URL normalizer');
assert_equals('host', normalizePodcastPersonRole('HOST'), 'podcast person role normalizer accepts supported role');
assert_equals('guest', normalizePodcastPersonRole('inventor'), 'podcast person role normalizer falls back safely');
assert_equals('Tvůrčí tým', podcastPersonGroupLabel('crew'), 'podcast person group exposes Czech label');
assert_equals('', normalizePodcastPersonUrl('javascript:alert(1)'), 'podcast person URL rejects unsafe scheme');
$podcastPersonTag = podcastPersonFeedTag([
    'name' => 'Jana Nováková',
    'role_key' => 'guest',
    'group_key' => 'cast',
    'profile_url' => 'https://example.test/jana',
]);
assert_contains('<podcast:person role="guest" group="cast" href="https://example.test/jana">', $podcastPersonTag, 'podcast person feed tag exposes normalized attributes');
assert_contains('Jana Nováková</podcast:person>', $podcastPersonTag, 'podcast person feed tag keeps UTF-8 name');
assert_equals('https://downloads.example/item', normalizeDownloadExternalUrl('downloads.example/item'), 'download external URL uses shared external helper');
assert_equals('', normalizeDownloadExternalUrl('/downloads/local'), 'download external URL rejects internal path');
assert_equals('downloads.example', downloadExternalHostLabel('https://downloads.example/item'), 'download external host label exposes the stored destination');
assert_equals('Software 0.10.1 17. června 2026 Android', strip_tags(contentEmbedMetaHtml([
    'Software', '0.10.1', '', '17. června 2026', 'Android',
])), 'Embedded card metadata keeps text separators even without CSS');
$downloadMetricPresentation = hydrateDownloadPresentation([
    'id' => 42,
    'external_url' => 'https://downloads.example/item',
    'download_count' => 1,
    'external_click_count' => 3,
]);
assert_equals('Staženo 1×', $downloadMetricPresentation['download_count_label'], 'download presentation labels one local download');
assert_equals('Externí zdroj otevřen 3×', $downloadMetricPresentation['external_click_count_label'], 'download presentation labels external openings separately');
assert_equals(4, $downloadMetricPresentation['source_interaction_count'], 'download presentation totals source interactions');
assert_equals('downloads.example', $downloadMetricPresentation['external_host_label'], 'download presentation exposes external destination host');
assert_equals(BASE_URL . '/downloads/external.php?id=42', downloadExternalOpenPath($downloadMetricPresentation), 'download external opening path uses stored item id');
assert_equals('https://places.example', normalizePlaceUrl('places.example'), 'place URL uses shared external helper');
assert_equals('', normalizePlaceUrl('//places.example'), 'place URL rejects protocol-relative URL');
assert_equals('https://social.example/profile', normalizeWidgetExternalUrl('social.example/profile'), 'widget external URL uses shared external helper');
assert_equals('', normalizeWidgetExternalUrl('//social.example/profile'), 'widget external URL rejects protocol-relative URL');
assert_equals('', normalizeWidgetExternalUrl('https://user:pass@social.example/profile'), 'widget external URL rejects credentials');
assert_equals('https://author.example/profile', normalizeAuthorWebsite('author.example/profile'), 'author website URL uses shared external helper');
assert_equals('', normalizeAuthorWebsite('/author/local'), 'author website URL rejects internal path');
assert_equals('https://example.com/problem', normalizePublicFormUrlFieldValue('https://example.com/problem'), 'public form URL field accepts explicit https URL');
assert_equals('', normalizePublicFormUrlFieldValue('example.com/problem'), 'public form URL field requires explicit scheme');
assert_equals('', normalizePublicFormUrlFieldValue('ftp://example.com/file'), 'public form URL field rejects non-http scheme');
assert_equals('', normalizePublicFormUrlFieldValue('https://user:pass@example.com/problem'), 'public form URL field rejects credentials');
assert_equals('https://example.com/hook', normalizeFormWebhookUrl('https://example.com/hook'), 'webhook URL accepts explicit public https URL');
assert_equals('', normalizeFormWebhookUrl('example.com/hook'), 'webhook URL requires explicit scheme');
assert_equals('', normalizeFormWebhookUrl('http://example.com/hook'), 'webhook URL rejects non-https scheme');
assert_equals('', normalizeFormWebhookUrl('https://user:pass@example.com/hook'), 'webhook URL rejects credentials');
assert_equals('', normalizeFormWebhookUrl('https://localhost/hook'), 'webhook URL rejects localhost host');

test_section('Widget settings and order integrity');
$testWidget = [
    'id' => 77, 'zone' => 'sidebar', 'widget_type' => 'latest_articles', 'title' => 'Články',
    'is_active' => 1, 'settings' => '{"blog_id":19,"count":3}', 'created_at' => '2025-01-01 12:00:00',
];
$widgetData = ['title' => 'Jiný název', 'zone' => 'sidebar', 'is_active' => '1'];
$noSelection = static fn (string $field, int $id): bool => false;
$widgetEdit = widgetEditInput($testWidget, $widgetData, $noSelection, []);
assert_equals(['blog_id' => 19, 'count' => 3], $widgetEdit['settings'], 'Missing widget fields cannot broaden the original scope');
assert_equals([], widgetSettings(['settings' => '42']), 'Scalar JSON cannot break widget list');
assert_equals('Text', widgetEditorValues(['settings' => '{"text":"Text"}', 'widget_type' => 'intro'] + $testWidget)['widget_content'], 'Legacy intro text in widget editor');
assert_equals(-1, widgetEditInput($testWidget, ['widget_blog_id' => '-1'] + $widgetData, $noSelection, [])['settings']['blog_id'], 'Current blog selection');
assert_equals(null, widgetEditInput($testWidget, ['widget_blog_id' => '0'] + $widgetData, $noSelection, [])['settings']['blog_id'], 'Explicit all blogs selection');
assert_equals([], widgetEditInput($testWidget, ['widget_blog_id' => '19'] + $widgetData, $noSelection, [])['errors'], 'Missing source can be retained');
foreach (['widget_blog_id' => '89', 'widget_count' => '51', 'title' => ['x'], 'zone' => 'bogus', 'is_active' => ['1']] as $name => $bad) {
    assert_true(isset(widgetEditInput($testWidget, [$name => $bad] + $widgetData, $noSelection, [])['errors'][$name]), 'Invalid widget field: ' . $name);
}
assert_true(isset(widgetEditInput(['widget_type' => 'social_links'] + $testWidget, ['widget_social_facebook' => '//host.invalid'] + $widgetData, $noSelection, [])['errors']['widget_social_facebook']), 'Do not silently remove invalid social URL');
assert_equals(widgetReview($testWidget), widgetReview(['sort_order' => 99, 'id' => '77'] + $testWidget), 'Order and numeric fetch type do not invalidate settings review');
assert_true(widgetReview($testWidget) !== widgetReview(['zone' => 'footer'] + $testWidget), 'Review binds zone');
assert_true(widgetReview($testWidget) !== widgetReview(['settings' => '{}'] + $testWidget), 'Review binds settings');
assert_true(navigationOrderReview(['1','2'], 'footer') !== navigationOrderReview(['1','2'], 'sidebar'), 'Order review binds the zone');
assert_true(blogSettingsReview(['name' => 'X']) !== blogSettingsReview(['name' => 'Y']), 'Blog review binds name');

test_section('widget metadata semantics');

$downloadWidgetMeta = widgetMetaText([
    'Software',
    '0.10.1',
    '17. června 2026, 00:00',
    'Android',
]);
assert_equals(
    'Software 0.10.1 17. června 2026, 00:00 Android',
    $downloadWidgetMeta,
    'download widget metadata keeps text separators for screen readers'
);
assert_equals('Software Android', widgetMetaText([' Software ', '', ' Android ']), 'widget metadata skips empty values and trims labels');

test_section('podcast episode accessibility metadata');

$podcastEpisodeWithTranscriptOnly = [
    'id' => 42,
    'show_id' => 7,
    'show_status' => 'published',
    'show_is_published' => 1,
    'show_deleted_at' => null,
    'show_slug' => 'testovaci-porad',
    'title' => 'Epizoda s přepisem',
    'slug' => 'epizoda-s-prepisem',
    'description' => '',
    'transcript' => '<p>Plný přepis epizody slouží jako textová alternativa audia.</p>',
    'audio_file' => '',
    'audio_url' => '',
    'image_file' => '',
    'subtitle' => '',
    'created_at' => '2026-07-04 12:00:00',
    'status' => 'published',
];
assert_true(podcastEpisodeIsPublic($podcastEpisodeWithTranscriptOnly), 'transcript-only episode of a public show is public');
assert_false(podcastEpisodeIsPublic(array_replace($podcastEpisodeWithTranscriptOnly, ['show_deleted_at' => '2026-07-05 12:00:00'])), 'transcript-only episode of a trashed show is hidden');
assert_equals(
    'Plný přepis epizody slouží jako textová alternativa audia.',
    podcastEpisodeExcerpt($podcastEpisodeWithTranscriptOnly, 120),
    'podcast episode excerpt falls back to transcript when description is empty'
);
$hydratedPodcastEpisode = hydratePodcastEpisodePresentation($podcastEpisodeWithTranscriptOnly);
assert_equals(
    'Plný přepis epizody slouží jako textová alternativa audia.',
    $hydratedPodcastEpisode['transcript_plain'],
    'podcast episode hydration exposes plain transcript text'
);
assert_equals(
    'Plný přepis epizody slouží jako textová alternativa audia.',
    $hydratedPodcastEpisode['feed_summary'],
    'podcast episode feed summary can fall back to transcript'
);
assert_equals(
    '<p>Plný přepis epizody slouží jako textová alternativa audia.</p>',
    podcastEpisodeRevisionSnapshot($podcastEpisodeWithTranscriptOnly)['transcript'],
    'podcast episode revision snapshot keeps transcript content'
);
$podcastHealthIssues = podcastFeedHealthIssues(
    ['feed_guid' => 'show-guid', 'title' => 'Pořad', 'description' => 'Popis', 'author' => 'Autor', 'category' => 'Technology', 'cover_image' => 'missing-' . bin2hex(random_bytes(8)) . '.webp'],
    [[
        'id' => 42,
        'title' => 'Externí epizoda',
        'feed_guid' => 'episode-guid',
        'audio_file' => '',
        'audio_url' => 'https://cdn.example.test/episode.mp3',
        'audio_mime_type' => '',
        'audio_file_size' => 0,
        'transcript' => 'Textový přepis.',
    ]]
);
assert_equals(3, count($podcastHealthIssues), 'podcast feed health reports missing cover and external enclosure metadata');
assert_contains('Obrázek pořadu není dostupný', $podcastHealthIssues[0]['message'], 'podcast health checks the stored cover');
assert_contains('MIME typ', $podcastHealthIssues[1]['message'], 'podcast feed health explains missing external MIME type');
$missingRecording = ['id' => 42, 'audio_file' => 'missing-' . bin2hex(random_bytes(8)) . '.ogg',
    'audio_file_size' => 123, 'audio_url' => 'https://cdn.example.test/old.mp3', 'audio_mime_type' => 'audio/mpeg'];
assert_equals('', podcastAvailableAssetPath('audio', '../outside.mp3'), 'podcast assets reject paths');
assert_equals(0, podcastEpisodeEnclosureLength($missingRecording), 'missing audio does not reuse stored file length');
assert_equals('', podcastEpisodeAudioUrl($missingRecording), 'missing audio does not republish a previous external source');
assert_equals('audio/ogg', podcastEpisodeEnclosureMimeType($missingRecording), 'local audio extension takes priority over stale metadata');
assert_equals('https://cdn.example.test/old.mp3', podcastEpisodeAudioUrl(['audio_file' => ''] + $missingRecording), 'explicit external audio remains available');

$emptyTranscriptIssues = podcastFeedHealthIssues([], [['id' => 42, 'transcript' => '<p>&nbsp;<br></p>']]);
assert_contains('chybí přepis epizody', implode(' ', array_column($emptyTranscriptIssues, 'message')), 'podcast diagnostics ignore empty transcript markup');
assert_equals('/podcast/episode.php?id=42', podcastEpisodePublicRequestPath(['id' => 42, 'show_slug' => 'porad', 'slug' => 'uvad!']), 'a malformed episode slug cannot alias another episode');
assert_equals('/podcast/index.php', podcastShowPublicRequestPath(['slug' => 'porad!']), 'a malformed show slug cannot alias another show');

test_section('form field autocomplete purpose');

assert_equals('email', formFieldAutocompletePurpose('email', 'email_pro_odpoved', 'E-mail pro odpověď'), 'email fields expose email autocomplete');
assert_equals('tel', formFieldAutocompletePurpose('tel', 'telefon', 'Telefon'), 'tel fields expose tel autocomplete');
assert_equals('url', formFieldAutocompletePurpose('url', 'adresa_stranky', 'Adresa stránky'), 'url fields expose url autocomplete');
assert_equals('name', formFieldAutocompletePurpose('text', 'full_name', 'Jméno'), 'full name text fields expose name autocomplete');
assert_equals('given-name', formFieldAutocompletePurpose('text', 'first_name', 'Křestní jméno'), 'first name text fields expose given-name autocomplete');
assert_equals('family-name', formFieldAutocompletePurpose('text', 'last_name', 'Příjmení'), 'last name text fields expose family-name autocomplete');
assert_equals('organization', formFieldAutocompletePurpose('text', 'firma', 'Firma'), 'organization text fields expose organization autocomplete');
assert_equals('organization-title', formFieldAutocompletePurpose('text', 'job_title', 'Pracovní pozice'), 'job title text fields expose organization-title autocomplete');
assert_equals('organization-title', formFieldAutocompletePurpose('text', 'organization_title', 'Organization title'), 'organization title text fields prefer organization-title over organization autocomplete');
assert_equals('street-address', formFieldAutocompletePurpose('text', 'street_address', 'Ulice a číslo'), 'street address text fields expose street-address autocomplete');
assert_equals('address-line1', formFieldAutocompletePurpose('text', 'address_line_1', 'Adresa řádek 1'), 'address line 1 text fields expose address-line1 autocomplete');
assert_equals('address-line2', formFieldAutocompletePurpose('text', 'address_line_2', 'Adresa řádek 2'), 'address line 2 text fields expose address-line2 autocomplete');
assert_equals('postal-code', formFieldAutocompletePurpose('text', 'postal_code', 'PSČ'), 'postal code text fields expose postal-code autocomplete');
assert_equals('address-level2', formFieldAutocompletePurpose('text', 'city', 'Město'), 'city text fields expose address-level2 autocomplete');
assert_equals('address-level1', formFieldAutocompletePurpose('text', 'region', 'Kraj'), 'region text fields expose address-level1 autocomplete');
assert_equals('country-name', formFieldAutocompletePurpose('text', 'country', 'Země'), 'country text fields expose country-name autocomplete');
assert_equals('bday', formFieldAutocompletePurpose('date', 'birth_date', 'Datum narození'), 'birth date fields expose bday autocomplete');
assert_equals('', formFieldAutocompletePurpose('text', 'web_address', 'Adresa webu'), 'web address text fields do not get postal address autocomplete');
assert_equals('', formFieldAutocompletePurpose('text', 'username', 'Uživatelské jméno'), 'username-like text fields are not treated as personal name');
assert_equals('', formFieldAutocompletePurpose('text', 'tema_pozadavku', 'Téma požadavku'), 'generic text fields do not get autocomplete');

test_section('Form Builder protected names');
assert_equals('full_name', publicFormInputName('full_name'), 'regular field names stay stable');
foreach (['captcha', 'captcha_id', 'csrf_token', 'hp_website'] as $technicalName) {
    $customName = publicFormInputName($technicalName);
    assert_false($customName === $technicalName, 'technical input stays separate: ' . $technicalName);
    assert_false(publicFormInputName($customName) === $customName, 'escaped name cannot alias another input');
}

test_section('Form Builder error suggestions');

assert_equals(
    'Vyplňte pole „Jméno“. Pokud si nejste jistí, použijte nápovědu u pole.',
    publicFormRequiredFieldErrorMessage('Jméno', 'text'),
    'required text field suggests using the field help'
);
assert_equals(
    'Zaškrtněte pole „Souhlas“, aby bylo možné formulář odeslat.',
    publicFormRequiredFieldErrorMessage('Souhlas', 'consent'),
    'required consent field suggests checking the field'
);
assert_equals(
    'Nahrajte soubor v poli „Příloha“. Řiďte se povoleným typem a velikostí uvedenou u pole.',
    publicFormRequiredFieldErrorMessage('Příloha', 'file'),
    'required file field suggests upload type and size guidance'
);
assert_equals(
    'Vyberte možnost v poli „Typ požadavku“.',
    publicFormRequiredFieldErrorMessage('Typ požadavku', 'select'),
    'required select field suggests choosing an offered option'
);
assert_equals(
    'Zadejte do pole „E-mail“ úplnou e-mailovou adresu ve tvaru jmeno@example.cz.',
    publicFormEmailFieldErrorMessage('E-mail'),
    'email field suggests a complete address example'
);
assert_equals(
    'Zadejte do pole „Web projektu“ úplnou adresu začínající http:// nebo https:// bez přihlašovacích údajů.',
    publicFormUrlFieldErrorMessage('Web projektu'),
    'URL field suggests explicit http/https address without credentials'
);
assert_equals(
    'Vyberte v poli „Typ požadavku“ jen možnost nabídnutou formulářem.',
    publicFormOptionFieldErrorMessage('Typ požadavku'),
    'option field suggests selecting offered choices only'
);
assert_equals(
    'Pole „Příloha“: Vybraný typ souboru není v tomto poli povolený. Zkontrolujte povolený typ a velikost souboru uvedenou u pole.',
    publicFormUploadFieldErrorMessage('Příloha', 'Vybraný typ souboru není v tomto poli povolený.'),
    'upload field appends actionable type and size guidance'
);

test_section('stats referrer normalizer');

$_SERVER['HTTP_HOST'] = 'pvlcek.cz';
assert_equals(
    'https://obchod.pvlcek.cz/produkt/testovaciprodukt',
    statsNormalizeReferrer('https://obchod.pvlcek.cz/produkt/testovaciprodukt?token=secret#detail'),
    'stats referrer keeps external host and path but drops query and fragment'
);
assert_equals(
    'obchod.pvlcek.cz/produkt/testovaciprodukt',
    statsReferrerDisplayLabel('https://obchod.pvlcek.cz/produkt/testovaciprodukt?token=secret#detail'),
    'stats referrer display label omits scheme'
);
assert_equals('', statsNormalizeReferrer('https://pvlcek.cz/snd'), 'stats referrer rejects exact own host');
assert_equals('', statsNormalizeReferrer('https://www.pvlcek.cz/snd'), 'stats referrer rejects www variant of own host');
assert_equals('', statsNormalizeReferrer('javascript:alert(1)'), 'stats referrer rejects unsafe scheme');
assert_equals('', statsNormalizeReferrer('https://user:pass@example.com/private'), 'stats referrer rejects URL credentials');
unset($_SERVER['HTTP_HOST']);

test_section('stats content trends helpers');

assert_equals('/snd/clanek', statsNormalizePagePath('/snd/clanek?token=secret#detail'), 'stats content path drops query and fragment');
assert_equals('/snd/clanek', statsNormalizePagePath('https://pvlcek.cz/snd/clanek?token=secret#detail'), 'stats content path keeps only absolute URL path');
assert_equals('/', statsNormalizePagePath("bad\npath"), 'stats content path rejects control characters');
assert_equals(hash('sha256', '/snd/clanek'), statsContentPathHash('/snd/clanek?token=secret'), 'stats content path hash is based on normalized path');
assert_equals('food', statsPageTypeModuleKey('food_card'), 'food card views map to food module');
assert_equals('gallery', statsPageTypeModuleKey('gallery_photo'), 'gallery photo views map to gallery module');
assert_equals('forms', statsPageTypeModuleKey('form'), 'public form views map to forms module');
assert_equals('', statsPageTypeModuleKey('token_endpoint'), 'unknown or token endpoints do not map to content trends');
assert_equals(['2026-04-07', '2026-04-09'], statsPreviousDateRange('2026-04-10', '2026-04-12'), 'previous period has the same inclusive length');
assert_equals('all', statsNormalizeContentModuleFilter('definitely-not-a-module'), 'unknown content module filter falls back to all');

test_section('media collection metadata helpers');

assert_equals('archiv-akci', normalizeMediaCollectionSlug('Archiv akcí'), 'media collection slug keeps Czech diacritics normalized');
assert_equals('kolekce', normalizeMediaCollectionSlug(''), 'empty media collection slug falls back to kolekce');
assert_equals('https://creativecommons.org/licenses/by/4.0/', normalizeMediaLicenseUrl('https://creativecommons.org/licenses/by/4.0/'), 'media license URL accepts HTTPS');
assert_equals('', normalizeMediaLicenseUrl('javascript:alert(1)'), 'media license URL rejects unsafe scheme');
assert_equals(
    'missing_alt',
    mediaMetadataStatus(['mime_type' => 'image/jpeg', 'alt_text' => '', 'credit' => 'Pavel Vlček', 'license_label' => 'CC BY 4.0']),
    'image media without alt text reports missing alt'
);
assert_equals(
    'missing_credit_license',
    mediaMetadataStatus(['mime_type' => 'application/pdf', 'alt_text' => '', 'credit' => '', 'license_label' => '']),
    'non-image media without rights metadata reports missing credit or license'
);
assert_equals(
    'complete',
    mediaMetadataStatus(['mime_type' => 'image/png', 'alt_text' => 'Logo projektu', 'credit' => 'Pavel Vlček', 'license_label' => 'Vlastní licence']),
    'media with alt and rights metadata is complete'
);

test_section('RSS XML');
$xmlSample = 'Čaj "Earl Grey" & <jazz> ]]>' . chr(1) . chr(255);
$xmlEscaped = feedXml($xmlSample);
$xmlDocument = new DOMDocument();
assert_true($xmlDocument->loadXML('<item title="' . $xmlEscaped . '">' . $xmlEscaped . '</item>', LIBXML_NONET), 'RSS text and attribute parse');
$xmlExpected = 'Čaj "Earl Grey" & <jazz> ]]>' . "\u{FFFD}\u{FFFD}";
assert_equals($xmlExpected, $xmlDocument->documentElement?->getAttribute('title'), 'RSS attribute keeps quotes');
assert_equals($xmlExpected, $xmlDocument->documentElement?->textContent, 'RSS text keeps CDATA terminator and replaces invalid characters');

test_section('blog team access');
$teamBlog = ['id' => 1, 'name' => 'Blog', 'slug' => 'blog', 'team_restricted' => 1, 'created_by_user_id' => null, 'created_at' => '2025-01-01'];
$teamPerson = ['id' => 7, 'role' => 'author', 'nickname' => '', 'first_name' => '', 'last_name' => '',
    'is_superadmin' => 0, 'email' => 'writer@example.test', 'created_at' => '2025-01-01'];
$teamDirectory = [7 => $teamPerson];
$teamRoles = [7 => 'manager'];
$teamReview = blogTeamReview($teamBlog, $teamRoles, $teamDirectory);
assert_true($teamReview !== blogTeamReview(['id' => 2] + $teamBlog, $teamRoles, $teamDirectory), 'Identical teams in different blogs do not share reviews');
assert_true($teamReview !== blogTeamReview($teamBlog, [7 => 'author'], $teamDirectory), 'Roles are reviewed');
assert_true($teamReview !== blogTeamReview($teamBlog, $teamRoles, [7 => ['email' => 'different@example.test'] + $teamPerson]), 'Changed identity invalidates review');
assert_true($teamReview !== blogTeamReview(['team_restricted' => 0] + $teamBlog, $teamRoles, $teamDirectory), 'Writing policy is reviewed');
assert_equals('Uživatel #7', blogTeamName($teamPerson, false), 'No fallback to private email for a team manager');
assert_equals('Uživatel #7', blogTeamName($teamPerson, false, true), 'An unnamed account needs just one identifier');
assert_equals('Karel (ID 7)', blogTeamName(['nickname' => 'Karel'] + $teamPerson, false, true), 'Team controls disambiguate duplicate display names');
assert_equals('writer@example.test', blogTeamName($teamPerson, true), 'Account administrators can identify unnamed users');
assert_true(blogTeamSelection([], $teamDirectory, $teamRoles)['invalid'], 'Partial form does not remove a member');
assert_true(blogTeamSelection(['member_role_7' => 'unknown'], $teamDirectory, $teamRoles)['invalid'], 'Invalid unchecked role does not remove a member');
assert_false(blogTeamSelection(['member_role_7' => 'manager'], $teamDirectory, $teamRoles)['invalid'], 'Intentional removal includes the role');
assert_true(blogTeamSelection(['member_7' => ['1']], $teamDirectory, $teamRoles)['invalid'], 'Reject array checkbox values');
assert_equals(['member_role_7'], blogTeamSelection(['member_7' => '1', 'member_role_7' => []], $teamDirectory, $teamRoles)['errors'], 'Malformed role has field error');
assert_true(importedBlogRestricted(['id' => 7], [7 => true]), 'Legacy member rows preserve the restriction, not identities');
assert_true(importedBlogRestricted(['id' => 7, 'team_restricted' => '1'], []), 'Empty restricted blog stays restricted');
assert_false(importedBlogRestricted(['id' => 7], [8 => true]), 'Open legacy blog remains open');

test_section('blog cache invalidation');
foreach (['_CMS_BLOGS_CACHE', '_CMS_BLOG_MEMBERSHIPS_ENABLED_CACHE', '_CMS_BLOG_MEMBERSHIP_CACHE', '_CMS_BLOG_MEMBERSHIP_BLOG_MAP_CACHE'] as $cacheKey) {
    $GLOBALS[$cacheKey] = ['stale'];
    clearBlogCache();
    assert_false(isset($GLOBALS[$cacheKey]), 'Invalidate ' . $cacheKey . ' in the same request');
}

test_section('gallery ancestry and disabled embedded modules');
assert_equals([7, 4, 1], galleryReachableAlbumIds([1 => 4, 4 => 7, 7 => null, 2 => 3, 3 => 2, 5 => 5, 6 => 99]), 'Only albums with a complete published ancestry are reachable');
assert_equals([], galleryReachableAlbumIds([1 => 4, 4 => 7]), 'No album in a hidden branch is reachable');
assert_equals('0 fotek', galleryCountLabel(0, 'fotka', 'fotky', 'fotek'), 'Zero uses Czech plural');
assert_equals('3 fotky', galleryCountLabel(3, 'fotka', 'fotky', 'fotek'), 'Few uses Czech plural');
foreach (['Gallery', 'Form', 'Poll', 'Download', 'PodcastShow', 'Place', 'Event', 'Board'] as $embed) {
    $renderer = 'renderContent' . $embed . 'Shortcode';
    assert_equals('', $renderer('example'), $embed . ' shortcode skips disabled module without a DB lookup');
}
assert_equals('', renderContentPodcastEpisodeShortcode('example', 'first'), 'No episode from a disabled podcast');

test_section('gallery photo metadata helpers');

assert_equals(['q' => '0', 'strana' => 2], galleryAdminPhotoFilters(['q' => ' 0 ', 'strana' => '2', 'sort' => [], 'status' => 'other', 'redirect' => '/ignored']), 'Gallery return filters are typed and allow a literal zero');
assert_equals(BASE_URL . '/admin/gallery_photos.php?album_id=4', galleryAdminPhotosUrl(4, ['redirect' => '//example.test', 'album_id' => 5]), 'Gallery return stays in the selected album');
assert_equals(['q' => 'les', 'strana' => null], galleryPhotoListingQuery('les', 18), 'Photo on the first album page');
assert_equals(['q' => 'les', 'strana' => 2], galleryPhotoListingQuery('les', 19), 'Photo links follow page boundaries');
assert_equals(galleryPhotoReview(['id' => 1, 'sort_order' => 0]), galleryPhotoReview(['id' => '1', 'sort_order' => '0']), 'Gallery edit check ignores PDO numeric types');
assert_true(galleryPhotoReview(['id' => 1, 'status' => 'pending']) !== galleryPhotoReview(['id' => 1, 'status' => 'published']), 'Gallery check includes approval');
if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $galleryDb = new class ('sqlite::memory:') extends PDO {
        /** @param array<int,mixed> $options */
        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            if (!$this->inTransaction()) {
                throw new RuntimeException('Photo order queries must be transactional.');
            }
            return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
        }
    };
    $galleryDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $galleryDb->exec("CREATE TABLE cms_gallery_albums (id INTEGER, deleted_at TEXT);
        INSERT INTO cms_gallery_albums VALUES (1,NULL),(2,'yesterday');
        CREATE TABLE cms_gallery_photos (id INTEGER PRIMARY KEY, album_id INTEGER, sort_order INTEGER, deleted_at TEXT);
        INSERT INTO cms_gallery_photos VALUES (1,1,7,NULL),(2,1,7,NULL),(3,1,9,NULL),(4,1,7,'yesterday'),(5,2,7,NULL),(6,2,8,NULL);
        CREATE TRIGGER reject_move BEFORE UPDATE ON cms_gallery_photos WHEN OLD.id = 1 BEGIN SELECT RAISE(ABORT, 'fixture rejection'); END;");
    $readPositions = static fn (): array => array_map('intval', $galleryDb->query('SELECT sort_order FROM cms_gallery_photos ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    assert_equals(null, galleryMovePhoto($galleryDb, 2, 5, 6, 1, 'down'), 'No reorder in a trashed album');
    assert_equals(null, galleryMovePhoto($galleryDb, 1, 1, 5, 1, 'down'), 'No reorder across albums');
    assert_equals(null, galleryMovePhoto($galleryDb, 1, 1, 2, 1, 'up'), 'No move above the first photo');
    try {
        galleryMovePhoto($galleryDb, 1, 1, 2, 1, 'down');
        assert_true(false, 'Fixture must fail on the second update');
    } catch (PDOException $e) {
        assert_true(str_contains($e->getMessage(), 'fixture rejection'), 'Simulated failure halfway through reorder');
    }
    assert_equals(false, $galleryDb->inTransaction(), 'Failed gallery reorder rolls back');
    assert_equals([7, 7, 9, 7, 7, 8], $readPositions(), 'Order fully restored after failure');
    $galleryDb->exec('DROP TRIGGER reject_move');
    assert_equals(2, galleryMovePhoto($galleryDb, 1, 1, 2, 1, 'down'), 'Adjacent reorder with ties');
    assert_equals([1, 0, 2, 7, 7, 8], $readPositions(), 'Ties resolved without touching trash or other albums');
    assert_equals(null, galleryMovePhoto($galleryDb, 1, 1, 2, 1, 'down'), 'No replay of old order');
    unset($readPositions, $galleryDb);
}

$galleryPhotoWithAlt = [
    'id' => 10,
    'filename' => 'hodiny.jpg',
    'title' => 'Kukací hodiny',
    'slug' => 'kukaci-hodiny',
    'alt_text' => 'Kukací hodiny zavěšené na stěně.',
    'caption' => 'Hodiny po opravě',
    'credit' => 'Pavel Vlček',
    'license_label' => 'CC BY 4.0',
    'license_url' => 'https://creativecommons.org/licenses/by/4.0/',
    'taken_at' => '2026-04-01',
];
foreach (['foto.jpg', 'foto.JPEG', 'výlet 2026.png', 'foto.gif', 'foto.webp'] as $galleryFilename) {
    assert_equals($galleryFilename, galleryStoredFilename($galleryFilename), 'gallery retains a simple raster filename');
}
foreach (['', '../foto.jpg', '..\\foto.jpg', '/foto.png', 'C:\\foto.png', 'C:foto.png',
    'foto.png:stream', 'foto.php', '.htaccess', "foto\n.png", "foto\0.png", 'foto.png ', 'CON.png', 'aux.jpg'] as $galleryFilename) {
    assert_equals('', galleryStoredFilename($galleryFilename), 'gallery rejects paths, aliases and non-image references');
}
assert_equals('album', galleryArchiveSegment('..'), 'gallery ZIP parent traversal becomes an ordinary segment');
assert_equals('album', galleryArchiveSegment(' . '), 'gallery ZIP current-directory name becomes an ordinary segment');
assert_equals('Výlet 2026', galleryArchiveSegment('Výlet 2026'), 'gallery ZIP retains Czech album names');
assert_equals('C__fotky', galleryArchiveSegment('C:\\fotky'), 'gallery ZIP strips Windows drive/path punctuation');
assert_equals('_CON', galleryArchiveSegment('CON'), 'gallery ZIP neutralizes reserved Windows names');
assert_equals('a_b', galleryArchiveSegment("a\nb"), 'gallery ZIP strips control characters');
$hydratedGalleryPhoto = hydrateGalleryPhotoPresentation($galleryPhotoWithAlt);
assert_equals('Kukací hodiny zavěšené na stěně.', $hydratedGalleryPhoto['alt_text_resolved'], 'explicit gallery photo alt text wins');
assert_equals('Hodiny po opravě', $hydratedGalleryPhoto['caption_text'], 'gallery photo caption prefers explicit caption');
assert_equals('1. dubna 2026', $hydratedGalleryPhoto['taken_at_label'], 'gallery photo taken date has Czech label');
assert_equals('https://creativecommons.org/licenses/by/4.0/', normalizeGalleryLicenseUrl('https://creativecommons.org/licenses/by/4.0/'), 'gallery license URL accepts HTTPS');
assert_equals('', normalizeGalleryLicenseUrl('javascript:alert(1)'), 'gallery license URL rejects unsafe scheme');

$galleryPhotoWithoutAlt = hydrateGalleryPhotoPresentation([
    'id' => 11,
    'filename' => 'letecky-den.jpg',
    'title' => '',
    'slug' => 'letecky-den',
    'caption' => 'Letadlo při průletu nad letištěm.',
]);
assert_equals('Letadlo při průletu nad letištěm.', $galleryPhotoWithoutAlt['alt_text_resolved'], 'gallery photo alt falls back to caption');
assert_equals('Letadlo při průletu nad letištěm.', $galleryPhotoWithoutAlt['label'], 'gallery label uses caption before filename');
$unnamedPhoto = ['id' => 12, 'filename' => 'technical_123.png', 'title' => ' '];
assert_equals('Fotografie č. 12', galleryPhotoAltText($unnamedPhoto), 'unnamed photo never reads a storage filename');
assert_equals('Most', galleryPhotoLabel($unnamedPhoto + ['alt_text' => 'Most']), 'gallery label uses available alternative');
assert_equals('Pohled', galleryPhotoLabel($unnamedPhoto + ['caption' => 'Pohled', 'alt_text' => 'Most']), 'caption takes precedence in link title');

$galleryPhotoStructuredData = galleryPhotoStructuredData($hydratedGalleryPhoto, [
    'id' => 2,
    'name' => 'Album test',
    'slug' => 'album-test',
]);
assert_contains('"caption":"Hodiny po opravě"', $galleryPhotoStructuredData, 'gallery structured data contains caption');
assert_contains('"creditText":"Pavel Vlček"', $galleryPhotoStructuredData, 'gallery structured data contains credit');
assert_contains('"license":"https://creativecommons.org/licenses/by/4.0/"', $galleryPhotoStructuredData, 'gallery structured data contains license URL');

test_section('normalizeHttpMethods()');

assert_equals(['GET', 'POST'], normalizeHttpMethods(['get', ' POST ', 'GET']), 'method normalizer trims, uppercases and deduplicates');
assert_equals(['PATCH'], normalizeHttpMethods(['', 'get-post', '123', ' PATCH ']), 'method normalizer ignores invalid tokens');
assert_equals(['GET'], normalizeHttpMethods([]), 'method normalizer falls back to GET');
assert_equals(['HEAD', 'OPTIONS'], normalizeHttpMethods(['head', 'options']), 'method normalizer keeps uncommon valid methods');

test_section('rateLimitKey()');

assert_equals(hash('sha256', '127.0.0.1|login'), rateLimitKey('login', '127.0.0.1'), 'IP rate-limit key format preserved');
assert_equals(64, strlen(rateLimitKey('login_email', 'subject:admin@example.test')), 'rate-limit key is fixed-length hash');
assert_false(
    rateLimitKey('login', '127.0.0.1') === rateLimitKey('login_email', 'subject:admin@example.test'),
    'IP and subject rate-limit keys do not collide'
);
assert_equals(300, rateLimitRetryAfter(300), 'rate-limit Retry-After keeps the configured window');
assert_equals(1, rateLimitRetryAfter(0), 'rate-limit Retry-After never drops below one second');

// ─── 5. Request ID and structured logs ──────────────────────────────────────

test_section('Request ID and structured logs');

$GLOBALS['_KORA_REQUEST_ID'] = null;
$_SERVER['HTTP_X_REQUEST_ID'] = 'request-1234';
assert_equals('request-1234', koraRequestId(), 'valid incoming request ID accepted');
assert_equals('request-1234', koraRequestId(), 'request ID is stable within one request');

$GLOBALS['_KORA_REQUEST_ID'] = null;
$_SERVER['HTTP_X_REQUEST_ID'] = '../bad';
$generatedRequestId = koraRequestId();
assert_true(preg_match('/\A[a-f0-9]{24}\z/', $generatedRequestId) === 1, 'invalid incoming request ID is replaced');

assert_equals('[array:2]', koraLogValue(['a' => 1, 'b' => 2]), 'array log context summarized');
assert_equals('RuntimeException (42)', koraLogValue(new RuntimeException('Soukromá zpráva', 42)), 'logs keep exception type and code only');
$errorHtml = koraErrorPageHtml('Chyba <x>', 'A & B <script>', true);
assert_contains('<h1>Chyba &lt;x&gt;</h1>', $errorHtml, 'error page escapes its heading');
assert_contains('A &amp; B &lt;script&gt;', $errorHtml, 'error page escapes its message');
assert_contains('href="' . BASE_URL . '/admin/index.php"', $errorHtml, 'admin error offers a fixed admin target');
assert_contains('href="' . BASE_URL . '/"', koraErrorPageHtml('Chyba', 'Popis', false), 'public error offers a fixed home target');

$GLOBALS['_KORA_REQUEST_ID'] = 'json-test-id';
$jsonResponsePayload = json_decode(jsonResponsePayload(['status' => 'ok', 'message' => 'Příliš žluťoučký kůň']), true);
assert_equals('ok', $jsonResponsePayload['status'] ?? null, 'JSON response payload keeps status');
assert_equals('Příliš žluťoučký kůň', $jsonResponsePayload['message'] ?? null, 'JSON response payload preserves UTF-8 text');
assert_equals('json-test-id', $jsonResponsePayload['request_id'] ?? null, 'JSON response payload adds request ID');

$jsonResponsePayloadWithoutRequestId = json_decode(jsonResponsePayload(['status' => 'ok'], false), true);
assert_false(array_key_exists('request_id', is_array($jsonResponsePayloadWithoutRequestId) ? $jsonResponsePayloadWithoutRequestId : []), 'JSON response payload can omit request ID');

unset($_SERVER['HTTP_X_REQUEST_ID']);
$GLOBALS['_KORA_REQUEST_ID'] = null;

// ─── 6. SQL backup identifier helpers ───────────────────────────────────────

test_section('SQL backup identifiers');

assert_true(koraSqlIdentifierAllowed('cms_articles'), 'CMS table identifier allowed');
assert_true(koraSqlIdentifierAllowed('cms_2026_backup'), 'alphanumeric underscore identifier allowed');
assert_false(koraSqlIdentifierAllowed('cms-users'), 'hyphenated identifier rejected');
assert_false(koraSqlIdentifierAllowed('cms_users;DROP'), 'SQL fragment identifier rejected');
assert_equals('`cms_articles`', koraSqlQuoteIdentifier('cms_articles'), 'identifier quoted with backticks');
assert_equals('`id`, `title`', koraSqlQuoteIdentifierList(['id', 'title']), 'identifier list quoted');

if (!class_exists('KoraBackupQuoteTestPdo')) {
    class KoraBackupQuoteTestPdo extends PDO
    {
        public function __construct()
        {
        }

        public function quote(string $string, int $type = PDO::PARAM_STR): string|false
        {
            return "'" . str_replace("'", "''", $string) . "'";
        }
    }
}

$backupQuotePdo = new KoraBackupQuoteTestPdo();
assert_equals('NULL', koraSqlQuoteValue($backupQuotePdo, null), 'backup SQL NULL value preserved');
assert_equals("'O''Brien'", koraSqlQuoteValue($backupQuotePdo, "O'Brien"), 'backup SQL string value quoted through PDO');

$invalidIdentifierRejected = false;
try {
    koraSqlQuoteIdentifier('cms_users`evil');
} catch (InvalidArgumentException $e) {
    $invalidIdentifierRejected = true;
}
assert_true($invalidIdentifierRejected, 'invalid quoted identifier throws');

// ─── 7. Upload helpers ─────────────────────────────────────────────────────

test_section('Upload helpers');

assert_false(koraUploadHasFile([]), 'empty upload field has no file');
assert_false(koraUploadHasFile(['name' => '', 'error' => UPLOAD_ERR_NO_FILE]), 'UPLOAD_ERR_NO_FILE has no file');
assert_true(koraUploadHasFile(['name' => 'soubor.txt', 'error' => UPLOAD_ERR_OK]), 'UPLOAD_ERR_OK with name has file');
assert_equals('jpg', koraUploadSanitizeExtension('fotka.JPG'), 'safe extension normalized');
assert_equals('', koraUploadSanitizeExtension('soubor.bad-ext'), 'unsafe extension rejected');
assert_true(koraUploadMimeIsSvg('image/svg+xml'), 'SVG MIME detected');
assert_equals('vtt', mediaAllowedMimeMap()['text/vtt'] ?? '', 'media library accepts WebVTT caption files');

$uploadTmp = tempnam(sys_get_temp_dir(), 'kora-upload-test-');
file_put_contents($uploadTmp, 'hello');
$uploadInspection = koraInspectUploadedFile(
    [
        'name' => 'Dokument.TXT',
        'tmp_name' => $uploadTmp,
        'size' => filesize($uploadTmp),
        'error' => UPLOAD_ERR_OK,
    ],
    [
        'require_uploaded_file' => false,
        'allowed_mime_map' => ['text/plain' => 'txt'],
        'max_bytes' => 1024,
    ]
);
assert_true((bool)($uploadInspection['ok'] ?? false), 'valid local test upload accepted when upload check disabled');
assert_equals('Dokument.TXT', $uploadInspection['original_name'] ?? '', 'original upload name preserved');
assert_equals('txt', $uploadInspection['extension'] ?? '', 'extension comes from MIME allowlist');

$tooLargeUpload = koraInspectUploadedFile(
    [
        'name' => 'Dokument.TXT',
        'tmp_name' => $uploadTmp,
        'size' => filesize($uploadTmp),
        'error' => UPLOAD_ERR_OK,
    ],
    [
        'require_uploaded_file' => false,
        'max_bytes' => 2,
        'too_large_error' => 'too-large',
    ]
);
assert_false((bool)($tooLargeUpload['ok'] ?? false), 'too large upload rejected');
assert_equals('too-large', $tooLargeUpload['error'] ?? '', 'too large upload returns configured error');

$invalidTargetUpload = koraStoreInspectedUpload($uploadInspection, sys_get_temp_dir(), '../evil.txt');
assert_false((bool)($invalidTargetUpload['ok'] ?? false), 'unsafe target filename rejected before move');
@unlink($uploadTmp);

// ─── 7. slugify() ───────────────────────────────────────────────────────────

test_section('slugify()');

assert_equals('hello-world', slugify('Hello World'), 'basic ASCII lowercase');
assert_equals('prilis-zlutoucky-kun', slugify('Příliš žluťoučký kůň'), 'Czech diacritics transliterated');
assert_equals('foo-bar-baz', slugify('foo@bar!baz'), 'special chars become hyphens');
assert_equals('hello', slugify('---hello---'), 'leading/trailing hyphens stripped');
assert_equals('a-b-c', slugify('a   b   c'), 'multiple spaces become single hyphen');
assert_equals('', slugify(''), 'empty string');
assert_equals('article-42', slugify('Article 42'), 'numbers preserved');
assert_equals('cestina', slugify('ČEŠTINA'), 'uppercase Czech chars');

// Rozšířená diakritika (nové z quality review)
assert_equals('laska', slugify('Láska'), 'Slovak l with caron');
assert_equals('strasse', slugify('Straße'), 'German eszett');
assert_equals('aerger', slugify('Ärger'), 'German umlaut ae');

// ─── 6. formatCzechDate() ───────────────────────────────────────────────────

test_section('Publication time before and after cron');

$publicationCases = [
    ['2026-01-31 16:00:00', null, '2026-01-31 16:00:00'],
    ['2026-01-31 16:00:00', '2026-02-01 09:00:00', '2026-02-01 09:00:00'],
    ['2026-02-01 09:00:00', '2026-01-31 16:00:00', '2026-02-01 09:00:00'],
    ['2026-02-01 09:00:00', '2026-02-01 09:00:00', '2026-02-01 09:00:00'],
];
$publicationQuery = null;
if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $publicationDb = new PDO('sqlite::memory:');
    $publicationQuery = $publicationDb->prepare(
        'SELECT ' . contentPublicationDateSql('p') . ', ' . contentModifiedDateSql('p')
        . ' FROM (SELECT ? AS created_at, ? AS publish_at, ? AS updated_at) p'
    );
}
foreach ($publicationCases as [$created, $planned, $expectedDate]) {
    assert_equals($expectedDate, contentPublicationDate(['created_at' => $created, 'publish_at' => $planned]), 'Effective publication date');
    if ($publicationQuery instanceof PDOStatement) {
        foreach ([null, '2025-12-05 11:00:00', '2026-02-02 12:00:00'] as $edited) {
            $publicationQuery->execute([$created, $planned, $edited]);
            assert_equals(
                [$expectedDate, max($expectedDate, (string)$edited)],
                $publicationQuery->fetch(PDO::FETCH_NUM),
                'SQL display date matches PHP and last change is not earlier than publication'
            );
        }
    }
}

test_section('formatCzechDate()');

assert_equals('15. ledna 2024, 10:30', formatCzechDate('2024-01-15 10:30:00'), 'standard datetime January');
assert_equals('25. prosince 2024, 00:00', formatCzechDate('2024-12-25 00:00:00'), 'December date');
assert_equals('', formatCzechDate(''), 'empty string returns empty (bugfix)');
assert_equals('not-a-date', formatCzechDate('not-a-date'), 'invalid date returns escaped input');

// ─── 7. readingTime() ───────────────────────────────────────────────────────

test_section('readingTime()');

assert_equals(1, readingTime(''), 'empty text = 1 min');
assert_equals(1, readingTime('hello'), 'single word = 1 min');
assert_equals(1, readingTime(str_repeat('word ', 200)), '200 words = 1 min');
assert_equals(2, readingTime(str_repeat('word ', 400)), '400 words = 2 min');
assert_equals(
    'přibližná doba čtení 1 min, přečteno 3 krát',
    articleReadingMeta('krátký článek', 3),
    'articleReadingMeta uses descriptive public copy'
);
assert_equals('1 novinka', newsCountLabel(1), 'news count singular');
assert_equals('3 novinky', newsCountLabel(3), 'news count plural 2-4');
assert_equals('12 novinek', newsCountLabel(12), 'news count plural teen');
assert_equals('25 novinek', newsCountLabel(25), 'news count plural many');
assert_equals('vse', normalizeAuthorContentType(''), 'empty author content filter falls back to all');
assert_equals('clanky', normalizeAuthorContentType('Články'), 'author content filter accepts Czech label');
assert_equals('novinky', normalizeAuthorContentType('novinky'), 'author content filter accepts news');
assert_equals('vse', normalizeAuthorContentType('externi'), 'invalid author content filter falls back to all');
assert_equals([12, 9, 7], normalizeRelatedArticleIds(['12', 9, 9, 0, -1, '7'], 0), 'related article IDs are positive and deduplicated');
assert_equals([5, 8], normalizeRelatedArticleIds([5, 10, '8', 10], 10), 'related article IDs exclude the current article');
assert_equals('serie-o-zpivajicich-hodinach', blogSeriesSlug('Série o zpívajících hodinách'), 'blog series slug normalizes Czech titles');
assert_equals([12, 9, 7], normalizeBlogSeriesIds(['12', 9, 9, 0, -1, '7']), 'blog series IDs are positive and deduplicated');

$emptyToc = buildBlogArticleTableOfContents('<p>Krátký článek bez nadpisu.</p>');
assert_equals([], $emptyToc['items'], 'article TOC stays empty without headings');
assert_equals('<p>Krátký článek bez nadpisu.</p>', $emptyToc['html'], 'article TOC keeps content without headings unchanged');

$singleToc = buildBlogArticleTableOfContents('<h2>První část</h2><p>Text.</p>');
assert_equals([['level' => 2, 'id' => 'prvni-cast', 'title' => 'První část']], $singleToc['items'], 'article TOC extracts a single h2 heading');
assert_contains('<h2 id="prvni-cast">První část</h2>', $singleToc['html'], 'article TOC adds an id to h2');

$duplicateToc = buildBlogArticleTableOfContents('<h2>První část</h2><h3>První část</h3>');
assert_equals('prvni-cast-2', $duplicateToc['items'][1]['id'] ?? '', 'article TOC deduplicates generated heading ids');
assert_contains('<h3 id="prvni-cast-2">První část</h3>', $duplicateToc['html'], 'article TOC writes deduplicated h3 id');

$manualIdToc = buildBlogArticleTableOfContents('<h2 id="vlastni-kotva">Ruční nadpis</h2><h3 class="sr-only">Skrytý nadpis</h3><h2> </h2>');
assert_equals([['level' => 2, 'id' => 'vlastni-kotva', 'title' => 'Ruční nadpis']], $manualIdToc['items'], 'article TOC preserves manual ids and ignores hidden or empty headings');
assert_contains('<h2 id="vlastni-kotva">Ruční nadpis</h2>', $manualIdToc['html'], 'article TOC keeps manual heading id unchanged');

assert_equals(
    '3 články, 2 novinky',
    authorContentSummaryLabel([
        'article_count' => 3,
        'news_count' => 2,
        'articles_enabled' => true,
        'news_enabled' => true,
    ]),
    'author content summary combines enabled content types'
);
assert_equals(
    '4 články',
    authorContentSummaryLabel([
        'article_count' => 4,
        'news_count' => 2,
        'articles_enabled' => true,
        'news_enabled' => false,
    ]),
    'author content summary hides disabled modules'
);

// ─── 8. paginateArray() ────────────────────────────────────────────────────

test_section('paginateArray()');

$p = paginateArray(100, 10, 1);
assert_equals(10, $p['perPage'], 'perPage = 10');
assert_equals(100, $p['total'], 'total = 100');
assert_equals(10, $p['totalPages'], 'totalPages = 10');
assert_equals(1, $p['page'], 'page = 1');
assert_equals(0, $p['offset'], 'offset = 0');

$p = paginateArray(25, 10, 99);
assert_equals(3, $p['page'], 'page clamped to max');

$p = paginateArray(25, 10, 0);
assert_equals(1, $p['page'], 'page clamped to 1 when 0');

$p = paginateArray(0, 10, 1);
assert_equals(0, $p['total'], 'zero items');
assert_equals(1, $p['totalPages'], 'zero items = 1 page');

$p = paginateArray(10, 0, 1);
assert_equals(1, $p['perPage'], 'perPage 0 treated as 1');

$p = paginateArray(-5, 10, 1);
assert_equals(0, $p['total'], 'negative total treated as 0');

require_once dirname(__DIR__) . '/lib/comments.php';
test_section('commentReviewSelection()');
$displayedStates = [5 => 'pending', 3 => 'approved', 8 => 'spam'];
assert_equals([3 => 'approved', 5 => 'pending'], commentReviewSelection(['5', '3'], $displayedStates), 'review selects displayed IDs in lock order');
foreach ([[5, 5], ['5x'], [3, 0], [3, 4], [[5]], ['+5'], [true], ['5.0'], '5'] as $badSelection) {
    assert_equals([], commentReviewSelection($badSelection, $displayedStates), 'invalid selection is rejected in full');
}
assert_equals([], commentReviewSelection([5], [5 => 'unknown']), 'unknown state cannot become pending');
assert_equals([], commentReviewSelection([5], [5 => ['pending']]), 'nested state rejected');
assert_equals([], commentReviewSelection(range(1, 21), array_fill(1, 21, 'pending')), 'bulk selection limited to one page');

test_section('renderPager()');

$discussionPager = renderPager(2, 4, '/blog/post?', 'Diskuse', fragment: 'komentare-nadpis');
assert_equals(5, substr_count($discussionPager, '#komentare-nadpis"'), 'discussion pager anchors previous, next and numbered links');
assert_true(str_contains($discussionPager, 'strana=3#komentare-nadpis'), 'page parameter precedes fragment');
assert_false(str_contains(renderPager(2, 3, '/items?', 'Items'), '#'), 'default pagination does not add a fragment');

$pagerHtml = renderPager(2, 3, '/items?', 'Strankovani testu', 'Predchozi', 'Dalsi');
assert_contains('class="sr-only">Strankovani testu</h2>', $pagerHtml, 'pager renders a real hidden heading');
assert_contains('<nav aria-labelledby="pager-heading-', $pagerHtml, 'pager nav is labelled by heading');
assert_false(str_contains($pagerHtml, '<nav aria-label='), 'pager no longer uses aria-label-only nav');
assert_contains('rel="prev"', $pagerHtml, 'pager keeps previous relation');
assert_contains('rel="next"', $pagerHtml, 'pager keeps next relation');
assert_contains('class="sr-only">Stránkování</h2>', renderPager(1, 2, '/items?', ''), 'pager uses fallback heading when label is empty');
assert_equals('', renderPager(1, 1, '/items?', 'Strankovani testu'), 'single-page pager stays empty');
assert_contains('aria-label="Stránka 3 z 3"', $pagerHtml, 'pager identifies numeric destinations');
assert_contains('aria-current="page"><span class="sr-only">Stránka </span>2', $pagerHtml, 'pager announces current page');
$longPager = renderPager(500000, 1000000, '/items?q=0&', 'Dlouhý seznam');
assert_true(substr_count($longPager, '<a ') <= 10, 'pager bounds the number of focus stops');
assert_equals(2, substr_count($longPager, '&hellip;'), 'pager collapses both long gaps');
foreach ([1, 499999, 500001, 1000000] as $destination) {
    assert_contains('/items?q=0&amp;strana=' . $destination . '"', $longPager, 'pager keeps filters on page ' . $destination);
}
assert_false(str_contains(renderPager(-1, 10, '?', ''), 'rel="prev"'), 'first page has no previous link');
assert_false(str_contains(renderPager(20, 10, '?', ''), 'rel="next"'), 'last page has no next link');
assert_equals(0, substr_count(renderPager(5, 9, '?', ''), '&hellip;'), 'short lists retain all links');

test_section('Spreadsheet CSV export');
foreach ([',', ';'] as $separator) {
    $stream = fopen('php://memory', 'w+b');
    $quoted = "Řádek; s čárkou, uvozovkou \\\" a koncem\nřádku";
    writeAdminCsvRow($stream, [$quoted, '=text', ' +420', "\t@text", '-text', -12, '0', ''], $separator);
    rewind($stream);
    assert_equals(
        [$quoted, "'=text", "' +420", "'\t@text", "'-text", '-12', '0', ''],
        fgetcsv($stream, 0, $separator, '"', ''),
        'CSV keeps fields intact, protects text, and retains signed numbers: ' . $separator
    );
    fclose($stream);
}

test_section('News and poll navigation');
(static function (): void {
    $q = '0';
    $page = 2;
    $pages = $totalPages = 3;
    $pager_base_url = '?q=0&';
    $row = ['id' => 73, 'created_at' => '2026-01-02 12:00:00'];
    $items = [$row + ['title' => 'Novinka 0 & 1', 'slug' => 'novinka-0']];
    ob_start();
    require dirname(__DIR__) . '/themes/default/views/modules/news-index.php';
    $html = (string)ob_get_clean();
    assert_contains('Zobrazit novinku<span class="sr-only">: Novinka 0 &amp; 1</span>', $html, 'news link includes the escaped title');
    assert_contains('strana=1" rel="prev"><span aria-hidden="true">&larr;</span> Novější', $html, 'previous news page is newer');
    assert_contains('strana=3" rel="next">Starší', $html, 'next news page is older');

    $poll = null;
    $polls = [$row + ['question' => 'Anketa 0', 'public_path' => '/polls/anketa-0']];
    foreach ([false, true] as $archiv) {
        ob_start();
        require dirname(__DIR__) . '/themes/default/views/modules/polls-index.php';
        $html = (string)ob_get_clean();
        assert_contains('polls/index.php?' . ($archiv ? '' : 'archiv=1&amp;') . 'q=0"', $html, 'poll tabs retain zero query');
        assert_contains('polls/index.php?' . ($archiv ? 'archiv=1&amp;' : '') . 'q=0&amp;strana=3"', $html, 'poll pager retains zero query');
    }
})();

test_section('Author and comment email privacy');
$privateAccount = ['email' => 'private-login@example.test', 'author_slug' => 'redaktor', 'role' => 'author', 'author_public_enabled' => 1];
assert_equals('autor', authorSlugCandidate($privateAccount), 'login does not seed a public slug');
assert_equals('Autor', authorDisplayName(['email' => $privateAccount['email']]), 'private profile has neutral fallback');
assert_equals('Autor: redaktor', authorDisplayName($privateAccount), 'public fallback uses only a published slug');
assert_equals('Redakce', authorDisplayName($privateAccount + ['nickname' => 'Redakce']), 'nickname takes precedence');
assert_equals($privateAccount['email'], hydrateAuthorPresentation($privateAccount)['email'], 'admin account retains email for 2FA');
assert_true(commentEmailMatchesAccount(' Reader@example.test ', 'reader@example.test'), 'verified account address matches');
assert_false(commentEmailMatchesAccount('', ''), 'missing addresses do not confer trust');
assert_false(commentEmailMatchesAccount('invalid', 'invalid'), 'invalid addresses do not confer trust');
assert_false(commentEmailMatchesAccount('other@example.test', 'reader@example.test'), 'different account cannot borrow history');

// ─── 9. formatFileSize() ───────────────────────────────────────────────────

test_section('formatFileSize()');

assert_equals('500 B', formatFileSize(500), 'bytes range');
assert_equals('1 kB', formatFileSize(1024), '1 kilobyte');
assert_equals('2 kB', formatFileSize(2048), '2 kilobytes');
assert_equals('1 MB', formatFileSize(1048576), '1 megabyte');
assert_equals('0 B', formatFileSize(0), 'zero bytes');

// ─── 10. storedFileContentDisposition() ─────────────────────────────────────

test_section('storedFileContentDisposition()');

assert_equals(
    'inline; filename="soubor_s_mezerou.pdf"; filename*=UTF-8\'\'soubor%20s%20mezerou.pdf',
    storedFileContentDisposition('inline', 'soubor s mezerou.pdf'),
    'inline disposition keeps ASCII fallback and UTF-8 filename'
);
assert_contains(
    "filename*=UTF-8''%C5%BElu%C5%A5ou%C4%8Dk%C3%BD%20k%C5%AF%C5%88.pdf",
    storedFileContentDisposition('attachment', 'žluťoučký kůň.pdf'),
    'Czech filename preserved through RFC 5987 filename*'
);
assert_equals(
    'attachment; filename="soubor.pdf"; filename*=UTF-8\'\'soubor.pdf',
    storedFileContentDisposition('bad disposition', 'soubor.pdf'),
    'unknown disposition falls back to attachment'
);

test_section('stored file conditional validators');

$testStoredFileEtag = storedFileEtag(__FILE__, 1234, 1700000000);
assert_true(
    str_starts_with($testStoredFileEtag, 'W/"')
        && str_ends_with($testStoredFileEtag, '"')
        && str_contains($testStoredFileEtag, dechex(1700000000) . '-' . dechex(1234)),
    'stored file ETag is weak and includes stable file metadata'
);
assert_equals(
    'Tue, 14 Nov 2023 22:13:20 GMT',
    storedFileHttpDate(1700000000),
    'stored file HTTP date is GMT formatted'
);
assert_true(
    storedFileIfNoneMatchMatches('W/"abc"', '"abc"'),
    'weak and strong ETag validators compare by opaque value'
);
assert_true(
    storedFileIfNoneMatchMatches('W/"abc"', 'W/"other", W/"abc"'),
    'If-None-Match list matches any candidate'
);
assert_true(
    storedFileIfNoneMatchMatches('W/"abc"', '*'),
    'If-None-Match wildcard matches stored file ETag'
);
assert_false(
    storedFileIfNoneMatchMatches('W/"abc"', 'W/"other"'),
    'different If-None-Match value does not match'
);

$previousIfNoneMatch = $_SERVER['HTTP_IF_NONE_MATCH'] ?? null;
$previousIfModifiedSince = $_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? null;
try {
    $_SERVER['HTTP_IF_NONE_MATCH'] = 'W/"abc"';
    unset($_SERVER['HTTP_IF_MODIFIED_SINCE']);
    assert_true(
        storedFileRequestValidatorsMatch('W/"abc"', 1700000000),
        'request validators match If-None-Match'
    );

    $_SERVER['HTTP_IF_NONE_MATCH'] = 'W/"other"';
    $_SERVER['HTTP_IF_MODIFIED_SINCE'] = storedFileHttpDate(1800000000);
    assert_false(
        storedFileRequestValidatorsMatch('W/"abc"', 1700000000),
        'non-matching If-None-Match takes precedence over If-Modified-Since'
    );

    unset($_SERVER['HTTP_IF_NONE_MATCH']);
    $_SERVER['HTTP_IF_MODIFIED_SINCE'] = storedFileHttpDate(1700000000);
    assert_true(
        storedFileRequestValidatorsMatch('W/"abc"', 1700000000),
        'request validators match current If-Modified-Since'
    );

    $_SERVER['HTTP_IF_MODIFIED_SINCE'] = storedFileHttpDate(1600000000);
    assert_false(
        storedFileRequestValidatorsMatch('W/"abc"', 1700000000),
        'stale If-Modified-Since does not match'
    );
} finally {
    if ($previousIfNoneMatch === null) {
        unset($_SERVER['HTTP_IF_NONE_MATCH']);
    } else {
        $_SERVER['HTTP_IF_NONE_MATCH'] = $previousIfNoneMatch;
    }
    if ($previousIfModifiedSince === null) {
        unset($_SERVER['HTTP_IF_MODIFIED_SINCE']);
    } else {
        $_SERVER['HTTP_IF_MODIFIED_SINCE'] = $previousIfModifiedSince;
    }
}

// ─── 10. mailSanitizeHeaderValue() ─────────────────────────────────────────

test_section('mailSanitizeHeaderValue()');

assert_equals('test Bcc: evil@hacker.com', mailSanitizeHeaderValue("test\r\nBcc: evil@hacker.com"), 'CRLF stripped (header injection prevention)');
assert_equals('Hello World', mailSanitizeHeaderValue('Hello World'), 'clean value passes through');
assert_equals('', mailSanitizeHeaderValue(''), 'empty string');

// ─── 11. SEO canonical URL ─────────────────────────────────────────────────

test_section('seoCanonicalUrl()');

$oldHttps = $_SERVER['HTTPS'] ?? null;
$oldHttpHost = $_SERVER['HTTP_HOST'] ?? null;
$_SERVER['HTTPS'] = 'on';
$_SERVER['HTTP_HOST'] = 'example.test';

assert_equals('https://example.test/clanek', seoCanonicalUrl('/clanek'), 'relative path converted to absolute canonical URL');
assert_equals('https://example.com/clanek?strana=2', seoCanonicalUrl('https://example.com/clanek?strana=2#cast'), 'absolute canonical URL keeps query and drops fragment');
assert_equals('', seoCanonicalUrl('javascript:alert(1)'), 'unsafe canonical URL rejected');
assert_equals('', seoCanonicalUrl('//example.com/clanek'), 'protocol-relative canonical URL rejected');
assert_equals('', seoCanonicalUrl('https://user:pass@example.com/clanek'), 'canonical URL with credentials rejected');
assert_equals('', seoCanonicalUrl("https://example.com/clanek\nSet-Cookie: evil=1"), 'canonical URL with control characters rejected');
assert_contains('<link rel="canonical" href="https://example.com/clanek">', seoMeta(['url' => 'https://example.com/clanek']), 'seoMeta renders canonical link');
assert_contains('<meta property="og:url" content="https://example.test/index.php">', seoMeta(['url' => '/index.php']), 'seoMeta converts relative og:url to absolute URL');
assert_contains('<meta property="og:image" content="https://example.test/uploads/articles/foto.jpg">', seoMeta(['image' => '/uploads/articles/foto.jpg']), 'seoMeta converts relative og:image to absolute URL');
assert_contains('<meta property="og:image:width" content="1200">', seoMeta(['image' => '/uploads/articles/foto.jpg', 'image_width' => 1200, 'image_height' => 630, 'image_type' => 'image/jpeg', 'image_alt' => 'Popis obrázku']), 'seoMeta renders explicit og:image width');
assert_contains('<meta property="og:image:height" content="630">', seoMeta(['image' => '/uploads/articles/foto.jpg', 'image_width' => 1200, 'image_height' => 630, 'image_type' => 'image/jpeg', 'image_alt' => 'Popis obrázku']), 'seoMeta renders explicit og:image height');
assert_contains('<meta property="og:image:type" content="image/jpeg">', seoMeta(['image' => '/uploads/articles/foto.jpg', 'image_width' => 1200, 'image_height' => 630, 'image_type' => 'image/jpeg', 'image_alt' => 'Popis obrázku']), 'seoMeta renders explicit og:image MIME type');
assert_contains('<meta property="og:image:alt" content="Popis obrázku">', seoMeta(['image' => '/uploads/articles/foto.jpg', 'image_width' => 1200, 'image_height' => 630, 'image_type' => 'image/jpeg', 'image_alt' => 'Popis obrázku']), 'seoMeta renders og:image alt text');
assert_contains('<meta property="og:updated_time" content="2026-05-18T12:00:00+00:00">', seoMeta(['updated_time' => '2026-05-18 12:00:00 UTC']), 'seoMeta renders Open Graph update time');
assert_contains('<meta name="twitter:card" content="summary_large_image">', seoMeta(['image' => '/uploads/articles/foto.jpg']), 'seoMeta uses large twitter card when image exists');
assert_contains('<meta name="twitter:title" content="Titulek článku">', seoMeta(['title' => 'Titulek článku']), 'seoMeta renders twitter title');
$structuredDataHtml = structuredDataScript([
    '@context' => 'https://schema.org',
    '@type' => 'Thing',
    'name' => 'Žluťoučký kůň',
]);
assert_contains('<script type="application/ld+json" nonce="', $structuredDataHtml, 'structuredDataScript renders CSP nonce');
assert_contains('"@type":"Thing"', $structuredDataHtml, 'structuredDataScript renders JSON-LD payload');
assert_false(str_contains($structuredDataHtml, '<script type="application/ld+json">'), 'structuredDataScript does not render raw non-nonced script');
$structuredText = ['name' => 'Návod <ukázka> & popis', 'description' => 'Konec značky </script> v textu', 'url' => 'https://example.test/a/b'];
$structuredHtml = structuredDataScript($structuredText);
assert_equals(2, substr_count($structuredHtml, '<'), 'Only the JSON-LD wrapper produces HTML tags');
assert_contains('https://example.test/a/b', $structuredHtml, 'JSON-LD keeps readable URLs');
assert_equals($structuredText, json_decode(strip_tags($structuredHtml), true), 'JSON-LD round-trips markup as data');

test_section('recipe catalog and EPUB helpers');

assert_equals(
    ['vegan', 'gluten_free'],
    normalizeRecipeSelection(['vegan', 'unknown', 'gluten_free', 'vegan'], recipeDietaryFlagDefinitions()),
    'recipe dietary selections keep only known unique values'
);
assert_equals(
    ['1', '7'],
    normalizeRecipeSelection(['1', '15', '7', '1'], recipeAllergenDefinitions()),
    'recipe allergen selections keep valid numeric keys as strings'
);
assert_equals(12, recipeNullablePositiveInt('12'), 'recipe positive integer accepts exact whole number');
assert_equals(null, recipeNullablePositiveInt('0'), 'recipe positive integer rejects zero');
assert_equals(null, recipeNullablePositiveInt('12,5'), 'recipe positive integer rejects decimal estimates');
assert_equals('1.5000', recipeNullableQuantity('1,5'), 'recipe quantity accepts exact Czech decimal input');
assert_equals(null, recipeNullableQuantity('asi 2'), 'recipe quantity rejects textual estimates');
assert_equals('1,5', recipeQuantityLabel('1.5000'), 'recipe quantity label uses Czech decimal separator');
assert_equals('0,000001', recipeQuantityLabel(0.000001), 'recipe quantity label keeps very small scaled values');
assert_equals('9999999999,99', recipeQuantityLabel(9999999999.99), 'recipe quantity label keeps large scaled values');
assert_equals(
    '250 g',
    recipeIngredientAmountLabel(['quantity_min' => '250.0000', 'quantity_max' => null, 'unit' => 'g']),
    'recipe exact ingredient quantity has a readable unit separator'
);
assert_equals(
    '375–450 g',
    recipeIngredientAmountLabel(
        ['quantity_min' => '250.0000', 'quantity_max' => '300.0000', 'unit' => 'g'],
        4,
        6
    ),
    'recipe quantity range scales deterministically by servings'
);
assert_equals(
    'podle chuti',
    recipeIngredientAmountLabel(['amount' => 'podle chuti'], 4, 8),
    'recipe textual amount stays unchanged while scaling'
);
assert_true(
    recipeIngredientIsScalable(['quantity_min' => '2.0000']),
    'recipe ingredient with exact quantity is scalable'
);
assert_false(
    recipeIngredientIsScalable(['amount' => 'podle chuti']),
    'recipe textual ingredient is not guessed as scalable'
);
assert_equals(6, recipeRequestedServings('6', 4), 'recipe servings accepts explicit public selection');
assert_equals(4, recipeRequestedServings('101', 4), 'recipe servings falls back above the public limit');
assert_equals(250, recipeRequestedServings(null, 250), 'large recipe retains original servings');
assert_equals(250, recipeRequestedServings(['6'], 250), 'malformed servings retain original');
assert_equals(10000, recipeServingsLimit(10000), 'maximum editor servings can be displayed');
assert_equals(50, count(normalizeRecipeShoppingSelection(array_fill(1, 51, 4))), 'shopping list limit');
assert_equals(['q' => 'oves', 'strana' => 3], recipeListingParams(['q' => ' oves ', 'porce' => 5, 'strana' => '3', 'dieta' => [[]]]), 'listing preserves only valid filters');
assert_equals(false, recipeIsPubliclyVisible(['status' => 'published', 'category_is_active' => 0]), 'disabled category hides a published recipe');
assert_equals(90, recipeMaximumMinutes('90'), 'recipe maximum time accepts exact minutes');
assert_equals(null, recipeMaximumMinutes('1500'), 'recipe maximum time rejects values above one day');
assert_equals(
    [12 => 4, 15 => 8],
    normalizeRecipeShoppingSelection(['12' => '4', 'bad' => 2, '15' => '8', '16' => '0']),
    'recipe shopping selection keeps valid recipe and servings pairs'
);
assert_equals('/recipes/nakupni-seznam', recipeShoppingPublicPath(), 'recipe shopping path is canonical');
assert_equals(null, recipeDecodeStructureSnapshot('{"version":2}'), 'recipe snapshot rejects unsupported versions');
assert_equals('hlavni-jidlo', recipeSlug('Hlavní jídlo'), 'recipe slug normalizes Czech title');
assert_equals('/recipes/testovaci-recept', recipePublicRequestPath('testovaci-recept'), 'recipe request path is canonical');
assert_equals('/recipes/kategorie/polevky', recipeCategoryPublicPath('polevky'), 'recipe category path is canonical');
assert_equals('/recipes/kucharka.epub', recipeCookbookPublicPath(), 'complete recipe cookbook path is canonical');
assert_equals(
    '/recipes/kucharka/polevky.epub',
    recipeCookbookPublicPath('polevky'),
    'category recipe cookbook path is canonical'
);
assert_equals('', recipeDurationLabel(null), 'missing recipe duration stays empty');
assert_equals('45 min', recipeDurationLabel(45), 'recipe duration keeps exact minutes');
assert_equals('1 h', recipeDurationLabel(60), 'recipe duration formats exact hour');
assert_equals('1 h 35 min', recipeDurationLabel(95), 'recipe duration formats exact hour and minutes');
assert_equals(55, recipeTotalMinutes(['prep_minutes' => 15, 'cook_minutes' => 40]), 'recipe total sums exact times');
assert_equals(null, recipeTotalMinutes(['prep_minutes' => null, 'cook_minutes' => null]), 'recipe total omits unknown times');
assert_equals(
    'Hotový pokrm na talíři',
    recipeImageAlt(
        ['title' => 'Polévka', 'image_alt_text' => 'Hotový pokrm na talíři'],
        ['alt_text' => 'Alt média']
    ),
    'recipe-specific image alt has priority'
);
assert_equals(
    'Alt média',
    recipeImageAlt(['title' => 'Polévka'], ['alt_text' => 'Alt média']),
    'recipe image alt falls back to media metadata'
);
assert_equals('Polévka', recipeImageAlt(['title' => 'Polévka']), 'recipe image alt falls back to recipe title');

$recipeVisibilityNow = new DateTimeImmutable('2026-07-24 12:00:00 UTC');
assert_true(recipeIsPubliclyVisible([
    'status' => 'published',
    'publish_at' => '2026-07-24 11:00:00',
    'deleted_at' => null,
], $recipeVisibilityNow), 'published recipe in the past is public');
assert_false(recipeIsPubliclyVisible([
    'status' => 'published',
    'publish_at' => '2026-07-24 13:00:00',
    'deleted_at' => null,
], $recipeVisibilityNow), 'future recipe is not public');
assert_false(recipeIsPubliclyVisible([
    'status' => 'draft',
    'publish_at' => null,
    'deleted_at' => null,
], $recipeVisibilityNow), 'draft recipe is not public');
assert_false(recipeIsPubliclyVisible([
    'status' => 'published',
    'publish_at' => null,
    'deleted_at' => '2026-07-24 11:00:00',
], $recipeVisibilityNow), 'deleted recipe is not public');

$recipeStructureFixture = [
    'groups' => [[
        'title' => 'Těsto',
        'ingredients' => [[
            'amount' => '250',
            'unit' => 'g',
            'name' => 'mouka',
            'note' => 'hladká',
            'is_optional' => 0,
        ]],
    ]],
    'steps' => [[
        'title' => 'Promíchání',
        'instruction' => 'Ingredience důkladně promíchejte.',
    ]],
    'ingredient_count' => 1,
    'step_count' => 1,
];
$recipeStructuredData = recipeStructuredData([
    'title' => 'Testovací recept',
    'slug' => 'testovaci-recept',
    'summary' => 'Přesně popsaný recept.',
    'prep_minutes' => 15,
    'cook_minutes' => 40,
    'servings' => 4,
    'calories_kcal' => 520,
    'category_name' => 'Hlavní jídla',
], $recipeStructureFixture);
assert_equals('PT15M', $recipeStructuredData['prepTime'] ?? null, 'recipe structured data keeps exact preparation time');
assert_equals('PT40M', $recipeStructuredData['cookTime'] ?? null, 'recipe structured data keeps exact cooking time');
assert_equals('PT55M', $recipeStructuredData['totalTime'] ?? null, 'recipe structured data derives exact total');
assert_equals(['250 g mouka hladká'], $recipeStructuredData['recipeIngredient'] ?? null, 'recipe structured data keeps ingredient text');
assert_equals(
    'Ingredience důkladně promíchejte.',
    $recipeStructuredData['recipeInstructions'][0]['text'] ?? null,
    'recipe structured data keeps instruction text'
);
assert_equals('520 kcal', $recipeStructuredData['nutrition']['calories'] ?? null, 'recipe structured data keeps entered calories');

$recipeDefaultCategories = recipeDefaultCategories();
assert_true(count($recipeDefaultCategories) >= 8, 'recipe module provides practical default categories');
assert_equals(
    count($recipeDefaultCategories),
    count(array_unique(array_column($recipeDefaultCategories, 'slug'))),
    'recipe default category slugs are unique'
);
assert_true(
    in_array('Polévky', array_column($recipeDefaultCategories, 'name'), true),
    'recipe default categories include soups'
);
assert_true(
    in_array('Dezerty', array_column($recipeDefaultCategories, 'name'), true),
    'recipe default categories include desserts'
);

if (class_exists(ZipArchive::class)) {
    $recipeEpubPath = buildRecipeCookbookEpub([[
        'title' => 'Testovací recept',
        'slug' => 'testovaci-recept',
        'summary' => 'Přesně popsaný recept.',
        'category_name' => 'Hlavní jídla',
        'servings' => 4,
        'prep_minutes' => 15,
        'cook_minutes' => 40,
        'structure' => $recipeStructureFixture,
    ]], 'Testovací kuchařka');
    assert_true(is_string($recipeEpubPath) && is_file($recipeEpubPath), 'recipe EPUB builder creates a file');
    if (is_string($recipeEpubPath) && is_file($recipeEpubPath)) {
        $recipeEpubZip = new ZipArchive();
        $recipeEpubOpened = $recipeEpubZip->open($recipeEpubPath);
        assert_true($recipeEpubOpened === true, 'recipe EPUB opens as ZIP archive');
        if ($recipeEpubOpened === true) {
            assert_equals(
                'application/epub+zip',
                $recipeEpubZip->getFromName('mimetype'),
                'recipe EPUB has required mimetype'
            );
            $recipeEpubPackage = (string)$recipeEpubZip->getFromName('OEBPS/content.opf');
            $recipeEpubNavigation = (string)$recipeEpubZip->getFromName('OEBPS/nav.xhtml');
            $recipeEpubContent = (string)$recipeEpubZip->getFromName('OEBPS/cookbook.xhtml');
            assert_contains('<dc:language>cs</dc:language>', $recipeEpubPackage, 'recipe EPUB declares Czech language');
            assert_contains('schema:accessMode">textual', $recipeEpubPackage, 'recipe EPUB declares textual access mode');
            assert_contains('schema:accessibilityFeature">structuralNavigation', $recipeEpubPackage, 'recipe EPUB declares structural navigation');
            assert_contains('cookbook.xhtml#recipe-testovaci-recept', $recipeEpubNavigation, 'recipe EPUB navigation links to each recipe');
            assert_contains('<ol>', $recipeEpubContent, 'recipe EPUB renders instructions as an ordered list');
            assert_contains('<ul>', $recipeEpubContent, 'recipe EPUB renders ingredients as a list');
            $recipeEpubZip->close();
        }
        @unlink($recipeEpubPath);
    }
} else {
    assert_equals(
        null,
        buildRecipeCookbookEpub([], 'Testovací kuchařka'),
        'recipe EPUB builder fails safely without ZipArchive'
    );
}

test_section('food structured menu helpers');

assert_equals([1, 7], normalizeFoodAllergenList(['1', '15', '7', '1', 'x']), 'food allergens keep only valid unique values');
assert_equals([1, 3], normalizeFoodAllergenList('1,3,99'), 'food allergens parse comma-separated storage value');
assert_equals(['vegetarian', 'spicy'], normalizeFoodDietaryFlags(['vegetarian', 'unknown', 'spicy', 'vegetarian']), 'food dietary flags keep only known unique values');
assert_equals('129 Kč', foodPriceLabel('129.00', 'CZK'), 'food price renders Czech currency label');
assert_equals('129,90 Kč (za porci)', foodPriceLabel('129.90', 'CZK', 'za porci'), 'food price renders decimal and note');
assert_equals('Dle domluvy', foodPriceLabel(null, 'CZK', 'Dle domluvy'), 'food price can be empty with note');
assert_equals('2026-07-02', normalizeFoodServingDate('2026-07-02'), 'food serving date accepts valid ISO date');
assert_equals('', normalizeFoodServingDate('2026-02-31'), 'food serving date rejects impossible date');
assert_equals('11:30', normalizeFoodServingTime('11:30'), 'food serving time accepts HH:MM');
assert_equals('', normalizeFoodServingTime('24:00'), 'food serving time rejects invalid hour');
assert_contains('2. července 2026', foodSectionServingLabel([
    'serving_date' => '2026-07-02',
    'serving_time_from' => '11:00',
    'serving_time_to' => '14:00',
    'serving_note' => 'Denní menu',
]), 'food serving label contains Czech date');
assert_contains('11:00–14:00', foodSectionServingLabel([
    'serving_date' => '2026-07-02',
    'serving_time_from' => '11:00',
    'serving_time_to' => '14:00',
]), 'food serving label contains time range');
assert_equals(2100, normalizeFoodNutritionIntegerInput('2100'), 'food nutrition integer accepts whole number');
assert_equals('12.50', normalizeFoodNutritionDecimalInput('12,5'), 'food nutrition decimal normalizes Czech comma');
assert_equals(false, normalizeFoodNutritionDecimalInput('-1'), 'food nutrition decimal rejects negative values');
assert_equals('12,50 g', foodNutritionDecimalLabel('12.50', 'g'), 'food nutrition decimal renders Czech label');

$foodSectionsFixture = [
    [
        'title' => 'Polévky',
        'serving_date' => '2026-07-02',
        'items' => [
            ['title' => 'Česnečka'],
            ['title' => 'Rajská polévka'],
        ],
    ],
    [
        'title' => 'Hlavní jídla',
        'items' => [
            ['title' => 'Smažený sýr'],
        ],
    ],
];
assert_true(foodCardHasStructuredItems($foodSectionsFixture), 'food structured menu detects existing items');
assert_equals(3, foodCardStructuredItemCount($foodSectionsFixture), 'food structured menu counts items across sections');
assert_equals(['Česnečka', 'Rajská polévka'], foodCardItemPreviewLabels($foodSectionsFixture, 2), 'food structured menu preview keeps order and limit');
assert_equals([
    [
        'title' => 'Polévky',
        'serving_date' => '2026-07-02',
        'items' => [
            ['title' => 'Česnečka'],
            ['title' => 'Rajská polévka'],
        ],
    ],
], foodFilterSectionsByServingDate([
    [
        'title' => 'Polévky',
        'serving_date' => '2026-07-02',
        'items' => [
            ['title' => 'Česnečka'],
            ['title' => 'Rajská polévka'],
        ],
    ],
    [
        'title' => 'Hlavní jídla',
        'serving_date' => '2026-07-03',
        'items' => [
            ['title' => 'Smažený sýr'],
        ],
    ],
], '2026-07-02'), 'food serving date filter keeps only matching sections');

$foodFilterState = normalizeFoodStructuredFilters([
    'dieta' => ['vegetarian', 'gluten_free', 'unknown'],
    'bez_alergenu' => ['1', '7', '99'],
    'pouze_dostupne' => '1',
]);
assert_equals(['vegetarian', 'gluten_free'], $foodFilterState['dietary_flags'], 'food filters normalize dietary flags');
assert_equals([1, 7], $foodFilterState['excluded_allergens'], 'food filters normalize excluded allergens');
assert_true($foodFilterState['active'], 'food filters detect active state');

$filteredFoodSectionsFixture = [
    [
        'title' => 'Hlavní jídla',
        'items' => [
            [
                'title' => 'Veganský salát',
                'dietary_flag_values' => ['vegan', 'gluten_free'],
                'allergen_values' => [],
                'is_available' => 1,
            ],
            [
                'title' => 'Smažený sýr',
                'dietary_flag_values' => ['vegetarian'],
                'allergen_values' => [1, 7],
                'is_available' => 1,
            ],
            [
                'title' => 'Archivní polévka',
                'dietary_flag_values' => ['vegan', 'gluten_free'],
                'allergen_values' => [],
                'is_available' => 0,
            ],
        ],
    ],
];
$matchingFoodSections = foodFilterStructuredSections($filteredFoodSectionsFixture, normalizeFoodStructuredFilters([
    'dieta' => ['vegan', 'gluten_free'],
    'bez_alergenu' => [1, 7],
    'pouze_dostupne' => '1',
]));
assert_equals(1, foodCardStructuredItemCount($matchingFoodSections), 'food filters keep only matching structured items');
assert_equals('Veganský salát', $matchingFoodSections[0]['items'][0]['title'], 'food filters keep expected item');
assert_equals([
    ['number' => 1, 'label' => 'Obiloviny obsahující lepek'],
    ['number' => 7, 'label' => 'Mléko'],
], foodStructuredAllergenLegend($filteredFoodSectionsFixture), 'food allergen legend lists used allergens');
$foodFilterSql = foodStructuredFilterExistsSql($foodFilterState);
assert_contains('EXISTS (SELECT 1 FROM cms_food_items fi', $foodFilterSql['sql'], 'food filter SQL uses structured items EXISTS');
assert_equals(['vegetarian', 'gluten_free', 1, 7], $foodFilterSql['params'], 'food filter SQL keeps stable parameter order');
$combinedFoodSql = foodStructuredFilterExistsSql($foodFilterState, 'c', '2026-03-01', '100%_!');
assert_equals(1, substr_count($combinedFoodSql['sql'], 'EXISTS ('), 'food day and item filters match the same row');
assert_contains('fs.card_id = fi.card_id', $combinedFoodSql['sql'], 'food item belongs to a section of the same card');
assert_equals(array_merge(['2026-03-01', 'vegetarian', 'gluten_free', 1, 7], array_fill(0, 5, '%100!%!_!!%')), $combinedFoodSql['params'], 'food search escapes wildcards in all fields');
assert_equals(false, foodStructuredFiltersAreActive(normalizeFoodStructuredFilters([
    'bez_alergenu' => [['1'], '7a'], 'dieta' => [['vegan']], 'pouze_dostupne' => ['1'],
])), 'food filters ignore malformed request values');
assert_equals([
    ['label' => 'Porce', 'value' => '1 porce'],
    ['label' => 'Energie', 'value' => '2100 kJ'],
    ['label' => 'Energie', 'value' => '500 kcal'],
    ['label' => 'Bílkoviny', 'value' => '21,50 g'],
    ['label' => 'Sacharidy', 'value' => '30 g'],
    ['label' => 'Tuky', 'value' => '18,25 g'],
    ['label' => 'Sůl', 'value' => '2 g'],
], foodItemNutritionLabels([
    'portion_label' => '1 porce',
    'energy_kcal' => 500,
    'energy_kj' => 2100,
    'protein_g' => '21.50',
    'carbs_g' => '30.00',
    'fat_g' => '18.25',
    'salt_g' => '2.00',
]), 'food nutrition labels render filled values');
assert_equals('new', normalizeFoodOrderStatus('bad-status'), 'food order status falls back to new');
assert_equals(
    ['pickup', 'delivery'],
    normalizeFoodOrderFulfillmentModes(['pickup', 'bad', 'delivery', 'pickup']),
    'food order fulfillment modes keep allowed unique values'
);
assert_equals('delivery', normalizeFoodOrderFulfillmentType('delivery'), 'food order fulfillment accepts known type');
assert_equals('', normalizeFoodOrderFulfillmentType('courier'), 'food order fulfillment rejects unknown type');
assert_equals('Doručení', foodOrderFulfillmentLabel('delivery'), 'food order fulfillment provides Czech label');
assert_equals(
    '2099-07-29 12:30:00',
    normalizeFoodOrderRequestedAt('2099-07-29T12:30'),
    'food order requested time normalizes datetime-local value'
);
assert_equals(false, normalizeFoodOrderRequestedAt('2099-02-30T12:30'), 'food order requested time rejects invalid date');
assert_equals(true, foodOrderRequestedAtIsFuture('2099-07-29 12:30:00'), 'food order requested time recognizes future value');
assert_equals(false, foodOrderRequestedAtIsFuture('not-a-date'), 'food order requested time rejects malformed value');
assert_equals(false, normalizeFoodOrderRequestedAt("2099-07-29T12:00\0"), 'food order rejects null bytes in date');
$foodOffer = [
    'id' => 14, 'title' => 'Obědy', 'slug' => 'obedy', 'valid_from' => '2099-07-28', 'valid_to' => '2099-07-30',
    'order_fulfillment_modes' => 'pickup', 'order_requested_at_enabled' => 1, 'order_instructions' => '',
    'sections' => [
        ['title' => 'Středa', 'serving_date' => '2099-07-29', 'serving_time_from' => '11:00', 'serving_time_to' => '14:00',
            'items' => [['id' => 1, 'title' => 'Příloha', 'price_amount' => '10.00']]],
        ['title' => 'Čtvrtek', 'serving_date' => '2099-07-30', 'items' => [['id' => 2, 'title' => 'Polévka']]],
    ],
];
$foodScheduleChoices = ['a' => ['item_id' => 1], 'b' => ['item_id' => 2]];
assert_equals(true, foodOrderMatchesSchedule($foodOffer, '2099-07-29 11:00:00', $foodScheduleChoices, ['a' => 1, 'b' => 0]), 'food order ignores unselected day');
assert_equals(false, foodOrderMatchesSchedule($foodOffer, '2099-07-29 14:01:00', $foodScheduleChoices, ['a' => 1]), 'food order respects end of serving');
assert_equals(false, foodOrderMatchesSchedule($foodOffer, '2099-07-29 11:30:00', $foodScheduleChoices, ['a' => 1, 'b' => 1]), 'food order rejects conflicting days');
assert_equals(false, foodOrderMatchesSchedule($foodOffer, '2099-08-01 11:30:00', $foodScheduleChoices, []), 'food order respects menu date range');
$foodOfferVersion = foodOrderOfferVersion($foodOffer);
$foodOffer['sections'][0]['items'][0]['price_amount'] = '12.00';
assert_equals(false, $foodOfferVersion === foodOrderOfferVersion($foodOffer), 'food offer version detects a price change');

$foodVariantFixture = hydrateFoodItemVariant([
    'id' => 101,
    'item_id' => 10,
    'card_id' => 1,
    'label' => 'Velká',
    'portion_label' => '2 porce',
    'price_amount' => '159.9',
    'price_currency' => 'czk',
    'price_note' => 'za variantu',
    'is_available' => 1,
]);
assert_equals('159,90 Kč (za variantu)', $foodVariantFixture['price_label'], 'food variant hydrates price label');
assert_equals('Velká – 2 porce', foodItemVariantDisplayLabel($foodVariantFixture), 'food variant display label keeps textual separation');

$foodOrderChoices = foodOrderSelectableChoices([
    [
        'items' => [
            [
                'id' => 10,
                'title' => 'Smažený sýr',
                'is_available' => 1,
                'variants' => [
                    [
                        'id' => 100,
                        'label' => 'Malá',
                        'portion_label' => '1 porce',
                        'price_amount' => '119.90',
                        'price_currency' => 'CZK',
                        'price_note' => '',
                        'is_available' => 0,
                    ],
                    $foodVariantFixture,
                ],
            ],
            [
                'id' => 11,
                'title' => 'Polévka',
                'portion_label' => 'miska',
                'price_amount' => null,
                'price_currency' => 'CZK',
                'price_note' => '',
                'is_available' => 1,
                'variants' => [],
            ],
        ],
    ],
]);
assert_equals(2, count($foodOrderChoices), 'food order choices keep available variants and variant-less items');
assert_equals('variant-101', $foodOrderChoices[0]['key'], 'food order choice uses stable variant key');
assert_equals('item-11', $foodOrderChoices[1]['key'], 'food order choice uses stable base item key');
$foodChoicesByKey = [];
foreach ($foodOrderChoices as $foodOrderChoice) {
    $foodChoicesByKey[$foodOrderChoice['key']] = $foodOrderChoice;
}
$foodOrderSnapshot = foodBuildOrderSnapshot($foodChoicesByKey, [
    'variant-101' => 2,
    'item-11' => 1,
]);
assert_equals(2, count($foodOrderSnapshot['items']), 'food order snapshot keeps selected choices');
assert_equals(null, $foodOrderSnapshot['total'], 'food order snapshot does not present a partial price as the total');
assert_equals('319.80', foodBuildOrderSnapshot($foodChoicesByKey, ['variant-101' => 2])['total'], 'food order totals a fully priced selection');
assert_equals('Smažený sýr', $foodOrderSnapshot['items'][0]['item_title'], 'food order snapshot stores item title');
assert_equals(101, $foodOrderSnapshot['items'][0]['variant_id'], 'food order snapshot stores variant id');
assert_equals('Velká', $foodOrderSnapshot['items'][0]['variant_label'], 'food order snapshot stores variant label');
assert_equals('2 porce', $foodOrderSnapshot['items'][0]['portion_label'], 'food order snapshot stores variant portion');
assert_equals(
    [],
    foodOrderSelectableChoices([
        [
            'items' => [
                [
                    'id' => 12,
                    'title' => 'Nedostupná položka',
                    'is_available' => 1,
                    'variants' => [
                        ['id' => 102, 'label' => 'Jediná', 'is_available' => 0],
                    ],
                ],
            ],
        ],
    ]),
    'food order choices hide items whose variants are all unavailable'
);

$foodLegacyOrderSnapshot = foodBuildOrderSnapshot([
    'item-10' => [
        'item_id' => 10,
        'item_title' => 'Smažený sýr',
        'variant_id' => null,
        'variant_label' => '',
        'portion_label' => '1 porce',
        'price_amount' => '129.90',
        'price_currency' => 'CZK',
        'price_note' => 'za porci',
    ],
], [
    'item-10' => 2,
]);
assert_equals('259.80', $foodLegacyOrderSnapshot['total'], 'food order snapshot keeps variant-less item behavior');

$foodStructuredData = foodCardStructuredData([
    'title' => 'Testovací lístek',
    'slug' => 'testovaci-listek',
    'description' => 'Krátký popis lístku',
    'sections' => [
        [
            'title' => 'Hlavní jídla',
            'description' => 'Teplá jídla',
            'items' => [
                [
                    'title' => 'Smažený sýr',
                    'description' => 'S bramborem a tatarkou',
                    'price_amount' => '129.00',
                    'price_currency' => 'CZK',
                    'is_available' => 1,
                    'has_nutrition' => true,
                    'energy_kcal' => 500,
                    'protein_g' => '21.50',
                    'salt_g' => '2.25',
                    'fat_g' => '0',
                    'image_url' => BASE_URL . '/uploads/media/syr.jpg',
                    'variants' => [
                        [
                            'label' => 'Malá',
                            'portion_label' => '1 porce',
                            'price_amount' => '119.00',
                            'price_currency' => 'CZK',
                            'is_available' => 1,
                        ],
                        [
                            'label' => 'Velká',
                            'portion_label' => '2 porce',
                            'price_amount' => '159.00',
                            'price_currency' => 'CZK',
                            'is_available' => 0,
                        ],
                    ],
                ],
            ],
        ],
    ],
]);
assert_contains('"hasMenuSection"', $foodStructuredData, 'food structured data contains MenuSection');
assert_contains('"@type":"MenuItem"', $foodStructuredData, 'food structured data contains MenuItem');
assert_contains('"name":"Malá – 1 porce"', $foodStructuredData, 'food structured data contains variant label');
assert_contains('"price":"119.00"', $foodStructuredData, 'food structured data contains variant price');
assert_contains('"availability":"https://schema.org/OutOfStock"', $foodStructuredData, 'food structured data contains variant availability');
assert_contains('"priceCurrency":"CZK"', $foodStructuredData, 'food structured data keeps ISO currency');
assert_contains('"image":"', $foodStructuredData, 'food structured data contains item image');
assert_contains('"@type":"NutritionInformation"', $foodStructuredData, 'food structured data contains nutrition information');
assert_true(!str_contains($foodStructuredData, 'sodiumContent'), 'salt is not a measurement of sodium');
assert_contains('"fatContent":"0 g"', $foodStructuredData, 'zero nutrition values remain visible');

$_SERVER['HTTP_USER_AGENT'] = 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)';
assert_equals(true, isSocialPreviewCrawler(), 'Facebook crawler is detected as social preview crawler');
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0';
assert_equals(false, isSocialPreviewCrawler(), 'Regular browser is not detected as social preview crawler');

if ($oldHttps === null) {
    unset($_SERVER['HTTPS']);
} else {
    $_SERVER['HTTPS'] = $oldHttps;
}
if ($oldHttpHost === null) {
    unset($_SERVER['HTTP_HOST']);
} else {
    $_SERVER['HTTP_HOST'] = $oldHttpHost;
}

// ─── 12. base32Decode() + totpCalculate() + totpUri() ──────────────────────

test_section('base32Decode()');

// GEZDGNBVGY3TQOJQ = base32 of '1234567890' (10 bytes)
$decoded = base32Decode('GEZDGNBVGY3TQOJQ');
assert_equals('1234567890', $decoded, 'known base32 decode (10 bytes)');

assert_equals('', base32Decode(''), 'empty input');
assert_equals('f', base32Decode('MY'), 'short base32');

test_section('totpCalculate()');

// GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ = base32 of '12345678901234567890' (20 bytes)
// RFC 6238 test vector: time=59 → counter=1 → code 287082
$code = totpCalculate('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 59, 6, 30);
assert_equals('287082', $code, 'RFC 6238 test vector t=59');

// time=0 → counter=0
$code0 = totpCalculate('GEZDGNBVGY3TQOJQ', 0, 6, 30);
assert_equals(6, strlen($code0), 'TOTP code is 6 digits');

test_section('totpUri()');

$uri = totpUri('JBSWY3DPBI', 'user@example.com', 'TestCMS');
assert_contains('otpauth://totp/', $uri, 'URI starts with otpauth://totp/');
assert_contains('secret=JBSWY3DPBI', $uri, 'URI contains secret');
assert_contains('issuer=TestCMS', $uri, 'URI contains issuer');

// ─── 11. parseContentShortcodeAttributes() ─────────────────────────────────

test_section('parseContentShortcodeAttributes()');

assert_equals(['src' => 'file.mp3'], parseContentShortcodeAttributes('src="file.mp3"'), 'double-quoted attribute');
assert_equals(['src' => 'file.mp3'], parseContentShortcodeAttributes("src='file.mp3'"), 'single-quoted attribute');
assert_equals(['src' => 'file.mp3'], parseContentShortcodeAttributes('src=file.mp3'), 'unquoted attribute');
assert_equals([], parseContentShortcodeAttributes(''), 'empty string');
assert_equals(['src' => 'file.mp3'], parseContentShortcodeAttributes('SRC="file.mp3"'), 'keys lowercased');

// ─── 12. normalizeContentEmbedUrl() ────────────────────────────────────────

test_section('normalizeContentEmbedUrl()');

assert_equals('', normalizeContentEmbedUrl(''), 'empty string');
assert_equals('https://example.com/audio.mp3', normalizeContentEmbedUrl('https://example.com/audio.mp3'), 'valid HTTPS URL');
assert_equals('/uploads/file.mp3', normalizeContentEmbedUrl('/uploads/file.mp3'), 'absolute path accepted');
assert_equals('', normalizeContentEmbedUrl('//example.com/audio.mp3'), 'protocol-relative URL rejected');
assert_equals('', normalizeContentEmbedUrl('https://user:pass@example.com/audio.mp3'), 'URL with credentials rejected');
assert_equals('', normalizeContentEmbedUrl("https://example.com\nevil"), 'URL with newline rejected');
assert_equals('', normalizeContentEmbedUrl('javascript:alert(1)'), 'javascript: rejected');
assert_equals('kCy8R5fGHxY', contentYouTubeVideoId('https://www.youtube.com/watch?v=kCy8R5fGHxY'), 'YouTube watch URL id parsed');
$legacyEmbed = '<embed type="video/webm" src="https://youtu.be/yIdGMYUmfgg">';
$legacyVideos = renderContent("<p>Úvod</p>\n" . $legacyEmbed . "\n<p>Mezi videi</p>\n"
    . '<embed src="https://www.youtube.com/watch?v=kCy8R5fGHxY&amp;t=26s" type="video/webm" />' . "\n<p>Konec</p>");
assert_equals(2, substr_count($legacyVideos, '<iframe src="https://www.youtube-nocookie.com/embed/'), 'Legacy WebM embeds become two privacy-friendly players');
assert_contains('kCy8R5fGHxY?start=26', $legacyVideos, 'Legacy watch embed retains start offset');
assert_contains('title="Video: YouTube 1"', $legacyVideos, 'First untitled player is named');
assert_contains('title="Video: YouTube 2"', $legacyVideos, 'Second player has a distinct name');
assert_contains('<p>Mezi videi</p>', $legacyVideos, 'Paragraph between embeds survives');
assert_contains('<p>Konec</p>', $legacyVideos, 'Paragraph following embeds survives');
assert_false(str_contains($legacyVideos, '<embed'), 'Legacy player no longer requests an object');
$titledVideo = renderContent("<embed title='Jízda &amp; &quot;zvuk&quot;' src='https://youtu.be/kCy8R5fGHxY' onload='unused'>");
assert_contains('title="Video: Jízda &amp; &quot;zvuk&quot;"', $titledVideo, 'Legacy player title is escaped once');
assert_false(str_contains($titledVideo, 'onload='), 'Legacy player does not copy unrelated attributes');
foreach ([
    "~~~html\n" . $legacyEmbed . "\n~~~",
    '<!--' . "\n" . $legacyEmbed . "\n-->",
    '<pre>' . "\n" . $legacyEmbed . "\n</pre>",
    '<embed data-src="https://youtu.be/kCy8R5fGHxY" src="/movie.webm">',
    '<embed src="https://youtu.be.example.test/kCy8R5fGHxY">',
    '<embed src="https://account@youtu.be/kCy8R5fGHxY">',
    '<embed src="https://youtu.be/invalid">',
    '<embed src="https://youtu.be/kCy8R5fGHxY" src="/movie.webm">',
] as $nonPlayer) {
    assert_false(str_contains(renderContent($nonPlayer), '<iframe'), 'Do not convert code samples, ambiguous or non-YouTube sources');
}
assert_equals('<embed src="/movie.webm">', renderContent('<embed src="/movie.webm">'), 'Regular embedded file is left intact');
assert_false(str_contains(renderProjectMarkdown($legacyEmbed), '<iframe'), 'Project Markdown never enables legacy embeds');
assert_equals('yIdGMYUmfgg', contentYouTubeVideoId('https://youtu.be/yIdGMYUmfgg?t=26s'), 'youtu.be URL id parsed');
assert_equals(26, contentYouTubeStartSeconds('https://www.youtube.com/watch?v=yIdGMYUmfgg&t=26s'), 'YouTube t parameter parsed');
$youtubeShortcodeHtml = renderContentShortcodes('[video]https://www.youtube.com/watch?v=yIdGMYUmfgg&amp;t=26s[/video]');
assert_contains(
    'https://www.youtube-nocookie.com/embed/yIdGMYUmfgg?start=26',
    $youtubeShortcodeHtml,
    'YouTube video shortcode renders privacy-friendly iframe'
);
$audioTranscriptShortcodeHtml = renderContentShortcodes('[audio src="/uploads/audio.mp3" mime="audio/mpeg" transcript="/uploads/audio-prepis.html" transcript_label="Přepis rozhovoru"][/audio]');
assert_contains(
    '<p class="embedded-media__transcript"><a href="/uploads/audio-prepis.html">Přepis rozhovoru</a></p>',
    $audioTranscriptShortcodeHtml,
    'audio shortcode can render a transcript link'
);
$videoCaptionShortcodeHtml = renderContentShortcodes('[video src="/uploads/video.mp4" mime="video/mp4" captions="/uploads/video.cs.vtt" srclang="cs" caption_label="České titulky" descriptions="/uploads/video-popis.cs.vtt" description_label="Zvukový popis" transcript="/uploads/video-prepis.html"][/video]');
assert_contains(
    '<track kind="captions" src="/uploads/video.cs.vtt" srclang="cs" label="České titulky" default>',
    $videoCaptionShortcodeHtml,
    'video shortcode can render a WebVTT captions track'
);
assert_contains(
    '<track kind="descriptions" src="/uploads/video-popis.cs.vtt" srclang="cs" label="Zvukový popis">',
    $videoCaptionShortcodeHtml,
    'video shortcode can render a WebVTT audio description track'
);
assert_contains(
    '<p class="embedded-media__transcript"><a href="/uploads/video-prepis.html">Přepis videa</a></p>',
    $videoCaptionShortcodeHtml,
    'video shortcode can render a transcript link'
);
$invalidVideoCaptionHtml = renderContentVideoShortcode('/uploads/video.mp4', 'video/mp4', '', '/uploads/video.txt');
assert_true($invalidVideoCaptionHtml !== null, 'video shortcode still renders when optional caption URL is not WebVTT');
assert_false(str_contains((string)$invalidVideoCaptionHtml, '<track'), 'video shortcode ignores non-WebVTT caption URLs');
$invalidVideoDescriptionHtml = renderContentVideoShortcode('/uploads/video.mp4', 'video/mp4', '', '', 'cs', '', '', '', '/uploads/video-popis.txt');
assert_true($invalidVideoDescriptionHtml !== null, 'video shortcode still renders when optional description URL is not WebVTT');
assert_false(str_contains((string)$invalidVideoDescriptionHtml, 'kind="descriptions"'), 'video shortcode ignores non-WebVTT audio description URLs');
$youtubeTranscriptHtml = renderContentShortcodes('[video transcript="/uploads/youtube-prepis.html" transcript_label="Přepis záznamu"]https://www.youtube.com/watch?v=yIdGMYUmfgg[/video]');
assert_contains('Přepis záznamu', $youtubeTranscriptHtml, 'YouTube video shortcode can render a separate transcript link');

test_section('content shortcode heading semantics');

assert_contains('aria-labelledby="content-video-heading-', $youtubeShortcodeHtml, 'YouTube video shortcode card is labelled by a real heading');
assert_false(str_contains($youtubeShortcodeHtml, 'aria-label="Video:'), 'YouTube video shortcode no longer uses aria-label-only section');

$codeShortcodeHtml = renderContentCodeShortcode('kopirovat do schranky');
assert_true($codeShortcodeHtml !== null, 'code shortcode renders non-empty block');
assert_contains('aria-labelledby="content-code-heading-', (string)$codeShortcodeHtml, 'code shortcode block is labelled by a real heading');
assert_contains('class="sr-only">Kopírovatelný obsah</h2>', (string)$codeShortcodeHtml, 'code shortcode heading text is available to screen readers');
assert_false(str_contains((string)$codeShortcodeHtml, '<section class="content-code-block" aria-label='), 'code shortcode no longer uses aria-label-only section');

$pdfShortcodeHtml = renderContentPdfShortcode('https://example.com/dokument.pdf', 'Ukázka PDF', 'application/pdf');
assert_true($pdfShortcodeHtml !== null, 'pdf shortcode renders valid external pdf card');
assert_contains('aria-labelledby="content-pdf-heading-', (string)$pdfShortcodeHtml, 'pdf shortcode card is labelled by a real heading');
assert_contains('class="sr-only">PDF dokument: Ukázka PDF</h2>', (string)$pdfShortcodeHtml, 'pdf shortcode heading includes document title');
assert_false(str_contains((string)$pdfShortcodeHtml, 'aria-label="PDF dokument:'), 'pdf shortcode no longer uses aria-label-only section');

$contentCardHtml = renderContentEmbedCard([
    'title' => 'Ukázkový odkaz',
    'url' => '/ukazka',
    'eyebrow' => 'Obsah webu',
]);
assert_contains('aria-labelledby="content-card-heading-', $contentCardHtml, 'content embed card is labelled by a real heading');
assert_false(str_contains($contentCardHtml, 'aria-label='), 'content embed card no longer uses aria-label-only section');

$interactiveEmbedHtml = renderContentInteractiveEmbed([
    'title' => 'Ukázkový formulář',
    'url' => '/forms/ukazka',
    'embed_url' => '/forms/ukazka?embed=1',
    'eyebrow' => 'Formulář',
]);
assert_contains('aria-labelledby="content-interactive-heading-', $interactiveEmbedHtml, 'interactive embed card is labelled by a real heading');
assert_false(str_contains($interactiveEmbedHtml, 'aria-label='), 'interactive embed card no longer uses aria-label-only section');

// ─── 13. githubIssueParseUrl() ───────────────────────────────────────────────

test_section('githubIssueParseUrl()');

$parsedIssue = githubIssueParseUrl('https://github.com/vlcekapps/Koracms/issues/123');
assert_equals('vlcekapps/Koracms', $parsedIssue['repository'] ?? '', 'repository parsed from issue URL');
assert_equals(123, $parsedIssue['number'] ?? 0, 'issue number parsed from issue URL');
assert_equals('https://github.com/vlcekapps/Koracms/issues/123', $parsedIssue['url'] ?? '', 'canonical issue URL returned');

$parsedIssueWithFragment = githubIssueParseUrl('https://github.com/vlcekapps/Koracms/issues/123#issuecomment-1');
assert_equals('https://github.com/vlcekapps/Koracms/issues/123', $parsedIssueWithFragment['url'] ?? '', 'issue URL with fragment parsed');
assert_equals(null, githubIssueParseUrl('https://example.com/vlcekapps/Koracms/issues/123'), 'non-GitHub issue URL rejected');
$createdIssueResponse = ['html_url' => 'https://github.com/vlcekapps/Koracms/issues/123', 'number' => 123];
assert_equals($parsedIssue, githubIssueFromCreateResponse(201, 'vlcekapps/koracms', $createdIssueResponse), 'created issue matches requested repository');
assert_equals(null, githubIssueFromCreateResponse(200, 'vlcekapps/Koracms', $createdIssueResponse), 'creation requires 201');
assert_equals(null, githubIssueFromCreateResponse(201, 'owner/other', $createdIssueResponse), 'creation in unexpected repository rejected');
assert_equals(null, githubIssueFromCreateResponse(201, 'vlcekapps/Koracms', ['number' => 124] + $createdIssueResponse), 'conflicting issue number rejected');
assert_equals(null, githubIssueFromCreateResponse(201, 'vlcekapps/Koracms', null), 'missing issue response rejected');
assert_equals($parsedIssue, githubIssueParseUrl('https://github.com/vlcekapps/Koracms/issues/00123/?source=email#note'), 'issue URL drops tracking and normalizes its number');
foreach (['owner/repo/issues/0', 'owner/repo/issues/2147483648', 'owner/repo/issues/123/extra',
    'owner/../issues/123', './repo/issues/123', str_repeat('r', 251) . '/repo/issues/1'] as $badIssuePath) {
    assert_equals(null, githubIssueParseUrl('https://github.com/' . $badIssuePath), 'reject invalid issue path or database overflow');
}

test_section('GitHub issue webhook review and data minimization');
$issueHookForm = [
    'id' => 12, 'title' => 'Podpora', 'slug' => 'podpora', 'webhook_enabled' => 1,
    'webhook_url' => 'https://example.invalid/private', 'webhook_events' => 'github_issue_created,github_issue_linked',
];
$issueHookReview = githubIssueWebhookReview($issueHookForm, 'github_issue_linked', 17);
assert_true($issueHookReview !== '' && !str_contains($issueHookReview, 'private'), 'review does not expose the webhook URL');
assert_false($issueHookReview === githubIssueWebhookReview($issueHookForm, 'github_issue_created', 17), 'review bound to event');
assert_false($issueHookReview === githubIssueWebhookReview($issueHookForm, 'github_issue_linked', 18), 'review bound to submission');
assert_false($issueHookReview === githubIssueWebhookReview(array_replace($issueHookForm, ['webhook_url' => 'https://example.invalid/other']), 'github_issue_linked', 17), 'review bound to actual destination');
assert_equals('', githubIssueWebhookReview(array_replace($issueHookForm, ['webhook_enabled' => 0]), 'github_issue_linked', 17), 'no webhook review for local links');
assert_equals('', githubIssueWebhookReview($issueHookForm, 'reply_sent', 17), 'unselected event ignored');
$issueHookSubmission = [
    'id' => 17, 'reference_code' => 'REPORT-17', 'internal_note' => 'Pouze redakce', 'ip_hash' => 'private-hash',
    'github_issue_repository' => 'owner/repo', 'github_issue_number' => 1, 'github_issue_url' => 'https://github.com/owner/repo/issues/1',
];
assert_false(formSubmissionHasGitHubIssueData([]), 'no link fields does not block creation');
assert_true(formSubmissionHasGitHubIssueData(['github_issue_number' => 1]), 'incomplete link prevents overwrite');
assert_false(formSubmissionHasGitHubIssue(['github_issue_number' => 2] + $issueHookSubmission), 'inconsistent link number is not usable');
assert_false(formSubmissionHasGitHubIssue(['github_issue_repository' => 'other/repo'] + $issueHookSubmission), 'inconsistent repository is not usable');
assert_equals('owner/repo#1', formSubmissionGitHubIssueLabel($issueHookSubmission), 'stored link uses validated label');
assert_equals('https://github.com/owner/repo/issues/1', formSubmissionGitHubIssue(['github_issue_url' => 'https://github.com/owner/repo/issues/1?source=old'] + $issueHookSubmission)['url'] ?? '', 'stored link is canonicalized on read');
foreach (['github_issue_created', 'github_issue_linked'] as $issueHookEvent) {
    $issuePayload = formWebhookPayload(
        $issueHookForm,
        $issueHookEvent,
        $issueHookSubmission,
        ['text' => ['field_type' => 'text', 'label' => 'Popis']],
        ['text' => 'Hlášení']
    );
    assert_false(array_key_exists('internal_note', $issuePayload['submission']), 'issue webhook omits notes');
    assert_false(array_key_exists('ip_hash', $issuePayload['submission']), 'issue webhook omits IP hash');
    assert_equals('Hlášení', $issuePayload['fields']['text']['value'], 'issue webhook retains submitted data');
    assert_equals('owner/repo#1', $issuePayload['submission']['github_issue']['label'], 'issue webhook retains issue identity');
}
foreach (array_keys(formWebhookEventDefinitions()) as $eventName) {
    $eventPayload = formWebhookPayload($issueHookForm, $eventName, $issueHookSubmission);
    assert_false(array_key_exists('internal_note', $eventPayload['submission']), $eventName . ' omits staff notes');
    assert_false(array_key_exists('ip_hash', $eventPayload['submission']), $eventName . ' omits visitor hash');
}
test_section('Form inbox selection and review');
$deleteImpact = ['id' => 12, 'submission_count' => 1, 'last_submission' => 18];
assert_false(formDeleteReview($deleteImpact) === formDeleteReview(['last_submission' => 19] + $deleteImpact), 'replacement submission invalidates delete review even with unchanged count');
assert_equals(formDeleteReview($deleteImpact), formDeleteReview(['last_submission' => '18'] + $deleteImpact), 'delete review accepts both PDO numeric representations');
$inboxForm = ['id' => 12, 'webhook_enabled' => 1, 'webhook_url' => 'https://example.org/hook', 'webhook_events' => 'workflow_updated'];
$inboxRow = ['id' => 17, 'history_revision' => 12, 'status' => 'new'];
$inboxReview = formInboxReview($inboxForm, $inboxRow);
assert_equals([17 => $inboxReview], formInboxSelection(['17'], [17 => $inboxReview]), 'one reviewed submission');
foreach ([[17, 17], [17, '18'], [17, []], ['17x'], [true], ['0'], range(1, FORM_INBOX_PAGE_SIZE + 1)] as $invalidSelection) {
    assert_equals([], formInboxSelection($invalidSelection, [17 => $inboxReview]), 'reject entire invalid selection');
}
assert_false($inboxReview === formInboxReview($inboxForm, ['history_revision' => 13] + $inboxRow), 'new history supersedes previous review');
assert_false($inboxReview === formInboxReview(['webhook_url' => 'https://example.org/changed'] + $inboxForm, $inboxRow), 'check changed webhook');
assert_false(formInboxReview($inboxForm, $inboxRow, 'a@example.org') === formInboxReview($inboxForm, $inboxRow, 'b@example.org'), 'check changed recipient');

test_section('GitHub issue draft and confirmation');
$issueDraft = ['repository' => 'owner/repo', 'title' => 'Český návrh "issue"', 'body' => "První řádek\nDruhý <řádek>", 'labels' => 'bug, review'];
$issueConfirmField = 'confirm_form_submission_issue_create_17';
assert_equals([], githubIssueDraftErrorFields($issueDraft, $issueConfirmField, '1'), 'valid confirmed draft accepted');
foreach ([null, '', '0', 'on', 'true', 1, true, ['1']] as $confirmation) {
    assert_equals([$issueConfirmField], githubIssueDraftErrorFields($issueDraft, $issueConfirmField, $confirmation), 'only explicit string 1 confirms issue creation');
}
foreach (['repository' => 'owner/repo/extra', 'title' => ' ', 'body' => "\n"] as $field => $value) {
    assert_equals(['github_issue_' . $field], githubIssueDraftErrorFields(array_replace($issueDraft, [$field => $value]), $issueConfirmField, '1'), 'only invalid draft field identified: ' . $field);
}
assert_equals(['repository' => '', 'title' => '', 'body' => '', 'labels' => ''], githubIssueDraftValues(['repository' => ['owner/repo'], 'title' => false, 'body' => 1, 'labels' => ['bug']]), 'malformed arrays/scalars never become draft text');
githubIssueDraftStore(17, $issueDraft, [$issueConfirmField]);
githubIssueDraftStore(18, array_replace($issueDraft, ['title' => 'Jiná odpověď']));
assert_equals([], githubIssueDraftPull(19), 'draft is scoped to the submission');
$issueFlash = githubIssueDraftPull(17);
assert_equals($issueDraft, $issueFlash['draft'] ?? [], 'all raw fields and UTF-8 survive a validation redirect');
assert_equals([$issueConfirmField], $issueFlash['error_fields'] ?? [], 'precise error fields survive a redirect');
assert_equals([], githubIssueDraftPull(17), 'draft consumed exactly once');
assert_equals('Jiná odpověď', githubIssueDraftPull(18)['draft']['title'] ?? '', 'other submission draft remains available');
assert_false(isset($_SESSION['github_issue_drafts']), 'empty flash bucket removed');
$_SESSION['github_issue_drafts'] = 'malformed';
assert_equals([], githubIssueDraftPull(17), 'malformed session bucket ignored');

// ─── 13. userHas2FA() / userHasPasskey() ───────────────────────────────────

test_section('userHas2FA() / userHasPasskey()');

$setupUri = totpUri(totpGenerateSecret(), 'setup@example.test');
$setupQr = totpQrUrl($setupUri);
assert_true(str_starts_with($setupQr, 'data:image/png;base64,iVBORw0KGgo'), '2FA setup uses an inline PNG');
assert_equals(koraQrPng($setupUri), base64_decode(substr($setupQr, strlen('data:image/png;base64,')), true), '2FA encodes the setup URI locally');
assert_equals('', totpQrUrl(str_repeat('x', 7090)), 'oversize setup URI falls back to manual entry');

assert_true(userHas2FA(['totp_secret' => 'ABCDEFGH']), '2FA active with secret');
assert_false(userHas2FA(['totp_secret' => '']), '2FA inactive with empty secret');
assert_false(userHas2FA([]), '2FA inactive with missing key');

assert_true(userHasPasskey(['passkey_credentials' => '[{"id":"abc"}]']), 'passkey with credentials');
assert_false(userHasPasskey(['passkey_credentials' => '[]']), 'passkey empty array');
assert_false(userHasPasskey(['passkey_credentials' => '']), 'passkey empty string');
assert_false(userHasPasskey([]), 'passkey missing key');

// ─── 14. CSRF rotace ────────────────────────────────────────────────────────

test_section('CSRF rotace');

// Vygenerovat token
$_SESSION = [];
$token1 = csrfToken();
assert_true(strlen($token1) === 64, 'CSRF token is 64 hex chars');

// Simulovat uspesnou verifikaci
$_POST['csrf_token'] = $token1;
verifyCsrf(); // nema ukoncit skript, protoze token je validni

$token2 = csrfToken();
assert_true($token1 !== $token2, 'CSRF token rotated after verify');
assert_equals($token1, test_session_string('csrf_token_prev'), 'previous token preserved');

// Simulovat multi-tab: predchozi token je stale validni
$_POST['csrf_token'] = $token1;
verifyCsrf(); // stary token = previous, musi projit

$token3 = csrfToken();
assert_true($token2 !== $token3, 'CSRF token rotated after prev-token verify');

// Content-lock heartbeat smí token ověřit opakovaně bez rotace.
$_SESSION = [];
$heartbeatToken = csrfToken();
$_POST['csrf_token'] = $heartbeatToken;
verifyCsrf(false);
assert_equals($heartbeatToken, csrfToken(), 'CSRF token preserved after non-rotating verify');
assert_equals('', test_session_string('csrf_token_prev'), 'non-rotating verify does not rewrite previous token');
verifyCsrf(false);
assert_equals($heartbeatToken, csrfToken(), 'CSRF token can be reused for non-rotating heartbeat');

// --- 15. relativeTime() ------------------------------------------------------

test_section('relativeTime()');

assert_equals('–', relativeTime(null), 'null returns dash');
assert_equals('–', relativeTime(''), 'empty string returns dash');
assert_equals('–', relativeTime('not-a-date'), 'invalid date returns dash');
assert_equals('právě teď', relativeTime(date('Y-m-d H:i:s')), 'now returns prave ted');
assert_equals('právě teď', relativeTime(date('Y-m-d H:i:s', time() + 60)), 'future returns prave ted');
assert_contains('minut', relativeTime(date('Y-m-d H:i:s', time() - 300)), '5 min ago contains minutami');
assert_contains('hodin', relativeTime(date('Y-m-d H:i:s', time() - 7200)), '2 hours ago contains hodin');

// ─── 16. validateDateTimeLocal() ────────────────────────────────────────────

test_section('validateDateTimeLocal()');

assert_equals('2024-06-15 14:30:00', validateDateTimeLocal('2024-06-15T14:30'), 'valid datetime-local');
assert_equals(null, validateDateTimeLocal(''), 'empty string returns null');
assert_equals(null, validateDateTimeLocal('not-a-date'), 'invalid format returns null');
assert_equals(null, validateDateTimeLocal("2026-12-01T10:\0" . '00'), 'embedded null in editor date returns null');
assert_equals(null, validateDateTimeLocal('2024-13-01T10:00'), 'invalid month returns null');
assert_equals(null, validateDateTimeLocal('2024-06-15 14:30'), 'space instead of T returns null');
assert_equals('2024-01-01 00:00:00', validateDateTimeLocal('2024-01-01T00:00'), 'midnight');

test_section('Podcast platformy a navigace epizod');

assert_equals('český rozhovor', normalizePodcastDiscoveryQuery("  český\nrozhovor  "), 'podcast discovery query normalized');
assert_equals('Technologie', normalizePodcastCategoryFilter('  Technologie  '), 'podcast category filter normalized');
assert_equals('spotify', normalizePodcastPlatformKey('SPOTIFY'), 'known podcast platform normalized');
assert_equals('other', normalizePodcastPlatformKey('unknown-service'), 'unknown podcast platform uses other');
assert_equals('Spotify', podcastPlatformLabel(['platform_key' => 'spotify', 'label' => '']), 'podcast platform default label');
assert_equals('Moje aplikace', podcastPlatformLabel(['platform_key' => 'other', 'label' => 'Moje aplikace']), 'podcast platform custom label');
assert_equals('https://example.test/show', normalizePodcastPlatformUrl('https://example.test/show'), 'safe podcast platform URL accepted');
assert_equals('', normalizePodcastPlatformUrl('javascript:alert(1)'), 'unsafe podcast platform URL rejected');
$podcastNeighborEpisodes = [
    ['id' => 10, 'title' => 'První'],
    ['id' => 20, 'title' => 'Druhá'],
    ['id' => 30, 'title' => 'Třetí'],
];
$podcastMiddleNeighbors = podcastEpisodeNeighbors($podcastNeighborEpisodes, 20);
assert_equals(10, (int)$podcastMiddleNeighbors['previous']['id'], 'podcast previous episode resolved');
assert_equals(30, (int)$podcastMiddleNeighbors['next']['id'], 'podcast next episode resolved');
assert_equals(null, podcastEpisodeNeighbors($podcastNeighborEpisodes, 10)['previous'], 'first podcast episode has no previous');
assert_equals(null, podcastEpisodeNeighbors($podcastNeighborEpisodes, 30)['next'], 'last podcast episode has no next');
assert_equals(['previous' => null, 'next' => null], podcastEpisodeNeighbors($podcastNeighborEpisodes, 99), 'missing podcast episode has no neighbors');

test_section('Statické stránky – stav zveřejnění a úklid historie');
assert_equals(
    ['link:6', 'page:2', 'form:1', 'module:news', 'page:3'],
    orderedNavigationKeys(['module:news', 'page:2', 'page:3', 'form:1', 'link:6'], ['link:6', 'page:2', 'page:2', 'page:9', 'form:1']),
    'Pořadí navigace zahrnuje externí odkazy a formuláře, ne duplicity a neexistující stránky'
);
assert_equals('Naplánováno', pagePublicationLabel('scheduled'), 'Stránka před začátkem publikace');
assert_equals('Publikace skončila', pagePublicationLabel('expired'), 'Stránka po skončení publikace');
require_once dirname(__DIR__) . '/lib/revisions.php';
$revisionLongPrefix = str_repeat('Dlouhý odstavec s českou diakritikou. ', 600);
foreach ([
    ['Stejné', 'Stejné', false, false],
    ['0', '', true, false],
    ['', '0', false, true],
    ['Název', 'Celý název', true, true],
    ['Dům', 'Dům navíc', false, true],
    ['č', 'ř', true, true],
    ['á konec', 'š konec', true, true],
    ['<em>Text</em> & "citace"', '<b>Text</b> & "citace"', true, true],
    [$revisionLongPrefix . 'rok 2025', $revisionLongPrefix . 'rok 2026', true, true],
] as $index => [$oldText, $newText, $deletion, $insertion]) {
    $comparison = revisionComparisonHtml($oldText, $newText);
    foreach (['before' => [$oldText, $deletion], 'after' => [$newText, $insertion]] as $side => [$expectedText, $changed]) {
        assert_equals(h($expectedText), strip_tags($comparison[$side]), "Revize {$index}: úplná a bezpečně vypsaná hodnota {$side}");
        assert_equals($changed, str_contains($comparison[$side], 'id="revision-' . $side . '"'), "Revize {$index}: cíl skoku {$side}");
    }
    assert_equals([$deletion, $insertion], [$comparison['hasDeletion'], $comparison['hasInsertion']], "Revize {$index}: odkazy na změny");
}
assert_contains('>6</ins>', $comparison['after'], 'Revize zvýrazní i změnu za dlouhou shodnou částí');
if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $pageDb = new PDO('sqlite::memory:');
    $pageDb->exec('CREATE TABLE cms_revisions (entity_type TEXT, field_name TEXT)');
    $pageDb->exec("INSERT INTO cms_revisions VALUES ('page', 'preview_token'), ('page', 'title'), ('article', 'title')");
    assert_equals(1, removePagePreviewTokenRevisions($pageDb), 'Úklid odstraní jen revizi náhledového tokenu stránky');
    assert_equals(0, removePagePreviewTokenRevisions($pageDb), 'Opakování úklidu je bezpečné');
    assert_equals(2, (int)$pageDb->query("SELECT COUNT(*) FROM cms_revisions WHERE field_name = 'title'")->fetchColumn(), 'Historie názvů zůstane');
    $pageDb->exec('CREATE TABLE cms_pages (id INTEGER, blog_id INTEGER, slug TEXT, status TEXT, is_published INTEGER, deleted_at TEXT, publish_at TEXT, unpublish_at TEXT)');
    $pageDb->prepare("INSERT INTO cms_pages VALUES (1, 5, ?, 'published', 1, NULL, '2026-01-02 12:00:00', '2026-01-03 12:00:00')")
        ->execute([str_repeat('a', 255)]);
    assert_equals(str_repeat('a', 253) . '-2', uniquePageSlug($pageDb, str_repeat('a', 255), null, 5), 'Do limitu slugu se vejde i přípona');
    assert_equals(str_repeat('a', 255), uniquePageSlug($pageDb, str_repeat('a', 255)), 'Shodný slug v jiném kontextu není překážkou');
    $stateAt = static function (string $now, bool $enabled = true) use ($pageDb): string {
        $sql = str_replace('NOW()', $pageDb->quote($now), pagePublicationStateSql($enabled));
        return (string)$pageDb->query("SELECT {$sql} FROM cms_pages p")->fetchColumn();
    };
    assert_equals('scheduled', $stateAt('2026-01-02 11:59:59'), 'Těsně před zveřejněním');
    assert_equals('published', $stateAt('2026-01-02 12:00:00'), 'Začátek publikace včetně');
    assert_equals('disabled', $stateAt('2026-01-02 12:00:00', false), 'Vypnutý blog nemá dostupnou stránku');
    assert_equals('expired', $stateAt('2026-01-03 12:00:00'), 'Konec publikace už do intervalu nepatří');
}

test_section('Novinky – historie plánovaného zveřejnění');
$newsRevision = newsRevisionSnapshot(['title' => 'Novinka', 'slug' => 'novinka', 'content' => 'Text',
    'publish_at' => '2026-12-12 12:00:00', 'unpublish_at' => '2026-12-13 12:00:00', 'preview_token' => 'private-token']);
assert_equals('2026-12-12 12:00:00', $newsRevision['publish_at'], 'news revision retains scheduled publication');
assert_equals('2026-12-13 12:00:00', $newsRevision['unpublish_at'], 'news revision retains scheduled withdrawal');
assert_equals('', newsRevisionSnapshot([])['publish_at'], 'legacy news without schedule has empty revision value');
assert_false(array_key_exists('preview_token', $newsRevision), 'news revision excludes preview token');

// ═══════════════════════════════════════════════════════════════════════════
// SOUHRN
// ═══════════════════════════════════════════════════════════════════════════

echo "\n══════════════════════════════════════\n";
echo "  Celkem: " . ($_TEST_PASS + $_TEST_FAIL) . " testů\n";
echo "  OK:     {$_TEST_PASS}\n";
echo "  FAIL:   {$_TEST_FAIL}\n";
echo "══════════════════════════════════════\n";

exit(test_failure_count() > 0 ? 1 : 0);
