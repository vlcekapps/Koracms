<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/lib/download_transfer.php';

$pdo = db_connect();
$install = (string)file_get_contents(dirname(__DIR__) . '/install.php');
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException($label);
    }
    ++$checks;
};

// Create all three connection-local shadows before any write, even on a populated site.
foreach (['cms_dl_categories', 'cms_download_series', 'cms_downloads'] as $table) {
    if (!preg_match('/CREATE TABLE IF NOT EXISTS ' . $table . ' (\([^"]+\) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4)"/', $install, $match)) {
        throw new RuntimeException('Missing install schema for ' . $table);
    }
    $ddl = $match[1];
    if ($table === 'cms_downloads') {
        // Temporary InnoDB tables do not support FULLTEXT.
        $ddl = str_replace('FULLTEXT INDEX ft_downloads_search (title, excerpt, description)', 'KEY test_category (dl_category_id)', $ddl);
        $ddl = preg_replace('/^\(/', '(category VARCHAR(255) NULL, ', $ddl);
    }
    $pdo->exec('CREATE TEMPORARY TABLE ' . $table . ' ' . $ddl);
}
$pdo->beginTransaction();
try {
    $pdo->exec("INSERT INTO cms_downloads (id, title, slug, category, series_key, filename, release_date) VALUES
        (1,'A','a','A B','rada','local.zip','2026-03-08'),
        (2,'B','b','A-B','rada','second.zip','2026-03-09')");
    $check(migrateLegacyDownloadCategories($pdo, true) === 2, 'Legacy categories');
    migrateLegacyDownloadSeries($pdo, true);
    $check((int)$pdo->query("SELECT id FROM cms_downloads WHERE is_current_version=1")->fetchColumn() === 2, 'First current release');
    $pdo->exec("UPDATE cms_download_series SET slug='nova' WHERE slug='rada'");
    migrateLegacyDownloadSeries($pdo, false);
    $check((int)$pdo->query("SELECT COUNT(*) FROM cms_downloads WHERE series_key='nova'")->fetchColumn() === 2, 'Keys follow managed series');
    $check(migrateLegacyDownloadCategories($pdo, false) === 0, 'No category reassignment');
    $data = [
        'dl_categories' => [['id' => 11, 'name' => 'Nová']],
        'download_series' => [['id' => 11, 'title' => 'Nová', 'slug' => 'nova']],
        'downloads' => [
            ['id' => 21, 'title' => 'První', 'filename' => 'first.zip', 'status' => 'published',
                'deleted_at' => null, 'dl_category_id' => 11, 'download_series_id' => 11, 'is_current_version' => 1],
            ['id' => 22, 'title' => 'Druhá', 'filename' => 'local.zip', 'status' => 'published',
                'deleted_at' => null, 'download_series_id' => 11, 'is_current_version' => 1],
        ],
    ];
    importDownloadCatalog($pdo, $data);
    importDownloadCatalog($pdo, $data);
    $check((int)$pdo->query('SELECT COUNT(*) FROM cms_downloads')->fetchColumn() === 4, 'Idempotent import');
    $check($pdo->query('SELECT filename FROM cms_downloads WHERE id=1')->fetchColumn() === 'local.zip', 'Existing file unchanged');
    $check($pdo->query('SELECT status FROM cms_downloads WHERE id=22')->fetchColumn() === 'draft', 'Owned file rejected');
    $impact = downloadGroupImpacts($pdo, true, 11)[11];
    $check($impact['download_count'] === 2 && $impact['current_count'] === 1 && $impact['public_count'] === 1, 'Locked membership and current version');
} finally {
    $pdo->rollBack();
}
echo 'RC downloads: ' . $checks . " isolated MySQL checks passed.\n";
