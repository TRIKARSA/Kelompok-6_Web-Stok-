<?php

return [

    /*
    | Ambang stok menipis: produk dengan stok <= nilai ini dianggap menipis.
    */
    'stok_menipis' => (int) env('TOKO_STOK_MENIPIS', 5),

    /*
    | Cache. Hanya data baca-berat yang di-cache; kasir, checkout, pembayaran,
    | chatbot, dan akun tidak pernah di-cache.
    | TTL dalam detik (data hilang otomatis setelah waktu ini). 0 = tanpa cache.
    | Cache juga dikosongkan otomatis tiap produk, penjualan, atau pesanan berubah.
    */
    /*
    | Backup database (php artisan db:backup / db:restore / db:rollback).
    | Biarkan *_binary kosong bila mysqldump dan mysql ada di PATH.
    */
    'backup' => [
        'direktori' => storage_path('app/backups'),
        'simpan' => (int) env('BACKUP_SIMPAN', 14),
        'dump_binary' => env('DB_DUMP_BINARY'),
        'client_binary' => env('DB_CLIENT_BINARY'),
    ],

    'cache' => [
        'aktif' => (bool) env('TOKO_CACHE_AKTIF', true),
        'ttl' => [
            'dasbor' => (int) env('CACHE_TTL_DASBOR', 60),
            'katalog' => (int) env('CACHE_TTL_KATALOG', 120),
        ],
    ],

];
