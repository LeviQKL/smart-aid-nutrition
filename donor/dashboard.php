<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('donor');

$user = auth_user();
$impact = donor_impact((int) $user['id']);
$verifiedCount = (int) ($impact['verified_count'] ?? 0);
$foodItemsCount = (int) ($impact['food_items'] ?? 0);
$fundTotal = (float) ($impact['fund_total'] ?? 0);
$distributedCount = (int) ($impact['distributed_count'] ?? 0);

$stmt = db()->prepare("SELECT d.*, f.amount,
        (SELECT COUNT(*) FROM food_donation_items i WHERE i.donation_id = d.id) AS item_count,
        (SELECT COALESCE(SUM(i.qty), 0) FROM food_donation_items i WHERE i.donation_id = d.id) AS total_qty
    FROM donations d LEFT JOIN fund_donations f ON f.donation_id = d.id
    WHERE d.donor_id = ? ORDER BY d.created_at DESC LIMIT 5");
$stmt->execute([$user['id']]);
$recentDonations = $stmt->fetchAll();

$pendingStmt = db()->prepare("SELECT COUNT(*) FROM donations WHERE donor_id = ? AND status = 'pending'");
$pendingStmt->execute([$user['id']]);
$pendingCount = (int) $pendingStmt->fetchColumn();

$proofs = donor_distributions((int) $user['id'], 2);
$needs = open_food_needs(2);

app_head('Dashboard Dampak', 'Ringkasan donasi dan hasil penyalurannya', 'dashboard.php', '<a class="btn btn-sm" href="' . url('donor/donate-food.php') . '">' . icon('plus') . 'Donasi Makanan</a>');
?>
<div class="status-panel" style="margin-bottom:20px">
  <span class="status-icon"><?= icon('heart') ?></span>
  <div>
    <h2>Dampak donasi Anda</h2>
    <p>Donasi yang terverifikasi food bank tercatat di stok dan dapat tercocokkan dengan kebutuhan penerima. Identitas penerima tetap privat.</p>
    <div class="page-actions" style="margin-top:12px">
      <a class="btn btn-sm" href="<?= url('donor/donate-food.php') ?>">Donasi makanan</a>
      <a class="btn btn-secondary btn-sm" href="<?= url('donor/donate-fund.php') ?>">Donasi dana</a>
      <a class="btn btn-ghost btn-sm" href="<?= url('donor/needs.php') ?>">Lihat kebutuhan <?= icon('arrow-right') ?></a>
    </div>
  </div>
</div>

<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Donasi terverifikasi', (string) $verifiedCount, $pendingCount . ' menunggu verifikasi', 'heart'); ?>
  <?php stat_tile('Item pangan', (string) $foodItemsCount, 'Dari donasi makanan terverifikasi', 'box'); ?>
  <?php stat_tile('Dana terverifikasi', rupiah($fundTotal), 'Untuk pengadaan pangan', 'wallet'); ?>
  <?php stat_tile('Distribusi terkait', (string) $distributedCount, 'Penyaluran yang dapat ditelusuri', 'truck'); ?>
</div>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-head">
        <div><h2>Donasi terbaru</h2><p>Lima donasi terakhir beserta status verifikasinya.</p></div>
        <a class="small" href="<?= url('donor/donations.php') ?>">Semua donasi <?= icon('arrow-right') ?></a>
      </div>
      <?php if ($recentDonations === []): ?>
        <?php empty_state('Belum ada donasi', 'Mulai dengan donasi makanan sesuai kebutuhan terbuka, atau dukung pengadaan pangan melalui donasi dana.', '<a class="btn" href="' . url('donor/donate-food.php') . '">Donasi Makanan</a>'); ?>
      <?php else: ?>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Tanggal</th><th>Jenis</th><th>Ringkasan</th><th>Status</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($recentDonations as $donation): ?>
                <tr>
                  <td><?= tanggal($donation['created_at']) ?></td>
                  <td><?= e(donation_type_label((string) $donation['type'])) ?></td>
                  <td>
                    <?php if ($donation['type'] === 'fund'): ?>
                      <span class="cell-main"><?= rupiah($donation['amount']) ?></span>
                    <?php else: ?>
                      <span class="cell-main"><?= (int) $donation['item_count'] ?> jenis</span>
                      <span class="cell-sub"><?= qty_label($donation['total_qty']) ?> total</span>
                    <?php endif; ?>
                  </td>
                  <td><?= badge((string) $donation['status']) ?></td>
                  <td class="text-right"><a class="icon-btn" href="<?= url('donor/donation-detail.php?id=' . (int) $donation['id']) ?>" aria-label="Lihat donasi"><?= icon('eye') ?></a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <div class="card">
      <div class="card-head">
        <div><h2>Bukti penyaluran terbaru</h2><p>Hanya distribusi yang terkait dengan donasi Anda.</p></div>
        <a class="small" href="<?= url('donor/proofs.php') ?>">Semua bukti <?= icon('arrow-right') ?></a>
      </div>
      <div class="card-body">
        <?php if ($proofs === []): ?>
          <p class="small muted" style="margin:0">Belum ada bukti penyaluran yang dapat ditelusuri ke donasi Anda. Bukti muncul setelah stok dari donasi Anda disalurkan dan diunggah food bank.</p>
        <?php else: ?>
          <div class="grid grid-2" style="gap:16px">
            <?php foreach ($proofs as $proof): ?>
              <a href="<?= url('donor/proofs.php') ?>" style="text-decoration:none;color:inherit">
                <img src="<?= e(upload_url($proof['proof_file'])) ?>" alt="Bukti penyaluran <?= e($proof['kelurahan']) ?>" style="width:100%;border-radius:12px;border:1px solid var(--line);display:block">
                <p class="small" style="margin:8px 0 0"><strong><?= e($proof['kelurahan']) ?></strong> · <?= tanggal($proof['scheduled_date']) ?> <?= badge((string) $proof['status']) ?></p>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-head"><h2>Kebutuhan terbuka</h2></div>
      <div class="card-body">
        <?php if ($needs === []): ?>
          <p class="small muted" style="margin:0">Belum ada kebutuhan terbuka. Donasi makanan tetap dapat dikirim untuk stok food bank.</p>
        <?php else: ?>
          <?php foreach ($needs as $need): ?>
            <?php $items = need_items((int) $need['id']); $coverage = need_stock_coverage((int) $need['id']); ?>
            <div class="kv-row" style="align-items:flex-start;flex-direction:column;gap:4px">
              <div class="flex-between" style="width:100%"><?= badge((string) $need['priority']) ?><span class="small muted"><?= (int) $need['family_size'] ?> anggota</span></div>
              <strong style="font-size:.92rem"><?= e($need['kelurahan']) ?>, <?= e($need['kecamatan']) ?></strong>
              <span class="small muted"><?= e(implode(', ', array_map(static fn(array $item): string => $item['name'], array_slice($items, 0, 3)))) ?></span>
              <div class="progress" style="width:100%;margin-top:4px"><span style="width:<?= max(3, (int) $coverage) ?>%"></span></div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
        <a class="btn btn-soft btn-block" style="margin-top:14px" href="<?= url('donor/needs.php') ?>">Lihat semua kebutuhan</a>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><h2>Transparansi</h2></div>
      <div class="card-body">
        <ul class="list-clean">
          <li><?= icon('check') ?><span>Makanan diperiksa food bank sebelum masuk stok.</span></li>
          <li><?= icon('check') ?><span>Dana diverifikasi dan penggunaannya dicatat.</span></li>
          <li><?= icon('check') ?><span>Identitas penerima tidak ditampilkan ke donatur.</span></li>
          <li><?= icon('check') ?><span>Bukti penyaluran dapat dibuka dari dashboard.</span></li>
        </ul>
        <a class="btn btn-secondary btn-block" style="margin-top:14px" href="<?= url('donor/proofs.php') ?>">Buka bukti penyaluran</a>
      </div>
    </div>
  </div>
</div>
<?php
app_foot();
