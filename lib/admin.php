<?php
// Логика админ-панели: проверка и сохранение услуг, категорий, мастеров, пользователей и записей.
// Страницы admin_*.php только вызывают эти функции; права проверяются на каждой странице через require_admin().

const ADMIN_PER_PAGE = 10;

/* ---------- общее ---------- */

// картинки из папки images/ для выпадающих списков (путь берётся только из этого списка)
function admin_images()
{
    $files = glob(__DIR__ . '/../images/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [];
    $list = [];
    foreach ($files as $f) {
        $list[] = 'images/' . basename($f);
    }
    sort($list);
    return $list;
}

// массив id из POST (чекбоксы name="x[]"); мусор отбрасывается
function post_ids($key)
{
    $ids = [];
    foreach ((array) ($_POST[$key] ?? []) as $v) {
        if (is_string($v) && to_id($v)) {
            $ids[] = to_id($v);
        }
    }
    return array_values(array_unique($ids));
}

// сколько из переданных id реально есть в таблице (имя таблицы — только из кода, не от пользователя)
function count_existing($table, array $ids)
{
    if (!$ids) {
        return 0;
    }
    $marks = implode(',', array_fill(0, count($ids), '?'));
    return (int) db_value("SELECT COUNT(*) FROM $table WHERE id IN ($marks)", $ids);
}

/* ---------- категории ---------- */

function admin_categories()
{
    // LEFT JOIN: категории без услуг тоже показываются (с нулём)
    return db_all(
        'SELECT c.id, c.slug, c.name, COUNT(s.id) AS services, COALESCE(SUM(s.is_active), 0) AS active
           FROM categories c LEFT JOIN services s ON s.category_id = c.id
          GROUP BY c.id, c.slug, c.name
          ORDER BY c.id'
    );
}

function validate_category(array $d, $id = 0)
{
    $errors = [];
    if (!preg_match('/^[a-z][a-z0-9-]{1,19}$/', $d['slug'])) {
        $errors['slug'] = 'Slug: 2–20 lowercase latin letters, digits or "-".';
    } elseif (db_value('SELECT COUNT(*) FROM categories WHERE slug = ? AND id <> ?', [$d['slug'], (int) $id])) {
        $errors['slug'] = 'This slug is already used.';
    }
    $len = mb_strlen($d['name']);
    if ($len < 2 || $len > 50) {
        $errors['name'] = 'Name: 2–50 characters.';
    } elseif (db_value('SELECT COUNT(*) FROM categories WHERE name = ? AND id <> ?', [$d['name'], (int) $id])) {
        $errors['name'] = 'A category with this name already exists.';
    }
    return $errors;
}

function save_category(array $d, $id = 0)
{
    if ($id) {
        query('UPDATE categories SET slug = ?, name = ? WHERE id = ?', [$d['slug'], $d['name'], (int) $id]);
        return (int) $id;
    }
    query('INSERT INTO categories (slug, name) VALUES (?, ?)', [$d['slug'], $d['name']]);
    return db()->insert_id;
}

// удалить можно только пустую категорию; возвращает текст ошибки или ''
function delete_category($id)
{
    if (!db_value('SELECT COUNT(*) FROM categories WHERE id = ?', [(int) $id])) {
        return 'Category not found.';
    }
    $n = (int) db_value('SELECT COUNT(*) FROM services WHERE category_id = ?', [(int) $id]);
    if ($n > 0) {
        return "This category still has $n service(s). Move or delete them first.";
    }
    query('DELETE FROM categories WHERE id = ?', [(int) $id]);
    return '';
}

/* ---------- услуги ---------- */

// данные формы услуги из POST
function service_form_data()
{
    return [
        'name'        => post('name'),
        'category_id' => to_id(post('category_id')),
        'description' => post('description'),
        'duration'    => post('duration'),
        'price'       => post('price'),
        'image'       => post('image'),
        'is_active'   => post('is_active') === '1' ? 1 : 0,
        'masters'     => post_ids('masters'),
        'features'    => post('features'),
    ];
}

function validate_service(array $d, $id = 0)
{
    $errors = [];
    $len = mb_strlen($d['name']);
    if ($len < 2 || $len > 80) {
        $errors['name'] = 'Name: 2–80 characters.';
    } elseif (db_value('SELECT COUNT(*) FROM services WHERE name = ? AND id <> ?', [$d['name'], (int) $id])) {
        $errors['name'] = 'A service with this name already exists.';
    }
    if (!$d['category_id'] || !count_existing('categories', [$d['category_id']])) {
        $errors['category_id'] = 'Choose a category.';
    }
    if (mb_strlen($d['description']) > 500) {
        $errors['description'] = 'Description: maximum 500 characters.';
    }
    if (!ctype_digit((string) $d['duration']) || $d['duration'] < 10 || $d['duration'] > 480) {
        $errors['duration'] = 'Duration: a whole number from 10 to 480 minutes.';
    }
    if (!ctype_digit((string) $d['price']) || $d['price'] < 500 || $d['price'] > 1000000) {
        $errors['price'] = 'Price: a whole number from 500 to 1 000 000 ₸.';
    }
    if (!in_array($d['image'], admin_images(), true)) {
        $errors['image'] = 'Choose an image from the list.';
    }
    if (count_existing('masters', $d['masters']) !== count($d['masters'])) {
        $errors['masters'] = 'Unknown stylist selected.';
    } elseif ($d['is_active'] && !$d['masters']) {
        $errors['masters'] = 'An active service needs at least one stylist, otherwise nobody can book it.';
    }
    foreach (feature_lines($d['features']) as $line) {
        if (mb_strlen($line) > 120) {
            $errors['features'] = 'Each feature: maximum 120 characters.';
        }
    }
    if (count(feature_lines($d['features'])) > 10) {
        $errors['features'] = 'Maximum 10 features.';
    }
    return $errors;
}

// «что входит в услугу»: по одной строке, пустые строки отбрасываются
function feature_lines($text)
{
    return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $text)), 'strlen'));
}

// создать или изменить услугу вместе с мастерами и пунктами — одной транзакцией
function save_service(array $d, $id = 0)
{
    return transaction(function () use ($d, $id) {
        $params = [$d['category_id'], $d['name'], $d['description'], (int) $d['duration'], (int) $d['price'], $d['image'], $d['is_active']];
        if ($id) {
            query(
                'UPDATE services SET category_id = ?, name = ?, description = ?, duration_min = ?, price = ?, image = ?, is_active = ?
                 WHERE id = ?',
                array_merge($params, [(int) $id])
            );
        } else {
            query(
                'INSERT INTO services (category_id, name, description, duration_min, price, image, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                $params
            );
            $id = db()->insert_id;
        }
        query('DELETE FROM master_services WHERE service_id = ?', [(int) $id]);
        foreach ($d['masters'] as $m) {
            query('INSERT INTO master_services (master_id, service_id) VALUES (?, ?)', [$m, (int) $id]);
        }
        query('DELETE FROM service_features WHERE service_id = ?', [(int) $id]);
        foreach (feature_lines($d['features']) as $line) {
            query('INSERT INTO service_features (service_id, feature) VALUES (?, ?)', [(int) $id, $line]);
        }
        return (int) $id;
    });
}

// услуга для формы редактирования (с мастерами и пунктами) или null
function load_service($id)
{
    $s = db_one('SELECT * FROM services WHERE id = ?', [(int) $id]);
    if (!$s) {
        return null;
    }
    return [
        'id'          => (int) $s['id'],
        'name'        => $s['name'],
        'category_id' => (int) $s['category_id'],
        'description' => $s['description'],
        'duration'    => (string) $s['duration_min'],
        'price'       => (string) $s['price'],
        'image'       => $s['image'],
        'is_active'   => (int) $s['is_active'],
        'masters'     => array_map('intval', array_column(db_all('SELECT master_id FROM master_services WHERE service_id = ?', [(int) $id]), 'master_id')),
        'features'    => implode("\n", array_column(db_all('SELECT feature FROM service_features WHERE service_id = ? ORDER BY id', [(int) $id]), 'feature')),
    ];
}

// услугу с историей записей не удаляем (записи ссылаются на неё) — только скрываем из каталога.
// возвращает ['ok' => bool, 'message' => текст]
function delete_service($id)
{
    if (!db_value('SELECT COUNT(*) FROM services WHERE id = ?', [(int) $id])) {
        return ['ok' => false, 'message' => 'Service not found.'];
    }
    if (db_value('SELECT COUNT(*) FROM bookings WHERE service_id = ?', [(int) $id])) {
        query('UPDATE services SET is_active = 0 WHERE id = ?', [(int) $id]);
        return ['ok' => true, 'message' => 'The service has bookings, so it was hidden from the catalog instead of being deleted.'];
    }
    query('DELETE FROM services WHERE id = ?', [(int) $id]); // master_services и service_features удалятся каскадом
    return ['ok' => true, 'message' => 'Service deleted.'];
}

/* ---------- мастера ---------- */

function master_form_data()
{
    return [
        'name'      => post('name'),
        'title'     => post('title'),
        'photo'     => post('photo'),
        'is_active' => post('is_active') === '1' ? 1 : 0,
        'services'  => post_ids('services'),
    ];
}

function validate_master(array $d, $id = 0)
{
    $errors = [];
    if (!preg_match('/^\p{L}[\p{L} \'\-.]{1,79}$/u', $d['name'])) {
        $errors['name'] = 'Name: 2–80 letters.';
    } elseif (db_value('SELECT COUNT(*) FROM masters WHERE name = ? AND id <> ?', [$d['name'], (int) $id])) {
        $errors['name'] = 'A stylist with this name already exists.';
    }
    $len = mb_strlen($d['title']);
    if ($len < 2 || $len > 80) {
        $errors['title'] = 'Position: 2–80 characters.';
    }
    if (!in_array($d['photo'], admin_images(), true)) {
        $errors['photo'] = 'Choose a photo from the list.';
    }
    if (count_existing('services', $d['services']) !== count($d['services'])) {
        $errors['services'] = 'Unknown service selected.';
    }
    if ($id && !$d['is_active']) {
        $n = upcoming_master_bookings($id);
        if ($n) {
            $errors['is_active'] = "This stylist has $n upcoming booking(s). Reassign or cancel them before hiding the stylist.";
        }
    }
    return $errors;
}

function upcoming_master_bookings($id)
{
    return (int) db_value(
        "SELECT COUNT(*) FROM bookings WHERE master_id = ? AND booking_date >= CURDATE() AND status IN ('pending', 'confirmed')",
        [(int) $id]
    );
}

function save_master(array $d, $id = 0)
{
    return transaction(function () use ($d, $id) {
        if ($id) {
            query('UPDATE masters SET name = ?, title = ?, photo = ?, is_active = ? WHERE id = ?',
                [$d['name'], $d['title'], $d['photo'], $d['is_active'], (int) $id]);
        } else {
            query('INSERT INTO masters (name, title, photo, is_active) VALUES (?, ?, ?, ?)',
                [$d['name'], $d['title'], $d['photo'], $d['is_active']]);
            $id = db()->insert_id;
        }
        query('DELETE FROM master_services WHERE master_id = ?', [(int) $id]);
        foreach ($d['services'] as $s) {
            query('INSERT INTO master_services (master_id, service_id) VALUES (?, ?)', [(int) $id, $s]);
        }
        return (int) $id;
    });
}

function load_master($id)
{
    $m = db_one('SELECT * FROM masters WHERE id = ?', [(int) $id]);
    if (!$m) {
        return null;
    }
    return [
        'id'        => (int) $m['id'],
        'name'      => $m['name'],
        'title'     => $m['title'],
        'photo'     => $m['photo'],
        'is_active' => (int) $m['is_active'],
        'services'  => array_map('intval', array_column(db_all('SELECT service_id FROM master_services WHERE master_id = ?', [(int) $id]), 'service_id')),
    ];
}

function delete_master($id)
{
    if (!db_value('SELECT COUNT(*) FROM masters WHERE id = ?', [(int) $id])) {
        return ['ok' => false, 'message' => 'Stylist not found.'];
    }
    if ($n = upcoming_master_bookings($id)) {
        return ['ok' => false, 'message' => "This stylist has $n upcoming booking(s). Reassign or cancel them first."];
    }
    if (db_value('SELECT COUNT(*) FROM bookings WHERE master_id = ?', [(int) $id])) {
        query('UPDATE masters SET is_active = 0 WHERE id = ?', [(int) $id]);
        return ['ok' => true, 'message' => 'The stylist has past bookings, so they were hidden instead of being deleted.'];
    }
    query('DELETE FROM masters WHERE id = ?', [(int) $id]);
    return ['ok' => true, 'message' => 'Stylist deleted.'];
}

/* ---------- пользователи ---------- */

function admin_count()
{
    return (int) db_value("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.name = 'admin'");
}

// сменить роль; нельзя менять роль самому себе и оставлять сайт без администратора
function set_user_role($id, $role, $me)
{
    $user = db_one('SELECT u.id, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [(int) $id]);
    if (!$user) {
        return 'User not found.';
    }
    $roleId = db_value('SELECT id FROM roles WHERE name = ?', [$role]);
    if (!$roleId) {
        return 'Unknown role.';
    }
    if ((int) $id === (int) $me['id']) {
        return 'You cannot change your own role.';
    }
    if ($user['role'] === 'admin' && $role !== 'admin' && admin_count() <= 1) {
        return 'The site must have at least one administrator.';
    }
    query('UPDATE users SET role_id = ? WHERE id = ?', [(int) $roleId, (int) $id]);
    return '';
}

// удалить пользователя (его записи и отзывы удалятся каскадом)
function delete_user($id, $me)
{
    $user = db_one('SELECT u.id, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [(int) $id]);
    if (!$user) {
        return 'User not found.';
    }
    if ((int) $id === (int) $me['id']) {
        return 'You cannot delete your own account here.';
    }
    if ($user['role'] === 'admin' && admin_count() <= 1) {
        return 'The site must have at least one administrator.';
    }
    query('DELETE FROM users WHERE id = ?', [(int) $id]);
    return '';
}

function admin_users($q, $page)
{
    $where = '1';
    $params = [];
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where = "(CONCAT(u.first_name, ' ', u.last_name) LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
        $params = [$like, $like, $like];
    }
    $total = (int) db_value("SELECT COUNT(*) FROM users u WHERE $where", $params);
    $pages = max(1, (int) ceil($total / ADMIN_PER_PAGE));
    $page = min(max(1, $page), $pages);
    // LEFT JOIN + агрегаты: у нового клиента может не быть записей
    $rows = db_all(
        "SELECT u.id, u.first_name, u.last_name, u.email, u.phone, u.created_at, r.name AS role,
                COUNT(b.id) AS bookings,
                COALESCE(SUM(CASE WHEN b.status = 'completed' THEN b.price END), 0) AS spent,
                MAX(b.booking_date) AS last_visit
           FROM users u
           JOIN roles r ON r.id = u.role_id
           LEFT JOIN bookings b ON b.user_id = u.id
          WHERE $where
          GROUP BY u.id, u.first_name, u.last_name, u.email, u.phone, u.created_at, r.name
          ORDER BY u.id
          LIMIT ? OFFSET ?",
        array_merge($params, [ADMIN_PER_PAGE, ($page - 1) * ADMIN_PER_PAGE])
    );
    return ['items' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
}

/* ---------- записи ---------- */

function booking_filters()
{
    $status = get('status');
    $from = get('from');
    $to = get('to');
    return [
        'q'      => mb_substr(get('q'), 0, 60),
        'status' => db_value('SELECT COUNT(*) FROM booking_statuses WHERE code = ?', [$status]) ? $status : '',
        'master' => to_id(get('master')),
        'from'   => valid_date($from) ? $from : '',
        'to'     => valid_date($to) ? $to : '',
        'page'   => max(1, to_id(get('page'))),
    ];
}

function admin_bookings(array $f)
{
    $where = ['1'];
    $params = [];
    if ($f['status'] !== '') {
        $where[] = 'b.status = ?';
        $params[] = $f['status'];
    }
    if ($f['master']) {
        $where[] = 'b.master_id = ?';
        $params[] = $f['master'];
    }
    if ($f['from'] !== '') {
        $where[] = 'b.booking_date >= ?';
        $params[] = $f['from'];
    }
    if ($f['to'] !== '') {
        $where[] = 'b.booking_date <= ?';
        $params[] = $f['to'];
    }
    if ($f['q'] !== '') {
        $like = '%' . addcslashes($f['q'], '%_\\') . '%';
        $where[] = "(CONCAT(u.first_name, ' ', u.last_name) LIKE ? OR u.email LIKE ? OR s.name LIKE ? OR b.id = ?)";
        array_push($params, $like, $like, $like, to_id(ltrim($f['q'], '#')));
    }
    $whereSql = implode(' AND ', $where);
    $from = 'FROM bookings b
             JOIN users u ON u.id = b.user_id
             JOIN services s ON s.id = b.service_id
             JOIN masters m ON m.id = b.master_id
             JOIN booking_statuses st ON st.code = b.status';

    $total = (int) db_value("SELECT COUNT(*) $from WHERE $whereSql", $params);
    $pages = max(1, (int) ceil($total / ADMIN_PER_PAGE));
    $page = min($f['page'], $pages);
    $items = db_all(
        "SELECT b.id, b.booking_date, b.start_time, b.end_time, b.price, b.status, b.note, st.label,
                u.first_name, u.last_name, u.email, u.phone, s.name AS service, m.name AS master
         $from
         WHERE $whereSql
         ORDER BY b.booking_date DESC, b.start_time DESC
         LIMIT ? OFFSET ?",
        array_merge($params, [ADMIN_PER_PAGE, ($page - 1) * ADMIN_PER_PAGE])
    );
    return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
}

function booking_history($id)
{
    return db_all(
        "SELECT h.status, st.label, h.comment, h.changed_at,
                COALESCE(NULLIF(TRIM(CONCAT(u.first_name, ' ', u.last_name)), ''), 'System') AS who
           FROM booking_history h
           JOIN booking_statuses st ON st.code = h.status
           LEFT JOIN users u ON u.id = h.changed_by
          WHERE h.booking_id = ?
          ORDER BY h.changed_at, h.id",
        [(int) $id]
    );
}

function delete_booking($id)
{
    if (!db_value('SELECT COUNT(*) FROM bookings WHERE id = ?', [(int) $id])) {
        return 'Booking not found.';
    }
    query('DELETE FROM bookings WHERE id = ?', [(int) $id]); // история и отзыв удалятся каскадом
    return '';
}

// ссылка на ту же страницу с текущими фильтрами и другой страницей пагинации
function page_url($file, array $f, $page)
{
    $q = array_filter($f, function ($v) { return $v !== '' && $v !== 0; });
    unset($q['page']);
    if ($page > 1) {
        $q['page'] = $page;
    }
    return $file . ($q ? '?' . http_build_query($q) : '');
}
