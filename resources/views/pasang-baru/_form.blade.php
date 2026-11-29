<form method="POST" action="{{ route('pasang-baru.store') }}" id="pb-form" class="pb-card" autocomplete="off">
        @csrf
        <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">

        <h2>Data pelanggan</h2>
        <div class="pb-grid">
            <label>Nama
                <input name="name" value="{{ old('name') }}" maxlength="150" required>
            </label>
            <label>WhatsApp
                <input name="whatsapp" value="{{ old('whatsapp') }}" maxlength="30" inputmode="tel">
            </label>
            <label class="pb-wide">Alamat
                <textarea name="address" rows="2" maxlength="5000">{{ old('address') }}</textarea>
            </label>
        </div>

        <h2>Penempatan</h2>
        <div class="pb-grid">
            <label>Wilayah
                <select name="wilayah_id" id="pb-wilayah" required>
                    <option value="">Pilih wilayah</option>
                    @foreach($wilayah as $w)
                        <option value="{{ $w->id }}"
                            @selected((string) old('wilayah_id', $wilayah->count() === 1 ? $w->id : '') === (string) $w->id)>
                            {{ $w->name ?? $w->nama ?? ('Wilayah #'.$w->id) }}
                        </option>
                    @endforeach
                </select>
            </label>
            <label>Router
                <select name="network_router_id" id="pb-router" required>
                    <option value="">Pilih router</option>
                    @foreach($routers as $r)
                        <option value="{{ $r->id }}" @selected((string) old('network_router_id') === (string) $r->id)>
                            {{ $r->name ?? $r->host }}
                        </option>
                    @endforeach
                </select>
            </label>
            <label>Paket internet
                <select name="internet_package_id" id="pb-package" required>
                    <option value="">Pilih paket</option>
                    @foreach($packages as $p)
                        <option value="{{ $p->id }}" @selected((string) old('internet_package_id') === (string) $p->id)>
                            {{ $p->name ?? ('Paket #'.$p->id) }}
                        </option>
                    @endforeach
                </select>
            </label>
        </div>

        <h2>Akun PPPoE</h2>
        <div class="pb-grid">
            <label>Username
                <input name="pppoe_username" id="pb-username" value="{{ old('pppoe_username') }}"
                    maxlength="100" required autocapitalize="off" spellcheck="false">
            </label>
            <label>Password
                <span class="pb-pass">
                    <input type="password" name="pppoe_password" id="pb-password"
                        maxlength="128" required autocomplete="new-password">
                    <button type="button" id="pb-pass-toggle">Tampilkan</button>
                </span>
            </label>
        </div>

        <h2>Tagihan</h2>
        <div class="pb-grid">
            <label>Tanggal mulai
                <input type="date" name="started_at" value="{{ old('started_at', $today) }}" required>
            </label>
            <label>Tanggal tagihan
                <input type="number" name="invoice_day" min="1" max="31"
                    value="{{ old('invoice_day') }}"
                    placeholder="{{ $defaultInvoiceDay ? 'Bawaan: '.$defaultInvoiceDay : 'Wajib diisi' }}">
            </label>
            <label>Harga
                <select name="price_mode" id="pb-price-mode">
                    <option value="package" @selected(old('price_mode', 'package') === 'package')>Sesuai paket</option>
                    <option value="custom" @selected(old('price_mode') === 'custom')>Harga khusus</option>
                </select>
            </label>
            <label id="pb-custom-wrap">Harga khusus per bulan
                <input type="number" name="custom_monthly_price" min="0" max="1000000000"
                    value="{{ old('custom_monthly_price') }}">
            </label>
            <label class="pb-check">
                <input type="hidden" name="tax_enabled" value="0">
                <input type="checkbox" name="tax_enabled" value="1" @checked(old('tax_enabled') == '1')>
                Kenakan pajak
            </label>
            <label class="pb-wide">Tagihan pertama
                <select name="first_billing_mode" required>
                    <option value="prorata" @selected(old('first_billing_mode', 'prorata') === 'prorata')>Prorata: tagih hari sejak tanggal mulai sampai sebelum tanggal tagihan berikutnya</option>
                    <option value="full" @selected(old('first_billing_mode') === 'full')>Penuh: tagih satu bulan penuh untuk periode pertama</option>
                    <option value="skip" @selected(old('first_billing_mode') === 'skip')>Lewati: periode pertama tidak ditagih</option>
                </select>
            </label>
            <label class="pb-wide">Catatan
                <textarea name="notes" rows="2" maxlength="5000">{{ old('notes') }}</textarea>
            </label>
        </div>

        <h2>Biaya pemasangan</h2>
        <div class="pb-grid">
            <label>Biaya pemasangan diterima (Rp)
                <input type="number" name="install_fee" id="pb-fee" min="0" max="1000000000"
                    inputmode="numeric" value="{{ old('install_fee') }}" placeholder="Kosongkan jika gratis">
            </label>
            <label>Modal perangkat dan material (Rp)
                <input type="number" name="install_cost" id="pb-cost" min="0" max="1000000000"
                    inputmode="numeric" value="{{ old('install_cost') }}" placeholder="Kosongkan jika tidak ada">
            </label>
            <label>Metode
                <select name="install_method">
                    <option value="cash" @selected(old('install_method', 'cash') === 'cash')>Tunai</option>
                    <option value="transfer" @selected(old('install_method') === 'transfer')>Transfer bank</option>
                </select>
            </label>
            <label>Referensi (opsional)
                <input name="install_reference" maxlength="120" value="{{ old('install_reference') }}">
            </label>
            <label class="pb-wide">Keterangan modal (opsional)
                <input name="install_cost_note" maxlength="200" value="{{ old('install_cost_note') }}"
                    placeholder="Contoh: ONU, kabel drop 100 m">
            </label>
        </div>
        <p class="pb-profit" id="pb-profit" hidden></p>
        <p class="pb-hint">Biaya yang diterima dicatat sebagai penerimaan dan menghasilkan nota. Modal dicatat sebagai pengeluaran Pembelian perangkat. Alat yang dibeli borongan sebaiknya dicatat lewat menu Pengeluaran, bukan di sini.</p>

        <div class="pb-form-actions">
    <button type="button" class="pb-cancel" data-pb-close>Tutup</button>
    <button type="submit" class="pb-submit" id="pb-submit">Simpan dan buat akun di router</button>
</div>
    </form>
