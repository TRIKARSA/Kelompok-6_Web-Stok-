<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackupService;
use Illuminate\Console\Command;

class DbRestore extends Command
{
    protected $signature = 'db:restore {file? : File .sql (default: backup terbaru)} {--force : Tanpa konfirmasi}';

    protected $description = 'Pulihkan database dari file backup (menimpa data saat ini)';

    public function handle(DatabaseBackupService $backup): int
    {
        $file = $this->argument('file') ?? ($backup->daftar()[0] ?? null);

        if (! $file) {
            $this->error('Tidak ada file backup.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Timpa database saat ini dengan $file?")) {
            return self::FAILURE;
        }

        try {
            $backup->restore($file);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Restore selesai dari: '.$file);

        return self::SUCCESS;
    }
}
