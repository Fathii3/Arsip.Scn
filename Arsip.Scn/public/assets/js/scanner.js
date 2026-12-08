import { apiRequest, DEVICE_TOKEN_KEY } from './api.js';
import { escapeHtml, toast, refreshIcons, fieldTypeLabel, typedInputAttrs, bindTypedInputs, isStatusField, renderStatusSelectHtml } from './ui.js';
import { startCamera, stopCameraStream, captureFrameAndStop, toggleTorch, startQrScanLoop } from './camera.js';

const LOC_KEY = 'arsip_scanner_last_boks_id';

const state = {
  device: null,
  lokasi: { lemari: [], rak: [], boks: [] },
  bagian: [],
  jenisBerkas: [],
  selectedBoksId: Number(localStorage.getItem(LOC_KEY) || 0) || null,
  selectedBagianId: null,
  selectedJenisId: null,
  rawOcrText: '',
  initialFieldSnapshot: {},
  lastSummary: {},
};

let stopActiveQrScan = null;

function closeCameraOverlay() {
  if (stopActiveQrScan) {
    stopActiveQrScan();
    stopActiveQrScan = null;
  } else {
    stopCameraStream(document.getElementById('camera-video'));
  }
  document.getElementById('camera-overlay').classList.add('hidden');
  document.getElementById('camera-guide').classList.remove('camera-guide--qr');
  document.getElementById('btn-shutter').classList.remove('hidden');
  document.getElementById('btn-toggle-torch').textContent = 'Flash';
}

function showBlocked(msg) {
  closeCameraOverlay();
  document.getElementById('screen-setup').classList.add('hidden');
  document.getElementById('screen-review').classList.add('hidden');
  document.getElementById('screen-blocked').classList.remove('hidden');
  document.getElementById('blocked-msg').textContent = msg;
  const badge = document.getElementById('scanner-conn-badge');
  badge.className = 'badge badge-danger';
  badge.innerHTML = '<span class="status-dot"></span>Terputus';
  refreshIcons();
}

function renderActiveLocation() {
  const boks = state.lokasi.boks.find((b) => Number(b.id) === Number(state.selectedBoksId));
  if (!boks) {
    document.getElementById('active-location-text').textContent = 'Pilih Lemari › Rak › Boks';
    return;
  }
  const rak = state.lokasi.rak.find((r) => Number(r.id) === Number(boks.rak_id));
  const lemari = rak ? state.lokasi.lemari.find((l) => Number(l.id) === Number(rak.lemari_id)) : null;
  document.getElementById('active-location-text').textContent =
    `${lemari?.kode_lemari || '?'} › ${rak?.kode_rak || '?'} › ${boks.kode_boks}`;
}

function renderLocationSheet() {
  const lemSel = document.getElementById('loc-lemari');
  const rakSel = document.getElementById('loc-rak');
  const boksSel = document.getElementById('loc-boks');

  lemSel.innerHTML = state.lokasi.lemari.map((l) =>
    `<option value="${l.id}">${escapeHtml(l.kode_lemari)} - ${escapeHtml(l.nama_lemari)}</option>`
  ).join('');

  const fillRak = () => {
    const raks = state.lokasi.rak.filter((r) => Number(r.lemari_id) === Number(lemSel.value));
    rakSel.innerHTML = raks.map((r) => `<option value="${r.id}">${escapeHtml(r.kode_rak)} - ${escapeHtml(r.nama_rak)}</option>`).join('');
    fillBoks();
  };
  const fillBoks = () => {
    const bokses = state.lokasi.boks.filter((b) => Number(b.rak_id) === Number(rakSel.value));
    boksSel.innerHTML = bokses.map((b) => `<option value="${b.id}">${escapeHtml(b.kode_boks)} - ${escapeHtml(b.nama_boks)}</option>`).join('');
  };

  lemSel.onchange = fillRak;
  rakSel.onchange = fillBoks;

  const curBoks = state.lokasi.boks.find((b) => Number(b.id) === Number(state.selectedBoksId));
  if (curBoks) {
    const curRak = state.lokasi.rak.find((r) => Number(r.id) === Number(curBoks.rak_id));
    if (curRak) lemSel.value = curRak.lemari_id;
    fillRak();
    if (curRak) rakSel.value = curRak.id;
    fillBoks();
    boksSel.value = curBoks.id;
  } else {
    fillRak();
  }
}

function renderBagianAndKategori() {
  const grid = document.getElementById('bagian-grid');
  grid.innerHTML = state.bagian.length
    ? state.bagian.map((b) => `
        <button type="button" class="tile-btn ${state.selectedBagianId === b.id ? 'active' : ''}" data-pick-bagian="${b.id}">
          <span class="icon-pill"><i data-lucide="${escapeHtml(b.ikon_nama || 'folder')}"></i></span>
          <span>${escapeHtml(b.nama_bagian)}</span>
        </button>
      `).join('')
    : '<div class="empty-inline">Belum ada Bagian. Minta Admin membuat Bagian &amp; Dokumen di Portal Admin.</div>';

  grid.querySelectorAll('[data-pick-bagian]').forEach((btn) => {
    btn.addEventListener('click', () => {
      state.selectedBagianId = Number(btn.dataset.pickBagian);
      state.selectedJenisId = null;
      renderBagianAndKategori();
    });
  });

  const list = document.getElementById('berkas-list');
  const bag = state.bagian.find((b) => b.id === state.selectedBagianId);
  document.getElementById('heading-kategori').textContent = bag
    ? `Pilih Jenis Berkas (${bag.nama_bagian})`
    : 'Pilih Jenis Berkas';

  const cats = state.jenisBerkas.filter((c) => c.bagian_id === state.selectedBagianId);
  list.innerHTML = cats.length
    ? cats.map((c) => `
        <button type="button" class="berkas-item ${state.selectedJenisId === c.id ? 'active' : ''}" data-pick-jenis="${c.id}">
          <span>${escapeHtml(c.nama_berkas)}</span>
          <span class="badge badge-tosca tabular">${c.fields.length} kolom</span>
        </button>
      `).join('')
    : `<div class="empty-inline">
         ${bag ? 'Belum ada kategori dokumen pada bagian ini. Minta Admin menambahkannya di Portal Admin.' : 'Pilih Bagian di atas terlebih dahulu.'}
       </div>`;

  list.querySelectorAll('[data-pick-jenis]').forEach((btn) => {
    btn.addEventListener('click', () => {
      state.selectedJenisId = Number(btn.dataset.pickJenis);
      renderBagianAndKategori();
    });
  });

  refreshIcons();
}

function validateBeforeScan() {
  if (!state.selectedBoksId) {
    toast('Pilih Lokasi Fisik (Lemari › Rak › Boks) terlebih dahulu.', 'warn');
    document.getElementById('btn-open-location').click();
    return false;
  }
  if (!state.selectedBagianId) {
    toast('Pilih Bagian terlebih dahulu.', 'warn');
    return false;
  }
  if (!state.selectedJenisId) {
    toast('Pilih Kategori / Jenis Berkas terlebih dahulu.', 'warn');
    return false;
  }
  return true;
}

function getSelectedCategoryMeta() {
  const bag = state.bagian.find((b) => b.id === state.selectedBagianId)?.nama_bagian || '';
  const catObj = state.jenisBerkas.find((c) => c.id === state.selectedJenisId) || null;
  return { bag, catName: catObj?.nama_berkas || '', fields: catObj?.fields || [] };
}

function openReviewScreen(ocrData = null) {
  document.getElementById('screen-setup').classList.add('hidden');
  document.getElementById('screen-review').classList.remove('hidden');

  const { bag, catName, fields } = getSelectedCategoryMeta();
  document.getElementById('review-chip-cat').textContent = `${bag} · ${catName}`;
  document.getElementById('review-chip-loc').textContent = document.getElementById('active-location-text').textContent;

  const extracted = ocrData?.fields || {};
  state.rawOcrText = ocrData?.raw_ocr_text || '';
  state.lastSummary = ocrData?.summary || {};
  state.initialFieldSnapshot = { ...extracted };

  const suggestedTitle = state.lastSummary.judul_saran || `${catName}${state.lastSummary.nama_nasabah_pihak ? ' - ' + state.lastSummary.nama_nasabah_pihak : ''}`;
  document.getElementById('rev-judul').value = suggestedTitle;
  document.getElementById('rev-raw-ocr').value = state.rawOcrText;

  const dynWrap = document.getElementById('review-dynamic-fields');
  if (fields.length) {
    dynWrap.innerHTML = fields.map((f) => {
      const id = `dyn_${f.nama_field}`;
      const rawVal = extracted[f.nama_field] || '';
      if (isStatusField(f.nama_field, f.label_field, f.tipe_data)) {
        const selectHtml = renderStatusSelectHtml({
          id,
          dataAttr: `data-template-field="${escapeHtml(f.nama_field)}"`,
          tipeData: f.tipe_data,
          rawValue: rawVal,
          required: Boolean(f.is_required),
        });
        return `
          <div class="field-group">
            <label class="field-label" for="${id}">${escapeHtml(f.label_field)} <span class="field-type-tag">(Pilihan)</span> ${f.is_required ? '*' : ''}</label>
            ${selectHtml}
          </div>
        `;
      }
      const { value, attrs } = typedInputAttrs(f.tipe_data, rawVal);
      const inputHtml = `<input class="input tabular" id="${id}" ${attrs} data-template-field="${escapeHtml(f.nama_field)}" value="${escapeHtml(value)}" ${f.is_required ? 'required' : ''}>`;
      const isDate = String(f.tipe_data || '').toUpperCase() === 'DATE';
      return `
        <div class="field-group">
          <label class="field-label" for="${id}">${escapeHtml(f.label_field)} <span class="field-type-tag">(${escapeHtml(fieldTypeLabel(f.tipe_data))})</span> ${f.is_required ? '*' : ''}</label>
          ${isDate ? inputHtml : `<div class="input-clear-wrap">${inputHtml}<button type="button" class="btn-clear-field" data-clear="${id}" aria-label="Hapus">×</button></div>`}
        </div>
      `;
    }).join('');
    bindTypedInputs(dynWrap);
  } else {
    dynWrap.innerHTML = '';
  }

  // buka otomatis teks mentah ocr kalau masih ada kolom yang belum keisi
  const rawBox = document.getElementById('rev-raw-ocr-box');
  if (rawBox) {
    const filledCount = fields.filter((f) => String(extracted[f.nama_field] || '').trim() !== '').length;
    rawBox.open = Boolean(ocrData && state.rawOcrText && filledCount < fields.length);
  }
  refreshIcons();
}

async function openCameraFlow() {
  if (!validateBeforeScan()) return;
  closeCameraOverlay();
  const { bag, catName } = getSelectedCategoryMeta();
  document.getElementById('camera-chip-title').textContent = `${bag} · ${catName}`;
  document.getElementById('camera-hint').textContent = 'Hanya area di dalam kotak pembatas yang diambil (kamera langsung mati)';
  document.getElementById('camera-guide').classList.remove('camera-guide--qr');
  document.getElementById('btn-shutter').classList.remove('hidden');
  document.getElementById('camera-overlay').classList.remove('hidden');

  try {
    const { hasTorch } = await startCamera(document.getElementById('camera-video'));
    document.getElementById('btn-toggle-torch').classList.toggle('hidden', !hasTorch);
  } catch (err) {
    closeCameraOverlay();
    toast(err.message, 'error');
  }
}

async function openQrReconnectFlow() {
  closeCameraOverlay();
  document.getElementById('camera-chip-title').textContent = 'Scan QR Pairing di Laptop Admin';
  document.getElementById('camera-hint').textContent = 'Arahkan kotak ke QR di Dashboard Admin, otomatis terbaca';
  document.getElementById('camera-guide').classList.add('camera-guide--qr');
  document.getElementById('btn-shutter').classList.add('hidden');
  document.getElementById('camera-overlay').classList.remove('hidden');

  try {
    const { hasTorch, stop } = await startQrScanLoop(document.getElementById('camera-video'), {
      onFound: (targetUrl) => {
        stopActiveQrScan = null;
        document.getElementById('camera-overlay').classList.add('hidden');
        localStorage.removeItem(DEVICE_TOKEN_KEY);
        toast('QR terbaca. Membuka halaman hubungkan...');
        window.location.href = targetUrl;
      },
      onInvalidQr: () => {
        toast('QR ini bukan kode pairing ArsipScan.', 'warn');
      },
    });
    stopActiveQrScan = stop;
    document.getElementById('btn-toggle-torch').classList.toggle('hidden', !hasTorch);
  } catch (err) {
    closeCameraOverlay();
    toast(err.message || 'Kamera tidak dapat dibuka. Scan QR lewat aplikasi Kamera bawaan HP.', 'error');
  }
}

async function handleShutter() {
  const videoEl = document.getElementById('camera-video');
  const guideEl = document.getElementById('camera-guide');
  const imageBase64 = captureFrameAndStop(videoEl, guideEl);
  document.getElementById('camera-overlay').classList.add('hidden');

  openReviewScreen(null);
  document.getElementById('ocr-loading-box').classList.remove('hidden');

  try {
    const res = await apiRequest('/api/ocr/extract', {
      method: 'POST',
      mode: 'scanner',
      body: {
        image_base64: imageBase64,
        jenis_berkas_id: state.selectedJenisId,
        is_custom: false,
      },
    });
    openReviewScreen(res);
    const { fields } = getSelectedCategoryMeta();
    const filled = fields.filter((f) => String(res.fields?.[f.nama_field] || '').trim() !== '').length;
    toast(
      fields.length
        ? `OCR selesai: ${filled}/${fields.length} kolom terisi otomatis. Silakan cek typo.`
        : `OCR selesai (${res.line_count || 0} baris terbaca).`
    );
  } catch (err) {
    if (err.status === 401 || err.status === 403) {
      showBlocked(err.message);
      return;
    }
    toast(err.message, 'error');
  } finally {
    document.getElementById('ocr-loading-box').classList.add('hidden');
  }
}

async function submitArsip() {
  const form = document.getElementById('review-form');
  if (!form.reportValidity()) return;

  const fieldValues = {};
  let isKoreksi = false;

  form.querySelectorAll('[data-template-field]').forEach((inp) => {
    const k = inp.dataset.templateField;
    const v = inp.value.trim();
    fieldValues[k] = v;
    if ((state.initialFieldSnapshot[k] || '') !== v) isKoreksi = true;
  });

  const btn = document.getElementById('btn-submit-arsip');
  btn.disabled = true;
  try {
    await apiRequest('/api/scanner/arsip', {
      method: 'POST',
      mode: 'scanner',
      body: {
        boks_id: state.selectedBoksId,
        bagian_id: state.selectedBagianId,
        bagian_custom: null,
        jenis_berkas_id: state.selectedJenisId,
        jenis_berkas_custom: null,
        judul_dokumen: document.getElementById('rev-judul').value.trim(),
        data_field_json: fieldValues,
        raw_ocr_text: state.rawOcrText || null,
        is_koreksi_petugas: isKoreksi,
      },
    });
    document.getElementById('sheet-success').classList.remove('hidden');
  } catch (err) {
    if (err.status === 401 || err.status === 403) {
      showBlocked(err.message);
      return;
    }
    toast(err.message, 'error');
  } finally {
    btn.disabled = false;
  }
}

let masterController = null;

async function loadMasterData({ manual = false } = {}) {
  if (masterController) {
    if (!manual) return false;
    masterController.abort();
  }
  const ctrl = new AbortController();
  masterController = ctrl;

  const refreshBtn = document.getElementById('btn-refresh-scanner');
  const recheckBtn = document.getElementById('btn-recheck-blocked');
  refreshBtn?.classList.add('is-spinning');
  recheckBtn?.classList.add('is-spinning');

  if (!state.bagian.length) {
    document.getElementById('bagian-grid').innerHTML =
      '<div class="tile-skeleton"><div class="shimmer"></div></div><div class="tile-skeleton"><div class="shimmer"></div></div>';
  }

  try {
    const res = await apiRequest('/api/scanner/master-data', {
      mode: 'scanner',
      timeoutMs: 12000,
      signal: ctrl.signal,
    });
    state.device = res.device;
    state.lokasi = res.lokasi;
    state.bagian = res.bagian;
    state.jenisBerkas = res.jenis_berkas;

    document.getElementById('scanner-device-label').textContent = res.device.nama_perangkat;
    const badge = document.getElementById('scanner-conn-badge');
    badge.className = 'badge badge-connected';
    badge.innerHTML = '<span class="status-dot"></span>Terhubung';

    // pulihkan layar setup kalau sebelumnya sempat di layar blocked
    if (!document.getElementById('screen-blocked').classList.contains('hidden')) {
      document.getElementById('screen-blocked').classList.add('hidden');
      document.getElementById('screen-setup').classList.remove('hidden');
    }

    if (!state.lokasi.boks.some((b) => Number(b.id) === Number(state.selectedBoksId))) {
      state.selectedBoksId = state.lokasi.boks[0] ? Number(state.lokasi.boks[0].id) : null;
      if (state.selectedBoksId) localStorage.setItem(LOC_KEY, String(state.selectedBoksId));
    }
    if (!state.bagian.some((b) => b.id === state.selectedBagianId)) {
      state.selectedBagianId = null;
      state.selectedJenisId = null;
    } else if (!state.jenisBerkas.some((c) => c.id === state.selectedJenisId)) {
      state.selectedJenisId = null;
    }

    renderActiveLocation();
    renderBagianAndKategori();
    if (manual) toast('Data scanner diperbarui.');
    return true;
  } catch (err) {
    if (err.code === 'ABORTED') return false;
    if (err.status === 401 || err.status === 403 || !state.device) {
      showBlocked(err.message || 'Perangkat belum terhubung.');
    } else {
      toast(err.message || 'Gagal menyegarkan data scanner.', 'error');
    }
    return false;
  } finally {
    if (masterController === ctrl) {
      masterController = null;
      refreshBtn?.classList.remove('is-spinning');
      recheckBtn?.classList.remove('is-spinning');
    }
  }
}

async function init() {
  if (!localStorage.getItem(DEVICE_TOKEN_KEY)) {
    window.location.replace('/scanner/pairing');
    return;
  }

  document.getElementById('btn-refresh-scanner').addEventListener('click', () => loadMasterData({ manual: true }));
  document.getElementById('btn-recheck-blocked').addEventListener('click', () => loadMasterData({ manual: true }));
  document.getElementById('btn-scan-qr-reconnect').addEventListener('click', openQrReconnectFlow);
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden') {
      closeCameraOverlay();
      return;
    }
    if (document.visibilityState === 'visible' && (!state.device || !document.getElementById('screen-blocked').classList.contains('hidden'))) {
      loadMasterData();
    }
  });
  window.addEventListener('pagehide', closeCameraOverlay);

  document.getElementById('btn-open-location').addEventListener('click', () => {
    renderLocationSheet();
    document.getElementById('sheet-location').classList.remove('hidden');
  });
  document.getElementById('btn-close-location').addEventListener('click', () => {
    document.getElementById('sheet-location').classList.add('hidden');
  });
  document.getElementById('sheet-location').addEventListener('click', (e) => {
    if (e.target.id === 'sheet-location') e.target.classList.add('hidden');
  });
  document.getElementById('btn-save-location').addEventListener('click', () => {
    const val = Number(document.getElementById('loc-boks').value);
    if (val) {
      state.selectedBoksId = val;
      localStorage.setItem(LOC_KEY, String(val));
      renderActiveLocation();
    }
    document.getElementById('sheet-location').classList.add('hidden');
  });

  document.getElementById('btn-open-camera').addEventListener('click', openCameraFlow);
  document.getElementById('btn-manual-input').addEventListener('click', () => {
    if (!validateBeforeScan()) return;
    openReviewScreen(null);
  });
  document.getElementById('btn-back-setup').addEventListener('click', () => {
    document.getElementById('screen-review').classList.add('hidden');
    document.getElementById('screen-setup').classList.remove('hidden');
  });

  document.getElementById('btn-close-camera').addEventListener('click', closeCameraOverlay);
  document.getElementById('btn-toggle-torch').addEventListener('click', async () => {
    const on = await toggleTorch();
    document.getElementById('btn-toggle-torch').textContent = on ? 'Flash ON' : 'Flash';
  });
  document.getElementById('btn-shutter').addEventListener('click', handleShutter);

  document.getElementById('review-form').addEventListener('click', (e) => {
    const btn = e.target.closest('[data-clear]');
    if (!btn) return;
    const target = document.getElementById(btn.dataset.clear);
    if (target) {
      target.value = '';
      target.dispatchEvent(new Event('input', { bubbles: true }));
      target.focus();
    }
  });

  document.getElementById('btn-retake-photo').addEventListener('click', openCameraFlow);
  document.getElementById('btn-submit-arsip').addEventListener('click', submitArsip);

  document.getElementById('btn-scan-again').addEventListener('click', () => {
    document.getElementById('sheet-success').classList.add('hidden');
    document.getElementById('screen-review').classList.add('hidden');
    document.getElementById('screen-setup').classList.remove('hidden');
    state.rawOcrText = '';
    state.lastSummary = {};
  });

  document.getElementById('btn-change-loc-after').addEventListener('click', () => {
    document.getElementById('sheet-success').classList.add('hidden');
    document.getElementById('screen-review').classList.add('hidden');
    document.getElementById('screen-setup').classList.remove('hidden');
    renderLocationSheet();
    document.getElementById('sheet-location').classList.remove('hidden');
  });

  refreshIcons();
  await loadMasterData();
}

window.addEventListener('DOMContentLoaded', init);
