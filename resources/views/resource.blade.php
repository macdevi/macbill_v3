<!DOCTYPE html>
<html lang='id'>
<head>
    @include('partials.favicon')
    <meta charset='utf-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1'>
    <meta name='csrf-token' content='{{ csrf_token() }}'>
    <title>Resource | Tagihan dan Management Jaringan</title>
    <link rel='stylesheet' href='{{ asset('css/billing-routers.css') }}?v=1795252022983102024'>
    <link id='billing-theme-css' rel='stylesheet' href='{{ asset('css/billing-theme.css') }}?v=1795252022983102024'>
    <script src='{{ asset('js/billing-theme.js') }}?v=1795252022983102024'></script>
    <link rel='stylesheet' href='{{ asset('css/billing-page-header.css') }}?v=1795252767952418476'>
    <link rel='stylesheet' href='{{ asset('css/billing-launcher.css') }}?v={{ filemtime(public_path('css/billing-launcher.css')) }}'>
    <link rel='stylesheet' href='{{ asset('css/billing-network-header.css') }}?v=1795253999346304957'>
    <style>
        .res-head { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 6px; align-items: baseline; }
        .res-sub { font-size: 12px; opacity: 0.7; margin: 2px 0; }
        .res-bar { height: 6px; background: rgba(128, 128, 128, 0.25); border-radius: 4px; overflow: hidden; margin-top: 5px; }
        .res-bar > div { height: 100%; background: #16a34a; transition: width 0.4s; }
        .res-bar.warn > div { background: #eab308; }
        .res-bar.crit > div { background: #dc2626; }
        .res-badge { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 12px; border: 1px solid rgba(128, 128, 128, 0.35); }
        .res-badge.ok { background: rgba(22, 163, 74, 0.15); border-color: rgba(22, 163, 74, 0.5); }
        .res-badge.bad { background: rgba(220, 38, 38, 0.15); border-color: rgba(220, 38, 38, 0.5); }
        .rl-list { margin-top: 8px; }
        .rl-row { padding: 9px 0; border-bottom: 1px solid rgba(128, 128, 128, 0.2); }
        .rl-row:last-child { border-bottom: 0; }
        .rl-line { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; font-size: 14px; }
        .rl-line span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .rl-line b { white-space: nowrap; }
    </style>
</head>
<body>
    @include('partials.billing-page-header', ['headerTitle' => 'Resource'])

    <main class='router-page'>
        <section class='router-card'>
            <div class='router-card-heading res-head'>
                <strong>Sistem</strong>
                <span class='res-sub' id='upd'>Memuat...</span>
            </div>
            <div class='rl-list' id='sys'></div>
        </section>

        <section class='router-card'>
            <div class='router-card-heading'><strong>CPU</strong></div>
            <div class='rl-list' id='cpu'></div>
        </section>

        <section class='router-card'>
            <div class='router-card-heading'><strong>Suhu</strong></div>
            <div class='rl-list' id='temps'></div>
        </section>

        <section class='router-card'>
            <div class='router-card-heading'><strong>Memori</strong></div>
            <div class='rl-list' id='mem'></div>
        </section>

        <section class='router-card'>
            <div class='router-card-heading'><strong>Penyimpanan</strong></div>
            <div class='rl-list' id='disks'></div>
        </section>

        <section class='router-card'>
            <div class='router-card-heading'><strong>Jaringan (Mbps)</strong></div>
            <div class='rl-list' id='net'></div>
        </section>

        <section class='router-card'>
            <div class='router-card-heading'><strong>Layanan</strong></div>
            <div class='rl-list' id='svc'></div>
        </section>

        <section class='router-card'>
            <div class='router-card-heading'><strong>Proses teratas</strong></div>
            <div class='rl-list' id='procs'></div>
        </section>
    </main>

    <script>
    (function () {
        const $ = id => document.getElementById(id);
        const esc = s => String(s).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
        const fmtB = b => b >= 1073741824 ? (b/1073741824).toFixed(2)+' GB' : (b/1048576).toFixed(0)+' MB';
        const fmtUp = s => Math.floor(s/86400)+'h '+Math.floor(s%86400/3600)+'j '+Math.floor(s%3600/60)+'m';
        const cls = (p, w, c) => p >= c ? 'crit' : (p >= w ? 'warn' : '');
        const bar = (p, w, c) => `<div class="res-bar ${cls(p, w, c)}"><div style="width:${Math.min(p, 100)}%"></div></div>`;
        const row = (label, value, sub, barHtml) =>
            `<div class="rl-row"><div class="rl-line"><span>${label}</span><b>${value}</b></div>${sub ? `<div class="res-sub">${sub}</div>` : ''}${barHtml || ''}</div>`;
        let prevNet = null;

        function render(d) {
            $('sys').innerHTML =
                row('Host', esc(d.host)) +
                row('Kernel', esc(d.kernel)) +
                row('Uptime', fmtUp(d.uptime)) +
                row('Load (1 / 5 / 15 menit)', `${d.load.m1} / ${d.load.m5} / ${d.load.m15}`, `${d.load.cores} core · ${d.procs.count} proses`);

            $('cpu').innerHTML =
                row('Total', d.cpu.total + '%', '', bar(d.cpu.total, 70, 90)) +
                d.cpu.cores.map((c, i) => row('Core ' + i, c.pct + '%', c.mhz ? c.mhz + ' MHz' : '', bar(c.pct, 70, 90))).join('');

            $('temps').innerHTML = d.temps.length
                ? d.temps.map(t => row(esc(t.name), t.c + ' °C', '', bar(t.c, 65, 80))).join('')
                : '<div class="res-sub">Sensor suhu tidak ditemukan</div>';

            let mem = row('RAM', d.mem.pct + '%', `${fmtB(d.mem.used)} / ${fmtB(d.mem.total)} · cache ${fmtB(d.mem.cached)}`, bar(d.mem.pct, 75, 90));
            mem += d.swap.total > 0
                ? row('Swap', d.swap.pct + '%', `${fmtB(d.swap.used)} / ${fmtB(d.swap.total)}`, bar(d.swap.pct, 50, 80))
                : row('Swap', '-', 'Tidak ada swap');
            $('mem').innerHTML = mem;

            $('disks').innerHTML = d.disks.map(k =>
                row(esc(k.mount) + ' <small class="res-sub">' + esc(k.dev) + '</small>', k.pct + '%', `${fmtB(k.used)} / ${fmtB(k.total)} · ${esc(k.fs)}`, bar(k.pct, 80, 90))).join('');

            $('net').innerHTML = d.net.map(n => {
                let rx = 0, tx = 0;
                if (prevNet && prevNet.data[n.name] && d.time > prevNet.t) {
                    const dt = d.time - prevNet.t, p = prevNet.data[n.name];
                    rx = Math.max(0, n.rx - p.rx) * 8 / 1e6 / dt;
                    tx = Math.max(0, n.tx - p.tx) * 8 / 1e6 / dt;
                }
                return row(esc(n.name), `↓ ${rx.toFixed(2)} · ↑ ${tx.toFixed(2)}`, `Total ↓ ${fmtB(n.rx)} · ↑ ${fmtB(n.tx)}`);
            }).join('') || '<div class="res-sub">Tidak ada interface</div>';
            prevNet = {t: d.time, data: Object.fromEntries(d.net.map(n => [n.name, n]))};

            $('svc').innerHTML = d.services.length
                ? d.services.map(s => row(esc(s.name), `<span class="res-badge ${s.state === 'active' ? 'ok' : (s.state === 'failed' ? 'bad' : '')}">${esc(s.state)}</span>`)).join('')
                : '<div class="res-sub">Status layanan tidak tersedia</div>';

            $('procs').innerHTML =
                '<div class="res-sub">Berdasarkan CPU</div>' +
                d.procs.cpu.map(p => row(esc(p.name), p.cpu + '%', 'PID ' + p.pid)).join('') +
                '<div class="res-sub" style="margin-top:10px">Berdasarkan RAM</div>' +
                d.procs.mem.map(p => row(esc(p.name), fmtB(p.rss), 'PID ' + p.pid)).join('');

            $('upd').textContent = 'Diperbarui ' + new Date().toLocaleTimeString('id-ID');
        }

        async function load() {
            try {
                const r = await fetch('/resource/data', {headers: {'Accept': 'application/json'}});
                if (!r.ok) throw new Error(r.status);
                render(await r.json());
            } catch (e) { $('upd').textContent = 'Gagal memuat (' + e.message + ')'; }
        }

        let timer = null;
        const start = () => { if (!timer) timer = setInterval(load, 5000); };
        const stop = () => { clearInterval(timer); timer = null; };
        document.addEventListener('visibilitychange', () => { if (document.hidden) stop(); else { load(); start(); } });
        if (!document.hidden) { load(); start(); }
    })();
    </script>

    @include('partials.billing-launcher')
</body>
</html>
