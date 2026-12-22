<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('foodbank');

expire_stale_stock();

$status = input('status', 'available');
$category = input('category');
$q = input('q');
$validStatuses = ['available', 'expired', 'depleted', 'all'];
$validCategories = ['karbohidrat', 'protein', 'sayur', 'buah', 'susu', 'mpasi', 'lainnya'];
if (!in_array($status, $validStatuses, true)) {
    $status = 'available';
}
if (!in_array($category, $validCategories, true)) {
    $category = '';
}

$where = [];
$params = [];
if ($status !== 'all') {
    $where[] = 's.status = ?';
    $params[] = $status;
}
if ($category !== '') {
    $where[] = 'f.category = ?';
    $params[] = $category;
}
if ($q !== '') {
    $where[] = 'f.name LIKE ?';
    $params[] = '%' . $q . '%';
}
$whereSql = $where === [] ? '1 = 1' : implode(' AND ', $where);

$stmt = db()->prepare("SELECT s.*, f.name, f.category,
        d.id AS donation_ref, fu.description AS usage_description,
        du.name AS donor_name
    FROM food_stock s
    JOIN food_items f ON f.id = s.food_item_id
    LEFT JOIN donations d ON d.id = s.donation_id
    LEFT JOIN users du ON du.id = d.donor_id
    LEFT JOIN fund_usages fu ON fu.id = s.fund_usage_id
    WHERE " . $whereSql . "
    ORDER BY FIELD(s.status, 'available', 'expired', 'depleted'),
        s.expiry_date IS NULL, s.expiry_date ASC, f.name");
$stmt->execute($params);
$batches = $stmt->fetchAll();

$summary = db()->query("SELECT
        SUM(status = 'available' AND qty > 0) AS available_batches,
        COUNT(DISTINCT CASE WHEN status = 'available' AND qty > 0 THEN food_item_id END) AS available_items,
        SUM(status = 'available' AND qty > 0 AND expiry_date IS NOT NULL AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)) AS expiring_soon,
        SUM(status = 'expired') AS expired_batches
    FROM food_stock")->fetch() ?: [];

$categoryStmt = db()->query("SELECT f.category, COUNT(DISTINCT f.id) AS item_count, COALESCE(SUM(s.qty), 0) AS total_qty
    FROM food_items f
    LEFT JOIN food_stock s ON s.food_item_id = f.id AND s.status = 'available' AND s.qty > 0
        AND (s.expiry_date IS NULL OR s.expiry_date >= CURDATE())
    WHERE f.is_active = 1
    GROUP BY f.category
    ORDER BY f.category");
$categories = $categoryStmt->fetchAll();

app_head('Stok Pangan', 'Batch stok layak, kedaluwarsa, dan asal perolehan', 'stock.php', '<a class="btn btn-sm btn-secondary" href="' . url('foodbank/matching.php') . '">' . icon('link') . 'Smart Matching</a>');
?>
<div class="stat-grid" style="margin-bottom:20px">
  <?php stat_tile('Batch tersedia', (string) ($summary['available_batches'] ?? 0), ($summary['available_items'] ?? 0) . ' jenis pangan', 'box'); ?>
  <?php stat_tile('Kedaluwarsa ≤ 7 hari', (string) ($summary['expiring_soon'] ?? 0), 'Prioritaskan penyaluran', 'clock'); ?>
  <?php stat_tile('Batch kedaluwarsa', (string) ($summary['expired_batches'] ?? 0), 'Tidak masuk pencocokan', 'alert'); ?>
</div>

<div class="notice" style="margin-bottom:18px"><?= icon('shield') ?><span>Batch kedaluwarsa otomatis dikeluarkan dari stok layak saat halaman ini dibuka. Smart matching hanya memakai batch berstatus tersedia yang belum lewat tanggal kedaluwarsa.</span></div>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-head">
        <div><h2>Daftar batch stok</h2><p>Urut tanggal kedaluwarsa terdekat.</p></div>
      </div>
      <div class="card-body">
        <form method="get" action="<?= url('foodbank/stock.php') ?>" class="filter-bar">
          <div class="field">
            <label for="q">Pencarian</label>
            <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama pangan">
          </div>
          <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status">
              <option value="available" <?= $status === 'available' ? 'selected' : '' ?>>Tersedia</option>
              <option value="expired" <?= $status === 'expired' ? 'selected' : '' ?>>Kedaluwarsa</option>
              <option value="depleted" <?= $status === 'depleted' ? 'selected' : '' ?>>Habis</option>
              <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Semua</option>
            </select>
          </div>
          <div class="field">
            <label for="category">Kategori</label>
            <select id="category" name="category">
              <option value="">Semua kategori</option>
              <?php foreach ($validCategories as $item): ?>
                <option value="<?= e($item) ?>" <?= $category === $item ? 'selected' : '' ?>><?= ucfirst($item === 'mpasi' ? 'MPASI' : $item) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <button class="btn btn-secondary" type="submit"><?= icon('search') ?>Filter</button>
          <?php if ($q !== '' || $status !== 'available' || $category !== ''): ?><a class="btn btn-ghost" href="<?= url('foodbank/stock.php') ?>">Reset</a><?php endif; ?>
        </form>

        <?php if ($batches === []): ?>
          <?php empty_state('Tidak ada batch pada filter ini', 'Stok bertambah setelah donasi makanan diverifikasi atau pengadaan dana dicatat.', '<a class="btn" href="' . url('foodbank/food-verification.php') . '">Verifikasi donasi</a>'); ?>
        <?php else: ?>
          <div class="table-wrap">
            <table class="table">
              <thead><tr><th>Pangan</th><th>Jumlah</th><th>Kedaluwarsa</th><th>Sumber</th><th>Status</th><th>Masuk</th></tr></thead>
              <tbody>
                <?php foreach ($batches as $batch): ?>
                  <?php
                    $daysLeft = null;
                    if ($batch['expiry_date'] && $batch['status'] === 'available') {
                        $daysLeft = (int) (new DateTimeImmutable($batch['expiry_date']))->diff(new DateTimeImmutable('today'))->format('%r%a');
                    }
                  ?>
                  <tr>
                    <td><span class="cell-main"><?= e($batch['name']) ?></span><span class="cell-sub"><?= e(ucfirst($batch['category'])) ?></span></td>
                    <td><?= e(qty_label($batch['qty'], $batch['unit'])) ?></td>
                    <td>
                      <?php if ($batch['expiry_date']): ?>
                        <span class="cell-main"><?= tanggal($batch['expiry_date']) ?></span>
                        <?php if ($daysLeft !== null && $daysLeft <= 7): ?><span class="cell-sub"><?= $daysLeft < 0 ? 'Sudah lewat' : ($daysLeft === 0 ? 'Hari ini' : $daysLeft . ' hari lagi') ?></span><?php endif; ?>
                      <?php else: ?>
                        <span class="muted">Tanpa tanggal</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php if ($batch['source'] === 'fund_procurement'): ?>
                        <span class="cell-main">Pengadaan dana</span><span class="cell-sub"><?= e($batch['usage_description'] ?: '—') ?></span>
                      <?php else: ?>
                        <span class="cell-main">Donasi makanan</span><span class="cell-sub"><?= e($batch['donor_name'] ?: 'Donatur') ?></span>
                      <?php endif; ?>
                    </td>
                    <td><?= badge((string) $batch['status']) ?></td>
                    <td><?= tanggal($batch['created_at']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <aside>
    <div class="card">
      <div class="card-head"><h2>Ringkasan per kategori</h2></div>
      <div class="card-body">
        <div class="kv-list">
          <?php foreach ($categories as $row): ?>
            <div class="kv-row">
              <span><?= e(ucfirst($row['category'] === 'mpasi' ? 'MPASI' : $row['category'])) ?><span class="cell-sub"><?= (int) $row['item_count'] ?> jenis</span></span>
              <strong><?= e(number_id($row['total_qty'])) ?> unit</strong>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="card-foot">
        <p class="help" style="margin:0">Angka unit menjumlahkan satuan berbeda per kategori; gunakan rincian batch untuk kebutuhan pencocokan.</p>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><h2>Alur stok</h2></div>
      <div class="card-body">
        <ul class="list-clean">
          <li><?= icon('check') ?><span>Donasi makanan yang diverifikasi masuk sebagai batch baru.</span></li>
          <li><?= icon('check') ?><span>Pengadaan dari dana donasi juga dicatat sebagai batch.</span></li>
          <li><?= icon('check') ?><span>Smart matching memakai batch paling cepat kedaluwarsa.</span></li>
          <li><?= icon('check') ?><span>Pembatalan penyaluran mengembalikan stok ke batch asal.</span></li>
        </ul>
      </div>
    </div>
  </aside>
</div>
<?php
app_foot();
