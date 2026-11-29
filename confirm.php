<?php
require 'lib/bootstrap.php';
require 'lib/booking.php';

$me = require_login();
// чужую запись не показываем: для клиента её как будто нет
$booking = find_booking(to_id(get('id')), $me);
if (!$booking) {
    abort(404, 'Booking not found.');
}

$title = 'Booking confirmed';
require 'partials/header.php';
?>
  <main class="form-page">
    <div class="form-box success">
      <div class="check" aria-hidden="true">✓</div>
      <h1>Booking received</h1>
      <p>See you at Bloom! The salon will confirm your visit soon.</p>
      <dl>
        <dt>Booking ID</dt><dd>#<?= (int) $booking['id'] ?></dd>
        <dt>Service</dt><dd><?= h($booking['service']) ?></dd>
        <dt>Stylist</dt><dd><?= h($booking['master']) ?></dd>
        <dt>Date and time</dt><dd><?= h(show_date($booking['booking_date'])) ?>, <?= h(short_time($booking['start_time'])) ?>–<?= h(short_time($booking['end_time'])) ?></dd>
        <dt>Price</dt><dd><?= h(money($booking['price'])) ?></dd>
        <dt>Status</dt><dd><span class="status <?= h($booking['status']) ?>"><?= h($booking['label']) ?></span></dd>
      </dl>
      <a href="profile.php#bookings" class="btn">View my bookings</a>
    </div>
  </main>
<?php require 'partials/footer.php'; ?>
