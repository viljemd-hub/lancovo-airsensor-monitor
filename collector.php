<?php
// Cron collector za BleBox AirSensor (Lancovo).
// Teko\u010di vsako minuto preko /etc/cron.d/airsensor-collector kot www-data.
// Zajame meritev, jo shrani, preveri pragove in po potrebi pro\u017ei/umiri sireno.

require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/sensor.php';
require_once __DIR__ . '/lib/siren.php';
require_once __DIR__ . '/lib/subscribers.php';
require_once __DIR__ . '/lib/wind.php';

$pdo = airsensor_db();
$settings = airsensor_all_settings();

$sensorIp = $settings['sensor_ip'] ?? '192.168.2.157';
$reading = airsensor_fetch_reading($sensorIp);

if ($reading === null) {
    error_log('airsensor collector: senzor ni odgovoril, preskakujem cikel');
    exit(1);
}

$now = time();
$stmt = $pdo->prepare("
    INSERT INTO readings (ts, pm1, pm25, pm10, air_quality_level, raw_json)
    VALUES (:ts, :pm1, :pm25, :pm10, :aql, :raw)
");
$stmt->execute([
    'ts' => $now,
    'pm1' => $reading['pm1'],
    'pm25' => $reading['pm25'],
    'pm10' => $reading['pm10'],
    'aql' => $reading['air_quality_level'],
    'raw' => $reading['raw'],
]);
$readingId = (int) $pdo->lastInsertId();

// Veter (Open-Meteo zaenkrat, lasten anemometer kasneje z wind_source='sensor') -
// ni kriticen za delovanje, zato napaka tu nikoli ne sme ustaviti preostanka cikla.
$wind = null;
try {
    $wind = airsensor_get_wind();
    if ($wind !== null) {
        $pdo->prepare("UPDATE readings SET wind_dir = :d, wind_speed = :s, wind_source = :src WHERE id = :id")
            ->execute(['d' => $wind['dir'], 's' => $wind['speed'], 'src' => $wind['source'], 'id' => $readingId]);
    }
} catch (\Throwable $e) {
    error_log('airsensor collector: pridobivanje vetra ni uspelo - ' . $e->getMessage());
}

// --- Pragovna logika ---
$pm1Threshold = (float) ($settings['pm1_threshold'] ?? 20);
$pm25Threshold = (float) ($settings['pm25_threshold'] ?? 35);
$pm10Threshold = (float) ($settings['pm10_threshold'] ?? 50);
$hysteresisPct = (float) ($settings['hysteresis_pct'] ?? 10);
$confirmNeeded = max(1, (int) ($settings['confirm_readings'] ?? 2));
$sirenEnabled = ($settings['siren_enabled'] ?? '0') === '1';
$sirenIp = $settings['siren_relay_ip'] ?? '';
$sirenKey = $settings['siren_relay_key'] ?? '';

$pm1Clear = $pm1Threshold * (1 - $hysteresisPct / 100);
$pm25Clear = $pm25Threshold * (1 - $hysteresisPct / 100);
$pm10Clear = $pm10Threshold * (1 - $hysteresisPct / 100);

$overThreshold = ($reading['pm1'] !== null && $reading['pm1'] > $pm1Threshold)
    || ($reading['pm25'] !== null && $reading['pm25'] > $pm25Threshold)
    || ($reading['pm10'] !== null && $reading['pm10'] > $pm10Threshold);
$underClear = ($reading['pm1'] === null || $reading['pm1'] <= $pm1Clear)
    && ($reading['pm25'] === null || $reading['pm25'] <= $pm25Clear)
    && ($reading['pm10'] === null || $reading['pm10'] <= $pm10Clear);

$state = $pdo->query("SELECT * FROM alarm_state WHERE id = 1")->fetch(PDO::FETCH_ASSOC);

$consecOver = (int) $state['consecutive_over'];
$consecUnder = (int) $state['consecutive_under'];

if ($overThreshold) {
    $consecOver++;
    $consecUnder = 0;
} elseif ($underClear) {
    $consecUnder++;
    $consecOver = 0;
} else {
    // vmes med pragom in mejo histereze - ne \u0161teje ne za sprozitev ne za umiritev
    $consecOver = 0;
    $consecUnder = 0;
}

$active = (bool) $state['active'];
$ack = $state['acknowledged_at'] !== null;

function log_alarm_event(PDO $pdo, string $event, ?string $metric, ?float $value, string $note = ''): void {
    $stmt = $pdo->prepare("
        INSERT INTO alarm_log (ts, event, metric, value, note) VALUES (:ts, :e, :m, :v, :n)
    ");
    $stmt->execute(['ts' => time(), 'e' => $event, 'm' => $metric, 'v' => $value, 'n' => $note]);
}

if (!$active && !$ack && $consecOver >= $confirmNeeded) {
    // Nov alarm
    if ($reading['pm1'] !== null && $reading['pm1'] > $pm1Threshold) {
        $metric = 'pm1';
        $value = $reading['pm1'];
    } elseif ($reading['pm25'] !== null && $reading['pm25'] > $pm25Threshold) {
        $metric = 'pm2.5';
        $value = $reading['pm25'];
    } else {
        $metric = 'pm10';
        $value = $reading['pm10'];
    }

    $pdo->prepare("
        UPDATE alarm_state SET active = 1, triggered_at = :ts, trigger_metric = :m,
            trigger_value = :v, acknowledged_at = NULL, consecutive_over = :co, consecutive_under = 0
        WHERE id = 1
    ")->execute(['ts' => $now, 'm' => $metric, 'v' => $value, 'co' => $consecOver]);

    $windNote = $wind !== null
        ? ('veter: ' . airsensor_wind_dir_label($wind['dir']) . ' @ ' . round($wind['speed'], 1) . ' m/s')
        : '';
    log_alarm_event($pdo, 'triggered', $metric, $value, $windNote);

    if ($sirenEnabled) {
        airsensor_siren_set($sirenIp, $sirenKey, true);
    }

    airsensor_notify_subscribers_alarm($metric, $value, $wind);
} elseif ($active && !$ack) {
    // Alarm \u017ee aktiven in ni\u010d potrjen - ali se je umiril sam, ali \u0161e vedno tuli
    if ($consecUnder >= $confirmNeeded) {
        $pdo->prepare("
            UPDATE alarm_state SET active = 0, acknowledged_at = NULL,
                consecutive_over = 0, consecutive_under = :cu WHERE id = 1
        ")->execute(['cu' => $consecUnder]);
        log_alarm_event($pdo, 'cleared_auto', null, null, 'Vrednost padla pod dovoljen nivo');
        if ($sirenEnabled) {
            airsensor_siren_set($sirenIp, $sirenKey, false);
        }
    } else {
        // \u0160e vedno nad pragom - vztrajno pro\u017eimo sireno (robustno ob morebitnem resetu ESP)
        $pdo->prepare("UPDATE alarm_state SET consecutive_over = :co, consecutive_under = :cu WHERE id = 1")
            ->execute(['co' => $consecOver, 'cu' => $consecUnder]);
        if ($sirenEnabled) {
            airsensor_siren_set($sirenIp, $sirenKey, true);
        }
    }
} elseif ($active && $ack) {
    // Potrjeno - sirena naj mol\u010di, dokler vrednost ne pade pod mejo (ponoven zagon mo\u017enosti novega alarma)
    if ($consecUnder >= $confirmNeeded) {
        $pdo->prepare("
            UPDATE alarm_state SET active = 0, acknowledged_at = NULL,
                consecutive_over = 0, consecutive_under = :cu WHERE id = 1
        ")->execute(['cu' => $consecUnder]);
        log_alarm_event($pdo, 'cleared_after_ack', null, null, 'Vrednost padla pod dovoljen nivo po potrditvi');
    } else {
        $pdo->prepare("UPDATE alarm_state SET consecutive_over = :co, consecutive_under = :cu WHERE id = 1")
            ->execute(['co' => $consecOver, 'cu' => $consecUnder]);
    }
    // sirena naj ostane ugasnjena (ack jo je \u017ee ugasnil)
} else {
    // ni aktivno, ni presega - samo posodobimo \u0161tevce
    $pdo->prepare("UPDATE alarm_state SET consecutive_over = :co, consecutive_under = :cu WHERE id = 1")
        ->execute(['co' => $consecOver, 'cu' => $consecUnder]);
}

// --- \u010ciscenje starih meritev (hrani 2 leti, cca) ---
$cutoff = $now - (2 * 365 * 24 * 3600);
$pdo->prepare("DELETE FROM readings WHERE ts < :cutoff")->execute(['cutoff' => $cutoff]);

echo "OK pm1={$reading['pm1']} pm2.5={$reading['pm25']} pm10={$reading['pm10']}\n";
