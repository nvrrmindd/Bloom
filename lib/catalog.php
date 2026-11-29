<?php
// Каталог услуг: поиск, фильтр, сортировка и пагинация.
// Используется страницей services.php, главной и JSON-эндпоинтом api/services.php.

const CATALOG_PER_PAGE = 6;

// допустимые варианты сортировки: значение из формы -> ORDER BY (только из этого списка, не от пользователя)
const CATALOG_SORTS = [
    'popular'    => ['Most popular', 'bookings DESC, s.name'],
    'rating'     => ['Top rated', 'AVG(r.rating) IS NULL, AVG(r.rating) DESC, COUNT(r.id) DESC, s.name'],
    'price_asc'  => ['Price: low to high', 's.price, s.name'],
    'price_desc' => ['Price: high to low', 's.price DESC, s.name'],
    'name'       => ['Name A–Z', 's.name'],
];

// фильтр по максимальной цене
const CATALOG_PRICES = [5000 => 'up to 5 000 ₸', 10000 => 'up to 10 000 ₸', 20000 => 'up to 20 000 ₸'];

function categories()
{
    return db_all('SELECT slug, name FROM categories ORDER BY id');
}

// параметры фильтра из GET с приведением к допустимым значениям
function catalog_filters()
{
    $cat = get('cat');
    $slugs = array_column(categories(), 'slug');
    $sort = get('sort');
    $max = to_id(get('max'));
    return [
        'q'    => mb_substr(get('q'), 0, 60),
        'cat'  => in_array($cat, $slugs, true) ? $cat : '',
        'max'  => isset(CATALOG_PRICES[$max]) ? $max : 0,
        'sort' => isset(CATALOG_SORTS[$sort]) ? $sort : 'popular',
        'page' => max(1, to_id(get('page'))),
    ];
}

// поиск услуг; возвращает ['items' => [...], 'total' => N, 'page' => N, 'pages' => N]
function catalog_search(array $f, $perPage = CATALOG_PER_PAGE)
{
    $where = ['s.is_active = 1'];
    $params = [];
    if ($f['cat'] !== '') {
        $where[] = 'c.slug = ?';
        $params[] = $f['cat'];
    }
    if ($f['max'] > 0) {
        $where[] = 's.price <= ?';
        $params[] = $f['max'];
    }
    if ($f['q'] !== '') {
        // ищем по названию, описанию и имени мастера (подзапрос EXISTS)
        $like = '%' . addcslashes($f['q'], '%_\\') . '%';
        $where[] = '(s.name LIKE ? OR s.description LIKE ? OR EXISTS (
                        SELECT 1 FROM master_services ms JOIN masters m ON m.id = ms.master_id
                        WHERE ms.service_id = s.id AND m.is_active = 1 AND m.name LIKE ?))';
        array_push($params, $like, $like, $like);
    }
    $whereSql = implode(' AND ', $where);

    $total = (int) db_value(
        "SELECT COUNT(*) FROM services s JOIN categories c ON c.id = s.category_id WHERE $whereSql",
        $params
    );
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($f['page'], $pages);

    $order = CATALOG_SORTS[$f['sort']][1];
    $items = db_all(
        "SELECT s.id, s.name, s.description, s.duration_min, s.price, s.image,
                c.slug AS cat, c.name AS category,
                COUNT(DISTINCT b.id) AS bookings,
                AVG(r.rating) AS rating,
                COUNT(r.id) AS reviews,
                (SELECT GROUP_CONCAT(m.name ORDER BY m.name SEPARATOR ', ')
                   FROM master_services ms JOIN masters m ON m.id = ms.master_id
                  WHERE ms.service_id = s.id AND m.is_active = 1) AS masters
           FROM services s
           JOIN categories c ON c.id = s.category_id
           LEFT JOIN bookings b ON b.service_id = s.id AND b.status <> 'cancelled'
           LEFT JOIN reviews r ON r.booking_id = b.id
          WHERE $whereSql
          GROUP BY s.id
          ORDER BY $order
          LIMIT ? OFFSET ?",
        array_merge($params, [$perPage, ($page - 1) * $perPage])
    );
    foreach ($items as &$s) {
        $s['rating'] = $s['rating'] === null ? null : round((float) $s['rating'], 1);
        $s['reviews'] = (int) $s['reviews'];
    }
    return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
}

// данные услуги для JSON-ответа
function service_json($s)
{
    return [
        'id'       => (int) $s['id'],
        'name'     => $s['name'],
        'cat'      => $s['cat'],
        'category' => $s['category'],
        'duration' => (int) $s['duration_min'],
        'price'    => money($s['price']),
        'image'    => $s['image'],
        'rating'   => $s['rating'],
        'stars'    => stars($s['rating']),
        'reviews'  => $s['reviews'],
        'masters'  => $s['masters'] ?? '',
    ];
}

// ссылка на страницу каталога с текущими фильтрами
function catalog_url(array $f, $page)
{
    $q = array_filter(['q' => $f['q'], 'cat' => $f['cat'], 'max' => $f['max'] ?: '', 'sort' => $f['sort'] === 'popular' ? '' : $f['sort']]);
    if ($page > 1) {
        $q['page'] = $page;
    }
    return 'services.php' . ($q ? '?' . http_build_query($q) : '');
}
