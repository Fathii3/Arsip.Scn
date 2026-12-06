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
          <input class="input tabular" id="qr-code-input" name="code" value="{{ $qrCode }}" placeholder="Otomatis terisi dari scan QR" required>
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
@endsection

@push('scripts')
<script type="module">
  import { apiRequest, DEVICE_TOKEN_KEY, DEVICE_INFO_KEY } from '/assets/js/api.js';
  import { toast, refreshIcons } from '/assets/js/ui.js';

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

  document.getElementById('btn-retry-pairing').addEventListener('click', () => {
    clearInterval(pollTimer);
    activePairingCode = '';
    statusController?.abort();
    localStorage.removeItem(DEVICE_TOKEN_KEY);
    document.getElementById('btn-submit-pairing').disabled = false;
    showState('state-form');
  });
</script>
@endpush
