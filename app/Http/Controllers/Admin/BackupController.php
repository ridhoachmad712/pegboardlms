<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupController extends Controller
{
    private function dir(): string
    {
        return storage_path('app/backups');
    }

    public function index(): \Illuminate\View\View
    {
        File::ensureDirectoryExists($this->dir());

        $backups = collect(File::files($this->dir()))
            ->filter(fn ($f) => preg_match('/\.(sqlite|sql|sql\.gz)$/i', $f->getFilename()) === 1)
            ->sortByDesc(fn ($f) => $f->getMTime())
            ->map(fn ($f) => [
                'name' => $f->getFilename(),
                'size' => round($f->getSize() / 1024, 1).' KB',
                'date' => date('d M Y H:i', $f->getMTime()),
            ])
            ->values();

        return view('admin.backups', compact('backups'));
    }

    public function run(): RedirectResponse
    {
        $code = Artisan::call('lms:backup-db');
        $out = trim(Artisan::output());

        if ($code !== 0) {
            return back()->with('error', $out ?: 'Backup database gagal.');
        }

        return back()->with('status', $out ?: 'Backup dibuat.');
    }

    public function download(string $name): BinaryFileResponse
    {
        // Cegah path traversal: hanya nama berkas backup valid di folder backups
        $base = basename($name);
        abort_unless(preg_match('/^[A-Za-z0-9._-]+\.(sqlite|sql|sql\.gz)$/i', $base) === 1, 404);
        $path = $this->dir().DIRECTORY_SEPARATOR.$base;
        abort_unless(is_file($path), 404);

        return response()->download($path);
    }
}
