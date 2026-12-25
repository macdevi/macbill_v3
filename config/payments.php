<?php

return [
    /*
    | Gateway yang dipakai portal pelanggan: 'tripay' atau 'midtrans'.
    | Diatur lewat PAYMENT_GATEWAY di .env.
    */
    'gateway' => env('PAYMENT_GATEWAY', 'tripay'),
];
