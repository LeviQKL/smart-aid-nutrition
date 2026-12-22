# Smart Aid Nutrition

Platform distribusi bantuan pangan berbasis kebutuhan untuk Jakarta Barat (SDGs 2 — Zero Hunger). Satu sistem menghubungkan penerima bantuan, puskesmas, food bank, donatur, dan admin, dari pengajuan sampai bukti penyaluran.

Dibangun dengan PHP 8 + MySQL/MariaDB, tanpa framework, sehingga cukup disalin ke XAMPP dan dijalankan.

## Daftar isi

- [Fitur per peran](#fitur-per-peran)
- [Kebutuhan sistem](#kebutuhan-sistem)
- [Instalasi XAMPP](#instalasi-xampp)
- [Konfigurasi](#konfigurasi)
- [Deploy ke Vercel + TiDB](#deploy-ke-vercel--tidb)
- [Akun demo](#akun-demo)
- [Alur demo yang disarankan](#alur-demo-yang-disarankan)
- [Cara kerja smart matching](#cara-kerja-smart-matching)
- [Struktur folder](#struktur-folder)
- [Privasi dan keamanan](#privasi-dan-keamanan)
- [Checklist sebelum produksi](#checklist-sebelum-produksi)
- [Pemecahan masalah](#pemecahan-masalah)

## Fitur per peran

| Peran | Fitur utama |
| --- | --- |
| **Penerima bantuan** | Daftar akun, ajukan bantuan, pantau verifikasi, lihat kebutuhan pangan dan prioritas, pantau jadwal penyaluran, konfirmasi bantuan diterima, riwayat, profil. |
| **Puskesmas** | Verifikasi/tolak pengajuan, tambah penerima binaan, tentukan jenis dan jumlah kebutuhan pangan, atur prioritas dan catatan gizi, pantau distribusi penerima binaan, profil lembaga. |
| **Food bank** | Verifikasi donasi makanan (item layak masuk stok), verifikasi donasi dana dan bukti transfer, catat penggunaan dana menjadi batch stok, kelola stok FEFO, smart matching, jadwal penyaluran, unggah bukti antar, laporan. |
| **Donatur** | Lihat kebutuhan pangan secara anonim dan stok tersedia, donasi makanan, donasi dana dengan bukti transfer, lacak status donasi, lihat bukti penyaluran yang memakai stok dari donasinya, profil. |
| **Admin** | Dashboard lintas lembaga, kelola akun pengguna, verifikasi/aktifkan/nonaktifkan lembaga, audit donasi dan distribusi, kelola informasi situs dan rekening donasi, laporan sistem. |

## Kebutuhan sistem

- PHP **8.1+** dengan ekstensi `pdo_mysql`, `mbstring`, dan `fileinfo`.
- MySQL **8+** atau MariaDB **10.4+**.
- Apache (XAMPP) atau web server lain dengan PHP.
- Ekstensi GD opsional; hanya dipakai installer untuk membuat gambar bukti demo.

## Instalasi XAMPP

1. Salin seluruh folder proyek ke `C:\xampp\htdocs\`. Nama folder bebas, misalnya `smart-aid-nutrition`.
2. Jalankan **Apache** dan **MySQL** dari XAMPP Control Panel.
3. Buka `http://localhost/smart-aid-nutrition/install.php`.
4. Biarkan opsi **Sertakan data demo** tercentang, lalu klik **Pasang Database Sekarang**.
   - Jika database sudah pernah dipasang, centang juga **Pasang ulang dan hapus seluruh data lama**.
5. Setelah selesai, buka `http://localhost/smart-aid-nutrition/login.php` dan masuk dengan akun demo di bawah.
6. **Hapus `install.php`** setelah instalasi selesai.

Installer membuat database `smart_aid_nutrition`, menjalankan `database/schema.sql` dan `database/seed.sql`, serta menyiapkan folder `uploads/`.

## Konfigurasi

Pengaturan utama ada di `config/config.php`:

```php
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'smart_aid_nutrition');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
```

Nilai default cocok untuk XAMPP (root tanpa kata sandi). Untuk hosting, isi kredensial melalui environment variable atau ubah nilai default.

`BASE_URL` terdeteksi otomatis dari `DOCUMENT_ROOT`, jadi aplikasi tetap berjalan baik di root domain maupun subfolder. Jika host memerlukan alamat tetap, set environment `APP_URL`, misalnya `APP_URL=https://smartaid.example.id`.

Zona waktu aplikasi: `Asia/Jakarta`.

Environment variable opsional untuk hosting tanpa disk permanen:

| Variabel | Nilai | Kegunaan |
| --- | --- | --- |
| `SESSION_DRIVER` | `db` | Menyimpan sesi di tabel `app_sessions` (default `files`). |
| `UPLOAD_DRIVER` | `db` | Menyimpan file unggahan di tabel `media_files`, disajikan lewat `media.php` (default `disk`). Batas unggahan 4 MB. |
| `DB_SSL_CA` | path sertifikat CA | Mengaktifkan koneksi TLS ke database (mis. TiDB Cloud). |
| `DB_SSL_VERIFY` | `true` | Memverifikasi sertifikat server database. |
| `ALLOW_INSTALL` | `0` | Menonaktifkan `install.php` (403) dan menampilkan halaman 503 yang rapi bila database tidak terjangkau. |
| `DB_PERSISTENT` | `true` / `false` | Memakai ulang koneksi database antar-request (default `true` bila `SESSION_DRIVER=db`, selain itu `false`). Menghemat handshake TLS ke database terkelola. |

## Deploy ke Vercel + TiDB

Situs produksi berjalan di **https://smart-aid-nutrition.vercel.app** memakai Vercel **Container Runtime** (PHP 8.3 + Apache) dan database **TiDB Cloud Starter** (kompatibel MySQL 8).

- `vercel.json` menetapkan region fungsi `sin1` (Singapura), satu region dengan database TiDB (`ap-southeast-1`). Tanpa ini Container Runtime ikut default `iad1` (AS Timur) sehingga setiap query menyeberang benua dan halaman butuh belasan detik.
- `Dockerfile` membangun image `php:8.3-apache` dengan ekstensi `pdo_mysql` dan `mod_rewrite`; `AllowOverride All` agar aturan `.htaccess` tetap berlaku.
- Karena filesystem Vercel tidak permanen, sesi dan unggahan disimpan di database (`SESSION_DRIVER=db`, `UPLOAD_DRIVER=db`). File unggahan disajikan `media.php`; berkas di `uploads/demo/` boleh diakses publik, dokumen lain wajib login.
- `.dockerignore` dan `.vercelignore` mengecualikan `uploads/`, `Doc Website`, berkas `.env*`, dan folder backup. Bukti demo & dokumen sudah tersimpan di tabel `media_files` TiDB.
- Environment variable produksi: `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_SSL_CA=/etc/ssl/certs/ca-certificates.crt`, `DB_SSL_VERIFY=true`, `SESSION_DRIVER=db`, `UPLOAD_DRIVER=db`, `ALLOW_INSTALL=0`.
- Deploy ulang: `npx -y vercel@latest deploy --prod --yes --token $env:VERCEL_TOKEN`. Perubahan environment variable baru berlaku setelah deploy ulang.
- Migrasi data dari XAMPP: ekspor dengan `mysqldump`, impor ke database TiDB, lalu unggah ulang berkas `uploads/` yang dipakai ke `media_files` bila ada.
- Kunjungan pertama dari browser bisa melewati halaman **Vercel Security Checkpoint** (proteksi bot Vercel) selama beberapa detik; permintaan `curl`/bot akan menerima 403 dari Vercel, bukan dari aplikasi.

## Akun demo

| Peran | Email | Kata sandi |
| --- | --- | --- |
| Admin | `admin@smartaid.test` | `Admin123!` |
| Puskesmas Kembangan | `puskesmas@smartaid.test` | `Puskesmas123!` |
| Puskesmas Kebon Jeruk | `puskesmas.kebonjeruk@smartaid.test` | `Puskesmas123!` |
| Food Bank Jakarta Barat | `foodbank@smartaid.test` | `Foodbank123!` |
| Donatur | `donor@smartaid.test` | `Donor123!` |
| Donatur kedua | `donor.bagus@smartaid.test` | `Donor123!` |
| Penerima bantuan | `beneficiary@smartaid.test` | `Beneficiary123!` |
| Food bank menunggu verifikasi | `yayasan@smartaid.test` | `Foodbank123!` |

Akun `yayasan@smartaid.test` sengaja berstatus **pending** untuk mendemokan verifikasi lembaga: login ditolak sampai admin menyetujui lembaga di **Admin → Verifikasi Lembaga**.

## Alur demo yang disarankan

1. **Penerima** (`beneficiary@smartaid.test`) membuat pengajuan baru di menu **Ajukan Bantuan**.
2. **Puskesmas** (`puskesmas@smartaid.test`) membuka **Antrean Verifikasi**, menyetujui pengajuan, dan menentukan kebutuhan pangan beserta prioritas.
3. **Food bank** (`foodbank@smartaid.test`) membuka **Verifikasi Donasi** untuk donasi yang masuk, lalu **Smart Matching** untuk mencocokkan kebutuhan dengan stok dan membuat jadwal.
4. **Food bank** menandai **Mulai Pengiriman**, lalu **Tandai Terkirim** dengan foto bukti.
5. **Penerima** mengonfirmasi **Bantuan Diterima**.
6. **Donatur** melihat status dan bukti penyaluran pada detail donasinya.
7. **Admin** meninjau lembaga baru (`yayasan@smartaid.test`), mengelola akun, dan melihat rekap.

Untuk donasi dana: donatur mengirim donasi, food bank memverifikasi bukti transfer, lalu mencatat pengadaan pangan di **Penggunaan Dana**. Setiap pembelian menjadi batch stok baru yang dapat dipakai smart matching.

## Cara kerja smart matching

Bukan AI, hanya aturan yang dapat diaudit:

1. Hanya kebutuhan berstatus **diteruskan** yang dapat dicocokkan.
2. Hanya batch stok `available`, `qty > 0`, dan belum kedaluwarsa yang dipakai.
3. Jenis pangan harus sama; satuan mengikuti master `food_items`.
4. Batch dipakai urut **FEFO** (first-expiry-first-out): tanggal kedaluwarsa terdekat lebih dulu, batch tanpa tanggal paling akhir.
5. Kebutuhan prioritas `urgent`/`high` diurutkan lebih dulu pada daftar kerja.
6. Persetujuan mengunci stok, memotong `food_stock`, mencatat `smart_matches`, dan membuat jadwal `distributions`.
7. Pembatalan penyaluran mengembalikan stok ke batch asal dan membuka kembali kebutuhan.

## Struktur folder

```
Website/
├── admin/               # halaman admin
├── Dockerfile           # image produksi Vercel (PHP 8.3 + Apache)
├── media.php            # penyaji file unggahan dari media_files / disk
├── assets/
│   ├── css/app.css      # seluruh gaya antarmuka
│   └── js/app.js        # menu, validasi, repeater, cetak
├── beneficiary/         # halaman penerima bantuan
├── config/
│   ├── config.php       # konstanta aplikasi & database
│   └── database.php     # koneksi PDO
├── database/
│   ├── schema.sql       # 19 tabel (termasuk app_sessions & media_files)
│   └── seed.sql         # data demo
├── donor/               # halaman donatur
├── foodbank/            # halaman food bank
├── includes/            # init, auth, fungsi, layout, layanan bisnis
├── puskesmas/           # halaman puskesmas
├── uploads/             # bukti transfer, bukti antar, dokumen izin
├── index.php            # landing page
├── install.php          # installer sekali pakai (hapus setelah selesai)
├── login.php
├── register.php
├── register-institution.php
├── sitemap.xml
└── robots.txt
```

## Privasi dan keamanan

- Kata sandi disimpan dengan `password_hash()` (bcrypt).
- Semua form memakai token CSRF; semua query memakai prepared statement PDO.
- Output di-escape dengan helper `e()`.
- Peran dibatasi di server dengan `require_role()`; halaman tidak hanya disembunyikan di menu.
- Donatur **tidak pernah** melihat nama, NIK, atau alamat lengkap penerima. Halaman donatur hanya menampilkan kelurahan/kecamatan dan bukti penyaluran.
- Upload dibatasi tipe gambar/PDF, ukuran maksimum 5 MB pada mode disk (4 MB pada mode database), dan disimpan dengan nama acak. Folder `uploads/` dilindungi `.htaccess`; pada mode database, dokumen hanya disajikan ke pengguna yang sudah login.
- Login dibatasi 5 percobaan per menit per sesi.
- Menonaktifkan akun tidak menghapus riwayat pengajuan, donasi, atau distribusi.

## Checklist sebelum produksi

- [ ] Hapus `install.php` dari server, atau set `ALLOW_INSTALL=0` (produksi Vercel sudah demikian).
- [ ] Ganti seluruh kata sandi akun demo dan hapus akun yang tidak dipakai.
- [ ] Isi kredensial database produksi di `config/config.php` atau environment.
- [ ] Ganti rekening demo di **Admin → Informasi Website** dengan rekening resmi food bank.
- [ ] Perbarui kontak, jam layanan, dan pengumuman beranda.
- [ ] Aktifkan HTTPS dan pastikan `APP_URL` memakai `https://`.
- [ ] Pastikan folder `uploads/` dapat ditulis tetapi tidak mengeksekusi PHP.
- [ ] Atur backup rutin database dan folder unggahan.
- [ ] Ganti gambar bukti demo dengan foto penyaluran asli saat go-live.
- [ ] Tinjau ulang kebijakan retensi data penerima bantuan.

## Pemecahan masalah

| Gejala | Penyebab umum | Solusi |
| --- | --- | --- |
| Halaman putih atau redirect ke `install.php` | Database belum terpasang / koneksi gagal | Jalankan MySQL dan buka `install.php`. |
| `SQLSTATE[HY000] [1049] Unknown database` | Database belum dibuat | Jalankan installer. |
| Gagal login akun lembaga | Lembaga masih `pending`/`inactive` | Setujui lembaga lewat akun admin. |
| Upload bukti gagal | Folder `uploads/` tidak dapat ditulis | Perbaiki izin folder (di Linux: `chmod -R 775 uploads`). |
| Halaman tampil tanpa gaya | `BASE_URL` salah | Set environment `APP_URL` sesuai alamat situs. |
| Gambar bukti demo tidak muncul | GD tidak aktif saat instalasi | Tidak fatal; unggah bukti asli melalui food bank. |

---

Dibuat untuk tugas akhir PFB — Smart Aid Nutrition, Jakarta Barat.
