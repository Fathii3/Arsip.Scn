@extends('layouts.scanner')
@section('title', 'Web Scanner - ArsipScan')

@section('content')
<div class="mobile-frame">
  <!-- header tosca scanner hp -->
  <header class="curved-header">
    <div class="header-top">
      <div class="header-brand">
        <img src="/assets/img/logo-arsip.svg" alt="ArsipScan">
        <div class="header-brand-text">
          <div class="header-brand-title">ArsipScan</div>
          <div class="header-device-name" id="scanner-device-label">Memuat perangkat...</div>
        </div>
      </div>
      <div class="header-actions">
        <span class="badge badge-connected" id="scanner-conn-badge">
          <span class="status-dot"></span>Terhubung
        </span>
        <button type="button" class="btn-header-refresh" id="btn-refresh-scanner" aria-label="Segarkan data scanner" title="Segarkan data">
          <i data-lucide="refresh-cw"></i>
        </button>
      </div>
    </div>

    <div class="location-bar">
      <div class="location-bar-info">
        <div class="location-bar-label">Lokasi Aktif (Tetap saat scan lagi)</div>
        <div class="location-bar-val tabular" id="active-location-text">Belum dipilih</div>
      </div>
      <button type="button" class="btn-loc-change" id="btn-open-location">Ubah</button>
    </div>
  </header>

  <!-- layar pilih lokasi, bagian, & jenis berkas -->
  <main id="screen-setup">
    <section class="mobile-section">
      <h2 class="section-heading">Pilih Bagian</h2>
      <div class="bagian-grid" id="bagian-grid"></div>
    </section>

    <section class="mobile-section">
      <h2 class="section-heading" id="heading-kategori">Pilih Jenis Berkas</h2>
      <div class="berkas-list" id="berkas-list"></div>
    </section>

    <div class="sticky-bar">
      <button type="button" class="btn btn-outline btn-manual" id="btn-manual-input">
        <i data-lucide="edit-3"></i><span>Manual</span>
      </button>
      <button type="button" class="btn btn-primary btn-camera" id="btn-open-camera">
        <i data-lucide="camera"></i><span>Foto &amp; Baca</span>
      </button>
    </div>
  </main>

  <!-- layar cek & koreksi teks hasil ocr -->
  <main id="screen-review" class="hidden">
    <section class="mobile-section">
      <div class="review-nav-bar">
        <button type="button" class="btn btn-outline btn-sm" id="btn-back-setup">
          <i data-lucide="arrow-left"></i><span>Ganti Berkas</span>
        </button>
        <span class="location-pill tabular" id="review-chip-loc">-</span>
      </div>

      <div class="card card-compact mb-md">
        <span class="badge badge-tosca" id="review-chip-cat">-</span>
      </div>

      <div id="ocr-loading-box" class="card card-compact hidden mb-md">
        <div class="ocr-loading-title">Mengekstrak teks di RAM laptop...</div>
        <div class="stack-sm">
          <div class="shimmer shimmer-w85"></div>
          <div class="shimmer shimmer-w65"></div>
          <div class="shimmer shimmer-w75"></div>
        </div>
      </div>

      <form id="review-form" class="card">
        <div class="field-group">
          <label class="field-label" for="rev-judul">Judul / Ringkasan Dokumen *</label>
          <div class="input-clear-wrap">
            <input class="input" id="rev-judul" required placeholder="Judul dokumen...">
            <button type="button" class="btn-clear-field" data-clear="rev-judul" aria-label="Hapus judul">×</button>
          </div>
        </div>

        <div id="review-dynamic-fields"></div>

        <details class="details-box" id="rev-raw-ocr-box">
          <summary>Teks Mentah Hasil OCR</summary>
          <textarea class="textarea raw-ocr-textarea" id="rev-raw-ocr" rows="5" readonly></textarea>
        </details>
      </form>
    </section>

    <div class="sticky-bar">
      <button type="button" class="btn btn-outline" id="btn-retake-photo">
        <i data-lucide="camera"></i><span>Foto Ulang</span>
      </button>
      <button type="button" class="btn btn-primary" id="btn-submit-arsip">
        <i data-lucide="send"></i><span>Kirim ke Admin</span>
      </button>
    </div>
  </main>

  <!-- layar notif kalau hp terputus/diblokir -->
  <section id="screen-blocked" class="mobile-section hidden">
    <div class="card state-card">
      <div class="mb-md">
        <span class="icon-pill icon-pill--danger icon-pill--lg">
          <i data-lucide="shield-off"></i>
        </span>
      </div>
      <h2>Akses Perangkat Dinonaktifkan</h2>
      <p id="blocked-msg">Perangkat belum terhubung atau dinonaktifkan Admin.</p>
      <div class="blocked-actions">
        <button type="button" class="btn btn-outline" id="btn-recheck-blocked">
          <i data-lucide="refresh-cw"></i><span>Muat Ulang</span>
        </button>
        <button type="button" class="btn btn-primary" id="btn-scan-qr-reconnect">
          <i data-lucide="qr-code"></i><span>Scan QR Ulang</span>
        </button>
      </div>
    </div>
  </section>
</div>

<!-- layar kamera fullscreen (otomatis mati abis jepret) -->
<div class="camera-overlay hidden" id="camera-overlay">
  <div class="camera-topbar">
    <button type="button" class="btn btn-outline btn-sm" id="btn-close-camera">Kembali</button>
    <span id="camera-chip-title" class="camera-title">Arahkan dokumen ke bingkai</span>
    <button type="button" class="btn btn-outline btn-sm hidden" id="btn-toggle-torch">Flash</button>
  </div>
  <div class="camera-stage">
    <video id="camera-video" autoplay playsinline muted></video>
    <div class="camera-guide" id="camera-guide"></div>
  </div>
  <div class="camera-controls">
    <button type="button" class="shutter-btn" id="btn-shutter" aria-label="Ambil Foto"></button>
    <span class="camera-hint" id="camera-hint">Hanya area di dalam kotak pembatas yang diambil (kamera langsung mati)</span>
  </div>
</div>

<!-- popup ganti lokasi fisik -->
<div class="sheet-backdrop hidden" id="sheet-location" role="dialog" aria-modal="true" aria-label="Pilih Lokasi Fisik Arsip">
  <div class="sheet-panel">
    <div class="sheet-handle"></div>
    <h3 class="sheet-title">Pilih Lokasi Fisik Arsip</h3>
    <div class="field-group">
      <label class="field-label" for="loc-lemari">Lemari</label>
      <div class="select-wrap">
        <select class="select" id="loc-lemari"></select>
        <span class="select-chevron" aria-hidden="true"><i data-lucide="chevron-down"></i></span>
      </div>
    </div>
    <div class="field-group">
      <label class="field-label" for="loc-rak">Rak</label>
      <div class="select-wrap">
        <select class="select" id="loc-rak"></select>
        <span class="select-chevron" aria-hidden="true"><i data-lucide="chevron-down"></i></span>
      </div>
    </div>
    <div class="field-group">
      <label class="field-label" for="loc-boks">Boks</label>
      <div class="select-wrap">
        <select class="select" id="loc-boks"></select>
        <span class="select-chevron" aria-hidden="true"><i data-lucide="chevron-down"></i></span>
      </div>
    </div>
    <div class="row-md mt-md">
      <button type="button" class="btn btn-outline grow" id="btn-close-location">Batal</button>
      <button type="button" class="btn btn-primary grow" id="btn-save-location">Simpan Lokasi</button>
    </div>
  </div>
</div>

<!-- popup sukses abis kirim arsip -->
<div class="sheet-backdrop hidden" id="sheet-success" role="dialog" aria-modal="true" aria-label="Arsip terkirim">
  <div class="sheet-panel state-card">
    <div class="sheet-handle"></div>
    <div class="mb-sm">
      <span class="icon-pill icon-pill--lg">
        <i data-lucide="check-circle-2"></i>
      </span>
    </div>
    <h3>Arsip Masuk Antrean Verifikasi</h3>
    <p>
      Data teks tersimpan tanpa foto. Lokasi fisik tetap dipertahankan untuk scan berikutnya.
    </p>
    <div class="stack-sm">
      <button type="button" class="btn btn-primary btn-lg w-full" id="btn-scan-again">
        <i data-lucide="scan-line"></i><span>Scan Berkas Lagi (Lokasi Tetap)</span>
      </button>
      <button type="button" class="btn btn-outline w-full" id="btn-change-loc-after">
        Ganti Lokasi Fisik
      </button>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script type="module" src="/assets/js/scanner.js"></script>
@endpush
