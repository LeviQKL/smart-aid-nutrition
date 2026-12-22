<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('foodbank');

$year = input_int('year', (int) date('Y'));
if ($year < 2020 || $year > (int) date('Y') + 1) {
    $year = (int) date('Y');
}

$donationStmt = db()->prepare("SELECT DATE_FORMAT(d.created_at, '%Y-%m') AS ym,
        COUNT(*) AS donation_count,
        SUM(d.type = 'food') AS food_count,
        SUM(d.type = 'fund') AS fund_count,
        COALESCE(SUM(CASE WHEN d.type = 'fund' THEN f.amount ELSE 0 END), 0) AS fund_amount
    FROM donations d
    LEFT JOIN fund_donations f ON f.donation_id = d.id
    WHERE d.status = 'verified' AND YEAR(d.created_at) = ?
    GROUP BY ym ORDER BY ym");
$donationStmt->execute([$year]);
$donationMonths = [];
foreach ($donationStmt->fetchAll() as $row) {
    $donationMonths[$row['ym']] = $row;
}

$distributionStmt = db()->prepare("SELECT DATE_FORMAT(d.created_at, '%Y-%m') AS ym,
        COUNT(*) AS total,
        SUM(d.status = 'delivered') AS delivered,
        SUM(d.status = 'received') AS received,
        SUM(d.status = 'cancelled') AS cancelled,
        COUNT(DISTINCT r.beneficiary_id) AS beneficiaries
    FROM distributions d
    JOIN aid_requests r ON r.id = d.aid_request_id
    WHERE YEAR(d.created_at) = ?
    GROUP BY ym ORDER BY ym");
$distributionStmt->execute([$year]);
$distributionMonths = [];
foreach ($distributionStmt->fetchAll() as $row) {
    $distributionMonths[$row['ym']] = $row;
}

$categoryStmt = db()->prepare("SELECT f.category, COUNT(DISTINCT d.id) AS distribution_count, COUNT(DISTINCT f.id) AS item_count, COALESCE(SUM(di.qty), 0) AS total_qty
    FROM distribution_items di
    JOIN distributions d ON d.id = di.distribution_id
    JOIN food_items f ON f.id = di.food_item_id
    WHERE d.status IN ('delivered','received') AND YEAR(d.created_at) = ?
    GROUP BY f.category ORDER BY total_qty DESC");
$categoryStmt->execute([$year]);
$categories = $categoryStmt->fetchAll();

$summary = db()->prepare("SELECT
        (SELECT COUNT(*) FROM distributions WHERE YEAR(created_at) = ? AND status = 'received') AS received_count,
        (SELECT COUNT(DISTINCT r.beneficiary_id) FROM distributions d JOIN aid_requests r ON r.id = d.aid_request_id
            WHERE YEAR(d.created_at) = ? AND d.status = 'received') AS beneficiaries_served,
        (SELECT COUNT(*) FROM donations WHERE YEAR(created_at) = ? AND status = 'verified') AS verified_donations,
        (SELECT COALESCE(SUM(f.amount), 0) FROM donations d JOIN fund_donations f ON f.donation_id = d.id
            WHERE YEAR(d.created_at) = ? AND d.status = 'verified') AS fund_total,
        (SELECT COALESCE(SUM(fu.amount), 0) FROM fund_usages fu WHERE YEAR(fu.created_at) = ?) AS fund_used");
$summary->execute([$year, $year, $year, $year, $year]);
$totals = $summary->fetch() ?: [];

$months = [];
for ($m = 1; $m <= 12; $m++) {
    $key = sprintf('%04d-%02d', $year, $m);
    $months[$key] = [
        'label' => ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'][$m - 1] . ' ' . $year,
        'donations' => (int) ($donationMonths[$key]['donation_count'] ?? 0),
        'food' => (int) ($donationMonths[$key]['food_count'] ?? 0),
        'fund' => (int) ($donationMonths[$key]['fund_count'] ?? 0),
        'fund_amount' => (float) ($donationMonths[$key]['fund_amount'] ?? 0),
        'distributions' => (int) ($distributionMonths[$key]['total'] ?? 0),
        'received' => (int) ($distributionMonths[$key]['received'] ?? 0),
        'cancelled' => (int) ($distributionMonths[$key]['cancelled'] ?? 0),
    ];
}

app_head('Laporan Food Bank', 'Rekap donasi, penyaluran, dan pangan tersalurkan tahun ' . $year, 'reports.php', '<button class="btn btn-sm btn-secondary" type="button" data-print>' . icon('printer') . 'Cetak Laporan</button>');
?>
<div class="filter-bar" style="justify-content:space-between">
  <form method="get" action="<?= url('foodbank/reports.php') ?>" class="page-actions">
    <label class="sr-only" for="year">Tahun laporan</label>
    <select id="year" name="year" style="min-height:40px;width:auto">
      <?php for ($y = (int) date('Y'); $y >= 2024; $y--): ?>
        <option value="<?= $y ?>" <?= $year === $y ? 'selected' : '' ?>><?= $y ?></option>
      <?php endfor; ?>
    </select>
    <button class="btn btn-secondary btn-sm" type="submit">Tampilkan</button>
  </form>
  <p class="help" style="margin:0">Laporan dihitung dari data yang tercatat di sistem, bukan estimasi.</p>
</div>

<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Penerima terlayani', (string) ($totals['beneficiaries_served'] ?? 0), ($totals['received_count'] ?? 0) . ' penyaluran diterima', 'users'); ?>
  <?php stat_tile('Donasi terverifikasi', (string) ($totals['verified_donations'] ?? 0), 'Makanan dan dana', 'heart'); ?>
  <?php stat_tile('Dana masuk', rupiah((float) ($totals['fund_total'] ?? 0)), 'Donasi dana terverifikasi', 'wallet'); ?>
  <?php stat_tile('Dana digunakan', rupiah((float) ($totals['fund_used'] ?? 0)), 'Pengadaan pangan tercatat', 'receipt'); ?>
</div>

<div class="card">
  <div class="card-head"><div><h2>Rekap bulanan</h2><p>Donasi terverifikasi dan status penyaluran per bulan.</p></div></div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Bulan</th><th>Donasi</th><th>Makanan</th><th>Dana</th><th>Nominal dana</th><th>Distribusi</th><th>Diterima</th><th>Dibatalkan</th></tr></thead>
      <tbody>
        <?php foreach ($months as $month): ?>
          <tr>
            <td class="cell-main"><?= e($month['label']) ?></td>
            <td><?= (int) $month['donations'] ?></td>
            <td><?= (int) $month['food'] ?></td>
            <td><?= (int) $month['fund'] ?></td>
            <td><?= e(rupiah($month['fund_amount'])) ?></td>
            <td><?= (int) $month['distributions'] ?></td>
            <td><?= (int) $month['received'] ?></td>
            <td><?= (int) $month['cancelled'] ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card-foot">
    <p class="help" style="margin:0">Donasi dihitung dari tanggal dibuat; penyaluran dihitung dari tanggal jadwal dibuat.</p>
  </div>
</div>

<div class="two-col" style="margin-top:20px">
  <div class="card">
    <div class="card-head"><h2>Pangan tersalurkan per kategori</h2></div>
    <div class="card-body">
      <?php if ($categories === []): ?>
        <p class="small muted" style="margin:0">Belum ada penyaluran terkirim atau diterima pada <?= $year ?>.</p>
      <?php else: ?>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Kategori</th><th>Jenis pangan</th><th>Total jumlah</th><th>Penyaluran</th></tr></thead>
            <tbody>
              <?php foreach ($categories as $category): ?>
                <tr>
                  <td class="cell-main"><?= e(ucfirst($category['category'] === 'mpasi' ? 'MPASI' : $category['category'])) ?></td>
                  <td><?= (int) $category['item_count'] ?></td>
                  <td><?= e(number_id($category['total_qty'])) ?> unit</td>
                  <td><?= (int) $category['distribution_count'] ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <p class="help" style="margin:12px 0 0">Unit menjumlahkan satuan berbeda (kg, kotak, ikat); gunakan sebagai indikasi volume, bukan berat total.</p>
      <?php endif; ?>
    </div>
  </div>

  <div class="card">
    <div class="card-head"><h2>Catatan metode</h2></div>
    <div class="card-body">
      <ul class="list-clean">
        <li><?= icon('check') ?><span>Laporan hanya memuat donasi yang sudah diverifikasi food bank.</span></li>
        <li><?= icon('check') ?><span>Penyaluran diterima berarti penerima sudah mengonfirmasi lewat akun.</span></li>
        <li><?= icon('check') ?><span>Dana digunakan berasal dari catatan penggunaan dengan atau tanpa bukti nota.</span></li>
        <li><?= icon('check') ?><span>Data pribadi penerima tidak dicantumkan dalam laporan ini.</span></li>
      </ul>
      <p class="help" style="margin:16px 0 0">Gunakan tombol cetak untuk menyimpan laporan sebagai PDF melalui dialog cetak peramban.</p>
    </div>
  </div>
</div>
<?php
app_foot();
