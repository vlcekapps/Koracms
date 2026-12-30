<?php

declare(strict_types=1);

namespace KoraAuditLogTest;

use DOMDocument;
use DOMXPath;
use PDO;
use RuntimeException;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const BASE_URL = '/kora';
const CONFIRM = 'confirm_audit_log_csv_export';

function check(bool $valid, string $message): void
{
    if (!$valid) {
        throw new RuntimeException($message);
    }
}

set_error_handler(static function (int $level, string $message): void {
    throw new RuntimeException($message);
});

require_once __DIR__ . '/test_sqlite.php';
require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/admin_audit_log.php';

// Stejné pomocné funkce jako na stránce, bez konfigurace, relace a připojení CMS.
foreach ([
    'db.php' => ['h'],
    'auth.php' => ['roleDefinitions', 'normalizeUserRole', 'roleHasCapability'],
    'admin/layout.php' => ['adminFieldHasError', 'adminFieldErrorId', 'adminFieldAttributes', 'adminRenderFieldError'],
    'lib/pagination.php' => ['paginateArray', 'renderPager'],
    'lib/filedownloads.php' => ['writeAdminCsvRow'],
] as $file => $helpers) {
    $source = (string)file_get_contents(dirname(__DIR__) . '/' . $file);
    foreach ($helpers as $helper) {
        check(preg_match('/^function ' . $helper . '\b.*?^\}/ms', $source, $match) === 1, 'Chybí funkce ' . $helper);
        eval('namespace ' . __NAMESPACE__ . '; use RuntimeException; ' . $match[0]);
    }
}

final class Response
{
    /** @var list<string> */
    public array $permissions = [];
    /** @var list<array{string, string}> */
    public array $audit = [];
    public bool $noStore = false;
    public bool $verified = false;
    public string $attachment = '';

    public function __construct(public string $role) {}
}

function response(): Response { return $GLOBALS['auditResponse']; }
function db_connect(): PDO { return $GLOBALS['fixture']; }
function currentUserHasCapability(string $name): bool { return roleHasCapability(response()->role, $name); }
function requireCapability(string $name): void
{
    check(currentUserHasCapability($name), 'Odepřeno: ' . $name);
    response()->permissions[] = $name;
}

/** @param list<string> $methods */
function requireHttpMethods(array $methods): string
{
    check(in_array($_SERVER['REQUEST_METHOD'], $methods, true), 'Nepovolená metoda');
    return $_SERVER['REQUEST_METHOD'];
}

function header(string $value): void {}
function sendAdminNoStoreHeaders(): void { response()->noStore = true; }
function sendAdminAttachmentHeaders(string $type, string $name): void { response()->attachment = $type; }
function logAction(string $action, string $detail): void { response()->audit[] = [$action, $detail]; }
function csrfToken(): string { return 'test-token'; }
function verifyCsrf(): void
{
    check(($_POST['csrf_token'] ?? null) === csrfToken(), 'Neplatný token');
    response()->verified = true;
}
function adminHeader(string $title): void {}
function adminFooter(): void {}

/**
 * @param array<string, mixed> $get
 * @param array<string, mixed>|null $post
 */
function request(array $get = [], ?array $post = null, string $role = 'admin', string $method = 'GET'): string
{
    $_GET = $get;
    $_POST = $post === null ? [] : $post + ['csrf_token' => csrfToken()];
    $_SERVER['REQUEST_METHOD'] = $post === null ? $method : 'POST';
    $GLOBALS['auditResponse'] = new Response($role);
    $source = (string)file_get_contents(dirname(__DIR__) . '/admin/audit_log.php');
    $source = str_replace([
        "require_once __DIR__ . '/layout.php';",
        "require_once __DIR__ . '/../lib/admin_audit_log.php';",
        'exit;',
    ], ['', '', 'return;'], $source);
    check(!preg_match('/\b(?:require|include)(?:_once)?\b/', $source), 'Neočekávaný bootstrap');
    ob_start();
    try {
        eval('namespace ' . __NAMESPACE__ . '; ?>' . $source);
        $required = ($get['export'] ?? null) === 'csv' ? ['settings_manage', 'import_export_manage'] : ['settings_manage'];
        check(response()->permissions === $required && response()->noStore, 'Chybí oprávnění nebo no-store');
        check(response()->verified === ($post !== null), 'Ověření CSRF');
        return (string)ob_get_contents();
    } finally {
        ob_end_clean();
    }
}

function inspect(string $html): DOMXPath
{
    check(response()->attachment === '' && response()->audit === [], 'HTML nesmí spustit stažení ani zápis');
    $doc = new DOMDocument();
    $doc->loadHTML('<meta charset="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $dom = new DOMXPath($doc);
    $ids = [];
    foreach ($dom->query('//@id') as $attr) {
        check(!isset($ids[$attr->nodeValue]), 'Duplicitní ID: ' . $attr->nodeValue);
        $ids[$attr->nodeValue] = true;
    }
    foreach ($dom->query('//@for | //@aria-describedby | //@aria-labelledby | //a[starts-with(@href, "#")]/@href') as $attr) {
        foreach (explode(' ', ltrim((string)$attr->nodeValue, '#')) as $id) {
            check(isset($ids[$id]), 'Chybí cíl: ' . $id);
        }
    }
    check(!$dom->evaluate('boolean(//form[not(fieldset/legend)] | //input[@type="checkbox" and @checked])'), 'Seskupení formuláře nebo starý souhlas');
    return $dom;
}

/** @return array<string, mixed> */
function queryFrom(string $url): array
{
    parse_str((string)parse_url($url, PHP_URL_QUERY), $params);
    return $params;
}

$fixture = new \KoraTestSqlite('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
if (version_compare((string)$fixture->getAttribute(PDO::ATTR_SERVER_VERSION), '3.44.0', '<')) {
    $fixture->createFunction('CONCAT_WS', static fn (string $separator, ?string $first, ?string $last): string =>
        implode($separator, array_filter([$first, $last], 'is_string')), 3);
}
if (getenv('KORA_RC_STRINGIFY_FETCHES') === '1' || in_array('--stringify', $argv, true)) {
    $fixture->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
}

// Omezená role musí fungovat i zcela bez tabulky účtů a bez sloupce detail.
$fixture->exec('CREATE TABLE cms_log (id INTEGER PRIMARY KEY, action TEXT, user_id INTEGER, created_at TEXT)');
$fixture->exec("INSERT INTO cms_log VALUES (1, 'test', 7, '2024-02-29 12:00:00')");
$limitedDashboard = $fixture->query(adminAuditLogProjection(false)['select'] . ' ORDER BY l.created_at DESC, l.id DESC LIMIT 15')->fetch();
check($limitedDashboard['detail'] === null && $limitedDashboard['user_name'] === null && (int)$limitedDashboard['user_id'] === 7,
    'Přehled bez podrobností nesmí vyžadovat tabulku uživatelů ani sloupec detail.');
$limited = inspect(request([], null, 'collaborator'));
check($limited->evaluate('count(//th[@scope="col"])') === 3.0
    && $limited->evaluate('string(//option[@value="7"])') === 'Uživatel (ID 7)', 'Omezená projekce údajů');
$fixture->exec('ALTER TABLE cms_log ADD COLUMN detail TEXT');
$fixture->exec('CREATE TABLE cms_users (id INTEGER PRIMARY KEY, nickname TEXT, first_name TEXT, last_name TEXT)');
$fixture->exec("INSERT INTO cms_users VALUES (7, 'Žaneta <test>', NULL, NULL), (8, 'Žaneta <test>', NULL, NULL), (9, ' ', NULL, 'Žák')");
$fixture->exec('DELETE FROM cms_log');
check(str_contains(request(), 'Audit log je prázdný.'), 'Prázdný protokol');

$insert = $fixture->prepare('INSERT INTO cms_log (id, action, user_id, created_at, detail) VALUES (?, ?, ?, ?, ?)');
$action = 'článek_!%&';
$detail = '=1+2;' . str_repeat('ř', 205) . 'konec';
for ($i = 1; $i <= 51; $i++) {
    $insert->execute([$i, $action, 7, '2024-02-29 ' . ($i === 1 ? '00:00:00' : '23:59:59'), $detail]);
}
foreach ([
    [52, 'článekX!%&', 7, '2024-02-29 12:00:00', 'jiná akce'],
    [53, 'článek_!X&', 7, '2024-02-29 12:00:00', 'jiná akce'],
    [54, $action, 7, '2024-02-28 23:59:59', 'včera'],
    [55, $action, 7, '2024-03-01 00:00:00', 'zítra'],
    [56, $action, 8, '2024-02-29 12:00:00', 'jiný účet'],
    [57, 'změna', 9, '2024-02-29 12:00:00', '<test>'],
    [58, 'změna', 10, '2024-02-29 12:00:00', null],
    [59, 'změna', null, '2024-02-29 12:00:00', '0'],
    [60, 'cron', null, '2024-02-29 12:00:00', str_repeat('ž', 170) . '; Přepočet návštěvnosti probíhá. Počet zbývajících dní: 37. <test>'],
    [61, 'cron', null, '2024-02-29 12:00:00', str_repeat('ř', 205) . ' konec běhu'],
    [62, 'cron', null, '2024-02-29 12:00:00', 'Krátký záznam.'],
] as $row) {
    $insert->execute($row);
}

$cronLog = inspect(request(['action' => 'cron']));
check($cronLog->evaluate('count(//tbody//details/summary)') === 2.0
    && $cronLog->evaluate('boolean(//details[summary[contains(., "záznam č. 60")]]/p[starts-with(., "Přepočet") and contains(., "37. <test>")])')
    && $cronLog->evaluate('boolean(//details[summary[contains(., "záznam č. 61")]]/p[contains(., "konec běhu")])')
    && !$cronLog->evaluate('boolean(//test)')
    && substr_count($cronLog->evaluate('string(//tbody)'), 'Přepočet') === 1,
    'Rozbalení dlouhého záznamu cronu beze ztráty nebo opakování textu.');
$privateLog = inspect(request(['action' => 'cron'], null, 'collaborator'));
check(!$privateLog->evaluate('boolean(//tbody//details | //tbody//td[contains(., "Přepočet")])'),
    'Omezená role nesmí získat ani skryté podrobnosti cronu.');

$filters = ['action' => '_!%&', 'user' => '7', 'date' => '2024-02-29'];
$html = request(['user' => '007'] + $filters);
$dom = inspect($html);
check($dom->evaluate('count(//form[@method="get" and @aria-labelledby]//label[@for])') === 3.0
    && $dom->evaluate('string(//option[@selected]/@value)') === '7'
    && $dom->evaluate('string(//option[@value="8"])') === 'Žaneta <test> (ID 8)'
    && !$dom->evaluate('boolean(//test)'), 'Popisky, normalizace ID a rozlišení jmen');
check($dom->evaluate('boolean(//*[@role="region" and @tabindex="0" and @aria-labelledby]/table/caption)')
    && $dom->evaluate('count(//th[@scope="col"])') === 4.0 && $dom->evaluate('count(//tbody/tr/*[1][self::th and @scope="row"])') === 50.0
    && str_contains($dom->evaluate('string(//tbody/tr[1]/th)'), 'záznam 51')
    && str_contains($html, 'Záznamy 1 až 50 z 51.') && str_contains($html, '(zkráceno)') && !str_contains($html, 'konec'),
    'Rozsah, řazení, tabulka nebo zkrácení detailu');
$next = $dom->evaluate('string(//nav[@aria-labelledby]//a[@rel="next"]/@href)');
check(str_ends_with($next, '#audit-log-results') && queryFrom($next) === $filters + ['strana' => '2']
    && $dom->evaluate('count(//nav//*[@aria-current="page"])') === 1.0, 'Filtry a cíl stránkování');
$second = inspect(request(queryFrom($next)));
check($second->evaluate('count(//tbody/tr)') === 1.0
    && $second->evaluate('string(//time/@datetime)') === '2024-02-29T00:00:00'
    && $second->evaluate('boolean(//a[@rel="prev"])') && !$second->evaluate('boolean(//a[@rel="next"])'),
    'Poslední stránka a půlnoc');
$reviewQuery = queryFrom($second->evaluate('string(//a[contains(@href,"export=csv")]/@href)'));
check($reviewQuery === $filters + ['strana' => '2', 'export' => 'csv'], 'Rozsah odkazu na CSV');
check(str_contains(request($filters + ['strana' => '999']), 'Záznam 51 z 51.'), 'Omezení čísla stránky');
check(adminAuditLogActor(12, '0') === '0 (ID 12)', 'Číselná přezdívka');
$missing = inspect(request(['user' => '999']));
check($missing->evaluate('string(//option[@selected]/@value)') === '999'
    && !$missing->evaluate('boolean(//table)') && $missing->evaluate('boolean(//*[@role="status"])'), 'ID bez záznamů');
$others = inspect(request(['action' => 'změna']));
check($others->evaluate('string(//option[@value="9"])') === 'Žák (ID 9)'
    && $others->evaluate('string(//option[@value="10"])') === 'Uživatel (ID 10)'
    && str_contains($others->evaluate('string(//tbody)'), 'Bez přiřazeného uživatele')
    && str_contains($others->evaluate('string(//tbody)'), 'Bez podrobností')
    && !$others->evaluate('boolean(//test)'), 'Chybějící uživatel, detail nebo escapování');

foreach ([
    ['action' => ['x']], ['action' => "x\0"], ['action' => "\xff"], ['action' => str_repeat('ž', 101)],
    ['user' => ['7']], ['user' => '0'], ['user' => '7z'], ['user' => '2147483648'], ['user' => '-7'],
    ['date' => ['2024-02-29']], ['date' => '2023-02-29'], ['date' => '2024-04-31'], ['date' => '0000-00-00'],
    ['strana' => ['1']], ['strana' => '2e3'],
] as $bad) {
    $field = array_key_first($bad);
    $invalid = inspect(request($bad + $reviewQuery, [CONFIRM => '1']));
    check($invalid->evaluate('boolean(//*[@role="alert"])')
        && !$invalid->evaluate('boolean(//table | //form[@method="post"] | //a[contains(@href,"export=csv")])'),
        'Chybný filtr nesmí uvolnit data: ' . $field);
    if ($field !== 'strana') {
        check($invalid->evaluate('boolean(//*[@id="' . $field . '" and @aria-invalid="true" and @aria-describedby])')
            && $invalid->evaluate('boolean(//*[@role="alert"]/a[@href="#' . $field . '"])'), 'Chybí popis chyby: ' . $field);
    }
}
$badExport = inspect(request(['export' => ['csv']]));
check($badExport->evaluate('boolean(//*[@role="alert"])') && !$badExport->evaluate('boolean(//table)'), 'Neplatný formát exportu');
$badDate = inspect(request(['date' => '2024-02-30'] + $filters));
check($badDate->evaluate('string(//input[@name="action"]/@value)') === $filters['action']
    && $badDate->evaluate('string(//option[@selected]/@value)') === '7', 'Zachovat platné filtry při opravě');

check(request($reviewQuery, null, 'admin', 'HEAD') === '' && !response()->attachment && !response()->audit, 'HEAD není stažení');
$review = inspect(request($reviewQuery));
check(str_contains($review->evaluate('string(//fieldset)'), 'na všech stránkách: 51')
    && queryFrom($review->evaluate('string(//form/@action)')) === $reviewQuery
    && queryFrom($review->evaluate('string(//a/@href)')) === queryFrom($next)
    && !$review->evaluate('boolean(//table)'), 'Rozsah všech stránek a návrat z kontroly');
foreach ([[], [CONFIRM => ['1']], [CONFIRM => '0']] as $post) {
    $retry = inspect(request($reviewQuery, $post));
    check($retry->evaluate('boolean(//input[@type="checkbox" and @required and @aria-invalid="true" and @aria-describedby])')
        && $retry->evaluate('boolean(//*[@role="alert"]/a)') && !str_contains($retry->evaluate('string(.)'), 'konec'),
        'Chyba potvrzení bez odhalení záznamů');
}
foreach ([
    [$reviewQuery, [CONFIRM => '1', 'csrf_token' => 'jiný'], 'admin', 'Neplatný token'],
    [[], [CONFIRM => '1'], 'admin', 'Nepovolená metoda'],
    [[], null, 'public', 'Odepřeno: settings_manage'],
] as [$get, $post, $role, $reason]) {
    try {
        request($get, $post, $role);
        throw new RuntimeException('Požadavek měl být odmítnut');
    } catch (RuntimeException $exception) {
        check($exception->getMessage() === $reason && !response()->audit && !response()->attachment, 'Ochrana: ' . $reason);
    }
}

$csv = request($reviewQuery, [CONFIRM => '1']);
$audit = response()->audit;
check(str_starts_with($csv, "\xEF\xBB\xBF") && response()->attachment === 'text/csv; charset=UTF-8'
    && count($audit) === 1 && $audit[0][0] === 'audit_log_export_csv' && str_ends_with($audit[0][1], ';count=51'),
    'Potvrzený export a auditní stopa');
$lines = explode("\n", rtrim($csv, "\n"));
check(count($lines) === 52 && str_getcsv($lines[1], ';', '"', '') === ['51', '2024-02-29 23:59:59', 'Žaneta <test>', '7', $action, "'" . $detail]
    && str_starts_with($lines[51], '1;'), 'CSV musí zahrnout všechny shody, nezkrácené údaje a ochranu proti vzorcům');
foreach ([request($filters, null, 'collaborator'), request($reviewQuery, null, 'collaborator')] as $limitedHtml) {
    check(!str_contains($limitedHtml, 'Žaneta') && !str_contains($limitedHtml, '=1+2') && str_contains($limitedHtml, 'skryté'),
        'Omezená role: filtr, výpis a kontrola');
}
$limitedCsv = request($reviewQuery, [CONFIRM => '1'], 'collaborator');
check(!str_contains($limitedCsv, 'Žaneta') && !str_contains($limitedCsv, '=1+2')
    && str_getcsv(explode("\n", $limitedCsv)[1], ';', '"', '') === ['51', '2024-02-29 23:59:59', 'Uživatel', '7', $action, ''],
    'Omezená role: CSV');

echo "Audit log: filtry, stránkování, přístupnost, oprávnění a CSV v pořádku.\n";
