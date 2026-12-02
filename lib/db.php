<?php

function db()
{
    static $conn = null;
    if ($conn === null) {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
        $conn->set_charset('utf8mb4');
    }
    return $conn;
}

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

function db_all($sql, $params = [])
{
    return query($sql, $params)->get_result()->fetch_all(MYSQLI_ASSOC);
}

function db_one($sql, $params = [])
{
    $rows = db_all($sql, $params);
    return $rows ? $rows[0] : null;
}

function db_value($sql, $params = [])
{
    $row = db_one($sql, $params);
    return $row ? reset($row) : null;
}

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
