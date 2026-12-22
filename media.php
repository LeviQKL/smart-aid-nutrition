<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';

/* Streams uploaded proofs, receipts and licenses. On hosts with UPLOAD_DRIVER=db
   the bytes come from media_files; disk storage remains as a fallback. */

$path = (string) ($_GET['f'] ?? '');
$valid = preg_match('~^uploads/[a-z0-9_-]+/\d{4}/\d{2}/[a-f0-9]{20}\.(jpg|jpeg|png|webp|pdf)$~', $path)
    || preg_match('~^uploads/demo/[a-z0-9_-]+\.png$~', $path);
if (!$valid) {
    http_response_code(404);
    exit('Berkas tidak ditemukan.');
}

$isPublicDemo = str_starts_with($path, 'uploads/demo/');
if (!$isPublicDemo && !auth_user()) {
    http_response_code(403);
    exit('Akses ditolak.');
}

$mime = null;
$bytes = null;

try {
    $stmt = db()->prepare('SELECT mime, data FROM media_files WHERE path = ? LIMIT 1');
    $stmt->execute([$path]);
    $row = $stmt->fetch();
    if ($row) {
        $mime = (string) $row['mime'];
        $bytes = (string) $row['data'];
    }
} catch (Throwable) {
    // Older local installs may not have the media_files table yet.
}

if ($bytes === null) {
    $disk = realpath(ROOT_PATH . '/' . $path);
    $base = realpath(UPLOAD_PATH);
    if ($disk && $base && is_file($disk)
        && str_starts_with(str_replace('\\', '/', $disk), rtrim(str_replace('\\', '/', $base), '/') . '/')) {
        $bytes = (string) file_get_contents($disk);
        $mime = (string) ((new finfo(FILEINFO_MIME_TYPE))->file($disk) ?: '');
    }
}

$allowedMime = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
if ($bytes === null || $mime === null || !in_array($mime, $allowedMime, true)) {
    http_response_code(404);
    exit('Berkas tidak ditemukan.');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($bytes));
header('Content-Disposition: inline; filename="' . basename($path) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: ' . ($isPublicDemo ? 'public, max-age=86400' : 'private, max-age=3600'));
echo $bytes;
