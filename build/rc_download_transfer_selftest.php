<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASE_URL', '');
require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/definitions.php';
require_once dirname(__DIR__) . '/lib/download_transfer.php';

function normalizeHttpExternalUrl(string $target): string
{
    return $target === 'https://example.org/' ? $target : '';
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function checkTransfer(bool $ok, string $context): void
{
    if (!$ok) {
        throw new RuntimeException($context);
    }
}

final class DownloadTransferDatabase extends PDO
{
    public function __construct(bool $stringify)
    {
        parent::__construct('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_STRINGIFY_FETCHES => $stringify,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->exec("CREATE TABLE cms_dl_categories (id INTEGER PRIMARY KEY, name, slug TEXT UNIQUE, description, meta_title, meta_description, created_at, updated_at);
            CREATE TABLE cms_download_series (id INTEGER PRIMARY KEY, title, slug TEXT UNIQUE, description, is_active INTEGER DEFAULT 1, sort_order INTEGER DEFAULT 0, created_at, updated_at);
            CREATE TABLE cms_downloads (id INTEGER PRIMARY KEY, title, slug TEXT UNIQUE, download_type, dl_category_id INTEGER, excerpt, description,
          image_file, version_label, platform_label, license_label, project_url,
          release_date, requirements, checksum_sha256, series_key, download_series_id INTEGER, is_current_version INTEGER DEFAULT 0, external_url,
          filename, original_name, file_size, download_count, external_click_count, is_featured, sort_order INTEGER DEFAULT 0, is_published INTEGER DEFAULT 1, status, deleted_at,
          created_at, updated_at);");
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $query), $options);
    }
}

$export = (string)file_get_contents(dirname(__DIR__) . '/admin/export.php');
foreach ([false, true] as $stringify) {
    $source = new DownloadTransferDatabase($stringify);
    $target = new DownloadTransferDatabase($stringify);
    $source->exec("INSERT INTO cms_dl_categories (id, name, slug) VALUES (1,'Knihy','knihy'),(2,'Kolize','kolize');
        INSERT INTO cms_download_series (id, title, slug) VALUES (1,'Balíky','baliky'),(2,'Kolize','kolize');
        INSERT INTO cms_downloads (id, title, slug, filename, dl_category_id, download_series_id, is_current_version, status, deleted_at) VALUES
        (11,'Kniha','kniha','book.pdf',1,1,1,'published',NULL),
        (12,'Koš','kos','trash.pdf',1,1,1,'published','2026-03-05 10:00:00'),
        (13,'Další','dalsi','other.pdf',1,1,1,'published',NULL),
        (14,'Konflikt','konflikt','exists.pdf',1,1,0,'published',NULL),
        (15,'Cizí série','cizi-serie','series.pdf',1,2,0,'published',NULL),
        (16,'Cizí kategorie','cizi-kategorie','cat.pdf',2,1,0,'published',NULL)");
    $target->exec("INSERT INTO cms_download_series (id, title, slug) VALUES (2,'Local','baliky');
        INSERT INTO cms_downloads (id, title, slug, filename, dl_category_id, status, deleted_at) VALUES
        (1,'Local','local','exists.pdf',2,'published','2026-02-01 11:00:00')");
    $data = [];
    foreach (['dl_categories', 'download_series', 'downloads'] as $key) {
        checkTransfer(preg_match("/'$key'\\s*=>\\s*\"(SELECT [^\"]+ FROM cms_$key)\"/", $export, $match) === 1, 'Export SQL: ' . $key);
        $data[$key] = $source->query($match[1])->fetchAll();
    }
    $data = json_decode(json_encode($data, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    $data['downloads'][] = ['id'=>17,'title'=>'Old','filename'=>'old.pdf','status'=>'published'];
    $data['downloads'][] = ['id'=>18,'title'=>'Bad','filename'=>'../nested.pdf','status'=>'published','deleted_at'=>null];
    $data['downloads'][] = ['id'=>19,'title'=>'Unknown','dl_category_id'=>'bad'];
    $data['downloads'][] = ['id'=>20,'title'=>'Duplicate'];
    $data['downloads'][] = ['id'=>'20','title'=>'Duplicate'];
    $target->beginTransaction();
    importDownloadCatalog($target, $data);
    $target->commit();
    $count = static fn (string $where): int => (int)$target->query("SELECT COUNT(*) FROM cms_downloads WHERE " . $where)->fetchColumn();
    checkTransfer($count("id=12 AND deleted_at='2026-03-05 10:00:00' AND is_current_version=0") === 1, 'Trash preserved');
    checkTransfer($count("id IN (11,13) AND is_current_version=1 AND status='published'") === 1, 'One current');
    checkTransfer($count("id IN (11,12,13,14) AND series_key=(SELECT slug FROM cms_download_series WHERE id=1) AND series_key <> 'baliky'") === 4, 'Imported parent slug');
    checkTransfer($count("id IN (14,18) AND filename='' AND status='draft'") === 2, 'Shared or invalid files not reused');
    checkTransfer($count("id IN (15,16,19,20)") === 0, 'No unrelated parents or ambiguous IDs');
    checkTransfer($count("id=17 AND status='draft'") === 1, 'Missing trash flag requires review');
    $target->beginTransaction();
    importDownloadCatalog($target, ['downloads'=>[['id'=>21,'title'=>'Legacy','filename'=>'legacy.zip','series_key'=>'baliky']]]);
    $target->commit();
    checkTransfer($count("id=21 AND download_series_id NOT IN (1,2) AND download_series_id IN (SELECT id FROM cms_download_series WHERE is_active=0)") === 1, 'Independent legacy group');

    $legacy = new DownloadTransferDatabase($stringify);
    $legacy->exec("ALTER TABLE cms_downloads ADD COLUMN category TEXT;
        INSERT INTO cms_downloads (id,category) VALUES (1,'A B'), (2,'A-B'), (3,'A B')");
    checkTransfer(migrateLegacyDownloadCategories($legacy, true) === 3, 'All legacy categories assigned');
    checkTransfer((int)$legacy->query("SELECT COUNT(DISTINCT slug) FROM cms_dl_categories WHERE slug <> ''")->fetchColumn() === 2, 'Distinct nonempty category slugs');
    $legacy->exec("UPDATE cms_downloads SET dl_category_id=NULL; DELETE FROM cms_dl_categories");
    checkTransfer(migrateLegacyDownloadCategories($legacy, false) === 0, 'No resurrected categories');

    $old = new DownloadTransferDatabase($stringify);
    $old->exec("INSERT INTO cms_downloads (id, series_key, status, created_at) VALUES
        (1,'stare','published','2025-01-01'),(2,'stare','draft','2025-02-01'),(3,'stare','published','2025-03-01')");
    migrateLegacyDownloadSeries($old, true);
    checkTransfer((int)$old->query("SELECT id FROM cms_downloads WHERE is_current_version=1")->fetchColumn() === 3, 'First upgrade selects newest public release');
    $old->exec("UPDATE cms_downloads SET is_current_version=1;
        UPDATE cms_download_series SET slug='nove'");
    migrateLegacyDownloadSeries($old, false);
    checkTransfer((int)$old->query("SELECT COUNT(*) FROM cms_downloads WHERE series_key='nove' AND is_current_version=1")->fetchColumn() === 1, 'Repair duplicate current flags');
    $old->exec("UPDATE cms_downloads SET is_current_version=0, download_series_id=NULL;
        DELETE FROM cms_download_series");
    migrateLegacyDownloadSeries($old, false);
    checkTransfer((int)$old->query('SELECT COUNT(*) FROM cms_download_series')->fetchColumn() === 0, 'No resurrected series');
    checkTransfer(downloadListingBackPath($target, downloadListingContext(['q'=>'0','kat'=>'1','strana'=>'3','url'=>'ignored','platform'=>[]]))
        === '/downloads/kategorie/knihy?q=0&strana=3', 'Category and navigation parameters');
}
echo "PASS rc_download_transfer_selftest: export, scoped import, files, trash, migration and context\n";
