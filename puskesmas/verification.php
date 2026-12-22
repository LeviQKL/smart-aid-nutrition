<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('puskesmas');

$user = auth_user();
$institutionId = (int) ($user['institution_id'] ?? 0);
$status = input('status', 'pending');
$validStatuses = ['pending', 'verified', 'rejected', 'scheduled', 'received', 'cancelled'];
if (!in_array($status, $validStatuses, true)) {
    $status = 'pending';
}

$summaryStmt = db()->prepare("SELECT status, COUNT(*) AS total FROM aid_requests WHERE puskesmas_id = ? GROUP BY status");
$summaryStmt->execute([$institutionId]);
$counts = [];
foreach ($summaryStmt->fetchAll() as $row) {
    $counts[$row['status']] = (int) $row['total'];
}

$stmt = db()->prepare("SELECT r.*, b.name, b.nik, b.kelurahan, b.kecamatan, b.nutrition_status,
        b.family_size AS beneficiary_family, b.address,
        (SELECT n.id FROM food_needs n WHERE n.aid_request_id = r.id LIMIT 1) AS need_id,
        (SELECT n.status FROM food_needs n WHERE n.aid_request_id = r.id LIMIT 1) AS need_status
    FROM aid_requests r
    JOIN beneficiaries b ON b.id = r.beneficiary_id
    WHERE r.puskesmas_id = ? AND r.status = ?
    ORDER BY FIELD(b.nutrition_status, 'severe', 'stunting', 'at_risk', 'normal', 'unverified'), r.created_at ASC");
$stmt->execute([$institutionId, $status]);
$requests = $stmt->fetchAll();

app_head('Verifikasi Pengajuan', 'Periksa kelayakan dan tentukan kebutuhan pangan', 'verification.php', '<a class="btn btn-sm btn-secondary" href="' . url('puskesmas/beneficiaries.php') . '">' . icon('users') . 'Data Penerima</a>');
?>
<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Menunggu', (string) ($counts['pending'] ?? 0), 'Belum diverifikasi', 'clock'); ?>
  <?php stat_tile('Terverifikasi', (string) ($counts['verified'] ?? 0), 'Kebutuhan sudah ditentukan', 'check'); ?>
  <?php stat_tile('Terjadwal', (string) ($counts['scheduled'] ?? 0), 'Sudah dicocokkan food bank', 'truck'); ?>
  <?php stat_tile('Ditolak', (string) ($counts['rejected'] ?? 0), 'Dengan catatan alasan', 'alert'); ?>
</div>

<div class="card">
  <div class="card-head">
    <div><h2>Pengajuan bantuan</h2><p>Hanya pengajuan dari penerima binaan puskesmas ini.</p></div>
    <form method="get" action="<?= url('puskesmas/verification.php') ?>" class="page-actions">
      <label class="sr-only" for="status">Status pengajuan</label>
      <select id="status" name="status" style="min-height:40px;width:auto">
        <?php foreach ($validStatuses as $item): ?>
          <option value="<?= e($item) ?>" <?= $status === $item ? 'selected' : '' ?>><?= e(status_label($item)) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-secondary btn-sm" type="submit">Tampilkan</button>
    </form>
  </div>
  <?php if ($requests === []): ?>
    <?php empty_state('Tidak ada pengajuan pada status ini', 'Pilih status lain atau tunggu pengajuan baru dari penerima binaan.', '<a class="btn btn-secondary" href="' . url('puskesmas/verification.php?status=pending') . '">Lihat antrean</a>'); ?>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Penerima</th><th>Diajukan</th><th>Status gizi</th><th>Prioritas</th><th>Status</th><th>Kebutuhan</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($requests as $request): ?>
            <tr>
              <td>
                <span class="cell-main"><?= e($request['name']) ?></span>
                <span class="cell-sub">NIK <?= e(substr((string) $request['nik'], 0, 4)) ?>••••<?= e(substr((string) $request['nik'], -4)) ?> · <?= (int) $request['beneficiary_family'] ?> anggota</span>
              </td>
              <td><?= tanggal($request['created_at'], true) ?></td>
              <td><?= badge((string) $request['nutrition_status']) ?></td>
              <td><?= $request['priority'] ? badge((string) $request['priority']) : '<span class="muted">—</span>' ?></td>
              <td><?= badge((string) $request['status']) ?></td>
              <td><?= $request['need_status'] ? badge((string) $request['need_status']) : '<span class="muted">Belum</span>' ?></td>
              <td class="text-right">
                <a class="<?= $request['status'] === 'pending' ? 'btn btn-secondary btn-sm' : 'icon-btn' ?>" href="<?= url('puskesmas/verify.php?id=' . (int) $request['id']) ?>"<?= $request['status'] === 'pending' ? '' : ' aria-label="Lihat pengajuan"' ?>>
                  <?= $request['status'] === 'pending' ? 'Verifikasi' : icon('eye') ?>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php
app_foot();
