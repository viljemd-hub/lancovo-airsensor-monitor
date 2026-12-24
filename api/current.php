<?php
require_once __DIR__ . '/../lib/db.php';
header('Content-Type: application/json; charset=utf-8');
// Javni, neobcutljivi podatki - CORS odprt, da widget.js deluje vgrajen na
// katero koli drugo stran/domeno.
header('Access-Control-Allow-Origin: *');

$pdo = airsensor_db();

$reading = $pdo->query("SELECT * FROM readings ORDER BY ts DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$alarm = $pdo->query("SELECT * FROM alarm_state WHERE id = 1")->fetch(PDO::FETCH_ASSOC);

echo json_encode([
    'reading' => $reading ?: null,
    'alarm' => [
        'active' => (bool) ($alarm['active'] ?? 0),
        'acknowledged' => !empty($alarm['acknowledged_at']),
        'triggered_at' => $alarm['triggered_at'] ?? null,
        'trigger_metric' => $alarm['trigger_metric'] ?? null,
        'trigger_value' => $alarm['trigger_value'] ?? null,
    ],
    'server_time' => time(),
], JSON_UNESCAPED_SLASHES);
