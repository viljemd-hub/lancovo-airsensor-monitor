<?php
// Podatki o vetru preko Open-Meteo (brezplacen API, brez kljuca, CC BY 4.0 -
// atribucija "Weather data by Open-Meteo.com" mora biti vidna ob prikazu).
// Zasnovano za postopno zamenjavo: ko uporabnik doda svoj anemometer, naj
// tisti kod pise vrstice z wind_source='sensor', ki imajo prednost pred
// 'open-meteo' vrsticami - ta datoteka se s tem ne spremeni.

define('AIRSENSOR_WIND_CACHE_PATH', __DIR__ . '/../data/wind_cache.json');
define('AIRSENSOR_WIND_CACHE_TTL', 600); // Open-Meteo "current" se tako ali tako osvezi na ~15 min

function airsensor_wind_dir_label(?float $deg): string {
    if ($deg === null) {
        return '-';
    }
    $labels = ['S', 'SSV', 'SV', 'VSV', 'V', 'VJV', 'JV', 'JJV', 'J', 'JJZ', 'JZ', 'ZJZ', 'Z', 'ZSZ', 'SZ', 'SSZ'];
    $idx = (int) round((fmod($deg, 360) + 360) % 360 / 22.5) % 16;
    return $labels[$idx];
}

function airsensor_fetch_wind_open_meteo(float $lat, float $lon): ?array {
    $url = 'https://api.open-meteo.com/v1/forecast?latitude=' . urlencode((string) $lat)
        . '&longitude=' . urlencode((string) $lon)
        . '&current=wind_speed_10m,wind_direction_10m&wind_speed_unit=ms';

    $ctx = stream_context_create(['http' => ['timeout' => 5]]);
    $body = @file_get_contents($url, false, $ctx);
    if ($body === false) {
        return null;
    }
    $data = json_decode($body, true);
    $dir = $data['current']['wind_direction_10m'] ?? null;
    $speed = $data['current']['wind_speed_10m'] ?? null;
    if ($dir === null || $speed === null) {
        return null;
    }
    return ['dir' => (float) $dir, 'speed' => (float) $speed];
}

// Vrne ['dir'=>deg, 'speed'=>m/s, 'source'=>'open-meteo'] ali null, ce
// lokacija ni nastavljena ali klic ni uspel. Rezultat keshira v datoteko,
// da ne klicemo API-ja vsako minuto.
function airsensor_get_wind(): ?array {
    $lat = airsensor_get_setting('wind_lat', '');
    $lon = airsensor_get_setting('wind_lon', '');
    if ($lat === '' || $lon === '') {
        return null;
    }

    if (is_file(AIRSENSOR_WIND_CACHE_PATH)) {
        $cached = json_decode((string) @file_get_contents(AIRSENSOR_WIND_CACHE_PATH), true);
        if (is_array($cached) && (time() - ($cached['fetched_at'] ?? 0)) < AIRSENSOR_WIND_CACHE_TTL) {
            return ['dir' => $cached['dir'], 'speed' => $cached['speed'], 'source' => 'open-meteo'];
        }
    }

    $wind = airsensor_fetch_wind_open_meteo((float) $lat, (float) $lon);
    if ($wind === null) {
        return null;
    }

    @file_put_contents(AIRSENSOR_WIND_CACHE_PATH, json_encode([
        'dir' => $wind['dir'],
        'speed' => $wind['speed'],
        'fetched_at' => time(),
    ]));

    return ['dir' => $wind['dir'], 'speed' => $wind['speed'], 'source' => 'open-meteo'];
}
