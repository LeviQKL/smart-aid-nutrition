<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('beneficiary');

$user = auth_user();
$beneficiary = beneficiary_for_user((int) $user['id']);
$needs = [];

if ($beneficiary) {
    $stmt = db()->prepare("SELECT n.*, r.created_at AS request_date,
            (SELECT status FROM distributions WHERE food_need_id = n.id ORDER BY id DESC LIMIT 1) AS distribution_status,
            (SELECT scheduled_date FROM distributions WHERE food_need_id = n.id ORDER BY id DESC LIMIT 1) AS scheduled_date
        FROM food_needs n
        JOIN aid_requests r ON r.id = n.aid_request_id
        WHERE r.beneficiary_id = ?
        ORDER BY n.created_at DESC");
    $stmt->execute([$beneficiary['id']]);
    $needs = $stmt->fetchAll();
}

app_head('Kebutuhan Pangan', 'Daftar pangan yang ditetapkan puskesmas untuk Anda', 'food-needs.php');
?>
<?php if ($needs === []): ?>
  <div class="card"><?php empty_state('Belum ada kebutuhan pangan', 'Puskesmas akan menentukan jenis dan jumlah pangan setelah pengajuan Anda diverifikasi.', '<a class="btn" href="' . url('beneficiary/verification-status.php') . '">Lihat status verifikasi</a>'); ?></div>
<?php else: ?>
  <div class="notice" style="margin-bottom:18px"><?= icon('bowl') ?><span>Daftar ini ditetapkan puskesmas berdasarkan kondisi gizi dan jumlah anggota keluarga. Anda tidak perlu mengubahnya sendiri.</span></div>
  <div class="grid" style="gap:18px">
    <?php foreach ($needs as $need): ?>
      <?php $items = need_items((int) $need['id']); ?>
      <article class="card">
        <div class="card-head">
          <div>
            <h2>Kebutuhan <?= tanggal($need['created_at']) ?></h2>
            <p>Diteruskan ke food bank <?= $need['sent_at'] ? tanggal($need['sent_at'], true) : 'menunggu pengiriman' ?></p>
          </div>
          <div class="page-actions">
            <?= badge((string) $need['priority']) ?>
            <?= badge((string) $need['status']) ?>
          </div>
        </div>
        <div class="card-body">
          <?php if ($need['nutrition_note']): ?>
            <div class="notice" style="margin-bottom:16px"><?= icon('heart-pulse') ?><span><?= e($need['nutrition_note']) ?></span></div>
          <?php endif; ?>
          <div class="two-col">
            <div class="table-wrap">
              <table class="table">
                <thead><tr><th>Jenis pangan</th><th>Jumlah</th><th>Satuan</th></tr></thead>
                <tbody>
                  <?php foreach ($items as $item): ?>
                    <tr><td class="cell-main"><?= e($item['name']) ?></td><td><?= number_id($item['qty'], fmod((float) $item['qty'], 1.0) === 0.0 ? 0 : 1) ?></td><td><?= e($item['unit']) ?></td></tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <div>
              <div class="kv-list">
                <div class="kv-row"><span>Prioritas bantuan</span><?= badge((string) $need['priority']) ?></div>
                <div class="kv-row"><span>Status kebutuhan</span><strong><?= e(status_label((string) $need['status'])) ?></strong></div>
                <div class="kv-row"><span>Jadwal penyaluran</span><strong><?= $need['scheduled_date'] ? tanggal($need['scheduled_date']) : 'Belum dijadwalkan' ?></strong></div>
                <div class="kv-row"><span>Status penyaluran</span><strong><?= $need['distribution_status'] ? status_label((string) $need['distribution_status']) : 'Belum ada' ?></strong></div>
              </div>
              <?php if ($need['distribution_status']): ?>
                <a class="btn btn-secondary btn-block" style="margin-top:14px" href="<?= url('beneficiary/distribution.php') ?>">Lihat penyaluran</a>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php
app_foot();
