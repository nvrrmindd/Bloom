<?php
// Карточка услуги в каталоге и на главной. Такую же разметку строит js/catalog.js.
function service_card($s)
{
    ?>
        <article class="card <?= h($s['cat']) ?>">
          <img class="card-img" src="<?= h($s['image']) ?>" alt="<?= h($s['name']) ?>" loading="lazy">
          <div class="card-body">
            <span class="tag"><?= h($s['category']) ?></span>
            <h3><?= h($s['name']) ?></h3>
            <p class="meta"><?= (int) $s['duration_min'] ?> min<?= $s['masters'] ? ' · ' . h($s['masters']) : '' ?></p>
            <p class="stars"><?= h(stars($s['rating'])) ?><?= $s['reviews'] ? ' <span class="meta">(' . (int) $s['reviews'] . ')</span>' : '' ?></p>
            <p class="price">from <?= h(money($s['price'])) ?></p>
            <a href="details.php?id=<?= (int) $s['id'] ?>" class="btn btn-small">Details</a>
          </div>
        </article>
    <?php
}
