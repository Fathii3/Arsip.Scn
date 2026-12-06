# PERINTAH WAJIB EKSEKUSI AI (`perintah.md`)

> **INSTRUKSI UTAMA:** Sebelum membuat, mengubah, atau menghapus kode apa pun pada proyek ini, AI **WAJIB** membaca dokumen ini sampai selesai, lalu membaca dokumen acuan terkait (`plan.md`, `databases.md`, `planUI.md`). Aturan di bawah bersifat **mengikat** agar proyek tetap terstruktur, aman, mudah dipahami, dan mudah di-maintenance.

---

## 1. Urutan Baca Wajib Sebelum Mulai Bekerja

Setiap kali menerima tugas baru, lakukan urutan berikut:
1. Baca **`perintah.md`** (aturan main & daftar larangan).
2. Baca **`plan.md`** (alur sistem Opsi B, arsitektur, dan daftar endpoint API).
3. Baca **`databases.md`** (skema MySQL XAMPP, Primary Key, Foreign Key, & filter OCR per bidang).
4. Baca **`planUI.md`** (design system khas BYOND by BSI, `tokens.css`, dan struktur layar).
5. Periksa struktur folder dan file yang sudah ada terlebih dahulu agar tidak membuat file duplikat atau merusak kode yang sudah berjalan.

---

## 2. Struktur Folder Wajib (Terstruktur & Modular)

Jangan menumpuk seluruh kode ke dalam 1–2 file raksasa. Ikuti pemisahan tanggung jawab (*Separation of Concerns*) berikut:

```text
arsip/
├── perintah.md                  # Aturan wajib AI (dokumen ini)
├── plan.md                      # Alur sistem, flowchart, & roadmap
├── databases.md                 # Spesifikasi MySQL XAMPP, PK/FK, & filter OCR
├── planUI.md                    # Design system & wireframe khas BYOND by BSI
├── erd_sistem_arsip.md          # Diagram ERD Mermaid & referensi skema
├── start.bat                    # Script 1-klik jalankan Laravel + Mini OCR Python (+ buka browser)
├── buat-shortcut-desktop.ps1    # Pembuat shortcut layar beranda (Desktop) dengan ikon ArsipScan
├── PANDUAN_PINDAH_LAPTOP_DAN_BACKUP.md # Panduan backup, pindah laptop, & switch MySQL/SQLite
├── sql/
│   ├── schema.sql               # DDL tabel inti MySQL & PK/FK (sinkron dengan databases.md)
│   ├── schema_sqlite.sql        # DDL tabel inti SQLite lokal (setara schema.sql)
│   └── seed.sql                 # Seed minimal (Akun Admin awal; Bagian/Kategori/Filter mulai kosong)
├── ocr-service/                 # Mini Service OCR Python 100% di RAM (127.0.0.1:8001)
│   ├── requirements.txt
│   ├── run_ocr.py               # Entry point Uvicorn lokal (hanya loopback 127.0.0.1)
│   └── app.py                   # FastAPI + RapidOCR v3 In-Memory (Zero Photo Storage) + regex filter
└── Arsip.Scn/                   # Aplikasi Utama Laravel (Dashboard Admin, Web Scanner, Dual DB)
    ├── .env                     # Kredensial lokal (TIDAK di-commit)
    ├── .env.example             # Template environment variables
    ├── app/
    │   ├── Enums/               # ArsipEnums (konstanta status & tipe kolom)
    │   ├── Http/
    │   │   ├── Middleware/      # LocalOnlyAdmin, AdminAuth, ConnectedDevice (wajib CONNECTED)
    │   │   └── Controllers/     # AdminAuth, Pairing, Master, Arsip, Ocr, Storage, Page
    │   └── Services/            # DynamicTableService, OcrProxyService, DatabasePortableService, MysqlDumpParser
    ├── routes/
    │   ├── web.php              # Route halaman Blade Admin & Mobile Scanner
    │   ├── api.php              # Route API REST (Admin, Pairing, Scanner/OCR)
    │   └── console.php          # Command CLI (devices:disconnect-all, arsip:switch-db/migrate-db/backup/import-sql)
    ├── resources/views/
    │   ├── layouts/
    │   │   ├── admin.blade.php
    │   │   └── scanner.blade.php
    │   ├── admin/
    │   │   ├── login.blade.php  # Halaman login admin lokal
    │   │   ├── index.blade.php  # Dashboard Admin (Ringkasan, Verifikasi, Cari, Arsip Bagian, HP, Master)
    │   │   └── partials/modals.blade.php # 5 modal admin terpisah (QR, Tambah/Edit Dokumen, CRUD Arsip, Penyimpanan)
    │   └── scanner/
    │       ├── pairing.blade.php # Halaman scan QR & status WAITING_APPROVAL (Layar M1)
    │       └── index.blade.php   # Halaman utama Web Scanner HP (Layar M2-M5)
    └── public/assets/
        ├── css/
        │   ├── tokens.css       # Variabel warna, font, radius BYOND by BSI (planUI.md)
        │   ├── base.css         # Reset, tipografi, komponen reusable (button, card, badge, motion)
        │   ├── scanner.css      # Gaya khusus mobile scanner HP
        │   └── admin.css        # Gaya khusus dashboard admin desktop
        ├── js/
        │   ├── api.js           # Wrapper fetch + header token + penanganan error seragam
        │   ├── ui.js            # Helper toast, modal, formatter WIB, validasi 6 tipe input
        │   ├── camera.js        # Kontrol kamera web (crop presisi pembatas + auto-stop pasca jepret)
        │   ├── scanner.js       # Alur UI scanner HP (Lokasi -> Bagian -> Berkas -> OCR -> Kirim)
        │   ├── admin.js         # Boot dashboard, navigasi, Ringkasan/Rekap, Perangkat HP & QR Pairing
        │   ├── admin-arsip.js   # Verifikasi PENDING, Cari Arsip APPROVED, & Modal CRUD Arsip
        │   ├── admin-master.js  # Arsip per Bagian/Dokumen, Lokasi Fisik, & Kamus Ceklis Template
        │   └── admin-storage.js # Modal Penyimpanan Ganda (MySQL <-> SQLite, import .sql, & backup)
        └── img/                 # Logo & ilustrasi terpisah (.svg / .webp / .png)
```

---

## 3. LARANGAN KERAS (Strict Do-Not-Do Rules)

AI **DILARANG KERAS** melanggar poin-poin berikut dalam kondisi apa pun:

### A. Larangan Penyimpanan Foto & Penggunaan Kamera (Opsi B: Zero Photo Storage)
1. **DILARANG menyimpan foto dokumen ke harddisk laptop** (tidak boleh ada folder `uploads/` atau `storage/app/scans/`, tidak boleh pakai `$request->file()->store()`, `file_put_contents`, `open(..., 'wb')`, atau menerima upload foto via `multipart/form-data` PHP yang menulis file sementara ke `upload_tmp_dir`).
   * **WAJIB:** Kirim gambar terkompresi dari `<canvas>` (~150–250 KB) ke Laravel sebagai **raw binary (`Content-Type: image/jpeg`)** atau **JSON Base64**, baca lewat `$request->getContent()` di RAM, lalu teruskan langsung ke `ocr-service` (`127.0.0.1:8001/ocr`).
2. **DILARANG menyimpan foto/BLOB ke database MySQL** atau menambahkan kolom `file_scan_path` pada tabel `arsip_dokumen`.
3. **DILARANG membiarkan buffer gambar menumpuk di RAM:** Di `ocr-service/app.py`, foto wajib diproses langsung dari `bytes` di memori (`io.BytesIO` / NumPy array) dan langsung dilepas (`del`) di blok `finally` segera setelah teks diekstrak.
4. **DILARANG menyalakan kamera nonstop (*live video OCR*):** Di `camera.js`, begitu tombol **Ambil Foto** ditekan, kamera **WAJIB langsung dimatikan** (`stream.getTracks().forEach(t => t.stop())`) dan gambar hanya diproses di `<canvas>` RAM (tidak diunduh/disimpan ke Galeri HP).

### B. Larangan Ikon & Aset UI
5. **DILARANG menulis kode `<svg>` panjang secara inline** di file HTML, JS, atau CSS (misalnya puluhan/ratusan karakter `<path d="..."/>`).
   * **WAJIB** memakai library ikon ringan (**Lucide Icons**, contoh: `<i data-lucide="camera"></i>`).
   * Jika membutuhkan logo atau ilustrasi kustom, simpan sebagai file terpisah di `Arsip.Scn/public/assets/img/` dan panggil menggunakan `<img src="/assets/img/..." alt="...">`.
   * Untuk QR Code, **WAJIB** menggunakan library (`qrcode` / `qrcode.js`), bukan menggambar SVG manual.

### C. Larangan Gaya UI (*Anti AI Slop*)
6. **DILARANG membuat tampilan *AI slop*:** dilarang memakai tema gelap neon/ungu cyberpunk, gradasi pelangi norak, efek glow berlebihan, emoji mentah (`🔥🚀📊`) di judul/menu, atau form panjang yang kaku di layar HP.
7. **DILARANG menulis warna hex acak (*hardcode*)** di tengah file CSS/HTML. Semua warna, radius, shadow, dan font wajib mengambil variabel dari `Arsip.Scn/public/assets/css/tokens.css` sesuai `planUI.md` (gaya **BYOND by BSI**).

### D. Larangan Keamanan & Database MySQL (XAMPP)
8. **DILARANG melanggar kontrak `databases.md`:**
   * Setiap Foreign Key wajib bertipe **sama persis** dengan Primary Key (`BIGINT UNSIGNED`) dan memakai engine `InnoDB`.
   * Dilarang melakukan *hard delete* (`DELETE FROM ...`) pada `perangkat_hp` dan `arsip_dokumen`, **WAJIB *soft delete*** (`status = 'DELETED'`, `deleted_at = NOW()`).
9. **DILARANG menyimpan password, `qr_token`, atau `auth_token` dalam bentuk *plaintext*** di MySQL (wajib hash: `bcrypt`/`argon2` untuk password admin, `SHA-256` untuk token QR & token perangkat).
10. **DILARANG merangkai query SQL dengan *string concatenation* / f-string** (`f"SELECT ... {user_input}"`), **WAJIB *parameterized query*** untuk mencegah SQL Injection.
11. **DILARANG meloloskan akses HP yang belum disetujui Admin:** Endpoint `/api/ocr/*` dan `/api/scanner/*` wajib menolak request (`401`/`403`) jika status perangkat bukan `CONNECTED` (termasuk saat masih `WAITING_APPROVAL`, `REJECTED`, `DISCONNECTED`, `BLOCKED`, atau `DELETED`).
12. **DILARANG melakukan *hardcode* password database atau secret key** di kode sumber, wajib dibaca dari `.env`.

### E. Larangan Over-Engineering & Kode Berantakan
13. **DILARANG menambahkan framework frontend berat** (React/Next/Webpack/Node build rumit) tanpa persetujuan user; cukup **Laravel Blade**, CSS modular (`public/assets/css/`), dan Vanilla JS ES Module agar ringan, cepat dibuka di Safari/Chrome, tanpa `npm run build`, dan gampang dirawat.
14. **DILARANG mengubah skema tabel tanpa memperbarui `databases.md` dan `sql/schema.sql`.**

---

## 4. Standar Kode Mudah Dipahami & Mudah Di-Maintenance

1. **Satu File, Satu Fokus:**
   * Controller (`app/Http/Controllers/`) hanya menangani validasi HTTP & memanggil `Services/`.
   * Service (`app/Services/` & `ocr-service/app.py`) menangani aturan bisnis (misalnya alur approval, proxy OCR, ekstraksi regex).
   * Repository (`app/Repositories/`) menangani seluruh query SQL terparameterisasi MySQL XAMPP.
2. **Fungsi Kecil & Jelas:** Usahakan setiap fungsi singkat (±15–45 baris) dan hanya melakukan satu tugas yang tergambar jelas dari namanya (misal: `extractFieldsByTemplate()`, `verifyConnectedDevice()`, `stopCameraStream()`).
3. **Penamaan Konsisten:**
   * PHP (Laravel): `PascalCase` untuk class/Enum, `camelCase` untuk method/variabel, `UPPER_SNAKE_CASE` untuk konstanta.
   * Python (`ocr-service`): `snake_case` untuk fungsi/variabel/file, `PascalCase` untuk class/schema.
   * JavaScript: `camelCase` untuk fungsi/variabel, `kebab-case` untuk nama file CSS & class CSS.
   * Database SQL: `snake_case` persis mengikuti `databases.md`.
4. **Hindari *Magic String*:** Status perangkat (`WAITING_APPROVAL`, `CONNECTED`, `DISCONNECTED`, `BLOCKED`, `REJECTED`, `DELETED`) dan status arsip (`PENDING`, `APPROVED`, `DELETED`) harus didefinisikan terpusat sebagai konstanta/Enum.
5. **Penanganan Error yang Ramah:** Setiap error API mengembalikan format JSON seragam (`{"ok": false, "message": "Pesan jelas dalam Bahasa Indonesia", "code": "ERROR_CODE"}`) dan tidak membocorkan *stack trace* internal ke browser.
6. **Komentar Singkat & Bernilai:** Tulis komentar hanya untuk menjelaskan **alasan teknis penting** (seperti pola regex OCR, pembersihan buffer gambar di RAM, atau aturan iOS Safari), bukan mengulang apa yang sudah jelas dari baris kode.

---

## 5. Prosedur Eksekusi & Verifikasi Setiap Kali AI Mengerjakan Tugas

Setiap kali diminta membangun atau mengubah fitur, AI wajib mengikuti alur kerja ini:

1. **Rencanakan Ringkas:** Sebutkan file apa saja yang akan dibuat/diubah sebelum mengedit.
2. **Kerjakan Per Tahap Kecil:** Implementasikan satu modul sampai rapi dan teruji sebelum melompat ke modul lain.
3. **Cek Kualitas Sebelum Selesai (Checklist Wajib):**
   * [ ] Tidak ada foto/gambar yang ditulis ke disk laptop maupun kolom DB.
   * [ ] Tidak ada kode `<svg>` panjang inline di HTML/JS/CSS.
   * [ ] Semua warna/style mengikuti `tokens.css` (BYOND by BSI) dan input mobile minimal `16px` (cegah auto-zoom iOS Safari).
   * [ ] Semua query MySQL menggunakan *parameterized query* dan sesuai PK/FK di `databases.md`.
   * [ ] Validasi token `CONNECTED` aktif pada semua endpoint scanner & OCR.
   * [ ] Server/kode dijalankan dan diuji untuk memastikan bebas syntax error / import error.
4. **Sinkronkan Dokumentasi:** Jika ada perubahan struktur tabel, endpoint, atau alur penting, perbarui `databases.md` atau `plan.md` di kesempatan yang sama agar dokumentasi tidak pernah usang.
