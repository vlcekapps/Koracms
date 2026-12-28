<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASE_URL', '');
require_once __DIR__ . '/test_sqlite.php';
require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/lib/media_library.php';
require_once dirname(__DIR__) . '/lib/media_transfer.php';

function mediaTransferTestSchema(string $install, string $table): string
{
    if (preg_match('/CREATE TABLE IF NOT EXISTS ' . preg_quote($table, '/') . ' \((.*?)\) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4/s', $install, $match) !== 1) {
        throw new RuntimeException('Canonical table not found: ' . $table);
    }
    $body = preg_replace('/\b(?:BIG)?INT\s+NOT NULL AUTO_INCREMENT PRIMARY KEY/', 'INTEGER PRIMARY KEY AUTOINCREMENT', $match[1]);
    $body = preg_replace('/\bENUM\([^)]*\)|\bVARCHAR\(\d+\)|\bDATETIME\b|\bDATE\b|\bTIME\b/', 'TEXT', $body);
    $body = preg_replace('/\b(?:INT|TINYINT|BIGINT)(?:\(\d+\))?(?!\w)/', 'INTEGER', $body);
    $body = preg_replace('/ ON UPDATE CURRENT_TIMESTAMP/', '', $body);
    $body = preg_replace('/^\s*(?:INDEX|KEY)\b[^\r\n]*\R?/m', '', $body);
    $body = preg_replace('/UNIQUE KEY \w+\s*\(/', 'UNIQUE (', $body);
    return 'CREATE TABLE ' . $table . ' (' . rtrim($body, " \t\r\n,") . ')';
}

function checkTransfer(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$export = (string)file_get_contents(dirname(__DIR__) . '/admin/export.php');
$install = (string)file_get_contents(dirname(__DIR__) . '/install.php');
foreach ([false, true] as $stringify) {
    $source = new KoraTestSqlite('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_STRINGIFY_FETCHES => $stringify,
    ]);
    $target = new KoraTestSqlite('sqlite::memory:');
    $queries = [];
    foreach (['media_collections', 'media'] as $key) {
        checkTransfer(preg_match('/\'' . $key . '\'\s*=>\s*"(SELECT .*?FROM cms_' . $key . '[^"]*)"/s', $export, $parts) === 1, 'Export ' . $key);
        $queries[$key] = $parts[1];
        $ddl = mediaTransferTestSchema($install, 'cms_' . $key);
        $source->exec($ddl);
        $target->exec($ddl);
    }
    checkTransfer(!str_contains($queries['media'], 'media_revision'), 'Local revisions must not be exported');
    $source->exec("INSERT INTO cms_media_collections (id, name, slug, default_visibility) VALUES (1, 'Archiv', 'archiv', 'private');
        INSERT INTO cms_media (id, filename, mime_type, file_size, collection_id, uploaded_by, media_revision, visibility) VALUES
        (1, 'source.jpg', 'image/jpeg', 92, 1, 21, 28, 'public'),
        (2, 'local.png', 'image/png', 23, 1, 21, 3, 'public'),
        (3, 'public.jpg', 'image/jpeg', 45, 1, 21, 6, 'public'),
        (4, 'private.jpg', 'image/jpeg', 33, 1, 21, 2, 'private')");
    $target->exec("INSERT INTO cms_media_collections (id, name, slug) VALUES (1, 'Fotky', 'fotky');
        INSERT INTO cms_media (id, filename, mime_type, file_size, collection_id) VALUES (1, 'local.jpg', 'image/jpeg', 92, 1)");
    $data = [];
    foreach ($queries as $key => $query) {
        $data[$key] = $source->query($query)->fetchAll(PDO::FETCH_ASSOC);
    }
    $images = jsonTransferRows($data, 'media');
    $invalid = [
        ['visibility' => 'unknown'], ['visibility' => null], ['collection_id' => 999],
        ['license_url' => 'file:///local'], ['filename' => '../photo.jpg'], ['filename' => 'photo.php'],
        ['filename' => 'LOCAL.jpg'], ['file_size' => -1],
    ];
    foreach ($invalid as $i => $values) {
        $data['media'][] = $values + ['id' => 10 + $i, 'filename' => "test-$i.jpg"] + $images[3];
    }
    $target->beginTransaction();
    $report = importMediaCatalog($target, $data);
    checkTransfer(str_contains($report[1], 'přidáno 2, přeskočeno ' . (2 + count($invalid)) . '.'), 'Skip unsafe and conflicting media');
    checkTransfer(str_contains(importMediaCatalog($target, $data)[1], 'přidáno 0,'), 'Repeat import');
    $target->commit();
    $rows = $target->query('SELECT * FROM cms_media ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    checkTransfer(count($rows) === 3 && $rows[0]['filename'] === 'local.jpg', 'Local file retained');
    $photo = $rows[1];
    checkTransfer((int)$photo['id'] === 3 && (int)$photo['collection_id'] !== 1 && $photo['uploaded_by'] === null
        && (int)$photo['media_revision'] === 1, 'Local collection, revision and uploader');
    $collection = mediaCollectionById($target, (int)$photo['collection_id']);
    checkTransfer($collection && $collection['slug'] === 'archiv' && $collection['default_visibility'] === 'private', 'Match by collection');
    checkTransfer(jsonTransferPublicImage($target, $images, 3) === 3 && jsonTransferPublicImage($target, $images, 1) === null
        && jsonTransferPublicImage($target, $images, 4) === null, 'Public image identity');
    $target->beginTransaction();
    $data['media'] = [['id' => 30, 'filename' => 'extra.jpg'] + $images[3]];
    $data['media_collections'][0]['default_visibility'] = 'public';
    checkTransfer(str_contains(importMediaCatalog($target, $data)[1], 'přidáno 0,'), 'Conflicting collection settings');
    $data['media_collections'][] = $data['media_collections'][0];
    checkTransfer(str_contains(importMediaCatalog($target, $data)[1], 'přidáno 0,'), 'Ambiguous parent');
    $target->commit();

    checkTransfer(mediaPersistChange($target, $photo, 'caption = ?', ['Nová verze']), 'First writer');
    checkTransfer(!mediaPersistChange($target, $photo, 'caption = ?', ['Stará verze']) && !mediaPersistChange($target, $photo, ''), 'Late update/delete');
    $rolledBack = mediaCollectionWrite($target, (int)$collection['id'], mediaCollectionReview($collection), static function () use ($target): bool {
        $target->exec('DELETE FROM cms_media WHERE id = 3');
        return false;
    });
    checkTransfer(!$rolledBack && !$target->inTransaction()
        && $target->query('SELECT caption FROM cms_media WHERE id = 3')->fetchColumn() === 'Nová verze', 'Rollback on cancelled write');
}
echo "OK: Media transfer, identity and concurrent edits\n";
