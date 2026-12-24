<?php
// Kompaktna stran za vgradnjo preko <iframe> na drugih straneh.
// Uporaba: <iframe src="https://TRENUTNA-DOMENA/zrak-lancovo/embed.php"
//                   style="border:0;width:280px;height:110px"></iframe>
require_once __DIR__ . '/lib/db.php';

$pdo = airsensor_db();
$reading = $pdo->query("SELECT * FROM readings ORDER BY ts DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$alarm = $pdo->query("SELECT * FROM alarm_state WHERE id = 1")->fetch(PDO::FETCH_ASSOC);

function aql_label(?int $level): string {
    return match ($level) {
        1 => 'Odlično', 2 => 'Dobro', 3 => 'Zmerno', 4 => 'Slabo', default => 'Ni podatka',
    };
}
function aql_color(?int $level): string {
    return match ($level) {
        1 => '#22c55e', 2 => '#84cc16', 3 => '#f59e0b', 4 => '#ef4444', default => '#9ca3af',
    };
}
$active = (bool) ($alarm['active'] ?? false) && empty($alarm['acknowledged_at']);
?>
<!DOCTYPE html>
<html lang="sl">
<head>
<meta charset="utf-8">
<style>
    html, body { margin:0; padding:0; }
    body {
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
        background:#151b23; color:#e5e7eb; font-size:13px;
        display:flex; align-items:center; gap:10px; padding:12px 14px;
        border:1px solid <?= $active ? '#ef4444' : '#1f2937' ?>; border-radius:10px;
        box-sizing:border-box; width:100%; height:100%;
    }
    .dot { width:10px; height:10px; border-radius:50%; flex-shrink:0; background:<?= aql_color($reading['air_quality_level'] ?? null) ?>; }
    strong { font-size:14px; }
    a { color:inherit; text-decoration:none; display:flex; align-items:center; gap:10px; width:100%; height:100%; }
</style>
</head>
<body>
    <a href="index.php" target="_blank" rel="noopener">
        <span class="dot"></span>
        <span>
            <strong><?= htmlspecialchars(aql_label($reading['air_quality_level'] ?? null)) ?></strong>
            &middot; PM2.5: <?= $reading['pm25'] ?? '-' ?>
            &middot; PM10: <?= $reading['pm10'] ?? '-' ?> µg/m&sup3;
            <?php if ($active): ?><span style="color:#fca5a5">&#9888; alarm</span><?php endif; ?>
        </span>
    </a>
    <script>setTimeout(function(){ location.reload(); }, 30000);</script>
</body>
</html>
