<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const BASE_URL = '/kora';
require_once dirname(__DIR__) . '/lib/definitions.php';
require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/stats.php';
require_once dirname(__DIR__) . '/lib/comments.php';

function statisticsCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

set_error_handler(static function (int $level, string $message): void {
    throw new RuntimeException($message);
});

final class StatisticsFixture extends PDO
{
    public array $insert = [];
    public bool $failHistory = false;

    public function __construct() {}

    public function prepare(string $query, array $options = []): PDOStatement
    {
        return new StatisticsStatement($this, $query);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement
    {
        $stmt = $this->prepare($query);
        $stmt->execute();
        return $stmt;
    }

    public function exec(string $statement): int
    {
        return 0;
    }
}

final class StatisticsStatement extends PDOStatement
{
    private array $rows = [];

    public function __construct(private StatisticsFixture $fixture, private string $sql) {}

    public function execute(?array $params = null): bool
    {
        $today = date('Y-m-d');
        $page = ['page_type' => 'page', 'page_ref_id' => 17, 'module_key' => 'pages'];
        if (str_contains($this->sql, 'MIN(stat_date) AS first_pending')) {
            $this->rows = [['first_pending' => null, 'remaining' => 0]];
        } elseif (str_contains($this->sql, 'GROUP BY m ORDER BY m')) {
            statisticsCheck(str_contains($this->sql, "DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH)"),
                'Souhrn musí začít prvním dnem šestého měsíce včetně dnešního.');
            statisticsCheck(str_contains($this->sql, 'booking_date <= CURDATE()')
                || str_contains($this->sql, 'created_at < CURDATE() + INTERVAL 1 DAY'), 'Graf nesmí zahrnout budoucí dny.');
            $this->rows = [['m' => '2024-02', 'cnt' => 3]];
        } elseif (str_contains($this->sql, 'INSERT INTO cms_page_views')) {
            $this->fixture->insert = $params;
        } elseif (str_contains($this->sql, 'SUM(unique_visitors) AS unique_visitors')) {
            if ($this->fixture->failHistory) {
                throw new PDOException('historie');
            }
            statisticsCheck($params[2] === $today && str_contains($this->sql, 'stat_date < ?'), 'Dnešek musí být mimo agregaci.');
            $this->rows = [
                $page + ['normalized_path' => '/stara', 'views' => 3, 'unique_visitors' => 2],
                $page + ['normalized_path' => '/page.php', 'views' => 2, 'unique_visitors' => 1],
                ['page_ref_id' => 18, 'normalized_path' => '/tajna-cesta', 'title_snapshot' => 'tajny-titulek', 'views' => 1] + $page,
                ['page_type' => 'news', 'module_key' => 'news', 'views' => 99] + $page,
            ];
        } elseif (str_contains($this->sql, 'FROM cms_page_views') && str_contains($this->sql, 'ORDER BY created_at, id')) {
            $visit = $page + ['stat_date' => $today, 'ip_hash' => 'interni-hash'];
            $this->rows = [
                $visit + ['page_url' => '/nova?token=tajny'],
                $visit + ['page_url' => '/dalsi#soukrome'],
            ];
        } elseif (str_contains($this->sql, 'SELECT p.id, p.title, p.slug')) {
            statisticsCheck(str_contains($this->sql, 'p.deleted_at IS NOT NULL')
                && str_contains($this->sql, 'p.unpublish_at <= NOW()'), 'Chybí podmínka viditelnosti.');
            $this->rows = $params[0] === 17 ? [['id' => 17, 'title' => 'Název & text', 'slug' => 'nova', 'blog_id' => null]] : [];
        } elseif (str_contains($this->sql, 'COUNT(*) AS views, COUNT(DISTINCT ip_hash) AS uv')) {
            $this->rows = [['views' => 2, 'uv' => 1]];
        } elseif (str_contains($this->sql, 'SUM(v.views)')) {
            statisticsCheck(str_contains($this->sql, 'FROM cms_stats_content_daily')
                && str_contains($this->sql, 'UNION ALL') && $params === array_merge(array_slice($params, 0, 2), array_slice($params, 0, 2)),
                'Statické stránky musí zahrnout starší dny i dnešek ve stejném filtru.');
        }
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return array_shift($this->rows) ?? false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function fetchColumn(int $column = 0): mixed { return 1; }
}

function db_connect(): StatisticsFixture { return $GLOBALS['fixture']; }
function getSetting(string $key, string $default = ''): string { return $key === 'visitor_tracking_enabled' ? '1' : $default; }
function isModuleEnabled(string $module): bool
{
    return in_array($module, ['statistics', 'reservations', 'blog', 'newsletter', 'contact'], true);
}
function h(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function requireHttpMethods(array $methods): string { return 'GET'; }
function adminHeader(string $title): void {}
function adminFooter(): void {}

$fixture = new StatisticsFixture();
statisticsCheck(str_contains(statsCleanupMessage(null), 'selhal')
    && !str_contains(statsCleanupMessage(null), 'Pokračování'), 'Výpadek není pokračující dávka.');
statisticsCheck(str_contains(statsCleanupMessage(['processed' => 0, 'remaining' => 9]), 'nepostoupil'),
    'Nulový postup není úspěch.');
$modules = statsContentModuleOptions();
$fixed = new DateTimeImmutable('2024-03-01');
$default = statsReportFilters([], $modules, $fixed);
statisticsCheck($default['from'] === '2024-02-01' && $default['to'] === '2024-03-01', 'Výchozích 30 dní včetně dneška.');
statisticsCheck(statsPreviousDateRange('2024-03-01', '2024-03-01') === ['2024-02-29', '2024-02-29'], 'Předchozí přestupný den.');
foreach ([
    ['from', '2023-02-29'], ['from', []], ['to', '2024-03-02'], ['to', '2024-01-31'],
    ['module', 'news'], ['module', []], ['module', ''], ['from', '1000-01-01'],
] as [$key, $input]) {
    statisticsCheck(statsReportFilters([$key => $input], $modules, $fixed)['errors'] !== [], 'Chybné pole: ' . $key);
}

$_SERVER['HTTP_USER_AGENT'] = 'Zkušební prohlížeč';
$_SERVER['REQUEST_URI'] = '/kora/page.php?token=tajny#soukrome';
$_SERVER['HTTP_REFERER'] = 'https://zdroj.example:8443/cesta?token=tajny#soukrome';
foreach (['HEAD', 'POST', 'OPTIONS'] as $method) {
    $_SERVER['REQUEST_METHOD'] = $method;
    trackPageView('page', 17);
    statisticsCheck($fixture->insert === [], 'Metoda ' . $method . ' není návštěva stránky.');
}
$_SERVER['REQUEST_METHOD'] = 'GET';
trackPageView('page', 17);
statisticsCheck($fixture->insert[0] === '/kora/page.php' && $fixture->insert[5] === 'https://zdroj.example:8443/cesta', 'Únik parametrů adres při záznamu.');
statisticsCheck(statsReferrerDisplayLabel($fixture->insert[5]) === 'zdroj.example:8443/cesta', 'Rozlišení portů.');
statisticsCheck(statsNormalizeReferrer('https://chybný host.example/cesta') === '', 'Neplatný host.');

$range = ['from' => date('Y-m-d', strtotime('-1 day')), 'to' => date('Y-m-d'), 'module' => 'pages'];
$rows = statsLoadContentTrendRows($fixture, $range['from'], $range['to'], 'pages');
statisticsCheck(count($rows) === 2 && $rows[0]['views'] === 7 && $rows[0]['unique_visitors'] === 4, 'Sloučení adres, denních návštěvníků a omezení modulu.');
statisticsCheck($rows[0]['path'] === '/kora/page.php?slug=nova' && $rows[1]['path'] === ''
    && !str_contains($rows[1]['title'], 'tajn'), 'Původní cesty a titulky nesmí nahradit veřejná data.');
$fixture->failHistory = true;
try {
    statsLoadContentTrendRows($fixture, $range['from'], $range['to']);
    throw new RuntimeException('Výpadek historie nesmí vrátit jen dnešní čísla.');
} catch (PDOException $expected) {
    $fixture->failHistory = false;
}

// Pouze místní vykreslovací kód, bez layoutu, relace a databázového bootstrapu.
$layout = (string)file_get_contents(dirname(__DIR__) . '/admin/layout.php');
$fieldsStart = strpos($layout, 'function adminFieldHasError(');
$fieldsEnd = strpos($layout, 'function adminRenderTrashForm(');
statisticsCheck($fieldsStart !== false && $fieldsEnd > $fieldsStart, 'Pomocné funkce polí.');
eval(substr($layout, $fieldsStart, $fieldsEnd - $fieldsStart));
$source = (string)file_get_contents(dirname(__DIR__) . '/admin/statistics.php');
$helpers = strpos($source, 'function statisticsLogSectionError(');
$start = strpos($source, '$isContentCsvExport =');
$beforeDb = strpos($source, '$pdo = db_connect();');
statisticsCheck($helpers !== false && $start > $helpers && $beforeDb > $start, 'Začátek zpracování filtrů.');
eval(substr($source, $helpers, $start - $helpers));

function statisticsRender(string $code, array $query, ?array $batch = null): DOMXPath
{
    $_GET = $query;
    ob_start();
    eval($code);
    $html = (string)ob_get_clean();
    statisticsCheck(!preg_match('/tajny|tajna-cesta|interni-hash|soukrome/', $html), 'Únik do HTML.');
    $dom = new DOMDocument();
    $dom->loadHTML('<meta charset="utf-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($dom);
    foreach ($xpath->query('//@aria-labelledby | //@aria-describedby | //label/@for') as $attribute) {
        foreach (explode(' ', $attribute->nodeValue) as $id) {
            statisticsCheck($xpath->query('//*[@id="' . $id . '"]')->length === 1, 'Neplatná vazba: ' . $id);
        }
    }
    return $xpath;
}

$invalid = statisticsRender(substr($source, $start, $beforeDb - $start), ['export' => 'content_csv', 'from' => [], 'module' => 'news']);
statisticsCheck($invalid->query('//*[@aria-invalid="true"]')->length === 2
    && $invalid->query('//*[@role="alert"]//a')->length === 2
    && $invalid->query('//form[@method="post"]')->length === 0, 'Oprava filtru před exportem.');
// Nahrazujeme jen výsledek dávky. Výpis i export musí samy zadržet neúplná čísla.
$screen = substr($source, $start);
$withBatch = str_replace('statsCleanupReport()', '$batch', $screen, $replacements);
statisticsCheck($replacements === 1, 'Statistiky musí zpracovat jedinou dávku na požadavek.');
$fixture->failHistory = true;
foreach ([$range, $range + ['export' => 'content_csv']] as $query) {
    foreach ([
        [['processed' => 7, 'remaining' => 2], 'status', 'Počet zbývajících dní: 2.'],
        [['processed' => 0, 'remaining' => 2], 'alert', 'nepostoupil'],
        [null, 'alert', 'selhal'],
    ] as [$batch, $role, $message]) {
        $notice = statisticsRender($withBatch, $query, $batch);
        statisticsCheck($notice->query('//p[@role="' . $role . '" and contains(., "' . $message . '") and contains(., "CSV")]')->length === 1
            && $notice->query('//table[@aria-labelledby="sec-content-top"] | //a[contains(@href, "export=content_csv")] | //form[@method="post"]')->length === 0,
            'Rozpracovaná nebo chybná dávka nesmí nabídnout částečný přehled ani export: ' . $message);
        if (isset($query['export'])) {
            $back = $notice->evaluate('string(//a[normalize-space(.)="Zpět na statistiky"]/@href)');
            statisticsCheck($back === 'statistics.php?' . http_build_query($range), 'Návrat z nedostupného CSV ztratil filtr.');
        }
    }
}
$fixture->failHistory = false;
$report = statisticsRender($screen, $range);
statisticsCheck($report->query('//figure[.//ol[@aria-hidden="true"]]//table[caption]//th[@scope="row" and contains(., "únor 2024")]')->length === 4,
    'Každý měsíční graf potřebuje jedinou čitelnou tabulku se záhlavím řádku.');
statisticsCheck($report->query('//table[@aria-labelledby="sec-content-top"]//th[@scope="row"]')->length === 2
    && $report->query('//table[@aria-labelledby="sec-content-top"]//a')->length === 1, 'Řádková záhlaví bez odkazu u nedostupné položky.');
statisticsCheck($report->query('//table[@aria-labelledby="sec-content-top"]//td[contains(., "Nárůst o 2")]')->length === 1,
    'Srovnání stejné položky při změně adresy.');
statisticsCheck($report->query('//table[caption[contains(., "Denní návštěvnost")]]//th[@scope="row"]')->length === 2
    && $report->query('//a[contains(@href, "module=pages&export=content_csv")]')->length === 1, 'Denní tabulka a filtr exportu.');
echo "OK: statistiky, filtry, ochrana údajů, trendy a přístupnost HTML.\n";
