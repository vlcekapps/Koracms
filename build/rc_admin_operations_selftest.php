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

final class OperationsFixture
{
    public static ?array $integrity = null;
    public static ?string $result = null;
    public static int $reads = 0;
}

function koraStoragePath(string $path): string
{
    operationsAssert($path === 'integrity/snapshot.json', 'Neočekávaná cesta.');
    return 'private/snapshot.json';
}

function integrityMonitoringState(string $root, string $snapshot, int $now): array
{
    if (OperationsFixture::$integrity === null) {
        throw new RuntimeException($snapshot);
    }
    return OperationsFixture::$integrity;
}

function getSetting(string $key, string $default): string
{
    OperationsFixture::$reads++;
    operationsAssert($key === 'cron_last_result' && $default === '', 'Neočekávané čtení nastavení.');
    if (OperationsFixture::$result === null) {
        throw new RuntimeException('private: výpadek nastavení');
    }
    return OperationsFixture::$result;
}

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$at = '2026-09-11T08:30:00+02:00';
$now = strtotime($at);
$checks = [
    'database' => ['status' => 'ok'], 'storage' => ['status' => 'ok'],
    'cron' => ['status' => 'ok', 'last_run' => $at],
    'backup' => ['status' => 'ok', 'last_backup' => $at],
];
$files = ['status' => 'ok', 'checked_at' => strtotime($at), 'changes' => 0];
$report = static fn (array $issues): string => json_encode(['at' => $at, 'issues' => $issues], JSON_THROW_ON_ERROR);
operationsAssert(adminCronIssues($report([]), '2026-09-11T06:30:00+00:00', $now) === []
    && adminCronIssues(str_replace('[]', '{}', $report([])), $at, $now) === null
    && adminCronIssues($report([]), $at, $now - 1) === null
    && adminCronIssues($report([]), '2026-09-11 06:30 UTC', $now) === null, 'Časová pásma, neplatný čas nebo tvar seznamu');
$normal = adminOperationalSummary($checks, $files, $report([]), $now);
$progress = static fn (mixed $processed, mixed $remaining, array $issues = []): string => json_encode(
    ['at' => $at, 'issues' => $issues, 'statistics' => compact('processed', 'remaining')], JSON_THROW_ON_ERROR
);
$pending = adminOperationalSummary($checks, $files, $progress(7, 37), $now)[0];
operationsAssert(!$pending['attention'] && str_contains($pending['text'], 'zpracovaných dní: 7')
    && str_contains($pending['text'], 'zbývajících dní: 37') && !str_contains($pending['text'], 'Prověřte'),
    'Běžná dávka není chybou cronu.');
$partial = adminOperationalSummary($checks, $files, $progress(7, 3, ['backup']), $now)[0];
operationsAssert($partial['attention'] && str_contains($partial['text'], 'záloha databáze')
    && str_contains($partial['text'], 'zbývajících dní: 3'), 'Postup nesmí zakrýt chybu jiné úlohy.');
$stuck = adminOperationalSummary($checks, $files, $progress(0, 3, ['statistics']), $now)[0];
operationsAssert($stuck['attention'] && str_contains($stuck['text'], 'Prověřte: přepočet návštěvnosti')
    && str_contains($stuck['text'], 'nepostoupil'), 'Dávka bez pokroku.');
foreach ([$progress(0, 4), $progress(8, 3), $progress(7, 'private'), $progress(7, -1), $progress(7, 2, ['statistics'])] as $invalidBatch) {
    $unknownBatch = adminOperationalSummary($checks, $files, $invalidBatch, $now)[0];
    operationsAssert($unknownBatch['attention'] && !str_contains($unknownBatch['text'], 'private')
        && str_contains($unknownBatch['text'], 'není k dispozici'), 'Neověřené údaje o přepočtu.');
}
operationsAssert(array_column($normal, 'attention') === [false, false, false] && $normal[0]['at'] === $at
    && array_column($normal, 'timeLabel') === ['Čas posledního běhu', 'Čas zápisu zálohy', 'Čas porovnání']
    && str_contains($normal[0]['text'], 'Bez hlášených potíží'), 'Běžný provoz');
foreach (['', '{}', $report(['raw private text']), $report([['nested']]), str_replace('08:30', '08:29', $report([]))] as $input) {
    $unknown = adminOperationalSummary($checks, $files, $input, $now);
    operationsAssert($unknown[0]['attention'] && str_contains($unknown[0]['text'], 'není k dispozici')
        && !str_contains($unknown[0]['text'], 'private'), 'Neznámý nebo nesouvisející výsledek');
}
$bad = adminOperationalSummary($checks, ['status' => 'changed', 'changes' => 3], $report(['backup', 'cleanup', 'cleanup']), $now);
operationsAssert(array_column($bad, 'attention') === [true, false, true]
    && substr_count($bad[0]['text'], 'úklid') === 1 && str_contains($bad[0]['text'], 'záloha databáze')
    && str_contains($bad[2]['text'], '3') && $bad[2]['at'] === null, 'Aktuální záloha nezakrývá chybu posledního běhu');
operationsAssert(adminCronIssues($report(['shop_payments', 'shop_mail']), $at, $now) === [
    'kontrola bankovních plateb', 'odesílání objednávek',
], 'Rozlišení chyb obchodu bez čísel objednávek');
operationsAssert(adminCronIssues($report(['reservations', 'booking_expiry']), $at, $now) === [
    'připomínky rezervací', 'ukončování rezervací',
], 'Oddělení připomínek a ukončování rezervací');
$earlier = ['checked_at' => $now - 3600] + $files;
$rows = adminOperationalSummary($checks, $earlier, $report(['backup', 'integrity', 'booking_expiry']), $now);
operationsAssert(array_column($rows, 'attention') === [true, false, false] && $rows[1] === $normal[1]
    && $rows[2]['at'] === date(DATE_ATOM, $now - 3600) && str_contains($rows[0]['text'], 'kontrola integrity')
    && str_contains($rows[0]['text'], 'ukončování rezervací'), 'Chyby úloh nemění dříve doložené výsledky');
$changed = adminOperationalSummary($checks, ['status' => 'changed', 'changes' => 2] + $files, $report([]), $now);
operationsAssert(array_column($changed, 'attention') === [false, false, true]
    && $changed[2]['at'] === date(DATE_ATOM, $now) && str_contains($changed[2]['text'], '2'),
    'Běh bez hlášených potíží nezakryje nalezené změny');

foreach ([[], ['status' => 'ok'], ['status' => 'ok', 'changes' => 0], ['status' => 'ok', 'checked_at' => $now],
    ['status' => 'ok', 'checked_at' => $now, 'changes' => 1], ['status' => 'changed', 'checked_at' => $now, 'changes' => 0],
    ['status' => 'stale', 'checked_at' => $now, 'changes' => 0], ['status' => 'changed', 'changes' => 'private'],
    ['status' => 'invalid', 'checked_at' => $now], ['status' => 'pending', 'checked_at' => $now],
    ['checked_at' => $now + 1] + $files, ['checked_at' => 0] + $files, ['checked_at' => 'private'] + $files,
    ['changes' => -1] + $files, ['changes' => '0'] + $files] as $partial) {
    $row = adminOperationalSummary($checks, $partial, $report([]), $now)[2];
    operationsAssert($row['attention'] && $row['at'] === null && !str_contains($row['text'], 'odpovídaly')
        && !str_contains($row['text'], 'private'), 'Neúplná nebo rozporná integrita');
}
foreach ([[], ['cron' => ['status' => 'ok'], 'backup' => ['status' => 'ok']] + $checks,
    ['database' => ['status' => 'fail'], 'storage' => ['status' => 'fail']] + $checks,
    ['cron' => ['status' => 'ok', 'last_run' => []], 'backup' => ['status' => 'ok', 'last_backup' => 'private']] + $checks,
    ['cron' => ['status' => 'unknown', 'last_run' => $at], 'backup' => ['status' => 'unknown', 'last_backup' => $at]] + $checks,
] as $partial) {
    $rows = adminOperationalSummary($partial, $files, $report([]), $now);
    operationsAssert(array_column($rows, 'attention') === [true, true, false] && $rows[0]['at'] === null
        && $rows[1]['at'] === null && !str_contains($rows[0]['text'], 'Bez hlášených')
        && !str_contains($rows[1]['text'], 'v uplynulých'), 'Chybějící údaje nesmějí vytvořit potvrzení');
}
$future = adminOperationalSummary($checks, $files, $report([]), $now - 1);
operationsAssert(array_column($future, 'at') === [null, null, null]
    && array_column($future, 'attention') === [true, true, true], 'Budoucí údaje včetně shodného výsledku cronu');
foreach ([86400 => [false, false, false], 86401 => [true, false, true],
    172800 => [true, false, true], 172801 => [true, true, true]] as $age => $attention) {
    $rows = adminOperationalSummary($checks, $files, $report([]), $now + $age);
    operationsAssert(array_column($rows, 'attention') === $attention, 'Přesná hranice stáří: ' . $age);
}

$errors = [];
$log = static function (string $section, Throwable $error) use (&$errors): void {
    $errors[] = $section;
};
OperationsFixture::$result = $report([]);
$rows = adminLoadOperationalSummary($checks, $now, $log);
operationsAssert(array_column($rows, 'attention') === [false, false, true]
    && !str_contains(json_encode($rows, JSON_THROW_ON_ERROR), 'private'), 'Výpadek integrity nesmí skrýt cron a zálohu');
OperationsFixture::$integrity = $files;
OperationsFixture::$result = null;
$rows = adminLoadOperationalSummary($checks, $now, $log);
operationsAssert(array_column($rows, 'attention') === [true, false, false] && $rows[0]['at'] === $at
    && !str_contains(json_encode($rows, JSON_THROW_ON_ERROR), 'private')
    && $errors === ['operations_integrity', 'operations_cron'], 'Výpadek výsledku neodstraní čas běhu ani ostatní kontroly');
$rows = adminLoadOperationalSummary(['database' => ['status' => 'fail']] + $checks, $now, $log);
operationsAssert(OperationsFixture::$reads === 2 && $rows[0]['at'] === null && $rows[1] === $normal[1]
    && $rows[2] === $normal[2], 'Po výpadku databáze již nečíst výsledek cronu');

$checks['cron']['status'] = 'stale';
$checks['backup']['status'] = 'stale';
$stale = adminOperationalSummary($checks, ['status' => 'stale'] + $files, $report([]), $now + 172801);
operationsAssert(array_column($stale, 'attention') === [true, true, true] && $stale[0]['at'] === $at
    && str_contains($stale[0]['text'], 'Při tomto běhu') && $stale[1]['at'] === $at
    && str_contains($stale[2]['text'], 'starší'), 'Stará ověření');
$checks['cron'] = ['status' => 'unknown'];
$checks['backup'] = ['status' => 'unknown'];
$checks['storage']['status'] = 'fail';
$none = adminOperationalSummary($checks, ['status' => 'missing'], $report(['shop']), $now);
operationsAssert(array_column($none, 'at') === [null, null, null] && !str_contains($none[0]['text'], 'obchod')
    && str_contains($none[1]['text'], 'úložišti') && str_contains($none[2]['text'], 'snímek'), 'První instalace');
restore_error_handler();
echo "OK: provozní přehled, stav cronu a ochrana detailů.\n";
