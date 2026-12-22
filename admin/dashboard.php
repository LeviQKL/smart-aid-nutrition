<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('admin');

$summary = db()->query("SELECT
    (SELECT COUNT(*) FROM users WHERE status = 'active') AS active_users,
    (SELECT COUNT(*) FROM beneficiaries WHERE verified_at IS NOT NULL) AS verified_beneficiaries,
    (SELECT COUNT(*) FROM institutions WHERE status = 'pending') AS pending_institutions,
    (SELECT COUNT(*) FROM institutions WHERE status = 'active') AS active_institutions,
    (SELECT COUNT(*) FROM aid_requests WHERE status = 'pending') AS pending_requests,
    (SELECT COUNT(*) FROM food_needs WHERE status IN ('sent','partially_matched')) AS open_needs,
    (SELECT COUNT(*) FROM donations WHERE status = 'pending') AS pending_donations,
    (SELECT COUNT(*) FROM distributions WHERE status IN ('scheduled','on_delivery','delivered')) AS active_distributions,
    (SELECT COUNT(*) FROM distributions WHERE status = 'received') AS received_distributions,
    (SELECT COALESCE(SUM(f.amount), 0) FROM donations d JOIN fund_donations f ON f.donation_id = d.id WHERE d.status = 'verified') AS verified_fund")->fetch() ?: [];

$pendingInstitutions = db()->query("SELECT i.*, u.name AS contact_name, u.email AS contact_email
    FROM institutions i
    LEFT JOIN users u ON u.institution_id = i.id
    WHERE i.status = 'pending'
    ORDER BY i.created_at ASC LIMIT 5")->fetchAll();

$pendingRequests = db()->query("SELECT r.id, r.created_at, b.kelurahan, p.name AS puskesmas_name
    FROM aid_requests r
    JOIN beneficiaries b ON b.id = r.beneficiary_id
    JOIN institutions p ON p.id = r.puskesmas_id
    WHERE r.status = 'pending'
    ORDER BY r.created_at ASC LIMIT 5")->fetchAll();

$activity = db()->query("SELECT a.*, u.name AS user_name, u.role
    FROM activity_log a
    LEFT JOIN users u ON u.id = a.user_id
    ORDER BY a.created_at DESC, a.id DESC LIMIT 10")->fetchAll();

$donationStats = db()->query("SELECT type, status, COUNT(*) AS total FROM donations GROUP BY type, status")->fetchAll();
$donationCounts = [];
foreach ($donationStats as $row) {
    $donationCounts[$row['type']][$row['status']] = (int) $row['total'];
}

$recentDistributions = db()->query("SELECT d.*, b.kelurahan, b.name
    FROM distributions d
    JOIN aid_requests r ON r.id = d.aid_request_id
    JOIN beneficiaries b ON b.id = r.beneficiary_id
    ORDER BY d.created_at DESC LIMIT 6")->fetchAll();

app_head('Dashboard Admin', 'Pantau alur verifikasi, donasi, dan penyaluran lintas lembaga', 'dashboard.php', '<a class="btn btn-sm" href="' . url('admin/institutions.php') . '">' . icon('building') . 'Verifikasi Lembaga</a>');
?>
<?php if ((int) ($summary['pending_institutions'] ?? 0) > 0): ?>
  <div class="status-panel" style="margin-bottom:20px">
    <span class="status-icon"><?= icon('building') ?></span>
    <div>
      <h2><?= (int) $summary['pending_institutions'] ?> lembaga menunggu verifikasi</h2>
      <p>Periksa izin dan data kontak sebelum mengaktifkan akun puskesmas atau food bank.</p>
      <div class="page-actions" style="margin-top:12px">
        <a class="btn btn-sm" href="<?= url('admin/institutions.php?status=pending') ?>">Buka verifikasi lembaga <?= icon('arrow-right') ?></a>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Penerima terverifikasi', (string) ($summary['verified_beneficiaries'] ?? 0), 'Seluruh puskesmas', 'users'); ?>
  <?php stat_tile('Lembaga aktif', (string) ($summary['active_institutions'] ?? 0), ($summary['pending_institutions'] ?? 0) . ' menunggu', 'building'); ?>
  <?php stat_tile('Pengajuan menunggu', (string) ($summary['pending_requests'] ?? 0), ($summary['open_needs'] ?? 0) . ' kebutuhan terbuka', 'clock'); ?>
  <?php stat_tile('Donasi menunggu', (string) ($summary['pending_donations'] ?? 0), 'Makanan dan dana', 'heart'); ?>
  <?php stat_tile('Distribusi aktif', (string) ($summary['active_distributions'] ?? 0), ($summary['received_distributions'] ?? 0) . ' diterima', 'truck'); ?>
</div>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-head">
        <div><h2>Antrean lembaga</h2><p>Puskesmas dan food bank yang mendaftar.</p></div>
        <a class="small" href="<?= url('admin/institutions.php') ?>">Semua lembaga <?= icon('arrow-right') ?></a>
      </div>
      <?php if ($pendingInstitutions === []): ?>
        <?php empty_state('Tidak ada lembaga menunggu', 'Semua pendaftaran lembaga sudah ditinjau.', '<a class="btn btn-secondary" href="' . url('admin/institutions.php') . '">Lihat lembaga</a>'); ?>
      <?php else: ?>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Lembaga</th><th>Jenis</th><th>Kontak</th><th>Mendaftar</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($pendingInstitutions as $institution): ?>
                <tr>
                  <td><span class="cell-main"><?= e($institution['name']) ?></span><span class="cell-sub"><?= e($institution['license_no'] ?: 'Izin belum diisi') ?></span></td>
                  <td><?= $institution['type'] === 'puskesmas' ? 'Puskesmas' : 'Food Bank' ?></td>
                  <td><span class="cell-main"><?= e($institution['contact_name'] ?: '—') ?></span><span class="cell-sub"><?= e($institution['contact_email'] ?: '') ?></span></td>
                  <td><?= tanggal($institution['created_at']) ?></td>
                  <td class="text-right"><a class="btn btn-secondary btn-sm" href="<?= url('admin/institutions.php?id=' . (int) $institution['id']) ?>">Tinjau</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <div class="card">
      <div class="card-head">
        <div><h2>Aktivitas terbaru</h2><p>Jejak tindakan pengguna di sistem.</p></div>
        <a class="small" href="<?= url('admin/reports.php') ?>">Laporan sistem <?= icon('arrow-right') ?></a>
      </div>
      <div class="card-body">
        <?php if ($activity === []): ?>
          <p class="small muted" style="margin:0">Belum ada aktivitas tercatat.</p>
        <?php else: ?>
          <div class="kv-list">
            <?php foreach ($activity as $entry): ?>
              <div class="kv-row" style="align-items:flex-start">
                <span>
                  <strong style="display:block;color:var(--ink)"><?= e($entry['description'] ?: $entry['action']) ?></strong>
                  <?= e($entry['user_name'] ?: 'Sistem') ?><?= $entry['role'] ? ' · ' . e(role_label((string) $entry['role'])) : '' ?>
                </span>
                <span class="cell-sub" style="white-space:nowrap"><?= tanggal($entry['created_at'], true) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-head"><h2>Donasi menurut status</h2></div>
      <div class="card-body">
        <div class="kv-list">
          <div class="kv-row"><span>Donasi makanan menunggu</span><strong><?= (int) ($donationCounts['food']['pending'] ?? 0) ?></strong></div>
          <div class="kv-row"><span>Donasi makanan terverifikasi</span><strong><?= (int) ($donationCounts['food']['verified'] ?? 0) ?></strong></div>
          <div class="kv-row"><span>Donasi dana menunggu</span><strong><?= (int) ($donationCounts['fund']['pending'] ?? 0) ?></strong></div>
          <div class="kv-row"><span>Donasi dana terverifikasi</span><strong><?= (int) ($donationCounts['fund']['verified'] ?? 0) ?></strong></div>
          <div class="kv-row"><span>Total dana terverifikasi</span><strong><?= e(rupiah((float) ($summary['verified_fund'] ?? 0))) ?></strong></div>
        </div>
        <a class="btn btn-secondary btn-block" style="margin-top:14px" href="<?= url('admin/donations.php') ?>">Buka aktivitas donasi</a>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><h2>Pengajuan menunggu puskesmas</h2></div>
      <div class="card-body">
        <?php if ($pendingRequests === []): ?>
          <p class="small muted" style="margin:0">Tidak ada pengajuan yang menggantung.</p>
        <?php else: ?>
          <div class="kv-list">
            <?php foreach ($pendingRequests as $request): ?>
              <div class="kv-row">
                <span><strong style="display:block;color:var(--ink)"><?= e($request['kelurahan']) ?></strong><?= e($request['puskesmas_name']) ?></span>
                <span class="cell-sub"><?= tanggal($request['created_at']) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><h2>Distribusi terbaru</h2></div>
      <div class="card-body">
        <?php if ($recentDistributions === []): ?>
          <p class="small muted" style="margin:0">Belum ada distribusi.</p>
        <?php else: ?>
          <div class="kv-list">
            <?php foreach ($recentDistributions as $distribution): ?>
              <div class="kv-row">
                <span><strong style="display:block;color:var(--ink)"><?= e($distribution['kelurahan']) ?></strong><?= tanggal($distribution['scheduled_date']) ?></span>
                <?= badge((string) $distribution['status']) ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <a class="btn btn-secondary btn-block" style="margin-top:14px" href="<?= url('admin/distributions.php') ?>">Buka aktivitas distribusi</a>
      </div>
    </div>
  </div>
</div>
<?php
app_foot();
