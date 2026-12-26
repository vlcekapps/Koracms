<?php

declare(strict_types=1);

/** Source identifiers must be unambiguous positive MySQL INTs, not coerced values. */
function jsonTransferId(mixed $value): int
{
    return is_int($value) || is_string($value)
        ? (int)filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]])
        : 0;
}

/**
 * @param array<string,mixed> $data
 * @return array<int,array<string,mixed>>
 */
function jsonTransferRows(array $data, string $key, bool $includeDeleted = false): array
{
    $rows = [];
    $seen = [];
    foreach ($data[$key] ?? [] as $row) {
        $id = jsonTransferId($row['id'] ?? null);
        if (!$id || isset($seen[$id])) {
            unset($rows[$id]);
            continue;
        }
        $seen[$id] = true;
        if (is_array($row) && ($includeDeleted || empty($row['deleted_at']))) {
            $rows[$id] = $row;
        }
    }
    return $rows;
}

function jsonTransferDateValid(string $value): bool
{
    return preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $value) === 1
        && checkdate((int)substr($value, 5, 2), (int)substr($value, 8, 2), (int)substr($value, 0, 4));
}

function jsonTransferDateTimeValid(mixed $value): bool
{
    return is_string($value) && preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value) === 1
        && jsonTransferDateValid(substr($value, 0, 10))
        && substr($value, 11, 2) <= 23 && substr($value, 14, 2) <= 59 && substr($value, 17, 2) <= 59;
}

/** @param array<string,mixed> $row */
function jsonTransferScheduleValid(array $row): bool
{
    foreach (['publish_at', 'unpublish_at'] as $field) {
        $value = $row[$field] ?? '';
        if ($value === '') {
            continue;
        }
        if (!jsonTransferDateTimeValid($value)) {
            return false;
        }
    }
    return empty($row['publish_at']) || empty($row['unpublish_at']) || $row['publish_at'] < $row['unpublish_at'];
}
