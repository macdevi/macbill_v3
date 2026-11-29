<script>
(function () {
    var cfg = @json($config);
    var w = document.getElementById('pb-wilayah');
    var r = document.getElementById('pb-router');
    var p = document.getElementById('pb-package');

    function member(list, id) {
        return (list || []).indexOf(parseInt(id, 10)) !== -1;
    }

    function syncPackages() {
        Array.prototype.forEach.call(p.options, function (o) {
            if (!o.value) return;
            o.disabled = !r.value || !member(cfg.packageRouters[o.value], r.value);
        });
        if (p.selectedOptions[0] && p.selectedOptions[0].disabled) p.value = '';
    }

    function syncRouters() {
        Array.prototype.forEach.call(r.options, function (o) {
            if (!o.value) return;
            o.disabled = cfg.enforced && !member(cfg.routerWilayah[o.value], w.value);
        });
        if (r.selectedOptions[0] && r.selectedOptions[0].disabled) r.value = '';
        syncPackages();
    }

    w.addEventListener('change', syncRouters);
    r.addEventListener('change', syncPackages);
    syncRouters();

    var mode = document.getElementById('pb-price-mode');
    var wrap = document.getElementById('pb-custom-wrap');
    function syncPrice() { wrap.hidden = mode.value !== 'custom'; }
    mode.addEventListener('change', syncPrice);
    syncPrice();

    var pass = document.getElementById('pb-password');
    var toggle = document.getElementById('pb-pass-toggle');
    toggle.addEventListener('click', function () {
        var show = pass.type === 'password';
        pass.type = show ? 'text' : 'password';
        toggle.textContent = show ? 'Sembunyikan' : 'Tampilkan';
    });

    var fee = document.getElementById('pb-fee');
    var cost = document.getElementById('pb-cost');
    var profit = document.getElementById('pb-profit');

    function rupiah(n) { return 'Rp' + Math.abs(n).toLocaleString('id-ID'); }

    function syncProfit() {
        var f = parseInt(fee.value, 10) || 0;
        var c = parseInt(cost.value, 10) || 0;
        if (f === 0 && c === 0) { profit.hidden = true; return; }
        var diff = f - c;
        profit.hidden = false;
        profit.className = 'pb-profit ' + (diff < 0 ? 'pb-loss' : 'pb-gain');
        profit.textContent = diff < 0
            ? 'Rugi ' + rupiah(diff) + ' (diterima ' + rupiah(f) + ', modal ' + rupiah(c) + '). Tetap dicatat.'
            : 'Selisih +' + rupiah(diff) + ' (diterima ' + rupiah(f) + ', modal ' + rupiah(c) + ').';
    }
    fee.addEventListener('input', syncProfit);
    cost.addEventListener('input', syncProfit);
    syncProfit();

    var form = document.getElementById('pb-form');
    var submit = document.getElementById('pb-submit');
    form.addEventListener('submit', function (e) {
        var user = document.getElementById('pb-username').value;
        var feeNow = parseInt(fee.value, 10) || 0;
        var costNow = parseInt(cost.value, 10) || 0;
        var recap = (feeNow > 0 || costNow > 0)
            ? '\n\nTercatat: penerimaan ' + rupiah(feeNow) + ', pengeluaran modal ' + rupiah(costNow) + '.'
            : '';
        if (!window.confirm('Akun PPPoE "' + user + '" akan dibuat di router sekarang.' + recap + '\n\nLanjutkan?')) {
            e.preventDefault();
            return;
        }
        submit.disabled = true;
        submit.textContent = 'Memproses...';
    });
})();
</script>
