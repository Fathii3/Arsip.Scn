import { apiRequest } from './api.js';
import { escapeHtml, toast, refreshIcons, formatTime, formatNowWib, statusBadge, bindModalDismiss } from './ui.js';
import { createMasterModule } from './admin-master.js';
import { createArsipModule } from './admin-arsip.js';
import { createStorageModule } from './admin-storage.js';

const PUBLIC_URL_KEY = 'arsip_public_tunnel_url';

const state = {
  admin: null,
  summary: {},
  devices: [],
  pending: [],
  selectedPendingId: null,
  lokasi: { lemari: [], rak: [], boks: [] },
  presets: [],
  bagian: [],
  jenisBerkas: [],
  qr: { code: '', pairingPath: '', expiresAt: null, timer: null },
};

const VIEW_META = {
  ringkasan: ['Ringkasan Operasional', 'Pantau antrean verifikasi, perangkat HP, dan status mesin OCR lokal'],
  verifikasi: ['Verifikasi Antrean PENDING', 'Tinjau hasil teks OCR, edit jika perlu, lalu setujui ke arsip resmi'],
  cari: ['Pencarian Arsip APPROVED', 'Cari nomor CIF, rekening, dokumen, atau kata kunci teks OCR'],
  tabel: ['Arsip per Bagian', 'Pilih Bagian → klik Dokumen → kelola isi tabel & buat dokumen baru lewat ceklis template bank'],
  perangkat: ['Perangkat HP & QR Pairing', 'Setujui HP baru, putus koneksi sementara, atau blokir perangkat'],
  master: ['Lokasi Fisik & Template Kolom', 'Kelola Lemari/Rak/Boks dan daftar template kolom formulir bank'],
};

const arsipModule = createArsipModule(state, {
  onSummaryChanged: () => loadSummary(),
  onArsipChanged: async () => {
    await Promise.all([loadSummary(), loadMasterData(), arsipModule.runSearch()]);
    syncFilterDropdowns();
    masterModule.renderExplorer();
  },
});

const masterModule = createMasterModule(state, {
  onMasterChanged: async () => {
    await loadMasterData();
    syncFilterDropdowns();
    masterModule.renderAll();
    await loadSummary();
  },
  onOpenCreateArsip: (catId) => arsipModule.openCreateModal(catId),
  onBindArsipRowActions: (container) => arsipModule.bindRowActions(container),
});

const storageModule = createStorageModule({
  onStorageChanged: async () => {
    await reloadDashboard();
  },
});

function switchView(view, { skipExplorer = false } = {}) {
  document.querySelectorAll('.admin-view').forEach((s) => s.classList.add('hidden'));
  document.getElementById(`view-${view}`)?.classList.remove('hidden');
  document.querySelectorAll('#admin-nav .nav-item').forEach((b) => b.classList.toggle('active', b.dataset.view === view));

  const [title, sub] = VIEW_META[view] || ['Dashboard', ''];
  const titleEl = document.getElementById('topbar-title');
  const subEl = document.getElementById('topbar-sub');
  titleEl.textContent = title;
  subEl.textContent = sub;
  titleEl.classList.remove('title-reveal');
  subEl.classList.remove('sub-reveal');
  void titleEl.offsetWidth;
  titleEl.classList.add('title-reveal');
  subEl.classList.add('sub-reveal');

  if (view === 'verifikasi') arsipModule.loadPending();
  if (view === 'perangkat') loadDevices();
  if (view === 'cari') arsipModule.runSearch();
  if (view === 'tabel' && !skipExplorer) masterModule.renderExplorer();
  if (view === 'master') masterModule.renderAll();
  refreshIcons();
}

async function loadSummary() {
  try {
    const res = await apiRequest('/api/admin/me');
    state.admin = res.admin;
    state.summary = res.summary;
    document.getElementById('admin-name').textContent = res.admin.nama_lengkap;
    document.getElementById('admin-role').textContent = res.admin.role;
    document.getElementById('stat-total').textContent = res.summary.total_arsip ?? (res.summary.pending_arsip + res.summary.approved_arsip);
    document.getElementById('stat-pending').textContent = res.summary.pending_arsip;
    document.getElementById('stat-approved').textContent = res.summary.approved_arsip;
    document.getElementById('stat-connected').textContent = res.summary.connected_devices;
    document.getElementById('stat-kategori').textContent = res.summary.total_kategori;

    const dbPill = document.getElementById('db-driver-pill');
    if (dbPill) {
      dbPill.textContent = res.summary.db_driver === 'sqlite' ? 'Lokal (SQLite)' : 'MySQL';
    }

    const pendingCount = Number(res.summary.pending_arsip || 0);
    document.getElementById('metric-pending-cell')?.classList.toggle('metric-cell--warn', pendingCount > 0);
    document.getElementById('hero-headline').textContent = pendingCount > 0
      ? `${pendingCount} berkas menunggu verifikasi`
      : 'Semua antrean verifikasi sudah selesai';

    const ocrPill = document.getElementById('ocr-health-pill');
    ocrPill.className = `badge ${res.summary.ocr_ready ? 'badge-approved' : 'badge-danger'}`;
    ocrPill.textContent = res.summary.ocr_ready ? 'Aktif (RAM)' : 'Mati (8001)';

    const bp = document.getElementById('badge-pending');
    bp.textContent = res.summary.pending_arsip;
    bp.classList.toggle('hidden', res.summary.pending_arsip === 0);

    const bw = document.getElementById('badge-waiting');
    bw.textContent = res.summary.waiting_devices;
    bw.classList.toggle('hidden', res.summary.waiting_devices === 0);

    const wBox = document.getElementById('ringkasan-waiting-box');
    wBox.classList.toggle('hidden', res.summary.waiting_devices === 0);
    document.getElementById('ringkasan-waiting-text').textContent =
      `${res.summary.waiting_devices} perangkat HP meminta izin terhubung ke scanner.`;
  } catch (err) {
    if (err.status === 401) window.location.href = '/admin/login';
  }
}

async function loadMasterData() {
  const [loc, pres, bag, jb] = await Promise.all([
    apiRequest('/api/admin/master/lokasi'),
    apiRequest('/api/admin/master/field-presets'),
    apiRequest('/api/admin/master/bagian'),
    apiRequest('/api/admin/master/jenis-berkas'),
  ]);
  state.lokasi = { lemari: loc.lemari, rak: loc.rak, boks: loc.boks };
  state.presets = pres.presets;
  state.bagian = bag.bagian;
  state.jenisBerkas = jb.jenis_berkas;
  renderRingkasanBagianRecap();
}

function renderRingkasanBagianRecap() {
  const wrap = document.getElementById('ringkasan-bagian-recap');
  const meta = document.getElementById('ringkasan-rekap-meta');
  if (!wrap || !meta) return;

  const totalDok = state.jenisBerkas.length;
  const totalData = state.jenisBerkas.reduce((s, c) => s + Number(c.jumlah_arsip || 0), 0);
  meta.textContent = `Total ${totalData} data arsip tersebar di ${state.bagian.length} bagian · ${totalDok} jenis dokumen`;

  if (!state.bagian.length) {
    wrap.innerHTML = '<div class="empty-state"><p>Belum ada Bagian arsip. Klik <strong>Lihat selengkapnya ›</strong> untuk membuat Bagian &amp; Dokumen baru.</p></div>';
    return;
  }

  wrap.innerHTML = `<div class="recap-grid">${state.bagian.map((b) => {
    const docs = state.jenisBerkas.filter((c) => Number(c.bagian_id) === Number(b.id));
    const bagData = docs.reduce((s, c) => s + Number(c.jumlah_arsip || 0), 0);
    const docsHtml = docs.length
      ? docs.map((c) => `
          <button type="button" class="recap-doc-row" data-recap-doc="${b.id}:${c.id}">
            <span class="recap-doc-name">${escapeHtml(c.nama_berkas)}</span>
            <span class="recap-doc-count tabular">${Number(c.jumlah_arsip || 0)} data ›</span>
          </button>
        `).join('')
      : '<div class="text-muted">Belum ada jenis dokumen</div>';

    return `
      <div class="recap-bagian">
        <div class="recap-bagian-head">
          <div class="row">
            <span class="icon-pill"><i data-lucide="${escapeHtml(b.ikon_nama || 'folder')}"></i></span>
            <div>
              <div class="recap-bagian-title">${escapeHtml(b.nama_bagian)}</div>
              <div class="text-muted tabular">${docs.length} dokumen · ${bagData} data</div>
            </div>
          </div>
          <button type="button" class="link-shortcut" data-recap-bag="${b.id}">Lihat selengkapnya ›</button>
        </div>
        <div class="recap-doc-list">${docsHtml}</div>
      </div>
    `;
  }).join('')}</div>`;

  wrap.querySelectorAll('[data-recap-bag]').forEach((btn) => {
    btn.addEventListener('click', () => {
      switchView('tabel', { skipExplorer: true });
      masterModule.openBagian(Number(btn.dataset.recapBag));
    });
  });

  wrap.querySelectorAll('[data-recap-doc]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const [bid, cid] = btn.dataset.recapDoc.split(':').map(Number);
      switchView('tabel', { skipExplorer: true });
      masterModule.openDokumen(bid, cid);
    });
  });

  refreshIcons();
}

function syncFilterDropdowns() {
  const bOpts = '<option value="">Semua Bagian</option>' +
    state.bagian.map((b) => `<option value="${b.id}">${escapeHtml(b.nama_bagian)}</option>`).join('');
  const cOpts = '<option value="">Semua Kategori</option>' +
    state.jenisBerkas.map((c) => `<option value="${c.id}">${escapeHtml(c.nama_bagian)} · ${escapeHtml(c.nama_berkas)}</option>`).join('');
  const lOpts = '<option value="">Semua Lemari</option>' +
    state.lokasi.lemari.map((l) => `<option value="${l.id}">${escapeHtml(l.kode_lemari)} - ${escapeHtml(l.nama_lemari)}</option>`).join('');

  ['verif-filter-bagian', 'search-bagian'].forEach((id) => { document.getElementById(id).innerHTML = bOpts; });
  ['verif-filter-kategori', 'search-kategori'].forEach((id) => { document.getElementById(id).innerHTML = cOpts; });
  document.getElementById('search-lemari').innerHTML = lOpts;
}

// perangkat hp & qr pairing
async function loadDevices() {
  const res = await apiRequest('/api/admin/devices');
  state.devices = res.devices;
  renderDevicesTables();
}

function deviceActionsHtml(d) {
  const btns = [];
  if (d.status === 'WAITING_APPROVAL') {
    btns.push(`<button class="btn btn-primary btn-sm" data-dev-approve="${d.id}">Setujui</button>`);
    btns.push(`<button class="btn btn-danger btn-sm" data-dev-status="${d.id}:REJECTED">Tolak</button>`);
  } else if (d.status === 'CONNECTED') {
    btns.push(`<button class="btn btn-outline btn-sm" data-dev-status="${d.id}:DISCONNECTED">Putus</button>`);
    btns.push(`<button class="btn btn-danger btn-sm" data-dev-status="${d.id}:BLOCKED">Blokir</button>`);
  } else if (d.status === 'BLOCKED' && d.has_token) {
    btns.push(`<button class="btn btn-secondary btn-sm" data-dev-status="${d.id}:CONNECTED">Buka Blokir</button>`);
  }
  btns.push(`<button class="btn btn-danger btn-sm" data-dev-status="${d.id}:DELETED">Hapus</button>`);
  return btns.join(' ');
}

function sessionRemainText(iso) {
  if (!iso) return '';
  const mins = Math.max(0, Math.floor((new Date(iso).getTime() - Date.now()) / 60000));
  return `<div class="text-muted tabular mt-sm">Sisa sesi: ${Math.floor(mins / 60)}j ${String(mins % 60).padStart(2, '0')}m</div>`;
}

function renderDevicesTables() {
  const rows = state.devices.map((d) => `
    <tr>
      <td><strong>${escapeHtml(d.nama_perangkat)}</strong><div class="text-muted">${escapeHtml(d.tipe_os)} · ${escapeHtml(d.last_ip_address || '-')}</div></td>
      <td>${statusBadge(d.status)}${d.status === 'CONNECTED' ? sessionRemainText(d.session_expires_at) : ''}</td>
      <td class="tabular">${formatTime(d.requested_at)}</td>
      <td class="tabular">${formatTime(d.last_seen_at)}</td>
      <td class="nowrap">${deviceActionsHtml(d)}</td>
    </tr>
  `).join('');

  const html = state.devices.length ? `
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Perangkat</th><th>Status</th><th>Permintaan</th><th>Aktif Terakhir</th><th>Aksi</th></tr></thead>
        <tbody>${rows}</tbody>
      </table>
    </div>
  ` : '<div class="empty-state"><p>Belum ada perangkat HP terhubung. Buka menu <strong>Perangkat HP</strong> lalu klik <strong>Buat QR Pairing Baru</strong> untuk mulai.</p></div>';

  document.getElementById('devices-table-wrap').innerHTML = html;
  document.getElementById('ringkasan-devices-list').innerHTML = html;

  const statusLabels = {
    CONNECTED: 'terhubung kembali',
    DISCONNECTED: 'diputus sementara',
    BLOCKED: 'diblokir',
    REJECTED: 'ditolak',
    DELETED: 'dihapus',
  };

  document.querySelectorAll('[data-dev-approve]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      try {
        await apiRequest(`/api/admin/devices/${btn.dataset.devApprove}/approve`, { method: 'POST' });
        toast('Perangkat HP disetujui dan terhubung.');
        await Promise.all([loadDevices(), loadSummary()]);
      } catch (err) { toast(err.message, 'error'); }
    });
  });

  document.querySelectorAll('[data-dev-status]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const [id, st] = btn.dataset.devStatus.split(':');
      if (st === 'DELETED' && !confirm('Hapus perangkat HP ini? Riwayat arsip tetap aman.')) return;
      try {
        await apiRequest(`/api/admin/devices/${id}/status`, { method: 'PATCH', body: { status: st } });
        toast(`Perangkat ${statusLabels[st] || st}.`);
        await Promise.all([loadDevices(), loadSummary()]);
      } catch (err) { toast(err.message, 'error'); }
    });
  });
}

async function openQrModal() {
  document.getElementById('modal-qr').classList.remove('hidden');
  const saved = localStorage.getItem(PUBLIC_URL_KEY) || '';
  const urlInput = document.getElementById('qr-public-url');
  urlInput.value = /\.trycloudflare\.com/i.test(saved) ? window.location.origin : (saved || window.location.origin);
  await generateQr();
}

async function generateQr() {
  try {
    const res = await apiRequest('/api/admin/qr-pairing', { method: 'POST' });
    state.qr.code = res.code;
    state.qr.pairingPath = res.pairing_path;
    state.qr.expiresAt = new Date(res.expires_at).getTime();
    if (res.public_url) document.getElementById('qr-public-url').value = res.public_url;
    drawQr();
    startQrCountdown();
  } catch (err) { toast(err.message, 'error'); }
}

function drawQr() {
  const base = (document.getElementById('qr-public-url').value.trim() || window.location.origin).replace(/\/+$/, '');
  localStorage.setItem(PUBLIC_URL_KEY, base);
  const fullUrl = `${base}${state.qr.pairingPath}`;
  const isLocalOnly = /^http:\/\/(127\.0\.0\.1|localhost)/i.test(base);
  document.getElementById('qr-full-link').textContent = isLocalOnly
    ? `${fullUrl} (PERINGATAN: masih lokal HTTP, nyalakan tunnel HTTPS agar bisa dibuka dari HP)`
    : fullUrl;

  const canvas = document.getElementById('qr-canvas');
  if (typeof window.qrcode !== 'function') return;

  const qr = window.qrcode(0, 'M');
  qr.addData(fullUrl);
  qr.make();
  const count = qr.getModuleCount();
  const margin = 4;
  const cell = Math.max(3, Math.floor(240 / (count + margin * 2)));
  const total = cell * (count + margin * 2);
  canvas.width = total;
  canvas.height = total;

  const ctx = canvas.getContext('2d');
  const styles = getComputedStyle(document.documentElement);
  ctx.fillStyle = styles.getPropertyValue('--bg-surface').trim() || '#FFFFFF';
  ctx.fillRect(0, 0, total, total);
  ctx.fillStyle = styles.getPropertyValue('--text-primary').trim() || '#142221';
  for (let r = 0; r < count; r++) {
    for (let c = 0; c < count; c++) {
      if (qr.isDark(r, c)) ctx.fillRect((c + margin) * cell, (r + margin) * cell, cell, cell);
    }
  }
}

function startQrCountdown() {
  clearInterval(state.qr.timer);
  const el = document.getElementById('qr-countdown');
  const tick = () => {
    const rem = Math.max(0, Math.floor((state.qr.expiresAt - Date.now()) / 1000));
    el.textContent = rem > 0
      ? `Berlaku ${String(Math.floor(rem / 60)).padStart(2, '0')}:${String(rem % 60).padStart(2, '0')}`
      : 'QR Kedaluwarsa, Buat Ulang';
    el.className = `badge tabular ${rem > 0 ? 'badge-pending' : 'badge-danger'}`;
    if (rem === 0) clearInterval(state.qr.timer);
  };
  tick();
  state.qr.timer = setInterval(tick, 1000);
}

async function reloadDashboard() {
  try {
    await Promise.all([loadSummary(), loadDevices(), loadMasterData()]);
    syncFilterDropdowns();
    masterModule.renderAll();
    refreshIcons();
  } catch (err) {
    toast(err.message || 'Gagal memuat data dashboard.', 'error');
    const errHtml = `<div class="empty-state"><p>Gagal memuat data: ${escapeHtml(err.message || 'Periksa koneksi database.')}</p></div>`;
    ['ringkasan-bagian-recap', 'ringkasan-devices-list'].forEach((id) => {
      const el = document.getElementById(id);
      if (el && el.querySelector('.panel-skeleton')) el.innerHTML = errHtml;
    });
  }
}

// inisialisasi halaman admin
async function init() {
  document.querySelectorAll('#admin-nav .nav-item').forEach((btn) => {
    btn.addEventListener('click', () => switchView(btn.dataset.view));
  });
  document.querySelectorAll('[data-goto]').forEach((btn) => {
    btn.addEventListener('click', () => switchView(btn.dataset.goto));
  });
  document.querySelectorAll('#master-tabs .tab-pill').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('#master-tabs .tab-pill').forEach((b) => b.classList.toggle('active', b === btn));
      document.querySelectorAll('.master-pane').forEach((p) => p.classList.add('hidden'));
      document.getElementById(`mtab-${btn.dataset.mtab}`).classList.remove('hidden');
      refreshIcons();
    });
  });

  bindModalDismiss({ 'modal-qr': () => clearInterval(state.qr.timer) });

  document.getElementById('btn-open-qr-2').addEventListener('click', openQrModal);
  document.getElementById('btn-apply-url').addEventListener('click', drawQr);
  document.getElementById('btn-regen-qr').addEventListener('click', generateQr);
  document.getElementById('btn-copy-qr-link').addEventListener('click', async () => {
    await navigator.clipboard.writeText(document.getElementById('qr-full-link').textContent);
    toast('Link pairing disalin.');
  });

  const syncWibClock = () => {
    const el = document.getElementById('topbar-wib-clock');
    if (el) el.textContent = formatNowWib();
  };
  syncWibClock();
  setInterval(syncWibClock, 30000);

  document.getElementById('btn-refresh').addEventListener('click', async () => {
    syncWibClock();
    await reloadDashboard();
    toast('Data diperbarui.');
  });

  document.getElementById('btn-logout').addEventListener('click', async () => {
    await apiRequest('/api/admin/logout', { method: 'POST' });
    window.location.href = '/admin/login';
  });

  arsipModule.bindEvents();
  storageModule.bindEvents();
  await reloadDashboard();
}

window.addEventListener('DOMContentLoaded', init);
