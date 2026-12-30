<?php

declare(strict_types=1);

namespace KoraFormsOverviewTest;

use DOMDocument;
use DOMXPath;
use RuntimeException;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const BASE_URL = '/kora';
const LIST_PATH = BASE_URL . '/admin/forms.php';
const FORM_INBOX_PAGE_SIZE = 25;

function check(bool $ok, string $reason): void
{
    if (!$ok) {
        throw new RuntimeException($reason);
    }
}

set_error_handler(static function (int $level, string $message): void {
    throw new RuntimeException($message);
});

// Use the real helpers without bootstrapping a connection, session or filesystem cleanup.
foreach ([
    'db.php' => ['inputInt', 'h'],
    'auth.php' => ['internalRedirectTarget'],
    'lib/pagination.php' => ['paginateArray', 'renderPager'],
    'lib/presentation.php' => ['siteSearchInput', 'siteSearchLikePattern', 'appendUrlQuery', 'slugify', 'formSlug',
        'formPublicRequestPath', 'formPublicPath', 'formPresetDefinitions', 'newWindowLinkSrOnlySuffix',
        'formSubmissionStatusDefinitions', 'normalizeFormSubmissionStatus', 'formSubmissionStatusLabel',
        'formSubmissionPriorityDefinitions', 'normalizeFormSubmissionPriority', 'formSubmissionPriorityLabel',
        'formSubmissionLabelsFromString', 'formSubmissionNormalizeLabels', 'formSubmissionReference',
        'formSubmissionSummary', 'formSubmissionUploadReferences', 'formCollectUploadedFilesFromSubmissionData'],
    'lib/stats.php' => ['formVisibleInPublicNavigation'],
    'lib/form_definition.php' => ['formOverviewReturn'],
    'lib/messages.php' => ['formDeleteImpactSql', 'formDeleteReview', 'formInboxReview', 'formInboxSelection',
        'reviewedInboxSelection', 'inboxReplyErrors', 'formInboxNotify'],
    'lib/github.php' => ['githubIssueWebhookReview', 'formSubmissionHasGitHubIssueData'],
    'admin/layout.php' => ['adminFieldHasError', 'adminFieldErrorId', 'adminFieldAttributes', 'adminRenderFieldError'],
] as $file => $helpers) {
    $source = (string)file_get_contents(dirname(__DIR__) . '/' . $file);
    foreach ($helpers as $helper) {
        check(preg_match('/^function ' . $helper . '\b.*?^\}/ms', $source, $match) === 1, 'Missing ' . $helper);
        eval('namespace ' . __NAMESPACE__ . '; ' . $match[0]);
    }
}

final class Fixture
{
    public array $rows = [];
    public array $counts = [];
    public array $queries = [];
    public array $events = [];
    public array $answers = [];
    public array $statusCounts = [];
    public int $affected = 1;
    private bool $active = false;
    public bool $fail = false;
    private string $sql;

    public function prepare(string $sql): self
    {
        $this->sql = $sql;
        return $this;
    }
    public function execute(array $params): void
    {
        $this->queries[] = [$this->sql, $params];
        if ($this->fail) {
            throw new \PDOException('private failure');
        }
        if (str_starts_with($this->sql, 'DELETE')) {
            $this->events[] = 'delete';
        }
    }
    public function fetchAll(): array
    {
        if (str_contains($this->sql, 'GROUP BY s.status')) {
            return $this->statusCounts;
        }
        if (str_contains($this->sql, 'SELECT s.*')) {
            return $this->answers;
        }
        if (str_starts_with($this->sql, 'SELECT * FROM cms_form_fields')) {
            return [];
        }
        if (str_contains($this->sql, 'GROUP BY f.is_active')) {
            return $this->counts;
        }
        return str_contains($this->sql, 'SELECT id, data') ? [] : $this->rows;
    }
    public function fetchColumn(): int { return $this->rows[0]['id']; }
    public function fetch(): array|false
    {
        return str_contains($this->sql, 'SELECT s.*') ? ($this->answers[0] ?? false) : ($this->rows[0] ?? false);
    }
    public function rowCount(): int { return $this->affected; }
    public function beginTransaction(): void { $this->active = true; $this->events[] = 'begin'; }
    public function commit(): void { $this->active = false; $this->events[] = 'commit'; }
    public function rollBack(): void { $this->active = false; $this->events[] = 'rollback'; }
    public function inTransaction(): bool { return $this->active; }
}

function db_connect(): Fixture { return $GLOBALS['fixture']; }
function logAction(string $action, string $detail): void { db_connect()->events[] = $action; }
function koraLog(string $level, string $message, array $data): void { db_connect()->events[] = $level; }
function adminHeader(string $title): void {}
function adminFooter(): void {}
function csrfToken(): string { return 'token'; }
function cspNonce(): string { return 'nonce'; }
function isModuleEnabled(string $module): bool { return $module === 'forms'; }
function requireModuleEnabled(string $module): void { $GLOBALS['module'] = isModuleEnabled($module); }
function requireCapability(string $name): void { $GLOBALS['capability'] = $name === $GLOBALS['expectedCapability']; }
function verifyCsrf(): void { $GLOBALS['csrf'] = ($_POST['csrf_token'] ?? null) === csrfToken(); }
function requireHttpMethods(array $methods): string
{
    $GLOBALS['methods'] = $methods;
    check(in_array($_SERVER['REQUEST_METHOD'], $methods, true), 'Unexpected method');
    return $_SERVER['REQUEST_METHOD'];
}
function currentUserId(): int { return 7; }
function currentUserHasCapability(string $name): bool { return false; }
function formSubmissionStatusCounts(): array { return ['new' => 28]; }
function formatCzechDate(string $date): string { return $date; }
function formSubmissionGitHubIssue(): ?array { return null; }
function formSubmissionAssignableUsers(): array { return []; }
function formSubmissionHistoryEntries(): array { return []; }
function formSubmissionRecipient(): array { return []; }
function adminReplyFlashPull(): array { return []; }
function githubIssueBridgeRepository(): string { return ''; }
function githubIssueLabelsFromSubmission(): array { return []; }
function githubIssueLabelsCsv(): string { return ''; }
function githubIssueDefaultTitle(): string { return ''; }
function githubIssueDefaultBody(): string { return ''; }
function formSubmissionHistoryCreate(): void { db_connect()->events[] = 'history'; }
function formDeleteUploadedFilesFromSubmissionData(): void { db_connect()->events[] = 'cleanup'; }
function lockFormInbox(Fixture $pdo, int $formId, array $selection): ?array
{
    $row = $pdo->answers[0];
    if ($formId !== $row['form_id'] || $selection !== [$row['id'] => formInboxReview($pdo->rows[0], $row)]) {
        return null;
    }
    return ['form' => $pdo->rows[0], 'rows' => [$row['id'] => $row], 'fields' => []];
}

final class Redirect extends RuntimeException {}
function header(string $header): void
{
    throw new Redirect(substr($header, strlen('Location: ')));
}

function request(array $get = [], ?array $post = null, ?string $file = null): string
{
    $_GET = $get;
    $_POST = $post ?? [];
    $_SERVER['REQUEST_METHOD'] = $post === null ? 'GET' : 'POST';
    $GLOBALS['module'] = $GLOBALS['capability'] = $GLOBALS['csrf'] = false;
    $file ??= $post === null ? 'forms.php' : 'form_delete.php';
    $GLOBALS['expectedCapability'] = $file === 'form_submission_issue.php' ? 'settings_manage' : 'content_manage_shared';
    $GLOBALS['methods'] = [];
    $source = (string)file_get_contents(dirname(__DIR__) . '/admin/' . $file);
    $source = preg_replace('/^require_once .*?;$/m', '', str_replace("\r\n", "\n", $source));
    if ($file === 'form_submission.php' && function_exists(__NAMESPACE__ . '\\adminFormSubmissionFiles')) {
        $source = preg_replace('/^function (?:renderAdminFormSubmissionValue|adminFormSubmissionFiles)\b.*?^\}/ms', '', $source);
    }
    $source = str_replace('exit;', 'return;', $source);
    // Simulate exit after Location even inside the transaction's catch-all block.
    $source = str_replace('catch (\Throwable', 'catch (Redirect $response) { throw $response; } catch (\Throwable', $source);
    ob_start();
    try {
        eval('namespace ' . __NAMESPACE__ . '; use ' . Fixture::class . ' as PDOStatement; use Throwable; use RuntimeException; ?>' . $source);
        return (string)ob_get_contents();
    } catch (Redirect $response) {
        return $response->getMessage();
    } finally {
        ob_end_clean();
        check($GLOBALS['module'] && $GLOBALS['capability'] && ($post === null || $GLOBALS['csrf']), 'Missing guard');
    }
}

function page(array $get = [], string $file = 'forms.php', ?array $post = null): DOMXPath
{
    $html = request($get, $post, $file);
    $doc = new DOMDocument();
    $doc->loadHTML('<meta charset="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    $dom = new DOMXPath($doc);
    $ids = [];
    foreach ($dom->query('//*[@id]') as $node) {
        $id = $node->getAttribute('id');
        check(!isset($ids[$id]), 'Duplicate ID ' . $id);
        $ids[$id] = true;
    }
    foreach ($dom->query('//@for | //@form | //@aria-describedby | //@aria-labelledby | //a[starts-with(@href, "#")]/@href') as $attr) {
        foreach (explode(' ', ltrim($attr->value, '#')) as $id) {
            check(isset($ids[$id]), 'Dangling reference ' . $id);
        }
    }
    check(!$dom->evaluate('boolean(//form[not(fieldset/legend)] | //input[@type="checkbox" and @checked])'), 'Groups or confirmation state');
    return $dom;
}

$_SESSION = [];
$fixture = new Fixture();
$row = [
    'id' => 12, 'title' => 'Žádost & "test"', 'slug' => 'zadost', 'is_active' => 1, 'show_in_nav' => 1,
    'updated_at' => '2026-01-01', 'field_count' => 2, 'submission_count' => 7, 'history_count' => 9,
    'open_submission_count' => 3, 'new_submission_count' => 1, 'last_history' => 42,
];
$fixture->rows = [$row, ['id' => 13, 'is_active' => 0, 'slug' => '', 'submission_count' => 0,
    'open_submission_count' => 0, 'new_submission_count' => 0, 'history_count' => 0] + $row];
$fixture->counts = [['is_active' => 1, 'cnt' => 1], ['is_active' => 0, 'cnt' => 1]];
$dom = page(['q' => [], 'status' => [], 'delete_error' => [], 'deleted' => '1', 'strana' => []]);
check(!$dom->evaluate('boolean(//p[@class="success"])'), 'Forged success');
check($dom->evaluate('string(//option[@selected])') === 'Všechny formuláře (2)', 'Filter fallback');
check($dom->evaluate('count(//details//a[contains(@href,"preset=")])') === 5.0, 'Presets');
check($dom->evaluate('boolean(//*[@role="region" and @tabindex="0" and @aria-labelledby]/table/caption)'), 'Scrollable table');
check($dom->evaluate('count(//th[@scope="row"])') === 2.0, 'Row headers');
check($dom->evaluate('count(//a[@target="_blank"])') === 1.0
    && $dom->evaluate('string(//a[@target="_blank"]/@href)') === '/kora/forms/zadost', 'Active public link only');
check(str_contains($dom->evaluate('string(//tbody/tr[2])'), 'mimo navigaci')
    && str_contains($dom->evaluate('string(//tbody/tr[2])'), '/kora/forms/index.php?id=13'), 'Inactive or fallback path');
foreach (['all' => 'Odpovědi (7)', 'new' => 'Nové (1)', 'in_progress' => 'Rozpracované (2)'] as $status => $label) {
    $link = $dom->evaluate('string(//a[@href="form_submissions.php?id=12&status=' . $status . '"])');
    check(str_contains($link, $label) && str_contains($link, $row['title'] . ' (#12)'), 'Inbox ' . $status);
}
check($dom->evaluate('count(//tbody/tr[2]//a)') === 2.0, 'No false open counts on empty form');
check(str_contains($dom->evaluate('string(//tbody/tr[2]//summary)'), '(#13)'), 'Disambiguate duplicate titles');
check(!$dom->evaluate('boolean(//details[@open])'), 'Delete collapsed by default');
check(str_contains($dom->evaluate('string(//script[@nonce="nonce"])'), "addEventListener('pageshow', reset)")
    && str_contains($dom->evaluate('string(//script)'), '.checked = false'), 'History reset hook');

$fixture->queries = [];
$fixture->counts = [['is_active' => 1, 'cnt' => 26], ['is_active' => 0, 'cnt' => 4]];
$fixture->rows = [$row];
$search = ['q' => 'Ž+!_%&', 'status' => 'active', 'strana' => '2'];
$target = LIST_PATH . '?' . http_build_query($search);
$dom = page($search);
foreach ($fixture->queries as [$sql, $params]) {
    check(substr_count($sql, "LIKE ? ESCAPE '!'") === 3 && $params === array_fill(0, 3, '%Ž+!!!_!%&%'), 'Literal search');
}
check(!str_contains($fixture->queries[0][0], 'AND f.is_active = 1')
    && str_contains($fixture->queries[1][0], 'AND f.is_active = 1')
    && str_contains($fixture->queries[1][0], 'ORDER BY f.created_at DESC, f.id DESC')
    && str_contains($fixture->queries[1][0], 'LIMIT 25 OFFSET 25'), 'Stable filtered page');
check($dom->evaluate('string(//option[@selected])') === 'Jen aktivní (26)'
    && $dom->evaluate('string(//option[@value="all"])') === 'Všechny formuláře (30)', 'Scoped counts');
$previous = array_replace($search, ['strana' => '1']);
check($dom->evaluate('string(//a[@rel="prev"]/@href)') === 'forms.php?' . http_build_query($previous) . '#forms-results', 'Pager state');
check(str_contains($fixture->queries[1][0], "status IN ('new', 'in_progress')")
    && str_contains($fixture->queries[1][0], "status = 'new'"), 'Open and new counts');
foreach ($dom->query('//a[starts-with(@href,"form_form.php") or starts-with(@href,"form_submissions.php")]') as $link) {
    parse_str(parse_url($link->getAttribute('href'), PHP_URL_QUERY), $params);
    check(($params['redirect'] ?? '') === $target, 'Return path');
}
$post = [];
foreach ($dom->query('//form[@action="form_delete.php"]/input[@type="hidden"]') as $input) {
    $post[$input->getAttribute('name')] = $input->getAttribute('value');
}
check($post['redirect'] === $target && $post['form_delete_review_12'] === formDeleteReview($row), 'Review state');
$review = $dom->evaluate('string(//*[@id="form-delete-review-12"])');
foreach (['/kora/forms/zadost', 'Počet polí: 2,', 'počet odpovědí: 7,', 'počet záznamů historie odpovědí: 9.', 'nahraných příloh'] as $impact) {
    check(str_contains($review, $impact), 'Missing delete impact ' . $impact);
}
$error = ['delete_error' => 'confirm_required', 'delete_error_id' => '12'];
check(request([], ['confirm_form_delete_13' => '1'] + $post) === $target . '&' . http_build_query($error)
    && !$fixture->events, 'Wrong confirmation must not start deletion');
$dom = page($search + $error);
check($dom->evaluate('boolean(//details[@open]//input[@id="confirm-form-delete-12" and @aria-invalid="true" and @required and @aria-describedby="form-delete-review-12 confirm-form-delete-12-error"])')
    && $dom->evaluate('boolean(//*[@role="alert"]/a[@href="#confirm-form-delete-12"])'), 'Linked correction');
$dom = page(['delete_error_id' => '13'] + $error);
check(!$dom->evaluate('boolean(//*[@aria-invalid] | //details[@open])')
    && $dom->evaluate('boolean(//*[@role="alert"]/a[@href="forms.php?q=%2313"])'), 'Moved row recovery');
foreach (['https://example.invalid/', '/kora/admin/users.php', LIST_PATH . '?deleted=1&status[]=bad#x'] as $bad) {
    check(request([], ['redirect' => $bad] + $post) === LIST_PATH . '?' . http_build_query($error), 'Untrusted target');
}
$post['confirm_form_delete_12'] = '1';
$fixture->rows[0]['last_history']++;
check(request([], $post) === $target . '&delete_error=changed&delete_error_id=12'
    && $fixture->events === ['begin', 'rollback'], 'Changed review at equal counts');
$dom = page($search + ['delete_error' => 'changed', 'delete_error_id' => '12']);
check($dom->evaluate('boolean(//details[@open]//input[@id="confirm-form-delete-12" and not(@aria-invalid)])'), 'Review updated impact');
$fixture->events = [];
$post['form_delete_review_12'] = formDeleteReview($fixture->rows[0]);
check(request([], $post) === $target . '&deleted=1'
    && $fixture->events === ['begin', 'delete', 'delete', 'delete', 'delete', 'form_delete', 'commit'], 'Confirmed delete');
$fixture->counts = [['is_active' => 1, 'cnt' => 25]];
$fixture->rows = [['id' => 14] + $row];
$dom = page($search + ['deleted' => '1']);
check($dom->evaluate('string(//p[@class="success"])') === 'Formulář byl smazán.'
    && !str_contains($dom->evaluate('string(//input[@name="redirect"]/@value)'), 'strana='), 'Vanished last page');
check(!str_contains(request($search + ['deleted' => '1']), 'Formulář byl smazán.'), 'Success must not repeat');

$fixture->rows = [];
$fixture->queries = [];
$dom = page(['q' => '#14', 'status' => 'inactive']);
check($fixture->queries[0][1] === ['14'] && str_contains($fixture->queries[1][0], 'f.id = ?')
    && $dom->evaluate('boolean(//p[@role="status"]/a[@href="forms.php?q=%2314"])'), 'ID lookup and clear only status');
$fixture->counts = [];
check(str_contains(request(), 'Zatím tu nejsou žádné formuláře.'), 'Empty list');
$fixture->fail = true;
$html = request();
check(str_contains($html, 'Přehled formulářů se nepodařilo načíst') && !str_contains($html, 'private failure')
    && !str_contains($html, 'Zatím tu nejsou') && !str_contains($html, 'Jen aktivní (0)'), 'Failure is not empty');

function paramsOf(string $url): array
{
    parse_str((string)parse_url($url, PHP_URL_QUERY), $params);
    return $params;
}

$fixture = new Fixture();
$fixture->rows = [$row];
$fixture->counts = [['is_active' => 1, 'cnt' => 26]];
$overview = page($search);
$start = paramsOf($overview->evaluate('string(//a[contains(@href,"status=new")]/@href)'));
check($start === ['id' => '12', 'status' => 'new', 'redirect' => $target], 'Inbox entry');
$answer = [
    'id' => 81, 'form_id' => 12, 'form_title' => $row['title'], 'form_slug' => 'zadost',
    'reference_code' => 'Ž-81', 'created_at' => '2026-01-02', 'updated_at' => '2026-01-02', 'ip_hash' => '',
    'status' => 'new', 'priority' => 'high', 'data' => '{}', 'assigned_user_id' => 7,
];
$fixture->answers = [$answer, ['id' => 82, 'reference_code' => 'Ž-82', 'data' => '42'] + $answer];
$fixture->statusCounts = [['status' => 'new', 'cnt' => 27], ['status' => 'closed', 'cnt' => 1]];
$filters = $start + ['priority' => 'high', 'assigned' => 'mine', 'github' => 'unlinked', 'q' => 'Č!_%+&'];
$inbox = $filters + ['strana' => '2'];
$inboxPath = BASE_URL . '/admin/form_submissions.php';
$inboxUrl = appendUrlQuery($inboxPath, $inbox);
$fixture->queries = [];
$dom = page($inbox + ['deleted' => '1'], 'form_submissions.php');
check(!$dom->evaluate('boolean(//p[@class="success"])'), 'No delete success from URL');
check($dom->evaluate('string(//a[.="Zpět na formuláře"]/@href)') === $target, 'Overview filters lost');
check($dom->evaluate('boolean(//fieldset/legend[.="Další filtry odpovědí"])')
    && $dom->evaluate('string(//input[@name="q"]/@aria-describedby)') === 'submissions-search-help', 'Persistent filter help');
$args = [12, 'high', 7, ...array_fill(0, 3, '%Č!!!_!%+&%')];
foreach (array_slice($fixture->queries, -2) as $index => [$sql, $params]) {
    check(substr_count($sql, "LIKE ? ESCAPE '!'") === 3 && str_contains($sql, 's.github_issue_number IS NULL')
        && $params === ($index === 0 ? $args : [...$args, 'new']), 'Literal inbox search and scoped counts');
}
check(str_contains($sql, 'LIMIT 25 OFFSET 25') && $dom->evaluate('boolean(//*[@id="form-inbox-results" and @tabindex="-1"])')
    && $dom->evaluate('string(//a[@rel="prev"]/@href)') === 'form_submissions.php?' . http_build_query($filters) . '&strana=1#form-inbox-results', 'Keyboard paging');
$closed = paramsOf($dom->evaluate('string(//a[contains(.,"Uzavřené (1)")]/@href)'));
check($closed === array_replace($filters, ['status' => 'closed']), 'Change state without keeping page or losing filters');
check($dom->evaluate('count(//th[@scope="row"])') === 2.0
    && str_contains($dom->evaluate('string(//tbody/tr[2])'), 'nelze přečíst'), 'Unreadable data is not an empty response');
foreach ([81, 82] as $id) {
    foreach (['th', 'td/label', 'td/a', 'td/details/summary', 'td/details//label', 'td/details//button'] as $element) {
        check(str_contains($dom->evaluate('string(//tr[th="Ž-' . $id . '"]/' . $element . ')'), 'Ž-' . $id), 'Ambiguous row ' . $element);
    }
}
check(!$dom->evaluate('boolean(//details[@open])'), 'Individual deletions collapsed');
$selectionScript = $dom->evaluate('string(//script[@nonce="nonce"])');
check(str_contains($selectionScript, "addEventListener('pageshow'") && str_contains($selectionScript, "addEventListener('toggle'")
    && str_contains($selectionScript, 'consent.checked = false'), 'History and collapse reset hooks');
$detail = paramsOf($dom->evaluate('string(//tbody/tr[1]//a/@href)'));
check($detail['redirect'] === $inboxUrl, 'Return from detail');
$csv = paramsOf($dom->evaluate('string(//a[contains(@href,"export=csv")]/@href)'));
check($csv === $inbox + ['export' => 'csv'], 'CSV selection');
$csvReview = page($csv, 'form_submissions.php', ['csrf_token' => 'token']);
check(str_contains($csvReview->evaluate('string(//*[@id="form-submissions-csv-export-review-help"])'), 'Export zahrne 27 z 28')
    && $csvReview->evaluate('boolean(//*[@role="alert"]/a[@href="#confirm_form_submissions_csv_export"])')
    && str_contains($csvReview->evaluate('string(//script[@nonce="nonce"])'), "getElementById('confirm_form_submissions_csv_export').checked = false")
    && paramsOf($csvReview->evaluate('string(//a[contains(.,"Zpět na odpovědi")]/@href)')) === $inbox, 'CSV review, error and return');
foreach (['q' => ['bad'], 'status' => 'unknown', 'priority' => 'unknown', 'assigned' => ['mine'], 'github' => 'invalid'] as $key => $badValue) {
    foreach ([null, ['csrf_token' => 'token', 'confirm_form_submissions_csv_export' => '1']] as $postData) {
        $fixture->queries = [];
        $badPage = page([$key => $badValue] + ($postData === null ? $inbox : $csv), 'form_submissions.php', $postData);
        check($badPage->evaluate('boolean(//*[@id="submissions-' . $key . '" and @aria-invalid="true" and @aria-describedby])')
            && $badPage->evaluate('boolean(//*[@role="alert"]/a[@href="#submissions-' . $key . '"])')
            && !$badPage->evaluate('boolean(//tbody/tr | //a[contains(@href,"export=csv")] | //input[@name="confirm_form_submissions_csv_export"])')
            && str_contains(end($fixture->queries)[0], 'AND 1 = 0'), 'Invalid ' . $key . ' must block the inbox and CSV');
    }
}
$error = ['delete_error' => 'confirm_required', 'delete_error_id' => '82'];
$invalid = page($inbox + $error, 'form_submissions.php');
check($invalid->evaluate('count(//details[@open])') === 1.0
    && $invalid->evaluate('boolean(//details[@open]//input[@id="confirm-form-submission-delete-82" and @aria-invalid="true"])')
    && $invalid->evaluate('boolean(//*[@role="alert"]/a[@href="#confirm-form-submission-delete-82"])'), 'Correct row for deletion error');
$fixture->answers = [];
$fixture->statusCounts = [['status' => 'closed', 'cnt' => 1]];
$empty = page($inbox + $error, 'form_submissions.php');
check(!$empty->evaluate('boolean(//*[@role="alert"]/a | //*[@aria-invalid])')
    && paramsOf($empty->evaluate('string(//*[@role="status"]/a/@href)')) === array_replace($filters, ['status' => 'all']), 'Moved row; retain other filters');

$fixture->answers = [$answer];
$detailDom = page($detail + ['ok' => '1'], 'form_submission.php');
check($detailDom->evaluate('string(//a[.="Zpět na odpovědi formuláře"]/@href)') === $inboxUrl
    && paramsOf($detailDom->evaluate('string(//a[.="Upravit formulář"]/@href)')) === ['id' => '12', 'redirect' => $target]
    && !$detailDom->evaluate('boolean(//p[@class="success"])'), 'Detail return and stale success');
check($detailDom->evaluate('string(//select[@name="assigned_user_id"]/option[@selected]/@value)') === '7'
    && !$detailDom->evaluate('boolean(//button[@value="take"])'), 'Unavailable owner must not be silently unassigned');
check(str_contains($detailDom->evaluate('string(//script[@nonce="nonce"])'), 'name^="confirm_form_submission_"'), 'Reset detail confirmations only');
foreach (['', $inboxPath . '?id=13', BASE_URL . '/admin/users.php', 'https://example.invalid/'] as $wrong) {
    $direct = page(['id' => '81', 'redirect' => $wrong], 'form_submission.php');
    check($direct->evaluate('string(//a[.="Zpět na odpovědi formuláře"]/@href)') === $inboxPath . '?id=12&status=all', 'Direct detail fallback');
}
$post = [];
foreach ($detailDom->query('//form[contains(@action,"submission_delete.php")]/input[@type="hidden"]') as $input) {
    $post[$input->getAttribute('name')] = $input->getAttribute('value');
}
check($post['redirect'] === $inboxUrl && paramsOf($post['error_redirect']) === $detail, 'Separate delete targets');
check(request([], $post, 'form_submission_issue.php') === $inboxUrl . '&issue=invalid_action'
    && $GLOBALS['methods'] === ['POST'], 'Missing issue action cannot default to creation');
$workflow = ['assigned_user_id' => $detailDom->evaluate('string(//select[@name="assigned_user_id"]/option[@selected]/@value)'),
    'internal_note' => 'Jen poznámka', 'status' => 'new', 'priority' => 'high', 'labels' => '', 'redirect' => $post['error_redirect']];
check(request([], $workflow + $post, 'form_submission_action.php') === $post['error_redirect'] . '&ok=1'
    && $fixture->events === ['begin', 'history', 'form_submission_update', 'commit']
    && end($fixture->queries)[1][4] === 7 && isset($_SESSION['admin_content_status']), 'Note edit keeps unavailable owner');
unset($_SESSION['admin_content_status']);
$fixture->events = [];
$delete = ['confirm_form_submission_delete_81' => '1'] + $post;
$fixture->affected = 0;
check(str_contains(request([], $delete, 'form_submission_delete.php'), 'delete_error=failed')
    && $fixture->events === ['begin', 'delete', 'delete', 'rollback'] && !isset($_SESSION['admin_content_status']), 'No false success or cleanup on missed row');
$fixture->events = [];
$fixture->affected = 1;
check(request([], $delete, 'form_submission_delete.php') === $inboxUrl . '&deleted=1'
    && $fixture->events === ['begin', 'delete', 'delete', 'form_submission_delete', 'commit', 'cleanup']
    && $_SESSION['admin_content_status'] === 'Odpověď formuláře byla smazána.', 'Confirmed delete returns to filtered inbox');
$fixture->rows = [];
check(request($start, null, 'form_submissions.php') === $target && isset($_SESSION['admin_content_error']), 'Return when a form disappeared');
echo "OK: forms overview and inbox\n";
