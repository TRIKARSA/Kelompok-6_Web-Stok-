<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class DbRollback extends Command
{
    protected $signature = 'db:rollback {--step=1 : Jumlah batch migrasi yang dibatalkan} {--force : Tanpa konfirmasi}';

    protected $description = 'Rollback migrasi dengan aman: backup dulu, dan restore otomatis bila rollback gagal';

    public function handle(DatabaseBackupService $backup): int
    {
        if (! $this->option('force') && ! $this->confirm('Rollback migrasi? Backup otomatis dibuat lebih dulu.')) {
            return self::FAILURE;
        }

        try {
            $file = $backup->backup();
            $this->info('Backup pengaman: '.$file);
        } catch (\Throwable $e) {
            $this->error('Rollback dibatalkan, backup gagal: '.$e->getMessage());

            return self::FAILURE;
        }

        try {
            $kode = Artisan::call('migrate:rollback', ['--step' => (int) $this->option('step'), '--force' => true], $this->output);
            if ($kode !== 0) {
                throw new \RuntimeException('migrate:rollback berhenti dengan kode '.$kode);
            }
        } catch (\Throwable $e) {
            $this->error('Rollback gagal: '.$e->getMessage());
            $this->warn('Memulihkan database dari backup pengaman...');

            try {
                $backup->restore($file);
                $this->info('Database dipulihkan ke kondisi sebelum rollback.');
            } catch (\Throwable $e2) {
                $this->error('Restore otomatis gagal: '.$e2->getMessage().' Pulihkan manual: php artisan db:restore "'.$file.'"');
            }

            return self::FAILURE;
        }

        $this->info('Rollback selesai.');

        return self::SUCCESS;
    }
}
