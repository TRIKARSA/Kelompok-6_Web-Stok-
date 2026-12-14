<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Backup dan restore database MySQL memakai mysqldump dan mysql.
 */
class DatabaseBackupService
{
    public function direktori(): string
    {
        return config('toko.backup.direktori');
    }

    /**
     * Membuat file backup .sql dan mengembalikan path lengkapnya.
     */
    public function backup(?string $tujuan = null): string
    {
        $tujuan ??= $this->direktori().DIRECTORY_SEPARATOR.$this->koneksi()['database'].'_'.now()->format('Ymd_His').'.sql';

        if (! is_dir(dirname($tujuan)) && ! mkdir(dirname($tujuan), 0775, true) && ! is_dir(dirname($tujuan))) {
            throw new RuntimeException('Folder backup tidak bisa dibuat: '.dirname($tujuan));
        }

        $proses = $this->proses($this->binari('dump'), [
            '--single-transaction', '--routines', '--no-tablespaces', '--skip-comments',
            '--result-file='.$tujuan,
            $this->koneksi()['database'],
        ]);
        $proses->setTimeout(300)->run();

        if (! $proses->isSuccessful() || ! is_file($tujuan) || filesize($tujuan) === 0) {
            @unlink($tujuan);
            throw new RuntimeException('Backup gagal: '.trim($proses->getErrorOutput()));
        }

        $this->bersihkanBackupLama();

        return $tujuan;
    }

    public function restore(string $berkas): void
    {
        if (! is_file($berkas)) {
            throw new RuntimeException('File backup tidak ditemukan: '.$berkas);
        }

        $handle = fopen($berkas, 'rb');
        $proses = $this->proses($this->binari('client'), [$this->koneksi()['database']]);
        $proses->setInput($handle)->setTimeout(300)->run();
        fclose($handle);

        if (! $proses->isSuccessful()) {
            throw new RuntimeException('Restore gagal: '.trim($proses->getErrorOutput()));
        }
    }

    /**
     * @return list<string> path backup, terbaru dulu
     */
    public function daftar(): array
    {
        $berkas = glob($this->direktori().DIRECTORY_SEPARATOR.'*.sql') ?: [];
        rsort($berkas);

        return $berkas;
    }

    private function bersihkanBackupLama(): void
    {
        $simpan = (int) config('toko.backup.simpan', 14);

        if ($simpan <= 0) {
            return;
        }

        foreach (array_slice($this->daftar(), $simpan) as $lama) {
            @unlink($lama);
        }
    }

    /** @return array<string, mixed> */
    private function koneksi(): array
    {
        $config = config('database.connections.'.config('database.default'));

        if (! in_array($config['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Backup hanya mendukung MySQL/MariaDB.');
        }

        return $config;
    }

    /**
     * @param  list<string>  $argumen
     */
    private function proses(string $binari, array $argumen): Process
    {
        $c = $this->koneksi();

        $perintah = [$binari, '--host='.$c['host'], '--port='.$c['port'], '--user='.$c['username'], '--default-character-set=utf8mb4', ...$argumen];

        // Password lewat environment, bukan argumen, agar tidak terlihat di daftar proses.
        return new Process($perintah, null, ['MYSQL_PWD' => (string) ($c['password'] ?? '')]);
    }

    private function binari(string $jenis): string
    {
        $diatur = config('toko.backup.'.($jenis === 'dump' ? 'dump_binary' : 'client_binary'));
        if ($diatur) {
            return $diatur;
        }

        $nama = $jenis === 'dump' ? 'mysqldump' : 'mysql';

        if ($ketemu = (new ExecutableFinder)->find($nama)) {
            return $ketemu;
        }

        // Laragon (Windows): cari di folder bin MySQL bawaan.
        foreach (glob('C:/laragon/bin/mysql/*/bin/'.$nama.'.exe') ?: [] as $kandidat) {
            return $kandidat;
        }

        throw new RuntimeException("Perintah '$nama' tidak ditemukan. Isi DB_DUMP_BINARY / DB_CLIENT_BINARY di .env.");
    }
}
