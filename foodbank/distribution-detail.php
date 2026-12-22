<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('foodbank');

$user = auth_user();
$institutionId = (int) ($user['institution_id'] ?? 0);
$distributionId = input_int('id');

$stmt = db()->prepare("SELECT d.*, r.status AS request_status, r.family_size,
        b.name, b.phone, b.address AS beneficiary_address, b.kelurahan, b.kecamatan,
        n.priority, n.nutrition_note,
        p.name AS puskesmas_name, p.phone AS puskesmas_phone,
        fb.name AS foodbank_name, cb.name AS created_by_name
    FROM distributions d
    JOIN aid_requests r ON r.id = d.aid_request_id
    JOIN beneficiaries b ON b.id = r.beneficiary_id
    JOIN food_needs n ON n.id = d.food_need_id
    JOIN institutions p ON p.id = n.puskesmas_id
    LEFT JOIN institutions fb ON fb.id = d.foodbank_id
    LEFT JOIN users cb ON cb.id = d.created_by
    WHERE d.id = ? LIMIT 1");
$stmt->execute([$distributionId]);
$distribution = $stmt->fetch();

if (!$distribution) {
    flash('error', 'Data penyaluran tidak ditemukan.');
    redirect('foodbank/distributions.php');
}
if ($distribution['foodbank_id'] !== null && (int) $distribution['foodbank_id'] !== $institutionId) {
    flash('error', 'Penyaluran ini bukan tanggung jawab food bank Anda.');
    redirect('foodbank/distributions.php');
}

if (is_post()) {
    verify_csrf();
    $action = input('action');
    $note = input('note');

    try {
        if ($action === 'start') {
            advance_distribution($distributionId, 'on_delivery', (int) $user['id'], null, $note);
            flash('success', 'Status diperbarui menjadi dalam pengiriman.');
        } elseif ($action === 'deliver') {
            if (mb_strlen($note) > 255) {
                throw new RuntimeException('Catatan maksimal 255 karakter.');
            }
            $proof = upload_file('proof', 'distribution');
            if ($proof === null && !$distribution['proof_file']) {
                throw new RuntimeException('Pilih foto bukti penyaluran sebelum menandai terkirim.');
            }
            advance_distribution($distributionId, 'delivered', (int) $user['id'], $proof ?: $distribution['proof_file'], $note);
            flash('success', 'Bantuan ditandai terkirim. Penerima dapat mengonfirmasi penerimaan.');
        } elseif ($action === 'cancel') {
            if (mb_strlen($note) < 5) {
                throw new RuntimeException('Tuliskan alasan pembatalan minimal 5 karakter.');
            }
            advance_distribution($distributionId, 'cancelled', (int) $user['id'], null, $note);
            flash('success', 'Penyaluran dibatalkan dan stok dikembalikan.');
        } else {
            throw new RuntimeException('Aksi distribusi tidak dikenali.');
        }
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
    } catch (Throwable $e) {
        flash('error', 'Status penyaluran gagal diperbarui. Coba lagi.');
    }
    redirect('foodbank/distribution-detail.php?id=' . $distributionId);
}

$itemsStmt = db()->prepare("SELECT di.*, f.name, s.expiry_date, s.source,
        d.id AS donation_id, du.name AS donor_name,
        fu.id AS usage_id, fu.description AS usage_description,
        fundd.id AS fund_donation_id, fdu.name AS fund_donor_name
    FROM distribution_items di
    JOIN food_items f ON f.id = di.food_item_id
    LEFT JOIN food_stock s ON s.id = di.stock_id
    LEFT JOIN donations d ON d.id = s.donation_id
    LEFT JOIN users du ON du.id = d.donor_id
    LEFT JOIN fund_usages fu ON fu.id = s.fund_usage_id
    LEFT JOIN donations fundd ON fundd.id = fu.donation_id
    LEFT JOIN users fdu ON fdu.id = fundd.donor_id
    WHERE di.distribution_id = ?
    ORDER BY f.name");
$itemsStmt->execute([$distributionId]);
$items = $itemsStmt->fetchAll();

$steps = ['scheduled', 'on_delivery', 'delivered', 'received'];
$currentIndex = $distribution['status'] === 'cancelled' ? -1 : (int) array_search($distribution['status'], $steps, true);

app_head('Detail Penyaluran', '#' . str_pad((string) $distributionId, 4, '0', STR_PAD_LEFT) . ' · ' . $distribution['kelurahan'], 'distributions.php', '<a class="btn btn-sm btn-secondary" href="' . url('foodbank/distributions.php') . '">Kembali</a>');
?>
<div class="status-panel" style="margin-bottom:20px">
  <span class="status-icon"><?= icon('truck') ?></span>
  <div style="flex:1">
    <div class="flex-between" style="justify-content:flex-start;gap:12px;margin-bottom:4px">
      <h2><?= e($distribution['name']) ?> · <?= e($distribution['kelurahan']) ?></h2>
      <?= badge((string) $distribution['priority']) ?>
      <?= badge((string) $distribution['status']) ?>
    </div>
    <p>Jadwal <?= tanggal($distribution['scheduled_date']) ?> · <?= count($items) ?> jenis pangan · dibuat oleh <?= e($distribution['created_by_name'] ?: 'food bank') ?></p>
  </div>
</div>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-head"><h2>Perjalanan penyaluran</h2></div>
      <div class="card-body">
        <?php if ($distribution['status'] === 'cancelled'): ?>
          <div class="notice notice-danger" style="margin-bottom:16px"><?= icon('alert') ?><span>Penyaluran dibatalkan. Stok sudah dikembalikan ke batch asal dan kebutuhan kembali terbuka.</span></div>
        <?php else: ?>
          <ul class="timeline" style="margin-bottom:18px">
            <li class="<?= $currentIndex >= 0 ? 'is-done' : '' ?>"><strong>Dijadwalkan</strong><span><?= tanggal($distribution['scheduled_date']) ?> · dibuat <?= tanggal($distribution['created_at'], true) ?></span></li>
            <li class="<?= $currentIndex >= 1 ? 'is-done' : '' ?>"><strong>Dalam pengiriman</strong><span><?= $currentIndex >= 1 ? 'Paket dibawa menuju lokasi' : 'Belum dimulai' ?></span></li>
            <li class="<?= $currentIndex >= 2 ? 'is-done' : '' ?>"><strong>Terkirim</strong><span><?= $distribution['delivered_at'] ? tanggal($distribution['delivered_at'], true) : 'Unggah bukti untuk menyelesaikan tahap ini' ?></span></li>
            <li class="<?= $currentIndex >= 3 ? 'is-done' : '' ?>"><strong>Diterima penerima</strong><span><?= $distribution['received_at'] ? tanggal($distribution['received_at'], true) : 'Menunggu konfirmasi penerima' ?></span></li>
          </ul>
        <?php endif; ?>

        <dl class="detail-list">
          <div><dt>Alamat penyaluran</dt><dd><?= e($distribution['address']) ?></dd></div>
          <div><dt>Wilayah</dt><dd><?= e($distribution['kelurahan']) ?>, <?= e($distribution['kecamatan']) ?></dd></div>
          <div><dt>Nomor HP penerima</dt><dd><?= e($distribution['phone'] ?: '—') ?></dd></div>
          <div><dt>Jumlah keluarga</dt><dd><?= (int) $distribution['family_size'] ?> orang</dd></div>
          <div><dt>Puskesmas pendamping</dt><dd><?= e($distribution['puskesmas_name']) ?></dd></div>
          <div><dt>Kontak puskesmas</dt><dd><?= e($distribution['puskesmas_phone'] ?: '—') ?></dd></div>
          <div><dt>Catatan penyaluran</dt><dd><?= e($distribution['note'] ?: '—') ?></dd></div>
          <div><dt>Catatan gizi</dt><dd><?= e($distribution['nutrition_note'] ?: '—') ?></dd></div>
        </dl>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><h2>Isi paket & asal stok</h2></div>
      <div class="card-body">
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Pangan</th><th>Jumlah</th><th>Kedaluwarsa batch</th><th>Sumber</th></tr></thead>
            <tbody>
              <?php foreach ($items as $item): ?>
                <tr>
                  <td class="cell-main"><?= e($item['name']) ?></td>
                  <td><?= e(qty_label($item['qty'], $item['unit'])) ?></td>
                  <td><?= $item['expiry_date'] ? tanggal($item['expiry_date']) : '—' ?></td>
                  <td>
                    <?php if ($item['source'] === 'fund_procurement'): ?>
                      <span class="cell-main">Pengadaan dana</span>
                      <span class="cell-sub"><?= e($item['fund_donor_name'] ? 'Donatur: ' . $item['fund_donor_name'] : ($item['usage_description'] ?: 'Dana food bank')) ?></span>
                    <?php else: ?>
                      <span class="cell-main">Donasi makanan</span>
                      <span class="cell-sub"><?= e($item['donor_name'] ? 'Donatur: ' . $item['donor_name'] : 'Batch stok') ?></span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <p class="help" style="margin:12px 0 0">Asal stok dipakai untuk menampilkan bukti penyaluran pada halaman donatur terkait.</p>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-head"><h2>Bukti penyaluran</h2></div>
      <div class="card-body">
        <?php if ($distribution['proof_file']): ?>
          <a href="<?= e(upload_url($distribution['proof_file'])) ?>" target="_blank" rel="noopener">
            <img src="<?= e(upload_url($distribution['proof_file'])) ?>" alt="Bukti penyaluran <?= e($distribution['name']) ?> tanggal <?= e(tanggal($distribution['scheduled_date'])) ?>" style="width:100%;aspect-ratio:4/3;object-fit:cover;border-radius:14px;border:1px solid var(--line);display:block">
          </a>
          <p class="help" style="margin:10px 0 0">Klik gambar untuk membuka ukuran penuh.</p>
        <?php else: ?>
          <div class="notice"><?= icon('upload') ?><span>Belum ada foto bukti. Bukti wajib diunggah saat menandai bantuan terkirim.</span></div>
        <?php endif; ?>
      </div>
    </div>

    <?php if (in_array($distribution['status'], ['scheduled', 'on_delivery'], true)): ?>
      <div class="card">
        <div class="card-head"><h2>Perbarui status</h2></div>
        <div class="card-body">
          <?php if ($distribution['status'] === 'scheduled'): ?>
            <form method="post" action="<?= url('foodbank/distribution-detail.php?id=' . $distributionId) ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="start">
              <div class="field">
                <label for="start_note">Catatan (opsional)</label>
                <input type="text" id="start_note" name="note" maxlength="255" placeholder="Contoh: paket dibawa petugas Andi.">
              </div>
              <button class="btn btn-block" style="margin-top:14px" type="submit"><?= icon('truck') ?>Mulai Pengiriman</button>
            </form>
          <?php else: ?>
            <form method="post" action="<?= url('foodbank/distribution-detail.php?id=' . $distributionId) ?>" enctype="multipart/form-data">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="deliver">
              <div class="field" style="margin-bottom:14px">
                <label for="proof">Foto bukti penyaluran <span class="required">*</span></label>
                <div class="upload-field">
                  <span class="cap-icon"><?= icon('upload') ?></span>
                  <div>
                    <input type="file" id="proof" name="proof" accept=".jpg,.jpeg,.png,.webp" <?= $distribution['proof_file'] ? '' : 'required' ?>>
                    <span class="help" data-file-name><?= $distribution['proof_file'] ? 'Bukti sudah ada. Pilih berkas untuk mengganti.' : 'Belum ada berkas dipilih' ?></span>
                  </div>
                </div>
                <span class="help">JPG, PNG, atau WEBP maksimal 5 MB.</span>
              </div>
              <div class="field">
                <label for="deliver_note">Catatan pengantaran</label>
                <input type="text" id="deliver_note" name="note" maxlength="255" value="<?= e($distribution['note']) ?>" placeholder="Contoh: diterima langsung oleh penerima.">
              </div>
              <button class="btn btn-block" style="margin-top:14px" type="submit"><?= icon('check') ?>Tandai Terkirim</button>
            </form>
            <p class="help" style="margin:12px 0 0">Setelah ditandai terkirim, penerima akan mengonfirmasi penerimaan dari akunnya.</p>
          <?php endif; ?>
        </div>
      </div>

      <div class="card">
        <div class="card-head"><h2>Batalkan penyaluran</h2></div>
        <div class="card-body">
          <p class="small muted" style="margin-top:0">Pembatalan mengembalikan stok ke batch asal dan membuat kebutuhan kembali terbuka. Gunakan bila paket tidak jadi diantar.</p>
          <form method="post" action="<?= url('foodbank/distribution-detail.php?id=' . $distributionId) ?>" data-confirm="Batalkan penyaluran ini? Stok akan dikembalikan.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel">
            <div class="field">
              <label for="cancel_note">Alasan pembatalan <span class="required">*</span></label>
              <textarea id="cancel_note" name="note" rows="2" maxlength="255" required></textarea>
            </div>
            <button class="btn btn-danger btn-block" style="margin-top:12px" type="submit">Batalkan Penyaluran</button>
          </form>
        </div>
      </div>
    <?php elseif ($distribution['status'] === 'delivered'): ?>
      <div class="notice" style="margin-bottom:0"><?= icon('clock') ?><span>Paket sudah ditandai terkirim pada <?= tanggal($distribution['delivered_at'], true) ?>. Menunggu konfirmasi penerima.</span></div>
    <?php elseif ($distribution['status'] === 'received'): ?>
      <div class="notice notice-success"><?= icon('check') ?><span>Penerima sudah mengonfirmasi bantuan diterima pada <?= tanggal($distribution['received_at'], true) ?>. Penyaluran selesai.</span></div>
    <?php endif; ?>
  </div>
</div>
<?php
app_foot();
