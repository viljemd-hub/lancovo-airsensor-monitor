<?php
// Branje BleBox AirSensor lokalnega API-ja (brez oblaka, brez prijave).
// Dokumentirano v /info in /api/air/state, glej projektno memo za podrobnosti.

function airsensor_fetch_reading(string $ip): ?array {
    $url = "http://{$ip}/api/air/state";
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 5,
    ]);
    $body = curl_exec($ch);
    $err = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($body === false || $code !== 200) {
        error_log("airsensor_fetch_reading: HTTP napaka ({$code}) {$err}");
        return null;
    }

    $data = json_decode($body, true);
    if (!is_array($data) || !isset($data['air']['sensors'])) {
        error_log("airsensor_fetch_reading: neveljaven JSON odgovor: {$body}");
        return null;
    }

    $out = [
        'air_quality_level' => $data['air']['airQualityLevel'] ?? null,
        'pm1' => null,
        'pm25' => null,
        'pm10' => null,
        'raw' => $body,
    ];

    foreach ($data['air']['sensors'] as $s) {
        $type = $s['type'] ?? '';
        $value = $s['value'] ?? null;
        if ($type === 'pm1') {
            $out['pm1'] = $value;
        } elseif ($type === 'pm2.5') {
            $out['pm25'] = $value;
        } elseif ($type === 'pm10') {
            $out['pm10'] = $value;
        }
    }

    return $out;
}
