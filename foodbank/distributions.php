<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('foodbank');

$user = auth_user();
$status = input('status', 'active');
$validStatuses = ['scheduled', 'on_delivery', 'delivered', 'received', 'cancelled'];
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

if (is_post()) {
    verify_csrf();
    $distributionId = input_int('distribution_id');
    $action = input('action');
    try {
        if ($action === 'start') {
            advance_distribution($distributionId, 'on_delivery', (int) $user['id'], null, input('note'));
            flash('success', 'Status diperbarui menjadi dalam pengiriman.');
        } elseif ($action === 'cancel') {
            $note = input('cancel_note');
            if (mb_strlen($note) < 5) {
                throw new RuntimeException('Tuliskan alasan pembatalan minimal 5 karakter.');
            }
            advance_distribution($distributionId, 'cancelled', (int) $user['id'], null, $note);
            flash('success', 'Penyaluran dibatalkan dan stok dikembalikan.');
        } else {
            throw new RuntimeException('Aksi distribusi tidak dikenali.');
        }
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
    } catch (Throwable $e) {
        flash('error', 'Status penyaluran gagal diperbarui. Coba lagi.');
    }
    redirect('foodbank/distributions.php' . ($status !== 'active' ? '?status=' . urlencode($status) : ''));
}

$summary = db()->query("SELECT
        SUM(status IN ('scheduled','on_delivery')) AS active_count,
        SUM(status = 'delivered') AS delivered_count,
        SUM(status = 'received') AS received_count,
        SUM(status = 'cancelled') AS cancelled_count
    FROM distributions")->fetch() ?: [];

$stmt = db()->prepare("SELECT d.*, b.name, b.kelurahan, b.kecamatan, n.priority,
        (SELECT COUNT(*) FROM distribution_items i WHERE i.distribution_id = d.id) AS item_count
    FROM distributions d
    JOIN aid_requests r ON r.id = d.aid_request_id
    JOIN beneficiaries b ON b.id = r.beneficiary_id
    JOIN food_needs n ON n.id = d.food_need_id
    WHERE " . $statusFilter . "
    ORDER BY FIELD(d.status, 'delivered', 'on_delivery', 'scheduled', 'received', 'cancelled'), d.scheduled_date ASC, d.id DESC");
$stmt->execute();
$distributions = $stmt->fetchAll();

app_head('Jadwal & Distribusi', 'Kelola status penyaluran dan bukti pengantaran', 'distributions.php', '<a class="btn btn-sm btn-secondary" href="' . url('foodbank/reports.php') . '">' . icon('chart') . 'Laporan</a>');
?>
<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Aktif', (string) ($summary['active_count'] ?? 0), 'Terjadwal atau dalam kirim', 'truck'); ?>
  <?php stat_tile('Terkirim', (string) ($summary['delivered_count'] ?? 0), 'Menunggu konfirmasi penerima', 'clock'); ?>
  <?php stat_tile('Diterima', (string) ($summary['received_count'] ?? 0), 'Dikonfirmasi penerima', 'check'); ?>
  <?php stat_tile('Dibatalkan', (string) ($summary['cancelled_count'] ?? 0), 'Stok dikembalikan', 'alert'); ?>
</div>

<div class="notice" style="margin-bottom:18px"><?= icon('shield') ?><span>Unggah foto bukti saat menandai bantuan <strong>terkirim</strong>. Bukti dapat dilihat penerima dan donatur yang stoknya dipakai, tanpa membuka identitas lengkap penerima.</span></div>

<div class="card">
  <div class="card-head">
    <div><h2>Daftar penyaluran</h2><p>Buka detail untuk mengunggah bukti dan menyelesaikan pengantaran.</p></div>
    <form method="get" action="<?= url('foodbank/distributions.php') ?>" class="page-actions">
      <label class="sr-only" for="status">Status distribusi</label>
      <select id="status" name="status" style="min-height:40px;width:auto">
        <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Aktif</option>
        <?php foreach ($validStatuses as $item): ?>
          <option value="<?= e($item) ?>" <?= $status === $item ? 'selected' : '' ?>><?= e(status_label($item)) ?></option>
        <?php endforeach; ?>
        <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Semua</option>
      </select>
      <button class="btn btn-secondary btn-sm" type="submit">Tampilkan</button>
    </form>
  </div>
  <div class="card-body">
    <?php if ($distributions === []): ?>
      <?php empty_state('Tidak ada penyaluran pada status ini', 'Jadwal dibuat dari halaman smart matching setelah kebutuhan dicocokkan dengan stok.', '<a class="btn" href="' . url('foodbank/matching.php') . '">Buka smart matching</a>'); ?>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Penerima</th><th>Jadwal</th><th>Isi</th><th>Prioritas</th><th>Status</th><th>Bukti</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($distributions as $distribution): ?>
              <tr>
                <td><span class="cell-main"><?= e($distribution['name']) ?></span><span class="cell-sub"><?= e($distribution['kelurahan']) ?>, <?= e($distribution['kecamatan']) ?></span></td>
                <td><?= tanggal($distribution['scheduled_date']) ?><span class="cell-sub">dibuat <?= tanggal($distribution['created_at']) ?></span></td>
                <td><?= (int) $distribution['item_count'] ?> jenis</td>
                <td><?= badge((string) $distribution['priority']) ?></td>
                <td><?= badge((string) $distribution['status']) ?></td>
                <td><?= $distribution['proof_file'] ? '<a href="' . e(upload_url($distribution['proof_file'])) . '" target="_blank" rel="noopener">Lihat</a>' : '<span class="muted">Belum</span>' ?></td>
                <td class="text-right">
                  <div class="table-actions">
                    <?php if ($distribution['status'] === 'scheduled'): ?>
                      <form method="post" action="<?= url('foodbank/distributions.php' . ($status !== 'active' ? '?status=' . urlencode($status) : '')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="distribution_id" value="<?= (int) $distribution['id'] ?>">
                        <input type="hidden" name="action" value="start">
                        <button class="btn btn-secondary btn-sm" type="submit">Mulai kirim</button>
                      </form>
                    <?php endif; ?>
                    <a class="btn btn-secondary btn-sm" href="<?= url('foodbank/distribution-detail.php?id=' . (int) $distribution['id']) ?>">Detail</a>
                  </div>
                </td>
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
