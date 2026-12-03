<?php

return [
    // Konfigurasi akun awal produksi dibaca lewat config() agar tetap tersedia
    // setelah perintah php artisan config:cache dijalankan pada kontainer produksi.
    'admin' => [
        'name' => env('PRODUCTION_ADMIN_NAME', 'Admin DriveEase'),
        'email' => env('PRODUCTION_ADMIN_EMAIL'),
        'password' => env('PRODUCTION_ADMIN_PASSWORD'),
        'phone' => env('PRODUCTION_ADMIN_PHONE', '081234567890'),
    ],
    'staff' => [
        'name' => env('PRODUCTION_STAFF_NAME', 'Staf Operasional DriveEase'),
        'email' => env('PRODUCTION_STAFF_EMAIL'),
        'password' => env('PRODUCTION_STAFF_PASSWORD'),
        'phone' => env('PRODUCTION_STAFF_PHONE', '081234567891'),
    ],
    'seed_initial_fleet' => (bool) env('PRODUCTION_SEED_INITIAL_FLEET', true),
];
