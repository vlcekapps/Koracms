<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASE_URL', '');
require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/definitions.php';
require_once dirname(__DIR__) . '/lib/news_transfer.php';

function newsTransferCheck(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$export = (string)file_get_contents(dirname(__DIR__) . '/admin/export.php');
newsTransferCheck(preg_match('/\'news\'\s*=>\s*"([^"]+FROM cms_news)"/', $export, $query) === 1, 'Missing news export');
foreach ([true, false] as $stringify) {
    $db = new PDO('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_STRINGIFY_FETCHES => $stringify,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec("CREATE TABLE cms_news (id INTEGER PRIMARY KEY, title TEXT, slug TEXT UNIQUE, content TEXT,
        author_id INTEGER, status TEXT, created_at TEXT, updated_at TEXT, publish_at TEXT, unpublish_at TEXT,
        admin_note TEXT, meta_title TEXT, meta_description TEXT, deleted_at TEXT, preview_token TEXT DEFAULT '');
        CREATE TABLE cms_content_locks (entity_type TEXT, entity_id INTEGER);
        CREATE TABLE cms_revisions (entity_type TEXT, entity_id INTEGER);
        INSERT INTO cms_news VALUES (1,'Oznámení','oznameni','Zpráva',7,'published','2026-03-01 15:10:00',
          '2026-04-01 12:00:00','2030-10-04 10:00:00','2030-10-05 10:00:00','Interní','SEO','Popis',NULL,'private')");
    $row = $db->query($query[1])->fetch();
    newsTransferCheck(!array_key_exists('preview_token', $row) && $row['publish_at'] === '2030-10-04 10:00:00', 'Export leaked token or lost start');
    $db->exec("UPDATE cms_news SET id = 100;
        INSERT INTO cms_revisions VALUES ('news',3);
        INSERT INTO cms_content_locks VALUES ('news',4)");
    $legacy = ['id' => 2] + $row;
    unset($legacy['publish_at']);
    $rows = [$row, $legacy, ['id' => 3] + $row, ['id' => 4] + $row, ['id' => 100] + $row,
        ['id' => 5, 'deleted_at' => $row['created_at']] + $row, ['id' => 6, 'unpublish_at' => $row['publish_at']] + $row,
        ['id' => 7, 'content' => []] + $row, ['id' => 8] + $row, ['id' => '8'] + $row, ['id' => '9bad'] + $row,
        ['id' => 10, 'status' => 'pending', 'slug' => str_repeat('a', 255)] + $row,
        ['id' => 11, 'status' => 'draft', 'slug' => str_repeat('a', 255)] + $row];
    $db->beginTransaction();
    $messages = importNewsCatalog($db, ['news' => $rows]);
    $db->commit();
    $result = $db->query('SELECT * FROM cms_news ORDER BY id')->fetchAll();
    newsTransferCheck(array_map('intval', array_column($result, 'id')) === [1,2,5,10,11,100], 'Invalid, duplicate or locally used ids imported');
    newsTransferCheck($result[0]['status'] === 'published' && $result[0]['publish_at'] === $row['publish_at']
        && $result[0]['unpublish_at'] === $row['unpublish_at'] && $result[0]['slug'] === 'oznameni-2'
        && $result[0]['author_id'] === null && $result[0]['preview_token'] === '', 'Schedule or identity collision');
    newsTransferCheck($result[1]['status'] === 'draft' && count($messages) === 2, 'Legacy publication not flagged');
    newsTransferCheck($result[2]['deleted_at'] === $row['created_at'] && $result[3]['status'] === 'pending'
        && strlen($result[4]['slug']) === 255 && str_ends_with($result[4]['slug'], '-2'), 'Trash, moderation or long slug not preserved');
    $db->beginTransaction();
    importNewsCatalog($db, ['news' => $rows]);
    $db->commit();
    newsTransferCheck($db->query('SELECT * FROM cms_news ORDER BY id')->fetchAll() === $result, 'Repeated import changed existing news');
}
echo "News transfer self-test OK\n";
