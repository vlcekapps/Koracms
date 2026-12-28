<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASE_URL', '');
require_once __DIR__ . '/test_sqlite.php';
require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/message_transfer.php';

function messageTransferTestSchema(string $install, string $table): string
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
checkTransfer(!preg_match('/FROM cms_contact\b/i', $export), 'No contact messages');
foreach ([false, true] as $stringify) {
    $source = new KoraTestSqlite('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_STRINGIFY_FETCHES => $stringify,
    ]);
    $target = new KoraTestSqlite('sqlite::memory:');
    $queries = [];
    foreach (['chat_topics', 'contact_topics', 'chat', 'chat_replies', 'chat_history'] as $key) {
        checkTransfer(preg_match('/\'' . $key . '\'\s*=>\s*"(SELECT .*?FROM cms_' . $key . '[^"]*)"/s', $export, $parts) === 1, 'Export ' . $key);
        $queries[$key] = $parts[1];
        $ddl = messageTransferTestSchema($install, 'cms_' . $key);
        $source->exec($ddl);
        $target->exec($ddl);
    }
    $source->exec("INSERT INTO cms_chat_topics (name, slug) VALUES ('Dotazy', 'dotazy');
        INSERT INTO cms_contact_topics (name, slug, recipient_email) VALUES ('Redakce', 'redakce', 'press@example.org');
        INSERT INTO cms_chat (id, topic_id, name, message, public_visibility, approved_by_user_id, is_pinned, pinned_by_user_id)
        VALUES (11, 1, 'Jan', 'Dotaz', 'approved', 8, 1, 8);
        INSERT INTO cms_chat_replies (chat_id, name, message, status, approved_by_user_id) VALUES (11, 'Eva', 'Text', 'approved', 8);
        INSERT INTO cms_chat_history (chat_id, actor_user_id, message) VALUES (11, 8, 'Schválení')");
    $target->exec("INSERT INTO cms_chat_topics (name, slug) VALUES ('Akce', 'akce');
        INSERT INTO cms_contact_topics (name, slug, recipient_email) VALUES ('Info', 'info', 'info@example.org');
        INSERT INTO cms_chat (name, message) VALUES ('Adam', 'Místní zpráva');
        INSERT INTO cms_chat_replies (chat_id, name, message) VALUES (1, 'Jan', 'Místní odpověď');
        INSERT INTO cms_chat_history (chat_id, message) VALUES (1, 'Místní historie')");
    $data = [];
    foreach ($queries as $key => $query) {
        $data[$key] = $source->query($query)->fetchAll(PDO::FETCH_ASSOC);
    }
    $target->beginTransaction();
    importMessageCatalog($target, $data);
    importMessageCatalog($target, $data);
    $thread = $target->query('SELECT c.*, t.slug FROM cms_chat c JOIN cms_chat_topics t ON c.topic_id = t.id WHERE c.id = 11')->fetch(PDO::FETCH_ASSOC);
    checkTransfer($thread && $thread['slug'] === 'dotazy' && $thread['approved_by_user_id'] === null
        && $thread['pinned_by_user_id'] === null && (int)$thread['is_pinned'] === 1, 'Topic remapping and local accounts');
    checkTransfer((int)$target->query('SELECT COUNT(*) FROM cms_chat_replies WHERE chat_id = 11 AND approved_by_user_id IS NULL')->fetchColumn() === 1
        && (int)$target->query('SELECT COUNT(*) FROM cms_chat_history WHERE chat_id = 11 AND actor_user_id IS NULL')->fetchColumn() === 1,
        'Child IDs may collide, replay must not merge or duplicate');
    $bad = $data;
    $bad['chat_topics'][0]['name'] = 'Změna';
    $bad['contact_topics'][0]['recipient_email'] = 'other@example.org';
    $bad['contact_topics'][] = ['id' => 3, 'name' => 'Neplatný', 'recipient_email' => 'bad'];
    $bad['chat'][0]['id'] = 12;
    importMessageCatalog($target, $bad);
    checkTransfer((int)$target->query('SELECT COUNT(*) FROM cms_contact_topics')->fetchColumn() === 2
        && $target->query("SELECT recipient_email FROM cms_contact_topics WHERE slug = 'redakce'")->fetchColumn() === 'press@example.org',
        'Conflicting contact slug cannot reroute the form');
    $duplicate = $data['chat'][0];
    $duplicate['id'] = 13;
    importMessageCatalog($target, ['chat_topics' => $data['chat_topics'], 'chat' => [$duplicate, $duplicate]]);
    $target->exec("INSERT INTO cms_chat_history (chat_id, message) VALUES (14, 'Historie')");
    $other = ['name' => 'Jan', 'message' => 'Text', 'public_visibility' => 'approved'];
    importMessageCatalog($target, [
        'chat' => [
            ['id' => 14] + $other,
            ['id' => 15, 'topic_id' => 1] + $other,
            ['id' => 16, 'conversation_type' => 'public', 'reference_code' => 'CHT-20260101-AAAA'] + $other,
            ['id' => 17] + $other,
        ],
        'chat_replies' => [['chat_id' => 16] + $other, ['chat_id' => 17] + $other],
    ]);
    checkTransfer((int)$target->query('SELECT COUNT(*) FROM cms_chat WHERE id BETWEEN 12 AND 15')->fetchColumn() === 0,
        'Skip conflicting, ambiguous, orphaned and missing associations');
    checkTransfer((int)$target->query("SELECT COUNT(*) FROM cms_chat WHERE id = 16 AND conversation_type = 'support' AND public_visibility = 'hidden'")->fetchColumn() === 1
        && (int)$target->query('SELECT COUNT(*) FROM cms_chat_replies WHERE chat_id = 16')->fetchColumn() === 0, 'Reference stays private');
    checkTransfer((int)$target->query("SELECT COUNT(*) FROM cms_chat WHERE id = 17 AND conversation_type = 'public' AND topic_id IS NULL")->fetchColumn() === 1
        && (int)$target->query('SELECT COUNT(*) FROM cms_chat_replies WHERE chat_id = 17')->fetchColumn() === 1, 'Legacy thread and reply');
    $long = str_repeat('a', 255);
    $slug = uniqueMessageTopicSlug($target, false, $long, null);
    $target->prepare("INSERT INTO cms_chat_topics (name, slug) VALUES ('Test', ?)")->execute([$slug]);
    checkTransfer(strlen($slug) === 150 && uniqueMessageTopicSlug($target, false, $long, null) === str_repeat('a', 148) . '-2', 'Suffix fits column');
    $target->rollBack();
}
echo "OK: message catalog transfer\n";
