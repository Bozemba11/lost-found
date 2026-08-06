</main>

<footer class="text-center text-muted small py-4 mt-4 border-top bg-white">
  <?= e(APP_NAME) ?> — <?= e(APP_TAGLINE) ?><br>
  <span class="text-secondary">&copy; <?= date('Y') ?> Ardhi University. All rights reserved.</span>
</footer>

<script src="<?= APP_URL ?>/assets/vendor/bootstrap/5.3.3/bootstrap.bundle.min.js"></script>
<script>
  // data-confirm="…" → confirm() before form submit
  document.querySelectorAll('form[data-confirm], button[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (e) {
      var msg = el.getAttribute('data-confirm');
      if (!msg) return;
      var form = el.tagName === 'FORM' ? el : el.closest('form');
      if (form) {
        if (!window.confirm(msg)) { e.preventDefault(); e.stopPropagation(); }
      } else if (!window.confirm(msg)) {
        e.preventDefault();
      }
    });
  });
  // Auto-dismiss flash alerts
  setTimeout(function () {
    document.querySelectorAll('.flash-alert').forEach(function (el) {
      var bs = bootstrap.Alert.getOrCreateInstance(el);
      bs.close();
    });
  }, 5000);
  // Toggle password field visibility (shared by login/register)
  if (typeof togglePw === 'undefined') {
    window.togglePw = function () {
      var el = document.getElementById('password');
      var icon = document.getElementById('eyeIcon');
      if (!el) return;
      if (el.type === 'password') { el.type = 'text'; if (icon) icon.className = 'ti ti-eye-off'; }
      else { el.type = 'password'; if (icon) icon.className = 'ti ti-eye'; }
    };
  }
</script>
</body>
</html>
