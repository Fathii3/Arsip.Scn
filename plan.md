# Plan Sistem Arsip Digital: Scan Foto OCR In-Memory (Opsi B) & MySQL XAMPP

Dokumen ini adalah rancangan alur, arsitektur teknis, dan rencana implementasi sistem pengarsipan dokumen lintas perangkat (**Android & iPhone** ke **Laptop Lokal**) dengan pendekatan **Opsi B (OCR di RAM Laptop, Zero Photo Storage)** dan database **MySQL (XAMPP)**.

---

## 1. Tujuan & Prinsip Arsitektur

1. **Kompatibel Android & iPhone tanpa Install Aplikasi:** Halaman scanner berjalan sebagai Web App (Chrome Android & Safari iPhone) yang terhubung lewat **HTTPS**.
2. **Akses Beda Jaringan, Gratis, & Anti-Blokir:** Laptop diekspos secara aman menggunakan **Tailscale Funnel** (URL HTTPS tetap gratis `*.ts.net`, tanpa app di HP) atau **Cloudflare Tunnel** (dan opsi **Tailscale VPN** bila ingin 100% privat untuk data nasabah sensitif).
3. **Zero Photo Storage & HP Tetap Adem (Opsi B):**
   * Foto dijepret via kamera web (`getUserMedia` → `<canvas>` di RAM), **tidak pernah disimpan ke Galeri HP**.
   * Begitu tombol jepret ditekan, **kamera langsung dimatikan (`track.stop()`)** agar HP tidak panas dan baterai hemat.
   * Foto terkompresi (~150–250 KB) dikirim sementara ke **RAM server laptop** untuk diproses oleh mesin OCR lokal (mis. RapidOCR/PaddleOCR), hasil ekstraksi JSON dikirim balik ke HP, lalu **buffer foto langsung dihapus dari RAM (0 file foto tersimpan di harddisk laptop dan 0 foto di MySQL)**.
4. **Keamanan QR Pairing + Approval Admin:** HP yang baru memindai QR tidak langsung bisa mengirim data. Status masuk **`WAITING_APPROVAL`** dulu, lalu baru aktif (**`CONNECTED`**) setelah Admin klik **SETUJUI** di laptop.
5. **Input Dinamis per Bagian & Jenis Berkas (+ Opsi Custom):** Sebelum memotret, petugas memilih **Lokasi Fisik (`Lemari / Rak / Boks`)**, **Bagian** (*Customer Service, Teller, Kredit, dll. + Custom*), dan **Jenis Berkas** (*dinamis per bagian + Custom*). Pilihan ini otomatis menentukan **filter ekstraksi OCR** dan kolom form di HP.
6. **Database MySQL (XAMPP):** Seluruh data tersimpan rapi di MySQL/MariaDB XAMPP (`InnoDB`, `utf8mb4`, `FULLTEXT INDEX`), sangat ringan karena murni teks dan metadata.

---

## 2. Arsitektur Teknis (Stack)

| Komponen | Teknologi yang Digunakan | Peran |
| :--- | :--- | :--- |
| **Database** | **MySQL / MariaDB (XAMPP)** | Menyimpan akun admin, perangkat HP, token, lokasi fisik, master Bagian/Jenis Berkas/Filter OCR, arsip (`PENDING`/`APPROVED`), dan audit log. |
| **Server Aplikasi Utama (Laptop)** | **Laravel (PHP 8.x)** *(terhubung ke MySQL XAMPP `127.0.0.1:3306`)* | Menyajikan Dashboard Admin (Blade), Web Scanner HP (Blade), Autentikasi Admin, Middleware validasi token HP (`CONNECTED`), API CRUD MySQL, dan meneruskan gambar RAM ke Mini OCR Service. |
| **Mini OCR Service (Lokal Loopback)** | **Python (FastAPI) + RapidOCR (`rapidocr-onnxruntime`)** *(`127.0.0.1:8001`)* | Menerima raw bytes gambar dari Laravel di RAM, menjalankan OCR lokal & ekstraksi field regex **100% di RAM**, lalu langsung melepas memori (0 file ke harddisk). |
| **Web Scanner (HP Android & iPhone)** | **Laravel Blade + CSS Modular (`tokens.css`) + Vanilla JS** | Akses kamera web, matikan kamera pasca-jepret, kompres gambar di `<canvas>`, kirim raw JPEG/Base64 di RAM, form dinamis Bagian/Jenis Berkas/Custom, koreksi typo, kirim teks. |
| **Jembatan Koneksi Lintas Jaringan** | **Cloudflare Tunnel / Tailscale Funnel / `localhost.run`** *(didiskusikan & dipasang di Tahap akhir)* | Menyediakan **HTTPS valid otomatis** (syarat wajib kamera Android/iPhone), tembus NAT/CGNAT tanpa port forwarding, tanpa layar warning/blokir. |

---

## 3. Flowchart Alur Sistem Lengkap

```mermaid
flowchart TD
    START(["MULAI"]) --> S1

    subgraph P1 ["1. KONEKSI HP, QR PAIRING & APPROVAL ADMIN"]
        S1["Nyalakan MySQL XAMPP, Server Laravel, Mini OCR Python, dan HTTPS Tunnel"]
        S1 --> D1{"HP sudah punya token?"}

        D1 -- "Tidak" --> A1["Admin klik Tambah HP dan tampilkan QR Code"]
        A1 --> A2["HP Android atau iPhone pindai QR lewat browser HTTPS"]
        A2 --> A3["Petugas isi nama perangkat lalu kirim permintaan pairing"]
        A3 --> DB1[("Simpan perangkat MySQL: WAITING_APPROVAL")]
        DB1 --> A4["Layar HP menunggu persetujuan Admin"]
        A4 --> D2{"Admin di laptop menyetujui?"}
        D2 -- "Tolak" --> DB2[("Update MySQL: REJECTED")]
        DB2 --> DENY["Akses ditolak dan kamera tidak diaktifkan"]
        D2 -- "Setujui" --> DB3[("Terbitkan token dan Update MySQL: CONNECTED")]

        CTRL["Kontrol Admin kapan saja: Putus, Blokir, atau Hapus"] -. "Update MySQL" .-> D3

        D1 -- "Ya" --> D3{"HP diblokir, diputus, atau dihapus?"}
        DB3 --> D3
        D3 -- "Ya" --> DENY
        D3 -- "Tidak" --> ALLOW["Buka halaman utama Web Scanner HP"]
    end

    DENY --> ENDNODE(["SELESAI"])
    ALLOW --> B1

    subgraph P2 ["2. SETUP INPUT, FOTO & OCR IN-MEMORY DI RAM LAPTOP"]
        B1["Pilih Lokasi Fisik: Lemari, Rak, Boks"]
        B1 --> B2["Pilih Bagian: CS, Teller, dll atau Custom"]
        B2 --> B3["Pilih Jenis Berkas sesuai Bagian atau Custom"]
        B3 --> B4["Muat kolom form dan filter OCR sesuai Jenis Berkas"]
        B4 --> B5["Klik Buka Kamera lalu arahkan dokumen dan jepret Foto"]
        B5 --> B6["Kamera langsung dimatikan dan gambar dikompres di RAM browser"]
        B6 --> B7["Kirim foto sementara ke endpoint OCR laptop dengan validasi token"]
        B7 --> D4{"Token valid dan CONNECTED?"}
        D4 -- "Tidak" --> DENY
        D4 -- "Ya" --> B8["Laptop jalankan OCR lokal di RAM dan ekstrak field sesuai filter"]
        B8 --> B9["Hapus buffer foto dari RAM laptop seketika dan kirim JSON teks ke HP"]
        B9 --> B10["Form HP terisi otomatis dan hapus gambar di RAM browser HP"]
        B10 --> D5{"Data hasil OCR sesuai fisik kertas?"}
        D5 -- "Foto buram atau ulang" --> B5
        D5 -- "Ada typo atau tambah field custom" --> B11["Petugas koreksi teks atau edit kolom di HP"]
        D5 -- "Ya" --> B12["Klik KIRIM data teks dan lokasi"]
        B11 --> B12
        B12 --> D6{"Token masih valid dan CONNECTED?"}
        D6 -- "Tidak" --> DENY
        D6 -- "Ya" --> DB4[("Simpan teks dan metadata ke MySQL: PENDING")]
        DB4 --> D7{"Scan berkas lagi?"}
        D7 -- "Ya" --> B13["Reset isian teks, Lokasi Fisik tetap dipertahankan"]
        B13 --> B2
    end

    D7 -- "Tidak" --> V1

    subgraph P3 ["3. VERIFIKASI ADMIN DI LAPTOP"]
        V1["Admin buka antrean arsip PENDING"]
        V1 --> V2["Tampilkan Bagian, Jenis Berkas, data teks OCR, dan Lokasi Fisik"]
        V2 --> D8{"Data teks, kategori, dan lokasi sudah benar?"}
        D8 -- "Tidak" --> V3["Edit data, ubah lokasi, atau Hapus arsip"]
        D8 -- "Ya" --> V4["Klik SETUJUI"]
        V3 --> D9{"Arsip dihapus?"}
        D9 -- "Ya" --> DB5[("Update MySQL: DELETED dan catat log")]
        D9 -- "Tidak" --> V4
        V4 --> DB6[("Update MySQL: APPROVED dan catat log")]
    end

    DB5 --> Q1
    DB6 --> Q1

    subgraph P4 ["4. PENCARIAN ARSIP"]
        Q1{"Cari arsip?"}
        Q1 -- "Tidak" --> ENDNODE
        Q1 -- "Ya" --> Q2["Isi kata kunci atau filter Bagian, Jenis Berkas, dan Lokasi"]
        Q2 --> DB7[("Query FULLTEXT MySQL khusus status APPROVED")]
        DB7 --> Q3["Tampilkan detail teks arsip dan alamat fisik Lemari, Rak, Boks"]
        Q3 --> ENDNODE
    end
```

---

## 4. Alur Detail OCR *Zero-Storage* (Opsi B)

Diagram berikut memastikan **0 foto tersimpan di HP** dan **0 foto tersimpan di harddisk laptop**:

```mermaid
sequenceDiagram
    participant HP as Browser HP (Android / iPhone)
    participant API as Server Laravel (Laptop)
    participant OCR as Mini OCR Python RapidOCR (RAM)
    participant DB as MySQL (XAMPP)

    HP->>HP: Pilih Lokasi, Bagian, dan Jenis Berkas
    HP->>HP: Buka kamera, jepret 1 foto, langsung MATIKAN kamera
    HP->>HP: Kompres gambar di canvas RAM (~200 KB, tidak ke Galeri)
    HP->>API: POST /api/ocr/extract (Token + jenis_berkas_id + buffer gambar)
    API->>DB: Cek hash token dan status = CONNECTED
    DB-->>API: Valid (CONNECTED) + aturan template_field_berkas
    API->>OCR: Baca teks dari bytes gambar di RAM
    OCR-->>API: Teks mentah + hasil ekstraksi field sesuai regex filter
    API->>API: Hapus buffer gambar dari RAM (gc / tidak ditulis ke disk)
    API-->>HP: Kembalikan JSON teks dan field terisi otomatis
    HP->>HP: Hapus canvas RAM HP, petugas cek dan perbaiki typo
    HP->>API: POST /api/arsip (Token + JSON teks + lokasi, TANPA foto)
    API->>DB: INSERT arsip_dokumen (status = PENDING)
    DB-->>API: Sukses tersimpan (id arsip)
    API-->>HP: Konfirmasi terkirim dan siap scan berkas berikutnya
```

---

## 5. Rincian Desain UI & Fitur Setiap Modul

### A. Modul Koneksi & Keamanan Perangkat (Laptop & HP)
* **Dashboard Admin → Perangkat HP:**
  * Tombol **Tambah HP** → menghasilkan QR Code berlaku 3 menit (sekali pakai).
  * Daftar tab status: **Menunggu Persetujuan (`WAITING_APPROVAL`)**, **Terhubung (`CONNECTED`)**, **Diputus/Diblokir (`DISCONNECTED`/`BLOCKED`)**.
  * Aksi cepat per perangkat: **Setujui**, **Tolak**, **Putus Koneksi**, **Blokir**, **Hapus** (soft delete agar histori arsip tetap terjaga).
* **Halaman Pairing di HP:**
  * Buka link dari QR → isi nama/identitas (mis. *"HP CS 2 - Ani"*) → layar menunggu otomatis polling tiap 2 detik (atau SSE/WebSocket).
  * Begitu disetujui, token tersimpan di HP dan langsung masuk ke halaman Scanner.

### B. Modul Setup Input & Scanner di HP (Sebelum Foto)
1. **Lokasi Fisik (`Lemari → Rak → Boks`):** Dropdown bertingkat (cascading). Tersimpan di state lokal agar saat **Scan Lagi** petugas tidak perlu memilih ulang lokasi.
2. **Bagian / Divisi:** Dropdown dari master `bagian` (*Customer Service, Teller, Kredit, Operasional, Umum*) + tombol/opsi **`+ Custom Bagian`**.
3. **Jenis Berkas:** Dropdown otomatis terfilter sesuai Bagian terpilih:
   * *Customer Service:* Pembukaan Rekening, Penggantian Kartu/Buku Tabungan, Penutupan Rekening, Pengaduan Nasabah, Formulir CIF.
   * *Teller:* Slip Setoran Tunai, Slip Penarikan Tunai, Slip Transfer/Kliring, Nota Debet/Kredit.
   * **`+ Custom Jenis Berkas`:** Memunculkan input nama jenis berkas bebas + tombol **Tambah Kolom Custom** (pasangan `Nama Kolom` & `Isi`) agar berkas di luar template tetap bisa diarsipkan rapi.
4. **Filter OCR Otomatis:**
   * Jika memilih jenis berkas dari template, laptop otomatis menerapkan pola ekstraksi (`template_field_berkas`) untuk mengisi kolom yang relevan (mis. `no_rekening`, `nama_nasabah`, `nominal`, `tanggal_transaksi`).
   * Jika memilih **Custom**, laptop mengembalikan teks mentah OCR + deteksi umum (tanggal, angka/nomor, judul) agar petugas tinggal salin/rapikan ke kolom custom.
5. **Mode Hemat Panas & Memori:**
   * Tombol **Ambil Foto** menyalakan kamera hanya saat dibutuhkan → begitu tombol jepret ditekan, kamera langsung berhenti.
   * Tersedia tombol **Foto Ulang** jika gambar buram sebelum klik **KIRIM**.

### C. Modul Verifikasi Admin & Pencarian Arsip (Laptop)
* **Antrean `PENDING`:** Menampilkan tabel antrean masuk real-time, filter per Bagian/HP, form edit teks/field JSON/lokasi fisik, serta tombol **SETUJUI (`APPROVED`)** dan **HAPUS (`DELETED`)**.
* **Promosi Custom ke Master (Opsional):** Jika banyak petugas memakai `bagian_custom` atau `jenis_berkas_custom` yang sama, admin bisa menambahkannya ke daftar master langsung dari dashboard.
* **Pencarian `APPROVED`:** Kolom cari satu pintu berbasis `FULLTEXT` MySQL (`nomor_dokumen`, `judul_dokumen`, `nama_nasabah_pihak`, `raw_ocr_text`) + filter Bagian, Jenis Berkas, dan lokasi (`Lemari / Rak / Boks`), lengkap dengan badge lokasi fisik jelas agar dokumen kertas cepat ditemukan.

---

## 6. Sinkronisasi Database MySQL (XAMPP)

Struktur ERD dan skema DDL lengkap khusus **MySQL / MariaDB XAMPP** (termasuk seed data contoh *Customer Service* & *Teller*) telah diperbarui pada [erd_sistem_arsip.md](file:///d:/VC/arsip/erd_sistem_arsip.md) dengan **12 tabel terhubung**:

* **Keamanan & Perangkat:** `admin`, `qr_pairing_token`, `perangkat_hp`, `log_perangkat_hp`
* **Lokasi Fisik (3NF):** `lemari`, `rak`, `boks`
* **Kategori & Filter OCR:** `bagian`, `jenis_berkas`, `template_field_berkas`
* **Arsip & Audit (Zero Photo):** `arsip_dokumen`, `log_verifikasi_arsip`

---

## 7. Daftar Endpoint API Utama

| Metode & Endpoint | Akses | Fungsi |
| :--- | :--- | :--- |
| `POST /api/admin/login` | Admin | Login dashboard web lokal di laptop |
| `POST /api/admin/qr-pairing` | Admin | Generate token QR baru (expired 3 menit) |
| `POST /api/pairing/request` | Publik (via QR valid) | HP mengajukan pairing → status `WAITING_APPROVAL` |
| `GET /api/pairing/status/{code}` | HP (polling) | Cek apakah sudah di-approve admin & ambil `auth_token` |
| `POST /api/admin/devices/{id}/approve` | Admin | Setujui HP (`CONNECTED`) & terbitkan token |
| `PATCH /api/admin/devices/{id}/status` | Admin | Kontrol HP: `DISCONNECTED`, `BLOCKED`, `DELETED`, `REJECTED` |
| `GET /api/scanner/master-data` | HP (`CONNECTED`) | Ambil daftar Lemari/Rak/Boks, Bagian, Jenis Berkas & Template Field |
| `POST /api/ocr/extract` | HP (`CONNECTED`) | Terima buffer gambar di RAM → OCR + filter regex → buang gambar → kirim JSON teks |
| `POST /api/scanner/arsip` | HP (`CONNECTED`) | Simpan hasil review teks & lokasi ke MySQL (`PENDING`), tanpa foto |
| `GET /api/admin/arsip/pending` | Admin | Lihat daftar antrean verifikasi `PENDING` |
| `PUT /api/admin/arsip/{id}` | Admin | Edit teks, field JSON, kategori, atau lokasi fisik arsip |
| `POST /api/admin/arsip/{id}/approve` | Admin | Setujui arsip → status `APPROVED` |
| `DELETE /api/admin/arsip/{id}` | Admin | Soft delete arsip → status `DELETED` |
| `GET /api/admin/arsip/search` | Admin | Pencarian kata kunci & filter khusus data `APPROVED` |

---

## 8. Rencana Implementasi Bertahap

### Tahap 1: Fondasi Database & Struktur Proyek
* Buat database `db_arsip_scan` di **phpMyAdmin (XAMPP)** dan import DDL MySQL dari [erd_sistem_arsip.md](file:///d:/VC/arsip/erd_sistem_arsip.md).
* Inisialisasi proyek **Laravel (`web/`)** dengan koneksi ke MySQL XAMPP, autentikasi Admin, serta halaman dashboard awal, ditambah **Mini OCR Service (`ocr-service/`)** berbasis Python FastAPI + RapidOCR lokal (`127.0.0.1:8001`).

### Tahap 2: Sistem Koneksi HP (QR Pairing + Approval + Kontrol Admin)
* Implementasikan generator QR Code di dashboard Admin.
* Bangun alur request pairing (`WAITING_APPROVAL`), persetujuan admin (`CONNECTED` + hash token), serta middleware validasi token di setiap request HP.
* Implementasikan kontrol admin (*Putus / Blokir / Hapus*) yang langsung memutus akses HP.

### Tahap 3: Master Data Dinamis (Lokasi, Bagian, Jenis Berkas & Filter OCR)
* Bangun CRUD master `Lemari / Rak / Boks`, `Bagian` (*CS, Teller, dll.*), `Jenis Berkas`, dan aturan ekstraksi `template_field_berkas` (regex/keyword filter).
* Sediakan dukungan input **Custom** (`bagian_custom`, `jenis_berkas_custom`, serta penambahan field dinamis JSON).

### Tahap 4: Web Scanner HP & Engine OCR In-Memory (Opsi B)
* Bangun antarmuka mobile-first (Android Chrome & iPhone Safari): pemilihan Lokasi → Bagian → Jenis Berkas/Custom → Kamera Web (mati otomatis pasca-jepret + kompresi `<canvas>`).
* Integrasikan **Laravel (`OcrProxyService`) → Mini OCR Python (`RapidOCR`)** untuk membaca raw `bytes` gambar murni di RAM (tanpa `multipart` disk temp PHP), menerapkan filter field jenis berkas, lalu memastikan 0 file ditulis ke disk.
* Implementasikan layar cek/koreksi typo, tombol **KIRIM (`PENDING`)**, dan fitur **Scan Lagi (Lokasi Tetap)**.

### Tahap 5: Verifikasi Admin, Pencarian `APPROVED`, & Koneksi Tunnel HTTPS
* Bangun halaman antrean `PENDING` (edit teks/lokasi, hapus, setujui `APPROVED`) beserta pencatatan `log_verifikasi_arsip`.
* Bangun halaman pencarian cepat `APPROVED` (kata kunci `FULLTEXT` + filter Bagian/Jenis Berkas/Lokasi).
* Konfigurasi HTTPS Tunnel pilihan (**Cloudflare Tunnel** / **Tailscale Funnel**) ke port Laravel lokal agar bisa diakses via `HTTPS` lintas jaringan.

### Tahap 6: Pengujian End-to-End (Android & iPhone)
* Uji pairing QR dari Android (Chrome) dan iPhone (Safari) menggunakan jaringan seluler 4G/5G (beda jaringan dari laptop).
* Uji skenario penolakan, blokir, dan pemutusan HP saat sedang di halaman scanner.
* Uji akurasi OCR in-memory untuk berkas CS, Teller, dan mode Custom, sekaligus memastikan **0 file foto tersimpan** di Galeri HP maupun direktori laptop.
* Uji alur lengkap: `PENDING` → edit & `APPROVED` → ditemukan pada pencarian beserta alamat fisik lengkap.
