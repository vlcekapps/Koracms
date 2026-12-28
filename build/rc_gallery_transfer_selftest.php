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
require_once dirname(__DIR__) . '/lib/gallery.php';
require_once dirname(__DIR__) . '/lib/gallery_transfer.php';

function galleryTransferTestSchema(string $install, string $table): string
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
    foreach (['gallery_albums', 'gallery_photos'] as $key) {
        checkTransfer(preg_match('/\'' . $key . '\'\s*=>\s*"(SELECT .*?FROM cms_' . $key . '[^"]*)"/s', $export, $parts) === 1, 'Export ' . $key);
        $queries[$key] = $parts[1];
        $ddl = galleryTransferTestSchema($install, 'cms_' . $key);
        $source->exec($ddl);
        $target->exec($ddl);
    }
    $source->exec("INSERT INTO cms_gallery_albums (id, name, slug, parent_id, cover_photo_id, status, is_published) VALUES
        (1,'Místní','cizi',NULL,NULL,'published',1),
        (2,'Podalbum','podalbum',4,12,'published',1),
        (3,'Bez rodiče','bez-rodice',1,NULL,'published',1),
        (4,'Skryté','skryte',NULL,12,'published',0),
        (5,'Čekající','cekajici',NULL,NULL,'pending',1),
        (6,'Koš','kos',NULL,NULL,'published',1),
        (7,'Smyčka','smycka',8,NULL,'published',1),
        (8,'Smyčka 2','smycka-2',7,NULL,'published',1),
        (9,'Kolize adresy','lokalni',NULL,NULL,'published',1),
        (10,'Veřejné','verejne',NULL,19,'published',1);
        UPDATE cms_gallery_albums SET deleted_at='2026-01-01 10:00:00' WHERE id=6;
        INSERT INTO cms_gallery_photos (id,album_id,filename,slug,status,is_published) VALUES
        (11,1,'cizi.png','cizi','published',1),
        (12,2,'hidden.jpg','obrazek','published',1),
        (13,3,'orphan.jpg','sirotek','published',1),
        (14,4,'taken.jpg','taken','published',1),
        (15,6,'trash.jpg','trash','published',1),
        (16,10,'LOCAL.jpg','local','published',1),
        (17,10,'removed.jpg','removed','published',1),
        (18,10,'pending.jpg','pending','pending',1),
        (19,10,'cover.jpg','cover','published',1),
        (20,10,'other.jpg','other','published',0),
        (21,10,'reserved.jpg','reserved','published',1),
        (22,10,'missing.jpg','missing','published',1);
        UPDATE cms_gallery_photos SET alt_text='Obálka', license_url='https://example.org/license', taken_at='2024-02-29' WHERE id=19;
        UPDATE cms_gallery_photos SET deleted_at='2026-01-01 10:00:00' WHERE id=17;
        UPDATE cms_gallery_photos SET taken_at='2025-02-29' WHERE id=22");
    $target->exec("INSERT INTO cms_gallery_albums (id,name,slug) VALUES (1,'Původní','lokalni');
        INSERT INTO cms_gallery_photos (id,album_id,filename,slug) VALUES (14,1,'local.jpg','puvodni');
        CREATE TABLE cms_redirects (old_path TEXT PRIMARY KEY);
        INSERT INTO cms_redirects VALUES ('/gallery/photo/reserved')");
    $data = [];
    foreach ($queries as $key => $query) {
        $data[$key] = $source->query($query)->fetchAll(PDO::FETCH_ASSOC);
    }
    checkTransfer(count($data['gallery_albums']) === 9 && count($data['gallery_photos']) === 11, 'Trash excluded');
    $data['gallery_albums'][] = ['id' => 51, 'name' => 'Starší album', 'cover_photo_id' => 14];
    $data['gallery_photos'][] = ['id' => 60, 'filename' => 'legacy.jpg', 'album_id' => 51];
    $data['gallery_albums'][] = ['id' => 61, 'name' => 'První'];
    $data['gallery_albums'][] = ['id' => '61', 'name' => 'Druhé'];
    $data['gallery_albums'][] = ['id' => 62, 'parent_id' => '1a', 'name' => 'Neplatné'];
    $data['gallery_photos'][] = ['id' => 63, 'filename' => 'legacy-other.jpg', 'album_id' => '10a'];
    $target->beginTransaction();
    $messages = importGalleryCatalog($target, $data);
    checkTransfer(str_contains(implode(' ', $messages), 'skryté ke kontrole: 2.'), 'Legacy records flagged');
    checkTransfer(str_contains(importGalleryCatalog($target, $data)[0], 'přidáno alb: 0, fotografií: 0,'), 'Repeat import');
    $target->commit();
    $albums = $target->query('SELECT * FROM cms_gallery_albums ORDER BY id')->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    $photos = $target->query('SELECT * FROM cms_gallery_photos ORDER BY id')->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    checkTransfer(array_keys($albums) === [1,2,4,5,10,51] && array_keys($photos) === [12,14,18,19,20,60], 'No cycles or collisions');
    checkTransfer($albums[1]['name'] === 'Původní' && $photos[14]['filename'] === 'local.jpg', 'Local rows unchanged');
    checkTransfer((int)$albums[2]['parent_id'] === 4 && (int)$albums[2]['cover_photo_id'] === 12
        && $albums[4]['cover_photo_id'] === null && $albums[51]['cover_photo_id'] === null, 'Parent order and cover ownership');
    checkTransfer(!galleryHasPublicAncestors($target, 4) && galleryHasPublicAncestors($target, 10), 'Hidden branch');
    checkTransfer($albums[5]['status'] === 'pending' && !$albums[5]['is_published'] && !$albums[51]['is_published']
        && !$photos[18]['is_published'] && !$photos[20]['is_published'] && !$photos[60]['is_published'], 'No accidental publication');
    checkTransfer((int)$albums[10]['cover_photo_id'] === 19 && $photos[19]['alt_text'] === 'Obálka'
        && $photos[19]['license_url'] === 'https://example.org/license' && $photos[19]['taken_at'] === '2024-02-29', 'Photo metadata');
    foreach (['albums', 'photos'] as $type) {
        $unique = $type === 'albums' ? 'uniqueGalleryAlbumSlug' : 'uniqueGalleryPhotoSlug';
        $long = $unique($target, str_repeat('ä', 255));
        $target->exec("UPDATE cms_gallery_$type SET slug = '$long' WHERE id = " . ($type === 'albums' ? 1 : 14));
        $next = $unique($target, $long);
        checkTransfer(strlen($long) === 255 && strlen($next) === 255 && str_ends_with($next, '-2'), 'Bounded slug suffix');
    }
}
echo "OK: Gallery visibility, tree, covers, legacy data, metadata and local identity\n";
