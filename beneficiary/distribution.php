<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('beneficiary');

$user = auth_user();
$beneficiary = beneficiary_for_user((int) $user['id']);

if (!$beneficiary) {
    flash('error', 'Profil penerima bantuan tidak ditemukan.');
    redirect('beneficiary/dashboard.php');
}

if (is_post()) {
    verify_csrf();
    $distributionId = input_int('distribution_id');
    $stmt = db()->prepare('SELECT d.* FROM distributions d JOIN aid_requests r ON r.id = d.aid_request_id
        WHERE d.id = ? AND r.beneficiary_id = ? LIMIT 1');
    $stmt->execute([$distributionId, $beneficiary['id']]);
    $distribution = $stmt->fetch();

    if (!$distribution) {
        flash('error', 'Data penyaluran tidak ditemukan pada akun Anda.');
    } elseif ($distribution['status'] !== 'delivered') {
        flash('warning', 'Konfirmasi hanya dapat dilakukan setelah bantuan ditandai terkirim oleh food bank.');
    } else {
        try {
            advance_distribution($distributionId, 'received', (int) $user['id']);
            flash('success', 'Terima kasih. Penerimaan bantuan sudah dikonfirmasi.');
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
        }
    }
    redirect('beneficiary/distribution.php');
}

$stmt = db()->prepare("SELECT d.*, n.priority, n.nutrition_note,
        (SELECT COUNT(*) FROM distribution_items i WHERE i.distribution_id = d.id) AS item_count
    FROM distributions d
    JOIN aid_requests r ON r.id = d.aid_request_id
    JOIN food_needs n ON n.id = d.food_need_id
    WHERE r.beneficiary_id = ?
    ORDER BY d.scheduled_date DESC, d.id DESC");
$stmt->execute([$beneficiary['id']]);
$distributions = $stmt->fetchAll();

app_head('Penyaluran Bantuan', 'Jadwal, status, dan konfirmasi penerimaan', 'distribution.php');
?>
<?php if ($distributions === []): ?>
  <div class="card"><?php empty_state('Belum ada jadwal penyaluran', 'Jadwal akan muncul setelah food bank mencocokkan kebutuhan Anda dengan stok yang tersedia.', '<a class="btn" href="' . url('beneficiary/food-needs.php') . '">Lihat kebutuhan pangan</a>'); ?></div>
<?php else: ?>
  <div class="notice" style="margin-bottom:18px"><?= icon('truck') ?><span>Konfirmasi penerimaan hanya aktif setelah food bank menandai bantuan sebagai terkirim dan mengunggah bukti.</span></div>
  <div class="grid" style="gap:18px">
    <?php foreach ($distributions as $distribution): ?>
      <?php
        $items = distribution_items((int) $distribution['id']);
        $steps = ['scheduled', 'on_delivery', 'delivered', 'received'];
        $currentIndex = array_search($distribution['status'], $steps, true);
        $cancelled = $distribution['status'] === 'cancelled';
      ?>
      <article class="card">
        <div class="card-head">
          <div>
            <h2>Penyaluran <?= tanggal($distribution['scheduled_date']) ?></h2>
            <p><?= (int) $distribution['item_count'] ?> jenis pangan · <?= e($distribution['address']) ?></p>
          </div>
          <div class="page-actions"><?= badge((string) $distribution['priority']) ?><?= badge((string) $distribution['status']) ?></div>
        </div>
        <div class="card-body">
          <?php if ($cancelled): ?>
            <div class="notice notice-danger" style="margin-bottom:16px"><?= icon('alert') ?><span>Penyaluran ini dibatalkan. Food bank akan menjadwalkan ulang atau menghubungi Anda.</span></div>
          <?php else: ?>
            <ul class="timeline" style="margin-bottom:20px">
              <li class="<?= $currentIndex >= 0 && (!$cancelled) ? 'is-done' : '' ?>"><strong>Dijadwalkan</strong><span><?= tanggal($distribution['scheduled_date']) ?></span></li>
              <li class="<?= $currentIndex >= 1 && !$cancelled ? 'is-done' : '' ?>"><strong>Dalam pengiriman</strong><span><?= in_array($distribution['status'], ['on_delivery', 'delivered', 'received'], true) ? 'Bantuan menuju lokasi' : 'Menunggu hari penyaluran' ?></span></li>
              <li class="<?= $currentIndex >= 2 && !$cancelled ? 'is-done' : '' ?>"><strong>Terkirim</strong><span><?= $distribution['delivered_at'] ? tanggal($distribution['delivered_at'], true) : 'Belum dikonfirmasi food bank' ?></span></li>
              <li class="<?= $currentIndex >= 3 ? 'is-done' : '' ?>"><strong>Diterima penerima</strong><span><?= $distribution['received_at'] ? tanggal($distribution['received_at'], true) : 'Menunggu konfirmasi Anda' ?></span></li>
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
              <?php if ($distribution['nutrition_note']): ?>
                <p class="small muted" style="margin-top:12px;margin-bottom:0">Catatan gizi: <?= e($distribution['nutrition_note']) ?></p>
              <?php endif; ?>
            </div>
            <div>
              <p class="field-label" style="margin-bottom:8px">Bukti penyaluran</p>
              <?php if ($distribution['proof_file']): ?>
                <a href="<?= e(upload_url($distribution['proof_file'])) ?>" target="_blank" rel="noopener">
                  <img src="<?= e(upload_url($distribution['proof_file'])) ?>" alt="Bukti penyaluran <?= e(tanggal($distribution['scheduled_date'])) ?>" style="width:100%;border-radius:12px;border:1px solid var(--line)">
                </a>
                <p class="help">Klik gambar untuk membuka ukuran penuh.</p>
              <?php else: ?>
                <div class="notice"><?= icon('upload') ?><span>Bukti belum diunggah. Food bank mengunggah bukti saat menandai bantuan terkirim.</span></div>
              <?php endif; ?>
            </div>
          </div>

          <?php if ($distribution['status'] === 'delivered'): ?>
            <div class="notice notice-warning" style="margin-top:16px"><?= icon('alert') ?><span>Bantuan sudah diantar. Konfirmasikan hanya jika Anda benar-benar menerima paket.</span></div>
            <form method="post" action="<?= url('beneficiary/distribution.php') ?>" data-confirm="Konfirmasi bahwa bantuan sudah Anda terima?" style="margin-top:12px">
              <?= csrf_field() ?>
              <input type="hidden" name="distribution_id" value="<?= (int) $distribution['id'] ?>">
              <button class="btn" type="submit"><?= icon('check') ?>Konfirmasi Bantuan Diterima</button>
            </form>
          <?php elseif ($distribution['status'] === 'received'): ?>
            <div class="notice notice-success" style="margin-top:16px"><?= icon('check') ?><span>Penerimaan sudah dikonfirmasi pada <?= tanggal($distribution['received_at'], true) ?>. Terima kasih.</span></div>
          <?php elseif ($distribution['status'] === 'scheduled'): ?>
            <div class="notice" style="margin-top:16px"><?= icon('calendar') ?><span>Food bank akan memperbarui status saat bantuan dalam perjalanan.</span></div>
          <?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php
app_foot();
