<?php

namespace Tests\Feature;

use App\Models\Penjualan;
use App\Models\Produk;
use App\Models\User;
use App\Support\TokoCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CacheTokoTest extends TestCase
{
    use RefreshDatabase;

    public function test_katalog_pelanggan_di_cache_dan_hilang_saat_produk_berubah(): void
    {
        config(['toko.cache.ttl.katalog' => 300]);
        $pelanggan = User::factory()->pelanggan()->create();
        $produk = Produk::factory()->create(['nama_produk' => 'Kopi Cache', 'stok' => 10]);

        $this->actingAs($pelanggan)->get('/dashboard')->assertSee('Kopi Cache');

        // Perubahan langsung ke DB (tanpa event model) belum terlihat: bukti respons dari cache.
        DB::table('produk')->where('id', $produk->id)->update(['nama_produk' => 'Kopi Diubah']);
        $this->actingAs($pelanggan)->get('/dashboard')->assertSee('Kopi Cache')->assertDontSee('Kopi Diubah');

        // Perubahan lewat model mengosongkan cache.
        Produk::find($produk->id)->update(['stok' => 9]);
        $this->actingAs($pelanggan)->get('/dashboard')->assertSee('Kopi Diubah');
    }

    public function test_ttl_nol_mematikan_cache(): void
    {
        config(['toko.cache.ttl.katalog' => 0]);
        $pelanggan = User::factory()->pelanggan()->create();
        $produk = Produk::factory()->create(['nama_produk' => 'Teh Awal']);

        $this->actingAs($pelanggan)->get('/dashboard')->assertSee('Teh Awal');
        DB::table('produk')->where('id', $produk->id)->update(['nama_produk' => 'Teh Baru']);
        $this->actingAs($pelanggan)->get('/dashboard')->assertSee('Teh Baru');
    }

    public function test_data_cache_hilang_setelah_ttl(): void
    {
        config(['toko.cache.ttl.dasbor' => 60]);
        $hitung = 0;
        $ambil = function () use (&$hitung) {
            return TokoCache::ingat('dasbor', 'x', function () use (&$hitung) {
                return ++$hitung;
            });
        };

        $this->assertSame(1, $ambil());
        $this->assertSame(1, $ambil());

        $this->travel(61)->seconds();
        $this->assertSame(2, $ambil());
    }

    public function test_dasbor_staf_di_cache_dan_hilang_saat_penjualan_berubah(): void
    {
        config(['toko.cache.ttl.dasbor' => 300]);
        $pemilik = User::factory()->pemilik()->create();
        $produk = Produk::factory()->create(['stok' => 1]);

        $this->actingAs($pemilik)->get('/dashboard')->assertOk();
        Cache::flush(); // pastikan hanya versi yang diuji di bawah
        $this->actingAs($pemilik)->get('/dashboard')->assertOk();

        $versiLama = Cache::get('toko:versi');
        Penjualan::factory()->create(['produk_id' => $produk->id]);
        $this->assertNotSame($versiLama, Cache::get('toko:versi'));
    }
}
