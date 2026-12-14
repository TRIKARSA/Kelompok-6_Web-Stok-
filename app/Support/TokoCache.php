<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Cache terpilih dengan masa berlaku (TTL) yang diatur di config/toko.php atau .env.
 *
 * Hanya data baca-berat yang aman sedikit terlambat yang di-cache (rekap dasbor,
 * katalog pelanggan). Kasir, checkout, status pembayaran, stok saat transaksi,
 * chatbot, dan data akun TIDAK di-cache.
 *
 * Semua key membawa "versi". Setiap perubahan Produk/Penjualan/Pesanan memanggil bump(),
 * sehingga cache lama otomatis tidak terpakai, dan sisanya hilang sendiri setelah TTL.
 * (Store database tidak mendukung tag, jadi dipakai versi.)
 */
class TokoCache
{
    private const VERSION_KEY = 'toko:versi';

    /**
     * @template T
     *
     * @param  string  $grup  kunci TTL di config('toko.cache.ttl'), mis. 'dasbor'
     * @param  Closure(): T  $callback  harus mengembalikan data sederhana (array/skalar)
     * @return T
     */
    public static function ingat(string $grup, string $kunci, Closure $callback): mixed
    {
        $ttl = self::ttl($grup);

        if ($ttl <= 0) {
            return $callback();
        }

        return Cache::remember(
            'toko:'.self::versi().':'.$grup.':'.sha1($kunci),
            $ttl,
            $callback
        );
    }

    /** TTL dalam detik; 0 berarti cache dimatikan. */
    public static function ttl(string $grup): int
    {
        if (! config('toko.cache.aktif', true)) {
            return 0;
        }

        return max(0, (int) config("toko.cache.ttl.$grup", 0));
    }

    /** Membuat seluruh cache toko kedaluwarsa seketika. */
    public static function bump(): void
    {
        Cache::forever(self::VERSION_KEY, (string) Str::uuid());
    }

    private static function versi(): string
    {
        $versi = Cache::get(self::VERSION_KEY);

        if (! $versi) {
            $versi = (string) Str::uuid();
            Cache::forever(self::VERSION_KEY, $versi);
        }

        return $versi;
    }
}
