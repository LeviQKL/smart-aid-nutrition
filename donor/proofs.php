<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('donor');

$user = auth_user();
$proofs = donor_distributions((int) $user['id']);
$received = 0;
foreach ($proofs as $proof) {
    if ($proof['status'] === 'received') {
        $received++;
    }
}

app_head('Bukti Penyaluran', 'Penyaluran yang dapat ditelusuri ke donasi Anda', 'proofs.php', '<a class="btn btn-sm" href="' . url('donor/donate-food.php') . '">' . icon('plus') . 'Donasi Makanan</a>');
?>
<div class="notice" style="margin-bottom:18px"><?= icon('shield') ?><span>Bukti yang tampil hanya penyaluran yang memakai stok dari donasi Anda. Nama, NIK, dan alamat lengkap penerima tidak ditampilkan.</span></div>

<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Penyaluran terlacak', (string) count($proofs), 'Terkait donasi makanan atau dana Anda', 'truck'); ?>
  <?php stat_tile('Sudah diterima', (string) $received, 'Dikonfirmasi penerima', 'check'); ?>
  <?php stat_tile('Bukti terunggah', (string) count($proofs), 'Foto penyaluran dari food bank', 'image'); ?>
</div>

<?php if ($proofs === []): ?>
  <div class="card">
    <?php empty_state('Belum ada bukti penyaluran', 'Bukti muncul setelah stok dari donasi Anda dicocokkan dengan kebutuhan, disalurkan, lalu food bank mengunggah foto bukti.', '<a class="btn" href="' . url('donor/donations.php') . '">Lihat donasi saya</a>'); ?>
  </div>
<?php else: ?>
  <div class="grid grid-2">
    <?php foreach ($proofs as $proof): ?>
      <article class="card">
        <div class="card-head">
          <div>
            <h2>Penyaluran <?= tanggal($proof['scheduled_date']) ?></h2>
            <p><?= e($proof['kelurahan'] ?: 'Wilayah penerima') ?><?= $proof['kecamatan'] ? ', ' . e($proof['kecamatan']) : '' ?> · <?= (int) $proof['item_count'] ?> jenis pangan</p>
          </div>
          <?= badge((string) $proof['status']) ?>
        </div>
        <div class="card-body">
          <?php if ($proof['proof_file']): ?>
            <a href="<?= e(upload_url($proof['proof_file'])) ?>" target="_blank" rel="noopener">
              <img src="<?= e(upload_url($proof['proof_file'])) ?>" alt="Bukti penyaluran <?= e($proof['kelurahan']) ?> tanggal <?= e(tanggal($proof['scheduled_date'])) ?>" style="width:100%;aspect-ratio:4/3;object-fit:cover;border-radius:14px;border:1px solid var(--line);display:block">
            </a>
          <?php endif; ?>
          <div class="kv-list" style="margin-top:16px">
            <div class="kv-row"><span>Prioritas kebutuhan</span><?= $proof['priority'] ? badge((string) $proof['priority']) : '<span class="muted">—</span>' ?></div>
            <div class="kv-row"><span>Status distribusi</span><?= badge((string) $proof['status']) ?></div>
            <div class="kv-row"><span>Diterima penerima</span><strong><?= $proof['received_at'] ? tanggal($proof['received_at'], true) : 'Menunggu konfirmasi' ?></strong></div>
          </div>
          <?php if ($proof['note']): ?><p class="help" style="margin:12px 0 0">Catatan food bank: <?= e($proof['note']) ?></p><?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php
app_foot();
