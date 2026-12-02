<?php
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/catalog.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    abort(405, 'Method not allowed.');
}
$f = catalog_filters();
$result = catalog_search($f);
json_out([
    'status' => 'ok',
    'total'  => $result['total'],
    'page'   => $result['page'],
    'pages'  => $result['pages'],
    'items'  => array_map('service_json', $result['items']),
]);
