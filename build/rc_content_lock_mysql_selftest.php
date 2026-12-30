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

// Connection-local shadows only; never edit a site's locks or read its editors.
$ddl = koraSqlCreateTableStatement($pdo, 'cms_content_locks');
$check(str_starts_with($ddl, 'CREATE TABLE `cms_content_locks`'), 'Unexpected table definition');
$pdo->exec('CREATE TEMPORARY TABLE ' . substr($ddl, strlen('CREATE TABLE ')));
$pdo->exec('CREATE TEMPORARY TABLE cms_users (
    id INT PRIMARY KEY, nickname VARCHAR(100), first_name VARCHAR(100), last_name VARCHAR(100), email VARCHAR(100)
)');
$pdo->exec("INSERT INTO cms_users VALUES (21, '', NULL, NULL, 'editor@example.test'), (22, 'Anna', NULL, NULL, NULL)");
$pdo->exec('SET timestamp = 1800000000');
$state = static fn (): array => $pdo->query("SELECT * FROM cms_content_locks WHERE entity_type = 'page' AND entity_id = 1")->fetch();

$_SESSION['cms_user_id'] = 21;
$check(acquireContentLock('page', 1) === null, 'First editor');
$original = $state();
$check((int)$original['user_id'] === 21 && refreshContentLock('page', 1), 'Unchanged timestamp is a successful refresh');
$pdo->exec('SET timestamp = 1800000060');
$check(acquireContentLock('page', 1) === null, 'Second tab');
$renewed = $state();
$check($original['locked_at'] === $renewed['locked_at'] && $original['expires_at'] < $renewed['expires_at'], 'Renewal must preserve start time');

$_SESSION['cms_user_id'] = 22;
$pdo->exec('SET timestamp = 1800000090');
$warning = acquireContentLock('page', 1);
$check(($warning['locked_by'] ?? '') === 'jiný redaktor', 'Never fall back to a private email address');
$check(!refreshContentLock('page', 1), 'Cannot renew another lock');
releaseContentLock('page', 1);
$check($state() === $renewed, 'Contender must not replace, renew or release the active lock');
$check(acquireContentLock('article', 1) === null && refreshContentLock('article', 1), 'Independent content types');

$pdo->exec('SET timestamp = 1800000960');
$_SESSION['cms_user_id'] = 21;
$check(!refreshContentLock('page', 1), 'Expired heartbeat cannot resurrect a lock');
$_SESSION['cms_user_id'] = 22;
$check(acquireContentLock('page', 1) === null && (int)$state()['user_id'] === 22, 'Take over exactly at expiry');
$_SESSION['cms_user_id'] = 21;
$check((acquireContentLock('page', 1)['locked_by'] ?? '') === 'Anna', 'Report new owner');
$check(!refreshContentLock('page', 1), 'Stale editor cannot take it back');
$_SESSION['cms_user_id'] = 22;
releaseContentLock('page', 1);
$check(!refreshContentLock('page', 1), 'Released lock must stay released');

echo "Content locks OK: ownership, concurrent tabs, renewal, expiry, release, private identity\n";
