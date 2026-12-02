<?php
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (preg_match('~(^/+(lib|partials|database|data|tests)/)|(/\.)|(^/+config\.php)|(\.(sql|md|docx|log|lock)$)~i', $path)) {
    http_response_code(403);
    exit('Access denied');
}
if ($path !== '/' && !file_exists(__DIR__ . $path)) {
    require __DIR__ . '/404.php';
    exit;
}
return false;
