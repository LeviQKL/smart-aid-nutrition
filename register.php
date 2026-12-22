<?php
declare(strict_types=1);

require __DIR__ . '/includes/init.php';
require_guest();

$role = input('role', 'beneficiary');
$role = in_array($role, ['beneficiary', 'donor'], true) ? $role : 'beneficiary';
$errors = form_errors();
$puskesmasList = active_puskesmas();
$kecamatanList = ['Kembangan', 'Kebon Jeruk', 'Palmerah', 'Grogol Petamburan', 'Tambora', 'Taman Sari', 'Cengkareng', 'Kalideres'];

if (is_post()) {
    verify_csrf();
    $role = input('role', 'beneficiary');
    $role = in_array($role, ['beneficiary', 'donor'], true) ? $role : 'beneficiary';

    $name = input('name');
    $email = strtolower(input('email'));
    $phone = preg_replace('/[^0-9+]/', '', input('phone')) ?? '';
    $address = input('address');
    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');

    $old = $_POST;
    $old['role'] = $role;

    if (mb_strlen($name) < 3) {
        $errors['name'] = 'Nama lengkap minimal 3 karakter.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Alamat email tidak valid.';
    }
    if ($address === '') {
        $errors['address'] = 'Alamat domisili wajib diisi.';
    }
    if (strlen($password) < 8) {
        $errors['password'] = 'Kata sandi minimal 8 karakter.';
    }
    if ($password !== $passwordConfirm) {
        $errors['password_confirm'] = 'Konfirmasi kata sandi belum sama.';
    }
    if (!isset($_POST['terms'])) {
        $errors['terms'] = 'Centang persetujuan agar pendaftaran dapat diproses.';
    }

    if ($errors === [] && db()->query('SELECT COUNT(*) FROM users WHERE email = ' . db()->quote($email))->fetchColumn() > 0) {
        $errors['email'] = 'Email ini sudah terdaftar. Gunakan email lain atau masuk.';
    }

    $beneficiary = null;
    if ($role === 'beneficiary' && $errors === []) {
        $nik = preg_replace('/\D/', '', input('nik')) ?? '';
        $birthDate = input('birth_date');
        $gender = input('gender');
        $familySize = (int) input('family_size', '1');
        $income = input_float('income_monthly');
        $kelurahan = input('kelurahan');
        $kecamatan = input('kecamatan');
        $puskesmasId = (int) input('puskesmas_id');

        if (strlen($nik) !== 16) {
            $errors['nik'] = 'NIK harus terdiri dari 16 angka.';
        }
        if ($birthDate === '' || !strtotime($birthDate) || strtotime($birthDate) > time()) {
            $errors['birth_date'] = 'Tanggal lahir tidak valid.';
        }
        if (!in_array($gender, ['L', 'P'], true)) {
            $errors['gender'] = 'Pilih jenis kelamin.';
        }
        if ($familySize < 1 || $familySize > 20) {
            $errors['family_size'] = 'Jumlah anggota keluarga antara 1 sampai 20.';
        }
        if ($income < 0) {
            $errors['income_monthly'] = 'Penghasilan tidak boleh negatif.';
        }
        if ($kelurahan === '') {
            $errors['kelurahan'] = 'Kelurahan wajib diisi.';
        }
        if (!in_array($kecamatan, $kecamatanList, true)) {
            $errors['kecamatan'] = 'Pilih kecamatan di Jakarta Barat.';
        }
        $puskesmasIds = array_map(static fn(array $row): int => (int) $row['id'], $puskesmasList);
        if (!in_array($puskesmasId, $puskesmasIds, true)) {
            $errors['puskesmas_id'] = 'Pilih puskesmas pendamping.';
        }
        if ($errors === [] && db()->query('SELECT COUNT(*) FROM beneficiaries WHERE nik = ' . db()->quote($nik))->fetchColumn() > 0) {
            $errors['nik'] = 'NIK ini sudah terdaftar sebagai penerima bantuan.';
        }

        if ($errors === []) {
            $beneficiary = compact('nik', 'birthDate', 'gender', 'familySize', 'income', 'kelurahan', 'kecamatan', 'puskesmasId');
        }
    }

    if ($errors !== []) {
        form_fail($errors, $old);
        redirect('register.php?role=' . $role);
    }

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('INSERT INTO users (role, name, email, password_hash, phone, address, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())');
        $stmt->execute([$role, $name, $email, password_hash($password, PASSWORD_DEFAULT), $phone, $address, 'active']);
        $userId = (int) $pdo->lastInsertId();

        if ($role === 'beneficiary' && $beneficiary !== null) {
            $pdo->prepare('INSERT INTO beneficiaries (user_id, puskesmas_id, nik, name, birth_date, gender, family_size, income_monthly, address, kelurahan, kecamatan, phone, nutrition_status, nutrition_note, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())')
                ->execute([
                    $userId,
                    $beneficiary['puskesmasId'],
                    $beneficiary['nik'],
                    $name,
                    $beneficiary['birthDate'],
                    $beneficiary['gender'],
                    $beneficiary['familySize'],
                    $beneficiary['income'],
                    $address,
                    $beneficiary['kelurahan'],
                    $beneficiary['kecamatan'],
                    $phone,
                    'unverified',
                    'Menunggu verifikasi puskesmas.',
                ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        $errors['form'] = 'Pendaftaran gagal disimpan. Coba lagi atau hubungi admin.';
        form_fail($errors, $old);
        redirect('register.php?role=' . $role);
    }

    flash('success', 'Akun berhasil dibuat. Masuk menggunakan email dan kata sandi Anda.');
    redirect('login.php');
}

page_head('Daftar Akun', 'auth-body');
public_header();
?>
<main class="container" id="main">
  <div class="auth-wrap auth-wrap--wide">
    <aside class="auth-aside">
      <div>
        <p class="eyebrow">Daftar akun</p>
        <h2>Mulai dari kebutuhan nyata, bukan sekadar donasi.</h2>
        <p>Penerima bantuan mengajukan kebutuhan pangan. Donatur membantu memenuhinya. Puskesmas dan food bank memastikan bantuan tepat sasaran dan layak dikonsumsi.</p>
      </div>
      <ul class="auth-points">
        <li><?= icon('check') ?><span>Penerima: ajukan bantuan, pantau verifikasi, dan konfirmasi penerimaan.</span></li>
        <li><?= icon('check') ?><span>Donatur: lihat kebutuhan anonim, donasi makanan atau dana, dan ikuti bukti penyaluran.</span></li>
        <li><?= icon('check') ?><span>Data pribadi penerima tidak ditampilkan kepada donatur.</span></li>
      </ul>
      <p class="auth-note">Puskesmas dan food bank mendaftar melalui formulir lembaga dan menunggu verifikasi admin.</p>
    </aside>

    <section class="auth-card" aria-labelledby="register-title">
      <h1 id="register-title">Buat akun baru</h1>
      <p>Pilih peran, lengkapi data, lalu masuk. Pendaftaran gratis.</p>

      <?php if (isset($errors['form'])): ?>
        <div class="notice notice-danger" style="margin-bottom:16px"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div>
      <?php endif; ?>

      <form method="post" action="<?= url('register.php') ?>" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>

        <div class="form-section">
          <h2>Peran akun</h2>
          <div class="radio-cards">
            <label class="radio-card">
              <input type="radio" name="role" value="beneficiary" data-role-choice <?= old('role', $role) === 'beneficiary' ? 'checked' : '' ?>>
              <span>Penerima Bantuan<small>Masyarakat yang mengajukan bantuan pangan</small></span>
            </label>
            <label class="radio-card">
              <input type="radio" name="role" value="donor" data-role-choice <?= old('role', $role) === 'donor' ? 'checked' : '' ?>>
              <span>Donatur<small>Perorangan atau komunitas yang berdonasi</small></span>
            </label>
          </div>
          <p class="help" style="margin-top:8px">Pilihan ini menentukan data yang perlu Anda lengkapi.</p>
        </div>

        <div class="form-section">
          <h2>Data akun</h2>
          <div class="form-grid">
            <div class="field field-full">
              <label for="name">Nama lengkap <span class="required">*</span></label>
              <input type="text" id="name" name="name" value="<?= e(old('name')) ?>" autocomplete="name" required>
              <?= field_error($errors, 'name') ?>
            </div>
            <div class="field">
              <label for="email">Email <span class="required">*</span></label>
              <input type="email" id="email" name="email" value="<?= e(old('email')) ?>" autocomplete="email" required>
              <?= field_error($errors, 'email') ?>
            </div>
            <div class="field">
              <label for="phone">Nomor HP</label>
              <input type="tel" id="phone" name="phone" value="<?= e(old('phone')) ?>" autocomplete="tel" inputmode="tel" placeholder="08xxxxxxxxxx">
              <?= field_error($errors, 'phone') ?>
            </div>
            <div class="field field-full">
              <label for="address">Alamat domisili <span class="required">*</span></label>
              <input type="text" id="address" name="address" value="<?= e(old('address')) ?>" autocomplete="street-address" required>
              <?= field_error($errors, 'address') ?>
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

        <div class="form-section" data-role-fields="beneficiary">
          <h2>Data penerima bantuan</h2>
          <p class="help" style="margin-bottom:16px">Data ini dipakai puskesmas untuk memverifikasi kelayakan. Tidak ditampilkan kepada donatur.</p>
          <div class="form-grid">
            <div class="field">
              <label for="nik">NIK (16 angka)</label>
              <input type="text" id="nik" name="nik" value="<?= e(old('nik')) ?>" inputmode="numeric" maxlength="16" autocomplete="off">
              <?= field_error($errors, 'nik') ?>
            </div>
            <div class="field">
              <label for="birth_date">Tanggal lahir</label>
              <input type="date" id="birth_date" name="birth_date" value="<?= e(old('birth_date')) ?>" max="<?= date('Y-m-d') ?>">
              <?= field_error($errors, 'birth_date') ?>
            </div>
            <div class="field">
              <label for="gender">Jenis kelamin</label>
              <select id="gender" name="gender">
                <option value="">Pilih</option>
                <option value="L" <?= old('gender') === 'L' ? 'selected' : '' ?>>Laki-laki</option>
                <option value="P" <?= old('gender') === 'P' ? 'selected' : '' ?>>Perempuan</option>
              </select>
              <?= field_error($errors, 'gender') ?>
            </div>
            <div class="field">
              <label for="family_size">Jumlah anggota keluarga</label>
              <input type="number" id="family_size" name="family_size" min="1" max="20" value="<?= e(old('family_size', '1')) ?>">
              <?= field_error($errors, 'family_size') ?>
            </div>
            <div class="field">
              <label for="income_monthly">Penghasilan per bulan (Rp)</label>
              <input type="text" id="income_monthly" name="income_monthly" inputmode="numeric" value="<?= e(old('income_monthly')) ?>" placeholder="Contoh: 1800000">
              <?= field_error($errors, 'income_monthly') ?>
            </div>
            <div class="field">
              <label for="puskesmas_id">Puskesmas pendamping</label>
              <select id="puskesmas_id" name="puskesmas_id">
                <option value="">Pilih puskesmas</option>
                <?php foreach ($puskesmasList as $puskesmas): ?>
                  <option value="<?= (int) $puskesmas['id'] ?>" <?= (string) old('puskesmas_id') === (string) $puskesmas['id'] ? 'selected' : '' ?>><?= e($puskesmas['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <?php if ($puskesmasList === []): ?><span class="help">Belum ada puskesmas aktif. Hubungi admin.</span><?php endif; ?>
              <?= field_error($errors, 'puskesmas_id') ?>
            </div>
            <div class="field">
              <label for="kelurahan">Kelurahan</label>
              <input type="text" id="kelurahan" name="kelurahan" value="<?= e(old('kelurahan')) ?>" autocomplete="address-level3">
              <?= field_error($errors, 'kelurahan') ?>
            </div>
            <div class="field">
              <label for="kecamatan">Kecamatan</label>
              <select id="kecamatan" name="kecamatan">
                <option value="">Pilih kecamatan</option>
                <?php foreach ($kecamatanList as $kecamatan): ?>
                  <option value="<?= e($kecamatan) ?>" <?= old('kecamatan') === $kecamatan ? 'selected' : '' ?>><?= e($kecamatan) ?></option>
                <?php endforeach; ?>
              </select>
              <?= field_error($errors, 'kecamatan') ?>
            </div>
          </div>
        </div>

        <div class="form-section">
          <label class="checkbox">
            <input type="checkbox" name="terms" value="1" <?= isset($_POST['terms']) ? 'checked' : '' ?>>
            <span>Saya menyetujui data digunakan untuk verifikasi bantuan pangan dan memahami bahwa identitas penerima tidak ditampilkan kepada donatur.</span>
          </label>
          <?= field_error($errors, 'terms') ?>
        </div>

        <div class="form-actions">
          <a class="btn btn-secondary" href="<?= url('login.php') ?>">Sudah punya akun</a>
          <button class="btn" type="submit">Daftar Sekarang</button>
        </div>
      </form>
    </section>
  </div>
</main>
<?php
clear_old();
public_footer();
