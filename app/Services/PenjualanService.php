<?php

namespace App\Services;

use App\Support\TokoCache;
use App\Models\Penjualan;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PenjualanService
{
    /**
     * Catat satu penjualan dan kurangi stok dalam satu transaksi DB.
     * Baris produk dikunci (lockForUpdate) agar stok tidak balapan.
     *
     * @throws ValidationException bila produk tidak ada, stok habis, atau jumlah melebihi stok.
     */
    public function catat(User $user, int $produkId, int $jumlah): Penjualan
    {
        return DB::transaction(function () use ($user, $produkId, $jumlah) {
            $produk = Produk::query()->whereKey($produkId)->lockForUpdate()->first();

            if (! $produk) {
                throw ValidationException::withMessages(['produk_id' => 'Produk tidak ditemukan.']);
            }

            if ($produk->stok === 0) {
                throw ValidationException::withMessages([
                    'jumlah' => 'Stok "'.$produk->nama_produk.'" sedang habis. Penjualan tidak dapat dicatat.',
                ]);
            }

            if ($jumlah > $produk->stok) {
                throw ValidationException::withMessages([
                    'jumlah' => 'Jumlah melebihi stok. Stok "'.$produk->nama_produk.'" tersisa '.$produk->stok.'.',
                ]);
            }

            $penjualan = Penjualan::create([
                'produk_id' => $produk->id,
                'user_id' => $user->id,
                'jumlah' => $jumlah,
                'total_harga' => $produk->harga_jual * $jumlah,
                'keuntungan' => ($produk->harga_jual - $produk->harga_beli) * $jumlah,
                'tanggal_penjualan' => now(),
            ]);

            $produk->decrement('stok', $jumlah);

            return $penjualan;
        });
    }

    /**
     * Catat beberapa barang sekaligus (keranjang) sebagai SATU pembelian tunai.
     * Semua barang memakai kode_transaksi yang sama. Kalau ada satu saja yang
     * stoknya kurang, seluruh pembelian dibatalkan dan tidak ada yang tersimpan.
     *
     * @param  array<int, array{produk_id: int|string, jumlah: int|string}>  $items
     * @return Collection<int, Penjualan>
     *
     * @throws ValidationException bila keranjang kosong, produk tidak ada, atau stok tidak cukup.
     */
    public function catatBanyak(User $user, array $items): Collection
    {
        // Gabungkan produk yang sama: [produk_id => total jumlah].
        $gabung = [];
        foreach ($items as $item) {
            $id = (int) ($item['produk_id'] ?? 0);
            $jumlah = (int) ($item['jumlah'] ?? 0);

            if ($id < 1 || $jumlah < 1) {
                throw ValidationException::withMessages([
                    'keranjang' => 'Setiap barang harus memiliki produk dan jumlah minimal 1.',
                ]);
            }

            $gabung[$id] = ($gabung[$id] ?? 0) + $jumlah;
        }

        if ($gabung === []) {
            throw ValidationException::withMessages(['keranjang' => 'Keranjang masih kosong.']);
        }

        ksort($gabung);

        return DB::transaction(function () use ($user, $gabung) {
            // Kunci semua baris produk sekaligus, urut id supaya tidak saling menunggu.
            $produk = Produk::query()
                ->whereIn('id', array_keys($gabung))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Periksa SEMUA barang dulu sebelum menyimpan apa pun.
            $pesan = [];
            foreach ($gabung as $id => $jumlah) {
                $p = $produk->get($id);

                if (! $p) {
                    $pesan[] = 'Ada produk di keranjang yang tidak ditemukan.';
                } elseif ($p->stok === 0) {
                    $pesan[] = 'Stok "'.$p->nama_produk.'" sedang habis.';
                } elseif ($jumlah > $p->stok) {
                    $pesan[] = 'Jumlah "'.$p->nama_produk.'" melebihi stok. Stok tersisa '.$p->stok.'.';
                }
            }

            if ($pesan !== []) {
                throw ValidationException::withMessages(['keranjang' => $pesan]);
            }

            $kode = 'TRX-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
            $waktu = now();
            $hasil = collect();

            foreach ($gabung as $id => $jumlah) {
                $p = $produk->get($id);

                $hasil->push(Penjualan::create([
                    'kode_transaksi' => $kode,
                    'produk_id' => $p->id,
                    'user_id' => $user->id,
                    'jumlah' => $jumlah,
                    'total_harga' => $p->harga_jual * $jumlah,
                    'keuntungan' => ($p->harga_jual - $p->harga_beli) * $jumlah,
                    'metode_pembayaran' => 'tunai',
                    'status_pembayaran' => 'lunas',
                    'tanggal_penjualan' => $waktu,
                ]));

                $p->decrement('stok', $jumlah);
            }

            return $hasil;
        });
    }

    // ------------------------------------------------------------------
    // E2: pembayaran online (QR). Stok baru berkurang setelah pembayaran lunas.
    // ------------------------------------------------------------------

    /**
     * Simpan keranjang sebagai pesanan online berstatus "menunggu".
     * Stok dicek untuk umpan balik cepat, tetapi BELUM dikurangi.
     *
     * @param  array<int, array{produk_id: int|string, jumlah: int|string}>  $items
     * @return Collection<int, Penjualan>
     *
     * @throws ValidationException bila keranjang kosong, produk tidak ada, atau stok tidak cukup.
     */
    public function buatPesananMenunggu(User $user, array $items): Collection
    {
        $gabung = $this->gabungkan($items);

        return DB::transaction(function () use ($user, $gabung) {
            $produk = Produk::query()
                ->whereIn('id', array_keys($gabung))
                ->orderBy('id')
                ->get()
                ->keyBy('id');

            $pesan = $this->pesanStokKurang($gabung, $produk);

            if ($pesan !== []) {
                throw ValidationException::withMessages(['keranjang' => $pesan]);
            }

            $kode = 'TRX-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
            $waktu = now();
            $hasil = collect();

            foreach ($gabung as $id => $jumlah) {
                $p = $produk->get($id);

                $hasil->push(Penjualan::create([
                    'kode_transaksi' => $kode,
                    'produk_id' => $p->id,
                    'user_id' => $user->id,
                    'jumlah' => $jumlah,
                    'total_harga' => $p->harga_jual * $jumlah,
                    'keuntungan' => ($p->harga_jual - $p->harga_beli) * $jumlah,
                    'metode_pembayaran' => 'online',
                    'status_pembayaran' => 'menunggu',
                    'tanggal_penjualan' => $waktu,
                ]));
            }

            return $hasil;
        });
    }

    /**
     * Dipanggil saat pembayaran sudah lunas. Stok dicek ulang dengan kunci.
     *
     * @return string 'lunas'     : stok dikurangi, pesanan lunas.
     *                'stok_habis': stok ternyata tidak cukup, pesanan ditandai gagal
     *                              (uang pembeli perlu dikembalikan manual).
     *                'gagal'     : pesanan sudah pernah ditutup sebagai gagal.
     *
     * @throws ValidationException bila kode transaksi tidak ditemukan.
     */
    public function selesaikanPembayaran(string $kode): string
    {
        return DB::transaction(function () use ($kode) {
            // Kunci baris pesanan supaya dua pengecekan bersamaan tidak memproses dua kali.
            $baris = Penjualan::query()
                ->where('kode_transaksi', $kode)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($baris->isEmpty()) {
                throw ValidationException::withMessages(['kode' => 'Transaksi tidak ditemukan.']);
            }

            // Sudah pernah diproses: jangan kurangi stok lagi.
            if ($baris->first()->status_pembayaran !== 'menunggu') {
                return $baris->first()->status_pembayaran === 'lunas' ? 'lunas' : 'gagal';
            }

            // Total jumlah per produk: [produk_id => jumlah].
            $perProduk = $baris->groupBy('produk_id')->map(fn ($g) => (int) $g->sum('jumlah'));

            // withTrashed: pesanan yang sudah dibuat tetap bisa dilunasi walau produknya kemudian diarsipkan.
            $produk = Produk::withTrashed()
                ->whereIn('id', $perProduk->keys()->all())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $cukup = $perProduk->every(
                fn ($jumlah, $id) => $produk->has($id) && $produk->get($id)->stok >= $jumlah
            );

            if (! $cukup) {
                Penjualan::query()->where('kode_transaksi', $kode)->update(['status_pembayaran' => 'gagal']);

                return 'stok_habis';
            }

            foreach ($perProduk as $id => $jumlah) {
                $produk->get($id)->decrement('stok', $jumlah);
            }

            // Tanggal penjualan dicatat saat uang masuk, supaya rekap harian benar.
            Penjualan::query()->where('kode_transaksi', $kode)->update([
                'status_pembayaran' => 'lunas',
                'tanggal_penjualan' => now(),
            ]);

            return 'lunas';
        });
    }

    /**
     * Tutup pesanan yang masih menunggu sebagai gagal (kedaluwarsa, dibatalkan, ditolak).
     * Pesanan yang sudah lunas tidak disentuh. Stok tidak berubah.
     */
    public function tandaiGagal(string $kode): void
    {
        Penjualan::query()
            ->where('kode_transaksi', $kode)
            ->where('status_pembayaran', 'menunggu')
            ->update(['status_pembayaran' => 'gagal']);

        // Update massal tidak memicu event model, jadi cache dikosongkan manual.
        TokoCache::bump();
    }

    /**
     * Tanyakan status ke Midtrans, lalu perbarui pesanan.
     *
     * @return string 'menunggu', 'lunas', 'stok_habis', atau 'gagal'.
     *
     * @throws ValidationException bila kode transaksi tidak ditemukan.
     * @throws RuntimeException bila Midtrans gagal dihubungi atau jumlah yang dibayar tidak sesuai.
     */
    public function periksaPembayaran(string $kode, MidtransService $midtrans): string
    {
        $baris = Penjualan::query()->where('kode_transaksi', $kode)->get();

        if ($baris->isEmpty()) {
            throw ValidationException::withMessages(['kode' => 'Transaksi tidak ditemukan.']);
        }

        // Sudah selesai sebelumnya: tidak perlu menghubungi Midtrans lagi.
        if ($baris->first()->status_pembayaran !== 'menunggu') {
            return $baris->first()->status_pembayaran === 'lunas' ? 'lunas' : 'gagal';
        }

        $hasil = $midtrans->status($kode);

        if (MidtransService::lunas($hasil['status'])) {
            // Pastikan jumlah yang dibayar sama dengan total pesanan.
            if ($hasil['jumlah'] !== null && $hasil['jumlah'] !== (int) $baris->sum('total_harga')) {
                throw new RuntimeException('Jumlah pembayaran di Midtrans tidak sama dengan total pesanan.');
            }

            return $this->selesaikanPembayaran($kode);
        }

        if (MidtransService::gagal($hasil['status'])) {
            $this->tandaiGagal($kode);

            return 'gagal';
        }

        return 'menunggu';
    }

    /**
     * Gabungkan produk yang sama: [produk_id => total jumlah], urut id.
     *
     * @param  array<int, array{produk_id: int|string, jumlah: int|string}>  $items
     * @return array<int, int>
     */
    private function gabungkan(array $items): array
    {
        $gabung = [];
        foreach ($items as $item) {
            $id = (int) ($item['produk_id'] ?? 0);
            $jumlah = (int) ($item['jumlah'] ?? 0);

            if ($id < 1 || $jumlah < 1) {
                throw ValidationException::withMessages([
                    'keranjang' => 'Setiap barang harus memiliki produk dan jumlah minimal 1.',
                ]);
            }

            $gabung[$id] = ($gabung[$id] ?? 0) + $jumlah;
        }

        if ($gabung === []) {
            throw ValidationException::withMessages(['keranjang' => 'Keranjang masih kosong.']);
        }

        ksort($gabung);

        return $gabung;
    }

    /**
     * Daftar pesan untuk barang yang tidak ada, habis, atau melebihi stok.
     *
     * @param  array<int, int>  $gabung
     * @return array<int, string>
     */
    private function pesanStokKurang(array $gabung, Collection $produk): array
    {
        $pesan = [];

        foreach ($gabung as $id => $jumlah) {
            $p = $produk->get($id);

            if (! $p) {
                $pesan[] = 'Ada produk di keranjang yang tidak ditemukan.';
            } elseif ($p->stok === 0) {
                $pesan[] = 'Stok "'.$p->nama_produk.'" sedang habis.';
            } elseif ($jumlah > $p->stok) {
                $pesan[] = 'Jumlah "'.$p->nama_produk.'" melebihi stok. Stok tersisa '.$p->stok.'.';
            }
        }

        return $pesan;
    }
}