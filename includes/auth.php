<?php
declare(strict_types=1);

function auth_user(bool $refresh = false): ?array
{
    static $user = null;
    static $loaded = false;

    if ($loaded && !$refresh) {
        return $user;
    }

    $loaded = true;
    $user = null;

    $id = $_SESSION['user_id'] ?? null;
    if (!$id) {
        return null;
    }

    $stmt = db()->prepare('SELECT u.*, i.name AS institution_name, i.type AS institution_type, i.status AS institution_status
        FROM users u
        LEFT JOIN institutions i ON i.id = u.institution_id
        WHERE u.id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (!$row || $row['status'] !== 'active') {
        unset($_SESSION['user_id']);
        return null;
    }

    $user = $row;
    return $user;
}

function is_role(string ...$roles): bool
{
    $user = auth_user();
    return $user !== null && in_array($user['role'], $roles, true);
}

function login_user(string $email, string $password): bool
{
    $key = 'login_attempts';
    $attempts = $_SESSION[$key] ?? ['count' => 0, 'until' => 0];
    if ($attempts['until'] > time()) {
        throw new RuntimeException('Terlalu banyak percobaan. Coba lagi dalam ' . ($attempts['until'] - time()) . ' detik.');
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        $attempts['count']++;
        if ($attempts['count'] >= 5) {
            $attempts = ['count' => 0, 'until' => time() + 60];
        }
        $_SESSION[$key] = $attempts;
        return false;
    }

    if ($user['status'] !== 'active') {
        throw new RuntimeException('Akun ini belum aktif. ' . ($user['role'] === 'puskesmas' || $user['role'] === 'foodbank'
            ? 'Tunggu verifikasi admin atas data lembaga Anda.'
            : 'Hubungi admin untuk bantuan.'));
    }

    if (($user['role'] === 'puskesmas' || $user['role'] === 'foodbank') && $user['institution_id']) {
        $stmt = db()->prepare('SELECT status FROM institutions WHERE id = ?');
        $stmt->execute([$user['institution_id']]);
        $status = $stmt->fetchColumn();
        if ($status !== 'active') {
            throw new RuntimeException('Akun lembaga belum diverifikasi admin.');
        }
    }

    unset($_SESSION[$key]);
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
    log_activity('login', 'user', (int) $user['id'], 'Masuk ke aplikasi');
    auth_user(true);

    return true;
}

function logout_user(): void
{
    $user = auth_user();
    if ($user) {
        log_activity('logout', 'user', (int) $user['id'], 'Keluar dari aplikasi');
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

function require_login(): void
{
    if (!auth_user()) {
        $_SESSION['intended'] = $_SERVER['REQUEST_URI'] ?? '';
        flash('info', 'Silakan masuk untuk melanjutkan.');
        redirect('login.php');
    }
}

function require_guest(): void
{
    if (auth_user()) {
        redirect(role_dashboard(auth_user()['role']));
    }
}

function require_role(string ...$roles): void
{
    require_login();
    if (!is_role(...$roles)) {
        http_response_code(403);
        require ROOT_PATH . '/includes/forbidden.php';
        exit;
    }
}

function require_method(string $method): void
{
    if (strtoupper($method) !== ($_SERVER['REQUEST_METHOD'] ?? 'GET')) {
        http_response_code(405);
        header('Allow: ' . strtoupper($method));
        exit('Metode tidak diizinkan.');
    }
}
