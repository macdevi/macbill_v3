<?php

return [
    /*
    | Mode: 'sandbox' atau 'production'. Kunci hanya dibaca dari .env.
    */
    'mode' => env('TRIPAY_MODE', 'sandbox'),
    'merchant_code' => env('TRIPAY_MERCHANT_CODE'),
    'api_key' => env('TRIPAY_API_KEY'),
    'private_key' => env('TRIPAY_PRIVATE_KEY'),

    /*
    | Channel yang dibuka untuk portal pelanggan. Batas nominal dan masa
    | berlaku mengikuti dokumentasi Tripay (tripay.co.id/developer).
    | 'method' adalah nilai billing_receipts.method di ledger.
    | 'expire_minutes' mengikuti keputusan pemilik: QRIS 60 menit,
    | minimarket 6 jam (360 menit).
    */
    'channels' => [
        'QRIS2' => [
            'label' => 'QRIS',
            'method' => 'qris',
            'min' => 1000,
            'max' => 5000000,
            'expire_minutes' => 60,
        ],
        'ALFAMART' => [
            'label' => 'Alfamart',
            'method' => 'minimarket',
            'min' => 10000,
            'max' => 2500000,
            'expire_minutes' => 360,
        ],
        'INDOMARET' => [
            'label' => 'Indomaret',
            'method' => 'minimarket',
            'min' => 10000,
            'max' => 2500000,
            'expire_minutes' => 360,
        ],
        'ALFAMIDI' => [
            'label' => 'Alfamidi',
            'method' => 'minimarket',
            'min' => 5000,
            'max' => 2500000,
            'expire_minutes' => 360,
        ],
    ],
];
