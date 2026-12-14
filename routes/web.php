<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PenjualanController;
use App\Http\Controllers\ProdukController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TwoFactorSettingsController;
use App\Services\MidtransPembeliService;
use App\Http\Controllers\Pembeli\CheckoutController;
use App\Http\Controllers\Pembeli\RiwayatPesananController;
use App\Http\Controllers\PesananOnlineController;


Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }

    return view('auth.portal');
})->name('home');

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware('auth')
    ->name('dashboard');

Route::middleware(['auth', 'role:pelanggan'])
    ->prefix('pembeli')
    ->name('pembeli.')
    ->group(function () {
        // Riwayat pesanan pelanggan
        Route::get('/pesanan', [RiwayatPesananController::class, 'index'])
            ->name('pesanan.index');

        // Membuat pesanan dan pembayaran
        Route::post('/checkout', [CheckoutController::class, 'store'])
            ->name('checkout.store');

        // Memverifikasi pembayaran
        Route::post('/pesanan/{pesanan}/verifikasi', [
            CheckoutController::class,
            'verifikasi'
        ])->name('pesanan.verifikasi');
    });

Route::get('/test-midtrans-romi', function (
    MidtransPembeliService $midtrans
) {
    try {
        return response()->json([
            'message' => 'Konfigurasi Midtrans Romi berhasil dimuat.',
            'mode' => config('midtrans_pembeli.is_production')
                ? 'Production'
                : 'Sandbox',
        ]);
    } catch (\Throwable $e) {
        report($e);

        return response()->json([
            'message' => 'Terjadi kesalahan konfigurasi Midtrans.',
        ], 500);
    }
});

Route::middleware('auth')->group(function () {

    // Fitur untuk pemilik dan pekerja (pelanggan tidak boleh masuk).
    Route::middleware('role:pemilik,pekerja')->group(function () {

        // Melihat produk.
        Route::get('/produk', [ProdukController::class, 'index'])->name('produk.index');

        // Ubah produk: pemilik DAN pekerja (pekerja hanya stok dan gambar, diatur di request/controller/view).
        Route::get('/produk/{produk}/edit', [ProdukController::class, 'edit'])->name('produk.edit');
        Route::put('/produk/{produk}', [ProdukController::class, 'update'])->name('produk.update');

        // Kelola gambar produk.
        Route::get('/produk/{produk}/gambar', [ProdukController::class, 'editGambar'])->name('produk.gambar.edit');
        Route::put('/produk/{produk}/gambar', [ProdukController::class, 'updateGambar'])->name('produk.gambar.update');

        // Melihat dan mencatat penjualan.
        Route::get('/penjualan', [PenjualanController::class, 'index'])->name('penjualan.index');
        Route::post('/penjualan', [PenjualanController::class, 'store'])->name('penjualan.store');
        Route::post('/penjualan/keranjang', [PenjualanController::class, 'storeKeranjang'])->name('penjualan.keranjang');

        // Chatbot cek stok: alat bantu internal toko.
        Route::get('/chatbot', [ChatbotController::class, 'index'])->name('chatbot.index');
        Route::post('/chatbot/pesan', [ChatbotController::class, 'pesan'])->name('chatbot.pesan');

        // Pesanan online dari pelanggan.
        Route::get('/pesanan-online', [PesananOnlineController::class, 'index'])->name('pesanan-online.index');

        // Pembayaran QR (Midtrans). Kode transaksi berbentuk TRX-20261128-ABC123.
        Route::post('/penjualan/qr', [PenjualanController::class, 'buatQr'])->name('penjualan.qr.buat');
        Route::get('/penjualan/qr/{kode}', [PenjualanController::class, 'tampilQr'])
            ->where('kode', 'TRX-[0-9]{8}-[A-Z0-9]{6}')->name('penjualan.qr');
        Route::get('/penjualan/qr/{kode}/status', [PenjualanController::class, 'cekStatus'])
            ->where('kode', 'TRX-[0-9]{8}-[A-Z0-9]{6}')->name('penjualan.qr.status');
    });

    // Fitur khusus pemilik.
    Route::middleware('role:pemilik')->group(function () {
        // Tambah produk dan hapus produk.
        Route::get('/produk/create', [ProdukController::class, 'create'])->name('produk.create');
        Route::post('/produk', [ProdukController::class, 'store'])->name('produk.store');
        Route::delete('/produk/{produk}', [ProdukController::class, 'destroy'])->name('produk.destroy');

        // Log percakapan chatbot semua pengguna (audit).
        Route::get('/chatbot/log', [ChatbotController::class, 'log'])->name('chatbot.log');
        Route::delete('/chatbot/log', [ChatbotController::class, 'hapusSemuaLog'])->name('chatbot.log.hapus-semua');
        Route::delete('/chatbot/log/{log}', [ChatbotController::class, 'hapusLog'])
            ->whereNumber('log')->name('chatbot.log.hapus');
    });

    // Semua role yang sudah login boleh mengelola profilnya sendiri.
    Route::get('/profile', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::patch('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->name('profile.destroy');

    // Autentikasi dua faktor (TOTP).
    Route::post('/profile/two-factor', [TwoFactorSettingsController::class, 'store'])->name('two-factor.store');
    Route::post('/profile/two-factor/confirm', [TwoFactorSettingsController::class, 'confirm'])->name('two-factor.confirm');
    Route::post('/profile/two-factor/recovery-codes', [TwoFactorSettingsController::class, 'regenerate'])->name('two-factor.recovery');
    Route::delete('/profile/two-factor', [TwoFactorSettingsController::class, 'destroy'])->name('two-factor.destroy');
});

require __DIR__.'/auth.php';