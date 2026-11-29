<?php
require 'lib/bootstrap.php';
require 'lib/catalog.php';
require 'lib/booking.php';
require 'partials/service_card.php';

$me = current_user();
// 4 самые популярные услуги (по числу записей)
$popular = catalog_search(['q' => '', 'cat' => '', 'max' => 0, 'sort' => 'popular', 'page' => 1], 4)['items'];

// ближайший визит вошедшего клиента
$next = null;
if ($me) {
    $next = db_one(
        "SELECT b.id, b.booking_date, b.start_time, s.name AS service, m.name AS master
           FROM bookings b JOIN services s ON s.id = b.service_id JOIN masters m ON m.id = b.master_id
          WHERE b.user_id = ? AND b.status IN ('pending', 'confirmed')
            AND TIMESTAMP(b.booking_date, b.start_time) > NOW()
          ORDER BY b.booking_date, b.start_time
          LIMIT 1",
        [(int) $me['id']]
    );
}
$counts = db_one(
    "SELECT (SELECT COUNT(*) FROM services WHERE is_active = 1) AS services,
            (SELECT COUNT(*) FROM masters WHERE is_active = 1) AS masters,
            (SELECT ROUND(AVG(rating), 1) FROM reviews) AS rating"
);

$title = 'Home';
require 'partials/header.php';
?>
  <main>
    <section class="hero">
      <div class="container">
        <img src="images/hero-tools.png" alt="Stylist tools">
        <div>
<?php if ($me): ?>
          <small>Hi, <?= h($me['first_name']) ?></small>
<?php else: ?>
          <small>Bloom Beauty Salon</small>
<?php endif; ?>
          <h1>Book your<br>beauty</h1>
          <p>Choose a service, a stylist and a free slot — book your visit online in a couple of minutes.</p>
<?php if ($next): ?>
          <p class="next-visit">Your next visit: <b><?= h($next['service']) ?></b> with <?= h($next['master']) ?>,
            <?= h(show_date($next['booking_date'])) ?> at <?= h(short_time($next['start_time'])) ?>.
            <a href="profile.php#bookings">My bookings</a></p>
<?php endif; ?>
          <div class="actions">
            <a href="booking.php" class="btn btn-outline">Book now</a>
            <a href="services.php" class="link">View services</a>
          </div>
        </div>
      </div>
    </section>

    <section class="section">
      <div class="container">
        <h2 class="section-title">Why Bloom</h2>
        <div class="features">
          <div class="feature">
            <img class="icon" src="images/items/scissors.png" alt="">
            <h3><?= (int) $counts['services'] ?> services</h3>
            <p>Haircuts, coloring, manicure, facials and makeup.</p>
          </div>
          <div class="feature">
            <img class="icon" src="images/items/dryer.png" alt="">
            <h3><?= (int) $counts['masters'] ?> stylists</h3>
            <p>An experienced team<?= $counts['rating'] ? ' with an average rating of ' . h($counts['rating']) . ' ★' : '' ?>.</p>
          </div>
          <div class="feature">
            <img class="icon" src="images/items/comb.png" alt="">
            <h3>Online schedule</h3>
            <p>See free slots and pick a convenient date and time.</p>
          </div>
        </div>
      </div>
    </section>

    <section class="section">
      <div class="container">
        <h2 class="section-title">Popular services</h2>
        <div class="grid">
<?php foreach ($popular as $s) {
    service_card($s);
} ?>
        </div>
        <p class="center"><a href="services.php" class="btn">All services</a></p>
      </div>
    </section>
  </main>
<?php require 'partials/footer.php'; ?>
