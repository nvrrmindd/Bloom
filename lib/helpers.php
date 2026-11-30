<?php
// Общие функции: вывод, входные данные, CSRF, сообщения, проверка форм.

// защита от XSS: всё, что выводится из базы или от пользователя, проходит через h()
function h($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

// строковое значение из POST/GET (массивы и отсутствующие поля -> пустая строка)
function post($key)
{
    return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
}

function get($key)
{
    return isset($_GET[$key]) && is_string($_GET[$key]) ? trim($_GET[$key]) : '';
}

// положительное целое число из строки, иначе 0
function to_id($value)
{
    return is_string($value) && ctype_digit($value) && strlen($value) < 10 ? (int) $value : 0;
}

function valid_date($value)
{
    $d = DateTime::createFromFormat('!Y-m-d', $value);
    return $d && $d->format('Y-m-d') === $value;
}

function money($amount)
{
    return number_format((int) $amount, 0, '.', ' ') . ' ₸';
}

function stars($rating)
{
    if ($rating === null) {
        return 'No reviews yet';
    }
    $n = (int) round($rating);
    return str_repeat('★', $n) . str_repeat('☆', 5 - $n) . ' ' . number_format($rating, 1);
}

function show_date($date)
{
    return date('d.m.Y', strtotime($date));
}

function redirect($url)
{
    header('Location: ' . $url);
    exit;
}

function is_api()
{
    return strpos(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''), '/api/') !== false;
}

function json_out($data, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// остановить обработку с кодом ошибки (400, 403, 404, 405)
function abort($code, $message)
{
    if (is_api()) {
        json_out(['status' => 'error', 'message' => $message], $code);
    }
    http_response_code($code);
    $title = $code == 404 ? 'Page not found' : ($code == 403 ? 'Access denied' : 'Invalid request');
    require __DIR__ . '/../partials/header.php';
    echo '<main class="form-page"><div class="form-box success"><h1>' . h($title) . '</h1><p>' . h($message)
        . '</p><a class="btn" href="index.php">Home</a></div></main>';
    require __DIR__ . '/../partials/footer.php';
    exit;
}

/* ---------- CSRF ---------- */

function csrf_token()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

// вызывается перед любым изменением данных
function check_csrf($sent = null)
{
    if ($sent === null) {
        $sent = post('csrf');
    }
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        abort(403, 'Your session has expired or the request is not trusted. Reload the page and try again.');
    }
}

/* ---------- одноразовые сообщения после перенаправления ---------- */

function flash($message, $type = 'success')
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function take_flash()
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- проверка данных пользователя (регистрация и профиль) ---------- */

// возвращает массив ошибок: поле -> сообщение
function validate_user(array $d, $exceptId = 0)
{
    $errors = [];
    $name = '/^\p{L}[\p{L} \'\-]{1,49}$/u';
    if (!preg_match($name, $d['first'])) {
        $errors['first'] = 'First name: 2–50 letters.';
    }
    if (!preg_match($name, $d['last'])) {
        $errors['last'] = 'Last name: 2–50 letters.';
    }
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL) || strlen($d['email']) > 100) {
        $errors['email'] = 'Enter a valid email.';
    } elseif (db_value('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?', [$d['email'], $exceptId])) {
        $errors['email'] = 'A user with this email already exists.';
    }
    if ($d['phone'] !== '' && !preg_match('/^\+?[0-9 ]{10,16}$/', $d['phone'])) {
        $errors['phone'] = 'Invalid phone format.';
    }
    if ($d['dob'] !== '' && (!valid_date($d['dob']) || $d['dob'] < '1900-01-01' || $d['dob'] > date('Y-m-d', strtotime('-12 years')))) {
        $errors['dob'] = 'Enter a real date of birth (age 12 or older).';
    }
    return $errors;
}

function validate_password($password, $confirm)
{
    $errors = [];
    if (strlen($password) < 6 || strlen($password) > 72) {
        $errors['password'] = 'Password must be 6–72 characters.';
    }
    if ($password !== $confirm) {
        $errors['confirm'] = 'Passwords do not match.';
    }
    return $errors;
}
