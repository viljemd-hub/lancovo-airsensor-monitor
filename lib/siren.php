<?php
// Upravljanje zunanjih izhodov (sirena in kasneje drugi releji) preko lastnega
// ESP8266+rele modula. Glej esp-firmware/ za referencni sketch: naprava sprejme
// POST /relay z JSON telesom {"output":"siren","state":"on|off","key":"..."}.
// POST namesto GET, da ukaz ne pristane po nesreci v access/proxy logih ali
// se ne sprozi s samim odpiranjem URL-ja v brskalniku.

function airsensor_relay_set(string $ip, string $key, string $output, bool $on): bool {
    if ($ip === '') {
        return false;
    }
    $payload = json_encode([
        'output' => $output,
        'state' => $on ? 'on' : 'off',
        'key' => $key,
    ]);

    $ch = curl_init("http://{$ip}/relay");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT => 3,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($body === false || $code !== 200) {
        error_log("airsensor_relay_set({$output}={$on}): HTTP napaka ({$code}) {$err}");
        return false;
    }
    return true;
}

function airsensor_siren_set(string $ip, string $key, bool $on): bool {
    return airsensor_relay_set($ip, $key, 'siren', $on);
}
