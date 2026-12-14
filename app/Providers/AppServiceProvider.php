<?php

namespace App\Providers;

use App\Models\Penjualan;
use App\Models\Pesanan;
use App\Models\Produk;
use App\Support\TokoCache;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Cache dasbor dan katalog langsung kedaluwarsa bila datanya berubah.
        foreach ([Produk::class, Penjualan::class, Pesanan::class] as $model) {
            $model::saved(fn () => TokoCache::bump());
            $model::deleted(fn () => TokoCache::bump());
        }
    }
}
