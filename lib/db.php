<?php
// Работа с MySQL. Все запросы идут только через подготовленные выражения (prepared statements).

function db()
{
    static $conn = null;
    if ($conn === null) {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT); // ошибки -> исключения
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
        $conn->set_charset('utf8mb4');
    }
    return $conn;
}

// выполнить запрос с параметрами: query('SELECT * FROM users WHERE id = ?', [$id])
function query($sql, $params = [])
{
    $stmt = db()->prepare($sql);
    if ($params) {
        $types = '';
        foreach ($params as $p) {
            $types .= is_int($p) ? 'i' : (is_float($p) ? 'd' : 's');
        }
        $params = array_values($params);
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt;
}

// все строки результата
function db_all($sql, $params = [])
{
    return query($sql, $params)->get_result()->fetch_all(MYSQLI_ASSOC);
}

// первая строка или null
function db_one($sql, $params = [])
{
    $rows = db_all($sql, $params);
    return $rows ? $rows[0] : null;
}

// одно значение (первый столбец первой строки)
function db_value($sql, $params = [])
{
    $row = db_one($sql, $params);
    return $row ? reset($row) : null;
}

// транзакция: либо выполняются все запросы внутри функции, либо ни один
function transaction(callable $work)
{
    db()->begin_transaction();
    try {
        $result = $work();
        db()->commit();
        return $result;
    } catch (Throwable $e) {
        db()->rollback();
        throw $e;
    }
}
