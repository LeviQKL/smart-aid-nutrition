<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('admin');

$status = input('status');
$q = input('q');
$distributionId = input_int('id');
$validStatuses = ['scheduled', 'on_delivery', 'delivered', 'received', 'cancelled'];
if (!in_array($status, $validStatuses, true)) {
    $status = '';
}

$detail = null;
$detailItems = [];
if ($distributionId > 0) {
    $detailStmt = db()->prepare("SELECT d.*, b.name, b.kelurahan, b.kecamatan, b.phone, r.family_size,
            n.priority, n.nutrition_note, p.name AS puskesmas_name,
            fb.name AS foodbank_name, cb.name AS created_by_name
        FROM distributions d
        JOIN aid_requests r ON r.id = d.aid_request_id
        JOIN beneficiaries b ON b.id = r.beneficiary_id
        JOIN food_needs n ON n.id = d.food_need_id
        JOIN institutions p ON p.id = n.puskesmas_id
        LEFT JOIN institutions fb ON fb.id = d.foodbank_id
        LEFT JOIN users cb ON cb.id = d.created_by
        WHERE d.id = ? LIMIT 1");
    $detailStmt->execute([$distributionId]);
    $detail = $detailStmt->fetch() ?: null;
    if (!$detail) {
        flash('error', 'Distribusi tidak ditemukan.');
        redirect('admin/distributions.php');
    }
    $itemStmt = db()->prepare("SELECT di.*, f.name, s.source, s.expiry_date,
            du.name AS donor_name, fdu.name AS fund_donor_name
        FROM distribution_items di
        JOIN food_items f ON f.id = di.food_item_id
        LEFT JOIN food_stock s ON s.id = di.stock_id
        LEFT JOIN donations d ON d.id = s.donation_id
        LEFT JOIN users du ON du.id = d.donor_id
        LEFT JOIN fund_usages fu ON fu.id = s.fund_usage_id
        LEFT JOIN donations fundd ON fundd.id = fu.donation_id
        LEFT JOIN users fdu ON fdu.id = fundd.donor_id
        WHERE di.distribution_id = ?
        ORDER BY f.name");
    $itemStmt->execute([$distributionId]);
    $detailItems = $itemStmt->fetchAll();
}

$where = ['1 = 1'];
$params = [];
if ($status !== '') {
    $where[] = 'd.status = ?';
    $params[] = $status;
}
if ($q !== '') {
    $where[] = '(b.kelurahan LIKE ? OR b.kecamatan LIKE ? OR p.name LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
$stmt = db()->prepare("SELECT d.*, b.name, b.kelurahan, b.kecamatan, n.priority, p.name AS puskesmas_name,
        (SELECT COUNT(*) FROM distribution_items i WHERE i.distribution_id = d.id) AS item_count
    FROM distributions d
    JOIN aid_requests r ON r.id = d.aid_request_id
    JOIN beneficiaries b ON b.id = r.beneficiary_id
    JOIN food_needs n ON n.id = d.food_need_id
    JOIN institutions p ON p.id = n.puskesmas_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY d.created_at DESC");
$stmt->execute($params);
$distributions = $stmt->fetchAll();

$summary = db()->query("SELECT
        COUNT(*) AS total,
        SUM(status IN ('scheduled','on_delivery')) AS active_count,
        SUM(status = 'delivered') AS delivered_count,
        SUM(status = 'received') AS received_count,
        SUM(status = 'cancelled') AS cancelled_count
    FROM distributions")->fetch() ?: [];

app_head('Aktivitas Distribusi', 'Pantau penyaluran lintas puskesmas dan food bank', 'distributions.php');
?>
<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Total distribusi', (string) ($summary['total'] ?? 0), ($summary['active_count'] ?? 0) . ' sedang berjalan', 'truck'); ?>
  <?php stat_tile('Terkirim', (string) ($summary['delivered_count'] ?? 0), 'Menunggu konfirmasi', 'clock'); ?>
  <?php stat_tile('Diterima', (string) ($summary['received_count'] ?? 0), 'Selesai', 'check'); ?>
  <?php stat_tile('Dibatalkan', (string) ($summary['cancelled_count'] ?? 0), 'Stok dikembalikan', 'alert'); ?>
</div>

<?php if ($detail): ?>
  <?php
    $steps = ['scheduled', 'on_delivery', 'delivered', 'received'];
    $currentIndex = $detail['status'] === 'cancelled' ? -1 : (int) array_search($detail['status'], $steps, true);
  ?>
  <div class="card" style="margin-bottom:20px">
    <div class="card-head">
      <div>
        <h2><?= e($detail['name']) ?> · <?= e($detail['kelurahan']) ?></h2>
        <p>Jadwal <?= tanggal($detail['scheduled_date']) ?> · <?= e($detail['puskesmas_name']) ?> <?= icon('arrow-right') ?> <?= e($detail['foodbank_name'] ?: 'food bank') ?></p>
      </div>
      <div class="page-actions"><?= badge((string) $detail['priority']) ?><?= badge((string) $detail['status']) ?><a class="btn btn-ghost btn-sm" href="<?= url('admin/distributions.php') ?>">Tutup</a></div>
    </div>
    <div class="card-body">
      <div class="two-col">
        <div>
          <?php if ($detail['status'] === 'cancelled'): ?>
            <div class="notice notice-danger" style="margin-bottom:16px"><?= icon('alert') ?><span>Distribusi dibatalkan. Stok sudah dikembalikan dan kebutuhan kembali terbuka.</span></div>
          <?php else: ?>
            <ul class="timeline" style="margin-bottom:18px">
              <li class="<?= $currentIndex >= 0 ? 'is-done' : '' ?>"><strong>Dijadwalkan</strong><span><?= tanggal($detail['scheduled_date']) ?></span></li>
              <li class="<?= $currentIndex >= 1 ? 'is-done' : '' ?>"><strong>Dalam pengiriman</strong><span><?= $currentIndex >= 1 ? 'Sudah berjalan' : 'Belum dimulai' ?></span></li>
              <li class="<?= $currentIndex >= 2 ? 'is-done' : '' ?>"><strong>Terkirim</strong><span><?= $detail['delivered_at'] ? tanggal($detail['delivered_at'], true) : '—' ?></span></li>
              <li class="<?= $currentIndex >= 3 ? 'is-done' : '' ?>"><strong>Diterima</strong><span><?= $detail['received_at'] ? tanggal($detail['received_at'], true) : '—' ?></span></li>
            </ul>
          <?php endif; ?>
          <dl class="detail-list">
            <div><dt>Alamat</dt><dd><?= e($detail['address']) ?></dd></div>
            <div><dt>Wilayah</dt><dd><?= e($detail['kelurahan']) ?>, <?= e($detail['kecamatan']) ?></dd></div>
            <div><dt>Jumlah keluarga</dt><dd><?= (int) $detail['family_size'] ?> orang</dd></div>
            <div><dt>Kontak penerima</dt><dd><?= e($detail['phone'] ?: '—') ?></dd></div>
            <div><dt>Dibuat oleh</dt><dd><?= e($detail['created_by_name'] ?: '—') ?></dd></div>
            <div><dt>Catatan</dt><dd><?= e($detail['note'] ?: '—') ?></dd></div>
            <div><dt>Catatan gizi</dt><dd><?= e($detail['nutrition_note'] ?: '—') ?></dd></div>
          </dl>
        </div>
        <div>
          <p class="field-label" style="margin-bottom:8px">Isi paket</p>
          <div class="table-wrap">
            <table class="table">
              <thead><tr><th>Pangan</th><th>Jumlah</th><th>Sumber</th></tr></thead>
              <tbody>
                <?php foreach ($detailItems as $item): ?>
                  <tr>
                    <td class="cell-main"><?= e($item['name']) ?></td>
                    <td><?= e(qty_label($item['qty'], $item['unit'])) ?></td>
                    <td>
                      <?php if ($item['source'] === 'fund_procurement'): ?>
                        <span class="cell-main">Pengadaan dana</span>
                        <span class="cell-sub"><?= e($item['fund_donor_name'] ? 'Donatur: ' . $item['fund_donor_name'] : 'Dana food bank') ?></span>
                      <?php else: ?>
                        <span class="cell-main">Donasi makanan</span>
                        <span class="cell-sub"><?= e($item['donor_name'] ? 'Donatur: ' . $item['donor_name'] : 'Batch stok') ?></span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <p class="field-label" style="margin:16px 0 8px">Bukti penyaluran</p>
          <?php if ($detail['proof_file']): ?>
            <a href="<?= e(upload_url($detail['proof_file'])) ?>" target="_blank" rel="noopener">
              <img src="<?= e(upload_url($detail['proof_file'])) ?>" alt="Bukti penyaluran <?= e($detail['kelurahan']) ?>" style="width:100%;aspect-ratio:4/3;object-fit:cover;border-radius:12px;border:1px solid var(--line);display:block">
            </a>
          <?php else: ?>
            <div class="notice"><?= icon('upload') ?><span>Belum ada bukti penyaluran.</span></div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="card">
  <div class="card-head"><div><h2>Daftar distribusi</h2><p>Data operasional lengkap untuk keperluan audit.</p></div></div>
  <div class="card-body">
    <form method="get" action="<?= url('admin/distributions.php') ?>" class="filter-bar">
      <div class="field">
        <label for="q">Pencarian</label>
        <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Kelurahan, kecamatan, puskesmas">
      </div>
      <div class="field">
        <label for="status">Status</label>
        <select id="status" name="status">
          <option value="">Semua status</option>
          <?php foreach ($validStatuses as $item): ?>
            <option value="<?= e($item) ?>" <?= $status === $item ? 'selected' : '' ?>><?= e(status_label($item)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button class="btn btn-secondary" type="submit"><?= icon('search') ?>Filter</button>
      <?php if ($q !== '' || $status !== ''): ?><a class="btn btn-ghost" href="<?= url('admin/distributions.php') ?>">Reset</a><?php endif; ?>
    </form>

    <?php if ($distributions === []): ?>
      <?php empty_state('Tidak ada distribusi pada filter ini', 'Ubah filter atau tunggu jadwal penyaluran dibuat food bank.', '<a class="btn btn-secondary" href="' . url('admin/distributions.php') . '">Reset filter</a>'); ?>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Penerima</th><th>Wilayah</th><th>Puskesmas</th><th>Jadwal</th><th>Isi</th><th>Prioritas</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($distributions as $distribution): ?>
              <tr>
                <td class="cell-main"><?= e($distribution['name']) ?></td>
                <td><?= e($distribution['kelurahan']) ?>, <?= e($distribution['kecamatan']) ?></td>
                <td><?= e($distribution['puskesmas_name']) ?></td>
                <td><?= tanggal($distribution['scheduled_date']) ?></td>
                <td><?= (int) $distribution['item_count'] ?> jenis</td>
                <td><?= badge((string) $distribution['priority']) ?></td>
                <td><?= badge((string) $distribution['status']) ?></td>
                <td class="text-right"><a class="btn btn-secondary btn-sm" href="<?= url('admin/distributions.php?id=' . (int) $distribution['id']) ?>">Detail</a></td>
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
