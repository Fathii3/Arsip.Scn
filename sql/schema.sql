-- skema database mysql/mariadb buat arsipscan (tanpa simpan foto)
-- 13 tabel utama + tabel kategori dinamis arsip_cat_<slug>

CREATE DATABASE IF NOT EXISTS db_arsip_scan
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE db_arsip_scan;

-- 1. akun admin
CREATE TABLE IF NOT EXISTS admin (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username        VARCHAR(100) NOT NULL UNIQUE,
    password_hash   VARCHAR(255) NOT NULL,
    nama_lengkap    VARCHAR(150) NOT NULL,
    role            ENUM('SUPER_ADMIN', 'ADMIN', 'VIEWER') NOT NULL DEFAULT 'ADMIN',
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. perangkat hp, kode qr pairing, & riwayat kontrol
CREATE TABLE IF NOT EXISTS perangkat_hp (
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

CREATE TABLE IF NOT EXISTS qr_pairing_token (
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

CREATE TABLE IF NOT EXISTS log_perangkat_hp (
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

-- 3. lokasi fisik (lemari -> rak -> boks)
CREATE TABLE IF NOT EXISTS lemari (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode_lemari  VARCHAR(50) NOT NULL UNIQUE,
    nama_lemari  VARCHAR(150) NOT NULL,
    ruangan      VARCHAR(150) NULL,
    keterangan   TEXT NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rak (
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

CREATE TABLE IF NOT EXISTS boks (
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

-- 4. bagian, jenis dokumen, kamus ceklis kolom, & template ocr
CREATE TABLE IF NOT EXISTS bagian (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode_bagian  VARCHAR(50) NOT NULL UNIQUE,
    nama_bagian  VARCHAR(150) NOT NULL,
    ikon_nama    VARCHAR(50) NOT NULL DEFAULT 'folder',
    is_active    TINYINT(1) NOT NULL DEFAULT 1,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS jenis_berkas (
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

CREATE TABLE IF NOT EXISTS master_field_preset (
    id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama_field        VARCHAR(64) NOT NULL UNIQUE,
    label_field       VARCHAR(150) NOT NULL,
    tipe_data         ENUM('TEXT', 'TEXT_UPPER', 'ALPHANUMERIC', 'NUMBER', 'CURRENCY', 'DATE', 'STATUS') NOT NULL DEFAULT 'TEXT',
    regex_pattern     VARCHAR(255) NULL,
    kata_kunci_label  VARCHAR(150) NULL,
    is_active         TINYINT(1) NOT NULL DEFAULT 1,
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS template_field_berkas (
    id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    jenis_berkas_id   BIGINT UNSIGNED NOT NULL,
    nama_field        VARCHAR(100) NOT NULL,
    label_field       VARCHAR(150) NOT NULL,
    tipe_data         ENUM('TEXT', 'TEXT_UPPER', 'ALPHANUMERIC', 'NUMBER', 'CURRENCY', 'DATE', 'STATUS') NOT NULL DEFAULT 'TEXT',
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

-- 5. data arsip (cuma teks, tanpa foto) & log verifikasi
CREATE TABLE IF NOT EXISTS arsip_dokumen (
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

CREATE TABLE IF NOT EXISTS log_verifikasi_arsip (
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
