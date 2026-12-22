<?php
declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
if (!ALLOW_INSTALL) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Installer dinonaktifkan di lingkungan ini.');
}
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/layout.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('smart_aid_install');
    session_start();
}

$messages = [];
$errors = [];
$installed = false;
$tableCount = null;
$serverVersion = null;

try {
    $server = new PDO(
        sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT),
        DB_USER,
        DB_PASS,
        db_pdo_options()
    );
    $serverVersion = (string) $server->query('SELECT VERSION()')->fetchColumn();
} catch (Throwable $e) {
    $errors[] = 'Koneksi ke MariaDB/MySQL gagal: ' . $e->getMessage() . ' Pastikan MySQL di XAMPP sudah berjalan.';
    $server = null;
}

if ($server instanceof PDO) {
    try {
        $check = $server->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ? AND table_name = ?');
        $check->execute([DB_NAME, 'users']);
        $installed = (int) $check->fetchColumn() > 0;
        if ($installed) {
            $tableCount = (int) $server->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ' . $server->quote(DB_NAME))->fetchColumn();
        }
    } catch (Throwable $e) {
        $errors[] = 'Pemeriksaan database gagal: ' . $e->getMessage();
    }
}

function run_sql_file(PDO $pdo, string $file): int
{
    if (!is_file($file)) {
        throw new RuntimeException('Berkas SQL tidak ditemukan: ' . basename($file));
    }
    $sql = (string) file_get_contents($file);
    $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
    $parts = preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [];
    $count = 0;
    foreach ($parts as $statement) {
        $statement = trim($statement);
        if ($statement === '') {
            continue;
        }
        $pdo->exec($statement);
        $count++;
    }
    return $count;
}

function make_demo_proof(string $file, string $title, string $subtitle): void
{
    if (!function_exists('imagecreatetruecolor')) {
        return;
    }
    $width = 1280;
    $height = 860;
    $image = imagecreatetruecolor($width, $height);
    if (!$image) {
        return;
    }
    $blue = imagecolorallocate($image, 49, 145, 234);
    $blueDark = imagecolorallocate($image, 20, 111, 182);
    $white = imagecolorallocate($image, 255, 255, 255);
    $ink = imagecolorallocate($image, 12, 26, 38);
    $muted = imagecolorallocate($image, 82, 99, 111);
    $soft = imagecolorallocate($image, 234, 245, 254);
    $green = imagecolorallocate($image, 15, 122, 75);

    imagefilledrectangle($image, 0, 0, $width, $height, $soft);
    imagefilledrectangle($image, 0, 0, $width, 150, $blue);
    imagefilledrectangle($image, 60, 190, $width - 60, $height - 60, $white);

    imagestring($image, 5, 72, 48, 'SMART AID NUTRITION', $white);
    imagestring($image, 3, 72, 82, 'Bukti penyaluran bantuan pangan - dokumentasi demo', $white);
    imagestring($image, 5, 100, 230, $title, $ink);
    imagestring($image, 3, 100, 270, $subtitle, $muted);
    imagestring($image, 3, 100, 310, 'Berkas contoh ini dibuat otomatis oleh installer. Ganti dengan foto asli saat produksi.', $muted);

    $steps = ['Diverifikasi puskesmas', 'Dicocokkan food bank', 'Dijadwalkan', 'Diterima penerima'];
    $y = 390;
    foreach ($steps as $index => $step) {
        imagefilledellipse($image, 124, $y + 10, 38, 38, $index === 3 ? $green : $blue);
        imagestring($image, 5, 120, $y - 1, (string) ($index + 1), $white);
        imagestring($image, 4, 160, $y, $step, $ink);
        if ($index < 3) {
            imageline($image, 124, $y + 30, 124, $y + 58, $blueDark);
        }
        $y += 76;
    }

    imagefilledrectangle($image, 100, $height - 160, $width - 100, $height - 100, $soft);
    imagestring($image, 3, 120, $height - 140, 'Smart Aid Nutrition - Jakarta Barat - SDGs 2 Zero Hunger', $blueDark);
    imagestring($image, 2, 120, $height - 116, 'Simpan berkas ini sebagai bukti penyaluran yang dapat dilihat donatur.', $muted);

    $dir = dirname($file);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    imagepng($image, $file);
    imagedestroy($image);
}

if (is_post()) {
    $confirm = isset($_POST['confirm_install']);
    if (!$confirm) {
        $errors[] = 'Centang konfirmasi bahwa Anda siap memasang database.';
    } elseif (!$server instanceof PDO) {
        $errors[] = 'Instalasi tidak dapat dilanjutkan tanpa koneksi database.';
    } elseif ($installed && !isset($_POST['reinstall'])) {
        $errors[] = 'Database sudah terpasang. Centang "pasang ulang" bila Anda memang ingin mengganti seluruh data.';
    } else {
        try {
            $server->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', DB_NAME) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $pdo = db();
            $schemaCount = run_sql_file($pdo, ROOT_PATH . '/database/schema.sql');
            $seedCount = 0;
            if (isset($_POST['with_seed'])) {
                $seedCount = run_sql_file($pdo, ROOT_PATH . '/database/seed.sql');
            }
            ensure_dir(UPLOAD_PATH . '/demo');
            ensure_dir(UPLOAD_PATH . '/donations');
            ensure_dir(UPLOAD_PATH . '/proofs');
            ensure_dir(UPLOAD_PATH . '/licenses');
            ensure_dir(UPLOAD_PATH . '/receipts');
            ensure_dir(UPLOAD_PATH . '/documents');
            make_demo_proof(UPLOAD_PATH . '/demo/bukti-penyaluran-1.png', 'Bukti Penyaluran - Duri Kepa', 'Penerima: Yuniarsih - 10 Desember 2026');
            make_demo_proof(UPLOAD_PATH . '/demo/bukti-penyaluran-2.png', 'Bukti Penyaluran - Kembangan Selatan', 'Penerima: Siti Aminah - 20 November 2026');
            if (UPLOAD_DRIVER === 'db') {
                media_table_ensure();
                $demoStmt = $pdo->prepare('INSERT INTO media_files (path, mime, size_bytes, data, created_at) VALUES (?, ?, ?, ?, NOW())
                    ON DUPLICATE KEY UPDATE data = VALUES(data), size_bytes = VALUES(size_bytes), mime = VALUES(mime)');
                foreach (['demo/bukti-penyaluran-1.png', 'demo/bukti-penyaluran-2.png'] as $demoFile) {
                    $absoluteDemo = UPLOAD_PATH . '/' . $demoFile;
                    if (is_file($absoluteDemo)) {
                        $demoStmt->execute(['uploads/' . $demoFile, 'image/png', filesize($absoluteDemo), file_get_contents($absoluteDemo)]);
                    }
                }
            }

            $messages[] = 'Database berhasil dipasang (' . $schemaCount . ' perintah skema' . ($seedCount > 0 ? ', ' . $seedCount . ' perintah data demo' : '') . ').';
            $messages[] = 'Folder unggahan dan gambar bukti demo sudah disiapkan.';
            $installed = true;
            $tableCount = (int) $server->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ' . $server->quote(DB_NAME))->fetchColumn();
            log_activity('install', 'system', null, 'Installer menjalankan pemasangan database');
        } catch (Throwable $e) {
            $errors[] = 'Instalasi gagal: ' . $e->getMessage();
        }
    }
}

$phpOk = version_compare(PHP_VERSION, '8.1.0', '>=');
$pdoOk = extension_loaded('pdo_mysql');
$gdOk = function_exists('imagecreatetruecolor');
$uploadOk = is_dir(UPLOAD_PATH) ? is_writable(UPLOAD_PATH) : is_writable(ROOT_PATH);
$base = BASE_URL;

page_head('Installer', 'install-body');
?>
<a class="skip-link" href="#main">Lewati ke konten</a>
<header class="site-header">
  <div class="container header-inner">
    <a class="brand" href="<?= url('install.php') ?>">
      <?= brand_mark() ?>
      <span class="brand-text">Smart Aid<small>Nutrition</small></span>
    </a>
    <span class="badge badge-info">Installer</span>
  </div>
</header>

<main class="container" id="main" style="padding:40px 0 72px;max-width:960px">
  <div class="section-head">
    <p class="eyebrow">Langkah 1 dari 2</p>
    <h1 style="font-size:2.2rem">Pasang database Smart Aid Nutrition</h1>
    <p>Installer ini membuat database <code><?= e(DB_NAME) ?></code>, menjalankan skema, dan mengisi data demo. Jalankan sekali, lalu hapus berkas <code>install.php</code>.</p>
  </div>

  <?php foreach ($errors as $message): ?>
    <div class="notice notice-danger" style="margin-bottom:12px"><?= icon('alert') ?><span><?= e($message) ?></span></div>
  <?php endforeach; ?>
  <?php foreach ($messages as $message): ?>
    <div class="notice notice-success" style="margin-bottom:12px"><?= icon('check') ?><span><?= e($message) ?></span></div>
  <?php endforeach; ?>

  <?php if ($messages !== []): ?>
    <div class="card" style="margin-bottom:20px">
      <div class="card-head"><h2>Instalasi selesai</h2></div>
      <div class="card-body">
        <p>Buka <a href="<?= url('login.php') ?>">halaman masuk</a> dan gunakan akun demo dari README, atau <a href="<?= url('index.php') ?>">lihat landing page</a>.</p>
        <div class="notice notice-warning"><?= icon('alert') ?><span>Hapus atau pindahkan <code>install.php</code> setelah selesai agar tidak bisa dijalankan ulang oleh orang lain.</span></div>
      </div>
    </div>
  <?php endif; ?>

  <div class="grid grid-2" style="align-items:start">
    <div class="card">
      <div class="card-head"><h2>Status lingkungan</h2></div>
      <div class="card-body">
        <div class="kv-list">
          <div class="kv-row"><span>PHP</span><strong><?= e(PHP_VERSION) ?> <?= $phpOk ? icon('circle-check') : 'perlu 8.1+' ?></strong></div>
          <div class="kv-row"><span>PDO MySQL</span><strong><?= $pdoOk ? 'Tersedia ' . icon('circle-check') : 'Belum aktif' ?></strong></div>
          <div class="kv-row"><span>GD (gambar demo)</span><strong><?= $gdOk ? 'Tersedia ' . icon('circle-check') : 'Tidak wajib' ?></strong></div>
          <div class="kv-row"><span>Folder uploads</span><strong><?= $uploadOk ? 'Dapat ditulis ' . icon('circle-check') : 'Periksa izin' ?></strong></div>
          <div class="kv-row"><span>MariaDB/MySQL</span><strong><?= e($serverVersion ?? 'Tidak terhubung') ?></strong></div>
          <div class="kv-row"><span>Database</span><strong><?= $installed ? 'Terpasang (' . (int) $tableCount . ' tabel)' : 'Belum terpasang' ?></strong></div>
          <div class="kv-row"><span>Alamat aplikasi</span><strong><?= e($base === '' ? '/' : $base . '/') ?></strong></div>
        </div>
        <p class="help" style="margin:16px 0 0">Konfigurasi koneksi ada di <code>config/config.php</code>. Default XAMPP: host 127.0.0.1, user root, tanpa kata sandi.</p>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><h2>Jalankan instalasi</h2></div>
      <div class="card-body">
        <form method="post" action="<?= url('install.php') ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="confirm_install" value="1">
          <div class="field" style="margin-bottom:14px">
            <label class="checkbox"><input type="checkbox" name="with_seed" value="1" checked> Sertakan data demo (akun, penerima, donasi, stok)</label>
            <label class="checkbox"><input type="checkbox" name="reinstall" value="1" <?= $installed ? '' : 'disabled' ?>> Pasang ulang dan hapus seluruh data lama</label>
          </div>
          <?php if ($installed): ?>
            <div class="notice notice-warning" style="margin-bottom:14px"><?= icon('alert') ?><span>Database sudah berisi data. Pemasangan ulang akan <strong>menghapus semua tabel</strong> lalu membuatnya kembali.</span></div>
          <?php endif; ?>
          <button class="btn btn-block" type="submit"><?= $installed ? 'Pasang Ulang Database' : 'Pasang Database Sekarang' ?></button>
        </form>
        <p class="help" style="margin:14px 0 0">Setelah selesai, masuk dengan akun demo di README. Ganti kata sandi sebelum dipakai publik.</p>
      </div>
    </div>
  </div>

  <div class="card" style="margin-top:20px">
    <div class="card-head"><h2>Yang dilakukan installer</h2></div>
    <div class="card-body">
      <ul class="check-list" style="margin-top:0">
        <li><span class="check-icon"><?= icon('check') ?></span><div><strong>Membuat database</strong><span><code><?= e(DB_NAME) ?></code> dengan utf8mb4 dan zona waktu Asia/Jakarta.</span></div></li>
        <li><span class="check-icon"><?= icon('check') ?></span><div><strong>Menjalankan skema</strong><span>17 tabel untuk pengguna, penerima, kebutuhan pangan, donasi, stok, smart matching, distribusi, dan pengaturan situs.</span></div></li>
        <li><span class="check-icon"><?= icon('check') ?></span><div><strong>Mengisi data demo</strong><span>5 peran, puskesmas, food bank, kebutuhan pangan, donasi, dan jadwal distribusi.</span></div></li>
        <li><span class="check-icon"><?= icon('check') ?></span><div><strong>Menyiapkan folder unggahan</strong><span>Bukti penyaluran, bukti transfer, dokumen, dan surat izin lembaga.</span></div></li>
      </ul>
    </div>
  </div>
</main>
</body>
</html>
