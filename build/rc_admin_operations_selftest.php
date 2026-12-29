<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/lib/operational_health.php';
require_once dirname(__DIR__) . '/lib/admin_operations.php';

function operationsAssert(bool $ok, string $test): void
{
    if (!$ok) {
        throw new RuntimeException($test);
    }
}

$at = '2026-09-11T08:30:00+02:00';
$checks = [
    'database' => ['status' => 'ok'], 'storage' => ['status' => 'ok'],
    'cron' => ['status' => 'ok', 'last_run' => $at],
    'backup' => ['status' => 'ok', 'last_backup' => $at],
];
$files = ['status' => 'ok', 'checked_at' => strtotime($at), 'changes' => 0];
$report = static fn (array $issues): string => json_encode(['at' => $at, 'issues' => $issues], JSON_THROW_ON_ERROR);
operationsAssert(adminCronIssues($report([]), '2026-09-11T06:30:00+00:00') === []
    && adminCronIssues(str_replace('[]', '{}', $report([])), $at) === null, 'Časová pásma CLI a webu nebo tvar seznamu');
$normal = adminOperationalSummary($checks, $files, $report([]));
operationsAssert(array_column($normal, 'attention') === [false, false, false] && $normal[0]['at'] === $at
    && str_contains($normal[0]['text'], 'Bez hlášených potíží'), 'Běžný provoz');
foreach (['', '{}', $report(['raw private text']), $report([['nested']]), str_replace('08:30', '08:29', $report([]))] as $input) {
    $unknown = adminOperationalSummary($checks, $files, $input);
    operationsAssert($unknown[0]['attention'] && str_contains($unknown[0]['text'], 'není k dispozici')
        && !str_contains($unknown[0]['text'], 'private'), 'Neznámý nebo nesouvisející výsledek');
}
$bad = adminOperationalSummary($checks, ['status' => 'changed', 'changes' => 3], $report(['backup', 'cleanup', 'cleanup']));
operationsAssert(array_column($bad, 'attention') === [true, false, true]
    && substr_count($bad[0]['text'], 'úklid') === 1 && str_contains($bad[0]['text'], 'záloha databáze')
    && str_contains($bad[2]['text'], '3'), 'Aktuální záloha nezakrývá chybu posledního běhu');
operationsAssert(adminCronIssues($report(['shop_payments', 'shop_mail']), $at) === [
    'kontrola bankovních plateb', 'odesílání objednávek',
], 'Rozlišení chyb obchodu bez čísel objednávek');
$checks['cron']['status'] = 'stale';
$checks['backup']['status'] = 'stale';
$stale = adminOperationalSummary($checks, ['status' => 'stale', 'changes' => 0], $report([]));
operationsAssert(array_column($stale, 'attention') === [true, true, true], 'Stará ověření');
$checks['cron'] = ['status' => 'unknown'];
$checks['backup'] = ['status' => 'unknown'];
$checks['storage']['status'] = 'fail';
$none = adminOperationalSummary($checks, ['status' => 'missing'], $report(['shop']));
operationsAssert(array_column($none, 'at') === [null, null, null] && !str_contains($none[0]['text'], 'obchod')
    && str_contains($none[1]['text'], 'úložišti') && str_contains($none[2]['text'], 'snímek'), 'První instalace');
echo "OK: provozní přehled, stav cronu a ochrana detailů.\n";
