<?php
// POST api/booking_status.php  {"id": 10226, "status": "cancelled"}  (заголовок X-CSRF-Token)
// Клиент может только отменить свою будущую запись; администратор — поставить любой статус.
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/booking.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    abort(405, 'Method not allowed.');
}
$user = require_login();
check_csrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');

$body = json_decode(file_get_contents('php://input'), true);
$id = is_array($body) && is_int($body['id'] ?? null) ? $body['id'] : 0;
$status = is_array($body) && is_string($body['status'] ?? null) ? $body['status'] : '';
if ($id <= 0 || $status === '') {
    abort(400, 'Send a booking id and a status.');
}

$error = change_booking_status($id, $status, $user);
if ($error) {
    abort($error === 'Booking not found.' ? 404 : 400, $error);
}
$b = find_booking($id, $user);
json_out([
    'status'  => 'ok',
    'booking' => ['id' => (int) $b['id'], 'status' => $b['status'], 'label' => $b['label']],
]);
