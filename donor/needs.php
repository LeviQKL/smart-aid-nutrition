<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('donor');

$user = auth_user();
$priority = input('priority');
$validPriorities = ['urgent', 'high', 'medium', 'low'];
if (!in_array($priority, $validPriorities, true)) {
    $priority = '';
}

$needs = open_food_needs(50);
if ($priority !== '') {
    $needs = array_values(array_filter($needs, static fn(array $need): bool => $need['priority'] === $priority));
}

$stockRows = db()->query("SELECT f.name, f.unit, f.category, COALESCE(SUM(s.qty), 0) AS qty
    FROM food_items f
    LEFT JOIN food_stock s ON s.food_item_id = f.id
        AND s.status = 'available' AND s.qty > 0 AND (s.expiry_date IS NULL OR s.expiry_date >= CURDATE())
    WHERE f.is_active = 1
    GROUP BY f.id, f.name, f.unit, f.category
    ORDER BY f.name")->fetchAll();

app_head('Kebutuhan & Stok', 'Kebutuhan pangan anonim dan ketersediaan stok food bank', 'needs.php', '<a class="btn btn-sm" href="' . url('donor/donate-food.php') . '">' . icon('plus') . 'Donasi Makanan</a>');
?>
<div class="notice" style="margin-bottom:18px"><?= icon('shield') ?><span>Nama, NIK, dan alamat penerima tidak ditampilkan. Data yang Anda lihat hanya wilayah, jumlah keluarga, prioritas, dan kebutuhan pangan.</span></div>

<div class="two-col">
  <div>
    <div class="section-title-row">
      <h2>Kebutuhan terbuka</h2>
      <form method="get" action="<?= url('donor/needs.php') ?>" class="page-actions">
        <label class="sr-only" for="priority">Filter prioritas</label>
        <select id="priority" name="priority" style="min-height:40px;width:auto">
          <option value="">Semua prioritas</option>
          <?php foreach ($validPriorities as $item): ?>
            <option value="<?= e($item) ?>" <?= $priority === $item ? 'selected' : '' ?>><?= e(status_label($item)) ?></option>
          <?php endforeach; ?>
        </select>
        <button class="btn btn-secondary btn-sm" type="submit">Terapkan</button>
      </form>
    </div>

    <?php if ($needs === []): ?>
      <div class="card"><?php empty_state('Tidak ada kebutuhan pada filter ini', 'Coba pilih prioritas lain. Kebutuhan baru muncul setelah puskesmas mengirimkannya ke food bank.', '<a class="btn btn-secondary" href="' . url('donor/needs.php') . '">Reset filter</a>'); ?></div>
    <?php else: ?>
      <div class="grid" style="gap:16px">
        <?php foreach ($needs as $need): ?>
          <?php
            $items = need_items((int) $need['id']);
            $coverage = need_stock_coverage((int) $need['id']);
            $needUrl = url('donor/donate-food.php?need_id=' . (int) $need['id']);
          ?>
          <article class="card">
            <div class="card-head">
              <div>
                <h2>Kebutuhan pangan · <?= e($need['kelurahan']) ?></h2>
                <p><?= e($need['kecamatan']) ?> · <?= (int) $need['family_size'] ?> anggota keluarga · dikirim <?= tanggal($need['created_at']) ?></p>
              </div>
              <?= badge((string) $need['priority']) ?>
            </div>
            <div class="card-body">
              <div class="grid grid-2" style="gap:20px">
                <div>
                  <p class="field-label" style="margin-bottom:8px">Daftar kebutuhan</p>
                  <ul class="need-items">
                    <?php foreach ($items as $item): ?>
                      <li><strong><?= e($item['name']) ?></strong><span><?= e(qty_label($item['qty'], $item['unit'])) ?></span></li>
                    <?php endforeach; ?>
                  </ul>
                </div>
                <div>
                  <div class="need-progress">
                    <div class="need-progress-label"><span>Kecukupan stok saat ini</span><span><?= (int) $coverage ?>%</span></div>
                    <div class="progress<?= $coverage >= 100 ? ' is-success' : ($coverage < 50 ? ' is-warning' : '') ?>"><span style="width:<?= max(3, (int) $coverage) ?>%"></span></div>
                  </div>
                  <p class="help" style="margin-top:8px">Angka kecukupan dihitung dari batch stok layak. Food bank tetap memverifikasi setiap donasi sebelum masuk stok.</p>
                  <div class="page-actions" style="margin-top:10px">
                    <a class="btn btn-sm" href="<?= $needUrl ?>">Donasi makanan</a>
                    <a class="btn btn-secondary btn-sm" href="<?= url('donor/donate-fund.php?need_id=' . (int) $need['id']) ?>">Donasi dana</a>
                  </div>
                </div>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <aside>
    <div class="card">
      <div class="card-head"><h2>Ketersediaan stok</h2></div>
      <div class="card-body">
        <p class="help" style="margin-bottom:12px">Stok layak yang saat ini tercatat di food bank.</p>
        <div class="kv-list">
          <?php foreach ($stockRows as $row): ?>
            <div class="kv-row">
              <span><?= e($row['name']) ?></span>
              <strong><?= (float) $row['qty'] > 0 ? e(qty_label($row['qty'], $row['unit'])) : '<span class="muted">Belum tersedia</span>' ?></strong>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="card-foot">
        <p class="help" style="margin:0">Stok dapat berubah setelah verifikasi donasi dan penyaluran.</p>
      </div>
    </div>
  </aside>
</div>
<?php
app_foot();
