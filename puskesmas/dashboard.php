<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('puskesmas');

$user = auth_user();
$institutionId = (int) ($user['institution_id'] ?? 0);
$institutionName = $user['institution_name'] ?: 'Puskesmas';

if ($institutionId === 0) {
    app_head('Dashboard', 'Akun puskesmas belum terhubung ke lembaga', 'dashboard.php');
    echo '<div class="notice notice-danger">' . icon('alert') . '<span>Akun ini belum terhubung ke lembaga puskesmas. Hubungi admin sistem.</span></div>';
    app_foot();
    exit;
}

$summaryStmt = db()->prepare("SELECT
    (SELECT COUNT(*) FROM beneficiaries WHERE puskesmas_id = ?) AS total_beneficiaries,
    (SELECT COUNT(*) FROM beneficiaries WHERE puskesmas_id = ? AND verified_at IS NOT NULL) AS verified_beneficiaries,
    (SELECT COUNT(*) FROM aid_requests WHERE puskesmas_id = ? AND status = 'pending') AS pending_requests,
    (SELECT COUNT(*) FROM food_needs WHERE puskesmas_id = ? AND status IN ('sent','partially_matched')) AS open_needs,
    (SELECT COUNT(*) FROM distributions d JOIN aid_requests r ON r.id = d.aid_request_id WHERE r.puskesmas_id = ? AND d.status IN ('scheduled','on_delivery','delivered')) AS active_distributions,
    (SELECT COUNT(*) FROM distributions d JOIN aid_requests r ON r.id = d.aid_request_id WHERE r.puskesmas_id = ? AND d.status = 'received') AS received_distributions");
$summaryStmt->execute(array_fill(0, 6, $institutionId));
$summary = $summaryStmt->fetch() ?: [];

$pendingStmt = db()->prepare("SELECT r.*, b.name, b.nik, b.kelurahan, b.family_size AS beneficiary_family, b.nutrition_status
    FROM aid_requests r
    JOIN beneficiaries b ON b.id = r.beneficiary_id
    WHERE r.puskesmas_id = ? AND r.status = 'pending'
    ORDER BY FIELD(b.nutrition_status, 'severe', 'stunting', 'at_risk', 'normal', 'unverified'), r.created_at ASC
    LIMIT 6");
$pendingStmt->execute([$institutionId]);
$pendingRequests = $pendingStmt->fetchAll();

$needsStmt = db()->prepare("SELECT n.*, b.kelurahan, b.kecamatan, r.family_size,
        (SELECT COUNT(*) FROM food_need_items i WHERE i.food_need_id = n.id) AS item_count,
        (SELECT COALESCE(SUM(i.qty), 0) FROM food_need_items i WHERE i.food_need_id = n.id) AS total_qty
    FROM food_needs n
    JOIN aid_requests r ON r.id = n.aid_request_id
    JOIN beneficiaries b ON b.id = r.beneficiary_id
    WHERE n.puskesmas_id = ? AND n.status IN ('sent','partially_matched','matched')
    ORDER BY FIELD(n.priority, 'urgent', 'high', 'medium', 'low'), n.created_at ASC
    LIMIT 5");
$needsStmt->execute([$institutionId]);
$openNeeds = $needsStmt->fetchAll();

$distributionStmt = db()->prepare("SELECT d.*, b.name, b.kelurahan, r.priority
    FROM distributions d
    JOIN aid_requests r ON r.id = d.aid_request_id
    JOIN beneficiaries b ON b.id = r.beneficiary_id
    WHERE r.puskesmas_id = ? AND d.status IN ('scheduled','on_delivery','delivered')
    ORDER BY d.scheduled_date ASC
    LIMIT 5");
$distributionStmt->execute([$institutionId]);
$upcomingDistributions = $distributionStmt->fetchAll();

$recentStmt = db()->prepare('SELECT * FROM beneficiaries WHERE puskesmas_id = ? ORDER BY created_at DESC LIMIT 5');
$recentStmt->execute([$institutionId]);
$recentBeneficiaries = $recentStmt->fetchAll();

app_head('Dashboard Puskesmas', 'Verifikasi penerima dan kebutuhan pangan ' . $institutionName, 'dashboard.php', '<a class="btn btn-sm" href="' . url('puskesmas/add-beneficiary.php') . '">' . icon('plus') . 'Tambah Penerima</a>');
?>
<?php if ((int) ($summary['pending_requests'] ?? 0) > 0): ?>
  <div class="status-panel" style="margin-bottom:20px">
    <span class="status-icon"><?= icon('shield') ?></span>
    <div>
      <h2><?= (int) $summary['pending_requests'] ?> pengajuan menunggu verifikasi</h2>
      <p>Periksa kelayakan, kondisi gizi, dan tentukan kebutuhan pangan sebelum diteruskan ke food bank.</p>
      <div class="page-actions" style="margin-top:12px">
        <a class="btn btn-sm" href="<?= url('puskesmas/verification.php') ?>">Buka antrean verifikasi <?= icon('arrow-right') ?></a>
      </div>
    </div>
  </div>
<?php else: ?>
  <div class="status-panel" style="margin-bottom:20px">
    <span class="status-icon"><?= icon('check') ?></span>
    <div>
      <h2>Tidak ada pengajuan yang menunggu</h2>
      <p>Antrean verifikasi bersih. Anda tetap dapat mendata warga yang belum memiliki akses website.</p>
      <div class="page-actions" style="margin-top:12px">
        <a class="btn btn-sm btn-secondary" href="<?= url('puskesmas/beneficiaries.php') ?>">Lihat data penerima</a>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Penerima binaan', (string) ($summary['total_beneficiaries'] ?? 0), ($summary['verified_beneficiaries'] ?? 0) . ' sudah terverifikasi', 'users'); ?>
  <?php stat_tile('Menunggu verifikasi', (string) ($summary['pending_requests'] ?? 0), 'Pengajuan warga', 'clock'); ?>
  <?php stat_tile('Kebutuhan terbuka', (string) ($summary['open_needs'] ?? 0), 'Sudah atau sedang dicocokkan', 'bowl'); ?>
  <?php stat_tile('Distribusi aktif', (string) ($summary['active_distributions'] ?? 0), ($summary['received_distributions'] ?? 0) . ' sudah diterima', 'truck'); ?>
</div>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-head">
        <div><h2>Antrean verifikasi</h2><p>Diurutkan dari kondisi gizi paling berisiko.</p></div>
        <a class="small" href="<?= url('puskesmas/verification.php') ?>">Semua pengajuan <?= icon('arrow-right') ?></a>
      </div>
      <?php if ($pendingRequests === []): ?>
        <?php empty_state('Antrean kosong', 'Pengajuan baru dari penerima binaan akan muncul di sini.', '<a class="btn btn-secondary" href="' . url('puskesmas/beneficiaries.php') . '">Lihat penerima</a>'); ?>
      <?php else: ?>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Penerima</th><th>Wilayah</th><th>Status gizi</th><th>Diajukan</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($pendingRequests as $request): ?>
                <tr>
                  <td><span class="cell-main"><?= e($request['name']) ?></span><span class="cell-sub">NIK <?= e(substr((string) $request['nik'], 0, 4)) ?>••••<?= e(substr((string) $request['nik'], -4)) ?> · <?= (int) $request['beneficiary_family'] ?> anggota</span></td>
                  <td><?= e($request['kelurahan']) ?></td>
                  <td><?= badge((string) $request['nutrition_status']) ?></td>
                  <td><?= tanggal($request['created_at']) ?></td>
                  <td class="text-right"><a class="btn btn-secondary btn-sm" href="<?= url('puskesmas/verify.php?id=' . (int) $request['id']) ?>">Periksa</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <div class="card">
      <div class="card-head">
        <div><h2>Kebutuhan pangan terbaru</h2><p>Daftar yang sudah diteruskan ke food bank.</p></div>
        <a class="small" href="<?= url('puskesmas/food-needs.php') ?>">Semua kebutuhan <?= icon('arrow-right') ?></a>
      </div>
      <?php if ($openNeeds === []): ?>
        <?php empty_state('Belum ada kebutuhan pangan', 'Kebutuhan dibuat saat Anda memverifikasi pengajuan penerima.', '<a class="btn btn-secondary" href="' . url('puskesmas/verification.php') . '">Buka verifikasi</a>'); ?>
      <?php else: ?>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Wilayah</th><th>Prioritas</th><th>Jenis pangan</th><th>Status</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($openNeeds as $need): ?>
                <tr>
                  <td><span class="cell-main"><?= e($need['kelurahan']) ?></span><span class="cell-sub"><?= (int) $need['family_size'] ?> anggota keluarga</span></td>
                  <td><?= badge((string) $need['priority']) ?></td>
                  <td><?= (int) $need['item_count'] ?> jenis</td>
                  <td><?= badge((string) $need['status']) ?></td>
                  <td class="text-right"><a class="icon-btn" href="<?= url('puskesmas/food-needs.php') ?>" aria-label="Lihat kebutuhan"><?= icon('eye') ?></a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-head"><h2>Pemantauan distribusi</h2></div>
      <div class="card-body">
        <?php if ($upcomingDistributions === []): ?>
          <p class="small muted" style="margin:0">Belum ada distribusi terjadwal untuk penerima binaan Anda.</p>
        <?php else: ?>
          <div class="kv-list">
            <?php foreach ($upcomingDistributions as $distribution): ?>
              <div class="kv-row" style="align-items:flex-start">
                <span><strong style="display:block;color:var(--ink)"><?= e($distribution['kelurahan']) ?></strong><?= tanggal($distribution['scheduled_date']) ?> · <?= e($distribution['name']) ?></span>
                <?= badge((string) $distribution['status']) ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <a class="btn btn-secondary btn-block" style="margin-top:14px" href="<?= url('puskesmas/distribution-monitor.php') ?>">Buka pemantauan</a>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><h2>Penerima terbaru</h2></div>
      <div class="card-body">
        <?php if ($recentBeneficiaries === []): ?>
          <p class="small muted" style="margin:0">Belum ada data penerima.</p>
        <?php else: ?>
          <div class="kv-list">
            <?php foreach ($recentBeneficiaries as $beneficiary): ?>
              <div class="kv-row">
                <span><strong style="display:block;color:var(--ink)"><?= e($beneficiary['name']) ?></strong><?= e($beneficiary['kelurahan']) ?></span>
                <a class="small" href="<?= url('puskesmas/beneficiary-detail.php?id=' . (int) $beneficiary['id']) ?>">Detail</a>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><h2>Akses cepat</h2></div>
      <div class="card-body" style="display:grid;gap:10px">
        <a class="btn btn-secondary" href="<?= url('puskesmas/add-beneficiary.php') ?>"><?= icon('plus') ?>Tambah penerima</a>
        <a class="btn btn-secondary" href="<?= url('puskesmas/verification.php') ?>"><?= icon('shield') ?>Verifikasi pengajuan</a>
        <a class="btn btn-secondary" href="<?= url('puskesmas/beneficiaries.php') ?>"><?= icon('users') ?>Data penerima</a>
      </div>
    </div>
  </div>
</div>
<?php
app_foot();
