<?php
declare(strict_types=1);

require __DIR__ . '/includes/init.php';
require_guest();

$type = input('type', 'puskesmas');
$type = in_array($type, ['puskesmas', 'foodbank'], true) ? $type : 'puskesmas';
$errors = form_errors();

if (is_post()) {
    verify_csrf();
    $type = input('type', 'puskesmas');
    $type = in_array($type, ['puskesmas', 'foodbank'], true) ? $type : 'puskesmas';

    $institutionName = input('institution_name');
    $address = input('address');
    $phone = input('phone');
    $licenseNo = input('license_no');
    $picName = input('pic_name');
    $email = strtolower(input('email'));
    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');
    $old = $_POST;
    $old['type'] = $type;

    if (mb_strlen($institutionName) < 3) {
        $errors['institution_name'] = 'Nama lembaga minimal 3 karakter.';
    }
    if ($address === '') {
        $errors['address'] = 'Alamat lembaga wajib diisi.';
    }
    if (preg_replace('/\D/', '', $phone) === '') {
        $errors['phone'] = 'Nomor telepon lembaga wajib diisi.';
    }
    if (mb_strlen($licenseNo) < 5) {
        $errors['license_no'] = 'Nomor izin atau surat keterangan wajib diisi.';
    }
    if (mb_strlen($picName) < 3) {
        $errors['pic_name'] = 'Nama penanggung jawab minimal 3 karakter.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Alamat email tidak valid.';
    }
    if (strlen($password) < 8) {
        $errors['password'] = 'Kata sandi minimal 8 karakter.';
    }
    if ($password !== $passwordConfirm) {
        $errors['password_confirm'] = 'Konfirmasi kata sandi belum sama.';
    }
    if (!isset($_POST['terms'])) {
        $errors['terms'] = 'Centang pernyataan kebenaran data.';
    }
    if ($errors === [] && db()->query('SELECT COUNT(*) FROM users WHERE email = ' . db()->quote($email))->fetchColumn() > 0) {
        $errors['email'] = 'Email ini sudah terdaftar.';
    }

    if ($errors === [] && isset($_FILES['license_file']) && ($_FILES['license_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        try {
            $old['license_file_path'] = upload_file('license_file', 'licenses', ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
        } catch (RuntimeException $e) {
            $errors['license_file'] = $e->getMessage();
        }
    }

    if ($errors !== []) {
        form_fail($errors, $old);
        redirect('register-institution.php?type=' . $type);
    }

    $pdo = db();
    $licensePath = $old['license_file_path'] ?? null;
    try {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO institutions (type, name, address, phone, license_no, license_file, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())')
            ->execute([$type, $institutionName, $address, $phone, $licenseNo, $licensePath, 'pending']);
        $institutionId = (int) $pdo->lastInsertId();

        $pdo->prepare('INSERT INTO users (role, name, email, password_hash, phone, address, institution_id, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())')
            ->execute([$type, $picName, $email, password_hash($password, PASSWORD_DEFAULT), $phone, $address, $institutionId, 'pending']);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        if ($licensePath) {
            delete_upload($licensePath);
        }
        $errors['form'] = 'Pendaftaran lembaga gagal disimpan. Coba lagi atau hubungi admin.';
        form_fail($errors, $old);
        redirect('register-institution.php?type=' . $type);
    }

    flash('success', 'Pendaftaran lembaga terkirim. Admin akan memverifikasi data sebelum akun dapat digunakan.');
    redirect('login.php');
}

$typeLabel = $type === 'puskesmas' ? 'Puskesmas' : 'Food Bank';
page_head('Daftar ' . $typeLabel, 'auth-body');
public_header();
?>
<main class="container" id="main">
  <div class="auth-wrap auth-wrap--wide">
    <aside class="auth-aside">
      <div>
        <p class="eyebrow">Akun lembaga</p>
        <h2>Bergabung sebagai <?= e($typeLabel) ?> di jaringan Smart Aid Nutrition.</h2>
        <p>Lembaga diverifikasi admin sebelum dapat mengakses data penerima, stok, dan penyaluran. Verifikasi menjaga agar data bantuan tetap sah dan akuntabel.</p>
      </div>
      <ul class="auth-points">
        <?php if ($type === 'puskesmas'): ?>
          <li><?= icon('check') ?><span>Kelola data penerima dan verifikasi kelayakan bantuan.</span></li>
          <li><?= icon('check') ?><span>Tentukan kebutuhan pangan dan prioritas berdasarkan kondisi gizi.</span></li>
          <li><?= icon('check') ?><span>Pantau penyaluran bantuan untuk warga yang Anda dampingi.</span></li>
        <?php else: ?>
          <li><?= icon('check') ?><span>Terima donasi makanan dan dana dari masyarakat.</span></li>
          <li><?= icon('check') ?><span>Kelola stok, kedaluwarsa, dan smart matching kebutuhan.</span></li>
          <li><?= icon('check') ?><span>Atur jadwal penyaluran dan unggah bukti distribusi.</span></li>
        <?php endif; ?>
        <li><?= icon('check') ?><span>Data lembaga dan surat izin hanya dilihat admin.</span></li>
      </ul>
      <p class="auth-note">Siapkan nomor izin operasional, alamat, dan kontak penanggung jawab. Berkas izin dapat diunggah dalam format JPG, PNG, WEBP, atau PDF.</p>
    </aside>

    <section class="auth-card" aria-labelledby="institution-title">
      <p class="eyebrow">Pendaftaran lembaga</p>
      <h1 id="institution-title">Daftar <?= e($typeLabel) ?></h1>
      <p>Isi data lembaga. Akun berstatus menunggu sampai admin menyetujui.</p>

      <div class="radio-cards" style="margin-bottom:24px">
        <label class="radio-card">
          <a href="<?= url('register-institution.php?type=puskesmas') ?>" class="radio-card-link<?= $type === 'puskesmas' ? ' is-selected' : '' ?>"<?= $type === 'puskesmas' ? ' aria-current="true"' : '' ?>>
            <strong>Puskesmas</strong>
            <small style="display:block;color:var(--muted);font-weight:500">Verifikasi penerima & kebutuhan gizi</small>
          </a>
        </label>
        <label class="radio-card">
          <a href="<?= url('register-institution.php?type=foodbank') ?>" class="radio-card-link<?= $type === 'foodbank' ? ' is-selected' : '' ?>"<?= $type === 'foodbank' ? ' aria-current="true"' : '' ?>>
            <strong>Food Bank</strong>
            <small style="display:block;color:var(--muted);font-weight:500">Stok, matching & penyaluran</small>
          </a>
        </label>
      </div>

      <?php if (isset($errors['form'])): ?>
        <div class="notice notice-danger" style="margin-bottom:16px"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div>
      <?php endif; ?>

      <form method="post" action="<?= url('register-institution.php') ?>" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="type" value="<?= e($type) ?>">

        <div class="form-section">
          <h2>Data lembaga</h2>
          <div class="form-grid">
            <div class="field field-full">
              <label for="institution_name">Nama lembaga <span class="required">*</span></label>
              <input type="text" id="institution_name" name="institution_name" value="<?= e(old('institution_name')) ?>" required>
              <?= field_error($errors, 'institution_name') ?>
            </div>
            <div class="field field-full">
              <label for="address">Alamat <span class="required">*</span></label>
              <input type="text" id="address" name="address" value="<?= e(old('address')) ?>" required>
              <?= field_error($errors, 'address') ?>
            </div>
            <div class="field">
              <label for="phone">Telepon <span class="required">*</span></label>
              <input type="tel" id="phone" name="phone" value="<?= e(old('phone')) ?>" required>
              <?= field_error($errors, 'phone') ?>
            </div>
            <div class="field">
              <label for="license_no">Nomor izin / surat keterangan <span class="required">*</span></label>
              <input type="text" id="license_no" name="license_no" value="<?= e(old('license_no')) ?>" required>
              <?= field_error($errors, 'license_no') ?>
            </div>
            <div class="field field-full">
              <label for="license_file">Unggah berkas izin (opsional)</label>
              <div class="upload-field">
                <span class="cap-icon"><?= icon('upload') ?></span>
                <div style="flex:1">
                  <input type="file" id="license_file" name="license_file" accept=".jpg,.jpeg,.png,.webp,.pdf">
                  <span class="help" data-file-name>Belum ada berkas dipilih</span>
                  <span class="help">Maksimal 5 MB. JPG, PNG, WEBP, atau PDF.</span>
                </div>
              </div>
              <?= field_error($errors, 'license_file') ?>
            </div>
          </div>
        </div>

        <div class="form-section">
          <h2>Akun penanggung jawab</h2>
          <div class="form-grid">
            <div class="field">
              <label for="pic_name">Nama penanggung jawab <span class="required">*</span></label>
              <input type="text" id="pic_name" name="pic_name" value="<?= e(old('pic_name')) ?>" autocomplete="name" required>
              <?= field_error($errors, 'pic_name') ?>
            </div>
            <div class="field">
              <label for="email">Email <span class="required">*</span></label>
              <input type="email" id="email" name="email" value="<?= e(old('email')) ?>" autocomplete="email" required>
              <?= field_error($errors, 'email') ?>
            </div>
            <div class="field">
              <label for="password">Kata sandi <span class="required">*</span></label>
              <input type="password" id="password" name="password" autocomplete="new-password" minlength="8" required>
              <span class="help">Minimal 8 karakter.</span>
              <?= field_error($errors, 'password') ?>
            </div>
            <div class="field">
              <label for="password_confirm">Ulangi kata sandi <span class="required">*</span></label>
              <input type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" minlength="8" required>
              <?= field_error($errors, 'password_confirm') ?>
            </div>
          </div>
        </div>

        <div class="form-section">
          <label class="checkbox">
            <input type="checkbox" name="terms" value="1" <?= isset($_POST['terms']) ? 'checked' : '' ?>>
            <span>Saya menyatakan data lembaga yang diisi benar dan berwenang mewakili lembaga ini untuk mengelola data bantuan pangan.</span>
          </label>
          <?= field_error($errors, 'terms') ?>
        </div>

        <div class="form-actions">
          <a class="btn btn-secondary" href="<?= url('login.php') ?>">Sudah punya akun</a>
          <button class="btn" type="submit">Kirim Pendaftaran</button>
        </div>
      </form>
    </section>
  </div>
</main>
<?php
clear_old();
public_footer();
