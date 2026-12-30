<?php
require_once __DIR__ . '/layout.php';
requireLogin(BASE_URL . '/admin/login.php');
requireModuleEnabled('statistics');

function statisticsLogSectionError(string $section, \Throwable $e): void
{
    koraLog('warning', 'admin statistics section query failed', [
        'section' => $section,
        'exception' => $e,
    ]);
}

/** @param array{title:string,path:string} $row */
function statisticsContentLink(array $row): void
{
    if ($row['path'] === '') {
        echo h($row['title']);
        return;
    }

    echo '<a href="' . h($row['path']) . '" target="_blank" rel="noopener noreferrer">'
        . h($row['title']) . newWindowLinkSrOnlySuffix() . '</a>';
}

function statisticsContentNotice(bool $inProgress, string $message): void
{
    echo $inProgress ? '<p role="status">' : '<p class="error" role="alert">';
    echo h($message) . '</p>';
}

$isContentCsvExport = ($_GET['export'] ?? null) === 'content_csv';
$requestMethod = requireHttpMethods($isContentCsvExport ? ['GET', 'HEAD', 'POST'] : ['GET', 'HEAD']);
if ($requestMethod === 'POST') {
    verifyCsrf();
}

$today = new DateTimeImmutable('today');
$contentModuleOptions = statsContentModuleOptions();
$filters = statsReportFilters($_GET, $contentModuleOptions, $today);
$dateFrom = $filters['from'];
$dateTo = $filters['to'];
$contentModuleFilter = $filters['module'];
$filterErrors = $filters['errors'];
$invalidFields = array_keys($filterErrors);

if (!$isContentCsvExport || $filterErrors !== []) {
    adminHeader('Statistiky');
    ?>
<form method="get" action="statistics.php" class="admin-filter-form" aria-labelledby="statistics-filter-heading">
  <fieldset class="admin-filter-fieldset admin-form-grid admin-form-grid--end">
    <legend id="statistics-filter-heading">Období pro statistiky a modul obsahu</legend>
    <?php if ($filterErrors !== []): ?>
      <p class="error" role="alert" aria-atomic="true">Statistiky nelze zobrazit ani exportovat. Opravte filtr:
        <?php foreach ($invalidFields as $field): ?>
          <a href="#<?= h($field) ?>"><?= h(['from' => 'Od', 'to' => 'Do', 'module' => 'Modul obsahu'][$field]) ?></a>
        <?php endforeach; ?>
      </p>
    <?php endif; ?>
    <p id="statistics-date-help" class="field-help">Obě data se započítávají. Nejvýše <?= STATS_REPORT_MAX_DAYS ?> dní do dneška.
      Období platí pro denní návštěvnost, odkazující stránky, výkon obsahu, jeho CSV a nejčtenější statické stránky.</p>
    <?php foreach (['from' => 'Od', 'to' => 'Do'] as $field => $label): ?>
      <div class="admin-form-grid__cell">
        <label for="<?= h($field) ?>" class="admin-compact-label"><?= h($label) ?></label>
        <input type="date" id="<?= h($field) ?>" name="<?= h($field) ?>" value="<?= h($filters[$field]) ?>"
               min="1000-01-01" max="<?= h($today->format('Y-m-d')) ?>" required class="admin-input-auto"<?= adminFieldAttributes($field, $invalidFields, [], ['statistics-date-help']) ?>>
        <?php adminRenderFieldError($field, $invalidFields, [], $filterErrors[$field] ?? ''); ?>
      </div>
    <?php endforeach; ?>
    <div class="admin-form-grid__cell">
      <label for="module" class="admin-compact-label">Modul obsahu</label>
      <select id="module" name="module" required class="admin-input-auto"<?= adminFieldAttributes('module', $invalidFields, [], ['statistics-module-help']) ?>>
        <?php if (isset($filterErrors['module'])): ?>
          <option value="" selected>Vyberte modul</option>
        <?php endif; ?>
        <option value="all">Všechny moduly</option>
        <?php foreach ($contentModuleOptions as $moduleKey => $moduleLabel): ?>
          <option value="<?= h($moduleKey) ?>"<?= $contentModuleFilter === $moduleKey ? ' selected' : '' ?>><?= h($moduleLabel) ?></option>
        <?php endforeach; ?>
      </select>
      <small id="statistics-module-help" class="field-help">Modul omezuje jen Výkon obsahu a jeho CSV.</small>
      <?php adminRenderFieldError('module', $invalidFields, [], $filterErrors['module'] ?? ''); ?>
    </div>
    <button type="submit" class="btn">Zobrazit</button>
    <a href="statistics.php">Obnovit posledních 30 dní a všechny moduly</a>
  </fieldset>
</form>
    <?php
    if ($filterErrors !== []) {
        adminFooter();
        return;
    }
}

$pdo = db_connect();
$statisticsBatch = statsCleanupReport();
$statisticsReady = ($statisticsBatch['remaining'] ?? null) === 0;
$statisticsInProgress = !$statisticsReady && ($statisticsBatch['processed'] ?? 0) > 0;

$fmt = fn (int $n) => number_format($n, 0, ',', "\u{00a0}");

// ── Dlouhodobé obsahové trendy ─────────────────────────────────────────────
$contentFailed = !$statisticsReady;
$contentFailureMessage = $statisticsReady
    ? 'Výkon obsahu se nepodařilo načíst. CSV nelze stáhnout. Zkuste to později.'
    : statsCleanupMessage($statisticsBatch) . ' Výkon obsahu a CSV budou dostupné po dokončení přepočtu.';
$contentTrendRows = [];
$contentPreviousRows = [];
$contentRowsWithTrend = [];
$contentTopRows = [];
$contentGrowthRows = [];
$contentModuleSummary = [];
$previousFrom = $dateFrom;
$previousTo = $dateTo;
try {
    [$previousFrom, $previousTo] = statsPreviousDateRange($dateFrom, $dateTo);
    if ($statisticsReady) {
        $contentTrendRows = statsLoadContentTrendRows($pdo, $dateFrom, $dateTo, $contentModuleFilter);
        $contentPreviousRows = statsLoadContentTrendRows($pdo, $previousFrom, $previousTo, $contentModuleFilter);
    }

    $previousByKey = [];
    foreach ($contentPreviousRows as $previousRow) {
        $previousByKey[(string)$previousRow['key']] = (int)$previousRow['views'];
    }

    foreach ($contentTrendRows as $trendRow) {
        $trendRow['previous_views'] = $previousByKey[(string)$trendRow['key']] ?? 0;
        $trendRow['delta_views'] = (int)$trendRow['views'] - (int)$trendRow['previous_views'];
        $contentRowsWithTrend[] = $trendRow;

        if (!isset($contentModuleSummary[$trendRow['module_key']])) {
            $contentModuleSummary[$trendRow['module_key']] = [
                'module_label' => (string)$trendRow['module_label'],
                'views' => 0,
                'unique_visitors' => 0,
                'items' => 0,
            ];
        }
        $contentModuleSummary[$trendRow['module_key']]['views'] += (int)$trendRow['views'];
        $contentModuleSummary[$trendRow['module_key']]['unique_visitors'] += (int)$trendRow['unique_visitors'];
        $contentModuleSummary[$trendRow['module_key']]['items']++;

        if ((int)$trendRow['delta_views'] > 0) {
            $contentGrowthRows[] = $trendRow;
        }
    }

    $contentTopRows = $contentRowsWithTrend;
    uasort(
        $contentModuleSummary,
        static fn (array $a, array $b): int => $b['views'] <=> $a['views'] ?: strcmp($a['module_label'], $b['module_label'])
    );
    usort(
        $contentGrowthRows,
        static fn (array $a, array $b): int => $b['delta_views'] <=> $a['delta_views'] ?: $b['views'] <=> $a['views']
    );

    $contentTopRows = array_slice($contentTopRows, 0, 20);
    $contentGrowthRows = array_slice($contentGrowthRows, 0, 20);
} catch (\PDOException $e) {
    $contentFailed = true;
    statisticsLogSectionError('content_trends', $e);
}

$contentStatisticsParams = [
    'from' => $dateFrom,
    'to' => $dateTo,
    'module' => $contentModuleFilter,
];
$contentExportUrl = 'statistics.php?' . http_build_query(array_merge($contentStatisticsParams, [
    'export' => 'content_csv',
]));
$contentReturnUrl = 'statistics.php?' . http_build_query($contentStatisticsParams);

$renderStatisticsContentCsvExportForm = static function (bool $confirmExportError = false) use (
    $contentExportUrl,
    $contentReturnUrl,
    $contentModuleFilter,
    $contentModuleOptions,
    $contentRowsWithTrend,
    $dateFrom,
    $dateTo,
    $previousFrom,
    $previousTo
): void {
    $exportErrorFields = $confirmExportError ? ['confirm_statistics_content_csv_export'] : [];
    $exportConfirmErrorMessage = 'CSV export statistik obsahu nejde stáhnout bez potvrzení kontroly interních metrik návštěvnosti. U pole Potvrzení stažení je konkrétní nápověda.';
    $moduleSummary = $contentModuleFilter !== 'all'
        ? 'Export je omezený na modul ' . ($contentModuleOptions[$contentModuleFilter] ?? $contentModuleFilter) . '.'
        : 'Export zahrne všechny podporované obsahové moduly.';

    adminHeader('Export statistik obsahu');
    ?>
    <p class="admin-description">
      Připraví CSV export agregovaných statistik obsahu za období <strong><?= h($dateFrom) ?></strong> – <strong><?= h($dateTo) ?></strong>.
    </p>

    <?php if ($confirmExportError): ?>
      <p id="statistics-content-csv-export-form-error" class="error" role="alert" aria-atomic="true"><?= h($exportConfirmErrorMessage) ?></p>
    <?php endif; ?>

    <form method="post" action="<?= h($contentExportUrl) ?>" novalidate<?= $confirmExportError ? ' aria-describedby="statistics-content-csv-export-form-error"' : '' ?>>
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <fieldset class="admin-fieldset-card">
        <legend>Export statistik obsahu</legend>
        <p id="statistics-content-csv-export-review-help" class="field-help field-help--flush">
          CSV export obsahuje interní výkon obsahu, veřejné URL, počty zobrazení, součty denních návštěvníků a srovnání s předchozím obdobím <?= h($previousFrom) ?> – <?= h($previousTo) ?>.
          Sloupec „Unikátní návštěvníci“ sčítá denní hodnoty, nikoli různé osoby za celé období. U starších dat se mohou sčítat i různé adresy téže položky.
          U nedostupného obsahu se původní název ani URL neuvádějí.
          Neobsahuje IP hashe, user-agenty ani raw referrery, přesto může prozrazovat redakční a provozní priority webu.
          Export zahrne <?= count($contentRowsWithTrend) ?> řádků. <?= h($moduleSummary) ?> Soubor ukládejte jen do oprávněného a bezpečného úložiště.
        </p>
        <label for="confirm_statistics_content_csv_export" class="admin-checkbox-label">
          <input type="checkbox" id="confirm_statistics_content_csv_export" name="confirm_statistics_content_csv_export" value="1" autocomplete="off" required aria-required="true"<?= adminFieldAttributes('confirm_statistics_content_csv_export', $exportErrorFields, [], ['statistics-content-csv-export-review-help'], 'confirm-statistics-content-csv-export-error') ?>>
          Potvrzuji, že jsem zkontroloval(a) rozsah statistik obsahu a mám oprávnění CSV stáhnout.
        </label>
        <?php adminRenderFieldError('confirm_statistics_content_csv_export', $exportErrorFields, [], 'Před stažením CSV exportu potvrďte, že rozumíte interní povaze metrik návštěvnosti a máte oprávnění soubor stáhnout.', 'confirm-statistics-content-csv-export-error'); ?>
        <div class="admin-field-row">
          <button type="submit" class="btn" data-confirm="Stáhnout CSV export statistik obsahu? Soubor obsahuje interní metriky návštěvnosti a výkonu obsahu.">Stáhnout CSV export</button>
        </div>
      </fieldset>
    </form>

    <p><a href="<?= h($contentReturnUrl) ?>"><span aria-hidden="true">←</span> Zpět na statistiky</a></p>
    <?php
    adminFooter();
};

if ($isContentCsvExport) {
    if ($contentFailed) {
        adminHeader('Export statistik obsahu');
        ?>
        <?php statisticsContentNotice($statisticsInProgress, $contentFailureMessage); ?>
        <p><a href="<?= h($contentReturnUrl) ?>">Zpět na statistiky</a></p>
        <?php
        adminFooter();
        return;
    }
    if ($requestMethod === 'HEAD') {
        header('Content-Type: text/html; charset=UTF-8');
        sendAdminNoStoreHeaders();
        exit;
    }

    if ($requestMethod !== 'POST') {
        $renderStatisticsContentCsvExportForm();
        exit;
    }

    $confirmStatisticsContentCsvExport = isset($_POST['confirm_statistics_content_csv_export'])
        && $_POST['confirm_statistics_content_csv_export'] === '1';
    if (!$confirmStatisticsContentCsvExport) {
        $renderStatisticsContentCsvExportForm(true);
        exit;
    }

    sendAdminAttachmentHeaders(
        'text/csv; charset=UTF-8',
        'statistiky-obsahu-' . $dateFrom . '-' . $dateTo . '.csv'
    );
    logAction(
        'statistics_content_export_csv',
        'from=' . $dateFrom . ';to=' . $dateTo . ';module=' . $contentModuleFilter . ';count=' . count($contentRowsWithTrend)
    );

    $outputHandle = fopen('php://output', 'wb');
    if ($outputHandle !== false) {
        fwrite($outputHandle, "\xEF\xBB\xBF");
        writeAdminCsvRow($outputHandle, ['Modul', 'Obsah', 'Typ', 'URL', 'Zobrazení', 'Unikátní návštěvníci', 'Předchozí období', 'Změna'], ';');
        foreach ($contentRowsWithTrend as $trendRow) {
            writeAdminCsvRow($outputHandle, [
                (string)$trendRow['module_label'],
                (string)$trendRow['title'],
                (string)$trendRow['page_type'],
                (string)$trendRow['path'],
                (int)$trendRow['views'],
                (int)$trendRow['unique_visitors'],
                (int)$trendRow['previous_views'],
                (int)$trendRow['delta_views'],
            ], ';');
        }
        fclose($outputHandle);
    }
    exit;
}

// ── Návštěvnost ─────────────────────────────────────────────────────────────
$vs = null;
try {
    $vs = getVisitorStats(true);
} catch (\PDOException $e) {
    statisticsLogSectionError('visitor_summary', $e);
}

// Denní data pro graf
$dailyData = [];
$dailyFailed = false;
$maxViews  = 1;
try {
    // Kombinace: starší dny z agregátů, dnes z raw dat
    $stmtAgg = $pdo->prepare(
        "SELECT stat_date AS d, total_views AS views, unique_visitors AS uv
         FROM cms_stats_daily
         WHERE stat_date >= ? AND stat_date <= ? AND stat_date < CURDATE()
         ORDER BY stat_date"
    );
    $stmtAgg->execute([$dateFrom, $dateTo]);
    foreach ($stmtAgg->fetchAll() as $r) {
        $dailyData[$r['d']] = ['views' => (int)$r['views'], 'uv' => (int)$r['uv']];
    }

    // Dnešní den z raw dat (pokud v rozsahu)
    if ($dateTo === $today->format('Y-m-d')) {
        $live = $pdo->query(
            "SELECT COUNT(*) AS views, COUNT(DISTINCT ip_hash) AS uv FROM cms_page_views
             WHERE created_at >= CURDATE() AND created_at < CURDATE() + INTERVAL 1 DAY"
        )->fetch();
        $dailyData[$dateTo] = ['views' => (int)$live['views'], 'uv' => (int)$live['uv']];
    }
} catch (\PDOException $e) {
    $dailyFailed = true;
    statisticsLogSectionError('daily_visits', $e);
}

// Doplnit chybějící dny a spočítat maximum
$chartDays = [];
$totalViews = 0;
$totalUv    = 0;
$current = new DateTime($dateFrom);
$end     = new DateTime($dateTo);
while (!$dailyFailed && $current <= $end) {
    $d = $current->format('Y-m-d');
    $v = $dailyData[$d]['views'] ?? 0;
    $u = $dailyData[$d]['uv']    ?? 0;
    $chartDays[] = ['label' => $current->format('j. n. Y'), 'views' => $v, 'uv' => $u];
    $totalViews += $v;
    $totalUv    += $u;
    if ($v > $maxViews) {
        $maxViews = $v;
    }
    $current->modify('+1 day');
}
$avgPerDay = count($chartDays) > 0 ? round($totalViews / count($chartDays), 1) : 0;

$topReferrers = [];
$referrersFailed = false;
try {
    $referrerStmt = $pdo->prepare(
        "SELECT SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '?', 1), '#', 1) AS referrer, COUNT(*) AS visits
         FROM cms_page_views
         WHERE created_at >= ?
           AND created_at < DATE_ADD(?, INTERVAL 1 DAY)
           AND referrer <> ''
         GROUP BY 1
         ORDER BY visits DESC, 1
         LIMIT 200"
    );
    $referrerStmt->execute([$dateFrom, $dateTo]);
    /** @var array<string, array{url:string,label:string,visits:int}> $referrerTotals */
    $referrerTotals = [];
    foreach ($referrerStmt->fetchAll() as $referrerRow) {
        $referrerUrl = statsNormalizeReferrer((string)($referrerRow['referrer'] ?? ''));
        if ($referrerUrl === '') {
            continue;
        }

        if (!isset($referrerTotals[$referrerUrl])) {
            $referrerTotals[$referrerUrl] = [
                'url' => $referrerUrl,
                'label' => statsReferrerDisplayLabel($referrerUrl),
                'visits' => 0,
            ];
        }
        $referrerTotals[$referrerUrl]['visits'] += (int)($referrerRow['visits'] ?? 0);
    }
    uasort(
        $referrerTotals,
        static fn (array $a, array $b): int => $b['visits'] <=> $a['visits'] ?: strcmp($a['url'], $b['url'])
    );
    $topReferrers = array_slice(array_values($referrerTotals), 0, 20);
} catch (\PDOException $e) {
    $referrersFailed = true;
    statisticsLogSectionError('referrers', $e);
}

// ── Nejčtenější články ──────────────────────────────────────────────────────
$topArticles = [];
if (isModuleEnabled('blog')) {
    try {
        $topArticles = $pdo->query(
            "SELECT id, title, view_count FROM cms_articles a
             WHERE " . commentArticlePublicSql() . " AND view_count > 0
             ORDER BY view_count DESC, id LIMIT 20"
        )->fetchAll();
    } catch (\PDOException $e) {
        statisticsLogSectionError('top_articles', $e);
    }
}

// ── Nejčtenější statické stránky ────────────────────────────────────────────
$topPages = [];
try {
    $topPagesStmt = $pdo->prepare(
        "SELECT p.id,
                p.title,
                p.slug,
                p.blog_id,
                b.name AS blog_name,
                b.slug AS blog_slug,
                SUM(v.views) AS views
         FROM (
             SELECT page_ref_id, page_type, total_views AS views
             FROM cms_stats_content_daily
             WHERE page_type = 'page' AND stat_date BETWEEN ? AND ? AND stat_date < CURDATE()
             UNION ALL
             SELECT page_ref_id, page_type, COUNT(*) AS views
             FROM cms_page_views
             WHERE page_type = 'page' AND CURDATE() BETWEEN ? AND ?
               AND created_at >= CURDATE() AND created_at < CURDATE() + INTERVAL 1 DAY
             GROUP BY page_ref_id, page_type
         ) v
         INNER JOIN cms_pages p ON p.id = v.page_ref_id
         LEFT JOIN cms_blogs b ON b.id = p.blog_id
         WHERE v.page_type = 'page'
           AND (" . pagePublicationStateSql(isModuleEnabled('blog')) . ") = 'published'
         GROUP BY p.id, p.title, p.slug, p.blog_id, b.name, b.slug
         ORDER BY views DESC, p.title ASC, p.id
         LIMIT 20"
    );
    $topPagesStmt->execute([$dateFrom, $dateTo, $dateFrom, $dateTo]);
    $topPages = $topPagesStmt->fetchAll();
} catch (\PDOException $e) {
    statisticsLogSectionError('top_pages', $e);
}

// ── Skutečné interakce se zdroji ke stažení ────────────────────────────────
$topDownloads = [];
$totalDownloadCount = 0;
$totalExternalClickCount = 0;
$downloadInteractionItemsCount = 0;
if (isModuleEnabled('downloads')) {
    try {
        $downloadSummary = $pdo->query(
            "SELECT COALESCE(SUM(download_count), 0) AS total_downloads,
                    COALESCE(SUM(external_click_count), 0) AS total_external_clicks,
                    COALESCE(SUM(CASE WHEN download_count > 0 OR external_click_count > 0 THEN 1 ELSE 0 END), 0) AS interacted_items
             FROM cms_downloads
             WHERE deleted_at IS NULL
               AND status = 'published'
               AND is_published = 1
               AND (filename <> '' OR external_url <> '')"
        )->fetch();
        $totalDownloadCount = (int)($downloadSummary['total_downloads'] ?? 0);
        $totalExternalClickCount = (int)($downloadSummary['total_external_clicks'] ?? 0);
        $downloadInteractionItemsCount = (int)($downloadSummary['interacted_items'] ?? 0);

        $topDownloads = array_map(
            static fn (array $download): array => hydrateDownloadPresentation($download),
            $pdo->query(
                "SELECT id, title, slug, download_type, version_label, filename, external_url,
                        download_count, external_click_count, status, is_published
                 FROM cms_downloads
                 WHERE deleted_at IS NULL
                   AND status = 'published'
                   AND is_published = 1
                   AND (filename <> '' OR external_url <> '')
                   AND (download_count > 0 OR external_click_count > 0)
                 ORDER BY (download_count + external_click_count) DESC, title ASC
                 LIMIT 20"
            )->fetchAll()
        );
    } catch (\PDOException $e) {
        statisticsLogSectionError('top_downloads', $e);
    }
}


// ── Rezervace ───────────────────────────────────────────────────────────────
$resMonthly   = [];
$resStatus    = [];
$resTopRes    = [];
if (isModuleEnabled('reservations')) {
    try {
        $resMonthly = $pdo->query(
            "SELECT DATE_FORMAT(booking_date, '%Y-%m') AS m, COUNT(*) AS cnt
             FROM cms_res_bookings
             WHERE booking_date >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH)
               AND booking_date <= CURDATE()
             GROUP BY m ORDER BY m"
        )->fetchAll();
    } catch (\PDOException $e) {
        statisticsLogSectionError('reservations_monthly', $e);
    }

    try {
        require_once __DIR__ . '/../lib/reservation_booking_validation.php';
        $statusSql = reservationEffectiveStatusSql();
        $resStatus = $pdo->query(
            "SELECT effective_status AS status, COUNT(*) AS cnt
             FROM (SELECT {$statusSql} AS effective_status FROM cms_res_bookings b) bookings
             GROUP BY effective_status ORDER BY cnt DESC, effective_status"
        )->fetchAll();
    } catch (\PDOException $e) {
        statisticsLogSectionError('reservations_status', $e);
    }

    try {
        $resTopRes = $pdo->query(
            "SELECT r.name, COUNT(b.id) AS cnt
             FROM cms_res_bookings b
             JOIN cms_res_resources r ON r.id = b.resource_id
             GROUP BY b.resource_id, r.name ORDER BY cnt DESC, b.resource_id LIMIT 10"
        )->fetchAll();
    } catch (\PDOException $e) {
        statisticsLogSectionError('reservations_top_resources', $e);
    }
}

// ── Newsletter ──────────────────────────────────────────────────────────────
$nlConfirmed   = 0;
$nlUnconfirmed = 0;
$nlMonthly     = [];
if (isModuleEnabled('newsletter')) {
    try {
        $nlConfirmed   = (int)$pdo->query("SELECT COUNT(*) FROM cms_subscribers WHERE confirmed = 1")->fetchColumn();
        $nlUnconfirmed = (int)$pdo->query("SELECT COUNT(*) FROM cms_subscribers WHERE confirmed = 0")->fetchColumn();
        $nlMonthly     = $pdo->query(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS m, COUNT(*) AS cnt
             FROM cms_subscribers WHERE confirmed = 1
               AND created_at < CURDATE() + INTERVAL 1 DAY
               AND created_at >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH)
             GROUP BY m ORDER BY m"
        )->fetchAll();
    } catch (\PDOException $e) {
        statisticsLogSectionError('newsletter', $e);
    }
}

// ── Komentáře ───────────────────────────────────────────────────────────────
$commentStats    = [];
$commentApproved = 0;
$commentPending  = 0;
if (isModuleEnabled('blog')) {
    try {
        $commentApproved = (int)$pdo->query("SELECT COUNT(*) FROM cms_comments WHERE status = 'approved'")->fetchColumn();
        $commentPending  = (int)$pdo->query("SELECT COUNT(*) FROM cms_comments WHERE status = 'pending'")->fetchColumn();
        $commentStats    = $pdo->query(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS m, COUNT(*) AS cnt
             FROM cms_comments
             WHERE status IN ('approved', 'pending')
               AND created_at < CURDATE() + INTERVAL 1 DAY
               AND created_at >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH)
             GROUP BY m ORDER BY m"
        )->fetchAll();
    } catch (\PDOException $e) {
        statisticsLogSectionError('comments', $e);
    }
}

// ── Kontakt ─────────────────────────────────────────────────────────────────
$contactStats = [];
if (isModuleEnabled('contact')) {
    try {
        $contactStats = $pdo->query(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS m, COUNT(*) AS cnt
             FROM cms_contact
             WHERE created_at < CURDATE() + INTERVAL 1 DAY
               AND created_at >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH)
             GROUP BY m ORDER BY m"
        )->fetchAll();
    } catch (\PDOException $e) {
        statisticsLogSectionError('contact', $e);
    }
}

// ── Česky pojmenované měsíce ────────────────────────────────────────────────
$czMonths = [
    '01' => 'leden', '02' => 'únor', '03' => 'březen', '04' => 'duben',
    '05' => 'květen', '06' => 'červen', '07' => 'červenec', '08' => 'srpen',
    '09' => 'září', '10' => 'říjen', '11' => 'listopad', '12' => 'prosinec',
];
$fmtMonth = function (string $ym) use ($czMonths): string {
    $parts = explode('-', $ym);
    return ($czMonths[$parts[1]] ?? $parts[1]) . ' ' . $parts[0];
};

// ── Stavové popisy rezervací ────────────────────────────────────────────────
$statusLabels = [
    'pending'   => 'Čekající',
    'confirmed' => 'Potvrzené',
    'completed' => 'Dokončené',
    'cancelled' => 'Zrušené',
    'rejected'  => 'Zamítnuté',
    'no_show'   => 'Nedostavení se',
];

$contentTotalTrendViews = array_sum(array_map(static fn (array $row): int => (int)$row['views'], $contentModuleSummary));

$retentionDays = max(1, (int)getSetting('stats_retention_days', '90'));
?>
<p><a href="#sec-content-performance">Přejít na výkon obsahu a CSV</a></p>

<!-- ── 1. Návštěvnost ──────────────────────────────────────────────────────── -->
<section aria-labelledby="sec-visitors">
  <h2 id="sec-visitors">Návštěvnost</h2>
  <?php if (getSetting('visitor_tracking_enabled', '0') !== '1'): ?>
    <p role="status">Měření návštěvnosti je vypnuté. Přehledy obsahují jen dříve zaznamenaná data.</p>
  <?php endif; ?>
  <p class="field-help">Návštěvníky odhadujeme podle IP adresy v rámci dne, ne podle osob.
    Při návratu v jiný den se návštěvník započítá znovu. Den bez záznamů se počítá jako nula, i když bylo měření vypnuté.</p>

  <?php if ($vs === null): ?>
    <p class="error" role="status">Průběžná počítadla se nepodařilo načíst.</p>
  <?php else: ?>
  <p>Průběžná počítadla nezávisí na filtrech. Online znamená posledních 5 minut. Měsíc a Celkem sčítají denní návštěvníky.</p>
  <div class="admin-summary-grid admin-stack-sm" role="list" aria-labelledby="sec-visitors">
    <div class="admin-summary-card" role="listitem">
      <div class="admin-summary-card__heading">Online:</div>
      <div class="admin-summary-card__value"><?= $fmt($vs['online']) ?></div>
    </div>
    <div class="admin-summary-card" role="listitem">
      <div class="admin-summary-card__heading">Dnes:</div>
      <div class="admin-summary-card__value"><?= $fmt($vs['today']) ?></div>
    </div>
    <div class="admin-summary-card" role="listitem">
      <div class="admin-summary-card__heading">Měsíc:</div>
      <div class="admin-summary-card__value"><?= $fmt($vs['month']) ?></div>
    </div>
    <div class="admin-summary-card" role="listitem">
      <div class="admin-summary-card__heading">Celkem:</div>
      <div class="admin-summary-card__value"><?= $fmt($vs['total']) ?></div>
    </div>
  </div>

  <?php endif; ?>

  <?php if ($dailyFailed): ?>
    <p class="error" role="status">Denní návštěvnost se nepodařilo načíst. Zkuste to později.</p>
  <?php else: ?>
  <p>Zobrazené období: <strong><?= h($dateFrom) ?></strong> – <strong><?= h($dateTo) ?></strong>
    · Celkem zobrazení: <strong><?= $fmt($totalViews) ?></strong>
    · Součet denních návštěvníků: <strong><?= $fmt($totalUv) ?></strong>
    · Průměr zobrazení za den: <strong><?= number_format($avgPerDay, 1, ',', "\u{00a0}") ?></strong>
  </p>

  <figure class="admin-stat-chart">
    <figcaption>Denní návštěvnost</figcaption>
    <ol class="admin-stat-bars" aria-hidden="true">
      <?php foreach ($chartDays as $dayIndex => $d):
          $dayLabelId = 'statistics-day-label-' . $dayIndex;
          $dayValueId = 'statistics-day-value-' . $dayIndex;
          ?>
        <li class="admin-stat-bar">
          <span id="<?= h($dayLabelId) ?>" class="admin-stat-bar__label"><?= h($d['label']) ?></span>
          <progress
            class="admin-stat-progress"
            value="<?= (int)$d['views'] ?>"
            max="<?= (int)$maxViews ?>"
            aria-labelledby="<?= h($dayLabelId . ' ' . $dayValueId) ?>"
          ><?= (int)$d['views'] ?></progress>
          <span id="<?= h($dayValueId) ?>" class="admin-stat-bar__value">
            <?= $fmt((int)$d['views']) ?> zobrazení, <?= $fmt((int)$d['uv']) ?> unikátních
          </span>
        </li>
      <?php endforeach; ?>
    </ol>
    <div class="sr-only">
      <table>
        <caption>Denní návštěvnost za období <?= h($dateFrom) ?> – <?= h($dateTo) ?></caption>
        <thead><tr><th scope="col">Den</th><th scope="col">Zobrazení</th><th scope="col">Denní návštěvníci</th></tr></thead>
        <tbody>
        <?php foreach ($chartDays as $d): ?>
          <tr><th scope="row"><?= h($d['label']) ?></th><td><?= $d['views'] ?></td><td><?= $d['uv'] ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </figure>
  <?php endif; ?>

  <h3 id="sec-referrers">Odkud návštěvníci přišli</h3>
  <p class="admin-description admin-description--flush admin-description--muted">
    Počítají se zobrazení s externím odkazem, nikoli různí lidé. Query string a fragment URL se nezobrazují.
    Dostupné jsou jen uchované podrobné záznamy za zvolené období (nastavená doba uchování: <?= $fmt($retentionDays) ?> dní).
  </p>
  <?php if ($referrersFailed): ?>
    <p class="error" role="status">Odkazující stránky se nepodařilo načíst.</p>
  <?php elseif ($topReferrers === []): ?>
    <p>Za zvolené období nejsou k dispozici žádné externí odkazující stránky.</p>
  <?php else: ?>
    <div class="table-responsive" role="region" tabindex="0" aria-labelledby="statistics-referrers-caption">
      <table aria-labelledby="sec-referrers">
        <caption id="statistics-referrers-caption" class="sr-only">Externí odkazující stránky za období <?= h($dateFrom) ?> – <?= h($dateTo) ?></caption>
        <thead>
          <tr>
            <th scope="col">Odkazující stránka</th>
            <th scope="col">Zobrazení</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($topReferrers as $referrer): ?>
            <tr>
              <th scope="row">
                <a href="<?= h($referrer['url']) ?>" target="_blank" rel="noopener noreferrer">
                  <?= h($referrer['label']) ?><?= newWindowLinkSrOnlySuffix() ?>
                </a>
              </th>
              <td><?= $fmt((int)$referrer['visits']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<!-- ── 2. Výkon obsahu ────────────────────────────────────────────────────── -->
<section aria-labelledby="sec-content-performance">
  <h2 id="sec-content-performance" tabindex="-1">Výkon obsahu</h2>
  <?php if ($contentFailed): ?>
    <?php statisticsContentNotice($statisticsInProgress, $contentFailureMessage); ?>
  <?php else: ?>
  <p>Období: <strong><?= h($dateFrom) ?> – <?= h($dateTo) ?></strong>.
    Modul: <strong><?= h($contentModuleOptions[$contentModuleFilter] ?? 'Všechny moduly') ?></strong>.
    Předchozí období: <strong><?= h($previousFrom) ?> – <?= h($previousTo) ?></strong>.</p>
  <p class="field-help">
    Zahrnuty jsou položky se zobrazením ve zvoleném období. Dnešní data jsou průběžná.
    Denní návštěvníci se sčítají za jednotlivé dny a v souhrnu i za položky. U starších dat se mohou sčítat také různé adresy jedné položky.
    Podíl se vztahuje jen k vybranému obsahu. Žebříčky ukazují nejvýše 20 položek, CSV zahrnuje všechny.
  </p>
  <p>
    <a class="btn" href="<?= h($contentExportUrl) ?>">Zkontrolovat CSV export obsahu</a>
  </p>

  <?php if ($contentTopRows === []): ?>
    <p>Za zvolené období nejsou k dispozici obsahové trendy.</p>
  <?php else: ?>
    <h3 id="sec-content-modules">Výkon podle modulů</h3>
    <div class="table-responsive" role="region" tabindex="0" aria-labelledby="statistics-modules-caption">
      <table aria-labelledby="sec-content-modules">
        <caption id="statistics-modules-caption" class="sr-only">Souhrn výkonu obsahu podle modulů za období <?= h($dateFrom) ?> – <?= h($dateTo) ?></caption>
        <thead>
          <tr>
            <th scope="col">Modul</th>
            <th scope="col">Položky</th>
            <th scope="col">Zobrazení</th>
            <th scope="col">Součet denních návštěvníků položek</th>
            <th scope="col">Podíl zobrazení</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($contentModuleSummary as $moduleSummary): ?>
            <tr>
              <th scope="row"><?= h((string)$moduleSummary['module_label']) ?></th>
              <td><?= $fmt((int)$moduleSummary['items']) ?></td>
              <td><?= $fmt((int)$moduleSummary['views']) ?></td>
              <td><?= $fmt((int)$moduleSummary['unique_visitors']) ?></td>
              <td><?= $contentTotalTrendViews > 0 ? h(number_format(((int)$moduleSummary['views'] / $contentTotalTrendViews) * 100, 1, ',', "\u{00a0}") . "\u{00a0}%") : '0&nbsp;%' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <h3 id="sec-content-top">Nejčtenější obsah za období</h3>
    <div class="table-responsive" role="region" tabindex="0" aria-labelledby="statistics-top-caption">
      <table aria-labelledby="sec-content-top">
        <caption id="statistics-top-caption" class="sr-only">Nejčtenější obsah za období <?= h($dateFrom) ?> – <?= h($dateTo) ?></caption>
        <thead>
          <tr>
            <th scope="col">Pořadí</th>
            <th scope="col">Obsah</th>
            <th scope="col">Modul</th>
            <th scope="col">Zobrazení</th>
            <th scope="col">Součet denních návštěvníků</th>
            <th scope="col">Proti předchozímu období</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($contentTopRows as $contentIndex => $trendRow): ?>
            <tr>
              <td><?= $contentIndex + 1 ?></td>
              <th scope="row"><?php statisticsContentLink($trendRow); ?></th>
              <td><?= h((string)$trendRow['module_label']) ?></td>
              <td><?= $fmt((int)$trendRow['views']) ?></td>
              <td><?= $fmt((int)$trendRow['unique_visitors']) ?></td>
              <td>
                <?= $trendRow['delta_views'] === 0 ? 'Beze změny' : ($trendRow['delta_views'] > 0 ? 'Nárůst o ' : 'Pokles o ') . $fmt(abs($trendRow['delta_views'])) ?>
                <span class="field-help">(dříve <?= $fmt((int)$trendRow['previous_views']) ?>)</span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <h3 id="sec-content-growth">Největší nárůsty</h3>
    <?php if ($contentGrowthRows === []): ?>
      <p>Za zvolené období žádný obsah nerostl proti předchozímu stejně dlouhému období.</p>
    <?php else: ?>
      <div class="table-responsive" role="region" tabindex="0" aria-labelledby="statistics-growth-caption">
        <table aria-labelledby="sec-content-growth">
          <caption id="statistics-growth-caption" class="sr-only">Obsah s největším nárůstem za období <?= h($dateFrom) ?> – <?= h($dateTo) ?></caption>
          <thead>
            <tr>
              <th scope="col">Obsah</th>
              <th scope="col">Modul</th>
              <th scope="col">Zobrazení</th>
              <th scope="col">Nárůst</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($contentGrowthRows as $growthRow): ?>
              <tr>
                <th scope="row"><?php statisticsContentLink($growthRow); ?></th>
                <td><?= h((string)$growthRow['module_label']) ?></td>
                <td><?= $fmt((int)$growthRow['views']) ?></td>
                <td>+<?= $fmt((int)$growthRow['delta_views']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  <?php endif; ?>
  <?php endif; ?>
</section>

<!-- ── 2. Nejčtenější články ────────────────────────────────────────────────── -->
<?php if (isModuleEnabled('blog') && !empty($topArticles)): ?>
<section aria-labelledby="sec-articles">
  <h2 id="sec-articles">Nejčtenější články</h2>
  <p class="field-help">Celkové počty zobrazení aktuálně zveřejněných článků podle jejich vlastních počítadel, bez ohledu na filtry.</p>
  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="statistics-articles-caption">
    <table>
      <caption id="statistics-articles-caption" class="sr-only">Nejčtenější články za celou dobu</caption>
      <thead>
        <tr><th scope="col">#</th><th scope="col">Článek</th><th scope="col">Zobrazení</th></tr>
      </thead>
      <tbody>
      <?php foreach ($topArticles as $i => $a): ?>
        <tr>
          <td><?= $i + 1 ?></td>
          <td><a href="blog_form.php?id=<?= (int)$a['id'] ?>"><?= h($a['title']) ?></a></td>
          <td><?= $fmt((int)$a['view_count']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<!-- ── 3. Nejčtenější statické stránky ─────────────────────────────────────── -->
<?php if ($statisticsReady && !empty($topPages)): ?>
<section aria-labelledby="sec-pages">
  <h2 id="sec-pages">Nejčtenější statické stránky</h2>
  <p class="field-help">Zobrazení aktuálně zveřejněných stránek za zvolené období bez ohledu na filtr modulu. Zahrnuje globální stránky i stránky blogů.</p>
  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="statistics-pages-caption">
    <table>
      <caption id="statistics-pages-caption" class="sr-only">Nejčtenější statické stránky za období <?= h($dateFrom) ?> – <?= h($dateTo) ?></caption>
      <thead>
        <tr>
          <th scope="col">#</th>
          <th scope="col">Stránka</th>
          <th scope="col">Zařazení</th>
          <th scope="col">Zobrazení</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($topPages as $pageIndex => $pageRow):
          $isBlogPage = !empty($pageRow['blog_id']);
          $pageContext = $isBlogPage
              ? 'Stránka blogu: ' . (string)($pageRow['blog_name'] ?? '')
              : 'Globální stránka';
          $publicPath = pagePublicPath($pageRow);
          ?>
        <tr>
          <td><?= $pageIndex + 1 ?></td>
          <td>
            <a href="page_form.php?id=<?= (int)$pageRow['id'] ?>"><?= h((string)$pageRow['title']) ?></a>
            <br><small><a href="<?= h($publicPath) ?>" target="_blank" rel="noopener noreferrer">Zobrazit veřejně<span class="sr-only">: <?= h((string)$pageRow['title']) ?></span><?= newWindowLinkSrOnlySuffix() ?></a></small>
          </td>
          <td><?= h($pageContext) ?></td>
          <td><?= $fmt((int)$pageRow['views']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<!-- ── 4. Ke stažení ───────────────────────────────────────────────────────── -->
<?php if (isModuleEnabled('downloads')): ?>
<section aria-labelledby="sec-downloads-performance">
  <h2 id="sec-downloads-performance">Ke stažení</h2>
  <p class="field-help">
    Přehled ukazuje dosavadní veřejné interakce aktuálně zveřejněných položek a nezávisí na filtru období nahoře.
    Stažení lokálního souboru se započítá až po ověření jeho dostupnosti; externí hodnota měří otevření odkazu, ne dokončené stažení na cizím webu.
    Návštěvy detailů položek jsou samostatně v bloku Výkon obsahu.
  </p>
  <p>
    Stažení lokálních souborů: <strong><?= $fmt($totalDownloadCount) ?></strong>
    · Otevření externích zdrojů: <strong><?= $fmt($totalExternalClickCount) ?></strong>
    · Položek s alespoň jednou interakcí: <strong><?= $fmt($downloadInteractionItemsCount) ?></strong>
  </p>

  <?php if ($topDownloads === []): ?>
    <p>Zatím nebyla zaznamenána žádná veřejná interakce se zdrojem ke stažení.</p>
  <?php else: ?>
    <div class="table-responsive" role="region" tabindex="0" aria-labelledby="statistics-downloads-caption">
      <table aria-labelledby="sec-downloads-performance">
        <caption id="statistics-downloads-caption" class="sr-only">Nejpoužívanější zdroje aktuálně zveřejněných položek ke stažení</caption>
        <thead>
          <tr>
            <th scope="col">Položka</th>
            <th scope="col">Typ</th>
            <th scope="col">Verze</th>
            <th scope="col">Lokální stažení</th>
            <th scope="col">Externí otevření</th>
            <th scope="col">Interakce celkem</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($topDownloads as $downloadRow): ?>
          <tr>
            <td>
              <a href="download_form.php?id=<?= (int)$downloadRow['id'] ?>"><?= h((string)$downloadRow['title']) ?></a>
              <br><small><a href="<?= h(downloadPublicPath($downloadRow)) ?>" target="_blank" rel="noopener noreferrer">Zobrazit veřejně<?= newWindowLinkSrOnlySuffix() ?></a></small>
            </td>
            <td><?= h((string)$downloadRow['download_type_label']) ?></td>
            <td><?= (string)$downloadRow['version_label'] !== '' ? h((string)$downloadRow['version_label']) : '—' ?></td>
            <td><?= $fmt((int)$downloadRow['download_count']) ?></td>
            <td><?= $fmt((int)$downloadRow['external_click_count']) ?></td>
            <td><?= $fmt((int)$downloadRow['source_interaction_count']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?php endif; ?>

<!-- ── 5. Rezervace ────────────────────────────────────────────────────────── -->
<?php if (isModuleEnabled('reservations') && (!empty($resMonthly) || !empty($resStatus) || !empty($resTopRes))): ?>
<section aria-labelledby="sec-reservations">
  <h2 id="sec-reservations">Rezervace</h2>

  <?php if (!empty($resStatus)): ?>
  <h3>Stav rezervací</h3>
  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="statistics-booking-status-caption">
    <table>
      <caption id="statistics-booking-status-caption" class="sr-only">Stav všech rezervací včetně budoucích</caption>
      <thead><tr><th scope="col">Stav</th><th scope="col">Počet</th></tr></thead>
      <tbody>
      <?php foreach ($resStatus as $r): ?>
        <tr><th scope="row"><?= h($statusLabels[$r['status']] ?? $r['status']) ?></th><td><?= $fmt((int)$r['cnt']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <?php if (!empty($resMonthly)):
      $resMax = max(array_column($resMonthly, 'cnt'));
      if ($resMax < 1) {
          $resMax = 1;
      }
      ?>
  <h3>Rezervace za posledních 6 měsíců</h3>
  <p class="field-help">Podle dne konání do dneška včetně, ve všech stavech. Stav rezervací a nejžádanější zdroje zahrnují i budoucí termíny.</p>
  <figure class="admin-stat-chart admin-stat-chart--compact">
    <figcaption>Měsíční rezervace</figcaption>
    <ol class="admin-stat-bars" aria-hidden="true">
      <?php foreach ($resMonthly as $reservationIndex => $r):
          $reservationLabelId = 'statistics-reservation-label-' . $reservationIndex;
          $reservationValueId = 'statistics-reservation-value-' . $reservationIndex;
          ?>
        <li class="admin-stat-bar">
          <span id="<?= h($reservationLabelId) ?>" class="admin-stat-bar__label"><?= h($fmtMonth((string)$r['m'])) ?></span>
          <progress
            class="admin-stat-progress"
            value="<?= (int)$r['cnt'] ?>"
            max="<?= (int)$resMax ?>"
            aria-labelledby="<?= h($reservationLabelId . ' ' . $reservationValueId) ?>"
          ><?= (int)$r['cnt'] ?></progress>
          <span id="<?= h($reservationValueId) ?>" class="admin-stat-bar__value"><?= $fmt((int)$r['cnt']) ?><span class="sr-only"> rezervací</span></span>
        </li>
      <?php endforeach; ?>
    </ol>
    <div class="sr-only">
      <table>
        <caption>Rezervace za posledních 6 měsíců</caption>
        <thead><tr><th scope="col">Měsíc</th><th scope="col">Počet</th></tr></thead>
        <tbody>
        <?php foreach ($resMonthly as $r): ?>
          <tr><th scope="row"><?= h($fmtMonth($r['m'])) ?></th><td><?= $r['cnt'] ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </figure>
  <?php endif; ?>

  <?php if (!empty($resTopRes)): ?>
  <h3>Nejžádanější zdroje</h3>
  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="statistics-resources-caption">
    <table>
      <caption id="statistics-resources-caption" class="sr-only">Nejžádanější zdroje podle počtu všech rezervací</caption>
      <thead><tr><th scope="col">Zdroj</th><th scope="col">Rezervací</th></tr></thead>
      <tbody>
      <?php foreach ($resTopRes as $r): ?>
        <tr><th scope="row"><?= h($r['name']) ?></th><td><?= $fmt((int)$r['cnt']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>
<?php endif; ?>

<!-- ── 5. Newsletter ───────────────────────────────────────────────────────── -->
<?php if (isModuleEnabled('newsletter') && ($nlConfirmed > 0 || $nlUnconfirmed > 0)): ?>
<section aria-labelledby="sec-newsletter">
  <h2 id="sec-newsletter">Newsletter</h2>
  <p>Potvrzení odběratelé: <strong><?= $fmt($nlConfirmed) ?></strong>
     · Nepotvrzení: <strong><?= $fmt($nlUnconfirmed) ?></strong></p>

  <?php if (!empty($nlMonthly)):
      $nlMax = max(array_column($nlMonthly, 'cnt'));
      if ($nlMax < 1) {
          $nlMax = 1;
      }
      ?>
  <h3>Noví odběratelé za posledních 6 měsíců</h3>
  <figure class="admin-stat-chart admin-stat-chart--compact">
    <figcaption>Noví odběratelé newsletteru</figcaption>
    <ol class="admin-stat-bars" aria-hidden="true">
      <?php foreach ($nlMonthly as $newsletterIndex => $r):
          $newsletterLabelId = 'statistics-newsletter-label-' . $newsletterIndex;
          $newsletterValueId = 'statistics-newsletter-value-' . $newsletterIndex;
          ?>
        <li class="admin-stat-bar">
          <span id="<?= h($newsletterLabelId) ?>" class="admin-stat-bar__label"><?= h($fmtMonth((string)$r['m'])) ?></span>
          <progress
            class="admin-stat-progress"
            value="<?= (int)$r['cnt'] ?>"
            max="<?= (int)$nlMax ?>"
            aria-labelledby="<?= h($newsletterLabelId . ' ' . $newsletterValueId) ?>"
          ><?= (int)$r['cnt'] ?></progress>
          <span id="<?= h($newsletterValueId) ?>" class="admin-stat-bar__value"><?= $fmt((int)$r['cnt']) ?><span class="sr-only"> nových odběratelů</span></span>
        </li>
      <?php endforeach; ?>
    </ol>
    <div class="sr-only">
      <table>
        <caption>Noví odběratelé za posledních 6 měsíců</caption>
        <thead><tr><th scope="col">Měsíc</th><th scope="col">Počet</th></tr></thead>
        <tbody>
        <?php foreach ($nlMonthly as $r): ?>
          <tr><th scope="row"><?= h($fmtMonth($r['m'])) ?></th><td><?= $r['cnt'] ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </figure>
  <?php endif; ?>
</section>
<?php endif; ?>

<!-- ── 6. Komentáře ────────────────────────────────────────────────────────── -->
<?php if (isModuleEnabled('blog') && ($commentApproved > 0 || $commentPending > 0)): ?>
<section aria-labelledby="sec-comments">
  <h2 id="sec-comments">Komentáře</h2>
  <p>Schválené: <strong><?= $fmt($commentApproved) ?></strong>
     · Čekající: <strong><?= $fmt($commentPending) ?></strong></p>

  <?php if (!empty($commentStats)):
      $cmMax = max(array_column($commentStats, 'cnt'));
      if ($cmMax < 1) {
          $cmMax = 1;
      }
      ?>
  <h3>Komentáře za posledních 6 měsíců</h3>
  <p class="field-help">Počítají se pouze schválené a čekající komentáře.</p>
  <figure class="admin-stat-chart admin-stat-chart--compact">
    <figcaption>Aktivita komentářů</figcaption>
    <ol class="admin-stat-bars" aria-hidden="true">
      <?php foreach ($commentStats as $commentIndex => $r):
          $commentLabelId = 'statistics-comment-label-' . $commentIndex;
          $commentValueId = 'statistics-comment-value-' . $commentIndex;
          ?>
        <li class="admin-stat-bar">
          <span id="<?= h($commentLabelId) ?>" class="admin-stat-bar__label"><?= h($fmtMonth((string)$r['m'])) ?></span>
          <progress
            class="admin-stat-progress"
            value="<?= (int)$r['cnt'] ?>"
            max="<?= (int)$cmMax ?>"
            aria-labelledby="<?= h($commentLabelId . ' ' . $commentValueId) ?>"
          ><?= (int)$r['cnt'] ?></progress>
          <span id="<?= h($commentValueId) ?>" class="admin-stat-bar__value"><?= $fmt((int)$r['cnt']) ?><span class="sr-only"> komentářů</span></span>
        </li>
      <?php endforeach; ?>
    </ol>
    <div class="sr-only">
      <table>
        <caption>Komentáře za posledních 6 měsíců</caption>
        <thead><tr><th scope="col">Měsíc</th><th scope="col">Počet</th></tr></thead>
        <tbody>
        <?php foreach ($commentStats as $r): ?>
          <tr><th scope="row"><?= h($fmtMonth($r['m'])) ?></th><td><?= $r['cnt'] ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </figure>
  <?php endif; ?>
</section>
<?php endif; ?>

<!-- ── 7. Kontaktní zprávy ─────────────────────────────────────────────────── -->
<?php if (isModuleEnabled('contact') && !empty($contactStats)):
    $ctMax = max(array_column($contactStats, 'cnt'));
    if ($ctMax < 1) {
        $ctMax = 1;
    }
    ?>
<section aria-labelledby="sec-contact">
  <h2 id="sec-contact">Kontaktní zprávy</h2>
  <h3>Zprávy za posledních 6 měsíců</h3>
  <figure class="admin-stat-chart admin-stat-chart--compact">
    <figcaption>Kontaktní zprávy</figcaption>
    <ol class="admin-stat-bars" aria-hidden="true">
      <?php foreach ($contactStats as $contactIndex => $r):
          $contactLabelId = 'statistics-contact-label-' . $contactIndex;
          $contactValueId = 'statistics-contact-value-' . $contactIndex;
          ?>
        <li class="admin-stat-bar">
          <span id="<?= h($contactLabelId) ?>" class="admin-stat-bar__label"><?= h($fmtMonth((string)$r['m'])) ?></span>
          <progress
            class="admin-stat-progress"
            value="<?= (int)$r['cnt'] ?>"
            max="<?= (int)$ctMax ?>"
            aria-labelledby="<?= h($contactLabelId . ' ' . $contactValueId) ?>"
          ><?= (int)$r['cnt'] ?></progress>
          <span id="<?= h($contactValueId) ?>" class="admin-stat-bar__value"><?= $fmt((int)$r['cnt']) ?><span class="sr-only"> kontaktních zpráv</span></span>
        </li>
      <?php endforeach; ?>
    </ol>
    <div class="sr-only">
      <table>
        <caption>Kontaktní zprávy za posledních 6 měsíců</caption>
        <thead><tr><th scope="col">Měsíc</th><th scope="col">Počet</th></tr></thead>
        <tbody>
        <?php foreach ($contactStats as $r): ?>
          <tr><th scope="row"><?= h($fmtMonth($r['m'])) ?></th><td><?= $r['cnt'] ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </figure>
</section>
<?php endif; ?>

<?php adminFooter(); ?>
