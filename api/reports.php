<?php
// GET api/reports.php?from=2026-09-01&to=2026-12-31 -> все SQL-отчёты за период в JSON (только администратор)
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/admin.php';
require __DIR__ . '/../lib/reports.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    abort(405, 'Method not allowed.');
}
require_admin();

foreach (['from', 'to'] as $key) {
    if (get($key) !== '' && !valid_date(get($key))) {
        abort(400, 'Dates must be in the format YYYY-MM-DD.');
    }
}
$period = report_period();
$reports = [];
foreach (array_keys(REPORTS) as $key) {
    $data = report_data($key, $period);
    unset($data['sql'], $data['about']);
    $reports[] = $data;
}
json_out(['status' => 'ok', 'from' => $period['from'], 'to' => $period['to'], 'reports' => $reports]);
