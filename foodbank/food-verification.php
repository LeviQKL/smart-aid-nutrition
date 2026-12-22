<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('foodbank');

$user = auth_user();
$status = input('status', 'pending');
if (!in_array($status, ['pending', 'verified', 'rejected', 'all'], true)) {
    $status = 'pending';
}

if (is_post()) {
    verify_csrf();
    $donationId = input_int('donation_id');
    $action = input('action', 'verify');
    $note = input('rejection_note');

    try {
        if ($action === 'reject') {
            if (mb_strlen($note) < 5) {
                throw new RuntimeException('Tuliskan alasan penolakan minimal 5 karakter.');
            }
            reject_donation($donationId, (int) $user['id'], $note);
            flash('success', 'Donasi makanan ditolak dengan catatan untuk donatur.');
        } else {
            verify_food_donation($donationId, (int) $user['id']);
            flash('success', 'Donasi makanan terverifikasi dan item layak sudah masuk stok.');
        }
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
    } catch (Throwable $e) {
        flash('error', 'Donasi gagal diproses. Coba lagi.');
    }
    redirect('foodbank/food-verification.php' . ($status !== 'pending' ? '?status=' . urlencode($status) : ''));
}

$summary = db()->query("SELECT
        SUM(status = 'pending') AS pending_count,
        SUM(status = 'verified') AS verified_count,
        SUM(status = 'rejected') AS rejected_count
    FROM donations WHERE type = 'food'")->fetch() ?: [];

$where = ["d.type = 'food'"];
$params = [];
if ($status !== 'all') {
    $where[] = 'd.status = ?';
    $params[] = $status;
}
$stmt = db()->prepare("SELECT d.*, u.name AS donor_name, u.email AS donor_email, u.phone AS donor_phone,
        (SELECT COUNT(*) FROM food_donation_items i WHERE i.donation_id = d.id) AS item_count,
        (SELECT COALESCE(SUM(i.qty), 0) FROM food_donation_items i WHERE i.donation_id = d.id) AS total_qty
    FROM donations d
    JOIN users u ON u.id = d.donor_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY FIELD(d.status, 'pending', 'verified', 'rejected'), d.created_at ASC");
$stmt->execute($params);
$donations = $stmt->fetchAll();

app_head('Verifikasi Donasi Makanan', 'Periksa kelayakan item sebelum masuk stok', 'food-verification.php', '<a class="btn btn-sm btn-secondary" href="' . url('foodbank/stock.php') . '">' . icon('packages') . 'Stok Pangan</a>');
?>
<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Menunggu verifikasi', (string) ($summary['pending_count'] ?? 0), 'Donasi makanan', 'clock'); ?>
  <?php stat_tile('Terverifikasi', (string) ($summary['verified_count'] ?? 0), 'Item layak masuk stok', 'check'); ?>
  <?php stat_tile('Ditolak', (string) ($summary['rejected_count'] ?? 0), 'Dengan catatan', 'alert'); ?>
</div>

<div class="notice" style="margin-bottom:18px"><?= icon('shield') ?><span>Verifikasi hanya memasukkan item berkondisi <strong>layak</strong> dan belum kedaluwarsa. Item rusak atau kedaluwarsa tidak masuk stok. Bila seluruh item tidak layak, tolak donasi dengan catatan.</span></div>

<div class="card">
  <div class="card-head">
    <div><h2>Donasi makanan</h2><p>Data donatur hanya untuk keperluan verifikasi internal.</p></div>
    <form method="get" action="<?= url('foodbank/food-verification.php') ?>" class="page-actions">
      <label class="sr-only" for="status">Status donasi</label>
      <select id="status" name="status" style="min-height:40px;width:auto">
        <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Menunggu</option>
        <option value="verified" <?= $status === 'verified' ? 'selected' : '' ?>>Terverifikasi</option>
        <option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>>Ditolak</option>
        <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Semua</option>
      </select>
      <button class="btn btn-secondary btn-sm" type="submit">Tampilkan</button>
    </form>
  </div>
  <div class="card-body">
    <?php if ($donations === []): ?>
      <?php empty_state('Tidak ada donasi pada status ini', 'Donasi makanan baru dari donatur akan muncul di antrean verifikasi.', '<a class="btn btn-secondary" href="' . url('foodbank/food-verification.php') . '">Lihat antrean</a>'); ?>
    <?php else: ?>
      <div class="grid" style="gap:16px">
        <?php foreach ($donations as $donation): ?>
          <?php $items = donation_items((int) $donation['id']); ?>
          <article class="card" style="box-shadow:none">
            <div class="card-head">
              <div>
                <h2><?= e($donation['donor_name']) ?></h2>
                <p>Donasi #<?= str_pad((string) $donation['id'], 4, '0', STR_PAD_LEFT) ?> · <?= tanggal($donation['created_at'], true) ?> · <?= (int) $donation['item_count'] ?> jenis, <?= number_id($donation['total_qty']) ?> unit</p>
              </div>
              <?= badge((string) $donation['status']) ?>
            </div>
            <div class="card-body">
              <div class="grid grid-2" style="gap:24px">
                <div>
                  <div class="table-wrap">
                    <table class="table">
                      <thead><tr><th>Pangan</th><th>Jumlah</th><th>Kedaluwarsa</th><th>Kondisi</th></tr></thead>
                      <tbody>
                        <?php foreach ($items as $item): ?>
                          <tr>
                            <td class="cell-main"><?= e($item['name']) ?></td>
                            <td><?= e(qty_label($item['qty'], $item['unit'])) ?></td>
                            <td><?= $item['expiry_date'] ? tanggal($item['expiry_date']) : '<span class="muted">Tanpa tanggal</span>' ?></td>
                            <td><?= badge((string) $item['condition']) ?></td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                  <?php if ($donation['note']): ?><p class="help" style="margin:12px 0 0">Catatan donatur: <?= e($donation['note']) ?></p><?php endif; ?>
                </div>
                <div>
                  <div class="kv-list">
                    <div class="kv-row"><span>Email donatur</span><strong><?= e($donation['donor_email']) ?></strong></div>
                    <div class="kv-row"><span>Nomor HP</span><strong><?= e($donation['donor_phone'] ?: '—') ?></strong></div>
                    <div class="kv-row"><span>Diverifikasi oleh</span><strong><?= $donation['verified_at'] ? 'Food bank · ' . tanggal($donation['verified_at'], true) : '—' ?></strong></div>
                  </div>
                  <?php if ($donation['rejection_note']): ?>
                    <div class="notice notice-danger" style="margin-top:12px"><?= icon('alert') ?><span><?= e($donation['rejection_note']) ?></span></div>
                  <?php endif; ?>

                  <?php if ($donation['status'] === 'pending'): ?>
                    <div class="page-actions" style="margin-top:16px">
                      <form method="post" action="<?= url('foodbank/food-verification.php' . ($status !== 'pending' ? '?status=' . urlencode($status) : '')) ?>" data-confirm="Verifikasi donasi ini dan masukkan item layak ke stok?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="donation_id" value="<?= (int) $donation['id'] ?>">
                        <input type="hidden" name="action" value="verify">
                        <button class="btn" type="submit"><?= icon('check') ?>Verifikasi & Masukkan Stok</button>
                      </form>
                    </div>
                    <form method="post" action="<?= url('foodbank/food-verification.php' . ($status !== 'pending' ? '?status=' . urlencode($status) : '')) ?>" style="margin-top:16px" data-confirm="Tolak donasi ini? Donatur akan melihat catatan penolakan.">
                      <?= csrf_field() ?>
                      <input type="hidden" name="donation_id" value="<?= (int) $donation['id'] ?>">
                      <input type="hidden" name="action" value="reject">
                      <div class="field">
                        <label for="rejection_note_<?= (int) $donation['id'] ?>">Alasan penolakan</label>
                        <textarea id="rejection_note_<?= (int) $donation['id'] ?>" name="rejection_note" rows="2" maxlength="255" placeholder="Contoh: kemasan rusak dan tanggal kedaluwarsa sudah lewat." required></textarea>
                      </div>
                      <div class="form-actions" style="justify-content:flex-start">
                        <button class="btn btn-danger btn-sm" type="submit">Tolak Donasi</button>
                      </div>
                    </form>
                  <?php endif; ?>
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
