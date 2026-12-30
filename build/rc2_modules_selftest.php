<?php

declare(strict_types=1);

namespace KoraRc2ModulesTest;

use PDO;
use RuntimeException;

require_once __DIR__ . '/test_sqlite.php';

// Execute production helpers, handlers and views against an isolated database.
// No application bootstrap, persistent writes or outgoing mail are used.
define('BASE_URL', '');
date_default_timezone_set('Europe/Prague');
$checks = 0;
$capabilities = [];
$disabledModules = [];
$writableBlogs = [5];

function same(mixed $actual, mixed $expected, string $label): void
{
    $GLOBALS['checks']++;
    if ($actual !== $expected) {
        throw new RuntimeException($label . ': ' . var_export($actual, true));
    }
}
function source(string $path): string
{
    return (string)file_get_contents(dirname(__DIR__) . '/' . $path);
}
function evaluate(string $code, array $variables = []): mixed
{
    extract($variables, EXTR_SKIP);
    return eval('namespace ' . __NAMESPACE__ . '; use \PDO; use \DateTime; use \DateTimeImmutable; ' . $code);
}
function loadFunction(string $path, string $name): void
{
    if (preg_match('/^function ' . preg_quote($name, '/') . '\b.*?^\}/ms', source($path), $match) !== 1) {
        throw new RuntimeException('Missing production function ' . $name);
    }
    evaluate($match[0]);
}
final class Response extends RuntimeException
{
}
function runFile(string $path, array $variables = []): string
{
    $code = preg_replace('/^require_once [^\r\n]+;\R/m', '', source($path));
    // Real header/exit redirects cannot be caught by the handler's Throwable branch.
    $code = str_replace('} catch (\\Throwable $e) {', '} catch (\\Throwable $e) { if ($e instanceof \\KoraRc2ModulesTest\\Response) { throw $e; }', $code);
    ob_start();
    try {
        evaluate('?>' . $code, $variables);
        return (string)ob_get_contents();
    } catch (Response $response) {
        return $response->getMessage();
    } finally {
        ob_end_clean();
    }
}
function header(string $value): void
{
    if (str_starts_with($value, 'Location: ')) {
        throw new Response(substr($value, 10));
    }
}
function currentUserId(): ?int
{
    return 7;
}
function currentUserHasCapability(string $capability): bool
{
    return in_array($capability, $GLOBALS['capabilities'], true);
}
function isModuleEnabled(string $module): bool
{
    return !in_array($module, $GLOBALS['disabledModules'], true);
}
function canCurrentUserWriteToBlog(int $id): bool
{
    return in_array($id, $GLOBALS['writableBlogs'], true);
}
function requireCapability(string $capability, string $message = ''): void
{
    if (!currentUserHasCapability($capability)) {
        throw new Response('forbidden');
    }
}
function requireModuleEnabled(string $module): void
{
    if (!isModuleEnabled($module)) {
        throw new Response('forbidden');
    }
}
function requireHttpMethods(array $methods): string
{
    if ($methods === ['GET', 'HEAD']) {
        return 'GET';
    }
    if (!in_array('POST', $methods, true)) {
        throw new RuntimeException('Unexpected method in fixture');
    }
    return 'POST';
}
function galleryAlbumPublicVisibilitySql(): string
{
    return 'deleted_at IS NULL';
}
function verifyCsrf(): void
{
    if (($_POST['csrf_token'] ?? '') !== 'test-csrf') {
        throw new Response('csrf-rejected');
    }
}
function db_connect(): PDO
{
    return $GLOBALS['testDb'];
}
function inputInt(string $source, string $name): ?int
{
    $value = filter_var(($source === 'post' ? $_POST : $_GET)[$name] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $value === false ? null : $value;
}
function internalRedirectTarget(string $url, string $fallback): string
{
    return str_starts_with($url, '/') && !str_starts_with($url, '//') ? $url : $fallback;
}
function appendUrlQuery(string $url, array $query): string
{
    return $url . '?' . http_build_query($query);
}
function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function csrfToken(): string
{
    return 'test-csrf';
}
function cspNonce(): string
{
    return 'test-nonce';
}
function honeypotField(): string
{
    return '';
}
function adminHeader(string $title): void
{
}
function adminFooter(): void
{
}
function newWindowLinkSrOnlySuffix(): string
{
    return ' (nové okno)';
}
function hydratePollPresentation(array $poll): array
{
    return $poll + ['excerpt' => ''];
}
function hydrateGalleryPhotoPresentation(array $photo): array
{
    return $photo + ['thumb_url' => '/image', 'public_path' => '/photo', 'label' => 'Photo'];
}
function hydrateGalleryAlbumPresentation(array $album): array
{
    return $album;
}
function normalizeHttpExternalUrl(string $url, bool $relative = false): string
{
    return preg_match('~^https?://~', $url) === 1 ? $url : '';
}
function logAction(string $action, string $details): void
{
    $GLOBALS['issueEffects'][] = ['log', $action, $details];
}
function githubIssueBridgeReady(): bool
{
    return $GLOBALS['issueBridgeReady'];
}
function githubIssueCreate(string $repository, string $title, string $body, array $labels = []): array
{
    $GLOBALS['issueEffects'][] = ['api', $repository, $title, $body, $labels];
    return $GLOBALS['issueApiResult'];
}
function formSubmissionHistoryCreate(PDO $pdo, int $id, ?int $actorId, string $event, string $message): void
{
    if (!empty($GLOBALS['issueHistoryFailure'])) {
        throw new RuntimeException('Simulated history failure');
    }
    $GLOBALS['issueEffects'][] = ['history', $id, $event];
}
function dispatchFormWebhook(array $form, string $event, array $submission, array $fields, array $data, array $extra = []): bool
{
    same(db_connect()->inTransaction(), false, 'Webhook follows commit');
    $GLOBALS['issueEffects'][] = ['webhook', $event, $submission['id']];
    return empty($GLOBALS['issueWebhookFailure']);
}
function koraLog(string $level, string $message, array $context = []): void
{
    if ($message === 'admin poll save failed' && !empty($GLOBALS['pollWriteFailure'])
        && ($context['exception'] ?? null) === $GLOBALS['pollWriteFailure']) {
        return;
    }
    if (!empty($GLOBALS['issueHistoryFailure']) && $message === 'GitHub issue link not committed') {
        return;
    }
    throw new RuntimeException('Unexpected production failure: ' . $message);
}
function saveRevision(PDO $pdo, string $type, int $id, array $old, array $new, bool $requireSuccess = false): void
{
    if ($requireSuccess && $type === 'poll' && ($GLOBALS['pollWriteStep'] ?? '') === 'revision') {
        throw $GLOBALS['pollWriteFailure'];
    }
}
function upsertPathRedirect(PDO $pdo, string $old, string $new, int $statusCode = 301, bool $requireSuccess = false): void
{
    if ($requireSuccess && $old !== $new && ($GLOBALS['pollWriteStep'] ?? '') === 'redirect') {
        throw $GLOBALS['pollWriteFailure'];
    }
}
function pollRevisionSnapshot(array $poll, array $options): array
{
    return [];
}
function pollPublicPath(array $poll): string
{
    return '/polls/' . $poll['slug'];
}
function assertAriaReferences(string $html): \DOMXPath
{
    $doc = new \DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $xpath = new \DOMXPath($doc);
    foreach ($xpath->query('//*[@aria-describedby or @aria-labelledby]') as $element) {
        foreach (['aria-describedby', 'aria-labelledby'] as $attribute) {
            foreach (preg_split('/\s+/', trim($element->getAttribute($attribute))) as $id) {
                if ($id !== '') {
                    same($xpath->query('//*[@id="' . $id . '"]')->length, 1, 'Unique existing ARIA reference ' . $id);
                }
            }
        }
    }
    return $xpath;
}

try {
    set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
        throw new \ErrorException($message, 0, $level, $file, $line);
    });
    foreach (['revisionEntityDefinitions', 'canReadEntityRevisions'] as $function) {
        loadFunction('lib/revisions.php', $function);
    }
    foreach (['canManageOwnBlogOnly', 'canManageOwnNewsOnly'] as $function) {
        loadFunction('auth.php', $function);
    }
    foreach (['foodOrderChoiceKey', 'foodValidateOrderQuantities', 'foodBuildOrderSnapshot', 'normalizeFoodCurrency',
        'foodOrderFulfillmentDefinitions', 'normalizeFoodOrderFulfillmentModes', 'foodPriceLabel',
        'foodCardCanAcceptOrders', 'foodOrderSelectableChoices', 'foodItemIsAvailable', 'foodOrderSelectableItems', 'foodItemVariantDisplayLabel',
        'normalizeGalleryLicenseUrl', 'pollVoteMode', 'pollResultsVisibility', 'pollVoteModeOptions', 'pollResultsVisibilityOptions'] as $function) {
        loadFunction('lib/presentation.php', $function);
    }
    foreach (['adminEditorFormFields', 'adminEditorFormFlashStore', 'adminEditorFormFlashTake',
        'adminFieldHasError', 'adminFieldErrorId', 'adminFieldAttributes', 'adminRenderFieldError'] as $function) {
        loadFunction('admin/layout.php', $function);
    }
    foreach (['pollBallotReview', 'pollEditorReview', 'pollCountedOptions', 'pollWriteLockSql', 'pollLockForWrite', 'pollLockedOptions', 'pollOptionHasVotes', 'pollStoreVote', 'pollDeletePermanently'] as $function) {
        loadFunction('lib/poll_voting.php', $function);
    }
    foreach (['slugify', 'pollSlug', 'uniquePollSlug', 'pollResultPercentage', 'pollVoteSelectionLabel', 'pollSelectedOptionIds', 'pollAllowsMultipleChoices', 'pollConfiguredMaxChoices', 'pollPublicVisibilitySql'] as $function) {
        loadFunction('lib/presentation.php', $function);
    }

    $entity = ['author_id' => '7', 'blog_id' => '5'];
    foreach (revisionEntityDefinitions() as $type => $definition) {
        $capabilities = ['admin_access'];
        same(canReadEntityRevisions($type, $entity), false, $type . ' rejects unrelated staff');
        $capabilities[] = $definition['capability'];
        same(canReadEntityRevisions($type, $entity), true, $type . ' allows its editor');
        $disabledModules = [$definition['module'] !== '' ? $definition['module'] : 'blog'];
        same(canReadEntityRevisions($type, $entity), false, $type . ' respects disabled module');
        $disabledModules = [];
    }
    same(canReadEntityRevisions('unknown', $entity), false, 'Unknown entity denied');
    $capabilities = ['blog_manage_own', 'news_manage_own'];
    same(canReadEntityRevisions('article', ['author_id' => 8, 'blog_id' => 5]), false, 'Another author article denied');
    same(canReadEntityRevisions('article', ['author_id' => 7, 'blog_id' => 6]), false, 'Removed blog membership denied');
    same(canReadEntityRevisions('news', ['author_id' => 8]), false, 'Another author news denied');
    $capabilities = ['content_manage_shared'];
    $disabledModules = ['blog'];
    same(canReadEntityRevisions('page', ['blog_id' => null]), true, 'Global pages do not require blog');
    $disabledModules = [];

    $choice = ['item_id' => 1, 'item_title' => 'Polévka', 'price_amount' => '10.10', 'price_currency' => 'CZK'];
    $choices = ['item-1' => $choice, 'variant-3' => $choice + ['variant_id' => 3]];
    foreach (['120', '-1', '1.5', '1e1', 'abc', ['2'], true, 1.5] as $invalid) {
        $result = foodValidateOrderQuantities($choices, ['item-1' => $invalid]);
        same(isset($result['errors']['qty-item-1']), true, 'Invalid quantity rejected');
        same($result['quantities'], [], 'Invalid quantity not clamped or coerced');
    }
    $result = foodValidateOrderQuantities($choices, ['item-1' => '99', 'variant-3' => '2']);
    same($result['quantities'], ['item-1' => 99, 'variant-3' => 2], 'Item and variant remain distinct');
    same($result['errors'], [], 'Valid quantities accepted');
    same(foodValidateOrderQuantities($choices, [1 => '2'])['quantities'], ['item-1' => 2], 'Legacy numeric key supported');
    same(isset(foodValidateOrderQuantities($choices, [1 => '2', 'item-1' => '3'])['errors']['items']), true, 'Aliased duplicate rejected');
    same(isset(foodValidateOrderQuantities($choices, ['item-1' => '1', 'variant-99' => '1'])['errors']['items']), true, 'Stale basket is not partially accepted');
    same(foodValidateOrderQuantities($choices, ['item-99' => '0', 'item-1' => ''])['errors'], [], 'Unselected old fields harmless');
    same(isset(foodValidateOrderQuantities($choices, 'invalid')['errors']['items']), true, 'Non-array selection rejected');
    same(foodBuildOrderSnapshot($choices, ['item-1' => 3])['total'], '30.30', 'Complete total');
    $choices['variant-3']['price_amount'] = null;
    same(foodBuildOrderSnapshot($choices, ['item-1' => 3, 'variant-3' => 1])['total'], null, 'Unknown price cannot become zero');
    $choices['variant-3']['price_amount'] = '0.00';
    same(foodBuildOrderSnapshot($choices, ['item-1' => 3, 'variant-3' => 1])['total'], '30.30', 'Explicit zero is a known price');
    $choices['variant-3']['price_currency'] = 'EUR';
    same(foodBuildOrderSnapshot($choices, ['item-1' => 3, 'variant-3' => 1])['total'], null, 'Mixed currencies not added');

    foreach (['contact', 'food-order'] as $view) {
        $html = runFile('themes/default/views/modules/' . $view . '.php', [
            'success' => true, 'errors' => ['Uloženo, oznámení se nepodařilo odeslat.'], 'referenceCode' => 'TEST-123',
        ]);
        same(str_contains($html, 'Uloženo, oznámení se nepodařilo odeslat.'), true, $view . ' shows notification failure');
        same(str_contains($html, 'znovu neodesílejte'), true, $view . ' discourages duplicates');
        same(str_contains($html, '<form'), false, $view . ' saved message is not an editable retry');
        assertAriaReferences($html);
    }
    $item = ['id' => 1, 'title' => 'Polévka', 'price_amount' => '10.10', 'price_currency' => 'CZK'];
    $variantItem = ['id' => 2, 'title' => 'Varianta', 'variants' => [['id' => 3, 'label' => 'Velká', 'price_label' => '']]];
    $html = runFile('themes/default/views/modules/food-order.php', [
        'card' => ['title' => 'Menu', 'slug' => 'menu', 'orders_enabled' => 1, 'is_publicly_visible' => true,
            'sections' => [['items' => [$item, $variantItem]]]],
        'selectableItems' => [$item, $variantItem], 'success' => false,
        'fieldErrors' => ['qty-item-1' => 'Celé číslo.', 'qty-variant-3' => 'Celé číslo.'],
        'formData' => ['quantities' => ['item-1' => '120', 'variant-3' => '1.5']], 'captchaExpr' => '2 + 2',
    ]);
    $xpath = assertAriaReferences($html);
    same($xpath->query('//input[@name="qty[item-1]" and @aria-invalid="true" and @value="120"]')->length, 1, 'Item preserves rejected quantity and field error');
    same($xpath->query('//input[@name="qty[variant-3]" and @aria-invalid="true" and @value="1.5"]')->length, 1, 'Variant preserves rejected quantity and field error');

    $testDb = new \KoraTestSqlite('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_STRINGIFY_FETCHES => getenv('KORA_RC_STRINGIFY_FETCHES') === '1']);
    $testDb->exec('CREATE TABLE cms_polls (id INTEGER PRIMARY KEY, question TEXT, slug TEXT, description TEXT, vote_mode TEXT,
        max_choices INTEGER, results_visibility TEXT, status TEXT, start_date TEXT, end_date TEXT, meta_title TEXT, meta_description TEXT)');
    $testDb->exec("INSERT INTO cms_polls VALUES (1,'Original','original','','single',NULL,'after_vote','active',NULL,NULL,'','')");
    $testDb->exec('CREATE TABLE cms_poll_options (id INTEGER PRIMARY KEY, poll_id INTEGER, option_text TEXT, sort_order INTEGER)');
    $testDb->exec("INSERT INTO cms_poll_options VALUES (10,1,'One',0),(11,1,'Two',1),(20,2,'Foreign',0)");
    $testDb->exec('ALTER TABLE cms_polls ADD deleted_at TEXT');
    $testDb->createFunction('NOW', static fn (): string => date('Y-m-d H:i:s'));
    $testDb->exec('CREATE TABLE cms_poll_votes (poll_id INTEGER, option_id INTEGER, ip_hash TEXT, vote_session_id INTEGER,
        UNIQUE(poll_id, option_id, ip_hash))');
    $testDb->exec('CREATE TABLE cms_poll_vote_sessions (id INTEGER PRIMARY KEY, poll_id INTEGER, voter_hash TEXT,
        UNIQUE(poll_id, voter_hash))');
    $capabilities = ['content_manage_shared'];
    $reviewPoll = static fn (): string => pollEditorReview(db_connect()->query('SELECT * FROM cms_polls WHERE id=1')->fetch(), pollCountedOptions(db_connect(), 1));
    $post = ['csrf_token' => 'test-csrf', 'id' => '1', 'question' => 'Rozepsaná otázka', 'slug' => 'updated',
        'poll_review' => $reviewPoll(), 'status' => 'active', 'vote_mode' => 'single', 'max_choices' => '',
        'results_visibility' => 'after_vote', 'end_date' => '', 'end_time' => '', 'meta_title' => '', 'meta_description' => '',
        'description' => 'Rozepsaný popis', 'options' => ['První', 'Druhá'], 'option_ids' => ['10', '11'],
        'start_date' => '2026-10-02', 'start_time' => '15:42'];
    foreach ([['10', '10'], ['10', '20'], ['10', '999'], ['10', ['11']], ['10', '-1']] as $ids) {
        $_POST = array_replace($post, ['option_ids' => $ids]);
        $_GET = ['id' => '1', 'err' => 'invalid_options'];
        $_SESSION = [];
        $before = $testDb->query('SELECT * FROM cms_poll_options ORDER BY id')->fetchAll();
        same(str_contains(runFile('admin/polls_save.php'), 'err=invalid_options'), true, 'Reject invalid option references');
        same($testDb->query('SELECT * FROM cms_poll_options ORDER BY id')->fetchAll(), $before, 'Rejection changes no options');
        same($testDb->query('SELECT question FROM cms_polls WHERE id=1')->fetchColumn(), 'Original', 'Rejection changes no poll');
        $html = runFile('admin/polls_form.php');
        $xpath = assertAriaReferences($html);
        same($xpath->query('//input[@name="question"]')->item(0)->getAttribute('value'), $post['question'], 'Poll question survives redirect');
        same($xpath->query('//input[@name="start_time"]')->item(0)->getAttribute('value'), '15:42', 'Poll split time survives redirect');
        same(str_contains($html, 'První'), true, 'Poll option text survives redirect');
        same(adminEditorFormFlashTake('poll', 1), [], 'Poll flash consumed once');
    }
    $_POST = array_replace($post, ['id' => '', 'option_ids' => ['0', '0'], 'start_time' => '99:99']);
    unset($_POST['poll_review']);
    $_GET = ['err' => 'dates'];
    $_SESSION = [];
    same(str_contains(runFile('admin/polls_save.php'), 'err=dates'), true, 'Invalid time rejects new poll');
    same((int)$testDb->query('SELECT COUNT(*) FROM cms_polls')->fetchColumn(), 1, 'Invalid new poll was not inserted');
    $xpath = assertAriaReferences(runFile('admin/polls_form.php'));
    same($xpath->query('//input[@name="question"]')->item(0)->getAttribute('value'), $post['question'], 'New poll question survives date error');
    same($xpath->query('//input[@name="start_time" and @aria-invalid="true"]')->item(0)->getAttribute('value'), '99:99', 'New poll date error retains raw value');
    same($xpath->query('//input[@name="options[]"]')->item(0)->getAttribute('value'), 'První', 'New poll option survives date error');
    same($xpath->query('//fieldset[@id="options-fieldset" and @aria-describedby="poll-options-help"]')->length, 1, 'Options instructions describe the group');
    $_POST = $post;
    same(runFile('admin/polls_save.php'), '/admin/polls.php', 'Valid poll edit succeeds');
    same($testDb->query('SELECT option_text FROM cms_poll_options WHERE id=10')->fetchColumn(), 'První', 'Valid option updated');
    $_POST['question'] = 'Outdated question';
    same(str_contains(runFile('admin/polls_save.php'), 'err=changed'), true, 'An old editor cannot replace the last saved ballot');
    $_GET = ['id' => '1', 'err' => 'changed'];
    same(str_contains(runFile('admin/polls_form.php'), 'Outdated question'), false, 'Stale draft is not replayed with a fresh review');
    $post['poll_review'] = $reviewPoll();
    foreach (['revision', 'redirect'] as $step) {
        $GLOBALS['pollWriteStep'] = $step;
        $GLOBALS['pollWriteFailure'] = new RuntimeException('Simulated poll ' . $step . ' failure');
        $_POST = ['slug' => 'rollback', 'options' => ['Rollback', 'Druhá']] + $post;
        same(str_contains(runFile('admin/polls_save.php'), 'err=save'), true, 'Report failed poll ' . $step);
        same($testDb->inTransaction(), false, 'Release lock on failed ' . $step);
        same($reviewPoll(), $post['poll_review'], 'Roll back slug and options on failed ' . $step);
        unset($GLOBALS['pollWriteStep'], $GLOBALS['pollWriteFailure']);
    }
    $_POST = ['results_visibility' => 'invalid'] + $post;
    same(str_contains(runFile('admin/polls_save.php'), 'err=results_visibility'), true, 'Reject invalid visibility');
    $_POST = $post;
    unset($_POST['results_visibility']);
    same(str_contains(runFile('admin/polls_save.php'), 'err=incomplete'), true, 'Missing visibility must not silently open results');
    $_POST = $post;
    $testDb->exec("UPDATE cms_polls SET deleted_at='2026-01-01' WHERE id=1");
    same(runFile('admin/polls_save.php'), '/admin/polls.php', 'Stale submit cannot edit trash');
    same(runFile('admin/polls_form.php'), '/admin/polls.php', 'Editor cannot load trash');
    $testDb->exec('UPDATE cms_polls SET deleted_at=NULL WHERE id=1');

    $testDb->exec('UPDATE cms_polls SET start_date=NULL, vote_mode="multiple", max_choices=2 WHERE id=1');
    $cast = static function (mixed $single, mixed $multiple, string $hash = 'visitor'): array {
        $pdo = db_connect();
        $pdo->beginTransaction();
        try {
            $result = pollStoreVote($pdo, 1, $single, $multiple, $hash);
            if ($result['error'] === '') {
                $pdo->commit();
            } else {
                $pdo->rollBack();
            }
            return $result;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    };
    try {
        pollStoreVote($testDb, 1, null, [10], 'visitor');
        same(true, false, 'Vote without transaction must fail');
    } catch (\LogicException) {
        same($testDb->inTransaction(), false, 'Parent lock requires a transaction');
    }
    same($cast(null, [])['error'], 'no_option', 'Empty vote rejected');
    same($cast(null, [10, ['11']])['error'], 'invalid_option', 'Never silently save a partial vote');
    $testDb->beginTransaction();
    same(pollStoreVote($testDb, 1, null, [10], 'visitor', 'old')['error'], 'changed', 'Stale ballot rejected under lock');
    $testDb->rollBack();
    same($cast(null, [10, 20])['error'], 'invalid_option', 'Foreign option rejected');
    same((int)$testDb->query('SELECT COUNT(*) FROM cms_poll_vote_sessions')->fetchColumn(), 0, 'Rejection creates no session');
    $testDb->exec('UPDATE cms_polls SET status="closed" WHERE id=1');
    same($cast(null, [10])['error'], 'closed', 'Closed poll cannot accept votes');
    $testDb->exec('UPDATE cms_polls SET status="active", deleted_at="2026-01-01" WHERE id=1');
    same($cast(null, [10])['error'], 'closed', 'Deleted poll cannot accept votes');
    $testDb->exec('UPDATE cms_polls SET deleted_at=NULL, start_date="2999-01-01" WHERE id=1');
    same($cast(null, [10])['error'], 'closed', 'Scheduled poll cannot accept votes');
    $testDb->exec('UPDATE cms_polls SET start_date=NULL, end_date="2000-01-01" WHERE id=1');
    same($cast(null, [10])['error'], 'closed', 'Expired poll cannot accept votes');
    $testDb->exec('UPDATE cms_polls SET end_date=NULL, max_choices=1 WHERE id=1');
    same($cast(null, [10, 11])['error'], 'too_many_options', 'Current limit enforced');
    $testDb->exec('UPDATE cms_polls SET max_choices=2 WHERE id=1');
    $testDb->exec("CREATE TRIGGER fail_second_vote BEFORE INSERT ON cms_poll_votes WHEN NEW.option_id=11
        BEGIN SELECT RAISE(ABORT, 'simulated storage failure'); END");
    try {
        $cast(null, [10, 11]);
        same(true, false, 'Simulated DB failure must propagate');
    } catch (\PDOException) {
        same((int)$testDb->query('SELECT COUNT(*) FROM cms_poll_vote_sessions')->fetchColumn(), 0, 'DB failure rolls back session');
        same((int)$testDb->query('SELECT COUNT(*) FROM cms_poll_votes')->fetchColumn(), 0, 'DB failure rolls back first selected vote');
    }
    $testDb->exec('DROP TRIGGER fail_second_vote');
    same($cast(null, ['10', '11', '10'])['error'], '', 'Valid deduplicated multiple vote succeeds');
    same((int)$testDb->query('SELECT COUNT(*) FROM cms_poll_votes')->fetchColumn(), 2, 'Two selections are atomic');
    same($cast(null, [10])['error'], 'already_voted', 'Repeat vote detected under lock');
    $testDb->exec("INSERT INTO cms_poll_votes (poll_id, option_id, ip_hash) VALUES (1,10,'legacy')");
    same($cast(null, [11], 'legacy')['error'], 'already_voted', 'Legacy vote without session also deduplicates');
    $post = ['poll_review' => $reviewPoll(), 'vote_mode' => 'multiple', 'max_choices' => '2', 'start_date' => '', 'start_time' => ''] + $post;
    same((int)pollCountedOptions($testDb, 1)[0]['voter_count'], 2, 'Legacy and session votes count both voters once');
    foreach (['question' => 'Jiná otázka', 'options' => ['Přepsáno', 'Druhá'], 'vote_mode' => 'single'] as $field => $value) {
        $_POST = [$field => $value] + $post;
        same(str_contains(runFile('admin/polls_save.php'), 'err=has_votes'), true, 'No relabelling of cast votes: ' . $field);
    }
    $_POST = array_replace($post, ['options' => ['Druhá', 'Nová'], 'option_ids' => ['11', '0']]);
    same(str_contains(runFile('admin/polls_save.php'), 'err=has_votes'), true, 'Cannot remove voted option');
    same($testDb->inTransaction(), false, 'Rejected editor releases transaction');
    $_GET = ['id' => '1', 'err' => 'has_votes'];
    $lockedHtml = runFile('admin/polls_form.php');
    $lockedDom = assertAriaReferences($lockedHtml);
    same($lockedDom->query('//input[@name="options[]" and @readonly]')->length, 2, 'All options read only after voting');
    same($lockedDom->query('//fieldset[@id="options-fieldset" and @aria-describedby="poll-locked"]')->length, 1, 'Locked group explains why options cannot be changed');
    same($lockedDom->query('//input[@name="question" and @readonly]')->length, 1, 'Question read only after voting');
    same($lockedDom->query('//input[@name="question" and (@required or @aria-required="true")]')->length, 0, 'Locked question does not demand input');
    same(str_contains($lockedHtml, 'Nová'), false, 'Uncommitted option must not appear in results');
    $_POST = ['status' => 'closed', 'results_visibility' => 'hidden'] + $post;
    same(runFile('admin/polls_save.php'), '/admin/polls.php', 'Closing a voted poll remains possible');
    same($testDb->query('SELECT status FROM cms_polls WHERE id=1')->fetchColumn(), 'closed', 'Closing poll preserves ballot');
    same((int)$testDb->query('SELECT COUNT(*) FROM cms_poll_options WHERE id=10')->fetchColumn(), 1, 'Voted option remains');
    loadFunction('admin/import.php', 'importPollBallots');
    $testDb->beginTransaction();
    $testDb->exec('ALTER TABLE cms_polls ADD created_at TEXT');
    $testDb->exec('ALTER TABLE cms_polls ADD updated_at TEXT');
    $longQuestion = str_repeat('ž', 500);
    $longSlug = uniquePollSlug($testDb, $longQuestion);
    same($longSlug, str_repeat('z', 255), 'Generated poll slug fits its column');
    $testDb->prepare('UPDATE cms_polls SET slug=? WHERE id=1')->execute([$longSlug]);
    same(uniquePollSlug($testDb, $longQuestion), str_repeat('z', 253) . '-2', 'Poll slug reserves space for the suffix');
    $incomingPolls = [];
    $incomingOptions = [];
    foreach ([1, 2, 3, 4, 5] as $sourceId) {
        $incomingPolls[] = ['id' => (string)$sourceId, 'question' => 'Import ' . $sourceId, 'slug' => 'import-' . $sourceId,
            'deleted_at' => $sourceId === 4 ? '2026-01-01' : null];
        $incomingOptions[] = ['id' => 100 + $sourceId, 'poll_id' => $sourceId, 'option_text' => 'Last', 'sort_order' => 1];
        if ($sourceId !== 5) {
            $incomingOptions[] = ['id' => $sourceId === 3 ? 10 : 200 + $sourceId, 'poll_id' => $sourceId, 'option_text' => 'First'];
        }
    }
    same(importPollBallots($testDb, $incomingPolls, $incomingOptions), 1, 'Skip occupied, orphaned, trashed and incomplete polls');
    same(importPollBallots($testDb, $incomingPolls, $incomingOptions), 0, 'Re-import does not append options');
    same(
        $testDb->query('SELECT option_text FROM cms_poll_options WHERE poll_id=1 ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN),
        ['První', 'Druhá'],
        'No imported options on a local voted poll'
    );
    same(
        $testDb->query('SELECT option_text FROM cms_poll_options WHERE poll_id=3 ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN),
        ['First', 'Last'],
        'Option ID collision preserves the full new ballot and order'
    );
    $testDb->exec("UPDATE cms_polls SET deleted_at='2026-01-01' WHERE id=1");
    $exportSource = source('admin/export.php');
    foreach (['polls' => 'id', 'poll_options' => 'poll_id'] as $name => $idField) {
        same(preg_match('~\x27' . $name . '\x27\s*=>\s*"([^"]+)"~', $exportSource, $sql), 1, 'Find poll export query');
        $exported = $testDb->query($sql[1])->fetchAll(PDO::FETCH_ASSOC);
        same(array_map('intval', array_column($exported, $idField)), $name === 'polls' ? [3] : [3, 3], 'Skip trash and orphaned options in ' . $name);
    }
    $testDb->rollBack();
    $pollOptions = $testDb->query('SELECT * FROM cms_poll_options WHERE poll_id=1')->fetchAll();
    $html = runFile('themes/default/views/modules/polls-index.php', [
        'poll' => ['id' => 1, 'question' => 'Question', 'slug' => 'original', 'vote_mode' => 'multiple', 'max_choices' => 2],
        'options' => $pollOptions, 'showForm' => true, 'voted' => false, 'isActive' => true, 'hasVoted' => false,
        'resultsVisible' => false, 'voteErrorMessage' => 'Hlas se nepodařilo uložit. Zkuste to prosím znovu.',
        'selectedOptionIds' => [10, 11],
    ]);
    $xpath = assertAriaReferences($html);
    same($xpath->query('//input[@type="checkbox" and @checked]')->length, 2, 'Rejected vote keeps selections');
    same($xpath->query('//fieldset[@aria-describedby="poll-vote-error-message-1"]')->length, 1, 'Group references existing error');
    same($xpath->query('//*[@role="alert"]')->length, 1, 'Vote failure announced once');
    $testDb->exec('CREATE TABLE cms_revisions (entity_type TEXT, entity_id INTEGER)');
    $testDb->exec('CREATE TABLE cms_redirects (new_path TEXT COLLATE NOCASE)');
    $testDb->exec("INSERT INTO cms_revisions VALUES ('poll',1),('poll',2)");
    $pollTarget = pollPublicPath(['id' => 1, 'slug' => 'updated']);
    $testDb->prepare('INSERT INTO cms_redirects VALUES (?), (?)')->execute([$pollTarget, strtoupper($pollTarget)]);
    $testDb->exec("INSERT INTO cms_redirects VALUES ('/unrelated')");
    $pollSnapshot = static fn (): array => array_map(
        static fn (string $table): array => db_connect()->query('SELECT * FROM ' . $table)->fetchAll(),
        ['cms_polls', 'cms_poll_options', 'cms_poll_votes', 'cms_poll_vote_sessions', 'cms_revisions', 'cms_redirects']
    );
    $before = $pollSnapshot();
    same(pollDeletePermanently($testDb, 1), false, 'Trash purge rejects active poll');
    same($pollSnapshot(), $before, 'Rejected purge preserves all children and votes');
    same(pollDeletePermanently($testDb, 999), false, 'Missing poll purge rejected');
    $testDb->exec('UPDATE cms_polls SET deleted_at="2026-10-02" WHERE id=1');
    $before = $pollSnapshot();
    $testDb->exec("CREATE TRIGGER fail_poll_cleanup BEFORE DELETE ON cms_poll_options
        BEGIN SELECT RAISE(ABORT, 'simulated cleanup failure'); END");
    try {
        pollDeletePermanently($testDb, 1);
        same(true, false, 'Cleanup failure must propagate');
    } catch (\PDOException) {
        same($pollSnapshot(), $before, 'Failed cleanup rolls back votes, sessions and options');
        same($testDb->inTransaction(), false, 'Failed cleanup releases lock');
    }
    $testDb->exec('DROP TRIGGER fail_poll_cleanup');
    same(pollDeletePermanently($testDb, 1), true, 'Deleted poll can be purged');
    foreach (['cms_polls', 'cms_poll_options', 'cms_poll_votes', 'cms_poll_vote_sessions'] as $table) {
        $key = $table === 'cms_polls' ? 'id' : 'poll_id';
        same((int)$testDb->query('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $key . '=1')->fetchColumn(), 0, $table . ' cleaned atomically');
    }
    same((int)$testDb->query('SELECT COUNT(*) FROM cms_revisions WHERE entity_id=2')->fetchColumn(), 1, 'Unrelated history preserved');
    same((int)$testDb->query("SELECT COUNT(*) FROM cms_redirects WHERE new_path='/unrelated'")->fetchColumn(), 1, 'Unrelated redirect preserved');
    same($testDb->query("SELECT new_path FROM cms_redirects WHERE new_path <> '/unrelated'")->fetchAll(PDO::FETCH_COLUMN), [strtoupper($pollTarget)], 'Only the exact redirect target is removed');
    $testDb->exec("INSERT INTO cms_polls (id,question,slug,status) VALUES (2,'Bulk','bulk','active')");
    same(pollDeletePermanently($testDb, 2, false), true, 'Explicit bulk purge accepts active poll');

    foreach (['galleryPhotoReview', 'galleryAdminPhotoFilters', 'galleryAdminPhotosUrl'] as $function) {
        loadFunction('lib/gallery.php', $function);
    }
    $capabilities = ['content_manage_shared', 'content_approve_shared'];
    $testDb->exec('CREATE TABLE cms_gallery_albums (id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT)');
    $testDb->exec("INSERT INTO cms_gallery_albums (id,name) VALUES (1,'Album'),(2,'Other')");
    $testDb->exec('CREATE TABLE cms_gallery_photos (id INTEGER PRIMARY KEY, album_id INTEGER, title TEXT, slug TEXT,
        alt_text TEXT, caption TEXT, description TEXT, credit TEXT, license_label TEXT, license_url TEXT,
        taken_at TEXT, location_label TEXT, sort_order INTEGER, is_published INTEGER, deleted_at TEXT)');
    $testDb->exec("INSERT INTO cms_gallery_photos VALUES (1,1,'Original','original','','','','','','',NULL,'',0,1,NULL)");
    $_POST = ['csrf_token' => 'test-csrf', 'mode' => 'edit', 'id' => '1', 'album_id' => '1', 'title' => 'Nový titulek',
        'photo_review' => galleryPhotoReview($testDb->query('SELECT * FROM cms_gallery_photos')->fetch()), 'sort_order' => '0',
        'slug' => 'new', 'alt_text' => 'Výstižný alternativní text', 'caption' => 'Nový popisek', 'description' => 'Dlouhý popis',
        'credit' => 'Autor', 'license_url' => 'javascript:bad', 'taken_at' => '2026-09-05'];
    $_SESSION = [];
    same(str_contains(runFile('admin/gallery_photo_save.php'), 'err=license_url'), true, 'Invalid photo license rejected');
    same($testDb->query('SELECT title FROM cms_gallery_photos WHERE id=1')->fetchColumn(), 'Original', 'Invalid metadata leaves DB intact');
    same(adminEditorFormFlashTake('gallery_photo', 1, 2), [], 'Metadata flash does not leak to another album');
    $_GET = ['id' => '1', 'album_id' => '1', 'err' => 'license_url'];
    $html = runFile('admin/gallery_photo_form.php');
    $xpath = assertAriaReferences($html);
    same($xpath->query('//input[@name="alt_text"]')->item(0)->getAttribute('value'), $_POST['alt_text'], 'Photo alt survives redirect');
    same($xpath->query('//textarea[@name="description"]')->item(0)->textContent, $_POST['description'], 'Photo description survives redirect');
    same($xpath->query('//input[@name="is_published" and @checked]')->length, 0, 'Unchecked publication survives redirect');
    same(adminEditorFormFlashTake('gallery_photo', 1, 1), [], 'Metadata flash consumed once');
    $_POST['sort_order'] = '-3';
    same(str_contains(runFile('admin/gallery_photo_save.php'), 'err=sort_order'), true, 'Invalid order is not coerced to zero');
    $_GET['err'] = 'sort_order';
    $xpath = assertAriaReferences(runFile('admin/gallery_photo_form.php'));
    same($xpath->query('//input[@id="sort_order" and @aria-invalid="true" and @value="-3"]')->length, 1, 'Invalid position is retained and labelled');
    $_POST['sort_order'] = '0';
    runFile('admin/gallery_photo_save.php');
    $testDb->exec("UPDATE cms_gallery_photos SET title = 'Revised' WHERE id = 1");
    $xpath = assertAriaReferences(runFile('admin/gallery_photo_form.php'));
    same($xpath->query('//input[@name="title" and @value="Revised"]')->length, 1, 'Stale flash cannot mask changes by another editor');
    same(str_contains(runFile('admin/gallery_photo_save.php'), 'err=changed'), true, 'Stale photo edit rejected');
    $testDb->exec("UPDATE cms_gallery_photos SET title = 'Original' WHERE id = 1");
    $testDb->exec("UPDATE cms_gallery_photos SET deleted_at='2026-12-12' WHERE id=1");
    $_POST['license_url'] = '';
    runFile('admin/gallery_photo_save.php');
    same($testDb->query('SELECT title FROM cms_gallery_photos WHERE id=1')->fetchColumn(), 'Original', 'Stale editor leaves trashed photo intact');
    foreach (['githubIssueDraftValues', 'githubIssueDraftErrorFields', 'githubIssueDraftStore', 'githubIssueDraftPull',
        'normalizeGitHubRepository', 'githubIssueParseUrl', 'githubIssueWebhookReview', 'githubIssueSubmissionLock',
        'formSubmissionHasGitHubIssueData', 'githubIssueSaveLink', 'githubIssueLinkDraftStore', 'githubIssueLinkDraftPull'] as $function) {
        loadFunction('lib/github.php', $function);
    }
    loadFunction('lib/webhooks.php', 'formWebhookEventDefinitions');
    loadFunction('lib/webhooks.php', 'formWebhookEventList');
    $testDb->createFunction('DATABASE', static fn (): string => 'fixture');
    $testDb->createFunction('CONCAT', static fn (...$parts): string => implode('', $parts));
    $testDb->createFunction('SHA2', static fn (string $key, int $bits): string => hash('sha256', $key));
    $testDb->createFunction('GET_LOCK', static function (string $key, int $timeout): int {
        if (isset($GLOBALS['issueLock'])) {
            return 0;
        }
        $GLOBALS['issueLock'] = $key;
        return 1;
    });
    $testDb->createFunction('RELEASE_LOCK', static function (string $key): int {
        same($GLOBALS['issueLock'], $key, 'Unlock only the acquired submission');
        unset($GLOBALS['issueLock']);
        return 1;
    });
    $testDb->createFunction('NOW', static fn (): string => '2026-09-05 12:00:00');
    $testDb->exec('CREATE TABLE cms_forms (id INTEGER PRIMARY KEY, title TEXT, slug TEXT, webhook_enabled INTEGER, webhook_url TEXT, webhook_events TEXT)');
    $testDb->exec("INSERT INTO cms_forms VALUES (1, 'Issue test', 'issue-test', 1, 'https://example.test/secret', 'github_issue_created,github_issue_linked')");
    $issueForm = $testDb->query('SELECT * FROM cms_forms')->fetch();
    $testDb->exec('CREATE TABLE cms_form_submissions (id INTEGER PRIMARY KEY, form_id INTEGER, data TEXT,
        github_issue_repository TEXT, github_issue_number INTEGER, github_issue_url TEXT, updated_at TEXT)');
    $testDb->exec("INSERT INTO cms_form_submissions VALUES (17, 1, '{}', '', NULL, '', NULL)");
    $testDb->exec('CREATE TABLE cms_form_fields (id INTEGER PRIMARY KEY, form_id INTEGER, name TEXT, sort_order INTEGER)');
    $capabilities = ['settings_manage'];
    $issueBridgeReady = true;
    $issueApiResult = ['ok' => true, 'status' => 201, 'repository' => 'owner/repo', 'number' => 123, 'url' => 'https://github.com/owner/repo/issues/123'];
    $post = ['csrf_token' => 'test-csrf', 'id' => '17', 'redirect' => '/admin/form_submission.php?id=17',
        'issue_webhook_review' => githubIssueWebhookReview($issueForm, 'github_issue_created', 17),
        'issue_action' => 'create', 'repository' => 'owner/repo', 'title' => 'Můj návrh', 'body' => "Text\nissue", 'labels' => 'bug, review'];
    $issueEffects = [];
    $before = $testDb->query('SELECT * FROM cms_form_submissions')->fetchAll();
    foreach ([[], ['confirm_form_submission_issue_create_17' => ['1']], ['confirm_form_submission_issue_create_18' => '1']] as $confirmation) {
        $_POST = $post + $confirmation;
        same(str_contains(runFile('admin/form_submission_issue.php'), 'issue=confirm_required'), true, 'Unconfirmed issue rejected before API');
        same($issueEffects, [], 'Rejection has no API, history, log or webhook effect');
        same($testDb->query('SELECT * FROM cms_form_submissions')->fetchAll(), $before, 'Rejected issue leaves data untouched');
        same(githubIssueDraftPull(17)['draft'], githubIssueDraftValues($post), 'Rejected issue preserves all fields');
    }
    $confirmed = $post + ['confirm_form_submission_issue_create_17' => '1'];
    $_POST = array_replace($confirmed, ['csrf_token' => 'wrong']);
    same(runFile('admin/form_submission_issue.php'), 'csrf-rejected', 'CSRF remains mandatory');
    $_POST = $confirmed;
    $capabilities = ['admin_access'];
    same(runFile('admin/form_submission_issue.php'), 'forbidden', 'Confirmation does not bypass capability');
    $capabilities = ['settings_manage'];
    $_POST = array_replace($confirmed, ['issue_action' => 'unexpected']);
    same(str_contains(runFile('admin/form_submission_issue.php'), 'issue=invalid_action'), true, 'Unknown action never falls through to creation');
    $_POST = array_replace($confirmed, ['title' => ' ']);
    same(str_contains(runFile('admin/form_submission_issue.php'), 'issue=invalid'), true, 'Confirmed but invalid draft is rejected');
    same(githubIssueDraftPull(17)['error_fields'], ['github_issue_title'], 'Only invalid title is identified');
    $_POST = $confirmed;
    $issueBridgeReady = false;
    same(str_contains(runFile('admin/form_submission_issue.php'), 'issue=not_ready'), true, 'Disabled bridge rejects even confirmed drafts');
    same(githubIssueDraftPull(17)['draft'], githubIssueDraftValues($post), 'Disabled bridge retains draft');
    same($issueEffects, [], 'All preflight failures remain effect-free');
    $issueBridgeReady = true;
    $issueApiResult = ['ok' => false, 'status' => 0, 'error' => 'Simulated timeout'];
    same(str_contains(runFile('admin/form_submission_issue.php'), 'issue=failed'), true, 'API failure uses PRG');
    same(array_column($issueEffects, 0), ['api'], 'Failed API cannot write history, log or dispatch webhook');
    same($testDb->query('SELECT * FROM cms_form_submissions')->fetchAll(), $before, 'Failed API leaves link unchanged');
    same(githubIssueDraftPull(17)['draft'], githubIssueDraftValues($post), 'Failed API retains draft');
    $issueEffects = [];
    $issueApiResult = ['ok' => true, 'status' => 201, 'repository' => 'owner/repo', 'number' => 123, 'url' => 'https://github.com/owner/repo/issues/123'];
    githubIssueDraftStore(17, githubIssueDraftValues($post));
    same(str_contains(runFile('admin/form_submission_issue.php'), 'issue=created'), true, 'Confirmed creation completes');
    same($issueEffects[0], ['api', 'owner/repo', 'Můj návrh', "Text\nissue", ['bug', 'review']], 'API receives reviewed draft');
    same(array_column($issueEffects, 0), ['api', 'history', 'log', 'webhook'], 'Confirmed effects happen once in order');
    same($testDb->query('SELECT github_issue_url FROM cms_form_submissions WHERE id=17')->fetchColumn(), $issueApiResult['url'], 'Created issue is linked');
    same(githubIssueDraftPull(17), [], 'Success clears old draft');
    $issueEffects = [];
    same(str_contains(runFile('admin/form_submission_issue.php'), 'issue=exists'), true, 'Repeat POST cannot create an already linked issue');
    same($issueEffects, [], 'Repeat POST has no effects');

    $linkPost = ['csrf_token' => 'test-csrf', 'id' => '17', 'issue_action' => 'link',
        'existing_issue_url' => 'https://github.com/owner/repo/issues/99#note',
        'issue_webhook_review' => githubIssueWebhookReview($issueForm, 'github_issue_linked', 17)];
    $linkConfirmed = $linkPost + ['confirm_form_submission_issue_link_17' => '1'];
    $_POST = $linkConfirmed;
    same(str_contains(runFile('admin/form_submission_issue.php'), 'issue=exists'), true, 'Link cannot replace a created issue');
    same($issueEffects, [], 'No repeat webhook');
    $testDb->exec("UPDATE cms_form_submissions SET github_issue_repository='', github_issue_number=NULL, github_issue_url='', updated_at=NULL");
    foreach ([[], ['confirm_form_submission_issue_link_18' => '1'], ['confirm_form_submission_issue_link_17' => ['1']]] as $confirmation) {
        $_POST = $linkPost + $confirmation;
        same(str_contains(runFile('admin/form_submission_issue.php'), 'issue=link_confirm_required'), true, 'Link webhook needs exact confirmation');
        same(githubIssueLinkDraftPull(17), $linkPost['existing_issue_url'], 'Preserve address only');
        same(githubIssueLinkDraftPull(17), '', 'Link draft read once');
    }
    $_POST = array_replace($linkConfirmed, ['issue_webhook_review' => $post['issue_webhook_review']]);
    same(str_contains(runFile('admin/form_submission_issue.php'), 'issue=link_review_changed'), true, 'Creation review cannot confirm link');
    $_POST = array_replace($confirmed, ['issue_webhook_review' => 'obsolete']);
    same(str_contains(runFile('admin/form_submission_issue.php'), 'issue=review_changed'), true, 'Changed destination blocks creation');
    $issueLock = 'busy';
    $_POST = $confirmed;
    same(str_contains(runFile('admin/form_submission_issue.php'), 'issue=busy'), true, 'Busy creation never calls API');
    $_POST = $linkConfirmed;
    same(str_contains(runFile('admin/form_submission_issue.php'), 'issue=link_busy'), true, 'Busy link waits for review');
    same($issueLock, 'busy', 'Competing request does not release another lock');
    unset($issueLock);
    $issueHistoryFailure = true;
    same(str_contains(runFile('admin/form_submission_issue.php'), 'issue=link_failed'), true, 'History failure rolls back link');
    same($issueEffects, [], 'Rejected links cannot dispatch or write history');
    same($testDb->query('SELECT * FROM cms_form_submissions')->fetchAll(), $before, 'Rejected links leave submission intact');
    $_POST = $confirmed;
    same(str_contains(runFile('admin/form_submission_issue.php'), 'issue=created_unlinked'), true, 'API success is distinguished from local failure');
    same(githubIssueLinkDraftPull(17), $issueApiResult['url'], 'Recover created issue without repeating API call');
    same(array_column($issueEffects, 0), ['api'], 'Failed persistence has no webhook');
    $issueHistoryFailure = false;
    $issueEffects = [];
    $issueWebhookFailure = true;
    $_POST = $linkConfirmed;
    same(str_contains(runFile('admin/form_submission_issue.php'), 'issue=webhook_failed'), true, 'Webhook failure is separate from stored link');
    same(array_column($issueEffects, 0), ['history', 'log', 'webhook'], 'Link does not call GitHub');
    same($issueEffects[2][1], 'github_issue_linked', 'Link uses correct event');
    same($testDb->query('SELECT github_issue_url FROM cms_form_submissions')->fetchColumn(), 'https://github.com/owner/repo/issues/99', 'Canonical URL committed before webhook');
    same(str_contains(runFile('admin/form_submission_issue.php'), 'issue=exists'), true, 'Webhook failure cannot cause re-send');
    same(count($issueEffects), 3, 'Link replay has no effects');
    same(isset($issueLock), false, 'Lock released after all actions');

    echo 'RC2 module regressions OK: ' . $checks . " checks\n";
} catch (\Throwable $error) {
    fwrite(STDERR, $error . PHP_EOL);
    exit(1);
}
