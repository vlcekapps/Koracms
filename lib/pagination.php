<?php

// Sdílený stránkovací helper – extrahuje opakující se logiku z výpisových modulů

/**
 * Vypočítá stránkovací parametry z GET požadavku.
 *
 * @param array<int|string, mixed> $countParams
 * @return array{perPage: int, total: int, totalPages: int, page: int, offset: int}
 */
function paginate(PDO $pdo, string $countQuery, array $countParams, int $perPage = 10): array
{
    $stmt = $pdo->prepare($countQuery);
    $stmt->execute($countParams);
    return paginateArray((int)$stmt->fetchColumn(), $perPage);
}

/**
 * Vypočítá stránkování pro už hotový počet výsledků bez SQL COUNT.
 *
 * @return array{perPage: int, total: int, totalPages: int, page: int, offset: int}
 */
function paginateArray(int $total, int $perPage = 10, ?int $requestedPage = null): array
{
    $total = max(0, $total);
    $perPage = max(1, $perPage);
    $totalPages = max(1, (int)ceil($total / $perPage));
    $rawPage = $_GET['strana'] ?? 1;
    $page = max(1, min($totalPages, $requestedPage ?? (is_scalar($rawPage) ? (int)$rawPage : 1)));
    $offset = ($page - 1) * $perPage;

    return compact('perPage', 'total', 'totalPages', 'page', 'offset');
}

/**
 * Vykreslí stránkovací navigaci (<nav> s <ul class="pager">).
 * Vrátí prázdný řetězec, pokud je jen 1 strana.
 */
function renderPager(int $page, int $totalPages, string $baseUrl, string $ariaLabel, string $prevLabel = 'Předchozí', string $nextLabel = 'Další', string $fragment = ''): string
{
    if ($totalPages <= 1) {
        return '';
    }

    static $pagerInstance = 0;

    $page = max(1, min($page, $totalPages));
    $suffix = $fragment !== '' ? '#' . rawurlencode($fragment) : '';
    $href = static fn (int $number): string => h($baseUrl . 'strana=' . $number . $suffix);
    $headingText = trim($ariaLabel) !== '' ? $ariaLabel : 'Stránkování';
    $pagerInstance++;
    $headingId = 'pager-heading-' . $pagerInstance . '-' . substr(sha1($headingText), 0, 8);

    $out = '<h2 id="' . h($headingId) . '" class="sr-only">' . h($headingText) . '</h2>' . "\n"
        . '<nav aria-labelledby="' . h($headingId) . '">' . "\n"
        . '  <ul class="pager">' . "\n";

    if ($page > 1) {
        $out .= '    <li><a href="' . $href($page - 1) . '" rel="prev"><span aria-hidden="true">&larr;</span> ' . h($prevLabel) . '</a></li>' . "\n";
    }

    // Keep the ends reachable without producing thousands of focus stops.
    $start = max(2, min($page - 2, $totalPages - 5));
    $end = min($totalPages - 1, $start + 4);
    if ($start === 3) {
        $start--;
    }
    if ($end === $totalPages - 2) {
        $end++;
    }
    $numbers = $totalPages <= 9 ? range(1, $totalPages) : [1, ...range($start, $end), $totalPages];
    $previous = 0;
    foreach ($numbers as $p) {
        if ($p > $previous + 1) {
            $out .= '    <li aria-hidden="true">&hellip;</li>' . "\n";
        }
        if ($p === $page) {
            $out .= '    <li><span aria-current="page"><span class="sr-only">Stránka </span>' . $p . '<span class="sr-only"> z ' . $totalPages . '</span></span></li>' . "\n";
        } else {
            $out .= '    <li><a href="' . $href($p) . '" aria-label="Stránka ' . $p . ' z ' . $totalPages . '">' . $p . '</a></li>' . "\n";
        }
        $previous = $p;
    }

    if ($page < $totalPages) {
        $out .= '    <li><a href="' . $href($page + 1) . '" rel="next">' . h($nextLabel) . ' <span aria-hidden="true">&rarr;</span></a></li>' . "\n";
    }

    $out .= '  </ul>' . "\n" . '</nav>';

    return $out;
}
