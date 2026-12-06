# Panduan Shortcut 1-Klik, Backup Ganda (MySQL / Lokal SQLite), & Pindah Laptop (ArsipScan)

Dokumen ini memandu operasional harian, pemilihan penyimpanan database, backup, hingga cara memindahkan seluruh sistem **ArsipScan** dari laptop lama ke laptop baru tanpa kehilangan data.

---

## 1. Cara Menjalankan 1-Klik dari Layar Beranda (Desktop)

1. Jika memakai mode **MySQL**, nyalakan dulu **MySQL** di XAMPP Control Panel. *(Jika memakai mode **Lokal SQLite**, langkah ini tidak perlu, bisa langsung klik shortcut!)*
2. Klik dua kali ikon **`ArsipScan`** di Layar Beranda (Desktop).
3. Sistem otomatis menyalakan:
   - Mesin OCR Python in-memory (`127.0.0.1:8001`),
   - Tunnel HTTPS Cloudflare untuk HP scanner,
   - Server Laravel (`127.0.0.1:8000`),
   - Lalu **langsung membuka Dashboard Admin di browser** (`http://127.0.0.1:8000/admin`).
4. Login dengan akun Admin:
   - **Username:** `admin`
   - **Password:** sesuai sandi terbaru yang sudah disetel.
5. Jangan tutup jendela terminal `ArsipScan Launcher` selama aplikasi sedang digunakan. Ketika jendela ditutup, seluruh sesi HP otomatis diputus sehingga wajib scan QR ulang saat dinyalakan lagi.

### Membuat Ulang Shortcut Desktop (di Laptop Baru atau Jika Terhapus)
Klik kanan file `buat-shortcut-desktop.ps1` di folder proyek → pilih **Run with PowerShell**, atau jalankan lewat PowerShell di folder proyek:
```powershell
powershell -ExecutionPolicy Bypass -File .\buat-shortcut-desktop.ps1
```

---

## 2. Dua Mode Database: MySQL (XAMPP) vs Lokal (SQLite)

Seluruh struktur tabel (13 tabel inti + seluruh tabel dinamis `arsip_cat_*` per jenis dokumen) dibuat **100% identik dan terstruktur** di kedua mode:
- **MySQL (`db_arsip_scan` di XAMPP):** cocok untuk operasional harian di kantor yang sudah menjalankan XAMPP.
- **Lokal SQLite (`Arsip.Scn\database\arsip_local.sqlite`):** 1 file mandiri di dalam folder proyek, **tidak butuh XAMPP**, sangat praktis untuk backup instan maupun dibawa pindah laptop.

Mode yang sedang aktif selalu terlihat di pojok kiri bawah Dashboard Admin (**Penyimpanan: `MySQL`** atau **`Lokal (SQLite)`**). **Klik langsung tombol Penyimpanan tersebut** untuk:
- Berpindah 1-klik antara **MySQL (XAMPP)** dan **SQLite Lokal** (otomatis tersimpan & aktif tanpa restart, bisa sekalian menyalin data saat ini).
- **Import file `.sql` hasil unduhan phpMyAdmin/XAMPP** langsung ke mode **SQLite Lokal** lalu melanjutkannya tanpa XAMPP.
- Menjalankan **Backup Sekarang** ke folder `backups/`.

### Cara Ganti Mode & Migrasi Data Lewat Terminal (Alternatif CLI)
Buka PowerShell di folder `Arsip.Scn`, lalu jalankan perintah sesuai kebutuhan:

**A. Salin data MySQL → Lokal SQLite lalu pakai Lokal SQLite:**
```powershell
php artisan arsip:migrate-db mysql sqlite
php artisan arsip:switch-db sqlite
```

**B. Salin data Lokal SQLite → MySQL XAMPP lalu pakai MySQL:**
*(Pastikan MySQL XAMPP sudah START dan database `db_arsip_scan` sudah dibuat di phpMyAdmin.)*
```powershell
php artisan arsip:migrate-db sqlite mysql
php artisan arsip:switch-db mysql
```

**C. Membuat Backup Ganda Kapan Saja:**
```powershell
php artisan arsip:backup
```
File backup otomatis tersimpan di folder `backups\` dengan stempel waktu **WIB**:
1. `arsip_portable_YYYYMMDD_HHMMSS.json`: backup terstruktur semua 13 tabel inti + seluruh tabel dinamis `arsip_cat_*`.
2. `arsip_mysql_YYYYMMDD_HHMMSS.sql` *(jika mode MySQL)* atau `arsip_sqlite_YYYYMMDD_HHMMSS.sqlite` *(jika mode SQLite)*.

> **Tips Aman:** Sebelum pindah laptop atau melakukan perubahan besar, jalankan keduanya:
> `php artisan arsip:migrate-db mysql sqlite` (agar `arsip_local.sqlite` selalu sinkron) dan `php artisan arsip:backup`.

---

## 3. Panduan Lengkap Pindah dari Laptop Lama ke Laptop Baru

### Tahap 1: Persiapan di Laptop Lama
1. Pastikan aplikasi sedang tidak ada proses simpan, lalu buka PowerShell di `Arsip.Scn`:
   ```powershell
   php artisan arsip:migrate-db mysql sqlite
   php artisan arsip:backup
   ```
   *(Jika laptop lama sudah pakai mode SQLite, cukup jalankan `php artisan arsip:backup`.)*
2. Salin **seluruh folder `arsip`** ke Flashdisk / SSD Eksternal (termasuk subfolder `Arsip.Scn`, `ocr-service`, `sql`, `bin`, `backups`, `start.bat`, `start-tunnel.ps1`, dan `buat-shortcut-desktop.ps1`).
   - *Catatan:* Folder `ocr-service\.venv` boleh **tidak ikut disalin** (cukup buat ulang di laptop baru agar path Python sesuai).

### Tahap 2: Prasyarat di Laptop Baru (Windows)
Install perangkat lunak berikut di laptop baru:
1. **PHP 8.3+** (atau install **XAMPP** yang sudah sepaket berisi PHP + MySQL MariaDB + phpMyAdmin; pastikan `php` masuk ke PATH Windows, dan ekstensi `pdo_mysql`, `pdo_sqlite`, `mbstring`, `openssl`, `fileinfo` aktif di `php.ini`).
2. **Python 3.11 – 3.13** (centang **"Add Python to PATH"** saat instalasi).
3. *(Opsional)* **Composer**, hanya perlu jika folder `Arsip.Scn\vendor` tidak ikut disalin.

### Tahap 3: Aktivasi di Laptop Baru
1. Tempel folder `arsip` di laptop baru (misalnya `D:\arsip`).
2. **Siapkan Mini OCR Python** (cukup sekali di laptop baru, butuh internet pertama kali untuk mengunduh library & model ONNX):
   ```powershell
   cd D:\arsip\ocr-service
   python -m venv .venv
   .\.venv\Scripts\python.exe -m pip install --upgrade pip
   .\.venv\Scripts\python.exe -m pip install -r requirements.txt
   .\.venv\Scripts\python.exe test_ocr_selfcheck.py
   ```
   Pastikan muncul `OCR_SELFCHECK_OK`.
3. **Pilih Mode Database di Laptop Baru:**
   - **Cara Paling Cepat (Pakai Lokal SQLite, langsung jalan tanpa XAMPP):**
     ```powershell
     cd D:\arsip\Arsip.Scn
     php artisan arsip:switch-db sqlite
     ```
     Seluruh data arsip, bagian, jenis dokumen, tabel SQL dinamis, dan akun Admin dari laptop lama **langsung siap dipakai**!
   - **Atau Pakai MySQL XAMPP di Laptop Baru:**
     1. Buka XAMPP Control Panel → klik **Start** pada **MySQL**.
     2. Buat database kosong `db_arsip_scan` (`utf8mb4_unicode_ci`) lewat phpMyAdmin atau perintah:
        `C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS db_arsip_scan CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"`
     3. Migrasikan seluruh data dari file lokal SQLite ke MySQL laptop baru dalam 1 perintah:
        ```powershell
        cd D:\arsip\Arsip.Scn
        php artisan arsip:migrate-db sqlite mysql
        php artisan arsip:switch-db mysql
        ```
4. **Buat Shortcut 1-Klik di Layar Beranda Laptop Baru:**
   ```powershell
   cd D:\arsip
   powershell -ExecutionPolicy Bypass -File .\buat-shortcut-desktop.ps1
   ```
5. Klik dua kali ikon **`ArsipScan`** di Desktop laptop baru → Dashboard Admin terbuka otomatis → login dengan akun Admin Anda → buat QR baru untuk menghubungkan ulang HP scanner petugas!

---

## 4. Ringkasan Pemeliharaan (*Maintenance*)
- **Zona Waktu:** Otomatis menggunakan **WIB (`Asia/Jakarta`, UTC+7)** di Laravel, MySQL, SQLite, dan browser.
- **Keamanan Zero Photo Storage:** Foto dokumen diproses murni di RAM dan langsung dihapus setelah teks keluar; tidak ada folder upload foto yang membengkak di harddisk.
- **Sesi Perangkat HP:** Maksimal 3 jam per sesi & otomatis putus setiap kali server dimatikan/dinyalakan ulang.
- **Uji Kesehatan Sistem:** Kapan saja ingin memastikan seluruh sistem sehat setelah update, jalankan:
  ```powershell
  cd D:\arsip\Arsip.Scn
  php artisan test --filter=ArsipFlowTest
  ```
