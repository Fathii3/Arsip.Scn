@extends('layouts.admin')
@section('title', 'Dashboard Admin - ArsipScan')

@section('content')
<div class="admin-shell">
  <aside class="sidebar">
    <div class="brand-row">
      <img src="/assets/img/logo-arsip.svg" alt="Logo ArsipScan">
      <div>
        <div class="brand-title">ArsipScan</div>
        <div class="brand-sub">Panel Operasional Lokal</div>
      </div>
    </div>

    <nav class="nav-list" id="admin-nav" aria-label="Menu utama admin">
      <button type="button" class="nav-item active" data-view="ringkasan">
        <span class="nav-item-left"><i data-lucide="layout-dashboard"></i>Ringkasan</span>
      </button>
      <button type="button" class="nav-item" data-view="verifikasi">
        <span class="nav-item-left"><i data-lucide="clipboard-check"></i>Verifikasi</span>
        <span class="nav-count tabular hidden" id="badge-pending">0</span>
      </button>
      <button type="button" class="nav-item" data-view="cari">
        <span class="nav-item-left"><i data-lucide="search"></i>Cari Arsip</span>
      </button>
      <button type="button" class="nav-item" data-view="tabel">
        <span class="nav-item-left"><i data-lucide="folder-open"></i>Arsip Bagian</span>
      </button>
      <button type="button" class="nav-item" data-view="perangkat">
        <span class="nav-item-left"><i data-lucide="smartphone"></i>Perangkat HP</span>
        <span class="nav-count tabular hidden" id="badge-waiting">0</span>
      </button>
      <button type="button" class="nav-item" data-view="master">
        <span class="nav-item-left"><i data-lucide="map-pin"></i>Lokasi &amp; Template</span>
      </button>
    </nav>

    <div class="sidebar-footer">
      <div class="ocr-status-row">
        <span>Mesin OCR RAM</span>
        <span id="ocr-health-pill" class="badge badge-neutral">Cek...</span>
      </div>
      <button type="button" class="ocr-status-row storage-trigger" id="btn-open-storage" title="Klik untuk ganti MySQL / SQLite Lokal atau import file .sql XAMPP">
        <span>Penyimpanan</span>
        <span id="db-driver-pill" class="badge badge-tosca">-</span>
      </button>
      <div class="admin-profile">
        <div class="grow">
          <div id="admin-name" class="admin-profile-name">Admin</div>
          <div id="admin-role" class="text-muted">-</div>
        </div>
        <button type="button" class="btn btn-outline btn-icon" id="btn-logout" title="Keluar" aria-label="Keluar">
          <i data-lucide="log-out"></i>
        </button>
      </div>
    </div>
  </aside>

  <div class="main-area">
    <header class="topbar">
      <div>
        <h2 id="topbar-title">Ringkasan Operasional</h2>
        <div class="topbar-sub" id="topbar-sub">Pantau antrean verifikasi, perangkat HP, dan arsip bagian</div>
      </div>
      <div class="row-md">
        <span id="topbar-wib-clock" class="wib-clock tabular" title="Waktu Indonesia Barat (Asia/Jakarta)"></span>
        <button type="button" class="btn btn-outline btn-sm" id="btn-refresh">
          <i data-lucide="refresh-cw"></i>
          <span>Segarkan</span>
        </button>
        <button type="button" class="btn btn-primary btn-sm" id="btn-open-qr">
          <i data-lucide="qr-code"></i>
          <span>Tambah HP (QR)</span>
        </button>
      </div>
    </header>

    <main class="content-wrap">
      <!-- 1. ringkasan -->
      <section id="view-ringkasan" class="admin-view">
        <div class="ops-overview">
          <div class="ops-banner">
            <div>
              <h3 id="hero-headline">Antrean Verifikasi Hari Ini</h3>
              <p id="hero-desc">Verifikasi hasil baca OCR, kelola arsip per bagian, dan pantau koneksi scanner HP.</p>
            </div>
            <div class="row-md row-wrap">
              <button type="button" class="btn btn-hero-white btn-sm" data-goto="verifikasi">
                <i data-lucide="clipboard-check"></i><span>Mulai Verifikasi</span>
              </button>
              <button type="button" class="btn btn-hero-ghost btn-sm" data-goto="tabel">
                <i data-lucide="folder-open"></i><span>Buka Arsip Bagian</span>
              </button>
            </div>
          </div>

          <div class="metric-strip">
            <button type="button" class="metric-cell" data-goto="tabel">
              <span class="metric-label">Total Data Arsip</span>
              <span class="metric-value tabular" id="stat-total">-</span>
            </button>
            <button type="button" class="metric-cell" id="metric-pending-cell" data-goto="verifikasi">
              <span class="metric-label">Menunggu Verifikasi</span>
              <span class="metric-value tabular" id="stat-pending">-</span>
            </button>
            <button type="button" class="metric-cell" data-goto="cari">
              <span class="metric-label">Arsip Disetujui</span>
              <span class="metric-value tabular" id="stat-approved">-</span>
            </button>
            <button type="button" class="metric-cell" data-goto="perangkat">
              <span class="metric-label">HP Terhubung</span>
              <span class="metric-value tabular" id="stat-connected">-</span>
            </button>
            <button type="button" class="metric-cell" data-goto="tabel">
              <span class="metric-label">Jenis Dokumen</span>
              <span class="metric-value tabular" id="stat-kategori">-</span>
            </button>
          </div>
        </div>

        <div id="ringkasan-waiting-box" class="alert-banner hidden">
          <div>
            <div class="alert-banner-title">Ada Perangkat HP Menunggu Persetujuan</div>
            <div class="text-meta" id="ringkasan-waiting-text"></div>
          </div>
          <button type="button" class="btn btn-primary btn-sm" data-goto="perangkat">Tinjau Perangkat</button>
        </div>

        <div class="panel mb-lg">
          <div class="panel-head">
            <div>
              <h3 class="section-title">Rekap Data per Bagian</h3>
              <div class="text-meta tabular" id="ringkasan-rekap-meta">Memuat ringkasan arsip...</div>
            </div>
            <button type="button" class="link-shortcut" data-goto="tabel">Lihat selengkapnya ›</button>
          </div>
          <div id="ringkasan-bagian-recap">
            <div class="panel-skeleton" aria-hidden="true">
              <div class="shimmer shimmer--wide"></div>
              <div class="shimmer shimmer--mid"></div>
            </div>
          </div>
        </div>

        <div class="panel">
          <div class="panel-head">
            <h3 class="section-title">Perangkat HP Terdaftar</h3>
            <button type="button" class="btn btn-outline btn-sm" data-goto="perangkat">Kelola Semua</button>
          </div>
          <div id="ringkasan-devices-list">
            <div class="panel-skeleton" aria-hidden="true">
              <div class="shimmer shimmer--wide"></div>
              <div class="shimmer shimmer--mid"></div>
            </div>
          </div>
        </div>
      </section>

      <!-- 2. verifikasi antrean pending -->
      <section id="view-verifikasi" class="admin-view hidden">
        <div class="toolbar-row">
          <select class="select filter-select" id="verif-filter-bagian" aria-label="Filter bagian">
            <option value="">Semua Bagian</option>
          </select>
          <select class="select filter-select" id="verif-filter-kategori" aria-label="Filter kategori">
            <option value="">Semua Kategori</option>
          </select>
          <button type="button" class="btn btn-outline btn-sm" id="btn-reload-pending">Muat Ulang</button>
        </div>

        <div class="split-view">
          <div class="queue-list" id="pending-queue"></div>
          <div class="card" id="pending-detail">
            <div class="empty-state">
              <span class="icon-pill"><i data-lucide="file-search"></i></span>
              <p>Pilih salah satu berkas di antrean kiri untuk meninjau, mengedit, atau menyetujui arsip.</p>
            </div>
          </div>
        </div>
      </section>

      <!-- 3. cari arsip yang sudah disetujui -->
      <section id="view-cari" class="admin-view hidden">
        <div class="card card-compact mb-lg">
          <form id="search-form" class="toolbar-row toolbar-row--flush">
            <input class="input filter-search" id="search-q" type="search" placeholder="Cari nomor CIF, rekening, akad, nama nasabah, atau teks OCR...">
            <select class="select filter-select--sm" id="search-bagian" aria-label="Filter bagian"><option value="">Semua Bagian</option></select>
            <select class="select filter-select" id="search-kategori" aria-label="Filter kategori"><option value="">Semua Kategori</option></select>
            <select class="select filter-select--sm" id="search-lemari" aria-label="Filter lemari"><option value="">Semua Lemari</option></select>
            <button type="submit" class="btn btn-primary btn-sm">
              <i data-lucide="search"></i><span>Cari</span>
            </button>
            <button type="button" class="btn btn-secondary btn-sm" id="btn-new-arsip">
              <i data-lucide="plus"></i><span>Tambah Arsip</span>
            </button>
          </form>
        </div>
        <div id="search-results"></div>
      </section>

      <!-- 4. arsip per bagian (bagian -> dokumen -> tabel) -->
      <section id="view-tabel" class="admin-view hidden">
        <div id="explorer-container"></div>
      </section>

      <!-- 5. daftar perangkat hp & qr -->
      <section id="view-perangkat" class="admin-view hidden">
        <div class="panel">
          <div class="panel-head">
            <div>
              <h3 class="section-title">Kontrol Perangkat HP Scanner</h3>
              <div class="text-meta">Setujui permintaan baru, putus koneksi sementara, atau blokir perangkat.</div>
            </div>
            <button type="button" class="btn btn-primary btn-sm" id="btn-open-qr-2">
              <i data-lucide="qr-code"></i><span>Buat QR Pairing Baru</span>
            </button>
          </div>
          <div id="devices-table-wrap"></div>
        </div>
      </section>

      <!-- 6. master lokasi fisik & template kolom -->
      <section id="view-master" class="admin-view hidden">
        <div class="tab-bar" id="master-tabs" role="tablist">
          <button type="button" class="tab-pill active" data-mtab="lokasi" role="tab">Lokasi Fisik (Lemari / Rak / Boks)</button>
          <button type="button" class="tab-pill" data-mtab="presets" role="tab">Template Kolom Formulir Bank</button>
        </div>

        <div id="mtab-lokasi" class="master-pane"></div>
        <div id="mtab-presets" class="master-pane hidden"></div>
      </section>
    </main>
  </div>
</div>

@include('admin.partials.modals')
@endsection

@push('scripts')
<script type="module" src="/assets/js/admin.js"></script>
@endpush
