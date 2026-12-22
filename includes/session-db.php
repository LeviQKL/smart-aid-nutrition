<?php
declare(strict_types=1);

/* Database-backed PHP sessions for hosts where the local filesystem is not
   shared between requests (Vercel Functions / containers). */

function session_db_table(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS app_sessions (
            id VARCHAR(128) NOT NULL,
            data MEDIUMBLOB NOT NULL,
            last_activity INT UNSIGNED NOT NULL,
            PRIMARY KEY (id),
            KEY idx_app_sessions_activity (last_activity)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable) {
        // The regular database error path reports unreachable databases.
    }
}

function session_db_open(string $savePath, string $sessionName): bool
{
    return true;
}

function session_db_close(): bool
{
    return true;
}

function session_db_read(string $id): string
{
    try {
        $stmt = db()->prepare('SELECT data FROM app_sessions WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? (string) $row['data'] : '';
    } catch (Throwable) {
        session_db_table();
        return '';
    }
}

function session_db_write(string $id, string $data): bool
{
    try {
        $stmt = db()->prepare('INSERT INTO app_sessions (id, data, last_activity) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE data = VALUES(data), last_activity = VALUES(last_activity)');
        $stmt->execute([$id, $data, time()]);
        return true;
    } catch (Throwable $e) {
        // Never let an unreachable database surface as a session warning;
        // init.php reports the outage with a clean 503 instead.
        error_log('session_db_write failed: ' . $e->getMessage());
        return true;
    }
}

function session_db_destroy(string $id): bool
{
    try {
        db()->prepare('DELETE FROM app_sessions WHERE id = ?')->execute([$id]);
    } catch (Throwable) {
    }
    return true;
}

function session_db_gc(int $maxLifetime): int|false
{
    try {
        $stmt = db()->prepare('DELETE FROM app_sessions WHERE last_activity < ?');
        $stmt->execute([time() - $maxLifetime]);
        return $stmt->rowCount();
    } catch (Throwable) {
        return false;
    }
}
