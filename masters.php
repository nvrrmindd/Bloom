<?php
require 'lib/bootstrap.php';
require 'lib/booking.php';

// мастера: услуги, средняя оценка, число отзывов и выполненных визитов
$masters = db_all(
    "SELECT m.id, m.name, m.title, m.photo,
            GROUP_CONCAT(DISTINCT s.name ORDER BY s.name SEPARATOR ', ') AS services,
            (SELECT AVG(r.rating) FROM bookings b JOIN reviews r ON r.booking_id = b.id WHERE b.master_id = m.id) AS rating,
            (SELECT COUNT(*) FROM bookings b JOIN reviews r ON r.booking_id = b.id WHERE b.master_id = m.id) AS reviews,
            (SELECT COUNT(*) FROM bookings b WHERE b.master_id = m.id AND b.status = 'completed') AS visits
       FROM masters m
       LEFT JOIN master_services ms ON ms.master_id = m.id
       LEFT JOIN services s ON s.id = ms.service_id AND s.is_active = 1
      WHERE m.is_active = 1
      GROUP BY m.id
      ORDER BY m.name"
);

// расписание на выбранный день (по умолчанию — сегодня)
$day = get('date');
if (!valid_date($day)) {
    $day = date('Y-m-d');
}
$hours = range(to_minutes(OPEN_TIME), to_minutes(CLOSE_TIME) - 60, 60);
$bookings = db_all(
    "SELECT master_id, start_time, end_time FROM bookings
      WHERE booking_date = ? AND status <> 'cancelled'",
    [$day]
);
// занят ли мастер в течение часа [h, h+60)
function hour_busy($bookings, $masterId, $h)
{
    foreach ($bookings as $b) {
        if ((int) $b['master_id'] === (int) $masterId
            && to_minutes($b['start_time']) < $h + 60 && to_minutes($b['end_time']) > $h) {
            return true;
        }
    }
    return false;
}

$title = 'Stylists';
require 'partials/header.php';
?>
  <section class="page-banner">
    <h1>Our stylists</h1>
  </section>

  <main class="section">
    <div class="container">
      <div class="grid">
<?php foreach ($masters as $m): ?>
        <article class="card master">
          <img class="avatar" src="<?= h($m['photo']) ?>" alt="<?= h($m['name']) ?>" loading="lazy">
          <div class="card-body">
            <h3><?= h($m['name']) ?></h3>
            <p class="meta"><?= h($m['title']) ?></p>
            <p class="stars"><?= h(stars($m['rating'] === null ? null : (float) $m['rating'])) ?></p>
            <p class="meta"><?= (int) $m['reviews'] ?> reviews · <?= (int) $m['visits'] ?> visits</p>
<?php if ($m['services']): ?>
            <p class="master-services"><?= h($m['services']) ?></p>
<?php endif; ?>
            <a href="booking.php?master=<?= (int) $m['id'] ?>" class="btn btn-small">Book now</a>
          </div>
        </article>
<?php endforeach; ?>
      </div>

      <h2 class="section-title schedule-title" id="schedule">Schedule for <?= h(date('F j, Y', strtotime($day))) ?></h2>
      <form method="get" action="masters.php#schedule" class="search-bar narrow" data-autosubmit>
        <label class="visually-hidden" for="date">Date</label>
        <input type="date" id="date" name="date" value="<?= h($day) ?>">
        <noscript><button class="btn btn-small">Show</button></noscript>
      </form>
      <div class="table-wrap">
        <table class="schedule">
          <caption class="visually-hidden">Busy and free hours of each stylist</caption>
          <thead>
            <tr><th scope="col">Stylist</th><?php foreach ($hours as $h): ?><th scope="col"><?= to_time($h) ?></th><?php endforeach; ?></tr>
          </thead>
          <tbody>
<?php foreach ($masters as $m): ?>
            <tr>
              <th scope="row"><?= h($m['name']) ?></th>
<?php foreach ($hours as $h): ?>
<?php if (hour_busy($bookings, $m['id'], $h)): ?>
              <td><span class="status busy">booked</span></td>
<?php else: ?>
              <td><span class="status free">free</span></td>
<?php endif; ?>
<?php endforeach; ?>
            </tr>
<?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>
<?php require 'partials/footer.php'; ?>
