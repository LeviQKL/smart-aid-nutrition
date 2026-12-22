<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('admin');

$user = auth_user();
$status = input('status');
$type = input('type');
$q = input('q');
$institutionId = input_int('id');
$validStatuses = ['pending', 'active', 'rejected', 'inactive'];
if (!in_array($status, $validStatuses, true)) {
    $status = '';
}
if (!in_array($type, ['puskesmas', 'foodbank'], true)) {
    $type = '';
}

$detail = null;
if ($institutionId > 0) {
    $detailStmt = db()->prepare('SELECT i.*, u.name AS reviewer_name FROM institutions i LEFT JOIN users u ON u.id = i.reviewed_by WHERE i.id = ? LIMIT 1');
    $detailStmt->execute([$institutionId]);
    $detail = $detailStmt->fetch() ?: null;
    if (!$detail) {
        flash('error', 'Lembaga tidak ditemukan.');
        redirect('admin/institutions.php');
    }
}

if (is_post()) {
    verify_csrf();
    $targetId = input_int('institution_id');
    $action = input('action');
    $note = input('review_note');
    $stmt = db()->prepare('SELECT * FROM institutions WHERE id = ? LIMIT 1');
    $stmt->execute([$targetId]);
    $institution = $stmt->fetch();

    if (!$institution) {
        flash('error', 'Lembaga tidak ditemukan.');
        redirect('admin/institutions.php');
    }

    $newStatus = null;
    if ($action === 'approve') {
        $newStatus = 'active';
    } elseif ($action === 'reject') {
        if (mb_strlen($note) < 5) {
            flash('error', 'Tuliskan alasan penolakan minimal 5 karakter.');
            redirect('admin/institutions.php?id=' . $targetId);
        }
        $newStatus = 'rejected';
    } elseif ($action === 'deactivate') {
        $newStatus = 'inactive';
    } elseif ($action === 'reactivate') {
        $newStatus = 'active';
    } else {
        flash('error', 'Aksi lembaga tidak dikenali.');
        redirect('admin/institutions.php?id=' . $targetId);
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE institutions SET status = ?, review_note = ?, reviewed_by = ?, reviewed_at = NOW(), updated_at = NOW() WHERE id = ?')
            ->execute([$newStatus, $note !== '' ? $note : null, $user['id'], $targetId]);
        $userStatus = $newStatus === 'active' ? 'active' : ($newStatus === 'pending' ? 'pending' : 'inactive');
        $pdo->prepare('UPDATE users SET status = ?, updated_at = NOW() WHERE institution_id = ?')
            ->execute([$userStatus, $targetId]);
        $pdo->commit();

        $label = match ($newStatus) {
            'active' => 'diaktifkan',
            'rejected' => 'ditolak',
            'inactive' => 'dinonaktifkan',
            default => 'diperbarui',
        };
        log_activity('institution.' . $newStatus, 'institution', $targetId, 'Lembaga ' . $label . ' oleh admin');
        flash('success', 'Lembaga berhasil ' . $label . '. Status akun staf ikut diperbarui.');
    } catch (Throwable $e) {
        $pdo->rollBack();
        flash('error', 'Status lembaga gagal diperbarui. Coba lagi.');
    }
    redirect('admin/institutions.php?id=' . $targetId);
}

$where = ['1 = 1'];
$params = [];
if ($status !== '') {
    $where[] = 'i.status = ?';
    $params[] = $status;
}
if ($type !== '') {
    $where[] = 'i.type = ?';
    $params[] = $type;
}
if ($q !== '') {
    $where[] = '(i.name LIKE ? OR i.license_no LIKE ? OR i.address LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
$stmt = db()->prepare("SELECT i.*, u.name AS reviewer_name,
        (SELECT COUNT(*) FROM users st WHERE st.institution_id = i.id) AS staff_count,
        (SELECT COUNT(*) FROM beneficiaries b WHERE b.puskesmas_id = i.id) AS beneficiary_count
    FROM institutions i
    LEFT JOIN users u ON u.id = i.reviewed_by
    WHERE " . implode(' AND ', $where) . "
    ORDER BY FIELD(i.status, 'pending', 'active', 'inactive', 'rejected'), i.created_at DESC");
$stmt->execute($params);
$institutions = $stmt->fetchAll();

$summary = db()->query("SELECT
        COUNT(*) AS total,
        SUM(status = 'pending') AS pending_count,
        SUM(status = 'active') AS active_count,
        SUM(status = 'rejected') AS rejected_count
    FROM institutions")->fetch() ?: [];

$staff = [];
$detailBeneficiaries = 0;
if ($detail) {
    $staffStmt = db()->prepare('SELECT * FROM users WHERE institution_id = ? ORDER BY created_at ASC');
    $staffStmt->execute([(int) $detail['id']]);
    $staff = $staffStmt->fetchAll();
    $countStmt = db()->prepare('SELECT COUNT(*) FROM beneficiaries WHERE puskesmas_id = ?');
    $countStmt->execute([(int) $detail['id']]);
    $detailBeneficiaries = (int) $countStmt->fetchColumn();
}

app_head('Verifikasi Lembaga', 'Tinjau pendaftaran puskesmas dan food bank', 'institutions.php', '<a class="btn btn-sm btn-secondary" href="' . url('admin/users.php') . '">' . icon('users') . 'Akun Pengguna</a>');
?>
<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Total lembaga', (string) ($summary['total'] ?? 0), 'Puskesmas dan food bank', 'building'); ?>
  <?php stat_tile('Menunggu', (string) ($summary['pending_count'] ?? 0), 'Perlu ditinjau', 'clock'); ?>
  <?php stat_tile('Aktif', (string) ($summary['active_count'] ?? 0), 'Dapat beroperasi', 'check'); ?>
  <?php stat_tile('Ditolak', (string) ($summary['rejected_count'] ?? 0), 'Dengan catatan', 'alert'); ?>
</div>

<?php if ($detail): ?>
  <div class="card" style="margin-bottom:20px">
    <div class="card-head">
      <div>
        <h2><?= e($detail['name']) ?></h2>
        <p><?= $detail['type'] === 'puskesmas' ? 'Puskesmas' : 'Food Bank' ?> · terdaftar <?= tanggal($detail['created_at'], true) ?></p>
      </div>
      <div class="page-actions">
        <?= badge((string) $detail['status']) ?>
        <a class="btn btn-ghost btn-sm" href="<?= url('admin/institutions.php') ?>">Tutup</a>
      </div>
    </div>
    <div class="card-body">
      <div class="two-col">
        <div>
          <dl class="detail-list">
            <div><dt>Alamat</dt><dd><?= e($detail['address']) ?></dd></div>
            <div><dt>Telepon</dt><dd><?= e($detail['phone'] ?: '—') ?></dd></div>
            <div><dt>Nomor izin</dt><dd><?= e($detail['license_no'] ?: '—') ?></dd></div>
            <div><dt>Berkas izin</dt><dd><?= $detail['license_file'] ? '<a href="' . e(upload_url($detail['license_file'])) . '" target="_blank" rel="noopener">Buka berkas</a>' : 'Tidak dilampirkan' ?></dd></div>
            <div><dt>Ditinjau oleh</dt><dd><?= e($detail['reviewer_name'] ?: '—') ?></dd></div>
            <div><dt>Waktu tinjau</dt><dd><?= $detail['reviewed_at'] ? tanggal($detail['reviewed_at'], true) : '—' ?></dd></div>
            <?php if ($detail['type'] === 'puskesmas'): ?>
              <div><dt>Penerima binaan</dt><dd><?= $detailBeneficiaries ?></dd></div>
            <?php endif; ?>
          </dl>
          <?php if ($detail['review_note']): ?>
            <div class="notice" style="margin-top:16px"><?= icon('file') ?><span>Catatan tinjauan: <?= e($detail['review_note']) ?></span></div>
          <?php endif; ?>
        </div>
        <div>
          <p class="field-label" style="margin-bottom:8px">Akun staf lembaga</p>
          <?php if ($staff === []): ?>
            <p class="small muted">Belum ada akun staf yang terhubung.</p>
          <?php else: ?>
            <div class="kv-list">
              <?php foreach ($staff as $member): ?>
                <div class="kv-row">
                  <span><strong style="display:block;color:var(--ink)"><?= e($member['name']) ?></strong><?= e($member['email']) ?></span>
                  <?= badge((string) $member['status']) ?>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <div class="form-section" style="margin-top:22px">
            <h2>Keputusan admin</h2>
            <form method="post" action="<?= url('admin/institutions.php?id=' . (int) $detail['id']) ?>" style="margin-bottom:14px">
              <?= csrf_field() ?>
              <input type="hidden" name="institution_id" value="<?= (int) $detail['id'] ?>">
              <div class="field">
                <label for="review_note">Catatan tinjauan</label>
                <textarea id="review_note" name="review_note" rows="3" maxlength="255" placeholder="Contoh: izin dan alamat sudah sesuai."><?= e($detail['review_note']) ?></textarea>
                <span class="help">Wajib diisi saat menolak lembaga.</span>
              </div>
              <div class="page-actions" style="margin-top:14px">
                <?php if ($detail['status'] !== 'active'): ?>
                  <button class="btn" type="submit" name="action" value="approve" data-confirm="Aktifkan lembaga ini dan seluruh akun stafnya?"><?= icon('check') ?>Setujui & Aktifkan</button>
                <?php endif; ?>
                <?php if ($detail['status'] === 'pending'): ?>
                  <button class="btn btn-danger" type="submit" name="action" value="reject" data-confirm="Tolak pendaftaran lembaga ini?">Tolak</button>
                <?php endif; ?>
                <?php if ($detail['status'] === 'active'): ?>
                  <button class="btn btn-danger" type="submit" name="action" value="deactivate" data-confirm="Nonaktifkan lembaga ini? Akun staf tidak dapat masuk sampai diaktifkan kembali.">Nonaktifkan Lembaga</button>
                <?php endif; ?>
                <?php if (in_array($detail['status'], ['inactive', 'rejected'], true)): ?>
                  <button class="btn btn-secondary" type="submit" name="action" value="reactivate">Aktifkan Kembali</button>
                <?php endif; ?>
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="card">
  <div class="card-head">
    <div><h2>Daftar lembaga</h2><p>Setujui hanya setelah izin dan kontak terverifikasi.</p></div>
  </div>
  <div class="card-body">
    <form method="get" action="<?= url('admin/institutions.php') ?>" class="filter-bar">
      <div class="field">
        <label for="q">Pencarian</label>
        <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama, izin, atau alamat">
      </div>
      <div class="field">
        <label for="type">Jenis</label>
        <select id="type" name="type">
          <option value="">Semua jenis</option>
          <option value="puskesmas" <?= $type === 'puskesmas' ? 'selected' : '' ?>>Puskesmas</option>
          <option value="foodbank" <?= $type === 'foodbank' ? 'selected' : '' ?>>Food Bank</option>
        </select>
      </div>
      <div class="field">
        <label for="status">Status</label>
        <select id="status" name="status">
          <option value="">Semua status</option>
          <?php foreach ($validStatuses as $item): ?>
            <option value="<?= e($item) ?>" <?= $status === $item ? 'selected' : '' ?>><?= e(status_label($item)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button class="btn btn-secondary" type="submit"><?= icon('search') ?>Filter</button>
      <?php if ($q !== '' || $type !== '' || $status !== ''): ?><a class="btn btn-ghost" href="<?= url('admin/institutions.php') ?>">Reset</a><?php endif; ?>
    </form>

    <?php if ($institutions === []): ?>
      <?php empty_state('Tidak ada lembaga pada filter ini', 'Ubah filter atau tunggu pendaftaran lembaga baru.', '<a class="btn btn-secondary" href="' . url('admin/institutions.php') . '">Reset filter</a>'); ?>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Lembaga</th><th>Jenis</th><th>Izin</th><th>Staf</th><th>Penerima</th><th>Status</th><th>Ditinjau</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($institutions as $institution): ?>
              <tr>
                <td><span class="cell-main"><?= e($institution['name']) ?></span><span class="cell-sub"><?= e($institution['address']) ?></span></td>
                <td><?= $institution['type'] === 'puskesmas' ? 'Puskesmas' : 'Food Bank' ?></td>
                <td><?= e($institution['license_no'] ?: '—') ?></td>
                <td><?= (int) $institution['staff_count'] ?></td>
                <td><?= $institution['type'] === 'puskesmas' ? (int) $institution['beneficiary_count'] : '<span class="muted">—</span>' ?></td>
                <td><?= badge((string) $institution['status']) ?></td>
                <td><?= $institution['reviewed_at'] ? tanggal($institution['reviewed_at']) : '<span class="muted">Belum</span>' ?></td>
                <td class="text-right"><a class="btn btn-secondary btn-sm" href="<?= url('admin/institutions.php?id=' . (int) $institution['id']) ?>">Tinjau</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php
app_foot();
