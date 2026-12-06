export const DEVICE_TOKEN_KEY = 'arsip_device_token';
export const DEVICE_INFO_KEY = 'arsip_device_info';

function getCsrfToken() {
  return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

export async function apiRequest(url, { method = 'GET', body = null, mode = 'admin' } = {}) {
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

  const res = await fetch(url, {
    method,
    headers,
    credentials: mode === 'admin' ? 'same-origin' : 'omit',
    body: body !== null ? JSON.stringify(body) : undefined,
  });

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
