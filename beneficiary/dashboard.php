<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('beneficiary');

$user = auth_user();
$beneficiary = beneficiary_for_user((int) $user['id']);

$requests = [];
$latest = null;
$latestNeed = null;
$needItems = [];
$latestDistribution = null;
$receivedCount = 0;
$activeCount = 0;

if ($beneficiary) {
    $stmt = db()->prepare('SELECT * FROM aid_requests WHERE beneficiary_id = ? ORDER BY created_at DESC');
    $stmt->execute([$beneficiary['id']]);
    $requests = $stmt->fetchAll();
    $latest = $requests[0] ?? null;
    foreach ($requests as $request) {
        if ($request['status'] === 'received') {
            $receivedCount++;
        }
        if (in_array($request['status'], ['pending', 'verified', 'scheduled'], true)) {
            $activeCount++;
        }
    }
    if ($latest) {
        $stmt = db()->prepare('SELECT * FROM food_needs WHERE aid_request_id = ? LIMIT 1');
        $stmt->execute([$latest['id']]);
        $latestNeed = $stmt->fetch() ?: null;
        if ($latestNeed) {
            $needItems = need_items((int) $latestNeed['id']);
        }
        $stmt = db()->prepare('SELECT * FROM distributions WHERE aid_request_id = ? ORDER BY created_at DESC LIMIT 1');
        $stmt->execute([$latest['id']]);
        $latestDistribution = $stmt->fetch() ?: null;
    }
}

$panel = ['title' => 'Belum ada pengajuan', 'text' => 'Ajukan permohonan bantuan agar puskesmas dapat memverifikasi kebutuhan Anda.', 'status' => 'pending', 'icon' => 'file-plus'];
if ($latest) {
    $panel = match ($latest['status']) {
        'pending' => ['title' => 'Menunggu verifikasi puskesmas', 'text' => 'Puskesmas akan memeriksa kelayakan dan kondisi gizi keluarga Anda. Anda tidak perlu mengajukan ulang.', 'status' => 'pending', 'icon' => 'clock'],
        'verified' => ['title' => 'Terverifikasi, menunggu pencocokan', 'text' => 'Kebutuhan pangan Anda sudah ditentukan puskesmas dan diteruskan ke food bank untuk dicocokkan dengan stok.', 'status' => 'verified', 'icon' => 'shield'],
        'scheduled' => ['title' => 'Bantuan dijadwalkan', 'text' => 'Food bank sudah menyiapkan bantuan. Periksa tanggal dan alamat penyaluran pada bagian penyaluran.', 'status' => 'scheduled', 'icon' => 'truck'],
        'received' => ['title' => 'Bantuan sudah diterima', 'text' => 'Terima kasih telah mengonfirmasi. Riwayat bantuan tetap tersimpan di akun Anda.', 'status' => 'received', 'icon' => 'check'],
        'rejected' => ['title' => 'Pengajuan ditolak', 'text' => $latest['rejection_note'] ?: 'Lengkapi data lalu ajukan kembali.', 'status' => 'rejected', 'icon' => 'alert'],
        'cancelled' => ['title' => 'Pengajuan dibatalkan', 'text' => 'Pengajuan ini tidak dilanjutkan. Anda dapat mengajukan bantuan baru bila diperlukan.', 'status' => 'cancelled', 'icon' => 'x'],
        default => $panel,
    };
}

$canRequest = $activeCount === 0;
app_head('Dashboard', 'Ringkasan bantuan pangan Anda', 'dashboard.php', '<a class="btn btn-sm" href="' . url('beneficiary/request.php') . '">' . icon('plus') . 'Ajukan Bantuan</a>');

if (!$beneficiary) {
    echo '<div class="notice notice-warning">' . icon('alert') . '<span>Profil penerima bantuan belum terhubung ke akun ini. Hubungi puskesmas atau admin.</span></div>';
    app_foot();
    exit;
}
?>
<div class="status-panel" style="margin-bottom:20px">
  <span class="status-icon"><?= icon($panel['icon']) ?></span>
  <div>
    <div class="flex-between" style="justify-content:flex-start;gap:12px;margin-bottom:4px">
      <h2><?= e($panel['title']) ?></h2>
      <?= badge((string) $panel['status']) ?>
    </div>
    <p><?= e($panel['text']) ?></p>
    <?php if ($latest && $latest['status'] === 'rejected'): ?>
      <p class="small" style="margin-top:8px">Catatan puskesmas: <?= e($latest['rejection_note'] ?: 'Tidak ada catatan.') ?></p>
    <?php endif; ?>
  </div>
</div>

<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Pengajuan aktif', (string) $activeCount, $canRequest ? 'Tidak ada pengajuan berjalan' : 'Sedang diproses', 'file'); ?>
  <?php stat_tile('Kebutuhan pangan', $latestNeed ? (string) count($needItems) . ' jenis' : '—', $latestNeed ? 'Ditetapkan puskesmas' : 'Belum ditentukan', 'bowl'); ?>
  <?php stat_tile('Jadwal penyaluran', $latestDistribution ? tanggal($latestDistribution['scheduled_date']) : '—', $latestDistribution ? status_label((string) $latestDistribution['status']) : 'Belum dijadwalkan', 'truck'); ?>
  <?php stat_tile('Bantuan diterima', (string) $receivedCount, 'Dikonfirmasi oleh Anda', 'check'); ?>
</div>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-head">
        <div><h2>Pengajuan terakhir</h2><p><?= $latest ? 'Diajukan ' . tanggal($latest['created_at'], true) : 'Belum ada pengajuan' ?></p></div>
        <?php if ($latest): ?><?= badge((string) $latest['status']) ?><?php endif; ?>
      </div>
      <div class="card-body">
        <?php if (!$latest): ?>
          <?php empty_state('Mulai pengajuan bantuan', 'Isi formulir permohonan bantuan. Puskesmas akan memverifikasi kelayakan dan menentukan kebutuhan pangan keluarga Anda.', '<a class="btn" href="' . url('beneficiary/request.php') . '">Ajukan Bantuan</a>'); ?>
        <?php else: ?>
          <dl class="detail-list">
            <div><dt>Tanggal pengajuan</dt><dd><?= tanggal($latest['created_at'], true) ?></dd></div>
            <div><dt>Prioritas</dt><dd><?= $latest['priority'] ? badge((string) $latest['priority']) : '<span class="muted">Belum ditentukan</span>' ?></dd></div>
            <div><dt>Jumlah anggota keluarga</dt><dd><?= (int) $latest['family_size'] ?> orang</dd></div>
            <div><dt>Penghasilan saat mengajukan</dt><dd><?= rupiah($latest['income_monthly']) ?></dd></div>
            <div class="field-full" style="grid-column:1/-1"><dt>Alasan pengajuan</dt><dd><?= e($latest['reason']) ?></dd></div>
          </dl>
          <ul class="timeline" style="margin-top:22px">
            <?php
              $steps = [
                  ['Diajukan', tanggal($latest['created_at'], true), true, $latest['status'] === 'pending'],
                  ['Diverifikasi puskesmas', $latest['verified_at'] ? tanggal($latest['verified_at'], true) : 'Menunggu', in_array($latest['status'], ['verified', 'scheduled', 'received'], true), $latest['status'] === 'verified'],
                  ['Dicocokkan & dijadwalkan', $latestDistribution ? tanggal($latestDistribution['scheduled_date']) : 'Menunggu', in_array($latest['status'], ['scheduled', 'received'], true), $latest['status'] === 'scheduled'],
                  ['Diterima', $latest['status'] === 'received' ? 'Sudah dikonfirmasi' : 'Menunggu', $latest['status'] === 'received', false],
              ];
              foreach ($steps as [$label, $meta, $done, $active]):
            ?>
              <li class="<?= $done ? 'is-done' : ($active ? 'is-active' : '') ?>">
                <strong><?= e($label) ?></strong>
                <span><?= e($meta) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
          <?php if ($latest['status'] === 'rejected' && $canRequest): ?>
            <div class="notice notice-danger" style="margin-top:18px"><?= icon('alert') ?><span>Anda dapat memperbaiki data profil lalu mengajukan kembali.</span></div>
            <div class="form-actions" style="justify-content:flex-start">
              <a class="btn" href="<?= url('beneficiary/request.php') ?>">Ajukan Ulang</a>
              <a class="btn btn-secondary" href="<?= url('beneficiary/profile.php') ?>">Perbaiki Profil</a>
            </div>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($latestNeed): ?>
      <div class="card">
        <div class="card-head">
          <div><h2>Kebutuhan pangan ditetapkan puskesmas</h2><p><?= e($latestNeed['nutrition_note'] ?: 'Kebutuhan mengikuti kondisi gizi penerima.') ?></p></div>
          <?= badge((string) $latestNeed['status']) ?>
        </div>
        <div class="card-body">
          <div class="table-wrap">
            <table class="table">
              <thead><tr><th>Jenis pangan</th><th>Jumlah</th><th>Satuan</th></tr></thead>
              <tbody>
                <?php foreach ($needItems as $item): ?>
                  <tr><td class="cell-main"><?= e($item['name']) ?></td><td><?= number_id($item['qty'], fmod((float) $item['qty'], 1.0) === 0.0 ? 0 : 1) ?></td><td><?= e($item['unit']) ?></td></tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="form-actions" style="justify-content:flex-start">
            <a class="link-login" href="<?= url('beneficiary/food-needs.php') ?>">Lihat detail kebutuhan <?= icon('arrow-right') ?></a>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <div>
    <div class="card">
      <div class="card-head"><h2>Penyaluran</h2></div>
      <div class="card-body">
        <?php if (!$latestDistribution): ?>
          <p class="small muted">Belum ada jadwal penyaluran. Jadwal dibuat setelah food bank menyetujui pencocokan stok.</p>
          <a class="btn btn-secondary btn-block" href="<?= url('beneficiary/distribution.php') ?>">Halaman penyaluran</a>
        <?php else: ?>
          <div class="kv-list">
            <div class="kv-row"><span>Status</span><?= badge((string) $latestDistribution['status']) ?></div>
            <div class="kv-row"><span>Tanggal</span><strong><?= tanggal($latestDistribution['scheduled_date']) ?></strong></div>
            <div class="kv-row"><span>Alamat</span><strong><?= e($latestDistribution['address']) ?></strong></div>
            <div class="kv-row"><span>Bukti</span><strong><?= $latestDistribution['proof_file'] ? 'Sudah diunggah' : 'Belum ada' ?></strong></div>
          </div>
          <?php if ($latestDistribution['status'] === 'delivered'): ?>
            <div class="notice notice-warning" style="margin-top:14px"><?= icon('alert') ?><span>Bantuan sudah diantar. Konfirmasikan penerimaan pada halaman penyaluran.</span></div>
          <?php endif; ?>
          <a class="btn btn-soft btn-block" style="margin-top:14px" href="<?= url('beneficiary/distribution.php') ?>">Buka status penyaluran</a>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><h2>Akses cepat</h2></div>
      <div class="card-body" style="display:grid;gap:10px">
        <a class="btn btn-secondary" href="<?= url('beneficiary/verification-status.php') ?>"><?= icon('shield') ?>Status verifikasi</a>
        <a class="btn btn-secondary" href="<?= url('beneficiary/history.php') ?>"><?= icon('history') ?>Riwayat bantuan</a>
        <a class="btn btn-secondary" href="<?= url('beneficiary/profile.php') ?>"><?= icon('user') ?>Profil & data keluarga</a>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><h2>Data penerima</h2></div>
      <div class="card-body">
        <div class="kv-list">
          <div class="kv-row"><span>NIK</span><strong><?= e(substr((string) $beneficiary['nik'], 0, 4)) ?>••••••<?= e(substr((string) $beneficiary['nik'], -4)) ?></strong></div>
          <div class="kv-row"><span>Status gizi</span><?= badge((string) $beneficiary['nutrition_status']) ?></div>
          <div class="kv-row"><span>Puskesmas</span><strong><?= e($user['institution_name'] ?: 'Puskesmas pendamping') ?></strong></div>
          <div class="kv-row"><span>Kelurahan</span><strong><?= e($beneficiary['kelurahan']) ?>, <?= e($beneficiary['kecamatan']) ?></strong></div>
        </div>
      </div>
    </div>
  </div>
</div>
<?php
app_foot();
