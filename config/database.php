<?php
declare(strict_types=1);

function db_pdo_options(): array
{
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 5,
    ];

    /* Managed MySQL providers (TiDB Cloud, Aiven, ...) terminate TLS with a
       CA the container already trusts. DB_SSL_CA turns the handshake on. */
    $sslCa = getenv('DB_SSL_CA');
    if ($sslCa !== false && $sslCa !== '') {
        $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
        $verify = getenv('DB_SSL_VERIFY');
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = ($verify === false || $verify === '')
            ? true
            : filter_var($verify, FILTER_VALIDATE_BOOLEAN);
    }

    return $options;
}

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
    $options = db_pdo_options();

    // reuse the connection on serverless hosts; the TLS/auth handshake to TiDB is slow
    $persistentEnv = getenv('DB_PERSISTENT');
    $persistent = ($persistentEnv === false || $persistentEnv === '')
        ? SESSION_DRIVER === 'db'
        : filter_var($persistentEnv, FILTER_VALIDATE_BOOLEAN);

    if ($persistent) {
        $options[PDO::ATTR_PERSISTENT] = true;
    }

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        $pdo->exec("SET time_zone = '+07:00'");
    } catch (PDOException $e) {
        if (!$persistent) {
            throw $e;
        }
        // pooled connection may have been closed while idle; retry on a fresh one
        $options[PDO::ATTR_PERSISTENT] = false;
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        $pdo->exec("SET time_zone = '+07:00'");
    }

    return $pdo;
}

function db_ready(): bool
{
    try {
        db()->query('SELECT 1 FROM users LIMIT 1');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}
