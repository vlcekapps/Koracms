<?php
$foodFilterAction = (string)($foodFilterAction ?? (BASE_URL . '/food/archive.php'));
$foodFilterClearUrl = (string)($foodFilterClearUrl ?? $foodFilterAction);
$foodFilters = is_array($foodFilters ?? null) ? $foodFilters : normalizeFoodStructuredFilters([]);
$foodFilterHiddenFields = is_array($foodFilterHiddenFields ?? null) ? $foodFilterHiddenFields : [];
$foodFilterSummary = foodStructuredFilterSummary($foodFilters);
$foodFilterTitleId = (string)($foodFilterTitleId ?? 'food-structured-filters-title');
$foodFilterDescriptionId = $foodFilterTitleId . '-description';
$dietaryDefinitions = foodDietaryFlagDefinitions();
$allergenDefinitions = foodAllergenDefinitions();
?>
<form class="filter-bar filter-bar--stack food-structured-filters" action="<?= h($foodFilterAction) ?>" method="get" aria-labelledby="<?= h($foodFilterTitleId) ?>" aria-describedby="<?= h($foodFilterDescriptionId) ?>">
  <fieldset class="filter-bar__fieldset">
    <legend id="<?= h($foodFilterTitleId) ?>" class="filter-bar__legend">Filtrovat položky lístku</legend>
    <p id="<?= h($foodFilterDescriptionId) ?>" class="field-help field-help--flush">Filtr porovnává všechny zvolené podmínky u jedné položky. Vychází jen z údajů správce. Neuvedený alergen neznamená, že ho jídlo neobsahuje. Dostupnost jednotlivých variant ověřte v lístku.</p>

    <?php foreach ($foodFilterHiddenFields as $hiddenName => $hiddenValue): ?>
      <?php if (is_array($hiddenValue)): ?>
        <?php foreach ($hiddenValue as $key => $value): ?>
          <input type="hidden" name="<?= h($hiddenName . '[' . $key . ']') ?>" value="<?= h((string)$value) ?>">
        <?php endforeach; ?>
      <?php elseif ($hiddenValue !== null && $hiddenValue !== ''): ?>
        <input type="hidden" name="<?= h((string)$hiddenName) ?>" value="<?= h((string)$hiddenValue) ?>">
      <?php endif; ?>
    <?php endforeach; ?>

    <?php if (!empty($foodFilterShowDay)): ?>
      <div class="form-group">
        <label for="food-index-day">Den podávání</label>
        <input id="food-index-day" class="form-control" type="date" name="den" value="<?= h($servingDateFilter) ?>"<?= $dayError !== '' ? ' aria-invalid="true" aria-describedby="food-index-day-error"' : '' ?>>
        <?php if ($dayError !== ''): ?>
          <p id="food-index-day-error" class="field-error" role="alert" aria-atomic="true"><?= h($dayError) ?></p>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <div class="food-filter-grid">
      <fieldset class="food-filter-group">
        <legend>Dietní štítky</legend>
        <div class="food-filter-options">
          <?php foreach ($dietaryDefinitions as $flagKey => $flagLabel): ?>
            <?php $dietaryInputId = $foodFilterTitleId . '-diet-' . (string)$flagKey; ?>
            <label for="<?= h($dietaryInputId) ?>">
              <input id="<?= h($dietaryInputId) ?>" type="checkbox" name="dieta[]" value="<?= h($flagKey) ?>"<?= in_array($flagKey, $foodFilters['dietary_flags'] ?? [], true) ? ' checked' : '' ?>>
              <?= h($flagLabel) ?>
            </label>
          <?php endforeach; ?>
        </div>
      </fieldset>

      <fieldset class="food-filter-group">
        <legend>Zobrazit položky bez alergenů</legend>
        <div class="food-filter-options">
          <?php foreach ($allergenDefinitions as $allergenNumber => $allergenLabel): ?>
            <?php $allergenInputId = $foodFilterTitleId . '-allergen-' . (int)$allergenNumber; ?>
            <label for="<?= h($allergenInputId) ?>">
              <input id="<?= h($allergenInputId) ?>" type="checkbox" name="bez_alergenu[]" value="<?= (int)$allergenNumber ?>"<?= in_array((int)$allergenNumber, $foodFilters['excluded_allergens'] ?? [], true) ? ' checked' : '' ?>>
              <?= (int)$allergenNumber ?> - <?= h($allergenLabel) ?>
            </label>
          <?php endforeach; ?>
        </div>
      </fieldset>

      <fieldset class="food-filter-group">
        <legend>Dostupnost</legend>
        <?php $availableInputId = $foodFilterTitleId . '-available'; ?>
        <label for="<?= h($availableInputId) ?>">
          <input id="<?= h($availableInputId) ?>" type="checkbox" name="pouze_dostupne" value="1"<?= !empty($foodFilters['available_only']) ? ' checked' : '' ?>>
          Pouze položky označené jako dostupné
        </label>
      </fieldset>
    </div>

    <div class="button-row button-row--start">
      <button class="button-primary" type="submit">Použít filtr položek</button>
      <?php if (foodStructuredFiltersAreActive($foodFilters)): ?>
        <a class="button-secondary" href="<?= h($foodFilterClearUrl) ?>">Zrušit filtr položek</a>
      <?php endif; ?>
    </div>
  </fieldset>
</form>

<?php if ($foodFilterSummary !== [] && ($foodFilterShowSummary ?? true)): ?>
  <p class="meta-row meta-row--tight">
    <strong>Aktivní filtr položek:</strong>
    <span><?= h(implode(', ', $foodFilterSummary)) ?></span>
  </p>
<?php endif; ?>
