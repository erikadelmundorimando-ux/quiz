<?php
// includes/db.php — Prepared statement helpers (security)

function db_prepare($sql) {
    global $conn;
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        trigger_error('Prepare failed: ' . mysqli_error($conn), E_USER_WARNING);
        return false;
    }
    return $stmt;
}

function db_bind_and_execute($stmt, $types, ...$params) {
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    $ok = mysqli_stmt_execute($stmt);
    if (!$ok) {
        trigger_error('Execute failed: ' . mysqli_stmt_error($stmt), E_USER_WARNING);
    }
    return $ok;
}

/** @return mysqli_result|false */
function db_query($sql, $types = '', ...$params) {
    $stmt = db_prepare($sql);
    if (!$stmt) {
        return false;
    }
    $ok = ($types !== '') ? db_bind_and_execute($stmt, $types, ...$params) : mysqli_stmt_execute($stmt);
    if (!$ok) {
        mysqli_stmt_close($stmt);
        return false;
    }
    $res = mysqli_stmt_get_result($stmt);
    mysqli_stmt_close($stmt);
    return $res;
}

function db_fetch_one($sql, $types = '', ...$params) {
    $result = db_query($sql, $types, ...$params);
    if (!$result) {
        return null;
    }
    $row = mysqli_fetch_assoc($result);
    mysqli_free_result($result);
    return $row ?: null;
}

function db_fetch_all($sql, $types = '', ...$params) {
    $result = db_query($sql, $types, ...$params);
    if (!$result) {
        return [];
    }
    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    mysqli_free_result($result);
    return $rows;
}

function db_execute($sql, $types = '', ...$params) {
    global $conn;
    $stmt = db_prepare($sql);
    if (!$stmt) {
        return false;
    }
    $ok = ($types !== '') ? db_bind_and_execute($stmt, $types, ...$params) : mysqli_stmt_execute($stmt);
    if (!$ok) {
        mysqli_stmt_close($stmt);
        return false;
    }
    $affected = mysqli_stmt_affected_rows($stmt);
    $insert_id = mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);
    return ['affected' => $affected, 'insert_id' => $insert_id];
}
