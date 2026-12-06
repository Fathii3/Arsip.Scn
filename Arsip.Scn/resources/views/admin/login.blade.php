@extends('layouts.admin')
@section('title', 'Masuk Admin - ArsipScan')

@section('content')
<main class="login-shell">
  <section class="login-card" id="login-card" aria-busy="false">
    <div class="login-progress" aria-hidden="true">
      <span class="login-progress-bar"></span>
    </div>

    <div class="login-brand">
      <img src="/assets/img/logo-arsip.svg" alt="Logo ArsipScan">
      <div>
        <h1>ArsipScan</h1>
        <span>Panel Operasional Arsip Lokal</span>
      </div>
    </div>

    <form id="login-form" autocomplete="on">
      <div class="field-group">
        <label class="field-label" for="username">Username Admin</label>
        <input class="input" id="username" name="username" type="text" autocomplete="username" placeholder="Masukkan username" required autofocus>
      </div>
      <div class="field-group">
        <label class="field-label" for="password">Password</label>
        <input class="input" id="password" name="password" type="password" autocomplete="current-password" placeholder="Masukkan password" required>
      </div>
      <p id="login-error" class="login-error hidden" role="alert"></p>
      <button type="submit" id="btn-login" class="btn btn-primary w-full">
        <span class="btn-state-icon" id="btn-login-icon" aria-hidden="true">
          <i data-lucide="log-in"></i>
        </span>
        <span id="btn-login-label">Masuk Dashboard</span>
      </button>
    </form>

    <div class="login-footer tabular" id="login-footer" aria-live="polite"></div>
  </section>
</main>
@endsection

@push('scripts')
<script type="module">
  import { apiRequest } from '/assets/js/api.js';
  import { refreshIcons, formatNowWib } from '/assets/js/ui.js';

  const card = document.getElementById('login-card');
  const form = document.getElementById('login-form');
  const errEl = document.getElementById('login-error');
  const btn = document.getElementById('btn-login');
  const btnIcon = document.getElementById('btn-login-icon');
  const btnLabel = document.getElementById('btn-login-label');
  const footer = document.getElementById('login-footer');

  const setIdleFooter = () => {
    if (footer) footer.textContent = formatNowWib();
  };

  function setAuthState(mode, message = '') {
    const busy = mode === 'loading' || mode === 'verified';
    card.setAttribute('aria-busy', String(busy));
    card.classList.toggle('is-loading', mode === 'loading');
    card.classList.toggle('is-verified', mode === 'verified');
    btn.classList.toggle('is-verified', mode === 'verified');
    btn.disabled = busy;
    form.username.readOnly = busy;
    form.password.readOnly = busy;

    if (mode === 'loading') {
      btnIcon.innerHTML = '<span class="btn-spinner"></span>';
      btnLabel.textContent = 'Memeriksa akun...';
      return;
    }

    if (mode === 'verified') {
      btnIcon.innerHTML = '<i data-lucide="check"></i>';
      btnLabel.textContent = 'Berhasil masuk';
      footer.textContent = message;
      footer.classList.add('is-verified');
      refreshIcons();
      return;
    }

    btnIcon.innerHTML = '<i data-lucide="log-in"></i>';
    btnLabel.textContent = 'Masuk Dashboard';
    footer.classList.remove('is-verified');
    setIdleFooter();
    refreshIcons();
  }

  window.addEventListener('DOMContentLoaded', () => {
    refreshIcons();
    setIdleFooter();
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (btn.disabled) return;

    errEl.classList.add('hidden');
    setAuthState('loading');

    try {
      const res = await apiRequest('/api/admin/login', {
        method: 'POST',
        body: {
          username: form.username.value.trim(),
          password: form.password.value,
        },
      });

      const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      const adminName = res.admin?.nama_lengkap || 'Admin';
      setAuthState('verified', `Masuk sebagai ${adminName}`);

      setTimeout(() => {
        card.classList.add('is-exiting');
        setTimeout(() => { window.location.replace('/admin'); }, reduced ? 40 : 160);
      }, reduced ? 50 : 200);
    } catch (err) {
      setAuthState('idle');
      errEl.textContent = err.message;
      errEl.classList.remove('hidden');
      card.classList.remove('is-shaking');
      void card.offsetWidth;
      card.classList.add('is-shaking');
      form.password.focus();
      form.password.select();
    }
  });
</script>
@endpush
