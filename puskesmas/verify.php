<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('puskesmas');

$user = auth_user();
$institutionId = (int) ($user['institution_id'] ?? 0);
$requestId = input_int('id');
$validNutrition = ['normal', 'at_risk', 'stunting', 'severe'];
$validPriorities = ['low', 'medium', 'high', 'urgent'];
$foodList = food_items();
$foodMap = [];
foreach ($foodList as $item) {
    $foodMap[(int) $item['id']] = $item;
}

$stmt = db()->prepare('SELECT r.*, b.name, b.nik, b.birth_date, b.gender, b.family_size AS beneficiary_family,
        b.income_monthly AS beneficiary_income, b.address, b.kelurahan, b.kecamatan, b.phone, b.nutrition_status,
        b.nutrition_note, b.user_id, u.email
    FROM aid_requests r
    JOIN beneficiaries b ON b.id = r.beneficiary_id
    LEFT JOIN users u ON u.id = b.user_id
    WHERE r.id = ? AND r.puskesmas_id = ? LIMIT 1');
$stmt->execute([$requestId, $institutionId]);
$request = $stmt->fetch();

if (!$request) {
    flash('error', 'Pengajuan tidak ditemukan pada puskesmas ini.');
    redirect('puskesmas/verification.php');
}

$needStmt = db()->prepare('SELECT * FROM food_needs WHERE aid_request_id = ? LIMIT 1');
$needStmt->execute([$requestId]);
$existingNeed = $needStmt->fetch() ?: null;
$existingItems = $existingNeed ? need_items((int) $existingNeed['id']) : [];
$isPending = $request['status'] === 'pending';

if (is_post()) {
    verify_csrf();
    if (!$isPending) {
        flash('warning', 'Pengajuan ini sudah diproses dan tidak dapat diubah.');
        redirect('puskesmas/verify.php?id=' . $requestId);
    }

    $action = input('action', 'verify');
    if ($action === 'reject') {
        $rejectNote = input('reject_note');
        if (mb_strlen($rejectNote) < 5) {
            form_fail(['reject_note' => 'Tuliskan alasan penolakan minimal 5 karakter.'], $_POST);
            redirect('puskesmas/verify.php?id=' . $requestId);
        }
        try {
            $stmt = db()->prepare("UPDATE aid_requests SET status = 'rejected', rejection_note = ?, verified_by = ?, verified_at = NOW(), updated_at = NOW()
                WHERE id = ? AND puskesmas_id = ? AND status = 'pending'");
            $stmt->execute([$rejectNote, $user['id'], $requestId, $institutionId]);
            if ($stmt->rowCount() === 0) {
                throw new RuntimeException('Pengajuan sudah diproses sebelumnya.');
            }
            log_activity('request.reject', 'aid_request', $requestId, 'Pengajuan bantuan ditolak puskesmas');
            flash('success', 'Pengajuan ditolak dengan catatan untuk penerima.');
        } catch (Throwable $e) {
            flash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Pengajuan gagal ditolak. Coba lagi.');
        }
        redirect('puskesmas/verification.php');
    }

    $priority = input('priority');
    $nutrition = input('nutrition_status');
    $nutritionNote = input('nutrition_note');
    $items = $_POST['items'] ?? [];
    $errors = [];

    if (!in_array($priority, $validPriorities, true)) {
        $errors['priority'] = 'Pilih prioritas bantuan.';
    }
    if (!in_array($nutrition, $validNutrition, true)) {
        $errors['nutrition_status'] = 'Pilih status gizi penerima.';
    }
    if (mb_strlen($nutritionNote) > 255) {
        $errors['nutrition_note'] = 'Catatan gizi maksimal 255 karakter.';
    }

    $clean = [];
    $seen = [];
    if (!is_array($items)) {
        $items = [];
    }
    foreach ($items as $row) {
        if (!is_array($row)) {
            continue;
        }
        $foodId = (int) ($row['food_item_id'] ?? 0);
        $qtyRaw = trim((string) ($row['qty'] ?? ''));
        if ($foodId === 0 && $qtyRaw === '') {
            continue;
        }
        if (!isset($foodMap[$foodId])) {
            $errors['items'] = 'Pilih jenis pangan yang valid pada setiap baris.';
            break;
        }
        $qty = (float) str_replace(',', '.', $qtyRaw);
        if ($qty <= 0 || $qty > 100000) {
            $errors['items'] = 'Jumlah pangan harus lebih dari nol.';
            break;
        }
        if (isset($seen[$foodId])) {
            $errors['items'] = 'Setiap jenis pangan hanya boleh dicantumkan satu kali.';
            break;
        }
        $seen[$foodId] = true;
        $clean[] = [
            'food_item_id' => $foodId,
            'qty' => $qty,
            'unit' => $foodMap[$foodId]['unit'],
        ];
    }
    if ($clean === [] && !isset($errors['items'])) {
        $errors['items'] = 'Tambahkan minimal satu jenis pangan yang dibutuhkan.';
    }

    if ($errors !== []) {
        form_fail($errors, $_POST);
        redirect('puskesmas/verify.php?id=' . $requestId);
    }

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE aid_requests SET status = 'verified', priority = ?, rejection_note = NULL,
                verified_by = ?, verified_at = NOW(), updated_at = NOW()
            WHERE id = ? AND puskesmas_id = ? AND status = 'pending'")
            ->execute([$priority, $user['id'], $requestId, $institutionId]);

        $pdo->prepare('UPDATE beneficiaries SET nutrition_status = ?, nutrition_note = ?, verified_by = ?, verified_at = COALESCE(verified_at, NOW()), updated_at = NOW()
            WHERE id = ?')
            ->execute([$nutrition, $nutritionNote, $user['id'], $request['beneficiary_id']]);

        if ($existingNeed) {
            $needId = (int) $existingNeed['id'];
            $pdo->prepare("UPDATE food_needs SET status = 'sent', priority = ?, nutrition_note = ?, sent_at = NOW(), created_by = ?, updated_at = NOW()
                WHERE id = ?")
                ->execute([$priority, $nutritionNote, $user['id'], $needId]);
            $pdo->prepare('DELETE FROM food_need_items WHERE food_need_id = ?')->execute([$needId]);
        } else {
            $pdo->prepare("INSERT INTO food_needs (aid_request_id, puskesmas_id, status, priority, nutrition_note, sent_at, created_by, created_at)
                VALUES (?, ?, 'sent', ?, ?, NOW(), ?, NOW())")
                ->execute([$requestId, $institutionId, $priority, $nutritionNote, $user['id']]);
            $needId = (int) $pdo->lastInsertId();
        }

        $insertItem = $pdo->prepare('INSERT INTO food_need_items (food_need_id, food_item_id, qty, unit) VALUES (?, ?, ?, ?)');
        foreach ($clean as $item) {
            $insertItem->execute([$needId, $item['food_item_id'], $item['qty'], $item['unit']]);
        }
        $pdo->commit();
        log_activity('request.verify', 'aid_request', $requestId, 'Pengajuan diverifikasi dan kebutuhan pangan ditentukan');
        flash('success', 'Pengajuan diverifikasi. Kebutuhan pangan sudah diteruskan ke food bank.');
        redirect('puskesmas/food-needs.php');
    } catch (Throwable $e) {
        $pdo->rollBack();
        $errors['form'] = 'Pengajuan gagal diverifikasi. Coba lagi.';
        form_fail($errors, $_POST);
        redirect('puskesmas/verify.php?id=' . $requestId);
    }
}

$errors = form_errors();
$oldItems = old_array('items');
if ($oldItems === []) {
    if ($existingItems !== []) {
        foreach ($existingItems as $item) {
            $oldItems[] = ['food_item_id' => (string) $item['food_item_id'], 'qty' => (string) $item['qty']];
        }
    } else {
        $oldItems = [['food_item_id' => '', 'qty' => '']];
    }
}
$defaultNutrition = in_array($request['nutrition_status'], $validNutrition, true) ? $request['nutrition_status'] : '';

app_head('Verifikasi Pengajuan', 'Pengajuan #' . str_pad((string) $requestId, 4, '0', STR_PAD_LEFT) . ' · ' . $request['name'], 'verification.php', '<a class="btn btn-sm btn-secondary" href="' . url('puskesmas/verification.php') . '">Kembali</a>');
?>
<?php if (!$isPending): ?>
  <div class="status-panel" style="margin-bottom:20px">
    <span class="status-icon"><?= icon('shield') ?></span>
    <div>
      <h2>Pengajuan sudah diproses</h2>
      <p>Status saat ini: <?= e(status_label((string) $request['status'])) ?>. Data tidak dapat diubah dari halaman verifikasi.</p>
      <?php if ($request['rejection_note']): ?><p class="small" style="margin-top:6px">Catatan: <?= e($request['rejection_note']) ?></p><?php endif; ?>
      <div class="page-actions" style="margin-top:12px">
        <?php if ($existingNeed): ?><a class="btn btn-secondary btn-sm" href="<?= url('puskesmas/food-needs.php') ?>">Lihat kebutuhan pangan</a><?php endif; ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-head">
        <div><h2>Data pengajuan</h2><p>Diajukan <?= tanggal($request['created_at'], true) ?><?= $request['submitted_by'] == $request['beneficiary_id'] ? '' : ' oleh puskesmas' ?></p></div>
        <?= badge((string) $request['status']) ?>
      </div>
      <div class="card-body">
        <dl class="detail-list">
          <div><dt>Nama penerima</dt><dd><?= e($request['name']) ?></dd></div>
          <div><dt>NIK</dt><dd><?= e($request['nik']) ?></dd></div>
          <div><dt>Tanggal lahir</dt><dd><?= tanggal($request['birth_date']) ?></dd></div>
          <div><dt>Jenis kelamin</dt><dd><?= $request['gender'] === 'L' ? 'Laki-laki' : 'Perempuan' ?></dd></div>
          <div><dt>Jumlah keluarga</dt><dd><?= (int) $request['family_size'] ?> orang</dd></div>
          <div><dt>Penghasilan</dt><dd><?= rupiah($request['income_monthly']) ?></dd></div>
          <div><dt>Status gizi saat ini</dt><dd><?= badge((string) $request['nutrition_status']) ?></dd></div>
          <div><dt>Nomor HP</dt><dd><?= e($request['phone'] ?: '—') ?></dd></div>
          <div class="field-full" style="grid-column:1/-1"><dt>Alamat</dt><dd><?= e($request['address']) ?>, <?= e($request['kelurahan']) ?>, <?= e($request['kecamatan']) ?></dd></div>
          <div class="field-full" style="grid-column:1/-1"><dt>Alasan pengajuan</dt><dd><?= nl2br(e($request['reason'] ?: '—')) ?></dd></div>
          <?php if ($request['document_file']): ?>
            <div class="field-full" style="grid-column:1/-1"><dt>Dokumen pendukung</dt><dd><a href="<?= e(upload_url($request['document_file'])) ?>" target="_blank" rel="noopener">Buka dokumen</a></dd></div>
          <?php endif; ?>
        </dl>
        <p class="help" style="margin:14px 0 0">Data lengkap hanya dapat dilihat puskesmas, food bank operasional, dan admin. Donatur hanya melihat wilayah serta kebutuhan pangan.</p>
      </div>
    </div>

    <?php if ($isPending): ?>
      <div class="card">
        <div class="card-head">
          <div><h2>Verifikasi & tentukan kebutuhan pangan</h2><p>Rincian ini yang akan diteruskan ke food bank untuk dicocokkan dengan stok.</p></div>
        </div>
        <div class="card-body">
          <?php if (isset($errors['form'])): ?>
            <div class="notice notice-danger" style="margin-bottom:16px"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div>
          <?php endif; ?>
          <form method="post" action="<?= url('puskesmas/verify.php?id=' . $requestId) ?>" data-repeater novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="verify">
            <div class="form-grid">
              <div class="field">
                <label for="priority">Prioritas bantuan <span class="required">*</span></label>
                <select id="priority" name="priority" required>
                  <option value="">Pilih prioritas</option>
                  <?php foreach ($validPriorities as $item): ?>
                    <option value="<?= e($item) ?>" <?= old('priority', $request['priority'] ?: '') === $item ? 'selected' : '' ?>><?= e(status_label($item)) ?></option>
                  <?php endforeach; ?>
                </select>
                <?= field_error($errors, 'priority') ?>
              </div>
              <div class="field">
                <label for="nutrition_status">Status gizi <span class="required">*</span></label>
                <select id="nutrition_status" name="nutrition_status" required>
                  <option value="">Pilih status</option>
                  <?php foreach ($validNutrition as $item): ?>
                    <option value="<?= e($item) ?>" <?= old('nutrition_status', $defaultNutrition) === $item ? 'selected' : '' ?>><?= e(status_label($item)) ?></option>
                  <?php endforeach; ?>
                </select>
                <?= field_error($errors, 'nutrition_status') ?>
              </div>
              <div class="field field-full">
                <label for="nutrition_note">Catatan gizi untuk food bank</label>
                <input type="text" id="nutrition_note" name="nutrition_note" maxlength="255" value="<?= e(old('nutrition_note', $existingNeed['nutrition_note'] ?? $request['nutrition_note'] ?? '')) ?>" placeholder="Contoh: prioritas protein hewani dan susu untuk balita.">
                <?= field_error($errors, 'nutrition_note') ?>
              </div>
            </div>

            <div class="form-section">
              <div class="flex-between" style="margin-bottom:12px">
                <div>
                  <h2 style="margin:0">Rincian pangan yang dibutuhkan</h2>
                  <p class="help" style="margin:2px 0 0">Satuan mengikuti data jenis pangan.</p>
                </div>
              </div>
              <div class="repeater-head" aria-hidden="true">
                <span>Jenis pangan</span><span>Jumlah</span><span>Satuan</span><span></span><span></span><span></span>
              </div>
              <div class="repeater-list" data-repeater-list>
                <?php foreach ($oldItems as $index => $row): ?>
                  <?php $selectedId = (int) ($row['food_item_id'] ?? 0); ?>
                  <div class="repeater-row" data-repeater-row style="grid-template-columns:1.8fr .8fr .8fr auto">
                    <div class="field">
                      <label>Jenis pangan</label>
                      <select name="items[<?= (int) $index ?>][food_item_id]" data-food-unit>
                        <option value="">Pilih pangan</option>
                        <?php foreach ($foodList as $item): ?>
                          <option value="<?= (int) $item['id'] ?>" data-unit="<?= e($item['unit']) ?>" <?= (string) $selectedId === (string) $item['id'] ? 'selected' : '' ?>><?= e($item['name']) ?> (<?= e($item['unit']) ?>)</option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="field">
                      <label>Jumlah</label>
                      <input type="number" name="items[<?= (int) $index ?>][qty]" min="0.1" step="0.1" inputmode="decimal" value="<?= e((string) ($row['qty'] ?? '')) ?>">
                    </div>
                    <div class="field">
                      <label>Satuan</label>
                      <input type="text" value="<?= isset($foodMap[$selectedId]) ? e($foodMap[$selectedId]['unit']) : '' ?>" data-unit-output readonly tabindex="-1" style="background:var(--surface)">
                    </div>
                    <button class="icon-btn" type="button" data-repeater-remove aria-label="Hapus baris"><?= icon('x') ?></button>
                  </div>
                <?php endforeach; ?>
              </div>
              <template data-repeater-template>
                <div class="repeater-row" data-repeater-row style="grid-template-columns:1.8fr .8fr .8fr auto">
                  <div class="field">
                    <label>Jenis pangan</label>
                    <select name="items[0][food_item_id]" data-food-unit>
                      <option value="">Pilih pangan</option>
                      <?php foreach ($foodList as $item): ?>
                        <option value="<?= (int) $item['id'] ?>" data-unit="<?= e($item['unit']) ?>"><?= e($item['name']) ?> (<?= e($item['unit']) ?>)</option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="field">
                    <label>Jumlah</label>
                    <input type="number" name="items[0][qty]" min="0.1" step="0.1" inputmode="decimal">
                  </div>
                  <div class="field">
                    <label>Satuan</label>
                    <input type="text" data-unit-output readonly tabindex="-1" style="background:var(--surface)">
                  </div>
                  <button class="icon-btn" type="button" data-repeater-remove aria-label="Hapus baris"><?= icon('x') ?></button>
                </div>
              </template>
              <?= field_error($errors, 'items') ?>
              <div class="page-actions" style="margin-top:14px">
                <button class="btn btn-secondary btn-sm" type="button" data-repeater-add><?= icon('plus') ?>Tambah jenis pangan</button>
              </div>
            </div>

            <div class="notice" style="margin-top:18px"><?= icon('shield') ?><span>Setelah diteruskan, food bank akan mencocokkan kebutuhan ini dengan stok layak. Perubahan rincian setelah dikirim tidak dapat dilakukan dari puskesmas.</span></div>

            <div class="form-actions">
              <a class="btn btn-secondary" href="<?= url('puskesmas/verification.php') ?>">Batal</a>
              <button class="btn" type="submit">Verifikasi & Kirim ke Food Bank</button>
            </div>
          </form>
        </div>
      </div>

      <div class="card">
        <div class="card-head"><h2>Tolak pengajuan</h2></div>
        <div class="card-body">
          <p class="small muted" style="margin-top:0">Tolak bila data belum lengkap atau penerima tidak memenuhi kriteria. Alasan akan dibaca penerima.</p>
          <form method="post" action="<?= url('puskesmas/verify.php?id=' . $requestId) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reject">
            <div class="field">
              <label for="reject_note">Alasan penolakan <span class="required">*</span></label>
              <textarea id="reject_note" name="reject_note" rows="3" maxlength="255" placeholder="Contoh: dokumen penghasilan belum lengkap." required></textarea>
              <?= field_error($errors, 'reject_note') ?>
            </div>
            <div class="form-actions" style="justify-content:flex-start">
              <button class="btn btn-danger" type="submit" data-confirm="Tolak pengajuan ini? Penerima akan melihat catatan penolakan.">Tolak Pengajuan</button>
            </div>
          </form>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <aside>
    <div class="card">
      <div class="card-head"><h2>Ringkasan penerima</h2></div>
      <div class="card-body">
        <div class="kv-list">
          <div class="kv-row"><span>Nama</span><strong><?= e($request['name']) ?></strong></div>
          <div class="kv-row"><span>Status gizi</span><?= badge((string) $request['nutrition_status']) ?></div>
          <div class="kv-row"><span>Kelurahan</span><strong><?= e($request['kelurahan']) ?></strong></div>
          <div class="kv-row"><span>Kecamatan</span><strong><?= e($request['kecamatan']) ?></strong></div>
          <div class="kv-row"><span>Akun website</span><strong><?= $request['user_id'] ? 'Terhubung' : 'Tidak ada' ?></strong></div>
          <div class="kv-row"><span>Email</span><strong><?= e($request['email'] ?: '—') ?></strong></div>
        </div>
        <a class="btn btn-secondary btn-block" style="margin-top:14px" href="<?= url('puskesmas/beneficiary-detail.php?id=' . (int) $request['beneficiary_id']) ?>">Buka data penerima</a>
      </div>
    </div>

    <?php if ($existingNeed): ?>
      <div class="card">
        <div class="card-head"><h2>Kebutuhan tersimpan</h2></div>
        <div class="card-body">
          <div class="kv-list">
            <?php foreach ($existingItems as $item): ?>
              <div class="kv-row"><span><?= e($item['name']) ?></span><strong><?= e(qty_label($item['qty'], $item['unit'])) ?></strong></div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </aside>
</div>
<?php
app_foot();
