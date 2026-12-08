@extends('layouts.scanner')
@section('title', 'Hubungkan Perangkat - ArsipScan')

@section('content')
<div class="mobile-frame mobile-frame--compact">
  <header class="curved-header">
    <div class="header-top header-top--single">
      <div class="header-brand">
        <img src="/assets/img/logo-arsip.svg" alt="ArsipScan">
        <div class="header-brand-text">
          <div class="header-brand-title">ArsipScan Mobile</div>
          <div class="header-device-name">Hubungkan Perangkat ke Laptop Admin</div>
        </div>
      </div>
    </div>
  </header>

  <main class="mobile-section">
    <!-- form daftar perangkat hp -->
    <section class="card" id="state-form">
      <h2 class="section-title mb-sm">Identitas Perangkat HP</h2>
      <p class="text-meta mb-md">
        Isi nama perangkat atau petugas agar Admin dapat mengenali dan menyetujui akses kamera scanner Anda.
      </p>
      <form id="pairing-form">
        <div class="field-group">
          <label class="field-label" for="qr-code-input">Kode Pairing QR</label>
          <div class="row">
            <input class="input tabular grow" id="qr-code-input" name="code" value="{{ $qrCode }}" placeholder="Otomatis terisi dari scan QR" required>
            <button type="button" class="btn btn-secondary btn-sm nowrap" id="btn-pairing-scan-qr">
              <i data-lucide="qr-code"></i><span>Scan QR</span>
            </button>
          </div>
        </div>
        <div class="field-group">
          <label class="field-label" for="device-name-input">Nama Perangkat / Petugas *</label>
          <input class="input" id="device-name-input" name="nama_perangkat" placeholder="Contoh: HP CS 1 - Rina" required>
        </div>
        <div class="field-group">
          <label class="field-label">Sistem Operasi Terdeteksi</label>
          <div><span id="os-badge" class="badge badge-tosca">Mendeteksi...</span></div>
        </div>
        <button type="submit" id="btn-submit-pairing" class="btn btn-primary btn-lg w-full">
          <i data-lucide="link-2"></i><span>Minta Izin Terhubung</span>
        </button>
      </form>
    </section>

    <!-- tampilan nunggu persetujuan admin -->
    <section class="card state-card hidden" id="state-waiting">
      <div class="pulse-wrap">
        <div class="pulse-gold"></div>
      </div>
      <h2>Menunggu Persetujuan Admin</h2>
      <p>
        Buka Dashboard Admin di laptop lalu klik <strong>Setujui</strong> pada perangkat <strong id="waiting-dev-name"></strong>. Halaman akan terbuka otomatis.
      </p>
      <div class="waiting-actions">
        <span class="badge badge-waiting">Menunggu Persetujuan</span>
        <button type="button" class="btn btn-outline btn-sm" id="btn-refresh-pairing">
          <i data-lucide="refresh-cw"></i><span>Cek Status Sekarang</span>
        </button>
      </div>
    </section>

    <!-- tampilan kalau ditolak/diblokir -->
    <section class="card state-card hidden" id="state-denied">
      <div class="mb-md">
        <span class="icon-pill icon-pill--danger icon-pill--lg">
          <i data-lucide="shield-alert"></i>
        </span>
      </div>
      <h2>Akses Perangkat Dinonaktifkan</h2>
      <p id="denied-reason">
        Permintaan pairing ditolak atau perangkat diblokir oleh Admin.
      </p>
      <button type="button" class="btn btn-outline" id="btn-retry-pairing">Pindai / Masukkan QR Baru</button>
    </section>
  </main>
</div>

<!-- layar kamera scan qr pairing (iPhone Safari & Android Chrome) -->
<div class="camera-overlay hidden" id="pairing-qr-overlay">
  <div class="camera-topbar">
    <button type="button" class="btn btn-outline btn-sm" id="btn-close-pairing-qr">Kembali</button>
    <span class="camera-title">Scan QR Pairing di Laptop Admin</span>
    <button type="button" class="btn btn-outline btn-sm hidden" id="btn-pairing-qr-torch">Flash</button>
  </div>
  <div class="camera-stage">
    <video id="pairing-qr-video" autoplay playsinline muted></video>
    <div class="camera-guide camera-guide--qr"></div>
  </div>
  <div class="camera-controls">
    <span class="camera-hint">Arahkan kotak ke QR di Dashboard Admin, otomatis terbaca</span>
  </div>
</div>
@endsection

@push('scripts')
<script type="module">
  import { apiRequest, DEVICE_TOKEN_KEY, DEVICE_INFO_KEY } from '/assets/js/api.js';
  import { toast, refreshIcons } from '/assets/js/ui.js';
  import { startQrScanLoop, toggleTorch } from '/assets/js/camera.js';

  const DEV_ID_KEY = 'arsip_browser_device_uid';

  function detectOs() {
    const ua = navigator.userAgent || '';
    if (/android/i.test(ua)) return 'ANDROID';
    if (/iPhone|iPad|iPod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)) return 'IOS';
    return 'OTHER';
  }

  function getDeviceIdentifier() {
    let uid = localStorage.getItem(DEV_ID_KEY);
    if (!uid) {
      uid = (crypto.randomUUID ? crypto.randomUUID() : `dev-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`);
      localStorage.setItem(DEV_ID_KEY, uid);
    }
    return uid;
  }

  const os = detectOs();
  document.getElementById('os-badge').textContent = os;
  refreshIcons();

  // kalau udah punya token & gak lagi scan qr baru, langsung buka scanner
  const initialCode = document.getElementById('qr-code-input').value.trim();
  if (!initialCode && localStorage.getItem(DEVICE_TOKEN_KEY)) {
    window.location.replace('/scanner');
  }

  let pollTimer = null;
  let activePairingCode = '';
  let statusController = null;
  const showState = (id) => {
    ['state-form', 'state-waiting', 'state-denied'].forEach((s) => {
      document.getElementById(s).classList.toggle('hidden', s !== id);
    });
    refreshIcons();
  };

  async function checkPairingStatus(code, { manual = false } = {}) {
    if (!code) return;
    if (statusController) {
      if (!manual) return;
      statusController.abort();
    }
    const ctrl = new AbortController();
    statusController = ctrl;
    const btn = document.getElementById('btn-refresh-pairing');
    if (manual) btn?.classList.add('is-spinning');

    try {
      const res = await apiRequest(`/api/pairing/status/${encodeURIComponent(code)}`, {
        mode: 'public',
        timeoutMs: 8000,
        signal: ctrl.signal,
      });
      if (res.status === 'CONNECTED' && res.auth_token) {
        clearInterval(pollTimer);
        localStorage.setItem(DEVICE_TOKEN_KEY, res.auth_token);
        localStorage.setItem(DEVICE_INFO_KEY, JSON.stringify(res.device || {}));
        toast('Perangkat disetujui. Membuka scanner...');
        window.location.replace('/scanner');
      } else if (['REJECTED', 'BLOCKED', 'DISCONNECTED', 'DELETED'].includes(res.status)) {
        clearInterval(pollTimer);
        document.getElementById('denied-reason').textContent = 'Akses perangkat tidak aktif atau ditolak Admin. Hubungi Admin untuk pairing ulang.';
        showState('state-denied');
      } else if (manual) {
        toast('Masih menunggu persetujuan Admin di laptop.', 'warn');
      }
    } catch (err) {
      if (err.code === 'ABORTED') return;
      if (manual) toast(err.message || 'Gagal menghubungi server laptop.', 'error');
    } finally {
      if (statusController === ctrl) {
        statusController = null;
        btn?.classList.remove('is-spinning');
      }
    }
  }

  async function startPolling(code) {
    clearInterval(pollTimer);
    activePairingCode = code;
    await checkPairingStatus(code);
    pollTimer = setInterval(() => checkPairingStatus(code), 2500);
  }

  document.getElementById('btn-refresh-pairing').addEventListener('click', () => {
    checkPairingStatus(activePairingCode, { manual: true });
  });

  // begitu balik dari lock screen / ganti aplikasi di iPhone atau Android, langsung cek lagi
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && activePairingCode && !document.getElementById('state-waiting').classList.contains('hidden')) {
      checkPairingStatus(activePairingCode);
    }
  });

  document.getElementById('pairing-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const form = e.target;
    const code = form.code.value.trim();
    const nama = form.nama_perangkat.value.trim();
    const btn = document.getElementById('btn-submit-pairing');
    btn.disabled = true;

    try {
      await apiRequest('/api/pairing/request', {
        method: 'POST',
        mode: 'public',
        timeoutMs: 12000,
        body: {
          code,
          nama_perangkat: nama,
          tipe_os: os,
          device_identifier: getDeviceIdentifier(),
        },
      });
      document.getElementById('waiting-dev-name').textContent = nama;
      showState('state-waiting');
      startPolling(code);
    } catch (err) {
      toast(err.message, 'error');
      btn.disabled = false;
    }
  });

  let stopPairingQrScan = null;
  function closePairingQr() {
    if (stopPairingQrScan) {
      stopPairingQrScan();
      stopPairingQrScan = null;
    }
    document.getElementById('pairing-qr-overlay').classList.add('hidden');
    document.getElementById('btn-pairing-qr-torch').textContent = 'Flash';
  }

  document.getElementById('btn-pairing-scan-qr').addEventListener('click', async () => {
    closePairingQr();
    document.getElementById('pairing-qr-overlay').classList.remove('hidden');
    try {
      const { hasTorch, stop } = await startQrScanLoop(document.getElementById('pairing-qr-video'), {
        onFound: (targetUrl) => {
          stopPairingQrScan = null;
          document.getElementById('pairing-qr-overlay').classList.add('hidden');
          const parsed = new URL(targetUrl, window.location.origin);
          if (parsed.origin === window.location.origin) {
            document.getElementById('qr-code-input').value = parsed.searchParams.get('code') || '';
            toast('Kode QR berhasil dipindai.');
            document.getElementById('device-name-input').focus();
          } else {
            toast('QR terbaca. Membuka alamat tunnel baru...');
            window.location.href = targetUrl;
          }
        },
        onInvalidQr: () => toast('QR ini bukan kode pairing ArsipScan.', 'warn'),
      });
      stopPairingQrScan = stop;
      document.getElementById('btn-pairing-qr-torch').classList.toggle('hidden', !hasTorch);
    } catch (err) {
      closePairingQr();
      toast(err.message || 'Kamera tidak dapat dibuka. Scan QR lewat aplikasi Kamera bawaan HP.', 'error');
    }
  });

  document.getElementById('btn-close-pairing-qr').addEventListener('click', closePairingQr);
  document.getElementById('btn-pairing-qr-torch').addEventListener('click', async () => {
    const on = await toggleTorch();
    document.getElementById('btn-pairing-qr-torch').textContent = on ? 'Flash ON' : 'Flash';
  });
  window.addEventListener('pagehide', closePairingQr);

  document.getElementById('btn-retry-pairing').addEventListener('click', () => {
    closePairingQr();
    clearInterval(pollTimer);
    activePairingCode = '';
    statusController?.abort();
    localStorage.removeItem(DEVICE_TOKEN_KEY);
    document.getElementById('btn-submit-pairing').disabled = false;
    showState('state-form');
  });
</script>
@endpush
