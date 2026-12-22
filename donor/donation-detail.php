<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('donor');

$user = auth_user();
$donationId = input_int('id');
$stmt = db()->prepare('SELECT d.*, f.amount, f.bank_name, f.sender_name, f.transfer_proof
    FROM donations d LEFT JOIN fund_donations f ON f.donation_id = d.id
    WHERE d.id = ? AND d.donor_id = ? LIMIT 1');
$stmt->execute([$donationId, $user['id']]);
$donation = $stmt->fetch();

if (!$donation) {
    flash('error', 'Donasi tidak ditemukan pada akun Anda.');
    redirect('donor/donations.php');
}

$foodItems = $donation['type'] === 'food' ? donation_items((int) $donation['id']) : [];
$usages = [];
if ($donation['type'] === 'fund') {
    $stmt = db()->prepare('SELECT * FROM fund_usages WHERE donation_id = ? ORDER BY created_at DESC');
    $stmt->execute([$donation['id']]);
    $usages = $stmt->fetchAll();
}

$stockStmt = db()->prepare("SELECT s.*, f.name FROM food_stock s JOIN food_items f ON f.id = s.food_item_id
    WHERE s.donation_id = ? OR s.fund_usage_id IN (SELECT id FROM fund_usages WHERE donation_id = ?)
    ORDER BY s.created_at DESC");
$stockStmt->execute([$donation['id'], $donation['id']]);
$stockBatches = $stockStmt->fetchAll();

$distStmt = db()->prepare("SELECT DISTINCT dist.*, b.kelurahan, b.kecamatan
    FROM distributions dist
    JOIN distribution_items di ON di.distribution_id = dist.id
    JOIN food_stock s ON s.id = di.stock_id
    LEFT JOIN fund_usages fu ON fu.id = s.fund_usage_id
    LEFT JOIN aid_requests r ON r.id = dist.aid_request_id
    LEFT JOIN beneficiaries b ON b.id = r.beneficiary_id
    WHERE s.donation_id = ? OR fu.donation_id = ?
    ORDER BY dist.scheduled_date DESC");
$distStmt->execute([$donation['id'], $donation['id']]);
$distributions = $distStmt->fetchAll();

app_head('Detail Donasi', 'DON-' . str_pad((string) $donation['id'], 4, '0', STR_PAD_LEFT), 'donations.php', '<a class="btn btn-sm btn-secondary" href="' . url('donor/donations.php') . '">Kembali</a>');
?>
<div class="status-panel" style="margin-bottom:20px">
  <span class="status-icon"><?= icon($donation['type'] === 'fund' ? 'hand-coins' : 'box') ?></span>
  <div>
    <div class="page-actions" style="margin-bottom:4px"><?= badge((string) $donation['status']) ?><span class="small muted"><?= tanggal($donation['created_at'], true) ?></span></div>
    <h2><?= e(donation_type_label((string) $donation['type'])) ?> · DON-<?= str_pad((string) $donation['id'], 4, '0', STR_PAD_LEFT) ?></h2>
    <p><?= $donation['type'] === 'fund' ? 'Dana untuk pengadaan pangan oleh food bank.' : 'Makanan yang diperiksa sebelum masuk stok food bank.' ?></p>
  </div>
</div>

<?php if ($donation['status'] === 'rejected'): ?>
  <div class="notice notice-danger" style="margin-bottom:18px"><?= icon('alert') ?><span>Donasi ditolak: <?= e($donation['rejection_note'] ?: 'Tidak memenuhi standar kelayakan.') ?></span></div>
<?php elseif ($donation['status'] === 'pending'): ?>
  <div class="notice notice-warning" style="margin-bottom:18px"><?= icon('clock') ?><span>Donasi menunggu verifikasi food bank. Anda dapat memantau status di halaman ini.</span></div>
<?php else: ?>
  <div class="notice notice-success" style="margin-bottom:18px"><?= icon('check') ?><span>Donasi terverifikasi food bank pada <?= tanggal($donation['verified_at'], true) ?>.</span></div>
<?php endif; ?>

<div class="two-col">
  <div>
    <?php if ($donation['type'] === 'food'): ?>
      <div class="card">
        <div class="card-head"><h2>Item donasi makanan</h2></div>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Pangan</th><th>Jumlah</th><th>Kedaluwarsa</th><th>Kondisi</th></tr></thead>
            <tbody>
              <?php foreach ($foodItems as $item): ?>
                <tr>
                  <td class="cell-main"><?= e($item['name']) ?></td>
                  <td><?= e(qty_label($item['qty'], $item['unit'])) ?></td>
                  <td><?= $item['expiry_date'] ? tanggal($item['expiry_date']) : '<span class="muted">—</span>' ?></td>
                  <td><?= badge((string) $item['condition']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if ($donation['note']): ?><div class="card-foot"><p class="small" style="margin:0">Catatan: <?= e($donation['note']) ?></p></div><?php endif; ?>
      </div>
    <?php else: ?>
      <div class="card">
        <div class="card-head"><h2>Rincian donasi dana</h2></div>
        <div class="card-body">
          <dl class="detail-list">
            <div><dt>Nominal</dt><dd style="font-size:1.25rem;font-weight:800"><?= rupiah($donation['amount']) ?></dd></div>
            <div><dt>Bank pengirim</dt><dd><?= e($donation['bank_name'] ?: '—') ?></dd></div>
            <div><dt>Nama pengirim</dt><dd><?= e($donation['sender_name'] ?: '—') ?></dd></div>
            <div><dt>Bukti transfer</dt><dd><?= $donation['transfer_proof'] ? '<a href="' . e(upload_url($donation['transfer_proof'])) . '" target="_blank" rel="noopener">Buka berkas</a>' : 'Tidak dilampirkan' ?></dd></div>
            <?php if ($donation['note']): ?><div style="grid-column:1/-1"><dt>Catatan</dt><dd><?= e($donation['note']) ?></dd></div><?php endif; ?>
          </dl>
        </div>
      </div>

      <div class="card">
        <div class="card-head"><h2>Penggunaan dana</h2></div>
        <?php if ($usages === []): ?>
          <div class="card-body"><p class="small muted" style="margin:0">Belum ada pencatatan penggunaan dana. Food bank mencatat pembelian pangan beserta bukti setelah dana digunakan.</p></div>
        <?php else: ?>
          <div class="table-wrap">
            <table class="table">
              <thead><tr><th>Deskripsi</th><th>Nominal</th><th>Tanggal</th><th>Bukti</th></tr></thead>
              <tbody>
                <?php foreach ($usages as $usage): ?>
                  <tr>
                    <td class="cell-main"><?= e($usage['description']) ?></td>
                    <td><?= rupiah($usage['amount']) ?></td>
                    <td><?= tanggal($usage['created_at']) ?></td>
                    <td><?= $usage['receipt_file'] ? '<a href="' . e(upload_url($usage['receipt_file'])) . '" target="_blank" rel="noopener">Lihat</a>' : '<span class="muted">—</span>' ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <div class="card">
      <div class="card-head"><h2>Penyaluran terkait</h2></div>
      <?php if ($distributions === []): ?>
        <div class="card-body"><p class="small muted" style="margin:0">Belum ada penyaluran yang dapat ditelusuri ke donasi ini. Bukti akan muncul setelah stok dari donasi Anda disalurkan.</p></div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Wilayah</th><th>Jadwal</th><th>Status</th><th>Bukti</th></tr></thead>
            <tbody>
              <?php foreach ($distributions as $distribution): ?>
                <tr>
                  <td class="cell-main"><?= e($distribution['kelurahan'] ?: '—') ?><span class="cell-sub"><?= e($distribution['kecamatan'] ?: '') ?></span></td>
                  <td><?= tanggal($distribution['scheduled_date']) ?></td>
                  <td><?= badge((string) $distribution['status']) ?></td>
                  <td><?= $distribution['proof_file'] ? '<a href="' . e(upload_url($distribution['proof_file'])) . '" target="_blank" rel="noopener">Buka bukti</a>' : '<span class="muted">Belum ada</span>' ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <aside>
    <div class="card">
      <div class="card-head"><h2>Status verifikasi</h2></div>
      <div class="card-body">
        <div class="kv-list">
          <div class="kv-row"><span>Status</span><?= badge((string) $donation['status']) ?></div>
          <div class="kv-row"><span>Diajukan</span><strong><?= tanggal($donation['created_at'], true) ?></strong></div>
          <div class="kv-row"><span>Diverifikasi</span><strong><?= $donation['verified_at'] ? tanggal($donation['verified_at'], true) : '—' ?></strong></div>
          <div class="kv-row"><span>Batch stok</span><strong><?= count($stockBatches) ?> batch</strong></div>
          <div class="kv-row"><span>Distribusi</span><strong><?= count($distributions) ?></strong></div>
        </div>
      </div>
    </div>

    <?php if ($stockBatches !== []): ?>
      <div class="card">
        <div class="card-head"><h2>Batch stok</h2></div>
        <div class="card-body">
          <div class="kv-list">
            <?php foreach ($stockBatches as $batch): ?>
              <div class="kv-row"><span><?= e($batch['name']) ?></span><strong><?= e(qty_label($batch['qty'], $batch['unit'])) ?></strong></div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <div class="card">
      <div class="card-head"><h2>Bantuan</h2></div>
      <div class="card-body">
        <p class="small muted">Pertanyaan tentang donasi ini? Hubungi food bank melalui kontak yang tertera di beranda.</p>
        <a class="btn btn-secondary btn-block" href="<?= url('donor/proofs.php') ?>">Semua bukti penyaluran</a>
      </div>
    </div>
  </aside>
</div>
<?php
app_foot();
