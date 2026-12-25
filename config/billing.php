<?php

return [
    // Jika true, cron boleh menerbitkan invoice pertama pelanggan yang belum pernah punya invoice
    // (misalnya hasil migrasi dari v2) dengan harga penuh. Matikan lagi setelah migrasi selesai.
    'auto_first_invoice' => (bool) env('BILLING_AUTO_FIRST_INVOICE', false),

    // Jika true, perintah olt:link menautkan ONU ke pelanggan otomatis dari sesi PPPoE.
    // Hanya menulis ke database aplikasi. Mati secara bawaan.
    'olt_auto_link' => (bool) env('OLT_AUTO_LINK', false),
];
