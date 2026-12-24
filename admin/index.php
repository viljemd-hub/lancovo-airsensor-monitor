<?php
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/subscribers.php';

$pdo = airsensor_db();
$settings = airsensor_all_settings();
$alarm = $pdo->query("SELECT * FROM alarm_state WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
$log = $pdo->query("SELECT * FROM alarm_log ORDER BY ts DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'save_settings') {
        $fields = [
            'public_title', 'sensor_ip', 'wind_lat', 'wind_lon', 'public_base_url',
            'pm1_threshold', 'pm25_threshold', 'pm10_threshold', 'hysteresis_pct', 'confirm_readings',
            'siren_relay_ip', 'siren_relay_key',
        ];
        foreach ($fields as $f) {
            if (isset($_POST[$f])) {
                airsensor_set_setting($f, trim((string) $_POST[$f]));
            }
        }
        airsensor_set_setting('siren_enabled', isset($_POST['siren_enabled']) ? '1' : '0');
        $msg = 'Nastavitve shranjene.';
        $settings = airsensor_all_settings();
    } elseif ($_POST['action'] === 'ack') {
        $pdo->exec("UPDATE alarm_state SET acknowledged_at = " . time() . " WHERE id = 1");
        require_once __DIR__ . '/../lib/siren.php';
        $ip = $settings['siren_relay_ip'] ?? '';
        $key = $settings['siren_relay_key'] ?? '';
        if (($settings['siren_enabled'] ?? '0') === '1') {
            airsensor_siren_set($ip, $key, false);
        }
        $pdo->exec("INSERT INTO alarm_log (ts, event, note) VALUES (" . time() . ", 'acknowledged', 'Ro\u010dno potrjeno iz admin pulta')");
        $msg = 'Alarm potrjen, sirena ugasnjena.';
        $alarm = $pdo->query("SELECT * FROM alarm_state WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
    } elseif ($_POST['action'] === 'test_siren') {
        require_once __DIR__ . '/../lib/siren.php';
        $ip = $settings['siren_relay_ip'] ?? '';
        $key = $settings['siren_relay_key'] ?? '';
        $on = $_POST['test_state'] === 'on';
        $ok = airsensor_siren_set($ip, $key, $on);
        $msg = $ok ? ('Ukaz "' . ($on ? 'vklop' : 'izklop') . '" poslan releju.')
                   : 'Napaka pri klicu releja - preveri IP/klju\u010d/povezavo (rele \u0161e ni o\u017ei\u010den/flashan).';
    }
}
?>
<!DOCTYPE html>
<html lang="sl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Lancovo - admin orodjarna</title>
<style>
    body { font-family: -apple-system, Arial, sans-serif; background:#0b0f14; color:#e5e7eb; margin:0; padding:24px 16px 48px; }
    .wrap { max-width: 640px; margin: 0 auto; }
    h1 { font-size: 1.3rem; }
    h2 { font-size: 1rem; color:#d1d5db; border-bottom:1px solid #1f2937; padding-bottom:6px; margin-top:32px; }
    .msg { background:#14532d; border:1px solid #22c55e; color:#bbf7d0; padding:10px 14px; border-radius:8px; margin-bottom:16px; }
    .box { background:#151b23; border:1px solid #1f2937; border-radius:12px; padding:18px; margin-bottom:16px; }
    label { display:block; font-size:0.82rem; color:#9ca3af; margin:10px 0 4px; }
    input[type=text], input[type=number] {
        width:100%; padding:8px 10px; border-radius:6px; border:1px solid #374151;
        background:#0b0f14; color:#e5e7eb; font-size:0.9rem;
    }
    button { background:#2563eb; color:#fff; border:none; padding:9px 16px; border-radius:8px; cursor:pointer; font-size:0.9rem; margin-top:14px; }
    button.danger { background:#dc2626; }
    button.ghost { background:#374151; }
    .row { display:flex; gap:10px; }
    .row > div { flex:1; }
    .alarm-active { background:#7f1d1d; border-color:#ef4444; color:#fecaca; }
    .checkbox-row { display:flex; align-items:center; gap:8px; margin-top:12px; }
    table { width:100%; border-collapse:collapse; font-size:0.82rem; margin-top:10px; }
    td, th { padding:6px 4px; border-bottom:1px solid #1f2937; text-align:left; color:#d1d5db; }
    .note { color:#6b7280; font-size:0.8rem; margin-top:6px; }
    a { color:#60a5fa; }
</style>
</head>
<body>
<div class="wrap">
    <h1>Lancovo &middot; AirSensor orodjarna</h1>
    <p><a href="../index.php">&larr; Nazaj na javni dashboard</a></p>

    <?php if ($msg): ?><div class="msg"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

    <div class="box <?= $alarm['active'] ? 'alarm-active' : '' ?>">
        <h2 style="margin-top:0;border:0;">Stanje alarma</h2>
        <?php if ($alarm['active']): ?>
            <p><strong>AKTIVEN</strong> &mdash; spro\u017eil: <?= htmlspecialchars($alarm['trigger_metric'] ?? '') ?>
                = <?= htmlspecialchars((string) $alarm['trigger_value']) ?>
                (<?= date('d.m.Y H:i', (int) $alarm['triggered_at']) ?>)</p>
            <?php if ($alarm['acknowledged_at']): ?>
                <p>Potrjeno <?= date('d.m.Y H:i', (int) $alarm['acknowledged_at']) ?> &mdash; sirena mol\u010di, dokler vrednost ne pade pod dovoljen nivo.</p>
            <?php else: ?>
                <form method="post"><input type="hidden" name="action" value="ack">
                    <button class="danger" type="submit">Potrdi alarm (ugasni sireno)</button>
                </form>
            <?php endif; ?>
        <?php else: ?>
            <p>Ni aktivnega alarma.</p>
        <?php endif; ?>
    </div>

    <div class="box">
        <h2 style="margin-top:0;border:0;">Naro\u010dniki na alert e-po\u0161to</h2>
        <?php $subCounts = airsensor_subscriber_counts(); ?>
        <p><?= $subCounts['active'] ?> potrjenih, <?= $subCounts['pending'] ?> \u010daka na potrditev.</p>
    </div>

    <div class="box">
        <h2 style="margin-top:0;border:0;">Ro\u010dni test izhoda (sirena)</h2>
        <p class="note">Rele/ESP8266 \u0161e ni o\u017ei\u010den in flashan &mdash; to je samo vmesnik, fizi\u010dni test sledi kasneje.</p>
        <form method="post" class="row">
            <input type="hidden" name="action" value="test_siren">
            <div><button type="submit" name="test_state" value="on">Vklopi sireno</button></div>
            <div><button type="submit" name="test_state" value="off" class="ghost">Izklopi sireno</button></div>
        </form>
    </div>

    <form method="post">
    <input type="hidden" name="action" value="save_settings">

    <h2>Splo\u0161no</h2>
    <div class="box">
        <label>Naslov javnega dashboarda</label>
        <input type="text" name="public_title" value="<?= htmlspecialchars($settings['public_title'] ?? '') ?>">
        <label>IP naslov AirSensor-ja</label>
        <input type="text" name="sensor_ip" value="<?= htmlspecialchars($settings['sensor_ip'] ?? '') ?>">
        <label>Javni URL dashboarda (za povezave v email obvestilih)</label>
        <input type="text" name="public_base_url" placeholder="npr. https://apartmamatevz.si/zrak-lancovo" value="<?= htmlspecialchars($settings['public_base_url'] ?? '') ?>">
        <p class="note">Nujno izpolni to polje - cron (collector.php) nima HTTP konteksta, zato brez tega email povezave kazejo na "localhost".</p>
    </div>

    <h2>Veter (Open-Meteo)</h2>
    <div class="box">
        <p class="note">Brezplacen vir podatkov o smeri/hitrosti vetra, brez lastnega senzorja. Pusti prazno, da izklopis prikaz vetra. Koordinate vnesi za lokacijo senzorja (npr. z <a href="https://www.google.com/maps" target="_blank" rel="noopener">Google Maps</a> - desni klik na tocko).</p>
        <div class="row">
            <div>
                <label>Zemljepisna sirina (lat)</label>
                <input type="text" name="wind_lat" placeholder="npr. 46.xxxx" value="<?= htmlspecialchars($settings['wind_lat'] ?? '') ?>">
            </div>
            <div>
                <label>Zemljepisna dolzina (lon)</label>
                <input type="text" name="wind_lon" placeholder="npr. 15.xxxx" value="<?= htmlspecialchars($settings['wind_lon'] ?? '') ?>">
            </div>
        </div>
        <p class="note">Vir: <a href="https://open-meteo.com/" target="_blank" rel="noopener">Open-Meteo.com</a> (CC BY 4.0). Ko bo na voljo lasten anemometer, ga bo mogoce vgraditi vzporedno brez spremembe te nastavitve.</p>
    </div>

    <h2>Pragovi alarma</h2>
    <div class="box">
        <div class="row">
            <div>
                <label>PM1 prag (&micro;g/m&sup3;)</label>
                <input type="number" step="0.1" name="pm1_threshold" value="<?= htmlspecialchars($settings['pm1_threshold'] ?? '') ?>">
            </div>
            <div>
                <label>PM2.5 prag (&micro;g/m&sup3;)</label>
                <input type="number" step="0.1" name="pm25_threshold" value="<?= htmlspecialchars($settings['pm25_threshold'] ?? '') ?>">
            </div>
            <div>
                <label>PM10 prag (&micro;g/m&sup3;)</label>
                <input type="number" step="0.1" name="pm10_threshold" value="<?= htmlspecialchars($settings['pm10_threshold'] ?? '') ?>">
            </div>
        </div>
        <div class="row">
            <div>
                <label>Histereza (%) &mdash; za koliko mora pasti pod prag, da se \u0161teje kot umirjeno</label>
                <input type="number" step="1" name="hysteresis_pct" value="<?= htmlspecialchars($settings['hysteresis_pct'] ?? '') ?>">
            </div>
            <div>
                <label>Potrebnih zaporednih meritev za pro\u017eenje/umiritev</label>
                <input type="number" step="1" min="1" name="confirm_readings" value="<?= htmlspecialchars($settings['confirm_readings'] ?? '') ?>">
            </div>
        </div>
    </div>

    <h2>Sirena (ESP8266 + rele)</h2>
    <div class="box">
        <div class="checkbox-row">
            <input type="checkbox" id="siren_enabled" name="siren_enabled" value="1" <?= ($settings['siren_enabled'] ?? '0') === '1' ? 'checked' : '' ?>>
            <label for="siren_enabled" style="margin:0;">Avtomatsko pro\u017eenje sirene ob alarmu</label>
        </div>
        <label>IP naslov rele modula</label>
        <input type="text" name="siren_relay_ip" placeholder="npr. 192.168.2.180" value="<?= htmlspecialchars($settings['siren_relay_ip'] ?? '') ?>">
        <label>Skupni klju\u010d (mora se ujemati s firmware-om)</label>
        <input type="text" name="siren_relay_key" value="<?= htmlspecialchars($settings['siren_relay_key'] ?? '') ?>">
        <p class="note">Glej <a href="../esp-firmware/">esp-firmware/</a> za referen\u010dni sketch, ki izpostavi POST /relay.</p>
    </div>

    <button type="submit">Shrani nastavitve</button>
    </form>

    <h2>Dnevnik dogodkov</h2>
    <div class="box">
        <table>
            <tr><th>\u010cas</th><th>Dogodek</th><th>Metrika</th><th>Vrednost</th><th>Opomba</th></tr>
            <?php foreach ($log as $l): ?>
            <tr>
                <td><?= date('d.m. H:i', (int) $l['ts']) ?></td>
                <td><?= htmlspecialchars($l['event']) ?></td>
                <td><?= htmlspecialchars($l['metric'] ?? '') ?></td>
                <td><?= htmlspecialchars((string) ($l['value'] ?? '')) ?></td>
                <td><?= htmlspecialchars($l['note'] ?? '') ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>
</body>
</html>
