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
        .res-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 12px; margin-top: 12px; }
        .res-box { border: 1px solid rgba(128, 128, 128, 0.25); border-radius: 12px; padding: 12px 14px; min-width: 0; }
        .res-label { font-size: 12px; opacity: 0.7; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 4px; }
        .res-value { font-size: 26px; font-weight: 600; margin: 2px 0; }
        .res-row { display: flex; justify-content: space-between; gap: 8px; font-size: 13px; margin-top: 10px; }
        .res-row span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .res-bar { height: 8px; background: rgba(128, 128, 128, 0.25); border-radius: 4px; overflow: hidden; margin-top: 4px; }
        .res-bar > div { height: 100%; background: #16a34a; transition: width 0.4s; }
        .res-bar.warn > div { background: #eab308; }
        .res-bar.crit > div { background: #dc2626; }
        .res-badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 12px; margin: 3px 4px 3px 0; border: 1px solid rgba(128, 128, 128, 0.35); }
        .res-badge.ok { background: rgba(22, 163, 74, 0.15); border-color: rgba(22, 163, 74, 0.5); }
        .res-badge.bad { background: rgba(220, 38, 38, 0.15); border-color: rgba(220, 38, 38, 0.5); }
        .res-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .res-table th, .res-table td { padding: 4px 0; text-align: left; }
        .res-table th { opacity: 0.7; font-weight: 500; font-size: 12px; }
        .res-table .r { text-align: right; }
    </style>
</head>
<body>
    @include('partials.billing-page-header', ['headerTitle' => 'Resource'])

    <main class='router-page'>
        <section class='router-card'>
            <div class='router-card-heading res-head'>
                <strong>Resource STB</strong>
                <span class='res-sub' id='upd'>Memuat...</span>
            </div>
            <div class='res-sub' id='host'></div>
            <div class='res-grid'>
                <div class='res-box'><div class='res-label'>CPU</div><div class='res-value' id='cpuTotal'>-</div><div class='res-sub' id='load'></div><div id='cpuBar'></div></div>
                <div class='res-box'><div class='res-label'>Suhu</div><div id='temps'></div></div>
                <div class='res-box'><div class='res-label'>RAM</div><div class='res-value' id='memPct'>-</div><div class='res-sub' id='memTxt'></div><div id='memBar'></div></div>
                <div class='res-box'><div class='res-label'>Swap</div><div class='res-value' id='swapPct'>-</div><div class='res-sub' id='swapTxt'></div><div id='swapBar'></div></div>
            </div>
        </section>

        <section class='router-card'>
            <div class='router-card-heading'><strong>Penyimpanan dan jaringan</strong></div>
            <div class='res-grid'>
                <div class='res-box'><div class='res-label'>Disk</div><div id='disks'></div></div>
                <div class='res-box'><div class='res-label'>Jaringan (Mbps)</div><div id='net'></div></div>
                <div class='res-box'><div class='res-label'>CPU per core</div><div id='cores'></div></div>
            </div>
        </section>

        <section class='router-card'>
            <div class='router-card-heading'><strong>Layanan dan proses</strong></div>
            <div class='res-grid'>
                <div class='res-box'><div class='res-label'>Layanan</div><div id='svc'></div></div>
                <div class='res-box'><div class='res-label'>Top proses (CPU)</div><div id='pCpu'></div></div>
                <div class='res-box'><div class='res-label'>Top proses (RAM)</div><div id='pMem'></div></div>
            </div>
        </section>
    </main>

    <script>
    (function () {
        const $ = id => document.getElementById(id);
        const esc = s => String(s).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
        const fmtB = b => b >= 1073741824 ? (b/1073741824).toFixed(2)+' GB' : (b/1048576).toFixed(0)+' MB';
        const cls = (p,w,c) => p >= c ? 'crit' : (p >= w ? 'warn' : '');
        const bar = (p,w,c) => `<div class="res-bar ${cls(p,w,c)}"><div style="width:${Math.min(p,100)}%"></div></div>`;
        const fmtUp = s => Math.floor(s/86400)+'h '+Math.floor(s%86400/3600)+'j '+Math.floor(s%3600/60)+'m';
        let prevNet = null;

        function render(d){
            $('host').textContent = d.host + ' · kernel ' + d.kernel + ' · uptime ' + fmtUp(d.uptime);

            $('cpuTotal').textContent = d.cpu.total + '%';
            $('load').textContent = `Load ${d.load.m1} / ${d.load.m5} / ${d.load.m15} · ${d.load.cores} core · ${d.procs.count} proses`;
            $('cpuBar').innerHTML = bar(d.cpu.total,70,90);

            $('temps').innerHTML = d.temps.length
                ? d.temps.map(t=>`<div class="res-row"><span>${esc(t.name)}</span><b>${t.c} °C</b></div>${bar(t.c,65,80)}`).join('')
                : '<div class="res-sub">Sensor suhu tidak ditemukan</div>';

            $('memPct').textContent = d.mem.pct + '%';
            $('memTxt').textContent = `${fmtB(d.mem.used)} / ${fmtB(d.mem.total)} · cache ${fmtB(d.mem.cached)}`;
            $('memBar').innerHTML = bar(d.mem.pct,75,90);

            if (d.swap.total > 0) {
                $('swapPct').textContent = d.swap.pct + '%';
                $('swapTxt').textContent = `${fmtB(d.swap.used)} / ${fmtB(d.swap.total)}`;
                $('swapBar').innerHTML = bar(d.swap.pct,50,80);
            } else {
                $('swapPct').textContent = '-';
                $('swapTxt').textContent = 'Tidak ada swap';
                $('swapBar').innerHTML = '';
            }

            $('disks').innerHTML = d.disks.map(k=>`<div class="res-row"><span>${esc(k.mount)} <small class="res-sub">${esc(k.dev)}</small></span><b>${k.pct}%</b></div><div class="res-sub">${fmtB(k.used)} / ${fmtB(k.total)} · ${esc(k.fs)}</div>${bar(k.pct,80,90)}`).join('');

            let html = '';
            d.net.forEach(n=>{
                let rx=0, tx=0;
                if (prevNet && prevNet.data[n.name] && d.time > prevNet.t) {
                    const dt = d.time - prevNet.t, p = prevNet.data[n.name];
                    rx = Math.max(0,(n.rx-p.rx))*8/1e6/dt;
                    tx = Math.max(0,(n.tx-p.tx))*8/1e6/dt;
                }
                html += `<div class="res-row"><span>${esc(n.name)}</span><b>↓ ${rx.toFixed(2)} · ↑ ${tx.toFixed(2)}</b></div><div class="res-sub">Total ↓ ${fmtB(n.rx)} · ↑ ${fmtB(n.tx)}</div>`;
            });
            $('net').innerHTML = html || '<div class="res-sub">Tidak ada interface</div>';
            prevNet = {t:d.time, data:Object.fromEntries(d.net.map(n=>[n.name,n]))};

            $('cores').innerHTML = d.cpu.cores.map((c,i)=>`<div class="res-row"><span>Core ${i}</span><b>${c.pct}%${c.mhz?' · '+c.mhz+' MHz':''}</b></div>${bar(c.pct,70,90)}`).join('');

            $('svc').innerHTML = d.services.length
                ? d.services.map(s=>`<span class="res-badge ${s.state==='active'?'ok':(s.state==='failed'?'bad':'')}">${esc(s.name)}: ${esc(s.state)}</span>`).join('')
                : '<div class="res-sub">Status layanan tidak tersedia</div>';

            $('pCpu').innerHTML = '<table class="res-table"><tr><th>Proses</th><th class="r">PID</th><th class="r">CPU</th></tr>' + d.procs.cpu.map(p=>`<tr><td>${esc(p.name)}</td><td class="r">${p.pid}</td><td class="r">${p.cpu}%</td></tr>`).join('') + '</table>';
            $('pMem').innerHTML = '<table class="res-table"><tr><th>Proses</th><th class="r">PID</th><th class="r">RAM</th></tr>' + d.procs.mem.map(p=>`<tr><td>${esc(p.name)}</td><td class="r">${p.pid}</td><td class="r">${fmtB(p.rss)}</td></tr>`).join('') + '</table>';

            $('upd').textContent = 'Diperbarui ' + new Date().toLocaleTimeString('id-ID');
        }

        async function load(){
            try {
                const r = await fetch('/resource/data', {headers:{'Accept':'application/json'}});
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
