<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASE_URL', '');
require_once __DIR__ . '/test_sqlite.php';
require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/media_library.php';
require_once dirname(__DIR__) . '/lib/food_transfer.php';

final class FoodTransferFixture extends KoraTestSqlite
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
    }
}

function foodTransferCheck(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$export = (string)file_get_contents(dirname(__DIR__) . '/admin/export.php');
foreach ([false, true] as $stringify) {
    $source = new FoodTransferFixture('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_STRINGIFY_FETCHES => $stringify,
    ]);
    $target = new FoodTransferFixture('sqlite::memory:');
    $queries = [];
    foreach (['food_cards', 'food_sections', 'food_items', 'food_item_variants', 'media'] as $key) {
        foodTransferCheck(preg_match('/\'' . $key . '\'\s*=>\s*"(SELECT id,(.*?)FROM cms_' . $key . '[^"]*)"/s', $export, $parts) === 1, 'Export ' . $key);
        $queries[$key] = $parts[1];
        $columns = str_replace(['is_current,', 'is_published,', 'orders_enabled,'],
            ['is_current INTEGER,', 'is_published INTEGER,', 'orders_enabled INTEGER,'], $parts[2]);
        $ddl = 'CREATE TABLE cms_' . $key . ' (id INTEGER PRIMARY KEY, ' . $columns . ')';
        $source->exec($ddl);
        $target->exec($ddl);
    }
    $source->exec("INSERT INTO cms_media (id,filename,folder,mime_type,file_size,visibility) VALUES (7,'a.jpg','media','image/jpeg',101,'public');
        INSERT INTO cms_food_cards (id,type,title,slug,is_current,is_published,status,orders_enabled,order_fulfillment_modes,deleted_at) VALUES
          (1,'food','Oběd','obed',1,1,'published',1,'pickup',NULL),
          (2,'food','Koš','kos',0,1,'published',1,'pickup','2026-04-04 00:00:00');
        INSERT INTO cms_food_sections (id,card_id,title,serving_date) VALUES (1,1,'Úterý','2027-01-05'),(2,2,'Koš',NULL);
        INSERT INTO cms_food_items (id,card_id,section_id,title,media_id,allergens,is_available) VALUES
          (1,1,1,'Polévka',7,'1,7',1),(2,2,2,'Koš',NULL,'',0);
        INSERT INTO cms_food_item_variants (id,card_id,item_id,label,price_amount) VALUES
          (1,1,1,'Velká','45.00'),(2,2,2,'Koš',NULL)");
    $target->exec("INSERT INTO cms_media (id,filename,folder,mime_type,file_size,visibility) VALUES (7,'b.jpg','media','image/jpeg',101,'public');
        INSERT INTO cms_food_cards (id,type,slug,is_current) VALUES (1,'food','mistni',1);
        INSERT INTO cms_food_sections (id,card_id,title) VALUES (1,1,'Místní');
        INSERT INTO cms_food_items (id,card_id,section_id,title) VALUES (1,1,1,'Místní')");
    $data = [];
    foreach ($queries as $key => $query) {
        $data[$key] = $source->query($query)->fetchAll(PDO::FETCH_ASSOC);
        foodTransferCheck(count($data[$key]) === 1, 'Export excluded trash: ' . $key);
    }
    $target->beginTransaction();
    importFoodCatalog($target, $data);
    importFoodCatalog($target, $data);
    $menu = $target->query("SELECT c.id,c.is_current,c.orders_enabled,c.is_published,i.media_id,i.allergens,v.price_amount
        FROM cms_food_cards c JOIN cms_food_sections s ON s.card_id=c.id
        JOIN cms_food_items i ON i.card_id=c.id AND i.section_id=s.id
        JOIN cms_food_item_variants v ON v.card_id=c.id AND v.item_id=i.id
        WHERE c.slug='obed' AND s.title='Úterý' AND i.title='Polévka' AND v.label='Velká'")->fetch(PDO::FETCH_ASSOC);
    foodTransferCheck($menu && (int)$menu['id'] !== 1 && (int)$menu['is_current'] === 0
        && (int)$menu['is_published'] === 1 && (int)$menu['orders_enabled'] === 1
        && $menu['media_id'] === null && $menu['allergens'] === '1,7' && (float)$menu['price_amount'] === 45.0, 'Remapped catalog and local media');
    foreach (['food_cards' => 2, 'food_sections' => 2, 'food_items' => 2, 'food_item_variants' => 1] as $key => $expected) {
        foodTransferCheck((int)$target->query("SELECT COUNT(*) FROM cms_" . $key)->fetchColumn() === $expected, 'Repeated import: ' . $key);
    }
    $target->rollBack();

    foreach (['legacy', 'price', 'parent', 'duplicate', 'allergen', 'foreign', 'date'] as $problem) {
        $bad = $data;
        switch ($problem) {
            case 'legacy':
                unset($bad['food_cards'][0]['deleted_at']);
                break;
            case 'price':
                $bad['food_item_variants'][0]['price_amount'] = '-12';
                break;
            case 'parent':
                $bad['food_items'][0]['section_id'] = '1x';
                break;
            case 'duplicate':
                $bad['food_sections'][] = $bad['food_sections'][0];
                break;
            case 'allergen':
                $bad['food_items'][0]['allergens'] = '77';
                break;
            case 'foreign':
                $bad['food_cards'][] = array_replace($bad['food_cards'][0], ['id' => 9, 'slug' => 'mistni']);
                $bad['food_items'][] = array_replace($bad['food_items'][0], ['id' => 9, 'card_id' => 9]);
                $bad['food_item_variants'][0]['item_id'] = 9;
                break;
            case 'date':
                $bad['food_sections'][0]['serving_date'] = '2026-02-31';
                break;
        }
        $target->beginTransaction();
        importFoodCatalog($target, $bad);
        foodTransferCheck((int)$target->query("SELECT COUNT(*) FROM cms_food_cards WHERE slug='obed'
            AND is_published=0 AND is_current=0 AND orders_enabled=0")->fetchColumn() === 1, 'Review required: ' . $problem);
        foodTransferCheck((int)$target->query('SELECT COUNT(*) FROM cms_food_item_variants')->fetchColumn() === (int)($problem === 'legacy'), 'Variant excluded: ' . $problem);
        $target->rollBack();
    }
}
echo "OK: food catalog transfer\n";
