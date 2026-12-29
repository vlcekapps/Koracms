<?php

declare(strict_types=1);

/**
 * @return list<string>|null null znamená neznámý výsledek, prázdný seznam běh bez hlášených potíží.
 */
function adminCronIssues(string $json, ?string $lastRun): ?array
{
    $result = json_decode($json, false, 4);
    if ($lastRun === null || !is_object($result) || !is_string($result->at ?? null)
        || koraOperationalCronTimestamp($result->at, PHP_INT_MAX) !== strtotime($lastRun)
        || !is_array($result->issues ?? null)) {
        return null;
    }
    $labels = [
        'publishing' => 'plánované publikování',
        'backup' => 'záloha databáze',
        'cleanup' => 'úklid starých záznamů',
        'reservations' => 'připomínky rezervací',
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
    return array_values(array_unique($issues));
}

/**
 * @param array{database:array{status:string},storage:array{status:string},cron:array{status:string,last_run?:string},backup:array{status:string,last_backup?:string}} $checks
 * @param array{status:string,checked_at?:int,changes?:int} $integrity
 * @return list<array{label:string,text:string,at:?string,attention:bool}>
 */
function adminOperationalSummary(array $checks, array $integrity, string $cronResult): array
{
    $lastRun = $checks['cron']['last_run'] ?? null;
    $issues = adminCronIssues($cronResult, $lastRun);
    $cron = match ($checks['cron']['status']) {
        'ok' => 'Poslední běh v uplynulých 24 hodinách.',
        'stale' => 'Přes 24 hodin bez dokončeného běhu. Ověřte plánování cronu.',
        default => 'Čas posledního běhu není znám. Ověřte plánování cronu.',
    };
    if ($issues === null && $lastRun !== null) {
        $cron .= ' Výsledek běhu není k dispozici.';
    } elseif ($issues !== null) {
        $cron .= $issues === [] ? ' Bez hlášených potíží.' : ' Prověřte: ' . implode(', ', $issues) . '.';
    }
    $backup = $checks['storage']['status'] !== 'ok' ? 'Prověřte přístup k privátnímu úložišti.' : match ($checks['backup']['status']) {
        'ok' => 'Dokončená denní záloha v uplynulých 48 hodinách.',
        'stale' => 'Poslední dokončená denní záloha je starší než 48 hodin.',
        default => 'Dokončená denní záloha zatím nebyla nalezena.',
    };
    $files = match ($integrity['status']) {
        'missing' => 'Chybí výchozí snímek. Po ověření souborů jej může vytvořit administrátor.',
        'pending' => 'Porovnání s aktuálním snímkem proběhne při dalším běhu cronu.',
        'invalid' => 'Snímek je poškozený. Ověřte soubory před jeho nahrazením.',
        'unreadable' => 'Snímek nelze přečíst. Prověřte privátní úložiště.',
        'ok' => 'Při poslední kontrole odpovídaly soubory snímku.',
        'changed' => 'Počet změn proti snímku: ' . $integrity['changes'] . '. Zkontrolujte rozdíly.',
        'stale' => 'Kontrola je starší než 24 hodin. Tehdejší počet změn: ' . $integrity['changes'] . '.',
        default => 'Kontrola se nezdařila. Zkuste ruční porovnání.',
    };
    return [
        [
            'label' => 'Plánované úlohy (cron)', 'text' => $cron, 'at' => $lastRun,
            'attention' => $checks['cron']['status'] !== 'ok' || $issues !== [],
        ],
        [
            'label' => 'Záloha databáze', 'text' => $backup, 'at' => $checks['backup']['last_backup'] ?? null,
            'attention' => $checks['storage']['status'] !== 'ok' || $checks['backup']['status'] !== 'ok',
        ],
        [
            'label' => 'Integrita souborů', 'text' => $files,
            'at' => isset($integrity['checked_at']) ? date(DATE_ATOM, $integrity['checked_at']) : null,
            'attention' => !in_array($integrity['status'], ['ok', 'missing', 'pending'], true),
        ],
    ];
}
