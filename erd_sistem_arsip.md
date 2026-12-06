# ERD Sistem Arsip - Opsi B (OCR In-Memory Zero Photo) & MySQL XAMPP

Entity-Relationship Diagram (ERD) versi terbaru ini disesuaikan dengan [plan.md](file:///d:/VC/arsip/plan.md) menggunakan **MySQL / MariaDB (XAMPP)** dengan pembaruan utama:

1. **QR Pairing + Admin Approval:** Perangkat HP yang memindai QR masuk status `WAITING_APPROVAL` terlebih dahulu sebelum disetujui Admin menjadi `CONNECTED`.
2. **Bagian, Jenis Berkas, Template Filter OCR, & Opsi Custom:** Mendukung pilihan dinamis (*Customer Service, Teller, dll.*), jenis berkas per bagian, pola ekstraksi OCR otomatis (`TEMPLATE_FIELD_BERKAS`), serta input bebas **Custom**.
3. **Zero Photo Storage (Opsi B):** Foto hanya diproses sementara di RAM laptop untuk OCR lalu langsung dihapus, sehingga `ARSIP_DOKUMEN` tidak menyimpan file/path gambar, murni teks, field JSON, dan lokasi fisik.

---

## 1. Diagram ERD (Mermaid)

```mermaid
erDiagram
    ADMIN ||--o{ QR_PAIRING_TOKEN : "membuat"
    PERANGKAT_HP |o--o{ QR_PAIRING_TOKEN : "ditautkan_via"
    ADMIN |o--o{ PERANGKAT_HP : "memperbarui_status"
    PERANGKAT_HP ||--o{ LOG_PERANGKAT_HP : "memiliki_riwayat"
    ADMIN ||--o{ LOG_PERANGKAT_HP : "melakukan_kontrol"

    LEMARI ||--o{ RAK : "berisi"
    RAK ||--o{ BOKS : "berisi"
    BOKS ||--o{ ARSIP_DOKUMEN : "menyimpan"

    BAGIAN ||--o{ JENIS_BERKAS : "memiliki"
    JENIS_BERKAS ||--o{ TEMPLATE_FIELD_BERKAS : "mengatur_filter_ocr"
    BAGIAN |o--o{ ARSIP_DOKUMEN : "mengelompokkan"
    JENIS_BERKAS |o--o{ ARSIP_DOKUMEN : "mengklasifikasikan"

    PERANGKAT_HP ||--o{ ARSIP_DOKUMEN : "memindai"
    ADMIN |o--o{ ARSIP_DOKUMEN : "memverifikasi"
    ARSIP_DOKUMEN ||--o{ LOG_VERIFIKASI_ARSIP : "memiliki_riwayat"
    ADMIN ||--o{ LOG_VERIFIKASI_ARSIP : "mencatat_verifikasi"

    ADMIN {
        bigint id PK "ID unik admin"
        varchar username UK "Username login web lokal"
        varchar password_hash "Hash password"
        varchar nama_lengkap "Nama lengkap admin"
        varchar role "SUPER_ADMIN | ADMIN | VIEWER"
        boolean is_active "Status aktif akun"
        timestamp created_at "Waktu dibuat"
        timestamp updated_at "Waktu diperbarui"
    }

    QR_PAIRING_TOKEN {
        bigint id PK "ID sesi QR"
        bigint created_by_admin_id FK "Admin pembuat QR"
        bigint perangkat_id FK "Nullable, terisi saat HP request pairing"
        varchar qr_token_hash UK "Hash kode pairing sekali pakai"
        varchar status "ACTIVE | CLAIMED | USED | EXPIRED | REVOKED"
        timestamp expires_at "Batas kedaluwarsa QR 2-5 menit"
        timestamp used_at "Waktu dipindai HP"
        timestamp created_at "Waktu dibuat"
    }

    PERANGKAT_HP {
        bigint id PK "ID unik perangkat HP"
        varchar nama_perangkat "Label petugas misal HP Teller 1 Budi"
        varchar tipe_os "ANDROID | IOS | OTHER"
        varchar device_identifier "UUID browser atau fingerprint HP"
        varchar auth_token_hash UK "Nullable sebelum approved, hash token aktif"
        varchar status "WAITING_APPROVAL | CONNECTED | REJECTED | DISCONNECTED | BLOCKED | DELETED"
        varchar last_ip_address "IP terakhir HP"
        timestamp requested_at "Waktu scan QR dan minta izin"
        timestamp approved_at "Waktu disetujui Admin"
        timestamp last_seen_at "Aktivitas terakhir HP"
        bigint status_updated_by_admin_id FK "Admin pengubah status terakhir"
        timestamp status_updated_at "Waktu perubahan status"
        timestamp deleted_at "Soft delete agar riwayat arsip terjaga"
    }

    LOG_PERANGKAT_HP {
        bigint id PK "ID log kontrol HP"
        bigint perangkat_id FK "Perangkat HP terkait"
        bigint admin_id FK "Admin pelaku aksi"
        varchar aksi "APPROVE | REJECT | DISCONNECT | BLOCK | UNBLOCK | DELETE"
        text keterangan "Alasan atau catatan aksi"
        timestamp created_at "Waktu aksi"
    }

    LEMARI {
        bigint id PK "ID unik lemari"
        varchar kode_lemari UK "Contoh: L-01"
        varchar nama_lemari "Nama atau label lemari"
        varchar ruangan "Lokasi ruangan fisik"
        text keterangan "Catatan opsional"
        timestamp created_at "Waktu dibuat"
    }

    RAK {
        bigint id PK "ID unik rak"
        bigint lemari_id FK "Relasi ke tabel LEMARI"
        varchar kode_rak "Unik per lemari, contoh: R-01"
        varchar nama_rak "Label rak"
        text keterangan "Catatan opsional"
        timestamp created_at "Waktu dibuat"
    }

    BOKS {
        bigint id PK "ID unik boks"
        bigint rak_id FK "Relasi ke tabel RAK"
        varchar kode_boks "Unik per rak, contoh: B-01"
        varchar nama_boks "Label boks"
        int kapasitas "Estimasi kapasitas dokumen"
        text keterangan "Catatan opsional"
        timestamp created_at "Waktu dibuat"
    }

    BAGIAN {
        bigint id PK "ID unik bagian atau divisi"
        varchar kode_bagian UK "Contoh: CS, TELLER, PEMBIAYAAN, OPS"
        varchar nama_bagian "Contoh: Customer Service, Teller"
        varchar ikon_nama "Nama ikon Lucide UI"
        boolean is_active "Status tampil di dropdown HP"
        timestamp created_at "Waktu dibuat"
    }

    JENIS_BERKAS {
        bigint id PK "ID unik jenis berkas"
        bigint bagian_id FK "Relasi ke tabel BAGIAN"
        varchar kode_berkas "Unik per bagian, misal: CS-BUKA-REK"
        varchar nama_berkas "Contoh: Pembukaan Rekening, Slip Setoran"
        text deskripsi "Keterangan jenis berkas"
        boolean is_active "Status tampil di dropdown HP"
        timestamp created_at "Waktu dibuat"
    }

    TEMPLATE_FIELD_BERKAS {
        bigint id PK "ID field filter OCR"
        bigint jenis_berkas_id FK "Relasi ke tabel JENIS_BERKAS"
        varchar nama_field "Key JSON misal: no_rekening, nominal"
        varchar label_field "Label UI HP misal: No. Rekening"
        varchar tipe_data "TEXT | NUMBER | CURRENCY | DATE"
        varchar regex_pattern "Pola ekstraksi otomatis dari hasil OCR"
        varchar kata_kunci_label "Kata pemicu sebelum nilai misal: No. Rek"
        boolean is_required "Wajib diisi sebelum kirim"
        int urutan "Urutan tampil kolom di layar HP"
    }

    ARSIP_DOKUMEN {
        bigint id PK "ID unik arsip dokumen"
        bigint perangkat_id FK "HP yang melakukan scan"
        bigint boks_id FK "Lokasi fisik Boks, Rak, Lemari"
        bigint bagian_id FK "Nullable jika petugas pakai bagian custom"
        varchar bagian_custom "Diisi jika pilih opsi Custom Bagian"
        bigint jenis_berkas_id FK "Nullable jika petugas pakai jenis berkas custom"
        varchar jenis_berkas_custom "Diisi jika pilih opsi Custom Jenis Berkas"
        bigint verified_by_admin_id FK "Nullable, terisi saat verifikasi admin"
        varchar nomor_dokumen "Nomor dokumen atau akad utama"
        varchar nomor_cif "Nomor CIF nasabah terindeks"
        varchar nomor_rekening "Nomor rekening terindeks"
        varchar judul_dokumen "Judul atau ringkasan berkas"
        varchar nama_nasabah_pihak "Nama nasabah atau pihak terkait"
        date tanggal_dokumen "Tanggal pada dokumen"
        json data_field_json "Hasil field dinamis template maupun custom"
        text raw_ocr_text "Teks mentah OCR dari RAM untuk FULLTEXT search"
        boolean is_koreksi_petugas "True jika teks dikoreksi manual di HP"
        varchar status "PENDING | APPROVED | DELETED"
        text catatan_verifikasi "Catatan admin saat verifikasi"
        timestamp scanned_at "Waktu kirim dari HP"
        timestamp verified_at "Waktu disetujui admin"
        timestamp updated_at "Waktu pembaruan terakhir"
        timestamp deleted_at "Soft delete jika dihapus saat verifikasi"
    }

    LOG_VERIFIKASI_ARSIP {
        bigint id PK "ID log verifikasi"
        bigint arsip_id FK "Arsip dokumen terkait"
        bigint admin_id FK "Admin yang memverifikasi"
        varchar aksi "EDIT_DATA | EDIT_LOKASI | APPROVE | DELETE"
        json data_sebelum "Snapshot nilai sebelum diubah"
        json data_sesudah "Snapshot nilai sesudah diubah"
        text catatan "Catatan perubahan"
        timestamp created_at "Waktu aksi"
    }
```

---

## 2. Skema SQL Siap Import ke MySQL / MariaDB (XAMPP)

Anda dapat langsung menyalin atau mengimpor skema berikut melalui tab **SQL** di **phpMyAdmin (XAMPP)**.

```sql
CREATE DATABASE IF NOT EXISTS db_arsip_scan
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE db_arsip_scan;

-- =========================================================
-- 1. ADMIN (Pengelola Web Lokal di Laptop)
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
-- 2. PERANGKAT HP, QR PAIRING & LOG KONTROL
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
-- 3. LOKASI FISIK ARSIP (LEMARI -> RAK -> BOKS)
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
-- 4. BAGIAN, JENIS BERKAS & TEMPLATE FILTER OCR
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
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bagian_id    BIGINT UNSIGNED NOT NULL,
    kode_berkas  VARCHAR(50) NOT NULL,
    nama_berkas  VARCHAR(150) NOT NULL,
    deskripsi    TEXT NULL,
    is_active    TINYINT(1) NOT NULL DEFAULT 1,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_berkas_per_bagian (bagian_id, kode_berkas),
    CONSTRAINT fk_jenis_bagian
        FOREIGN KEY (bagian_id) REFERENCES bagian(id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE template_field_berkas (
    id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    jenis_berkas_id   BIGINT UNSIGNED NOT NULL,
    nama_field        VARCHAR(100) NOT NULL,
    label_field       VARCHAR(150) NOT NULL,
    tipe_data         ENUM('TEXT', 'NUMBER', 'CURRENCY', 'DATE') NOT NULL DEFAULT 'TEXT',
    regex_pattern     VARCHAR(255) NULL,
    kata_kunci_label  VARCHAR(150) NULL,
    is_required       TINYINT(1) NOT NULL DEFAULT 0,
    urutan            INT UNSIGNED NOT NULL DEFAULT 1,
    UNIQUE KEY uq_field_per_berkas (jenis_berkas_id, nama_field),
    CONSTRAINT fk_template_jenis_berkas
        FOREIGN KEY (jenis_berkas_id) REFERENCES jenis_berkas(id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================
-- 5. ARSIP DOKUMEN (ZERO PHOTO STORAGE) & LOG VERIFIKASI
-- =========================================================
CREATE TABLE arsip_dokumen (
    id                    BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    perangkat_id          BIGINT UNSIGNED NOT NULL,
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
-- 6. CONTOH SEED DATA AWAL (Customer Service & Teller)
-- =========================================================
INSERT INTO bagian (kode_bagian, nama_bagian) VALUES
('CS', 'Customer Service'),
('TELLER', 'Teller'),
('KREDIT', 'Kredit / Pinjaman'),
('OPS', 'Operasional / Back Office');

INSERT INTO jenis_berkas (bagian_id, kode_berkas, nama_berkas, deskripsi) VALUES
(1, 'CS-BUKA-REK', 'Formulir Pembukaan Rekening', 'Berkas pembukaan rekening baru nasabah'),
(1, 'CS-GANTI-KARTU', 'Formulir Penggantian Kartu / Buku', 'Penggantian ATM atau buku tabungan hilang/rusak'),
(1, 'CS-PENGADUAN', 'Formulir Pengaduan Nasabah', 'Laporan keluhan atau klaim transaksi nasabah'),
(2, 'TLR-SETOR', 'Slip Setoran Tunai', 'Bukti transaksi setoran tunai nasabah'),
(2, 'TLR-TARIK', 'Slip Penarikan Tunai', 'Bukti transaksi penarikan tunai nasabah'),
(2, 'TLR-TRANSFER', 'Slip Transfer / Pemindahbukuan', 'Bukti transfer antar rekening atau kliring');

INSERT INTO template_field_berkas (jenis_berkas_id, nama_field, label_field, tipe_data, kata_kunci_label, is_required, urutan) VALUES
-- Template Pembukaan Rekening (CS)
(1, 'cif', 'Nomor CIF', 'NUMBER', 'CIF', 0, 1),
(1, 'no_rekening', 'Nomor Rekening', 'NUMBER', 'No. Rekening', 1, 2),
(1, 'nik', 'NIK / No. KTP', 'NUMBER', 'NIK', 1, 3),
(1, 'nama_nasabah', 'Nama Lengkap Nasabah', 'TEXT', 'Nama', 1, 4),
(1, 'jenis_produk', 'Produk Tabungan', 'TEXT', 'Produk', 0, 5),
-- Template Slip Setoran Tunai (Teller)
(4, 'no_rekening', 'Nomor Rekening Tujuan', 'NUMBER', 'No. Rek', 1, 1),
(4, 'nama_nasabah', 'Nama Pemilik Rekening', 'TEXT', 'Nama', 1, 2),
(4, 'nominal', 'Nominal Setoran', 'CURRENCY', 'Jumlah', 1, 3),
(4, 'tanggal_transaksi', 'Tanggal Transaksi', 'DATE', 'Tanggal', 1, 4),
(4, 'nama_penyetor', 'Nama Penyetor', 'TEXT', 'Penyetor', 0, 5);
```
