<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('beneficiary');

$user = auth_user();
$beneficiary = beneficiary_for_user((int) $user['id']);
$history = [];
$received = 0;
$rejected = 0;

if ($beneficiary) {
    $stmt = db()->prepare("SELECT r.*,
            (SELECT status FROM food_needs WHERE aid_request_id = r.id LIMIT 1) AS need_status,
            (SELECT status FROM distributions WHERE aid_request_id = r.id ORDER BY id DESC LIMIT 1) AS distribution_status,
            (SELECT scheduled_date FROM distributions WHERE aid_request_id = r.id ORDER BY id DESC LIMIT 1) AS scheduled_date,
            (SELECT received_at FROM distributions WHERE aid_request_id = r.id ORDER BY id DESC LIMIT 1) AS received_at
        FROM aid_requests r
        WHERE r.beneficiary_id = ?
        ORDER BY r.created_at DESC");
    $stmt->execute([$beneficiary['id']]);
    $history = $stmt->fetchAll();
    foreach ($history as $row) {
        if ($row['status'] === 'received') {
            $received++;
        }
        if ($row['status'] === 'rejected') {
            $rejected++;
        }
    }
}

app_head('Riwayat Bantuan', 'Seluruh pengajuan dan penyaluran yang tercatat', 'history.php');
?>
<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Total pengajuan', (string) count($history), 'Sejak akun dibuat', 'file'); ?>
  <?php stat_tile('Diterima', (string) $received, 'Dikonfirmasi penerima', 'check'); ?>
  <?php stat_tile('Ditolak', (string) $rejected, 'Dapat diajukan ulang', 'circle-close'); ?>
</div>

<div class="card">
  <div class="card-head">
    <div><h2>Riwayat pengajuan</h2><p>Urut dari yang terbaru. Setiap baris terhubung ke kebutuhan dan penyaluran.</p></div>
  </div>
  <?php if ($history === []): ?>
    <?php empty_state('Belum ada riwayat', 'Riwayat akan terisi setelah Anda mengajukan bantuan pertama.', '<a class="btn" href="' . url('beneficiary/request.php') . '">Ajukan Bantuan</a>'); ?>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr><th>Tanggal</th><th>Prioritas</th><th>Status pengajuan</th><th>Kebutuhan</th><th>Penyaluran</th><th>Diterima</th></tr>
        </thead>
        <tbody>
          <?php foreach ($history as $row): ?>
            <tr>
              <td><span class="cell-main"><?= tanggal($row['created_at']) ?></span><span class="cell-sub">#<?= str_pad((string) $row['id'], 4, '0', STR_PAD_LEFT) ?></span></td>
              <td><?= $row['priority'] ? badge((string) $row['priority']) : '<span class="muted">—</span>' ?></td>
              <td><?= badge((string) $row['status']) ?></td>
              <td><?= $row['need_status'] ? status_label((string) $row['need_status']) : '<span class="muted">Belum</span>' ?></td>
              <td>
                <?php if ($row['distribution_status']): ?>
                  <?= badge((string) $row['distribution_status']) ?>
                  <?php if ($row['scheduled_date']): ?><span class="cell-sub"><?= tanggal($row['scheduled_date']) ?></span><?php endif; ?>
                <?php else: ?>
                  <span class="muted">—</span>
                <?php endif; ?>
              </td>
              <td><?= $row['received_at'] ? tanggal($row['received_at']) : '<span class="muted">—</span>' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="card-foot">
      <div class="page-actions">
        <a class="btn btn-secondary btn-sm" href="<?= url('beneficiary/distribution.php') ?>">Status penyaluran</a>
        <button class="btn btn-ghost btn-sm" type="button" data-print><?= icon('printer') ?>Cetak riwayat</button>
      </div>
    </div>
  <?php endif; ?>
</div>
<?php
app_foot();
