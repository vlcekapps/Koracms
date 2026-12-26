<?php

declare(strict_types=1);

/** @param array<string,mixed> $category */
function boardCategoryReview(array $category): string
{
    return hash('sha256', serialize([
        (int)$category['id'], (string)$category['name'], (string)$category['slug'],
        (string)$category['description'], (string)$category['meta_title'], (string)$category['meta_description'],
        (int)$category['sort_order'], (string)$category['updated_at'],
    ]));
}

/**
 * Read links separately to avoid multiplying documents by subscribers.
 * The delete handler locks the category first, then rechecks the exact affected rows.
 * @return array<int,array{active:int,trash:int,subscribers:int,review:string}>
 */
function boardCategoryImpacts(PDO $pdo, ?int $lockId = null): array
{
    $where = $lockId === null ? '' : ' AND category_id = ?';
    $lock = $lockId !== null && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $params = $lockId === null ? [] : [$lockId];
    $impacts = [];
    $hashes = [];
    foreach ([
        'SELECT category_id, id AS ref, deleted_at IS NOT NULL AS trashed FROM cms_board WHERE category_id IS NOT NULL' . $where . ' ORDER BY category_id, id' . $lock,
        'SELECT category_id, subscriber_id AS ref FROM cms_board_subscriber_categories WHERE category_id IS NOT NULL' . $where . ' ORDER BY category_id, subscriber_id' . $lock,
    ] as $query) {
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $id = (int)$row['category_id'];
            $key = isset($row['trashed']) ? ((int)$row['trashed'] === 1 ? 'trash' : 'active') : 'subscribers';
            $impacts[$id] ??= ['active' => 0, 'trash' => 0, 'subscribers' => 0, 'review' => ''];
            $hashes[$id] ??= hash_init('sha256');
            ++$impacts[$id][$key];
            hash_update($hashes[$id], $key . ':' . (int)$row['ref'] . ';');
        }
    }
    foreach ($hashes as $id => $hash) {
        $impacts[$id]['review'] = hash_final($hash);
    }
    return $impacts;
}

/** @param array<string,mixed> $category */
function boardCategoryDeletionReview(array $category, string $impact): string
{
    return hash('sha256', boardCategoryReview($category) . ':' . $impact);
}
