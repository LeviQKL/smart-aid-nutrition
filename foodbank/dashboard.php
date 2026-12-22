<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('foodbank');

$user = auth_user();
expire_stale_stock();

$summary = db()->query("SELECT
    (SELECT COUNT(*) FROM food_needs WHERE status = 'sent') AS open_needs,
    (SELECT COUNT(*) FROM food_needs WHERE status = 'sent' AND priority IN ('high','urgent')) AS urgent_needs,
    (SELECT COUNT(*) FROM donations WHERE type = 'food' AND status = 'pending') AS pending_food,
    (SELECT COUNT(*) FROM donations WHERE type = 'fund' AND status = 'pending') AS pending_fund,
    (SELECT COUNT(*) FROM food_stock WHERE status = 'available' AND qty > 0) AS stock_batches,
    (SELECT COUNT(*) FROM food_stock WHERE status = 'available' AND qty > 0 AND expiry_date IS NOT NULL AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)) AS expiring_batches,
    (SELECT COUNT(*) FROM distributions WHERE status IN ('scheduled','on_delivery')) AS active_distributions,
    (SELECT COUNT(*) FROM distributions WHERE status = 'delivered') AS waiting_confirmation")->fetch() ?: [];

$needsStmt = db()->query("SELECT n.*, b.kelurahan, b.kecamatan, r.family_size,
        (SELECT COUNT(*) FROM food_need_items i WHERE i.food_need_id = n.id) AS item_count
    FROM food_needs n
    JOIN aid_requests r ON r.id = n.aid_request_id
    JOIN beneficiaries b ON b.id = r.beneficiary_id
    WHERE n.status = 'sent'
    ORDER BY FIELD(n.priority, 'urgent', 'high', 'medium', 'low'), n.created_at ASC
    LIMIT 6");
$openNeeds = $needsStmt->fetchAll();

$pendingFood = pending_food_donations(5);
$pendingFund = pending_fund_donations(5);

$expiringStmt = db()->query("SELECT s.*, f.name FROM food_stock s
    JOIN food_items f ON f.id = s.food_item_id
    WHERE s.status = 'available' AND s.qty > 0 AND s.expiry_date IS NOT NULL
      AND s.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
    ORDER BY s.expiry_date ASC, f.name LIMIT 6");
$expiring = $expiringStmt->fetchAll();

$distributionStmt = db()->query("SELECT d.*, b.kelurahan, b.name,
        (SELECT COUNT(*) FROM distribution_items i WHERE i.distribution_id = d.id) AS item_count
    FROM distributions d
    JOIN aid_requests r ON r.id = d.aid_request_id
    JOIN beneficiaries b ON b.id = r.beneficiary_id
    WHERE d.status IN ('scheduled','on_delivery','delivered')
    ORDER BY d.scheduled_date ASC LIMIT 6");
$distributions = $distributionStmt->fetchAll();

app_head('Dashboard Food Bank', 'Antrean donasi, kebutuhan, dan penyaluran hari ini', 'dashboard.php', '<a class="btn btn-sm" href="' . url('foodbank/food-verification.php') . '">' . icon('package-check') . 'Verifikasi Donasi</a>');
?>
<?php if ((int) ($summary['pending_food'] ?? 0) + (int) ($summary['pending_fund'] ?? 0) > 0): ?>
  <div class="status-panel" style="margin-bottom:20px">
    <span class="status-icon"><?= icon('package-check') ?></span>
    <div>
      <h2><?= (int) ($summary['pending_food'] ?? 0) ?> donasi makanan dan <?= (int) ($summary['pending_fund'] ?? 0) ?> donasi dana menunggu verifikasi</h2>
      <p>Periksa kelayakan item, tanggal kedaluwarsa, dan bukti transfer sebelum donasi masuk stok atau saldo dana.</p>
      <div class="page-actions" style="margin-top:12px">
        <a class="btn btn-sm" href="<?= url('foodbank/food-verification.php') ?>">Verifikasi makanan <?= icon('arrow-right') ?></a>
        <a class="btn btn-sm btn-secondary" href="<?= url('foodbank/fund-verification.php') ?>">Verifikasi dana</a>
      </div>
    </div>
  </div>
<?php else: ?>
  <div class="status-panel" style="margin-bottom:20px">
    <span class="status-icon"><?= icon('check') ?></span>
    <div>
      <h2>Tidak ada donasi yang menunggu verifikasi</h2>
      <p>Semua donasi masuk sudah diperiksa. Anda dapat melanjutkan pencocokan kebutuhan dengan stok yang tersedia.</p>
      <div class="page-actions" style="margin-top:12px">
        <a class="btn btn-sm btn-secondary" href="<?= url('foodbank/matching.php') ?>">Buka smart matching</a>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Kebutuhan terbuka', (string) ($summary['open_needs'] ?? 0), ($summary['urgent_needs'] ?? 0) . ' prioritas tinggi/mendesak', 'bowl'); ?>
  <?php stat_tile('Donasi menunggu', (string) ((int) ($summary['pending_food'] ?? 0) + (int) ($summary['pending_fund'] ?? 0)), 'Makanan dan dana', 'heart'); ?>
  <?php stat_tile('Batch stok layak', (string) ($summary['stock_batches'] ?? 0), ($summary['expiring_batches'] ?? 0) . ' kedaluwarsa ≤ 7 hari', 'box'); ?>
  <?php stat_tile('Distribusi aktif', (string) ($summary['active_distributions'] ?? 0), ($summary['waiting_confirmation'] ?? 0) . ' menunggu konfirmasi', 'truck'); ?>
</div>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-head">
        <div><h2>Kebutuhan mendesak</h2><p>Diurutkan dari prioritas tertinggi dan pengajuan terlama.</p></div>
        <a class="small" href="<?= url('foodbank/needs.php') ?>">Semua kebutuhan <?= icon('arrow-right') ?></a>
      </div>
      <?php if ($openNeeds === []): ?>
        <?php empty_state('Tidak ada kebutuhan terbuka', 'Kebutuhan baru muncul setelah puskesmas meneruskan hasil verifikasi pengajuan.', '<a class="btn btn-secondary" href="' . url('foodbank/needs.php') . '">Lihat kebutuhan</a>'); ?>
      <?php else: ?>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Wilayah</th><th>Prioritas</th><th>Kebutuhan</th><th>Dikirim</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($openNeeds as $need): ?>
                <tr>
                  <td><span class="cell-main"><?= e($need['kelurahan']) ?></span><span class="cell-sub"><?= (int) $need['family_size'] ?> anggota keluarga</span></td>
                  <td><?= badge((string) $need['priority']) ?></td>
                  <td><?= (int) $need['item_count'] ?> jenis</td>
                  <td><?= tanggal($need['sent_at'] ?: $need['created_at']) ?></td>
                  <td class="text-right"><a class="btn btn-secondary btn-sm" href="<?= url('foodbank/matching.php?id=' . (int) $need['id']) ?>">Cocokkan</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <div class="card">
      <div class="card-head">
        <div><h2>Penyaluran terdekat</h2><p>Jadwal yang perlu disiapkan dan dipantau.</p></div>
        <a class="small" href="<?= url('foodbank/distributions.php') ?>">Semua jadwal <?= icon('arrow-right') ?></a>
      </div>
      <div class="card-body">
        <?php if ($distributions === []): ?>
          <p class="small muted" style="margin:0">Belum ada jadwal penyaluran aktif.</p>
        <?php else: ?>
          <div class="kv-list">
            <?php foreach ($distributions as $distribution): ?>
              <div class="kv-row" style="align-items:flex-start">
                <span>
                  <strong style="display:block;color:var(--ink)"><?= e($distribution['kelurahan']) ?> · <?= tanggal($distribution['scheduled_date']) ?></strong>
                  <?= e($distribution['name']) ?> · <?= (int) $distribution['item_count'] ?> jenis pangan
                </span>
                <div class="page-actions"><?= badge((string) $distribution['status']) ?><a class="small" href="<?= url('foodbank/distribution-detail.php?id=' . (int) $distribution['id']) ?>">Detail</a></div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-head"><h2>Antrean verifikasi donasi</h2></div>
      <div class="card-body">
        <?php if ($pendingFood === [] && $pendingFund === []): ?>
          <p class="small muted" style="margin:0">Antrean bersih. Donasi baru akan muncul di sini.</p>
        <?php else: ?>
          <div class="kv-list">
            <?php foreach ($pendingFood as $donation): ?>
              <div class="kv-row">
                <span><strong style="display:block;color:var(--ink)"><?= e($donation['donor_name']) ?></strong>Makanan · <?= (int) $donation['item_count'] ?> jenis</span>
                <a class="btn btn-secondary btn-sm" href="<?= url('foodbank/food-verification.php') ?>">Periksa</a>
              </div>
            <?php endforeach; ?>
            <?php foreach ($pendingFund as $donation): ?>
              <div class="kv-row">
                <span><strong style="display:block;color:var(--ink)"><?= e($donation['donor_name']) ?></strong>Dana · <?= e(rupiah((float) $donation['amount'])) ?></span>
                <a class="btn btn-secondary btn-sm" href="<?= url('foodbank/fund-verification.php') ?>">Periksa</a>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><h2>Batch mendekati kedaluwarsa</h2></div>
      <div class="card-body">
        <?php if ($expiring === []): ?>
          <p class="small muted" style="margin:0">Tidak ada batch yang kedaluwarsa dalam 30 hari ke depan.</p>
        <?php else: ?>
          <div class="kv-list">
            <?php foreach ($expiring as $batch): ?>
              <div class="kv-row">
                <span><strong style="display:block;color:var(--ink)"><?= e($batch['name']) ?></strong><?= tanggal($batch['expiry_date']) ?> · <?= e(qty_label($batch['qty'], $batch['unit'])) ?></span>
                <?= badge('expired', 'Segera') ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <a class="btn btn-secondary btn-block" style="margin-top:14px" href="<?= url('foodbank/stock.php') ?>">Kelola stok pangan</a>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><h2>Akses cepat</h2></div>
      <div class="card-body" style="display:grid;gap:10px">
        <a class="btn btn-secondary" href="<?= url('foodbank/food-verification.php') ?>"><?= icon('package-check') ?>Verifikasi makanan</a>
        <a class="btn btn-secondary" href="<?= url('foodbank/matching.php') ?>"><?= icon('link') ?>Smart matching</a>
        <a class="btn btn-secondary" href="<?= url('foodbank/stock.php') ?>"><?= icon('packages') ?>Stok pangan</a>
      </div>
    </div>
  </div>
</div>
<?php
app_foot();
