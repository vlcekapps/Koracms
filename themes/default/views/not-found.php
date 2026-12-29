<div class="surface surface--narrow not-found">
  <p class="section-kicker">Chyba 404</p>
  <h1 id="not-found-title" class="section-title section-title--hero"><?= h($title) ?></h1>
  <p><?= h($message ?? 'Požadovaný obsah se nepodařilo najít nebo už není veřejně dostupný.') ?></p>
  <nav aria-labelledby="not-found-links">
    <h2 id="not-found-links" class="section-title section-title--compact">Kam dál?</h2>
    <ul class="link-list">
      <li><a href="<?= h(BASE_URL . '/index.php') ?>">Přejít na úvodní stránku</a></li>
      <li><a href="<?= h(BASE_URL . '/search.php') ?>">Vyhledat obsah na webu</a></li>
      <?php if (!empty($showContact)): ?>
        <li><a href="<?= h(BASE_URL . '/contact/index.php') ?>">Kontaktovat provozovatele webu</a></li>
      <?php endif; ?>
    </ul>
  </nav>
</div>
