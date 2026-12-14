<?php

namespace Tests\Feature;

use App\Models\Produk;
use App\Models\User;
use App\Services\DatabaseBackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Backup, restore, dan rollback memakai mysqldump/mysql sungguhan pada database tes.
 * Tanpa transaksi pembungkus karena restore memakai DDL (DROP/CREATE TABLE).
 */
class BackupRestoreRollbackTest extends TestCase
{
    use RefreshDatabase;

    protected array $connectionsToTransact = [];

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'backup_tes_'.uniqid();
        config(['toko.backup.direktori' => $this->folder]);

        try {
            app(DatabaseBackupService::class)->backup($this->folder.DIRECTORY_SEPARATOR.'cek.sql');
        } catch (\Throwable $e) {
            $this->markTestSkipped('mysqldump/mysql tidak tersedia: '.$e->getMessage());
        }
    }

    protected function tearDown(): void
    {
        Event::forget(MigrationsStarted::class);

        // Kembalikan database tes ke keadaan bersih supaya tes lain tidak terpengaruh.
        Artisan::call('migrate:fresh', ['--force' => true]);

        foreach (glob($this->folder.DIRECTORY_SEPARATOR.'*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->folder);

        parent::tearDown();
    }

    public function test_backup_membuat_file_sql_berisi_data(): void
    {
        Produk::factory()->create(['nama_produk' => 'Barang Backup']);

        $this->artisan('db:backup')->assertSuccessful();

        $file = app(DatabaseBackupService::class)->daftar()[0];
        $this->assertStringContainsString('Barang Backup', file_get_contents($file));
    }

    public function test_restore_mengembalikan_data_yang_terhapus(): void
    {
        User::factory()->pemilik()->create(['email' => 'pemilik@toko.test']);
        Produk::factory()->create(['nama_produk' => 'Barang Pulih', 'stok' => 7]);
        $file = app(DatabaseBackupService::class)->backup();

        // Data rusak setelah backup: produk dihapus, tabel lain dikosongkan.
        DB::table('produk')->delete();
        DB::table('users')->delete();
        $this->assertSame(0, DB::table('produk')->count());

        $this->artisan('db:restore', ['file' => $file, '--force' => true])->assertSuccessful();

        $this->assertSame(7, (int) DB::table('produk')->where('nama_produk', 'Barang Pulih')->value('stok'));
        $this->assertTrue(DB::table('users')->where('email', 'pemilik@toko.test')->exists());
    }

    public function test_restore_file_tidak_ada_gagal(): void
    {
        $this->artisan('db:restore', ['file' => $this->folder.'/tidak-ada.sql', '--force' => true])->assertFailed();
    }

    public function test_rollback_aman_membuat_backup_lalu_membatalkan_migrasi_terakhir(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'two_factor_secret'));

        $this->artisan('db:rollback', ['--step' => 1, '--force' => true])->assertSuccessful();

        $this->assertNotEmpty(app(DatabaseBackupService::class)->daftar());
        $this->assertFalse(Schema::hasColumn('users', 'two_factor_secret'));

        // Migrasi bisa dijalankan lagi tanpa error.
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->assertTrue(Schema::hasColumn('users', 'two_factor_secret'));
    }

    public function test_rollback_gagal_memulihkan_database_dari_backup_pengaman(): void
    {
        Produk::factory()->create(['nama_produk' => 'Harus Selamat']);

        // Simulasi rollback yang rusak di tengah jalan: data hilang lalu proses gagal.
        Event::listen(MigrationsStarted::class, function () {
            DB::table('produk')->delete();
            Schema::table('users', fn ($t) => $t->dropColumn('two_factor_confirmed_at'));

            throw new \RuntimeException('rollback rusak');
        });

        $this->artisan('db:rollback', ['--step' => 1, '--force' => true])->assertFailed();

        // Restore otomatis mengembalikan struktur dan data ke keadaan sebelum rollback.
        $this->assertTrue(Schema::hasColumn('users', 'two_factor_confirmed_at'));
        $this->assertTrue(DB::table('produk')->where('nama_produk', 'Harus Selamat')->exists());
    }

    public function test_seluruh_migrasi_bisa_dirollback_dan_dijalankan_ulang(): void
    {
        $this->artisan('migrate:rollback', ['--force' => true])->assertSuccessful();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        $this->assertTrue(Schema::hasTable('produk'));
    }
}
