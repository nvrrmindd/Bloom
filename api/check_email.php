<?php
// GET api/check_email.php?email= -> свободен ли email (проверка при регистрации)
require __DIR__ . '/../lib/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    abort(405, 'Method not allowed.');
}
$email = get('email');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    abort(400, 'Enter a valid email.');
}
$me = current_user();
$taken = db_value('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?', [$email, $me['id'] ?? 0]);
json_out(['status' => 'ok', 'available' => !$taken]);
