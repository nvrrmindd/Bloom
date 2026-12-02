<?php
require 'lib/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    abort(405, 'Use the Log out button.');
}
check_csrf();
logout_user();
redirect('login.php');
