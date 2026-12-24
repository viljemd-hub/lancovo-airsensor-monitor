<?php
// Vidni \u0161tevec obiskov javnega dashboarda. Lasten (SQLite), brez zunanjih
// API klicev - za razliko od obstoje\u010dega site-wide counter.php, da ta
// projekt ostane povsem samostojen.

require_once __DIR__ . '/db.php';

function airsensor_is_bot(string $userAgent): bool {
    $userAgent = strtolower($userAgent);
    foreach (['bot', 'crawl', 'slurp', 'spider', 'mediapartners'] as $needle) {
        if (strpos($userAgent, $needle) !== false) {
            return true;
        }
    }
    return false;
}

// Zabele\u017ei obisk (kli\u010di samo iz index.php, ne iz API endpointov, da avto-osve\u017eevanje ne napihuje \u0161tevca).
// En zapis na IP na dan \u0161teje kot en obisk (izogne se napihovanju ob ro\u010dnih refresh-ih znotraj istega dne).
function airsensor_record_view(): void {
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    if (airsensor_is_bot($ua)) {
        return;
    }
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $day = date('Y-m-d');

    $pdo = airsensor_db();
    $stmt = $pdo->prepare("SELECT 1 FROM page_views WHERE ip = :ip AND day = :day LIMIT 1");
    $stmt->execute(['ip' => $ip, 'day' => $day]);
    if ($stmt->fetch()) {
        return; // ta IP je danes \u017ee \u0161tet
    }

    $pdo->prepare("INSERT INTO page_views (ts, ip, day) VALUES (:ts, :ip, :day)")
        ->execute(['ts' => time(), 'ip' => $ip, 'day' => $day]);
}

function airsensor_view_counts(): array {
    $pdo = airsensor_db();
    $total = (int) $pdo->query("SELECT COUNT(*) FROM page_views")->fetchColumn();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM page_views WHERE day = :day");
    $stmt->execute(['day' => date('Y-m-d')]);
    $today = (int) $stmt->fetchColumn();

    return ['total' => $total, 'today' => $today];
}
