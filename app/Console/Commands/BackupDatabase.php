<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

class BackupDatabase extends Command
{
    private const KEEP_BACKUPS = 14;

    protected $signature = 'lms:backup-db';

    protected $description = 'Backup database (SQLite/MySQL/MariaDB) ke storage/app/backups';

    public function handle(): int
    {
        $connection = config('database.default');
        $stamp = now()->format('Y-m-d_His');
        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir);

        if ($connection === 'sqlite') {
            $src = config('database.connections.sqlite.database');
            if (! is_file((string) $src)) {
                $this->error('Berkas SQLite tidak ditemukan: '.(string) $src);

                return self::FAILURE;
            }
            $dest = $dir.DIRECTORY_SEPARATOR."backup_{$stamp}.sqlite";
            try {
                $pdo = DB::connection('sqlite')->getPdo();
                $pdo->exec('VACUUM INTO '.$pdo->quote($dest));
            } catch (\Throwable $e) {
                @unlink($dest);
                $this->error('Backup SQLite gagal: '.$e->getMessage());

                return self::FAILURE;
            }
            if (! is_file($dest) || filesize($dest) === 0) {
                @unlink($dest);
                $this->error('Berkas backup SQLite kosong.');

                return self::FAILURE;
            }
            $this->pruneOldBackups($dir);
            $this->info('Backup SQLite dibuat: '.$dest);

            return self::SUCCESS;
        }

        if (in_array($connection, ['mysql', 'mariadb'], true)) {
            $c = config("database.connections.{$connection}");
            $sqlPath = $dir.DIRECTORY_SEPARATOR."backup_{$stamp}.sql";
            $args = [
                'mysqldump',
                '--single-transaction',
                '--quick',
                '--routines',
                '--triggers',
                '--host='.(string) ($c['host'] ?? '127.0.0.1'),
                '--port='.(string) ($c['port'] ?? 3306),
                '--user='.(string) ($c['username'] ?? ''),
                '--result-file='.$sqlPath,
                (string) ($c['database'] ?? ''),
            ];
            $result = Process::env(['MYSQL_PWD' => (string) ($c['password'] ?? '')])
                ->timeout(300)
                ->run($args);

            if ($result->failed() || ! is_file($sqlPath) || filesize($sqlPath) === 0) {
                @unlink($sqlPath);
                $this->error('mysqldump gagal (kode '.$result->exitCode().'). Pastikan mysqldump tersedia di PATH.');

                return self::FAILURE;
            }

            $dest = $sqlPath;
            if (function_exists('gzopen')) {
                $gzPath = $sqlPath.'.gz';
                if ($this->gzipFile($sqlPath, $gzPath)) {
                    @unlink($sqlPath);
                    $dest = $gzPath;
                } else {
                    @unlink($gzPath);
                }
            }

            $this->pruneOldBackups($dir);
            $this->info('Backup '.strtoupper($connection).' dibuat: '.$dest);

            return self::SUCCESS;
        }

        $this->error('Koneksi database tidak didukung untuk backup: '.$connection);

        return self::FAILURE;
    }

    private function gzipFile(string $src, string $dest): bool
    {
        $in = @fopen($src, 'rb');
        $out = @gzopen($dest, 'wb6');
        if (! $in || ! $out) {
            if ($in) {
                fclose($in);
            }
            if ($out) {
                gzclose($out);
            }

            return false;
        }
        while (! feof($in)) {
            $chunk = fread($in, 524288);
            if ($chunk === false) {
                fclose($in);
                gzclose($out);

                return false;
            }
            if ($chunk !== '') {
                gzwrite($out, $chunk);
            }
        }
        fclose($in);
        gzclose($out);

        return is_file($dest) && filesize($dest) > 0;
    }

    private function pruneOldBackups(string $dir): void
    {
        $files = collect(File::files($dir))
            ->filter(fn ($f) => preg_match('/^backup_.*\.(sqlite|sql|sql\.gz)$/i', $f->getFilename()) === 1)
            ->sortByDesc(fn ($f) => $f->getMTime())
            ->values();

        foreach ($files->slice(self::KEEP_BACKUPS) as $old) {
            @unlink($old->getPathname());
        }
    }
}
