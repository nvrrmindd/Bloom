<?php
// Автоматические тесты Bloom. Запуск из папки проекта:
//
//     php tests/run_tests.php
//
// Скрипт создаёт отдельную базу bloom_test из database/schema.sql + seed.sql (рабочая bloom_db не трогается),
// проверяет бизнес-логику напрямую (часть A) и сайт через HTTP на встроенном сервере PHP (часть B),
// затем удаляет тестовую базу. Настройки подключения — те же переменные BLOOM_DB_*, что и в config.php.
// Флаг --keep оставляет базу bloom_test для просмотра.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run from the command line.');
}

$root = dirname(__DIR__);
$testDb = getenv('BLOOM_TEST_DB') ?: 'bloom_test';
putenv('BLOOM_DB_NAME=' . $testDb);

require $root . '/lib/bootstrap.php';
require $root . '/lib/booking.php';
require $root . '/lib/catalog.php';
require $root . '/lib/admin.php';
require $root . '/lib/reports.php';
restore_exception_handler();

/* ---------- мини-фреймворк ---------- */

$results = [];
function test($id, $name, callable $fn)
{
    global $results;
    try {
        $fn();
        $results[] = [$id, $name, true, ''];
        echo "  PASS  $id  $name\n";
    } catch (Throwable $e) {
        $results[] = [$id, $name, false, $e->getMessage()];
        echo "  FAIL  $id  $name\n        -> " . $e->getMessage() . "\n";
    }
}

function check($condition, $message)
{
    if (!$condition) {
        throw new Exception($message);
    }
}

function same($expected, $actual, $what)
{
    check($expected === $actual, "$what: expected " . var_export($expected, true) . ', got ' . var_export($actual, true));
}

/* ---------- тестовая база ---------- */

function create_test_db($root, $name)
{
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, '', DB_PORT);
    $sql = file_get_contents("$root/database/schema.sql") . "\n" . file_get_contents("$root/database/seed.sql");
    $sql = str_replace('bloom_db', $name, $sql);
    $conn->multi_query($sql);
    do {
        if ($r = $conn->store_result()) {
            $r->free();
        }
    } while ($conn->more_results() && $conn->next_result());
    $conn->close();
}

echo "Creating test database $testDb...\n";
create_test_db($root, $testDb);

$admin = current_admin_row();
function current_admin_row()
{
    return db_one("SELECT u.*, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = 'admin@bloom.kz'");
}
function user_row($email)
{
    return db_one('SELECT u.*, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = ?', [$email]);
}
$aigerim = user_row('aigerim@email.com');
$timur = user_row('timur@email.com');

// ближайший день, когда салон открыт и мастер Anna Lee (id 1) свободен весь день
$day = date('Y-m-d', strtotime('+20 days'));

/* ======================= A. Бизнес-логика ======================= */
echo "\nA. Business logic (direct calls)\n";

test('A1', 'Registration validation rejects bad data and duplicate email', function () {
    $bad = validate_user(['first' => 'A', 'last' => '1', 'email' => 'not-an-email', 'phone' => '12', 'dob' => '2030-01-01']);
    same(['first', 'last', 'email', 'phone', 'dob'], array_keys($bad), 'invalid fields');
    $dup = validate_user(['first' => 'Test', 'last' => 'User', 'email' => 'aigerim@email.com', 'phone' => '', 'dob' => '']);
    check(isset($dup['email']), 'duplicate email must be rejected');
    $ok = validate_user(['first' => 'Test', 'last' => 'User', 'email' => 'new@email.com', 'phone' => '+7 777 000 00 00', 'dob' => '2000-01-01']);
    same([], $ok, 'valid user errors');
});

test('A2', 'Password rules: 6–72 characters and confirmation must match', function () {
    check(isset(validate_password('12345', '12345')['password']), '5 characters must fail (boundary)');
    same([], validate_password('123456', '123456'), '6 characters (boundary)');
    check(isset(validate_password('secret1', 'secret2')['confirm']), 'mismatch must fail');
});

test('A3', 'Booking validation: past date, too far ahead, wrong stylist, missing time', function () use ($day) {
    [$e] = validate_booking(['service' => '1', 'master' => '1', 'date' => date('Y-m-d', strtotime('-1 day')), 'time' => '10:00', 'note' => '']);
    check(isset($e['date']), 'past date must fail');
    [$e] = validate_booking(['service' => '1', 'master' => '1', 'date' => date('Y-m-d', strtotime('+' . (MAX_DAYS_AHEAD + 1) . ' days')), 'time' => '10:00', 'note' => '']);
    check(isset($e['date']), 'date beyond ' . MAX_DAYS_AHEAD . ' days must fail');
    [$e] = validate_booking(['service' => '1', 'master' => '3', 'date' => $day, 'time' => '10:00', 'note' => '']);
    check(isset($e['master']), 'barber cannot do a women\'s haircut');
    [$e] = validate_booking(['service' => '1', 'master' => '1', 'date' => $day, 'time' => '', 'note' => '']);
    check(isset($e['time']), 'missing time must fail');
    [$e] = validate_booking(['service' => '1', 'master' => '1', 'date' => $day, 'time' => '10:00', 'note' => '']);
    same([], $e, 'valid booking errors');
});

test('A4', 'Transaction prevents double booking of the same stylist and time', function () use ($day, $aigerim, $timur) {
    $service = find_service(1);
    $master = ['id' => 1];
    $first = create_booking($aigerim, $service, $master, $day, '12:00', '');
    check($first > 0, 'first booking must be created');
    $second = create_booking($timur, $service, $master, $day, '12:30', ''); // пересекается с 12:00–13:00
    same(null, $second, 'overlapping booking');
    check(!in_array('12:00', free_slots(1, $day, 60), true), '12:00 must disappear from free slots');
    check(in_array('13:00', free_slots(1, $day, 60), true), '13:00 must stay free (boundary: ends exactly at start)');
});

test('A5', 'Clients cannot touch other clients\' bookings; admin can change any status', function () use ($aigerim, $timur, $admin) {
    $id = (int) db_value('SELECT id FROM bookings WHERE user_id = ? AND status = ? ORDER BY id DESC LIMIT 1', [(int) $aigerim['id'], 'pending']);
    same('Booking not found.', change_booking_status($id, 'cancelled', $timur), 'other client');
    same('You can only cancel your booking.', change_booking_status($id, 'completed', $aigerim), 'client sets completed');
    same('Unknown status.', change_booking_status($id, 'hacked', $admin), 'unknown status');
    same('', change_booking_status($id, 'confirmed', $admin), 'admin confirms');
    same('confirmed', db_value('SELECT status FROM bookings WHERE id = ?', [$id]), 'status in DB');
    check((int) db_value('SELECT COUNT(*) FROM booking_history WHERE booking_id = ? AND status = ?', [$id, 'confirmed']) === 1, 'history row must be written');
});

test('A6', 'Reviews: only for completed visits, only once, rating 1–5', function () use ($aigerim) {
    $pending = (int) db_value("SELECT id FROM bookings WHERE user_id = ? AND status <> 'completed' LIMIT 1", [(int) $aigerim['id']]);
    same('You can review only completed visits.', add_review($pending, 5, '', $aigerim), 'pending booking');
    $done = (int) db_value("SELECT b.id FROM bookings b LEFT JOIN reviews r ON r.booking_id = b.id
                             WHERE b.user_id = ? AND b.status = 'completed' AND r.id IS NULL LIMIT 1", [(int) $aigerim['id']]);
    check($done > 0, 'seed must contain a completed visit without review');
    same('Choose a rating from 1 to 5.', add_review($done, 6, '', $aigerim), 'rating 6 (boundary)');
    same('', add_review($done, 5, 'Great', $aigerim), 'first review');
    same('You have already reviewed this visit.', add_review($done, 4, 'Again', $aigerim), 'second review');
});

test('A7', 'Service form validation (admin)', function () {
    $e = validate_service(['name' => '', 'category_id' => 99, 'description' => '', 'duration' => '5', 'price' => '0',
                           'image' => '../config.php', 'is_active' => 1, 'masters' => [999], 'features' => '']);
    same(['name', 'category_id', 'duration', 'price', 'image', 'masters'], array_keys($e), 'invalid fields');
    $e = validate_service(['name' => 'Manicure', 'category_id' => 2, 'description' => '', 'duration' => '480', 'price' => '500',
                           'image' => 'images/salon.png', 'is_active' => 0, 'masters' => [], 'features' => '']);
    same(['name'], array_keys($e), 'duplicate name only (480 min and 500 ₸ are valid boundaries)');
});

test('A8', 'Saving a service is atomic: a failing step rolls everything back', function () {
    $before = (int) db_value('SELECT COUNT(*) FROM services');
    $data = ['name' => 'Rollback test', 'category_id' => 1, 'description' => '', 'duration' => '60', 'price' => '5000',
             'image' => 'images/salon.png', 'is_active' => 1, 'masters' => [999], 'features' => "One\nTwo"];
    $failed = false;
    try {
        save_service($data, 0); // мастера 999 нет -> ошибка внешнего ключа на втором шаге
    } catch (mysqli_sql_exception $e) {
        $failed = true;
    }
    check($failed, 'foreign key error expected');
    same($before, (int) db_value('SELECT COUNT(*) FROM services'), 'services count after rollback');
    $data['masters'] = [1, 2];
    $id = save_service($data, 0);
    same(2, (int) db_value('SELECT COUNT(*) FROM master_services WHERE service_id = ?', [$id]), 'stylists saved');
    same(2, (int) db_value('SELECT COUNT(*) FROM service_features WHERE service_id = ?', [$id]), 'features saved');
});

test('A9', 'Deleting: service with bookings is hidden, empty service is deleted, category with services is kept', function () {
    $r = delete_service(1);
    check($r['ok'] && (int) db_value('SELECT is_active FROM services WHERE id = 1') === 0, 'service 1 must be hidden');
    query('UPDATE services SET is_active = 1 WHERE id = 1');
    $id = (int) db_value("SELECT id FROM services WHERE name = 'Rollback test'");
    delete_service($id);
    same(0, (int) db_value('SELECT COUNT(*) FROM services WHERE id = ?', [$id]), 'unused service deleted');
    check(delete_category(1) !== '', 'category with services must not be deleted');
    same('Category not found.', delete_category(999), 'missing category');
});

test('A10', 'Stylist with upcoming bookings cannot be hidden or deleted', function () {
    check(upcoming_master_bookings(1) > 0, 'seed: Anna Lee has upcoming bookings');
    $d = load_master(1);
    $d['is_active'] = 0;
    check(isset(validate_master($d, 1)['is_active']), 'hiding must be refused');
    check(!delete_master(1)['ok'], 'deleting must be refused');
});

test('A11', 'Roles: admin cannot change own role, the last admin cannot be removed', function () use ($admin, $timur) {
    same('You cannot change your own role.', set_user_role($admin['id'], 'client', $admin), 'own role');
    same('The site must have at least one administrator.', set_user_role($admin['id'], 'client', ['id' => 999]), 'last admin');
    same('The site must have at least one administrator.', delete_user($admin['id'], ['id' => 999]), 'delete last admin');
    same('Unknown role.', set_user_role($timur['id'], 'superuser', $admin), 'unknown role');
    same('', set_user_role($timur['id'], 'admin', $admin), 'promote');
    same('', set_user_role($timur['id'], 'client', $admin), 'demote back');
});

test('A12', 'SQL injection in catalog search is treated as plain text', function () {
    $r = catalog_search(['q' => "' OR 1=1 -- ", 'cat' => '', 'max' => 0, 'sort' => 'popular', 'page' => 1]);
    same(0, $r['total'], 'results for injection string');
    $r = catalog_search(['q' => '%', 'cat' => '', 'max' => 0, 'sort' => 'popular', 'page' => 1]);
    same(0, $r['total'], '"%" must not match everything');
    check(validate_user(['first' => "Robert'); DROP TABLE users;--", 'last' => 'X', 'email' => 'x@x.kz', 'phone' => '', 'dob' => '']) !== [], 'name with SQL is rejected');
    check((int) db_value('SELECT COUNT(*) FROM users') > 0, 'users table is intact');
});

test('A13', 'All SQL reports run and agree with direct queries', function () {
    check(count(REPORTS) >= 8, 'at least 8 reports');
    $period = ['from' => date('Y-m-d', strtotime('-365 days')), 'to' => date('Y-m-d', strtotime('+60 days'))];
    foreach (array_keys(REPORTS) as $key) {
        $rows = run_report($key, $period);
        check(is_array($rows), "$key must return rows");
    }
    $sum = array_sum(array_column(run_report('revenue_by_month', $period), 'revenue'));
    $direct = (int) db_value("SELECT SUM(price) FROM bookings WHERE status = 'completed' AND booking_date BETWEEN ? AND ?", [$period['from'], $period['to']]);
    same($direct, (int) $sum, 'monthly revenue total');
    $share = array_sum(array_column(run_report('revenue_by_category', $period), 'share'));
    check(abs($share - 100) < 0.5, "category shares must add up to 100%, got $share");
});

/* ======================= B. HTTP ======================= */
echo "\nB. HTTP requests to the running site\n";

$port = 8800 + random_int(0, 99);
$env = array_merge(getenv(), ['BLOOM_DB_NAME' => $testDb]);
$server = proc_open(
    [PHP_BINARY, '-S', "127.0.0.1:$port", 'router.php'],
    [0 => ['pipe', 'r'], 1 => ['file', sys_get_temp_dir() . '/bloom_test_server.log', 'w'], 2 => ['file', sys_get_temp_dir() . '/bloom_test_server.log', 'a']],
    $pipes,
    $root,
    $env
);
register_shutdown_function(function () use ($server) {
    proc_terminate($server);
});
usleep(700000);
define('BASE', "http://127.0.0.1:$port/");

// HTTP-клиент со своими cookies (отдельная сессия)
class Browser
{
    private $jar;
    public $code;
    public $body;
    public $location;

    public function __construct()
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'bloom');
    }

    public function request($method, $path, $data = null, $headers = [])
    {
        $c = curl_init(BASE . $path);
        curl_setopt_array($c, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_COOKIEJAR      => $this->jar,
            CURLOPT_COOKIEFILE     => $this->jar,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 10,
        ]);
        if ($data !== null) {
            curl_setopt($c, CURLOPT_POSTFIELDS, is_array($data) ? http_build_query($data) : $data);
        }
        $this->body = (string) curl_exec($c);
        $this->code = curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $this->location = (string) curl_getinfo($c, CURLINFO_REDIRECT_URL);
        curl_close($c);
        return $this;
    }

    public function get($path)
    {
        return $this->request('GET', $path);
    }

    public function post($path, array $data)
    {
        return $this->request('POST', $path, $data);
    }

    public function json($path, array $data)
    {
        return $this->request('POST', $path, json_encode($data), ['Content-Type: application/json', 'X-CSRF-Token: ' . $this->csrf()]);
    }

    // CSRF-токен текущей сессии из <meta name="csrf-token">
    public function csrf()
    {
        $html = (new self())->copyFrom($this)->get('index.php')->body;
        preg_match('/name="csrf-token" content="([a-f0-9]+)"/', $html, $m);
        return $m[1] ?? '';
    }

    private function copyFrom(Browser $other)
    {
        $this->jar = $other->jar;
        return $this;
    }

    public function login($email, $password)
    {
        $this->post('login.php', ['csrf' => $this->csrf(), 'email' => $email, 'password' => $password]);
        check($this->code === 302, "login as $email failed (HTTP {$this->code})");
        return $this;
    }

    public function data()
    {
        return json_decode($this->body, true);
    }
}

$guest = new Browser();
$client = (new Browser())->login('aigerim@email.com', 'bloom123');
$adm = (new Browser())->login('admin@bloom.kz', 'admin123');

test('B1', 'Guest opening the admin panel is sent to the login page', function () use ($guest) {
    $guest->get('admin.php');
    same(302, $guest->code, 'HTTP code');
    check(strpos($guest->location, 'login.php') !== false, 'redirect to login.php');
});

test('B2', 'Client gets 403 on every admin page and on the reports API', function () use ($client) {
    foreach (['admin.php', 'admin_bookings.php', 'admin_services.php', 'admin_categories.php', 'admin_masters.php', 'admin_users.php', 'reports.php'] as $page) {
        same(403, $client->get($page)->code, $page);
    }
    $client->get('api/reports.php');
    same(403, $client->code, 'api/reports.php');
    same('error', $client->data()['status'] ?? null, 'JSON status');
});

test('B3', 'Admin can open every admin page', function () use ($adm) {
    foreach (['admin.php', 'admin_bookings.php', 'admin_bookings.php?view=10222', 'admin_services.php', 'admin_services.php?edit=1',
              'admin_categories.php', 'admin_masters.php', 'admin_users.php', 'reports.php'] as $page) {
        $adm->get($page);
        same(200, $adm->code, $page);
        check(stripos($adm->body, 'Warning') === false && stripos($adm->body, 'Notice') === false, "$page has PHP warnings");
    }
    same(404, $adm->get('admin_bookings.php?view=1')->code, 'missing booking');
});

test('B4', 'Changing data without a CSRF token is rejected', function () use ($adm) {
    $before = (int) db_value('SELECT COUNT(*) FROM categories');
    same(403, $adm->post('admin_categories.php', ['action' => 'save', 'name' => 'Spa', 'slug' => 'spa'])->code, 'HTTP code');
    same($before, (int) db_value('SELECT COUNT(*) FROM categories'), 'categories count');
});

test('B5', 'Invalid service form shows errors and saves nothing', function () use ($adm) {
    $before = (int) db_value('SELECT COUNT(*) FROM services');
    $adm->post('admin_services.php', ['csrf' => $adm->csrf(), 'action' => 'save', 'id' => '0', 'name' => 'X', 'category_id' => '1',
                                      'duration' => '-5', 'price' => 'abc', 'image' => 'images/salon.png', 'is_active' => '1']);
    same(200, $adm->code, 'HTTP code');
    check(strpos($adm->body, 'Price: a whole number') !== false, 'price error shown');
    check(strpos($adm->body, 'Duration: a whole number') !== false, 'duration error shown');
    same($before, (int) db_value('SELECT COUNT(*) FROM services'), 'services count');
});

test('B6', 'HTML in a service name is escaped (XSS)', function () use ($adm) {
    $name = '<script>alert(1)</script>';
    $adm->post('admin_services.php', ['csrf' => $adm->csrf(), 'action' => 'save', 'id' => '0', 'name' => $name, 'category_id' => '1',
                                      'duration' => '30', 'price' => '3000', 'image' => 'images/salon.png', 'is_active' => '0']);
    same(302, $adm->code, 'service saved');
    $adm->get('admin_services.php');
    check(strpos($adm->body, $name) === false, 'raw <script> must not appear');
    check(strpos($adm->body, '&lt;script&gt;alert(1)&lt;/script&gt;') !== false, 'escaped name must appear');
});

test('B7', 'Booking status API: client cannot change another client\'s booking, admin can', function () use ($client, $adm) {
    $timursBooking = (int) db_value("SELECT b.id FROM bookings b JOIN users u ON u.id = b.user_id
                                      WHERE u.email = 'timur@email.com' AND b.status = 'confirmed' LIMIT 1");
    $client->json('api/booking_status.php', ['id' => $timursBooking, 'status' => 'cancelled']);
    same(404, $client->code, 'client HTTP code');
    same('confirmed', db_value('SELECT status FROM bookings WHERE id = ?', [$timursBooking]), 'status unchanged');
    $adm->json('api/booking_status.php', ['id' => $timursBooking, 'status' => 'completed']);
    same(200, $adm->code, 'admin HTTP code');
    same('Completed', $adm->data()['booking']['label'] ?? null, 'label in JSON');
});

test('B8', 'API errors: wrong method 405, broken JSON 400, no CSRF 403, bad dates 400', function () use ($adm) {
    same(405, $adm->get('api/booking_status.php')->code, 'GET on POST endpoint');
    same(400, $adm->request('POST', 'api/booking_status.php', '{broken', ['Content-Type: application/json', 'X-CSRF-Token: ' . $adm->csrf()])->code, 'broken JSON');
    same(403, $adm->request('POST', 'api/booking_status.php', '{"id":10222,"status":"pending"}', ['Content-Type: application/json'])->code, 'no CSRF header');
    same(400, $adm->get('api/reports.php?from=2026-13-45')->code, 'invalid date');
    $adm->get('api/reports.php?from=2026-01-01&to=2026-12-31');
    same(200, $adm->code, 'valid period');
    check(count($adm->data()['reports']) >= 8, 'at least 8 reports in JSON');
});

test('B9', 'Admin cannot demote or delete themselves through the form', function () use ($adm, $admin) {
    $adm->post('admin_users.php', ['csrf' => $adm->csrf(), 'action' => 'delete', 'id' => (string) $admin['id']]);
    same(302, $adm->code, 'redirect');
    same(1, (int) db_value('SELECT COUNT(*) FROM users WHERE id = ?', [(int) $admin['id']]), 'admin still exists');
});

test('B10', 'Service files are not served to the browser', function () use ($guest) {
    foreach (['database/schema.sql', 'lib/db.php', 'config.php', 'tests/run_tests.php', 'README.md', '.git/config'] as $file) {
        $guest->get($file);
        check(in_array($guest->code, [403, 404], true), "$file must be blocked, got HTTP {$guest->code}");
    }
});

/* ---------- итог ---------- */

proc_terminate($server);
$passed = count(array_filter($results, function ($r) { return $r[2]; }));
$total = count($results);
echo "\n$passed / $total tests passed\n";

if (!in_array('--keep', $argv, true)) {
    db()->query('DROP DATABASE IF EXISTS `' . db()->real_escape_string($testDb) . '`');
} else {
    echo "Test database $testDb kept.\n";
}
exit($passed === $total ? 0 : 1);
