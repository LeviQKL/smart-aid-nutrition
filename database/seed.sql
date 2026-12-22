-- Data demo Smart Aid Nutrition.
-- Akun demo memakai kata sandi yang tertera di README. Ganti sebelum dipakai publik.

SET NAMES utf8mb4;
SET time_zone = '+07:00';
SET FOREIGN_KEY_CHECKS = 0;

INSERT INTO institutions (id, type, name, address, phone, license_no, license_file, status, review_note, reviewed_by, reviewed_at, created_at) VALUES
(1, 'puskesmas', 'Puskesmas Kembangan', 'Jl. Kembangan Raya No. 45, Jakarta Barat', '021-5550101', 'PUS-3174-001', NULL, 'active', NULL, 1, '2026-11-02 09:00:00', '2026-11-01 08:30:00'),
(2, 'puskesmas', 'Puskesmas Kebon Jeruk', 'Jl. Kebon Jeruk Raya No. 18, Jakarta Barat', '021-5550102', 'PUS-3174-002', NULL, 'active', NULL, 1, '2026-11-02 09:10:00', '2026-11-01 10:00:00'),
(3, 'foodbank', 'Food Bank Jakarta Barat', 'Jl. Kembangan Raya No. 60, Jakarta Barat', '021-5550199', 'FB-3174-001', NULL, 'active', NULL, 1, '2026-11-03 11:00:00', '2026-11-02 09:00:00'),
(4, 'foodbank', 'Yayasan Pangan Berbagi', 'Jl. Meruya Ilir No. 22, Jakarta Barat', '021-5550177', 'FB-3174-002', NULL, 'pending', NULL, NULL, NULL, '2026-12-15 15:20:00');

INSERT INTO users (id, role, name, email, password_hash, phone, address, institution_id, status, last_login_at, created_at) VALUES
(1, 'admin', 'Admin Sistem', 'admin@smartaid.test', '$2y$10$rR42b/v3yyL2w1PSQp2C5uYc8LqrxUnEKS/go6Ew1Ccf9Ej9qaxZC', '081200000001', 'Kantor Smart Aid Nutrition, Jakarta Barat', NULL, 'active', NULL, '2026-11-01 07:00:00'),
(2, 'puskesmas', 'dr. Maya Kusuma', 'puskesmas@smartaid.test', '$2y$10$4Xz5jrt8XAZ3cXmafAyQcODjBAAcR9E8NTOfLxghtrVwNpPToKFZ2', '081200000002', 'Puskesmas Kembangan', 1, 'active', NULL, '2026-11-01 08:35:00'),
(3, 'puskesmas', 'dr. Hendra Wijaya', 'puskesmas.kebonjeruk@smartaid.test', '$2y$10$4Xz5jrt8XAZ3cXmafAyQcODjBAAcR9E8NTOfLxghtrVwNpPToKFZ2', '081200000003', 'Puskesmas Kebon Jeruk', 2, 'active', NULL, '2026-11-01 10:05:00'),
(4, 'foodbank', 'Rizky Pratama', 'foodbank@smartaid.test', '$2y$10$zucp90XRnjaWM0SpEUGsx.yApMTN30zwchdL2Qx7v4dOLZfWPGI.W', '081200000004', 'Food Bank Jakarta Barat', 3, 'active', NULL, '2026-11-02 09:05:00'),
(5, 'donor', 'Rina Marlina', 'donor@smartaid.test', '$2y$10$hKc1IqhiIQ.AigIOAw4fqu//6hmSHEnATEVt4QIpVawUYQDPaErxW', '081200000005', 'Jl. Puri Indah Blok C1, Jakarta Barat', NULL, 'active', NULL, '2026-11-04 13:00:00'),
(6, 'donor', 'Bagus Setiawan', 'donor.bagus@smartaid.test', '$2y$10$hKc1IqhiIQ.AigIOAw4fqu//6hmSHEnATEVt4QIpVawUYQDPaErxW', '081200000006', 'Jl. Kedoya Raya No. 9, Jakarta Barat', NULL, 'active', NULL, '2026-11-05 09:15:00'),
(7, 'beneficiary', 'Siti Aminah', 'beneficiary@smartaid.test', '$2y$10$eYkHcVhyttuyBNCNd/2Bw.aG2heqTVqKLycxnEppUA2qy2tpkt6FW', '081200000007', 'Jl. Kembangan Raya No. 12, Jakarta Barat', NULL, 'active', NULL, '2026-11-06 16:20:00'),
(8, 'foodbank', 'Pengurus Yayasan Pangan Berbagi', 'yayasan@smartaid.test', '$2y$10$zucp90XRnjaWM0SpEUGsx.yApMTN30zwchdL2Qx7v4dOLZfWPGI.W', '081200000008', 'Jl. Meruya Ilir No. 22, Jakarta Barat', 4, 'pending', NULL, '2026-12-15 15:22:00');

INSERT INTO beneficiaries (id, user_id, puskesmas_id, nik, name, birth_date, gender, family_size, income_monthly, address, kelurahan, kecamatan, phone, nutrition_status, nutrition_note, verified_by, verified_at, created_at) VALUES
(1, 7, 1, '3174010101850001', 'Siti Aminah', '1985-04-12', 'P', 4, 1800000, 'Jl. Kembangan Raya No. 12', 'Kembangan Selatan', 'Kembangan', '081200000007', 'at_risk', 'Balita berisiko kurang gizi, perlu asupan protein tambahan.', 2, '2026-11-07 09:30:00', '2026-11-06 16:25:00'),
(2, NULL, 1, '3174010101900002', 'Budi Santoso', '1990-02-03', 'L', 5, 1500000, 'Jl. Kembangan Utara No. 4', 'Kembangan Utara', 'Kembangan', '081210000002', 'stunting', 'Anak kedua terindikasi stunting, prioritas protein hewani.', 2, '2026-11-08 10:00:00', '2026-11-08 09:20:00'),
(3, NULL, 1, '3174010101780003', 'Nurhayati', '1978-09-21', 'P', 3, 1200000, 'Jl. Meruya Utara No. 21', 'Meruya Utara', 'Kembangan', '081210000003', 'severe', 'Lansia dengan gizi buruk, pendampingan puskesmas.', 2, '2026-11-09 11:15:00', '2026-11-09 10:40:00'),
(4, NULL, 2, '3174020101870004', 'Ahmad Fauzi', '1987-06-15', 'L', 6, 2100000, 'Jl. Kebon Jeruk Raya No. 30', 'Kebon Jeruk', 'Kebon Jeruk', '081210000004', 'normal', 'Kondisi gizi keluarga dalam batas normal.', 3, '2026-11-10 08:45:00', '2026-11-10 08:10:00'),
(5, NULL, 2, '3174020101950005', 'Lestari', '1995-11-08', 'P', 4, 1600000, 'Jl. Sukabumi Utara No. 7', 'Sukabumi Utara', 'Kebon Jeruk', '081210000005', 'at_risk', 'Ibu hamil dengan asupan protein rendah.', 3, '2026-11-11 09:00:00', '2026-11-11 08:30:00'),
(6, NULL, 1, '3174010101830006', 'Rahmat Hidayat', '1983-01-30', 'L', 4, 1900000, 'Jl. Joglo Raya No. 8', 'Joglo', 'Kembangan', '081210000006', 'normal', 'Pemulihan pascabanjir, bantuan satu kali.', 2, '2026-12-01 09:30:00', '2026-12-01 09:00:00'),
(7, NULL, 2, '3174020101920007', 'Yuniarsih', '1992-07-19', 'P', 3, 1400000, 'Jl. Duri Kepa No. 19', 'Duri Kepa', 'Kebon Jeruk', '081210000007', 'stunting', 'Anak usia 2 tahun dengan riwayat berat badan rendah.', 3, '2026-12-02 10:20:00', '2026-12-02 09:50:00'),
(8, NULL, 1, '3174010101880008', 'Agus Salim', '1988-12-01', 'L', 5, 1700000, 'Jl. Kembangan Selatan No. 33', 'Kembangan Selatan', 'Kembangan', '081210000008', 'at_risk', 'Menunggu verifikasi kelayakan.', NULL, NULL, '2026-12-15 10:10:00');

INSERT INTO aid_requests (id, beneficiary_id, submitted_by, puskesmas_id, status, priority, reason, family_size, income_monthly, document_file, rejection_note, verified_by, verified_at, created_at) VALUES
(1, 1, 7, 1, 'verified', 'high', 'Penghasilan harian tidak mencukupi kebutuhan pangan bergizi untuk empat anggota keluarga.', 4, 1800000, NULL, NULL, 2, '2026-12-13 10:00:00', '2026-12-12 19:40:00'),
(2, 2, 2, 1, 'verified', 'urgent', 'Anak kedua terindikasi stunting dan keluarga kehilangan penghasilan utama.', 5, 1500000, NULL, NULL, 2, '2026-12-13 10:15:00', '2026-12-12 20:10:00'),
(3, 3, 2, 1, 'pending', NULL, 'Lansia dengan gizi buruk membutuhkan bantuan pangan rutin.', 3, 1200000, NULL, NULL, NULL, NULL, '2026-12-15 09:10:00'),
(4, 4, 3, 2, 'verified', 'medium', 'Bantuan sementara untuk keluarga dengan enam anggota setelah PHK.', 6, 2100000, NULL, NULL, 3, '2026-12-14 11:00:00', '2026-12-13 14:20:00'),
(5, 5, 3, 2, 'pending', NULL, 'Ibu hamil membutuhkan tambahan protein dan susu.', 4, 1600000, NULL, NULL, NULL, NULL, '2026-12-15 13:30:00'),
(6, 6, 2, 1, 'scheduled', 'high', 'Pemulihan pascabanjir, kebutuhan pangan untuk satu minggu.', 4, 1900000, NULL, NULL, 2, '2026-12-02 10:00:00', '2026-12-02 09:30:00'),
(7, 7, 3, 2, 'received', 'urgent', 'Anak dengan riwayat berat badan rendah memerlukan bantuan segera.', 3, 1400000, NULL, NULL, 3, '2026-12-03 09:00:00', '2026-12-02 15:40:00'),
(8, 8, 2, 1, 'rejected', 'low', 'Pengajuan bantuan pangan keluarga.', 5, 1700000, NULL, 'Dokumen penghasilan dan kartu keluarga belum lengkap. Lengkapi lalu ajukan ulang.', 2, '2026-12-15 14:00:00', '2026-12-15 10:15:00'),
(9, 1, 7, 1, 'received', 'medium', 'Pengajuan bantuan periode November.', 4, 1800000, NULL, NULL, 2, '2026-11-18 09:00:00', '2026-11-17 20:00:00');

INSERT INTO food_items (id, name, category, unit) VALUES
(1, 'Beras', 'karbohidrat', 'kg'),
(2, 'Telur Ayam', 'protein', 'kg'),
(3, 'Minyak Goreng', 'lainnya', 'liter'),
(4, 'Susu UHT', 'susu', 'kotak'),
(5, 'Biskuit MPASI', 'mpasi', 'kotak'),
(6, 'Kacang Hijau', 'protein', 'kg'),
(7, 'Ikan Kaleng', 'protein', 'kaleng'),
(8, 'Bayam', 'sayur', 'ikat'),
(9, 'Pisang', 'buah', 'sisir'),
(10, 'Tempe', 'protein', 'papan');

INSERT INTO food_needs (id, aid_request_id, puskesmas_id, status, priority, nutrition_note, sent_at, created_by, created_at) VALUES
(1, 1, 1, 'sent', 'high', 'Fokus karbohidrat, protein hewani, dan susu untuk balita.', '2026-12-14 09:00:00', 2, '2026-12-14 08:50:00'),
(2, 2, 1, 'sent', 'urgent', 'Tambahan protein dan MPASI untuk anak stunting.', '2026-12-14 09:10:00', 2, '2026-12-14 09:00:00'),
(3, 4, 2, 'sent', 'medium', 'Kebutuhan pangan keluarga besar selama dua minggu.', '2026-12-15 08:30:00', 3, '2026-12-15 08:20:00'),
(4, 6, 1, 'matched', 'high', 'Paket pangan pemulihan pascabanjir.', '2026-12-12 09:00:00', 2, '2026-12-12 08:40:00'),
(5, 7, 2, 'distributed', 'urgent', 'Protein, susu, dan beras untuk anak stunting.', '2026-12-08 08:50:00', 3, '2026-12-08 08:30:00'),
(6, 9, 1, 'distributed', 'medium', 'Paket pangan bulanan.', '2026-11-18 09:20:00', 2, '2026-11-18 09:00:00');

INSERT INTO food_need_items (food_need_id, food_item_id, qty, unit) VALUES
(1, 1, 10, 'kg'),
(1, 2, 2, 'kg'),
(1, 3, 2, 'liter'),
(1, 4, 6, 'kotak'),
(2, 1, 15, 'kg'),
(2, 2, 3, 'kg'),
(2, 5, 4, 'kotak'),
(3, 1, 10, 'kg'),
(3, 7, 6, 'kaleng'),
(3, 8, 5, 'ikat'),
(4, 1, 10, 'kg'),
(4, 2, 2, 'kg'),
(5, 1, 10, 'kg'),
(5, 4, 6, 'kotak'),
(6, 1, 10, 'kg'),
(6, 3, 2, 'liter');

INSERT INTO donations (id, donor_id, type, status, note, rejection_note, verified_by, verified_at, created_at) VALUES
(1, 5, 'food', 'verified', 'Donasi rutin bulan Desember.', NULL, 4, '2026-12-10 10:00:00', '2026-12-09 16:00:00'),
(2, 6, 'food', 'verified', 'Donasi susu dan telur.', NULL, 4, '2026-12-11 09:30:00', '2026-12-10 15:20:00'),
(3, 5, 'food', 'pending', 'Biskuit MPASI untuk balita.', NULL, NULL, NULL, '2026-12-15 11:00:00'),
(4, 6, 'food', 'verified', 'Ikan kaleng untuk protein.', NULL, 4, '2026-12-09 10:10:00', '2026-12-09 08:40:00'),
(5, 5, 'food', 'verified', 'Sayur dan tempe segar.', NULL, 4, '2026-12-08 08:00:00', '2026-12-07 17:10:00'),
(6, 5, 'fund', 'verified', 'Donasi dana untuk pengadaan pangan.', NULL, 4, '2026-12-05 09:00:00', '2026-12-04 20:00:00'),
(7, 6, 'fund', 'pending', 'Donasi dana transfer Mandiri.', NULL, NULL, NULL, '2026-12-15 19:30:00');

INSERT INTO food_donation_items (donation_id, food_item_id, qty, unit, expiry_date, `condition`) VALUES
(1, 1, 40, 'kg', '2027-06-30', 'good'),
(1, 3, 12, 'liter', '2027-08-31', 'good'),
(2, 4, 30, 'kotak', '2027-01-31', 'good'),
(2, 2, 12, 'kg', '2026-12-28', 'good'),
(3, 5, 10, 'kotak', '2027-02-28', 'good'),
(4, 7, 24, 'kaleng', '2028-01-31', 'good'),
(5, 8, 8, 'ikat', '2026-12-18', 'good'),
(5, 10, 5, 'papan', '2026-12-17', 'good'),
(5, 6, 6, 'kg', '2027-05-31', 'good');

INSERT INTO fund_donations (donation_id, amount, bank_name, sender_name, transfer_proof) VALUES
(6, 2500000, 'BCA', 'Rina Marlina', NULL),
(7, 750000, 'Mandiri', 'Bagus Setiawan', NULL);

INSERT INTO fund_usages (id, donation_id, description, amount, receipt_file, created_by, created_at) VALUES
(1, 6, 'Pengadaan beras dan biskuit MPASI', 1500000, NULL, 4, '2026-12-06 10:00:00');

INSERT INTO food_stock (id, food_item_id, qty, unit, expiry_date, source, donation_id, fund_usage_id, status, created_at) VALUES
(1, 1, 40, 'kg', '2027-06-30', 'donation', 1, NULL, 'available', '2026-12-10 10:05:00'),
(2, 3, 12, 'liter', '2027-08-31', 'donation', 1, NULL, 'available', '2026-12-10 10:05:00'),
(3, 4, 30, 'kotak', '2027-01-31', 'donation', 2, NULL, 'available', '2026-12-11 09:35:00'),
(4, 2, 12, 'kg', '2026-12-28', 'donation', 2, NULL, 'available', '2026-12-11 09:35:00'),
(5, 1, 20, 'kg', '2027-03-31', 'fund_procurement', NULL, 1, 'available', '2026-12-06 10:05:00'),
(6, 5, 10, 'kotak', '2027-02-28', 'fund_procurement', NULL, 1, 'available', '2026-12-06 10:05:00'),
(7, 7, 24, 'kaleng', '2028-01-31', 'donation', 4, NULL, 'available', '2026-12-09 10:15:00'),
(8, 8, 8, 'ikat', '2026-12-18', 'donation', 5, NULL, 'available', '2026-12-08 08:05:00'),
(9, 10, 5, 'papan', '2026-12-17', 'donation', 5, NULL, 'available', '2026-12-08 08:05:00'),
(10, 6, 6, 'kg', '2027-05-31', 'donation', 5, NULL, 'available', '2026-12-08 08:05:00');

INSERT INTO smart_matches (food_need_id, food_stock_id, food_item_id, qty, unit, status, approved_by, approved_at, created_at) VALUES
(4, 1, 1, 10, 'kg', 'approved', 4, '2026-12-12 10:00:00', '2026-12-12 10:00:00'),
(4, 4, 2, 2, 'kg', 'approved', 4, '2026-12-12 10:00:00', '2026-12-12 10:00:00'),
(5, 1, 1, 10, 'kg', 'approved', 4, '2026-12-08 09:00:00', '2026-12-08 09:00:00'),
(5, 3, 4, 6, 'kotak', 'approved', 4, '2026-12-08 09:00:00', '2026-12-08 09:00:00'),
(6, 1, 1, 10, 'kg', 'approved', 4, '2026-11-18 09:30:00', '2026-11-18 09:30:00'),
(6, 2, 3, 2, 'liter', 'approved', 4, '2026-11-18 09:30:00', '2026-11-18 09:30:00');

INSERT INTO distributions (id, aid_request_id, food_need_id, foodbank_id, scheduled_date, address, status, proof_file, note, created_by, delivered_at, received_at, created_at) VALUES
(1, 6, 4, 3, '2026-12-18', 'Jl. Joglo Raya No. 8, Joglo, Kembangan', 'scheduled', NULL, 'Konfirmasi ulang H-1 kepada penerima.', 4, NULL, NULL, '2026-12-12 10:05:00'),
(2, 7, 5, 3, '2026-12-10', 'Jl. Duri Kepa No. 19, Kebon Jeruk', 'received', 'uploads/demo/bukti-penyaluran-1.png', 'Diterima langsung oleh penerima.', 4, '2026-12-10 10:30:00', '2026-12-10 14:10:00', '2026-12-08 09:05:00'),
(3, 9, 6, 3, '2026-11-20', 'Jl. Kembangan Raya No. 12, Kembangan Selatan', 'received', 'uploads/demo/bukti-penyaluran-2.png', 'Paket diterima lengkap.', 4, '2026-11-20 09:40:00', '2026-11-20 13:00:00', '2026-11-18 09:35:00');

INSERT INTO distribution_items (distribution_id, food_item_id, stock_id, qty, unit) VALUES
(1, 1, 1, 10, 'kg'),
(1, 2, 4, 2, 'kg'),
(2, 1, 1, 10, 'kg'),
(2, 4, 3, 6, 'kotak'),
(3, 1, 1, 10, 'kg'),
(3, 3, 2, 2, 'liter');

INSERT INTO activity_log (user_id, action, entity, entity_id, description, created_at) VALUES
(2, 'request.verify', 'aid_request', 1, 'Pengajuan diverifikasi dan kebutuhan pangan ditentukan', '2026-12-13 10:00:00'),
(2, 'request.verify', 'aid_request', 2, 'Pengajuan prioritas mendesak diverifikasi', '2026-12-13 10:15:00'),
(4, 'match.approve', 'food_need', 4, 'Smart matching disetujui dan jadwal dibuat', '2026-12-12 10:00:00'),
(4, 'distribution.received', 'distribution', 2, 'Penerima mengonfirmasi bantuan diterima', '2026-12-10 14:10:00'),
(4, 'donation.verify', 'donation', 2, 'Donasi susu dan telur diverifikasi', '2026-12-11 09:30:00'),
(1, 'institution.approve', 'institution', 3, 'Akun Food Bank Jakarta Barat diaktifkan', '2026-11-03 11:00:00');

INSERT INTO site_settings (setting_key, setting_value) VALUES
('contact_email', 'halo@smartaidnutrition.id'),
('contact_phone', '+62 21 555 0199'),
('contact_address', 'Food Bank Jakarta Barat, Jl. Kembangan Raya No. 60, Jakarta Barat'),
('service_hours', 'Senin–Jumat, 08.00–17.00 WIB'),
('about_text', 'Smart Aid Nutrition menghubungkan masyarakat penerima bantuan, puskesmas, food bank, dan donatur dalam satu sistem distribusi pangan berbasis kebutuhan. Setiap pengajuan diverifikasi puskesmas, setiap donasi diperiksa food bank, dan setiap penyaluran memiliki bukti yang dapat dilihat donatur.'),
('announcement', 'Distribusi bantuan gelombang Desember 2026 sedang berjalan. Donasi makanan diprioritaskan.'),
('bank_name', 'BCA'),
('bank_account', '1234567890'),
('bank_holder', 'Food Bank Jakarta Barat'),
('bank_note', 'Gunakan berita transfer berupa kode donasi setelah formulir dikirim, lalu unggah bukti transfer.');

SET FOREIGN_KEY_CHECKS = 1;
