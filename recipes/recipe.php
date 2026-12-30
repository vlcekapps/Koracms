<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
requireHttpMethods(['GET', 'HEAD']);

if (!isModuleEnabled('recipes')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$slug = publicRouteSlug($_GET['slug'] ?? null);
$recipe = $slug !== '' ? recipeFindPublicBySlug(db_connect(), $slug) : null;
if ($recipe === null) {
    renderPublicNotFoundPage([
        'title' => 'Recept nebyl nalezen',
        'meta' => ['url' => BASE_URL . '/recipes/' . rawurlencode($slug)],
        'view_data' => [
            'title' => 'Recept nebyl nalezen',
            'message' => 'Požadovaný recept není veřejně dostupný.',
        ],
        'current_nav' => 'recipes',
        'body_class' => 'page-recipe-not-found',
    ]);
}

$pdo = db_connect();
$structure = recipeLoadStructure($pdo, (int)$recipe['id'], includeEmptyGroups: false);
$recipe['source_url'] = normalizeHttpExternalUrl((string)($recipe['source_url'] ?? ''), false);
$baseServings = recipeNullablePositiveInt($recipe['servings'] ?? null);
$listingParams = recipeListingParams($_GET);
$hasScalableIngredients = recipeCanScale($structure, $baseServings);
$requestedServings = recipeRequestedServings($hasScalableIngredients ? ($_GET['porce'] ?? null) : null, $baseServings);
$servingsError = $hasScalableIngredients && isset($_GET['porce'])
    && recipeNullablePositiveInt($_GET['porce']) !== $requestedServings;
$scalingActive = $hasScalableIngredients
    && $baseServings !== null
    && $requestedServings !== $baseServings;
['url' => $recipe['image_url'], 'alt' => $recipe['image_alt']] = recipePublicImage($recipe);
$recipe['dietary_labels'] = array_intersect_key(
    recipeDietaryFlagDefinitions(),
    array_flip(normalizeRecipeSelection($recipe['dietary_flags'] ?? '', recipeDietaryFlagDefinitions()))
);
$recipe['allergen_labels'] = array_intersect_key(
    recipeAllergenDefinitions(),
    array_flip(normalizeRecipeSelection($recipe['allergens'] ?? '', recipeAllergenDefinitions()))
);
$difficultyLabel = recipeDifficultyDefinitions()[(string)($recipe['difficulty'] ?? '')] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_SESSION['cms_user_id'])) {
    trackPageView('recipe', (int)$recipe['id']);
}

$siteName = getSetting('site_name', 'Kora CMS');
$metaTitle = trim((string)$recipe['meta_title']) !== ''
    ? (string)$recipe['meta_title']
    : (string)$recipe['title'];
$metaDescription = trim((string)$recipe['meta_description']) !== ''
    ? (string)$recipe['meta_description']
    : normalizePlainText((string)$recipe['summary']);

renderPublicPage([
    'title' => $metaTitle . ' - ' . $siteName,
    'meta' => [
        'title' => $metaTitle . ' - ' . $siteName,
        'description' => $metaDescription,
        'url' => recipePublicUrl($recipe),
        'type' => 'article',
        'image' => (string)$recipe['image_url'],
    ],
    'view' => 'modules/recipes-recipe',
    'view_data' => [
        'recipe' => $recipe,
        'listingParams' => $listingParams,
        'servingsError' => $servingsError,
        'structure' => $structure,
        'difficultyLabel' => $difficultyLabel,
        'baseServings' => $baseServings,
        'requestedServings' => $requestedServings,
        'hasScalableIngredients' => $hasScalableIngredients,
        'scalingActive' => $scalingActive,
        'shoppingUrl' => recipeShoppingPublicPath(),
    ],
    'current_nav' => 'recipes',
    'body_class' => 'page-recipe-detail',
    'page_kind' => 'detail',
    'admin_edit_url' => BASE_URL . '/admin/recipe_form.php?id=' . (int)$recipe['id'],
    'extra_head_html' => structuredDataScript(recipeStructuredData($recipe, $structure, $requestedServings)),
]);
