<?php

declare(strict_types=1);

require_once __DIR__ . '/json_transfer.php';

/** @param array<string,mixed> $row */
function faqTransferOrder(array $row): ?int
{
    $order = $row['sort_order'] ?? 0;
    $value = is_string($order) || is_int($order)
        ? filter_var($order, FILTER_VALIDATE_INT, ['options' => ['min_range' => -2147483648, 'max_range' => 2147483647]])
        : false;
    return $value === false ? null : $value;
}

/**
 * @param array<string,mixed> $data
 * @return list<string>
 */
function importFaqCatalog(PDO $pdo, array $data): array
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('FAQ import requires a transaction.');
    }
    $total = 0;
    foreach (['faq_categories', 'faqs'] as $key) {
        if (array_key_exists($key, $data) && !is_array($data[$key])) {
            throw new UnexpectedValueException('Invalid FAQ export section: ' . $key);
        }
        $total += count($data[$key] ?? []);
    }
    if ($total === 0) {
        return [];
    }

    $now = date('Y-m-d H:i:s');
    $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $categoryUsed = $pdo->prepare('SELECT id FROM cms_faq_categories WHERE id = ? OR parent_id = ? LIMIT 1' . $lock);
    $questionsExist = $pdo->prepare('SELECT id FROM cms_faqs WHERE category_id = ? LIMIT 1' . $lock);
    $insertCategory = $pdo->prepare('INSERT INTO cms_faq_categories
        (id, name, slug, description, meta_title, meta_description, parent_id, sort_order, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?)');

    // Only traverse branches reachable from newly inserted roots. A missing, conflicting
    // or cyclic parent must not attach a whole subtree to an unrelated local ID.
    $children = [];
    foreach (jsonTransferRows($data, 'faq_categories') as $id => $row) {
        $rawParent = $row['parent_id'] ?? null;
        $parent = jsonTransferId($rawParent);
        if (!$parent && !in_array($rawParent, [null, '', 0, '0'], true)) {
            continue;
        }
        $children[$parent][$id] = $row;
    }
    $queue = [0];
    $inserted = [];
    for ($i = 0; isset($queue[$i]); ++$i) {
        $parent = $queue[$i];
        foreach ($children[$parent] ?? [] as $id => $row) {
            $order = faqTransferOrder($row);
            unset($row['sort_order']);
            if ($order === null || !jsonTransferRowValid($row, ['name' => 255, 'meta_title' => 160])
                || !is_string($row['name'] ?? null) || trim($row['name']) === '') {
                continue;
            }
            $categoryUsed->execute([$id, $id]);
            $questionsExist->execute([$id]);
            if ($categoryUsed->fetchColumn() !== false || $questionsExist->fetchColumn() !== false) {
                continue;
            }
            $name = trim($row['name']);
            $slug = trim((string)($row['slug'] ?? ''));
            $insertCategory->execute([
                $id, $name, uniqueFaqCategorySlug($pdo, $slug !== '' ? $slug : $name),
                $row['description'] ?? '', $row['meta_title'] ?? '', $row['meta_description'] ?? '',
                $parent ?: null, $order, $row['created_at'] ?? $now, $row['updated_at'] ?? $row['created_at'] ?? $now,
            ]);
            $inserted[$id] = true;
            $queue[] = $id;
        }
    }

    $questionUsed = $pdo->prepare('SELECT id FROM cms_faqs WHERE id = ?' . $lock);
    $feedbackExists = $pdo->prepare('SELECT id FROM cms_faq_feedback WHERE faq_id = ? LIMIT 1' . $lock);
    $insertFaq = $pdo->prepare('INSERT INTO cms_faqs
        (id, question, slug, excerpt, answer, category_id, meta_title, meta_description, sort_order,
         is_published, status, deleted_at, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $added = $review = 0;
    foreach (jsonTransferRows($data, 'faqs', true) as $id => $row) {
        $order = faqTransferOrder($row);
        unset($row['sort_order']);
        if ($order === null || !jsonTransferRowValid($row, ['question' => 500, 'meta_title' => 160])
            || !is_string($row['question'] ?? null) || trim($row['question']) === ''
            || !is_string($row['answer'] ?? null) || in_array(trim($row['answer']), ['', '<p><br></p>'], true)) {
            continue;
        }
        $rawCategory = $row['category_id'] ?? null;
        $category = jsonTransferId($rawCategory);
        if (!in_array($rawCategory, [null, '', 0, '0'], true) && !isset($inserted[$category])) {
            continue;
        }
        $questionUsed->execute([$id]);
        $feedbackExists->execute([$id]);
        if ($questionUsed->fetchColumn() !== false || $feedbackExists->fetchColumn() !== false) {
            continue;
        }
        $question = trim($row['question']);
        $slug = trim((string)($row['slug'] ?? ''));
        $status = $row['status'] ?? 'draft';
        $needsReview = !isset($row['status']) || ($status === 'published' && !array_key_exists('deleted_at', $row));
        $insertFaq->execute([
            $id, $question, uniqueFaqSlug($pdo, $slug !== '' ? $slug : $question),
            $row['excerpt'] ?? '', $row['answer'], $category ?: null, $row['meta_title'] ?? '',
            $row['meta_description'] ?? '', $order, $needsReview ? 0 : ($row['is_published'] ?? 0),
            $needsReview ? 'draft' : $status, $row['deleted_at'] ?? null, $row['created_at'] ?? $now,
            $row['updated_at'] ?? $row['created_at'] ?? $now,
        ]);
        ++$added;
        $review += (int)$needsReview;
    }
    return ['FAQ: přidáno kategorií: ' . count($inserted) . ', otázek: ' . $added
        . ', přeskočeno: ' . ($total - count($inserted) - $added) . '.'
        . ($review ? ' Zkontrolujte koncepty ze staršího exportu: ' . $review . '.' : '')];
}
