<?php
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/counter.php';
require_once __DIR__ . '/lib/aql.php';
require_once __DIR__ . '/lib/subscribers.php';
require_once __DIR__ . '/lib/wind.php';

airsensor_record_view();
$views = airsensor_view_counts();

$settings = airsensor_all_settings();
$title = htmlspecialchars($settings['public_title'] ?? 'Lancovo - kakovost zraka');

$pdo = airsensor_db();
$reading = $pdo->query("SELECT * FROM readings ORDER BY ts DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$alarm = $pdo->query("SELECT * FROM alarm_state WHERE id = 1")->fetch(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="sl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $title ?></title>
<style>
    :root { color-scheme: light dark; }
    * { box-sizing: border-box; }
    body {
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
        margin: 0; padding: 0 16px 48px;
        background: #0b0f14; color: #e5e7eb;
    }
    .wrap { max-width: 760px; margin: 0 auto; }
    header { padding: 28px 0 8px; text-align: center; }
    header h1 { font-size: 1.4rem; margin: 0 0 4px; font-weight: 600; }
    header p { margin: 0; color: #9ca3af; font-size: 0.9rem; }
    .alarm-banner {
        margin: 16px 0; padding: 14px 18px; border-radius: 12px;
        background: #7f1d1d; border: 1px solid #ef4444; color: #fecaca;
        display: none; align-items: center; gap: 10px; font-weight: 600;
    }
    .alarm-banner.show { display: flex; }
    .airmap-btn {
        display: block; text-align: center; margin: 16px 0 0;
        padding: 12px 18px; border-radius: 12px;
        background: #16a34a; color: #fff; font-weight: 600; font-size: 0.9rem;
        text-decoration: none;
    }
    .airmap-btn:hover { background: #15803d; }
    .subscribe-box {
        margin: 16px 0 0; padding: 14px 16px; border-radius: 12px;
        background: #151b23; border: 1px solid #1f2937;
    }
    .subscribe-box p { margin: 0 0 10px; color: #9ca3af; font-size: 0.85rem; }
    .subscribe-form { display: flex; gap: 8px; flex-wrap: wrap; }
    .subscribe-form input[type="email"] {
        flex: 1 1 200px; min-width: 0; padding: 9px 12px; border-radius: 8px;
        border: 1px solid #374151; background: #0b0f14; color: #e5e7eb; font-size: 0.9rem;
    }
    .subscribe-form button {
        padding: 9px 16px; border-radius: 8px; border: none;
        background: #2563eb; color: #fff; font-weight: 600; font-size: 0.9rem; cursor: pointer;
    }
    .subscribe-form button:hover { background: #1d4ed8; }
    .subscribe-msg { margin-top: 10px; font-size: 0.85rem; }
    .subscribe-msg.ok { color: #86efac; }
    .subscribe-msg.err { color: #fca5a5; }
    .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; margin: 20px 0; }
    .card {
        background: #151b23; border: 1px solid #1f2937; border-radius: 14px;
        padding: 18px; text-align: center;
        display: flex; flex-direction: column; justify-content: center; align-items: center;
        min-height: 150px;
    }
    .card .label { font-size: 0.88rem; color: #9ca3af; text-transform: uppercase; letter-spacing: .05em; }
    .card .value { font-size: 2.1rem; font-weight: 700; margin-top: 8px; }
    .card .unit { font-size: 0.9rem; color: #6b7280; margin-top: 2px; }
    .aql-card { grid-column: 1 / -1; display: flex; align-items: center; justify-content: center; gap: 14px; min-height: auto; }
    .wind-card { display: flex; flex-direction: column; align-items: center; gap: 4px; }
    .wind-card .unit { font-size: 0.95rem; color: #d1d5db; font-weight: 600; }
    .aql-dot { width: 18px; height: 18px; border-radius: 50%; flex-shrink: 0; }
    .aql-card .value { font-size: 1.3rem; }
    .chart-box {
        background: #151b23; border: 1px solid #1f2937; border-radius: 14px;
        padding: 16px; margin-top: 8px;
    }
    .chart-box h2 { font-size: 0.95rem; margin: 0 0 10px; color: #d1d5db; font-weight: 600; }
    .range-tabs { display: flex; gap: 8px; margin-bottom: 10px; }
    .range-tabs button {
        background: #1f2937; border: 1px solid #374151; color: #d1d5db;
        padding: 5px 12px; border-radius: 8px; font-size: 0.82rem; cursor: pointer;
    }
    .range-tabs button.active { background: #2563eb; border-color: #2563eb; color: #fff; }
    svg { width: 100%; height: 220px; display: block; }
    #chart { cursor: crosshair; }
    .chart-tooltip {
        position: absolute; display: none; pointer-events: none;
        background: #0b0f14; border: 1px solid #374151; border-radius: 8px;
        padding: 6px 10px; font-size: 0.78rem; color: #e5e7eb; white-space: nowrap;
        z-index: 5;
    }
    footer { text-align: center; color: #4b5563; font-size: 0.78rem; margin-top: 28px; }
    .updated { text-align: center; color: #6b7280; font-size: 0.78rem; margin-top: 4px; }
</style>
</head>
<body>
<div class="wrap">
    <header>
        <h1><?= $title ?></h1>
        <p>BleBox AirSensor &middot; lokalni zajem, brez oblaka</p>
    </header>

    <div id="alarmBanner" class="alarm-banner">
        &#9888;&#65039; <span id="alarmText">Kakovost zraka presega nastavljen prag.</span>
    </div>

    <a class="airmap-btn" href="https://mapa-jakosci-powietrza.blebox.eu/en" target="_blank" rel="noopener">
        &#127757; Glej na globalnem BleBox AirMap
    </a>

    <div class="subscribe-box">
        <p>&#128231; Vas zanima, kdaj dihate preve&#269; onesna&#382;en zrak? Prijavite se na alert obvestila po e-po&#353;ti.</p>
        <form class="subscribe-form" action="subscribe.php" method="post">
            <input type="email" name="email" placeholder="vas.email@primer.si" required>
            <button type="submit">Prijavi me</button>
        </form>
        <?php if (isset($_GET['subscribed'])): ?>
            <div class="subscribe-msg ok">Hvala! Preverite e-po&#353;to in potrdite prijavo.</div>
        <?php elseif (isset($_GET['suberror'])): ?>
            <div class="subscribe-msg err"><?= htmlspecialchars($_GET['suberror']) ?></div>
        <?php endif; ?>
    </div>

    <div class="cards" id="cards">
        <div class="card aql-card">
            <span class="aql-dot" id="aqlDot" style="background: <?= aql_color($reading['air_quality_level'] ?? null) ?>"></span>
            <span class="value" id="aqlValue"><?= htmlspecialchars(aql_label($reading['air_quality_level'] ?? null)) ?></span>
        </div>
        <div class="card">
            <div class="label">PM1</div>
            <div class="value" id="pm1Value"><?= $reading['pm1'] ?? '-' ?></div>
            <div class="unit">&micro;g/m&sup3;</div>
        </div>
        <div class="card">
            <div class="label">PM2.5</div>
            <div class="value" id="pm25Value"><?= $reading['pm25'] ?? '-' ?></div>
            <div class="unit">&micro;g/m&sup3;</div>
        </div>
        <div class="card">
            <div class="label">PM10</div>
            <div class="value" id="pm10Value"><?= $reading['pm10'] ?? '-' ?></div>
            <div class="unit">&micro;g/m&sup3;</div>
        </div>
        <div class="card wind-card" id="windCard" style="<?= empty($reading['wind_source']) ? 'display:none;' : '' ?>">
            <div class="label">Veter</div>
            <svg class="wind-compass" viewBox="0 0 100 100" width="84" height="84">
                <circle cx="50" cy="50" r="44" fill="none" stroke="#374151" stroke-width="2"/>
                <circle cx="50" cy="50" r="3" fill="#374151"/>
                <text x="50" y="13" text-anchor="middle" fill="#9ca3af" font-size="11" font-weight="600">S</text>
                <text x="90" y="54" text-anchor="middle" fill="#9ca3af" font-size="11" font-weight="600">V</text>
                <text x="50" y="96" text-anchor="middle" fill="#9ca3af" font-size="11" font-weight="600">J</text>
                <text x="10" y="54" text-anchor="middle" fill="#9ca3af" font-size="11" font-weight="600">Z</text>
                <g id="windArrow" style="transform-origin:50px 50px;transition:transform .4s;<?= isset($reading['wind_dir']) && $reading['wind_dir'] !== null ? 'transform:rotate(' . (float) $reading['wind_dir'] . 'deg);' : '' ?>">
                    <line x1="50" y1="50" x2="50" y2="20" stroke="#38bdf8" stroke-width="3" stroke-linecap="round"/>
                    <polygon points="50,14 44,26 56,26" fill="#38bdf8"/>
                </g>
            </svg>
            <div class="unit" id="windUnit"><?= !empty($reading['wind_source'])
                ? htmlspecialchars(airsensor_wind_dir_label((float) $reading['wind_dir']) . ' ' . "\u{B7}" . ' ' . round((float) $reading['wind_speed'], 1) . ' m/s')
                : '&nbsp;' ?></div>
        </div>
    </div>

    <div class="chart-box" style="position:relative;">
        <h2>Zgodovina PM1 / PM2.5 / PM10</h2>
        <div class="range-tabs">
            <button data-hours="24" class="active">24 ur</button>
            <button data-hours="168">7 dni</button>
            <button data-hours="720">30 dni</button>
        </div>
        <svg id="chart" viewBox="0 0 700 220" preserveAspectRatio="none"></svg>
        <div id="chartTooltip" class="chart-tooltip"></div>
    </div>

    <div class="updated" id="updated"></div>

    <div class="chart-box" style="margin-top:20px;">
        <h2>Vgradnja na drugo stran</h2>
        <p style="color:#9ca3af;font-size:0.85rem;margin:0 0 8px;">JS widget (prilagodi se trenutni domeni samodejno):</p>
        <?php
        $baseUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
            . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
        ?>
        <pre style="background:#0b0f14;padding:10px 12px;border-radius:8px;overflow-x:auto;font-size:0.78rem;color:#93c5fd;">&lt;div id="lancovo-zrak"&gt;&lt;/div&gt;
&lt;script src="<?= htmlspecialchars($baseUrl) ?>/widget.js"
        data-target="lancovo-zrak"&gt;&lt;/script&gt;</pre>
        <p style="color:#9ca3af;font-size:0.85rem;margin:14px 0 8px;">Ali kot iframe:</p>
        <pre style="background:#0b0f14;padding:10px 12px;border-radius:8px;overflow-x:auto;font-size:0.78rem;color:#93c5fd;">&lt;iframe src="<?= htmlspecialchars($baseUrl) ?>/embed.php"
        style="border:0;width:280px;height:60px"&gt;&lt;/iframe&gt;</pre>
    </div>

    <footer>
        Osve\u017ei se vsakih 30s &middot; Apartma Matev\u017e
        <br>
        <span id="viewCounter">&#128065; <?= number_format($views['total'], 0, ',', '.') ?> obiskov skupaj &middot; <?= number_format($views['today'], 0, ',', '.') ?> danes</span>
        <br>
        <span id="windAttribution" style="<?= empty($reading['wind_source']) ? 'display:none;' : '' ?>">
            Podatki o vetru: <a href="https://open-meteo.com/" target="_blank" rel="noopener" style="color:inherit;">Open-Meteo.com</a>
        </span>
    </footer>
</div>

<script>
function windDirLabel(deg) {
    if (deg === null || deg === undefined) return '-';
    const labels = ['S','SSV','SV','VSV','V','VJV','JV','JJV','J','JJZ','JZ','ZJZ','Z','ZSZ','SZ','SSZ'];
    const idx = Math.round(((deg % 360) + 360) % 360 / 22.5) % 16;
    return labels[idx];
}

async function loadCurrent() {
    try {
        const res = await fetch('api/current.php', {cache: 'no-store'});
        const data = await res.json();
        const r = data.reading;
        if (r) {
            document.getElementById('pm1Value').textContent = r.pm1 ?? '-';
            document.getElementById('pm25Value').textContent = r.pm25 ?? '-';
            document.getElementById('pm10Value').textContent = r.pm10 ?? '-';
            const aqlLabels = {1:'Odli\u010dno', 2:'Dobro', 3:'Zmerno', 4:'Zadovoljivo', 5:'Slabo', 6:'Zelo slabo'};
            const aqlColors = {1:'#22c55e', 2:'#84cc16', 3:'#eab308', 4:'#f59e0b', 5:'#ef4444', 6:'#991b1b'};
            const lvl = r.air_quality_level;
            document.getElementById('aqlValue').textContent = aqlLabels[lvl] || 'Ni podatka';
            document.getElementById('aqlDot').style.background = aqlColors[lvl] || '#9ca3af';
            const dt = new Date(r.ts * 1000);
            document.getElementById('updated').textContent = 'Zadnja meritev: ' + dt.toLocaleString('sl-SI');

            const windCard = document.getElementById('windCard');
            if (r.wind_source) {
                windCard.style.display = '';
                document.getElementById('windArrow').style.transform = 'rotate(' + r.wind_dir + 'deg)';
                document.getElementById('windUnit').textContent = windDirLabel(r.wind_dir) + ' \u00b7 ' + r.wind_speed.toFixed(1) + ' m/s';
                document.getElementById('windAttribution').style.display = '';
            } else {
                windCard.style.display = 'none';
                document.getElementById('windAttribution').style.display = 'none';
            }
        }
        const banner = document.getElementById('alarmBanner');
        if (data.alarm && data.alarm.active && !data.alarm.acknowledged) {
            banner.classList.add('show');
            document.getElementById('alarmText').textContent =
                'Kakovost zraka presega nastavljen prag (' + data.alarm.trigger_metric + ' = ' + data.alarm.trigger_value + ')';
        } else {
            banner.classList.remove('show');
        }
    } catch (e) { console.error(e); }
}

let currentHours = 24;
async function loadHistory(hours) {
    currentHours = hours;
    const res = await fetch('api/history.php?hours=' + hours, {cache: 'no-store'});
    const rows = await res.json();
    drawChart(rows);
}

let chartState = null;

function drawChart(rows) {
    const svg = document.getElementById('chart');
    const W = 700, H = 220, PAD = 28;
    if (!rows.length) { svg.innerHTML = ''; chartState = null; return; }

    const xs = rows.map(r => r.ts);
    const minX = Math.min(...xs), maxX = Math.max(...xs);
    const allVals = rows.flatMap(r => [r.pm1 ?? 0, r.pm25 ?? 0, r.pm10 ?? 0]);
    const maxY = Math.max(10, ...allVals) * 1.15;

    const sx = ts => PAD + (maxX === minX ? 0 : (ts - minX) / (maxX - minX) * (W - 2 * PAD));
    const sy = v => H - PAD - (v / maxY) * (H - 2 * PAD);

    function pathFor(key) {
        return rows.map((r, i) => (i === 0 ? 'M' : 'L') + sx(r.ts).toFixed(1) + ',' + sy(r[key] ?? 0).toFixed(1)).join(' ');
    }

    let svgContent = '';
    // mrezne crte
    for (let i = 0; i <= 4; i++) {
        const y = PAD + i * (H - 2 * PAD) / 4;
        svgContent += `<line x1="${PAD}" y1="${y}" x2="${W-PAD}" y2="${y}" stroke="#1f2937" stroke-width="1"/>`;
    }
    svgContent += `<path d="${pathFor('pm1')}" fill="none" stroke="#a78bfa" stroke-width="2"/>`;
    svgContent += `<path d="${pathFor('pm25')}" fill="none" stroke="#38bdf8" stroke-width="2"/>`;
    svgContent += `<path d="${pathFor('pm10')}" fill="none" stroke="#f59e0b" stroke-width="2"/>`;
    svgContent += `<text x="${PAD}" y="16" fill="#a78bfa" font-size="12">PM1</text>`;
    svgContent += `<text x="${PAD+40}" y="16" fill="#38bdf8" font-size="12">PM2.5</text>`;
    svgContent += `<text x="${PAD+100}" y="16" fill="#f59e0b" font-size="12">PM10</text>`;
    svgContent += '<g id="hoverLayer"></g>';
    svg.innerHTML = svgContent;

    chartState = { rows, sx, sy, W, H, PAD };
}

function hideChartHover() {
    const hoverLayer = document.getElementById('hoverLayer');
    if (hoverLayer) hoverLayer.innerHTML = '';
    const tip = document.getElementById('chartTooltip');
    if (tip) tip.style.display = 'none';
}

function handleChartHover(clientX, clientY) {
    if (!chartState) return;
    const svg = document.getElementById('chart');
    const rect = svg.getBoundingClientRect();
    if (clientX < rect.left || clientX > rect.right) { hideChartHover(); return; }
    const xUser = (clientX - rect.left) * (chartState.W / rect.width);

    let nearest = chartState.rows[0], bestDist = Infinity;
    for (const r of chartState.rows) {
        const d = Math.abs(chartState.sx(r.ts) - xUser);
        if (d < bestDist) { bestDist = d; nearest = r; }
    }

    const hoverLayer = document.getElementById('hoverLayer');
    if (!hoverLayer) return;
    const xPix = chartState.sx(nearest.ts);
    const colors = { pm1: '#a78bfa', pm25: '#38bdf8', pm10: '#f59e0b' };
    let html = `<line x1="${xPix}" y1="${chartState.PAD}" x2="${xPix}" y2="${chartState.H - chartState.PAD}" stroke="#4b5563" stroke-width="1" stroke-dasharray="3,3"/>`;
    for (const key of ['pm1', 'pm25', 'pm10']) {
        const v = nearest[key];
        if (v !== null && v !== undefined) {
            html += `<circle cx="${xPix}" cy="${chartState.sy(v).toFixed(1)}" r="3.5" fill="${colors[key]}" stroke="#0b0f14" stroke-width="1"/>`;
        }
    }
    hoverLayer.innerHTML = html;

    const tip = document.getElementById('chartTooltip');
    const dt = new Date(nearest.ts * 1000);
    tip.innerHTML = dt.toLocaleString('sl-SI')
        + '<br>PM1: ' + (nearest.pm1 ?? '-') + ' &middot; PM2.5: ' + (nearest.pm25 ?? '-') + ' &middot; PM10: ' + (nearest.pm10 ?? '-');
    tip.style.display = 'block';

    const box = svg.parentElement.getBoundingClientRect();
    let left = clientX - box.left + 14;
    if (left + 180 > box.width) { left = clientX - box.left - 190; }
    tip.style.left = Math.max(4, left) + 'px';
    tip.style.top = Math.max(4, clientY - box.top - 10) + 'px';
}

const chartEl = document.getElementById('chart');
chartEl.addEventListener('mousemove', e => handleChartHover(e.clientX, e.clientY));
chartEl.addEventListener('mouseleave', hideChartHover);
chartEl.addEventListener('touchmove', e => {
    if (e.touches[0]) handleChartHover(e.touches[0].clientX, e.touches[0].clientY);
}, { passive: true });
chartEl.addEventListener('touchend', hideChartHover);

document.querySelectorAll('.range-tabs button').forEach(btn => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('.range-tabs button').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        loadHistory(parseInt(btn.dataset.hours, 10));
    });
});

loadCurrent();
loadHistory(24);
setInterval(loadCurrent, 30000);
setInterval(() => loadHistory(currentHours), 60000);
</script>
</body>
</html>
