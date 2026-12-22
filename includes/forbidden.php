<?php
declare(strict_types=1);
http_response_code(403);
require_once dirname(__DIR__) . '/config/config.php';
require_once __DIR__ . '/functions.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Akses ditolak — <?= e(APP_NAME) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@125,700;125,800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body class="auth-body">
<main class="container" style="padding:80px 0;max-width:640px">
  <div class="auth-card">
    <p class="eyebrow">403</p>
    <h1>Akses ditolak</h1>
    <p>Akun Anda tidak memiliki hak akses untuk membuka halaman ini. Setiap peran hanya dapat membuka menu sesuai tanggung jawabnya.</p>
    <div class="form-actions" style="justify-content:flex-start">
      <a class="btn" href="<?= url('index.php') ?>">Kembali ke Beranda</a>
      <a class="btn btn-secondary" href="<?= url('logout.php') ?>">Keluar</a>
    </div>
  </div>
</main>
</body>
</html>
