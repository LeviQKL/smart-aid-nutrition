<?php
declare(strict_types=1);

require __DIR__ . '/includes/init.php';
require_guest();

$email = '';
$errors = [];

if (is_post()) {
    verify_csrf();
    $email = strtolower(input('email'));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Masukkan alamat email yang valid.';
    }
    if ($password === '') {
        $errors['password'] = 'Kata sandi wajib diisi.';
    }

    if ($errors === []) {
        try {
            if (login_user($email, $password)) {
                $target = (string) ($_SESSION['intended'] ?? '');
                unset($_SESSION['intended']);
                if ($target !== '' && str_starts_with($target, BASE_URL . '/') && !str_contains($target, 'login.php')) {
                    header('Location: ' . $target);
                    exit;
                }
                redirect(role_dashboard(auth_user()['role']));
            }
            $errors['form'] = 'Email atau kata sandi tidak cocok. Periksa kembali.';
        } catch (RuntimeException $e) {
            $errors['form'] = $e->getMessage();
        }
    }
}

page_head('Masuk', 'auth-body');
public_header();
?>
<main class="container" id="main">
  <div class="auth-wrap">
    <aside class="auth-aside">
      <div>
        <p class="eyebrow">Satu akun, satu peran</p>
        <h2>Bantuan pangan yang tercatat dari pengajuan sampai bukti terima.</h2>
        <p>Masuk sesuai peran Anda. Setiap peran hanya melihat data yang menjadi tanggung jawabnya, dan identitas penerima bantuan tidak pernah ditampilkan ke donatur.</p>
      </div>
      <ul class="auth-points">
        <li><?= icon('check') ?><span>Penerima bantuan memantau verifikasi, kebutuhan pangan, dan jadwal penyaluran.</span></li>
        <li><?= icon('check') ?><span>Puskesmas memverifikasi kelayakan dan menentukan prioritas gizi.</span></li>
        <li><?= icon('check') ?><span>Food bank mengelola stok, smart matching, dan bukti penyaluran.</span></li>
        <li><?= icon('check') ?><span>Donatur melihat kebutuhan secara anonim dan dampak donasinya.</span></li>
      </ul>
      <p class="auth-note">Akun lembaga baru dapat masuk setelah admin memverifikasi legalitasnya.</p>
    </aside>

    <section class="auth-card" aria-labelledby="login-title">
      <h1 id="login-title">Masuk ke akun</h1>
      <p>Gunakan email dan kata sandi yang terdaftar.</p>

      <?php if (isset($errors['form'])): ?>
        <div class="notice notice-danger" style="margin-bottom:16px"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div>
      <?php endif; ?>

      <form method="post" action="<?= url('login.php') ?>" novalidate>
        <?= csrf_field() ?>
        <div class="field" style="margin-bottom:16px">
          <label for="email">Email <span class="required">*</span></label>
          <input type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="email" required autofocus>
          <?= field_error($errors, 'email') ?>
        </div>
        <div class="field" style="margin-bottom:8px">
          <label for="password">Kata sandi <span class="required">*</span></label>
          <input type="password" id="password" name="password" autocomplete="current-password" required>
          <?= field_error($errors, 'password') ?>
        </div>
        <div class="auth-links">
          <span class="help">Lupa kata sandi? Hubungi admin sistem.</span>
          <button type="button" class="btn btn-ghost btn-sm" data-toggle-password="password" aria-label="Tampilkan kata sandi">Tampilkan</button>
        </div>
        <button class="btn btn-block" type="submit" style="margin-top:22px">Masuk</button>
      </form>

      <p class="auth-switch">Belum punya akun? <a href="<?= url('register.php') ?>">Daftar sebagai penerima atau donatur</a></p>
      <hr style="border:0;border-top:1px solid var(--line);margin:22px 0">
      <p class="small muted" style="margin-bottom:10px">Anda pengelola puskesmas atau food bank?</p>
      <div class="page-actions">
        <a class="btn btn-secondary btn-sm" href="<?= url('register-institution.php?type=puskesmas') ?>">Daftar Puskesmas</a>
        <a class="btn btn-secondary btn-sm" href="<?= url('register-institution.php?type=foodbank') ?>">Daftar Food Bank</a>
      </div>
    </section>
  </div>
</main>
<?php
public_footer();
