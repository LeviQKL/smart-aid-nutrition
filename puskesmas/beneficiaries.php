<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('puskesmas');

$user = auth_user();
$institutionId = (int) ($user['institution_id'] ?? 0);
$q = input('q');
$nutrition = input('nutrition');
$verification = input('verification');
$validNutrition = ['unverified', 'normal', 'at_risk', 'stunting', 'severe'];

if (!in_array($nutrition, $validNutrition, true)) {
    $nutrition = '';
}
if (!in_array($verification, ['verified', 'unverified'], true)) {
    $verification = '';
}

$where = ['b.puskesmas_id = ?'];
$params = [$institutionId];
if ($q !== '') {
    $where[] = '(b.name LIKE ? OR b.nik LIKE ? OR b.kelurahan LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if ($nutrition !== '') {
    $where[] = 'b.nutrition_status = ?';
    $params[] = $nutrition;
}
if ($verification === 'verified') {
    $where[] = 'b.verified_at IS NOT NULL';
} elseif ($verification === 'unverified') {
    $where[] = 'b.verified_at IS NULL';
}

$sql = "SELECT b.*, u.email,
        (SELECT COUNT(*) FROM aid_requests r WHERE r.beneficiary_id = b.id) AS request_count,
        (SELECT r.status FROM aid_requests r WHERE r.beneficiary_id = b.id ORDER BY r.created_at DESC LIMIT 1) AS last_request_status,
        (SELECT r.created_at FROM aid_requests r WHERE r.beneficiary_id = b.id ORDER BY r.created_at DESC LIMIT 1) AS last_request_at
    FROM beneficiaries b
    LEFT JOIN users u ON u.id = b.user_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY b.created_at DESC";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$beneficiaries = $stmt->fetchAll();

$summaryStmt = db()->prepare("SELECT
        COUNT(*) AS total,
        SUM(verified_at IS NOT NULL) AS verified,
        SUM(nutrition_status IN ('stunting','severe')) AS high_risk,
        SUM(nutrition_status = 'unverified') AS unverified
    FROM beneficiaries WHERE puskesmas_id = ?");
$summaryStmt->execute([$institutionId]);
$summary = $summaryStmt->fetch() ?: [];

app_head('Data Penerima', 'Warga binaan puskesmas dan status verifikasinya', 'beneficiaries.php', '<a class="btn btn-sm" href="' . url('puskesmas/add-beneficiary.php') . '">' . icon('plus') . 'Tambah Penerima</a>');
?>
<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Total penerima', (string) ($summary['total'] ?? 0), 'Terdaftar di puskesmas ini', 'users'); ?>
  <?php stat_tile('Terverifikasi', (string) ($summary['verified'] ?? 0), 'Identitas sudah diperiksa', 'check'); ?>
  <?php stat_tile('Risiko tinggi', (string) ($summary['high_risk'] ?? 0), 'Stunting atau gizi buruk', 'alert'); ?>
  <?php stat_tile('Belum terverifikasi', (string) ($summary['unverified'] ?? 0), 'Perlu pemeriksaan', 'clock'); ?>
</div>

<div class="card">
  <div class="card-head">
    <div><h2>Daftar penerima bantuan</h2><p>Cari berdasarkan nama, NIK, atau kelurahan.</p></div>
  </div>
  <div class="card-body">
    <form method="get" action="<?= url('puskesmas/beneficiaries.php') ?>" class="filter-bar">
      <div class="field">
        <label for="q">Pencarian</label>
        <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama, NIK, kelurahan">
      </div>
      <div class="field">
        <label for="nutrition">Status gizi</label>
        <select id="nutrition" name="nutrition">
          <option value="">Semua status</option>
          <?php foreach ($validNutrition as $item): ?>
            <option value="<?= e($item) ?>" <?= $nutrition === $item ? 'selected' : '' ?>><?= e(status_label($item)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="verification">Verifikasi</label>
        <select id="verification" name="verification">
          <option value="">Semua</option>
          <option value="verified" <?= $verification === 'verified' ? 'selected' : '' ?>>Terverifikasi</option>
          <option value="unverified" <?= $verification === 'unverified' ? 'selected' : '' ?>>Belum terverifikasi</option>
        </select>
      </div>
      <button class="btn btn-secondary" type="submit"><?= icon('search') ?>Filter</button>
      <?php if ($q !== '' || $nutrition !== '' || $verification !== ''): ?>
        <a class="btn btn-ghost" href="<?= url('puskesmas/beneficiaries.php') ?>">Reset</a>
      <?php endif; ?>
    </form>

    <?php if ($beneficiaries === []): ?>
      <?php empty_state('Tidak ada penerima', 'Ubah kata kunci atau tambahkan warga yang belum memiliki akses website.', '<a class="btn" href="' . url('puskesmas/add-beneficiary.php') . '">Tambah Penerima</a>'); ?>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Penerima</th><th>Wilayah</th><th>Keluarga</th><th>Status gizi</th><th>Verifikasi</th><th>Pengajuan</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($beneficiaries as $beneficiary): ?>
              <tr>
                <td>
                  <span class="cell-main"><?= e($beneficiary['name']) ?></span>
                  <span class="cell-sub">NIK <?= e($beneficiary['nik']) ?></span>
                </td>
                <td><span class="cell-main"><?= e($beneficiary['kelurahan']) ?></span><span class="cell-sub"><?= e($beneficiary['kecamatan']) ?></span></td>
                <td><?= (int) $beneficiary['family_size'] ?> orang</td>
                <td><?= badge((string) $beneficiary['nutrition_status']) ?></td>
                <td><?= $beneficiary['verified_at'] ? badge('verified', 'Terverifikasi') : badge('pending', 'Belum') ?></td>
                <td>
                  <span class="cell-main"><?= (int) $beneficiary['request_count'] ?> kali</span>
                  <span class="cell-sub"><?= $beneficiary['last_request_status'] ? status_label((string) $beneficiary['last_request_status']) . ' · ' . tanggal($beneficiary['last_request_at']) : 'Belum ada' ?></span>
                </td>
                <td class="text-right"><a class="btn btn-secondary btn-sm" href="<?= url('puskesmas/beneficiary-detail.php?id=' . (int) $beneficiary['id']) ?>">Detail</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="help" style="margin:14px 0 0">Data penerima hanya dapat diakses puskesmas pendamping dan admin. Donatur tidak melihat nama, NIK, atau alamat lengkap.</p>
    <?php endif; ?>
  </div>
</div>
<?php
app_foot();
