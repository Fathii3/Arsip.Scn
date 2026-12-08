import { apiRequest } from './api.js';
import {
  escapeHtml, toast, refreshIcons, formatTime, statusBadge,
  fieldTypeLabel, typedInputAttrs, bindTypedInputs, isoToDateSlash, dateSlashToIso,
  isStatusField, renderStatusSelectHtml,
} from './ui.js';

// modul verifikasi antrean, cari arsip, & modal tambah/edit arsip
export function createArsipModule(state, { onSummaryChanged, onArsipChanged }) {
  // 1. verifikasi antrean pending
  async function loadPending() {
    const params = new URLSearchParams();
    const bid = document.getElementById('verif-filter-bagian').value;
    const kid = document.getElementById('verif-filter-kategori').value;
    if (bid) params.set('bagian_id', bid);
    if (kid) params.set('jenis_berkas_id', kid);

    const res = await apiRequest(`/api/admin/arsip/pending?${params}`);
    state.pending = res.items;
    renderPendingQueue();
  }

  function renderPendingQueue() {
    const list = document.getElementById('pending-queue');
    if (!state.pending.length) {
      list.innerHTML = '<div class="card empty-state"><p>Antrean verifikasi kosong.</p></div>';
      document.getElementById('pending-detail').innerHTML = '<div class="empty-state"><p>Tidak ada arsip PENDING saat ini.</p></div>';
      return;
    }

    if (!state.pending.some((x) => x.id === state.selectedPendingId)) {
      state.selectedPendingId = state.pending[0].id;
    }

    list.innerHTML = state.pending.map((item) => `
      <div class="queue-card ${item.id === state.selectedPendingId ? 'active' : ''}" data-pick-pending="${item.id}">
        <div class="queue-title">#${item.id} ${escapeHtml(item.judul_dokumen)}</div>
        <div class="queue-meta">
          <span>${escapeHtml(item.nama_bagian || '-')} · ${escapeHtml(item.nama_berkas || '-')}</span>
          <span class="tabular">${formatTime(item.scanned_at)}</span>
        </div>
        <div class="mt-sm"><span class="location-pill tabular">${escapeHtml(item.lokasi_fisik)}</span></div>
      </div>
    `).join('');

    list.querySelectorAll('[data-pick-pending]').forEach((card) => {
      card.addEventListener('click', () => {
        state.selectedPendingId = Number(card.dataset.pickPending);
        renderPendingQueue();
      });
    });

    renderPendingDetail(state.pending.find((x) => x.id === state.selectedPendingId));
  }

  function renderPendingDetail(item) {
    const detail = document.getElementById('pending-detail');
    if (!item) return;

    const boksOpts = state.lokasi.boks.map((b) =>
      `<option value="${b.id}" ${Number(b.id) === Number(item.boks_id) ? 'selected' : ''}>${escapeHtml(b.kode_lemari)} › ${escapeHtml(b.kode_rak)} › ${escapeHtml(b.kode_boks)} (${escapeHtml(b.nama_boks)})</option>`
    ).join('');

    const cat = state.jenisBerkas.find((c) => Number(c.id) === Number(item.jenis_berkas_id));
    const hasTemplate = Boolean(cat && cat.fields.length);
    const dataMap = item.data_field_json || {};
    const renderedKeys = new Set();
    const fieldItems = hasTemplate
      ? cat.fields.map((f) => {
          renderedKeys.add(f.nama_field);
          return { key: f.nama_field, label: f.label_field, tipe: f.tipe_data || 'TEXT', val: dataMap[f.nama_field] ?? '' };
        })
      : [];
    Object.entries(dataMap).forEach(([k, v]) => {
      if (!renderedKeys.has(k)) fieldItems.push({ key: k, label: k, tipe: 'TEXT', val: v });
    });

    const dynInputs = fieldItems.map(({ key, label, tipe, val }) => {
      if (isStatusField(key, label, tipe)) {
        const selectHtml = renderStatusSelectHtml({
          dataAttr: `data-dyn-key="${escapeHtml(key)}"`,
          tipeData: tipe,
          rawValue: val,
        });
        return `
          <div class="field-group">
            <label class="field-label">${escapeHtml(label)} <span class="field-type-tag">(Pilihan)</span></label>
            ${selectHtml}
          </div>
        `;
      }
      const { value, attrs } = typedInputAttrs(tipe, val);
      return `
        <div class="field-group">
          <label class="field-label">${escapeHtml(label)} <span class="field-type-tag">(${escapeHtml(fieldTypeLabel(tipe))})</span></label>
          <input class="input tabular" ${attrs} data-dyn-key="${escapeHtml(key)}" value="${escapeHtml(value)}">
        </div>
      `;
    }).join('');

    const genericMetaHtml = hasTemplate ? '' : `
      <div class="form-grid-2">
        <div class="field-group"><label class="field-label">Nomor Dokumen</label><input class="input tabular" name="nomor_dokumen" value="${escapeHtml(item.nomor_dokumen || '')}"></div>
        <div class="field-group"><label class="field-label">Nama Nasabah / Pihak</label><input class="input" name="nama_nasabah_pihak" value="${escapeHtml(item.nama_nasabah_pihak || '')}"></div>
        <div class="field-group"><label class="field-label">Nomor CIF</label><input class="input tabular" name="nomor_cif" type="text" inputmode="numeric" pattern="[0-9]*" data-field-type="NUMBER" value="${escapeHtml(item.nomor_cif || '')}"></div>
        <div class="field-group"><label class="field-label">Nomor Rekening</label><input class="input tabular" name="nomor_rekening" type="text" inputmode="numeric" pattern="[0-9]*" data-field-type="NUMBER" value="${escapeHtml(item.nomor_rekening || '')}"></div>
      </div>
    `;

    detail.innerHTML = `
      <div class="section-head mb-md">
        <div>
          <h3 class="section-title">Detail Arsip #${item.id}</h3>
          <div class="text-meta">
            ${escapeHtml(item.nama_bagian)} · ${escapeHtml(item.nama_berkas)} · HP: ${escapeHtml(item.nama_perangkat)}
          </div>
        </div>
        ${statusBadge(item.status)}
      </div>

      <form id="form-verify-edit">
        <div class="field-group">
          <label class="field-label">Judul Dokumen</label>
          <input class="input" name="judul_dokumen" value="${escapeHtml(item.judul_dokumen)}" required>
        </div>
        <div class="field-group">
          <label class="field-label">Lokasi Fisik (Lemari › Rak › Boks)</label>
          <select class="select" name="boks_id">${boksOpts}</select>
        </div>
        ${genericMetaHtml}

        ${dynInputs ? `<div class="section-divider"><div class="field-label mb-sm">Kolom Isian Dokumen</div><div class="form-grid-2">${dynInputs}</div></div>` : ''}

        <details class="details-box mb-md">
          <summary>Teks Mentah Hasil OCR</summary>
          <pre class="details-pre">${escapeHtml(item.raw_ocr_text || '(kosong)')}</pre>
        </details>

        <div class="field-group">
          <label class="field-label">Catatan Verifikasi Admin</label>
          <input class="input" name="catatan_verifikasi" value="${escapeHtml(item.catatan_verifikasi || '')}" placeholder="Catatan opsional...">
        </div>

        <div class="row-between row-wrap mt-md">
          <button type="button" class="btn btn-danger btn-sm" id="btn-del-arsip">Hapus</button>
          <div class="row-md">
            <button type="submit" class="btn btn-outline btn-sm">Simpan Perubahan</button>
            <button type="button" class="btn btn-primary btn-sm" id="btn-approve-arsip">Setujui Arsip</button>
          </div>
        </div>
      </form>
    `;

    bindTypedInputs(detail);
    refreshIcons();

    const collectBody = () => {
      const f = detail.querySelector('#form-verify-edit');
      const dyn = {};
      f.querySelectorAll('[data-dyn-key]').forEach((inp) => { dyn[inp.dataset.dynKey] = inp.value.trim(); });
      const body = {
        judul_dokumen: f.judul_dokumen.value.trim(),
        boks_id: Number(f.boks_id.value),
        catatan_verifikasi: f.catatan_verifikasi.value.trim() || null,
        data_field_json: dyn,
      };
      if (!hasTemplate) {
        body.nomor_dokumen = f.nomor_dokumen.value.trim() || null;
        body.nama_nasabah_pihak = f.nama_nasabah_pihak.value.trim() || null;
        body.nomor_cif = f.nomor_cif.value.trim() || null;
        body.nomor_rekening = f.nomor_rekening.value.trim() || null;
      }
      return body;
    };

    detail.querySelector('#form-verify-edit').addEventListener('submit', async (e) => {
      e.preventDefault();
      try {
        await apiRequest(`/api/admin/arsip/${item.id}`, { method: 'PUT', body: collectBody() });
        toast('Perubahan arsip disimpan.');
        await loadPending();
      } catch (err) { toast(err.message, 'error'); }
    });

    detail.querySelector('#btn-approve-arsip').addEventListener('click', async () => {
      try {
        await apiRequest(`/api/admin/arsip/${item.id}`, { method: 'PUT', body: collectBody() });
        await apiRequest(`/api/admin/arsip/${item.id}/approve`, { method: 'POST' });
        toast('Arsip disetujui (APPROVED).');
        await Promise.all([loadPending(), onSummaryChanged()]);
      } catch (err) { toast(err.message, 'error'); }
    });

    detail.querySelector('#btn-del-arsip').addEventListener('click', async () => {
      if (!confirm('Hapus (soft delete) arsip ini dari antrean?')) return;
      try {
        await apiRequest(`/api/admin/arsip/${item.id}`, { method: 'DELETE' });
        toast('Arsip dihapus.');
        await Promise.all([loadPending(), onSummaryChanged()]);
      } catch (err) { toast(err.message, 'error'); }
    });
  }

  // 2. cari arsip yang sudah disetujui
  function renderSearchSummaryCell(it) {
    const cat = state.jenisBerkas.find((c) => Number(c.id) === Number(it.jenis_berkas_id));
    const data = it.data_field_json || {};
    if (cat && cat.fields.length && Object.keys(data).length) {
      const shown = cat.fields.filter((f) => Number(f.show_in_summary ?? 1) === 1);
      if (!shown.length) return '<span class="text-muted">-</span>';
      const lines = shown
        .map((f) => {
          const rawVal = String(data[f.nama_field] ?? '').trim();
          if (!rawVal) return '';
          const val = String(f.tipe_data || '').toUpperCase() === 'DATE' ? isoToDateSlash(rawVal) : rawVal;
          return f.nama_field === 'nama_nasabah'
            ? `<div><strong>${escapeHtml(val)}</strong></div>`
            : `<div><span class="text-muted">${escapeHtml(f.label_field)}:</span> ${escapeHtml(val)}</div>`;
        })
        .filter(Boolean);
      if (lines.length) return lines.join('');
    }

    return [
      it.nama_nasabah_pihak ? `<div><strong>${escapeHtml(it.nama_nasabah_pihak)}</strong></div>` : '',
      it.nomor_cif ? `<div><span class="text-muted">CIF:</span> ${escapeHtml(it.nomor_cif)}</div>` : '',
      it.nomor_rekening ? `<div><span class="text-muted">Rek:</span> ${escapeHtml(it.nomor_rekening)}</div>` : '',
      it.nomor_dokumen ? `<div><span class="text-muted">No:</span> ${escapeHtml(it.nomor_dokumen)}</div>` : '',
    ].join('') || '<span class="text-muted">-</span>';
  }

  async function runSearch() {
    const params = new URLSearchParams();
    const q = document.getElementById('search-q').value.trim();
    const bid = document.getElementById('search-bagian').value;
    const kid = document.getElementById('search-kategori').value;
    const lid = document.getElementById('search-lemari').value;
    if (q) params.set('q', q);
    if (bid) params.set('bagian_id', bid);
    if (kid) params.set('jenis_berkas_id', kid);
    if (lid) params.set('lemari_id', lid);

    const res = await apiRequest(`/api/admin/arsip/search?${params}`);
    const wrap = document.getElementById('search-results');
    if (!res.items.length) {
      wrap.innerHTML = '<div class="card empty-state"><p>Tidak ditemukan arsip yang cocok.</p></div>';
      return;
    }

    wrap.innerHTML = `
      <div class="table-wrap">
        <table class="data-table data-table--search">
          <thead>
            <tr>
              <th>Dokumen &amp; Kategori</th>
              <th>Data Utama</th>
              <th>Alamat Fisik</th>
              <th>Diverifikasi</th>
              <th class="td-center">Detail</th>
            </tr>
          </thead>
          <tbody>
            ${res.items.map((it) => `
              <tr>
                <td class="td-doc">
                  <div class="search-doc-title">${escapeHtml(it.judul_dokumen)}</div>
                  <span class="badge badge-tosca">${escapeHtml(it.nama_bagian)} · ${escapeHtml(it.nama_berkas)}</span>
                </td>
                <td class="tabular"><div class="search-summary-list">${renderSearchSummaryCell(it)}</div></td>
                <td class="nowrap">
                  <span class="location-pill tabular">${escapeHtml(it.lokasi_fisik)}</span>
                  ${it.ruangan ? `<div class="text-muted mt-xs">${escapeHtml(it.ruangan)}</div>` : ''}
                </td>
                <td class="tabular nowrap td-time">${formatTime(it.verified_at)}</td>
                <td class="td-center nowrap">
                  <button type="button" class="btn btn-outline btn-icon" data-arsip-detail="${it.id}" title="Lihat semua kolom arsip" aria-label="Lihat detail arsip">
                    <i data-lucide="eye"></i>
                  </button>
                </td>
              </tr>
            `).join('')}
          </tbody>
        </table>
      </div>
    `;

    wrap.querySelectorAll('[data-arsip-detail]').forEach((btn) => {
      btn.addEventListener('click', () => openDetailModal(Number(btn.dataset.arsipDetail)));
    });
    refreshIcons();
  }

  async function openDetailModal(id) {
    try {
      const res = await apiRequest(`/api/admin/arsip/${id}`);
      const it = res.item;
      const cat = state.jenisBerkas.find((c) => Number(c.id) === Number(it.jenis_berkas_id));
      const dataMap = it.data_field_json || {};
      const rows = [];
      const seen = new Set();

      if (cat && cat.fields.length) {
        cat.fields.forEach((f) => {
          seen.add(f.nama_field);
          const raw = String(dataMap[f.nama_field] ?? '').trim();
          const val = raw && String(f.tipe_data || '').toUpperCase() === 'DATE' ? isoToDateSlash(raw) : raw;
          rows.push({
            label: f.label_field,
            val: val || '-',
            hiddenOutside: Number(f.show_in_summary ?? 1) === 0,
          });
        });
      } else {
        [
          ['Nomor Dokumen', it.nomor_dokumen],
          ['Nama Nasabah / Pihak', it.nama_nasabah_pihak],
          ['Nomor CIF', it.nomor_cif],
          ['Nomor Rekening', it.nomor_rekening],
          ['Tanggal Dokumen', it.tanggal_dokumen ? isoToDateSlash(it.tanggal_dokumen) : ''],
        ].forEach(([label, v]) => {
          if (v) rows.push({ label, val: String(v), hiddenOutside: false });
        });
      }

      Object.entries(dataMap).forEach(([k, v]) => {
        if (!seen.has(k) && String(v ?? '').trim() !== '') {
          rows.push({ label: k, val: String(v), hiddenOutside: true });
        }
      });

      const fieldsHtml = rows.length
        ? `<div class="detail-grid">${rows.map((r) => `
            <div class="detail-item">
              <div class="detail-label">
                <span>${escapeHtml(r.label)}</span>
                ${r.hiddenOutside ? '<span class="detail-tag">Di dalam</span>' : ''}
              </div>
              <div class="detail-val tabular">${escapeHtml(r.val)}</div>
            </div>
          `).join('')}</div>`
        : '<div class="text-muted">Belum ada rincian kolom isian.</div>';

      document.getElementById('arsip-detail-title').textContent = `Detail Arsip #${it.id}`;
      document.getElementById('arsip-detail-body').innerHTML = `
        <div class="detail-head-card mb-md">
          <div class="row-between row-wrap">
            <div>
              <div class="detail-doc-title">${escapeHtml(it.judul_dokumen)}</div>
              <div class="row row-wrap mt-xs">
                <span class="badge badge-tosca">${escapeHtml(it.nama_bagian)} · ${escapeHtml(it.nama_berkas)}</span>
                ${statusBadge(it.status)}
              </div>
            </div>
            <div class="detail-loc-box">
              <span class="location-pill tabular">${escapeHtml(it.lokasi_fisik)}</span>
              ${it.ruangan ? `<div class="text-muted mt-xs">${escapeHtml(it.ruangan)}</div>` : ''}
            </div>
          </div>
          <div class="detail-meta-strip">
            <div class="detail-meta-item"><span class="text-muted">Sumber / HP</span><strong>${escapeHtml(it.nama_perangkat || '-')}</strong></div>
            <div class="detail-meta-item"><span class="text-muted">Waktu Scan</span><strong class="tabular">${formatTime(it.scanned_at)}</strong></div>
            <div class="detail-meta-item"><span class="text-muted">Diverifikasi</span><strong class="tabular">${formatTime(it.verified_at)}${it.verified_by_admin ? ` · ${escapeHtml(it.verified_by_admin)}` : ''}</strong></div>
          </div>
        </div>

        <div class="field-label mb-sm">Semua Kolom Isian Dokumen (${rows.length} kolom)</div>
        ${fieldsHtml}

        ${it.catatan_verifikasi ? `<div class="section-divider"><div class="field-label mb-xs">Catatan Admin</div><div class="text-meta">${escapeHtml(it.catatan_verifikasi)}</div></div>` : ''}
        ${it.raw_ocr_text ? `<details class="details-box mt-md"><summary>Teks Mentah Hasil OCR</summary><pre class="details-pre">${escapeHtml(it.raw_ocr_text)}</pre></details>` : ''}
      `;

      document.getElementById('modal-arsip-detail').classList.remove('hidden');
      refreshIcons();
    } catch (err) { toast(err.message, 'error'); }
  }

  // 3. tambah, edit, & hapus arsip
  function bindRowActions(container) {
    container.querySelectorAll('[data-arsip-edit]').forEach((btn) => {
      btn.addEventListener('click', () => openEditModal(Number(btn.dataset.arsipEdit)));
    });
    container.querySelectorAll('[data-arsip-del]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        if (!confirm('Hapus (soft delete) arsip ini? Riwayat log verifikasi tetap tersimpan.')) return;
        try {
          await apiRequest(`/api/admin/arsip/${btn.dataset.arsipDel}`, { method: 'DELETE' });
          toast('Arsip berhasil dihapus.');
          await onArsipChanged();
        } catch (err) { toast(err.message, 'error'); }
      });
    });
  }

  function addCrudExtraRow(k = '', v = '') {
    const wrap = document.getElementById('crud-extra-fields');
    const row = document.createElement('div');
    row.className = 'extra-field-row';
    row.innerHTML = `
      <input class="input" data-extra-k placeholder="Nama kolom" value="${escapeHtml(k)}">
      <input class="input" data-extra-v placeholder="Nilai" value="${escapeHtml(v)}">
      <button type="button" class="btn btn-danger btn-icon" aria-label="Hapus kolom">×</button>
    `;
    row.querySelector('button').addEventListener('click', () => row.remove());
    wrap.appendChild(row);
  }

  function renderCrudDynamicFields(jenisId, existingValues = {}) {
    const cat = state.jenisBerkas.find((c) => Number(c.id) === Number(jenisId));
    const hasTemplate = Boolean(cat && cat.fields.length);
    const dynWrap = document.getElementById('crud-dynamic-fields');
    document.getElementById('crud-extra-fields').innerHTML = '';

    // kalau dokumen punya template kolom, sembunyikan 5 input generik & tampilkan persis kolom pilihan dokumen
    document.getElementById('crud-generic-meta-wrap').classList.toggle('hidden', hasTemplate);
    document.getElementById('btn-crud-add-field').classList.toggle('hidden', hasTemplate);
    document.getElementById('crud-dynamic-heading').textContent = hasTemplate
      ? `Kolom Isian Dokumen (${cat.fields.length} kolom)`
      : 'Kolom Tambahan Custom';

    const templateKeys = new Set();
    if (hasTemplate) {
      dynWrap.innerHTML = cat.fields.map((f) => {
        templateKeys.add(f.nama_field);
        const rawVal = existingValues[f.nama_field] ?? '';
        if (isStatusField(f.nama_field, f.label_field, f.tipe_data)) {
          const selectHtml = renderStatusSelectHtml({
            dataAttr: `data-crud-dyn="${escapeHtml(f.nama_field)}"`,
            tipeData: f.tipe_data,
            rawValue: rawVal,
            required: Boolean(f.is_required),
          });
          return `
            <div class="field-group">
              <label class="field-label">${escapeHtml(f.label_field)} <span class="field-type-tag">(Pilihan)</span> ${f.is_required ? '*' : ''}</label>
              ${selectHtml}
            </div>
          `;
        }
        const { value, attrs } = typedInputAttrs(f.tipe_data, rawVal);
        return `
          <div class="field-group">
            <label class="field-label">${escapeHtml(f.label_field)} <span class="field-type-tag">(${escapeHtml(fieldTypeLabel(f.tipe_data))})</span> ${f.is_required ? '*' : ''}</label>
            <input class="input tabular" ${attrs} data-crud-dyn="${escapeHtml(f.nama_field)}" value="${escapeHtml(value)}" ${f.is_required ? 'required' : ''}>
          </div>
        `;
      }).join('');
      bindTypedInputs(dynWrap);
      refreshIcons();
    } else {
      dynWrap.innerHTML = '';
    }

    Object.entries(existingValues || {}).forEach(([k, v]) => {
      if (!templateKeys.has(k)) addCrudExtraRow(k, v);
    });
  }

  function fillCrudLocationSelect(selectedBoksId = null) {
    document.getElementById('crud-boks').innerHTML = state.lokasi.boks.map((b) =>
      `<option value="${b.id}" ${Number(b.id) === Number(selectedBoksId) ? 'selected' : ''}>${escapeHtml(b.kode_lemari)} › ${escapeHtml(b.kode_rak)} › ${escapeHtml(b.kode_boks)} (${escapeHtml(b.nama_boks)})</option>`
    ).join('');
  }

  function fillCrudCategorySelects(presetCatId = null) {
    const bagSel = document.getElementById('crud-bagian');
    const catSel = document.getElementById('crud-kategori');
    const bagCust = document.getElementById('crud-bagian-custom');
    const catCust = document.getElementById('crud-kategori-custom');

    bagSel.innerHTML = state.bagian.map((b) => `<option value="${b.id}">${escapeHtml(b.nama_bagian)}</option>`).join('') +
      '<option value="__custom__">+ Bagian Custom...</option>';

    const syncCats = () => {
      const isCustomBag = bagSel.value === '__custom__';
      bagCust.classList.toggle('hidden', !isCustomBag);
      if (isCustomBag) {
        catSel.innerHTML = '<option value="__custom__">+ Kategori Custom...</option>';
        catCust.classList.remove('hidden');
        renderCrudDynamicFields(null, {});
        return;
      }
      const cats = state.jenisBerkas.filter((c) => Number(c.bagian_id) === Number(bagSel.value));
      catSel.innerHTML = cats.map((c) => `<option value="${c.id}">${escapeHtml(c.nama_berkas)}</option>`).join('') +
        '<option value="__custom__">+ Kategori Custom...</option>';
      syncCatFields();
    };

    const syncCatFields = () => {
      const isCustomCat = catSel.value === '__custom__';
      catCust.classList.toggle('hidden', !isCustomCat);
      renderCrudDynamicFields(isCustomCat ? null : Number(catSel.value), {});
    };

    bagSel.onchange = syncCats;
    catSel.onchange = syncCatFields;

    const presetCat = presetCatId ? state.jenisBerkas.find((c) => Number(c.id) === Number(presetCatId)) : null;
    if (presetCat) bagSel.value = String(presetCat.bagian_id);
    syncCats();
    if (presetCat) {
      catSel.value = String(presetCat.id);
      syncCatFields();
    }
  }

  function openCreateModal(presetCatId = null) {
    const presetCat = presetCatId ? state.jenisBerkas.find((c) => Number(c.id) === Number(presetCatId)) : null;
    document.getElementById('crud-arsip-id').value = '';
    document.getElementById('arsip-crud-title').textContent = presetCat
      ? `Tambah Arsip - ${presetCat.nama_berkas}`
      : 'Tambah Arsip Baru (Langsung APPROVED)';
    document.getElementById('crud-create-cat-wrap').classList.toggle('hidden', Boolean(presetCat));
    document.getElementById('crud-ocr-details').classList.add('hidden');
    document.getElementById('form-arsip-crud').reset();
    fillCrudLocationSelect(state.lokasi.boks[0]?.id || null);
    fillCrudCategorySelects(presetCatId);
    bindTypedInputs(document.getElementById('form-arsip-crud'));
    document.getElementById('modal-arsip-crud').classList.remove('hidden');
    refreshIcons();
  }

  async function openEditModal(id) {
    try {
      const res = await apiRequest(`/api/admin/arsip/${id}`);
      const it = res.item;
      document.getElementById('crud-arsip-id').value = String(it.id);
      document.getElementById('arsip-crud-title').textContent = `Edit Arsip #${it.id} (${it.nama_bagian} · ${it.nama_berkas})`;
      document.getElementById('crud-create-cat-wrap').classList.add('hidden');
      document.getElementById('crud-judul').value = it.judul_dokumen || '';
      document.getElementById('crud-nomor-dok').value = it.nomor_dokumen || '';
      document.getElementById('crud-nama').value = it.nama_nasabah_pihak || '';
      document.getElementById('crud-cif').value = it.nomor_cif || '';
      document.getElementById('crud-rekening').value = it.nomor_rekening || '';
      document.getElementById('crud-tanggal').value = isoToDateSlash(it.tanggal_dokumen || '');
      document.getElementById('crud-catatan').value = it.catatan_verifikasi || '';
      fillCrudLocationSelect(it.boks_id);
      renderCrudDynamicFields(it.jenis_berkas_id, it.data_field_json || {});
      bindTypedInputs(document.getElementById('form-arsip-crud'));

      document.getElementById('crud-ocr-details').classList.toggle('hidden', !it.raw_ocr_text);
      document.getElementById('crud-raw-ocr').textContent = it.raw_ocr_text || '';
      document.getElementById('modal-arsip-crud').classList.remove('hidden');
      refreshIcons();
    } catch (err) { toast(err.message, 'error'); }
  }

  function bindEvents() {
    document.getElementById('btn-reload-pending').addEventListener('click', loadPending);
    document.getElementById('verif-filter-bagian').addEventListener('change', loadPending);
    document.getElementById('verif-filter-kategori').addEventListener('change', loadPending);
    document.getElementById('search-form').addEventListener('submit', (e) => { e.preventDefault(); runSearch(); });
    document.getElementById('btn-crud-add-field').addEventListener('click', () => addCrudExtraRow());

    document.getElementById('form-arsip-crud').addEventListener('submit', async (e) => {
      e.preventDefault();
      const editId = document.getElementById('crud-arsip-id').value;
      const dyn = {};
      document.querySelectorAll('[data-crud-dyn]').forEach((inp) => { dyn[inp.dataset.crudDyn] = inp.value.trim(); });
      document.querySelectorAll('#crud-extra-fields > div').forEach((row) => {
        const k = row.querySelector('[data-extra-k]').value.trim();
        const v = row.querySelector('[data-extra-v]').value.trim();
        if (k) dyn[k] = v;
      });

      const isTemplateMode = document.getElementById('crud-generic-meta-wrap').classList.contains('hidden');
      const payload = {
        judul_dokumen: document.getElementById('crud-judul').value.trim(),
        boks_id: Number(document.getElementById('crud-boks').value),
        catatan_verifikasi: document.getElementById('crud-catatan').value.trim() || null,
        data_field_json: dyn,
      };

      if (!isTemplateMode) {
        const rawTanggal = document.getElementById('crud-tanggal').value.trim();
        const isoTanggal = rawTanggal ? dateSlashToIso(rawTanggal) : null;
        if (rawTanggal && !isoTanggal) {
          toast('Format Tanggal Dokumen tidak valid. Ketik DD/MM/YYYY atau pilih dari kalender.', 'error');
          return;
        }
        payload.nomor_dokumen = document.getElementById('crud-nomor-dok').value.trim() || null;
        payload.nama_nasabah_pihak = document.getElementById('crud-nama').value.trim() || null;
        payload.nomor_cif = document.getElementById('crud-cif').value.trim() || null;
        payload.nomor_rekening = document.getElementById('crud-rekening').value.trim() || null;
        payload.tanggal_dokumen = isoTanggal;
      }

      try {
        if (editId) {
          await apiRequest(`/api/admin/arsip/${editId}`, { method: 'PUT', body: payload });
          toast('Perubahan arsip berhasil disimpan.');
        } else {
          const bagVal = document.getElementById('crud-bagian').value;
          const catVal = document.getElementById('crud-kategori').value;
          payload.bagian_id = bagVal === '__custom__' ? null : Number(bagVal);
          payload.bagian_custom = bagVal === '__custom__' ? document.getElementById('crud-bagian-custom').value.trim() : null;
          payload.jenis_berkas_id = catVal === '__custom__' ? null : Number(catVal);
          payload.jenis_berkas_custom = catVal === '__custom__' ? document.getElementById('crud-kategori-custom').value.trim() : null;
          await apiRequest('/api/admin/arsip', { method: 'POST', body: payload });
          toast('Arsip baru berhasil ditambahkan (APPROVED).');
        }
        document.getElementById('modal-arsip-crud').classList.add('hidden');
        await onArsipChanged();
      } catch (err) { toast(err.message, 'error'); }
    });

    bindTypedInputs(document.getElementById('form-arsip-crud'));
  }

  return { loadPending, runSearch, openCreateModal, openEditModal, bindRowActions, bindEvents };
}
