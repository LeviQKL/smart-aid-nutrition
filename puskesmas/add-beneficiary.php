<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('puskesmas');

$user = auth_user();
$institutionId = (int) ($user['institution_id'] ?? 0);
$kecamatanList = ['Kembangan', 'Kebon Jeruk', 'Palmerah', 'Grogol Petamburan', 'Tambora', 'Taman Sari', 'Cengkareng', 'Kalideres'];
$validNutrition = ['normal', 'at_risk', 'stunting', 'severe'];
$errors = form_errors();

if (is_post()) {
    verify_csrf();
    $name = input('name');
    $nik = preg_replace('/\D/', '', input('nik')) ?? '';
    $birthDate = input('birth_date');
    $gender = input('gender');
    $familySize = (int) input('family_size', '1');
    $income = input_float('income_monthly');
    $phone = preg_replace('/[^0-9+]/', '', input('phone')) ?? '';
    $address = input('address');
    $kelurahan = input('kelurahan');
    $kecamatan = input('kecamatan');
    $nutrition = input('nutrition_status');
    $nutritionNote = input('nutrition_note');
    $createRequest = isset($_POST['create_request']);
    $reason = input('reason');

    $old = $_POST;

    if (mb_strlen($name) < 3) {
        $errors['name'] = 'Nama minimal 3 karakter.';
    }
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
    if ($address === '') {
        $errors['address'] = 'Alamat wajib diisi.';
    }
    if ($kelurahan === '') {
        $errors['kelurahan'] = 'Kelurahan wajib diisi.';
    }
    if (!in_array($kecamatan, $kecamatanList, true)) {
        $errors['kecamatan'] = 'Pilih kecamatan di Jakarta Barat.';
    }
    if (!in_array($nutrition, $validNutrition, true)) {
        $errors['nutrition_status'] = 'Pilih status gizi penerima.';
    }
    if (mb_strlen($nutritionNote) > 255) {
        $errors['nutrition_note'] = 'Catatan gizi maksimal 255 karakter.';
    }
    if ($errors === [] && db()->query('SELECT COUNT(*) FROM beneficiaries WHERE nik = ' . db()->quote($nik))->fetchColumn() > 0) {
        $errors['nik'] = 'NIK ini sudah terdaftar. Buka data penerima yang ada.';
    }
    if ($createRequest && mb_strlen($reason) < 20) {
        $errors['reason'] = 'Alasan pengajuan minimal 20 karakter.';
    } elseif ($createRequest && mb_strlen($reason) > 1000) {
        $errors['reason'] = 'Alasan pengajuan maksimal 1000 karakter.';
    }

    if ($errors !== []) {
        form_fail($errors, $old);
        redirect('puskesmas/add-beneficiary.php');
    }

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO beneficiaries (user_id, puskesmas_id, nik, name, birth_date, gender, family_size, income_monthly,
                address, kelurahan, kecamatan, phone, nutrition_status, nutrition_note, verified_by, verified_at, created_at)
            VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())")
            ->execute([
                $institutionId,
                $nik,
                $name,
                $birthDate,
                $gender,
                $familySize,
                $income,
                $address,
                $kelurahan,
                $kecamatan,
                $phone,
                $nutrition,
                $nutritionNote,
                $user['id'],
            ]);
        $beneficiaryId = (int) $pdo->lastInsertId();

        $requestId = 0;
        if ($createRequest) {
            $pdo->prepare("INSERT INTO aid_requests (beneficiary_id, submitted_by, puskesmas_id, status, reason, family_size, income_monthly, created_at)
                VALUES (?, ?, ?, 'pending', ?, ?, ?, NOW())")
                ->execute([$beneficiaryId, $user['id'], $institutionId, $reason, $familySize, $income]);
            $requestId = (int) $pdo->lastInsertId();
        }

        $pdo->commit();
        log_activity('beneficiary.create', 'beneficiary', $beneficiaryId, 'Puskesmas menambahkan penerima tanpa akun website');
        if ($requestId > 0) {
            flash('success', 'Penerima dan pengajuan bantuan berhasil dibuat. Lanjutkan verifikasi kebutuhan pangan.');
            redirect('puskesmas/verify.php?id=' . $requestId);
        }
        flash('success', 'Data penerima berhasil ditambahkan.');
        redirect('puskesmas/beneficiary-detail.php?id=' . $beneficiaryId);
    } catch (Throwable $e) {
        $pdo->rollBack();
        $errors['form'] = 'Data penerima gagal disimpan. Periksa kembali data yang diisi.';
        form_fail($errors, $old);
        redirect('puskesmas/add-beneficiary.php');
    }
}

app_head('Tambah Penerima', 'Daftarkan warga tanpa akses website ke program bantuan', 'add-beneficiary.php', '<a class="btn btn-sm btn-secondary" href="' . url('puskesmas/beneficiaries.php') . '">Kembali</a>');
?>
<?php if (isset($errors['form'])): ?>
  <div class="notice notice-danger" style="margin-bottom:16px"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-head">
        <div><h2>Formulir penerima bantuan</h2><p>Data disimpan atas nama puskesmas <?= e($user['institution_name'] ?: '') ?>.</p></div>
      </div>
      <div class="card-body">
        <form method="post" action="<?= url('puskesmas/add-beneficiary.php') ?>" novalidate>
          <?= csrf_field() ?>
          <div class="form-section" style="margin-top:0;padding-top:0;border-top:0">
            <h2>Identitas warga</h2>
            <div class="form-grid">
              <div class="field field-full">
                <label for="name">Nama lengkap <span class="required">*</span></label>
                <input type="text" id="name" name="name" value="<?= e(old('name')) ?>" required autocomplete="name">
                <?= field_error($errors, 'name') ?>
              </div>
              <div class="field">
                <label for="nik">NIK (16 angka) <span class="required">*</span></label>
                <input type="text" id="nik" name="nik" value="<?= e(old('nik')) ?>" inputmode="numeric" maxlength="16" required autocomplete="off">
                <?= field_error($errors, 'nik') ?>
              </div>
              <div class="field">
                <label for="birth_date">Tanggal lahir <span class="required">*</span></label>
                <input type="date" id="birth_date" name="birth_date" value="<?= e(old('birth_date')) ?>" max="<?= date('Y-m-d') ?>" required>
                <?= field_error($errors, 'birth_date') ?>
              </div>
              <div class="field">
                <label for="gender">Jenis kelamin <span class="required">*</span></label>
                <select id="gender" name="gender" required>
                  <option value="">Pilih</option>
                  <option value="L" <?= old('gender') === 'L' ? 'selected' : '' ?>>Laki-laki</option>
                  <option value="P" <?= old('gender') === 'P' ? 'selected' : '' ?>>Perempuan</option>
                </select>
                <?= field_error($errors, 'gender') ?>
              </div>
              <div class="field">
                <label for="phone">Nomor HP</label>
                <input type="tel" id="phone" name="phone" value="<?= e(old('phone')) ?>" inputmode="tel" placeholder="08xxxxxxxxxx">
                <?= field_error($errors, 'phone') ?>
              </div>
            </div>
          </div>

          <div class="form-section">
            <h2>Kondisi keluarga</h2>
            <div class="form-grid">
              <div class="field">
                <label for="family_size">Jumlah anggota keluarga <span class="required">*</span></label>
                <input type="number" id="family_size" name="family_size" min="1" max="20" value="<?= e(old('family_size', '1')) ?>" required>
                <?= field_error($errors, 'family_size') ?>
              </div>
              <div class="field">
                <label for="income_monthly">Penghasilan per bulan (Rp) <span class="required">*</span></label>
                <input type="text" id="income_monthly" name="income_monthly" inputmode="numeric" value="<?= e(old('income_monthly')) ?>" placeholder="Contoh: 1500000" required>
                <?= field_error($errors, 'income_monthly') ?>
              </div>
              <div class="field field-full">
                <label for="address">Alamat lengkap <span class="required">*</span></label>
                <input type="text" id="address" name="address" value="<?= e(old('address')) ?>" required autocomplete="street-address">
                <?= field_error($errors, 'address') ?>
              </div>
              <div class="field">
                <label for="kelurahan">Kelurahan <span class="required">*</span></label>
                <input type="text" id="kelurahan" name="kelurahan" value="<?= e(old('kelurahan')) ?>" required>
                <?= field_error($errors, 'kelurahan') ?>
              </div>
              <div class="field">
                <label for="kecamatan">Kecamatan <span class="required">*</span></label>
                <select id="kecamatan" name="kecamatan" required>
                  <option value="">Pilih kecamatan</option>
                  <?php foreach ($kecamatanList as $item): ?>
                    <option value="<?= e($item) ?>" <?= old('kecamatan') === $item ? 'selected' : '' ?>><?= e($item) ?></option>
                  <?php endforeach; ?>
                </select>
                <?= field_error($errors, 'kecamatan') ?>
              </div>
            </div>
          </div>

          <div class="form-section">
            <h2>Penilaian gizi</h2>
            <p class="help" style="margin:-8px 0 16px">Isi berdasarkan pemeriksaan atau catatan puskesmas. Status ini menentukan prioritas bantuan.</p>
            <div class="form-grid">
              <div class="field">
                <label for="nutrition_status">Status gizi <span class="required">*</span></label>
                <select id="nutrition_status" name="nutrition_status" required>
                  <option value="">Pilih status</option>
                  <?php foreach ($validNutrition as $item): ?>
                    <option value="<?= e($item) ?>" <?= old('nutrition_status') === $item ? 'selected' : '' ?>><?= e(status_label($item)) ?></option>
                  <?php endforeach; ?>
                </select>
                <?= field_error($errors, 'nutrition_status') ?>
              </div>
              <div class="field">
                <label for="nutrition_note">Catatan gizi</label>
                <input type="text" id="nutrition_note" name="nutrition_note" value="<?= e(old('nutrition_note')) ?>" maxlength="255" placeholder="Contoh: balita perlu protein tambahan">
                <?= field_error($errors, 'nutrition_note') ?>
              </div>
            </div>
          </div>

          <div class="form-section">
            <h2>Pengajuan bantuan</h2>
            <label class="checkbox" style="margin-bottom:16px">
              <input type="checkbox" name="create_request" value="1" id="create_request" <?= isset($_POST['create_request']) ? 'checked' : '' ?>>
              <span>Buat pengajuan bantuan sekaligus untuk warga ini.</span>
            </label>
            <div id="request-fields">
              <div class="field">
                <label for="reason">Alasan kebutuhan bantuan</label>
                <textarea id="reason" name="reason" rows="4" maxlength="1000" placeholder="Jelaskan kondisi keluarga dan kebutuhan pangan."><?= e(old('reason')) ?></textarea>
                <span class="help">Wajib diisi bila pengajuan dibuat. Minimal 20 karakter.</span>
                <?= field_error($errors, 'reason') ?>
              </div>
            </div>
            <div class="notice" style="margin-top:16px"><?= icon('shield') ?><span>Penerima tanpa akun tetap dapat didata. Bila warga kemudian mendaftar, hubungkan akunnya melalui admin agar dapat memantau status bantuan.</span></div>
          </div>

          <div class="form-actions">
            <a class="btn btn-secondary" href="<?= url('puskesmas/beneficiaries.php') ?>">Batal</a>
            <button class="btn" type="submit">Simpan Penerima</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <aside>
    <div class="card">
      <div class="card-head"><h2>Alur setelah disimpan</h2></div>
      <div class="card-body">
        <ul class="list-clean">
          <li><?= icon('check') ?><span>Identitas dan kondisi gizi tercatat atas nama puskesmas.</span></li>
          <li><?= icon('check') ?><span>Bila pengajuan dibuat, statusnya menunggu verifikasi.</span></li>
          <li><?= icon('check') ?><span>Anda menentukan prioritas dan rincian pangan.</span></li>
          <li><?= icon('check') ?><span>Food bank mencocokkan kebutuhan dengan stok.</span></li>
        </ul>
      </div>
    </div>
    <div class="card">
      <div class="card-head"><h2>Data yang perlu disiapkan</h2></div>
      <div class="card-body">
        <p class="small muted" style="margin:0">NIK, tanggal lahir, alamat, jumlah anggota keluarga, perkiraan penghasilan, dan hasil penilaian gizi. Pastikan data sesuai dokumen agar bantuan tidak salah sasaran.</p>
      </div>
    </div>
  </aside>
</div>
<?php
clear_old();
app_foot();
