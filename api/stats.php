<?php
// ============================================================
// api/stats.php — Public JSON stats endpoint
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

// File cache — 5 minutes
$cache_file = sys_get_temp_dir() . '/aru_lf_stats.json';
if (file_exists($cache_file) && (time() - filemtime($cache_file)) < 300) {
    echo file_get_contents($cache_file);
    exit;
}

$pdo  = db();
$base = get_item_stats();

$top_cats = $pdo->query("
    SELECT c.name, COUNT(*) AS count
    FROM items i JOIN categories c ON c.id=i.category_id
    WHERE i.status='open'
    GROUP BY c.id ORDER BY count DESC LIMIT 5
")->fetchAll();

$top_locs = $pdo->query("
    SELECT l.name, COUNT(*) AS count
    FROM items i JOIN locations l ON l.id=i.location_id
    WHERE i.status='open'
    GROUP BY l.id ORDER BY count DESC LIMIT 5
")->fetchAll();

$payload = json_encode([
    'total_lost_open'  => (int)$base['lost_open'],
    'total_found_open' => (int)$base['found_open'],
    'total_resolved'   => (int)$base['resolved'],
    'top_categories'   => $top_cats,
    'top_locations'    => $top_locs,
    'generated_at'     => gmdate('Y-m-d\TH:i:s\Z'),
], JSON_PRETTY_PRINT);

file_put_contents($cache_file, $payload);
echo $payload;
