<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use Tests\TestCase;

class BackupDatabaseCommandTest extends TestCase
{
    public function test_sqlite_backup_creates_valid_copy_and_prunes_old_backups(): void
    {
        $tmpDir = storage_path('framework/testing/backup-cmd-'.uniqid());
        File::ensureDirectoryExists($tmpDir);
        $srcDb = $tmpDir.DIRECTORY_SEPARATOR.'source.sqlite';

        $pdo = new PDO('sqlite:'.$srcDb);
        $pdo->exec('CREATE TABLE items (id INTEGER PRIMARY KEY, name TEXT); INSERT INTO items (name) VALUES ("ok");');
        $pdo = null;

        $backupDir = storage_path('app/backups');
        File::ensureDirectoryExists($backupDir);
        $markerFiles = [];
        for ($i = 1; $i <= 16; $i++) {
            $name = sprintf('backup_1999-01-%02d_000000.sqlite', $i);
            $path = $backupDir.DIRECTORY_SEPARATOR.$name;
            File::put($path, 'old-'.$i);
            touch($path, strtotime("1999-01-{$i} 00:00:00"));
            $markerFiles[] = $path;
        }

        $origDefault = config('database.default');
        $origPath = config('database.connections.sqlite.database');

        $created = [];
        try {
            config([
                'database.default' => 'sqlite',
                'database.connections.sqlite.database' => $srcDb,
            ]);
            DB::purge('sqlite');

            $this->artisan('lms:backup-db')->assertSuccessful();

            $allBackups = collect(File::files($backupDir))
                ->filter(fn ($f) => preg_match('/^backup_.*\.(sqlite|sql|sql\.gz)$/i', $f->getFilename()) === 1)
                ->sortByDesc(fn ($f) => $f->getMTime())
                ->values();

            $this->assertLessThanOrEqual(14, $allBackups->count());
            $newest = $allBackups->first();
            $this->assertNotNull($newest);
            $this->assertGreaterThan(0, $newest->getSize());
            $created[] = $newest->getPathname();

            $verifyPdo = new PDO('sqlite:'.$newest->getPathname());
            $val = $verifyPdo->query('SELECT name FROM items WHERE id = 1')->fetchColumn();
            $this->assertSame('ok', $val);
            $verifyPdo = null;
        } finally {
            config([
                'database.default' => $origDefault,
                'database.connections.sqlite.database' => $origPath,
            ]);
            DB::purge('sqlite');
            foreach (array_merge($markerFiles, $created) as $p) {
                @unlink($p);
            }
            File::deleteDirectory($tmpDir);
        }
    }
}
