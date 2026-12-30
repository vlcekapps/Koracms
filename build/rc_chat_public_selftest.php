<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const BASE_URL = '/kora';
require_once __DIR__ . '/test_sqlite.php';
require_once __DIR__ . '/../lib/messages.php';
require_once __DIR__ . '/../lib/pagination.php';
require_once __DIR__ . '/../lib/presentation.php';

// Only declarations from the two bootstrap files, never config, a real session or db_connect().
foreach ([
    'db.php' => ['h', 'inputInt'],
    'auth.php' => ['internalRedirectTarget', 'csrfToken', 'csrfRotate', 'csrfTokenMatchesSession', 'verifyCsrf',
        'honeypotField', 'honeypotTriggered', 'captchaGenerate', 'captchaVerify', 'publicCaptchaErrorMessage'],
] as $file => $functions) {
    $source = file_get_contents(dirname(__DIR__) . '/' . $file);
    foreach ($functions as $function) {
        if (preg_match('/^function ' . $function . '\(.*?^\}/ms', $source, $match) !== 1) {
            throw new RuntimeException('Chybí funkce: ' . $function);
        }
        eval($match[0]);
    }
}

$checks = 0;
$failures = [];
function check(bool $ok, string $label): void
{
    $GLOBALS['checks']++;
    if (!$ok) {
        $GLOBALS['failures'][] = $label;
    }
}

final class ChatFixture extends KoraTestSqlite
{
    public ?Closure $beforeWrite = null;

    public function beginTransaction(): bool
    {
        $change = $this->beforeWrite;
        $this->beforeWrite = null;
        if ($change !== null) {
            $change($this);
        }
        return parent::beginTransaction();
    }
}

function db_connect(): PDO { return $GLOBALS['fixture']; }
function checkMaintenanceMode(): void {}
function isModuleEnabled(string $module): bool { return $module === 'chat' && $GLOBALS['enabled']; }
function getSetting(string $key, string $default): string { return $default; }
function currentUserContactDefaults(PDO $pdo): array { return ['name' => 'Žofie', 'email' => 'profil@example.test']; }
function rateLimit(string $key, int $count, int $seconds): void {}
function koraLog(string $level, string $message, array $context): void { $GLOBALS['log'][] = $message; }
function notifyChatMessage(string $name, string $message): void
{
    throw new RuntimeException('Test nedostupné pošty');
}

final class ChatNotFound extends RuntimeException {}
function renderPublicNotFoundPage(array $options): void
{
    http_response_code(404);
    throw new ChatNotFound();
}

function renderPublicPage(array $options): void
{
    $GLOBALS['page'] = $options;
    extract($options['view_data'], EXTR_SKIP);
    require dirname(__DIR__) . '/themes/default/views/' . $options['view'] . '.php';
}

function chatTestHeader(string $value, bool $replace = true, int $code = 0): void
{
    if (str_starts_with($value, 'Location: ')) {
        $GLOBALS['location'] = substr($value, 10);
        http_response_code($code ?: 302);
    } elseif (str_starts_with($value, 'Cache-Control: ')) {
        $GLOBALS['cache'] = $value;
    }
}

function chatPage(string $controller, array $get = [], ?array $post = null, bool $head = false): DOMXPath
{
    $_GET = $get;
    $_POST = $post ?? [];
    $_SERVER['REQUEST_METHOD'] = $head ? 'HEAD' : ($post === null ? 'GET' : 'POST');
    $GLOBALS['location'] = $GLOBALS['cache'] = '';
    $GLOBALS['page'] = [];
    http_response_code(200);
    // Keep controller SQL and branches intact. Replace only bootstrap, headers and process exit.
    $source = file_get_contents(dirname(__DIR__) . '/chat/' . $controller . '.php');
    $source = str_replace("require_once __DIR__ . '/../db.php';", '', $source, $removed);
    if ($removed !== 1) {
        throw new RuntimeException('Nelze bezpečně oddělit bootstrap chatu.');
    }
    $code = '';
    foreach (token_get_all($source) as $token) {
        if (is_array($token) && in_array($token[0], [T_REQUIRE_ONCE, T_REQUIRE, T_INCLUDE, T_INCLUDE_ONCE], true)) {
            throw new RuntimeException('Nečekaný bootstrap kontroleru.');
        }
        $code .= !is_array($token) ? $token : match ($token[0]) {
            T_EXIT => 'return',
            T_STRING => $token[1] === 'header' ? 'chatTestHeader' : $token[1],
            default => $token[1],
        };
    }
    ob_start();
    try {
        eval('?>' . $code);
    } catch (ChatNotFound $e) {
    } finally {
        $html = ob_get_clean();
    }
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8"><html lang="cs"><body>' . $html . '</body></html>',
        LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    $dom = new DOMXPath($doc);
    if ($GLOBALS['page'] !== []) {
        check(str_contains($GLOBALS['cache'], 'private, no-store'), 'Formulář nelze ukládat do veřejné cache.');
        $ids = [];
        foreach ($dom->query('//*[@id]') as $node) {
            $id = $node->getAttribute('id');
            $ids[$id] = ($ids[$id] ?? 0) + 1;
        }
        check(max($ids) === 1, 'Jeden prvek pro každé ID.');
        foreach ($dom->query('//@aria-labelledby | //@aria-describedby | //label/@for') as $attribute) {
            foreach (explode(' ', $attribute->value) as $id) {
                if (!isset($ids[$id])) {
                    check(false, 'Chybí cíl popisku: ' . $id);
                }
            }
        }
        check(!$dom->evaluate('boolean(//script | //form[not(fieldset/legend)] | //fieldset[not(legend)])'),
            'Text je escapovaný, formuláře mají skupiny s legendou.');
    }
    return $dom;
}

function fields(DOMXPath $dom, array $values): array
{
    $id = $dom->evaluate('string(//input[@name="captcha_id"]/@value)');
    $token = $dom->evaluate('string(//input[@name="csrf_token"]/@value)');
    $expr = $dom->evaluate('string(//label[contains(@for, "captcha")])');
    if ($id === '' || $token === '' || !preg_match('/(\d+) × (\d+)/u', $expr, $m)) {
        throw new RuntimeException('Formulář nemá CSRF nebo čitelné ověření.');
    }
    foreach ($dom->query('//form[@method="post"]//input[@type="hidden"]') as $hidden) {
        $values += [$hidden->getAttribute('name') => $hidden->getAttribute('value')];
    }
    return $values + ['captcha' => (string)((int)$m[1] * (int)$m[2]), 'hp_website' => ''];
}

$stringify = getenv('KORA_RC_STRINGIFY_FETCHES') === '1';
$fixture = new ChatFixture('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_STRINGIFY_FETCHES => $stringify,
]);
$fixture->createFunction('NOW', static fn (): string => date('Y-m-d H:i:s'), 0);
$fixture->exec("CREATE TABLE cms_chat_topics (id INTEGER PRIMARY KEY, name TEXT, slug TEXT, description TEXT,
    is_active INTEGER, sort_order INTEGER, created_at TEXT, updated_at TEXT);
    CREATE TABLE cms_chat (id INTEGER PRIMARY KEY, topic_id INTEGER, topic_label TEXT, conversation_type TEXT DEFAULT 'public',
        public_visibility TEXT DEFAULT 'approved', reference_code TEXT DEFAULT '', name TEXT, email TEXT, web TEXT, message TEXT,
        status TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT, thread_revision INTEGER DEFAULT 1,
        is_pinned INTEGER DEFAULT 0, pinned_until TEXT);
    CREATE TABLE cms_chat_replies (id INTEGER PRIMARY KEY, chat_id INTEGER, name TEXT, email TEXT, message TEXT,
        status TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
    CREATE TABLE cms_chat_history (chat_id INTEGER, actor_user_id INTEGER, event_type TEXT, message TEXT);
    INSERT INTO cms_chat_topics (id, name, slug, description, is_active, sort_order) VALUES
        (1, 'Nula', '0', 'Popis nuly', 1, 0), (2, 'Zahrada', 'zahrada', '', 1, 1), (3, 'Archiv', 'archiv', '', 0, 2);
    INSERT INTO cms_chat (id, topic_id, name, message, conversation_type, public_visibility, reference_code) VALUES
        (1, 1, 'Alena', 'Sleva 10%_!\n<script>test</script>', 'public', 'approved', ''),
        (2, 1, 'Bára', 'Sleva 100X!', 'public', 'approved', ''),
        (3, 2, 'Cyril', 'Sleva jinde', 'public', 'approved', ''),
        (4, 3, 'Dana', 'Starší zpráva', 'public', 'approved', ''),
        (5, 1, 'Eva', 'Neveřejné A', 'public', 'pending', ''),
        (6, 1, 'Filip', 'Neveřejné B', 'public', 'hidden', ''),
        (7, 1, 'Gita', 'Neveřejné C', 'support', 'approved', 'CHT-TEST'),
        (8, 1, 'Hana', 'Neveřejné D', 'public', 'approved', 'CHT-ROZPOR');
    UPDATE cms_chat SET email = 'neverejny@example.test', web = 'https://neverejny.example.test';
    UPDATE cms_chat SET is_pinned = 1 WHERE id = 1;
    UPDATE cms_chat SET topic_label = 'Archiv' WHERE id = 4;
    INSERT INTO cms_chat_replies (chat_id, name, email, message, status) VALUES
        (1, 'Jana', 'neverejny@example.test', 'První odpověď\nDruhý řádek', 'approved'),
        (1, 'Josef', '', 'Neveřejné E', 'pending'), (1, 'Jiří', '', 'Neveřejné F', 'hidden'),
        (7, 'Julie', '', 'Neveřejné G', 'approved')");

$_SESSION = [];
$enabled = false;
foreach (['index', 'message'] as $controller) {
    chatPage($controller, ['id' => '1']);
    check($location === '/kora/index.php' && $page === [], 'Vypnutý modul: ' . $controller);
}
$enabled = true;
$listing = chatPage('index');
check($listing->evaluate('count(//*[@role="listitem"])') === 4.0
    && !str_contains($listing->document->textContent, 'Neveřejné'), 'Výpis obsahuje jen veřejné schválené zprávy bez soukromé reference.');
check($listing->evaluate('string((//*[@role="listitem"])[1]/@id)') === 'chat-thread-1'
    && $listing->evaluate('boolean(//*[@id="chat-thread-1"]//span[contains(., "Počet odpovědí: 1")])'),
    'Připnutí a počet pouze schválených odpovědí.');
check(!$listing->evaluate('boolean(//a[contains(@href,"/tema/archiv")])')
    && str_contains($listing->document->textContent, 'Starší zpráva'), 'Neaktivní téma neznemožní čtení schválených zpráv.');
foreach (['archiv', '!!!', 'zahrada!', ['zahrada']] as $slug) {
    chatPage('index', ['topic_slug' => $slug]);
    check(http_response_code() === 404, 'Neplatný filtr nesmí ukázat jiný výpis: ' . json_encode($slug));
}
foreach ([0, 5, 6, 7, 8, 99] as $id) {
    chatPage('message', ['id' => (string)$id]);
    check(http_response_code() === 404 && $page === [], 'Neveřejné nebo chybějící vlákno ' . $id);
}
$topic = ['topic_slug' => '0', 'q' => 'Sleva', 'razeni' => 'oldest'];
$filtered = chatPage('index', ['q' => '%_!'] + $topic);
check($filtered->evaluate('count(//*[@role="listitem"])') === 1.0, 'Procento a podtržítko se hledají doslovně.');
$filtered = chatPage('index', $topic);
check($filtered->evaluate('count(//*[@role="listitem"])') === 2.0
    && $filtered->evaluate('boolean(//select[@id="topic_id"]/option[@selected and @value="1"])'), 'Výpis a předvolba tématu 0.');
check($filtered->evaluate('boolean(//nav//a[@href="/kora/chat/tema/zahrada?q=Sleva&razeni=oldest"])'),
    'Změna tématu zachová hledání a řazení.');
$thread = ['id' => '1', 'q' => 'Sleva', 'razeni' => 'oldest', 'z' => 'tema'];
$detail = chatPage('message', $thread);
check($detail->evaluate('boolean(//a[@href="/kora/chat/tema/0?q=Sleva&razeni=oldest#chat-thread-1"])'), 'Návrat k tématu 0.');
check($detail->evaluate('count(//*[@role="listitem"])') === 1.0
    && str_contains($detail->document->textContent, 'První odpověď')
    && !str_contains($detail->document->textContent, 'Neveřejné'), 'Ve vlákně jen schválené vlastní odpovědi.');
foreach ([$listing, $detail] as $dom) {
    check(str_contains($dom->evaluate('string((//*[@class="chat-message__body"])[1])'), "10%_!\n<script>test</script>")
        && !$dom->evaluate('boolean(//*[@class="chat-message__body"]/br)'), 'Odřádkování zachová pre-line bez přidaných zlomů.');
    check(!str_contains($dom->document->saveHTML(), 'neverejny') && !str_contains($dom->document->saveHTML(), 'CHT-'),
        'Kontakty a reference nejsou v HTML.');
}

$draft = ['name' => 'Věra', 'email' => 'v@example.test', 'message' => 'Text <script>test</script> & další řádek'];
$private = ['conversation_type' => 'support', 'topic_id' => '1'] + $draft;
$invalid = chatPage('index', $topic, fields($filtered, ['email' => '', 'captcha' => '0'] + $private));
check($invalid->evaluate('boolean(//*[@id="email" and @aria-invalid="true" and @aria-describedby="chat-email-help chat-error-email"])')
    && $invalid->evaluate('boolean(//*[@id="captcha" and @aria-invalid="true" and @aria-describedby="chat-error-captcha"])')
    && $invalid->evaluate('boolean(//*[@role="alert" and @tabindex="-1" and @autofocus])')
    && $invalid->evaluate('boolean(//*[@id="conversation_type_support" and @checked])')
    && $invalid->evaluate('string(//*[@id="message"])') === $draft['message'], 'Chyby CAPTCHA a soukromé adresy nezmění soukromí ani text.');
$invalid = chatPage('index', $topic, fields($invalid, $draft));
check($invalid->evaluate('count(//input[@name="conversation_type" and @aria-invalid="true" and not(@checked)])') === 2.0,
    'Nezvolený typ v novém formuláři nemůže změnit koncept na veřejný.');
$invalid = chatPage('index', $topic, fields($invalid, ['topic_id' => '3'] + $private));
check($invalid->evaluate('boolean(//*[@id="topic_id" and @aria-describedby="chat-error-topic"]/option[@selected and @value!=""])')
    && $invalid->evaluate('boolean(//*[@id="conversation_type_support" and @checked])'), 'Neaktivní téma vyžaduje novou volbu.');
$invalid = chatPage('index', $topic, fields($invalid, ['message' => 'Neplatný https://example.test'] + $private));
check($invalid->evaluate('boolean(//*[@id="message" and @aria-invalid="true"])')
    && (int)$fixture->query('SELECT COUNT(*) FROM cms_chat')->fetchColumn() === 8, 'Chyby formuláře a odkazy nic neuloží.');

$fixture->exec("CREATE TRIGGER fail_history BEFORE INSERT ON cms_chat_history
    BEGIN SELECT RAISE(ABORT, 'Chyba historie'); END");
$failed = chatPage('index', $topic, fields($invalid, $private));
check($location === '' && $failed->evaluate('boolean(//*[@role="alert"])')
    && $failed->evaluate('string(//*[@id="message"])') === $draft['message']
    && $failed->evaluate('boolean(//*[@id="conversation_type_support" and @checked])')
    && (int)$fixture->query('SELECT COUNT(*) FROM cms_chat')->fetchColumn() === 8
    && !isset($_SESSION['chat_receipts']), 'Rollback soukromé zprávy nezobrazí úspěch a zachová koncept.');
$failedReply = chatPage('message', $thread, fields(chatPage('message', $thread), $draft));
check($location === '' && $failedReply->evaluate('boolean(//*[@id="chat-reply-errors" and @role="alert" and @autofocus])')
    && $failedReply->evaluate('string(//*[@id="reply-message"])') === $draft['message']
    && (int)$fixture->query('SELECT COUNT(*) FROM cms_chat_replies')->fetchColumn() === 4
    && !$fixture->inTransaction(), 'Selhání historie vrátí i zápis odpovědi a zachová text.');
$fixture->exec('DROP TRIGGER fail_history');

chatPage('index', $topic, fields($failed, $private));
$stored = $fixture->query('SELECT * FROM cms_chat ORDER BY id DESC LIMIT 1')->fetch();
check(http_response_code() === 303 && $stored['conversation_type'] === 'support' && $stored['public_visibility'] === 'hidden'
    && $stored['message'] === $draft['message'] && $stored['reference_code'] !== ''
    && in_array('chat notification failed', $log, true), 'Neúspěšné oznámení nezmění úspěch soukromého zápisu.');
check(preg_match('~^/kora/chat/tema/0\?q=Sleva&razeni=oldest&odeslano=[a-f0-9]{32}#chat-title$~D', $location) === 1,
    'Soukromé potvrzení zachová kontext bez reference nebo obsahu v URL.');
parse_str((string)parse_url($location, PHP_URL_QUERY), $receiptParams);
check(!chatPage('index', $receiptParams)->evaluate('boolean(//*[@role="status"])'), 'Soukromá reference nepatří jinému výpisu.');
$receiptPage = chatPage('index', $receiptParams + $topic);
check($receiptPage->evaluate('string(//*[@id="chat-support-message"]/strong)') === $stored['reference_code']
    && !$receiptPage->evaluate('boolean(//form[contains(@action,"odeslano")])')
    && $receiptPage->evaluate('boolean(//*[@id="conversation_type_support" and @checked])')
    && !str_contains($receiptPage->document->textContent, $draft['message']), 'Vlastní potvrzení, bez textu zprávy a bez přenosu účtenky do formuláře.');
$sender = $_SESSION;
$_SESSION = [];
$other = chatPage('index', $receiptParams + $topic);
check(!$other->evaluate('boolean(//*[@role="status"])') && !str_contains($other->document->textContent, $stored['reference_code']),
    'Jiná relace s přesnou URL neuvidí soukromé potvrzení.');
$_SESSION = $sender;
if (isset($receiptParams['odeslano'])) {
    $_SESSION['chat_receipts'][$receiptParams['odeslano']]['expires'] = time() - 1;
    check(!chatPage('index', $receiptParams + $topic)->evaluate('boolean(//*[@role="status"])'), 'Vypršená účtenka neplatí.');
}

$invalidReply = chatPage('message', $thread, fields($failedReply, ['name' => '', 'email' => ['x'], 'message' => 'www.example.test']));
check($invalidReply->evaluate('count(//*[@aria-invalid="true"])') === 3.0
    && $invalidReply->evaluate('boolean(//*[@id="reply-message" and @aria-describedby="reply-error-message"])'),
    'Odpověď odmítne neplatné údaje a odkáže na konkrétní chyby.');
chatPage('message', $thread, fields($invalidReply, $draft));
check(http_response_code() === 302 && $location === '/kora/chat/zprava/1?reply=pending&q=Sleva&razeni=oldest&z=tema'
    && (int)$fixture->query("SELECT COUNT(*) FROM cms_chat_replies WHERE chat_id=1 AND name='Věra' AND status='pending'")->fetchColumn() === 1,
    'Odpověď čeká na schválení, přesměrování zachová vlákno i filtr.');
chatPage('message', ['reply' => 'pending'] + $thread, null, true);
$replyResult = chatPage('message', ['reply' => 'pending'] + $thread);
check($replyResult->evaluate('boolean(//*[@role="status" and @autofocus])')
    && $replyResult->evaluate('count(//*[@role="listitem"])') === 1.0
    && !str_contains($replyResult->document->textContent, $draft['message']), 'Potvrzení nezveřejní čekající odpověď.');
check(!chatPage('message', ['reply' => 'pending'] + $thread)->evaluate('boolean(//*[@role="status"])'), 'Potvrzení odpovědi je jednorázové.');

$add = $fixture->prepare("INSERT INTO cms_chat (topic_id, name, message) VALUES (1, 'Čtenář', ?)");
for ($i = 1; $i <= 19; $i++) {
    $add->execute(['Sleva ' . $i]);
}
$pageTwo = ['strana' => '2'] + $topic;
$more = chatPage('index', $pageTwo);
check($more->evaluate('count(//*[@role="listitem"])') === 1.0
    && $more->evaluate('boolean(//a[@rel="prev" and @href="/kora/chat/tema/0?q=Sleva&razeni=oldest&strana=1"])')
    && $more->evaluate('boolean(//a[contains(@href,"?q=Sleva&razeni=oldest&strana=2&z=tema")])')
    && $more->evaluate('string(//form[@method="post"]/@action)') === '/kora/chat/tema/0?q=Sleva&razeni=oldest&strana=2',
    'Stránkování, odkaz do vlákna a odeslání používají shodný omezený výpis.');
$public = ['conversation_type' => 'public', 'topic_id' => '1', 'email' => ''] + $draft;
chatPage('index', $pageTwo + ['ref' => 'nepřenášet'], fields($more, $public));
check(http_response_code() === 302 && $location === '/kora/chat/tema/0?q=Sleva&razeni=oldest&strana=2&ok=pending'
    && (int)$fixture->query("SELECT COUNT(*) FROM cms_chat WHERE name='Věra' AND conversation_type='public' AND public_visibility='pending'")->fetchColumn() === 1,
    'Veřejná zpráva bez adresy čeká na schválení a zachová stránku i filtr.');
check(!chatPage('index', ['ok' => 'pending'])->evaluate('boolean(//*[@role="status"])'), 'Jiný výpis nespotřebuje potvrzení.');
chatPage('index', ['ok' => 'pending'] + $pageTwo, null, true);
$pending = chatPage('index', ['ok' => 'pending'] + $pageTwo);
check($pending->evaluate('boolean(//*[@id="chat-pending-message"])')
    && !chatPage('index', ['ok' => 'pending'] + $pageTwo)->evaluate('boolean(//*[@role="status"])'), 'Potvrzení jen jednou v původním výpisu.');
$legacy = fields($pending, $draft);
unset($legacy['chat_form']);
chatPage('index', [], $legacy);
check($location === '/kora/chat/index.php?ok=pending' && http_response_code() === 302, 'Původní veřejný formulář bez volby typu.');

foreach (['before-post', 'before-write'] as $phase) {
    $fixture->exec("UPDATE cms_chat SET public_visibility='approved' WHERE id=1");
    $reply = fields(chatPage('message', $thread), $draft);
    $hide = static fn (PDO $pdo) => $pdo->exec("UPDATE cms_chat SET public_visibility='hidden' WHERE id=1");
    if ($phase === 'before-post') {
        $hide($fixture);
    } else {
        $fixture->beforeWrite = $hide;
    }
    $lost = chatPage('message', $thread, $reply);
    check(http_response_code() === 409 && $location === '' && $fixture->beforeWrite === null
        && (int)$fixture->query('SELECT COUNT(*) FROM cms_chat_replies')->fetchColumn() === 5,
        'Vlákno skryté před zápisem nepřijme odpověď: ' . $phase);
    check($lost->evaluate('string(//*[@id="reply-message" and @readonly])') === $draft['message']
        && $lost->evaluate('boolean(//button[@type="submit" and @disabled])')
        && $lost->evaluate('boolean(//*[@id="reply-captcha" and @disabled and ancestor::*[@hidden and not(@class)]])')
        && $lost->evaluate('boolean(//a[@href="/kora/chat/index.php?q=Sleva&razeni=oldest"])'),
        'Dostupný je koncept bez dalšího odeslání a návrat bez slepé kotvy: ' . $phase);
    check(!preg_match('/Alena|10%|První odpověď|Připnuto|\/tema\/0/u', $lost->document->saveHTML() . serialize($page['meta']))
        && $page['view_data']['message'] === ['id' => 1] && $page['admin_edit_url'] === '',
        'Žádný skrytý obsah ani metadata: ' . $phase);
}
$fixture->exec("UPDATE cms_chat SET public_visibility='approved' WHERE id=1");
$countBefore = (int)$fixture->query('SELECT COUNT(*) FROM cms_chat')->fetchColumn();
foreach ([false, true] as $duringWrite) {
    $fixture->exec('UPDATE cms_chat_topics SET is_active=1 WHERE id=1');
    $submission = fields(chatPage('index', $topic), $private);
    $disable = static fn (PDO $pdo) => $pdo->exec('UPDATE cms_chat_topics SET is_active=0');
    if ($duringWrite) {
        $fixture->beforeWrite = $disable;
    } else {
        $disable($fixture);
    }
    $stale = chatPage('index', $topic, $submission);
    check($fixture->beforeWrite === null && $location === '' && $stale->evaluate('boolean(//*[@id="conversation_type_support" and @checked])')
        && $stale->evaluate('string(//*[@id="message"])') === $draft['message']
        && $stale->evaluate('boolean(//*[@id="topic_id" and @aria-invalid="true"]/option[@value=""])')
        && !$stale->evaluate('boolean(//a[contains(@href,"/tema/")] | //form[contains(@action,"/tema/")])')
        && (int)$fixture->query('SELECT COUNT(*) FROM cms_chat')->fetchColumn() === $countBefore,
        'Zánik tématu zachová soukromý koncept bez zápisu a odkazů na neaktivní téma.');
}
$inactive = chatPage('message', $thread);
check($inactive->evaluate('boolean(//a[@href="/kora/chat/index.php?q=Sleva&razeni=oldest#chat-thread-1"])')
    && !$inactive->evaluate('boolean(//a[contains(@href,"/tema/")])'), 'Neaktivní téma nabízí funkční návrat na výpis.');
$plain = chatPage('message', ['id' => '1']);
chatPage('message', ['id' => '1'], fields($plain, $draft));
check(http_response_code() === 302 && $location === '/kora/chat/zprava/1?reply=pending', 'Výchozí návrat odpovědi.');
$plain = chatPage('index');
chatPage('index', [], fields($plain, ['topic_id' => ''] + $private));
check(http_response_code() === 303 && preg_match('~^/kora/chat/index\.php\?odeslano=[a-f0-9]{32}#chat-title$~D', $location) === 1,
    'Výchozí přesměrování soukromého dotazu.');

$replyForm = chatPage('message', ['id' => '1']);
$newForm = chatPage('index');
$fixture->exec('ALTER TABLE cms_chat_replies RENAME TO unavailable_replies');
foreach (['message', 'index'] as $controller) {
    try {
        $outage = $controller === 'message'
            ? chatPage('message', ['id' => '1'], fields($replyForm, $draft))
            : chatPage('index', [], fields($newForm, ['captcha' => '0', 'topic_id' => ''] + $private));
        check($outage->evaluate('string(//textarea[@name="message"])') === $draft['message']
            && $outage->evaluate('boolean(//*[@role="alert" and @autofocus])')
            && $outage->evaluate('boolean(//*[@role="alert" and contains(., "načíst")])')
            && !$outage->evaluate('boolean(//*[@class="empty-state" or @role="status"])'),
            'Výpadek čtení není prázdný výpis a nesmaže formulář: ' . $controller);
        $unavailable = chatPage($controller, ['id' => '1']);
        check(http_response_code() === 503 && $unavailable->evaluate('boolean(//*[@role="alert"])')
            && !str_contains($unavailable->document->textContent, 'SQLSTATE'), 'Výpadek při čtení bez detailů SQL: ' . $controller);
    } catch (PDOException $e) {
        check(false, 'Nezachycená výjimka po chybě formuláře: ' . $controller . ': ' . $e->getMessage());
    }
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo 'Chat OK: ' . $checks . ' kontrol, PDO stringify=' . (int)$stringify . PHP_EOL;
