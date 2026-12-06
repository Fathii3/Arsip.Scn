# Plan UI/UX: Gaya Modern Khas BYOND by BSI

Dokumen ini menetapkan sistem desain (*Design System*), tata letak, dan panduan interaksi untuk **Web Scanner HP (Android & iPhone)** serta **Dashboard Admin Laptop**. Seluruh antarmuka terinspirasi dari karakter **BYOND by BSI**: sejuk, modern, bersih, ramah ibu jari di layar HP, hangat dengan sentuhan tosca-emas, dan **bebas dari tampilan kaku maupun *AI slop***.

---

## 1. Karakter Visual & Filosofi Desain (BYOND by BSI)

1. **Sejuk & Tepercaya:** Dominasi ruang bersih (*whitespace*) dengan aksen **BSI Tosca (`#00A39D`)** sebagai warna aksi utama dan sentuhan lembut **BSI Warm Gold (`#F8AD3C`)** hanya pada aksen/status prioritas agar tetap elegan.
2. **Ramah & Tidak Kaku:** Menggunakan kartu membulat alami (*soft rounded cards*), *bottom sheet* di HP, pilihan cepat berbentuk *icon tile* / *chip* (bukan deretan `<select>` bawaan browser yang kaku), serta micro-interaction cepat dan halus.
3. **Fokus Tugas (*Few Taps*):** Petugas di lapangan harus bisa memilih Lokasi → Bagian → Jenis Berkas → Foto → Cek Typo → Kirim dengan sangat cepat tanpa halaman yang sesak.

---

## 2. Daftar Larangan *AI Slop* (Wajib Dihindari)

Untuk memastikan UI terasa seperti aplikasi perbankan modern sungguhan (bukan hasil template AI generik):

* **DILARANG** memakai tema gelap neon ungu/biru/cyberpunk atau glow berlebihan.
* **DILARANG** memakai gradasi pelangi norak atau *glassmorphism* buram yang menurunkan keterbacaan teks.
* **DILARANG** menaruh emoji mentah (`📊🔥🚀✅`) pada judul kartu, tombol, atau menu navigasi.
* **DILARANG** membuat 4 kartu KPI identik penuh warna mencolok hanya demi mengisi ruang kosong.
* **DILARANG** menumpuk 15 input form panjang dalam satu halaman di HP; gunakan alur bertahap yang ringan.
* **DILARANG** menulis kode `<svg>` panjang langsung di HTML/JS (lihat aturan ikon & aset pada Bagian 4).

---

## 3. Design Tokens (`frontend/assets/css/tokens.css`)

Seluruh warna, tipografi, radius, dan bayangan **wajib** merujuk pada CSS variables berikut agar tampilan konsisten dan mudah dirawat:

```css
:root {
  /* === Brand Identity (BYOND by BSI) === */
  --bsi-tosca: #00A39D;          /* Primary button, active nav, focus ring */
  --bsi-tosca-dark: #007C77;     /* Hover state & ujung gradasi lembut hero card */
  --bsi-tosca-deep: #005E5A;     /* Pressed state / aksen gelap */
  --bsi-mint-soft: #E6F6F5;      /* Latar ikon tile, active pill sidebar */
  --bsi-mint-tint: #F2FAF9;      /* Hover baris tabel / highlight lembut */

  --bsi-gold: #F8AD3C;           /* Aksen sekunder khas BSI (dipakai hemat) */
  --bsi-gold-dark: #B9730A;      /* Teks kontras pada badge emas */
  --bsi-gold-soft: #FEF6E7;      /* Latar status PENDING / WAITING_APPROVAL */

  /* === Surfaces & Neutrals === */
  --bg-canvas: #F5F7F9;          /* Latar utama halaman (sejuk, tidak menyilaukan) */
  --bg-surface: #FFFFFF;         /* Kartu, modal, sidebar, bottom sheet */
  --bg-subtle: #EDF2F4;          /* Input readonly, divider surface */
  --border-light: #E4ECEF;       /* Garis kartu tipis & halus */
  --border-strong: #CBD8DC;      /* Garis input fokus / hover */

  /* === Typography Ink === */
  --text-primary: #142221;       /* Dark teal-charcoal (harmonis dengan tosca) */
  --text-secondary: #536665;     /* Subjudul, label, metadata */
  --text-muted: #879998;         /* Placeholder, timestamp */
  --text-inverse: #FFFFFF;       /* Teks di atas warna BSI Tosca */

  /* === Semantic Status === */
  --status-approved-bg: #E6F6F0;
  --status-approved-text: #0D7A5F;
  --status-pending-bg: #FEF6E7;
  --status-pending-text: #B26A00;
  --status-danger-bg: #FDECEC;
  --status-danger-text: #C53030;
  --status-neutral-bg: #EDF1F3;
  --status-neutral-text: #536665;

  /* === Typography === */
  --font-sans: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;

  /* === Radius & Elevation === */
  --radius-sm: 10px;
  --radius-md: 14px;
  --radius-lg: 20px;
  --radius-xl: 24px;
  --radius-pill: 9999px;

  --shadow-card: 0 4px 16px rgba(15, 35, 34, 0.045);
  --shadow-float: 0 10px 28px rgba(0, 124, 119, 0.14);
  --shadow-sheet: 0 -8px 30px rgba(15, 35, 34, 0.10);

  /* === Motion === */
  --ease-smooth: cubic-bezier(0.2, 0.8, 0.2, 1);
  --dur-fast: 150ms;
  --dur-normal: 220ms;
}
```

### Aturan Tipografi
* **Font Utama:** `Plus Jakarta Sans` (bobot `400`, `500`, `600`, `700`), geometris, hangat, sangat nyaman dibaca di layar HP maupun monitor laptop.
* **Angka & Kode (`tabular-nums`):** Wajib aktifkan `font-variant-numeric: tabular-nums;` untuk Nomor Rekening, Nomor CIF, Nominal Rupiah, Kode Lemari/Rak/Boks, dan waktu scan agar sejajar sempurna.

---

## 4. Aturan Ikon & Aset Visual (Tanpa Inline SVG Panjang)

1. **Ikon UI:** Gunakan library **Lucide Icons** (`lucide` via CDN/bundle lokal) dengan ketebalan garis seragam (`stroke-width="1.75"`). Ikon dipanggil cukup dengan `<i data-lucide="camera"></i>` di dalam wadah bulat lembut (`--bsi-mint-soft` + warna ikon `--bsi-tosca`).
2. **QR Code:** Gunakan library **`qrcode`** / **`qrcode.js`** (render langsung ke `<canvas>` atau data URL).
3. **Logo & Ilustrasi:** Simpan sebagai file eksternal terpisah di `frontend/assets/img/` (mis. `logo-arsip.svg`, `empty-queue.webp`) dan tampilkan lewat tag `<img>`, **bukan** kode `<svg>` mentah di dalam HTML/JS.

---

## 5. Rancangan Layar Mobile Web Scanner (Android & iPhone)

Dirancang *mobile-first* (`max-width: 480px`, nyaman dioperasikan satu tangan, tinggi tombol sentuh minimal `48px`, mendukung *safe-area-inset* iPhone).

### Layar M1: Pairing QR & Menunggu Approval (`WAITING_APPROVAL`)
* **Header Lengkung Tosca:** Gradasi halus `#00A39D` → `#007C77` dengan logo sistem & salam singkat.
* **Kartu Pairing:** Input nama perangkat/petugas (contoh: *"HP CS 1 - Rina"*), deteksi otomatis OS (`Android` / `iOS`), dan tombol pill tosca **"Minta Izin Terhubung"**.
* **State Menunggu:** Kartu putih bersih dengan indikator pulse lembut warna **BSI Gold (`#F8AD3C`)** bertuliskan *"Menunggu Persetujuan Admin di Laptop..."*. Begitu Admin klik Setujui, halaman langsung beralih otomatis ke Layar M2.
* **State Diblokir/Diputus:** Tampilan tenang dengan ikon perisai merah lembut *"Akses Perangkat Dinonaktifkan"* (kamera tidak pernah diminta).

### Layar M2: Beranda Setup Input (Sebelum Foto)
```text
+------------------------------------------+
| [Gradasi Tosca #00A39D -> #007C77]       |
|  Arsip BYOND-Style      (o) CONNECTED    |
|  HP CS 1 - Rina                          |
|  +------------------------------------+  |
|  | Lokasi Aktif (Tetap saat scan)     |  |
|  | L-01  >  R-01  >  B-01     [Ubah]  |  |
|  +------------------------------------+  |
+------------------------------------------+
|  1. Pilih Bagian                         |
|  +----------------+  +----------------+  |
|  | [ikon] CS      |  | [ikon] Teller  |  |
|  +----------------+  +----------------+  |
|  +----------------+  +----------------+  |
|  | [ikon] Pembiay |  | [ikon] Ops     |  |
|  +----------------+  +----------------+  |
|  [ + Bagian Custom...                 ]  |
|                                          |
|  2. Pilih Jenis Berkas (Customer Service)|
|  (o) Formulir Pembukaan Rekening (CIF)   |
|  ( ) Kartu Contoh Tanda Tangan           |
|  ( ) Layanan E-Channel / BYOND / ATM     |
|  ( ) Perubahan Data Nasabah              |
|  [ + Jenis Berkas Custom...           ]  |
|                                          |
|  ======================================  |
|  [  [ikon kamera]  Foto & Baca Berkas ]  |
|  ======================================  |
+------------------------------------------+
```
* **Bottom Sheet Ubah Lokasi:** Saat klik **[Ubah]**, muncul *bottom sheet* melengkung dari bawah untuk memilih `Lemari → Rak → Boks` secara bertingkat tanpa pindah halaman.
* **Opsi Custom:** Jika memilih **+ Bagian Custom** atau **+ Jenis Berkas Custom**, kolom input teks muncul halus tepat di bawah kartu tanpa membuat halaman berantakan.

### Layar M3: Kamera Web Full-Focus & Proses OCR In-Memory
* Layar penuh bersih dengan bingkai sudut (*corner guide*) warna tosca untuk membantu meluruskan kertas.
* Bar atas tipis menampilkan chip berkas terpilih (mis. `Teller · Slip Setoran Tunai`) dan tombol **Kembali**.
* Tombol jepret bundar besar di tengah bawah + tombol Flash/Torch (jika didukung perangkat).
* **Pasca-Jepret:** Kamera **langsung dimatikan seketika**, tampilkan *shimmer/skeleton loading* singkat *"Mengekstrak teks sesuai filter..."* (~1 detik) saat buffer gambar diproses di RAM laptop lalu dihapus.

### Layar M4: Cek & Koreksi Typo (Review Sebelum Kirim)
* **Ringkasan Chip:** Menampilkan `Bagian`, `Jenis Berkas`, dan `L-01 › R-01 › B-01`.
* **Form Field Otomatis:** Kolom isian terisi otomatis sesuai template (mis. `Nomor Rekening`, `Nama Nasabah`, `Nominal`, `Tanggal`) dengan label jelas dan tombol silang kecil untuk cepat menghapus isi field bila salah baca.
* **Tambahan Custom Field:** Tombol ringan **`+ Tambah Kolom Custom`** (pasangan *Nama Kolom* & *Isi*) untuk berkas di luar template.
* **Accordion Teks Mentah OCR:** Tertutup secara default agar layar rapi; bisa dibuka dengan 1 ketukan bila petugas ingin menyalin teks mentah hasil baca OCR.
* **Sticky Action Bar Bawah:**
  * Tombol Sekunder (outline): **Foto Ulang**
  * Tombol Utama (BSI Tosca pill): **Kirim ke Admin**

### Layar M5: Bottom Sheet Sukses & Scan Lagi (Lokasi Tetap)
* Ikon centang tosca lembut + keterangan *"Arsip masuk antrean PENDING"*.
* Dua tombol besar yang jelas:
  * **Scan Berkas Lagi (Lokasi Tetap)** → langsung kembali ke Layar M2 dengan `Lemari / Rak / Boks` (dan Bagian) tetap terisi!
  * **Ganti Lokasi / Selesai** → membuka pemilih lokasi.

---

## 6. Rancangan Layar Desktop Admin Dashboard (Laptop Lokal)

Dirancang untuk layar `1280px–1920px` dengan **Sidebar Kiri Ramping (`240px`)** putih bersih dan area kerja lapang di kanan (`#F5F7F9`).

```text
+--------------------+------------------------------------------------------+
| [Logo] ArsipScan   |  Verifikasi Antrean PENDING        [+ Tambah HP QR]  |
|  Local Ops Panel   |------------------------------------------------------|
|                    |  [Antrean (8)]            | Detail Arsip #1042       |
|  > Ringkasan       |  +---------------------+  | CS · Pembukaan Rekening  |
|  > Verifikasi (8)  |  | #1042 Pembukaan Rek |  | Lokasi: L-01 > R-01 > B-1|
|  > Cari Arsip      |  | Budi Santoso · CS   |  | HP CS 1 · 2 menit lalu   |
|  > Perangkat HP(1) |  | 2m lalu             |  |--------------------------|
|  > Master Data     |  +---------------------+  | No. CIF      [00482910 ] |
|                    |  | #1041 Slip Setoran  |  | No. Rekening [7190283..] |
|                    |  | Siti Aminah · TLR   |  | NIK          [327301...] |
|                    |  | 5m lalu             |  | Nama Nasabah [Budi San.] |
|                    |  +---------------------+  | [v] Teks Mentah OCR      |
|                    |                           |--------------------------|
|  Admin: Operasional|                           | [Hapus] [Simpan] [SETUJU]|
+--------------------+------------------------------------------------------+
```

### 5 Halaman Utama Admin
1. **Ringkasan:** Kartu hero tosca elegan berisi ringkasan antrean `PENDING` hari ini + tombol langsung **"Mulai Verifikasi"** & **"Tambah HP via QR"**, serta daftar perangkat HP yang sedang `CONNECTED` dan permintaan `WAITING_APPROVAL` (badge emas menonjol agar admin langsung tahu ada HP meminta izin).
2. **Verifikasi Arsip (`PENDING`) (*Split View*):** Panel kiri daftar kartu antrean (bisa difilter per Bagian); panel kanan detail field terstruktur & lokasi fisik yang langsung bisa diedit inline sebelum klik **Setujui (`APPROVED`)** atau **Hapus**.
3. **Pencarian Arsip (`APPROVED`):** Kolom pencarian menonjol di bagian atas (pencarian nomor CIF, rekening, akad, nama nasabah, atau kata kunci teks OCR) + bar filter pill (*Bagian, Jenis Berkas, Lemari/Rak/Boks*). Setiap hasil menampilkan **pill alamat fisik kontras tinggi** (`Ruang Arsip Lt. 1 · L-01 › R-01 › B-01`) agar petugas langsung tahu di mana berkas kertas berada.
4. **Kontrol Perangkat HP & QR Pairing:**
   * Modal **Tambah HP** menampilkan QR Code besar tajam dengan hitung mundur kedaluwarsa (mis. `02:45`) dan tombol *Buat Ulang QR*.
   * Tabel perangkat dikelompokkan rapi berdasarkan status (`WAITING_APPROVAL`, `CONNECTED`, `DISCONNECTED`, `BLOCKED`) dengan tombol aksi satu klik (*Setujui, Tolak, Putus, Blokir, Hapus*).
5. **Master Data (Lokasi & Filter OCR):** Tab terpisah untuk mengelola `Lemari / Rak / Boks`, `Bagian`, `Jenis Berkas`, dan aturan kolom `Template Field OCR` (menambah/mengedit field & kata kunci filter tanpa menyentuh kode).

---

## 7. Standar Responsivitas & Aksesibilitas

* **Mobile First (`360px–480px`):** Tidak ada horizontal scroll, target sentuh minimal `44px–48px`, font isi minimal `14px` (input `16px` agar Safari iPhone tidak *auto-zoom* saat mengetik!).
* **Kontras Warna:** Teks di atas `#FFFFFF` dan `#F5F7F9` wajib memenuhi rasio kontras WCAG AA (minimal `4.5:1`).
* **Feedback Instan:** Setiap aksi (Pairing, OCR, Edit, Approve, Blokir) menampilkan *toast notification* ringkas di sudut atas/bawah dengan pesan Bahasa Indonesia yang jelas dan tidak teknis.
