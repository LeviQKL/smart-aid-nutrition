<?php
declare(strict_types=1);

define('APP_NAME', 'Smart Aid Nutrition');
define('APP_TAGLINE', 'Distribusi bantuan pangan bergizi, tepat sasaran.');
define('ROOT_PATH', dirname(__DIR__));

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'smart_aid_nutrition');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');

define('UPLOAD_PATH', ROOT_PATH . '/uploads');

/* Serverless hosts keep neither session files nor uploads between instances.
   Set SESSION_DRIVER=db and UPLOAD_DRIVER=db there; XAMPP defaults stay on disk. */
define('SESSION_DRIVER', getenv('SESSION_DRIVER') ?: 'files');
define('UPLOAD_DRIVER', getenv('UPLOAD_DRIVER') ?: 'disk');
define('ALLOW_INSTALL', getenv('ALLOW_INSTALL') !== '0');

/* Resolve the app subdirectory so the same build works at / or /smart-aid/.
   APP_URL wins when a host pins the canonical address; a full URL only
   contributes its path so BASE_URL never becomes a cross-origin prefix. */
$appUrl = getenv('APP_URL');
if ($appUrl !== false && $appUrl !== '') {
    if (preg_match('~^https?://~i', $appUrl)) {
        $base = (string) parse_url($appUrl, PHP_URL_PATH);
    } else {
        $base = $appUrl;
    }
    $base = rtrim($base, '/');
} else {
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath((string) $_SERVER['DOCUMENT_ROOT']) : false;
    $root = realpath(ROOT_PATH);
    $base = '';
    if ($docRoot && $root && str_starts_with(str_replace('\\', '/', $root), rtrim(str_replace('\\', '/', $docRoot), '/'))) {
        $base = substr(str_replace('\\', '/', $root), strlen(rtrim(str_replace('\\', '/', $docRoot), '/')));
    }
}
define('BASE_URL', rtrim($base, '/'));

date_default_timezone_set('Asia/Jakarta');
mb_internal_encoding('UTF-8');
