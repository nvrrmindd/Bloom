<?php
require 'lib/bootstrap.php';
require 'lib/catalog.php';
require 'partials/service_card.php';

$f = catalog_filters();
$result = catalog_search($f);
$cats = categories();

$title = 'Services';
$scripts = ['catalog.js'];
require 'partials/header.php';
?>
  <section class="page-banner">
    <h1>Our services</h1>
  </section>

  <main class="section">
    <div class="container">
      <!-- без JS форма работает обычным GET-запросом; js/catalog.js обновляет результаты без перезагрузки -->
      <form class="search-bar" action="services.php" method="get" role="search" id="catalog-form">
        <label class="visually-hidden" for="q">Search</label>
        <input type="search" id="q" name="q" value="<?= h($f['q']) ?>" maxlength="60" placeholder="Search a service or stylist..." autocomplete="off">
        <label class="visually-hidden" for="cat">Category</label>
        <select id="cat" name="cat">
          <option value="">All categories</option>
<?php foreach ($cats as $c): ?>
          <option value="<?= h($c['slug']) ?>"<?= $f['cat'] === $c['slug'] ? ' selected' : '' ?>><?= h($c['name']) ?></option>
<?php endforeach; ?>
        </select>
        <label class="visually-hidden" for="max">Price</label>
        <select id="max" name="max">
          <option value="">Any price</option>
<?php foreach (CATALOG_PRICES as $value => $label): ?>
          <option value="<?= $value ?>"<?= $f['max'] === $value ? ' selected' : '' ?>><?= h($label) ?></option>
<?php endforeach; ?>
        </select>
        <label class="visually-hidden" for="sort">Sort by</label>
        <select id="sort" name="sort">
<?php foreach (CATALOG_SORTS as $value => [$label]): ?>
          <option value="<?= h($value) ?>"<?= $f['sort'] === $value ? ' selected' : '' ?>><?= h($label) ?></option>
<?php endforeach; ?>
        </select>
        <button class="btn">Search</button>
      </form>

      <div class="loading" id="catalog-loading" hidden><span class="spinner"></span> Loading…</div>
      <p class="result-count" id="catalog-count" aria-live="polite">
        <?= $result['total'] ?> service<?= $result['total'] === 1 ? '' : 's' ?> found
      </p>

      <div class="empty" id="catalog-empty"<?= $result['items'] ? ' hidden' : '' ?>>
        Nothing found. Try another word or <a href="services.php">reset the filters</a>.
      </div>

      <div class="grid" id="catalog-grid">
<?php foreach ($result['items'] as $s) {
    service_card($s);
} ?>
      </div>

      <nav class="pagination" id="catalog-pages" aria-label="Pages">
<?php if ($result['pages'] > 1): ?>
<?php for ($p = 1; $p <= $result['pages']; $p++): ?>
        <a href="<?= h(catalog_url($f, $p)) ?>" data-page="<?= $p ?>"<?= $p === $result['page'] ? ' class="active" aria-current="page"' : '' ?>><?= $p ?></a>
<?php endfor; ?>
<?php endif; ?>
      </nav>
    </div>
  </main>
<?php require 'partials/footer.php'; ?>
