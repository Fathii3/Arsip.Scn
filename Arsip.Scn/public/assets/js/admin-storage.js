import { apiRequest, downloadAdminFile } from './api.js';
import { toast, refreshIcons } from './ui.js';

// modul ganti penyimpanan (mysql / sqlite), import .sql, & backup
export function createStorageModule({ onStorageChanged }) {
  async function loadStatus() {
    try {
      const res = await apiRequest('/api/admin/storage');
      const fmt = (info, name) => info.ready
        ? `${name} · ${info.arsip} arsip · ${info.kategori} dokumen`
        : info.detail;
      document.getElementById('storage-mysql-meta').textContent = fmt(res.mysql, res.mysql_database);
      document.getElementById('storage-sqlite-meta').textContent = fmt(res.sqlite, res.sqlite_file);
      const pathEl = document.getElementById('storage-sqlite-path');
      if (pathEl && res.sqlite_path) pathEl.textContent = res.sqlite_path;

      document.querySelectorAll('input[name="storage_driver"]').forEach((r) => {
        r.checked = r.value === res.active_driver;
        r.closest('.storage-choice').classList.toggle('active', r.checked);
      });
    } catch (err) {
      toast(err.message, 'error');
    }
  }

  async function openModal() {
    document.getElementById('modal-storage').classList.remove('hidden');
    document.getElementById('storage-sql-file').value = '';
    refreshIcons();
    await loadStatus();
  }

  function bindEvents() {
    document.getElementById('btn-open-storage').addEventListener('click', openModal);

    document.querySelectorAll('input[name="storage_driver"]').forEach((r) => {
      r.addEventListener('change', () => {
        document.querySelectorAll('.storage-choice').forEach((c) => {
          c.classList.toggle('active', c.querySelector('input').checked);
        });
      });
    });

    document.getElementById('btn-storage-switch').addEventListener('click', async () => {
      const picked = document.querySelector('input[name="storage_driver"]:checked')?.value;
      if (!picked) return;
      const btn = document.getElementById('btn-storage-switch');
      btn.disabled = true;
      try {
        const res = await apiRequest('/api/admin/storage/switch', {
          method: 'POST',
          body: {
            driver: picked,
            sync_data: document.getElementById('storage-sync-check').checked,
          },
        });
        toast(res.message);
        await onStorageChanged();
        await loadStatus();
      } catch (err) {
        toast(err.message, 'error');
      } finally {
        btn.disabled = false;
      }
    });

    document.getElementById('btn-storage-import').addEventListener('click', async () => {
      const file = document.getElementById('storage-sql-file').files?.[0];
      if (!file) {
        toast('Pilih file .sql hasil export XAMPP terlebih dahulu.', 'warn');
        return;
      }
      const btn = document.getElementById('btn-storage-import');
      btn.disabled = true;
      try {
        const sqlContent = await file.text();
        const res = await apiRequest('/api/admin/storage/import-sql', {
          method: 'POST',
          body: {
            sql_content: sqlContent,
            switch_to_sqlite: document.getElementById('storage-import-switch').checked,
          },
        });
        toast(res.message);
        document.getElementById('storage-sql-file').value = '';
        await onStorageChanged();
        await loadStatus();
      } catch (err) {
        toast(err.message, 'error');
      } finally {
        btn.disabled = false;
      }
    });

    document.getElementById('btn-storage-backup').addEventListener('click', async () => {
      const btn = document.getElementById('btn-storage-backup');
      btn.disabled = true;
      try {
        const res = await apiRequest('/api/admin/storage/backup', { method: 'POST' });
        toast(res.message);
      } catch (err) {
        toast(err.message, 'error');
      } finally {
        btn.disabled = false;
      }
    });

    document.getElementById('btn-storage-export-sql').addEventListener('click', async () => {
      const btn = document.getElementById('btn-storage-export-sql');
      btn.disabled = true;
      try {
        const filename = await downloadAdminFile('/api/admin/storage/export-mysql-sql', 'arsip_untuk_xampp.sql');
        if (filename) toast(`File ${filename} berhasil diunduh.`);
      } catch (err) {
        toast(err.message, 'error');
      } finally {
        btn.disabled = false;
      }
    });
  }

  return { openModal, loadStatus, bindEvents };
}
