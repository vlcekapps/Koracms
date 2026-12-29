<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/lib/migration.php';
require_once dirname(__DIR__) . '/lib/json_transfer.php';

$check = static function (bool $valid, string $test): void {
    if (!$valid) {
        throw new RuntimeException('Migration: ' . $test);
    }
};
$ordered = ['4.0.1', '5.0.0-beta.1', '5.0.0-rc', '5.0.0-rc.2', '5.0.0-rc.10', '5.0.0-rc.a', '5.0.0', '5.0.1'];
foreach ($ordered as $i => $left) {
    foreach ($ordered as $j => $right) {
        $check(koraReleaseCompare($left, $right) === ($i <=> $j), $left . ' / ' . $right);
    }
}
$target = '5.0.0-rc.2';
$id = str_repeat('a', 32);
$legacy = ['version' => '', 'attempt' => ''];
$done = ['version' => $target, 'attempt' => 'done:' . $target . ':' . $id];
$started = ['version' => $target, 'attempt' => 'started:' . $target . ':' . $id];
foreach ([$legacy, ['version' => '4.0.1', 'attempt' => ''], $started] as $pending) {
    $result = migrationAssessment($target, $pending);
    $check($result['can_run'] && $result['attention'], 'Legacy, outdated or interrupted');
}
foreach ([$done, ['version' => $target, 'attempt' => '']] as $current) {
    $result = migrationAssessment($target, $current);
    $check($result['can_run'] && !$result['attention'], 'Current database');
}
foreach (['', '0.0.0', '0.1', '5.0.0-rc.02', '5.0.0-', 'v5.0.1', "1.0.0\n", '<script>'] as $invalid) {
    $check(!migrationAssessment($invalid, $legacy)['can_run'], 'Invalid package');
    $check(koraReleaseCompare($invalid, $target) === null, 'Invalid comparison');
}
foreach ([
    null,
    ['version' => '5.0.0', 'attempt' => ''],
    ['version' => 'bad', 'attempt' => ''],
    ['version' => '4.0.1', 'attempt' => 'started:5.0.0-rc.10:' . $id],
    ['version' => $target, 'attempt' => 'started:' . $target],
    ['version' => '', 'attempt' => 'unknown:' . $target . ':' . $id],
] as $blocked) {
    $result = migrationAssessment($target, $blocked);
    $check(!$result['can_run'] && $result['attention'] && !str_contains($result['message'], $id), 'Unsafe or unavailable state');
}
$post = ['migration_review' => migrationReview($target, $done), 'confirm_migration_backup' => '1'];
$check(migrationReviewStatus($target, $done, $post) === 200, 'Current review');
$check(migrationReviewStatus('5.0.0', $done, $post) === 409, 'Changed files');
$check(migrationReviewStatus($target, $started, $post) === 409, 'Different run');
$check(migrationReviewStatus($target, $done, ['migration_review' => []] + $post) === 409, 'Unexpected review type');
foreach ([null, '0', 1, ['1']] as $value) {
    $check(migrationReviewStatus($target, $done, ['confirm_migration_backup' => $value] + $post) === 422, 'Missing confirmation');
}
$check(jsonTransferSettings([
    ['key' => 'migration_version', 'value' => $target],
    ['key' => 'migration_attempt', 'value' => $done['attempt']],
]) === [], 'Site-specific migration state in JSON');
echo "Migration preflight, confirmation and version ordering OK.\n";
