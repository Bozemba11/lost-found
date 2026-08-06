<?php
// ============================================================
// 404.php — Clean "page not found" (standalone, zero deps)
//
// Served by three paths:
//   - Apache  : ErrorDocument 404 /404.php  (see root .htaccess;
//               adjust the path if installed in a subdirectory)
//   - Dev     : router.php routes unknown paths here
//   - In-app  : includes/bootstrap.php's aru_404() requires it
//
// Deliberately dependency-free: it must still render even if the
// app's config/helpers are broken (that is exactly when users hit
// stray URLs). Relative links so it works under any install path.
// ============================================================
http_response_code(404);
$appName = 'ARU Lost & Found';

// App base URL path derived from the filesystem, so the Home/Browse
// links work at any request depth and under any install path (root,
// /lost-found-aru/, …) — a relative link here would resolve against
// the original (possibly deep) request URL and loop back into a 404.
$docRoot = str_replace('\\', '/', (string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
$appDir  = str_replace('\\', '/', __DIR__);
$base = '';
if ($docRoot !== '' && strncasecmp($appDir, $docRoot, strlen($docRoot)) === 0) {
    $base = rtrim(substr($appDir, strlen($docRoot)), '/');
}
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Page not found — <?= htmlspecialchars($appName, ENT_QUOTES, 'UTF-8') ?></title>
  <style>
    body{font-family:'Inter',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;
         background:#fafaf9;color:#1c1917;display:flex;align-items:center;
         justify-content:center;min-height:100vh;margin:0;padding:24px}
    .card{background:#fff;border:1px solid #e7e5e4;border-radius:14px;
          box-shadow:0 8px 24px rgba(28,25,23,.08);
          max-width:520px;width:100%;padding:40px;text-align:center}
    .logo{width:52px;height:52px;background:#c2410c;color:#fff;border-radius:14px;
          display:flex;align-items:center;justify-content:center;font-weight:800;
          font-size:18px;margin:0 auto 20px}
    .code{font-size:56px;font-weight:800;color:#e7e5e4;line-height:1;margin-bottom:8px}
    h1{font-size:22px;margin:0 0 8px}
    p{color:#78716c;margin:0 0 24px;font-size:14px;line-height:1.6}
    .actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
    a{text-decoration:none;font-weight:600;font-size:14px;padding:10px 18px;
      border-radius:10px;transition:background .15s ease}
    a.primary{background:#c2410c;color:#fff}
    a.primary:hover{background:#9a3412}
    a.ghost{background:#f5f5f4;color:#57534e}
    a.ghost:hover{background:#e7e5e4}
    a.back{background:none;color:#78716c;padding:10px 8px}
    a.back:hover{color:#1c1917}
  </style>
</head>
<body>
  <div class="card">
    <div class="logo">ARU</div>
    <div class="code">404</div>
    <h1>Page not found</h1>
    <p>The page you're looking for doesn't exist, has moved, or the item you're after may have been removed.</p>
    <div class="actions">
      <a href="javascript:history.back()" class="back">&larr; Go back</a>
      <a href="<?= htmlspecialchars($base) ?>/index.php" class="ghost">Home</a>
      <a href="<?= htmlspecialchars($base) ?>/pages/browse.php" class="primary">Browse items</a>
    </div>
  </div>
</body>
</html>
