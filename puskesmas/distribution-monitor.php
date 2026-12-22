<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('puskesmas');

$user = auth_user();
$institutionId = (int) ($user['institution_id'] ?? 0);
$validStatuses = ['scheduled', 'on_delivery', 'delivered', 'received', 'cancelled'];
$status = input('status', 'active');
if ($status === 'active') {
    $statusFilter = "d.status IN ('scheduled','on_delivery','delivered')";
} elseif ($status === 'all') {
    $statusFilter = '1 = 1';
} elseif (in_array($status, $validStatuses, true)) {
    $statusFilter = 'd.status = ' . db()->quote($status);
} else {
    $status = 'active';
    $statusFilter = "d.status IN ('scheduled','on_delivery','delivered')";
}

$summaryStmt = db()->prepare("SELECT
        COUNT(*) AS total,
        SUM(d.status IN ('scheduled','on_delivery')) AS active_count,
        SUM(d.status = 'delivered') AS delivered_count,
        SUM(d.status = 'received') AS received_count,
        SUM(d.status = 'cancelled') AS cancelled_count
    FROM distributions d
    JOIN aid_requests r ON r.id = d.aid_request_id
    WHERE r.puskesmas_id = ?");
$summaryStmt->execute([$institutionId]);
$summary = $summaryStmt->fetch() ?: [];

$stmt = db()->prepare("SELECT d.*, n.priority, n.nutrition_note, b.name, b.kelurahan, b.kecamatan, b.family_size,
        i.name AS foodbank_name,
        (SELECT COUNT(*) FROM distribution_items di WHERE di.distribution_id = d.id) AS item_count
    FROM distributions d
    JOIN aid_requests r ON r.id = d.aid_request_id
    JOIN beneficiaries b ON b.id = r.beneficiary_id
    JOIN food_needs n ON n.id = d.food_need_id
    LEFT JOIN institutions i ON i.id = d.foodbank_id
    WHERE r.puskesmas_id = ? AND " . $statusFilter . "
    ORDER BY FIELD(d.status, 'delivered', 'on_delivery', 'scheduled', 'received', 'cancelled'), d.scheduled_date ASC, d.id DESC");
$stmt->execute([$institutionId]);
$distributions = $stmt->fetchAll();

app_head('Pemantauan Distribusi', 'Status penyaluran bantuan untuk penerima binaan ' . ($user['institution_name'] ?: 'puskesmas'), 'distribution-monitor.php');
?>
<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Menunggu / dalam kirim', (string) ($summary['active_count'] ?? 0), 'Terjadwal atau di perjalanan', 'clock'); ?>
  <?php stat_tile('Terkirim', (string) ($summary['delivered_count'] ?? 0), 'Menunggu konfirmasi penerima', 'truck'); ?>
  <?php stat_tile('Diterima', (string) ($summary['received_count'] ?? 0), 'Sudah dikonfirmasi penerima', 'check'); ?>
  <?php stat_tile('Dibatalkan', (string) ($summary['cancelled_count'] ?? 0), 'Perlu dijadwalkan ulang', 'alert'); ?>
</div>

<div class="card">
  <div class="card-head">
    <div><h2>Daftar penyaluran</h2><p>Data ini hanya mencakup penerima binaan puskesmas Anda.</p></div>
    <form method="get" action="<?= url('puskesmas/distribution-monitor.php') ?>" class="page-actions">
      <label class="sr-only" for="status">Status distribusi</label>
      <select id="status" name="status" style="min-height:40px;width:auto">
        <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Sedang berjalan</option>
        <?php foreach ($validStatuses as $item): ?>
          <option value="<?= e($item) ?>" <?= $status === $item ? 'selected' : '' ?>><?= e(status_label($item)) ?></option>
        <?php endforeach; ?>
        <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Semua status</option>
      </select>
      <button class="btn btn-secondary btn-sm" type="submit">Tampilkan</button>
    </form>
  </div>
  <div class="card-body">
    <?php if ($distributions === []): ?>
      <?php empty_state('Belum ada penyaluran pada filter ini', 'Jadwal penyaluran dibuat food bank setelah kebutuhan pangan dicocokkan dengan stok.', '<a class="btn btn-secondary" href="' . url('puskesmas/food-needs.php') . '">Lihat kebutuhan pangan</a>'); ?>
    <?php else: ?>
      <div class="grid" style="gap:16px">
        <?php foreach ($distributions as $distribution): ?>
          <?php
            $items = distribution_items((int) $distribution['id']);
            $steps = ['scheduled', 'on_delivery', 'delivered', 'received'];
            $currentIndex = $distribution['status'] === 'cancelled' ? -1 : (int) array_search($distribution['status'], $steps, true);
          ?>
          <article class="card" style="box-shadow:none">
            <div class="card-head">
              <div>
                <h2><?= e($distribution['name']) ?> · <?= e($distribution['kelurahan']) ?></h2>
                <p>Jadwal <?= tanggal($distribution['scheduled_date']) ?> · <?= (int) $distribution['item_count'] ?> jenis pangan · <?= e($distribution['foodbank_name'] ?: 'Food bank') ?></p>
              </div>
              <div class="page-actions">
                <?= badge((string) $distribution['priority']) ?>
                <?= badge((string) $distribution['status']) ?>
              </div>
            </div>
            <div class="card-body">
              <?php if ($distribution['status'] === 'cancelled'): ?>
                <div class="notice notice-danger" style="margin-bottom:16px"><?= icon('alert') ?><span>Penyaluran dibatalkan. Stok dikembalikan ke food bank untuk dijadwalkan ulang.</span></div>
              <?php else: ?>
                <ul class="timeline" style="margin-bottom:18px">
                  <li class="<?= $currentIndex >= 0 ? 'is-done' : '' ?>"><strong>Dijadwalkan</strong><span><?= tanggal($distribution['scheduled_date']) ?></span></li>
                  <li class="<?= $currentIndex >= 1 ? 'is-done' : '' ?>"><strong>Dalam pengiriman</strong><span><?= $currentIndex >= 1 ? 'Bantuan menuju lokasi' : 'Menunggu hari penyaluran' ?></span></li>
                  <li class="<?= $currentIndex >= 2 ? 'is-done' : '' ?>"><strong>Terkirim</strong><span><?= $distribution['delivered_at'] ? tanggal($distribution['delivered_at'], true) : 'Belum ditandai food bank' ?></span></li>
                  <li class="<?= $currentIndex >= 3 ? 'is-done' : '' ?>"><strong>Diterima</strong><span><?= $distribution['received_at'] ? tanggal($distribution['received_at'], true) : 'Menunggu konfirmasi penerima' ?></span></li>
                </ul>
              <?php endif; ?>

              <div class="two-col">
                <div>
                  <p class="field-label" style="margin-bottom:8px">Isi bantuan</p>
                  <div class="table-wrap">
                    <table class="table">
                      <thead><tr><th>Pangan</th><th>Jumlah</th></tr></thead>
                      <tbody>
                        <?php foreach ($items as $item): ?>
                          <tr><td class="cell-main"><?= e($item['name']) ?></td><td><?= e(qty_label($item['qty'], $item['unit'])) ?></td></tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                  <div class="kv-list" style="margin-top:12px">
                    <div class="kv-row"><span>Alamat penyaluran</span><strong><?= e($distribution['address']) ?></strong></div>
                    <div class="kv-row"><span>Kecamatan</span><strong><?= e($distribution['kecamatan']) ?></strong></div>
                    <?php if ($distribution['note']): ?><div class="kv-row"><span>Catatan food bank</span><strong><?= e($distribution['note']) ?></strong></div><?php endif; ?>
                  </div>
                  <?php if ($distribution['nutrition_note']): ?>
                    <p class="help" style="margin:12px 0 0">Catatan gizi: <?= e($distribution['nutrition_note']) ?></p>
                  <?php endif; ?>
                </div>
                <div>
                  <p class="field-label" style="margin-bottom:8px">Bukti penyaluran</p>
                  <?php if ($distribution['proof_file']): ?>
                    <a href="<?= e(upload_url($distribution['proof_file'])) ?>" target="_blank" rel="noopener">
                      <img src="<?= e(upload_url($distribution['proof_file'])) ?>" alt="Bukti penyaluran <?= e($distribution['name']) ?> tanggal <?= e(tanggal($distribution['scheduled_date'])) ?>" style="width:100%;aspect-ratio:4/3;object-fit:cover;border-radius:12px;border:1px solid var(--line);display:block">
                    </a>
                    <p class="help">Klik gambar untuk membuka ukuran penuh.</p>
                  <?php else: ?>
                    <div class="notice"><?= icon('upload') ?><span>Bukti belum diunggah. Food bank mengunggah foto saat menandai bantuan terkirim.</span></div>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php
app_foot();
