<?php
declare(strict_types=1);

function icon(string $name, string $class = ''): string
{
    $file = match ($name) {
        'home' => 'dashboard',
        'file' => 'file-text',
        'shield' => 'shield-check',
        'bowl' => 'soup',
        'heart' => 'hand-heart',
        'box' => 'package',
        'users' => 'users-group',
        'building' => 'building-office',
        'chart' => 'chart-bar-vertical',
        'logout' => 'log-out',
        'x' => 'close',
        'alert' => 'warning',
        'pin' => 'map-pin',
        'calendar' => 'calendar-days',
        'edit' => 'pencil',
        'search' => 'filter',
        default => $name,
    };
    if (!preg_match('/^[a-z0-9-]+$/D', $file) || !is_file(ROOT_PATH . "/assets/coolicons/$file.svg")) {
        $file = 'file-text';
    }
    $src = e(asset("coolicons/$file.svg"));
    return '<i class="icon ' . e($class) . '" aria-hidden="true" style="--icon:url(&quot;' . $src . '&quot;)"></i>';
}

function brand_mark(string $class = ''): string
{
    return '<img class="brand-mark ' . e($class) . '" src="' . asset('img/logo-mark.png') . '" width="512" height="512" alt="">';
}

/* Full wordmark from Foto/Logo.png. The parent link carries the accessible name. */
function brand_logo(string $class = ''): string
{
    return '<img class="brand-logo ' . e($class) . '" src="' . asset('img/logo.png') . '" width="677" height="145" alt="">';
}

function page_head(string $title, string $bodyClass = '', string $description = ''): void
{
    $fullTitle = $title === '' ? APP_NAME : $title . ' — ' . APP_NAME;
    $description = $description !== '' ? $description : APP_TAGLINE;
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($fullTitle) ?></title>
<meta name="description" content="<?= e($description) ?>">
<meta name="theme-color" content="#00880D">
<link rel="icon" type="image/png" sizes="512x512" href="<?= asset('img/logo-mark.png') ?>">
<link rel="apple-touch-icon" href="<?= asset('img/logo-mark.png') ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@125,700;125,800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body class="<?= e($bodyClass) ?>">
<?php
}

function flash_messages(): string
{
    $items = flashes();
    if ($items === []) {
        return '';
    }
    $html = '<div class="flash-stack" role="status" aria-live="polite">';
    foreach ($items as $item) {
        $type = in_array($item['type'], ['success', 'error', 'info', 'warning'], true) ? $item['type'] : 'info';
        $iconName = match ($type) {
            'success' => 'circle-check',
            'error' => 'circle-close',
            'warning' => 'alert',
            default => 'circle-info',
        };
        $html .= '<div class="flash flash-' . $type . '">' . icon($iconName, 'flash-icon')
            . '<p>' . e($item['message']) . '</p>'
            . '<button type="button" class="flash-close" data-dismiss aria-label="Tutup pesan">' . icon('x') . '</button></div>';
    }
    return $html . '</div>';
}

function public_header(string $active = ''): void
{
    $user = auth_user();
    $nav = [
        ['label' => 'Tentang', 'href' => 'index.php#tentang'],
        ['label' => 'Cara Kerja', 'href' => 'index.php#cara-kerja'],
        ['label' => 'Dampak', 'href' => 'index.php#dampak'],
        ['label' => 'Untuk Lembaga', 'href' => 'index.php#lembaga'],
    ];
    ?>
<a class="skip-link" href="#main">Lewati ke konten</a>
<header class="site-header">
  <div class="header-inner">
    <a class="brand" href="<?= url('index.php') ?>" aria-label="<?= e(APP_NAME) ?> — beranda">
      <?= brand_logo() ?>
    </a>
    <nav class="public-nav" id="primary-nav" aria-label="Navigasi utama">
      <?php foreach ($nav as $item): ?>
        <a href="<?= url($item['href']) ?>"><?= e($item['label']) ?></a>
      <?php endforeach; ?>
      <?php if (!$user): ?>
        <a class="nav-mobile-only" href="<?= url('login.php') ?>">Masuk</a>
        <a class="nav-mobile-only" href="<?= url('register.php') ?>">Daftar</a>
      <?php endif; ?>
    </nav>
    <div class="header-actions">
      <?php if ($user): ?>
        <a class="btn btn-primary btn-sm" href="<?= url(role_dashboard($user['role'])) ?>">Dashboard</a>
        <span class="user-chip">
          <span class="avatar avatar-sm"><?= e(initials($user['name'])) ?></span>
          <span class="user-chip-text"><?= e($user['name']) ?></span>
        </span>
      <?php else: ?>
        <a class="link-login" href="<?= url('login.php') ?>">Masuk</a>
        <a class="btn btn-primary" href="<?= url('register.php') ?>">Daftar</a>
      <?php endif; ?>
      <button class="menu-toggle" type="button" data-menu-toggle aria-expanded="false" aria-controls="primary-nav" aria-label="Buka menu">
        <?= icon('menu', 'icon-open') ?><?= icon('x', 'icon-close') ?>
      </button>
    </div>
  </div>
  <?= flash_messages() ?>
</header>
<?php
}

function public_footer(): void
{
    $email = setting('contact_email', 'halo@smartaidnutrition.id');
    $phone = setting('contact_phone', '+62 21 555 0199');
    $address = setting('contact_address', 'Jakarta Barat, DKI Jakarta');
    ?>
<footer class="site-footer">
  <div class="container footer-grid">
    <div class="footer-brand">
      <a class="brand" href="<?= url('index.php') ?>">
        <?= brand_mark() ?>
        <span class="brand-text">Smart Aid<small>Nutrition</small></span>
      </a>
      <p>Platform distribusi bantuan pangan berbasis kebutuhan untuk Jakarta Barat. Menghubungkan penerima bantuan, puskesmas, food bank, dan donatur dalam satu sistem.</p>
      <p class="footer-sdg">Mendukung SDGs 2 — Zero Hunger</p>
    </div>
    <div class="footer-col">
      <h3>Platform</h3>
      <a href="<?= url('index.php#tentang') ?>">Tentang</a>
      <a href="<?= url('index.php#cara-kerja') ?>">Cara Kerja</a>
      <a href="<?= url('index.php#dampak') ?>">Dampak</a>
      <a href="<?= url('index.php#kebutuhan') ?>">Kebutuhan Pangan</a>
    </div>
    <div class="footer-col">
      <h3>Lembaga</h3>
      <a href="<?= url('register-institution.php?type=puskesmas') ?>">Daftar Puskesmas</a>
      <a href="<?= url('register-institution.php?type=foodbank') ?>">Daftar Food Bank</a>
      <a href="<?= url('login.php') ?>">Masuk Lembaga</a>
    </div>
    <div class="footer-col">
      <h3>Kontak</h3>
      <a href="mailto:<?= e($email) ?>"><?= e($email) ?></a>
      <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $phone)) ?>"><?= e($phone) ?></a>
      <span><?= e($address) ?></span>
      <a href="<?= url('sitemap.xml') ?>">Sitemap</a>
    </div>
  </div>
  <div class="container footer-bottom">
    <p>© <?= date('Y') ?> <?= e(APP_NAME) ?>. Dibangun untuk program Zero Hunger Jakarta Barat.</p>
    <p>Data pangan dan penerima bantuan diverifikasi oleh puskesmas dan food bank.</p>
  </div>
</footer>
<script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
<?php
}

function sidebar_menu(string $role): array
{
    $menus = [
        'beneficiary' => [
            'Ringkasan' => [
                ['label' => 'Dashboard', 'file' => 'dashboard.php', 'icon' => 'home'],
            ],
            'Bantuan Saya' => [
                ['label' => 'Ajukan Bantuan', 'file' => 'request.php', 'icon' => 'file-plus'],
                ['label' => 'Status Verifikasi', 'file' => 'verification-status.php', 'icon' => 'shield'],
                ['label' => 'Kebutuhan Pangan', 'file' => 'food-needs.php', 'icon' => 'bowl'],
                ['label' => 'Penyaluran', 'file' => 'distribution.php', 'icon' => 'truck'],
                ['label' => 'Riwayat Bantuan', 'file' => 'history.php', 'icon' => 'history'],
            ],
            'Akun' => [
                ['label' => 'Profil', 'file' => 'profile.php', 'icon' => 'user'],
            ],
        ],
        'donor' => [
            'Ringkasan' => [
                ['label' => 'Dampak Donasi', 'file' => 'dashboard.php', 'icon' => 'home'],
            ],
            'Donasi' => [
                ['label' => 'Kebutuhan & Stok', 'file' => 'needs.php', 'icon' => 'bowl'],
                ['label' => 'Donasi Makanan', 'file' => 'donate-food.php', 'icon' => 'box'],
                ['label' => 'Donasi Dana', 'file' => 'donate-fund.php', 'icon' => 'hand-coins'],
                ['label' => 'Donasi Saya', 'file' => 'donations.php', 'icon' => 'heart'],
                ['label' => 'Bukti Penyaluran', 'file' => 'proofs.php', 'icon' => 'image'],
            ],
            'Akun' => [
                ['label' => 'Profil', 'file' => 'profile.php', 'icon' => 'user'],
            ],
        ],
        'puskesmas' => [
            'Ringkasan' => [
                ['label' => 'Dashboard', 'file' => 'dashboard.php', 'icon' => 'home'],
            ],
            'Penerima Bantuan' => [
                ['label' => 'Data Penerima', 'file' => 'beneficiaries.php', 'icon' => 'users'],
                ['label' => 'Tambah Penerima', 'file' => 'add-beneficiary.php', 'icon' => 'user-plus-corner'],
                ['label' => 'Verifikasi Pengajuan', 'file' => 'verification.php', 'icon' => 'shield'],
                ['label' => 'Kebutuhan Pangan', 'file' => 'food-needs.php', 'icon' => 'bowl'],
                ['label' => 'Pemantauan Distribusi', 'file' => 'distribution-monitor.php', 'icon' => 'truck'],
            ],
            'Akun' => [
                ['label' => 'Profil', 'file' => 'profile.php', 'icon' => 'user'],
            ],
        ],
        'foodbank' => [
            'Ringkasan' => [
                ['label' => 'Dashboard', 'file' => 'dashboard.php', 'icon' => 'home'],
            ],
            'Operasional' => [
                ['label' => 'Kebutuhan Pangan', 'file' => 'needs.php', 'icon' => 'bowl'],
                ['label' => 'Verifikasi Makanan', 'file' => 'food-verification.php', 'icon' => 'package-check'],
                ['label' => 'Verifikasi Dana', 'file' => 'fund-verification.php', 'icon' => 'hand-coins'],
                ['label' => 'Penggunaan Dana', 'file' => 'fund-usage.php', 'icon' => 'receipt'],
                ['label' => 'Stok Pangan', 'file' => 'stock.php', 'icon' => 'packages'],
                ['label' => 'Smart Matching', 'file' => 'matching.php', 'icon' => 'link'],
                ['label' => 'Jadwal & Distribusi', 'file' => 'distributions.php', 'icon' => 'truck'],
                ['label' => 'Laporan', 'file' => 'reports.php', 'icon' => 'chart'],
            ],
            'Akun' => [
                ['label' => 'Profil', 'file' => 'profile.php', 'icon' => 'user'],
            ],
        ],
        'admin' => [
            'Ringkasan' => [
                ['label' => 'Dashboard', 'file' => 'dashboard.php', 'icon' => 'home'],
            ],
            'Manajemen' => [
                ['label' => 'Akun Pengguna', 'file' => 'users.php', 'icon' => 'users'],
                ['label' => 'Verifikasi Lembaga', 'file' => 'institutions.php', 'icon' => 'building'],
                ['label' => 'Aktivitas Donasi', 'file' => 'donations.php', 'icon' => 'heart'],
                ['label' => 'Aktivitas Distribusi', 'file' => 'distributions.php', 'icon' => 'truck'],
                ['label' => 'Informasi Website', 'file' => 'content.php', 'icon' => 'edit'],
                ['label' => 'Laporan Sistem', 'file' => 'reports.php', 'icon' => 'chart'],
            ],
            'Akun' => [
                ['label' => 'Profil', 'file' => 'profile.php', 'icon' => 'user'],
            ],
        ],
    ];

    return $menus[$role] ?? [];
}

function app_head(string $title, string $subtitle = '', string $activeFile = '', string $actionsHtml = ''): void
{
    $user = auth_user();
    if (!$user) {
        redirect('login.php');
    }
    $role = $user['role'];
    page_head($title, 'app-body');
    ?>
<a class="skip-link" href="#main">Lewati ke konten</a>
<div class="app-shell">
  <div class="sidebar-overlay" data-menu-close hidden></div>
  <aside class="sidebar" id="sidebar" aria-label="Navigasi dashboard">
    <div class="sidebar-head">
      <a class="brand brand-sm" href="<?= url(role_dashboard($role)) ?>" aria-label="<?= e(APP_NAME) ?>">
        <?= brand_logo() ?>
      </a>
      <button class="sidebar-close" type="button" data-menu-close aria-label="Tutup menu"><?= icon('x') ?></button>
    </div>
    <div class="sidebar-role"><?= e(role_label($role)) ?><?php if (!empty($user['institution_name'])): ?><span><?= e($user['institution_name']) ?></span><?php endif; ?></div>
    <nav class="sidebar-nav">
      <?php foreach (sidebar_menu($role) as $group => $items): ?>
        <p class="nav-label"><?= e($group) ?></p>
        <?php foreach ($items as $item): ?>
          <?php $isActive = $item['file'] === $activeFile; ?>
          <a class="nav-item<?= $isActive ? ' is-active' : '' ?>" href="<?= url($role . '/' . $item['file']) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
            <?= icon($item['icon']) ?><span><?= e($item['label']) ?></span>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
      <p class="nav-label">Sesi</p>
      <a class="nav-item" href="<?= url('logout.php') ?>"><?= icon('logout') ?><span>Keluar</span></a>
    </nav>
    <div class="sidebar-foot">
      <span class="avatar"><?= e(initials($user['name'])) ?></span>
      <div class="sidebar-user">
        <strong><?= e($user['name']) ?></strong>
        <span><?= e($user['email']) ?></span>
      </div>
    </div>
  </aside>
  <main class="app-main" id="main">
    <header class="topbar">
      <button class="menu-toggle menu-toggle-dark" type="button" data-menu-toggle aria-expanded="false" aria-controls="sidebar" aria-label="Buka menu">
        <?= icon('menu') ?>
      </button>
      <div class="topbar-title">
        <h1><?= e($title) ?></h1>
        <?php if ($subtitle !== ''): ?><p><?= e($subtitle) ?></p><?php endif; ?>
      </div>
      <div class="topbar-actions"><?= $actionsHtml ?></div>
    </header>
    <div class="app-content">
      <?= flash_messages() ?>
<?php
}

function app_foot(): void
{
    ?>
    </div>
  </main>
</div>
<script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
<?php
}

function empty_state(string $title, string $message, string $actionHtml = ''): void
{
    ?>
<div class="empty-state">
  <span class="empty-icon"><?= icon('inbox') ?></span>
  <h3><?= e($title) ?></h3>
  <p><?= e($message) ?></p>
  <?= $actionHtml ?>
</div>
<?php
}

function stat_tile(string $label, string $value, string $hint = '', string $iconName = 'chart'): void
{
    ?>
<div class="stat-tile">
  <span class="stat-icon"><?= icon($iconName) ?></span>
  <div>
    <p class="stat-label"><?= e($label) ?></p>
    <p class="stat-value"><?= e($value) ?></p>
    <?php if ($hint !== ''): ?><p class="stat-hint"><?= e($hint) ?></p><?php endif; ?>
  </div>
</div>
<?php
}
