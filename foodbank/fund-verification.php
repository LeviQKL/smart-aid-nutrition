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
            verify_fund_donation($donationId, (int) $user['id'], 'reject', $note);
            flash('success', 'Donasi dana ditolak dengan catatan untuk donatur.');
        } elseif ($action === 'verify') {
            verify_fund_donation($donationId, (int) $user['id'], 'verify');
            flash('success', 'Donasi dana terverifikasi. Saldo dapat digunakan untuk pengadaan pangan.');
        } else {
            throw new RuntimeException('Aksi verifikasi tidak dikenali.');
        }
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
    } catch (Throwable $e) {
        flash('error', 'Donasi dana gagal diproses. Coba lagi.');
    }
    redirect('foodbank/fund-verification.php' . ($status !== 'pending' ? '?status=' . urlencode($status) : ''));
}

$summary = db()->query("SELECT
        SUM(d.status = 'pending') AS pending_count,
        SUM(d.status = 'verified') AS verified_count,
        SUM(d.status = 'rejected') AS rejected_count,
        COALESCE(SUM(CASE WHEN d.status = 'verified' THEN f.amount END), 0) AS verified_total,
        COALESCE(SUM(CASE WHEN d.status = 'pending' THEN f.amount END), 0) AS pending_total
    FROM donations d JOIN fund_donations f ON f.donation_id = d.id
    WHERE d.type = 'fund'")->fetch() ?: [];

$where = ["d.type = 'fund'"];
$params = [];
if ($status !== 'all') {
    $where[] = 'd.status = ?';
    $params[] = $status;
}
$stmt = db()->prepare("SELECT d.*, u.name AS donor_name, u.email AS donor_email, u.phone AS donor_phone,
        f.amount, f.bank_name, f.sender_name, f.transfer_proof,
        (SELECT COALESCE(SUM(fu.amount), 0) FROM fund_usages fu WHERE fu.donation_id = d.id) AS used_amount
    FROM donations d
    JOIN users u ON u.id = d.donor_id
    JOIN fund_donations f ON f.donation_id = d.id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY FIELD(d.status, 'pending', 'verified', 'rejected'), d.created_at ASC");
$stmt->execute($params);
$donations = $stmt->fetchAll();

app_head('Verifikasi Donasi Dana', 'Periksa bukti transfer sebelum saldo digunakan', 'fund-verification.php', '<a class="btn btn-sm btn-secondary" href="' . url('foodbank/fund-usage.php') . '">' . icon('receipt') . 'Penggunaan Dana</a>');
?>
<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Menunggu verifikasi', (string) ($summary['pending_count'] ?? 0), rupiah((float) ($summary['pending_total'] ?? 0)) . ' belum masuk saldo', 'clock'); ?>
  <?php stat_tile('Dana terverifikasi', rupiah((float) ($summary['verified_total'] ?? 0)), (int) ($summary['verified_count'] ?? 0) . ' donasi', 'wallet'); ?>
  <?php stat_tile('Donasi ditolak', (string) ($summary['rejected_count'] ?? 0), 'Bukti tidak sesuai', 'alert'); ?>
</div>

<div class="notice" style="margin-bottom:18px"><?= icon('shield') ?><span>Cocokkan nominal, nama pengirim, dan bukti transfer dengan mutasi rekening food bank. Dana yang sudah diverifikasi dapat digunakan untuk pengadaan pangan melalui menu <strong>Penggunaan Dana</strong>.</span></div>

<div class="card">
  <div class="card-head">
    <div><h2>Donasi dana</h2><p>Saldo penggunaan dihitung dari dana terverifikasi dikurangi pengadaan yang tercatat.</p></div>
    <form method="get" action="<?= url('foodbank/fund-verification.php') ?>" class="page-actions">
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
      <?php empty_state('Tidak ada donasi dana pada status ini', 'Donasi dana baru dari donatur akan muncul di antrean verifikasi.', '<a class="btn btn-secondary" href="' . url('foodbank/fund-verification.php') . '">Lihat antrean</a>'); ?>
    <?php else: ?>
      <div class="grid grid-2">
        <?php foreach ($donations as $donation): ?>
          <?php $remaining = (float) $donation['amount'] - (float) $donation['used_amount']; ?>
          <article class="card" style="box-shadow:none">
            <div class="card-head">
              <div>
                <h2><?= e($donation['donor_name']) ?></h2>
                <p>Donasi #<?= str_pad((string) $donation['id'], 4, '0', STR_PAD_LEFT) ?> · <?= tanggal($donation['created_at'], true) ?></p>
              </div>
              <?= badge((string) $donation['status']) ?>
            </div>
            <div class="card-body">
              <div class="kv-list">
                <div class="kv-row"><span>Nominal</span><strong><?= e(rupiah((float) $donation['amount'])) ?></strong></div>
                <div class="kv-row"><span>Bank pengirim</span><strong><?= e($donation['bank_name'] ?: '—') ?></strong></div>
                <div class="kv-row"><span>Nama pengirim</span><strong><?= e($donation['sender_name'] ?: '—') ?></strong></div>
                <div class="kv-row"><span>Sudah digunakan</span><strong><?= e(rupiah((float) $donation['used_amount'])) ?></strong></div>
                <div class="kv-row"><span>Sisa saldo</span><strong><?= e(rupiah(max(0, $remaining))) ?></strong></div>
                <div class="kv-row"><span>Email</span><strong><?= e($donation['donor_email']) ?></strong></div>
              </div>
              <p class="help" style="margin:12px 0 0">Bukti transfer:
                <?php if ($donation['transfer_proof']): ?>
                  <a href="<?= e(upload_url($donation['transfer_proof'])) ?>" target="_blank" rel="noopener">Buka berkas</a>
                <?php else: ?>
                  Tidak dilampirkan
                <?php endif; ?>
              </p>
              <?php if ($donation['note']): ?><p class="help" style="margin:6px 0 0">Catatan donatur: <?= e($donation['note']) ?></p><?php endif; ?>
              <?php if ($donation['rejection_note']): ?>
                <div class="notice notice-danger" style="margin-top:12px"><?= icon('alert') ?><span><?= e($donation['rejection_note']) ?></span></div>
              <?php endif; ?>

              <?php if ($donation['status'] === 'pending'): ?>
                <form method="post" action="<?= url('foodbank/fund-verification.php' . ($status !== 'pending' ? '?status=' . urlencode($status) : '')) ?>" style="margin-top:16px">
                  <?= csrf_field() ?>
                  <input type="hidden" name="donation_id" value="<?= (int) $donation['id'] ?>">
                  <input type="hidden" name="action" value="verify">
                  <button class="btn btn-block" type="submit" data-confirm="Verifikasi donasi dana ini dan tambahkan ke saldo?"><?= icon('check') ?>Verifikasi Dana</button>
                </form>
                <form method="post" action="<?= url('foodbank/fund-verification.php' . ($status !== 'pending' ? '?status=' . urlencode($status) : '')) ?>" style="margin-top:14px" data-confirm="Tolak donasi ini? Donatur akan melihat catatan penolakan.">
                  <?= csrf_field() ?>
                  <input type="hidden" name="donation_id" value="<?= (int) $donation['id'] ?>">
                  <input type="hidden" name="action" value="reject">
                  <div class="field">
                    <label for="note_<?= (int) $donation['id'] ?>">Alasan penolakan</label>
                    <textarea id="note_<?= (int) $donation['id'] ?>" name="rejection_note" rows="2" maxlength="255" placeholder="Contoh: nominal transfer tidak sesuai dengan formulir." required></textarea>
                  </div>
                  <div class="form-actions" style="justify-content:flex-start">
                    <button class="btn btn-danger btn-sm" type="submit">Tolak Donasi</button>
                  </div>
                </form>
              <?php elseif ($donation['status'] === 'verified' && $remaining > 0): ?>
                <a class="btn btn-secondary btn-block" style="margin-top:16px" href="<?= url('foodbank/fund-usage.php?donation_id=' . (int) $donation['id']) ?>">Catat penggunaan dana</a>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php
app_foot();
