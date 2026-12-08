<!-- modal qr pairing hp -->
<div class="modal-backdrop hidden" id="modal-qr" role="dialog" aria-modal="true" aria-labelledby="modal-qr-title">
  <div class="modal-box">
    <div class="modal-header">
      <h3 class="modal-title" id="modal-qr-title">Hubungkan HP Baru via QR Code</h3>
      <button type="button" class="btn btn-outline btn-icon" id="btn-close-qr" data-close-modal="modal-qr" aria-label="Tutup">
        <i data-lucide="x"></i>
      </button>
    </div>

    <div class="field-group">
      <label class="field-label" for="qr-public-url">URL Publik HTTPS Aktif</label>
      <div class="row">
        <input class="input" id="qr-public-url" type="url" placeholder="https://xxxx.trycloudflare.com">
        <button class="btn btn-secondary btn-sm" id="btn-apply-url" type="button">Terapkan</button>
      </div>
      <span class="text-muted">Otomatis terisi dari tunnel Cloudflare agar kamera Android &amp; iPhone bisa aktif.</span>
    </div>

    <div class="qr-stage">
      <canvas id="qr-canvas" width="220" height="220"></canvas>
      <div class="badge badge-pending tabular" id="qr-countdown">Berlaku 03:00</div>
      <div id="qr-full-link" class="code-chip qr-link-text"></div>
    </div>

    <div class="modal-footer">
      <button class="btn btn-outline btn-sm" id="btn-copy-qr-link" type="button">
        <i data-lucide="copy"></i><span>Salin Link</span>
      </button>
      <button class="btn btn-primary btn-sm" id="btn-regen-qr" type="button">
        <i data-lucide="refresh-cw"></i><span>Buat Ulang QR</span>
      </button>
    </div>
  </div>
</div>

<!-- modal tambah & edit arsip -->
<div class="modal-backdrop hidden" id="modal-arsip-crud" role="dialog" aria-modal="true" aria-labelledby="arsip-crud-title">
  <div class="modal-box modal-box--lg">
    <div class="modal-header">
      <h3 class="modal-title" id="arsip-crud-title">Tambah Arsip Baru</h3>
      <button type="button" class="btn btn-outline btn-icon" id="btn-close-arsip-crud" data-close-modal="modal-arsip-crud" aria-label="Tutup">
        <i data-lucide="x"></i>
      </button>
    </div>
    <form id="form-arsip-crud">
      <input type="hidden" id="crud-arsip-id" value="">

      <div id="crud-create-cat-wrap" class="form-grid-2">
        <div class="field-group">
          <label class="field-label" for="crud-bagian">Bagian *</label>
          <select class="select" id="crud-bagian"></select>
          <input class="input hidden mt-sm" id="crud-bagian-custom" placeholder="Nama Bagian Custom...">
        </div>
        <div class="field-group">
          <label class="field-label" for="crud-kategori">Kategori / Jenis Berkas *</label>
          <select class="select" id="crud-kategori"></select>
          <input class="input hidden mt-sm" id="crud-kategori-custom" placeholder="Nama Kategori Custom...">
        </div>
      </div>

      <div class="field-group">
        <label class="field-label" for="crud-judul">Judul Dokumen *</label>
        <input class="input" id="crud-judul" required placeholder="Contoh: Pembukaan Rekening - Budi Santoso">
      </div>
      <div class="field-group">
        <label class="field-label" for="crud-boks">Lokasi Fisik (Lemari › Rak › Boks) *</label>
        <select class="select" id="crud-boks" required></select>
      </div>

      <div id="crud-generic-meta-wrap" class="form-grid-2">
        <div class="field-group"><label class="field-label" for="crud-nomor-dok">Nomor Dokumen</label><input class="input tabular" id="crud-nomor-dok"></div>
        <div class="field-group"><label class="field-label" for="crud-nama">Nama Nasabah / Pihak</label><input class="input" id="crud-nama"></div>
        <div class="field-group"><label class="field-label" for="crud-cif">Nomor CIF</label><input class="input tabular" id="crud-cif" type="text" inputmode="numeric" pattern="[0-9]*" data-field-type="NUMBER" placeholder="Hanya angka"></div>
        <div class="field-group"><label class="field-label" for="crud-rekening">Nomor Rekening</label><input class="input tabular" id="crud-rekening" type="text" inputmode="numeric" pattern="[0-9]*" data-field-type="NUMBER" placeholder="Hanya angka"></div>
        <div class="field-group"><label class="field-label" for="crud-tanggal">Tanggal Dokumen</label><input class="input tabular" id="crud-tanggal" type="text" inputmode="numeric" maxlength="10" data-field-type="DATE" placeholder="DD/MM/YYYY"></div>
      </div>

      <div class="section-divider" id="crud-dynamic-section">
        <div class="section-head mb-sm">
          <span class="field-label" id="crud-dynamic-heading">Kolom Isian Dokumen</span>
          <button type="button" class="btn btn-outline btn-sm" id="btn-crud-add-field">
            <i data-lucide="plus"></i><span>Tambah Kolom</span>
          </button>
        </div>
        <div id="crud-dynamic-fields" class="form-grid-2"></div>
        <div id="crud-extra-fields" class="stack-sm mt-sm"></div>
      </div>

      <div class="field-group mt-md">
        <label class="field-label" for="crud-catatan">Catatan Admin</label>
        <input class="input" id="crud-catatan" placeholder="Opsional...">
      </div>

      <details id="crud-ocr-details" class="details-box hidden">
        <summary>Teks Mentah Hasil OCR</summary>
        <pre id="crud-raw-ocr" class="details-pre"></pre>
      </details>

      <div class="modal-footer">
        <button type="button" class="btn btn-outline btn-sm" id="btn-cancel-arsip-crud" data-close-modal="modal-arsip-crud">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm" id="btn-save-arsip-crud">Simpan Arsip</button>
      </div>
    </form>
  </div>
</div>

<!-- modal lihat detail lengkap semua kolom arsip (khusus baca dari cari arsip) -->
<div class="modal-backdrop hidden" id="modal-arsip-detail" role="dialog" aria-modal="true" aria-labelledby="arsip-detail-title">
  <div class="modal-box modal-box--lg">
    <div class="modal-header">
      <h3 class="modal-title" id="arsip-detail-title">Detail Arsip</h3>
      <button type="button" class="btn btn-outline btn-icon" data-close-modal="modal-arsip-detail" aria-label="Tutup">
        <i data-lucide="x"></i>
      </button>
    </div>
    <div id="arsip-detail-body"></div>
    <div class="modal-footer">
      <button type="button" class="btn btn-outline btn-sm" data-close-modal="modal-arsip-detail">Tutup</button>
    </div>
  </div>
</div>

<!-- modal tambah bagian baru -->
<div class="modal-backdrop hidden" id="modal-new-bagian" role="dialog" aria-modal="true" aria-labelledby="modal-new-bagian-title">
  <div class="modal-box modal-box--sm">
    <div class="modal-header">
      <h3 class="modal-title" id="modal-new-bagian-title">Tambah Bagian Baru</h3>
      <button type="button" class="btn btn-outline btn-icon" id="btn-close-new-bagian" data-close-modal="modal-new-bagian" aria-label="Tutup">
        <i data-lucide="x"></i>
      </button>
    </div>
    <form id="form-new-bagian">
      <div class="field-group">
        <label class="field-label" for="nb-nama">Nama Bagian / Divisi *</label>
        <input class="input" id="nb-nama" name="nama_bagian" placeholder="Contoh: Customer Service, Teller, Pembiayaan" required>
      </div>
      <div class="form-grid-2">
        <div class="field-group">
          <label class="field-label" for="nb-kode">Kode Singkat (Opsional)</label>
          <input class="input" id="nb-kode" name="kode_bagian" placeholder="Otomatis jika kosong">
        </div>
        <div class="field-group">
          <label class="field-label" for="nb-ikon">Ikon Map</label>
          <select class="select" id="nb-ikon" name="ikon_nama">
            <option value="headset">Customer Service (Headset)</option>
            <option value="banknote">Teller / Kas (Uang)</option>
            <option value="file-signature">Pembiayaan / Akad</option>
            <option value="building-2">Operasional / Umum</option>
            <option value="folder">Map Umum</option>
            <option value="shield-check">Kepatuhan / Audit</option>
            <option value="briefcase">Kantor / HR</option>
            <option value="archive">Arsip Gudang</option>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline btn-sm" id="btn-cancel-new-bagian" data-close-modal="modal-new-bagian">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm">Simpan Bagian</button>
      </div>
    </form>
  </div>
</div>

<!-- modal bikin dokumen baru + ceklis kolom -->
<div class="modal-backdrop hidden" id="modal-new-dokumen" role="dialog" aria-modal="true" aria-labelledby="nd-title">
  <div class="modal-box modal-box--xl">
    <div class="modal-header">
      <div>
        <h3 class="modal-title" id="nd-title">Buat Jenis Dokumen Baru</h3>
        <div id="nd-subtitle" class="text-meta">Centang kolom yang dipakai, lalu pilih mana yang tampil di luar (Cari Arsip).</div>
      </div>
      <button type="button" class="btn btn-outline btn-icon" id="btn-close-new-dokumen" data-close-modal="modal-new-dokumen" aria-label="Tutup">
        <i data-lucide="x"></i>
      </button>
    </div>

    <form id="form-new-dokumen">
      <input type="hidden" id="nd-bagian-id" value="">
      <div class="field-group">
        <label class="field-label" for="nd-nama">Nama Dokumen / Formulir *</label>
        <input class="input" id="nd-nama" placeholder="Contoh: Pembukaan Rekening, Slip Setoran Tunai, Akad Murabahah" required>
      </div>

      <div class="row-between row-wrap mb-sm">
        <label class="field-label">Ceklis kolom yang ada di formulir:</label>
        <div class="row row-wrap">
          <button type="button" class="btn btn-secondary btn-sm" data-quick-preset="cs">Template CS</button>
          <button type="button" class="btn btn-secondary btn-sm" data-quick-preset="teller">Template Teller</button>
          <button type="button" class="btn btn-secondary btn-sm" data-quick-preset="pembiayaan">Template Pembiayaan</button>
          <button type="button" class="btn btn-outline btn-sm" data-quick-preset="clear">Kosongkan</button>
        </div>
      </div>

      <div id="nd-checklist-groups"></div>

      <div class="section-divider">
        <div class="section-head mb-sm">
          <span class="field-label">Butuh kolom khusus di luar template bank?</span>
          <button type="button" class="btn btn-outline btn-sm" id="btn-nd-add-custom">
            <i data-lucide="plus"></i><span>Kolom Lainnya</span>
          </button>
        </div>
        <div id="nd-custom-rows" class="stack-sm"></div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-outline btn-sm" id="btn-cancel-new-dokumen" data-close-modal="modal-new-dokumen">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm">
          <i data-lucide="database"></i><span>Simpan Jenis Dokumen</span>
        </button>
      </div>
    </form>
  </div>
</div>

<!-- modal edit judul & ceklis kolom dokumen -->
<div class="modal-backdrop hidden" id="modal-edit-fields" role="dialog" aria-modal="true" aria-labelledby="edit-fields-title">
  <div class="modal-box modal-box--lg">
    <div class="modal-header">
      <h3 class="modal-title" id="edit-fields-title">Ubah Dokumen &amp; Kolom</h3>
      <button type="button" class="btn btn-outline btn-icon" id="btn-close-edit-fields" data-close-modal="modal-edit-fields" aria-label="Tutup">
        <i data-lucide="x"></i>
      </button>
    </div>
    <div class="field-group">
      <label class="field-label" for="edit-fields-nama">Judul / Nama Dokumen *</label>
      <input class="input" id="edit-fields-nama" maxlength="150" placeholder="Contoh: Slip Setoran Tunai" required>
    </div>
    <p class="text-meta mb-md">
      Centang kolom yang dipakai pada dokumen ini, lalu aktifkan <strong>Tampil di luar</strong> pada kolom yang ingin muncul di daftar Cari Arsip. Data lama tetap aman.
    </p>
    <div id="edit-fields-checklist"></div>
    <div class="modal-footer">
      <button class="btn btn-outline btn-sm" id="btn-cancel-edit-fields" data-close-modal="modal-edit-fields" type="button">Batal</button>
      <button class="btn btn-primary btn-sm" id="btn-save-edit-fields" type="button">Simpan Perubahan</button>
    </div>
  </div>
</div>

<!-- modal ganti penyimpanan (mysql / sqlite) & import .sql -->
<div class="modal-backdrop hidden" id="modal-storage" role="dialog" aria-modal="true" aria-labelledby="modal-storage-title">
  <div class="modal-box modal-box--lg">
    <div class="modal-header">
      <div>
        <h3 class="modal-title" id="modal-storage-title">Pengaturan Penyimpanan Database</h3>
        <div class="text-meta">Pilih penyimpanan aktif (MySQL XAMPP atau SQLite Lokal) atau import file .sql dari phpMyAdmin.</div>
      </div>
      <button type="button" class="btn btn-outline btn-icon" data-close-modal="modal-storage" aria-label="Tutup">
        <i data-lucide="x"></i>
      </button>
    </div>

    <div class="storage-choice-grid" id="storage-choice-grid">
      <label class="storage-choice" data-driver-card="mysql">
        <input type="radio" name="storage_driver" value="mysql">
        <div>
          <div class="storage-choice-title">MySQL (XAMPP)</div>
          <div class="text-muted tabular" id="storage-mysql-meta">Memeriksa koneksi...</div>
        </div>
      </label>
      <label class="storage-choice" data-driver-card="sqlite">
        <input type="radio" name="storage_driver" value="sqlite">
        <div>
          <div class="storage-choice-title">SQLite Lokal (Mandiri)</div>
          <div class="text-muted tabular" id="storage-sqlite-meta">Memeriksa file lokal...</div>
        </div>
      </label>
    </div>

    <div class="text-muted mt-sm">
      Lokasi file SQLite: <code class="code-chip" id="storage-sqlite-path">Arsip.Scn\database\arsip_local.sqlite</code>
    </div>

    <label class="storage-check mt-md">
      <input type="checkbox" id="storage-sync-check" checked>
      <span>Salin seluruh data dari penyimpanan aktif sekarang ke penyimpanan tujuan sebelum pindah</span>
    </label>

    <div class="row-end mt-md">
      <button type="button" class="btn btn-primary btn-sm" id="btn-storage-switch">
        <i data-lucide="database"></i><span>Simpan &amp; Aktifkan Penyimpanan</span>
      </button>
    </div>

    <div class="section-divider">
      <h4 class="section-title mb-sm">Import File .sql dari XAMPP ke SQLite Lokal</h4>
      <p class="text-meta mb-md">
        Pilih file <code>.sql</code> hasil ekspor phpMyAdmin/XAMPP. Seluruh 13 tabel inti dan tabel dokumen dinamis langsung dikonversi ke SQLite Lokal.
      </p>
      <div class="field-group">
        <label class="field-label" for="storage-sql-file">File Export MySQL (.sql)</label>
        <input class="input" id="storage-sql-file" type="file" accept=".sql,.txt">
      </div>
      <label class="storage-check mb-md">
        <input type="checkbox" id="storage-import-switch" checked>
        <span>Langsung aktifkan mode SQLite Lokal setelah import selesai</span>
      </label>
      <button type="button" class="btn btn-secondary btn-sm" id="btn-storage-import">
        <i data-lucide="upload"></i><span>Import .sql ke SQLite Lokal</span>
      </button>
    </div>

    <div class="modal-footer modal-footer--split">
      <div class="row row-wrap">
        <button type="button" class="btn btn-outline btn-sm" id="btn-storage-backup">
          <i data-lucide="archive"></i><span>Backup Sekarang</span>
        </button>
        <button type="button" class="btn btn-outline btn-sm" id="btn-storage-export-sql">
          <i data-lucide="download"></i><span>Export .sql (XAMPP)</span>
        </button>
      </div>
      <button type="button" class="btn btn-outline btn-sm" data-close-modal="modal-storage">Tutup</button>
    </div>
  </div>
</div>
