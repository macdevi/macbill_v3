<?php

return [
    /*
    | Mode: 'sandbox' atau 'production'. Kunci hanya dibaca dari .env.
    | server_key: otorisasi API (Basic Auth).
    | signature_key: Signature Secret Key untuk memverifikasi notifikasi.
    | Jika kosong, dipakai server_key (akun lama).
    */
    'mode' => env('MIDTRANS_MODE', 'sandbox'),
    'server_key' => env('MIDTRANS_SERVER_KEY'),
    'signature_key' => env('MIDTRANS_SIGNATURE_KEY'),

    /*
    | Opsional: URL notifikasi per transaksi (header X-Override-Notification).
    | Berguna untuk staging. Kosong = pakai Payment Notification URL di dashboard.
    */
    'notification_url' => env('MIDTRANS_NOTIFICATION_URL'),

    'email_domain' => env('MIDTRANS_EMAIL_DOMAIN', 'macdev.my.id'),

    /*
    | Channel portal. Fee ditanggung pelanggan dan dihitung di sini:
    | tagihan = ceil((nominal + fee_flat) / (1 - fee_percent / 100)).
    | ISI fee_percent dan fee_flat SESUAI tarif di akun Midtrans Anda,
    | kalau tidak, selisihnya Anda yang menanggung.
    | Batas min/max konservatif, sesuaikan dengan ketentuan Midtrans.
    | 'method' adalah nilai billing_receipts.method di ledger.
    */
    'channels' => [
        'QRIS' => [
            'label' => 'QRIS',
            'method' => 'qris',
            'payment_type' => 'qris',
            'min' => 1000,
            'max' => 5000000,
            'expire_minutes' => 60,
            'fee_percent' => (float) env('MIDTRANS_FEE_QRIS_PERCENT', 0.7),
            'fee_flat' => (int) env('MIDTRANS_FEE_QRIS_FLAT', 0),
        ],
        'ALFAMART' => [
            'label' => 'Alfamart / Alfamidi',
            'method' => 'minimarket',
            'payment_type' => 'cstore',
            'store' => 'alfamart',
            'enabled' => (bool) env('MIDTRANS_ALFAMART_ENABLED', true),
            'min' => 10000,
            'max' => 2500000,
            'expire_minutes' => 360,
            'fee_percent' => (float) env('MIDTRANS_FEE_ALFAMART_PERCENT', 0),
            'fee_flat' => (int) env('MIDTRANS_FEE_ALFAMART_FLAT', 0),
        ],
        'INDOMARET' => [
            'label' => 'Indomaret',
            'method' => 'minimarket',
            'payment_type' => 'cstore',
            'store' => 'indomaret',
            'enabled' => (bool) env('MIDTRANS_INDOMARET_ENABLED', true),
            'min' => 10000,
            'max' => 2500000,
            'expire_minutes' => 360,
            'fee_percent' => (float) env('MIDTRANS_FEE_INDOMARET_PERCENT', 0),
            'fee_flat' => (int) env('MIDTRANS_FEE_INDOMARET_FLAT', 0),
        ],
        'BCA_VA' => [
            'label' => 'BCA Virtual Account',
            'method' => 'va',
            'payment_type' => 'bank_transfer',
            'bank' => 'bca',
            'min' => 10000,
            'max' => 10000000,
            'expire_minutes' => 1440,
            'fee_percent' => (float) env('MIDTRANS_FEE_BCA_VA_PERCENT', 0),
            'fee_flat' => (int) env('MIDTRANS_FEE_BCA_VA_FLAT', 0),
        ],
        'BNI_VA' => [
            'label' => 'BNI Virtual Account',
            'method' => 'va',
            'payment_type' => 'bank_transfer',
            'bank' => 'bni',
            'min' => 10000,
            'max' => 10000000,
            'expire_minutes' => 1440,
            'fee_percent' => (float) env('MIDTRANS_FEE_BNI_VA_PERCENT', 0),
            'fee_flat' => (int) env('MIDTRANS_FEE_BNI_VA_FLAT', 0),
        ],
        'BRI_VA' => [
            'label' => 'BRI Virtual Account',
            'method' => 'va',
            'payment_type' => 'bank_transfer',
            'bank' => 'bri',
            'min' => 10000,
            'max' => 10000000,
            'expire_minutes' => 1440,
            'fee_percent' => (float) env('MIDTRANS_FEE_BRI_VA_PERCENT', 0),
            'fee_flat' => (int) env('MIDTRANS_FEE_BRI_VA_FLAT', 0),
        ],
    ],
];
