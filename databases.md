# Rancangan Database Sistem Arsip - MySQL (XAMPP)

Dokumen ini menjadi acuan resmi struktur database **MySQL / MariaDB (XAMPP)** untuk sistem arsip **Opsi B (OCR In-Memory, Zero Photo Storage)**. Seluruh tabel menggunakan engine `InnoDB` dengan charset `utf8mb4_unicode_ci` agar mendukung relasi Foreign Key ketat, kolom `JSON`, dan pencarian `FULLTEXT`.

---

## 1. Spesifikasi Lingkungan Database

| Parameter | Nilai Standar |
| :--- | :--- |
| **DBMS** | MySQL / MariaDB bawaan **XAMPP** |
| **Nama Database** | `db_arsip_scan` |
| **Storage Engine** | `InnoDB` (wajib agar Foreign Key & transaksi aktif) |
| **Charset & Collation** | `utf8mb4` / `utf8mb4_unicode_ci` |
| **Penyimpanan Foto** | **TIDAK ADA (0 byte)**, foto hanya diproses sementara di RAM laptop untuk OCR lalu dihapus |
| **Strategi Penghapusan** | **Soft Delete** (`status = 'DELETED'` + `deleted_at`) pada `perangkat_hp` dan `arsip_dokumen` |

---

## 2. Peta Primary Key (PK), Foreign Key (FK), & Relasi Antar Tabel

Bagian ini wajib dijadikan patokan setiap kali membuat migrasi, ORM model, atau query `JOIN`.

| No | Nama Tabel | Primary Key (PK) | Foreign Key (FK) → Referensi | Unique Key (UK) | Aturan Integritas (`ON UPDATE` / `ON DELETE`) |
| :-: | :--- | :--- | :--- | :--- | :--- |
| 1 | `admin` | `id` (`BIGINT UNSIGNED`) | *(tidak ada)* | `username` | Root entitas pengelola sistem |
| 2 | `perangkat_hp` | `id` (`BIGINT UNSIGNED`) | `status_updated_by_admin_id` → `admin(id)` | `auth_token_hash` | `ON UPDATE CASCADE`, `ON DELETE SET NULL` |
| 3 | `qr_pairing_token` | `id` (`BIGINT UNSIGNED`) | `created_by_admin_id` → `admin(id)`<br>`perangkat_id` → `perangkat_hp(id)` | `qr_token_hash` | Admin: `RESTRICT`<br>Perangkat: `SET NULL` |
| 4 | `log_perangkat_hp` | `id` (`BIGINT UNSIGNED`) | `perangkat_id` → `perangkat_hp(id)`<br>`admin_id` → `admin(id)` | *(tidak ada)* | Keduanya `RESTRICT` (audit trail tidak boleh yatim) |
| 5 | `lemari` | `id` (`BIGINT UNSIGNED`) | *(tidak ada)* | `kode_lemari` | Master lokasi tingkat 1 |
| 6 | `rak` | `id` (`BIGINT UNSIGNED`) | `lemari_id` → `lemari(id)` | `(lemari_id, kode_rak)` | `ON UPDATE CASCADE`, `ON DELETE RESTRICT` |
| 7 | `boks` | `id` (`BIGINT UNSIGNED`) | `rak_id` → `rak(id)` | `(rak_id, kode_boks)` | `ON UPDATE CASCADE`, `ON DELETE RESTRICT` |
| 8 | `bagian` | `id` (`BIGINT UNSIGNED`) | *(tidak ada)* | `kode_bagian` | Master bidang/unit kerja (CS, Teller, Pembiayaan, Ops) |
| 9 | `jenis_berkas` | `id` (`BIGINT UNSIGNED`) | `bagian_id` → `bagian(id)` | `(bagian_id, kode_berkas)`, `nama_tabel_fisik` | `ON UPDATE CASCADE`, `ON DELETE RESTRICT` (+ mencatat nama tabel fisik `arsip_cat_<slug>`) |
| 10 | `template_field_berkas` | `id` (`BIGINT UNSIGNED`) | `jenis_berkas_id` → `jenis_berkas(id)` | `(jenis_berkas_id, nama_field)` | `ON UPDATE CASCADE`, `ON DELETE CASCADE` |
| 11 | `arsip_dokumen` | `id` (`BIGINT UNSIGNED`) | `perangkat_id` → `perangkat_hp(id)` *(nullable untuk input manual Admin)*<br>`boks_id` → `boks(id)`<br>`bagian_id` → `bagian(id)` *(nullable)*<br>`jenis_berkas_id` → `jenis_berkas(id)` *(nullable)*<br>`verified_by_admin_id` → `admin(id)` *(nullable)* | *(tidak ada)* | Perangkat & Boks: `RESTRICT`<br>Bagian, Jenis Berkas, Admin: `SET NULL` |
| 12 | `log_verifikasi_arsip` | `id` (`BIGINT UNSIGNED`) | `arsip_id` → `arsip_dokumen(id)`<br>`admin_id` → `admin(id)` | *(tidak ada)* | Keduanya `RESTRICT` (menjaga riwayat verifikasi) |
| 13 | `master_field_preset` | `id` (`BIGINT UNSIGNED`) | *(tidak ada)* | `nama_field` | Kamus ceklis filter OCR buatan Admin (mulai kosong, bebas ditambah dari Portal Admin) |
| Dinamis | `arsip_cat_<slug>` | `id` (`BIGINT UNSIGNED`) | `arsip_id` → `arsip_dokumen(id)`<br>`boks_id` → `boks(id)` | `arsip_id` | Tabel fisik baru yang dibuat otomatis (`CREATE TABLE`) tiap kali Admin membuat kategori/jenis berkas baru |

> **Catatan Penting MySQL XAMPP:** Setiap kolom **Foreign Key** wajib memiliki tipe data **identik persis** dengan Primary Key referensinya (`BIGINT UNSIGNED`), agar tidak muncul error MySQL `#150 - Foreign key constraint is incorrectly formed`.

---

## 3. Referensi Filter & Metadata OCR Sementara per Bidang (Standar Perbankan Syariah / BSI)

Berdasarkan praktik kearsipan perbankan syariah (Customer Service, Teller, Pembiayaan, dan Operasional / Back Office), berikut daftar jenis berkas dan filter kolom OCR sementara yang siap dipakai dan dapat diubah/ditambah kapan saja lewat menu Master Data.

### A. Bidang `CS` (Customer Service)
| Kode Berkas | Nama Jenis Berkas | Filter Kolom OCR (`template_field_berkas`) |
| :--- | :--- | :--- |
| `CS-BUKA-REK` | Formulir Pembukaan Rekening (CIF) | `no_cif`, `no_rekening`, `nik`, `nama_nasabah`, `jenis_produk`, `akad_simpanan`, `tanggal_pembukaan` |
| `CS-SPECIMEN` | Kartu Contoh Tanda Tangan (Specimen) | `no_cif`, `no_rekening`, `nama_nasabah`, `tanggal_efektif` |
| `CS-UBAH-DATA` | Formulir Perubahan Data Nasabah | `no_cif`, `no_rekening`, `nama_nasabah`, `jenis_perubahan`, `tanggal_pengajuan` |
| `CS-ECHANNEL` | Formulir Layanan E-Channel / BYOND / ATM | `no_cif`, `no_rekening`, `nama_nasabah`, `jenis_layanan`, `no_kartu_masked`, `tanggal_pengajuan` |
| `CS-PENGADUAN` | Formulir Pengaduan / Penutupan Rekening | `no_tiket`, `no_rekening`, `nama_nasabah`, `jenis_permohonan`, `tanggal_dokumen` |

### B. Bidang `TELLER` (Teller & Transaksi Harian)
| Kode Berkas | Nama Jenis Berkas | Filter Kolom OCR (`template_field_berkas`) |
| :--- | :--- | :--- |
| `TLR-SETOR` | Slip Setoran Tunai | `no_rekening`, `nama_nasabah`, `nominal`, `nama_penyetor`, `no_referensi`, `tanggal_transaksi` |
| `TLR-TARIK` | Slip Penarikan Tunai | `no_rekening`, `nama_nasabah`, `nominal`, `no_identitas_penarik`, `no_referensi`, `tanggal_transaksi` |
| `TLR-TRANSFER` | Slip Pemindahbukuan / Transfer / Kliring | `rekening_asal`, `rekening_tujuan`, `bank_tujuan`, `nama_penerima`, `nominal`, `no_referensi`, `tanggal_transaksi` |
| `TLR-KAS-HARIAN` | Journal Sheet / Laporan Kas Harian (Cash Proof) | `kode_teller`, `nama_teller`, `tanggal_transaksi`, `total_kas_akhir`, `status_rekonsiliasi` |
| `TLR-VALAS` | Slip Transaksi Valas | `no_rekening`, `nama_nasabah`, `mata_uang`, `kurs`, `nominal_valas`, `nominal_idr`, `tanggal_transaksi` |

### C. Bidang `PEMBIAYAAN` (Pembiayaan / Financing & RFO)
| Kode Berkas | Nama Jenis Berkas | Filter Kolom OCR (`template_field_berkas`) |
| :--- | :--- | :--- |
| `FIN-APLIKASI` | Formulir Pengajuan Pembiayaan (Mitraguna / Griya / Oto / Mikro) | `no_aplikasi`, `no_cif`, `nik`, `nama_nasabah`, `produk_pembiayaan`, `plafon_pengajuan`, `tenor_bulan`, `tanggal_aplikasi` |
| `FIN-MEMO-KOMITE` | Memo Analisa & Persetujuan Komite | `no_memo`, `no_aplikasi`, `nama_nasabah`, `plafon_disetujui`, `margin_nisbah`, `tanggal_persetujuan` |
| `FIN-AKAD` | Akad Pembiayaan Syariah (Murabahah / Mudharabah / Musyarakah / Ijarah) | `no_akad`, `jenis_akad`, `no_cif`, `no_rekening_pembiayaan`, `nama_nasabah`, `plafon_pembiayaan`, `tanggal_akad`, `tanggal_jatuh_tempo` |
| `FIN-AGUNAN` | Dokumen Agunan / Jaminan (SHM / SHGB / BPKB / HT / Fidusia) | `no_register_agunan`, `jenis_agunan`, `no_sertifikat_bpkb`, `atas_nama`, `no_akad`, `nilai_taksasi` |
| `FIN-NOTARIS-ASURANSI` | Polis Asuransi Takaful & Akta Notaris | `no_polis_akta`, `nama_notaris_asuransi`, `no_akad`, `nama_nasabah`, `nilai_pertanggungan`, `tanggal_berlaku` |

### D. Bidang `OPS` (Operasional, Umum, & Kepatuhan)
| Kode Berkas | Nama Jenis Berkas | Filter Kolom OCR (`template_field_berkas`) |
| :--- | :--- | :--- |
| `OPS-SURAT` | Surat Masuk / Surat Keluar (Korespondensi) | `no_surat`, `jenis_surat`, `pengirim_tujuan`, `perihal`, `tanggal_surat` |
| `OPS-VOUCHER` | Voucher Biaya / Bukti Pembukuan Operasional | `no_voucher`, `kode_akun_gl`, `uraian_transaksi`, `nominal`, `tanggal_pembukuan` |
| `OPS-KONTRAK` | Kontrak Vendor / Sewa / Logistik Aset | `no_kontrak`, `nama_vendor`, `objek_kontrak`, `nilai_kontrak`, `tanggal_mulai`, `tanggal_berakhir` |
| `OPS-AUDIT-DPS` | Kertas Kerja Audit / Kepatuhan / Opini DPS | `no_dokumen`, `jenis_dokumen`, `unit_terkait`, `perihal`, `tanggal_terbit` |

### E. Mekanisme Mode **Custom** (Bagian Custom / Berkas Custom / Field Custom)
Agar petugas tidak terhambat ketika menemukan berkas di luar daftar di atas:
1. Jika memilih **Custom Bagian** → `arsip_dokumen.bagian_id = NULL` dan `arsip_dokumen.bagian_custom = "Nama Bagian Baru"`.
2. Jika memilih **Custom Jenis Berkas** → `arsip_dokumen.jenis_berkas_id = NULL` dan `arsip_dokumen.jenis_berkas_custom = "Nama Berkas Baru"`.
3. Seluruh kolom dinamis (baik hasil template maupun tambahan manual petugas) disimpan rapi pada kolom `arsip_dokumen.data_field_json` dalam format pasangan `{"nama_kolom": "nilai"}`.

---

## 4. Kamus Data Ringkas & Indeks Kinerja

### Indeks Pencarian Cepat (`arsip_dokumen`)
* **`idx_arsip_status_scanned (status, scanned_at)`** → Mempercepat antrean `PENDING` urut waktu masuk.
* **`idx_arsip_boks (boks_id)`** → Mempercepat pelacakan isi per boks fisik.
* **`idx_arsip_bagian_jenis (bagian_id, jenis_berkas_id)`** → Mempercepat filter kombinasi Bidang + Jenis Berkas.
* **`idx_arsip_nomor (nomor_dokumen)`** dan **`idx_arsip_cif_rek (nomor_cif, nomor_rekening)`** → Pencarian instan nomor CIF, nomor rekening, atau nomor akad/dokumen.
* **`FULLTEXT INDEX ft_arsip_search (nomor_dokumen, nomor_cif, nomor_rekening, judul_dokumen, nama_nasabah_pihak, raw_ocr_text)`** → Pencarian kata kunci bebas khusus data `APPROVED`.

---

## 5. Skema DDL Lengkap + Seed Data Siap Import ke phpMyAdmin (XAMPP)

```sql
CREATE DATABASE IF NOT EXISTS db_arsip_scan
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE db_arsip_scan;

-- =========================================================
-- 1. TABEL ADMIN
-- =========================================================
CREATE TABLE admin (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username        VARCHAR(100) NOT NULL UNIQUE,
    password_hash   VARCHAR(255) NOT NULL,
    nama_lengkap    VARCHAR(150) NOT NULL,
    role            ENUM('SUPER_ADMIN', 'ADMIN', 'VIEWER') NOT NULL DEFAULT 'ADMIN',
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================
-- 2. TABEL PERANGKAT HP, QR PAIRING, & LOG KONTROL
-- =========================================================
CREATE TABLE perangkat_hp (
    id                          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama_perangkat              VARCHAR(150) NOT NULL,
    tipe_os                     ENUM('ANDROID', 'IOS', 'OTHER') NOT NULL DEFAULT 'OTHER',
    device_identifier           VARCHAR(150) NOT NULL,
    auth_token_hash             VARCHAR(255) NULL UNIQUE,
    status                      ENUM('WAITING_APPROVAL', 'CONNECTED', 'REJECTED', 'DISCONNECTED', 'BLOCKED', 'DELETED')
                                NOT NULL DEFAULT 'WAITING_APPROVAL',
    last_ip_address             VARCHAR(45) NULL,
    requested_at                TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    approved_at                 TIMESTAMP NULL,
    last_seen_at                TIMESTAMP NULL,
    status_updated_by_admin_id  BIGINT UNSIGNED NULL,
    status_updated_at           TIMESTAMP NULL,
    deleted_at                  TIMESTAMP NULL,
    INDEX idx_perangkat_status (status),
    INDEX idx_perangkat_identifier (device_identifier),
    CONSTRAINT fk_perangkat_admin_upd
        FOREIGN KEY (status_updated_by_admin_id) REFERENCES admin(id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE qr_pairing_token (
    id                   BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    created_by_admin_id  BIGINT UNSIGNED NOT NULL,
    perangkat_id         BIGINT UNSIGNED NULL,
    qr_token_hash        VARCHAR(255) NOT NULL UNIQUE,
    status               ENUM('ACTIVE', 'CLAIMED', 'USED', 'EXPIRED', 'REVOKED') NOT NULL DEFAULT 'ACTIVE',
    expires_at           TIMESTAMP NOT NULL,
    used_at              TIMESTAMP NULL,
    created_at           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_qr_status_exp (status, expires_at),
    CONSTRAINT fk_qr_admin
        FOREIGN KEY (created_by_admin_id) REFERENCES admin(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_qr_perangkat
        FOREIGN KEY (perangkat_id) REFERENCES perangkat_hp(id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE log_perangkat_hp (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    perangkat_id    BIGINT UNSIGNED NOT NULL,
    admin_id        BIGINT UNSIGNED NOT NULL,
    aksi            ENUM('APPROVE', 'REJECT', 'DISCONNECT', 'BLOCK', 'UNBLOCK', 'DELETE') NOT NULL,
    keterangan      TEXT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_log_hp_device_time (perangkat_id, created_at),
    CONSTRAINT fk_log_hp_perangkat
        FOREIGN KEY (perangkat_id) REFERENCES perangkat_hp(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_log_hp_admin
        FOREIGN KEY (admin_id) REFERENCES admin(id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================
-- 3. TABEL LOKASI FISIK (LEMARI -> RAK -> BOKS)
-- =========================================================
CREATE TABLE lemari (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode_lemari  VARCHAR(50) NOT NULL UNIQUE,
    nama_lemari  VARCHAR(150) NOT NULL,
    ruangan      VARCHAR(150) NULL,
    keterangan   TEXT NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rak (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lemari_id   BIGINT UNSIGNED NOT NULL,
    kode_rak    VARCHAR(50) NOT NULL,
    nama_rak    VARCHAR(150) NOT NULL,
    keterangan  TEXT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_rak_per_lemari (lemari_id, kode_rak),
    CONSTRAINT fk_rak_lemari
        FOREIGN KEY (lemari_id) REFERENCES lemari(id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE boks (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    rak_id      BIGINT UNSIGNED NOT NULL,
    kode_boks   VARCHAR(50) NOT NULL,
    nama_boks   VARCHAR(150) NOT NULL,
    kapasitas   INT UNSIGNED NULL,
    keterangan  TEXT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_boks_per_rak (rak_id, kode_boks),
    CONSTRAINT fk_boks_rak
        FOREIGN KEY (rak_id) REFERENCES rak(id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================
-- 4. TABEL BAGIAN, JENIS BERKAS & TEMPLATE FILTER OCR
-- =========================================================
CREATE TABLE bagian (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode_bagian  VARCHAR(50) NOT NULL UNIQUE,
    nama_bagian  VARCHAR(150) NOT NULL,
    ikon_nama    VARCHAR(50) NOT NULL DEFAULT 'folder',
    is_active    TINYINT(1) NOT NULL DEFAULT 1,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE jenis_berkas (
    id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bagian_id         BIGINT UNSIGNED NOT NULL,
    kode_berkas       VARCHAR(50) NOT NULL,
    nama_berkas       VARCHAR(150) NOT NULL,
    nama_tabel_fisik  VARCHAR(64) NULL UNIQUE,
    deskripsi         TEXT NULL,
    is_active         TINYINT(1) NOT NULL DEFAULT 1,
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_berkas_per_bagian (bagian_id, kode_berkas),
    CONSTRAINT fk_jenis_bagian
        FOREIGN KEY (bagian_id) REFERENCES bagian(id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE master_field_preset (
    id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama_field        VARCHAR(64) NOT NULL UNIQUE,
    label_field       VARCHAR(150) NOT NULL,
    tipe_data         ENUM('TEXT', 'TEXT_UPPER', 'ALPHANUMERIC', 'NUMBER', 'CURRENCY', 'DATE') NOT NULL DEFAULT 'TEXT',
    regex_pattern     VARCHAR(255) NULL,
    kata_kunci_label  VARCHAR(150) NULL,
    is_active         TINYINT(1) NOT NULL DEFAULT 1,
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE template_field_berkas (
    id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    jenis_berkas_id   BIGINT UNSIGNED NOT NULL,
    nama_field        VARCHAR(100) NOT NULL,
    label_field       VARCHAR(150) NOT NULL,
    tipe_data         ENUM('TEXT', 'TEXT_UPPER', 'ALPHANUMERIC', 'NUMBER', 'CURRENCY', 'DATE') NOT NULL DEFAULT 'TEXT',
    regex_pattern     VARCHAR(255) NULL,
    kata_kunci_label  VARCHAR(150) NULL,
    is_required       TINYINT(1) NOT NULL DEFAULT 0,
    show_in_summary   TINYINT(1) NOT NULL DEFAULT 1,
    urutan            INT UNSIGNED NOT NULL DEFAULT 1,
    UNIQUE KEY uq_field_per_berkas (jenis_berkas_id, nama_field),
    CONSTRAINT fk_template_jenis_berkas
        FOREIGN KEY (jenis_berkas_id) REFERENCES jenis_berkas(id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================
-- 5. TABEL ARSIP DOKUMEN (ZERO PHOTO) & LOG VERIFIKASI
-- =========================================================
CREATE TABLE arsip_dokumen (
    id                    BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    perangkat_id          BIGINT UNSIGNED NULL,
    boks_id               BIGINT UNSIGNED NOT NULL,
    bagian_id             BIGINT UNSIGNED NULL,
    bagian_custom         VARCHAR(150) NULL,
    jenis_berkas_id       BIGINT UNSIGNED NULL,
    jenis_berkas_custom   VARCHAR(150) NULL,
    verified_by_admin_id  BIGINT UNSIGNED NULL,
    nomor_dokumen         VARCHAR(150) NULL,
    nomor_cif             VARCHAR(30) NULL,
    nomor_rekening        VARCHAR(40) NULL,
    judul_dokumen         VARCHAR(255) NOT NULL,
    nama_nasabah_pihak    VARCHAR(200) NULL,
    tanggal_dokumen       DATE NULL,
    data_field_json       JSON NULL,
    raw_ocr_text          TEXT NULL,
    is_koreksi_petugas    TINYINT(1) NOT NULL DEFAULT 0,
    status                ENUM('PENDING', 'APPROVED', 'DELETED') NOT NULL DEFAULT 'PENDING',
    catatan_verifikasi    TEXT NULL,
    scanned_at            TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    verified_at           TIMESTAMP NULL,
    updated_at            TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at            TIMESTAMP NULL,

    INDEX idx_arsip_status_scanned (status, scanned_at),
    INDEX idx_arsip_boks (boks_id),
    INDEX idx_arsip_bagian_jenis (bagian_id, jenis_berkas_id),
    INDEX idx_arsip_nomor (nomor_dokumen),
    INDEX idx_arsip_cif_rek (nomor_cif, nomor_rekening),
    FULLTEXT INDEX ft_arsip_search (nomor_dokumen, nomor_cif, nomor_rekening, judul_dokumen, nama_nasabah_pihak, raw_ocr_text),

    CONSTRAINT fk_arsip_perangkat
        FOREIGN KEY (perangkat_id) REFERENCES perangkat_hp(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_arsip_boks
        FOREIGN KEY (boks_id) REFERENCES boks(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_arsip_bagian
        FOREIGN KEY (bagian_id) REFERENCES bagian(id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_arsip_jenis_berkas
        FOREIGN KEY (jenis_berkas_id) REFERENCES jenis_berkas(id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_arsip_admin
        FOREIGN KEY (verified_by_admin_id) REFERENCES admin(id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE log_verifikasi_arsip (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    arsip_id      BIGINT UNSIGNED NOT NULL,
    admin_id      BIGINT UNSIGNED NOT NULL,
    aksi          ENUM('EDIT_DATA', 'EDIT_LOKASI', 'APPROVE', 'DELETE') NOT NULL,
    data_sebelum  JSON NULL,
    data_sesudah  JSON NULL,
    catatan       TEXT NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_log_verif_arsip (arsip_id, created_at),
    CONSTRAINT fk_log_verif_arsip
        FOREIGN KEY (arsip_id) REFERENCES arsip_dokumen(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_log_verif_admin
        FOREIGN KEY (admin_id) REFERENCES admin(id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================
-- 6. SEED DATA SEMENTARA (STANDAR PERBANKAN SYARIAH / BSI)
-- =========================================================
INSERT INTO lemari (kode_lemari, nama_lemari, ruangan) VALUES
('L-01', 'Lemari Arsip Utama 01', 'Ruang Arsip Lt. 1'),
('L-02', 'Lemari Arsip Pembiayaan 02', 'Strong Room Lt. 1');

INSERT INTO rak (lemari_id, kode_rak, nama_rak) VALUES
(1, 'R-01', 'Rak Atas 01'),
(1, 'R-02', 'Rak Tengah 02'),
(2, 'R-01', 'Rak Akad & Agunan 01');

INSERT INTO boks (rak_id, kode_boks, nama_boks, kapasitas) VALUES
(1, 'B-01', 'Boks CS 2026 - 01', 200),
(2, 'B-01', 'Boks Teller Harian 01', 300),
(3, 'B-01', 'Boks Akad Pembiayaan 01', 150);

INSERT INTO bagian (kode_bagian, nama_bagian, ikon_nama) VALUES
('CS', 'Customer Service', 'headset'),
('TELLER', 'Teller', 'banknote'),
('PEMBIAYAAN', 'Pembiayaan / RFO', 'file-signature'),
('OPS', 'Operasional & Umum', 'building-2');

-- Jenis Berkas per Bidang
INSERT INTO jenis_berkas (bagian_id, kode_berkas, nama_berkas, deskripsi) VALUES
-- 1. Customer Service (id 1-5)
(1, 'CS-BUKA-REK', 'Formulir Pembukaan Rekening (CIF)', 'Pembukaan rekening tabungan/giro Wadiah atau Mudharabah'),
(1, 'CS-SPECIMEN', 'Kartu Contoh Tanda Tangan (Specimen)', 'Kartu tanda tangan resmi verifikasi nasabah'),
(1, 'CS-UBAH-DATA', 'Formulir Perubahan Data Nasabah', 'Pengkinian alamat, nomor HP, atau profil nasabah'),
(1, 'CS-ECHANNEL', 'Formulir Layanan E-Channel / BYOND / ATM', 'Aktivasi, penggantian kartu ATM, atau reset layanan digital'),
(1, 'CS-PENGADUAN', 'Formulir Pengaduan / Penutupan Rekening', 'Klaim transaksi, keluhan nasabah, atau penutupan rekening'),
-- 2. Teller (id 6-10)
(2, 'TLR-SETOR', 'Slip Setoran Tunai', 'Warkat transaksi setoran uang tunai'),
(2, 'TLR-TARIK', 'Slip Penarikan Tunai', 'Warkat transaksi penarikan uang tunai'),
(2, 'TLR-TRANSFER', 'Slip Pemindahbukuan / Transfer', 'Instruksi transfer antar rekening, antar bank, atau kliring'),
(2, 'TLR-KAS-HARIAN', 'Journal Sheet / Laporan Kas Harian', 'Rekonsiliasi transaksi harian dan posisi kas teller'),
(2, 'TLR-VALAS', 'Slip Transaksi Valas', 'Bukti jual beli mata uang asing'),
-- 3. Pembiayaan (id 11-15)
(3, 'FIN-APLIKASI', 'Formulir Pengajuan Pembiayaan', 'Permohonan pembiayaan Mitraguna, Griya, Oto, atau Mikro'),
(3, 'FIN-MEMO-KOMITE', 'Memo Analisa & Persetujuan Komite', 'Nota analisa pembiayaan dan keputusan komite'),
(3, 'FIN-AKAD', 'Akad Pembiayaan Syariah', 'Naskah akad Murabahah, Mudharabah, Musyarakah, atau Ijarah'),
(3, 'FIN-AGUNAN', 'Dokumen Agunan / Jaminan', 'Sertifikat SHM/SHGB, BPKB, Hak Tanggungan, atau Fidusia'),
(3, 'FIN-NOTARIS-ASURANSI', 'Polis Asuransi Takaful & Akta Notaris', 'Bukti penutupan asuransi pembiayaan dan pengikatan notaris'),
-- 4. Operasional (id 16-19)
(4, 'OPS-SURAT', 'Surat Masuk / Surat Keluar', 'Arsip korespondensi internal maupun eksternal'),
(4, 'OPS-VOUCHER', 'Voucher Biaya / Pembukuan Operasional', 'Bukti pengeluaran biaya dan jurnal pembukuan cabang'),
(4, 'OPS-KONTRAK', 'Kontrak Vendor / Sewa / Logistik', 'Perjanjian sewa gedung, pengadaan, atau pemeliharaan aset'),
(4, 'OPS-AUDIT-DPS', 'Kertas Kerja Audit / Kepatuhan / Opini DPS', 'Dokumen pemeriksaan audit dan pedoman kepatuhan syariah');

-- Template Filter OCR Sementara (Contoh Utama tiap Bidang)
INSERT INTO template_field_berkas (jenis_berkas_id, nama_field, label_field, tipe_data, regex_pattern, kata_kunci_label, is_required, urutan) VALUES
-- CS-BUKA-REK (id 1)
(1, 'no_cif', 'Nomor CIF', 'NUMBER', '\\b\\d{6,12}\\b', 'CIF', 1, 1),
(1, 'no_rekening', 'Nomor Rekening', 'NUMBER', '\\b\\d{10,16}\\b', 'No. Rekening', 1, 2),
(1, 'nik', 'NIK / No. KTP', 'NUMBER', '\\b\\d{16}\\b', 'NIK', 1, 3),
(1, 'nama_nasabah', 'Nama Lengkap Nasabah', 'TEXT', NULL, 'Nama', 1, 4),
(1, 'jenis_produk', 'Produk Simpanan', 'TEXT', NULL, 'Produk', 0, 5),
(1, 'akad_simpanan', 'Akad (Wadiah / Mudharabah)', 'TEXT', '(Wadiah|Mudharabah)', 'Akad', 0, 6),
(1, 'tanggal_pembukaan', 'Tanggal Pembukaan', 'DATE', '\\b\\d{2}[/-]\\d{2}[/-]\\d{4}\\b', 'Tanggal', 1, 7),

-- CS-ECHANNEL (id 4)
(4, 'no_cif', 'Nomor CIF', 'NUMBER', '\\b\\d{6,12}\\b', 'CIF', 0, 1),
(4, 'no_rekening', 'Nomor Rekening', 'NUMBER', '\\b\\d{10,16}\\b', 'No. Rekening', 1, 2),
(4, 'nama_nasabah', 'Nama Nasabah', 'TEXT', NULL, 'Nama', 1, 3),
(4, 'jenis_layanan', 'Jenis Layanan (BYOND / ATM)', 'TEXT', NULL, 'Layanan', 1, 4),
(4, 'tanggal_pengajuan', 'Tanggal Pengajuan', 'DATE', '\\b\\d{2}[/-]\\d{2}[/-]\\d{4}\\b', 'Tanggal', 1, 5),

-- TLR-SETOR (id 6)
(6, 'no_rekening', 'Nomor Rekening Tujuan', 'NUMBER', '\\b\\d{10,16}\\b', 'No. Rek', 1, 1),
(6, 'nama_nasabah', 'Nama Pemilik Rekening', 'TEXT', NULL, 'Nama', 1, 2),
(6, 'nominal', 'Nominal Setoran (Rp)', 'CURRENCY', 'Rp\\s?[\\d.,]+', 'Jumlah', 1, 3),
(6, 'nama_penyetor', 'Nama Penyetor', 'TEXT', NULL, 'Penyetor', 0, 4),
(6, 'no_referensi', 'Nomor Referensi / Validasi', 'TEXT', NULL, 'Ref', 0, 5),
(6, 'tanggal_transaksi', 'Tanggal Transaksi', 'DATE', '\\b\\d{2}[/-]\\d{2}[/-]\\d{4}\\b', 'Tanggal', 1, 6),

-- TLR-TARIK (id 7)
(7, 'no_rekening', 'Nomor Rekening', 'NUMBER', '\\b\\d{10,16}\\b', 'No. Rek', 1, 1),
(7, 'nama_nasabah', 'Nama Nasabah', 'TEXT', NULL, 'Nama', 1, 2),
(7, 'nominal', 'Nominal Penarikan (Rp)', 'CURRENCY', 'Rp\\s?[\\d.,]+', 'Jumlah', 1, 3),
(7, 'no_referensi', 'Nomor Referensi / Validasi', 'TEXT', NULL, 'Ref', 0, 4),
(7, 'tanggal_transaksi', 'Tanggal Transaksi', 'DATE', '\\b\\d{2}[/-]\\d{2}[/-]\\d{4}\\b', 'Tanggal', 1, 5),

-- TLR-TRANSFER (id 8)
(8, 'rekening_asal', 'Rekening Asal', 'NUMBER', '\\b\\d{10,16}\\b', 'Dari Rek', 1, 1),
(8, 'rekening_tujuan', 'Rekening Tujuan', 'NUMBER', '\\b\\d{10,16}\\b', 'Ke Rek', 1, 2),
(8, 'bank_tujuan', 'Bank Tujuan', 'TEXT', NULL, 'Bank', 0, 3),
(8, 'nama_penerima', 'Nama Penerima', 'TEXT', NULL, 'Penerima', 1, 4),
(8, 'nominal', 'Nominal Transfer (Rp)', 'CURRENCY', 'Rp\\s?[\\d.,]+', 'Jumlah', 1, 5),
(8, 'tanggal_transaksi', 'Tanggal Transaksi', 'DATE', '\\b\\d{2}[/-]\\d{2}[/-]\\d{4}\\b', 'Tanggal', 1, 6),

-- FIN-AKAD (id 13)
(13, 'no_akad', 'Nomor Akad Pembiayaan', 'TEXT', NULL, 'No. Akad', 1, 1),
(13, 'jenis_akad', 'Skema Akad Syariah', 'TEXT', '(Murabahah|Mudharabah|Musyarakah|Ijarah|Qardh)', 'Akad', 1, 2),
(13, 'no_cif', 'Nomor CIF', 'NUMBER', '\\b\\d{6,12}\\b', 'CIF', 1, 3),
(13, 'nama_nasabah', 'Nama Nasabah / Debitur', 'TEXT', NULL, 'Nama', 1, 4),
(13, 'plafon_pembiayaan', 'Plafon Pembiayaan (Rp)', 'CURRENCY', 'Rp\\s?[\\d.,]+', 'Plafon', 1, 5),
(13, 'tanggal_akad', 'Tanggal Akad', 'DATE', '\\b\\d{2}[/-]\\d{2}[/-]\\d{4}\\b', 'Tanggal Akad', 1, 6),
(13, 'tanggal_jatuh_tempo', 'Tanggal Jatuh Tempo', 'DATE', '\\b\\d{2}[/-]\\d{2}[/-]\\d{4}\\b', 'Jatuh Tempo', 0, 7),

-- FIN-AGUNAN (id 14)
(14, 'no_register_agunan', 'Nomor Register Agunan', 'TEXT', NULL, 'No. Register', 1, 1),
(14, 'jenis_agunan', 'Jenis Agunan (SHM/SHGB/BPKB)', 'TEXT', '(SHM|SHGB|BPKB|AJB|Fidusia|HT)', 'Jenis Agunan', 1, 2),
(14, 'no_sertifikat_bpkb', 'Nomor Sertifikat / BPKB', 'TEXT', NULL, 'No. Sertifikat', 1, 3),
(14, 'atas_nama', 'Atas Nama Pemilik', 'TEXT', NULL, 'Atas Nama', 1, 4),
(14, 'no_akad', 'Nomor Akad Terkait', 'TEXT', NULL, 'No. Akad', 0, 5),

-- OPS-SURAT (id 16)
(16, 'no_surat', 'Nomor Surat', 'TEXT', NULL, 'Nomor', 1, 1),
(16, 'jenis_surat', 'Jenis (Masuk / Keluar)', 'TEXT', '(Masuk|Keluar)', 'Jenis', 1, 2),
(16, 'pengirim_tujuan', 'Pengirim / Tujuan', 'TEXT', NULL, 'Kepada', 1, 3),
(16, 'perihal', 'Perihal Surat', 'TEXT', NULL, 'Perihal', 1, 4),
(16, 'tanggal_surat', 'Tanggal Surat', 'DATE', '\\b\\d{2}[/-]\\d{2}[/-]\\d{4}\\b', 'Tanggal', 1, 5),

-- OPS-VOUCHER (id 17)
(17, 'no_voucher', 'Nomor Voucher', 'TEXT', NULL, 'No. Voucher', 1, 1),
(17, 'kode_akun_gl', 'Kode Akun GL', 'TEXT', NULL, 'GL', 0, 2),
(17, 'uraian_transaksi', 'Uraian Biaya / Pembukuan', 'TEXT', NULL, 'Uraian', 1, 3),
(17, 'nominal', 'Nominal (Rp)', 'CURRENCY', 'Rp\\s?[\\d.,]+', 'Jumlah', 1, 4),
(17, 'tanggal_pembukuan', 'Tanggal Pembukuan', 'DATE', '\\b\\d{2}[/-]\\d{2}[/-]\\d{4}\\b', 'Tanggal', 1, 5);
```

---

## 6. Contoh Query Operasional Utama

### A. Pencarian Arsip `APPROVED` + Alamat Fisik Lengkap
```sql
SELECT
    a.id,
    a.judul_dokumen,
    a.nomor_dokumen,
    a.nomor_cif,
    a.nomor_rekening,
    a.nama_nasabah_pihak,
    COALESCE(bg.nama_bagian, a.bagian_custom) AS bagian,
    COALESCE(jb.nama_berkas, a.jenis_berkas_custom) AS jenis_berkas,
    CONCAT(l.kode_lemari, ' > ', r.kode_rak, ' > ', b.kode_boks) AS lokasi_fisik,
    l.ruangan,
    a.data_field_json,
    a.verified_at
FROM arsip_dokumen a
INNER JOIN boks b ON b.id = a.boks_id
INNER JOIN rak r ON r.id = b.rak_id
INNER JOIN lemari l ON l.id = r.lemari_id
LEFT JOIN bagian bg ON bg.id = a.bagian_id
LEFT JOIN jenis_berkas jb ON jb.id = a.jenis_berkas_id
WHERE a.status = 'APPROVED'
  AND MATCH(a.nomor_dokumen, a.nomor_cif, a.nomor_rekening, a.judul_dokumen, a.nama_nasabah_pihak, a.raw_ocr_text)
      AGAINST (? IN BOOLEAN MODE)
ORDER BY a.verified_at DESC
LIMIT 50;
```

### B. Validasi Token Perangkat HP (Wajib di Setiap Request Scanner & OCR)
```sql
SELECT id, nama_perangkat, status
FROM perangkat_hp
WHERE auth_token_hash = ?
  AND status = 'CONNECTED'
  AND deleted_at IS NULL
LIMIT 1;
```
