<?php
require 'lib/bootstrap.php';
require 'lib/booking.php';
require 'lib/admin.php';
require 'partials/admin_layout.php';

require_admin();

// главные цифры одним запросом (подзапросы в SELECT)
$stats = db_one(
    "SELECT (SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.name = 'client') AS clients,
            (SELECT COUNT(*) FROM services WHERE is_active = 1) AS services,
            (SELECT COUNT(*) FROM masters WHERE is_active = 1) AS masters,
            (SELECT COUNT(*) FROM bookings WHERE booking_date >= CURDATE() AND status IN ('pending', 'confirmed')) AS upcoming,
            (SELECT COUNT(*) FROM bookings WHERE status = 'pending') AS pending,
            (SELECT COALESCE(SUM(price), 0) FROM bookings
              WHERE status = 'completed' AND booking_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')) AS revenue_month,
            (SELECT ROUND(AVG(rating), 2) FROM reviews) AS rating"
);

// записи на сегодня и завтра
$soon = db_all(
    "SELECT b.id, b.booking_date, b.start_time, b.status, st.label,
            CONCAT(u.first_name, ' ', u.last_name) AS client, s.name AS service, m.name AS master
       FROM bookings b
       JOIN users u ON u.id = b.user_id
       JOIN services s ON s.id = b.service_id
       JOIN masters m ON m.id = b.master_id
       JOIN booking_statuses st ON st.code = b.status
      WHERE b.booking_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 1 DAY
        AND b.status <> 'cancelled'
      ORDER BY b.booking_date, b.start_time"
);

// загрузка мастеров на ближайшие 7 дней
$load = db_all(
    "SELECT m.name,
            COUNT(b.id) AS bookings,
            COALESCE(SUM(TIMESTAMPDIFF(MINUTE, b.start_time, b.end_time)), 0) AS minutes
       FROM masters m
       LEFT JOIN bookings b ON b.master_id = m.id
            AND b.status IN ('pending', 'confirmed')
            AND b.booking_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 6 DAY
      WHERE m.is_active = 1
      GROUP BY m.id, m.name
      ORDER BY minutes DESC, m.name"
);
$workMinutes = 7 * (to_minutes(CLOSE_TIME) - to_minutes(OPEN_TIME));

admin_start('Dashboard');
?>
      <div class="stats">
        <div class="stat"><b><?= (int) $stats['upcoming'] ?></b>Upcoming bookings</div>
        <div class="stat"><b><?= (int) $stats['pending'] ?></b>Waiting for confirmation</div>
        <div class="stat"><b><?= h(money($stats['revenue_month'])) ?></b>Revenue this month</div>
        <div class="stat"><b><?= $stats['rating'] === null ? '—' : h($stats['rating']) ?></b>Average rating</div>
        <div class="stat"><b><?= (int) $stats['clients'] ?></b>Clients</div>
        <div class="stat"><b><?= (int) $stats['services'] ?></b>Active services</div>
        <div class="stat"><b><?= (int) $stats['masters'] ?></b>Active stylists</div>
        <div class="stat"><a class="btn btn-small" href="reports.php">Open SQL reports</a></div>
      </div>

      <h2>Today and tomorrow</h2>
      <div class="table-wrap">
        <table data-sortable>
          <thead><tr><th scope="col">№</th><th scope="col">Date</th><th scope="col">Client</th><th scope="col">Service</th><th scope="col">Stylist</th><th scope="col">Status</th></tr></thead>
          <tbody>
<?php foreach ($soon as $b): ?>
            <tr>
              <td data-value="<?= (int) $b['id'] ?>"><a href="admin_bookings.php?view=<?= (int) $b['id'] ?>">#<?= (int) $b['id'] ?></a></td>
              <td data-value="<?= h($b['booking_date'] . ' ' . $b['start_time']) ?>"><?= h(show_date($b['booking_date'])) ?> <?= h(short_time($b['start_time'])) ?></td>
              <td><?= h($b['client']) ?></td>
              <td><?= h($b['service']) ?></td>
              <td><?= h($b['master']) ?></td>
              <td><span class="status <?= h($b['status']) ?>"><?= h($b['label']) ?></span></td>
            </tr>
<?php endforeach; ?>
<?php if (!$soon): ?>
            <tr><td colspan="6">No bookings for today and tomorrow.</td></tr>
<?php endif; ?>
          </tbody>
        </table>
      </div>

      <h2>Stylist load for the next 7 days</h2>
      <div class="table-wrap">
        <table>
          <thead><tr><th scope="col">Stylist</th><th scope="col">Bookings</th><th scope="col">Booked time</th><th scope="col">Load</th></tr></thead>
          <tbody>
<?php foreach ($load as $row):
    $pct = (int) round($row['minutes'] / $workMinutes * 100); ?>
            <tr>
              <td><?= h($row['name']) ?></td>
              <td><?= (int) $row['bookings'] ?></td>
              <td><?= intdiv((int) $row['minutes'], 60) ?> h <?= (int) $row['minutes'] % 60 ?> min</td>
              <td><span class="bar" style="--w: <?= min(100, $pct) ?>%"></span> <?= $pct ?>%</td>
            </tr>
<?php endforeach; ?>
          </tbody>
        </table>
      </div>
<?php admin_end(); ?>
