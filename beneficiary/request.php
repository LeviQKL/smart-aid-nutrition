<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('beneficiary');

$user = auth_user();
$beneficiary = beneficiary_for_user((int) $user['id']);

if (!$beneficiary) {
    flash('error', 'Profil penerima bantuan tidak ditemukan. Hubungi puskesmas atau admin.');
    redirect('beneficiary/dashboard.php');
}

$stmt = db()->prepare("SELECT * FROM aid_requests WHERE beneficiary_id = ? AND status IN ('pending','verified','scheduled') ORDER BY created_at DESC LIMIT 1");
$stmt->execute([$beneficiary['id']]);
$activeRequest = $stmt->fetch() ?: null;

$errors = [];

if (is_post()) {
    verify_csrf();
    if ($activeRequest) {
        flash('warning', 'Masih ada pengajuan yang sedang diproses. Tunggu hingga selesai sebelum mengajukan lagi.');
        redirect('beneficiary/request.php');
    }

    $reason = input('reason');
    $familySize = (int) input('family_size', (string) $beneficiary['family_size']);
    $income = input_float('income_monthly');

    if (mb_strlen($reason) < 20) {
        $errors['reason'] = 'Jelaskan kebutuhan minimal 20 karakter agar puskesmas dapat menilai.';
    }
    if (mb_strlen($reason) > 1000) {
        $errors['reason'] = 'Alasan terlalu panjang (maksimal 1000 karakter).';
    }
    if ($familySize < 1 || $familySize > 20) {
        $errors['family_size'] = 'Jumlah anggota keluarga antara 1 sampai 20.';
    }
    if ($income < 0) {
        $errors['income_monthly'] = 'Penghasilan tidak boleh negatif.';
    }

    $documentPath = null;
    if ($errors === [] && isset($_FILES['document_file']) && ($_FILES['document_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        try {
            $documentPath = upload_file('document_file', 'documents', ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
        } catch (RuntimeException $e) {
            $errors['document_file'] = $e->getMessage();
        }
    }

    if ($errors !== []) {
        form_fail($errors, ['reason' => $reason, 'family_size' => (string) $familySize, 'income_monthly' => (string) $income]);
        redirect('beneficiary/request.php');
    }

    try {
        db()->prepare("INSERT INTO aid_requests (beneficiary_id, submitted_by, puskesmas_id, status, reason, family_size, income_monthly, document_file, created_at)
            VALUES (?, ?, ?, 'pending', ?, ?, ?, ?, NOW())")
            ->execute([
                $beneficiary['id'],
                $user['id'],
                $beneficiary['puskesmas_id'],
                $reason,
                $familySize,
                $income,
                $documentPath,
            ]);
        $requestId = (int) db()->lastInsertId();
        log_activity('request.submit', 'aid_request', $requestId, 'Penerima mengajukan bantuan pangan');
        flash('success', 'Pengajuan bantuan terkirim. Puskesmas akan memverifikasi data Anda.');
        redirect('beneficiary/verification-status.php');
    } catch (Throwable $e) {
        if ($documentPath) {
            delete_upload($documentPath);
        }
        flash('error', 'Pengajuan gagal disimpan. Coba lagi.');
        redirect('beneficiary/request.php');
    }
}

$errors = form_errors();
app_head('Ajukan Bantuan', 'Permohonan bantuan pangan untuk keluarga Anda', 'request.php');
?>
<?php if ($activeRequest): ?>
  <div class="status-panel status-panel-warning" style="margin-bottom:20px">
    <span class="status-icon"><?= icon('clock') ?></span>
    <div>
      <h2>Masih ada pengajuan berjalan</h2>
      <p>Pengajuan tanggal <?= tanggal($activeRequest['created_at']) ?> berstatus <?= e(status_label((string) $activeRequest['status'])) ?>. Satu penerima hanya dapat memiliki satu pengajuan aktif agar data tidak ganda.</p>
      <div class="page-actions" style="margin-top:10px">
        <a class="btn btn-secondary btn-sm" href="<?= url('beneficiary/verification-status.php') ?>">Lihat status verifikasi</a>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-head">
        <div><h2>Formulir permohonan</h2><p>Data yang Anda isi akan diperiksa puskesmas sebelum kebutuhan pangan ditentukan.</p></div>
      </div>
      <div class="card-body">
        <?php if ($activeRequest): ?>
          <?php empty_state('Formulir dikunci sementara', 'Anda dapat mengajukan kembali setelah pengajuan aktif selesai, ditolak, atau dibatalkan.', '<a class="btn btn-secondary" href="' . url('beneficiary/dashboard.php') . '">Kembali ke dashboard</a>'); ?>
        <?php else: ?>
          <?php if (isset($errors['form'])): ?>
            <div class="notice notice-danger" style="margin-bottom:16px"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div>
          <?php endif; ?>
          <form method="post" action="<?= url('beneficiary/request.php') ?>" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>
            <div class="form-section" style="margin-top:0;padding-top:0;border-top:0">
              <h2>Kondisi keluarga saat ini</h2>
              <div class="form-grid">
                <div class="field">
                  <label for="family_size">Jumlah anggota keluarga <span class="required">*</span></label>
                  <input type="number" id="family_size" name="family_size" min="1" max="20" value="<?= e(old('family_size', (string) $beneficiary['family_size'])) ?>" required>
                  <?= field_error($errors, 'family_size') ?>
                </div>
                <div class="field">
                  <label for="income_monthly">Penghasilan per bulan (Rp) <span class="required">*</span></label>
                  <input type="text" id="income_monthly" name="income_monthly" inputmode="numeric" value="<?= e(old('income_monthly', (string) (int) $beneficiary['income_monthly'])) ?>" required>
                  <span class="help">Perkiraan total penghasilan keluarga.</span>
                  <?= field_error($errors, 'income_monthly') ?>
                </div>
                <div class="field field-full">
                  <label for="reason">Alasan membutuhkan bantuan <span class="required">*</span></label>
                  <textarea id="reason" name="reason" rows="5" maxlength="1000" required placeholder="Jelaskan kondisi keluarga, misalnya penghasilan harian tidak mencukupi kebutuhan pangan bergizi atau ada anggota keluarga dengan masalah gizi."><?= e(old('reason')) ?></textarea>
                  <span class="help">Minimal 20 karakter. Informasi ini hanya dibaca puskesmas dan food bank.</span>
                  <?= field_error($errors, 'reason') ?>
                </div>
              </div>
            </div>

            <div class="form-section">
              <h2>Dokumen pendukung (opsional)</h2>
              <div class="upload-field">
                <span class="cap-icon"><?= icon('upload') ?></span>
                <div style="flex:1">
                  <input type="file" id="document_file" name="document_file" accept=".jpg,.jpeg,.png,.webp,.pdf">
                  <span class="help" data-file-name>Belum ada berkas dipilih</span>
                  <span class="help">Kartu keluarga, surat keterangan penghasilan, atau dokumen lain. Maksimal 5 MB.</span>
                </div>
              </div>
              <?= field_error($errors, 'document_file') ?>
            </div>

            <div class="notice" style="margin-top:18px"><?= icon('shield') ?><span>Identitas dan dokumen Anda tidak ditampilkan kepada donatur. Donatur hanya melihat wilayah, jumlah anggota keluarga, dan jenis pangan yang dibutuhkan.</span></div>

            <div class="form-actions">
              <a class="btn btn-secondary" href="<?= url('beneficiary/dashboard.php') ?>">Batal</a>
              <button class="btn" type="submit">Kirim Pengajuan</button>
            </div>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-head"><h2>Data yang dipakai</h2></div>
      <div class="card-body">
        <div class="kv-list">
          <div class="kv-row"><span>Nama</span><strong><?= e($beneficiary['name']) ?></strong></div>
          <div class="kv-row"><span>NIK</span><strong><?= e(substr((string) $beneficiary['nik'], 0, 4)) ?>••••••<?= e(substr((string) $beneficiary['nik'], -4)) ?></strong></div>
          <div class="kv-row"><span>Kelurahan</span><strong><?= e($beneficiary['kelurahan']) ?></strong></div>
          <div class="kv-row"><span>Kecamatan</span><strong><?= e($beneficiary['kecamatan']) ?></strong></div>
          <div class="kv-row"><span>Status gizi</span><?= badge((string) $beneficiary['nutrition_status']) ?></div>
        </div>
        <p class="help" style="margin-top:14px">Perubahan alamat atau nomor HP dapat dilakukan di halaman profil. Perubahan NIK ditangani puskesmas.</p>
        <a class="btn btn-secondary btn-block" href="<?= url('beneficiary/profile.php') ?>">Buka profil</a>
      </div>
    </div>
    <div class="card">
      <div class="card-head"><h2>Setelah dikirim</h2></div>
      <div class="card-body">
        <ul class="list-clean">
          <li><?= icon('check') ?><span>Puskesmas memeriksa kelayakan dan kondisi gizi.</span></li>
          <li><?= icon('check') ?><span>Puskesmas menentukan jenis dan jumlah pangan.</span></li>
          <li><?= icon('check') ?><span>Food bank mencocokkan dengan stok dan menjadwalkan penyaluran.</span></li>
          <li><?= icon('check') ?><span>Anda mengonfirmasi saat bantuan diterima.</span></li>
        </ul>
      </div>
    </div>
  </div>
</div>
<?php
app_foot();
