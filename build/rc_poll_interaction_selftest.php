<?php

// RC2-483: run only against an in-memory fixture, without config.php or db.php.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const BASE_URL = '';
require_once __DIR__ . '/test_sqlite.php';
require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/poll_voting.php';
require_once dirname(__DIR__) . '/lib/pagination.php';
require_once dirname(__DIR__) . '/lib/ui.php';

function db_connect(): PDO { return $GLOBALS['fixture']; }
function siteUrl(string $path): string { return 'https://example.test' . $path; }
function getSetting(string $key, string $fallback): string { return $fallback; }
function h(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function inputInt(string $source, string $key): ?int
{
    $value = filter_var($_GET[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $value === false ? null : $value;
}
function csrfToken(): string { return 'fixture'; }
function cspNonce(): string { return 'fixture'; }
function verifyCsrf(): void {}
function rateLimit(string $action, int $max, int $window, ?callable $onExceeded = null): void
{
    if (!empty($GLOBALS['pollLimited'])) {
        checkPoll($action === 'poll_vote' && $max === 5 && $window === 60 && $onExceeded !== null, 'Poll limit with recovery');
        $onExceeded();
        throw new RuntimeException('The shared limiter would exit here');
    }
}
function honeypotTriggered(): bool { return false; }
function honeypotField(): string { return ''; }
function trackPageView(): void {}
function adminHeader(): void {}
function adminFooter(): void {}
function adminEditorFormFlashTake(): array { return []; }
function pollHeader(string $header): void { $GLOBALS['pollHeaders'][] = $header; }
function koraLog(string $level, string $message, array $context): void
{
    checkPoll($level === 'warning' && $message === 'poll vote save failed' && $context['exception'] instanceof PDOException, 'Unexpected log');
}
function renderPublicPage(array $data): void
{
    $GLOBALS['pageData'] = $data;
    extract($data['view_data']);
    require dirname(__DIR__) . '/themes/default/views/modules/polls-index.php';
}
function renderPublicEmbedPage(array $data): void { renderPublicPage($data); }
function renderPublicNotFoundPage(array $options): void
{
    checkPoll($options['body_class'] === 'page-poll-not-found', 'Use the shared missing poll page');
    throw new OutOfBoundsException('Missing poll', 404);
}

function checkPoll(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

// Only fixed local controller fragments, with the CMS bootstrap excluded.
function pollFragment(string $path, string $start, string $end = ''): string
{
    $source = (string)file_get_contents(dirname(__DIR__) . '/' . $path);
    $from = strpos($source, $start);
    $to = $end === '' ? strlen($source) : strpos($source, $end);
    checkPoll($from !== false && $to !== false && $from < $to, 'Missing fixture boundary: ' . $path);
    $body = substr($source, $from, $to - $from);
    checkPoll(!preg_match('/\b(?:require|include)(?:_once)?\b/', $body), 'Unexpected bootstrap: ' . $path);
    return $body;
}

function pollPage(string $body, array $query = [], array $post = []): DOMXPath
{
    $GLOBALS['pollHeaders'] = [];
    http_response_code(200);
    $_GET = $query;
    $_POST = $post;
    $_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET';
    ob_start();
    try {
        eval(str_replace('exit;', 'return;', $body));
        $html = (string)ob_get_contents();
    } finally {
        ob_end_clean();
    }
    $document = new DOMDocument();
    $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NONET | LIBXML_NOERROR);
    $xpath = new DOMXPath($document);
    foreach ($xpath->query('//@aria-labelledby | //@aria-describedby | //label/@for') as $attribute) {
        foreach (explode(' ', $attribute->value) as $reference) {
            checkPoll($reference !== '' && $xpath->query('//*[@id="' . $reference . '"]')->length === 1, 'Invalid reference: ' . $reference);
        }
    }
    return $xpath;
}

eval(pollFragment('auth.php', 'function internalRedirectTarget(', 'function safePublicReturnTarget('));
eval(pollFragment('admin/layout.php', 'function adminFieldHasError(', 'function adminRenderContentLockRefreshScript('));
eval(str_replace('header(', 'pollHeader(', pollFragment('polls/index.php', 'function pollIpHash(', '$pdo = db_connect();')));
$public = str_replace('header(', 'pollHeader(', pollFragment('polls/index.php', '$pdo = db_connect();'));
$admin = pollFragment('admin/polls.php', '$pdo = db_connect();');
$editor = pollFragment('admin/polls_form.php', '$pdo = db_connect();');
$export = pollFragment('admin/polls_results_export.php', '$exportErrorFields =', 'adminFooter();');

$fixture = new KoraTestSqlite('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_STRINGIFY_FETCHES => getenv('KORA_RC_STRINGIFY_FETCHES') === '1',
]);
$fixture->createFunction('NOW', static fn (): string => date('Y-m-d H:i:s'));
$fixture->exec("CREATE TABLE cms_polls (id INTEGER PRIMARY KEY, slug TEXT, question TEXT, description TEXT, vote_mode TEXT DEFAULT 'multiple',
    max_choices INTEGER DEFAULT 2, results_visibility TEXT DEFAULT 'hidden', status TEXT DEFAULT 'active', start_date TEXT, end_date TEXT,
    deleted_at TEXT, created_at TEXT DEFAULT '2026-01-01 10:00:00', meta_title TEXT, meta_description TEXT);
    CREATE TABLE cms_poll_options (id INTEGER PRIMARY KEY, poll_id INTEGER, option_text TEXT, sort_order INTEGER);
    CREATE TABLE cms_poll_vote_sessions (id INTEGER PRIMARY KEY, poll_id INTEGER, voter_hash TEXT, UNIQUE(poll_id, voter_hash));
    CREATE TABLE cms_poll_votes (poll_id INTEGER, option_id INTEGER, vote_session_id INTEGER, ip_hash TEXT);
    INSERT INTO cms_polls (id,slug,question,description) VALUES (1,'test','Sleva 10 %?', 'Původní zadání'),(2,'other','Jiná otázka', '0');
    INSERT INTO cms_poll_options VALUES (11,1,'Ano',0),(12,1,'Ne',1),(13,1,'Nevím',2)");
$_SESSION = [];
$_SERVER['REMOTE_ADDR'] = '192.0.2.1';
$detail = ['slug' => 'test'];
$page = pollPage($public, $detail);
$original = $page->evaluate('string(//input[@name="ballot_review"]/@value)');
checkPoll($original !== '' && str_contains($page->evaluate('string(//*[@id="poll-vote-policy"])'), 'nejsou veřejné')
    && !$page->query('//a[@href="#poll-results-title"]')->length, 'Policy before voting, no link to hidden results');
$post = ['vote' => '1', 'ballot_review' => $original];
foreach ([['slug' => 'test!'], ['slug' => ['test'], 'id' => '1'], ['id' => 'wrong']] as $badLink) {
    foreach ([[], $post + ['option_ids' => ['11']]] as $attempt) {
        try {
            pollPage($public, $badLink, $attempt);
            checkPoll(false, 'Malformed address must not render a different poll or accept a vote');
        } catch (OutOfBoundsException $missing) {
            checkPoll($missing->getCode() === 404, 'Invalid poll path');
        }
    }
}
$page = pollPage($public, $detail, $post);
checkPoll(str_contains($page->evaluate('string(//*[@role="alert"])'), 'alespoň jednu')
    && $page->query('//input[@type="checkbox" and @aria-invalid="true"]')->length === 3, 'Missing multiple choice explains the minimum');
$page = pollPage($public, $detail, $post + ['option_ids' => ['11', '12', '13']]);
checkPoll(str_contains($page->evaluate('string(//*[@role="alert"])'), 'nejvýše 2')
    && $page->query('//input[@checked and @aria-invalid="true"]')->length === 3, 'Excess choices stay checked with an actionable maximum');
$page = pollPage($public, $detail, $post + ['option_ids' => ['12', ['11'], '999']]);
checkPoll($page->query('//input[@checked]')->length === 1 && $page->query('//*[@id="poll-option-12" and @checked]')->length === 1
    && $GLOBALS['pageData']['view_data']['selectedOptionIds'] === [12], 'Keep only valid choices, never accept a malformed ballot');
checkPoll($page->query('//a[@href="#poll-options"]')->length === 1 && $page->query('//fieldset[@id="poll-options" and @tabindex="-1"]')->length === 1, 'Error links to the group for correction');
$page = pollPage($public, $detail, $post + ['option_ids' => ['11', '13', '999']]);
checkPoll($page->query('//input[@checked]')->length === 2 && str_contains($page->evaluate('string(//*[@role="alert"])'), 'není platná'), 'A foreign ID must not prompt removing a valid choice');
$pollLimited = true;
$page = pollPage($public, $detail + ['embed' => '1'], $post + ['option_ids' => ['11', '13']]);
checkPoll(http_response_code() === 429 && in_array('Retry-After: 60', $pollHeaders, true)
    && str_contains($page->evaluate('string(//*[@role="alert"])'), 'minutu')
    && $page->query('//input[@checked]')->length === 2 && !$page->query('//*[@aria-invalid="true"]')->length
    && $page->evaluate('string(//form/@action)') === '/polls/test?embed=1', 'Throttled embed can retry the same ballot without blaming the fields');
$pollLimited = false;
checkPoll((int)$fixture->query('SELECT COUNT(*) FROM cms_poll_vote_sessions')->fetchColumn() === 0, 'Rejected attempts never record votes');
$newDescription = str_repeat('Dlouhý popis. ', 22) . "\nDůležité zadání <em>na konci</em>";
$fixture->prepare('UPDATE cms_polls SET description=? WHERE id=1')->execute([$newDescription]);
$ballot = ['vote' => '1', 'option_ids' => ['11', '12'], 'ballot_review' => $original];
$pollLimited = true;
$page = pollPage($public, $detail, $ballot);
checkPoll(http_response_code() === 429 && !$page->query('//input[@checked]')->length
    && str_contains($page->evaluate('string(//*[@role="alert"])'), 'změnila'), 'Rate limit recovery cannot restore stale choices');
$pollLimited = false;
$page = pollPage($public, $detail, $ballot);
checkPoll(str_contains($page->evaluate('string(//p[@class="section-subtitle"])'), 'zadání <em>na konci</em>'), 'Full plain text, not an excerpt or HTML');
checkPoll($page->query('//*[@role="alert"]')->length === 1 && !$page->query('//input[@checked]')->length, 'Changed instructions require a fresh selection');
$ballot['ballot_review'] = $page->evaluate('string(//input[@name="ballot_review"]/@value)');
$fixture->exec("UPDATE cms_polls SET results_visibility='after_vote' WHERE id=1");
$page = pollPage($public, $detail + ['embed' => '1'], $ballot);
checkPoll($page->query('//*[@role="alert"]')->length === 1 && (int)$fixture->query('SELECT COUNT(*) FROM cms_poll_vote_sessions')->fetchColumn() === 0, 'Changed policy rejects a stale vote');
$ballot['ballot_review'] = $page->evaluate('string(//input[@name="ballot_review"]/@value)');
pollPage($public, $detail, $ballot);
$success = $detail + ['voted' => '1'];
$voterSession = $_SESSION;
$_SESSION = [];
checkPoll(!pollPage($public, $success)->query('//*[@role="status"]')->length, 'Same IP and a copied URL cannot confirm a vote in another session');
$_SESSION = $voterSession;
checkPoll(pollPage($public, $success)->query('//*[@role="status"]')->length === 1, 'Successful redirect');
checkPoll(!pollPage($public, $success)->query('//*[@role="status"]')->length, 'No repeated success');
$page = pollPage($public, $success, ['option_ids' => []] + $ballot);
checkPoll(!$page->query('//*[@role="status"]')->length && str_contains($page->evaluate('string(//*[@role="alert"])'), 'už bylo hlasováno'), 'Duplicate POST cannot signal success or request an impossible correction');
checkPoll((int)$fixture->query('SELECT COUNT(*) FROM cms_poll_votes')->fetchColumn() === 2, 'One multi-select vote');

$fixture->exec("INSERT INTO cms_poll_votes VALUES (1,11,NULL,'legacy-a'), (1,13,NULL,'legacy-b')");
$saved = $fixture->query('SELECT * FROM cms_polls WHERE id=1')->fetch();
$answers = pollCountedOptions($fixture, 1);
$changed = ['description' => 'Nový popis', 'results_visibility' => 'closed'] + $saved;
checkPoll(pollBallotReview($saved, $answers, false) === pollBallotReview($changed, $answers, false)
    && pollEditorReview($saved, $answers) !== pollEditorReview($changed, $answers), 'Editable settings still invalidate old editor and CSV reviews');
checkPoll(pollBallotReview($saved, $answers, false) !== pollBallotReview(['question' => 'Jiná'] + $saved, $answers, false), 'Question remains locked');
$page = pollPage($public, $detail);
checkPoll($page->query('//progress[@value="66.7"]')->length === 1 && str_contains($page->evaluate('string(//*[@id="poll-result-value-11"])'), '66,7'), 'Two of three voters, not two of four answers');
$page = pollPage($editor, ['id' => 1]);
checkPoll(str_contains($page->evaluate('string(//*[@class="admin-result-list"])'), '66,7 %'), 'Editor uses the same denominator');
$page = pollPage('$poll = hydratePollPresentation(db_connect()->query("SELECT * FROM cms_polls WHERE id=1")->fetch());
    $options = pollCountedOptions(db_connect(), 1); $voterCount = 3; $selectionCount = 4; $confirmExportError = $changed = false;' . $export);
checkPoll($page->query('//*[@role="region" and @tabindex="0"]//th[@scope="row"]')->length === 3, 'CSV preview can be scrolled with the keyboard');

$fixture->exec("UPDATE cms_polls SET results_visibility='hidden',status='closed' WHERE id=1");
$page = pollPage($public, $detail);
checkPoll(str_contains($page->evaluate('string(//body)'), 'anketa je uzavřena') && !$page->query('//progress|//form')->length, 'Closed poll with private results has a status');
checkPoll(!isset($GLOBALS['pageData']['view_data']['options'][0]['vote_count']), 'No hidden counts in the view');
foreach ([['x'], str_repeat('ž', 201)] as $invalidQuery) {
    $page = pollPage($public, ['q' => $invalidQuery, 'archiv' => '1']);
    checkPoll($page->query('//input[@id="poll-search" and @aria-invalid="true" and @aria-describedby="poll-search-error" and @autofocus]')->length === 1
        && !$page->query('//article | //*[@class="empty-state"]')->length
        && $page->query('//a[@href="/polls/index.php?archiv=1" and contains(.,"Zrušit hledání")]')->length === 1, 'Invalid search shows only the linked field error and keeps the archive reset link');
}
$page = pollPage($public, ['q' => '0']);
checkPoll(str_ends_with($GLOBALS['pageData']['meta']['url'], '?q=0') && $page->query('//article//p[text()="0"]')->length === 1, 'Zero query and excerpt survive');
$fixture->exec("UPDATE cms_polls SET status='active', description='A_B!' WHERE id=1");
foreach (['%', '_', '!'] as $literal) {
    $page = pollPage($public, ['q' => $literal]);
    checkPoll($page->query('//form[@role="search"]/fieldset/legend')->length === 1 && $page->query('//article')->length === 1, 'Literal public filter: ' . $literal);
    $page = pollPage($admin, ['q' => $literal]);
    checkPoll($page->query('//*[@role="region" and @tabindex="0"]//tbody/tr')->length === 1 && $page->query('//th[@scope="row" and @aria-labelledby="poll-question-1"]')->length === 1, 'Named admin row and literal filter: ' . $literal);
}
$fixture->exec("UPDATE cms_polls SET start_date='2999-01-01 11:00:00' WHERE id=2");
$page = pollPage($admin, ['status' => 'scheduled']);
checkPoll($page->query('//tbody/tr')->length === 1 && $page->query('//*[@id="poll-question-2"]')->length === 1, 'Scheduled filter matches the future poll');
$fixture->exec("UPDATE cms_polls SET end_date='2000-01-01 10:00:00' WHERE id=2");
checkPoll(!pollPage($admin, ['status' => 'scheduled'])->query('//tbody/tr')->length, 'An already expired poll cannot be scheduled');

$insertPoll = $fixture->prepare("INSERT INTO cms_polls (id,slug,question,vote_mode,results_visibility) VALUES (?, ?, ?, 'single', 'always')");
for ($id = 3; $id <= 13; $id++) {
    $insertPoll->execute([$id, 'caj-' . $id, 'Čaj & 0: otázka ' . $id]);
}
$fixture->exec("INSERT INTO cms_poll_options VALUES (31,3,'Ano',0),(32,3,'Ne',1)");
$filter = ['q' => 'Čaj & 0', 'strana' => '2'];
$query = http_build_query($filter);
$path = '/polls/caj-3?' . $query;
$page = pollPage($public, ['strana' => '99'] + $filter);
checkPoll(str_contains($pageData['title'], 'strana 2') && $page->evaluate('boolean(//p[contains(.,"Počet anket: 11. Strana 2 z 2.")])'), 'Search summary uses the actual page and total');
checkPoll($page->query('//article//a[@href="' . $path . '"]')->length === 2
    && str_ends_with($pageData['meta']['url'], '?' . $query), 'Both detail links preserve the actual last page and encoded search');
pollPage($public, ['id' => '3', 'return' => '//example.invalid'] + $filter);
checkPoll($pollHeaders === ['Location: ' . $path], 'ID redirect carries only listing parameters');
$single = ['slug' => 'caj-3'] + $filter;
$page = pollPage($public, $single);
checkPoll($page->evaluate('string(//form/@action)') === $path && $pageData['meta']['url'] === 'https://example.test/polls/caj-3', 'Form retains context, canonical URL stays clean');
checkPoll($page->query('//a[@href="#poll-results-title"]')->length === 1 && $page->query('//*[@id="poll-results-title" and @tabindex="-1"]')->length === 1
    && str_contains($page->evaluate('string(//body)'), 'Zatím nikdo nehlasoval.'), 'Available empty results have a keyboard target and explanation');
$oneVote = ['vote' => '1', 'option_id' => '32', 'ballot_review' => $page->evaluate('string(//input[@name="ballot_review"]/@value)')];
$fixture->exec("CREATE TRIGGER reject_vote BEFORE INSERT ON cms_poll_votes WHEN NEW.poll_id=3 BEGIN SELECT RAISE(ABORT, 'fixture'); END");
$page = pollPage($public, $single, $oneVote);
checkPoll($page->query('//input[@type="radio" and @checked and @value="32"]')->length === 1
    && !$page->query('//*[@aria-invalid="true"]')->length && str_contains($page->evaluate('string(//*[@role="alert"])'), 'nepodařilo uložit')
    && $page->evaluate('string(//form/@action)') === $path && !$fixture->inTransaction(), 'Save failure keeps the radio and the filter, not an invalid state');
$fixture->exec('DROP TRIGGER reject_vote');
pollPage($public, $single, $oneVote);
checkPoll($pollHeaders === ['Location: /polls/caj-3?voted=1&' . $query], 'Successful retry preserves the listing');
$page = pollPage($public, $single + ['voted' => '1']);
checkPoll($page->query('//*[@role="status"]')->length === 1 && $page->evaluate('string(//div[@class="article-actions"]/a/@href)') === '/polls/index.php?' . $query
    && $page->query('//progress[@value="100" and @aria-labelledby="poll-result-option-32 poll-result-value-32"]')->length === 1, 'Confirmation returns to filtered results without replaying success');
$fixture->exec("UPDATE cms_polls SET status='closed',slug='' WHERE id>=3");
$archive = ['archiv' => '1', 'q' => '0', 'strana' => '2'];
$page = pollPage($public, $archive);
checkPoll($page->evaluate('string(//*[@id="poll-card-title-3"]/a/@href)') === '/polls/index.php?id=3&' . http_build_query($archive), 'Slugless archive links append to the existing query');
$page = pollPage($public, ['id' => '3'] + $archive);
checkPoll($page->evaluate('string(//div[@class="article-actions"]/a/@href)') === '/polls/index.php?' . http_build_query($archive)
    && str_contains($page->evaluate('string(//div[@class="article-actions"]/a)'), 'archivu'), 'Archive back link preserves zero and page');
echo "RC2-483: poll voting, results and overviews OK\n";
