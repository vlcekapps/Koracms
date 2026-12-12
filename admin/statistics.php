<?php
require_once __DIR__ . '/layout.php';
requireLogin(BASE_URL . '/admin/login.php');
requireModuleEnabled('statistics');

$isContentCsvExport = (string)($_GET['export'] ?? '') === 'content_csv';
$requestMethod = requireHttpMethods($isContentCsvExport ? ['GET', 'HEAD', 'POST'] : ['GET', 'HEAD']);

$pdo = db_connect();
statsCleanup();

// ── Filtr: výchozí posledních 30 dní ─────────────────────────────────────────
$dateFrom = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
$dateTo   = $_GET['to']   ?? date('Y-m-d');

// Validace formátu
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $dateFrom = date('Y-m-d', strtotime('-30 days'));
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $dateTo   = date('Y-m-d');
}
if ($dateFrom > $dateTo) {
    [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
}

$contentModuleOptions = statsContentModuleOptions();
$contentModuleFilter = statsNormalizeContentModuleFilter((string)($_GET['module'] ?? 'all'));

$fmt = fn (int $n) => number_format($n, 0, ',', "\u{00a0}");

function statisticsLogSectionError(string $section, \Throwable $e): void
{
    koraLog('warning', 'admin statistics section query failed', [
        'section' => $section,
        'exception' => $e,
    ]);
}

// ── Návštěvnost ─────────────────────────────────────────────────────────────
$vs = getVisitorStats();

// Denní data pro graf
$dailyData = [];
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
    if ($dateTo >= date('Y-m-d')) {
        $today = date('Y-m-d');
        $todayViews = (int)$pdo->query(
            "SELECT COUNT(*) FROM cms_page_views WHERE DATE(created_at) = CURDATE()"
        )->fetchColumn();
        $todayUv = (int)$pdo->query(
            "SELECT COUNT(DISTINCT ip_hash) FROM cms_page_views WHERE DATE(created_at) = CURDATE()"
        )->fetchColumn();
        $dailyData[$today] = ['views' => $todayViews, 'uv' => $todayUv];
    }
} catch (\PDOException $e) {
    statisticsLogSectionError('daily_visits', $e);
}

// Doplnit chybějící dny a spočítat maximum
$chartDays = [];
$totalViews = 0;
$totalUv    = 0;
$current = new DateTime($dateFrom);
$end     = new DateTime($dateTo);
while ($current <= $end) {
    $d = $current->format('Y-m-d');
    $v = $dailyData[$d]['views'] ?? 0;
    $u = $dailyData[$d]['uv']    ?? 0;
    $chartDays[] = ['date' => $d, 'label' => $current->format('j.n.'), 'views' => $v, 'uv' => $u];
    $totalViews += $v;
    $totalUv    += $u;
    if ($v > $maxViews) {
        $maxViews = $v;
    }
    $current->modify('+1 day');
}
$avgPerDay = count($chartDays) > 0 ? round($totalViews / count($chartDays), 1) : 0;

$topReferrers = [];
try {
    $referrerStmt = $pdo->prepare(
        "SELECT referrer, COUNT(*) AS visits
         FROM cms_page_views
         WHERE created_at >= ?
           AND created_at < DATE_ADD(?, INTERVAL 1 DAY)
           AND referrer <> ''
         GROUP BY referrer
         ORDER BY visits DESC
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
        static fn (array $a, array $b): int => $b['visits'] <=> $a['visits']
    );
    $topReferrers = array_slice(array_values($referrerTotals), 0, 20);
} catch (\PDOException $e) {
    statisticsLogSectionError('referrers', $e);
}

// ── Nejčtenější články ──────────────────────────────────────────────────────
$topArticles = [];
if (isModuleEnabled('blog')) {
    try {
        $topArticles = $pdo->query(
            "SELECT id, title, view_count FROM cms_articles
             WHERE status = 'published' AND view_count > 0
             ORDER BY view_count DESC LIMIT 20"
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
                COUNT(v.id) AS views
         FROM cms_page_views v
         INNER JOIN cms_pages p ON p.id = v.page_ref_id
         LEFT JOIN cms_blogs b ON b.id = p.blog_id
         WHERE v.page_type = 'page'
           AND v.page_ref_id IS NOT NULL
           AND v.created_at >= ?
           AND v.created_at < DATE_ADD(?, INTERVAL 1 DAY)
           AND p.deleted_at IS NULL
           AND p.status = 'published'
           AND p.is_published = 1
         GROUP BY p.id, p.title, p.slug, p.blog_id, b.name, b.slug
         ORDER BY views DESC, p.title ASC
         LIMIT 20"
    );
    $topPagesStmt->execute([$dateFrom, $dateTo]);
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
                   AND (download_count > 0 OR external_click_count > 0)
                 ORDER BY (download_count + external_click_count) DESC, title ASC
                 LIMIT 20"
            )->fetchAll()
        );
    } catch (\PDOException $e) {
        statisticsLogSectionError('top_downloads', $e);
    }
}

// ── Dlouhodobé obsahové trendy ─────────────────────────────────────────────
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
    $contentTrendRows = statsLoadContentTrendRows($pdo, $dateFrom, $dateTo, $contentModuleFilter);
    $contentPreviousRows = statsLoadContentTrendRows($pdo, $previousFrom, $previousTo, $contentModuleFilter);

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
          CSV export obsahuje interní výkon obsahu, veřejné URL, počty zobrazení, unikátních návštěvníků a srovnání s předchozím obdobím <?= h($previousFrom) ?> – <?= h($previousTo) ?>.
          Neobsahuje IP hashe, user-agenty ani raw referrery, přesto může prozrazovat redakční a provozní priority webu.
          Export zahrne <?= count($contentRowsWithTrend) ?> řádků. <?= h($moduleSummary) ?> Soubor ukládejte jen do oprávněného a bezpečného úložiště.
        </p>
        <label for="confirm_statistics_content_csv_export" class="admin-checkbox-label">
          <input type="checkbox" id="confirm_statistics_content_csv_export" name="confirm_statistics_content_csv_export" value="1" required aria-required="true"<?= adminFieldAttributes('confirm_statistics_content_csv_export', $exportErrorFields, [], ['statistics-content-csv-export-review-help'], 'confirm-statistics-content-csv-export-error') ?>>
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
    if ($requestMethod === 'HEAD') {
        header('Content-Type: text/html; charset=UTF-8');
        sendAdminNoStoreHeaders();
        exit;
    }

    if ($requestMethod !== 'POST') {
        $renderStatisticsContentCsvExportForm();
        exit;
    }

    verifyCsrf();
    $confirmStatisticsContentCsvExport = isset($_POST['confirm_statistics_content_csv_export'])
        && (string)$_POST['confirm_statistics_content_csv_export'] === '1';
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

// ── Rezervace ───────────────────────────────────────────────────────────────
$resMonthly   = [];
$resStatus    = [];
$resTopRes    = [];
if (isModuleEnabled('reservations')) {
    try {
        $resMonthly = $pdo->query(
            "SELECT DATE_FORMAT(booking_date, '%Y-%m') AS m, COUNT(*) AS cnt
             FROM cms_res_bookings
             WHERE booking_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
             GROUP BY m ORDER BY m"
        )->fetchAll();
    } catch (\PDOException $e) {
        statisticsLogSectionError('reservations_monthly', $e);
    }

    try {
        $resStatus = $pdo->query(
            "SELECT status, COUNT(*) AS cnt FROM cms_res_bookings GROUP BY status ORDER BY cnt DESC"
        )->fetchAll();
    } catch (\PDOException $e) {
        statisticsLogSectionError('reservations_status', $e);
    }

    try {
        $resTopRes = $pdo->query(
            "SELECT r.name, COUNT(b.id) AS cnt
             FROM cms_res_bookings b
             JOIN cms_res_resources r ON r.id = b.resource_id
             GROUP BY b.resource_id ORDER BY cnt DESC LIMIT 10"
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
               AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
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
             WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
             GROUP BY m ORDER BY m"
        )->fetchAll();
    } catch (\PDOException $e) {
        $commentApproved = (int)$pdo->query("SELECT COUNT(*) FROM cms_comments WHERE is_approved = 1")->fetchColumn();
        $commentPending  = (int)$pdo->query("SELECT COUNT(*) FROM cms_comments WHERE is_approved = 0")->fetchColumn();
        $commentStats    = $pdo->query(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS m, COUNT(*) AS cnt
             FROM cms_comments
             WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
             GROUP BY m ORDER BY m"
        )->fetchAll();
    }
}

// ── Kontakt ─────────────────────────────────────────────────────────────────
$contactStats = [];
if (isModuleEnabled('contact')) {
    try {
        $contactStats = $pdo->query(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS m, COUNT(*) AS cnt
             FROM cms_contact
             WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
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

adminHeader('Statistiky');
?>

<form method="get" class="admin-filter-form">
  <fieldset class="admin-filter-fieldset admin-form-grid admin-form-grid--end">
    <legend class="sr-only">Období pro statistiky</legend>
    <div class="admin-form-grid__cell">
      <label for="from" class="admin-compact-label">Od</label>
      <input type="date" id="from" name="from" value="<?= h($dateFrom) ?>"
             class="admin-input-auto">
    </div>
    <div class="admin-form-grid__cell">
      <label for="to" class="admin-compact-label">Do</label>
      <input type="date" id="to" name="to" value="<?= h($dateTo) ?>"
             class="admin-input-auto">
    </div>
    <div class="admin-form-grid__cell">
      <label for="module" class="admin-compact-label">Modul obsahu</label>
      <select id="module" name="module" class="admin-input-auto">
        <option value="all">Všechny moduly</option>
        <?php foreach ($contentModuleOptions as $moduleKey => $moduleLabel): ?>
          <option value="<?= h($moduleKey) ?>"<?= $contentModuleFilter === $moduleKey ? ' selected' : '' ?>>
            <?= h($moduleLabel) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn">Zobrazit</button>
  </fieldset>
</form>

<!-- ── 1. Návštěvnost ──────────────────────────────────────────────────────── -->
<section aria-labelledby="sec-visitors">
  <h2 id="sec-visitors">Návštěvnost</h2>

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

  <p>Zobrazené období: <strong><?= h($dateFrom) ?></strong> – <strong><?= h($dateTo) ?></strong>
    · Celkem zobrazení: <strong><?= $fmt($totalViews) ?></strong>
    · Unikátní návštěvníci: <strong><?= $fmt($totalUv) ?></strong>
    · Průměr/den: <strong><?= $avgPerDay ?></strong>
  </p>

  <?php if (!empty($chartDays)): ?>
  <figure class="admin-stat-chart">
    <figcaption>Denní návštěvnost</figcaption>
    <ol class="admin-stat-bars">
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
        <thead><tr><th scope="col">Den</th><th scope="col">Zobrazení</th><th scope="col">Unikátní</th></tr></thead>
        <tbody>
        <?php foreach ($chartDays as $d): ?>
          <tr><td><?= h($d['label']) ?></td><td><?= $d['views'] ?></td><td><?= $d['uv'] ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </figure>
  <?php endif; ?>

  <h3 id="sec-referrers">Odkud návštěvníci přišli</h3>
  <p class="admin-description admin-description--flush admin-description--muted">
    Přehled ukazuje externí odkazující stránky za zvolené období. Query string a fragment URL se kvůli soukromí neukládají.
  </p>
  <?php if ($topReferrers === []): ?>
    <p>Za zvolené období nejsou k dispozici žádné externí odkazující stránky.</p>
  <?php else: ?>
    <div class="table-responsive">
      <table aria-labelledby="sec-referrers">
        <caption class="sr-only">Externí odkazující stránky za období <?= h($dateFrom) ?> – <?= h($dateTo) ?></caption>
        <thead>
          <tr>
            <th scope="col">Odkazující stránka</th>
            <th scope="col">Návštěvy</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($topReferrers as $referrer): ?>
            <tr>
              <td>
                <a href="<?= h($referrer['url']) ?>" target="_blank" rel="noopener noreferrer">
                  <?= h($referrer['label']) ?><?= newWindowLinkSrOnlySuffix() ?>
                </a>
              </td>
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
  <h2 id="sec-content-performance">Výkon obsahu</h2>
  <p class="field-help">
    Dlouhodobé součty vycházejí z denních agregací bez IP hashů, user-agentů a raw referrerů. Dnešní návštěvy se přičítají živě z raw dat.
    Předchozí období: <strong><?= h($previousFrom) ?></strong> – <strong><?= h($previousTo) ?></strong>.
  </p>
  <p>
    <a class="btn" href="<?= h($contentExportUrl) ?>">Zkontrolovat CSV export obsahu</a>
  </p>

  <?php if ($contentTopRows === []): ?>
    <p>Za zvolené období nejsou k dispozici obsahové trendy.</p>
  <?php else: ?>
    <h3 id="sec-content-modules">Výkon podle modulů</h3>
    <div class="table-responsive">
      <table aria-labelledby="sec-content-modules">
        <caption class="sr-only">Souhrn výkonu obsahu podle modulů za období <?= h($dateFrom) ?> – <?= h($dateTo) ?></caption>
        <thead>
          <tr>
            <th scope="col">Modul</th>
            <th scope="col">Obsahů</th>
            <th scope="col">Zobrazení</th>
            <th scope="col">Unikátní návštěvníci</th>
            <th scope="col">Podíl zobrazení</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($contentModuleSummary as $moduleSummary): ?>
            <tr>
              <td><?= h((string)$moduleSummary['module_label']) ?></td>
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
    <div class="table-responsive">
      <table aria-labelledby="sec-content-top">
        <caption class="sr-only">Nejčtenější obsah za období <?= h($dateFrom) ?> – <?= h($dateTo) ?></caption>
        <thead>
          <tr>
            <th scope="col">#</th>
            <th scope="col">Obsah</th>
            <th scope="col">Modul</th>
            <th scope="col">Zobrazení</th>
            <th scope="col">Unikátní</th>
            <th scope="col">Proti předchozímu období</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($contentTopRows as $contentIndex => $trendRow): ?>
            <tr>
              <td><?= $contentIndex + 1 ?></td>
              <td><a href="<?= h((string)$trendRow['path']) ?>" target="_blank" rel="noopener noreferrer"><?= h((string)$trendRow['title']) ?><?= newWindowLinkSrOnlySuffix() ?></a></td>
              <td><?= h((string)$trendRow['module_label']) ?></td>
              <td><?= $fmt((int)$trendRow['views']) ?></td>
              <td><?= $fmt((int)$trendRow['unique_visitors']) ?></td>
              <td>
                <?= ((int)$trendRow['delta_views'] >= 0 ? '+' : '') . $fmt((int)$trendRow['delta_views']) ?>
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
      <div class="table-responsive">
        <table aria-labelledby="sec-content-growth">
          <caption class="sr-only">Obsah s největším nárůstem za období <?= h($dateFrom) ?> – <?= h($dateTo) ?></caption>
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
                <td><a href="<?= h((string)$growthRow['path']) ?>" target="_blank" rel="noopener noreferrer"><?= h((string)$growthRow['title']) ?><?= newWindowLinkSrOnlySuffix() ?></a></td>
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
</section>

<!-- ── 2. Nejčtenější články ────────────────────────────────────────────────── -->
<?php if (isModuleEnabled('blog') && !empty($topArticles)): ?>
<section aria-labelledby="sec-articles">
  <h2 id="sec-articles">Nejčtenější články</h2>
  <div class="table-responsive">
    <table>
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
<?php if (!empty($topPages)): ?>
<section aria-labelledby="sec-pages">
  <h2 id="sec-pages">Nejčtenější statické stránky</h2>
  <p class="field-help">Součet vychází ze zobrazení za zvolené období. Zahrnuje globální statické stránky i statické stránky přiřazené ke konkrétním blogům.</p>
  <div class="table-responsive">
    <table>
      <caption class="sr-only">Nejčtenější statické stránky za období <?= h($dateFrom) ?> – <?= h($dateTo) ?></caption>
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
            <br><small><a href="<?= h($publicPath) ?>" target="_blank" rel="noopener noreferrer">Zobrazit veřejně<?= newWindowLinkSrOnlySuffix() ?></a></small>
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
    <div class="table-responsive">
      <table aria-labelledby="sec-downloads-performance">
        <caption class="sr-only">Nejpoužívanější zdroje aktuálně zveřejněných položek ke stažení</caption>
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
  <div class="table-responsive">
    <table>
      <thead><tr><th scope="col">Stav</th><th scope="col">Počet</th></tr></thead>
      <tbody>
      <?php foreach ($resStatus as $r): ?>
        <tr><td><?= h($statusLabels[$r['status']] ?? $r['status']) ?></td><td><?= $fmt((int)$r['cnt']) ?></td></tr>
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
  <figure class="admin-stat-chart admin-stat-chart--compact">
    <figcaption>Měsíční rezervace</figcaption>
    <ol class="admin-stat-bars">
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
          <tr><td><?= h($fmtMonth($r['m'])) ?></td><td><?= $r['cnt'] ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </figure>
  <?php endif; ?>

  <?php if (!empty($resTopRes)): ?>
  <h3>Nejžádanější zdroje</h3>
  <div class="table-responsive">
    <table>
      <thead><tr><th scope="col">Zdroj</th><th scope="col">Rezervací</th></tr></thead>
      <tbody>
      <?php foreach ($resTopRes as $r): ?>
        <tr><td><?= h($r['name']) ?></td><td><?= $fmt((int)$r['cnt']) ?></td></tr>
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
    <ol class="admin-stat-bars">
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
          <tr><td><?= h($fmtMonth($r['m'])) ?></td><td><?= $r['cnt'] ?></td></tr>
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
  <figure class="admin-stat-chart admin-stat-chart--compact">
    <figcaption>Aktivita komentářů</figcaption>
    <ol class="admin-stat-bars">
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
          <tr><td><?= h($fmtMonth($r['m'])) ?></td><td><?= $r['cnt'] ?></td></tr>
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
    <ol class="admin-stat-bars">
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
          <tr><td><?= h($fmtMonth($r['m'])) ?></td><td><?= $r['cnt'] ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </figure>
</section>
<?php endif; ?>

<?php adminFooter(); ?>
