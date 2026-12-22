<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('puskesmas');

$user = auth_user();
$institutionId = (int) ($user['institution_id'] ?? 0);
$beneficiaryId = input_int('id');
$kecamatanList = ['Kembangan', 'Kebon Jeruk', 'Palmerah', 'Grogol Petamburan', 'Tambora', 'Taman Sari', 'Cengkareng', 'Kalideres'];
$validNutrition = ['normal', 'at_risk', 'stunting', 'severe'];

$stmt = db()->prepare('SELECT b.*, u.email FROM beneficiaries b LEFT JOIN users u ON u.id = b.user_id
    WHERE b.id = ? AND b.puskesmas_id = ? LIMIT 1');
$stmt->execute([$beneficiaryId, $institutionId]);
$beneficiary = $stmt->fetch();

if (!$beneficiary) {
    flash('error', 'Data penerima tidak ditemukan pada puskesmas ini.');
    redirect('puskesmas/beneficiaries.php');
}

$activeStmt = db()->prepare("SELECT COUNT(*) FROM aid_requests WHERE beneficiary_id = ? AND status IN ('pending','verified','scheduled')");
$activeStmt->execute([$beneficiaryId]);
$hasActiveRequest = (int) $activeStmt->fetchColumn() > 0;

if (is_post()) {
    verify_csrf();
    $action = input('action', 'nutrition');

    if ($action === 'create_request') {
        if ($hasActiveRequest) {
            flash('warning', 'Penerima ini masih memiliki pengajuan aktif. Selesaikan pengajuan tersebut lebih dulu.');
            redirect('puskesmas/beneficiary-detail.php?id=' . $beneficiaryId);
        }

        $reason = input('reason');
        $familySize = (int) input('request_family_size', (string) $beneficiary['family_size']);
        $income = input_float('request_income');

        if (mb_strlen($reason) < 20) {
            flash('error', 'Alasan pengajuan minimal 20 karakter.');
        } elseif ($familySize < 1 || $familySize > 20) {
            flash('error', 'Jumlah anggota keluarga harus antara 1 sampai 20.');
        } elseif ($income < 0) {
            flash('error', 'Penghasilan tidak boleh negatif.');
        } else {
            db()->prepare("INSERT INTO aid_requests (beneficiary_id, submitted_by, puskesmas_id, status, reason, family_size, income_monthly, created_at)
                VALUES (?, ?, ?, 'pending', ?, ?, ?, NOW())")
                ->execute([$beneficiaryId, $user['id'], $institutionId, $reason, $familySize, $income]);
            $requestId = (int) db()->lastInsertId();
            log_activity('request.create', 'aid_request', $requestId, 'Puskesmas membuat pengajuan untuk penerima tanpa akun');
            flash('success', 'Pengajuan bantuan dibuat. Periksa dan tentukan kebutuhan pangan pada halaman verifikasi.');
            redirect('puskesmas/verify.php?id=' . $requestId);
        }
        redirect('puskesmas/beneficiary-detail.php?id=' . $beneficiaryId);
    }

    $nutrition = input('nutrition_status');
    $nutritionNote = input('nutrition_note');
    $familySize = (int) input('family_size', (string) $beneficiary['family_size']);
    $income = input_float('income_monthly');
    $phone = preg_replace('/[^0-9+]/', '', input('phone')) ?? '';
    $address = input('address');
    $kelurahan = input('kelurahan');
    $kecamatan = input('kecamatan');

    if (!in_array($nutrition, $validNutrition, true)) {
        flash('error', 'Pilih status gizi yang valid.');
    } elseif (mb_strlen($nutritionNote) > 255) {
        flash('error', 'Catatan gizi maksimal 255 karakter.');
    } elseif ($familySize < 1 || $familySize > 20) {
        flash('error', 'Jumlah anggota keluarga harus antara 1 sampai 20.');
    } elseif ($income < 0) {
        flash('error', 'Penghasilan tidak boleh negatif.');
    } elseif ($address === '' || $kelurahan === '') {
        flash('error', 'Alamat dan kelurahan wajib diisi.');
    } elseif (!in_array($kecamatan, $kecamatanList, true)) {
        flash('error', 'Pilih kecamatan di Jakarta Barat.');
    } else {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE beneficiaries SET nutrition_status = ?, nutrition_note = ?, family_size = ?, income_monthly = ?,
                    phone = ?, address = ?, kelurahan = ?, kecamatan = ?, verified_by = ?, verified_at = COALESCE(verified_at, NOW()), updated_at = NOW()
                WHERE id = ? AND puskesmas_id = ?")
                ->execute([$nutrition, $nutritionNote, $familySize, $income, $phone, $address, $kelurahan, $kecamatan, $user['id'], $beneficiaryId, $institutionId]);
            if ($beneficiary['user_id']) {
                $pdo->prepare('UPDATE users SET phone = ?, address = ?, updated_at = NOW() WHERE id = ?')
                    ->execute([$phone, $address, $beneficiary['user_id']]);
            }
            $pdo->commit();
            log_activity('beneficiary.update', 'beneficiary', $beneficiaryId, 'Data gizi dan keluarga diperbarui puskesmas');
            flash('success', 'Data penerima dan status gizi berhasil diperbarui.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Data penerima gagal diperbarui. Coba lagi.');
        }
        redirect('puskesmas/beneficiary-detail.php?id=' . $beneficiaryId);
    }
}

$requestStmt = db()->prepare("SELECT r.*,
        (SELECT n.id FROM food_needs n WHERE n.aid_request_id = r.id LIMIT 1) AS need_id,
        (SELECT n.status FROM food_needs n WHERE n.aid_request_id = r.id LIMIT 1) AS need_status,
        (SELECT d.id FROM distributions d WHERE d.aid_request_id = r.id ORDER BY d.id DESC LIMIT 1) AS distribution_id,
        (SELECT d.status FROM distributions d WHERE d.aid_request_id = r.id ORDER BY d.id DESC LIMIT 1) AS distribution_status,
        (SELECT d.scheduled_date FROM distributions d WHERE d.aid_request_id = r.id ORDER BY d.id DESC LIMIT 1) AS scheduled_date
    FROM aid_requests r
    WHERE r.beneficiary_id = ?
    ORDER BY r.created_at DESC");
$requestStmt->execute([$beneficiaryId]);
$requests = $requestStmt->fetchAll();

app_head('Detail Penerima', $beneficiary['name'] . ' · ' . $beneficiary['kelurahan'], 'beneficiaries.php', '<a class="btn btn-sm btn-secondary" href="' . url('puskesmas/beneficiaries.php') . '">Kembali</a>');
?>
<div class="status-panel" style="margin-bottom:20px">
  <span class="status-icon"><?= icon('user') ?></span>
  <div style="flex:1">
    <div class="flex-between" style="justify-content:flex-start;gap:12px;margin-bottom:4px">
      <h2><?= e($beneficiary['name']) ?></h2>
      <?= badge((string) $beneficiary['nutrition_status']) ?>
      <?= $beneficiary['verified_at'] ? badge('verified', 'Terverifikasi') : badge('pending', 'Belum terverifikasi') ?>
    </div>
    <p>NIK <?= e($beneficiary['nik']) ?> · <?= (int) $beneficiary['family_size'] ?> anggota keluarga · <?= e($beneficiary['kelurahan']) ?>, <?= e($beneficiary['kecamatan']) ?></p>
    <?php if ($beneficiary['nutrition_note']): ?><p class="small" style="margin-top:6px">Catatan gizi: <?= e($beneficiary['nutrition_note']) ?></p><?php endif; ?>
  </div>
</div>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-head"><h2>Data penerima</h2></div>
      <div class="card-body">
        <dl class="detail-list">
          <div><dt>Nama lengkap</dt><dd><?= e($beneficiary['name']) ?></dd></div>
          <div><dt>NIK</dt><dd><?= e($beneficiary['nik']) ?></dd></div>
          <div><dt>Tanggal lahir</dt><dd><?= tanggal($beneficiary['birth_date']) ?></dd></div>
          <div><dt>Jenis kelamin</dt><dd><?= $beneficiary['gender'] === 'L' ? 'Laki-laki' : ($beneficiary['gender'] === 'P' ? 'Perempuan' : '—') ?></dd></div>
          <div><dt>Jumlah keluarga</dt><dd><?= (int) $beneficiary['family_size'] ?> orang</dd></div>
          <div><dt>Penghasilan bulanan</dt><dd><?= rupiah($beneficiary['income_monthly']) ?></dd></div>
          <div><dt>Nomor HP</dt><dd><?= e($beneficiary['phone'] ?: '—') ?></dd></div>
          <div><dt>Email akun</dt><dd><?= e($beneficiary['email'] ?: 'Tidak memiliki akun website') ?></dd></div>
          <div class="field-full" style="grid-column:1/-1"><dt>Alamat</dt><dd><?= e($beneficiary['address']) ?>, <?= e($beneficiary['kelurahan']) ?>, <?= e($beneficiary['kecamatan']) ?></dd></div>
          <div><dt>Status gizi</dt><dd><?= badge((string) $beneficiary['nutrition_status']) ?></dd></div>
          <div><dt>Diverifikasi</dt><dd><?= $beneficiary['verified_at'] ? tanggal($beneficiary['verified_at'], true) : 'Belum' ?></dd></div>
        </dl>
      </div>
    </div>

    <div class="card">
      <div class="card-head">
        <div><h2>Riwayat pengajuan</h2><p>Termasuk pengajuan yang dibuat puskesmas untuk penerima tanpa akun.</p></div>
        <?php if (!$hasActiveRequest): ?>
          <button class="btn btn-secondary btn-sm" type="button" data-toggle-reveal="request-form" aria-expanded="false" aria-controls="request-form"><?= icon('plus') ?>Buat pengajuan</button>
        <?php endif; ?>
      </div>
      <?php if ($requests === []): ?>
        <?php empty_state('Belum ada pengajuan', 'Buat pengajuan bila penerima membutuhkan bantuan pangan.', $hasActiveRequest ? '' : '<button class="btn" type="button" data-toggle-reveal="request-form">Buat Pengajuan</button>'); ?>
      <?php else: ?>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Tanggal</th><th>Prioritas</th><th>Status</th><th>Kebutuhan</th><th>Distribusi</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($requests as $request): ?>
                <tr>
                  <td><span class="cell-main"><?= tanggal($request['created_at']) ?></span><span class="cell-sub">#<?= str_pad((string) $request['id'], 4, '0', STR_PAD_LEFT) ?></span></td>
                  <td><?= $request['priority'] ? badge((string) $request['priority']) : '<span class="muted">—</span>' ?></td>
                  <td><?= badge((string) $request['status']) ?></td>
                  <td><?= $request['need_status'] ? badge((string) $request['need_status']) : '<span class="muted">Belum dibuat</span>' ?></td>
                  <td><?= $request['distribution_status'] ? badge((string) $request['distribution_status']) . '<span class="cell-sub">' . tanggal($request['scheduled_date']) . '</span>' : '<span class="muted">—</span>' ?></td>
                  <td class="text-right">
                    <?php if ($request['status'] === 'pending'): ?>
                      <a class="btn btn-secondary btn-sm" href="<?= url('puskesmas/verify.php?id=' . (int) $request['id']) ?>">Verifikasi</a>
                    <?php else: ?>
                      <a class="icon-btn" href="<?= url('puskesmas/verify.php?id=' . (int) $request['id']) ?>" aria-label="Lihat pengajuan"><?= icon('eye') ?></a>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
      <?php if (!$hasActiveRequest): ?>
        <div class="card-body" id="request-form" hidden style="border-top:1px solid var(--line)">
          <h3 style="font-size:1rem;margin-bottom:4px">Pengajuan baru untuk <?= e($beneficiary['name']) ?></h3>
          <p class="help" style="margin-bottom:16px">Pengajuan akan berstatus menunggu sampai Anda memverifikasi dan menentukan kebutuhan pangan.</p>
          <form method="post" action="<?= url('puskesmas/beneficiary-detail.php?id=' . $beneficiaryId) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_request">
            <div class="form-grid">
              <div class="field">
                <label for="request_family_size">Jumlah anggota keluarga</label>
                <input type="number" id="request_family_size" name="request_family_size" min="1" max="20" value="<?= (int) $beneficiary['family_size'] ?>" required>
              </div>
              <div class="field">
                <label for="request_income">Penghasilan per bulan (Rp)</label>
                <input type="text" id="request_income" name="request_income" inputmode="numeric" value="<?= (int) $beneficiary['income_monthly'] ?>" required>
              </div>
              <div class="field field-full">
                <label for="reason">Alasan kebutuhan bantuan</label>
                <textarea id="reason" name="reason" rows="4" maxlength="1000" required placeholder="Jelaskan kondisi keluarga dan mengapa bantuan pangan dibutuhkan."></textarea>
                <span class="help">Minimal 20 karakter.</span>
              </div>
            </div>
            <div class="form-actions" style="justify-content:flex-start">
              <button class="btn" type="submit">Buat Pengajuan</button>
            </div>
          </form>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-head"><h2>Perbarui data & gizi</h2></div>
      <div class="card-body">
        <form method="post" action="<?= url('puskesmas/beneficiary-detail.php?id=' . $beneficiaryId) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="nutrition">
          <div class="form-grid" style="grid-template-columns:1fr">
            <div class="field">
              <label for="nutrition_status">Status gizi</label>
              <select id="nutrition_status" name="nutrition_status" required>
                <?php foreach ($validNutrition as $item): ?>
                  <option value="<?= e($item) ?>" <?= $beneficiary['nutrition_status'] === $item ? 'selected' : '' ?>><?= e(status_label($item)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label for="nutrition_note">Catatan gizi</label>
              <textarea id="nutrition_note" name="nutrition_note" rows="3" maxlength="255" placeholder="Contoh: balita berisiko kurang gizi, prioritas protein."><?= e($beneficiary['nutrition_note']) ?></textarea>
            </div>
            <div class="field">
              <label for="family_size">Jumlah anggota keluarga</label>
              <input type="number" id="family_size" name="family_size" min="1" max="20" value="<?= (int) $beneficiary['family_size'] ?>" required>
            </div>
            <div class="field">
              <label for="income_monthly">Penghasilan per bulan (Rp)</label>
              <input type="text" id="income_monthly" name="income_monthly" inputmode="numeric" value="<?= (int) $beneficiary['income_monthly'] ?>" required>
            </div>
            <div class="field">
              <label for="phone">Nomor HP</label>
              <input type="tel" id="phone" name="phone" value="<?= e($beneficiary['phone']) ?>" inputmode="tel">
            </div>
            <div class="field">
              <label for="address">Alamat</label>
              <input type="text" id="address" name="address" value="<?= e($beneficiary['address']) ?>" required>
            </div>
            <div class="field">
              <label for="kelurahan">Kelurahan</label>
              <input type="text" id="kelurahan" name="kelurahan" value="<?= e($beneficiary['kelurahan']) ?>" required>
            </div>
            <div class="field">
              <label for="kecamatan">Kecamatan</label>
              <select id="kecamatan" name="kecamatan" required>
                <?php foreach ($kecamatanList as $item): ?>
                  <option value="<?= e($item) ?>" <?= $beneficiary['kecamatan'] === $item ? 'selected' : '' ?>><?= e($item) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="form-actions" style="justify-content:flex-start">
            <button class="btn" type="submit">Simpan Data</button>
          </div>
        </form>
        <p class="help" style="margin:14px 0 0">Menyimpan data akan menandai penerima sebagai terverifikasi puskesmas. Nama dan NIK tidak dapat diubah dari halaman ini.</p>
      </div>
    </div>
  </div>
</div>
<?php
app_foot();
