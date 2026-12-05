@php
    $useOld = old('_dialog') === $dialogId;
    $field = fn (string $key, mixed $default = null) => $useOld ? old($key, $default) : $default;
@endphp
<form method='POST' action='{{ $olt ? route('olts.update', $olt) : route('olts.store') }}'>
    @csrf
    @if ($olt)
        @method('PUT')
    @endif
    <input type='hidden' name='_dialog' value='{{ $dialogId }}'>

    @if ($errors->any() && $useOld)
        <div class='router-error' role='alert'>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <label for='{{ $dialogId }}-name'>Nama OLT</label>
    <input id='{{ $dialogId }}-name' name='name' required maxlength='100'
        value='{{ $field('name', $olt?->name) }}' placeholder='OLT Pusat'>

    <label for='{{ $dialogId }}-vendor'>Merek</label>
    <select id='{{ $dialogId }}-vendor' name='vendor' required>
        @foreach (\App\Models\Olt::VENDORS as $key => $label)
            <option value='{{ $key }}' @selected($field('vendor', $olt?->vendor) === $key)>{{ $label }}</option>
        @endforeach
    </select>

    <div class='router-form-row'>
        <div>
            <label for='{{ $dialogId }}-host'>IP / hostname</label>
            <input id='{{ $dialogId }}-host' name='host' required maxlength='253'
                value='{{ $field('host', $olt?->host) }}'
                autocapitalize='none' spellcheck='false'>
        </div>
        <div>
            <label for='{{ $dialogId }}-port'>Port SNMP (UDP)</label>
            <input id='{{ $dialogId }}-port' name='snmp_port' type='number' min='1' max='65535' required
                value='{{ $field('snmp_port', $olt?->snmp_port ?? 161) }}'>
        </div>
    </div>

    <div class='router-form-row'>
        <div>
            <label for='{{ $dialogId }}-version'>Versi SNMP</label>
            <select id='{{ $dialogId }}-version' name='snmp_version'>
                <option value='2c' @selected($field('snmp_version', $olt?->snmp_version ?? '2c') === '2c')>v2c</option>
                <option value='1' @selected($field('snmp_version', $olt?->snmp_version) === '1')>v1</option>
            </select>
        </div>
        <div>
            <label for='{{ $dialogId }}-pon'>Jumlah port PON <span>(opsional)</span></label>
            <input id='{{ $dialogId }}-pon' name='pon_ports' type='number' min='1' max='128'
                value='{{ $field('pon_ports', $olt?->pon_ports) }}'>
        </div>
    </div>

    <label for='{{ $dialogId }}-community'>Community SNMP <span>{{ $olt ? '(kosongkan jika tidak diganti)' : '' }}</span></label>
    <input id='{{ $dialogId }}-community' name='snmp_community' type='password' maxlength='255'
        autocomplete='new-password' @required(! $olt)>

    <label for='{{ $dialogId }}-wilayah'>Wilayah</label>
    <select id='{{ $dialogId }}-wilayah' name='wilayah_id'>
        <option value=''>Tanpa wilayah</option>
        @foreach ($areas as $area)
            <option value='{{ $area->id }}' @selected((int) $field('wilayah_id', $olt?->wilayah_id) === $area->id)>{{ $area->name }}</option>
        @endforeach
    </select>

    <div class='router-modal-actions'>
        <button class='router-save' type='submit'>Simpan OLT</button>
        <button class='rm-button' type='button' data-close>Batal</button>
    </div>
    <p class='router-help'>Menyimpan tidak menghubungi perangkat. Community disimpan terenkripsi dan tidak pernah ditampilkan ulang.</p>
</form>
