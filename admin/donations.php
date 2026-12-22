<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('admin');

$type = input('type');
$status = input('status');
$q = input('q');
$donationId = input_int('id');
if (!in_array($type, ['food', 'fund'], true)) {
    $type = '';
}
if (!in_array($status, ['pending', 'verified', 'rejected'], true)) {
    $status = '';
}

$detail = null;
$detailItems = [];
$detailUsages = [];
$detailStock = [];
$detailDistributions = [];
if ($donationId > 0) {
    $detailStmt = db()->prepare('SELECT d.*, u.name AS donor_name, u.email AS donor_email, v.name AS verifier_name,
            f.amount, f.bank_name, f.sender_name, f.transfer_proof
        FROM donations d
        JOIN users u ON u.id = d.donor_id
        LEFT JOIN users v ON v.id = d.verified_by
        LEFT JOIN fund_donations f ON f.donation_id = d.id
        WHERE d.id = ? LIMIT 1');
    $detailStmt->execute([$donationId]);
    $detail = $detailStmt->fetch() ?: null;
    if (!$detail) {
        flash('error', 'Donasi tidak ditemukan.');
        redirect('admin/donations.php');
    }
    if ($detail['type'] === 'food') {
        $detailItems = donation_items($donationId);
    } else {
        $usageStmt = db()->prepare('SELECT * FROM fund_usages WHERE donation_id = ? ORDER BY created_at ASC');
        $usageStmt->execute([$donationId]);
        $detailUsages = $usageStmt->fetchAll();
    }
    $stockStmt = db()->prepare("SELECT s.*, f.name FROM food_stock s JOIN food_items f ON f.id = s.food_item_id
        WHERE s.donation_id = ? OR s.fund_usage_id IN (SELECT id FROM fund_usages WHERE donation_id = ?)
        ORDER BY s.created_at ASC");
    $stockStmt->execute([$donationId, $donationId]);
    $detailStock = $stockStmt->fetchAll();

    $distStmt = db()->prepare("SELECT DISTINCT d.*, b.kelurahan, b.kecamatan, n.priority
        FROM distributions d
        JOIN distribution_items di ON di.distribution_id = d.id
        JOIN food_stock s ON s.id = di.stock_id
        LEFT JOIN fund_usages fu ON fu.id = s.fund_usage_id
        JOIN aid_requests r ON r.id = d.aid_request_id
        JOIN beneficiaries b ON b.id = r.beneficiary_id
        JOIN food_needs n ON n.id = d.food_need_id
        WHERE s.donation_id = ? OR fu.donation_id = ?
        ORDER BY d.scheduled_date DESC");
    $distStmt->execute([$donationId, $donationId]);
    $detailDistributions = $distStmt->fetchAll();
}

$where = ['1 = 1'];
$params = [];
if ($type !== '') {
    $where[] = 'd.type = ?';
    $params[] = $type;
}
if ($status !== '') {
    $where[] = 'd.status = ?';
    $params[] = $status;
}
if ($q !== '') {
    $where[] = '(u.name LIKE ? OR u.email LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
$stmt = db()->prepare("SELECT d.*, u.name AS donor_name, u.email AS donor_email,
        v.name AS verifier_name,
        f.amount,
        (SELECT COUNT(*) FROM food_donation_items i WHERE i.donation_id = d.id) AS item_count,
        (SELECT COALESCE(SUM(i.qty), 0) FROM food_donation_items i WHERE i.donation_id = d.id) AS total_qty
    FROM donations d
    JOIN users u ON u.id = d.donor_id
    LEFT JOIN users v ON v.id = d.verified_by
    LEFT JOIN fund_donations f ON f.donation_id = d.id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY d.created_at DESC");
$stmt->execute($params);
$donations = $stmt->fetchAll();

$summary = db()->query("SELECT
        COUNT(*) AS total,
        SUM(type = 'food' AND status = 'verified') AS food_verified,
        SUM(type = 'fund' AND status = 'verified') AS fund_verified,
        SUM(status = 'pending') AS pending_count,
        SUM(status = 'rejected') AS rejected_count,
        COALESCE((SELECT SUM(f.amount) FROM donations d2 JOIN fund_donations f ON f.donation_id = d2.id WHERE d2.status = 'verified'), 0) AS fund_total
    FROM donations")->fetch() ?: [];

app_head('Aktivitas Donasi', 'Pantau donasi makanan dan dana lintas lembaga', 'donations.php');
?>
<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Total donasi', (string) ($summary['total'] ?? 0), ($summary['pending_count'] ?? 0) . ' menunggu verifikasi', 'heart'); ?>
  <?php stat_tile('Makanan terverifikasi', (string) ($summary['food_verified'] ?? 0), 'Masuk stok food bank', 'box'); ?>
  <?php stat_tile('Dana terverifikasi', rupiah((float) ($summary['fund_total'] ?? 0)), (int) ($summary['fund_verified'] ?? 0) . ' donasi', 'wallet'); ?>
  <?php stat_tile('Ditolak', (string) ($summary['rejected_count'] ?? 0), 'Dengan catatan', 'alert'); ?>
</div>

<?php if ($detail): ?>
  <div class="card" style="margin-bottom:20px">
    <div class="card-head">
      <div>
        <h2><?= e($detail['donor_name']) ?> · <?= e(donation_type_label((string) $detail['type'])) ?></h2>
        <p>Donasi #<?= str_pad((string) $detail['id'], 4, '0', STR_PAD_LEFT) ?> · <?= tanggal($detail['created_at'], true) ?></p>
      </div>
      <div class="page-actions"><?= badge((string) $detail['status']) ?><a class="btn btn-ghost btn-sm" href="<?= url('admin/donations.php') ?>">Tutup</a></div>
    </div>
    <div class="card-body">
      <div class="grid grid-2" style="gap:24px">
        <div>
          <dl class="detail-list">
            <div><dt>Donatur</dt><dd><?= e($detail['donor_name']) ?></dd></div>
            <div><dt>Email</dt><dd><?= e($detail['donor_email']) ?></dd></div>
            <div><dt>Jenis</dt><dd><?= e(donation_type_label((string) $detail['type'])) ?></dd></div>
            <div><dt>Status</dt><dd><?= badge((string) $detail['status']) ?></dd></div>
            <div><dt>Diverifikasi oleh</dt><dd><?= e($detail['verifier_name'] ?: '—') ?></dd></div>
            <div><dt>Waktu verifikasi</dt><dd><?= $detail['verified_at'] ? tanggal($detail['verified_at'], true) : '—' ?></dd></div>
            <?php if ($detail['type'] === 'fund'): ?>
              <div><dt>Nominal</dt><dd><?= e(rupiah((float) $detail['amount'])) ?></dd></div>
              <div><dt>Bank pengirim</dt><dd><?= e($detail['bank_name'] ?: '—') ?></dd></div>
              <div><dt>Nama pengirim</dt><dd><?= e($detail['sender_name'] ?: '—') ?></dd></div>
              <div><dt>Bukti transfer</dt><dd><?= $detail['transfer_proof'] ? '<a href="' . e(upload_url($detail['transfer_proof'])) . '" target="_blank" rel="noopener">Buka berkas</a>' : 'Tidak dilampirkan' ?></dd></div>
            <?php endif; ?>
            <?php if ($detail['note']): ?><div><dt>Catatan donatur</dt><dd><?= e($detail['note']) ?></dd></div><?php endif; ?>
            <?php if ($detail['rejection_note']): ?><div><dt>Catatan penolakan</dt><dd><?= e($detail['rejection_note']) ?></dd></div><?php endif; ?>
          </dl>
        </div>
        <div>
          <?php if ($detail['type'] === 'food'): ?>
            <p class="field-label" style="margin-bottom:8px">Item donasi</p>
            <div class="table-wrap">
              <table class="table">
                <thead><tr><th>Pangan</th><th>Jumlah</th><th>Kedaluwarsa</th><th>Kondisi</th></tr></thead>
                <tbody>
                  <?php foreach ($detailItems as $item): ?>
                    <tr><td class="cell-main"><?= e($item['name']) ?></td><td><?= e(qty_label($item['qty'], $item['unit'])) ?></td><td><?= $item['expiry_date'] ? tanggal($item['expiry_date']) : '—' ?></td><td><?= badge((string) $item['condition']) ?></td></tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php else: ?>
            <p class="field-label" style="margin-bottom:8px">Penggunaan dana</p>
            <?php if ($detailUsages === []): ?>
              <p class="small muted">Belum ada penggunaan dana.</p>
            <?php else: ?>
              <div class="kv-list">
                <?php foreach ($detailUsages as $usage): ?>
                  <div class="kv-row"><span><?= e($usage['description']) ?><span class="cell-sub"><?= tanggal($usage['created_at'], true) ?></span></span><strong><?= e(rupiah((float) $usage['amount'])) ?></strong></div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          <?php endif; ?>

          <p class="field-label" style="margin:18px 0 8px">Batch stok yang dihasilkan</p>
          <?php if ($detailStock === []): ?>
            <p class="small muted">Belum ada batch stok.</p>
          <?php else: ?>
            <div class="kv-list">
              <?php foreach ($detailStock as $batch): ?>
                <div class="kv-row"><span><?= e($batch['name']) ?> · <?= e(qty_label($batch['qty'], $batch['unit'])) ?></span><?= badge((string) $batch['status']) ?></div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <p class="field-label" style="margin:18px 0 8px">Penyaluran terkait</p>
      <?php if ($detailDistributions === []): ?>
        <p class="small muted" style="margin:0">Belum ada penyaluran yang memakai stok dari donasi ini.</p>
      <?php else: ?>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Jadwal</th><th>Wilayah</th><th>Prioritas</th><th>Status</th><th>Bukti</th></tr></thead>
            <tbody>
              <?php foreach ($detailDistributions as $distribution): ?>
                <tr>
                  <td class="cell-main"><?= tanggal($distribution['scheduled_date']) ?></td>
                  <td><?= e($distribution['kelurahan']) ?>, <?= e($distribution['kecamatan']) ?></td>
                  <td><?= badge((string) $distribution['priority']) ?></td>
                  <td><?= badge((string) $distribution['status']) ?></td>
                  <td><?= $distribution['proof_file'] ? '<a href="' . e(upload_url($distribution['proof_file'])) . '" target="_blank" rel="noopener">Lihat</a>' : '<span class="muted">—</span>' ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<div class="card">
  <div class="card-head"><div><h2>Daftar donasi</h2><p>Klik detail untuk melihat item, penggunaan dana, dan penyaluran terkait.</p></div></div>
  <div class="card-body">
    <form method="get" action="<?= url('admin/donations.php') ?>" class="filter-bar">
      <div class="field">
        <label for="q">Pencarian donatur</label>
        <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama atau email">
      </div>
      <div class="field">
        <label for="type">Jenis</label>
        <select id="type" name="type">
          <option value="">Semua jenis</option>
          <option value="food" <?= $type === 'food' ? 'selected' : '' ?>>Donasi Makanan</option>
          <option value="fund" <?= $type === 'fund' ? 'selected' : '' ?>>Donasi Dana</option>
        </select>
      </div>
      <div class="field">
        <label for="status">Status</label>
        <select id="status" name="status">
          <option value="">Semua status</option>
          <?php foreach (['pending', 'verified', 'rejected'] as $item): ?>
            <option value="<?= e($item) ?>" <?= $status === $item ? 'selected' : '' ?>><?= e(status_label($item)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button class="btn btn-secondary" type="submit"><?= icon('search') ?>Filter</button>
      <?php if ($q !== '' || $type !== '' || $status !== ''): ?><a class="btn btn-ghost" href="<?= url('admin/donations.php') ?>">Reset</a><?php endif; ?>
    </form>

    <?php if ($donations === []): ?>
      <?php empty_state('Tidak ada donasi pada filter ini', 'Ubah filter atau tunggu donasi baru dari donatur.', '<a class="btn btn-secondary" href="' . url('admin/donations.php') . '">Reset filter</a>'); ?>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Donatur</th><th>Jenis</th><th>Nilai</th><th>Status</th><th>Diverifikasi</th><th>Tanggal</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($donations as $donation): ?>
              <tr>
                <td><span class="cell-main"><?= e($donation['donor_name']) ?></span><span class="cell-sub"><?= e($donation['donor_email']) ?></span></td>
                <td><?= e(donation_type_label((string) $donation['type'])) ?></td>
                <td><?= $donation['type'] === 'fund' ? e(rupiah((float) $donation['amount'])) : (int) $donation['item_count'] . ' jenis / ' . e(number_id($donation['total_qty'])) . ' unit' ?></td>
                <td><?= badge((string) $donation['status']) ?></td>
                <td><?= e($donation['verifier_name'] ?: '—') ?></td>
                <td><?= tanggal($donation['created_at']) ?></td>
                <td class="text-right"><a class="btn btn-secondary btn-sm" href="<?= url('admin/donations.php?id=' . (int) $donation['id']) ?>">Detail</a></td>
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
