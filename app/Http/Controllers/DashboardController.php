<?php

namespace App\Http\Controllers;

use App\Models\Penjualan;
use App\Models\Produk;
use Carbon\Carbon;
use App\Support\TokoCache;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
    if ($request->user()->isPelanggan()) {

        // Mengambil kata pencarian.
        $search = trim($request->query('search', ''));

        // Mengambil filter stok.
        $filter = $request->query('filter', 'all');

        if (!in_array($filter, ['all', 'tersedia', 'hampir_habis', 'habis'], true)) {
            $filter = 'all';
        }

        $ambang = (int) config('toko.stok_menipis', 5);

        // Mengatur jumlah produk per halaman.
        $perPage = (int) $request->query('per_page', 9);

        $allowedPerPage = [6, 9, 12, 15];

        if (!in_array($perPage, $allowedPerPage, true)) {
            $perPage = 9;
        }

        // Mengambil data produk.
        $produkQuery = Produk::query()
            ->select([
                'id',
                'nama_produk',
                'harga_jual',
                'stok',
                'gambar',
            ]);

        // Pencarian berdasarkan nama produk.
        if ($search !== '') {
            $produkQuery->where(
                'nama_produk',
                'like',
                '%' . $search . '%'
            );
        }

        // Filter berdasarkan status stok.
        if ($filter === 'tersedia') {
            $produkQuery->where('stok', '>', $ambang);
        } elseif ($filter === 'hampir_habis') {
            $produkQuery->where('stok', '>', 0)
                ->where('stok', '<=', $ambang);
        } elseif ($filter === 'habis') {
            $produkQuery->where('stok', 0);
        }

        // Pagination. Hasilnya di-cache singkat (TTL 'katalog'); cache dikosongkan
        // otomatis saat produk berubah. Yang disimpan hanya array biasa.
        $halaman = max(1, (int) $request->query('page', 1));

        $data = TokoCache::ingat('katalog', json_encode([$search, $filter, $perPage, $halaman]), function () use ($produkQuery, $perPage, $halaman) {
            $p = $produkQuery->orderBy('nama_produk')->paginate($perPage, ['*'], 'page', $halaman);

            return ['baris' => collect($p->items())->map->getAttributes()->all(), 'total' => $p->total()];
        });

        $produk = (new LengthAwarePaginator(
            Produk::hydrate($data['baris']),
            $data['total'],
            $perPage,
            $halaman,
            ['path' => $request->url(), 'pageName' => 'page']
        ))->withQueryString();

        // Mengirim seluruh variabel ke dashboard pelanggan.
        return view('auth.pelanggan.dashboard', [
            'produk' => $produk,
            'search' => $search,
            'filter' => $filter,
            'perPage' => $perPage,
        ]);
    }

        $request->validate([
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'tanggal.date_format' => 'Format tanggal tidak valid.',
        ]);

        $pemilik = $request->user()->isPemilik();
        $hariIni = now()->startOfDay();

        $tanggal = $request->filled('tanggal')
            ? Carbon::createFromFormat('Y-m-d', $request->query('tanggal'), config('app.timezone'))->startOfDay()
            : $hariIni->copy();

        $awal = $tanggal->copy()->startOfDay();
        $akhir = $tanggal->copy()->endOfDay();

        $ambang = (int) config('toko.stok_menipis', 5);

        // Rekap di-cache singkat (TTL 'dasbor', dibedakan per tanggal dan peran).
        // Cache dikosongkan otomatis saat penjualan atau produk berubah.
        $data = TokoCache::ingat('dasbor', json_encode([$tanggal->toDateString(), $pemilik, $ambang]), function () use ($pemilik, $awal, $akhir, $ambang) {
            // Jumlah transaksi dihitung per kode_transaksi (satu pembelian, banyak barang = 1 transaksi).
            // Penjualan lama tanpa kode dihitung satu per baris.
            // Keuntungan hanya dihitung di DB dan dikirim ke view untuk pemilik.
            $kolom = 'COUNT(DISTINCT kode_transaksi) + COALESCE(SUM(CASE WHEN kode_transaksi IS NULL THEN 1 ELSE 0 END), 0) as transaksi, '
                .'COALESCE(SUM(total_harga), 0) as total';
            if ($pemilik) {
                $kolom .= ', COALESCE(SUM(keuntungan), 0) as untung';
            }
    
            // Hanya penjualan yang sudah lunas. Pesanan QR yang menunggu atau gagal tidak dihitung.
            $rekap = Penjualan::query()
                ->selectRaw($kolom)
                ->where('status_pembayaran', 'lunas')
                ->whereBetween('tanggal_penjualan', [$awal, $akhir])
                ->first();
    
            // Pesanan QR yang belum dibayar pada tanggal ini, untuk pemberitahuan.
            $menunggu = Penjualan::query()
                ->where('status_pembayaran', 'menunggu')
                ->whereBetween('tanggal_penjualan', [$awal, $akhir])
                ->distinct()
                ->count('kode_transaksi');
    
            $menipis = Produk::query()
                ->select(['id', 'nama_produk', 'stok'])
                ->where('stok', '<=', $ambang)
                ->orderBy('stok')
                ->orderBy('nama_produk')
                ->get();

            return [
                'transaksi' => (int) $rekap->transaksi,
                'total' => (int) $rekap->total,
                'untung' => $pemilik ? (int) $rekap->untung : null,
                'menunggu' => (int) $menunggu,
                'menipis' => $menipis->map(fn ($p) => ['id' => $p->id, 'nama_produk' => $p->nama_produk, 'stok' => (int) $p->stok])->all(),
            ];
        });

        return view('dashboard', [
            'tanggal' => $tanggal,
            'hariIni' => $hariIni,
            'kemarin' => $hariIni->copy()->subDay(),
            'ambang' => $ambang,
            'adalahHariIni' => $tanggal->isSameDay($hariIni),
            'transaksi' => $data['transaksi'],
            'total' => $data['total'],
            'untung' => $data['untung'],
            'menunggu' => $data['menunggu'],
            'pemilik' => $pemilik,
            'menipis' => Produk::hydrate($data['menipis']),
        ]);
    }
}