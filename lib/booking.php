<?php
// Бизнес-логика записи: рабочие часы, свободное время мастера, создание и отмена записи, отзывы.

const OPEN_TIME = '10:00';
const CLOSE_TIME = '20:00';
const SLOT_STEP = 30;        // шаг начала записи, минут
const MAX_DAYS_AHEAD = 60;   // насколько вперёд можно записаться

function to_minutes($time)
{
    [$h, $m] = explode(':', $time);
    return (int) $h * 60 + (int) $m;
}

function to_time($minutes)
{
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

function short_time($time)
{
    return substr($time, 0, 5);
}

function last_booking_day()
{
    return date('Y-m-d', strtotime('+' . MAX_DAYS_AHEAD . ' days'));
}

// активная услуга или null
function find_service($id)
{
    return db_one(
        'SELECT s.*, c.name AS category FROM services s JOIN categories c ON c.id = s.category_id
         WHERE s.id = ? AND s.is_active = 1',
        [(int) $id]
    );
}

// активные мастера, которые выполняют услугу, с их средней оценкой
function masters_for_service($serviceId)
{
    return db_all(
        'SELECT m.id, m.name, m.title,
                (SELECT AVG(r.rating) FROM bookings b JOIN reviews r ON r.booking_id = b.id WHERE b.master_id = m.id) AS rating
           FROM masters m JOIN master_services ms ON ms.master_id = m.id
          WHERE ms.service_id = ? AND m.is_active = 1
          ORDER BY m.name',
        [(int) $serviceId]
    );
}

// занятые интервалы мастера в день (отменённые записи не считаются)
function busy_intervals($masterId, $date)
{
    return db_all(
        "SELECT start_time, end_time FROM bookings
          WHERE master_id = ? AND booking_date = ? AND status <> 'cancelled'
          ORDER BY start_time",
        [(int) $masterId, $date]
    );
}

// свободное время начала записи у мастера на дату для услуги длительностью $duration минут
function free_slots($masterId, $date, $duration)
{
    if (!valid_date($date) || $date < date('Y-m-d') || $date > last_booking_day()) {
        return [];
    }
    $busy = [];
    foreach (busy_intervals($masterId, $date) as $b) {
        $busy[] = [to_minutes($b['start_time']), to_minutes($b['end_time'])];
    }
    // сегодня нельзя записаться на уже прошедшее время
    $earliest = $date === date('Y-m-d') ? to_minutes(date('H:i')) + 1 : 0;

    $slots = [];
    for ($start = to_minutes(OPEN_TIME); $start + $duration <= to_minutes(CLOSE_TIME); $start += SLOT_STEP) {
        if ($start < $earliest) {
            continue;
        }
        $end = $start + $duration;
        $free = true;
        foreach ($busy as [$bs, $be]) {
            if ($start < $be && $end > $bs) { // интервалы пересекаются
                $free = false;
                break;
            }
        }
        if ($free) {
            $slots[] = to_time($start);
        }
    }
    return $slots;
}

// проверка данных формы записи; возвращает [ошибки, услуга, мастер]
function validate_booking(array $v)
{
    $errors = [];
    $service = to_id($v['service']) ? find_service(to_id($v['service'])) : null;
    if (!$service) {
        $errors['service'] = 'Choose a service from the list.';
    }

    $master = null;
    if (!to_id($v['master'])) {
        $errors['master'] = 'Choose a stylist.';
    } elseif ($service) {
        foreach (masters_for_service($service['id']) as $m) {
            if ((int) $m['id'] === to_id($v['master'])) {
                $master = $m;
            }
        }
        if (!$master) {
            $errors['master'] = 'This stylist does not perform the selected service.';
        }
    }

    if ($v['date'] === '') {
        $errors['date'] = 'Choose a date.';
    } elseif (!valid_date($v['date'])) {
        $errors['date'] = 'Enter a valid date.';
    } elseif ($v['date'] < date('Y-m-d')) {
        $errors['date'] = 'You cannot book a date in the past.';
    } elseif ($v['date'] > last_booking_day()) {
        $errors['date'] = 'Bookings are open only ' . MAX_DAYS_AHEAD . ' days ahead.';
    }

    if ($v['time'] === '') {
        $errors['time'] = 'Choose a time.';
    } elseif (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v['time'])) {
        $errors['time'] = 'Choose a time from the list.';
    } elseif ($service && $master && !isset($errors['date'])
        && !in_array($v['time'], free_slots($master['id'], $v['date'], (int) $service['duration_min']), true)) {
        $errors['time'] = 'This time is not available. Choose another slot.';
    }

    if (mb_strlen($v['note']) > 500) {
        $errors['note'] = 'Notes: maximum 500 characters.';
    }
    return [$errors, $service, $master];
}

// создаёт запись в транзакции; возвращает id или null, если время успели занять
function create_booking($user, $service, $master, $date, $time, $note)
{
    $start = $time . ':00';
    $end = to_time(to_minutes($time) + (int) $service['duration_min']) . ':00';

    return transaction(function () use ($user, $service, $master, $date, $start, $end, $note) {
        // блокируем строку мастера: параллельные записи к нему выполняются по очереди
        query('SELECT id FROM masters WHERE id = ? FOR UPDATE', [(int) $master['id']]);

        // повторная проверка внутри транзакции: мастер свободен, у клиента нет другой записи в это время
        $conflict = db_value(
            "SELECT COUNT(*) FROM bookings
              WHERE booking_date = ? AND status <> 'cancelled' AND start_time < ? AND end_time > ?
                AND (master_id = ? OR user_id = ?)",
            [$date, $end, $start, (int) $master['id'], (int) $user['id']]
        );
        if ($conflict) {
            return null;
        }
        query(
            'INSERT INTO bookings (user_id, service_id, master_id, booking_date, start_time, end_time, price, note)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [(int) $user['id'], (int) $service['id'], (int) $master['id'], $date, $start, $end, (int) $service['price'], $note]
        );
        $id = db()->insert_id;
        query(
            "INSERT INTO booking_history (booking_id, status, changed_by, comment) VALUES (?, 'pending', ?, 'Booked online')",
            [$id, (int) $user['id']]
        );
        return $id;
    });
}

// запись со всеми названиями; клиент видит только свои записи, администратор — любые
function find_booking($id, $user)
{
    $b = db_one(
        'SELECT b.*, s.name AS service, s.duration_min, m.name AS master, st.label,
                u.first_name, u.last_name, u.email, u.phone
           FROM bookings b
           JOIN services s ON s.id = b.service_id
           JOIN masters m ON m.id = b.master_id
           JOIN users u ON u.id = b.user_id
           JOIN booking_statuses st ON st.code = b.status
          WHERE b.id = ?',
        [(int) $id]
    );
    if (!$b || ($user['role'] !== 'admin' && (int) $b['user_id'] !== (int) $user['id'])) {
        return null;
    }
    return $b;
}

// клиент может отменить свою будущую запись, пока она не выполнена и не отменена
function can_cancel($b)
{
    return in_array($b['status'], ['pending', 'confirmed'], true)
        && $b['booking_date'] . ' ' . $b['start_time'] > date('Y-m-d H:i:s');
}

// смена статуса с проверкой прав; возвращает текст ошибки или '' при успехе
function change_booking_status($id, $status, $user)
{
    $b = find_booking($id, $user);
    if (!$b) {
        return 'Booking not found.';
    }
    if (!db_value('SELECT COUNT(*) FROM booking_statuses WHERE code = ?', [$status])) {
        return 'Unknown status.';
    }
    if ($user['role'] !== 'admin') {
        if ($status !== 'cancelled') {
            return 'You can only cancel your booking.';
        }
        if (!can_cancel($b)) {
            return 'This booking can no longer be cancelled.';
        }
    }
    if ($b['status'] === $status) {
        return '';
    }
    transaction(function () use ($b, $status, $user) {
        query('UPDATE bookings SET status = ? WHERE id = ?', [$status, (int) $b['id']]);
        query(
            'INSERT INTO booking_history (booking_id, status, changed_by, comment) VALUES (?, ?, ?, ?)',
            [(int) $b['id'], $status, (int) $user['id'], $user['role'] === 'admin' ? 'Changed by admin' : 'Cancelled by client']
        );
    });
    return '';
}

// отзыв на выполненную запись; возвращает текст ошибки или ''
function add_review($bookingId, $rating, $comment, $user)
{
    $b = find_booking($bookingId, $user);
    if (!$b || (int) $b['user_id'] !== (int) $user['id']) {
        return 'Booking not found.';
    }
    if ($b['status'] !== 'completed') {
        return 'You can review only completed visits.';
    }
    if ($rating < 1 || $rating > 5) {
        return 'Choose a rating from 1 to 5.';
    }
    if (mb_strlen($comment) > 500) {
        return 'Review: maximum 500 characters.';
    }
    try {
        query('INSERT INTO reviews (booking_id, rating, comment) VALUES (?, ?, ?)', [(int) $b['id'], $rating, $comment]);
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() !== 1062) { // 1062 — отзыв на эту запись уже есть
            throw $e;
        }
        return 'You have already reviewed this visit.';
    }
    return '';
}
