<?php
// ============================================================
// pages/notification_settings.php — Notification Preferences
// ============================================================
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

require_login();

$pdo       = db();
$submitter = current_user();
$uid       = (int)$submitter['id'];
$errors    = [];
$success   = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors['_general'] = "Invalid request.";
    } else {
        save_notification_prefs($uid, $_POST);
        $success = true;
    }
}

$prefs = get_notification_prefs($uid);
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Notification Settings - <?= e(APP_NAME) ?></title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
</head>
<body class="bg-[#F4F6F8] font-sans antialiased">

  <!-- ===== Navigation Bar ===== -->
  <nav class="bg-white shadow-sm border-b">
    <div class="max-w-5xl mx-auto px-4 py-3 flex items-center justify-between">
      <a href="<?= APP_URL ?>/pages/dashboard.php" class="flex items-center gap-2 text-gray-800 hover:text-green-600 transition">
        <i class="fa-solid fa-arrow-left"></i>
        <span class="font-semibold"><?= e(APP_NAME) ?></span>
      </a>
      <span class="text-sm text-gray-500"><?= e($submitter['full_name'] ?? '') ?></span>
    </div>
  </nav>

  <div class="max-w-2xl mx-auto py-10 px-6">

    <!-- Header -->
    <div class="flex items-center gap-3 mb-8">
      <div class="w-10 h-10 bg-green-500 rounded-full flex items-center justify-center text-xl text-white shadow-lg shadow-green-500/30">
        <i class="fa-solid fa-bell"></i>
      </div>
      <h1 class="text-3xl font-bold text-gray-800">Notification Settings</h1>
    </div>

    <?php if ($success): ?>
      <div class="bg-green-50 border border-green-200 text-green-700 rounded-2xl px-5 py-4 mb-6 flex items-center gap-3 text-sm">
        <i class="fa-solid fa-circle-check text-green-500"></i>
        Notification preferences saved successfully!
      </div>
    <?php endif; ?>

    <?php if (!empty($errors['_general'])): ?>
      <div class="bg-red-50 border border-red-200 text-red-700 rounded-2xl px-5 py-4 mb-6 flex items-center gap-3 text-sm">
        <i class="fa-solid fa-circle-exclamation"></i>
        <?= e($errors['_general']) ?>
      </div>
    <?php endif; ?>

    <div class="bg-white rounded-3xl shadow-lg p-8">

      <form method="POST" id="notifForm">
        <?= csrf_field() ?>

        <!-- General Preferences -->
        <div class="mb-10">
          <h2 class="text-xl font-semibold text-gray-800 mb-4">Notification Channels</h2>
          <div class="space-y-4">
            <div class="flex items-center justify-between">
              <div class="flex items-center gap-3">
                <i class="fa-solid fa-bell text-green-500"></i>
                <div>
                  <p class="font-medium">In-App Notifications</p>
                  <p class="text-sm text-gray-500">Push notifications within <?= e(APP_NAME) ?></p>
                </div>
              </div>
              <label class="relative inline-flex items-center cursor-pointer">
                <input type="hidden" name="in_app" value="0">
                <input type="checkbox" name="in_app" value="1" <?= $prefs['in_app'] ? 'checked' : '' ?> class="sr-only peer">
                <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-green-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-green-500"></div>
              </label>
            </div>

            <div class="flex items-center justify-between">
              <div class="flex items-center gap-3">
                <i class="fa-solid fa-envelope text-green-500"></i>
                <div>
                  <p class="font-medium">Email Notifications</p>
                  <p class="text-sm text-gray-500">Receive updates via email</p>
                </div>
              </div>
              <label class="relative inline-flex items-center cursor-pointer">
                <input type="hidden" name="email" value="0">
                <input type="checkbox" name="email" value="1" <?= $prefs['email'] ? 'checked' : '' ?> class="sr-only peer">
                <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-green-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-green-500"></div>
              </label>
            </div>

            <div class="flex items-center justify-between">
              <div class="flex items-center gap-3">
                <i class="fa-brands fa-whatsapp text-green-500"></i>
                <div>
                  <p class="font-medium">WhatsApp Notifications</p>
                  <p class="text-sm text-gray-500">Fast alerts via WhatsApp</p>
                </div>
              </div>
              <label class="relative inline-flex items-center cursor-pointer">
                <input type="hidden" name="whatsapp" value="0">
                <input type="checkbox" name="whatsapp" value="1" <?= $prefs['whatsapp'] ? 'checked' : '' ?> class="sr-only peer">
                <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-green-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-green-500"></div>
              </label>
            </div>
          </div>
        </div>

        <!-- Notification Types -->
        <div class="mb-10">
          <h2 class="text-xl font-semibold text-gray-800 mb-4">What should we notify you about?</h2>

          <div class="space-y-6">
            <!-- Community Broadcasts -->
            <div class="border border-gray-200 rounded-2xl p-6">
              <div class="flex justify-between items-start">
                <div>
                  <p class="font-semibold">Community Broadcasts</p>
                  <p class="text-sm text-gray-500">New Lost & Found reports from campus</p>
                </div>
                <label class="relative inline-flex items-center cursor-pointer">
                  <input type="hidden" name="community_broadcasts" value="0">
                  <input type="checkbox" name="community_broadcasts" value="1" <?= $prefs['community_broadcasts'] ? 'checked' : '' ?> class="sr-only peer">
                  <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-green-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-green-500"></div>
                </label>
              </div>
              <div class="mt-4 text-xs bg-amber-50 border border-amber-200 rounded-xl p-3">
                Recommended: Keep this on to help the community
              </div>
            </div>

            <!-- High Priority -->
            <div class="border border-gray-200 rounded-2xl p-6">
              <div class="flex justify-between items-start">
                <div>
                  <p class="font-semibold">High Priority Items</p>
                  <p class="text-sm text-gray-500">Student IDs, Passports, Laptops, Wallets, Phones, Keys</p>
                </div>
                <label class="relative inline-flex items-center cursor-pointer">
                  <input type="hidden" name="priority_items" value="0">
                  <input type="checkbox" name="priority_items" value="1" <?= $prefs['priority_items'] ? 'checked' : '' ?> class="sr-only peer">
                  <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-green-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-green-500"></div>
                </label>
              </div>
            </div>

            <!-- Personal Matches -->
            <div class="border border-green-200 bg-green-50 rounded-2xl p-6">
              <div class="flex justify-between items-start">
                <div>
                  <p class="font-semibold text-green-700">Potential Matches</p>
                  <p class="text-sm text-green-600">When your lost item has a possible match</p>
                </div>
                <label class="relative inline-flex items-center cursor-pointer">
                  <input type="hidden" name="potential_matches" value="0">
                  <input type="checkbox" name="potential_matches" value="1" <?= $prefs['potential_matches'] ? 'checked' : '' ?> class="sr-only peer">
                  <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-green-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-green-500"></div>
                </label>
              </div>
            </div>

            <!-- Claims & Updates -->
            <div class="border border-gray-200 rounded-2xl p-6">
              <div class="flex justify-between items-start">
                <div>
                  <p class="font-semibold">Claims & Recovery Updates</p>
                  <p class="text-sm text-gray-500">When someone claims your found item or your item is recovered</p>
                </div>
                <label class="relative inline-flex items-center cursor-pointer">
                  <input type="hidden" name="claims_updates" value="0">
                  <input type="checkbox" name="claims_updates" value="1" <?= $prefs['claims_updates'] ? 'checked' : '' ?> class="sr-only peer">
                  <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-green-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-green-500"></div>
                </label>
              </div>
            </div>
          </div>
        </div>

        <!-- Frequency -->
        <div class="mb-10">
          <h2 class="text-xl font-semibold text-gray-800 mb-4">Delivery Preferences</h2>
          <div class="flex gap-4">
            <button type="button" onclick="setFrequency(this, 'realtime')"
              class="freq-btn flex-1 py-4 rounded-2xl border font-medium transition <?= $prefs['frequency'] === 'realtime' ? 'border-green-500 bg-green-50 text-green-700' : 'border-gray-300 hover:bg-gray-50' ?>">
              <i class="fa-solid fa-bolt mr-2"></i>Real-time
            </button>
            <button type="button" onclick="setFrequency(this, 'daily')"
              class="freq-btn flex-1 py-4 rounded-2xl border font-medium transition <?= $prefs['frequency'] === 'daily' ? 'border-green-500 bg-green-50 text-green-700' : 'border-gray-300 hover:bg-gray-50' ?>">
              <i class="fa-solid fa-calendar-day mr-2"></i>Daily Digest
            </button>
            <button type="button" onclick="setFrequency(this, 'weekly')"
              class="freq-btn flex-1 py-4 rounded-2xl border font-medium transition <?= $prefs['frequency'] === 'weekly' ? 'border-green-500 bg-green-50 text-green-700' : 'border-gray-300 hover:bg-gray-50' ?>">
              <i class="fa-solid fa-calendar-week mr-2"></i>Weekly Summary
            </button>
          </div>
          <input type="hidden" name="frequency" id="frequency" value="<?= e($prefs['frequency']) ?>">
        </div>

        <!-- Save Button -->
        <div class="pt-6 border-t">
          <button type="submit"
            class="w-full bg-green-500 hover:bg-green-600 text-white font-semibold py-5 rounded-2xl text-lg transition shadow-lg shadow-green-500/25 flex items-center justify-center gap-2">
            <i class="fa-solid fa-floppy-disk"></i>
            Save Notification Preferences
          </button>
        </div>

        <p class="text-center text-gray-500 text-sm mt-6">You can change these settings anytime.</p>
      </form>

    </div>
  </div>

  <script>
    function setFrequency(btn, value) {
      document.querySelectorAll('.freq-btn').forEach(function(b) {
        b.classList.remove('border-green-500', 'bg-green-50', 'text-green-700');
        b.classList.add('border-gray-300');
      });
      btn.classList.remove('border-gray-300');
      btn.classList.add('border-green-500', 'bg-green-50', 'text-green-700');
      document.getElementById('frequency').value = value;
    }
  </script>
</body>
</html>
