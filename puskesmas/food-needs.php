<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('puskesmas');

$user = auth_user();
$institutionId = (int) ($user['institution_id'] ?? 0);
$validPriorities = ['low', 'medium', 'high', 'urgent'];
$validStatuses = ['sent', 'matched', 'partially_matched', 'distributed', 'cancelled'];
$status = input('status');
$priority = input('priority');
if (!in_array($status, $validStatuses, true)) {
    $status = '';
}
if (!in_array($priority, $validPriorities, true)) {
    $priority = '';
}

if (is_post()) {
    verify_csrf();
    $needId = input_int('need_id');
    $newPriority = input('new_priority');
    $note = input('nutrition_note');
    $stmt = db()->prepare("SELECT n.id, n.aid_request_id, n.status FROM food_needs n
        WHERE n.id = ? AND n.puskesmas_id = ? LIMIT 1");
    $stmt->execute([$needId, $institutionId]);
    $need = $stmt->fetch();

    if (!$need) {
        flash('error', 'Kebutuhan pangan tidak ditemukan pada puskesmas ini.');
    } elseif ($need['status'] !== 'sent') {
        flash('warning', 'Prioritas hanya dapat diubah selama kebutuhan belum dicocokkan food bank.');
    } elseif (!in_array($newPriority, $validPriorities, true)) {
        flash('error', 'Pilih prioritas yang valid.');
    } elseif (mb_strlen($note) > 255) {
        flash('error', 'Catatan gizi maksimal 255 karakter.');
    } else {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE food_needs SET priority = ?, nutrition_note = ?, updated_at = NOW() WHERE id = ?')
                ->execute([$newPriority, $note, $needId]);
            $pdo->prepare('UPDATE aid_requests SET priority = ?, updated_at = NOW() WHERE id = ?')
                ->execute([$newPriority, $need['aid_request_id']]);
            $pdo->commit();
            log_activity('need.priority', 'food_need', $needId, 'Puskesmas memperbarui prioritas kebutuhan pangan');
            flash('success', 'Prioritas kebutuhan pangan diperbarui.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Prioritas gagal diperbarui. Coba lagi.');
        }
    }
    redirect('puskesmas/food-needs.php' . ($status !== '' ? '?status=' . urlencode($status) : ''));
}

$summaryStmt = db()->prepare("SELECT
        COUNT(*) AS total,
        SUM(status = 'sent') AS open_count,
        SUM(priority = 'urgent' AND status IN ('sent','partially_matched')) AS urgent_count,
        SUM(status = 'matched') AS matched_count,
        SUM(status = 'distributed') AS distributed_count
    FROM food_needs WHERE puskesmas_id = ?");
$summaryStmt->execute([$institutionId]);
$summary = $summaryStmt->fetch() ?: [];

$where = ['n.puskesmas_id = ?'];
$params = [$institutionId];
if ($status !== '') {
    $where[] = 'n.status = ?';
    $params[] = $status;
}
if ($priority !== '') {
    $where[] = 'n.priority = ?';
    $params[] = $priority;
}

$stmt = db()->prepare("SELECT n.*, r.family_size, r.status AS request_status, r.created_at AS request_date,
        b.kelurahan, b.kecamatan,
        (SELECT COUNT(*) FROM food_need_items i WHERE i.food_need_id = n.id) AS item_count,
        (SELECT d.status FROM distributions d WHERE d.food_need_id = n.id ORDER BY d.id DESC LIMIT 1) AS distribution_status,
        (SELECT d.scheduled_date FROM distributions d WHERE d.food_need_id = n.id ORDER BY d.id DESC LIMIT 1) AS scheduled_date,
        (SELECT d.id FROM distributions d WHERE d.food_need_id = n.id ORDER BY d.id DESC LIMIT 1) AS distribution_id
    FROM food_needs n
    JOIN aid_requests r ON r.id = n.aid_request_id
    JOIN beneficiaries b ON b.id = r.beneficiary_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY FIELD(n.status, 'sent', 'partially_matched', 'matched', 'distributed', 'cancelled'),
        FIELD(n.priority, 'urgent', 'high', 'medium', 'low'), n.created_at DESC");
$stmt->execute($params);
$needs = $stmt->fetchAll();

app_head('Kebutuhan Pangan', 'Kebutuhan yang diteruskan ke food bank beserta prioritasnya', 'food-needs.php', '<a class="btn btn-sm btn-secondary" href="' . url('puskesmas/verification.php') . '">' . icon('shield') . 'Antrean Verifikasi</a>');
?>
<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Total kebutuhan', (string) ($summary['total'] ?? 0), 'Seluruh periode', 'bowl'); ?>
  <?php stat_tile('Menunggu dicocokkan', (string) ($summary['open_count'] ?? 0), 'Sudah diteruskan ke food bank', 'clock'); ?>
  <?php stat_tile('Prioritas mendesak', (string) ($summary['urgent_count'] ?? 0), 'Belum tercocokkan', 'alert'); ?>
  <?php stat_tile('Tersalurkan', (string) ($summary['distributed_count'] ?? 0), ($summary['matched_count'] ?? 0) . ' tercocokkan', 'truck'); ?>
</div>

<div class="notice" style="margin-bottom:18px"><?= icon('shield') ?><span>Prioritas dan catatan gizi dapat diubah selama status masih <strong>Diteruskan</strong>. Setelah food bank menyetujui pencocokan stok, rincian dan jadwal tidak dapat diubah dari puskesmas.</span></div>

<div class="card">
  <div class="card-head">
    <div><h2>Daftar kebutuhan pangan</h2><p>Diurutkan dari status yang masih terbuka dan prioritas tertinggi.</p></div>
    <form method="get" action="<?= url('puskesmas/food-needs.php') ?>" class="filter-bar" style="margin:0">
      <div class="field">
        <label for="status">Status</label>
        <select id="status" name="status">
          <option value="">Semua status</option>
          <?php foreach ($validStatuses as $item): ?>
            <option value="<?= e($item) ?>" <?= $status === $item ? 'selected' : '' ?>><?= e(status_label($item)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="priority">Prioritas</label>
        <select id="priority" name="priority">
          <option value="">Semua prioritas</option>
          <?php foreach ($validPriorities as $item): ?>
            <option value="<?= e($item) ?>" <?= $priority === $item ? 'selected' : '' ?>><?= e(status_label($item)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button class="btn btn-secondary" type="submit"><?= icon('search') ?>Filter</button>
      <?php if ($status !== '' || $priority !== ''): ?><a class="btn btn-ghost" href="<?= url('puskesmas/food-needs.php') ?>">Reset</a><?php endif; ?>
    </form>
  </div>
  <div class="card-body">
    <?php if ($needs === []): ?>
      <?php empty_state('Belum ada kebutuhan pangan', 'Kebutuhan dibuat saat Anda memverifikasi pengajuan penerima. Selesaikan antrean verifikasi untuk meneruskan kebutuhan ke food bank.', '<a class="btn" href="' . url('puskesmas/verification.php') . '">Buka verifikasi</a>'); ?>
    <?php else: ?>
      <div class="grid" style="gap:16px">
        <?php foreach ($needs as $need): ?>
          <?php
            $items = need_items((int) $need['id']);
            $coverage = need_stock_coverage((int) $need['id']);
            $toggleId = 'priority-form-' . (int) $need['id'];
            $canEdit = $need['status'] === 'sent';
          ?>
          <article class="card" style="box-shadow:none">
            <div class="card-head">
              <div>
                <h2>Kebutuhan <?= e($need['kelurahan']) ?></h2>
                <p><?= e($need['kecamatan']) ?> · <?= (int) $need['family_size'] ?> anggota keluarga · diteruskan <?= tanggal($need['sent_at'] ?: $need['created_at']) ?></p>
              </div>
              <div class="page-actions">
                <?= badge((string) $need['priority']) ?>
                <?= badge((string) $need['status']) ?>
              </div>
            </div>
            <div class="card-body">
              <div class="grid grid-2" style="gap:24px">
                <div>
                  <p class="field-label" style="margin-bottom:8px">Rincian kebutuhan · <?= (int) $need['item_count'] ?> jenis</p>
                  <div class="table-wrap">
                    <table class="table">
                      <thead><tr><th>Jenis pangan</th><th>Jumlah</th></tr></thead>
                      <tbody>
                        <?php foreach ($items as $item): ?>
                          <tr><td class="cell-main"><?= e($item['name']) ?></td><td><?= e(qty_label($item['qty'], $item['unit'])) ?></td></tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                </div>
                <div>
                  <div class="need-progress">
                    <div class="need-progress-label"><span>Kecukupan stok food bank</span><span><?= (int) $coverage ?>%</span></div>
                    <div class="progress<?= $coverage >= 100 ? ' is-success' : ($coverage < 50 ? ' is-warning' : '') ?>"><span style="width:<?= max(3, (int) $coverage) ?>%"></span></div>
                  </div>
                  <div class="kv-list" style="margin-top:14px">
                    <div class="kv-row"><span>Status pengajuan</span><strong><?= e(status_label((string) $need['request_status'])) ?></strong></div>
                    <div class="kv-row"><span>Status distribusi</span><strong><?= $need['distribution_status'] ? e(status_label((string) $need['distribution_status'])) : 'Belum dijadwalkan' ?></strong></div>
                    <div class="kv-row"><span>Jadwal penyaluran</span><strong><?= $need['scheduled_date'] ? tanggal($need['scheduled_date']) : '—' ?></strong></div>
                  </div>
                  <?php if ($need['nutrition_note']): ?>
                    <p class="help" style="margin:12px 0 0">Catatan gizi: <?= e($need['nutrition_note']) ?></p>
                  <?php endif; ?>
                  <div class="page-actions" style="margin-top:14px">
                    <?php if ($canEdit): ?>
                      <button class="btn btn-secondary btn-sm" type="button" data-toggle-reveal="<?= e($toggleId) ?>" aria-expanded="false" aria-controls="<?= e($toggleId) ?>"><?= icon('edit') ?>Ubah prioritas</button>
                    <?php endif; ?>
                    <?php if ($need['distribution_id']): ?>
                      <a class="btn btn-secondary btn-sm" href="<?= url('puskesmas/distribution-monitor.php?status=' . urlencode((string) $need['distribution_status'])) ?>"><?= icon('truck') ?>Pemantauan</a>
                    <?php endif; ?>
                  </div>
                </div>
              </div>

              <?php if ($canEdit): ?>
                <div id="<?= e($toggleId) ?>" hidden style="margin-top:18px;padding-top:18px;border-top:1px solid var(--line)">
                  <form method="post" action="<?= url('puskesmas/food-needs.php' . ($status !== '' ? '?status=' . urlencode($status) : '')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="need_id" value="<?= (int) $need['id'] ?>">
                    <div class="form-grid">
                      <div class="field">
                        <label for="new_priority_<?= (int) $need['id'] ?>">Prioritas bantuan</label>
                        <select id="new_priority_<?= (int) $need['id'] ?>" name="new_priority" required>
                          <?php foreach ($validPriorities as $item): ?>
                            <option value="<?= e($item) ?>" <?= $need['priority'] === $item ? 'selected' : '' ?>><?= e(status_label($item)) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                      <div class="field">
                        <label for="nutrition_note_<?= (int) $need['id'] ?>">Catatan gizi</label>
                        <input type="text" id="nutrition_note_<?= (int) $need['id'] ?>" name="nutrition_note" maxlength="255" value="<?= e($need['nutrition_note']) ?>">
                      </div>
                    </div>
                    <div class="form-actions" style="justify-content:flex-start">
                      <button class="btn btn-sm" type="submit">Simpan prioritas</button>
                    </div>
                  </form>
                </div>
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
