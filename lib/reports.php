<?php
// SQL-отчёты для администратора. Каждый отчёт — один запрос с параметрами (период дат).
// Отчёты показываются на reports.php и отдаются в JSON через api/reports.php.
//
// cols: столбец результата => [заголовок, формат]; форматы: text, int, money, pct, rating, date, month
// bar:  столбец, по которому рисуется полоска (доля от максимума в отчёте)
// params: какие значения подставить вместо ? по порядку (from / to — границы периода)

const REPORTS = [
    'revenue_by_month' => [
        'title'  => 'Revenue by month',
        'about'  => 'Date-based report: completed visits, revenue and average check per month (GROUP BY month, COUNT, SUM, AVG).',
        'sql'    => "SELECT DATE_FORMAT(b.booking_date, '%Y-%m') AS month,
       COUNT(*)                       AS visits,
       SUM(b.price)                   AS revenue,
       ROUND(AVG(b.price))            AS avg_check,
       COUNT(DISTINCT b.user_id)      AS clients
  FROM bookings b
 WHERE b.status = 'completed'
   AND b.booking_date BETWEEN ? AND ?
 GROUP BY DATE_FORMAT(b.booking_date, '%Y-%m')
 ORDER BY month",
        'params' => ['from', 'to'],
        'cols'   => ['month' => ['Month', 'month'], 'visits' => ['Visits', 'int'], 'revenue' => ['Revenue', 'money'],
                     'avg_check' => ['Average check', 'money'], 'clients' => ['Clients', 'int']],
        'bar'    => 'revenue',
    ],
    'revenue_by_category' => [
        'title'  => 'Revenue by category',
        'about'  => 'Three tables (bookings → services → categories) with SUM and a subquery for the share of the total.',
        'sql'    => "SELECT c.name                 AS category,
       COUNT(b.id)            AS visits,
       SUM(b.price)           AS revenue,
       ROUND(100 * SUM(b.price) / (SELECT SUM(b2.price) FROM bookings b2
                                    WHERE b2.status = 'completed'
                                      AND b2.booking_date BETWEEN ? AND ?), 1) AS share
  FROM bookings b
  JOIN services s   ON s.id = b.service_id
  JOIN categories c ON c.id = s.category_id
 WHERE b.status = 'completed'
   AND b.booking_date BETWEEN ? AND ?
 GROUP BY c.id, c.name
 ORDER BY revenue DESC",
        'params' => ['from', 'to', 'from', 'to'],
        'cols'   => ['category' => ['Category', 'text'], 'visits' => ['Visits', 'int'], 'revenue' => ['Revenue', 'money'], 'share' => ['Share', 'pct']],
        'bar'    => 'share',
    ],
    'stylist_performance' => [
        'title'  => 'Stylist performance',
        'about'  => 'LEFT JOIN keeps stylists without bookings in the period; conditional aggregates count visits, cancellations and revenue, AVG gives the rating.',
        'sql'    => "SELECT m.name                                                    AS stylist,
       COUNT(b.id)                                               AS bookings,
       SUM(b.status = 'completed')                               AS visits,
       SUM(b.status = 'cancelled')                               AS cancelled,
       COALESCE(SUM(CASE WHEN b.status = 'completed' THEN b.price END), 0) AS revenue,
       ROUND(AVG(r.rating), 2)                                   AS rating
  FROM masters m
  LEFT JOIN bookings b ON b.master_id = m.id AND b.booking_date BETWEEN ? AND ?
  LEFT JOIN reviews r  ON r.booking_id = b.id
 WHERE m.is_active = 1
 GROUP BY m.id, m.name
 ORDER BY revenue DESC, m.name",
        'params' => ['from', 'to'],
        'cols'   => ['stylist' => ['Stylist', 'text'], 'bookings' => ['Bookings', 'int'], 'visits' => ['Visits', 'int'],
                     'cancelled' => ['Cancelled', 'int'], 'revenue' => ['Revenue', 'money'], 'rating' => ['Rating', 'rating']],
        'bar'    => 'revenue',
    ],
    'popular_services' => [
        'title'  => 'Popular services (2+ bookings)',
        'about'  => 'GROUP BY with HAVING: only services booked at least twice in the period (cancelled bookings are not counted).',
        'sql'    => "SELECT s.name                     AS service,
       c.name                     AS category,
       COUNT(*)                   AS bookings,
       COUNT(DISTINCT b.user_id)  AS clients,
       MAX(b.booking_date)        AS last_booking
  FROM bookings b
  JOIN services s   ON s.id = b.service_id
  JOIN categories c ON c.id = s.category_id
 WHERE b.status <> 'cancelled'
   AND b.booking_date BETWEEN ? AND ?
 GROUP BY s.id, s.name, c.name
HAVING COUNT(*) >= 2
 ORDER BY bookings DESC, service",
        'params' => ['from', 'to'],
        'cols'   => ['service' => ['Service', 'text'], 'category' => ['Category', 'text'], 'bookings' => ['Bookings', 'int'],
                     'clients' => ['Clients', 'int'], 'last_booking' => ['Last booking', 'date']],
        'bar'    => 'bookings',
    ],
    'unbooked_services' => [
        'title'  => 'Services without bookings',
        'about'  => 'LEFT JOIN … WHERE b.id IS NULL: active services nobody booked in the period — candidates for a promotion.',
        'sql'    => "SELECT s.name     AS service,
       c.name     AS category,
       s.price    AS price
  FROM services s
  JOIN categories c ON c.id = s.category_id
  LEFT JOIN bookings b ON b.service_id = s.id
                      AND b.status <> 'cancelled'
                      AND b.booking_date BETWEEN ? AND ?
 WHERE s.is_active = 1
   AND b.id IS NULL
 ORDER BY c.name, s.price DESC",
        'params' => ['from', 'to'],
        'cols'   => ['service' => ['Service', 'text'], 'category' => ['Category', 'text'], 'price' => ['Price', 'money']],
    ],
    'top_clients' => [
        'title'  => 'Clients who spend more than average',
        'about'  => 'Subquery in HAVING: clients whose spending in the period is above the average spending per client.',
        'sql'    => "SELECT CONCAT(u.first_name, ' ', u.last_name) AS client,
       u.email                                  AS email,
       COUNT(*)                                 AS visits,
       SUM(b.price)                             AS spent,
       MAX(b.booking_date)                      AS last_visit
  FROM users u
  JOIN bookings b ON b.user_id = u.id
 WHERE b.status = 'completed'
   AND b.booking_date BETWEEN ? AND ?
 GROUP BY u.id, u.first_name, u.last_name, u.email
HAVING SUM(b.price) > (SELECT AVG(t.total) FROM (
            SELECT SUM(b2.price) AS total FROM bookings b2
             WHERE b2.status = 'completed' AND b2.booking_date BETWEEN ? AND ?
             GROUP BY b2.user_id) AS t)
 ORDER BY spent DESC",
        'params' => ['from', 'to', 'from', 'to'],
        'cols'   => ['client' => ['Client', 'text'], 'email' => ['Email', 'text'], 'visits' => ['Visits', 'int'],
                     'spent' => ['Spent', 'money'], 'last_visit' => ['Last visit', 'date']],
        'bar'    => 'spent',
    ],
    'expensive_in_category' => [
        'title'  => 'Services priced above their category average',
        'about'  => 'Correlated subquery: each service is compared with the average price of its own category.',
        'sql'    => "SELECT s.name   AS service,
       c.name   AS category,
       s.price  AS price,
       (SELECT ROUND(AVG(s2.price)) FROM services s2
         WHERE s2.category_id = s.category_id AND s2.is_active = 1) AS category_avg
  FROM services s
  JOIN categories c ON c.id = s.category_id
 WHERE s.is_active = 1
   AND s.price > (SELECT AVG(s3.price) FROM services s3
                   WHERE s3.category_id = s.category_id AND s3.is_active = 1)
 ORDER BY c.name, s.price DESC",
        'params' => [],
        'cols'   => ['service' => ['Service', 'text'], 'category' => ['Category', 'text'], 'price' => ['Price', 'money'],
                     'category_avg' => ['Category average', 'money']],
    ],
    'busy_days' => [
        'title'  => 'Busiest days of the week',
        'about'  => 'Date functions (DAYOFWEEK, DAYNAME) with COUNT, SUM and AVG of visit length.',
        'sql'    => "SELECT DAYNAME(b.booking_date)                                    AS weekday,
       COUNT(*)                                                    AS bookings,
       SUM(TIMESTAMPDIFF(MINUTE, b.start_time, b.end_time))        AS minutes,
       ROUND(AVG(TIMESTAMPDIFF(MINUTE, b.start_time, b.end_time))) AS avg_minutes
  FROM bookings b
 WHERE b.status <> 'cancelled'
   AND b.booking_date BETWEEN ? AND ?
 GROUP BY DAYOFWEEK(b.booking_date), DAYNAME(b.booking_date)
 ORDER BY DAYOFWEEK(b.booking_date)",
        'params' => ['from', 'to'],
        'cols'   => ['weekday' => ['Day', 'text'], 'bookings' => ['Bookings', 'int'], 'minutes' => ['Booked minutes', 'int'],
                     'avg_minutes' => ['Average visit, min', 'int']],
        'bar'    => 'bookings',
    ],
    'cancellations' => [
        'title'  => 'Cancellation rate by service',
        'about'  => 'Multiple conditions and HAVING: services with at least one cancellation, sorted by rate and then by name.',
        'sql'    => "SELECT s.name                                                AS service,
       COUNT(*)                                              AS bookings,
       SUM(b.status = 'cancelled')                           AS cancelled,
       ROUND(100 * SUM(b.status = 'cancelled') / COUNT(*), 1) AS rate
  FROM bookings b
  JOIN services s ON s.id = b.service_id
 WHERE b.booking_date BETWEEN ? AND ?
 GROUP BY s.id, s.name
HAVING SUM(b.status = 'cancelled') > 0
 ORDER BY rate DESC, service",
        'params' => ['from', 'to'],
        'cols'   => ['service' => ['Service', 'text'], 'bookings' => ['Bookings', 'int'], 'cancelled' => ['Cancelled', 'int'], 'rate' => ['Rate', 'pct']],
        'bar'    => 'rate',
    ],
    'low_reviews' => [
        'title'  => 'Reviews with 3 stars or less',
        'about'  => 'Five-table JOIN (reviews → bookings → users, services, masters) filtered by rating and date, sorted by two columns.',
        'sql'    => "SELECT r.created_at                              AS date,
       CONCAT(u.first_name, ' ', u.last_name)    AS client,
       s.name                                    AS service,
       m.name                                    AS stylist,
       r.rating                                  AS rating,
       r.comment                                 AS comment
  FROM reviews r
  JOIN bookings b ON b.id = r.booking_id
  JOIN users u    ON u.id = b.user_id
  JOIN services s ON s.id = b.service_id
  JOIN masters m  ON m.id = b.master_id
 WHERE r.rating <= 3
   AND b.booking_date BETWEEN ? AND ?
 ORDER BY r.rating, r.created_at DESC",
        'params' => ['from', 'to'],
        'cols'   => ['date' => ['Date', 'date'], 'client' => ['Client', 'text'], 'service' => ['Service', 'text'],
                     'stylist' => ['Stylist', 'text'], 'rating' => ['Rating', 'rating'], 'comment' => ['Comment', 'text']],
    ],
    'lost_clients' => [
        'title'  => 'Clients to win back',
        'about'  => 'NOT EXISTS subquery and date arithmetic: clients whose last completed visit was over 30 days ago and who have no upcoming booking.',
        'sql'    => "SELECT CONCAT(u.first_name, ' ', u.last_name)       AS client,
       u.email                                        AS email,
       MAX(b.booking_date)                            AS last_visit,
       DATEDIFF(CURDATE(), MAX(b.booking_date))       AS days_ago
  FROM users u
  JOIN bookings b ON b.user_id = u.id AND b.status = 'completed'
 WHERE NOT EXISTS (SELECT 1 FROM bookings f
                    WHERE f.user_id = u.id
                      AND f.booking_date >= CURDATE()
                      AND f.status IN ('pending', 'confirmed'))
 GROUP BY u.id, u.first_name, u.last_name, u.email
HAVING MAX(b.booking_date) < CURDATE() - INTERVAL 30 DAY
 ORDER BY days_ago DESC",
        'params' => [],
        'cols'   => ['client' => ['Client', 'text'], 'email' => ['Email', 'text'], 'last_visit' => ['Last visit', 'date'], 'days_ago' => ['Days ago', 'int']],
        'bar'    => 'days_ago',
    ],
];

// период из GET; по умолчанию — последние 90 дней и 30 дней вперёд
function report_period()
{
    $from = get('from');
    $to = get('to');
    $from = valid_date($from) ? $from : date('Y-m-d', strtotime('-90 days'));
    $to = valid_date($to) ? $to : date('Y-m-d', strtotime('+30 days'));
    if ($from > $to) {
        [$from, $to] = [$to, $from];
    }
    return ['from' => $from, 'to' => $to];
}

function run_report($key, array $period)
{
    $r = REPORTS[$key];
    $params = [];
    foreach ($r['params'] as $p) {
        $params[] = $period[$p];
    }
    return db_all($r['sql'], $params);
}

// значение ячейки в нужном виде (для HTML и JSON одинаково)
function report_cell($value, $format)
{
    if ($value === null) {
        return '—';
    }
    switch ($format) {
        case 'money':
            return money($value);
        case 'int':
            return number_format((int) $value, 0, '.', ' ');
        case 'pct':
            return rtrim(rtrim(number_format((float) $value, 1, '.', ''), '0'), '.') . '%';
        case 'rating':
            return number_format((float) $value, 1) . ' ★';
        case 'date':
            return show_date($value);
        case 'month':
            return date('F Y', strtotime($value . '-01'));
        default:
            return (string) $value;
    }
}

// отчёт целиком: заголовки, строки (отформатированные) и ширина полосок
function report_data($key, array $period)
{
    $r = REPORTS[$key];
    $rows = run_report($key, $period);
    $max = 0;
    if (!empty($r['bar'])) {
        foreach ($rows as $row) {
            $max = max($max, (float) $row[$r['bar']]);
        }
    }
    $out = [];
    foreach ($rows as $row) {
        $cells = [];
        foreach ($r['cols'] as $col => [, $format]) {
            $cells[] = report_cell($row[$col], $format);
        }
        $out[] = [
            'cells' => $cells,
            'bar'   => $max > 0 ? (int) round((float) $row[$r['bar']] / $max * 100) : null,
        ];
    }
    return [
        'key'     => $key,
        'title'   => $r['title'],
        'about'   => $r['about'],
        'sql'     => $r['sql'],
        'columns' => array_column(array_values($r['cols']), 0),
        'rows'    => $out,
    ];
}
