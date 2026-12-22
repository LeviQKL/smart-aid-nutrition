<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function url(string $path = ''): string
{
    return BASE_URL . ($path === '' ? '' : '/' . ltrim($path, '/'));
}

function asset(string $path): string
{
    $path = ltrim($path, '/');
    $full = ROOT_PATH . '/assets/' . $path;
    /* Cache-bust local assets so long-lived CSS/JS caches pick up changes. */
    $version = is_file($full) ? filemtime($full) : false;
    return url('assets/' . $path . ($version !== false ? '?v=' . $version : ''));
}

function redirect(string $path): never
{
    $target = preg_match('~^https?://~i', $path) ? $path : url($path);
    header('Location: ' . $target);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

function input_int(string $key, int $default = 0): int
{
    $value = filter_input(INPUT_POST, $key, FILTER_VALIDATE_INT);
    if ($value === null || $value === false) {
        $value = filter_input(INPUT_GET, $key, FILTER_VALIDATE_INT);
    }
    return ($value === null || $value === false) ? $default : $value;
}

function input_float(string $key, float $default = 0.0): float
{
    $raw = input($key);
    if (str_contains($raw, ',')) {
        /* Indonesian format: dots group thousands, comma is the decimal mark. */
        $raw = str_replace(',', '.', str_replace('.', '', $raw));
    } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $raw)) {
        $raw = str_replace('.', '', $raw);
    }
    return is_numeric($raw) ? (float) $raw : $default;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flashes(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['_token'] ?? '';
    if (!is_string($token) || $token === '' || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(419);
        require ROOT_PATH . '/includes/expired.php';
        exit;
    }
}

function form_fail(array $errors, array $old = []): void
{
    $_SESSION['form_errors'] = $errors;
    $_SESSION['form_old'] = $old;
}

function form_errors(): array
{
    $errors = $_SESSION['form_errors'] ?? [];
    unset($_SESSION['form_errors']);
    return $errors;
}

function old(string $key, string $default = ''): string
{
    $value = $_SESSION['form_old'][$key] ?? $default;
    return is_string($value) ? $value : $default;
}

function old_array(string $key): array
{
    $value = $_SESSION['form_old'][$key] ?? [];
    return is_array($value) ? $value : [];
}

function clear_old(): void
{
    unset($_SESSION['form_old']);
}

function field_error(array $errors, string $key): string
{
    return isset($errors[$key]) ? '<p class="field-error">' . e($errors[$key]) . '</p>' : '';
}

function rupiah(float|int|string|null $value): string
{
    return 'Rp ' . number_format((float) $value, 0, ',', '.');
}

function number_id(float|int|string|null $value, int $decimals = 0): string
{
    return number_format((float) $value, $decimals, ',', '.');
}

function tanggal(?string $date, bool $withTime = false): string
{
    if (!$date || $date === '0000-00-00' || $date === '0000-00-00 00:00:00') {
        return '—';
    }
    try {
        $dt = new DateTimeImmutable($date);
    } catch (Throwable) {
        return '—';
    }
    $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    /* Non-breaking spaces keep "15 Des 2026" on one line in narrow table cells. */
    $nbsp = "\u{00A0}";
    $text = $dt->format('j') . $nbsp . $bulan[(int) $dt->format('n') - 1] . $nbsp . $dt->format('Y');
    return $withTime ? $text . ', ' . $dt->format('H:i') : $text;
}

function tanggal_input(?string $date): string
{
    return $date ? substr($date, 0, 10) : '';
}

function status_label(string $status): string
{
    return [
        'pending'            => 'Menunggu Verifikasi',
        'active'             => 'Aktif',
        'inactive'           => 'Nonaktif',
        'verified'           => 'Terverifikasi',
        'rejected'           => 'Ditolak',
        'sent'               => 'Diteruskan',
        'matched'            => 'Tercocokkan',
        'partially_matched'  => 'Terpenuhi Sebagian',
        'scheduled'          => 'Terjadwal',
        'on_delivery'        => 'Dalam Pengiriman',
        'delivered'          => 'Terkirim',
        'received'           => 'Diterima',
        'cancelled'          => 'Dibatalkan',
        'approved'           => 'Disetujui',
        'proposed'           => 'Diusulkan',
        'draft'              => 'Draf',
        'available'          => 'Tersedia',
        'depleted'           => 'Habis',
        'expired'            => 'Kedaluwarsa',
        'distributed'        => 'Tersalurkan',
        'used'               => 'Digunakan',
        'normal'             => 'Normal',
        'unverified'         => 'Belum Diverifikasi',
        'at_risk'            => 'Berisiko',
        'stunting'           => 'Stunting',
        'severe'             => 'Gizi Buruk',
        'low'                => 'Rendah',
        'medium'             => 'Sedang',
        'high'               => 'Tinggi',
        'urgent'             => 'Mendesak',
        'good'               => 'Layak',
        'damaged'            => 'Tidak Layak',
    ][$status] ?? ucfirst(str_replace('_', ' ', $status));
}

function status_tone(string $status): string
{
    return [
        'pending'           => 'warning',
        'active'            => 'success',
        'verified'          => 'success',
        'approved'          => 'success',
        'received'          => 'success',
        'delivered'         => 'info',
        'matched'           => 'success',
        'partially_matched' => 'warning',
        'scheduled'         => 'info',
        'on_delivery'       => 'info',
        'sent'              => 'info',
        'proposed'          => 'neutral',
        'rejected'          => 'danger',
        'cancelled'         => 'danger',
        'inactive'          => 'neutral',
        'expired'           => 'danger',
        'depleted'          => 'neutral',
        'distributed'       => 'success',
        'used'              => 'success',
        'normal'            => 'success',
        'unverified'        => 'neutral',
        'at_risk'           => 'warning',
        'stunting'          => 'danger',
        'severe'            => 'danger',
        'low'               => 'neutral',
        'medium'            => 'warning',
        'high'              => 'danger',
        'urgent'            => 'danger',
        'good'              => 'success',
        'damaged'           => 'danger',
    ][$status] ?? 'neutral';
}

function badge(string $status, ?string $label = null): string
{
    return '<span class="badge badge-' . e(status_tone($status)) . '">'
        . e($label ?? status_label($status)) . '</span>';
}

function role_label(string $role): string
{
    return [
        'beneficiary' => 'Penerima Bantuan',
        'donor'       => 'Donatur',
        'puskesmas'   => 'Puskesmas',
        'foodbank'    => 'Food Bank',
        'admin'       => 'Admin',
    ][$role] ?? ucfirst($role);
}

function donation_type_label(string $type): string
{
    return $type === 'fund' ? 'Donasi Dana' : 'Donasi Makanan';
}

function role_dashboard(string $role): string
{
    return match ($role) {
        'beneficiary' => 'beneficiary/dashboard.php',
        'donor'       => 'donor/dashboard.php',
        'puskesmas'   => 'puskesmas/dashboard.php',
        'foodbank'    => 'foodbank/dashboard.php',
        'admin'       => 'admin/dashboard.php',
        default       => 'index.php',
    };
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
    }
    return $initials !== '' ? $initials : 'SA';
}

/* Managed MySQL storage for uploads. Serverless functions have a read-only
   filesystem, so files live next to the data and are streamed by media.php. */
function media_table_ensure(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS media_files (
            path VARCHAR(191) NOT NULL,
            mime VARCHAR(100) NOT NULL,
            size_bytes INT UNSIGNED NOT NULL,
            data LONGBLOB NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (path)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable) {
    }
}

function upload_file(string $field, string $folder, array $allowed = ['jpg', 'jpeg', 'png', 'webp', 'pdf'], int $maxBytes = 4194304): ?string
{
    if (!isset($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $file = $_FILES[$field];
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Berkas gagal diunggah (kode ' . (int) $file['error'] . ').');
    }
    if ((int) $file['size'] > $maxBytes) {
        throw new RuntimeException('Ukuran berkas melebihi batas ' . number_id($maxBytes / 1048576, 0) . ' MB.');
    }

    $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true)) {
        throw new RuntimeException('Format berkas harus ' . strtoupper(implode(', ', $allowed)) . '.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($file['tmp_name']);
    $allowedMime = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
    if (!in_array($mime, $allowedMime, true)) {
        throw new RuntimeException('Isi berkas tidak dikenali sebagai gambar atau PDF yang valid.');
    }

    $relativeDir = 'uploads/' . trim($folder, '/') . '/' . date('Y/m');
    $filename = bin2hex(random_bytes(10)) . '.' . $ext;
    $relativePath = $relativeDir . '/' . $filename;

    if (UPLOAD_DRIVER === 'db') {
        $bytes = @file_get_contents($file['tmp_name']);
        if ($bytes === false) {
            throw new RuntimeException('Berkas gagal dibaca dari unggahan.');
        }
        media_table_ensure();
        try {
            $stmt = db()->prepare('INSERT INTO media_files (path, mime, size_bytes, data, created_at) VALUES (?, ?, ?, ?, NOW())');
            $stmt->execute([$relativePath, $mime, strlen($bytes), $bytes]);
        } catch (Throwable $e) {
            throw new RuntimeException('Berkas gagal disimpan ke penyimpanan aplikasi.');
        }
        return $relativePath;
    }

    $absoluteDir = ROOT_PATH . '/' . $relativeDir;
    if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0775, true) && !is_dir($absoluteDir)) {
        throw new RuntimeException('Folder unggahan tidak dapat dibuat.');
    }

    if (!move_uploaded_file($file['tmp_name'], $absoluteDir . '/' . $filename)) {
        throw new RuntimeException('Berkas gagal disimpan. Periksa izin folder uploads.');
    }

    return $relativePath;
}

function delete_upload(?string $relativePath): void
{
    if (!$relativePath) {
        return;
    }
    if (UPLOAD_DRIVER === 'db') {
        try {
            db()->prepare('DELETE FROM media_files WHERE path = ?')->execute([$relativePath]);
        } catch (Throwable) {
        }
        return;
    }
    $absolute = realpath(ROOT_PATH . '/' . ltrim($relativePath, '/'));
    $uploads = realpath(UPLOAD_PATH);
    if ($absolute && $uploads && str_starts_with(str_replace('\\', '/', $absolute), str_replace('\\', '/', $uploads))) {
        @unlink($absolute);
    }
}

function upload_url(?string $relativePath): string
{
    if (!$relativePath) {
        return '';
    }
    if (UPLOAD_DRIVER === 'db') {
        return url('media.php?f=' . rawurlencode($relativePath));
    }
    return url($relativePath);
}

function log_activity(string $action, ?string $entity = null, ?int $entityId = null, string $description = ''): void
{
    try {
        $stmt = db()->prepare('INSERT INTO activity_log (user_id, action, entity, entity_id, description, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
        $stmt->execute([auth_user()['id'] ?? null, $action, $entity, $entityId, $description]);
    } catch (Throwable) {
        // Logging must never break a request.
    }
}

function setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (db()->query('SELECT setting_key, setting_value FROM site_settings') as $row) {
                $cache[$row['setting_key']] = (string) $row['setting_value'];
            }
        } catch (Throwable) {
            $cache = [];
        }
    }
    return $cache[$key] ?? $default;
}

function set_setting(string $key, string $value): void
{
    $stmt = db()->prepare('INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    $stmt->execute([$key, $value]);
}

function priority_weight(string $priority): int
{
    return ['urgent' => 4, 'high' => 3, 'medium' => 2, 'low' => 1][$priority] ?? 0;
}

function ensure_dir(string $path): void
{
    if (!is_dir($path)) {
        mkdir($path, 0775, true);
    }
}
