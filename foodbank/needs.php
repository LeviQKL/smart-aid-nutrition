<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('foodbank');

expire_stale_stock();

$validPriorities = ['urgent', 'high', 'medium', 'low'];
$priority = input('priority');
$status = input('status', 'sent');
if (!in_array($priority, $validPriorities, true)) {
    $priority = '';
}
if (!in_array($status, ['sent', 'matched', 'distributed', 'all'], true)) {
    $status = 'sent';
}

$where = [];
$params = [];
if ($status !== 'all') {
    $where[] = 'n.status = ?';
    $params[] = $status;
}
if ($priority !== '') {
    $where[] = 'n.priority = ?';
    $params[] = $priority;
}
$whereSql = $where === [] ? '1 = 1' : implode(' AND ', $where);

$stmt = db()->prepare("SELECT n.*, b.kelurahan, b.kecamatan, r.family_size, r.status AS request_status,
        p.name AS puskesmas_name, p.phone AS puskesmas_phone,
        (SELECT COUNT(*) FROM food_need_items i WHERE i.food_need_id = n.id) AS item_count,
        (SELECT d.id FROM distributions d WHERE d.food_need_id = n.id ORDER BY d.id DESC LIMIT 1) AS distribution_id,
        (SELECT d.status FROM distributions d WHERE d.food_need_id = n.id ORDER BY d.id DESC LIMIT 1) AS distribution_status
    FROM food_needs n
    JOIN aid_requests r ON r.id = n.aid_request_id
    JOIN beneficiaries b ON b.id = r.beneficiary_id
    JOIN institutions p ON p.id = n.puskesmas_id
    WHERE " . $whereSql . "
    ORDER BY FIELD(n.priority, 'urgent', 'high', 'medium', 'low'), n.created_at ASC");
$stmt->execute($params);
$needs = $stmt->fetchAll();

$summary = db()->query("SELECT
        SUM(status = 'sent') AS open_count,
        SUM(status = 'sent' AND priority IN ('high','urgent')) AS urgent_count,
        SUM(status = 'matched') AS matched_count,
        SUM(status = 'distributed') AS distributed_count
    FROM food_needs")->fetch() ?: [];

app_head('Kebutuhan Pangan', 'Kebutuhan yang dikirim puskesmas untuk dicocokkan dengan stok', 'needs.php', '<a class="btn btn-sm" href="' . url('foodbank/matching.php') . '">' . icon('link') . 'Smart Matching</a>');
?>
<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Menunggu dicocokkan', (string) ($summary['open_count'] ?? 0), 'Status diteruskan', 'bowl'); ?>
  <?php stat_tile('Prioritas tinggi', (string) ($summary['urgent_count'] ?? 0), 'Tinggi atau mendesak', 'alert'); ?>
  <?php stat_tile('Sudah tercocokkan', (string) ($summary['matched_count'] ?? 0), 'Menunggu penyaluran', 'check'); ?>
  <?php stat_tile('Tersalurkan', (string) ($summary['distributed_count'] ?? 0), 'Diterima penerima', 'truck'); ?>
</div>

<div class="notice" style="margin-bottom:18px"><?= icon('shield') ?><span>Kebutuhan memuat wilayah, jumlah keluarga, prioritas, dan catatan gizi dari puskesmas. Nama dan NIK penerima tidak diperlukan untuk pencocokan stok.</span></div>

<div class="card">
  <div class="card-head">
    <div><h2>Daftar kebutuhan</h2><p>Urut prioritas tertinggi, lalu yang paling lama menunggu.</p></div>
    <form method="get" action="<?= url('foodbank/needs.php') ?>" class="page-actions">
      <label class="sr-only" for="status">Status kebutuhan</label>
      <select id="status" name="status" style="min-height:40px;width:auto">
        <option value="sent" <?= $status === 'sent' ? 'selected' : '' ?>>Terbuka</option>
        <option value="matched" <?= $status === 'matched' ? 'selected' : '' ?>>Tercocokkan</option>
        <option value="distributed" <?= $status === 'distributed' ? 'selected' : '' ?>>Tersalurkan</option>
        <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Semua</option>
      </select>
      <label class="sr-only" for="priority">Prioritas</label>
      <select id="priority" name="priority" style="min-height:40px;width:auto">
        <option value="">Semua prioritas</option>
        <?php foreach ($validPriorities as $item): ?>
          <option value="<?= e($item) ?>" <?= $priority === $item ? 'selected' : '' ?>><?= e(status_label($item)) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-secondary btn-sm" type="submit">Terapkan</button>
    </form>
  </div>
  <div class="card-body">
    <?php if ($needs === []): ?>
      <?php empty_state('Tidak ada kebutuhan pada filter ini', 'Coba pilih status atau prioritas lain. Kebutuhan baru dikirim puskesmas setelah pengajuan diverifikasi.', '<a class="btn btn-secondary" href="' . url('foodbank/needs.php') . '">Reset filter</a>'); ?>
    <?php else: ?>
      <div class="grid" style="gap:16px">
        <?php foreach ($needs as $need): ?>
          <?php
            $items = need_items((int) $need['id']);
            $coverage = need_stock_coverage((int) $need['id']);
            $availability = food_stock_availability();
            $complete = true;
            foreach ($items as $item) {
                if (($availability[(int) $item['food_item_id']] ?? 0.0) + 0.0001 < (float) $item['qty']) {
                    $complete = false;
                    break;
                }
            }
          ?>
          <article class="card" style="box-shadow:none">
            <div class="card-head">
              <div>
                <h2>Kebutuhan · <?= e($need['kelurahan']) ?></h2>
                <p><?= e($need['puskesmas_name']) ?> · <?= (int) $need['family_size'] ?> anggota keluarga · <?= e($need['kecamatan']) ?></p>
              </div>
              <div class="page-actions"><?= badge((string) $need['priority']) ?><?= badge((string) $need['status']) ?></div>
            </div>
            <div class="card-body">
              <div class="grid grid-2" style="gap:24px">
                <div>
                  <p class="field-label" style="margin-bottom:8px">Rincian kebutuhan</p>
                  <ul class="need-items">
                    <?php foreach ($items as $item): ?>
                      <li>
                        <strong><?= e($item['name']) ?></strong>
                        <span><?= e(qty_label($item['qty'], $item['unit'])) ?><?php if (($availability[(int) $item['food_item_id']] ?? 0.0) + 0.0001 < (float) $item['qty']): ?> · kurang<?php endif; ?></span>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                  <?php if ($need['nutrition_note']): ?>
                    <p class="help" style="margin:0">Catatan gizi: <?= e($need['nutrition_note']) ?></p>
                  <?php endif; ?>
                </div>
                <div>
                  <div class="need-progress">
                    <div class="need-progress-label"><span>Kecukupan stok</span><span><?= (int) $coverage ?>%</span></div>
                    <div class="progress<?= $coverage >= 100 ? ' is-success' : ($coverage < 50 ? ' is-warning' : '') ?>"><span style="width:<?= max(3, (int) $coverage) ?>%"></span></div>
                  </div>
                  <div class="kv-list" style="margin-top:12px">
                    <div class="kv-row"><span>Dikirim</span><strong><?= tanggal($need['sent_at'] ?: $need['created_at'], true) ?></strong></div>
                    <div class="kv-row"><span>Status pengajuan</span><strong><?= e(status_label((string) $need['request_status'])) ?></strong></div>
                    <div class="kv-row"><span>Kontak puskesmas</span><strong><?= e($need['puskesmas_phone'] ?: '—') ?></strong></div>
                    <div class="kv-row"><span>Distribusi</span><strong><?= $need['distribution_status'] ? e(status_label((string) $need['distribution_status'])) : 'Belum dijadwalkan' ?></strong></div>
                  </div>
                  <div class="page-actions" style="margin-top:14px">
                    <?php if ($need['status'] === 'sent'): ?>
                      <a class="btn btn-sm<?= $complete ? '' : ' btn-soft' ?>" href="<?= url('foodbank/matching.php?id=' . (int) $need['id']) ?>"><?= icon($complete ? 'link' : 'packages') ?><?= $complete ? 'Cocokkan sekarang' : 'Lihat kekurangan stok' ?></a>
                    <?php endif; ?>
                    <?php if ($need['distribution_id']): ?>
                      <a class="btn btn-secondary btn-sm" href="<?= url('foodbank/distribution-detail.php?id=' . (int) $need['distribution_id']) ?>"><?= icon('truck') ?>Lihat penyaluran</a>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php
app_foot();
