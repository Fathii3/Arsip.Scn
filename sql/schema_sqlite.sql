-- skema database sqlite lokal, isinya sama persis kayak schema.sql mysql
PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS admin (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    username        VARCHAR(100) NOT NULL UNIQUE,
    password_hash   VARCHAR(255) NOT NULL,
    nama_lengkap    VARCHAR(150) NOT NULL,
    role            TEXT NOT NULL DEFAULT 'ADMIN' CHECK (role IN ('SUPER_ADMIN', 'ADMIN', 'VIEWER')),
    is_active       INTEGER NOT NULL DEFAULT 1,
    created_at      TEXT NOT NULL DEFAULT (datetime('now', '+7 hours')),
    updated_at      TEXT NOT NULL DEFAULT (datetime('now', '+7 hours'))
);

CREATE TABLE IF NOT EXISTS perangkat_hp (
    id                          INTEGER PRIMARY KEY AUTOINCREMENT,
    nama_perangkat              VARCHAR(150) NOT NULL,
    tipe_os                     TEXT NOT NULL DEFAULT 'OTHER' CHECK (tipe_os IN ('ANDROID', 'IOS', 'OTHER')),
    device_identifier           VARCHAR(150) NOT NULL,
    auth_token_hash             VARCHAR(255) NULL UNIQUE,
    status                      TEXT NOT NULL DEFAULT 'WAITING_APPROVAL'
                                CHECK (status IN ('WAITING_APPROVAL', 'CONNECTED', 'REJECTED', 'DISCONNECTED', 'BLOCKED', 'DELETED')),
    last_ip_address             VARCHAR(45) NULL,
    requested_at                TEXT NOT NULL DEFAULT (datetime('now', '+7 hours')),
    approved_at                 TEXT NULL,
    last_seen_at                TEXT NULL,
    status_updated_by_admin_id  INTEGER NULL,
    status_updated_at           TEXT NULL,
    deleted_at                  TEXT NULL,
    FOREIGN KEY (status_updated_by_admin_id) REFERENCES admin(id) ON UPDATE CASCADE ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_perangkat_status ON perangkat_hp (status);
CREATE INDEX IF NOT EXISTS idx_perangkat_identifier ON perangkat_hp (device_identifier);

CREATE TABLE IF NOT EXISTS qr_pairing_token (
    id                   INTEGER PRIMARY KEY AUTOINCREMENT,
    created_by_admin_id  INTEGER NOT NULL,
    perangkat_id         INTEGER NULL,
    qr_token_hash        VARCHAR(255) NOT NULL UNIQUE,
    status               TEXT NOT NULL DEFAULT 'ACTIVE' CHECK (status IN ('ACTIVE', 'CLAIMED', 'USED', 'EXPIRED', 'REVOKED')),
    expires_at           TEXT NOT NULL,
    used_at              TEXT NULL,
    created_at           TEXT NOT NULL DEFAULT (datetime('now', '+7 hours')),
    FOREIGN KEY (created_by_admin_id) REFERENCES admin(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (perangkat_id) REFERENCES perangkat_hp(id) ON UPDATE CASCADE ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_qr_status_exp ON qr_pairing_token (status, expires_at);

CREATE TABLE IF NOT EXISTS log_perangkat_hp (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    perangkat_id    INTEGER NOT NULL,
    admin_id        INTEGER NOT NULL,
    aksi            TEXT NOT NULL CHECK (aksi IN ('APPROVE', 'REJECT', 'DISCONNECT', 'BLOCK', 'UNBLOCK', 'DELETE')),
    keterangan      TEXT NULL,
    created_at      TEXT NOT NULL DEFAULT (datetime('now', '+7 hours')),
    FOREIGN KEY (perangkat_id) REFERENCES perangkat_hp(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (admin_id) REFERENCES admin(id) ON UPDATE CASCADE ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_log_hp_device_time ON log_perangkat_hp (perangkat_id, created_at);

CREATE TABLE IF NOT EXISTS lemari (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    kode_lemari  VARCHAR(50) NOT NULL UNIQUE,
    nama_lemari  VARCHAR(150) NOT NULL,
    ruangan      VARCHAR(150) NULL,
    keterangan   TEXT NULL,
    created_at   TEXT NOT NULL DEFAULT (datetime('now', '+7 hours'))
);

CREATE TABLE IF NOT EXISTS rak (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    lemari_id   INTEGER NOT NULL,
    kode_rak    VARCHAR(50) NOT NULL,
    nama_rak    VARCHAR(150) NOT NULL,
    keterangan  TEXT NULL,
    created_at  TEXT NOT NULL DEFAULT (datetime('now', '+7 hours')),
    UNIQUE (lemari_id, kode_rak),
    FOREIGN KEY (lemari_id) REFERENCES lemari(id) ON UPDATE CASCADE ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS boks (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    rak_id      INTEGER NOT NULL,
    kode_boks   VARCHAR(50) NOT NULL,
    nama_boks   VARCHAR(150) NOT NULL,
    kapasitas   INTEGER NULL,
    keterangan  TEXT NULL,
    created_at  TEXT NOT NULL DEFAULT (datetime('now', '+7 hours')),
    UNIQUE (rak_id, kode_boks),
    FOREIGN KEY (rak_id) REFERENCES rak(id) ON UPDATE CASCADE ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS bagian (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    kode_bagian  VARCHAR(50) NOT NULL UNIQUE,
    nama_bagian  VARCHAR(150) NOT NULL,
    ikon_nama    VARCHAR(50) NOT NULL DEFAULT 'folder',
    is_active    INTEGER NOT NULL DEFAULT 1,
    created_at   TEXT NOT NULL DEFAULT (datetime('now', '+7 hours'))
);

CREATE TABLE IF NOT EXISTS jenis_berkas (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    bagian_id         INTEGER NOT NULL,
    kode_berkas       VARCHAR(50) NOT NULL,
    nama_berkas       VARCHAR(150) NOT NULL,
    nama_tabel_fisik  VARCHAR(64) NULL UNIQUE,
    deskripsi         TEXT NULL,
    is_active         INTEGER NOT NULL DEFAULT 1,
    created_at        TEXT NOT NULL DEFAULT (datetime('now', '+7 hours')),
    UNIQUE (bagian_id, kode_berkas),
    FOREIGN KEY (bagian_id) REFERENCES bagian(id) ON UPDATE CASCADE ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS master_field_preset (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    nama_field        VARCHAR(64) NOT NULL UNIQUE,
    label_field       VARCHAR(150) NOT NULL,
    tipe_data         TEXT NOT NULL DEFAULT 'TEXT'
                      CHECK (tipe_data IN ('TEXT', 'TEXT_UPPER', 'ALPHANUMERIC', 'NUMBER', 'CURRENCY', 'DATE', 'STATUS')),
    regex_pattern     VARCHAR(255) NULL,
    kata_kunci_label  VARCHAR(150) NULL,
    is_active         INTEGER NOT NULL DEFAULT 1,
    created_at        TEXT NOT NULL DEFAULT (datetime('now', '+7 hours'))
);

CREATE TABLE IF NOT EXISTS template_field_berkas (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    jenis_berkas_id   INTEGER NOT NULL,
    nama_field        VARCHAR(100) NOT NULL,
    label_field       VARCHAR(150) NOT NULL,
    tipe_data         TEXT NOT NULL DEFAULT 'TEXT'
                      CHECK (tipe_data IN ('TEXT', 'TEXT_UPPER', 'ALPHANUMERIC', 'NUMBER', 'CURRENCY', 'DATE', 'STATUS')),
    regex_pattern     VARCHAR(255) NULL,
    kata_kunci_label  VARCHAR(150) NULL,
    is_required       INTEGER NOT NULL DEFAULT 0,
    show_in_summary   INTEGER NOT NULL DEFAULT 1,
    urutan            INTEGER NOT NULL DEFAULT 1,
    UNIQUE (jenis_berkas_id, nama_field),
    FOREIGN KEY (jenis_berkas_id) REFERENCES jenis_berkas(id) ON UPDATE CASCADE ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS arsip_dokumen (
    id                    INTEGER PRIMARY KEY AUTOINCREMENT,
    perangkat_id          INTEGER NULL,
    boks_id               INTEGER NOT NULL,
    bagian_id             INTEGER NULL,
    bagian_custom         VARCHAR(150) NULL,
    jenis_berkas_id       INTEGER NULL,
    jenis_berkas_custom   VARCHAR(150) NULL,
    verified_by_admin_id  INTEGER NULL,
    nomor_dokumen         VARCHAR(150) NULL,
    nomor_cif             VARCHAR(30) NULL,
    nomor_rekening        VARCHAR(40) NULL,
    judul_dokumen         VARCHAR(255) NOT NULL,
    nama_nasabah_pihak    VARCHAR(200) NULL,
    tanggal_dokumen       TEXT NULL,
    data_field_json       TEXT NULL,
    raw_ocr_text          TEXT NULL,
    is_koreksi_petugas    INTEGER NOT NULL DEFAULT 0,
    status                TEXT NOT NULL DEFAULT 'PENDING' CHECK (status IN ('PENDING', 'APPROVED', 'DELETED')),
    catatan_verifikasi    TEXT NULL,
    scanned_at            TEXT NOT NULL DEFAULT (datetime('now', '+7 hours')),
    verified_at           TEXT NULL,
    updated_at            TEXT NOT NULL DEFAULT (datetime('now', '+7 hours')),
    deleted_at            TEXT NULL,
    FOREIGN KEY (perangkat_id) REFERENCES perangkat_hp(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (boks_id) REFERENCES boks(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (bagian_id) REFERENCES bagian(id) ON UPDATE CASCADE ON DELETE SET NULL,
    FOREIGN KEY (jenis_berkas_id) REFERENCES jenis_berkas(id) ON UPDATE CASCADE ON DELETE SET NULL,
    FOREIGN KEY (verified_by_admin_id) REFERENCES admin(id) ON UPDATE CASCADE ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_arsip_status_scanned ON arsip_dokumen (status, scanned_at);
CREATE INDEX IF NOT EXISTS idx_arsip_boks ON arsip_dokumen (boks_id);
CREATE INDEX IF NOT EXISTS idx_arsip_bagian_jenis ON arsip_dokumen (bagian_id, jenis_berkas_id);
CREATE INDEX IF NOT EXISTS idx_arsip_nomor ON arsip_dokumen (nomor_dokumen);
CREATE INDEX IF NOT EXISTS idx_arsip_cif_rek ON arsip_dokumen (nomor_cif, nomor_rekening);

CREATE TABLE IF NOT EXISTS log_verifikasi_arsip (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    arsip_id      INTEGER NOT NULL,
    admin_id      INTEGER NOT NULL,
    aksi          TEXT NOT NULL CHECK (aksi IN ('EDIT_DATA', 'EDIT_LOKASI', 'APPROVE', 'DELETE')),
    data_sebelum  TEXT NULL,
    data_sesudah  TEXT NULL,
    catatan       TEXT NULL,
    created_at    TEXT NOT NULL DEFAULT (datetime('now', '+7 hours')),
    FOREIGN KEY (arsip_id) REFERENCES arsip_dokumen(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (admin_id) REFERENCES admin(id) ON UPDATE CASCADE ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_log_verif_arsip ON log_verifikasi_arsip (arsip_id, created_at);
