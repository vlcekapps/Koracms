<div class="listing-shell">
  <section class="surface" aria-labelledby="food-title">
    <div class="section-heading">
      <div>
        <p class="section-kicker">Nabídka</p>
        <h1 id="food-title" class="section-title section-title--hero">Jídelní a nápojový lístek</h1>
      </div>
    </div>

    <?php
    $foodFilterAction = BASE_URL . '/food/index.php';
    $foodFilterTitleId = 'food-index-structured-filter-title';
    $foodFilters = is_array($foodFilters ?? null) ? $foodFilters : normalizeFoodStructuredFilters([]);
    $servingDateFilter = normalizeFoodServingDate((string)($servingDateFilter ?? ''));
    $dayError = (string)($dayError ?? '');
    $foodFilterShowDay = true;
    $foodFilterHiddenFields = [];
    $foodFilterClearUrl = appendUrlQuery($foodFilterAction, foodServingDateQueryParams($servingDateFilter));
    $detailQuery = foodStructuredFilterQueryParams($foodFilters) + foodServingDateQueryParams($servingDateFilter);
    require __DIR__ . '/food-filters.php';
    ?>
    <?php if ($servingDateFilter !== '' || $dayError !== ''): ?>
      <p>
        <?php if ($servingDateFilter !== ''): ?>Den podávání: <?= h(foodServingDateLabel($servingDateFilter)) ?>.<?php endif; ?>
        <a data-food-clear-day href="<?= h(appendUrlQuery($foodFilterAction, foodStructuredFilterQueryParams($foodFilters))) ?>">Zobrazit všechny dny</a>
      </p>
    <?php endif; ?>

    <?php if ($dayError === ''): ?>
    <h2 id="food-tabs-heading" class="sr-only">Typ lístku</h2>
    <noscript>
      <p><a href="#food">Jídelní lístek</a> · <a href="#beverage">Nápojový lístek</a></p>
    </noscript>
    <div class="tabs-nav" role="tablist" aria-labelledby="food-tabs-heading" hidden
         data-default-tab="<?= !$foodCard && $beverageCard ? 'beverage' : 'food' ?>">
      <button type="button" class="tabs-nav__tab" aria-controls="food-panel-food"
              id="food-tab-food" data-tab="food" tabindex="0">Jídelní lístek</button>
      <button type="button" class="tabs-nav__tab" aria-controls="food-panel-beverage"
              id="food-tab-beverage" data-tab="beverage" tabindex="-1">Nápojový lístek</button>
    </div>

    <section id="food-panel-food" class="tab-panel" aria-labelledby="food" data-panel="food">
      <h2 id="food" tabindex="-1" class="section-title section-title--compact">Jídelní lístek</h2>
      <?php if ($foodCard): ?>
        <?php $foodCardActiveStructuredFilter = !empty($foodCard['structured_filter_active']) || !empty($foodCard['serving_date_filter_active']); ?>
        <h2 class="section-title section-title--compact">
          <a href="<?= h(foodCardPublicPath($foodCard, $detailQuery)) ?>"><?= h((string)$foodCard['title']) ?></a>
        </h2>
        <?php if ($foodCard['meta_label'] !== ''): ?>
          <p class="meta-row meta-row--tight"><?= h((string)$foodCard['meta_label']) ?></p>
        <?php endif; ?>
        <?php if (!empty($foodCard['has_structured_items'])): ?>
          <?php
          $foodStructuredSections = $foodCard['sections'];
            $foodStructuredMenuId = 'food-panel-food-menu';
            $foodStructuredMenuHeading = 'Položky jídelního lístku';
            $foodStructuredEmptyMessage = '';
            require __DIR__ . '/food-structured-menu.php';
            ?>
        <?php elseif ($foodCardActiveStructuredFilter && !empty($foodCard['has_structured_source_items'])): ?>
          <?php
            $foodStructuredSections = $foodCard['sections'];
            $foodStructuredMenuId = 'food-panel-food-menu';
            $foodStructuredMenuHeading = 'Položky jídelního lístku';
            $foodStructuredEmptyMessage = 'Aktuální jídelní lístek nemá žádnou položku odpovídající filtru.';
            require __DIR__ . '/food-structured-menu.php';
            ?>
        <?php elseif ($foodCardActiveStructuredFilter): ?>
          <p class="empty-state">Aktuální jídelní lístek nemá strukturované položky, které by šlo filtrovat.</p>
        <?php endif; ?>
        <?php if (!empty($foodCard['has_structured_items'])): ?>
          <?php if (trim((string)$foodCard['content']) !== ''): ?>
            <section class="food-menu-notes" aria-labelledby="food-panel-food-notes">
              <h3 id="food-panel-food-notes">Poznámky k lístku</h3>
              <div class="prose menu-content"><?= renderContent((string)$foodCard['content']) ?></div>
            </section>
          <?php endif; ?>
        <?php elseif (!$foodCardActiveStructuredFilter): ?>
          <div class="prose menu-content"><?= renderContent((string)$foodCard['content']) ?></div>
        <?php endif; ?>
        <div class="button-row button-row--start">
          <a class="button-secondary" href="<?= h(foodCardPublicPath($foodCard, $detailQuery)) ?>">Detail lístku<span class="sr-only">: <?= h((string)$foodCard['title']) ?></span></a>
          <?php if (foodCardCanAcceptOrders($foodCard)): ?>
            <a class="button-primary" href="<?= BASE_URL ?>/food/order.php?slug=<?= rawurlencode((string)$foodCard['slug']) ?>">Poptat objednávku</a>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <p class="empty-state">Aktuální jídelní lístek zatím není k dispozici.</p>
      <?php endif; ?>
    </section>

    <section id="food-panel-beverage" class="tab-panel" aria-labelledby="beverage" data-panel="beverage">
      <h2 id="beverage" tabindex="-1" class="section-title section-title--compact">Nápojový lístek</h2>
      <?php if ($beverageCard): ?>
        <?php $beverageCardActiveStructuredFilter = !empty($beverageCard['structured_filter_active']) || !empty($beverageCard['serving_date_filter_active']); ?>
        <h2 class="section-title section-title--compact">
          <a href="<?= h(foodCardPublicPath($beverageCard, $detailQuery)) ?>"><?= h((string)$beverageCard['title']) ?></a>
        </h2>
        <?php if ($beverageCard['meta_label'] !== ''): ?>
          <p class="meta-row meta-row--tight"><?= h((string)$beverageCard['meta_label']) ?></p>
        <?php endif; ?>
        <?php if (!empty($beverageCard['has_structured_items'])): ?>
          <?php
            $foodStructuredSections = $beverageCard['sections'];
            $foodStructuredMenuId = 'food-panel-beverage-menu';
            $foodStructuredMenuHeading = 'Položky nápojového lístku';
            $foodStructuredEmptyMessage = '';
            require __DIR__ . '/food-structured-menu.php';
            ?>
        <?php elseif ($beverageCardActiveStructuredFilter && !empty($beverageCard['has_structured_source_items'])): ?>
          <?php
            $foodStructuredSections = $beverageCard['sections'];
            $foodStructuredMenuId = 'food-panel-beverage-menu';
            $foodStructuredMenuHeading = 'Položky nápojového lístku';
            $foodStructuredEmptyMessage = 'Aktuální nápojový lístek nemá žádnou položku odpovídající filtru.';
            require __DIR__ . '/food-structured-menu.php';
            ?>
        <?php elseif ($beverageCardActiveStructuredFilter): ?>
          <p class="empty-state">Aktuální nápojový lístek nemá strukturované položky, které by šlo filtrovat.</p>
        <?php endif; ?>
        <?php if (!empty($beverageCard['has_structured_items'])): ?>
          <?php if (trim((string)$beverageCard['content']) !== ''): ?>
            <section class="food-menu-notes" aria-labelledby="food-panel-beverage-notes">
              <h3 id="food-panel-beverage-notes">Poznámky k lístku</h3>
              <div class="prose menu-content"><?= renderContent((string)$beverageCard['content']) ?></div>
            </section>
          <?php endif; ?>
        <?php elseif (!$beverageCardActiveStructuredFilter): ?>
          <div class="prose menu-content"><?= renderContent((string)$beverageCard['content']) ?></div>
        <?php endif; ?>
        <div class="button-row button-row--start">
          <a class="button-secondary" href="<?= h(foodCardPublicPath($beverageCard, $detailQuery)) ?>">Detail lístku<span class="sr-only">: <?= h((string)$beverageCard['title']) ?></span></a>
          <?php if (foodCardCanAcceptOrders($beverageCard)): ?>
            <a class="button-primary" href="<?= BASE_URL ?>/food/order.php?slug=<?= rawurlencode((string)$beverageCard['slug']) ?>">Poptat objednávku</a>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <p class="empty-state">Aktuální nápojový lístek zatím není k dispozici.</p>
      <?php endif; ?>
    </section>

    <?php endif; ?>
    <div class="article-actions">
      <a class="button-secondary" href="<?= h(appendUrlQuery(BASE_URL . '/food/archive.php', $detailQuery)) ?>">Archiv lístků</a>
    </div>
  </section>
</div>

<script nonce="<?= cspNonce() ?>">
document.addEventListener('DOMContentLoaded', function () {
  var list = document.querySelector('[aria-labelledby="food-tabs-heading"]');
  if (!list) return;
  var tabs = Array.from(list.querySelectorAll('[data-tab]'));
  var panels = tabs.map(function (tab) { return document.getElementById(tab.getAttribute('aria-controls')); });
  if (tabs.length !== 2 || panels.some(function (panel) { return !panel; })) return;
  panels.forEach(function (panel, index) {
    tabs[index].setAttribute('role', 'tab');
    panel.setAttribute('role', 'tabpanel');
    panel.setAttribute('aria-labelledby', tabs[index].id);
    panel.querySelector('h2').hidden = true;
    panel.setAttribute('tabindex', '0');
  });

  var form = document.querySelector('form.food-structured-filters');
  var clearFilters = form && form.querySelector('a.button-secondary');
  var clearDay = document.querySelector('[data-food-clear-day]');

  function activateTab(type, moveFocus, updateHash) {
    tabs.forEach(function (tab) {
      var active = tab.getAttribute('data-tab') === type;
      tab.setAttribute('aria-selected', active ? 'true' : 'false');
      tab.setAttribute('tabindex', active ? '0' : '-1');
      if (active && moveFocus) {
        tab.focus();
      }
    });

    panels.forEach(function (panel) {
      panel.hidden = panel.getAttribute('data-panel') !== type;
    });

    if (form) form.action = form.action.split('#')[0] + '#' + type;
    if (clearFilters) clearFilters.hash = type;
    if (clearDay) clearDay.hash = type;

    if (updateHash) {
      window.history.replaceState(window.history.state, '', '#' + type);
    }
  }

  tabs.forEach(function (tab, index) {
    tab.addEventListener('click', function () {
      activateTab(tab.getAttribute('data-tab'), false, true);
    });

    tab.addEventListener('keydown', function (event) {
      var nextIndex = index;
      if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
        nextIndex = (index + 1) % tabs.length;
      } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
        nextIndex = (index - 1 + tabs.length) % tabs.length;
      } else if (event.key === 'Home') {
        nextIndex = 0;
      } else if (event.key === 'End') {
        nextIndex = tabs.length - 1;
      } else {
        return;
      }

      event.preventDefault();
      activateTab(tabs[nextIndex].getAttribute('data-tab'), true, true);
    });
  });

  function showLinkedTab(event) {
    var hash = window.location.hash.slice(1);
    if (hash === 'napojovy') hash = 'beverage';
    if (hash !== 'food' && hash !== 'beverage') {
      if (event) return;
      hash = list.getAttribute('data-default-tab');
    }
    activateTab(hash, false, false);
  }
  showLinkedTab();
  list.hidden = false;
  window.addEventListener('hashchange', showLinkedTab);
});
</script>
