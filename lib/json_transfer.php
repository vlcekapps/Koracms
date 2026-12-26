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

/**
 * @param array<string,mixed> $row
 * @param array<string,int> $limits
 */
function jsonTransferRowValid(array $row, array $limits): bool
{
    foreach ($row as $value) {
        if ($value !== null && (!is_scalar($value) || (is_string($value) && strlen($value) > 65535))) {
            return false;
        }
    }
    foreach ($limits as $field => $limit) {
        if (mb_strlen((string)($row[$field] ?? '')) > $limit) {
            return false;
        }
    }
    foreach (['created_at', 'updated_at', 'deleted_at'] as $field) {
        if (isset($row[$field]) && !jsonTransferDateTimeValid($row[$field])) {
            return false;
        }
    }
    foreach (['is_published', 'is_active'] as $field) {
        if (array_key_exists($field, $row) && !in_array($row[$field], [0, 1, '0', '1'], true)) {
            return false;
        }
    }
    return (!array_key_exists('status', $row) || in_array($row['status'], ['draft', 'pending', 'published'], true))
        && filter_var($row['sort_order'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]) !== false;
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

/**
 * Match both ends of a media link. IDs alone can refer to unrelated local files.
 * @param array<int,array<string,mixed>> $media
 */
function jsonTransferPublicImage(PDO $pdo, array $media, mixed $value): ?int
{
    $id = jsonTransferId($value);
    $source = $media[$id] ?? null;
    if (!$source || !jsonTransferRowValid($source, []) || ($source['visibility'] ?? '') !== 'public'
        || empty($source['filename']) || !mediaCanPreviewImage($source)) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT filename, folder, mime_type, file_size FROM cms_media WHERE id = ? AND visibility = 'public'");
    $stmt->execute([$id]);
    $target = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$target) {
        return null;
    }
    foreach ($target as $field => $expected) {
        if ((string)($source[$field] ?? '') !== (string)$expected) {
            return null;
        }
    }
    return $id;
}
