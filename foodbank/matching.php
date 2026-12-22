<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('foodbank');

expire_stale_stock();

$user = auth_user();
$needId = input_int('id');

if (is_post()) {
    verify_csrf();
    $postNeedId = input_int('need_id');
    $scheduledDate = input('scheduled_date');
    $address = input('address');
    $note = input('note');

    try {
        if ($scheduledDate === '' || !strtotime($scheduledDate)) {
            throw new RuntimeException('Tanggal penyaluran wajib diisi dengan benar.');
        }
        if ($scheduledDate < date('Y-m-d')) {
            throw new RuntimeException('Tanggal penyaluran tidak boleh di masa lalu.');
        }
        if (mb_strlen($note) > 255) {
            throw new RuntimeException('Catatan maksimal 255 karakter.');
        }
        $distributionId = approve_allocation($postNeedId, (int) $user['id'], $scheduledDate, $address, $note);
        flash('success', 'Smart matching disetujui. Jadwal penyaluran berhasil dibuat.');
        redirect('foodbank/distribution-detail.php?id=' . $distributionId);
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
        redirect('foodbank/matching.php?id=' . $postNeedId);
    } catch (Throwable $e) {
        flash('error', 'Pencocokan gagal diproses. Coba lagi.');
        redirect('foodbank/matching.php?id=' . $postNeedId);
    }
}

$needStmt = null;
$need = null;
if ($needId > 0) {
    $needStmt = db()->prepare("SELECT n.*, r.family_size, r.status AS request_status, b.name, b.address, b.kelurahan, b.kecamatan,
            p.name AS puskesmas_name, p.phone AS puskesmas_phone,
            (SELECT d.id FROM distributions d WHERE d.food_need_id = n.id ORDER BY d.id DESC LIMIT 1) AS distribution_id
        FROM food_needs n
        JOIN aid_requests r ON r.id = n.aid_request_id
        JOIN beneficiaries b ON b.id = r.beneficiary_id
        JOIN institutions p ON p.id = n.puskesmas_id
        WHERE n.id = ? LIMIT 1");
    $needStmt->execute([$needId]);
    $need = $needStmt->fetch() ?: null;
    if (!$need) {
        flash('error', 'Kebutuhan pangan tidak ditemukan.');
        redirect('foodbank/matching.php');
    }
}

$openStmt = db()->query("SELECT n.*, r.family_size, b.kelurahan, b.kecamatan, p.name AS puskesmas_name,
        (SELECT COUNT(*) FROM food_need_items i WHERE i.food_need_id = n.id) AS item_count,
        (SELECT d.id FROM distributions d WHERE d.food_need_id = n.id ORDER BY d.id DESC LIMIT 1) AS distribution_id
    FROM food_needs n
    JOIN aid_requests r ON r.id = n.aid_request_id
    JOIN beneficiaries b ON b.id = r.beneficiary_id
    JOIN institutions p ON p.id = n.puskesmas_id
    WHERE n.status = 'sent'
    ORDER BY FIELD(n.priority, 'urgent', 'high', 'medium', 'low'), n.created_at ASC");
$openNeeds = $openStmt->fetchAll();

$allocation = $need ? propose_allocation((int) $need['id']) : null;
$available = food_stock_availability();

app_head('Smart Matching', 'Cocokkan kebutuhan pangan dengan stok layak secara first-expiry-first-out', 'matching.php', '<a class="btn btn-sm btn-secondary" href="' . url('foodbank/needs.php') . '">' . icon('bowl') . 'Daftar Kebutuhan</a>');
?>
<div class="notice" style="margin-bottom:18px"><?= icon('shield') ?><span>Pencocokan memakai aturan sederhana: jenis pangan yang sama, batch belum kedaluwarsa, dan tanggal kedaluwarsa paling dekat dipakai lebih dulu. Persetujuan akan mengunci stok dan membuat jadwal penyaluran.</span></div>

<?php if ($need): ?>
  <?php
    $canApprove = $need['status'] === 'sent' && !$need['distribution_id'];
    $defaultAddress = $need['address'] . ', ' . $need['kelurahan'] . ', ' . $need['kecamatan'];
  ?>
  <div class="card" style="margin-bottom:20px">
    <div class="card-head">
      <div>
        <h2>Kebutuhan · <?= e($need['kelurahan']) ?></h2>
        <p><?= e($need['puskesmas_name']) ?> · <?= (int) $need['family_size'] ?> anggota keluarga · dikirim <?= tanggal($need['sent_at'] ?: $need['created_at'], true) ?></p>
      </div>
      <div class="page-actions">
        <?= badge((string) $need['priority']) ?>
        <?= badge((string) $need['status']) ?>
        <a class="btn btn-ghost btn-sm" href="<?= url('foodbank/matching.php') ?>">Tutup</a>
      </div>
    </div>
    <div class="card-body">
      <?php if (isset($allocation['shortages']) && $allocation['shortages'] !== []): ?>
        <div class="notice notice-warning" style="margin-bottom:18px"><?= icon('alert') ?><span>Stok belum mencukupi seluruh kebutuhan. Lengkapi stok atau tunggu donasi baru sebelum menyetujui pencocokan.</span></div>
      <?php elseif ($need['status'] === 'sent'): ?>
        <div class="notice notice-success" style="margin-bottom:18px"><?= icon('check') ?><span>Seluruh kebutuhan dapat dipenuhi dari stok layak saat ini.</span></div>
      <?php endif; ?>

      <div class="grid grid-2" style="gap:24px">
        <div>
          <p class="field-label" style="margin-bottom:8px">Kebutuhan vs stok</p>
          <div class="table-wrap">
            <table class="table">
              <thead><tr><th>Pangan</th><th>Dibutuhkan</th><th>Tersedia</th><th>Status</th></tr></thead>
              <tbody>
                <?php foreach ($allocation['items'] as $item): ?>
                  <?php $stockQty = (float) ($available[(int) $item['food_item_id']] ?? 0); ?>
                  <tr>
                    <td class="cell-main"><?= e($item['name']) ?></td>
                    <td><?= e(qty_label($item['qty'], $item['unit'])) ?></td>
                    <td><?= e(qty_label($stockQty, $item['unit'])) ?></td>
                    <td><?= $stockQty + 0.0001 >= (float) $item['qty'] ? badge('verified', 'Cukup') : badge('pending', 'Kurang') ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="need-progress" style="margin-top:16px">
            <div class="need-progress-label"><span>Kecukupan total</span><span><?= (int) round((float) $allocation['coverage']) ?>%</span></div>
            <div class="progress<?= $allocation['coverage'] >= 100 ? ' is-success' : ($allocation['coverage'] < 50 ? ' is-warning' : '') ?>"><span style="width:<?= max(3, (int) round((float) $allocation['coverage'])) ?>%"></span></div>
          </div>
        </div>
        <div>
          <p class="field-label" style="margin-bottom:8px">Rencana pengambilan batch (FEFO)</p>
          <?php if ($allocation['lines'] === []): ?>
            <div class="notice"><?= icon('alert') ?><span>Belum ada stok layak yang dapat dipakai untuk kebutuhan ini.</span></div>
          <?php else: ?>
            <div class="table-wrap">
              <table class="table">
                <thead><tr><th>Pangan</th><th>Batch kedaluwarsa</th><th>Diambil</th></tr></thead>
                <tbody>
                  <?php foreach ($allocation['lines'] as $line): ?>
                    <tr>
                      <td class="cell-main"><?= e($line['name']) ?></td>
                      <td><?= $line['expiry_date'] ? tanggal($line['expiry_date']) : 'Tanpa tanggal' ?></td>
                      <td><?= e(qty_label($line['qty'], $line['unit'])) ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>

          <?php if ($allocation['shortages'] !== []): ?>
            <div class="kv-list" style="margin-top:14px">
              <?php foreach ($allocation['shortages'] as $shortage): ?>
                <div class="kv-row"><span>Kekurangan <?= e($shortage['name']) ?></span><strong><?= e(qty_label($shortage['shortage'], $shortage['unit'])) ?></strong></div>
              <?php endforeach; ?>
            </div>
            <a class="btn btn-secondary btn-block" style="margin-top:14px" href="<?= url('foodbank/stock.php') ?>">Lihat stok pangan</a>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($need['nutrition_note']): ?>
        <p class="help" style="margin:16px 0 0">Catatan gizi dari puskesmas: <?= e($need['nutrition_note']) ?></p>
      <?php endif; ?>

      <?php if ($need['distribution_id']): ?>
        <div class="notice" style="margin-top:18px"><?= icon('truck') ?><span>Kebutuhan ini sudah memiliki jadwal penyaluran. Buka detail untuk memperbarui status atau melihat bukti.</span></div>
        <a class="btn" style="margin-top:12px" href="<?= url('foodbank/distribution-detail.php?id=' . (int) $need['distribution_id']) ?>">Buka detail penyaluran</a>
      <?php elseif ($canApprove): ?>
        <div class="form-section" style="margin-top:24px">
          <h2>Setujui pencocokan & buat jadwal</h2>
          <form method="post" action="<?= url('foodbank/matching.php?id=' . (int) $need['id']) ?>" data-confirm="Setujui pencocokan ini? Stok akan dikunci dan jadwal penyaluran dibuat.">
            <?= csrf_field() ?>
            <input type="hidden" name="need_id" value="<?= (int) $need['id'] ?>">
            <div class="form-grid">
              <div class="field">
                <label for="scheduled_date">Tanggal penyaluran <span class="required">*</span></label>
                <input type="date" id="scheduled_date" name="scheduled_date" value="<?= e(input('scheduled_date', date('Y-m-d', strtotime('+3 days')))) ?>" min="<?= date('Y-m-d') ?>" required>
                <span class="help">Pilih tanggal setelah paket siap diantar.</span>
              </div>
              <div class="field">
                <label for="address">Alamat penyaluran <span class="required">*</span></label>
                <input type="text" id="address" name="address" value="<?= e(input('address', $defaultAddress)) ?>" required>
              </div>
              <div class="field field-full">
                <label for="note">Catatan untuk penerima / petugas</label>
                <input type="text" id="note" name="note" maxlength="255" value="<?= e(input('note')) ?>" placeholder="Contoh: konfirmasi H-1 melalui puskesmas.">
              </div>
            </div>
            <div class="form-actions">
              <button class="btn" type="submit"<?= $allocation['complete'] ? '' : ' disabled' ?>><?= icon('check') ?>Setujui & Jadwalkan</button>
            </div>
            <?php if (!$allocation['complete']): ?><p class="help" style="margin:10px 0 0">Tombol aktif setelah stok mencukupi seluruh kebutuhan.</p><?php endif; ?>
          </form>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<div class="card">
  <div class="card-head">
    <div><h2>Kebutuhan terbuka</h2><p>Pilih kebutuhan untuk melihat rencana pencocokan stok.</p></div>
    <span class="pill-note"><?= icon('bowl') ?><?= count($openNeeds) ?> kebutuhan</span>
  </div>
  <div class="card-body">
    <?php if ($openNeeds === []): ?>
      <?php empty_state('Tidak ada kebutuhan terbuka', 'Semua kebutuhan sudah tercocokkan atau belum ada kiriman baru dari puskesmas.', '<a class="btn btn-secondary" href="' . url('foodbank/distributions.php') . '">Lihat distribusi</a>'); ?>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Wilayah</th><th>Puskesmas</th><th>Prioritas</th><th>Kebutuhan</th><th>Kecukupan stok</th><th>Dikirim</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($openNeeds as $row): ?>
              <?php $rowCoverage = need_stock_coverage((int) $row['id']); ?>
              <tr>
                <td><span class="cell-main"><?= e($row['kelurahan']) ?></span><span class="cell-sub"><?= (int) $row['family_size'] ?> anggota</span></td>
                <td><?= e($row['puskesmas_name']) ?></td>
                <td><?= badge((string) $row['priority']) ?></td>
                <td><?= (int) $row['item_count'] ?> jenis</td>
                <td>
                  <div class="progress<?= $rowCoverage >= 100 ? ' is-success' : ($rowCoverage < 50 ? ' is-warning' : '') ?>" style="min-width:90px"><span style="width:<?= max(3, (int) $rowCoverage) ?>%"></span></div>
                  <span class="cell-sub"><?= (int) $rowCoverage ?>%</span>
                </td>
                <td><?= tanggal($row['sent_at'] ?: $row['created_at']) ?></td>
                <td class="text-right"><a class="btn btn-secondary btn-sm" href="<?= url('foodbank/matching.php?id=' . (int) $row['id']) ?>">Cocokkan</a></td>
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
