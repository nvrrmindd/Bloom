<?php
// GET api/slots.php?service=ID[&master=ID&date=YYYY-MM-DD]
// -> мастера, которые выполняют услугу, и (если выбраны мастер и дата) свободное время начала записи
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/booking.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    abort(405, 'Method not allowed.');
}
$service = find_service(to_id(get('service')));
if (!$service) {
    abort(404, 'Service not found.');
}

$masters = [];
foreach (masters_for_service($service['id']) as $m) {
    $masters[] = ['id' => (int) $m['id'], 'name' => $m['name'], 'title' => $m['title']];
}

$slots = null;
$masterId = to_id(get('master'));
$date = get('date');
if ($masterId && $date !== '') {
    if (!in_array($masterId, array_column($masters, 'id'), true)) {
        abort(400, 'This stylist does not perform the selected service.');
    }
    if (!valid_date($date) || $date < date('Y-m-d') || $date > last_booking_day()) {
        abort(400, 'Choose a date between today and ' . show_date(last_booking_day()) . '.');
    }
    $slots = free_slots($masterId, $date, (int) $service['duration_min']);
}

json_out([
    'status'  => 'ok',
    'service' => ['id' => (int) $service['id'], 'name' => $service['name'], 'duration' => (int) $service['duration_min'], 'price' => money($service['price'])],
    'masters' => $masters,
    'slots'   => $slots,
]);
