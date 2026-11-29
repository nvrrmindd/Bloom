<?php
require 'lib/bootstrap.php';

// выход только по POST с CSRF-токеном: чужая ссылка не сможет разлогинить пользователя
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    abort(405, 'Use the Log out button.');
}
check_csrf();
logout_user();
redirect('login.php');
