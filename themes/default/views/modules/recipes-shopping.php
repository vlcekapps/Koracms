<?php
$entries = is_array($entries ?? null) ? $entries : [];
$message = trim((string)($message ?? ''));
$error = (string)($error ?? '');
$confirmError = !empty($confirmError);
$hasUnavailable = !empty($hasUnavailable);
?>
<section class="article-shell" aria-labelledby="recipe-shopping-title">
  <header class="article-shell__header">
    <p class="section-kicker">Recepty</p>
    <h1 id="recipe-shopping-title" class="article-shell__title">Nákupní seznam</h1>
    <p class="article-shell__lead">
      Seznam se ukládá jen po dobu této relace. Suroviny jsou rozdělené podle receptů.
      Zaškrtnutí surovin se neukládá. Po změně seznamu je potřeba je označit znovu.
    </p>
  </header>

  <?php if ($error !== ''): ?>
    <p class="error" role="alert" id="recipe-shopping-error">
      <?= h($error) ?>
      <?php if (is_array($retryRecipe ?? null)): ?>
        <a href="<?= h(recipePublicPath($retryRecipe)) ?>">Zpět na recept: <?= h((string)$retryRecipe['title']) ?></a>
      <?php endif; ?>
    </p>
  <?php endif; ?>
  <?php if ($message !== ''): ?><p class="success" role="status"><?= h($message) ?></p><?php endif; ?>

  <?php if ($hasUnavailable): ?>
    <p role="status">Některé uložené recepty nyní nejsou dostupné. Vyprázdněním seznamu odeberete i tyto recepty.</p>
  <?php endif; ?>
  <?php if ($entries === [] && !$hasUnavailable): ?>
    <p class="empty-state" role="status">Nákupní seznam je prázdný. Přidejte do něj recept z jeho detailu.</p>
  <?php else: ?>
    <?php foreach ($entries as $entry): ?>
      <?php
      $recipe = is_array($entry['recipe'] ?? null) ? $entry['recipe'] : [];
        $structure = is_array($entry['structure'] ?? null) ? $entry['structure'] : ['groups' => []];
        $servings = (int)($entry['servings'] ?? 1);
        $baseServings = recipeNullablePositiveInt($recipe['servings'] ?? null);
        $recipeId = (int)($recipe['id'] ?? 0);
        $titleId = 'shopping-recipe-' . $recipeId;
        $canScale = recipeCanScale($structure, $baseServings);
        $detailUrl = recipePublicPath($recipe);
        if ($canScale && $servings !== $baseServings) {
            $detailUrl = appendUrlQuery($detailUrl, ['porce' => $servings]);
        }
        ?>
      <article class="surface" aria-labelledby="<?= h($titleId) ?>">
        <h2 id="<?= h($titleId) ?>"><a href="<?= h($detailUrl) ?>"><?= h((string)$recipe['title']) ?></a></h2>
        <?php if ($canScale): ?>
          <?php $limit = recipeServingsLimit($baseServings);
            $invalid = ($servingsErrorId ?? 0) === $recipeId; ?>
          <form method="post">
            <fieldset class="button-row button-row--start">
              <legend class="sr-only">Přepočet porcí<span class="sr-only">: <?= h((string)$recipe['title']) ?></span></legend>
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="action" value="update">
              <input type="hidden" name="recipe_id" value="<?= $recipeId ?>">
              <div>
                <label for="shopping-servings-<?= $recipeId ?>">Porce<span class="sr-only">: <?= h((string)$recipe['title']) ?></span></label>
                <input type="number" id="shopping-servings-<?= $recipeId ?>" name="servings"
                       min="1" max="<?= $limit ?>" value="<?= $servings ?>" required
                       <?= $invalid ? 'aria-invalid="true"' : '' ?>
                       aria-describedby="shopping-servings-help-<?= $recipeId ?><?= $invalid ? ' recipe-shopping-error' : '' ?>">
              </div>
              <button type="submit" class="button-secondary">Přepočítat tento recept<span class="sr-only">: <?= h((string)$recipe['title']) ?></span></button>
            </fieldset>
          </form>
          <p id="shopping-servings-help-<?= $recipeId ?>" class="field-help">
            Zadejte 1 až <?= $limit ?> porcí. Přepočítají se jen číselná množství, text zůstane beze změny.
          </p>
        <?php else: ?>
          <p class="field-help">Původní množství z receptu<?= $baseServings !== null ? ' (' . h(recipeServingsLabel($baseServings)) . ')' : '' ?>. Pro přepočet chybí počet porcí nebo číselná množství.</p>
        <?php endif; ?>

        <?php foreach (($structure['groups'] ?? []) as $group): ?>
          <?php $groupTitle = trim((string)($group['title'] ?? '')); ?>
          <?php if ($groupTitle !== ''): ?><h3><?= h($groupTitle) ?></h3><?php endif; ?>
          <ul class="recipe-ingredient-list recipe-shopping-list">
          <?php foreach (($group['ingredients'] ?? []) as $ingredient): ?>
            <?php
                  if (!is_array($ingredient)) {
                      continue;
                  }
              $ingredientId = 'shopping-item-' . $recipeId . '-' . (int)($ingredient['id'] ?? 0);
              $amount = recipeIngredientAmountLabel($ingredient, $baseServings, $servings);
              ?>
            <li>
              <input type="checkbox" id="<?= h($ingredientId) ?>">
              <label for="<?= h($ingredientId) ?>">
                <?php if ($amount !== ''): ?><strong><?= h($amount) ?></strong> <?php endif; ?>
                <?= h((string)$ingredient['name']) ?>
                <?php if (trim((string)$ingredient['note']) !== ''): ?>, <?= h((string)$ingredient['note']) ?><?php endif; ?>
                <?php if ((int)$ingredient['is_optional'] === 1): ?> (volitelné)<?php endif; ?>
              </label>
            </li>
          <?php endforeach; ?>
          </ul>
        <?php endforeach; ?>

        <form method="post">
          <fieldset>
            <legend class="sr-only">Úprava nákupního seznamu</legend>
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="action" value="remove">
            <input type="hidden" name="recipe_id" value="<?= $recipeId ?>">
            <button type="submit" class="button-secondary">Odebrat recept ze seznamu<span class="sr-only">: <?= h((string)$recipe['title']) ?></span></button>
          </fieldset>
        </form>
      </article>
    <?php endforeach; ?>

    <div class="article-actions">
      <?php if ($entries !== []): ?>
        <button type="button" class="button-secondary js-print-page">Vytisknout nákupní seznam</button>
      <?php endif; ?>
      <form method="post">
        <fieldset>
          <legend class="sr-only">Vyprázdnění nákupního seznamu</legend>
          <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
          <input type="hidden" name="action" value="clear">
          <label for="confirm-shopping-clear">
            <input type="checkbox" id="confirm-shopping-clear" name="confirm_action" value="1" required aria-required="true"
                   <?= $confirmError ? 'aria-invalid="true" aria-describedby="recipe-shopping-error"' : '' ?>>
            Potvrzuji vyprázdnění celého nákupního seznamu
          </label>
          <button type="submit" class="button-secondary">Vyprázdnit seznam</button>
        </fieldset>
      </form>
    </div>
  <?php endif; ?>

  <p><a class="button-secondary" href="<?= BASE_URL ?>/recipes/index.php"><span aria-hidden="true">←</span> Zpět na recepty</a></p>
</section>
