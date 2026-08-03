// ============================================================
// assets/js/admin.js
// ============================================================
function setAdminTheme(theme) {
  document.documentElement.setAttribute('data-bs-theme', theme);
  localStorage.setItem('adminTheme', theme);
  if (theme === 'light') document.documentElement.classList.add('light');
  else document.documentElement.classList.remove('light');
  const icon = document.getElementById('themeToggleIcon');
  if (icon) {
    icon.className = theme === 'dark' ? 'ti ti-sun' : 'ti ti-moon';
    icon.parentElement.setAttribute('aria-label', theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode');
  }
}

document.addEventListener('DOMContentLoaded', function () {
  const sidebar   = document.getElementById('adminSidebar');
  const overlay   = document.getElementById('sidebarOverlay');
  const topBtn    = document.getElementById('topbarToggle');
  const sideBtn   = document.getElementById('sidebarToggle');
  const themeBtn  = document.getElementById('themeToggle');

  const storedTheme = localStorage.getItem('adminTheme');
  const preferredTheme = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  setAdminTheme(storedTheme || preferredTheme);

  function open()  { sidebar.classList.add('open'); overlay.classList.add('active'); }
  function close() { sidebar.classList.remove('open'); overlay.classList.remove('active'); }

  if (topBtn)  topBtn.addEventListener('click', open);
  if (sideBtn) sideBtn.addEventListener('click', close);
  if (overlay) overlay.addEventListener('click', close);

  if (themeBtn) {
    themeBtn.addEventListener('click', function () {
      const current = document.documentElement.getAttribute('data-bs-theme');
      setAdminTheme(current === 'dark' ? 'light' : 'dark');
    });
  }

  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (e) {
      if (!confirm(el.getAttribute('data-confirm'))) e.preventDefault();
    });
  });
});
