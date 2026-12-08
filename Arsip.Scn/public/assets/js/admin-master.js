import { apiRequest, downloadAdminFile } from './api.js';
import { escapeHtml, toast, refreshIcons, formatTime, statusBadge, fieldTypeLabel, isoToDateSlash } from './ui.js';

const PRESET_GROUPS = [
  { title: 'Identitas Nasabah', keys: ['no_cif', 'no_rekening', 'nik', 'nama_nasabah', 'no_hp', 'alamat'] },
  { title: 'Transaksi & Nominal', keys: ['tanggal_dokumen', 'nominal', 'no_referensi', 'nama_penyetor', 'bank_tujuan', 'jenis_produk', 'field_status'] },
  { title: 'Pembiayaan & Akad', keys: ['no_akad', 'jenis_akad', 'plafon_pembiayaan', 'no_agunan'] },
  { title: 'Surat & Umum', keys: ['no_surat', 'perihal'] },
];

const QUICK_PRESETS = {
  cs: ['no_cif', 'no_rekening', 'nik', 'nama_nasabah', 'jenis_produk', 'tanggal_dokumen'],
  teller: ['no_rekening', 'nama_nasabah', 'nominal', 'nama_penyetor', 'no_referensi', 'tanggal_dokumen', 'field_status'],
  pembiayaan: ['no_akad', 'jenis_akad', 'no_cif', 'nama_nasabah', 'plafon_pembiayaan', 'no_agunan', 'tanggal_dokumen'],
  clear: [],
};

export function createMasterModule(state, { onMasterChanged, onOpenCreateArsip, onBindArsipRowActions }) {
  const nav = { bagianId: null, catId: null, status: '', q: '' };
  let editingCatId = null;

  function renderAll() {
    renderExplorer();
    renderLokasi();
    renderPresets();
    refreshIcons();
  }

  function renderGroupedChecklist(container, selectedNames = new Set(), summaryNames = null) {
    const used = new Set();
    const isShown = (name) => (summaryNames === null || !selectedNames.has(name) ? true : summaryNames.has(name));
    const groupsHtml = PRESET_GROUPS.map((g) => {
      const items = state.presets.filter((p) => g.keys.includes(p.nama_field));
      items.forEach((p) => used.add(p.nama_field));
      if (!items.length) return '';
      return `
        <div class="preset-group-title">${escapeHtml(g.title)}</div>
        <div class="checklist-grid">${items.map((p) => checkTileHtml(p, selectedNames.has(p.nama_field), isShown(p.nama_field))).join('')}</div>
      `;
    }).join('');

    const others = state.presets.filter((p) => !used.has(p.nama_field));
    const othersHtml = others.length ? `
      <div class="preset-group-title">Kolom Tambahan Anda</div>
      <div class="checklist-grid">${others.map((p) => checkTileHtml(p, selectedNames.has(p.nama_field), isShown(p.nama_field))).join('')}</div>
    ` : '';

    container.innerHTML = groupsHtml + othersHtml || '<p class="text-meta">Belum ada template kolom.</p>';
    container.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
      cb.addEventListener('change', () => cb.closest('.check-tile').classList.toggle('checked', cb.checked));
    });
    container.querySelectorAll('.summary-toggle').forEach((btn) => {
      btn.addEventListener('click', () => {
        const next = !btn.classList.contains('is-on');
        btn.classList.toggle('is-on', next);
        btn.setAttribute('aria-pressed', String(next));
        btn.innerHTML = `<i data-lucide="${next ? 'eye' : 'eye-off'}"></i><span>${next ? 'Tampil di luar' : 'Di dalam saja'}</span>`;
        refreshIcons();
      });
    });
    refreshIcons();
  }

  function checkTileHtml(p, checked, showInSummary) {
    return `
      <div class="check-tile ${checked ? 'checked' : ''}">
        <label class="check-tile-main">
          <input type="checkbox" value="${p.id}" data-field-name="${escapeHtml(p.nama_field)}" ${checked ? 'checked' : ''}>
          <div>
            <div class="check-tile-label">${escapeHtml(p.label_field)}</div>
            <div class="check-tile-meta">${escapeHtml(fieldTypeLabel(p.tipe_data))}</div>
          </div>
        </label>
        <button type="button" class="summary-toggle ${showInSummary ? 'is-on' : ''}" data-summary-id="${p.id}" aria-pressed="${showInSummary ? 'true' : 'false'}" title="Tampilkan kolom ini di daftar luar (Cari Arsip)">
          <i data-lucide="${showInSummary ? 'eye' : 'eye-off'}"></i>
          <span>${showInSummary ? 'Tampil di luar' : 'Di dalam saja'}</span>
        </button>
      </div>
    `;
  }

  function collectChecklistSelection(containerSelector) {
    const presetIds = [];
    const summaryIds = [];
    document.querySelectorAll(`${containerSelector} .check-tile`).forEach((tile) => {
      const cb = tile.querySelector('input[type="checkbox"]');
      if (!cb || !cb.checked) return;
      const id = Number(cb.value);
      presetIds.push(id);
      if (tile.querySelector('.summary-toggle.is-on')) summaryIds.push(id);
    });
    return { presetIds, summaryIds };
  }

  // arsip bagian: tampilan folder 3 level (bagian -> dokumen -> tabel)
  async function renderExplorer() {
    const el = document.getElementById('explorer-container');
    if (!el) return;

    // cek dulu id yang dipilih masih ada atau udah kehapus
    const bag = state.bagian.find((b) => b.id === nav.bagianId) || null;
    if (!bag) { nav.bagianId = null; nav.catId = null; }
    const cat = bag ? (state.jenisBerkas.find((c) => c.id === nav.catId && c.bagian_id === bag.id) || null) : null;
    if (!cat) nav.catId = null;

    if (!bag) {
      renderLevelBagian(el);
    } else if (!cat) {
      renderLevelDokumen(el, bag);
    } else {
      await renderLevelTabel(el, bag, cat);
    }
    refreshIcons();
  }

  function renderLevelBagian(el) {
    const cards = state.bagian.map((b) => {
      const cats = state.jenisBerkas.filter((c) => c.bagian_id === b.id);
      const totalArsip = cats.reduce((s, c) => s + Number(c.jumlah_arsip || 0), 0);
      return `
        <div class="folder-card" data-open-bagian="${b.id}">
          <div class="folder-card-top">
            <span class="folder-icon-lg"><i data-lucide="${escapeHtml(b.ikon_nama || 'folder')}"></i></span>
            <button type="button" class="btn btn-outline btn-icon" data-del-bagian="${b.id}" title="Hapus Bagian">
              <i data-lucide="trash-2"></i>
            </button>
          </div>
          <div>
            <h3 class="folder-title">${escapeHtml(b.nama_bagian)}</h3>
            <div class="folder-sub">${escapeHtml(b.kode_bagian)}</div>
          </div>
          <div class="folder-footer">
            <span class="badge badge-tosca tabular">${cats.length} jenis dokumen</span>
            <span class="badge badge-neutral tabular">${totalArsip} arsip</span>
          </div>
        </div>
      `;
    }).join('');

    el.innerHTML = `
      <div class="crumb-bar">
        <div>
          <h3 class="section-title">Map Bagian Arsip</h3>
          <div class="text-meta">Pilih salah satu bagian untuk membuka atau menambahkan jenis dokumennya.</div>
        </div>
      </div>
      <div class="folder-grid">
        ${cards}
        <div class="folder-card folder-card-add" id="card-add-bagian">
          <span class="folder-icon-lg"><i data-lucide="plus"></i></span>
          <strong>Tambah Bagian Baru</strong>
          <span class="folder-sub">Mis: Customer Service, Teller, Pembiayaan</span>
        </div>
      </div>
    `;

    const openModal = () => {
      document.getElementById('form-new-bagian').reset();
      document.getElementById('modal-new-bagian').classList.remove('hidden');
      document.getElementById('nb-nama').focus();
    };
    el.querySelector('#card-add-bagian').addEventListener('click', openModal);

    el.querySelectorAll('[data-open-bagian]').forEach((card) => {
      card.addEventListener('click', (e) => {
        if (e.target.closest('[data-del-bagian]')) return;
        nav.bagianId = Number(card.dataset.openBagian);
        nav.catId = null;
        renderExplorer();
      });
    });

    el.querySelectorAll('[data-del-bagian]').forEach((btn) => {
      btn.addEventListener('click', async (e) => {
        e.stopPropagation();
        if (!confirm('Hapus bagian ini? (Hanya bisa jika belum punya dokumen)')) return;
        try {
          await apiRequest(`/api/admin/master/bagian/${btn.dataset.delBagian}`, { method: 'DELETE' });
          toast('Bagian dihapus.');
          await onMasterChanged();
        } catch (err) { toast(err.message, 'error'); }
      });
    });
  }

  function renderLevelDokumen(el, bag) {
    const cats = state.jenisBerkas.filter((c) => c.bagian_id === bag.id);
    const cards = cats.map((c) => `
      <div class="folder-card" data-open-cat="${c.id}">
        <div class="folder-card-top">
          <span class="folder-icon-lg"><i data-lucide="file-spreadsheet"></i></span>
          <div class="row">
            <button type="button" class="btn btn-outline btn-icon" data-edit-cat-fields="${c.id}" title="Ubah Ceklis Kolom" aria-label="Ubah Ceklis Kolom">
              <i data-lucide="sliders-horizontal"></i>
            </button>
            <button type="button" class="btn btn-outline btn-icon" data-del-cat="${c.id}" title="Hapus Dokumen" aria-label="Hapus Dokumen">
              <i data-lucide="trash-2"></i>
            </button>
          </div>
        </div>
        <div>
          <h3 class="folder-title">${escapeHtml(c.nama_berkas)}</h3>
          <div class="folder-sub tabular">${c.fields.length} kolom isian formulir</div>
        </div>
        <div class="row row-wrap">
          ${c.fields.slice(0, 4).map((f) => `<span class="badge badge-neutral">${escapeHtml(f.label_field)}</span>`).join('')}
          ${c.fields.length > 4 ? `<span class="badge badge-neutral">+${c.fields.length - 4} kolom</span>` : ''}
        </div>
        <div class="folder-footer">
          <span class="badge badge-tosca tabular">${c.jumlah_arsip} arsip</span>
          <span class="folder-open-cue">Buka Tabel ›</span>
        </div>
      </div>
    `).join('');

    el.innerHTML = `
      <div class="crumb-bar">
        <div class="crumb-trail">
          <button type="button" class="crumb-link" id="crumb-home">Semua Bagian</button>
          <span class="crumb-sep">›</span>
          <span>${escapeHtml(bag.nama_bagian)}</span>
        </div>
      </div>

      <div class="folder-grid">
        ${cards}
        <div class="folder-card folder-card-add" id="card-add-dok">
          <span class="folder-icon-lg"><i data-lucide="plus"></i></span>
          <strong>Buat Dokumen Baru</strong>
          <span class="folder-sub">Ceklis kolom formulir bank, tabel arsip otomatis dibuat</span>
        </div>
      </div>
    `;

    el.querySelector('#crumb-home').addEventListener('click', () => {
      nav.bagianId = null;
      nav.catId = null;
      renderExplorer();
    });

    el.querySelector('#card-add-dok').addEventListener('click', () => openNewDokumenModal(bag));

    el.querySelectorAll('[data-open-cat]').forEach((card) => {
      card.addEventListener('click', (e) => {
        if (e.target.closest('button')) return;
        nav.catId = Number(card.dataset.openCat);
        nav.status = '';
        nav.q = '';
        renderExplorer();
      });
    });

    el.querySelectorAll('[data-edit-cat-fields]').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        openEditFieldsModal(Number(btn.dataset.editCatFields));
      });
    });

    el.querySelectorAll('[data-del-cat]').forEach((btn) => {
      btn.addEventListener('click', async (e) => {
        e.stopPropagation();
        if (!confirm('Hapus jenis dokumen ini beserta tabel fisiknya yang masih kosong?')) return;
        try {
          await apiRequest(`/api/admin/master/jenis-berkas/${btn.dataset.delCat}`, { method: 'DELETE' });
          toast('Jenis dokumen dihapus.');
          await onMasterChanged();
        } catch (err) { toast(err.message, 'error'); }
      });
    });
  }

  async function renderLevelTabel(el, bag, cat) {
    el.innerHTML = `
      <div class="crumb-bar">
        <div class="crumb-trail">
          <button type="button" class="crumb-link" id="crumb-home">Semua Bagian</button>
          <span class="crumb-sep">›</span>
          <button type="button" class="crumb-link" id="crumb-bagian">${escapeHtml(bag.nama_bagian)}</button>
          <span class="crumb-sep">›</span>
          <span>${escapeHtml(cat.nama_berkas)}</span>
        </div>
        <div class="row row-wrap">
          <button type="button" class="btn btn-outline btn-sm" id="btn-lvl-fields">
            <i data-lucide="sliders-horizontal"></i><span>Ubah Kolom</span>
          </button>
          <button type="button" class="btn btn-outline btn-sm" id="btn-lvl-csv">
            <i data-lucide="download"></i><span>Export CSV</span>
          </button>
          <button type="button" class="btn btn-primary btn-sm" id="btn-lvl-add-data">
            <i data-lucide="plus"></i><span>Tambah Data</span>
          </button>
        </div>
      </div>

      <div class="card card-compact mb-md">
        <div class="toolbar-row mb-sm">
          <input class="input filter-search" id="lvl-q" type="search" value="${escapeHtml(nav.q)}" placeholder="Cari isi tabel ${escapeHtml(cat.nama_berkas)}...">
          <select class="select filter-select--sm" id="lvl-status" aria-label="Filter status">
            <option value="" ${nav.status === '' ? 'selected' : ''}>Semua Status</option>
            <option value="APPROVED" ${nav.status === 'APPROVED' ? 'selected' : ''}>Disetujui saja</option>
            <option value="PENDING" ${nav.status === 'PENDING' ? 'selected' : ''}>Menunggu saja</option>
          </select>
          <button type="button" class="btn btn-secondary btn-sm" id="btn-lvl-filter">Cari</button>
        </div>
        <div class="text-muted">
          Tabel SQL: <span class="code-chip">${escapeHtml(cat.nama_tabel_fisik)}</span> ·
          Kolom aktif: <strong class="tabular">${cat.fields.length}</strong>
        </div>
      </div>

      <div id="lvl-table-output"><div class="card"><div class="shimmer"></div></div></div>
    `;

    el.querySelector('#crumb-home').addEventListener('click', () => { nav.bagianId = null; nav.catId = null; renderExplorer(); });
    el.querySelector('#crumb-bagian').addEventListener('click', () => { nav.catId = null; renderExplorer(); });
    el.querySelector('#btn-lvl-fields').addEventListener('click', () => openEditFieldsModal(cat.id));
    el.querySelector('#btn-lvl-add-data').addEventListener('click', () => onOpenCreateArsip(cat.id));
    el.querySelector('#btn-lvl-csv').addEventListener('click', async () => {
      const p = new URLSearchParams({ export: 'csv' });
      if (nav.status) p.set('status', nav.status);
      if (nav.q) p.set('q', nav.q);
      try {
        const filename = await downloadAdminFile(`/api/admin/arsip/table/${cat.id}?${p}`, `${cat.nama_tabel_fisik || 'arsip'}.csv`);
        if (filename) toast(`File ${filename} berhasil diunduh.`);
      } catch (err) { toast(err.message, 'error'); }
    });

    const applyFilter = () => {
      nav.q = el.querySelector('#lvl-q').value.trim();
      nav.status = el.querySelector('#lvl-status').value;
      loadTableRows(cat.id, el.querySelector('#lvl-table-output'));
    };
    el.querySelector('#btn-lvl-filter').addEventListener('click', applyFilter);
    el.querySelector('#lvl-status').addEventListener('change', applyFilter);
    el.querySelector('#lvl-q').addEventListener('keydown', (e) => { if (e.key === 'Enter') applyFilter(); });

    await loadTableRows(cat.id, el.querySelector('#lvl-table-output'));
  }

  async function loadTableRows(catId, outEl) {
    const params = new URLSearchParams();
    if (nav.status) params.set('status', nav.status);
    if (nav.q) params.set('q', nav.q);
    try {
      const res = await apiRequest(`/api/admin/arsip/table/${catId}?${params}`);
      if (!res.rows.length) {
        outEl.innerHTML = '<div class="card empty-state"><p>Belum ada data arsip di dokumen ini. Scan dari HP atau klik <strong>+ Tambah Data</strong>.</p></div>';
        return;
      }
      const dynHeaders = res.columns.map((c) => `<th>${escapeHtml(c.label_field)}</th>`).join('');
      const rowsHtml = res.rows.map((row) => `
        <tr>
          <td class="tabular nowrap">#${row.arsip_id}</td>
          <td class="nowrap">${statusBadge(row.status)}</td>
          <td class="td-title">${escapeHtml(row.judul_dokumen)}</td>
          ${res.columns.map((c) => {
            const raw = row[c.nama_field];
            const val = raw && String(c.tipe_data || '').toUpperCase() === 'DATE' ? isoToDateSlash(String(raw)) : (raw ?? '-');
            return `<td class="td-cell tabular">${escapeHtml(val)}</td>`;
          }).join('')}
          <td class="nowrap"><span class="location-pill tabular">${escapeHtml(row.lokasi_fisik)}</span></td>
          <td class="tabular nowrap td-time">${formatTime(row.scanned_at)}</td>
          <td class="nowrap td-actions">
            <button class="btn btn-outline btn-sm" data-arsip-edit="${row.arsip_id}">Edit</button>
            <button class="btn btn-danger btn-sm" data-arsip-del="${row.arsip_id}">Hapus</button>
          </td>
        </tr>
      `).join('');

      outEl.innerHTML = `
        <div class="table-wrap table-wrap--scroll">
          <table class="data-table data-table--compact">
            <thead><tr><th>ID</th><th>Status</th><th>Judul</th>${dynHeaders}<th>Lokasi Fisik</th><th>Waktu</th><th>Aksi</th></tr></thead>
            <tbody>${rowsHtml}</tbody>
          </table>
        </div>
      `;
      onBindArsipRowActions(outEl);
    } catch (err) {
      toast(err.message, 'error');
      outEl.innerHTML = `<div class="card empty-state"><p>Gagal memuat tabel: ${escapeHtml(err.message || 'Coba lagi.')}</p></div>`;
    }
  }

  // modal bikin dokumen baru & edit ceklis kolom
  function openNewDokumenModal(bag) {
    document.getElementById('nd-bagian-id').value = String(bag.id);
    document.getElementById('nd-title').textContent = `Buat Dokumen Baru di ${bag.nama_bagian}`;
    document.getElementById('nd-nama').value = '';
    document.getElementById('nd-custom-rows').innerHTML = '';
    renderGroupedChecklist(document.getElementById('nd-checklist-groups'), new Set());
    document.getElementById('modal-new-dokumen').classList.remove('hidden');
    document.getElementById('nd-nama').focus();
    refreshIcons();
  }

  function openEditFieldsModal(catId) {
    const cat = state.jenisBerkas.find((c) => c.id === catId);
    if (!cat) return;
    editingCatId = catId;
    document.getElementById('edit-fields-title').textContent = `Edit Dokumen: ${cat.nama_berkas}`;
    document.getElementById('edit-fields-nama').value = cat.nama_berkas || '';
    const activeNames = new Set(cat.fields.map((f) => f.nama_field));
    const summaryNames = new Set(
      cat.fields.filter((f) => Number(f.show_in_summary ?? 1) === 1).map((f) => f.nama_field)
    );
    renderGroupedChecklist(document.getElementById('edit-fields-checklist'), activeNames, summaryNames);
    document.getElementById('modal-edit-fields').classList.remove('hidden');
  }

  // menu lokasi fisik & template kolom (2 tab)
  function renderLokasi() {
    const el = document.getElementById('mtab-lokasi');
    const lemariOpts = state.lokasi.lemari.map((l) => `<option value="${l.id}">${escapeHtml(l.kode_lemari)} - ${escapeHtml(l.nama_lemari)}</option>`).join('');
    const rakOpts = state.lokasi.rak.map((r) => `<option value="${r.id}">${escapeHtml(r.kode_lemari)} › ${escapeHtml(r.kode_rak)} - ${escapeHtml(r.nama_rak)}</option>`).join('');
    const boksRows = state.lokasi.boks.map((b) => `
      <tr>
        <td><span class="location-pill tabular">${escapeHtml(b.kode_lemari)} › ${escapeHtml(b.kode_rak)} › ${escapeHtml(b.kode_boks)}</span></td>
        <td><strong>${escapeHtml(b.nama_boks)}</strong><div class="text-muted">${escapeHtml(b.ruangan || '-')}</div></td>
        <td class="tabular">${b.kapasitas || '-'}</td>
        <td><button class="btn btn-danger btn-sm" data-del-boks="${b.id}">Hapus</button></td>
      </tr>
    `).join('');

    el.innerHTML = `
      <div class="location-forms-grid">
        <form class="card" id="form-lemari">
          <h4 class="section-title mb-md">Tambah Lemari</h4>
          <div class="field-group"><label class="field-label">Kode Lemari *</label><input class="input" name="kode_lemari" placeholder="L-02" required></div>
          <div class="field-group"><label class="field-label">Nama Lemari *</label><input class="input" name="nama_lemari" placeholder="Lemari CS" required></div>
          <div class="field-group"><label class="field-label">Ruangan</label><input class="input" name="ruangan" placeholder="Ruang Arsip Lt. 1"></div>
          <button class="btn btn-primary btn-sm" type="submit">Simpan Lemari</button>
        </form>
        <form class="card" id="form-rak">
          <h4 class="section-title mb-md">Tambah Rak</h4>
          <div class="field-group"><label class="field-label">Lemari *</label><select class="select" name="lemari_id" required>${lemariOpts}</select></div>
          <div class="field-group"><label class="field-label">Kode Rak *</label><input class="input" name="kode_rak" placeholder="R-02" required></div>
          <div class="field-group"><label class="field-label">Nama Rak *</label><input class="input" name="nama_rak" placeholder="Rak Tengah" required></div>
          <button class="btn btn-primary btn-sm" type="submit">Simpan Rak</button>
        </form>
        <form class="card" id="form-boks">
          <h4 class="section-title mb-md">Tambah Boks</h4>
          <div class="field-group"><label class="field-label">Rak *</label><select class="select" name="rak_id" required>${rakOpts}</select></div>
          <div class="field-group"><label class="field-label">Kode Boks *</label><input class="input" name="kode_boks" placeholder="B-02" required></div>
          <div class="field-group"><label class="field-label">Nama Boks *</label><input class="input" name="nama_boks" placeholder="Boks 2026 - 02" required></div>
          <button class="btn btn-primary btn-sm" type="submit">Simpan Boks</button>
        </form>
      </div>
      <div class="panel">
        <div class="panel-head">
          <h3 class="section-title">Daftar Alamat Boks Fisik (${state.lokasi.boks.length})</h3>
        </div>
        <div class="table-wrap">
          <table class="data-table">
            <thead><tr><th>Kode Lokasi</th><th>Nama Boks &amp; Ruangan</th><th>Kapasitas</th><th>Aksi</th></tr></thead>
            <tbody>${boksRows || '<tr><td colspan="4">Belum ada boks.</td></tr>'}</tbody>
          </table>
        </div>
      </div>
    `;

    const bindLoc = (id, url, msg) => {
      el.querySelector(id).addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
          await apiRequest(url, { method: 'POST', body: Object.fromEntries(new FormData(e.target).entries()) });
          toast(msg);
          await onMasterChanged();
        } catch (err) { toast(err.message, 'error'); }
      });
    };
    bindLoc('#form-lemari', '/api/admin/master/lemari', 'Lemari ditambahkan.');
    bindLoc('#form-rak', '/api/admin/master/rak', 'Rak ditambahkan.');
    bindLoc('#form-boks', '/api/admin/master/boks', 'Boks ditambahkan.');

    el.querySelectorAll('[data-del-boks]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        if (!confirm('Hapus boks ini?')) return;
        try {
          await apiRequest(`/api/admin/master/boks/${btn.dataset.delBoks}`, { method: 'DELETE' });
          toast('Boks dihapus.');
          await onMasterChanged();
        } catch (err) { toast(err.message, 'error'); }
      });
    });
  }

  function renderPresets() {
    const el = document.getElementById('mtab-presets');
    const rows = state.presets.map((p) => `
      <tr>
        <td><strong>${escapeHtml(p.label_field)}</strong><br><span class="code-chip">${escapeHtml(p.nama_field)}</span></td>
        <td><span class="badge badge-tosca">${escapeHtml(fieldTypeLabel(p.tipe_data))}</span></td>
        <td>${escapeHtml(p.kata_kunci_label || '-')}</td>
        <td class="nowrap">
          <button type="button" class="btn btn-outline btn-sm" data-edit-preset="${p.id}">Edit</button>
          <button type="button" class="btn btn-danger btn-sm" data-del-preset="${p.id}">Hapus</button>
        </td>
      </tr>
    `).join('');

    el.innerHTML = `
      <div class="builder-grid">
        <div class="card">
          <h3 class="section-title mb-sm" id="preset-form-title">Tambah Template Kolom Baru</h3>
          <p class="text-meta mb-md" id="preset-form-desc">Kolom yang ditambahkan di sini otomatis muncul sebagai pilihan ceklis saat membuat dokumen baru.</p>
          <form id="form-preset">
            <input type="hidden" name="edit_id" value="">
            <div class="field-group"><label class="field-label">Nama / Label Kolom *</label><input class="input" name="label_field" placeholder="Contoh: Nomor NPWP" required></div>
            <div class="form-grid-2">
              <div class="field-group">
                <label class="field-label">Tipe Data *</label>
                <select class="select" name="tipe_data">
                  <option value="TEXT">Huruf (Besar/Kecil)</option>
                  <option value="TEXT_UPPER">Huruf (KAPITAL SEMUA)</option>
                  <option value="ALPHANUMERIC">Huruf &amp; Angka (Tanpa Simbol)</option>
                  <option value="NUMBER">Angka (0-9)</option>
                  <option value="CURRENCY">Nominal Rupiah</option>
                  <option value="DATE">Tanggal (DD/MM/YYYY)</option>
                  <option value="STATUS">Pilihan Status (Dropdown Bank)</option>
                </select>
              </div>
              <div class="field-group"><label class="field-label">Kata Kunci OCR</label><input class="input" name="kata_kunci_label" placeholder="Mis: NPWP|No. NPWP"></div>
            </div>
            <div class="field-group"><label class="field-label">Regex OCR (Opsional)</label><input class="input" name="regex_pattern" placeholder="Kosongkan jika cukup kata kunci"></div>
            <div class="row">
              <button type="submit" class="btn btn-primary btn-sm" id="btn-preset-submit">Simpan Template Kolom</button>
              <button type="button" class="btn btn-outline btn-sm hidden" id="btn-preset-cancel">Batal Edit</button>
            </div>
          </form>
        </div>
        <div class="panel">
          <div class="panel-head">
            <h3 class="section-title">Template Kolom Siap Ceklis (${state.presets.length})</h3>
          </div>
          <div class="table-wrap">
            <table class="data-table">
              <thead><tr><th>Kolom</th><th>Tipe</th><th>Kata Kunci OCR</th><th>Aksi</th></tr></thead>
              <tbody>${rows}</tbody>
            </table>
          </div>
        </div>
      </div>
    `;

    const form = el.querySelector('#form-preset');
    const titleEl = el.querySelector('#preset-form-title');
    const descEl = el.querySelector('#preset-form-desc');
    const submitBtn = el.querySelector('#btn-preset-submit');
    const cancelBtn = el.querySelector('#btn-preset-cancel');

    const resetPresetForm = () => {
      form.reset();
      form.edit_id.value = '';
      titleEl.textContent = 'Tambah Template Kolom Baru';
      descEl.textContent = 'Kolom yang ditambahkan di sini otomatis muncul sebagai pilihan ceklis saat membuat dokumen baru.';
      submitBtn.textContent = 'Simpan Template Kolom';
      cancelBtn.classList.add('hidden');
    };

    cancelBtn.addEventListener('click', resetPresetForm);

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const body = Object.fromEntries(new FormData(form).entries());
      const editId = body.edit_id;
      delete body.edit_id;
      try {
        if (editId) {
          await apiRequest(`/api/admin/master/field-presets/${editId}`, { method: 'PUT', body });
          toast('Template kolom diperbarui.');
        } else {
          await apiRequest('/api/admin/master/field-presets', { method: 'POST', body });
          toast('Template kolom ditambahkan.');
        }
        resetPresetForm();
        await onMasterChanged();
      } catch (err) { toast(err.message, 'error'); }
    });

    el.querySelectorAll('[data-edit-preset]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const p = state.presets.find((x) => Number(x.id) === Number(btn.dataset.editPreset));
        if (!p) return;
        form.edit_id.value = String(p.id);
        form.label_field.value = p.label_field || '';
        form.tipe_data.value = p.tipe_data || 'TEXT';
        form.kata_kunci_label.value = p.kata_kunci_label || '';
        form.regex_pattern.value = p.regex_pattern || '';
        titleEl.textContent = `Edit Template Kolom (${p.nama_field})`;
        descEl.textContent = 'Perubahan label, tipe data, dan kata kunci OCR langsung tersinkron ke dokumen yang memakai kolom ini.';
        submitBtn.textContent = 'Simpan Perubahan';
        cancelBtn.classList.remove('hidden');
        form.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        form.label_field.focus();
      });
    });

    el.querySelectorAll('[data-del-preset]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        if (!confirm('Hapus template kolom ini?')) return;
        try {
          await apiRequest(`/api/admin/master/field-presets/${btn.dataset.delPreset}`, { method: 'DELETE' });
          toast('Template kolom dihapus.');
          await onMasterChanged();
        } catch (err) { toast(err.message, 'error'); }
      });
    });
  }

  // pasang event submit modal sekali aja (tutup modal udah diurus ui.js)
  const closeBagModal = () => document.getElementById('modal-new-bagian').classList.add('hidden');
  document.getElementById('form-new-bagian').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const res = await apiRequest('/api/admin/master/bagian', {
        method: 'POST',
        body: Object.fromEntries(new FormData(e.target).entries()),
      });
      toast('Bagian baru dibuat.');
      closeBagModal();
      nav.bagianId = res.bagian?.id || null;
      nav.catId = null;
      await onMasterChanged();
    } catch (err) { toast(err.message, 'error'); }
  });

  const closeDokModal = () => document.getElementById('modal-new-dokumen').classList.add('hidden');

  document.querySelectorAll('[data-quick-preset]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const picks = new Set(QUICK_PRESETS[btn.dataset.quickPreset] || []);
      document.querySelectorAll('#nd-checklist-groups input[type="checkbox"]').forEach((cb) => {
        cb.checked = picks.has(cb.dataset.fieldName);
        cb.closest('.check-tile').classList.toggle('checked', cb.checked);
      });
    });
  });

  document.getElementById('btn-nd-add-custom').addEventListener('click', () => {
    const wrap = document.getElementById('nd-custom-rows');
    const row = document.createElement('div');
    row.className = 'toolbar-row toolbar-row--flush';
    row.innerHTML = `
      <input class="input filter-search" data-cf="label" placeholder="Nama Kolom (mis: Nomor Polis)" required>
      <select class="select filter-select--sm" data-cf="tipe">
        <option value="TEXT">Huruf (Besar/Kecil)</option>
        <option value="TEXT_UPPER">Huruf (KAPITAL)</option>
        <option value="ALPHANUMERIC">Huruf &amp; Angka</option>
        <option value="NUMBER">Angka</option>
        <option value="CURRENCY">Rupiah</option>
        <option value="DATE">Tanggal</option>
        <option value="STATUS">Pilihan Status</option>
      </select>
      <input class="input filter-select--sm" data-cf="keyword" placeholder="Kata kunci OCR">
      <button type="button" class="btn btn-danger btn-icon" aria-label="Hapus kolom">×</button>
    `;
    row.querySelector('button').addEventListener('click', () => row.remove());
    wrap.appendChild(row);
  });

  document.getElementById('form-new-dokumen').addEventListener('submit', async (e) => {
    e.preventDefault();
    const { presetIds, summaryIds } = collectChecklistSelection('#nd-checklist-groups');
    const customFields = Array.from(document.getElementById('nd-custom-rows').children).map((row) => ({
      label_field: row.querySelector('[data-cf="label"]').value.trim(),
      tipe_data: row.querySelector('[data-cf="tipe"]').value,
      kata_kunci_label: row.querySelector('[data-cf="keyword"]').value.trim(),
      show_in_summary: true,
      save_to_preset: true,
    })).filter((x) => x.label_field !== '');

    try {
      const res = await apiRequest('/api/admin/master/jenis-berkas', {
        method: 'POST',
        body: {
          bagian_id: Number(document.getElementById('nd-bagian-id').value),
          nama_berkas: document.getElementById('nd-nama').value.trim(),
          field_preset_ids: presetIds,
          summary_preset_ids: summaryIds,
          custom_fields: customFields,
        },
      });
      toast(res.message);
      closeDokModal();
      await onMasterChanged();
    } catch (err) { toast(err.message, 'error'); }
  });

  const closeEdit = () => document.getElementById('modal-edit-fields').classList.add('hidden');
  document.getElementById('btn-save-edit-fields').addEventListener('click', async () => {
    if (!editingCatId) return;
    const namaInput = document.getElementById('edit-fields-nama');
    const namaBerkas = namaInput.value.trim();
    if (namaBerkas.length < 2) {
      toast('Judul dokumen minimal 2 karakter.', 'error');
      namaInput.focus();
      return;
    }
    const { presetIds, summaryIds } = collectChecklistSelection('#edit-fields-checklist');
    try {
      const res = await apiRequest(`/api/admin/master/jenis-berkas/${editingCatId}/fields`, {
        method: 'PUT',
        body: { nama_berkas: namaBerkas, field_preset_ids: presetIds, summary_preset_ids: summaryIds },
      });
      toast(res.message);
      closeEdit();
      await onMasterChanged();
    } catch (err) { toast(err.message, 'error'); }
  });

  function openBagian(bagianId) {
    nav.bagianId = Number(bagianId) || null;
    nav.catId = null;
    renderExplorer();
  }

  function openDokumen(bagianId, catId) {
    nav.bagianId = Number(bagianId) || null;
    nav.catId = Number(catId) || null;
    nav.status = '';
    nav.q = '';
    renderExplorer();
  }

  return { renderAll, renderExplorer, openBagian, openDokumen };
}
