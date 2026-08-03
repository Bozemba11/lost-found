<?php
// ============================================================
// pages/dashboard.php — User dashboard (Tailwind)
// ============================================================
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

require_login();

$pdo = db();
$user = current_user();
$uid = (int)$user['id'];
$first_name = explode(' ', trim($user['full_name']))[0] ?: $user['full_name'];

// ── Stats ──────────────────────────────────────────────
$cnt_lost  = $pdo->prepare("SELECT COUNT(*) FROM items WHERE user_id=? AND type='lost'  AND status='open'");
$cnt_lost->execute([$uid]);  $active_lost  = (int)$cnt_lost->fetchColumn();
$cnt_found = $pdo->prepare("SELECT COUNT(*) FROM items WHERE user_id=? AND type='found' AND status='open'");
$cnt_found->execute([$uid]); $active_found = (int)$cnt_found->fetchColumn();
$active_total = $active_lost + $active_found;

$unread = unread_count($uid);

$stats = get_item_stats();
$impact_total = (int)($stats['resolved'] ?? 0);

$semester_start = date('Y') . '-' . (date('n') <= 6 ? '01-01' : '07-01');
$sem = $pdo->prepare("SELECT COUNT(*) FROM items WHERE status='resolved' AND updated_at >= ?");
$sem->execute([$semester_start]); $reunited = (int)$sem->fetchColumn();

// ── My active listings ─────────────────────────────────
$my_active = $pdo->prepare("
  SELECT i.id, i.title, i.type, i.status, i.created_at, l.name AS loc_name
  FROM items i
  JOIN locations l ON l.id = i.location_id
  WHERE i.user_id = ? AND i.status='open'
  ORDER BY i.created_at DESC
  LIMIT 5
");
$my_active->execute([$uid]);
$my_active = $my_active->fetchAll();

// ── Recent activity (latest open item) ──────────
$recent = $pdo->query("
  SELECT i.id, i.title, i.type, i.image_path, i.created_at, l.name AS loc_name, c.name AS cat_name
  FROM items i
  JOIN locations l ON l.id = i.location_id
  JOIN categories c ON c.id = i.category_id
  WHERE i.status='open'
  ORDER BY i.created_at DESC
  LIMIT 1
")->fetch();

// Progress bar width for impact
$impact_pct = $impact_total > 0 ? min(90, 10 + $impact_total * 5) : 8;
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard - <?= e(APP_NAME) ?></title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
  <style>
    body { font-family: 'Inter', system-ui, sans-serif; }
    .card-hover { transition: all 0.3s ease; }
    .card-hover:hover { transform: translateY(-4px); box-shadow: 0 20px 25px -5px rgb(0 0 0 / 0.1), 0 8px 10px -6px rgb(0 0 0 / 0.1); }
  </style>
</head>
<body class="bg-[#F4F6F8]">

  <!-- ===== Top Navigation ===== -->
  <nav class="bg-[#1e3a8a] text-white">
    <div class="max-w-7xl mx-auto px-6 py-4 flex items-center justify-between">
      <a href="<?= APP_URL ?>" class="flex items-center gap-3">
        <div class="w-9 h-9 bg-white rounded-full flex items-center justify-center text-blue-600 font-bold">ARU</div>
        <div>
          <h1 class="text-xl font-bold"><?= e(APP_NAME) ?></h1>
          <p class="text-xs text-blue-200 -mt-1"><?= e(APP_TAGLINE) ?></p>
        </div>
      </a>

      <div class="flex items-center gap-8">
        <a href="<?= APP_URL ?>" class="flex items-center gap-2 hover:text-blue-200"><i class="fa-solid fa-house"></i> Home</a>
        <a href="<?= APP_URL ?>/pages/browse.php" class="flex items-center gap-2 hover:text-blue-200"><i class="fa-solid fa-search"></i> Browse</a>
        <a href="<?= APP_URL ?>/pages/report_lost.php" class="flex items-center gap-2 hover:text-blue-200"><i class="fa-solid fa-plus"></i> Report</a>

        <div class="flex items-center gap-6">
          <a href="<?= APP_URL ?>/pages/notifications.php" class="relative">
            <i class="fa-solid fa-bell text-xl"></i>
            <?php if ($unread > 0): ?>
            <span class="absolute -top-1 -right-1 w-5 h-5 bg-red-500 rounded-full text-xs flex items-center justify-center"><?= $unread > 9 ? '9+' : $unread ?></span>
            <?php endif; ?>
          </a>
          <div class="flex items-center gap-3">
            <div class="w-8 h-8 bg-gray-300 rounded-full"></div>
            <div>
              <p class="text-sm font-medium"><?= e($first_name) ?></p>
              <p class="text-xs text-blue-200"><?= e(ucfirst($user['role'])) ?></p>
            </div>
          </div>
        </div>
      </div>
    </div>
  </nav>

  <div class="flex max-w-7xl mx-auto">
    <!-- ===== Sidebar ===== -->
    <div class="w-72 bg-white border-r min-h-screen p-6 relative">
      <div class="mb-8">
        <div class="flex items-center gap-3 mb-6">
          <div class="w-10 h-10 bg-blue-600 rounded-full flex items-center justify-center text-white font-bold">ARU</div>
          <div class="font-semibold"><?= e(APP_NAME) ?> Portal</div>
        </div>
      </div>

      <nav class="space-y-1">
        <a href="<?= APP_URL ?>/pages/dashboard.php" class="flex items-center gap-3 bg-blue-50 text-blue-700 px-4 py-3 rounded-2xl font-medium">
          <i class="fa-solid fa-gauge"></i> Dashboard
        </a>
        <a href="<?= APP_URL ?>/pages/report_lost.php" class="flex items-center gap-3 px-4 py-3 rounded-2xl hover:bg-gray-100">
          <i class="fa-solid fa-magnifying-glass"></i> Report Lost
        </a>
        <a href="<?= APP_URL ?>/pages/report_found.php" class="flex items-center gap-3 px-4 py-3 rounded-2xl hover:bg-gray-100">
          <i class="fa-solid fa-hand-holding"></i> Report Found
        </a>
        <a href="<?= APP_URL ?>/pages/my_reports.php" class="flex items-center gap-3 px-4 py-3 rounded-2xl hover:bg-gray-100">
          <i class="fa-solid fa-list"></i> My Listings
        </a>
        <a href="<?= APP_URL ?>/pages/notifications.php" class="flex items-center gap-3 px-4 py-3 rounded-2xl hover:bg-gray-100">
          <i class="fa-solid fa-bell"></i> Notifications
          <?php if ($unread > 0): ?>
          <span class="ml-auto bg-red-500 text-white text-xs rounded-full px-2 py-0.5"><?= $unread ?></span>
          <?php endif; ?>
        </a>
        <a href="<?= APP_URL ?>/pages/notification_settings.php" class="flex items-center gap-3 px-4 py-3 rounded-2xl hover:bg-gray-100">
          <i class="fa-solid fa-gear"></i> Notification Settings
        </a>
      </nav>

      <div class="mt-12">
        <a href="<?= APP_URL ?>/pages/report_lost.php" class="block w-full bg-red-600 hover:bg-red-700 text-white py-4 rounded-2xl font-semibold flex items-center justify-center gap-2 transition">
          <i class="fa-solid fa-plus"></i> Report Lost Item
        </a>
      </div>

      <div class="absolute bottom-8 left-0 px-6 w-full">
        <a href="<?= APP_URL ?>/pages/browse.php" class="flex items-center gap-2 text-gray-500 hover:text-gray-700">
          <i class="fa-solid fa-circle-question"></i> Help
        </a>
        <a href="<?= APP_URL ?>/auth/logout.php" class="flex items-center gap-2 text-gray-500 hover:text-gray-700 mt-3">
          <i class="fa-solid fa-right-from-bracket"></i> Sign out
        </a>
      </div>
    </div>

    <!-- ===== Main Content ===== -->
    <div class="flex-1 p-8">
      <div class="flex justify-between items-center mb-8">
        <div>
          <h1 class="text-4xl font-bold text-gray-800">Welcome back, <?= e($first_name) ?>! <i class="fa-regular fa-hand text-3xl text-gray-600"></i></h1>
          <p class="text-gray-600 mt-1"><?= $active_total ?> active listing<?= $active_total !== 1 ? 's' : '' ?> • <?= $unread ?> new notification<?= $unread !== 1 ? 's' : '' ?></p>
        </div>
        <div class="text-right">
          <p class="text-sm text-gray-500"><?= date('l, F j, Y') ?></p>
        </div>
      </div>

      <!-- Search Bar -->
      <div class="mb-8">
        <form method="GET" action="<?= APP_URL ?>/pages/browse.php">
          <input type="text" name="q"
            class="w-full max-w-md bg-white border border-gray-300 rounded-3xl px-6 py-4 focus:outline-none focus:border-green-500 focus:ring-2 focus:ring-green-500/20"
            placeholder="Search for lost or found items...">
        </form>
      </div>

      <div class="grid grid-cols-12 gap-6">

        <!-- Quick Actions -->
        <div class="col-span-12 lg:col-span-5 space-y-4">
          <h2 class="text-lg font-semibold text-gray-700 mb-3">Quick Actions</h2>

          <a href="<?= APP_URL ?>/pages/report_lost.php" class="block bg-white rounded-3xl p-6 card-hover">
            <div class="flex items-center gap-4">
              <div class="w-12 h-12 bg-green-100 rounded-2xl flex items-center justify-center text-green-600 text-2xl"><i class="fa-solid fa-magnifying-glass"></i></div>
              <div>
                <p class="font-semibold text-lg">Report Lost Item</p>
                <p class="text-gray-600">Lost something? Don't worry, we're here to help the community recover your belongings!</p>
              </div>
            </div>
          </a>

          <a href="<?= APP_URL ?>/pages/browse.php" class="block bg-white rounded-3xl p-6 card-hover">
            <div class="flex items-center gap-4">
              <div class="w-12 h-12 bg-emerald-100 rounded-2xl flex items-center justify-center text-emerald-600 text-2xl"><i class="fa-solid fa-search-plus"></i></div>
              <div>
                <p class="font-semibold text-lg">Browse Found Items</p>
                <p class="text-gray-600">Explore the central repository for your missing belongings and reunite with them.</p>
              </div>
            </div>
          </a>
        </div>

        <!-- Community Impact -->
        <div class="col-span-12 lg:col-span-3">
          <div class="bg-gradient-to-br from-green-600 to-emerald-600 text-white rounded-3xl p-8 h-full card-hover flex flex-col justify-between">
            <div class="flex justify-between items-start">
              <div>
                <p class="uppercase tracking-widest text-xs opacity-75">Community Impact</p>
                <p class="text-6xl font-bold mt-2"><?= number_format($reunited) ?></p>
                <p class="text-xl mt-1">Items reunited this semester</p>
              </div>
              <i class="fa-solid fa-hands-holding-circle text-5xl opacity-75"></i>
            </div>
            <div class="mt-6 h-2 bg-white/30 rounded-full overflow-hidden">
              <div class="h-full bg-white rounded-full" style="width: <?= $impact_pct ?>%"></div>
            </div>
          </div>
        </div>

        <!-- Recent Activity -->
        <div class="col-span-12 lg:col-span-4">
          <div class="flex justify-between items-center mb-4">
            <h2 class="text-lg font-semibold text-gray-700">Recent Activity</h2>
            <a href="<?= APP_URL ?>/pages/browse.php" class="text-green-600 text-sm font-medium">View all</a>
          </div>

          <?php if ($recent): ?>
          <div class="bg-white rounded-3xl overflow-hidden card-hover">
            <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= (int)$recent['id'] ?>">
              <div class="p-6">
                <div class="flex gap-4">
                  <?php if (!empty($recent['image_path'])): ?>
                  <img src="<?= APP_URL ?>/uploads/items/<?= e($recent['image_path']) ?>" alt="<?= e($recent['title']) ?>"
                    class="w-20 h-20 object-cover rounded-2xl">
                  <?php else: ?>
                  <img src="<?= category_placeholder_image($recent['cat_name']) ?>"
                    alt="<?= e($recent['title']) ?>"
                    class="w-20 h-20 object-cover rounded-2xl"
                    onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
                  <div class="w-20 h-20 bg-gray-100 rounded-2xl items-center justify-center text-gray-400 hidden">
                    <i class="fa-solid fa-image text-2xl"></i>
                  </div>
                  <?php endif; ?>
                  <div class="flex-1">
                    <span class="inline-block px-3 py-1 bg-green-100 text-green-700 text-xs font-semibold rounded-full"><?= strtoupper(e($recent['type'])) ?></span>
                    <p class="font-semibold mt-3"><?= e($recent['title']) ?></p>
                    <p class="text-sm text-gray-600"><?= e($recent['loc_name']) ?> • <?= time_ago($recent['created_at']) ?></p>
                    <div class="mt-4 w-full bg-green-600 hover:bg-green-700 text-white py-3 rounded-2xl text-sm font-semibold text-center">
                      View Details
                    </div>
                  </div>
                </div>
              </div>
            </a>
          </div>
          <?php else: ?>
          <div class="bg-white rounded-3xl p-6 text-center text-gray-400">
            <i class="fa-solid fa-inbox text-3xl mb-2"></i>
            <p class="text-sm">No recent activity</p>
          </div>
          <?php endif; ?>
        </div>

      </div>

      <!-- My Active Listings -->
      <div class="mt-12">
        <div class="flex justify-between items-center mb-6">
          <h2 class="text-lg font-semibold text-gray-700">My Active Listings</h2>
          <a href="<?= APP_URL ?>/pages/my_reports.php" class="text-green-600 text-sm font-medium">View all</a>
        </div>

        <?php if (!empty($my_active)): ?>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
          <?php foreach ($my_active as $row): ?>
          <div class="bg-white rounded-3xl overflow-hidden card-hover">
            <?php if ($row['type'] === 'lost'): ?>
            <div class="h-2 bg-red-500"></div>
            <?php else: ?>
            <div class="h-2 bg-green-500"></div>
            <?php endif; ?>
            <div class="p-6">
              <div class="flex items-center gap-2 mb-3">
                <span class="px-3 py-0.5 rounded-full text-xs font-semibold
                  <?= $row['type'] === 'lost' ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700' ?>">
                  <?= e(ucfirst($row['type'])) ?>
                </span>
                <span class="px-3 py-0.5 rounded-full text-xs font-semibold bg-blue-100 text-blue-700"><?= e(ucfirst($row['status'])) ?></span>
              </div>
              <p class="font-semibold text-gray-800 truncate"><?= e($row['title']) ?></p>
              <p class="text-sm text-gray-500 mt-1"><i class="fa-solid fa-location-dot mr-1"></i><?= e($row['loc_name']) ?></p>
              <p class="text-xs text-gray-400 mt-1"><?= fmt_date($row['created_at']) ?></p>
              <a href="<?= APP_URL ?>/pages/item_detail.php?id=<?= (int)$row['id'] ?>"
                class="mt-4 block w-full text-center border-2 border-gray-200 hover:border-gray-300 py-3 rounded-2xl text-sm font-semibold text-gray-600 transition">
                View Details
              </a>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
          <div class="bg-white rounded-3xl p-6 text-center">
            <p class="text-gray-400 text-sm">No active items yet.</p>
          </div>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

</body>
</html>
