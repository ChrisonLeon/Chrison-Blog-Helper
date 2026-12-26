<?php
function cbh_db() {
    static $pdo = null;
    if ($pdo === null) {
        $c = cbh_config()['db'];
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $c['host'], (int)$c['port'], $c['name'], $c['charset'] ?? 'utf8mb4');
        try {
            $pdo = new PDO($dsn, $c['user'], $c['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            throw new RuntimeException('Database unavailable',0,$e);
        }
    }
    return $pdo;
}

function cbh_query($sql, $params = []) {
    $stmt = cbh_db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function cbh_fetch($sql, $params = []) {
    $row = cbh_query($sql, $params)->fetch();
    return $row === false ? null : $row;
}

// ---------------------------------------------------------------------------
// 会话（token + session_key，服务端保管，不下发小程序）
// ---------------------------------------------------------------------------
