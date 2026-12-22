<?php
declare(strict_types=1);

require __DIR__ . '/includes/init.php';

$stats = landing_stats();
$needs = open_food_needs(3);
$announcement = setting('announcement');
$dataDate = date('Y-m-d');

$institutionCounts = ['puskesmas' => 0, 'foodbank' => 0];
foreach (db()->query("SELECT type, COUNT(*) AS total FROM institutions WHERE status = 'active' GROUP BY type") as $row) {
    $institutionCounts[$row['type']] = (int) $row['total'];
}

$featured = $needs[0] ?? null;
$allocation = $featured ? propose_allocation((int) $featured['id']) : null;
$availability = food_stock_availability();
$donorTarget = auth_user() && auth_user()['role'] === 'donor'
    ? url('donor/donate-food.php')
    : url('register.php?role=donor');

page_head('', 'landing-body', 'Platform distribusi bantuan pangan berbasis kebutuhan untuk Jakarta Barat. Menghubungkan penerima bantuan, puskesmas, food bank, dan donatur dalam satu sistem.');
public_header();
?>
<main id="main">
  <section class="hero" aria-labelledby="hero-title">
    <div class="hero-media" aria-hidden="true">
      <video id="hero-video" class="hero-video" width="1280" height="720" autoplay muted loop playsinline preload="auto" poster="<?= asset('video/dampak-poster.jpg') ?>" tabindex="-1">
        <source src="<?= asset('video/dampak.mp4') ?>" type="video/mp4">
      </video>
    </div>
    <div class="container hero-inner">
      <div class="hero-copy">
        <h1 id="hero-title">Bersama Penuhi<br>Gizi Masyarakat</h1>
        <p class="hero-lede">Smart Aid Nutrition adalah platform kolaborasi antara puskesmas, donatur, dan food bank untuk menyalurkan bantuan pangan bergizi yang tepat sasaran, terukur, dan transparan.</p>
        <div class="hero-actions">
          <a class="btn btn-lg" href="#kebutuhan">Lihat kebutuhan pangan</a>
          <a class="btn btn-secondary btn-lg" href="<?= $donorTarget ?>">Mulai berdonasi</a>
        </div>
      </div>
      <div class="hero-foot">
        <ul class="hero-facts">
          <li><?= icon('pin') ?>Berbasis wilayah Jakarta Barat</li>
          <li><?= icon('users') ?>5 peran dalam satu sistem</li>
          <li><?= icon('shield-lock') ?>Identitas penerima terlindungi</li>
        </ul>
        <button class="media-toggle" type="button" data-video-toggle="hero-video" aria-pressed="false" hidden>
          <?= icon('pause', 'icon-pause') ?><?= icon('play', 'icon-play') ?><span data-video-label>Jeda latar</span>
        </button>
      </div>
    </div>
  </section>

  <section class="hero-after" aria-label="Ringkasan dampak">
    <div class="container">
      <?php if ($announcement !== ''): ?>
        <div class="notice notice-announce">
          <?= icon('megaphone') ?>
          <span><?= e($announcement) ?> <a href="<?= url('login.php') ?>">Masuk untuk melihat detail.</a></span>
        </div>
      <?php endif; ?>

      <div class="impact-strip">
        <div class="impact-item">
          <p class="impact-value"><?= number_id($stats['beneficiaries']) ?><small> penerima</small></p>
          <p class="impact-label">Penerima bantuan yang sudah diverifikasi puskesmas.</p>
        </div>
        <div class="impact-item">
          <p class="impact-value"><?= number_id($stats['distributed']) ?><small> bantuan</small></p>
          <p class="impact-label">Pengajuan yang sudah dikonfirmasi diterima penerima.</p>
        </div>
        <div class="impact-item">
          <p class="impact-value"><?= number_id($stats['donations']) ?><small> donasi</small></p>
          <p class="impact-label">Donasi makanan dan dana yang telah diverifikasi food bank.</p>
        </div>
      </div>
      <p class="impact-note">Angka diambil langsung dari database sistem per <?= tanggal($dataDate) ?>. Data disimpan sebagai contoh demo sampai diganti dengan data operasional.</p>
    </div>
  </section>

  <section class="section" id="tentang">
    <div class="container split">
      <div class="split-copy">
        <p class="eyebrow">Tentang platform</p>
        <h2>Bantuan diberikan karena kebutuhan, bukan karena siapa yang paling cepat meminta.</h2>
        <p>Distribusi pangan sering tidak merata karena data penerima terpisah-pisah dan donasi tidak selalu cocok dengan kebutuhan. Smart Aid Nutrition menyatukan data penerima, verifikasi puskesmas, stok food bank, dan donasi masyarakat dalam satu alur kerja.</p>
        <ul class="check-list">
          <li>
            <span class="check-icon"><?= icon('shield') ?></span>
            <div><strong>Kelayakan diverifikasi puskesmas</strong><span>Kondisi gizi, jumlah keluarga, dan penghasilan diperiksa sebelum bantuan ditentukan.</span></div>
          </li>
          <li>
            <span class="check-icon"><?= icon('bowl') ?></span>
            <div><strong>Kebutuhan pangan ditulis spesifik</strong><span>Jenis, jumlah, dan prioritas pangan ditentukan dari kondisi penerima, bukan paket seragam.</span></div>
          </li>
          <li>
            <span class="check-icon"><?= icon('eye') ?></span>
            <div><strong>Donatur melihat kebutuhan tanpa identitas</strong><span>Lokasi dan kebutuhan ditampilkan; nama, NIK, dan alamat penerima tetap privat.</span></div>
          </li>
        </ul>
      </div>
      <div class="chain-panel">
        <div class="flex-between">
          <div>
            <h2>Rantai data bantuan</h2>
            <p>Setiap langkah meninggalkan jejak yang dapat diperiksa.</p>
          </div>
          <span class="badge badge-info">Terintegrasi</span>
        </div>
        <ul class="timeline">
          <li class="is-done"><strong>Pengajuan tercatat</strong><span>Penerima mengajukan atau puskesmas mendata warga.</span></li>
          <li class="is-done"><strong>Verifikasi & kebutuhan</strong><span>Puskesmas menetapkan prioritas dan daftar pangan.</span></li>
          <li class="is-active"><strong>Stok & smart matching</strong><span>Food bank mencocokkan stok dengan kebutuhan dan kedaluwarsa.</span></li>
          <li><strong>Penyaluran & konfirmasi</strong><span>Jadwal, bukti, dan konfirmasi penerima tersimpan.</span></li>
        </ul>
        <div class="notice notice-success"><?= icon('check') ?><span>Riwayat donasi dan distribusi tersedia untuk laporan food bank dan admin.</span></div>
      </div>
    </div>
  </section>

  <section class="section section-tinted" id="cara-kerja">
    <div class="container">
      <div class="section-head section-head-split">
        <div>
          <p class="eyebrow">Cara kerja</p>
          <h2>Empat langkah dari pengajuan sampai bukti terima</h2>
        </div>
        <p>Alur ini mengikuti pembagian tanggung jawab lima peran. Tidak ada peran yang memverifikasi dirinya sendiri.</p>
      </div>
      <ol class="steps">
        <li class="step">
          <span class="step-num">1</span>
          <h3>Ajukan atau didata</h3>
          <p>Masyarakat mengajukan bantuan lewat website, atau puskesmas mendata warga yang tidak memiliki akses internet.</p>
          <span class="step-owner">Penerima · Puskesmas</span>
        </li>
        <li class="step">
          <span class="step-num">2</span>
          <h3>Verifikasi & tentukan kebutuhan</h3>
          <p>Puskesmas memeriksa kelayakan, kondisi gizi, dan menetapkan prioritas serta jenis pangan yang dibutuhkan.</p>
          <span class="step-owner">Puskesmas</span>
        </li>
        <li class="step">
          <span class="step-num">3</span>
          <h3>Donasi & smart matching</h3>
          <p>Donatur memberi makanan atau dana. Food bank memeriksa kelayakan, mencatat stok, lalu mencocokkan kebutuhan.</p>
          <span class="step-owner">Donatur · Food Bank</span>
        </li>
        <li class="step">
          <span class="step-num">4</span>
          <h3>Salurkan & buktikan</h3>
          <p>Food bank menjadwalkan penyaluran, penerima mengonfirmasi, dan bukti dapat dilihat donatur.</p>
          <span class="step-owner">Food Bank · Penerima</span>
        </li>
      </ol>
    </div>
  </section>

  <section class="section">
    <div class="container capability-layout">
      <div class="capability-aside">
        <div class="section-head">
          <p class="eyebrow">Kapabilitas</p>
          <h2>Yang membedakan bantuan berbasis kebutuhan</h2>
          <p>Fitur dirancang untuk pekerjaan puskesmas dan food bank sehari-hari, bukan sekadar halaman donasi.</p>
        </div>
        <img class="capability-photo" src="<?= asset('img/gizi-seimbang.jpg') ?>" width="735" height="494" loading="lazy" decoding="async" alt="Bahan pangan bergizi seperti ikan, telur, sayur, biji-bijian, dan keju disusun membentuk siluet kepala.">
      </div>
      <div class="capability-grid" id="kapabilitas">
        <div class="capability">
          <span class="cap-icon"><?= icon('users') ?></span>
          <h3>Data penerima terpusat</h3>
          <p>Profil keluarga, kondisi gizi, dan riwayat bantuan tersimpan di satu tempat dengan akses per peran.</p>
        </div>
        <div class="capability">
          <span class="cap-icon"><?= icon('shield') ?></span>
          <h3>Verifikasi berjenjang</h3>
          <p>Puskesmas memverifikasi penerima; food bank memverifikasi makanan. Admin hanya mengawasi sistem.</p>
        </div>
        <div class="capability">
          <span class="cap-icon"><?= icon('bowl') ?></span>
          <h3>Kebutuhan pangan spesifik</h3>
          <p>Beras, protein, susu, atau MPASI ditentukan sesuai kondisi gizi dan jumlah anggota keluarga.</p>
        </div>
        <div class="capability">
          <span class="cap-icon"><?= icon('packages') ?></span>
          <h3>Stok dan kedaluwarsa</h3>
          <p>Batch stok dicatat dengan tanggal kedaluwarsa. Smart Matching memakai batch yang paling cepat kedaluwarsa.</p>
        </div>
        <div class="capability">
          <span class="cap-icon"><?= icon('heart') ?></span>
          <h3>Donasi makanan & dana</h3>
          <p>Donasi makanan diprioritaskan. Dana digunakan untuk pengadaan pangan dan penggunaannya dicatat.</p>
        </div>
        <div class="capability">
          <span class="cap-icon"><?= icon('package-check') ?></span>
          <h3>Bukti penyaluran</h3>
          <p>Setiap distribusi memiliki jadwal, status, dan foto bukti yang dapat ditelusuri kembali ke donasi.</p>
        </div>
      </div>
    </div>
  </section>

  <section class="section section-dark">
    <div class="container spotlight">
      <div>
        <p class="eyebrow">Smart Matching</p>
        <h2>Stok yang tepat untuk kebutuhan yang tepat.</h2>
        <p>Smart Matching tidak menebak. Sistem membaca daftar kebutuhan yang sudah diverifikasi, menghitung stok yang masih layak, lalu mengurutkan batch berdasarkan tanggal kedaluwarsa terdekat dan prioritas penerima.</p>
        <ul class="check-list">
          <li>
            <span class="check-icon"><?= icon('check') ?></span>
            <div><strong>Prioritas penerima</strong><span>Mendesak dan berisiko gizi tinggi diproses lebih dulu.</span></div>
          </li>
          <li>
            <span class="check-icon"><?= icon('check') ?></span>
            <div><strong>First Expired, First Out</strong><span>Stok yang mendekati kedaluwarsa dipakai lebih dulu agar tidak terbuang.</span></div>
          </li>
          <li>
            <span class="check-icon"><?= icon('check') ?></span>
            <div><strong>Kecukupan stok diperiksa</strong><span>Jadwal distribusi dibuat setelah seluruh kebutuhan dapat dipenuhi.</span></div>
          </li>
        </ul>
        <p class="spotlight-action"><a class="btn" href="<?= url('register.php?role=donor') ?>">Bantu penuhi kebutuhan</a></p>
      </div>
      <div class="spotlight-card">
        <h3>Pratinjau pencocokan</h3>
        <?php if ($featured): ?>
          <p class="muted">Kebutuhan terbuka di <?= e($featured['kelurahan']) ?> · prioritas <?= e(status_label((string) $featured['priority'])) ?></p>
          <?php if ($allocation && $allocation['lines'] !== []): ?>
            <?php foreach (array_slice($allocation['lines'], 0, 4) as $line): ?>
              <div class="match-row">
                <div class="match-name"><strong><?= e($line['name']) ?></strong><span>Batch stok tersedia</span></div>
                <span class="match-qty"><?= e(qty_label($line['qty'], $line['unit'])) ?></span>
                <span class="match-exp"><?= $line['expiry_date'] ? 'exp. ' . tanggal($line['expiry_date']) : 'tanpa kedaluwarsa' ?></span>
              </div>
            <?php endforeach; ?>
            <div class="match-footer">
              <span><?= (int) $allocation['coverage'] ?>% kebutuhan tercakup stok</span>
              <?= $allocation['complete'] ? badge('matched', 'Siap dicocokkan') : badge('pending', 'Perlu stok tambahan') ?>
            </div>
          <?php else: ?>
            <div class="notice notice-warning"><?= icon('alert') ?><span>Belum ada stok layak untuk kebutuhan ini. Donasi makanan akan sangat membantu.</span></div>
            <div class="match-footer"><span>Kebutuhan tetap terbuka</span><?= badge('pending', 'Menunggu stok') ?></div>
          <?php endif; ?>
        <?php else: ?>
          <p class="muted">Belum ada kebutuhan terbuka. Pratinjau akan muncul otomatis saat puskesmas mengirim kebutuhan pangan.</p>
          <div class="match-row"><div class="match-name"><strong>1. Baca kebutuhan</strong><span>Jenis dan jumlah pangan</span></div><span class="match-qty">Prioritas</span><span class="match-exp">Gizi</span></div>
          <div class="match-row"><div class="match-name"><strong>2. Periksa stok</strong><span>Batch layak dan kedaluwarsa</span></div><span class="match-qty">FEFO</span><span class="match-exp">Stok</span></div>
          <div class="match-row"><div class="match-name"><strong>3. Setujui</strong><span>Buat jadwal penyaluran</span></div><span class="match-qty">Jadwal</span><span class="match-exp">Bukti</span></div>
          <div class="match-footer"><span>Logika siap dipakai</span><?= badge('info', 'Menunggu data') ?></div>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <section class="section section-tinted" id="kebutuhan">
    <div class="container">
      <div class="section-head section-head-split">
        <div>
          <p class="eyebrow">Kebutuhan terbuka</p>
          <h2>Bantuan yang sedang dibutuhkan</h2>
        </div>
        <p>Daftar ini sudah diverifikasi puskesmas dan diteruskan ke food bank. Identitas penerima disamarkan; donatur hanya melihat wilayah, jumlah keluarga, dan jenis pangan.</p>
      </div>
      <?php if ($needs === []): ?>
        <div class="empty-state empty-state-boxed">
          <span class="empty-icon"><?= icon('bowl') ?></span>
          <h3>Belum ada kebutuhan terbuka</h3>
          <p>Saat puskesmas meneruskan kebutuhan pangan baru, daftarnya akan muncul di sini. Anda tetap dapat mendaftar sebagai donatur untuk menerima informasi berikutnya.</p>
          <a class="btn" href="<?= url('register.php?role=donor') ?>">Daftar sebagai donatur</a>
        </div>
      <?php else: ?>
        <div class="need-grid">
          <?php foreach ($needs as $need): ?>
            <?php
              $items = need_items((int) $need['id']);
              $coverage = need_stock_coverage((int) $need['id'], $items, $availability);
            ?>
            <article class="need-card">
              <?= badge((string) $need['priority']) ?>
              <h3>Kebutuhan pangan keluarga</h3>
              <p class="need-loc"><?= icon('pin') ?><?= e($need['kelurahan']) ?>, <?= e($need['kecamatan']) ?> · <?= (int) $need['family_size'] ?> anggota</p>
              <ul class="need-items">
                <?php foreach (array_slice($items, 0, 4) as $item): ?>
                  <li><strong><?= e($item['name']) ?></strong><span><?= e(qty_label($item['qty'], $item['unit'])) ?></span></li>
                <?php endforeach; ?>
                <?php if (count($items) > 4): ?>
                  <li><span>+<?= count($items) - 4 ?> jenis lainnya</span><span></span></li>
                <?php endif; ?>
              </ul>
              <div class="need-progress">
                <div class="need-progress-label"><span>Kecukupan stok saat ini</span><span><?= (int) $coverage ?>%</span></div>
                <div class="progress<?= $coverage >= 100 ? ' is-success' : ($coverage < 50 ? ' is-warning' : '') ?>"><span style="width:<?= max(3, (int) $coverage) ?>%"></span></div>
              </div>
              <a class="btn btn-secondary btn-block" href="<?= $donorTarget ?>">Donasi untuk kebutuhan ini</a>
            </article>
          <?php endforeach; ?>
        </div>
        <p class="impact-note">Kecukupan stok dihitung dari batch pangan yang masih layak dan belum kedaluwarsa. Angka dapat berubah saat donasi diverifikasi atau bantuan disalurkan.</p>
      <?php endif; ?>
    </div>
  </section>

  <section class="section" id="dampak">
    <div class="container split split-top">
      <div class="split-copy">
        <p class="eyebrow">Dampak & transparansi</p>
        <h2>Donatur melihat hasilnya, bukan hanya menerima tanda terima.</h2>
        <p>Setiap donasi makanan yang masuk stok dapat ditelusuri sampai ke paket yang disalurkan. Donasi dana dicatat penggunaannya untuk pengadaan pangan. Food bank mengunggah bukti, penerima mengonfirmasi, dan admin dapat meninjau laporan keseluruhan.</p>
        <ul class="check-list">
          <li>
            <span class="check-icon"><?= icon('box') ?></span>
            <div><strong>Status donasi jelas</strong><span>Menunggu, terverifikasi, atau ditolak dengan alasan yang dapat dibaca donatur.</span></div>
          </li>
          <li>
            <span class="check-icon"><?= icon('chart') ?></span>
            <div><strong>Dashboard dampak</strong><span>Jumlah donasi, jenis pangan, dana terverifikasi, dan distribusi yang terkait.</span></div>
          </li>
          <li>
            <span class="check-icon"><?= icon('image') ?></span>
            <div><strong>Bukti penyaluran</strong><span>Foto dan status distribusi tersimpan, dapat dilihat donatur tanpa membuka data pribadi penerima.</span></div>
          </li>
        </ul>
      </div>
      <div class="impact-panel">
        <div class="impact-panel-head">
          <span>Dampak tercatat</span>
          <span>Per <?= tanggal($dataDate) ?></span>
        </div>
        <div class="impact-stats">
          <div class="impact-stat">
            <p class="stat-label"><?= icon('users') ?>Penerima terverifikasi</p>
            <p class="stat-value"><?= number_id($stats['beneficiaries']) ?></p>
            <p class="stat-hint">Profil yang sudah diperiksa puskesmas.</p>
          </div>
          <div class="impact-stat">
            <p class="stat-label"><?= icon('truck') ?>Bantuan diterima</p>
            <p class="stat-value"><?= number_id($stats['distributed']) ?></p>
            <p class="stat-hint">Dikonfirmasi oleh penerima.</p>
          </div>
          <div class="impact-stat">
            <p class="stat-label"><?= icon('heart') ?>Donasi terverifikasi</p>
            <p class="stat-value"><?= number_id($stats['donations']) ?></p>
            <p class="stat-hint">Makanan dan dana yang lolos pemeriksaan.</p>
          </div>
          <div class="impact-stat">
            <p class="stat-label"><?= icon('building') ?>Lembaga aktif</p>
            <p class="stat-value"><?= number_id($stats['institutions']) ?></p>
            <p class="stat-hint">Puskesmas dan food bank terverifikasi admin.</p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <section class="section section-tinted" id="lembaga">
    <div class="container">
      <div class="section-head section-head-split">
        <div>
          <p class="eyebrow">Untuk lembaga</p>
          <h2>Puskesmas dan food bank bekerja di sistem yang sama</h2>
        </div>
        <p>Pendaftaran lembaga diperiksa admin. Setelah aktif, setiap lembaga hanya mengakses data sesuai tanggung jawabnya.</p>
      </div>
      <div class="institution-grid">
        <article class="institution-card">
          <span class="cap-icon"><?= icon('hospital') ?></span>
          <h3>Puskesmas</h3>
          <p>Memverifikasi kelayakan penerima, menentukan kebutuhan gizi, dan memantau penyaluran untuk warga yang didampingi.</p>
          <ul class="institution-list">
            <li><?= icon('check') ?><span>Kelola data penerima dan pengajuan bantuan.</span></li>
            <li><?= icon('check') ?><span>Tetapkan prioritas berdasarkan kondisi gizi.</span></li>
            <li><?= icon('check') ?><span>Kirim kebutuhan pangan ke food bank melalui sistem.</span></li>
          </ul>
          <a class="btn btn-secondary" href="<?= url('register-institution.php?type=puskesmas') ?>">Daftar puskesmas</a>
          <p class="institution-note"><?= icon('users') ?><span><?= number_id($institutionCounts['puskesmas']) ?> puskesmas aktif di jaringan.</span></p>
        </article>
        <article class="institution-card">
          <span class="cap-icon"><?= icon('warehouse') ?></span>
          <h3>Food Bank</h3>
          <p>Menerima dan memeriksa donasi, mengelola stok, mencocokkan kebutuhan, menjadwalkan penyaluran, dan mengunggah bukti.</p>
          <ul class="institution-list">
            <li><?= icon('check') ?><span>Verifikasi makanan, kedaluwarsa, dan donasi dana.</span></li>
            <li><?= icon('check') ?><span>Smart Matching kebutuhan dengan stok tersedia.</span></li>
            <li><?= icon('check') ?><span>Jadwal distribusi, bukti, dan laporan penyaluran.</span></li>
          </ul>
          <a class="btn btn-secondary" href="<?= url('register-institution.php?type=foodbank') ?>">Daftar food bank</a>
          <p class="institution-note"><?= icon('users') ?><span><?= number_id($institutionCounts['foodbank']) ?> food bank aktif di jaringan.</span></p>
        </article>
      </div>
    </div>
  </section>

  <section class="section">
    <div class="container faq">
      <div class="faq-side">
        <p class="eyebrow">Pertanyaan umum</p>
        <h2>Hal yang perlu diketahui sebelum meminta atau memberi bantuan.</h2>
        <p>Jawaban di bawah mengikuti alur kerja yang berlaku di sistem, bukan janji di luar prosedur.</p>
        <p class="pill-note"><?= icon('shield') ?>Verifikasi tetap dilakukan manusia</p>
      </div>
      <div class="faq-list">
        <details class="faq-item">
          <summary>Apakah saya langsung menerima bantuan setelah mendaftar?</summary>
          <p>Tidak. Pendaftaran hanya membuat akun. Anda perlu mengajukan permohonan bantuan, lalu puskesmas memverifikasi kelayakan dan menentukan kebutuhan pangan sebelum bantuan dapat dicocokkan food bank.</p>
        </details>
        <details class="faq-item">
          <summary>Apakah donatur bisa melihat identitas penerima bantuan?</summary>
          <p>Tidak. Donatur hanya melihat wilayah, jumlah anggota keluarga, prioritas, dan jenis pangan yang dibutuhkan. Nama, NIK, alamat lengkap, dan nomor telepon penerima tidak ditampilkan.</p>
        </details>
        <details class="faq-item">
          <summary>Apa itu Smart Matching dan apakah memakai AI?</summary>
          <p>Smart Matching adalah logika pencocokan berbasis aturan: jenis pangan, jumlah kebutuhan, prioritas penerima, ketersediaan stok, dan tanggal kedaluwarsa. Tidak perlu AI; hasilnya dapat diperiksa dan disetujui manusia di food bank.</p>
        </details>
        <details class="faq-item">
          <summary>Bolehkah berdonasi dalam bentuk dana?</summary>
          <p>Boleh, tetapi donasi makanan diprioritaskan. Donasi dana diverifikasi food bank dan penggunaannya dicatat untuk pengadaan pangan, termasuk rincian pembelian dan bukti penerimaan.</p>
        </details>
        <details class="faq-item">
          <summary>Bagaimana saya tahu donasi saya benar-benar disalurkan?</summary>
          <p>Di dashboard donatur, Anda dapat melihat status donasi dan bukti penyaluran yang terkait dengan stok dari donasi Anda. Setelah penerima mengonfirmasi, status distribusi berubah menjadi diterima dan tercatat di riwayat.</p>
        </details>
        <details class="faq-item">
          <summary>Bagaimana lembaga bisa bergabung?</summary>
          <p>Puskesmas atau food bank mendaftar melalui formulir lembaga, melampirkan nomor izin, lalu menunggu verifikasi admin. Akun lembaga tidak dapat masuk sebelum disetujui.</p>
        </details>
      </div>
    </div>
  </section>

  <section class="cta-band">
    <div class="cta-band-copy">
      <p class="eyebrow">Mulai dari satu kebutuhan</p>
      <h2>Bantuan yang tepat dimulai dari data yang benar.</h2>
      <p>Daftar sebagai donatur untuk melihat kebutuhan pangan, atau daftarkan lembaga Anda agar distribusi di Jakarta Barat lebih terkoordinasi.</p>
      <div class="cta-actions">
        <a class="btn btn-light" href="<?= url('register.php?role=donor') ?>">Daftar donatur</a>
        <a class="btn btn-outline" href="<?= url('register-institution.php') ?>">Daftar lembaga</a>
      </div>
    </div>
    <img class="cta-band-photo" src="<?= asset('img/foodbank-relawan.jpg') ?>" width="736" height="920" loading="lazy" decoding="async" alt="Relawan food bank berkaus hijau menurunkan kardus berisi makanan kaleng dari truk.">
  </section>
</main>
<?php
public_footer();
