-- data awal arsipscan (akun admin default, 1 lokasi awal, & 18 template kolom bank)
-- bagian & jenis dokumen sengaja kosong biar admin bebas susun sendiri

USE db_arsip_scan;

-- 1. akun admin awal (password default: Binjai12#)
INSERT IGNORE INTO admin (id, username, password_hash, nama_lengkap, role, is_active) VALUES
(1, 'admin', '$2y$12$My8KDxS9wmAESOFlOtU.AOlmSpD9nRjS7YKPXbDkyvHVT/1isN0tW', 'Admin Operasional Arsip', 'SUPER_ADMIN', 1);

-- 2. satu contoh lokasi lemari, rak, boks biar langsung bisa dicoba
INSERT IGNORE INTO lemari (id, kode_lemari, nama_lemari, ruangan) VALUES
(1, 'L-01', 'Lemari Arsip 01', 'Ruang Arsip Lt. 1');

INSERT IGNORE INTO rak (id, lemari_id, kode_rak, nama_rak) VALUES
(1, 1, 'R-01', 'Rak 01');

INSERT IGNORE INTO boks (id, rak_id, kode_boks, nama_boks, kapasitas) VALUES
(1, 1, 'B-01', 'Boks Arsip 01', 200);

-- 3. template kolom formulir bank (kata kunci bisa lebih dari satu, pisahkan pakai "|")
INSERT IGNORE INTO master_field_preset (nama_field, label_field, tipe_data, kata_kunci_label, regex_pattern, is_active) VALUES
('no_cif', 'Nomor CIF', 'NUMBER', 'No. CIF|Nomor CIF|CIF', '\\b\\d{6,12}\\b', 1),
('no_rekening', 'Nomor Rekening', 'NUMBER', 'No. Rek Tujuan|No. Rekening|Nomor Rekening|No. Rek|Rekening|Account No', '\\b\\d{10,16}\\b', 1),
('nik', 'NIK / No. KTP', 'NUMBER', 'No. KTP|NIK|KTP', '\\b\\d{16}\\b', 1),
('nama_nasabah', 'Nama Lengkap Nasabah', 'TEXT', 'Nama Pemilik Rekening|Nama Nasabah|Nama Lengkap|Atas Nama|Nama', NULL, 1),
('no_hp', 'Nomor HP / Telepon', 'NUMBER', 'No. HP|No. Telp|Telepon|HP', '(?:\\+62|62|08)\\d{8,12}', 1),
('alamat', 'Alamat Nasabah', 'ALPHANUMERIC', 'Alamat Lengkap|Alamat Domisili|Alamat', NULL, 1),
('tanggal_dokumen', 'Tanggal Dokumen / Transaksi', 'DATE', 'Tgl Transaksi|Tanggal Transaksi|Tanggal Dokumen|Tanggal|Tgl|Date', '\\b\\d{1,2}[/-]\\d{1,2}[/-]\\d{4}\\b', 1),
('nominal', 'Nominal (Rp)', 'CURRENCY', 'Jumlah Setoran|Nominal|Jumlah|Total|Sejumlah|Amount', '(?:Rp\\.?|IDR)\\s*[\\d.,]+|\\b\\d{1,3}(?:[.,]\\d{3})+\\b', 1),
('no_referensi', 'Nomor Referensi / Validasi', 'ALPHANUMERIC', 'No. Validasi|No. Referensi|No. Transaksi|Referensi|Trace|Ref', NULL, 1),
('nama_penyetor', 'Nama Penyetor / Penerima', 'TEXT', 'Nama Penyetor|Disetor Oleh|Penyetor|Penerima', NULL, 1),
('bank_tujuan', 'Bank Tujuan', 'TEXT', 'Bank Tujuan|Bank Penerima|Bank', NULL, 1),
('jenis_produk', 'Produk / Layanan Bank', 'ALPHANUMERIC', 'Jenis Produk|Produk|Layanan', NULL, 1),
('no_akad', 'Nomor Akad / Pembiayaan', 'ALPHANUMERIC', 'No. Akad|Nomor Akad|No. Pembiayaan', NULL, 1),
('jenis_akad', 'Skema Akad Syariah', 'TEXT', 'Skema Akad|Jenis Akad|Akad', '(Wadiah|Murabahah|Mudharabah|Musyarakah|Ijarah|Qardh)', 1),
('plafon_pembiayaan', 'Plafon Pembiayaan (Rp)', 'CURRENCY', 'Plafon Pembiayaan|Plafon|Pembiayaan', '(?:Rp\\.?|IDR)\\s*[\\d.,]+|\\b\\d{1,3}(?:[.,]\\d{3})+\\b', 1),
('no_agunan', 'Nomor Agunan / Sertifikat / BPKB', 'ALPHANUMERIC', 'No. Sertifikat|No. Agunan|No. BPKB|Agunan', NULL, 1),
('no_surat', 'Nomor Surat / Tiket', 'ALPHANUMERIC', 'No. Surat|Nomor Surat|No. Tiket|Nomor', NULL, 1),
('perihal', 'Perihal / Keterangan', 'ALPHANUMERIC', 'Perihal|Keterangan|Berita|Catatan', NULL, 1),
('field_status', 'Status', 'STATUS', 'Status Transaksi|Status Dokumen|Status Rekening|Status', '(Berhasil|Dalam Proses|Tertunda|Gagal|Dibatalkan|Reversal|Aktif|Tidak Aktif|Dormant|Blokir|Tutup|Lunas|Belum Lunas|Lengkap|Belum Lengkap)', 1);
