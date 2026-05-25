<?php
// ============================================================
// includes/footer.php
// ============================================================
?>
</main>

<footer class="aru-footer py-4 mt-5" role="contentinfo">
  <div class="container text-center">
    <div class="aru-footer-brand fw-semibold text-white mb-1"><?= e(APP_NAME) ?></div>
    <p class="small text-white-50 mb-3"><?= e(APP_TAGLINE) ?> for the Ardhi University community.</p>
    <nav class="aru-footer-nav d-flex flex-wrap justify-content-center gap-3 small mb-3" aria-label="Footer">
      <a href="<?= APP_URL ?>/index.php">Home</a>
      <a href="<?= APP_URL ?>/pages/browse.php">Search reports</a>
      <?php if ($user ?? null): ?>
      <a href="<?= APP_URL ?>/pages/report.php">File a report</a>
      <?php else: ?>
      <a href="<?= APP_URL ?>/auth/register.php">Register</a>
      <?php endif; ?>
    </nav>
    <div class="small text-white-50">&copy; <?= date('Y') ?> Ardhi University</div>
  </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/app.js"></script>
</body>
</html>
