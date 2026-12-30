<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const BASE_URL = '/kora';
require_once __DIR__ . '/test_sqlite.php';
require_once __DIR__ . '/../lib/messages.php';

// Load only declarations. No application bootstrap, persistent session, database or mail transport.
foreach ([
    'db.php' => ['h', 'inputInt'],
    'auth.php' => ['normalizeHttpMethods', 'requireHttpMethods', 'csrfToken', 'csrfRotate', 'csrfTokenMatchesSession',
        'verifyCsrf', 'honeypotField', 'honeypotTriggered', 'captchaGenerate', 'captchaVerify', 'publicCaptchaErrorMessage'],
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
function check(bool $ok, string $label): void
{
    $GLOBALS['checks']++;
    if (!$ok) {
        throw new RuntimeException($label);
    }
}

final class ContactFixture extends KoraTestSqlite
{
    public ?string $beforeWrite = null;

    public function beginTransaction(): bool
    {
        if ($this->beforeWrite !== null) {
            $this->exec($this->beforeWrite);
            $this->beforeWrite = null;
        }
        return parent::beginTransaction();
    }
}

function db_connect(): PDO { return $GLOBALS['fixture']; }
function checkMaintenanceMode(): void {}
function isModuleEnabled(string $module): bool { return $module === 'contact' && $GLOBALS['enabled']; }
function getSetting(string $key, string $default): string { return $key === 'contact_email' ? $GLOBALS['fallback'] : $default; }
function currentUserContactDefaults(PDO $pdo): array { return ['name' => 'Žofie', 'email' => 'profil@example.test']; }
function rateLimit(string $key, int $count, int $seconds): void {}
function koraLog(string $level, string $message, array $context): void { $GLOBALS['log'][] = [$message, $context]; }
function sendMail(string $to, string $subject, string $body, array $options): bool
{
    $GLOBALS['mail'][] = [$to, $subject, $body, $options, db_connect()->inTransaction()];
    if ($GLOBALS['transport'] === 'throw') {
        throw new RuntimeException('Citlivá chyba transportu');
    }
    return $GLOBALS['transport'] === 'ok';
}

function renderPublicPage(array $options): void
{
    $GLOBALS['page'] = $options;
    extract($options['view_data'], EXTR_SKIP);
    require dirname(__DIR__) . '/themes/default/views/' . $options['view'] . '.php';
}

function contactHeader(string $value, bool $replace = true, int $code = 0): void
{
    [$key, $content] = explode(': ', $value, 2);
    $GLOBALS['headers'][$key] = $content;
    if ($key === 'Location') {
        http_response_code($code ?: 302);
    }
}

function contactPage(array $get = [], ?array $post = null, bool $head = false): DOMXPath
{
    $_GET = $get;
    $_POST = $post ?? [];
    $_SERVER['REQUEST_METHOD'] = $head ? 'HEAD' : ($post === null ? 'GET' : 'POST');
    $GLOBALS['headers'] = $GLOBALS['page'] = [];
    http_response_code(200);
    // Keep SQL, validation, transaction and redirect branches intact.
    $source = file_get_contents(dirname(__DIR__) . '/contact/index.php');
    $source = str_replace("require_once __DIR__ . '/../db.php';", '', $source, $removed);
    if ($removed !== 1) {
        throw new RuntimeException('Nelze oddělit bootstrap Kontaktu.');
    }
    $code = '';
    foreach (token_get_all($source) as $token) {
        if (is_array($token) && in_array($token[0], [T_REQUIRE_ONCE, T_REQUIRE, T_INCLUDE, T_INCLUDE_ONCE], true)) {
            throw new RuntimeException('Nečekaný bootstrap kontroleru.');
        }
        $code .= !is_array($token) ? $token : match ($token[0]) {
            T_EXIT => 'return',
            T_STRING => $token[1] === 'header' ? 'contactHeader' : $token[1],
            default => $token[1],
        };
    }
    ob_start();
    try {
        eval('?>' . $code);
    } finally {
        $html = ob_get_clean();
    }
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8"><html lang="cs"><body>' . $html . '</body></html>',
        LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    $dom = new DOMXPath($doc);
    if ($GLOBALS['page'] !== []) {
        check(str_contains($GLOBALS['headers']['Cache-Control'] ?? '', 'private, no-store')
            && $GLOBALS['page']['meta']['url'] === '/kora/contact/index.php', 'Soukromá odpověď, čistá metadata.');
        check(!preg_match('/@private\.test|SQLSTATE|Citlivá chyba/', $html . serialize($GLOBALS['page'])),
            'Šablona ani její data neobsahují interní adresy a chyby.');
        $ids = [];
        foreach ($dom->query('//*[@id]') as $node) {
            $id = $node->getAttribute('id');
            $ids[$id] = ($ids[$id] ?? 0) + 1;
        }
        check(max($ids) === 1 && isset($ids['contact-title']), 'Jednoznačné identifikátory a cíl přesměrování.');
        foreach ($dom->query('//@aria-labelledby | //@aria-describedby | //label/@for | //a[starts-with(@href,"#")]/@href') as $attr) {
            foreach (explode(' ', ltrim($attr->value, '#')) as $id) {
                if (!isset($ids[$id])) {
                    throw new RuntimeException('Chybí cíl: ' . $id);
                }
            }
        }
        check(!$dom->evaluate('boolean(//script | //form[not(fieldset/legend)] | //fieldset[not(legend)]
            | //*[@aria-invalid="true" and not(@aria-describedby)] | //*[@autofocus][not(@tabindex="-1")])')
            && $dom->evaluate('count(//*[@autofocus])') <= 1, 'Skupiny, chyby a fokus bez skriptů.');
    }
    return $dom;
}

function fields(DOMXPath $dom, array $values): array
{
    $label = $dom->evaluate('string(//label[@for="captcha"])');
    if (!preg_match('/(\d+) × (\d+)/u', $label, $m)) {
        throw new RuntimeException('Nelze přečíst příklad.');
    }
    foreach ($dom->query('//form[@method="post"]//input[@type="hidden"]') as $hidden) {
        $values += [$hidden->getAttribute('name') => $hidden->getAttribute('value')];
    }
    check(!empty($values['csrf_token']) && !empty($values['captcha_id']), 'CSRF a samostatná výzva.');
    return $values + ['captcha' => (string)((int)$m[1] * (int)$m[2]), 'hp_website' => ''];
}

function checkDraft(DOMXPath $dom, string $case): void
{
    check(!isset($GLOBALS['headers']['Location']) && !$GLOBALS['fixture']->inTransaction()
        && $dom->evaluate('boolean(//*[@id="form-errors" and @role="alert" and @autofocus])')
        && !$dom->evaluate('boolean(//*[@role="status"])') && $GLOBALS['page']['view_data']['referenceCode'] === ''
        && $dom->evaluate('string(//*[@id="message"])') === $GLOBALS['draft']['message']
        && $dom->evaluate('string(//*[@id="from"]/@value)') === $GLOBALS['draft']['from'], $case);
}

function receiptParams(): array
{
    $location = $GLOBALS['headers']['Location'] ?? '';
    check(http_response_code() === 303 && preg_match('~^/kora/contact/index\.php\?odeslano=([a-f0-9]{32})#contact-title$~D', $location, $m) === 1,
        'PRG bez reference, osobních údajů a cizích parametrů.');
    return ['odeslano' => $m[1]];
}

$stringify = getenv('KORA_RC_STRINGIFY_FETCHES') === '1';
$fixture = new ContactFixture('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_STRINGIFY_FETCHES => $stringify,
]);
$fixture->exec("CREATE TABLE cms_contact_topics (id INTEGER PRIMARY KEY, name TEXT, slug TEXT, description TEXT,
    recipient_email TEXT, is_active INTEGER, sort_order INTEGER, created_at TEXT, updated_at TEXT);
    CREATE TABLE cms_contact (id INTEGER PRIMARY KEY, sender_name TEXT, sender_email TEXT, topic_id INTEGER,
        topic_label TEXT, reference_code TEXT UNIQUE, subject TEXT, message TEXT, is_read INTEGER, status TEXT);
    INSERT INTO cms_contact_topics (id,name,description,recipient_email,is_active,sort_order) VALUES
        (1,'Péče','Dotaz <script>test</script>','pece@private.test',1,1),
        (2,'Provoz','','',1,2), (3,'Archiv','','archiv@private.test',0,3)");
$_SESSION = [];
$mail = $log = [];
$transport = 'ok';
$fallback = 'obecny@private.test';
$enabled = false;
contactPage();
check($headers['Location'] === '/kora/index.php' && $page === [], 'Vypnutý modul.');
$enabled = true;
$draft = ['sender_name' => 'Věra', 'from' => 'vera@example.test', 'subject' => 'Dotaz & nabídka',
    'message' => "Text </textarea><script>test</script>\nDalší řádek"];
$chosen = ['topic_id' => '1'] + $draft;
$form = contactPage();
check($form->evaluate('boolean(//form[@method="post" and @action="/kora/contact/index.php#form-errors"]//select[@id="topic_id" and @required and @aria-describedby="contact-topic-help"])')
    && $form->evaluate('count(//option)') === 3.0
    && $form->evaluate('string(//*[@id="sender_name"]/@value)') === 'Žofie'
    && $form->evaluate('string(//*[@id="from"]/@value)') === 'profil@example.test', 'Aktivní témata, popisy a předvyplnění.');
$bad = contactPage([], fields($form, ['topic_id' => ['1'], 'sender_name' => ['x'], 'subject' => [], 'captcha' => '0'] + $draft));
checkDraft($bad, 'Chybné hodnoty zachovají koncept.');
check($bad->evaluate('count(//*[@aria-invalid="true"])') === 4.0 && $bad->evaluate('count(//*[@id="form-errors"]//a)') === 4.0
    && $bad->evaluate('boolean(//*[@id="topic_id" and @aria-describedby="contact-topic-id-error contact-topic-help"])')
    && $bad->evaluate('boolean(//*[@role="alert" and @aria-describedby="contact-error-list"])')
    && $bad->evaluate('boolean(//*[@id="captcha" and not(@value)])'), 'Popisy chyb, prázdné nové ověření a odkazy.');

foreach (['před POST', 'před zápisem'] as $phase) {
    foreach ([
        'další téma' => 'UPDATE cms_contact_topics SET is_active=0 WHERE id=1',
        'poslední téma' => 'UPDATE cms_contact_topics SET is_active=0',
        'nové téma' => 'UPDATE cms_contact_topics SET is_active=1 WHERE id=1',
        'příjemce' => "UPDATE cms_contact_topics SET recipient_email='zmena@private.test' WHERE id=1",
        'název' => "UPDATE cms_contact_topics SET name='Jiná služba' WHERE id=1",
    ] as $case => $change) {
        $fixture->exec("UPDATE cms_contact_topics SET name='Péče', recipient_email='pece@private.test' WHERE id=1;
            UPDATE cms_contact_topics SET is_active=(id<>3)");
        if ($case === 'nové téma') {
            $fixture->exec('UPDATE cms_contact_topics SET is_active=0');
        }
        $submission = fields(contactPage(), $case === 'nové téma' ? $draft : $chosen);
        if ($phase === 'před POST') {
            $fixture->exec($change);
        } else {
            $fixture->beforeWrite = $change;
        }
        $stale = contactPage([], $submission);
        checkDraft($stale, $case . ': ' . $phase);
        check($fixture->beforeWrite === null && $mail === [] && !isset($_SESSION['contact_receipts'])
            && (int)$fixture->query('SELECT COUNT(*) FROM cms_contact')->fetchColumn() === 0, 'Bez přesměrování zprávy: ' . $case);
        if ($case === 'poslední téma') {
            check(!$stale->evaluate('boolean(//select | //a[@href="#topic_id"])')
                && str_contains($stale->document->textContent, 'znovu odeslat bez tématu'), 'Poslední téma, bez slepého odkazu.');
        } else {
            check($stale->evaluate('boolean(//select[@id="topic_id" and @aria-invalid="true"])')
                && $stale->evaluate('boolean(//*[@role="alert"]//a[@href="#topic_id"])')
                && !$stale->evaluate('boolean(//option[@selected and @value!=""])'), 'Nutná nová volba: ' . $case);
        }
    }
}

$fixture->exec("UPDATE cms_contact_topics SET name='Péče' WHERE id=1;
    CREATE TRIGGER reject_contact BEFORE INSERT ON cms_contact BEGIN SELECT RAISE(ABORT,'Chyba zápisu'); END");
$failure = contactPage([], fields(contactPage(), $chosen));
checkDraft($failure, 'Rollback při chybě zápisu.');
check($failure->evaluate('boolean(//option[@selected and @value="1"])')
    && str_contains($failure->document->textContent, 'nepodařilo uložit'), 'Platná volba zůstává po chybě zápisu.');
$fixture->exec('DROP TRIGGER reject_contact; ALTER TABLE cms_contact RENAME TO unavailable_contact');
$failure = contactPage([], fields($failure, $chosen));
checkDraft($failure, 'Chyba při generování reference.');
check(!isset($_SESSION['contact_receipts']) && $mail === [], 'Bez oznámení nebo potvrzení po chybě zápisu.');
$fixture->exec('ALTER TABLE unavailable_contact RENAME TO cms_contact');

$first = fields($failure, $chosen);
$second = fields(contactPage(), ['topic_id' => '2'] + $draft);
check($first['captcha_id'] !== $second['captcha_id'], 'Karty mají vlastní ověření.');
$fixture->exec("UPDATE cms_contact_topics SET description='Úprava jiného tématu' WHERE id=3");
$transport = 'throw';
contactPage(['odeslano' => 'cizí', 'ref' => 'nepřenášet'], $first);
$receipt = receiptParams();
$stored = $fixture->query('SELECT * FROM cms_contact')->fetch();
check((int)$stored['topic_id'] === 1 && $stored['topic_label'] === 'Péče' && $stored['message'] === $draft['message']
    && $stored['sender_email'] === $draft['from'] && $stored['reference_code'] !== ''
    && $mail[0][0] === 'pece@private.test' && $mail[0][3]['reply_to'] === $draft['from'] && !$mail[0][4]
    && str_contains($mail[0][2], $stored['reference_code']), 'Správné téma, odpověď odesílateli a oznámení až po uložení.');
$transport = 'ok';
contactPage([], $second);
$otherReceipt = receiptParams();
check($receipt !== $otherReceipt && $mail[1][0] === $fallback, 'Druhá karta: vlastní potvrzení a výchozí adresa.');
$otherCode = $fixture->query('SELECT reference_code FROM cms_contact WHERE id=2')->fetchColumn();
$sent = contactPage($otherReceipt);
check($sent->evaluate('string(//*[@role="status"]//strong)') === $otherCode
    && !str_contains($sent->document->textContent, 'nepodařilo'), 'Druhé potvrzení bez cizího varování.');
$before = $_SESSION;
contactPage($receipt, null, true);
for ($i = 0; $i < 2; $i++) {
    $warning = contactPage($receipt);
    check($warning->evaluate('string(//*[@role="status" and @autofocus and @aria-describedby="contact-receipt-details"]//strong)') === $stored['reference_code']
        && str_contains($warning->document->textContent, 'Zprávu znovu neodesílejte')
        && !$warning->evaluate('boolean(//form | //*[@role="alert"])')
        && $warning->evaluate('boolean(//a[@href="/kora/contact/index.php"])')
        && !str_contains($warning->document->textContent, $draft['message'])
        && !str_contains($warning->document->saveHTML(), '@example.test')
        && $headers['Referrer-Policy'] === 'no-referrer', 'Výpadek pošty: soukromé potvrzení bez pobídky k opakování.');
}
check($before === $_SESSION && count($mail) === 2 && (int)$fixture->query('SELECT COUNT(*) FROM cms_contact')->fetchColumn() === 2,
    'HEAD a opakovaný GET nemění výzvy ani nevytvoří duplicitu.');
$_SESSION = [];
$foreign = contactPage($receipt);
$_SESSION = $before;
$_SESSION['contact_receipts'][$receipt['odeslano']]['expires'] = time() - 1;
foreach ([$foreign, contactPage($receipt), contactPage(['odeslano' => ['x']])] as $lost) {
    check(!$lost->evaluate('boolean(//*[@role="status"] | //form)')
        && $lost->evaluate('boolean(//*[@role="alert" and @autofocus])')
        && $lost->evaluate('boolean(//a[@href="/kora/contact/index.php"])')
        && !str_contains($lost->document->textContent, $stored['reference_code']), 'Cizí, prošlé a chybné potvrzení.');
}

$last = fields(contactPage(), $chosen);
$fixture->exec('UPDATE cms_contact_topics SET is_active=0');
$review = contactPage([], $last);
$transport = 'false';
contactPage([], fields($review, $draft));
$without = receiptParams();
$plain = $fixture->query('SELECT * FROM cms_contact WHERE id=3')->fetch();
check($plain['topic_id'] === null && $plain['topic_label'] === '' && $mail[2][0] === $fallback
    && str_contains(contactPage($without)->document->textContent, 'Zprávu znovu neodesílejte'),
    'Teprve nové odeslání bez tématu použije výchozí adresu; false od pošty není selhání zápisu.');
$pending = fields(contactPage(), $draft);
$fallback = 'jiny@private.test';
checkDraft(contactPage([], $pending), 'Změna výchozí adresy zastaví i podání bez tématu.');

$outagePost = fields(contactPage(), ['captcha' => '0'] + $draft);
$validPost = fields(contactPage(), $draft);
$fixture->exec('ALTER TABLE cms_contact_topics RENAME TO unavailable_topics');
foreach ([$validPost, $outagePost] as $request) {
    $outage = contactPage([], $request);
    checkDraft($outage, 'Výpadek nabídky zachová koncept.');
    check(http_response_code() === 503 && $outage->evaluate('boolean(//textarea[@readonly])')
        && !$outage->evaluate('boolean(//form | //button | //a[@href="#captcha"])')
        && str_contains($outage->document->textContent, 'nepodařilo načíst'), 'Při výpadku není dostupné náhradní směrování.');
}
$offline = contactPage();
check(http_response_code() === 503 && !$offline->evaluate('boolean(//form)') && $offline->evaluate('boolean(//*[@role="alert"])')
    && (int)$fixture->query('SELECT COUNT(*) FROM cms_contact')->fetchColumn() === 3 && count($mail) === 3,
    'Výpadek čtení není prázdná nabídka.');
check(contactPage($otherReceipt)->evaluate('string(//*[@role="status"]//strong)') === $otherCode, 'Potvrzení přežije výpadek nabídky.');
check(!preg_match('/@|Citlivá chyba|SQLSTATE/', serialize($log)), 'Log neobsahuje adresy ani podrobnosti výjimek.');
echo 'Kontakt OK: ' . $checks . ' kontrol, PDO stringify=' . (int)$stringify . PHP_EOL;
