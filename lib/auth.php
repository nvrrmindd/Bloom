<?php
// Вход, выход и права доступа. Роль всегда берётся из базы, а не из браузера.

function current_user()
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (isset($_SESSION['user_id'])) {
            $user = db_one(
                'SELECT u.id, u.first_name, u.last_name, u.email, u.phone, u.dob, u.password_hash, r.name AS role
                 FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?',
                [(int) $_SESSION['user_id']]
            );
        }
    }
    return $user;
}

function is_admin()
{
    $u = current_user();
    return $u && $u['role'] === 'admin';
}

function full_name($user)
{
    return trim($user['first_name'] . ' ' . $user['last_name']);
}

function login_user($id)
{
    session_regenerate_id(true); // новый идентификатор сессии: защита от session fixation
    $_SESSION['user_id'] = (int) $id;
    unset($_SESSION['csrf']);
}

function logout_user()
{
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    session_destroy();
}

// страница только для вошедших
function require_login()
{
    $user = current_user();
    if (!$user) {
        if (is_api()) {
            abort(401, 'Please log in.');
        }
        redirect('login.php');
    }
    return $user;
}

// страница только для администратора
function require_admin()
{
    $user = require_login();
    if ($user['role'] !== 'admin') {
        abort(403, 'This page is only for administrators.');
    }
    return $user;
}
