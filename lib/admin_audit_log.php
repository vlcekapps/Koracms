<?php

declare(strict_types=1);

/**
 * @param array<string, mixed> $query
 * @return array{filters: array<string, string>, errors: array<string, string>, page: int}
 */
function adminAuditLogFilters(array $query): array
{
    $filters = [];
    $errors = [];
    $action = $query['action'] ?? '';
    if (!is_string($action) || strlen($action) > 400 || preg_match('/\p{Cc}/u', $action) !== 0
        || mb_strlen(trim($action), 'UTF-8') > 100) {
        $errors['action'] = 'Zadejte část názvu akce, nejvýše 100 znaků bez řídicích znaků.';
    } elseif (trim($action) !== '') {
        $filters['action'] = trim($action);
    }

    $actor = $query['user'] ?? '';
    if ($actor !== '') {
        // cms_log.user_id je kladné ID účtu v rozsahu podepsaného INT.
        if (!is_string($actor) || !preg_match('/\A[0-9]{1,10}\z/', $actor)
            || (int)$actor < 1 || (int)$actor > 2147483647) {
            $errors['user'] = 'Vyberte uživatele ze seznamu nebo volbu Všichni uživatelé.';
        } else {
            $filters['user'] = (string)(int)$actor;
        }
    }

    $date = $query['date'] ?? '';
    if ($date !== '') {
        if (!is_string($date) || !preg_match('/\A([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})\z/', $date, $parts)
            || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) {
            $errors['date'] = 'Zadejte platné datum od roku 1000 do roku 9999 nebo pole nechte prázdné.';
        } else {
            $filters['date'] = $date;
        }
    }

    $page = $query['strana'] ?? '1';
    if (!is_string($page) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $page)) {
        $errors['request'] = 'Neplatné číslo stránky. Tlačítkem Filtrovat přejdete na první stránku výsledků.';
    } elseif (!in_array($query['export'] ?? '', ['', 'csv'], true)) {
        $errors['request'] = 'Neplatný formát exportu. Použijte tlačítko Filtrovat a poté odkaz na kontrolu CSV.';
    }

    return ['filters' => $filters, 'errors' => $errors, 'page' => isset($errors['request']) ? 1 : (int)$page];
}

/**
 * @param array<string, string> $filters
 * @return array{0: string, 1: list<string|int>}
 */
function adminAuditLogConditions(array $filters): array
{
    $where = [];
    $params = [];
    if (isset($filters['action'])) {
        $where[] = "l.action LIKE ? ESCAPE '!'";
        $params[] = siteSearchLikePattern($filters['action']);
    }
    if (isset($filters['user'])) {
        $where[] = 'l.user_id = ?';
        $params[] = (int)$filters['user'];
    }
    if (isset($filters['date'])) {
        $where[] = 'l.created_at BETWEEN ? AND ?';
        $params[] = $filters['date'] . ' 00:00:00';
        $params[] = $filters['date'] . ' 23:59:59';
    }
    return [$where === [] ? '' : 'WHERE ' . implode(' AND ', $where), $params];
}

/** @return array{join:string, name:string, select:string} */
function adminAuditLogProjection(bool $canViewDetails): array
{
    $actorJoin = $canViewDetails ? 'LEFT JOIN cms_users u ON u.id = l.user_id' : '';
    $actorName = $canViewDetails
        ? "COALESCE(NULLIF(TRIM(u.nickname), ''), NULLIF(TRIM(CONCAT_WS(' ', u.first_name, u.last_name)), ''))"
        : 'NULL';
    $detailColumn = $canViewDetails ? 'l.detail' : 'NULL';
    return [
        'join' => $actorJoin,
        'name' => $actorName,
        'select' => "SELECT l.id, l.action, {$detailColumn} AS detail, l.user_id, l.created_at, {$actorName} AS user_name
            FROM cms_log l {$actorJoin}",
    ];
}

function adminAuditLogActor(?int $id, ?string $name): string
{
    if ($id === null) {
        return 'Bez přiřazeného uživatele';
    }
    $name = trim($name ?? '');
    return ($name === '' ? 'Uživatel' : $name) . ' (ID ' . $id . ')';
}
