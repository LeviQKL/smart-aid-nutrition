<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('donor');

$user = auth_user();
$foodList = food_items();
$foodMap = [];
foreach ($foodList as $item) {
    $foodMap[(int) $item['id']] = $item;
}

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

$errors = [];

if (is_post()) {
    verify_csrf();
    $note = input('note');
    $rows = $_POST['items'] ?? [];
    $clean = [];

    if (!is_array($rows)) {
        $rows = [];
    }
    if (mb_strlen($note) > 255) {
        $errors['note'] = 'Catatan maksimal 255 karakter.';
    }

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $foodId = (int) ($row['food_item_id'] ?? 0);
        $qtyRaw = trim((string) ($row['qty'] ?? ''));

        if ($foodId === 0 && $qtyRaw === '') {
            continue;
        }
        if (!isset($foodMap[$foodId])) {
            $errors['items'] = 'Pilih jenis pangan yang valid pada setiap baris.';
            break;
        }
        $qty = (float) str_replace(',', '.', $qtyRaw);
        if ($qty <= 0 || $qty > 100000) {
            $errors['items'] = 'Jumlah pangan harus lebih dari nol.';
            break;
        }
        $condition = (string) ($row['condition'] ?? 'good');
        if (!in_array($condition, ['good', 'damaged'], true)) {
            $condition = 'good';
        }
        $expiry = trim((string) ($row['expiry_date'] ?? ''));
        $expiryDate = DateTime::createFromFormat('!Y-m-d', $expiry);
        if ($expiry !== '' && (!$expiryDate || $expiryDate->format('Y-m-d') !== $expiry)) {
            $errors['items'] = 'Format tanggal kedaluwarsa tidak valid.';
            break;
        }
        if ($expiry !== '' && $condition === 'good' && $expiry < date('Y-m-d')) {
            $errors['items'] = 'Tanggal kedaluwarsa ' . $foodMap[$foodId]['name'] . ' sudah lewat. Ganti item atau tandai tidak layak.';
            break;
        }
        $clean[] = [
            'food_item_id' => $foodId,
            'qty' => $qty,
            'unit' => $foodMap[$foodId]['unit'],
            'expiry_date' => $expiry !== '' ? $expiry : null,
            'condition' => $condition,
        ];
    }

    if ($clean === [] && !isset($errors['items'])) {
        $errors['items'] = 'Tambahkan minimal satu jenis pangan yang akan didonasikan.';
    }

    $oldRows = [];
    foreach ($rows as $row) {
        if (is_array($row)) {
            $oldRows[] = $row;
        }
    }
    $oldRows = $oldRows !== [] ? $oldRows : [['food_item_id' => '', 'qty' => '', 'expiry_date' => '', 'condition' => 'good']];

    if ($errors !== []) {
        form_fail($errors, ['note' => $note, 'items' => $oldRows, 'need_id' => (string) $needId]);
        redirect('donor/donate-food.php' . ($needId > 0 ? '?need_id=' . $needId : ''));
    }

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO donations (donor_id, type, status, note, created_at) VALUES (?, 'food', 'pending', ?, NOW())")
            ->execute([$user['id'], $note]);
        $donationId = (int) $pdo->lastInsertId();
        $stmt = $pdo->prepare('INSERT INTO food_donation_items (donation_id, food_item_id, qty, unit, expiry_date, `condition`) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($clean as $item) {
            $stmt->execute([$donationId, $item['food_item_id'], $item['qty'], $item['unit'], $item['expiry_date'], $item['condition']]);
        }
        $pdo->commit();
        log_activity('donation.submit', 'donation', $donationId, 'Donatur mengirim donasi makanan');
        flash('success', 'Donasi makanan terkirim. Food bank akan memeriksa kelayakan dan tanggal kedaluwarsa sebelum memasukkan ke stok.');
        redirect('donor/donations.php');
    } catch (Throwable $e) {
        $pdo->rollBack();
        flash('error', 'Donasi gagal disimpan. Coba lagi.');
        redirect('donor/donate-food.php');
    }
}

$errors = form_errors();
$oldRows = old_array('items');
if ($oldRows === []) {
    $oldRows = [['food_item_id' => '', 'qty' => '', 'expiry_date' => '', 'condition' => 'good']];
}
app_head('Donasi Makanan', 'Donasi makanan diprioritaskan untuk kebutuhan penerima', 'donate-food.php', '<a class="btn btn-sm btn-secondary" href="' . url('donor/donations.php') . '">Donasi Saya</a>');
?>
<?php if ($needContext): ?>
  <div class="status-panel" style="margin-bottom:20px">
    <span class="status-icon"><?= icon('bowl') ?></span>
    <div>
      <div class="page-actions" style="margin-bottom:4px"><?= badge((string) $needContext['priority']) ?><span class="small muted">Kebutuhan #<?= str_pad((string) $needContext['id'], 4, '0', STR_PAD_LEFT) ?></span></div>
      <h2>Membantu kebutuhan di <?= e($needContext['kelurahan']) ?>, <?= e($needContext['kecamatan']) ?></h2>
      <p><?= (int) $needContext['family_size'] ?> anggota keluarga. Donasi Anda masuk ke stok food bank dan dicocokkan berdasarkan prioritas, bukan dikirim langsung ke alamat penerima.</p>
    </div>
  </div>
<?php endif; ?>

<?php if (isset($errors['form'])): ?>
  <div class="notice notice-danger" style="margin-bottom:16px"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-head">
        <div><h2>Formulir donasi makanan</h2><p>Tambahkan satu atau beberapa jenis pangan. Food bank memeriksa kondisi dan kedaluwarsa.</p></div>
      </div>
      <div class="card-body">
        <form method="post" action="<?= url('donor/donate-food.php' . ($needId > 0 ? '?need_id=' . $needId : '')) ?>" data-repeater novalidate>
          <?= csrf_field() ?>
          <div class="repeater-head" aria-hidden="true">
            <span>Jenis pangan</span><span>Jumlah</span><span>Satuan</span><span>Kedaluwarsa</span><span>Kondisi</span><span></span>
          </div>
          <div class="repeater-list" data-repeater-list>
            <?php foreach ($oldRows as $index => $row): ?>
              <div class="repeater-row" data-repeater-row>
                <div class="field">
                  <label>Jenis pangan</label>
                  <select name="items[<?= (int) $index ?>][food_item_id]" data-food-unit>
                    <option value="">Pilih pangan</option>
                    <?php foreach ($foodList as $item): ?>
                      <option value="<?= (int) $item['id'] ?>" data-unit="<?= e($item['unit']) ?>" <?= (string) ($row['food_item_id'] ?? '') === (string) $item['id'] ? 'selected' : '' ?>><?= e($item['name']) ?> (<?= e($item['unit']) ?>)</option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="field">
                  <label>Jumlah</label>
                  <input type="number" name="items[<?= (int) $index ?>][qty]" min="0.1" step="0.1" value="<?= e((string) ($row['qty'] ?? '')) ?>" inputmode="decimal">
                </div>
                <div class="field">
                  <label>Satuan</label>
                  <?php
                    $selectedFoodId = (int) ($row['food_item_id'] ?? 0);
                    $unitValue = isset($foodMap[$selectedFoodId]) ? $foodMap[$selectedFoodId]['unit'] : '';
                  ?>
                  <input type="text" value="<?= e($unitValue) ?>" data-unit-output readonly tabindex="-1" style="background:var(--surface)">
                </div>
                <div class="field">
                  <label>Kedaluwarsa</label>
                  <input type="date" name="items[<?= (int) $index ?>][expiry_date]" value="<?= e((string) ($row['expiry_date'] ?? '')) ?>">
                </div>
                <div class="field">
                  <label>Kondisi</label>
                  <select name="items[<?= (int) $index ?>][condition]">
                    <option value="good" <?= ($row['condition'] ?? 'good') === 'good' ? 'selected' : '' ?>>Layak</option>
                    <option value="damaged" <?= ($row['condition'] ?? '') === 'damaged' ? 'selected' : '' ?>>Tidak layak</option>
                  </select>
                </div>
                <button class="icon-btn" type="button" data-repeater-remove aria-label="Hapus baris"><?= icon('x') ?></button>
              </div>
            <?php endforeach; ?>
          </div>
          <template data-repeater-template>
            <div class="repeater-row" data-repeater-row>
              <div class="field">
                <label>Jenis pangan</label>
                <select name="items[0][food_item_id]" data-food-unit>
                  <option value="">Pilih pangan</option>
                  <?php foreach ($foodList as $item): ?>
                    <option value="<?= (int) $item['id'] ?>" data-unit="<?= e($item['unit']) ?>"><?= e($item['name']) ?> (<?= e($item['unit']) ?>)</option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field">
                <label>Jumlah</label>
                <input type="number" name="items[0][qty]" min="0.1" step="0.1" inputmode="decimal">
              </div>
              <div class="field">
                <label>Satuan</label>
                <input type="text" data-unit-output readonly tabindex="-1" style="background:var(--surface)">
              </div>
              <div class="field">
                <label>Kedaluwarsa</label>
                <input type="date" name="items[0][expiry_date]">
              </div>
              <div class="field">
                <label>Kondisi</label>
                <select name="items[0][condition]">
                  <option value="good">Layak</option>
                  <option value="damaged">Tidak layak</option>
                </select>
              </div>
              <button class="icon-btn" type="button" data-repeater-remove aria-label="Hapus baris"><?= icon('x') ?></button>
            </div>
          </template>
          <?= field_error($errors, 'items') ?>

          <div class="page-actions" style="margin-top:14px">
            <button class="btn btn-secondary btn-sm" type="button" data-repeater-add><?= icon('plus') ?>Tambah jenis pangan</button>
          </div>

          <div class="field" style="margin-top:22px">
            <label for="note">Catatan untuk food bank (opsional)</label>
            <textarea id="note" name="note" rows="3" maxlength="255" placeholder="Contoh: beras kemasan 5 kg, dibeli bulan ini."><?= e(old('note')) ?></textarea>
            <?= field_error($errors, 'note') ?>
          </div>

          <div class="notice" style="margin-top:18px"><?= icon('shield') ?><span>Food bank memeriksa kondisi dan tanggal kedaluwarsa. Makanan yang tidak layak tidak dimasukkan ke stok dan donasi dapat ditolak dengan alasan.</span></div>

          <div class="form-actions">
            <a class="btn btn-secondary" href="<?= url('donor/dashboard.php') ?>">Batal</a>
            <button class="btn" type="submit">Kirim Donasi Makanan</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <aside>
    <div class="card">
      <div class="card-head"><h2>Alur donasi makanan</h2></div>
      <div class="card-body">
        <ul class="list-clean">
          <li><?= icon('check') ?><span>Anda mengirim data jenis, jumlah, dan kedaluwarsa pangan.</span></li>
          <li><?= icon('check') ?><span>Food bank memeriksa kondisi fisik dan kelayakan.</span></li>
          <li><?= icon('check') ?><span>Item layak masuk stok dengan batch dan tanggal kedaluwarsa.</span></li>
          <li><?= icon('check') ?><span>Stok dicocokkan dengan kebutuhan prioritas penerima.</span></li>
          <li><?= icon('check') ?><span>Bukti penyaluran dapat Anda lihat di dashboard.</span></li>
        </ul>
      </div>
    </div>
    <div class="card">
      <div class="card-head"><h2>Butuh dana?</h2></div>
      <div class="card-body">
        <p class="small muted">Donasi dana digunakan food bank untuk pengadaan pangan dan penggunaannya dicatat.</p>
        <a class="btn btn-secondary btn-block" href="<?= url('donor/donate-fund.php') ?>">Donasi Dana</a>
      </div>
    </div>
  </aside>
</div>
<?php
clear_old();
app_foot();
