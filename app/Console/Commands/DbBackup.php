<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackupService;
use Illuminate\Console\Command;

class DbBackup extends Command
{
    protected $signature = 'db:backup {--path= : Lokasi file tujuan (default: storage/app/backups)}';

    protected $description = 'Backup database ke file .sql';

    public function handle(DatabaseBackupService $backup): int
    {
        try {
            $file = $backup->backup($this->option('path'));
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Backup selesai: '.$file);

        return self::SUCCESS;
    }
}
