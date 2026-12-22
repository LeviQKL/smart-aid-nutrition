<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('admin');

$user = auth_user();
$q = input('q');
$role = input('role');
$status = input('status');
$validRoles = ['beneficiary', 'donor', 'puskesmas', 'foodbank', 'admin'];
if (!in_array($role, $validRoles, true)) {
    $role = '';
}
if (!in_array($status, ['active', 'pending', 'inactive'], true)) {
    $status = '';
}

if (is_post()) {
    verify_csrf();
    $targetId = input_int('user_id');
    $targetStmt = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $targetStmt->execute([$targetId]);
    $target = $targetStmt->fetch();

    if (!$target) {
        flash('error', 'Akun tidak ditemukan.');
    } elseif ((int) $target['id'] === (int) $user['id']) {
        flash('warning', 'Anda tidak dapat menonaktifkan akun sendiri.');
    } elseif (in_array($target['role'], ['puskesmas', 'foodbank'], true)) {
        flash('warning', 'Akun lembaga diatur melalui halaman verifikasi lembaga.');
    } elseif ($target['role'] === 'admin' && $target['status'] === 'active') {
        $activeAdmins = (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'")->fetchColumn();
        if ($activeAdmins <= 1) {
            flash('error', 'Minimal harus ada satu admin aktif.');
        } else {
            db()->prepare("UPDATE users SET status = 'inactive', updated_at = NOW() WHERE id = ?")->execute([$targetId]);
            log_activity('user.deactivate', 'user', $targetId, 'Admin menonaktifkan akun pengguna');
            flash('success', 'Akun dinonaktifkan.');
        }
    } else {
        $newStatus = $target['status'] === 'active' ? 'inactive' : 'active';
        db()->prepare('UPDATE users SET status = ?, updated_at = NOW() WHERE id = ?')->execute([$newStatus, $targetId]);
        log_activity('user.' . $newStatus, 'user', $targetId, 'Status akun diperbarui admin');
        flash('success', $newStatus === 'active' ? 'Akun diaktifkan kembali.' : 'Akun dinonaktifkan.');
    }
    redirect('admin/users.php');
}

$where = ['1 = 1'];
$params = [];
if ($q !== '') {
    $where[] = '(u.name LIKE ? OR u.email LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if ($role !== '') {
    $where[] = 'u.role = ?';
    $params[] = $role;
}
if ($status !== '') {
    $where[] = 'u.status = ?';
    $params[] = $status;
}
$stmt = db()->prepare("SELECT u.*, i.name AS institution_name, i.status AS institution_status,
        b.nutrition_status, b.kelurahan
    FROM users u
    LEFT JOIN institutions i ON i.id = u.institution_id
    LEFT JOIN beneficiaries b ON b.user_id = u.id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY FIELD(u.status, 'pending', 'active', 'inactive'), u.created_at DESC");
$stmt->execute($params);
$users = $stmt->fetchAll();

$summary = db()->query("SELECT
        COUNT(*) AS total,
        SUM(status = 'active') AS active_count,
        SUM(status = 'pending') AS pending_count,
        SUM(role = 'beneficiary') AS beneficiary_count,
        SUM(role = 'donor') AS donor_count,
        SUM(role IN ('puskesmas','foodbank')) AS staff_count
    FROM users")->fetch() ?: [];

app_head('Akun Pengguna', 'Kelola akses akun penerima, donatur, dan admin', 'users.php', '<a class="btn btn-sm btn-secondary" href="' . url('admin/institutions.php') . '">' . icon('building') . 'Akun Lembaga</a>');
?>
<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Total akun', (string) ($summary['total'] ?? 0), ($summary['active_count'] ?? 0) . ' aktif', 'users'); ?>
  <?php stat_tile('Penerima', (string) ($summary['beneficiary_count'] ?? 0), 'Akun warga', 'user'); ?>
  <?php stat_tile('Donatur', (string) ($summary['donor_count'] ?? 0), 'Akun donatur', 'heart'); ?>
  <?php stat_tile('Staf lembaga', (string) ($summary['staff_count'] ?? 0), 'Puskesmas dan food bank', 'building'); ?>
</div>

<?php if ((int) ($summary['pending_count'] ?? 0) > 0): ?>
  <div class="notice notice-warning" style="margin-bottom:18px"><?= icon('alert') ?><span><?= (int) $summary['pending_count'] ?> akun berstatus menunggu. Akun lembaga baru dapat aktif setelah verifikasi lembaga disetujui.</span></div>
<?php endif; ?>

<div class="card">
  <div class="card-head">
    <div><h2>Daftar akun</h2><p>Menonaktifkan akun tidak menghapus riwayat pengajuan, donasi, atau distribusi.</p></div>
  </div>
  <div class="card-body">
    <form method="get" action="<?= url('admin/users.php') ?>" class="filter-bar">
      <div class="field">
        <label for="q">Pencarian</label>
        <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama atau email">
      </div>
      <div class="field">
        <label for="role">Peran</label>
        <select id="role" name="role">
          <option value="">Semua peran</option>
          <?php foreach ($validRoles as $item): ?>
            <option value="<?= e($item) ?>" <?= $role === $item ? 'selected' : '' ?>><?= e(role_label($item)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="status">Status</label>
        <select id="status" name="status">
          <option value="">Semua status</option>
          <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Aktif</option>
          <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Menunggu</option>
          <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
        </select>
      </div>
      <button class="btn btn-secondary" type="submit"><?= icon('search') ?>Filter</button>
      <?php if ($q !== '' || $role !== '' || $status !== ''): ?><a class="btn btn-ghost" href="<?= url('admin/users.php') ?>">Reset</a><?php endif; ?>
    </form>

    <?php if ($users === []): ?>
      <?php empty_state('Tidak ada akun pada filter ini', 'Ubah kata kunci atau filter peran dan status.', '<a class="btn btn-secondary" href="' . url('admin/users.php') . '">Reset filter</a>'); ?>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Pengguna</th><th>Peran</th><th>Lembaga / wilayah</th><th>Status</th><th>Terakhir masuk</th><th>Terdaftar</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($users as $row): ?>
              <tr>
                <td><span class="cell-main"><?= e($row['name']) ?></span><span class="cell-sub"><?= e($row['email']) ?></span></td>
                <td><?= e(role_label((string) $row['role'])) ?></td>
                <td>
                  <?php if ($row['institution_name']): ?>
                    <span class="cell-main"><?= e($row['institution_name']) ?></span>
                    <span class="cell-sub">Lembaga · <?= e(status_label((string) $row['institution_status'])) ?></span>
                  <?php elseif ($row['kelurahan']): ?>
                    <span class="cell-main"><?= e($row['kelurahan']) ?></span>
                    <span class="cell-sub"><?= badge((string) ($row['nutrition_status'] ?: 'unverified')) ?></span>
                  <?php else: ?>
                    <span class="muted">—</span>
                  <?php endif; ?>
                </td>
                <td><?= badge((string) $row['status']) ?></td>
                <td><?= $row['last_login_at'] ? tanggal($row['last_login_at'], true) : '<span class="muted">Belum pernah</span>' ?></td>
                <td><?= tanggal($row['created_at']) ?></td>
                <td class="text-right">
                  <?php if (in_array($row['role'], ['puskesmas', 'foodbank'], true)): ?>
                    <?php if (!empty($row['institution_id'])): ?>
                      <a class="btn btn-secondary btn-sm" href="<?= url('admin/institutions.php?id=' . (int) $row['institution_id']) ?>">Kelola lembaga</a>
                    <?php else: ?>
                      <span class="cell-sub">Lembaga belum terhubung</span>
                    <?php endif; ?>
                  <?php elseif ((int) $row['id'] === (int) $user['id']): ?>
                    <span class="cell-sub">Akun Anda</span>
                  <?php else: ?>
                    <form method="post" action="<?= url('admin/users.php') ?>" class="inline-form" data-confirm="<?= $row['status'] === 'active' ? 'Nonaktifkan akun ini? Pengguna tidak dapat masuk sampai diaktifkan kembali.' : 'Aktifkan kembali akun ini?' ?>">
                      <?= csrf_field() ?>
                      <input type="hidden" name="user_id" value="<?= (int) $row['id'] ?>">
                      <button class="btn <?= $row['status'] === 'active' ? 'btn-danger' : 'btn-secondary' ?> btn-sm" type="submit"><?= $row['status'] === 'active' ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                    </form>
                  <?php endif; ?>
                </td>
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
