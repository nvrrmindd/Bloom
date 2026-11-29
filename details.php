<?php
require 'lib/bootstrap.php';
require 'lib/booking.php';

$service = find_service(to_id(get('id')));
if (!$service) {
    abort(404, 'This service does not exist or is no longer available.');
}
$id = (int) $service['id'];

$features = db_all('SELECT feature FROM service_features WHERE service_id = ? ORDER BY id', [$id]);
$masters = masters_for_service($id);

// средняя оценка и число отзывов по услуге
$stats = db_one(
    'SELECT AVG(r.rating) AS rating, COUNT(r.id) AS reviews
       FROM bookings b JOIN reviews r ON r.booking_id = b.id
      WHERE b.service_id = ?',
    [$id]
);
$rating = $stats['rating'] === null ? null : (float) $stats['rating'];

// последние отзывы: имя клиента сокращаем до «Имя Ф.»
$reviews = db_all(
    'SELECT r.rating, r.comment, r.created_at, u.first_name, LEFT(u.last_name, 1) AS initial, m.name AS master
       FROM reviews r
       JOIN bookings b ON b.id = r.booking_id
       JOIN users u ON u.id = b.user_id
       JOIN masters m ON m.id = b.master_id
      WHERE b.service_id = ?
      ORDER BY r.created_at DESC, r.id DESC
      LIMIT 10',
    [$id]
);

$title = $service['name'];
require 'partials/header.php';
?>
  <main class="section">
    <div class="container">
      <p class="back"><a href="services.php">← All services</a></p>
      <div class="details">
        <img class="details-img" src="<?= h($service['image']) ?>" alt="<?= h($service['name']) ?>">
        <div>
          <span class="tag"><?= h($service['category']) ?></span>
          <h1><?= h($service['name']) ?></h1>
          <p class="meta"><?= (int) $service['duration_min'] ?> min</p>
          <p class="stars"><?= h(stars($rating)) ?><?= $stats['reviews'] ? ' <span class="meta">(' . (int) $stats['reviews'] . ' review' . ($stats['reviews'] == 1 ? '' : 's') . ')</span>' : '' ?></p>
          <p><?= h($service['description']) ?></p>
<?php if ($features): ?>
          <ul>
<?php foreach ($features as $feat): ?>
            <li><?= h($feat['feature']) ?></li>
<?php endforeach; ?>
          </ul>
<?php endif; ?>
          <p class="price">from <?= h(money($service['price'])) ?></p>
<?php if ($masters): ?>
          <h2 class="subtitle">Stylists</h2>
          <ul class="master-list">
<?php foreach ($masters as $m): ?>
            <li>
              <a href="booking.php?service=<?= $id ?>&amp;master=<?= (int) $m['id'] ?>"><?= h($m['name']) ?></a>
              <span class="meta"><?= h($m['title']) ?> · <?= h(stars($m['rating'] === null ? null : (float) $m['rating'])) ?></span>
            </li>
<?php endforeach; ?>
          </ul>
          <a href="booking.php?service=<?= $id ?>" class="btn">Book now</a>
<?php else: ?>
          <p class="form-alert">No stylist is available for this service right now.</p>
<?php endif; ?>
        </div>
      </div>

      <section class="reviews">
        <h2 class="section-title">Reviews</h2>
<?php foreach ($reviews as $r): ?>
        <article class="review">
          <p class="stars"><?= h(stars((float) $r['rating'])) ?></p>
<?php if ($r['comment'] !== ''): ?>
          <p><?= h($r['comment']) ?></p>
<?php endif; ?>
          <p class="meta"><?= h(trim($r['first_name'] . ' ' . ($r['initial'] !== '' ? $r['initial'] . '.' : ''))) ?> · stylist <?= h($r['master']) ?> · <?= h(show_date($r['created_at'])) ?></p>
        </article>
<?php endforeach; ?>
<?php if (!$reviews): ?>
        <p class="empty">No reviews yet. Book this service and be the first to leave one!</p>
<?php endif; ?>
      </section>
    </div>
  </main>
<?php require 'partials/footer.php'; ?>
