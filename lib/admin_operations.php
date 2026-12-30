<?php

declare(strict_types=1);

/**
 * @param array{processed:int, remaining:int}|null $statistics
 * @return list<string>|null null znamená neznámý výsledek, prázdný seznam běh bez hlášených potíží.
 */
function adminCronIssues(string $json, ?string $lastRun, ?int $now = null, ?array &$statistics = null): ?array
{
    $statistics = null;
    $now ??= time();
    $timestamp = $lastRun === null ? null : koraOperationalCronTimestamp($lastRun, $now);
    $result = json_decode($json, false, 4);
    if ($timestamp === null || !is_object($result) || !is_string($result->at ?? null)
        || koraOperationalCronTimestamp($result->at, $now) !== $timestamp
        || !is_array($result->issues ?? null)) {
        return null;
    }
    $labels = [
        'publishing' => 'plánované publikování',
        'backup' => 'záloha databáze',
        'cleanup' => 'úklid starých záznamů',
        'reservations' => 'připomínky rezervací',
        'booking_expiry' => 'ukončování rezervací',
        'shop' => 'obchod',
        'shop_payments' => 'kontrola bankovních plateb',
        'shop_mail' => 'odesílání objednávek',
        'statistics' => 'přepočet návštěvnosti',
        'integrity' => 'kontrola integrity',
    ];
    $issues = [];
    foreach ($result->issues as $code) {
        if (!is_string($code) || !isset($labels[$code])) {
            return null;
        }
        $issues[] = $labels[$code];
    }
    if (property_exists($result, 'statistics')) {
        $batch = $result->statistics;
        if (!is_object($batch) || !is_int($batch->processed ?? null) || $batch->processed < 0 || $batch->processed > 7
            || !is_int($batch->remaining ?? null) || $batch->remaining < 1
            || ($batch->processed === 0) !== in_array('statistics', $result->issues, true)) {
            return null;
        }
        $statistics = ['processed' => $batch->processed, 'remaining' => $batch->remaining];
    }
    return array_values(array_unique($issues));
}

/** @return array{string,?string} */
function adminOperationalReading(mixed $check, string $key, int $maxAge, int $now): array
{
    $status = is_array($check) ? ($check['status'] ?? null) : null;
    $at = is_array($check) ? ($check[$key] ?? null) : null;
    $timestamp = is_string($at) ? koraOperationalCronTimestamp($at, $now) : null;
    if ($timestamp === null || !in_array($status, ['ok', 'stale'], true)) {
        return ['unknown', null];
    }
    if ($timestamp < $now - $maxAge) {
        return ['stale', $at];
    }
    return $status === 'ok' ? ['ok', $at] : ['unknown', null];
}

/**
 * @param array<string,mixed> $integrity
 * @return array{string,?string,bool}
 */
function adminIntegrityReading(array $integrity, int $now): array
{
    $status = $integrity['status'] ?? null;
    $at = null;
    if (in_array($status, ['ok', 'changed', 'stale'], true)) {
        $checkedAt = $integrity['checked_at'] ?? null;
        $changes = $integrity['changes'] ?? null;
        $validTime = is_int($checkedAt) && $checkedAt > 0 && $checkedAt <= $now;
        $validCount = is_int($changes) && $changes >= 0;
        if ($status === 'changed' && $validCount && $changes > 0 && !$validTime) {
            return ['Počet hlášených změn: ' . $changes . '. Čas kontroly nelze ověřit. Zkontrolujte rozdíly.', null, true];
        }
        if (!$validTime || !$validCount || ($status === 'ok' && $changes !== 0)
            || ($status === 'changed' && $changes === 0)) {
            $status = 'unknown';
        } elseif ($checkedAt < $now - 86400) {
            $status = 'stale';
        } elseif ($status === 'stale') {
            $status = 'unknown';
        }
        if ($status !== 'unknown') {
            $at = date(DATE_ATOM, $checkedAt);
        }
    }
    $text = match ($status) {
        'missing' => 'Chybí výchozí snímek. Po ověření souborů jej může vytvořit administrátor.',
        'pending' => 'Soubory zatím nebyly porovnány s aktuálním snímkem.',
        'invalid' => 'Snímek je poškozený. Ověřte soubory před jeho nahrazením.',
        'unreadable' => 'Snímek nelze přečíst. Prověřte privátní úložiště.',
        'ok' => 'Při poslední kontrole odpovídaly soubory snímku.',
        'changed' => 'Počet změn proti snímku: ' . $changes . '. Zkontrolujte rozdíly.',
        'stale' => 'Kontrola je starší než 24 hodin. Tehdejší počet změn: ' . $changes . '.',
        default => 'Výsledek kontroly nelze ověřit. Zkuste ruční porovnání.',
    };
    return [$text, $at, $status !== 'ok'];
}

/**
 * @param array<string,mixed> $checks
 * @param array<string,mixed> $integrity
 * @return list<array{label:string,text:string,at:?string,timeLabel:string,attention:bool}>
 */
function adminOperationalSummary(array $checks, array $integrity, string $cronResult, ?int $now = null): array
{
    $now ??= time();
    [$cronStatus, $lastRun] = adminOperationalReading(
        ($checks['database']['status'] ?? null) === 'ok' ? ($checks['cron'] ?? null) : null,
        'last_run',
        KORA_OPERATIONAL_CRON_AGE,
        $now
    );
    $issues = adminCronIssues($cronResult, $lastRun, $now, $statistics);
    $cron = match ($cronStatus) {
        'ok' => 'Poslední běh v uplynulých 24 hodinách.',
        'stale' => 'Poslední doložený běh je starší než 24 hodin. Ověřte plánování cronu.',
        default => 'Čas posledního běhu není znám. Ověřte plánování cronu.',
    };
    if ($issues === null && $lastRun !== null) {
        $cron .= ' Výsledek běhu není k dispozici.';
    } elseif ($issues === [] && $statistics === null) {
        $cron .= $cronStatus === 'stale' ? ' Při tomto běhu nebyly hlášeny potíže.' : ' Bez hlášených potíží.';
    } elseif ($issues !== null && $issues !== []) {
        $cron .= ' Prověřte: ' . implode(', ', $issues) . '.';
    }
    if ($statistics !== null) {
        $cron .= $statistics['processed'] > 0 ? ' Přepočet návštěvnosti probíhal.' : ' Přepočet návštěvnosti nepostoupil.';
        $cron .= ' Počet zpracovaných dní: ' . $statistics['processed']
            . '. Počet zbývajících dní: ' . $statistics['remaining'] . '.';
    }
    $storageReady = ($checks['storage']['status'] ?? null) === 'ok';
    [$backupStatus, $lastBackup] = adminOperationalReading(
        $storageReady ? ($checks['backup'] ?? null) : null,
        'last_backup',
        KORA_OPERATIONAL_BACKUP_AGE,
        $now
    );
    $backup = !$storageReady ? 'Prověřte přístup k privátnímu úložišti.' : match ($backupStatus) {
        'ok' => 'Dokončená denní záloha v uplynulých 48 hodinách.',
        'stale' => 'Poslední dokončená denní záloha je starší než 48 hodin.',
        default => 'Čas poslední dokončené denní zálohy nelze ověřit.',
    };
    [$files, $checkedAt, $checkFiles] = adminIntegrityReading($integrity, $now);
    return [
        [
            'label' => 'Plánované úlohy (cron)', 'text' => $cron, 'at' => $lastRun,
            'timeLabel' => 'Čas posledního běhu', 'attention' => $cronStatus !== 'ok' || $issues !== [],
        ],
        [
            'label' => 'Záloha databáze', 'text' => $backup, 'at' => $lastBackup,
            'timeLabel' => 'Čas zápisu zálohy', 'attention' => $backupStatus !== 'ok',
        ],
        [
            'label' => 'Integrita souborů', 'text' => $files, 'at' => $checkedAt,
            'timeLabel' => 'Čas porovnání', 'attention' => $checkFiles,
        ],
    ];
}

/**
 * @param array<string,mixed> $checks
 * @return list<array{label:string,text:string,at:?string,timeLabel:string,attention:bool}>
 */
function adminLoadOperationalSummary(array $checks, int $now, callable $logError): array
{
    $integrity = [];
    try {
        $integrity = integrityMonitoringState(dirname(__DIR__), koraStoragePath('integrity/snapshot.json'), $now);
    } catch (Throwable $exception) {
        $logError('operations_integrity', $exception);
    }

    $cronResult = '';
    if (($checks['database']['status'] ?? null) === 'ok' && isset($checks['cron']['last_run'])) {
        try {
            $cronResult = getSetting('cron_last_result', '');
        } catch (Throwable $exception) {
            $logError('operations_cron', $exception);
        }
    }
    return adminOperationalSummary($checks, $integrity, $cronResult, $now);
}
