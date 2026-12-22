<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('donor');

$user = auth_user();
$needId = input_int('need_id');
$needContext = null;
if ($needId > 0) {
    $stmt = db()->prepare("SELECT n.*, b.kelurahan, b.kecamatan, r.family_size
        FROM food_needs n
        JOIN aid_requests r ON r.id = n.aid_request_id
        JOIN beneficiaries b ON b.id = r.beneficiary_id
        WHERE n.id = ? AND n.status IN ('sent','partially_matched') LIMIT 1");
    $stmt->execute([$needId]);
    $needContext = $stmt->fetch() ?: null;
}

$bankName = setting('bank_name', 'BCA');
$bankAccount = setting('bank_account', '1234567890');
$bankHolder = setting('bank_holder', 'Food Bank Jakarta Barat');
$bankNote = setting('bank_note', 'Cantumkan kode donasi pada berita transfer, lalu unggah bukti transfer.');

$errors = [];

if (is_post()) {
    verify_csrf();
    $amount = input_float('amount');
    $bank = input('bank_name');
    $sender = input('sender_name');
    $note = input('note');

    if ($amount <= 0) {
        $errors['amount'] = 'Nominal donasi harus lebih dari nol.';
    }
    if ($amount > 1000000000) {
        $errors['amount'] = 'Nominal terlalu besar. Hubungi food bank untuk donasi institusi.';
    }
    if ($bank === '') {
        $errors['bank_name'] = 'Nama bank pengirim wajib diisi.';
    }
    if (mb_strlen($sender) < 3) {
        $errors['sender_name'] = 'Nama pengirim minimal 3 karakter.';
    }
    if (mb_strlen($note) > 255) {
        $errors['note'] = 'Catatan maksimal 255 karakter.';
    }
    if (!isset($_POST['transferred'])) {
        $errors['transferred'] = 'Konfirmasi bahwa Anda sudah melakukan transfer.';
    }

    $proofPath = null;
    if ($errors === [] && isset($_FILES['transfer_proof']) && ($_FILES['transfer_proof']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        try {
            $proofPath = upload_file('transfer_proof', 'donations', ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
        } catch (RuntimeException $e) {
            $errors['transfer_proof'] = $e->getMessage();
        }
    }

    if ($errors !== []) {
        form_fail($errors, [
            'amount' => (string) $amount,
            'bank_name' => $bank,
            'sender_name' => $sender,
            'note' => $note,
        ]);
        redirect('donor/donate-fund.php' . ($needId > 0 ? '?need_id=' . $needId : ''));
    }

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO donations (donor_id, type, status, note, created_at) VALUES (?, 'fund', 'pending', ?, NOW())")
            ->execute([$user['id'], $note]);
        $donationId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO fund_donations (donation_id, amount, bank_name, sender_name, transfer_proof) VALUES (?, ?, ?, ?, ?)')
            ->execute([$donationId, $amount, $bank, $sender, $proofPath]);
        $pdo->commit();
        log_activity('donation.submit', 'donation', $donationId, 'Donatur mengirim donasi dana');
        flash('success', 'Donasi dana tercatat. Food bank akan memverifikasi transfer dan menggunakannya untuk pengadaan pangan.');
        redirect('donor/donations.php');
    } catch (Throwable $e) {
        $pdo->rollBack();
        if ($proofPath) {
            delete_upload($proofPath);
        }
        flash('error', 'Donasi dana gagal disimpan. Coba lagi.');
        redirect('donor/donate-fund.php');
    }
}

$errors = form_errors();
app_head('Donasi Dana', 'Dukung pengadaan pangan melalui transfer dan verifikasi', 'donate-fund.php', '<a class="btn btn-sm btn-secondary" href="' . url('donor/donations.php') . '">Donasi Saya</a>');
?>
<?php if ($needContext): ?>
  <div class="status-panel" style="margin-bottom:20px">
    <span class="status-icon"><?= icon('hand-coins') ?></span>
    <div>
      <div class="page-actions" style="margin-bottom:4px"><?= badge((string) $needContext['priority']) ?><span class="small muted">Kebutuhan #<?= str_pad((string) $needContext['id'], 4, '0', STR_PAD_LEFT) ?></span></div>
      <h2>Dukungan dana untuk kebutuhan di <?= e($needContext['kelurahan']) ?></h2>
      <p>Dana digunakan food bank untuk pengadaan pangan yang dibutuhkan. Setiap penggunaan dicatat dan dapat dilihat pada detail donasi Anda.</p>
    </div>
  </div>
<?php endif; ?>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-head"><h2>Rekening food bank</h2></div>
      <div class="card-body">
        <div class="status-panel">
          <span class="status-icon"><?= icon('bank') ?></span>
          <div>
            <p class="eyebrow" style="margin-bottom:4px"><?= e($bankName) ?></p>
            <h2 style="font-size:1.5rem;letter-spacing:-.02em"><?= e($bankAccount) ?></h2>
            <p>Atas nama <?= e($bankHolder) ?></p>
          </div>
        </div>
        <div class="notice" style="margin-top:14px"><?= icon('alert') ?><span><?= e($bankNote) ?></span></div>
        <p class="help">Rekening contoh pada data demo. Ganti informasi rekening melalui menu Informasi Website di akun admin sebelum digunakan.</p>
      </div>
    </div>

    <div class="card">
      <div class="card-head">
        <div><h2>Konfirmasi donasi dana</h2><p>Isi setelah melakukan transfer. Food bank mencocokkan nominal dan bukti.</p></div>
      </div>
      <div class="card-body">
        <form method="post" action="<?= url('donor/donate-fund.php' . ($needId > 0 ? '?need_id=' . $needId : '')) ?>" enctype="multipart/form-data" novalidate>
          <?= csrf_field() ?>
          <div class="form-grid">
            <div class="field">
              <label for="amount">Nominal transfer (Rp) <span class="required">*</span></label>
              <input type="text" id="amount" name="amount" inputmode="numeric" value="<?= e(old('amount')) ?>" placeholder="Contoh: 250000" required>
              <?= field_error($errors, 'amount') ?>
            </div>
            <div class="field">
              <label for="bank_name">Bank pengirim <span class="required">*</span></label>
              <input type="text" id="bank_name" name="bank_name" value="<?= e(old('bank_name')) ?>" placeholder="Contoh: BCA" required>
              <?= field_error($errors, 'bank_name') ?>
            </div>
            <div class="field field-full">
              <label for="sender_name">Nama pemilik rekening pengirim <span class="required">*</span></label>
              <input type="text" id="sender_name" name="sender_name" value="<?= e(old('sender_name', (string) $user['name'])) ?>" required>
              <?= field_error($errors, 'sender_name') ?>
            </div>
            <div class="field field-full">
              <label for="note">Catatan (opsional)</label>
              <textarea id="note" name="note" rows="3" maxlength="255" placeholder="Contoh: donasi untuk pengadaan protein."><?= e(old('note')) ?></textarea>
              <?= field_error($errors, 'note') ?>
            </div>
            <div class="field field-full">
              <label for="transfer_proof">Bukti transfer</label>
              <div class="upload-field">
                <span class="cap-icon"><?= icon('upload') ?></span>
                <div style="flex:1">
                  <input type="file" id="transfer_proof" name="transfer_proof" accept=".jpg,.jpeg,.png,.webp,.pdf">
                  <span class="help" data-file-name>Belum ada berkas dipilih</span>
                  <span class="help">JPG, PNG, WEBP, atau PDF. Maksimal 5 MB.</span>
                </div>
              </div>
              <?= field_error($errors, 'transfer_proof') ?>
            </div>
          </div>
          <label class="checkbox" style="margin-top:16px">
            <input type="checkbox" name="transferred" value="1" <?= isset($_POST['transferred']) ? 'checked' : '' ?>>
            <span>Saya sudah melakukan transfer sesuai nominal di atas dan data yang saya isi benar.</span>
          </label>
          <?= field_error($errors, 'transferred') ?>
          <div class="form-actions">
            <a class="btn btn-secondary" href="<?= url('donor/dashboard.php') ?>">Batal</a>
            <button class="btn" type="submit">Kirim Konfirmasi Donasi</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <aside>
    <div class="card">
      <div class="card-head"><h2>Penggunaan dana</h2></div>
      <div class="card-body">
        <ul class="list-clean">
          <li><?= icon('check') ?><span>Food bank memverifikasi transfer dan bukti.</span></li>
          <li><?= icon('check') ?><span>Dana dicatat penggunaannya untuk pembelian pangan.</span></li>
          <li><?= icon('check') ?><span>Pembelian menjadi batch stok dengan tanggal kedaluwarsa.</span></li>
          <li><?= icon('check') ?><span>Donatur dapat melihat rincian penggunaan pada detail donasi.</span></li>
        </ul>
      </div>
    </div>
    <div class="card">
      <div class="card-head"><h2>Prioritas makanan</h2></div>
      <div class="card-body">
        <p class="small muted">Website ini memprioritaskan donasi makanan. Donasi dana menjadi pelengkap untuk pengadaan pangan yang tidak tersedia dari donasi makanan.</p>
        <a class="btn btn-secondary btn-block" href="<?= url('donor/donate-food.php') ?>">Donasi Makanan</a>
      </div>
    </div>
  </aside>
</div>
<?php
clear_old();
app_foot();
