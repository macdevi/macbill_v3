@php
    $manualHasErrors = $errors->hasAny([
        'manual_bank_name', 'manual_account_number', 'manual_account_holder',
        'manual_admin_whatsapp', 'qris', 'remove_qris', 'payment_gateway',
    ]);
@endphp
<form id='manual-payment-panel' method='POST' action='{{ route('billing-settings.manual-payment') }}' enctype='multipart/form-data' autocomplete='off' style='display:none'>
    @csrf
    @method('PUT')

    <p class='settings-help' style='margin-top:18px'>Rekening dan QRIS ini tampil di portal pelanggan. Menyimpan akan mengaktifkan gateway Manual.</p>

    <div class='settings-field' style='margin-top:18px'>
        <label for='manual-bank'>Nama bank</label>
        <input id='manual-bank' name='manual_bank_name' list='manual-banks' required maxlength='60'
            value='{{ old('manual_bank_name', $manual['bank']) }}'>
        <datalist id='manual-banks'>
            @foreach (['BNI', 'BCA', 'BRI', 'Mandiri', 'BSI', 'CIMB Niaga', 'Permata', 'Danamon', 'BTN', 'SeaBank', 'Jago', 'DANA', 'GoPay', 'OVO'] as $bank)
                <option value='{{ $bank }}'></option>
            @endforeach
        </datalist>
        <p class='settings-help'>Pilih dari daftar atau ketik nama bank atau dompet digital lain.</p>
    </div>

    <div class='settings-field' style='margin-top:18px'>
        <label for='manual-account'>Nomor rekening</label>
        <input id='manual-account' name='manual_account_number' required maxlength='40' inputmode='numeric'
            value='{{ old('manual_account_number', $manual['account']) }}'>
    </div>

    <div class='settings-field' style='margin-top:18px'>
        <label for='manual-holder'>Atas nama</label>
        <input id='manual-holder' name='manual_account_holder' required maxlength='100'
            value='{{ old('manual_account_holder', $manual['holder']) }}'>
    </div>

    <div class='settings-field' style='margin-top:18px'>
        <label for='manual-wa'>Nomor WhatsApp admin (opsional)</label>
        <input id='manual-wa' name='manual_admin_whatsapp' maxlength='30' inputmode='tel' placeholder='0812xxxxxxx'
            value='{{ old('manual_admin_whatsapp', $manual['whatsapp']) }}'>
        <p class='settings-help'>Dipakai tombol Konfirmasi lewat WhatsApp bila wilayah pelanggan belum punya nomor admin sendiri. Kosongkan untuk menyembunyikan tombol itu.</p>
    </div>

    <div class='settings-field' style='margin-top:18px'>
        <label for='manual-qris'>QRIS</label>
        @if ($manual['has_qris'])
            <img src='{{ route('billing-settings.manual-qris') }}?v={{ md5($manual['qris_path']) }}' alt='QRIS saat ini'
                style='display:block;max-width:220px;width:100%;border:1px solid #8884;border-radius:8px;margin-bottom:8px'>
            <label style='display:flex;gap:8px;align-items:center;margin:8px 0'>
                <input type='checkbox' name='remove_qris' value='1'> Hapus QRIS ini
            </label>
        @else
            <p class='settings-help' style='margin:0 0 8px'>Belum ada QRIS.</p>
        @endif
        <input id='manual-qris' name='qris' type='file' accept='image/png,image/jpeg,image/webp'>
        <p class='settings-help'>PNG, JPG, atau WebP, maksimal 2 MB. Unggah QRIS statis tanpa nominal. Kosongkan jika tidak ingin mengganti.</p>
    </div>

    <div class='settings-save-row'>
        <p>Perubahan langsung tampil di halaman bayar pelanggan.</p>
        <button class='settings-save' type='submit'>Simpan dan aktifkan Manual</button>
    </div>
</form>

<script>
(function () {
    var sel = document.getElementById('payment-gateway');
    var panel = document.getElementById('manual-payment-panel');
    if (!sel || !panel) return;

    var form = sel.form;
    var field = sel.closest('.settings-field');
    var body = sel.closest('.settings-menu-body');
    if (!form || !field || !body) return;

    body.appendChild(panel);

    var hasErrors = {{ $manualHasErrors ? 'true' : 'false' }};

    if (hasErrors) {
        sel.value = 'manual';
        var holder = sel.closest('details');
        if (holder) holder.open = true;
    }

    function apply() {
        var manual = sel.value === 'manual';

        Array.prototype.forEach.call(form.children, function (el) {
            if (el !== field) el.style.display = manual ? 'none' : '';
        });

        Array.prototype.forEach.call(body.children, function (el) {
            if (el !== form && el !== panel) el.style.display = manual ? 'none' : '';
        });

        panel.style.display = manual ? '' : 'none';
    }

    sel.addEventListener('change', apply);
    apply();
})();
</script>
