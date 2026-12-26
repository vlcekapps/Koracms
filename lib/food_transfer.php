<?php

declare(strict_types=1);

require_once __DIR__ . '/json_transfer.php';

/**
 * @param array<string,mixed> $row
 * @return array<string,mixed>|null
 */
function foodTransferSection(array $row): ?array
{
    if (!jsonTransferRowValid($row, ['title' => 255, 'serving_note' => 255])
        || trim((string)($row['title'] ?? '')) === '') {
        return null;
    }
    $day = (string)($row['serving_date'] ?? '');
    if ($day !== '' && !jsonTransferDateValid($day)) {
        return null;
    }
    $row['serving_date'] = $day === '' ? null : $day;
    foreach (['serving_time_from', 'serving_time_to'] as $field) {
        $time = (string)($row[$field] ?? '');
        if ($time !== '' && !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9](?::00)?$/D', $time)) {
            return null;
        }
        $row[$field] = $time === '' ? null : substr($time, 0, 5) . ':00';
    }
    if ($row['serving_time_from'] !== null && $row['serving_time_to'] !== null
        && $row['serving_time_from'] > $row['serving_time_to']) {
        return null;
    }
    return $row;
}

/**
 * @param array<string,mixed> $row
 * @return array<string,mixed>|null
 */
function foodTransferItem(array $row, bool $variant): ?array
{
    $title = $variant ? 'label' : 'title';
    if (!jsonTransferRowValid($row, [$title => $variant ? 120 : 255, 'price_note' => 255,
        'portion_label' => 80, 'image_alt_text' => 255])
        || trim((string)($row[$title] ?? '')) === ''
        || !in_array($row['is_available'] ?? 1, [0, 1, '0', '1'], true)) {
        return null;
    }
    $row['price_amount'] = normalizeFoodPriceInput((string)($row['price_amount'] ?? ''));
    $currency = strtoupper(trim((string)($row['price_currency'] ?? 'CZK')));
    if ($row['price_amount'] === false || $currency !== normalizeFoodCurrency($currency)) {
        return null;
    }
    $row['price_currency'] = $currency;
    if (!$variant) {
        foreach (['energy_kj', 'energy_kcal', 'protein_g', 'carbs_g', 'fat_g', 'salt_g'] as $field) {
            $value = (string)($row[$field] ?? '');
            $row[$field] = str_starts_with($field, 'energy_')
                ? normalizeFoodNutritionIntegerInput($value) : normalizeFoodNutritionDecimalInput($value);
            if ($row[$field] === false) {
                return null;
            }
        }
        foreach (['allergens' => foodAllergenDefinitions(), 'dietary_flags' => foodDietaryFlagDefinitions()] as $field => $definitions) {
            $values = array_map('trim', explode(',', (string)($row[$field] ?? '')));
            if (array_diff($values, array_keys($definitions), ['']) !== []) {
                return null;
            }
            $row[$field] = implode(',', $field === 'allergens'
                ? normalizeFoodAllergenList($values) : normalizeFoodDietaryFlags($values));
        }
    }
    return $row;
}

/**
 * Never attach children to an existing local ID. Validate the graph before
 * deciding which menus can safely retain their publication settings.
 * @param array<string,mixed> $data
 * @return list<string>
 */
function importFoodCatalog(PDO $pdo, array $data): array
{
    if (empty($data['food_cards'])) {
        return [];
    }
    if (!$pdo->inTransaction()) {
        throw new LogicException('Import lístků vyžaduje transakci.');
    }
    foreach (['food_cards', 'food_sections', 'food_items', 'food_item_variants', 'media'] as $key) {
        if (isset($data[$key]) && !is_array($data[$key])) {
            throw new InvalidArgumentException('Neplatná struktura dat lístků.');
        }
    }

    $cards = jsonTransferRows($data, 'food_cards');
    $media = jsonTransferRows($data, 'media');
    $children = [];
    $review = [];
    foreach (['food_sections' => '', 'food_items' => 'section_id', 'food_item_variants' => 'item_id'] as $key => $parentField) {
        $unique = jsonTransferRows($data, $key);
        foreach ($data[$key] ?? [] as $source) {
            $id = jsonTransferId($source['id'] ?? null);
            $cardId = jsonTransferId($source['card_id'] ?? null);
            if (!isset($cards[$cardId])) {
                continue;
            }
            if (!isset($unique[$id])) {
                $review[$cardId] = true;
                continue;
            }
            $row = $parentField === '' ? foodTransferSection($unique[$id])
                : foodTransferItem($unique[$id], $key === 'food_item_variants');
            if ($parentField !== '') {
                $parentKey = $parentField === 'section_id' ? 'food_sections' : 'food_items';
                $parent = jsonTransferId($source[$parentField] ?? null);
                if (!isset($children[$cardId][$parentKey][$parent])) {
                    $review[$cardId] = true;
                    continue;
                }
            }
            if ($row === null) {
                $review[$cardId] = true;
                continue;
            }
            $children[$cardId][$key][$id] = $row;
        }
    }

    $find = $pdo->prepare('SELECT id FROM cms_food_cards WHERE slug = ? LIMIT 1');
    $current = $pdo->prepare('SELECT id FROM cms_food_cards WHERE type = ? AND is_current = 1 AND deleted_at IS NULL LIMIT 1 FOR UPDATE');
    $insertCard = $pdo->prepare(
        'INSERT INTO cms_food_cards
         (type, title, slug, description, content, valid_from, valid_to, orders_enabled, order_email, order_instructions,
          order_fulfillment_modes, order_requested_at_enabled, is_current, is_published, status, created_at, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    $insertSection = $pdo->prepare(
        'INSERT INTO cms_food_sections
         (card_id, title, description, serving_date, serving_time_from, serving_time_to, serving_note, sort_order, created_at, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?,?)'
    );
    $insertItem = $pdo->prepare(
        'INSERT INTO cms_food_items
         (card_id, section_id, title, description, price_amount, price_currency, price_note, portion_label,
          energy_kj, energy_kcal, protein_g, carbs_g, fat_g, salt_g, media_id, image_alt_text, allergens, dietary_flags,
          is_available, sort_order, created_at, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    $insertVariant = $pdo->prepare(
        'INSERT INTO cms_food_item_variants
         (card_id, item_id, label, portion_label, price_amount, price_currency, price_note, is_available, sort_order, created_at, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?)'
    );
    $now = date('Y-m-d H:i:s');
    $added = $toReview = $keptCurrent = 0;
    foreach ($cards as $sourceId => $card) {
        $content = $card['content'] ?? '';
        unset($card['content']);
        if (!is_string($content) || strlen($content) > 16777215
            || !jsonTransferRowValid($card, ['title' => 255, 'slug' => 255, 'order_email' => 255])) {
            continue;
        }
        $title = trim((string)($card['title'] ?? ''));
        $slug = trim((string)($card['slug'] ?? ''));
        $slug = foodCardSlug($slug !== '' ? $slug : $title);
        $type = $card['type'] ?? 'food';
        if ($title === '' || $slug === '' || strlen($slug) > 255 || !in_array($type, ['food', 'beverage'], true)) {
            continue;
        }
        $find->execute([$slug]);
        if ($find->fetchColumn() !== false) {
            continue;
        }
        $from = trim((string)($card['valid_from'] ?? ''));
        $to = trim((string)($card['valid_to'] ?? ''));
        if (($from !== '' && !jsonTransferDateValid($from)) || ($to !== '' && !jsonTransferDateValid($to))
            || ($from !== '' && $to !== '' && $from > $to)) {
            continue;
        }
        // Old exports included trash without the deleted_at column.
        $check = isset($review[$sourceId]) || !array_key_exists('deleted_at', $card)
            || !isset($card['status'], $card['is_published']);
        $email = trim((string)($card['order_email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $check = true;
            $email = '';
        }
        $modes = array_map('trim', explode(',', (string)($card['order_fulfillment_modes'] ?? '')));
        if (array_diff($modes, array_keys(foodOrderFulfillmentDefinitions()), ['']) !== []) {
            $check = true;
        }
        foreach (['is_current', 'orders_enabled', 'order_requested_at_enabled'] as $field) {
            if (!in_array($card[$field] ?? 0, [0, '0', 1, '1'], true)) {
                $check = true;
            }
        }
        $status = ($card['status'] ?? '') === 'published' ? 'published' : 'pending';
        $isCurrent = !$check && (int)($card['is_current'] ?? 0) === 1;
        if ($isCurrent) {
            $current->execute([$type]);
            if ($current->fetchColumn() !== false) {
                $isCurrent = false;
                $keptCurrent++;
            }
        }
        $insertCard->execute([
            $type, $title, $slug, $card['description'] ?? '', $content,
            $from === '' ? null : $from, $to === '' ? null : $to,
            $check ? 0 : (int)($card['orders_enabled'] ?? 0), $email, $card['order_instructions'] ?? '',
            implode(',', normalizeFoodOrderFulfillmentModes($modes)), (int)($card['order_requested_at_enabled'] ?? 0) === 1 ? 1 : 0,
            (int)$isCurrent, $check ? 0 : (int)($card['is_published'] ?? 0), $status,
            $card['created_at'] ?? $now, $card['updated_at'] ?? $now,
        ]);
        $cardId = (int)$pdo->lastInsertId();
        $sections = $items = [];
        foreach ($children[$sourceId]['food_sections'] ?? [] as $id => $section) {
            $insertSection->execute([
                $cardId, $section['title'], $section['description'] ?? '', $section['serving_date'],
                $section['serving_time_from'], $section['serving_time_to'], $section['serving_note'] ?? '',
                $section['sort_order'] ?? 0, $section['created_at'] ?? $now, $section['updated_at'] ?? $now,
            ]);
            $sections[$id] = (int)$pdo->lastInsertId();
        }
        foreach ($children[$sourceId]['food_items'] ?? [] as $id => $item) {
            $insertItem->execute([
                $cardId, $sections[(int)$item['section_id']], $item['title'], $item['description'] ?? '',
                $item['price_amount'], $item['price_currency'], $item['price_note'] ?? '', $item['portion_label'] ?? '',
                $item['energy_kj'], $item['energy_kcal'], $item['protein_g'], $item['carbs_g'], $item['fat_g'], $item['salt_g'],
                jsonTransferPublicImage($pdo, $media, $item['media_id'] ?? null), $item['image_alt_text'] ?? '',
                $item['allergens'], $item['dietary_flags'], $item['is_available'] ?? 1, $item['sort_order'] ?? 0,
                $item['created_at'] ?? $now, $item['updated_at'] ?? $now,
            ]);
            $items[$id] = (int)$pdo->lastInsertId();
        }
        foreach ($children[$sourceId]['food_item_variants'] ?? [] as $variant) {
            $insertVariant->execute([
                $cardId, $items[(int)$variant['item_id']], $variant['label'], $variant['portion_label'] ?? '',
                $variant['price_amount'], $variant['price_currency'], $variant['price_note'] ?? '',
                $variant['is_available'] ?? 1, $variant['sort_order'] ?? 0,
                $variant['created_at'] ?? $now, $variant['updated_at'] ?? $now,
            ]);
        }
        $added++;
        $toReview += (int)$check;
    }

    return [
        'Jídelní a nápojové lístky: přidáno ' . $added . ', přeskočeno (shodná adresa nebo neplatná data): '
        . (count($data['food_cards']) - $added) . '. Skryto ke kontrole bez příjmu poptávek: ' . $toReview
        . '. Ponecháno jako vedlejší kvůli existujícímu aktuálnímu lístku: ' . $keptCurrent . '.',
    ];
}
