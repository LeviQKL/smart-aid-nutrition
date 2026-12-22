<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('beneficiary');

$user = auth_user();
$beneficiary = beneficiary_for_user((int) $user['id']);
$requests = [];

if ($beneficiary) {
    $stmt = db()->prepare("SELECT r.*,
            (SELECT id FROM food_needs WHERE aid_request_id = r.id LIMIT 1) AS need_id,
            (SELECT status FROM food_needs WHERE aid_request_id = r.id LIMIT 1) AS need_status,
            (SELECT nutrition_note FROM food_needs WHERE aid_request_id = r.id LIMIT 1) AS nutrition_note,
            (SELECT status FROM distributions WHERE aid_request_id = r.id ORDER BY id DESC LIMIT 1) AS distribution_status,
            (SELECT scheduled_date FROM distributions WHERE aid_request_id = r.id ORDER BY id DESC LIMIT 1) AS scheduled_date
        FROM aid_requests r
        WHERE r.beneficiary_id = ?
        ORDER BY r.created_at DESC");
    $stmt->execute([$beneficiary['id']]);
    $requests = $stmt->fetchAll();
}

app_head('Status Verifikasi', 'Perkembangan pengajuan bantuan Anda', 'verification-status.php', '<a class="btn btn-sm" href="' . url('beneficiary/request.php') . '">' . icon('plus') . 'Ajukan Bantuan</a>');
?>
<?php if ($requests === []): ?>
  <div class="card"><?php empty_state('Belum ada pengajuan', 'Status verifikasi akan tampil setelah Anda mengirim permohonan bantuan.', '<a class="btn" href="' . url('beneficiary/request.php') . '">Ajukan Bantuan</a>'); ?></div>
<?php else: ?>
  <div class="notice" style="margin-bottom:18px"><?= icon('shield') ?><span>Verifikasi kelayakan dilakukan puskesmas. Food bank tidak dapat mengubah status verifikasi penerima.</span></div>
  <div class="grid" style="gap:18px">
    <?php foreach ($requests as $index => $request): ?>
      <?php
        $isLatest = $index === 0;
        $verified = in_array($request['status'], ['verified', 'scheduled', 'received'], true);
        $scheduled = in_array($request['status'], ['scheduled', 'received'], true);
        $received = $request['status'] === 'received';
      ?>
      <article class="card">
        <div class="card-head">
          <div>
            <h2>Pengajuan <?= tanggal($request['created_at']) ?></h2>
            <p>Nomor #<?= str_pad((string) $request['id'], 4, '0', STR_PAD_LEFT) ?><?= $isLatest ? ' · pengajuan terbaru' : '' ?></p>
          </div>
          <div class="page-actions">
            <?php if ($request['priority']): ?><?= badge((string) $request['priority'], 'Prioritas ' . status_label((string) $request['priority'])) ?><?php endif; ?>
            <?= badge((string) $request['status']) ?>
          </div>
        </div>
        <div class="card-body">
          <div class="two-col" style="grid-template-columns:1.4fr 1fr">
            <div>
              <ul class="timeline">
                <li class="is-done"><strong>Pengajuan dikirim</strong><span><?= tanggal($request['created_at'], true) ?></span></li>
                <li class="<?= $request['status'] === 'rejected' ? '' : ($verified ? 'is-done' : 'is-active') ?>">
                  <strong><?= $request['status'] === 'rejected' ? 'Verifikasi tidak disetujui' : 'Verifikasi puskesmas' ?></strong>
                  <span><?= $request['verified_at'] ? tanggal($request['verified_at'], true) : 'Sedang menunggu pemeriksaan' ?></span>
                </li>
                <li class="<?= $scheduled ? 'is-done' : '' ?>"><strong>Pencocokan & jadwal food bank</strong><span><?= $request['scheduled_date'] ? 'Dijadwalkan ' . tanggal($request['scheduled_date']) : 'Menunggu kebutuhan diverifikasi' ?></span></li>
                <li class="<?= $received ? 'is-done' : '' ?>"><strong>Bantuan diterima</strong><span><?= $received ? 'Sudah dikonfirmasi' : 'Belum dikonfirmasi' ?></span></li>
              </ul>
              <?php if ($request['status'] === 'rejected'): ?>
                <div class="notice notice-danger" style="margin-top:14px"><?= icon('alert') ?><span><?= e($request['rejection_note'] ?: 'Pengajuan belum dapat disetujui. Hubungi puskesmas untuk keterangan lebih lanjut.') ?></span></div>
              <?php endif; ?>
            </div>
            <div>
              <div class="kv-list">
                <div class="kv-row"><span>Jumlah anggota</span><strong><?= (int) $request['family_size'] ?> orang</strong></div>
                <div class="kv-row"><span>Penghasilan</span><strong><?= rupiah($request['income_monthly']) ?></strong></div>
                <div class="kv-row"><span>Kebutuhan pangan</span><strong><?= $request['need_id'] ? 'Sudah ditentukan' : 'Belum ditentukan' ?></strong></div>
                <div class="kv-row"><span>Status penyaluran</span><strong><?= $request['distribution_status'] ? status_label((string) $request['distribution_status']) : 'Belum ada' ?></strong></div>
                <div class="kv-row"><span>Dokumen</span><strong><?= $request['document_file'] ? 'Terlampir' : 'Tidak ada' ?></strong></div>
              </div>
              <?php if ($request['reason']): ?>
                <p class="small muted" style="margin-top:14px;margin-bottom:0">Alasan: <?= e($request['reason']) ?></p>
              <?php endif; ?>
              <div class="page-actions" style="margin-top:16px">
                <?php if ($request['need_id']): ?><a class="btn btn-secondary btn-sm" href="<?= url('beneficiary/food-needs.php') ?>">Kebutuhan pangan</a><?php endif; ?>
                <?php if ($request['distribution_status']): ?><a class="btn btn-secondary btn-sm" href="<?= url('beneficiary/distribution.php') ?>">Penyaluran</a><?php endif; ?>
              </div>
            </div>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php
app_foot();
