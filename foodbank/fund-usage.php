<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('foodbank');

$user = auth_user();
$foodList = food_items();
$foodMap = [];
foreach ($foodList as $item) {
    $foodMap[(int) $item['id']] = $item;
}

$donationsStmt = db()->query("SELECT d.id, d.created_at, u.name AS donor_name, f.amount,
        COALESCE((SELECT SUM(fu.amount) FROM fund_usages fu WHERE fu.donation_id = d.id), 0) AS used_amount
    FROM donations d
    JOIN fund_donations f ON f.donation_id = d.id
    JOIN users u ON u.id = d.donor_id
    WHERE d.type = 'fund' AND d.status = 'verified'
    ORDER BY d.created_at DESC");
$fundDonations = $donationsStmt->fetchAll();
$availableDonations = array_values(array_filter($fundDonations, static fn(array $row): bool => (float) $row['amount'] - (float) $row['used_amount'] > 0.0001));

$donationId = input_int('donation_id');
$selected = null;
foreach ($availableDonations as $row) {
    if ((int) $row['id'] === $donationId) {
        $selected = $row;
        break;
    }
}
if (!$selected && $availableDonations !== []) {
    $selected = $availableDonations[0];
    $donationId = (int) $selected['id'];
}

if (is_post()) {
    verify_csrf();
    $postDonationId = input_int('donation_id');
    $description = input('description');
    $amount = input_float('amount');
    $purchases = $_POST['purchases'] ?? [];
    $errors = [];

    if (mb_strlen($description) < 5) {
        $errors['description'] = 'Deskripsi penggunaan minimal 5 karakter.';
    }
    if (mb_strlen($description) > 255) {
        $errors['description'] = 'Deskripsi maksimal 255 karakter.';
    }
    if ($amount <= 0) {
        $errors['amount'] = 'Nominal penggunaan harus lebih dari nol.';
    }

    $cleanPurchases = [];
    if (is_array($purchases)) {
        foreach ($purchases as $row) {
            if (!is_array($row)) {
                continue;
            }
            $foodId = (int) ($row['food_item_id'] ?? 0);
            $qtyRaw = trim((string) ($row['qty'] ?? ''));
            $expiry = trim((string) ($row['expiry_date'] ?? ''));
            if ($foodId === 0 && $qtyRaw === '') {
                continue;
            }
            if (!isset($foodMap[$foodId])) {
                $errors['purchases'] = 'Pilih jenis pangan yang valid pada setiap baris pembelian.';
                break;
            }
            $qty = (float) str_replace(',', '.', $qtyRaw);
            if ($qty <= 0 || $qty > 100000) {
                $errors['purchases'] = 'Jumlah pembelian harus lebih dari nol.';
                break;
            }
            if ($expiry !== '' && (!strtotime($expiry) || $expiry < date('Y-m-d'))) {
                $errors['purchases'] = 'Tanggal kedaluwarsa pembelian tidak boleh lewat dari hari ini.';
                break;
            }
            $cleanPurchases[] = [
                'food_item_id' => $foodId,
                'qty' => $qty,
                'unit' => $foodMap[$foodId]['unit'],
                'expiry_date' => $expiry !== '' ? $expiry : null,
            ];
        }
    }

    if ($errors === []) {
        $receiptPath = null;
        try {
            $receiptPath = upload_file('receipt', 'fund-usage');
            record_fund_usage($postDonationId, (int) $user['id'], $description, $amount, $receiptPath, $cleanPurchases);
            flash('success', 'Penggunaan dana dicatat' . ($cleanPurchases !== [] ? ' dan ' . count($cleanPurchases) . ' batch pangan masuk stok.' : '.'));
            redirect('foodbank/fund-usage.php?donation_id=' . $postDonationId);
        } catch (RuntimeException $e) {
            if ($receiptPath) {
                delete_upload($receiptPath);
            }
            $errors['form'] = $e->getMessage();
        } catch (Throwable $e) {
            if ($receiptPath) {
                delete_upload($receiptPath);
            }
            $errors['form'] = 'Penggunaan dana gagal dicatat. Coba lagi.';
        }
    }

    if ($errors !== []) {
        form_fail($errors, $_POST);
        redirect('foodbank/fund-usage.php?donation_id=' . $postDonationId);
    }
}

$errors = form_errors();
$oldPurchases = old_array('purchases');
if ($oldPurchases === []) {
    $oldPurchases = [['food_item_id' => '', 'qty' => '', 'expiry_date' => '']];
}

$usageStmt = db()->prepare("SELECT fu.*, u.name AS officer_name,
        (SELECT COUNT(*) FROM food_stock s WHERE s.fund_usage_id = fu.id) AS stock_count
    FROM fund_usages fu
    LEFT JOIN users u ON u.id = fu.created_by
    WHERE fu.donation_id = ?
    ORDER BY fu.created_at DESC");
$usageStmt->execute([$donationId]);
$usages = $usageStmt->fetchAll();

$stockStmt = db()->prepare("SELECT s.*, f.name, fu.description FROM food_stock s
    JOIN food_items f ON f.id = s.food_item_id
    JOIN fund_usages fu ON fu.id = s.fund_usage_id
    WHERE fu.donation_id = ?
    ORDER BY s.created_at DESC, f.name");
$stockStmt->execute([$donationId]);
$purchasedStock = $stockStmt->fetchAll();

$remaining = $selected ? (float) $selected['amount'] - (float) $selected['used_amount'] : 0.0;

app_head('Penggunaan Dana', 'Catat pengadaan pangan dari donasi dana yang terverifikasi', 'fund-usage.php', '<a class="btn btn-sm btn-secondary" href="' . url('foodbank/fund-verification.php') . '">' . icon('shield') . 'Verifikasi Dana</a>');
?>
<?php if (isset($errors['form'])): ?>
  <div class="notice notice-danger" style="margin-bottom:18px"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<?php if ($availableDonations === []): ?>
  <div class="card">
    <?php empty_state('Belum ada saldo dana yang dapat digunakan', 'Penggunaan dana hanya tersedia untuk donasi dana yang sudah diverifikasi dan masih memiliki sisa saldo.', '<a class="btn" href="' . url('foodbank/fund-verification.php') . '">Buka verifikasi dana</a>'); ?>
  </div>
<?php else: ?>
  <div class="two-col">
    <div>
      <?php if ($selected): ?>
        <div class="card">
          <div class="card-head">
            <div>
              <h2>Catat penggunaan dana</h2>
              <p>Saldo tersisa <?= e(rupiah($remaining)) ?> dari donasi #<?= str_pad((string) $selected['id'], 4, '0', STR_PAD_LEFT) ?>.</p>
            </div>
            <form method="get" action="<?= url('foodbank/fund-usage.php') ?>" class="page-actions">
              <label class="sr-only" for="donation_id">Pilih donasi dana</label>
              <select id="donation_id" name="donation_id" style="min-height:40px;width:auto" onchange="this.form.submit()">
                <?php foreach ($availableDonations as $row): ?>
                  <option value="<?= (int) $row['id'] ?>" <?= (int) $row['id'] === $donationId ? 'selected' : '' ?>>
                    #<?= str_pad((string) $row['id'], 4, '0', STR_PAD_LEFT) ?> · <?= e($row['donor_name']) ?> · sisa <?= e(rupiah((float) $row['amount'] - (float) $row['used_amount'])) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <noscript><button class="btn btn-secondary btn-sm" type="submit">Pilih</button></noscript>
            </form>
          </div>
          <div class="card-body">
            <form method="post" action="<?= url('foodbank/fund-usage.php?donation_id=' . $donationId) ?>" enctype="multipart/form-data" data-repeater novalidate>
              <?= csrf_field() ?>
              <input type="hidden" name="donation_id" value="<?= $donationId ?>">
              <div class="form-grid">
                <div class="field">
                  <label for="amount">Nominal penggunaan (Rp) <span class="required">*</span></label>
                  <input type="text" id="amount" name="amount" inputmode="numeric" value="<?= e(old('amount')) ?>" placeholder="Contoh: 750000" required>
                  <?= field_error($errors, 'amount') ?>
                  <span class="help">Maksimal <?= e(rupiah($remaining)) ?>.</span>
                </div>
                <div class="field">
                  <label for="receipt">Bukti nota / kuitansi</label>
                  <div class="upload-field">
                    <span class="cap-icon"><?= icon('upload') ?></span>
                    <div>
                      <input type="file" id="receipt" name="receipt" accept=".jpg,.jpeg,.png,.webp,.pdf">
                      <span class="help" data-file-name>Belum ada berkas dipilih</span>
                    </div>
                  </div>
                </div>
                <div class="field field-full">
                  <label for="description">Deskripsi penggunaan <span class="required">*</span></label>
                  <input type="text" id="description" name="description" maxlength="255" value="<?= e(old('description')) ?>" placeholder="Contoh: Pengadaan beras 50 kg dan telur 10 kg" required>
                  <?= field_error($errors, 'description') ?>
                </div>
              </div>

              <div class="form-section">
                <h2>Pangan yang dibeli</h2>
                <p class="help" style="margin:-8px 0 16px">Setiap baris masuk sebagai batch stok baru. Kosongkan bila penggunaan dana bukan untuk pembelian pangan.</p>
                <div class="repeater-head" aria-hidden="true">
                  <span>Jenis pangan</span><span>Jumlah</span><span>Satuan</span><span>Kedaluwarsa</span><span></span><span></span>
                </div>
                <div class="repeater-list" data-repeater-list>
                  <?php foreach ($oldPurchases as $index => $row): ?>
                    <?php $selectedFood = (int) ($row['food_item_id'] ?? 0); ?>
                    <div class="repeater-row" data-repeater-row style="grid-template-columns:1.7fr .7fr .7fr .9fr auto">
                      <div class="field">
                        <label>Jenis pangan</label>
                        <select name="purchases[<?= (int) $index ?>][food_item_id]" data-food-unit>
                          <option value="">Pilih pangan</option>
                          <?php foreach ($foodList as $item): ?>
                            <option value="<?= (int) $item['id'] ?>" data-unit="<?= e($item['unit']) ?>" <?= $selectedFood === (int) $item['id'] ? 'selected' : '' ?>><?= e($item['name']) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                      <div class="field">
                        <label>Jumlah</label>
                        <input type="number" name="purchases[<?= (int) $index ?>][qty]" min="0.1" step="0.1" inputmode="decimal" value="<?= e((string) ($row['qty'] ?? '')) ?>">
                      </div>
                      <div class="field">
                        <label>Satuan</label>
                        <input type="text" value="<?= isset($foodMap[$selectedFood]) ? e($foodMap[$selectedFood]['unit']) : '' ?>" data-unit-output readonly tabindex="-1" style="background:var(--surface)">
                      </div>
                      <div class="field">
                        <label>Kedaluwarsa</label>
                        <input type="date" name="purchases[<?= (int) $index ?>][expiry_date]" value="<?= e((string) ($row['expiry_date'] ?? '')) ?>" min="<?= date('Y-m-d') ?>">
                      </div>
                      <button class="icon-btn" type="button" data-repeater-remove aria-label="Hapus baris"><?= icon('x') ?></button>
                    </div>
                  <?php endforeach; ?>
                </div>
                <template data-repeater-template>
                  <div class="repeater-row" data-repeater-row style="grid-template-columns:1.7fr .7fr .7fr .9fr auto">
                    <div class="field">
                      <label>Jenis pangan</label>
                      <select name="purchases[0][food_item_id]" data-food-unit>
                        <option value="">Pilih pangan</option>
                        <?php foreach ($foodList as $item): ?>
                          <option value="<?= (int) $item['id'] ?>" data-unit="<?= e($item['unit']) ?>"><?= e($item['name']) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="field">
                      <label>Jumlah</label>
                      <input type="number" name="purchases[0][qty]" min="0.1" step="0.1" inputmode="decimal">
                    </div>
                    <div class="field">
                      <label>Satuan</label>
                      <input type="text" data-unit-output readonly tabindex="-1" style="background:var(--surface)">
                    </div>
                    <div class="field">
                      <label>Kedaluwarsa</label>
                      <input type="date" name="purchases[0][expiry_date]" min="<?= date('Y-m-d') ?>">
                    </div>
                    <button class="icon-btn" type="button" data-repeater-remove aria-label="Hapus baris"><?= icon('x') ?></button>
                  </div>
                </template>
                <?= field_error($errors, 'purchases') ?>
                <div class="page-actions" style="margin-top:14px">
                  <button class="btn btn-secondary btn-sm" type="button" data-repeater-add><?= icon('plus') ?>Tambah pangan</button>
                </div>
              </div>

              <div class="form-actions">
                <a class="btn btn-secondary" href="<?= url('foodbank/fund-verification.php') ?>">Batal</a>
                <button class="btn" type="submit">Simpan Penggunaan</button>
              </div>
            </form>
          </div>
        </div>
      <?php endif; ?>

      <div class="card">
        <div class="card-head"><h2>Riwayat penggunaan dana</h2></div>
        <?php if ($usages === []): ?>
          <?php empty_state('Belum ada penggunaan dana', 'Catat pengadaan pangan agar donatur dapat melihat alur donasinya.', ''); ?>
        <?php else: ?>
          <div class="table-wrap">
            <table class="table">
              <thead><tr><th>Tanggal</th><th>Deskripsi</th><th>Nominal</th><th>Batch stok</th><th>Bukti</th><th>Petugas</th></tr></thead>
              <tbody>
                <?php foreach ($usages as $usage): ?>
                  <tr>
                    <td><?= tanggal($usage['created_at'], true) ?></td>
                    <td class="cell-main"><?= e($usage['description']) ?></td>
                    <td><?= e(rupiah((float) $usage['amount'])) ?></td>
                    <td><?= (int) $usage['stock_count'] ?> batch</td>
                    <td><?= $usage['receipt_file'] ? '<a href="' . e(upload_url($usage['receipt_file'])) . '" target="_blank" rel="noopener">Lihat</a>' : '<span class="muted">—</span>' ?></td>
                    <td><?= e($usage['officer_name'] ?: '—') ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <aside>
      <?php if ($selected): ?>
        <div class="card">
          <div class="card-head"><h2>Ringkasan donasi</h2></div>
          <div class="card-body">
            <div class="kv-list">
              <div class="kv-row"><span>Donatur</span><strong><?= e($selected['donor_name']) ?></strong></div>
              <div class="kv-row"><span>Tanggal donasi</span><strong><?= tanggal($selected['created_at']) ?></strong></div>
              <div class="kv-row"><span>Nominal donasi</span><strong><?= e(rupiah((float) $selected['amount'])) ?></strong></div>
              <div class="kv-row"><span>Sudah digunakan</span><strong><?= e(rupiah((float) $selected['used_amount'])) ?></strong></div>
              <div class="kv-row"><span>Sisa saldo</span><strong><?= e(rupiah($remaining)) ?></strong></div>
            </div>
          </div>
          <div class="card-foot">
            <p class="help" style="margin:0">Penggunaan dana dan batch stok yang dibeli dapat ditelusuri donatur pada halaman detail donasi.</p>
          </div>
        </div>
      <?php endif; ?>

      <div class="card">
        <div class="card-head"><h2>Stok dari dana ini</h2></div>
        <div class="card-body">
          <?php if ($purchasedStock === []): ?>
            <p class="small muted" style="margin:0">Belum ada batch stok yang berasal dari donasi dana ini.</p>
          <?php else: ?>
            <div class="kv-list">
              <?php foreach ($purchasedStock as $batch): ?>
                <div class="kv-row" style="align-items:flex-start">
                  <span><strong style="display:block;color:var(--ink)"><?= e($batch['name']) ?></strong><?= e(qty_label($batch['qty'], $batch['unit'])) ?> · <?= $batch['expiry_date'] ? tanggal($batch['expiry_date']) : 'tanpa kedaluwarsa' ?></span>
                  <?= badge((string) $batch['status']) ?>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </aside>
  </div>
<?php endif; ?>
<?php
clear_old();
app_foot();
