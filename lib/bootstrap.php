<?php
// Подключается первой строкой на каждой странице: настройки, база, сессия, общие функции.
require __DIR__ . '/../config.php';
require __DIR__ . '/db.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/auth.php';

ini_set('display_errors', '0'); // посетитель не должен видеть технические подробности

// любая непойманная ошибка (в том числе базы данных) -> понятная страница, детали в лог
set_exception_handler(function ($e) {
    error_log('Bloom: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
    $message = $e instanceof mysqli_sql_exception
        ? 'The database is not available right now. Please try again later.'
        : 'Something went wrong. Please try again.';
    if (is_api()) {
        json_out(['status' => 'error', 'message' => $message], 500);
    }
    http_response_code(500);
    echo '<!DOCTYPE html><meta charset="UTF-8"><title>Error — Bloom Salon</title>'
        . '<link rel="stylesheet" href="css/style.css"><main class="form-page"><div class="form-box success">'
        . '<h1>Error</h1><p>' . h($message) . '</p><a class="btn" href="index.php">Home</a></div></main>';
    exit;
});

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
ini_set('session.use_strict_mode', '1');
session_start();

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
