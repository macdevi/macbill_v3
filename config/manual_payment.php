<?php

return [
    // Isi MANUAL_PAYMENT_ENABLED=true di .env untuk menampilkan QRIS/transfer manual
    // dan menyembunyikan Midtrans dari halaman bayar portal.
    'enabled' => (bool) env('MANUAL_PAYMENT_ENABLED', false),
    'bank_name' => env('MANUAL_PAYMENT_BANK', 'BNI'),
    'account_number' => env('MANUAL_PAYMENT_ACCOUNT', ''),
    'account_holder' => env('MANUAL_PAYMENT_HOLDER', ''),
    // Berkas gambar QRIS di dalam folder public.
    'qris_image' => env('MANUAL_PAYMENT_QRIS', 'images/pay/qris-bni.png'),
    // Cadangan bila wilayah pelanggan belum punya nomor WhatsApp admin.
    'admin_whatsapp' => env('MANUAL_PAYMENT_ADMIN_WA', ''),
];
