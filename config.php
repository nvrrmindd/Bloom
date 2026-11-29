<?php
// Настройки подключения к базе. Значения по умолчанию подходят для XAMPP;
// на хостинге их можно задать переменными окружения или изменить здесь.
define('DB_HOST', getenv('BLOOM_DB_HOST') ?: 'localhost');
define('DB_USER', getenv('BLOOM_DB_USER') ?: 'root');
define('DB_PASS', getenv('BLOOM_DB_PASS') ?: '');
define('DB_NAME', getenv('BLOOM_DB_NAME') ?: 'bloom_db');

date_default_timezone_set('Asia/Almaty');
