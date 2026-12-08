export function escapeHtml(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

export function toast(message, type = 'success') {
  let stack = document.getElementById('toast-stack');
  if (!stack) {
    stack = document.createElement('div');
    stack.id = 'toast-stack';
    stack.className = 'toast-stack';
    document.body.appendChild(stack);
  }
  const el = document.createElement('div');
  el.className = `toast ${type === 'error' ? 'toast-error' : type === 'warn' ? 'toast-warn' : ''}`;
  el.textContent = message;
  stack.appendChild(el);
  setTimeout(() => el.remove(), 3600);
}

export function refreshIcons() {
  if (window.lucide && typeof window.lucide.createIcons === 'function') {
    window.lucide.createIcons();
  }
}

export function formatTime(iso) {
  if (!iso) return '-';
  const s = String(iso).trim();
  const normalized = /(?:Z|[+-]\d{2}:?\d{2})$/i.test(s)
    ? s
    : s.replace(' ', 'T') + '+07:00';
  const d = new Date(normalized);
  if (Number.isNaN(d.getTime())) return s;
  const formatted = d.toLocaleString('id-ID', {
    timeZone: 'Asia/Jakarta',
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  });
  return `${formatted} WIB`;
}

export function formatNowWib() {
  const now = new Date();
  const datePart = now.toLocaleDateString('id-ID', {
    timeZone: 'Asia/Jakarta',
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  });
  const timePart = now.toLocaleTimeString('id-ID', {
    timeZone: 'Asia/Jakarta',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  });
  return `${datePart} · ${timePart} WIB`;
}

export function statusBadge(status) {
  const s = String(status || '').toUpperCase();
  const map = {
    CONNECTED: ['badge-connected', 'Terhubung'],
    WAITING_APPROVAL: ['badge-waiting', 'Menunggu Izin'],
    DISCONNECTED: ['badge-disconnected', 'Diputus'],
    BLOCKED: ['badge-blocked', 'Diblokir'],
    REJECTED: ['badge-rejected', 'Ditolak'],
    PENDING: ['badge-pending', 'Menunggu'],
    APPROVED: ['badge-approved', 'Disetujui'],
    DELETED: ['badge-danger', 'Dihapus'],
  };
  const [cls, label] = map[s] || ['badge-neutral', s];
  return `<span class="badge ${cls}">${escapeHtml(label)}</span>`;
}

// satu fungsi buat tutup semua modal (tombol X, klik luar, atau tekan Esc)
export function bindModalDismiss(onCloseById = {}) {
  const closeModal = (backdrop) => {
    if (!backdrop || backdrop.classList.contains('hidden')) return;
    backdrop.classList.add('hidden');
    if (backdrop.id && typeof onCloseById[backdrop.id] === 'function') {
      onCloseById[backdrop.id]();
    }
  };

  document.addEventListener('click', (e) => {
    const closeBtn = e.target.closest('[data-close-modal]');
    if (closeBtn) {
      const targetId = closeBtn.dataset.closeModal;
      closeModal(targetId ? document.getElementById(targetId) : closeBtn.closest('.modal-backdrop'));
      return;
    }
    if (e.target.classList.contains('modal-backdrop')) {
      closeModal(e.target);
    }
  });

  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    const open = Array.from(document.querySelectorAll('.modal-backdrop:not(.hidden)'));
    if (open.length) closeModal(open[open.length - 1]);
  });
}

export function formatRupiah(raw) {
  const digits = String(raw ?? '').replace(/\D+/g, '').replace(/^0+(?=\d)/, '');
  if (!digits) return '';
  return 'Rp ' + digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

const TERBILANG_SATUAN = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

function terbilangInt(n) {
  if (n < 12) return TERBILANG_SATUAN[n];
  if (n < 20) return `${terbilangInt(n - 10)} belas`;
  if (n < 100) return `${terbilangInt(Math.floor(n / 10))} puluh${n % 10 ? ' ' + terbilangInt(n % 10) : ''}`;
  if (n < 200) return `seratus${n % 100 ? ' ' + terbilangInt(n % 100) : ''}`;
  if (n < 1000) return `${terbilangInt(Math.floor(n / 100))} ratus${n % 100 ? ' ' + terbilangInt(n % 100) : ''}`;
  if (n < 2000) return `seribu${n % 1000 ? ' ' + terbilangInt(n % 1000) : ''}`;
  if (n < 1e6) return `${terbilangInt(Math.floor(n / 1000))} ribu${n % 1000 ? ' ' + terbilangInt(n % 1000) : ''}`;
  if (n < 1e9) return `${terbilangInt(Math.floor(n / 1e6))} juta${n % 1e6 ? ' ' + terbilangInt(n % 1e6) : ''}`;
  if (n < 1e12) return `${terbilangInt(Math.floor(n / 1e9))} miliar${n % 1e9 ? ' ' + terbilangInt(n % 1e9) : ''}`;
  if (n < 1e15) return `${terbilangInt(Math.floor(n / 1e12))} triliun${n % 1e12 ? ' ' + terbilangInt(n % 1e12) : ''}`;
  return '';
}

export function terbilangRupiah(raw) {
  const digits = String(raw ?? '').replace(/\D+/g, '');
  if (!digits) return '';
  if (digits.length > 15) return `${digits.length} digit (terlalu besar untuk terbilang)`;
  const num = Number(digits);
  if (num === 0) return 'Nol rupiah';
  const words = terbilangInt(num).trim();
  return words.charAt(0).toUpperCase() + words.slice(1) + ' rupiah';
}

export function isoToDateSlash(raw) {
  const s = String(raw ?? '').trim();
  const iso = s.match(/^(\d{4})-(\d{2})-(\d{2})$/);
  if (iso) return `${iso[3]}/${iso[2]}/${iso[1]}`;
  return formatDateSlash(s);
}

export function formatDateSlash(raw) {
  const d = String(raw ?? '').replace(/\D+/g, '').slice(0, 8);
  if (d.length <= 2) return d;
  if (d.length <= 4) return `${d.slice(0, 2)}/${d.slice(2)}`;
  return `${d.slice(0, 2)}/${d.slice(2, 4)}/${d.slice(4)}`;
}

export function dateSlashToIso(raw) {
  const s = String(raw ?? '').trim();
  const isoMatch = s.match(/^(\d{4})-(\d{2})-(\d{2})$/);
  const slashMatch = !isoMatch ? s.match(/^(\d{2})\/(\d{2})\/(\d{4})$/) : null;
  if (!isoMatch && !slashMatch) return '';
  const year = Number(isoMatch ? isoMatch[1] : slashMatch[3]);
  const month = Number(isoMatch ? isoMatch[2] : slashMatch[2]);
  const day = Number(isoMatch ? isoMatch[3] : slashMatch[1]);
  const d = new Date(year, month - 1, day);
  if (d.getFullYear() !== year || d.getMonth() !== month - 1 || d.getDate() !== day) return '';
  return `${String(year).padStart(4, '0')}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}

export function fieldTypeLabel(tipeData) {
  const map = {
    TEXT: 'Huruf (Besar/Kecil)',
    TEXT_UPPER: 'Huruf KAPITAL',
    ALPHANUMERIC: 'Huruf & Angka',
    NUMBER: 'Angka',
    CURRENCY: 'Rupiah',
    DATE: 'Tanggal',
    STATUS: 'Pilihan Status',
  };
  const key = String(tipeData || 'TEXT').toUpperCase();
  return map[key] || key;
}

export const BANK_STATUS_GROUPS = [
  {
    label: 'Transaksi (Teller / Operasional)',
    options: ['Berhasil', 'Dalam Proses', 'Tertunda', 'Gagal', 'Dibatalkan', 'Reversal'],
  },
  {
    label: 'Rekening & Nasabah (CS)',
    options: ['Aktif', 'Tidak Aktif', 'Dormant', 'Blokir', 'Tutup'],
  },
  {
    label: 'Pembiayaan & Kelengkapan Berkas',
    options: ['Lunas', 'Belum Lunas', 'Lengkap', 'Belum Lengkap'],
  },
];

export function isStatusField(namaField = '', labelField = '', tipeData = '') {
  if (String(tipeData || '').toUpperCase() === 'STATUS') return true;
  const key = String(namaField || '').trim().toLowerCase();
  const lbl = String(labelField || '').trim().toLowerCase();
  return key === 'status' || key === 'field_status' || key.startsWith('status_') || key.endsWith('_status') || lbl === 'status';
}

export function renderStatusSelectHtml({ id = '', dataAttr = '', tipeData = 'ALPHANUMERIC', rawValue = '', required = false } = {}) {
  const upper = String(tipeData || '').toUpperCase() === 'TEXT_UPPER';
  const norm = formatTypedValue(rawValue, tipeData).trim();
  let matched = false;

  const groupsHtml = BANK_STATUS_GROUPS.map((g) => {
    const opts = g.options.map((label) => {
      const val = upper ? label.toUpperCase() : label;
      const isSel = norm !== '' && val.toLowerCase() === norm.toLowerCase();
      if (isSel) matched = true;
      return `<option value="${escapeHtml(val)}" ${isSel ? 'selected' : ''}>${escapeHtml(label)}</option>`;
    }).join('');
    return `<optgroup label="${escapeHtml(g.label)}">${opts}</optgroup>`;
  }).join('');

  const customOpt = norm !== '' && !matched
    ? `<option value="${escapeHtml(norm)}" selected>${escapeHtml(norm)}</option>`
    : '';

  return `<div class="select-wrap"><select class="select" ${id ? `id="${escapeHtml(id)}"` : ''} ${dataAttr} ${required ? 'required' : ''}><option value="">-- Pilih Status --</option>${customOpt}${groupsHtml}</select><span class="select-chevron" aria-hidden="true"><i data-lucide="chevron-down"></i></span></div>`;
}

export function formatTypedValue(raw, tipeData) {
  const t = String(tipeData || 'TEXT').toUpperCase();
  if (t === 'TEXT') return String(raw ?? '').replace(/[^A-Za-z ]+/g, '');
  if (t === 'TEXT_UPPER') return String(raw ?? '').replace(/[^A-Za-z ]+/g, '').toUpperCase();
  if (t === 'ALPHANUMERIC') return String(raw ?? '').replace(/[^A-Za-z0-9 ]+/g, '');
  if (t === 'NUMBER') return String(raw ?? '').replace(/\D+/g, '');
  if (t === 'CURRENCY') return formatRupiah(raw);
  if (t === 'DATE') return isoToDateSlash(raw);
  if (t === 'STATUS') return String(raw ?? '').replace(/[^A-Za-z0-9 ]+/g, '').trim();
  return String(raw ?? '');
}

// atur atribut input & format nilai biar keyboard hp/laptop pas sama tipe kolomnya
export function typedInputAttrs(tipeData, rawValue = '') {
  const t = String(tipeData || 'TEXT').toUpperCase();
  const value = formatTypedValue(rawValue, t);
  if (t === 'TEXT_UPPER') {
    return { value, attrs: 'type="text" inputmode="text" autocapitalize="characters" placeholder="HANYA HURUF KAPITAL" data-field-type="TEXT_UPPER"' };
  }
  if (t === 'ALPHANUMERIC') {
    return { value, attrs: 'type="text" inputmode="text" placeholder="Huruf dan angka (tanpa simbol)" data-field-type="ALPHANUMERIC"' };
  }
  if (t === 'NUMBER') {
    return { value, attrs: 'type="text" inputmode="numeric" pattern="[0-9]*" autocomplete="off" placeholder="Hanya angka (0-9)" data-field-type="NUMBER"' };
  }
  if (t === 'CURRENCY') {
    return { value, attrs: 'type="text" inputmode="numeric" autocomplete="off" placeholder="Rp 0" data-field-type="CURRENCY"' };
  }
  if (t === 'DATE') {
    return { value, attrs: 'type="text" inputmode="numeric" maxlength="10" autocomplete="off" placeholder="DD/MM/YYYY (ketik angka atau klik kalender)" data-field-type="DATE"' };
  }
  return { value, attrs: 'type="text" inputmode="text" placeholder="Hanya huruf (besar/kecil)" data-field-type="TEXT"' };
}

function ensureHintEl(inp) {
  const group = inp.closest('.field-group') || inp.parentElement;
  let hint = group.querySelector(`.field-hint[data-hint-for="${inp.dataset.hintId}"]`);
  if (!hint) {
    hint = document.createElement('div');
    hint.className = 'field-hint tabular';
    hint.dataset.hintFor = inp.dataset.hintId;
    group.appendChild(hint);
  }
  return hint;
}

// pasang filter ketik langsung, hitung jumlah angka, terbilang rupiah, & tombol kalender
export function bindTypedInputs(container) {
  if (!container) return;
  let needIcons = false;

  container.querySelectorAll('[data-field-type]').forEach((inp, idx) => {
    if (inp.dataset.typedBound) {
      inp.dispatchEvent(new Event('arsip-sync-hint'));
      return;
    }
    inp.dataset.typedBound = '1';
    inp.dataset.hintId = inp.id || `typed_${Date.now()}_${idx}`;
    const t = String(inp.dataset.fieldType || 'TEXT').toUpperCase();

    const textRules = {
      TEXT: [(v) => v.replace(/[^A-Za-z ]+/g, ''), 'Hanya huruf (besar/kecil), tanpa angka/simbol'],
      TEXT_UPPER: [(v) => v.replace(/[^A-Za-z ]+/g, '').toUpperCase(), 'Hanya huruf KAPITAL, tanpa angka/simbol'],
      ALPHANUMERIC: [(v) => v.replace(/[^A-Za-z0-9 ]+/g, ''), 'Huruf & angka, tanpa simbol'],
    };

    if (textRules[t]) {
      const [cleanFn, hintText] = textRules[t];
      const hint = ensureHintEl(inp);
      const sync = () => {
        const raw = inp.value;
        const cleaned = cleanFn(raw);
        if (raw !== cleaned) {
          const pos = inp.selectionStart;
          inp.value = cleaned;
          if (typeof pos === 'number') {
            const nextPos = cleanFn(raw.slice(0, pos)).length;
            inp.setSelectionRange(nextPos, nextPos);
          }
        }
        hint.textContent = hintText;
      };
      inp.addEventListener('input', sync);
      inp.addEventListener('arsip-sync-hint', sync);
      sync();
    } else if (t === 'NUMBER') {
      const hint = ensureHintEl(inp);
      const sync = () => {
        const clean = inp.value.replace(/\D+/g, '');
        if (inp.value !== clean) inp.value = clean;
        hint.textContent = clean.length ? `${clean.length} angka` : '0 angka';
      };
      inp.addEventListener('input', sync);
      inp.addEventListener('arsip-sync-hint', sync);
      sync();
    } else if (t === 'CURRENCY') {
      const hint = ensureHintEl(inp);
      const sync = () => {
        const raw = inp.value;
        const pos = inp.selectionStart;
        const digitsBefore = typeof pos === 'number'
          ? raw.slice(0, pos).replace(/\D+/g, '').length
          : null;
        const formatted = formatRupiah(raw);
        if (raw !== formatted) {
          inp.value = formatted;
          if (digitsBefore !== null && document.activeElement === inp) {
            // jaga posisi kursor tetap sesuai jumlah digit meski titik ribuan berubah
            let seen = 0;
            let nextPos = formatted.length;
            for (let i = 0; i < formatted.length; i++) {
              if (/\d/.test(formatted[i])) seen++;
              if (seen >= digitsBefore && digitsBefore > 0) {
                nextPos = i + 1;
                break;
              }
            }
            if (digitsBefore === 0 && formatted) nextPos = 3;
            inp.setSelectionRange(nextPos, nextPos);
          }
        }
        hint.textContent = terbilangRupiah(formatted) || 'Otomatis pakai titik ribuan (contoh: Rp 20.000)';
      };
      inp.addEventListener('keydown', (e) => {
        if (e.key === 'Backspace' && inp.selectionStart === inp.selectionEnd && inp.selectionStart > 0) {
          if (inp.value[inp.selectionStart - 1] === '.') {
            e.preventDefault();
            const cut = inp.selectionStart - 2;
            if (cut >= 0) {
              inp.value = inp.value.slice(0, cut) + inp.value.slice(inp.selectionStart);
              inp.setSelectionRange(cut, cut);
              sync();
            }
          }
        }
      });
      inp.addEventListener('input', sync);
      inp.addEventListener('arsip-sync-hint', sync);
      sync();
    } else if (t === 'DATE') {
      const hint = ensureHintEl(inp);
      const wrap = document.createElement('div');
      wrap.className = 'date-combo';
      inp.parentNode.insertBefore(wrap, inp);
      wrap.appendChild(inp);

      const pickerBtn = document.createElement('span');
      pickerBtn.className = 'date-picker-btn';
      pickerBtn.title = 'Pilih dari kalender';
      pickerBtn.innerHTML = '<i data-lucide="calendar"></i><input type="date" class="date-native-overlay" aria-label="Pilih tanggal kalender">';
      wrap.appendChild(pickerBtn);
      needIcons = true;

      const nativeDate = pickerBtn.querySelector('.date-native-overlay');
      const updateDateHint = (iso) => {
        const invalidComplete = inp.value.length === 10 && !iso;
        hint.classList.toggle('is-error', invalidComplete);
        hint.textContent = iso
          ? 'Format sesuai (DD/MM/YYYY)'
          : invalidComplete
            ? 'Tanggal tidak valid, cek hari/bulan'
            : 'Ketik 8 angka (otomatis /) atau klik ikon kalender';
      };
      const syncTextToPicker = () => {
        const formatted = isoToDateSlash(inp.value);
        if (inp.value !== formatted) inp.value = formatted;
        const iso = dateSlashToIso(inp.value);
        nativeDate.value = iso || '';
        updateDateHint(iso);
      };

      inp.addEventListener('input', () => {
        const formatted = formatDateSlash(inp.value);
        if (inp.value !== formatted) inp.value = formatted;
        const iso = dateSlashToIso(inp.value);
        nativeDate.value = iso || '';
        updateDateHint(iso);
      });
      nativeDate.addEventListener('change', () => {
        if (nativeDate.value) {
          inp.value = isoToDateSlash(nativeDate.value);
          updateDateHint(nativeDate.value);
        }
      });
      inp.addEventListener('arsip-sync-hint', syncTextToPicker);
      syncTextToPicker();
    }
  });

  if (needIcons) refreshIcons();
}
