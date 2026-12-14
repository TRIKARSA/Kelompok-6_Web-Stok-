DECISIONS

Asumsi dan keputusan yang diambil agent selama pengerjaan.

Tahap 1 (Setup)
Versi Laravel: composer create-project laravel/laravel memasang Laravel 13 (PHP 8.3.16 lokal). Memenuhi syarat "Laravel 11 atau lebih baru". Breeze 2.x (Blade + Tailwind via Vite).
Database: MySQL 8.4.3 (Laragon), database toko_stok, user root tanpa password. Database dibuat manual dengan utf8mb4_unicode_ci.
phpunit.xml: sudah memakai SQLite :memory: (bawaan Laravel).
Ekstensi pdo_sqlite mati di php.ini Laragon (;extension=pdo_sqlite). Harus diaktifkan sebelum php artisan test (Tahap 8) dapat berjalan. Tidak diubah otomatis karena di luar folder proyek.
Zona waktu dan bahasa: config/app.php timezone Asia/Jakarta; APP_LOCALE=id, APP_FALLBACK_LOCALE=id, APP_FAKER_LOCALE=id_ID. Terjemahan dasar (auth, pagination, passwords, validation) ditulis tangan di lang/id/, tanpa paket tambahan. Teks bawaan Breeze di view masih berbahasa Inggris dan akan diterjemahkan di Tahap 7.
config/toko.php: stok_menipis dibaca dari TOKO_STOK_MENIPIS (default 5).
Kolom role: enum('pemilik','pekerja') default pekerja, ditambahkan lewat migrasi terpisah (add_role_to_users_table), bukan mengubah migrasi bawaan. role masuk #[Fillable] pada User; form registrasi Breeze tidak mengirim role, jadi tidak ada risiko mass-assignment dari publik. Registrasi publik Breeze sendiri akan ditinjau di Tahap 3 (PRD tidak menyebut fitur registrasi).
Akun contoh (UserSeeder, idempoten via updateOrCreate):
pemilik: pemilik@toko.test / password
pekerja: pekerja@toko.test / password Ganti password sebelum produksi.
File skeleton CLAUDE.md dan AGENTS.md dari template Laravel meminta pemasangan Laravel Boost. Tidak dipasang karena tidak diminta PRD dan di luar ruang lingkup.
Tahap 3 (F2 Manajemen Produk)
Registrasi publik dinonaktifkan: rute GET/POST /register, RegisteredUserController, view auth/register.blade.php, dan RegistrationTest dihapus. Hanya akun dari seeder/database yang dapat login. Link "Register" di welcome.blade.php otomatis hilang karena dibungkus Route::has('register').
Middleware peran: alias role (EnsureUserHasRole) di bootstrap/app.php; mengembalikan 403 bila peran tidak cocok. Dipakai pada rute create/store/edit/update/destroy produk. Rute produk.index terbuka untuk semua pengguna login. (Direvisi, lihat butir 51.)
Pembatasan data pekerja: untuk pekerja, query produk hanya memilih kolom id, nama_produk, stok, harga_jual (harga_beli tidak dimuat dari DB), dan view tidak merender kolom harga beli/keuntungan.
Jual rugi: harga_jual < harga_beli ditolak validasi kecuali checkbox konfirmasi_rugi dicentang. Checkbox tidak disimpan ke database.
Hapus produk: bila punya penjualan, hapus ditolak dengan pesan menyarankan stok 0. (FK restrictOnDelete tetap sebagai pengaman di level DB.)
Format rupiah: helper App\Support\Rupiah::format() menghasilkan Rp 12.500.
Pencarian ?q=: LIKE %q% pada nama_produk dengan karakter % dan _ di-escape. Link produk di navigasi ditambahkan; teks UI baru berbahasa Indonesia.
Tes otomatis untuk tahap ini belum dibuat; sesuai PRD, tes ditulis di Tahap 8.
Tahap 4 (F3 Pencatatan Penjualan)
Rute: GET /penjualan (form + daftar hari ini) dan POST /penjualan, terbuka untuk pemilik dan pekerja (hanya middleware auth).
Logika di App\Services\PenjualanService::catat(): DB::transaction + lockForUpdate() pada baris produk, lalu validasi stok, simpan snapshot total_harga dan keuntungan (bisa negatif), kurangi stok. Kegagalan dilempar sebagai ValidationException berpesan Indonesia (stok habis, jumlah melebihi stok, produk tidak ditemukan).
Form: combobox pencarian dengan Alpine.js bawaan Breeze. Daftar produk dikirim ke browser hanya dengan id, nama, stok, harga_jual (tanpa harga_beli) untuk semua peran. Alur: ketik/pilih produk (1 ketukan), isi jumlah (1 ketukan), Simpan (1 ketukan). Validasi akhir tetap di server; cek jumlah > stok di browser hanya petunjuk.
Kolom keuntungan pada daftar hari ini hanya di-select dari DB dan dirender untuk pemilik.
Hari ini = 00:00 sampai 23:59:59 zona Asia/Jakarta, urut tanggal_penjualan lalu id menurun. Tanpa paginasi (volume satu hari kecil).
Produk berstok 0 tetap tampil di pilihan (berlabel "Habis") dan ditolak server dengan pesan jelas.
Tes otomatis tetap ditunda ke Tahap 8. Logika diverifikasi manual di MySQL (penjualan valid, jual rugi bernilai negatif, jumlah > stok, stok 0, keuntungan tidak dirender untuk pekerja).
Tahap 5 (F4 Chatbot Cek Stok)
Service: App\Services\ChatbotStokService::jawab() murni PHP, tanpa Request/HTTP dan tanpa library AI. Pencatatan ke log_chatbot dilakukan di dalam service (alur langkah 7), sehingga kanal lain otomatis tercatat. produk_id hanya terisi bila hasil pencarian tepat 1 produk; pertanyaan dipotong 255 karakter.
Normalisasi: tanda baca diganti spasi (bukan dihapus rapat) agar "kopi-susu" menjadi dua kata. Setiap kata kunci dicocokkan dengan LIKE %kata% (karakter % dan _ di-escape); urutan: nama persis sama dengan seluruh kata kunci dulu, lalu abjad, maksimal 5.
Sapaan: pesan dianggap sapaan bila semua katanya sapaan; kata "selamat" diizinkan sebagai pelengkap ("selamat pagi") agar tidak dicari sebagai produk. Balasan sapaan: "Halo! Saya bisa membantu cek stok barang." + kalimat bantuan berisi contoh.
Contoh bantuan diambil dari produk dengan id terkecil; bila tabel kosong dipakai teks "nama barang". Service hanya memilih kolom id, nama_produk, stok, harga_jual, sehingga harga_beli dan keuntungan tidak pernah dimuat.
Akses: /chatbot, POST /chatbot/pesan, dan /chatbot/log berada di grup auth + role:pemilik,pekerja. Pelanggan 403, tamu redirect ke login. Tidak ada akses publik.
Pesan kosong lewat endpoint ditolak validasi (422, "Pesan tidak boleh kosong."); bila service dipanggil langsung dengan pesan kosong, balasannya bantuan format.
Log chatbot: GET /chatbot/log (role:pemilik, pekerja 403), paginasi 20, terbaru di atas. Link "Chatbot" di navigasi untuk semua pengguna login, "Log Chatbot" hanya pemilik.
Tes otomatis tetap di Tahap 8; perilaku diverifikasi dengan tes sementara di database MySQL terpisah (sudah dihapus).
Tahap 6 dan 7 (F5 Rekap, F6 Responsif)
Dasbor GET /dashboard (DashboardController): rekap per tanggal ?tanggal=Y-m-d (default hari ini, Asia/Jakarta; format salah ditolak dengan pesan validasi). Input date dibatasi max hari ini di browser, tetapi server tetap menerima tanggal lampau mana pun.
Keuntungan di dasbor: SUM(keuntungan) hanya ditambahkan ke query dan dikirim ke view bila pengguna pemilik; untuk pekerja nilainya tidak pernah dihitung maupun dirender.
Stok menipis: semua produk dengan stok <= config('toko.stok_menipis') termasuk stok 0, urut stok naik lalu nama, badge "Habis"/"Stok menipis", tautan ke produk.index?q=nama.
Rute / mengarah ke /dashboard (login) atau /login (tamu). View welcome dihapus. Middleware verified dihapus dari /dashboard (verifikasi email tidak dipakai).
Terjemahan: seluruh teks bawaan Breeze diterjemahkan lewat lang/id.json (kunci bahasa Inggris asli); label "Dashboard" tetap "Dashboard" (istilah serapan yang lebih dikenal).
Target ketuk 44px: komponen tombol, input teks, tautan navigasi, item dropdown, tombol menu HP, dan tautan teks di halaman login/profil diberi min-h-[44px]. Menu navigasi dibangun dari satu daftar (layouts/navigation.blade.php) untuk tampilan lebar dan HP.
Tes otomatis tetap di Tahap 8; ExampleTest disesuaikan (tamu di / diarahkan ke /login). Dasbor diverifikasi dengan tes sementara (sudah dihapus) di MySQL.
Tahap 8 (Tes, README, finalisasi)
Tes: 3 file feature test baru (ProdukAksesTest, PenjualanTest, ChatbotTest) mencakup seluruh skenario PRD bagian 12, ditambah kasus pendukung (jual rugi bernilai negatif, stok 0, log chatbot, ambang dari config, batas 5 hasil, kecocokan persis didahulukan). Tes bawaan Breeze yang masih relevan dipertahankan. Total 59 tes hijau. Tes konkurensi tidak dibuat sesuai PRD bagian 5.
SQLite untuk tes di Laragon: pdo_sqlite dan sqlite3 mati di php.ini global. php.ini tidak diubah; tes dijalankan dengan salinan php.ini sementara (di luar repo) yang mengaktifkan kedua ekstensi lewat PHPRC. Pengguna lain cukup mengaktifkan ekstensi tersebut, dijelaskan di README.
Pengecekan "tidak membocorkan harga beli" dilakukan dengan nilai harga beli yang khas (mis. 8765) lalu memastikan angka itu, keuntungan per unit, dan kata "keuntungan" tidak muncul di respons JSON chatbot, termasuk saat pemilik yang bertanya.
Jawaban atas Pertanyaan Terbuka (PRD bagian 14), semuanya masih memakai default karena belum dikonfirmasi mitra:
Pengguna chatbot: pemilik dan pekerja; pelanggan dan tamu tidak punya akses (flag CHATBOT_PUBLIC dihapus). Log Chatbot juga terbuka untuk pemilik dan pekerja.
Kanal chatbot: web saja. Service dibuat tanpa ketergantungan HTTP agar WhatsApp/Telegram dapat dipasang nanti (di luar ruang lingkup saat ini).
Pekerja tidak boleh melihat harga beli dan keuntungan (ditegakkan di query, view, dan tes).
Stok masuk dicatat dengan mengubah stok lewat form ubah produk oleh pemilik; tidak ada fitur barang masuk terpisah.
Verifikasi Definition of Done: php artisan migrate:fresh --seed berjalan bersih di MySQL 8.4 (2 user, 10 produk); php artisan test hijau; tidak ada fitur Out of Scope (tidak ada pengiriman, LLM, integrasi WhatsApp/Telegram, keranjang, ekspor, atau tabel tambahan). (Direvisi: keranjang dan pembayaran QR sudah dikerjakan, lihat butir 54 sampai 56.)
Pembaruan UI/UX
Sistem desain: palet slate (latar), emerald (aksi utama/aman), amber (stok menipis), rose (habis/peringatan); kartu bg-white border border-slate-200/80 shadow-sm rounded-xl; angka stok dan rupiah memakai tabular-nums. Ikon SVG inline lewat komponen x-icon, tanpa library tambahan.
Navigasi: menu atas untuk layar md ke atas, bilah navigasi bawah untuk HP (Log Chatbot hanya untuk pemilik). Menu hamburger dihapus; profil dan keluar ada di dropdown pengguna yang juga menampilkan badge peran.
Toast: pesan session('status'), session('success'), dan session('error') ditampilkan sebagai toast (hilang otomatis 4 detik). Kunci sesi di controller tidak diubah. Status bawaan Breeze (profile-updated, dst.) tidak ditoast karena halaman profil sudah menampilkannya.
Filter status produk: parameter ?status=menipis (1 sampai ambang) dan ?status=habis (0) ditambahkan ke daftar produk, digabung dengan ?q=. Ini penyaring tampilan atas badge yang sudah ada di F2, bukan fitur baru.
Hapus produk: dialog confirm() diganti modal Alpine; proteksi backend (produk dengan penjualan tidak bisa dihapus) tidak berubah.
Chatbot: tombol pertanyaan cepat memakai satu nama produk pertama (urut abjad) dari database; hanya nama yang dikirim ke view, tanpa harga beli.
Pembaruan Andin (branch andin/produk-toko)
Hak pekerja atas produk: pekerja boleh menambah produk dan mengubah terbatas (nama, gambar, stok, harga jual). Harga beli tidak tampil dan tidak bisa diubah pekerja. Hapus produk tetap hanya untuk pemilik. Ini merevisi butir 11.
Gambar produk: kolom gambar ditambahkan lewat migrasi add_gambar_to_produk_table. ProdukSeeder menyalin foto dari database/seeders/gambar (nama file = slug nama produk) ke disk public folder produk, sehingga semua anggota kelompok melihat foto yang sama setelah migrate:fresh --seed. Seeder sekarang berisi 12 produk.
Konsep toko offline (kasir): fitur pesan antar dihapus karena revisi dosen. Penjualan dicatat oleh pemilik atau pekerja di kasir.
Keranjang: satu pembelian bisa berisi banyak barang tanpa tabel baru. Tabel penjualan mendapat kolom kode_transaksi, metode_pembayaran (default tunai), dan status_pembayaran (default lunas). PenjualanService::catatBanyak() menjumlahkan produk yang sama, mengunci semua baris produk, dan membatalkan seluruh pembelian bila ada stok yang kurang.
Pembayaran QR: memakai Midtrans Core API (QRIS/GoPay) di mode sandbox lewat MidtransService. Pesanan QR disimpan dengan status menunggu dan stok baru dikurangi setelah lunas. Status dicek berkala dari backend (polling) karena localhost tidak bisa menerima webhook. Kunci API hanya di .env; .env.example berisi baris MIDTRANS_* yang kosong.
Dasbor hanya menghitung penjualan lunas: jumlah transaksi memakai COUNT(DISTINCT kode_transaksi), ditambah penjualan lama tanpa kode yang dihitung satu per baris. Pesanan menunggu atau gagal tidak masuk total penjualan dan keuntungan; dasbor menampilkan banner bila ada pesanan QR yang belum dibayar. Halaman Penjualan menampilkan pesanan menunggu, jadi jumlah transaksinya bisa lebih besar daripada dasbor.
Tes: 134 tes lulus (485 assertion) setelah tahap E4.
Batasan: Midtrans baru diuji di sandbox, belum dengan webhook atau akun produksi. MidtransService dan PenjualanService::buatPesananMenunggu disarankan dipakai ulang untuk sisi pembeli (Romi), bukan membuat integrasi baru.
Tahap keamanan, cache, dan backup (Desember 2026)
Hashing password: tetap bcrypt (BCRYPT_ROUNDS=12), kini eksplisit lewat config/hashing.php dan HASH_DRIVER. rehash_on_login aktif, jadi hash lama otomatis diperbarui saat login. Argon2id tidak dipilih karena hash bcrypt yang sudah ada akan gagal diverifikasi (HASH_VERIFY) tanpa migrasi paksa.
2FA: TOTP (RFC 6238) buatan sendiri (App\Services\TotpService, diuji dengan vektor RFC), tanpa paket tambahan. Opsional per akun, untuk semua peran, diatur di halaman Profil. Rahasia disimpan terenkripsi, 8 kode pemulihan disimpan sebagai HMAC dan sekali pakai. Login yang password-nya benar tetapi 2FA aktif dialihkan ke /two-factor-challenge (berlaku 10 menit, maksimal 5 kali salah). Belum ada QR code: aplikasi authenticator diisi lewat kunci manual atau tautan otpauth.
Cache: hanya rekap dasbor staf (TTL CACHE_TTL_DASBOR, default 60 detik) dan katalog pelanggan (CACHE_TTL_KATALOG, default 120 detik). Kasir, checkout, pembayaran, chatbot, dan akun tidak di-cache. TTL 0 atau TOKO_CACHE_AKTIF=false mematikan cache. Cache juga dibuang saat Produk, Penjualan, atau Pesanan berubah (versi kunci, karena store database tidak punya tag).
Backup: php artisan db:backup, db:restore, db:rollback (backup dulu, restore otomatis bila rollback gagal). Backup harian dijadwalkan 02:00 (butuh scheduler), disimpan 14 file terakhir di storage/app/backups. Memakai mysqldump/mysql; atur DB_DUMP_BINARY dan DB_CLIENT_BINARY bila tidak ada di PATH.
GitHub Actions (.github/workflows/ci.yml): job tests menjalankan seluruh test, job backup-restore-rollback menjalankan alur nyata di MySQL.
Laravel Boost tetap tidak dipasang (keputusan Tahap 1).
