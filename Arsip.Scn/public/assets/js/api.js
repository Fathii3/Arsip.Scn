export const DEVICE_TOKEN_KEY = 'arsip_device_token';
export const DEVICE_INFO_KEY = 'arsip_device_info';

function getCsrfToken() {
  return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

export async function apiRequest(url, { method = 'GET', body = null, mode = 'admin', timeoutMs = 0, signal = null } = {}) {
  const headers = {
    'Accept': 'application/json',
    'ngrok-skip-browser-warning': 'true',
  };

  if (body !== null) {
    headers['Content-Type'] = 'application/json';
  }

  if (mode === 'admin') {
    const csrf = getCsrfToken();
    if (csrf) headers['X-CSRF-TOKEN'] = csrf;
  } else if (mode === 'scanner') {
    const token = localStorage.getItem(DEVICE_TOKEN_KEY);
    if (token) headers['X-Device-Token'] = token;
  }

  const ctrl = (timeoutMs > 0 || signal) ? new AbortController() : null;
  let timedOut = false;
  let timer = null;
  const onAbort = () => ctrl?.abort();
  if (ctrl) {
    if (signal) {
      if (signal.aborted) ctrl.abort();
      else signal.addEventListener('abort', onAbort, { once: true });
    }
    if (timeoutMs > 0) {
      timer = setTimeout(() => {
        timedOut = true;
        ctrl.abort();
      }, timeoutMs);
    }
  }

  let res;
  try {
    res = await fetch(url, {
      method,
      headers,
      credentials: mode === 'admin' ? 'same-origin' : 'omit',
      body: body !== null ? JSON.stringify(body) : undefined,
      signal: ctrl?.signal,
    });
  } catch (e) {
    if (e?.name === 'AbortError') {
      const err = new Error(timedOut
        ? 'Koneksi ke server laptop terlalu lama. Ketuk refresh untuk coba lagi.'
        : 'Permintaan dibatalkan.');
      err.code = timedOut ? 'TIMEOUT' : 'ABORTED';
      throw err;
    }
    throw e;
  } finally {
    if (timer) clearTimeout(timer);
    if (signal) signal.removeEventListener('abort', onAbort);
  }

  const data = await res.json().catch(() => ({
    ok: false,
    message: `Gagal membaca respons server (${res.status}).`,
    code: 'PARSE_ERROR',
  }));

  if (!res.ok || data.ok === false) {
    const err = new Error(data.message || `Permintaan gagal (${res.status}).`);
    err.status = res.status;
    err.code = data.code || 'API_ERROR';
    err.payload = data;
    throw err;
  }

  return data;
}

// unduh file dari endpoint admin (cek sesi 401 biar gak lempar ke halaman JSON mentah)
export async function downloadAdminFile(url, fallbackName) {
  const res = await fetch(url, {
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
  });
  if (res.status === 401) {
    window.location.href = '/admin/login';
    return null;
  }
  if (!res.ok) {
    const data = await res.json().catch(() => ({}));
    throw new Error(data.message || `Gagal mengunduh file (${res.status}).`);
  }
  const disp = res.headers.get('Content-Disposition') || '';
  const match = disp.match(/filename="?([^"]+)"?/i);
  const filename = match ? match[1] : fallbackName;
  const blobUrl = URL.createObjectURL(await res.blob());
  const a = document.createElement('a');
  a.href = blobUrl;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  URL.revokeObjectURL(blobUrl);
  return filename;
}
