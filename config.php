<?php
define('DB_HOST', getenv('BLOOM_DB_HOST') ?: 'localhost');
define('DB_USER', getenv('BLOOM_DB_USER') ?: 'root');
define('DB_PASS', getenv('BLOOM_DB_PASS') ?: '');
define('DB_NAME', getenv('BLOOM_DB_NAME') ?: 'bloom_db');
define('DB_PORT', (int) (getenv('BLOOM_DB_PORT') ?: 3306));

date_default_timezone_set('Asia/Almaty');
