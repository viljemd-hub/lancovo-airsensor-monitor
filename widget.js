/*
 * Lancovo AirSensor - vgradljiv widget za kakovost zraka.
 * Namensko NE vsebuje trdo kodirane domene - API naslov izpelje iz lastnega
 * <script src="...">, zato deluje ne glede na to, pod katero domeno je
 * objavljen (upostevaje nacrtovano menjavo domene).
 *
 * Uporaba na kateri koli strani:
 *   <div id="lancovo-zrak"></div>
 *   <script src="https://TRENUTNA-DOMENA/zrak-lancovo/widget.js"
 *           data-target="lancovo-zrak"></script>
 *
 * Neobvezno: data-api="https://.../zrak-lancovo/" za rocno preglasitev
 * (ce je widget.js serviran od drugod kot sam API).
 */
(function () {
    var thisScript = document.currentScript;
    if (!thisScript) {
        var scripts = document.getElementsByTagName('script');
        thisScript = scripts[scripts.length - 1];
    }

    var apiBase = thisScript.getAttribute('data-api');
    if (!apiBase) {
        apiBase = thisScript.src.replace(/widget\.js(\?.*)?$/, '');
    }
    if (apiBase.slice(-1) !== '/') apiBase += '/';

    var targetId = thisScript.getAttribute('data-target');
    var container;
    if (targetId) {
        container = document.getElementById(targetId);
    }
    if (!container) {
        container = document.createElement('div');
        thisScript.parentNode.insertBefore(container, thisScript.nextSibling);
    }

    var refreshSec = parseInt(thisScript.getAttribute('data-refresh') || '30', 10);

    var AQL_LABEL = { 1: 'Odlično', 2: 'Dobro', 3: 'Zmerno', 4: 'Zadovoljivo', 5: 'Slabo', 6: 'Zelo slabo' };
    var AQL_COLOR = { 1: '#22c55e', 2: '#84cc16', 3: '#eab308', 4: '#f59e0b', 5: '#ef4444', 6: '#991b1b' };

    var root = document.createElement('a');
    root.className = 'lancovo-zrak-widget';
    root.href = apiBase; // vodi na javni dashboard (ista baza kot API)
    root.target = '_blank';
    root.rel = 'noopener';
    root.style.cssText =
        'font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;' +
        'display:inline-flex;align-items:center;gap:10px;padding:10px 14px;' +
        'border-radius:10px;background:#151b23;color:#e5e7eb;border:1px solid #1f2937;' +
        'font-size:13px;line-height:1.3;text-decoration:none;cursor:pointer;';
    root.innerHTML =
        '<span class="lzw-dot" style="width:10px;height:10px;border-radius:50%;flex-shrink:0;background:#9ca3af"></span>' +
        '<span class="lzw-text">Nalagam kakovost zraka ...</span>';
    container.appendChild(root);

    var dot = root.querySelector('.lzw-dot');
    var text = root.querySelector('.lzw-text');

    function render(data) {
        if (!data || !data.reading) {
            text.textContent = 'Ni podatka o kakovosti zraka.';
            dot.style.background = '#9ca3af';
            return;
        }
        var r = data.reading;
        var lvl = r.air_quality_level;
        dot.style.background = AQL_COLOR[lvl] || '#9ca3af';
        var label = AQL_LABEL[lvl] || 'Ni podatka';
        text.innerHTML = '<strong>' + label + '</strong>' +
            ' &middot; PM2.5: ' + (r.pm25 ?? '-') +
            ' &middot; PM10: ' + (r.pm10 ?? '-') + ' &micro;g/m&sup3;';

        if (data.alarm && data.alarm.active && !data.alarm.acknowledged) {
            root.style.borderColor = '#ef4444';
            text.innerHTML += ' <span style="color:#fca5a5">&#9888; alarm</span>';
        } else {
            root.style.borderColor = '#1f2937';
        }
    }

    function load() {
        fetch(apiBase + 'api/current.php', { cache: 'no-store' })
            .then(function (res) { return res.json(); })
            .then(render)
            .catch(function () {
                text.textContent = 'Napaka pri nalaganju podatkov.';
                dot.style.background = '#9ca3af';
            });
    }

    load();
    setInterval(load, Math.max(10, refreshSec) * 1000);
})();
