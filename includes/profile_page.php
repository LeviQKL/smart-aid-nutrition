<?php
declare(strict_types=1);

function render_profile_page(string $activeFile = 'profile.php'): void
{
    $user = auth_user();
    if (!$user) {
        redirect('login.php');
    }

    $errors = [];

    if (is_post()) {
        verify_csrf();
        $action = input('action', 'profile');

        if ($action === 'password') {
            $current = (string) ($_POST['current_password'] ?? '');
            $new = (string) ($_POST['new_password'] ?? '');
            $confirm = (string) ($_POST['new_password_confirm'] ?? '');

            if (!password_verify($current, $user['password_hash'])) {
                $errors['current_password'] = 'Kata sandi saat ini tidak cocok.';
            }
            if (strlen($new) < 8) {
                $errors['new_password'] = 'Kata sandi baru minimal 8 karakter.';
            }
            if ($new !== $confirm) {
                $errors['new_password_confirm'] = 'Konfirmasi kata sandi baru belum sama.';
            }
            if ($errors === []) {
                db()->prepare('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ?')
                    ->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);
                log_activity('profile.password', 'user', (int) $user['id'], 'Kata sandi diperbarui');
                flash('success', 'Kata sandi berhasil diperbarui.');
                redirect($user['role'] . '/' . $activeFile);
            }
        } else {
            $name = input('name');
            $phone = preg_replace('/[^0-9+]/', '', input('phone')) ?? '';
            $address = input('address');

            if (mb_strlen($name) < 3) {
                $errors['name'] = 'Nama minimal 3 karakter.';
            }
            if ($address === '') {
                $errors['address'] = 'Alamat wajib diisi.';
            }
            if ($errors === []) {
                $pdo = db();
                $pdo->beginTransaction();
                try {
                    $pdo->prepare('UPDATE users SET name = ?, phone = ?, address = ?, updated_at = NOW() WHERE id = ?')
                        ->execute([$name, $phone, $address, $user['id']]);
                    if ($user['role'] === 'beneficiary') {
                        $pdo->prepare('UPDATE beneficiaries SET name = ?, phone = ?, address = ?, updated_at = NOW() WHERE user_id = ?')
                            ->execute([$name, $phone, $address, $user['id']]);
                    }
                    $pdo->commit();
                    log_activity('profile.update', 'user', (int) $user['id'], 'Profil diperbarui');
                    flash('success', 'Profil berhasil diperbarui.');
                    redirect($user['role'] . '/' . $activeFile);
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    $errors['form'] = 'Profil gagal diperbarui. Coba lagi.';
                }
            }
        }
    }

    $fresh = auth_user(true);
    app_head('Profil', 'Kelola data akun dan keamanan', $activeFile);

    if (isset($errors['form'])) {
        echo '<div class="notice notice-danger" style="margin-bottom:18px">' . icon('alert') . '<span>' . e($errors['form']) . '</span></div>';
    }
    ?>
    <div class="two-col">
      <div>
        <div class="card">
          <div class="card-head">
            <div><h2>Data akun</h2><p>Email tidak dapat diubah sendiri; hubungi admin bila perlu.</p></div>
            <span class="badge badge-info"><?= e(role_label((string) $fresh['role'])) ?></span>
          </div>
          <div class="card-body">
            <form method="post" action="<?= url($fresh['role'] . '/' . $activeFile) ?>" novalidate>
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="profile">
              <div class="form-grid">
                <div class="field">
                  <label for="name">Nama <span class="required">*</span></label>
                  <input type="text" id="name" name="name" value="<?= e($fresh['name']) ?>" required>
                  <?= field_error($errors, 'name') ?>
                </div>
                <div class="field">
                  <label for="email">Email</label>
                  <input type="email" id="email" value="<?= e($fresh['email']) ?>" disabled>
                  <span class="help">Digunakan untuk masuk.</span>
                </div>
                <div class="field">
                  <label for="phone">Nomor HP</label>
                  <input type="tel" id="phone" name="phone" value="<?= e($fresh['phone']) ?>" inputmode="tel">
                </div>
                <div class="field">
                  <label for="role">Peran</label>
                  <input type="text" id="role" value="<?= e(role_label((string) $fresh['role'])) ?>" disabled>
                </div>
                <div class="field field-full">
                  <label for="address">Alamat <span class="required">*</span></label>
                  <input type="text" id="address" name="address" value="<?= e($fresh['address']) ?>" required>
                  <?= field_error($errors, 'address') ?>
                </div>
                <?php if (!empty($fresh['institution_name'])): ?>
                  <div class="field field-full">
                    <label>Lembaga</label>
                    <input type="text" value="<?= e($fresh['institution_name']) ?>" disabled>
                    <span class="help">Perubahan data lembaga ditangani admin.</span>
                  </div>
                <?php endif; ?>
              </div>
              <div class="form-actions">
                <button class="btn" type="submit">Simpan Perubahan</button>
              </div>
            </form>
          </div>
        </div>
      </div>

      <div>
        <div class="card">
          <div class="card-head"><h2>Keamanan</h2></div>
          <div class="card-body">
            <form method="post" action="<?= url($fresh['role'] . '/' . $activeFile) ?>" novalidate>
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="password">
              <div class="field" style="margin-bottom:14px">
                <label for="current_password">Kata sandi saat ini</label>
                <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                <?= field_error($errors, 'current_password') ?>
              </div>
              <div class="field" style="margin-bottom:14px">
                <label for="new_password">Kata sandi baru</label>
                <input type="password" id="new_password" name="new_password" autocomplete="new-password" minlength="8" required>
                <span class="help">Minimal 8 karakter.</span>
                <?= field_error($errors, 'new_password') ?>
              </div>
              <div class="field" style="margin-bottom:18px">
                <label for="new_password_confirm">Ulangi kata sandi baru</label>
                <input type="password" id="new_password_confirm" name="new_password_confirm" autocomplete="new-password" minlength="8" required>
                <?= field_error($errors, 'new_password_confirm') ?>
              </div>
              <button class="btn btn-secondary btn-block" type="submit">Perbarui Kata Sandi</button>
            </form>
          </div>
        </div>
        <div class="card">
          <div class="card-head"><h2>Sesi</h2></div>
          <div class="card-body">
            <p class="small muted">Keluar dari perangkat ini bila Anda memakai komputer bersama.</p>
            <a class="btn btn-ghost" href="<?= url('logout.php') ?>"><?= icon('logout') ?>Keluar dari akun</a>
          </div>
        </div>
      </div>
    </div>
    <?php
    app_foot();
}
