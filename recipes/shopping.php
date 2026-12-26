<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();

if (!isModuleEnabled('recipes')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

sendNoStoreNoIndexHeaders();
requireHttpMethods(['GET', 'HEAD', 'POST']);
$pdo = db_connect();
$selection = normalizeRecipeShoppingSelection($_SESSION['recipe_shopping_list'] ?? []);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $recipeId = inputInt('post', 'recipe_id');
    $result = 'missing';
    if ($action === 'clear') {
        if (($_POST['confirm_action'] ?? '') === '1') {
            $selection = [];
            $result = 'cleared';
        } else {
            $result = 'confirm';
        }
    } elseif ($recipeId !== null && $action === 'remove' && isset($selection[$recipeId])) {
        unset($selection[$recipeId]);
        $result = 'removed';
    } elseif ($recipeId !== null && ($action === 'add' || ($action === 'update' && isset($selection[$recipeId])))) {
        $recipe = recipeFindPublicById($pdo, $recipeId);
        if ($recipe !== null) {
            $base = recipeNullablePositiveInt($recipe['servings'] ?? null);
            $canScale = recipeCanScale(recipeLoadStructure($pdo, $recipeId), $base);
            $requested = recipeNullablePositiveInt($_POST['servings'] ?? null);
            if (!$canScale && $action === 'update') {
                $result = 'fixed';
            } elseif ($canScale && ($requested === null || $requested > recipeServingsLimit($base))) {
                $result = 'servings';
            } else {
                if (!isset($selection[$recipeId]) && count($selection) >= 50) {
                    foreach (array_keys($selection) as $selectedId) {
                        if (recipeFindPublicById($pdo, $selectedId) === null) {
                            unset($selection[$selectedId]);
                        }
                    }
                }
                if (!isset($selection[$recipeId]) && count($selection) >= 50) {
                    $result = 'full';
                } else {
                    $result = isset($selection[$recipeId]) ? 'updated' : 'added';
                    $selection[$recipeId] = recipeRequestedServings($canScale ? $requested : null, $base);
                }
            }
        }
    }
    $_SESSION['recipe_shopping_list'] = $selection;
    $_SESSION['recipe_shopping_notice'] = ['result' => $result, 'id' => $recipeId];
    header('Location: ' . appendUrlQuery(recipeShoppingPublicPath(), ['msg' => $result]));
    exit;
}

$entries = [];
foreach ($selection as $recipeId => $servings) {
    $recipe = recipeFindPublicById($pdo, $recipeId);
    if ($recipe === null) {
        continue;
    }
    $structure = recipeLoadStructure($pdo, $recipeId);
    $base = recipeNullablePositiveInt($recipe['servings'] ?? null);
    $entries[] = [
        'recipe' => $recipe,
        'structure' => $structure,
        'servings' => recipeRequestedServings(recipeCanScale($structure, $base) ? $servings : null, $base),
    ];
}

$notice = $_SESSION['recipe_shopping_notice'] ?? [];
if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
    unset($_SESSION['recipe_shopping_notice']);
}
$result = $notice['result'] ?? '';
$error = match ($result) {
    'confirm' => 'Pro vyprázdnění seznamu nejprve zaškrtněte potvrzení.',
    'missing' => 'Zvolený recept už není dostupný nebo není v seznamu. Zkontrolujte aktuální seznam.',
    'full' => 'Nákupní seznam už obsahuje 50 receptů. Před přidáním dalšího některý odeberte.',
    'fixed' => 'Tento recept nelze přepočítat. Ponechali jsme původní množství.',
    'servings' => 'Počet porcí se nezměnil. Zadejte celé kladné číslo v rozsahu uvedeném u receptu.',
    default => '',
};
$message = match ($result) {
    'added' => 'Recept byl přidán do nákupního seznamu.',
    'updated' => 'Počet porcí v nákupním seznamu byl upraven.',
    'removed' => 'Recept byl z nákupního seznamu odebrán.',
    'cleared' => 'Nákupní seznam byl vyprázdněn.',
    default => '',
};
$siteName = getSetting('site_name', 'Kora CMS');

renderPublicPage([
    'title' => 'Nákupní seznam - ' . $siteName,
    'meta' => [
        'title' => 'Nákupní seznam - ' . $siteName,
        'description' => 'Osobní nákupní seznam sestavený z veřejných receptů.',
        'url' => siteUrl('/recipes/nakupni-seznam'),
        'robots' => 'noindex,nofollow',
    ],
    'view' => 'modules/recipes-shopping',
    'view_data' => [
        'entries' => $entries,
        'message' => $message,
        'error' => $error,
        'confirmError' => $result === 'confirm',
        'servingsErrorId' => $result === 'servings' ? (int)($notice['id'] ?? 0) : 0,
    ],
    'current_nav' => 'recipes',
    'body_class' => 'page-recipes-shopping',
    'page_kind' => 'detail',
]);
