<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('admin');

$fields = [
    'contact_email'   => ['label' => 'Email kontak', 'max' => 160],
    'contact_phone'   => ['label' => 'Nomor telepon', 'max' => 30],
    'contact_address' => ['label' => 'Alamat kantor', 'max' => 255],
    'service_hours'   => ['label' => 'Jam layanan', 'max' => 120],
    'about_text'      => ['label' => 'Tentang platform', 'max' => 1000],
    'announcement'    => ['label' => 'Pengumuman beranda', 'max' => 255],
    'bank_name'       => ['label' => 'Nama bank', 'max' => 80],
    'bank_account'    => ['label' => 'Nomor rekening', 'max' => 40],
    'bank_holder'     => ['label' => 'Nama pemilik rekening', 'max' => 120],
    'bank_note'       => ['label' => 'Catatan transfer', 'max' => 255],
];
$errors = form_errors();

if (is_post()) {
    verify_csrf();
    $values = [];
    foreach ($fields as $key => $meta) {
        $values[$key] = input($key);
        if (mb_strlen($values[$key]) > $meta['max']) {
            $errors[$key] = $meta['label'] . ' maksimal ' . $meta['max'] . ' karakter.';
        }
    }
    if (!filter_var($values['contact_email'], FILTER_VALIDATE_EMAIL)) {
        $errors['contact_email'] = 'Alamat email tidak valid.';
    }
    if ($values['contact_phone'] === '' || $values['contact_address'] === '') {
        $errors['contact_phone'] = 'Nomor telepon dan alamat wajib diisi.';
    }

    if ($errors !== []) {
        form_fail($errors, $_POST);
        redirect('admin/content.php');
    }

    foreach ($values as $key => $value) {
        set_setting($key, $value);
    }
    log_activity('content.update', 'setting', null, 'Informasi website diperbarui');
    flash('success', 'Informasi website berhasil diperbarui.');
    redirect('admin/content.php');
}

app_head('Informasi Website', 'Kontak, pengumuman, dan rekening donasi yang tampil ke publik', 'content.php');
?>
<?php if ($errors !== []): ?>
  <div class="notice notice-danger" style="margin-bottom:18px"><?= icon('alert') ?><span>Periksa kembali isian yang ditandai. Perubahan belum disimpan.</span></div>
<?php endif; ?>

<div class="two-col">
  <div>
    <form method="post" action="<?= url('admin/content.php') ?>" novalidate>
      <?= csrf_field() ?>
      <div class="card">
        <div class="card-head"><div><h2>Kontak & informasi publik</h2><p>Dipakai pada beranda, footer, dan halaman lembaga.</p></div></div>
        <div class="card-body">
          <div class="form-grid">
            <div class="field">
              <label for="contact_email">Email kontak <span class="required">*</span></label>
              <input type="email" id="contact_email" name="contact_email" value="<?= e(old('contact_email', setting('contact_email'))) ?>" required>
              <?= field_error($errors, 'contact_email') ?>
            </div>
            <div class="field">
              <label for="contact_phone">Nomor telepon <span class="required">*</span></label>
              <input type="tel" id="contact_phone" name="contact_phone" value="<?= e(old('contact_phone', setting('contact_phone'))) ?>" required>
              <?= field_error($errors, 'contact_phone') ?>
            </div>
            <div class="field field-full">
              <label for="contact_address">Alamat kantor <span class="required">*</span></label>
              <input type="text" id="contact_address" name="contact_address" maxlength="255" value="<?= e(old('contact_address', setting('contact_address'))) ?>" required>
              <?= field_error($errors, 'contact_address') ?>
            </div>
            <div class="field">
              <label for="service_hours">Jam layanan</label>
              <input type="text" id="service_hours" name="service_hours" maxlength="120" value="<?= e(old('service_hours', setting('service_hours'))) ?>">
              <?= field_error($errors, 'service_hours') ?>
            </div>
            <div class="field">
              <label for="announcement">Pengumuman beranda</label>
              <input type="text" id="announcement" name="announcement" maxlength="255" value="<?= e(old('announcement', setting('announcement'))) ?>">
              <?= field_error($errors, 'announcement') ?>
              <span class="help">Tampil sebagai pita informasi di beranda publik.</span>
            </div>
            <div class="field field-full">
              <label for="about_text">Tentang platform</label>
              <textarea id="about_text" name="about_text" rows="4" maxlength="1000"><?= e(old('about_text', setting('about_text'))) ?></textarea>
              <?= field_error($errors, 'about_text') ?>
              <span class="help">Ringkasan singkat yang dapat dipakai pada bagian tentang dan meta description.</span>
            </div>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-head"><div><h2>Rekening donasi dana</h2><p>Nomor rekening demo harus diganti sebelum situs dipakai publik.</p></div></div>
        <div class="card-body">
          <div class="form-grid">
            <div class="field">
              <label for="bank_name">Nama bank</label>
              <input type="text" id="bank_name" name="bank_name" maxlength="80" value="<?= e(old('bank_name', setting('bank_name'))) ?>">
              <?= field_error($errors, 'bank_name') ?>
            </div>
            <div class="field">
              <label for="bank_account">Nomor rekening</label>
              <input type="text" id="bank_account" name="bank_account" maxlength="40" value="<?= e(old('bank_account', setting('bank_account'))) ?>" inputmode="numeric">
              <?= field_error($errors, 'bank_account') ?>
            </div>
            <div class="field">
              <label for="bank_holder">Nama pemilik rekening</label>
              <input type="text" id="bank_holder" name="bank_holder" maxlength="120" value="<?= e(old('bank_holder', setting('bank_holder'))) ?>">
              <?= field_error($errors, 'bank_holder') ?>
            </div>
            <div class="field">
              <label for="bank_note">Catatan transfer</label>
              <input type="text" id="bank_note" name="bank_note" maxlength="255" value="<?= e(old('bank_note', setting('bank_note'))) ?>">
              <?= field_error($errors, 'bank_note') ?>
            </div>
          </div>
          <div class="notice notice-warning" style="margin-top:16px"><?= icon('alert') ?><span>Rekening saat ini adalah data demo. Ganti dengan rekening resmi food bank dan pastikan setiap donasi dana diverifikasi food bank sebelum diakui sebagai saldo.</span></div>
        </div>
        <div class="card-foot">
          <div class="form-actions" style="margin-top:0">
            <a class="btn btn-secondary" href="<?= url('index.php') ?>" target="_blank" rel="noopener">Lihat beranda</a>
            <button class="btn" type="submit">Simpan Informasi</button>
          </div>
        </div>
      </div>
    </form>
  </div>

  <aside>
    <div class="card">
      <div class="card-head"><h2>Pratinjau kontak</h2></div>
      <div class="card-body">
        <div class="kv-list">
          <div class="kv-row"><span>Email</span><strong><?= e(setting('contact_email')) ?></strong></div>
          <div class="kv-row"><span>Telepon</span><strong><?= e(setting('contact_phone')) ?></strong></div>
          <div class="kv-row"><span>Jam layanan</span><strong><?= e(setting('service_hours') ?: '—') ?></strong></div>
          <div class="kv-row"><span>Bank</span><strong><?= e(setting('bank_name') ?: '—') ?></strong></div>
          <div class="kv-row"><span>Rekening</span><strong><?= e(setting('bank_account') ?: '—') ?></strong></div>
          <div class="kv-row"><span>Pemilik</span><strong><?= e(setting('bank_holder') ?: '—') ?></strong></div>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><h2>Catatan pengelolaan</h2></div>
      <div class="card-body">
        <ul class="list-clean">
          <li><?= icon('check') ?><span>Perubahan berlaku langsung setelah disimpan.</span></li>
          <li><?= icon('check') ?><span>Kontak tampil di footer dan halaman informasi lembaga.</span></li>
          <li><?= icon('check') ?><span>Donasi dana tetap harus diverifikasi food bank lewat bukti transfer.</span></li>
          <li><?= icon('check') ?><span>Jangan mencantumkan data pribadi penerima bantuan di pengumuman.</span></li>
        </ul>
      </div>
    </div>
  </aside>
</div>
<?php
clear_old();
app_foot();
