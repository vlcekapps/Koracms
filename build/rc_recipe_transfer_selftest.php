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
require_once dirname(__DIR__) . '/lib/recipes.php';
require_once dirname(__DIR__) . '/lib/recipe_transfer.php';

// Avoid starting an application session in an isolated database test.
function normalizeHttpExternalUrl(string $target, bool $prependScheme = true): string
{
    if ($target !== '' || $prependScheme) {
        throw new RuntimeException('Unexpected URL or implicit protocol');
    }
    return '';
}

final class RecipeTransferFixture extends KoraTestSqlite
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
    }
}

function recipeTransferCheck(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$export = (string)file_get_contents(dirname(__DIR__) . '/admin/export.php');
foreach ([false, true] as $stringify) {
    $source = new RecipeTransferFixture('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_STRINGIFY_FETCHES => $stringify,
    ]);
    $target = new RecipeTransferFixture('sqlite::memory:');
    $queries = [];
    foreach (['recipe_categories', 'recipes', 'recipe_ingredient_groups', 'recipe_ingredients', 'recipe_steps', 'media'] as $key) {
        recipeTransferCheck(preg_match('/\'' . $key . '\'\s*=>\s*"(SELECT id,(.*?)FROM cms_' . $key . '[^"]*)"/s', $export, $parts) === 1, 'Export ' . $key);
        $queries[$key] = $parts[1];
        $ddl = 'CREATE TABLE cms_' . $key . ' (id INTEGER PRIMARY KEY, ' . $parts[2] . ($key === 'recipes' ? ', deleted_at' : '') . ')';
        $source->exec($ddl);
        $target->exec($ddl);
    }
    $source->exec("INSERT INTO cms_recipe_categories (id,name,slug,is_active) VALUES (9,'Oběd','obed',1);
        INSERT INTO cms_media (id,filename,folder,mime_type,file_size,visibility) VALUES
          (7,'a.jpg','media','image/jpeg',101,'public'),(8,'b.jpg','media','image/jpeg',101,'public')");
    $target->exec("INSERT INTO cms_media (id,filename,folder,mime_type,file_size,visibility) VALUES
          (7,'other.jpg','media','image/jpeg',101,'public'),(8,'b.jpg','media','image/jpeg',101,'public')");
    foreach (['soup', 'stew', 'salad', 'missing', 'trash', 'repeat'] as $i => $slug) {
        $id = $i + 15;
        $source->exec("INSERT INTO cms_recipes (id,category_id,author_id,title,slug,media_id,status,publish_at,notes)
            VALUES ($id,9,7,'$slug','$slug',7,'published','2031-02-01 10:00:00','');
            INSERT INTO cms_recipe_ingredient_groups (id,recipe_id,title) VALUES ($id,$id,'Základ');
            INSERT INTO cms_recipe_ingredients (recipe_id,group_id,name,quantity_min) VALUES ($id,$id,'Máslo','0.1250');
            INSERT INTO cms_recipe_steps (recipe_id,instruction,media_id) VALUES ($id,'Promíchat',8)");
    }
    $source->exec("UPDATE cms_recipes SET deleted_at='2025-01-01 01:00:00' WHERE slug='trash';
        UPDATE cms_recipe_steps SET created_at='2024-01-02 12:00:00', updated_at='2025-03-04 15:06:07';
        DELETE FROM cms_recipe_steps WHERE recipe_id=18;
        INSERT INTO cms_recipe_ingredients (recipe_id,group_id,name) VALUES (16,15,'Cizí');
        INSERT INTO cms_recipe_steps (recipe_id,instruction) VALUES (17,'')");
    $data = [];
    foreach ($queries as $key => $query) {
        $data[$key] = $source->query($query)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($data[$key] as $row) {
            recipeTransferCheck((int)($row['recipe_id'] ?? 0) !== 19, 'Trashed child in ' . $key);
        }
    }
    $data['recipe_steps'][] = ['recipe_id' => 20, 'id' => 6, 'instruction' => 'Duplicate'];
    $target->beginTransaction();
    importRecipeCatalog($target, $data);
    importRecipeCatalog($target, $data);
    $soup = $target->query("SELECT * FROM cms_recipes WHERE slug='soup'")->fetch(PDO::FETCH_ASSOC);
    recipeTransferCheck($soup && $soup['status'] === 'published' && $soup['publish_at'] === '2031-02-01 10:00:00'
        && $soup['author_id'] === null && $soup['media_id'] === null && (int)$soup['category_id'] !== 9, 'Invalid recipe remapping');
    recipeTransferCheck((int)$target->query("SELECT COUNT(*) FROM cms_recipes WHERE status='draft'")->fetchColumn() === 4, 'Incomplete or invalid structure published');
    recipeTransferCheck((int)$target->query('SELECT COUNT(*) FROM cms_recipe_ingredient_groups')->fetchColumn() === 5, 'Duplicate groups');
    recipeTransferCheck((int)$target->query("SELECT COUNT(*) FROM cms_recipe_ingredients WHERE name='Cizí'")->fetchColumn() === 0, 'Foreign ingredient');
    recipeTransferCheck((int)$target->query("SELECT COUNT(*) FROM cms_recipe_ingredients i JOIN cms_recipe_ingredient_groups g
        ON g.id=i.group_id AND g.recipe_id=i.recipe_id WHERE i.quantity_min='0.1250'")->fetchColumn() === 5, 'Ingredient lost or duplicated');
    recipeTransferCheck((int)$target->query('SELECT COUNT(*) FROM cms_recipe_steps WHERE CAST(media_id AS INTEGER)=8')->fetchColumn() === 3, 'Step images not matched');
    recipeTransferCheck((int)$target->query("SELECT COUNT(*) FROM cms_recipe_steps WHERE created_at='2024-01-02 12:00:00'
        AND updated_at='2025-03-04 15:06:07'")->fetchColumn() === 3, 'Step timestamps changed');
    $target->rollBack();
    $data['recipes'][0]['allergens'] = '1,99';
    $target->beginTransaction();
    importRecipeCatalog($target, $data);
    recipeTransferCheck((int)$target->query("SELECT COUNT(*) FROM cms_recipes WHERE status='published'")->fetchColumn() === 0, 'Unknown allergen requires review');
    $target->rollBack();
    unset($data['recipes'][0]['allergens']);
    $target->exec("INSERT INTO cms_recipe_categories (name,slug,is_active) VALUES ('Oběd','obed',1)");
    $data['recipe_categories'][0]['is_active'] = 0;
    $target->beginTransaction();
    importRecipeCatalog($target, $data);
    recipeTransferCheck((int)$target->query("SELECT COUNT(*) FROM cms_recipes WHERE status='published'")->fetchColumn() === 0, 'Category collision exposed recipe');
    $target->rollBack();
}

echo "Recipe transfer self-test OK.\n";
