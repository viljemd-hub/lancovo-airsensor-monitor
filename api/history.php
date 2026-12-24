<?php
require_once __DIR__ . '/../lib/db.php';
header('Content-Type: application/json; charset=utf-8');

$hours = isset($_GET['hours']) ? max(1, min(24 * 90, (int) $_GET['hours'])) : 24;
$since = time() - $hours * 3600;

$pdo = airsensor_db();
$stmt = $pdo->prepare("
    SELECT ts, pm1, pm25, pm10, air_quality_level
    FROM readings WHERE ts >= :since ORDER BY ts ASC
");
$stmt->execute(['since' => $since]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Pri daljsih obdobjih (>48h) redcimo na eno meritev na ~10 min, da graf ostane lahek
if ($hours > 48) {
    $bucketSec = 600;
    $buckets = [];
    foreach ($rows as $r) {
        $key = intdiv((int) $r['ts'], $bucketSec);
        $buckets[$key] = $r; // zadnja v vedru zmaga - dovolj za trend
    }
    $rows = array_values($buckets);
}

echo json_encode($rows, JSON_UNESCAPED_SLASHES);
