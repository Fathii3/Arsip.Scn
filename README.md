# ArsipScan

**ArsipScan** adalah aplikasi pengarsipan dokumen fisik berbasis web yang menghubungkan **HP (Android/iPhone)** sebagai scanner ke **laptop lokal** dengan pendekatan **Zero Photo Storage (OCR di RAM)**. Foto dokumen tidak pernah disimpan ke harddisk maupun database; gambar langsung dibaca teksnya di memori (RAM) lalu dibuang, sehingga penyimpanan ringan dan cepat dicari.

Mendukung dua mode penyimpanan yang bisa diganti kapan saja langsung dari dashboard: **MySQL (XAMPP)** dan **SQLite Lokal** (jalan mandiri tanpa XAMPP).

---

## Fitur Utama

- **Scanner HP tanpa install aplikasi:** Buka lewat browser Chrome (Android) atau Safari (iPhone) melalui QR Pairing dan HTTPS tunnel.
- **Zero Photo Storage & Kamera Hemat Baterai:** Kamera langsung mati seketika tombol jepret ditekan, gambar dipotong persis mengikuti kotak pembatas kamera, dibaca teksnya oleh OCR di RAM, lalu memori langsung dibersihkan.
- **Ekstraksi OCR & 7 Tipe Kolom Ketat:** Hasil foto otomatis dipetakan ke kolom formulir (`TEXT`, `TEXT_UPPER`, `ALPHANUMERIC`, `NUMBER` dengan penghitung digit, `CURRENCY` format Rupiah + terbilang, `DATE` dengan kalender, dan `STATUS` dropdown standar perbankan).
- **Tabel Dinamis per Jenis Dokumen:** Admin bebas membuat Bagian dan Jenis Dokumen lewat ceklis template kolom; aplikasi otomatis membuat tabel SQL fisiknya (`arsip_cat_<nama>`), mengatur kolom yang tampil di ringkasan pencarian, dan mendukung export CSV.
- **Verifikasi & Pencarian Cepat:** Hasil scan HP masuk antrean `PENDING`, diperiksa/diedit Admin, lalu disetujui ke `APPROVED` beserta lokasi fisik (`Lemari > Rak > Boks`).
- **Penyimpanan Ganda (MySQL <-> SQLite):** Bisa pindah mode 1-klik lewat menu **Penyimpanan**, sinkron data bolak-balik, backup otomatis (`.json` + `.sql`/`.sqlite`), serta import file `.sql` hasil unduhan phpMyAdmin/XAMPP langsung ke SQLite lokal.
- **Keamanan Akses Lokal:** Portal Admin hanya bisa dibuka dari laptop lokal (`127.0.0.1`), otomatis menolak akses dari domain/tunnel publik (`403`). HP baru wajib disetujui Admin lewat QR sekali pakai dan sesi otomatis putus setiap kali server dimatikan atau dinyalakan ulang.

---

## Alur Singkat Sistem

```mermaid
flowchart LR
    HP["HP Petugas (Browser)"] -->|HTTPS Tunnel + Token HP| LAR["Laravel 13 (127.0.0.1:8000)"]
    LAR -->|Base64 di RAM| OCR["Mini OCR Python (127.0.0.1:8001)"]
    OCR -->|Teks & Field JSON| LAR
    LAR -->|Simpan Teks Saja| DB["MySQL XAMPP / SQLite Lokal"]
    ADM["Dashboard Admin (Lokal)"] <--> LAR
```

---

## Tech Stack

| Komponen | Teknologi | Fungsi |
|---|---|---|
| Backend & Portal Web | **PHP 8.3+**, **Laravel 13** | API REST, halaman Blade Admin & Scanner, manajemen tabel dinamis, autentikasi & kontrol perangkat |
| Engine OCR Lokal | **Python 3.11+**, **FastAPI**, **Uvicorn**, **RapidOCR v3 (ONNX)**, **Pillow**, **NumPy** | Ekstraksi teks dokumen 100% di RAM pada loopback `127.0.0.1:8001` |
| Database (Dual Mode) | **MySQL / MariaDB (XAMPP)** & **SQLite 3 (WAL)** | 13 tabel inti + tabel fisik per jenis dokumen (`arsip_cat_*`) |
| Frontend | **Blade**, **Vanilla JS (ES Modules)**, **CSS Variables (`tokens.css`)**, **Lucide Icons**, **qrcode.js** | Ringan tanpa bundler (`npm run build` tidak diperlukan), tampilan rapi gaya BYOND by BSI |
| Koneksi HP (HTTPS) | **Cloudflare Tunnel (`cloudflared`)** | Jembatan HTTPS agar kamera HP (iOS/Android) bisa jalan tanpa setting router/VPS |
| Testing | **PHPUnit 12** (`php artisan test`) | Pengujian end-to-end pada MySQL dan SQLite |

---

## Struktur Folder

```text
arsip/
├── README.md                          # Panduan utama proyek (file ini)
├── PANDUAN_PINDAH_LAPTOP_DAN_BACKUP.md # Panduan backup, pindah laptop, & switch DB
├── start.bat                          # Launcher 1-klik (OCR + Tunnel + Laravel + buka browser)
├── start-tunnel.ps1                   # Penjalan Cloudflare Quick Tunnel HTTPS
├── buat-shortcut-desktop.bat          # Pembuat shortcut Desktop 1-klik (tinggal klik ganda)
├── .gitignore                         # Daftar file rahasia/biner/backup yang diabaikan Git
├── sql/
│   ├── schema.sql                     # Struktur 13 tabel inti untuk MySQL/MariaDB
│   ├── schema_sqlite.sql              # Struktur 13 tabel inti untuk SQLite lokal
│   └── seed.sql                       # Data awal (akun admin, 1 lokasi contoh, 18 template kolom)
├── bin/                               # Taruh cloudflared.exe di sini (tidak ikut di-commit)
├── backups/                           # Hasil backup .json / .sql / .sqlite (lokal, di-ignore Git)
├── contoh-dokumen-uji/                # 3 gambar formulir contoh untuk tes OCR
├── ocr-service/                       # Mini Service OCR Python (127.0.0.1:8001)
│   ├── app.py                         # FastAPI + RapidOCR v3 in-memory + parser kolom
│   ├── run_ocr.py                     # Entry point Uvicorn lokal
│   ├── requirements.txt               # Daftar library Python
│   ├── .env.example                   # Contoh konfigurasi port & kunci internal OCR
│   └── test_ocr_selfcheck.py          # Skrip uji cepat OCR di RAM
└── Arsip.Scn/                         # Aplikasi utama Laravel 13
    ├── .env.example                   # Contoh konfigurasi Laravel & database
    ├── app/
    │   ├── Enums/ArsipEnums.php       # Konstanta status perangkat, arsip, QR, & 6 tipe kolom
    │   ├── Http/
    │   │   ├── Middleware/            # LocalOnlyAdmin, AdminAuth, ConnectedDevice
    │   │   └── Controllers/           # AdminAuth, Pairing, Master, Arsip, Ocr, Storage, Page
    │   └── Services/
    │       ├── DynamicTableService.php     # Pembuat & pengelola tabel arsip_cat_*
    │       ├── OcrProxyService.php         # Penerus gambar di RAM ke service OCR Python
    │       ├── DatabasePortableService.php # Switch MySQL/SQLite, migrasi 2 arah, & backup
    │       └── MysqlDumpParser.php         # Parser file .sql phpMyAdmin/mysqldump ke SQLite
    ├── routes/
    │   ├── web.php                    # Route halaman Admin & Mobile Scanner
    │   ├── api.php                    # Route API REST (Admin, Pairing, Scanner/OCR)
    │   └── console.php                # Command CLI (switch-db, migrate-db, import-sql, backup)
    ├── resources/views/
    │   ├── layouts/                   # Layout utama admin & scanner (favicon + font)
    │   ├── admin/                     # Login, Dashboard utama, & partials/modals.blade.php
    │   └── scanner/                   # Halaman pairing QR & Web Scanner HP
    ├── public/assets/
    │   ├── css/                       # tokens.css, base.css, admin.css, scanner.css
    │   ├── js/                        # api.js, ui.js, camera.js, scanner.js,
    │   │                              # admin.js, admin-arsip.js, admin-master.js, admin-storage.js
    │   └── img/                       # logo-arsip.svg & logo-arsip.ico
    └── tests/Feature/ArsipFlowTest.php # Tes end-to-end MySQL & SQLite
```

---

## Cara Install di Perangkat / Laptop Baru (Windows)

Folder proyek ini bebas diletakkan di drive mana saja (`C:\`, `D:\`, `E:\`, dll.).

### 1. Daftar Aplikasi yang Perlu Diinstall di Laptop Baru (Windows)

| Aplikasi | Status | Versi & Catatan Penting |
|---|---|---|
| **Microsoft Visual C++ Redistributable (x64)** | **Wajib** | Versi 2015-2022 (`vc_redist.x64.exe` dari Microsoft). Dibutuhkan oleh PHP 8.3+ dan `onnxruntime` (RapidOCR) agar tidak muncul error `VCRUNTIME140.dll` di Windows baru. |
| **PHP** | **Wajib** | **Minimal PHP 8.3+** (Laravel 13 tidak jalan di PHP 8.2; cek versi jika pakai XAMPP lama). Pastikan `php` masuk ke PATH Windows dan ekstensi berikut aktif di `php.ini`: `pdo_sqlite`, `pdo_mysql`, `curl`, `mbstring`, `openssl`, `fileinfo`, `zip`. |
| **Python** | **Wajib** | **Minimal Python 3.11+** (disarankan 3.11-3.13, 64-bit). Saat install wajib centang **"Add python.exe to PATH"**. |
| **Composer** | **Wajib** *(jika clone GitHub)* | Untuk mengunduh folder `Arsip.Scn\vendor\`. Tidak perlu jika Anda menyalin folder `vendor\` langsung dari laptop lama. |
| **Cloudflared (`cloudflared.exe`)** | **Wajib** *(untuk scan dari HP)* | Unduh `cloudflared-windows-amd64.exe` dari [GitHub Releases cloudflared](https://github.com/cloudflare/cloudflared/releases/latest), ubah namanya jadi `cloudflared.exe`, lalu taruh di `bin\cloudflared.exe`. |
| **XAMPP (MySQL / MariaDB)** | **Opsional** | Hanya perlu jika ingin memakai mode penyimpanan **MySQL** + phpMyAdmin. Jika memakai mode **SQLite Lokal**, XAMPP tidak perlu diinstall. |
| **Git** | **Opsional** | Hanya perlu jika ingin `git clone` / `git pull` langsung dari GitHub (bisa juga unduh ZIP dari GitHub tanpa Git). |
| **Node.js / npm** | **Tidak perlu** | Frontend memakai Vanilla JS ES Modules + CSS tanpa build step. |

**Cek cepat kesiapan laptop baru (jalankan di PowerShell):**
```powershell
php -v
php -m | Select-String -Pattern "^(pdo_sqlite|pdo_mysql|curl|mbstring|openssl|fileinfo|zip)$"
composer -V
python --version
Test-Path .\bin\cloudflared.exe
```
*(Pastikan versi PHP minimal `8.3.x`, Python minimal `3.11.x`, dan ke-7 ekstensi di atas tampil di layar. Jika hanya pakai SQLite Lokal, `pdo_mysql` boleh tidak muncul.)*

### 2. Clone atau Salin Proyek
```powershell
git clone <URL_REPO_GITHUB_ANDA> arsip
cd arsip
```

### 3. Setup Aplikasi Laravel (`Arsip.Scn`)
```powershell
cd Arsip.Scn
composer install
copy .env.example .env
php artisan key:generate
```

### 4. Pilih & Siapkan Database

#### Opsi A: Mode MySQL (XAMPP)
1. Nyalakan **MySQL** (dan Apache bila ingin buka phpMyAdmin) di XAMPP Control Panel.
2. Buat database `db_arsip_scan` lalu import `sql\schema.sql` dan `sql\seed.sql` lewat phpMyAdmin, atau via PowerShell:
   ```powershell
   & "C:\xampp\mysql\bin\mysql.exe" -u root -e "CREATE DATABASE IF NOT EXISTS db_arsip_scan CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   Get-Content ..\sql\schema.sql -Raw | & "C:\xampp\mysql\bin\mysql.exe" -u root db_arsip_scan
   Get-Content ..\sql\seed.sql -Raw   | & "C:\xampp\mysql\bin\mysql.exe" -u root db_arsip_scan
   ```
3. Pastikan di `Arsip.Scn\.env` tertulis `DB_CONNECTION=mysql` dan `DB_MYSQL_DATABASE=db_arsip_scan`.

#### Opsi B: Mode SQLite Lokal (Tanpa XAMPP)
1. Jika sudah punya file `.sql` hasil export XAMPP/phpMyAdmin dari laptop lama, langsung import sekaligus aktifkan SQLite:
   ```powershell
   php artisan arsip:import-sql "C:\path\ke\db_arsip_scan.sql" --switch
   ```
2. Jika mulai benar-benar baru tanpa XAMPP, cukup 1 perintah ini untuk membuat database SQLite lokal, mengisi akun admin + 18 template kolom awal, dan langsung mengaktifkannya:
   ```powershell
   php artisan arsip:import-sql ..\sql\seed.sql --switch
   ```

*(Opsional)* Jika ingin mengisi 3 Bagian, 3 Dokumen, dan 9 contoh data bank untuk latihan:
```powershell
php artisan db:seed --class=DemoArsipSeeder
```

### 5. Setup Service OCR Python (`ocr-service`)
Kembali ke folder root `arsip`, lalu buat virtual environment Python baru di laptop tersebut:
```powershell
cd ..\ocr-service
copy .env.example .env
python -m venv .venv
.\.venv\Scripts\pip install -r requirements.txt
```
> **Catatan:** Pastikan nilai `OCR_INTERNAL_KEY` di `ocr-service\.env` sama persis dengan `OCR_INTERNAL_KEY` di `Arsip.Scn\.env`.

### 6. Buat Shortcut Desktop 1-Klik
Di folder utama proyek `arsip`, cukup **klik ganda** file `buat-shortcut-desktop.bat`.
Ikon **ArsipScan** akan langsung muncul di Desktop Windows. *(Jika suatu saat folder `arsip` dipindah ke drive/folder lain, cukup klik ganda lagi `buat-shortcut-desktop.bat` sekali dan buat ulang `ocr-service\.venv`.)*

---

## Cara Menjalankan & Menggunakan

1. **Klik ganda shortcut `ArsipScan` di Desktop** (atau jalankan `start.bat`).
   - Mini OCR Python (`127.0.0.1:8001`), HTTPS Tunnel, dan server Laravel (`127.0.0.1:8000`) menyala otomatis, lalu browser langsung membuka Dashboard Admin.
   - Jangan tutup jendela terminal `start.bat` selama aplikasi digunakan.
2. **Masuk Dashboard Admin (`http://127.0.0.1:8000/admin/login`):**
   - Username awal: `admin` (password awal tercantum di `sql/seed.sql`).
3. **Hubungkan HP sebagai Scanner:**
   - Klik **Tambah HP (QR)** di pojok kanan atas Dashboard Admin.
   - Scan QR dari kamera HP, isi nama perangkat, lalu klik **Setujui** di menu **Perangkat HP** pada laptop.
   - Di HP, pilih Lokasi Fisik (`Lemari > Rak > Boks`) -> Bagian -> Jenis Dokumen -> **Foto Dokumen** -> cek hasil OCR -> **Kirim**.
4. **Verifikasi & Kelola Arsip:**
   - Buka menu **Verifikasi** di laptop untuk memeriksa hasil scan HP lalu klik **Setujui Arsip**.
   - Buka menu **Penyimpanan** di pojok kiri bawah sidebar bila ingin ganti MySQL <-> SQLite, import file `.sql` XAMPP, atau buat backup.

---

## Perintah CLI & Pengujian

Jalankan dari dalam folder `Arsip.Scn\`:

| Perintah | Kegunaan |
|---|---|
| `php artisan arsip:switch-db sqlite` | Pindah mode penyimpanan aktif ke SQLite lokal (ganti `sqlite` jadi `mysql` untuk balik ke XAMPP) |
| `php artisan arsip:migrate-db mysql sqlite` | Salin semua 13 tabel inti + seluruh tabel dinamis `arsip_cat_*` antar MySQL dan SQLite |
| `php artisan arsip:import-sql "file.sql" --switch` | Import file `.sql` hasil download phpMyAdmin/XAMPP ke SQLite lokal dan langsung pakai |
| `php artisan arsip:backup` | Bikin backup ganda (`.json` + `.sql`/`.sqlite`) di folder `backups/` |
| `php artisan devices:disconnect-all` | Putus semua sesi HP aktif (otomatis jalan saat `start.bat` mulai/berhenti) |
| `php artisan test --filter=ArsipFlowTest` | Jalankan pengujian end-to-end di database aktif |

Untuk menjalankan uji otomatis khusus pada SQLite di PowerShell:
```powershell
$env:DB_CONNECTION="sqlite"; php artisan test --filter=ArsipFlowTest
```

---

## Dokumentasi Tambahan

- [PANDUAN_PINDAH_LAPTOP_DAN_BACKUP.md](PANDUAN_PINDAH_LAPTOP_DAN_BACKUP.md): Panduan lengkap backup, pindah laptop, dan impor `.sql` XAMPP.
- [databases.md](databases.md) & [erd_sistem_arsip.md](erd_sistem_arsip.md): Spesifikasi tabel, relasi Primary/Foreign Key, dan diagram ERD.
- [plan.md](plan.md) & [planUI.md](planUI.md): Alur arsitektur sistem dan panduan desain antarmuka.
