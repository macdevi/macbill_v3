<?php

return [
    // Jika true, cron boleh menerbitkan invoice pertama pelanggan yang belum pernah punya invoice
    // (misalnya hasil migrasi dari v2) dengan harga penuh. Matikan lagi setelah migrasi selesai.
    'auto_first_invoice' => (bool) env('BILLING_AUTO_FIRST_INVOICE', false),
];
