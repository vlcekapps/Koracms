<?php

declare(strict_types=1);

require_once __DIR__ . '/json_transfer.php';

/**
 * Match both ends of a media link. IDs alone can refer to unrelated local files.
 * @param array<int,array<string,mixed>> $media
 */
function recipeTransferImage(PDO $pdo, array $media, mixed $value): ?int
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

/**
 * Use source IDs only within this snapshot, never to append to existing local recipes.
 * @param array<string,mixed> $data
 * @param array<int,array<string,mixed>> $media
 * @return array<int,array<string,mixed>>
 */
function recipeTransferStructures(PDO $pdo, array $data, array $media): array
{
    $snapshots = [];
    $limits = [
        'recipe_ingredient_groups' => ['title' => 255],
        'recipe_ingredients' => ['name' => 255, 'unit' => 40, 'amount' => 40, 'note' => 255],
        'recipe_steps' => ['title' => 255, 'image_alt_text' => 255],
    ];
    foreach ($limits as $key => $fields) {
        $rows = jsonTransferRows($data, $key);
        // Keep track even of rejected duplicate IDs, for both affected parents.
        foreach ($data[$key] ?? [] as $row) {
            $parent = jsonTransferId($row['recipe_id'] ?? null);
            $id = jsonTransferId($row['id'] ?? null);
            if (!$parent) {
                continue;
            }
            $snapshots[$parent] ??= ['version' => 1, 'groups' => [], 'steps' => [], 'review' => false];
            if (!isset($rows[$id]) || !jsonTransferRowValid($rows[$id], $fields)) {
                $snapshots[$parent]['review'] = true;
                continue;
            }
            $row = $rows[$id];
            if ($key === 'recipe_ingredient_groups') {
                $row['ingredients'] = [];
                $snapshots[$parent]['groups'][$id] = $row;
            } elseif ($key === 'recipe_steps') {
                if (trim((string)($row['instruction'] ?? '')) === '') {
                    $snapshots[$parent]['review'] = true;
                    continue;
                }
                $row['media_id'] = recipeTransferImage($pdo, $media, $row['media_id'] ?? null);
                $snapshots[$parent]['steps'][] = $row;
            } else {
                $group = jsonTransferId($row['group_id'] ?? null);
                $min = recipeNullableQuantity($row['quantity_min'] ?? null);
                $max = recipeNullableQuantity($row['quantity_max'] ?? null);
                if (!isset($snapshots[$parent]['groups'][$group]) || trim((string)($row['name'] ?? '')) === ''
                    || (($row['quantity_min'] ?? '') !== '' && $min === null)
                    || (($row['quantity_max'] ?? '') !== '' && ($max === null || $min === null || (float)$max < (float)$min))
                    || !in_array($row['is_optional'] ?? 0, [0, '0', 1, '1'], true)) {
                    $snapshots[$parent]['review'] = true;
                    continue;
                }
                $snapshots[$parent]['groups'][$group]['ingredients'][] = $row;
            }
        }
    }
    return $snapshots;
}

/**
 * Runs inside the JSON import transaction. The export does not include user accounts.
 * @param array<string,mixed> $data
 * @return list<string>
 */
function importRecipeCatalog(PDO $pdo, array $data): array
{
    if (empty($data['recipe_categories']) && empty($data['recipes'])) {
        return [];
    }
    if (!$pdo->inTransaction()) {
        throw new LogicException('Import receptů vyžaduje transakci.');
    }
    foreach (['recipes', 'recipe_categories', 'recipe_ingredient_groups', 'recipe_ingredients', 'recipe_steps', 'media'] as $key) {
        if (isset($data[$key]) && !is_array($data[$key])) {
            throw new InvalidArgumentException('Neplatná struktura dat receptů.');
        }
    }
    $now = date('Y-m-d H:i:s');
    $categories = [];
    $added = $review = $created = 0;
    $findCategory = $pdo->prepare('SELECT id, is_active FROM cms_recipe_categories WHERE slug = ? LIMIT 1 FOR UPDATE');
    $addCategory = $pdo->prepare(
        'INSERT INTO cms_recipe_categories
         (name, slug, description, meta_title, meta_description, sort_order, is_active, created_at, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?)'
    );
    foreach (jsonTransferRows($data, 'recipe_categories') as $id => $row) {
        if (!jsonTransferRowValid($row, ['name' => 255, 'meta_title' => 160, 'slug' => 150])) {
            continue;
        }
        $name = trim((string)($row['name'] ?? ''));
        $slug = recipeLimitedSlug(recipeCategorySlug(trim((string)($row['slug'] ?? '')) !== '' ? (string)$row['slug'] : $name));
        if ($name === '' || $slug === '') {
            continue;
        }
        $active = (int)($row['is_active'] ?? 1);
        $findCategory->execute([$slug]);
        $target = $findCategory->fetch(PDO::FETCH_ASSOC);
        if (!$target) {
            $addCategory->execute([
                $name, $slug, $row['description'] ?? '', $row['meta_title'] ?? '', $row['meta_description'] ?? '',
                (int)($row['sort_order'] ?? 0), $active, $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
            $target = ['id' => (int)$pdo->lastInsertId(), 'is_active' => $active];
            $created++;
        }
        $categories[$id] = [(int)$target['id'], $active === 1 && (int)$target['is_active'] === 1];
    }
    $media = jsonTransferRows($data, 'media');
    $structures = recipeTransferStructures($pdo, $data, $media);
    $find = $pdo->prepare('SELECT id FROM cms_recipes WHERE slug = ? LIMIT 1');
    $insert = $pdo->prepare(
        'INSERT INTO cms_recipes
         (category_id, author_id, title, slug, summary, notes, servings, prep_minutes, cook_minutes,
          difficulty, dietary_flags, allergens, calories_kcal, media_id, image_alt_text, source_name,
          source_url, meta_title, meta_description, status, publish_at, created_at, updated_at)
         VALUES (?,NULL,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    foreach (jsonTransferRows($data, 'recipes') as $id => $row) {
        $category = $categories[jsonTransferId($row['category_id'] ?? null)] ?? null;
        $notes = $row['notes'] ?? '';
        unset($row['notes']); // MEDIUMTEXT, not the shared TEXT limit.
        if (!$category || !is_string($notes) || strlen($notes) > 16777215 || !jsonTransferRowValid($row, [
            'title' => 255, 'slug' => 150, 'image_alt_text' => 255, 'source_name' => 255, 'source_url' => 500, 'meta_title' => 160,
        ])) {
            continue;
        }
        $title = trim((string)($row['title'] ?? ''));
        $slug = recipeLimitedSlug(recipeSlug(trim((string)($row['slug'] ?? '')) !== '' ? (string)$row['slug'] : $title));
        if ($title === '' || $slug === '') {
            continue;
        }
        if ($slug === 'nakupni-seznam') {
            $slug .= '-2';
        }
        $find->execute([$slug]);
        if ($find->fetchColumn() !== false) {
            continue;
        }
        $snapshot = $structures[$id] ?? ['version' => 1, 'groups' => [], 'steps' => [], 'review' => false];
        $status = $row['status'] ?? 'draft';
        $scheduleValid = jsonTransferScheduleValid($row);
        $publishAt = $scheduleValid && !empty($row['publish_at']) ? $row['publish_at'] : null;
        $needsReview = $snapshot['review'] || !$scheduleValid
            || ($status === 'published' && (!$category[1] || !array_key_exists('publish_at', $row)
                || !recipeStructureSnapshotIsPublishable($snapshot)));
        foreach (['servings' => 10000, 'prep_minutes' => 100000, 'cook_minutes' => 100000, 'calories_kcal' => 100000] as $key => $limit) {
            $value = recipeNullablePositiveInt($row[$key] ?? null);
            if (($row[$key] ?? '') !== '' && ($value === null || $value > $limit)) {
                $needsReview = true;
                $value = null;
            }
            $row[$key] = $value;
        }
        foreach (['dietary_flags' => recipeDietaryFlagDefinitions(), 'allergens' => recipeAllergenDefinitions()] as $key => $allowed) {
            $values = normalizeRecipeSelection($row[$key] ?? '', $allowed);
            $submitted = array_map('trim', explode(',', (string)($row[$key] ?? '')));
            if (array_diff($submitted, $values, ['']) !== []) {
                $needsReview = true;
            }
            $row[$key] = implode(',', $values);
        }
        if ($needsReview) {
            $status = 'draft';
            $review++;
        }
        $insert->execute([
            $category[0], $title, $slug, $row['summary'] ?? '', $notes, $row['servings'], $row['prep_minutes'], $row['cook_minutes'],
            isset(recipeDifficultyDefinitions()[$row['difficulty'] ?? '']) ? $row['difficulty'] : null,
            $row['dietary_flags'], $row['allergens'], $row['calories_kcal'], recipeTransferImage($pdo, $media, $row['media_id'] ?? null),
            $row['image_alt_text'] ?? '', $row['source_name'] ?? '', normalizeHttpExternalUrl((string)($row['source_url'] ?? ''), false),
            $row['meta_title'] ?? '', $row['meta_description'] ?? '', $status, $publishAt, $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
        ]);
        if (!recipeRestoreStructure($pdo, (int)$pdo->lastInsertId(), $snapshot)) {
            throw new RuntimeException('Strukturu receptu se nepodařilo uložit.');
        }
        $added++;
    }
    return [
        'Kategorie receptů: přidáno ' . $created . '.',
        'Recepty: přidáno ' . $added . ', z toho koncepty ke kontrole: ' . $review
            . '. Přeskočeno (shodná adresa nebo neplatná data): ' . (count($data['recipes'] ?? []) - $added) . '.',
    ];
}
