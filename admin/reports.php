<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('admin');

$year = input_int('year', (int) date('Y'));
if ($year < 2020 || $year > (int) date('Y') + 1) {
    $year = (int) date('Y');
}

$userMonths = db()->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS total,
        SUM(role = 'beneficiary') AS beneficiaries, SUM(role = 'donor') AS donors
    FROM users WHERE YEAR(created_at) = ? GROUP BY ym");
$userMonths->execute([$year]);
$usersByMonth = [];
foreach ($userMonths->fetchAll() as $row) {
    $usersByMonth[$row['ym']] = $row;
}

$requestMonths = db()->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS total,
        SUM(status = 'received') AS received, SUM(status = 'rejected') AS rejected, SUM(status = 'pending') AS pending_count
    FROM aid_requests WHERE YEAR(created_at) = ? GROUP BY ym");
$requestMonths->execute([$year]);
$requestsByMonth = [];
foreach ($requestMonths->fetchAll() as $row) {
    $requestsByMonth[$row['ym']] = $row;
}

$donationMonths = db()->prepare("SELECT DATE_FORMAT(d.created_at, '%Y-%m') AS ym, COUNT(*) AS total,
        SUM(d.type = 'food') AS food_count, SUM(d.type = 'fund') AS fund_count,
        COALESCE(SUM(CASE WHEN d.type = 'fund' THEN f.amount ELSE 0 END), 0) AS fund_amount
    FROM donations d LEFT JOIN fund_donations f ON f.donation_id = d.id
    WHERE d.status = 'verified' AND YEAR(d.created_at) = ? GROUP BY ym");
$donationMonths->execute([$year]);
$donationsByMonth = [];
foreach ($donationMonths->fetchAll() as $row) {
    $donationsByMonth[$row['ym']] = $row;
}

$distributionMonths = db()->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS total,
        SUM(status = 'received') AS received, SUM(status = 'cancelled') AS cancelled
    FROM distributions WHERE YEAR(created_at) = ? GROUP BY ym");
$distributionMonths->execute([$year]);
$distributionsByMonth = [];
foreach ($distributionMonths->fetchAll() as $row) {
    $distributionsByMonth[$row['ym']] = $row;
}

$summary = db()->prepare("SELECT
        (SELECT COUNT(*) FROM users WHERE YEAR(created_at) = ?) AS new_users,
        (SELECT COUNT(*) FROM beneficiaries WHERE verified_at IS NOT NULL) AS verified_beneficiaries,
        (SELECT COUNT(*) FROM aid_requests WHERE YEAR(created_at) = ?) AS requests_total,
        (SELECT COUNT(*) FROM aid_requests WHERE YEAR(created_at) = ? AND status = 'received') AS requests_received,
        (SELECT COUNT(*) FROM donations WHERE YEAR(created_at) = ? AND status = 'verified') AS verified_donations,
        (SELECT COUNT(*) FROM distributions WHERE YEAR(created_at) = ? AND status = 'received') AS distributions_received,
        (SELECT COALESCE(SUM(di.qty), 0) FROM distribution_items di
            JOIN distributions d ON d.id = di.distribution_id
            WHERE YEAR(d.created_at) = ? AND d.status IN ('delivered','received')) AS units_distributed");
$summary->execute(array_fill(0, 6, $year));
$totals = $summary->fetch() ?: [];

$statusCounts = db()->query("SELECT status, COUNT(*) AS total FROM aid_requests GROUP BY status")->fetchAll();
$requestStatus = [];
foreach ($statusCounts as $row) {
    $requestStatus[$row['status']] = (int) $row['total'];
}

$roleCounts = db()->query("SELECT role, COUNT(*) AS total FROM users WHERE status = 'active' GROUP BY role")->fetchAll();
$activeRoles = [];
foreach ($roleCounts as $row) {
    $activeRoles[$row['role']] = (int) $row['total'];
}

$activity = db()->query("SELECT a.*, u.name AS user_name, u.role
    FROM activity_log a LEFT JOIN users u ON u.id = a.user_id
    ORDER BY a.created_at DESC, a.id DESC LIMIT 40")->fetchAll();

$months = [];
for ($m = 1; $m <= 12; $m++) {
    $key = sprintf('%04d-%02d', $year, $m);
    $months[$key] = [
        'label' => ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'][$m - 1] . ' ' . $year,
        'users' => (int) ($usersByMonth[$key]['total'] ?? 0),
        'requests' => (int) ($requestsByMonth[$key]['total'] ?? 0),
        'received' => (int) ($requestsByMonth[$key]['received'] ?? 0),
        'donations' => (int) ($donationsByMonth[$key]['total'] ?? 0),
        'fund_amount' => (float) ($donationsByMonth[$key]['fund_amount'] ?? 0),
        'distributions' => (int) ($distributionsByMonth[$key]['total'] ?? 0),
        'distributed_received' => (int) ($distributionsByMonth[$key]['received'] ?? 0),
    ];
}

app_head('Laporan Sistem', 'Rekap pengguna, pengajuan, donasi, dan penyaluran tahun ' . $year, 'reports.php', '<button class="btn btn-sm btn-secondary" type="button" data-print>' . icon('printer') . 'Cetak Laporan</button>');
?>
<div class="filter-bar" style="justify-content:space-between">
  <form method="get" action="<?= url('admin/reports.php') ?>" class="page-actions">
    <label class="sr-only" for="year">Tahun laporan</label>
    <select id="year" name="year" style="min-height:40px;width:auto">
      <?php for ($y = (int) date('Y'); $y >= 2024; $y--): ?>
        <option value="<?= $y ?>" <?= $year === $y ? 'selected' : '' ?>><?= $y ?></option>
      <?php endfor; ?>
    </select>
    <button class="btn btn-secondary btn-sm" type="submit">Tampilkan</button>
  </form>
  <p class="help" style="margin:0">Angka dihitung langsung dari transaksi yang tercatat.</p>
</div>

<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Pengguna baru', (string) ($totals['new_users'] ?? 0), 'Terdaftar tahun ' . $year, 'users'); ?>
  <?php stat_tile('Penerima terverifikasi', (string) ($totals['verified_beneficiaries'] ?? 0), 'Seluruh periode', 'user'); ?>
  <?php stat_tile('Pengajuan diterima', (string) ($totals['requests_received'] ?? 0), 'Dari ' . ($totals['requests_total'] ?? 0) . ' pengajuan', 'file'); ?>
  <?php stat_tile('Donasi terverifikasi', (string) ($totals['verified_donations'] ?? 0), 'Makanan dan dana', 'heart'); ?>
  <?php stat_tile('Penyaluran diterima', (string) ($totals['distributions_received'] ?? 0), number_id($totals['units_distributed'] ?? 0) . ' unit tersalurkan', 'truck'); ?>
</div>

<div class="card">
  <div class="card-head"><div><h2>Rekap bulanan</h2><p>Pengguna baru, pengajuan, donasi terverifikasi, dan distribusi.</p></div></div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Bulan</th><th>Pengguna baru</th><th>Pengajuan</th><th>Diterima</th><th>Donasi</th><th>Nominal dana</th><th>Distribusi</th><th>Distribusi diterima</th></tr></thead>
      <tbody>
        <?php foreach ($months as $month): ?>
          <tr>
            <td class="cell-main"><?= e($month['label']) ?></td>
            <td><?= (int) $month['users'] ?></td>
            <td><?= (int) $month['requests'] ?></td>
            <td><?= (int) $month['received'] ?></td>
            <td><?= (int) $month['donations'] ?></td>
            <td><?= e(rupiah($month['fund_amount'])) ?></td>
            <td><?= (int) $month['distributions'] ?></td>
            <td><?= (int) $month['distributed_received'] ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="two-col" style="margin-top:20px">
  <div class="card">
    <div class="card-head"><h2>Status pengajuan saat ini</h2></div>
    <div class="card-body">
      <div class="kv-list">
        <?php foreach (['pending', 'verified', 'scheduled', 'received', 'rejected', 'cancelled'] as $item): ?>
          <div class="kv-row"><span><?= e(status_label($item)) ?></span><strong><?= (int) ($requestStatus[$item] ?? 0) ?></strong></div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-head"><h2>Akun aktif per peran</h2></div>
    <div class="card-body">
      <div class="kv-list">
        <?php foreach (['beneficiary', 'donor', 'puskesmas', 'foodbank', 'admin'] as $item): ?>
          <div class="kv-row"><span><?= e(role_label($item)) ?></span><strong><?= (int) ($activeRoles[$item] ?? 0) ?></strong></div>
        <?php endforeach; ?>
      </div>
      <p class="help" style="margin:14px 0 0">Akun nonaktif tidak dihitung dan tidak dapat masuk ke sistem.</p>
    </div>
  </div>
</div>

<div class="card" style="margin-top:20px">
  <div class="card-head"><div><h2>Jejak aktivitas terbaru</h2><p>Empat puluh tindakan terakhir lintas peran dan lembaga.</p></div></div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aksi</th><th>Deskripsi</th></tr></thead>
      <tbody>
        <?php if ($activity === []): ?>
          <tr><td colspan="4"><span class="muted">Belum ada aktivitas.</span></td></tr>
        <?php else: ?>
          <?php foreach ($activity as $entry): ?>
            <tr>
              <td><?= tanggal($entry['created_at'], true) ?></td>
              <td><span class="cell-main"><?= e($entry['user_name'] ?: 'Sistem') ?></span><span class="cell-sub"><?= $entry['role'] ? e(role_label((string) $entry['role'])) : '—' ?></span></td>
              <td><code><?= e($entry['action']) ?></code></td>
              <td><?= e($entry['description'] ?: '—') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php
app_foot();
