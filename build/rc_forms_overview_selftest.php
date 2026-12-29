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
    'lib/presentation.php' => ['siteSearchLikePattern', 'appendUrlQuery', 'slugify', 'formSlug',
        'formPublicRequestPath', 'formPublicPath', 'formPresetDefinitions', 'newWindowLinkSrOnlySuffix'],
    'lib/stats.php' => ['formVisibleInPublicNavigation'],
    'lib/form_definition.php' => ['formOverviewReturn'],
    'lib/messages.php' => ['formDeleteImpactSql', 'formDeleteReview'],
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
        if (str_contains($this->sql, 'GROUP BY f.is_active')) {
            return $this->counts;
        }
        return str_contains($this->sql, 'SELECT id, data') ? [] : $this->rows;
    }
    public function fetchColumn(): int { return $this->rows[0]['id']; }
    public function fetch(): array { return $this->rows[0]; }
    public function beginTransaction(): void { $this->events[] = 'begin'; }
    public function commit(): void { $this->events[] = 'commit'; }
    public function rollBack(): void { $this->events[] = 'rollback'; }
    public function inTransaction(): bool { return end($this->events) === 'begin'; }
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
function requireCapability(string $name): void { $GLOBALS['capability'] = $name === 'content_manage_shared'; }
function verifyCsrf(): void { $GLOBALS['csrf'] = ($_POST['csrf_token'] ?? null) === csrfToken(); }

final class Redirect extends RuntimeException {}
function header(string $header): void
{
    throw new Redirect(substr($header, strlen('Location: ')));
}

function request(array $get = [], ?array $post = null): string
{
    $_GET = $get;
    $_POST = $post ?? [];
    $_SERVER['REQUEST_METHOD'] = $post === null ? 'GET' : 'POST';
    $GLOBALS['module'] = $GLOBALS['capability'] = $GLOBALS['csrf'] = false;
    $file = $post === null ? 'forms.php' : 'form_delete.php';
    $source = (string)file_get_contents(dirname(__DIR__) . '/admin/' . $file);
    $source = preg_replace('/^require_once .*?;$/m', '', str_replace("\r\n", "\n", $source));
    // Simulate exit after Location even inside the transaction's catch-all block.
    $source = str_replace('catch (\Throwable', 'catch (Redirect $response) { throw $response; } catch (\Throwable', $source);
    ob_start();
    try {
        eval('namespace ' . __NAMESPACE__ . '; ?>' . $source);
        return (string)ob_get_contents();
    } catch (Redirect $response) {
        return $response->getMessage();
    } finally {
        ob_end_clean();
        check($GLOBALS['module'] && $GLOBALS['capability'] && ($post === null || $GLOBALS['csrf']), 'Missing guard');
    }
}

function page(array $get = []): DOMXPath
{
    $html = request($get);
    $doc = new DOMDocument();
    $doc->loadHTML('<meta charset="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    $dom = new DOMXPath($doc);
    $ids = [];
    foreach ($dom->query('//*[@id]') as $node) {
        $id = $node->getAttribute('id');
        check(!isset($ids[$id]), 'Duplicate ID ' . $id);
        $ids[$id] = true;
    }
    foreach ($dom->query('//@for | //@aria-describedby | //@aria-labelledby | //a[starts-with(@href, "#")]/@href') as $attr) {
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
echo "OK: forms overview\n";
