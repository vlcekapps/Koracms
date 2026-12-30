<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/db.php';
restore_exception_handler();

$pdo = db_connect();
$check = static function (bool $ok, string $label): void {
    if (!$ok) {
        throw new RuntimeException($label);
    }
};

// All writes below are confined to connection-local shadows, including the retention DELETE.
foreach (['cms_page_views', 'cms_stats_daily', 'cms_stats_content_daily'] as $table) {
    $ddl = koraSqlCreateTableStatement($pdo, $table);
    $check(str_starts_with($ddl, 'CREATE TABLE ' . koraSqlQuoteIdentifier($table)), 'Unexpected table definition');
    $pdo->exec('CREATE TEMPORARY TABLE ' . substr($ddl, strlen('CREATE TABLE ')));
}
$seed = $pdo->prepare(
    "INSERT INTO cms_page_views (created_at, page_type, page_ref_id, page_url, ip_hash)
     VALUES (CURDATE() - INTERVAL ? DAY, 'page', NULL, '/page.php?token=never-store', ?)"
);
foreach (range(10, 2) as $age) {
    $seed->execute([$age, hash('sha256', (string)$age)]);
}
$seed->execute([0, hash('sha256', 'today')]);
$check(statsRetentionBatch($pdo, 1) === ['processed' => 7, 'remaining' => 2], 'First batch must count days, excluding today');
$check((int)$pdo->query("SELECT COUNT(*) FROM cms_stats_content_daily")->fetchColumn() === 7, 'Wrong batch size');
$check((int)$pdo->query("SELECT COUNT(*) FROM cms_page_views")->fetchColumn() === 3, 'Lost outstanding days or retained expired rows');
$check((int)$pdo->query("SELECT COUNT(*) FROM cms_page_views WHERE created_at < CURDATE() - INTERVAL 3 DAY")->fetchColumn() === 0, 'Did not process oldest days first');
$check(statsRetentionBatch($pdo, 1) === ['processed' => 2, 'remaining' => 0], 'Second batch must complete the remaining days');
$check(statsRetentionBatch($pdo, 1) === ['processed' => 0, 'remaining' => 0], 'Repeated cleanup must not recount days');
foreach (['cms_stats_content_daily', 'cms_stats_daily'] as $table) {
    $totals = $pdo->query("SELECT SUM(total_views), SUM(unique_visitors), COUNT(*) FROM {$table}")->fetch(PDO::FETCH_NUM);
    $check(array_map('intval', $totals) === [9, 9, 9], 'Missing or duplicate historical totals: ' . $table);
}
$check((int)$pdo->query("SELECT COUNT(*) FROM cms_page_views")->fetchColumn() === 1, 'Expected only live day after retention');
$check((int)$pdo->query("SELECT COUNT(*) FROM cms_stats_content_daily WHERE normalized_path LIKE '%token%'")->fetchColumn() === 0, 'Query string in daily results');

// Removing raw rows for one page must not invalidate archived totals for a mixed day.
$mixed = $pdo->prepare("INSERT INTO cms_page_views (created_at, page_type, page_url, ip_hash)
    VALUES (CURDATE() - INTERVAL 1 DAY, 'page', ?, ?)");
$mixed->execute(['/archiv', hash('sha256', 'archive')]);
$archivedId = (int)$pdo->lastInsertId();
$mixed->execute(['/dalsi', hash('sha256', 'remaining')]);
$check(statsProcessRetention($pdo, 30), 'Mixed day not archived');
$pdo->prepare('DELETE FROM cms_page_views WHERE id = ?')->execute([$archivedId]);
$check(statsProcessRetention($pdo, 30) && statsProcessRetention($pdo, 30), 'Partial day blocked further processing');
foreach (['cms_stats_content_daily', 'cms_stats_daily'] as $table) {
    $totals = $pdo->query("SELECT SUM(total_views), SUM(unique_visitors) FROM {$table} WHERE stat_date = CURDATE() - INTERVAL 1 DAY")->fetch(PDO::FETCH_NUM);
    $check(array_map('intval', $totals) === [2, 2], 'Partial raw cleanup erased history: ' . $table);
}
$check((int)$pdo->query("SELECT COUNT(*) FROM cms_stats_content_daily WHERE normalized_path = '/archiv'")->fetchColumn() === 1,
    'Missing page after cleanup of just its raw rows');
$pdo->exec("INSERT INTO cms_page_views (created_at, page_type, page_ref_id, page_url, ip_hash)
    VALUES (CURDATE() - INTERVAL 1 DAY, 'page', 2147483647, '/pridana', 'late')");
$check(statsProcessRetention($pdo, 30) && statsProcessRetention($pdo, 30), 'Incomplete mixed day with a late arrival');
$check((int)$pdo->query("SELECT SUM(total_views) FROM cms_stats_content_daily WHERE stat_date = CURDATE() - INTERVAL 1 DAY")->fetchColumn() === 3,
    'Late visits for a different page must not be masked by a matching daily total');
$pdo->exec("INSERT INTO cms_page_views (created_at, page_type, page_ref_id, page_url, ip_hash)
    VALUES (CURDATE() - INTERVAL 1 DAY, 'page', 2147483647, '/nova-adresa', 'late')");
$check(statsProcessRetention($pdo, 30), 'Additional historic alias failed');
$totals = $pdo->query("SELECT SUM(total_views), SUM(unique_visitors), COUNT(*) FROM cms_stats_content_daily WHERE page_ref_id = 2147483647")->fetch(PDO::FETCH_NUM);
$check(array_map('intval', $totals) === [2, 1, 1], 'Duplicate historical page or visitor after alias change');
// Více chybějících položek stejného dne a delší fronta než původní limit dotazu.
foreach (range(52, 13) as $age) {
    $seed->execute([$age, hash('sha256', 'later-' . $age)]);
}
$pdo->exec("INSERT INTO cms_page_views (created_at, page_type, page_ref_id, page_url, ip_hash)
    VALUES (CURDATE() - INTERVAL 13 DAY, 'page', 2147483647, '/dalsi', 'same-day')");
$check(statsRetentionBatch($pdo, 1) === ['processed' => 7, 'remaining' => 33], 'Outstanding count must be distinct and uncapped');
$check((int)$pdo->query("SELECT COUNT(*) FROM cms_page_views WHERE created_at = CURDATE() - INTERVAL 13 DAY")->fetchColumn() === 2,
    'Outstanding pages must survive cleanup');
echo "OK: Statistics retention across batches, partial days and repeated cleanup.\n";
