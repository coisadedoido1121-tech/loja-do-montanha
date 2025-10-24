<?php
// Conexão centralizada com MySQL (PDO)
// Ajuste credenciais se necessário.

if (!defined('DB_HOST')) define('DB_HOST', '127.0.0.1');
if (!defined('DB_NAME')) define('DB_NAME', 'ze_shop');
if (!defined('DB_USER')) define('DB_USER', 'root');
if (!defined('DB_PASS')) define('DB_PASS', ''); // XAMPP padrão
if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');

$GLOBALS['__DB_ERR'] = null;

function db() {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        return $pdo;
    } catch (Throwable $e) {
        $GLOBALS['__DB_ERR'] = $e->getMessage();
        return null;
    }
}

function db_ready() { return db() instanceof PDO; }
function db_error() { db(); return $GLOBALS['__DB_ERR']; }

function db_fetch_all($sql, array $params = []) {
    $pdo = db(); if (!$pdo) return [];
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function db_fetch_one($sql, array $params = []) {
    $pdo = db(); if (!$pdo) return null;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch();
}

function db_exec($sql, array $params = []) {
    $pdo = db(); if (!$pdo) return false;
    $stmt = $pdo->prepare($sql);
    return $stmt->execute($params);
}

function db_last_id() {
    $pdo = db(); if (!$pdo) return null;
    return $pdo->lastInsertId();
}
