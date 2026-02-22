// assets/js/admin.js — Shared admin utilities

// ─── MODAL ───────────────────────────────────────────────
function openModal(id)  { document.getElementById(id)?.classList.add('open'); }
function closeModal(id) { document.getElementById(id)?.classList.remove('open'); }

// Close modal on overlay click
document.addEventListener('click', e => {
  if (e.target.classList.contains('modal-overlay')) {
    e.target.classList.remove('open');
  }
});

// ─── THEME ────────────────────────────────────────────────
function toggleTheme() {
  const html = document.documentElement;
  const next = html.dataset.theme === 'dark' ? 'light' : 'dark';
  html.dataset.theme = next;
  fetch('/formbuilder/api/set_theme.php?theme=' + next);
  const btn = document.getElementById('themeToggle');
  if (btn) btn.textContent = next === 'dark' ? '☀️' : '🌙';
}

// ─── TOAST ────────────────────────────────────────────────
function showToast(msg, type = 'success') {
  const colors = { success: '#10b981', error: '#ef4444', info: '#3b82f6', warning: '#f59e0b' };
  const t = document.createElement('div');
  t.textContent = msg;
  t.style.cssText = `
    position: fixed; bottom: 24px; right: 50%; transform: translateX(50%);
    background: ${colors[type] || colors.success}; color: white;
    padding: 10px 20px; border-radius: 50px; font-size: 0.85rem;
    z-index: 9999; animation: slideUp 0.3s ease; font-family: 'Vazirmatn', sans-serif;
    box-shadow: 0 4px 16px rgba(0,0,0,0.2); white-space: nowrap;
  `;
  document.body.appendChild(t);
  setTimeout(() => { t.style.opacity = '0'; t.style.transition = 'opacity 0.3s'; setTimeout(() => t.remove(), 300); }, 2500);
}

// ─── ADMIN POST ───────────────────────────────────────────
function adminPost(data, callback) {
  const csrf = document.querySelector('[name="csrf_token"]')?.value || '';
  const fd = new FormData();
  Object.entries(data).forEach(([k, v]) => {
    if (Array.isArray(v)) v.forEach(i => fd.append(k + '[]', i));
    else fd.append(k, v);
  });
  fd.append('csrf_token', csrf);
  fetch(location.href, {
    method: 'POST',
    headers: { 'X-Requested-With': 'XMLHttpRequest' },
    body: fd
  })
  .then(r => r.json())
  .then(d => {
    if (d.success) {
      if (d.message) showToast(d.message);
      if (callback) callback(d);
    } else {
      showToast(d.message || 'خطایی رخ داد.', 'error');
    }
  })
  .catch(() => showToast('خطا در ارتباط با سرور.', 'error'));
}

// ─── COPY LINK ────────────────────────────────────────────
function copyLink(url) {
  navigator.clipboard.writeText(url)
    .then(() => showToast('لینک کپی شد! ✓'))
    .catch(() => {
      const ta = document.createElement('textarea');
      ta.value = url; document.body.appendChild(ta);
      ta.select(); document.execCommand('copy');
      document.body.removeChild(ta);
      showToast('لینک کپی شد! ✓');
    });
}

// ─── CSRF from meta ───────────────────────────────────────
function getCsrf() {
  return document.querySelector('[name="csrf_token"]')?.value || '';
}

// ─── CONFIRM DELETE ───────────────────────────────────────
function confirmDelete(msg, callback) {
  if (confirm(msg || 'آیا مطمئن هستید؟')) callback();
}

// ─── KEYBOARD SHORTCUTS ───────────────────────────────────
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') {
    document.querySelectorAll('.modal-overlay.open').forEach(m => m.classList.remove('open'));
  }
});

// ─── AUTO-HIDE ALERTS ────────────────────────────────────
document.querySelectorAll('.alert-success').forEach(a => {
  setTimeout(() => { a.style.transition = 'opacity 0.5s'; a.style.opacity = '0'; setTimeout(() => a.remove(), 500); }, 4000);
});
