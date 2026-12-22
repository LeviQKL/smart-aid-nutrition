<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/services.php';
require_once __DIR__ . '/layout.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';

    if (SESSION_DRIVER === 'db') {
        require_once __DIR__ . '/session-db.php';
        session_set_save_handler('session_db_open', 'session_db_close', 'session_db_read', 'session_db_write', 'session_db_destroy', 'session_db_gc');
        register_shutdown_function('session_write_close');
    }

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => BASE_URL === '' ? '/' : BASE_URL . '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('smart_aid_session');
    session_start();
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

if (!str_contains($_SERVER['REQUEST_URI'] ?? '', '/install.php')) {
    try {
        db();
    } catch (Throwable $e) {
        if (!ALLOW_INSTALL) {
            http_response_code(503);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Layanan sedang tidak tersedia. Coba beberapa saat lagi.';
            exit;
        }
        if (!headers_sent()) {
            header('Location: ' . BASE_URL . '/install.php');
        } else {
            echo '<p>Database belum siap. Jalankan <a href="' . BASE_URL . '/install.php">installer</a>.</p>';
        }
        exit;
    }
}
