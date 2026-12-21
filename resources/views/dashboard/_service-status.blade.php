<div class="svc-wrap" id="svc-status"
    data-endpoint="{{ route('dashboard.service-status') }}"
    data-icons="{{ asset('img/services') }}">
    <p class="svc-diag" id="svc-diag" hidden></p>
    <div class="svc-icons" id="svc-icons"></div>
</div>

<style>
#svc-status.svc-wrap{box-sizing:border-box;min-width:0;margin-top:12px;padding-top:12px;border-top:1px solid #ffffff1a;color:inherit}
#svc-status .svc-diag{margin:0 0 10px;color:#fcd34d;font-size:11px;line-height:1.5}
#svc-status .svc-icons{display:grid;grid-template-columns:repeat(8,minmax(0,1fr));gap:12px 8px}
#svc-status .svc-item{position:relative;display:flex;flex-direction:column;align-items:center;gap:5px;min-width:0;outline:none;cursor:default}
#svc-status .svc-ico{display:flex;align-items:center;justify-content:center;width:100%;max-width:42px;height:auto;aspect-ratio:1/1;border-radius:12px;background:#f8fafc;box-shadow:0 1px 3px rgba(0,0,0,.28)}
#svc-status .svc-ico img{display:block;width:62%;height:62%;object-fit:contain}
#svc-status .svc-ini{display:flex;align-items:center;justify-content:center;width:62%;height:62%;border-radius:8px;color:#fff;font-size:10px;font-weight:700}
#svc-status .svc-ms{font-size:9.5px;font-weight:700;line-height:1;white-space:nowrap;font-variant-numeric:tabular-nums;color:#8da0b9}
#svc-status .svc-item.ok .svc-ms{color:#4ee2aa}
#svc-status .svc-item.slow .svc-ms{color:#fbbf24}
#svc-status .svc-item.down .svc-ms{color:#f87171}
#svc-status .svc-item.slow .svc-ico{outline:2px solid #fbbf24;outline-offset:1px}
#svc-status .svc-item.down .svc-ico{outline:2px solid #f87171;outline-offset:1px}
#svc-status .svc-item.down .svc-ico img,#svc-status .svc-item.down .svc-ini{filter:grayscale(1);opacity:.5}
#svc-status .svc-item:hover::after,#svc-status .svc-item:focus::after{content:attr(data-tip);position:absolute;z-index:5;bottom:calc(100% + 8px);left:50%;transform:translateX(-50%);padding:5px 9px;border-radius:7px;background:#0f172a;color:#e8eff8;font-size:11px;line-height:1.3;white-space:nowrap;box-shadow:0 4px 12px rgba(0,0,0,.35);pointer-events:none}
#svc-status .svc-item:nth-child(8n+1):hover::after,#svc-status .svc-item:nth-child(8n+1):focus::after{left:0;transform:none}
#svc-status .svc-item:nth-child(8n):hover::after,#svc-status .svc-item:nth-child(8n):focus::after{left:auto;right:0;transform:none}
@media(max-width:480px){#svc-status .svc-icons{gap:10px 6px}#svc-status .svc-ms{font-size:8.5px}}
</style>

<script>
(function () {
    const root = document.getElementById('svc-status');
    if (!root) return;
    const panel = document.getElementById('router-live-panel');
    const endpoint = root.dataset.endpoint;
    const base = root.dataset.icons;
    const $ = id => document.getElementById(id);
    const esc = s => String(s).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
    const STATE = {ok: 'Normal', slow: 'Lambat', down: 'Down', unknown: 'Belum ada data'};
    const ext = {};
    const missing = new Set();

    const initials = name => {
        const words = name.replace(/[^A-Za-z0-9 ]/g, '').split(' ').filter(Boolean);
        return (words.length > 1 ? words[0][0] + words[1][0] : (words[0] || '?').slice(0, 2)).toUpperCase();
    };
    const hue = name => { let h = 0; for (const c of name) h = (h * 31 + c.charCodeAt(0)) % 360; return h; };
    const ini = name => '<span class="svc-ini" style="background:hsl(' + hue(name) + ',55%,40%)">' + esc(initials(name)) + '</span>';
    const fmtMs = it => {
        if (it.state === 'down') return 'down';
        if (it.latency_ms === null || it.latency_ms <= 0) return '—';
        return Math.min(it.latency_ms, 9999) + 'ms';
    };

    function item(it) {
        const tip = it.name + ' · ' + (STATE[it.state] || it.state)
            + (it.latency_ms ? ' · ' + it.latency_ms + ' ms' : '')
            + (it.uptime !== null ? ' · ' + it.uptime.toFixed(1) + '% (24 jam)' : '');
        const img = missing.has(it.icon)
            ? ini(it.name)
            : '<img src="' + esc(base) + '/' + esc(it.icon) + '.' + (ext[it.icon] || 'svg') + '?v=1" alt="" data-icon="' + esc(it.icon) + '" data-name="' + esc(it.name) + '" loading="lazy">';
        return '<span class="svc-item ' + esc(it.state) + '" role="img" tabindex="0" aria-label="' + esc(tip)
            + '" data-tip="' + esc(tip) + '"><span class="svc-ico">' + img + '</span><b class="svc-ms">' + esc(fmtMs(it)) + '</b></span>';
    }

    root.addEventListener('error', e => {
        const img = e.target;
        if (!img || img.tagName !== 'IMG') return;
        const key = img.dataset.icon;
        if (!ext[key]) {
            ext[key] = 'png';
            img.src = base + '/' + key + '.png?v=1';
            return;
        }
        missing.add(key);
        img.outerHTML = ini(img.dataset.name || key);
    }, true);

    function render(d) {
        $('svc-diag').textContent = d.diagnosis;
        $('svc-diag').hidden = d.overall === 'ok';
        $('svc-icons').innerHTML = d.groups.flatMap(g => g.items).map(item).join('');
    }

    let loading = false;
    let lastLoad = 0;

    async function load() {
        if (loading) return;
        loading = true;
        lastLoad = Date.now();
        try {
            const r = await fetch(endpoint, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
            if (r.ok) render(await r.json());
        } catch (_) {
            /* biarkan data terakhir tetap tampil */
        } finally {
            loading = false;
        }
    }

    load();
    if (panel) {
        panel.addEventListener('router-monitor:data', () => {
            if (Date.now() - lastLoad >= 30000) load();
        });
    } else {
        setInterval(load, 30000);
    }
})();
</script>
