<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('donor');

$user = auth_user();
$type = input('type');
$status = input('status');
if (!in_array($type, ['food', 'fund'], true)) {
    $type = '';
}
if (!in_array($status, ['pending', 'verified', 'rejected'], true)) {
    $status = '';
}

$sql = "SELECT d.*, f.amount, f.bank_name, f.sender_name,
        (SELECT COUNT(*) FROM food_donation_items i WHERE i.donation_id = d.id) AS item_count,
        (SELECT COALESCE(SUM(i.qty), 0) FROM food_donation_items i WHERE i.donation_id = d.id) AS total_qty
    FROM donations d
    LEFT JOIN fund_donations f ON f.donation_id = d.id
    WHERE d.donor_id = ?";
$params = [$user['id']];
if ($type !== '') {
    $sql .= ' AND d.type = ?';
    $params[] = $type;
}
if ($status !== '') {
    $sql .= ' AND d.status = ?';
    $params[] = $status;
}
$sql .= ' ORDER BY d.created_at DESC';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$donations = $stmt->fetchAll();

$summary = ['pending' => 0, 'verified' => 0, 'rejected' => 0, 'fund' => 0.0];
foreach ($donations as $row) {
    $summary[$row['status']] = ($summary[$row['status']] ?? 0) + 1;
    if ($row['type'] === 'fund') {
        $summary['fund'] += (float) $row['amount'];
    }
}

app_head('Donasi Saya', 'Riwayat dan status seluruh donasi', 'donations.php', '<a class="btn btn-sm" href="' . url('donor/donate-food.php') . '">' . icon('plus') . 'Donasi Makanan</a>');
?>
<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Menunggu verifikasi', (string) $summary['pending'], 'Belum diperiksa food bank', 'clock'); ?>
  <?php stat_tile('Terverifikasi', (string) $summary['verified'], 'Masuk stok atau penggunaan dana', 'check'); ?>
  <?php stat_tile('Ditolak', (string) $summary['rejected'], 'Dengan alasan yang dapat dibaca', 'alert'); ?>
  <?php stat_tile('Total dana terverifikasi', rupiah($summary['fund']), 'Dari filter yang ditampilkan', 'wallet'); ?>
</div>

<div class="card">
  <div class="card-head">
    <div><h2>Daftar donasi</h2><p>Klik detail untuk melihat item, verifikasi, dan penyaluran terkait.</p></div>
    <form method="get" action="<?= url('donor/donations.php') ?>" class="page-actions">
      <label class="sr-only" for="type">Jenis donasi</label>
      <select id="type" name="type" style="min-height:40px;width:auto">
        <option value="">Semua jenis</option>
        <option value="food" <?= $type === 'food' ? 'selected' : '' ?>>Makanan</option>
        <option value="fund" <?= $type === 'fund' ? 'selected' : '' ?>>Dana</option>
      </select>
      <label class="sr-only" for="status">Status donasi</label>
      <select id="status" name="status" style="min-height:40px;width:auto">
        <option value="">Semua status</option>
        <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Menunggu</option>
        <option value="verified" <?= $status === 'verified' ? 'selected' : '' ?>>Terverifikasi</option>
        <option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>>Ditolak</option>
      </select>
      <button class="btn btn-secondary btn-sm" type="submit">Filter</button>
      <?php if ($type !== '' || $status !== ''): ?><a class="btn btn-ghost btn-sm" href="<?= url('donor/donations.php') ?>">Reset</a><?php endif; ?>
    </form>
  </div>
  <?php if ($donations === []): ?>
    <?php empty_state('Belum ada donasi pada filter ini', 'Coba ubah filter atau mulai donasi makanan untuk kebutuhan yang sedang terbuka.', '<a class="btn" href="' . url('donor/donate-food.php') . '">Donasi Makanan</a>'); ?>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Kode</th><th>Tanggal</th><th>Jenis</th><th>Ringkasan</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($donations as $donation): ?>
            <tr>
              <td><span class="cell-main">DON-<?= str_pad((string) $donation['id'], 4, '0', STR_PAD_LEFT) ?></span></td>
              <td><?= tanggal($donation['created_at']) ?></td>
              <td><?= e(donation_type_label((string) $donation['type'])) ?></td>
              <td>
                <?php if ($donation['type'] === 'fund'): ?>
                  <span class="cell-main"><?= rupiah($donation['amount']) ?></span>
                  <span class="cell-sub"><?= e($donation['bank_name'] ?: 'Transfer') ?> · <?= e($donation['sender_name'] ?: $user['name']) ?></span>
                <?php else: ?>
                  <span class="cell-main"><?= (int) $donation['item_count'] ?> jenis pangan</span>
                  <span class="cell-sub"><?= qty_label($donation['total_qty']) ?> total</span>
                <?php endif; ?>
              </td>
              <td><?= badge((string) $donation['status']) ?></td>
              <td class="text-right"><a class="btn btn-secondary btn-sm" href="<?= url('donor/donation-detail.php?id=' . (int) $donation['id']) ?>">Detail</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php
app_foot();
