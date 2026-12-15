<?php

namespace App\Providers;

use App\Support\HairlineIcons;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // Di balik SSL hosting, PHP kadang mengira request http → URL (iframe/aset) jadi http
        // dan diblokir browser sebagai mixed content. Paksa https bila APP_URL https.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Identitas & tema (dari pengaturan) untuk semua view
        View::share('appName', \App\Models\Setting::get('app_name', config('app.name')));
        View::share('headerTitle', \App\Models\Setting::get('header_title', config('app.name')));
        View::share('hideHeaderTitle', \App\Models\Setting::bool('hide_header_title', false));
        $themeColor = \App\Models\Setting::get('theme_color', '#206bc4');
        View::share('themeColor', $themeColor);
        $rgb = sscanf(ltrim($themeColor, '#'), '%02x%02x%02x');
        View::share('themeColorRgb', implode(',', $rgb && count($rgb) === 3 ? $rgb : [32, 107, 196]));

        // Logo, favicon & footer institusi
        $logo = \App\Models\Setting::get('logo_path');
        $logoDark = \App\Models\Setting::get('logo_dark_path');
        $favicon = \App\Models\Setting::get('favicon_path');
        View::share('logoUrl', $logo ? Storage::url($logo) : asset('favicon.svg'));
        View::share('logoDarkUrl', $logoDark ? Storage::url($logoDark) : null);
        View::share('hasLogoDark', (bool) $logoDark);
        View::share('logoHeight', (int) (\App\Models\Setting::get('logo_height') ?: 32));
        View::share('faviconUrl', $favicon ? Storage::url($favicon) : asset('favicon.svg'));
        View::share('footerText', \App\Models\Setting::get('footer_text', 'Prodi Manajemen · Fakultas Ekonomi dan Bisnis · UNM'));
        View::share('institutionCity', \App\Models\Setting::get('institution_city', 'Makassar'));

        // Status integrasi AI (untuk menyembunyikan tombol AI bila dinonaktifkan)
        View::share('aiEnabled', \App\Models\Setting::bool('ai_enabled', true));

        // Sapaan menurut waktu (WITA)
        $hour = (int) now()->timezone('Asia/Makassar')->format('H');
        View::share('greeting', match (true) {
            $hour < 11 => 'Selamat pagi',
            $hour < 15 => 'Selamat siang',
            $hour < 18 => 'Selamat sore',
            default => 'Selamat malam',
        });

        // Logo sebagai data URI hanya dihitung saat merender PDF (hindari disk I/O pada request biasa)
        View::composer(['exports.*', 'reports.pdf', 'syllabus.pdf'], function ($view) use ($logo) {
            static $cachedLogo = null;
            static $cachedLogoPath = null;

            if ($cachedLogoPath !== $logo) {
                $cachedLogoPath = $logo;
                $cachedLogo = null;
                if ($logo) {
                    $abs = Storage::disk('public')->path($logo);
                    $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
                    if (is_file($abs) && in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'])) {
                        $mime = $ext === 'jpg' ? 'jpeg' : $ext;
                        $cachedLogo = 'data:image/'.$mime.';base64,'.base64_encode((string) file_get_contents($abs));
                    }
                }
            }

            $view->with('logoData', $cachedLogo);
        });

        // Lonceng notifikasi pada layout utama
        View::composer('layouts.app', function ($view) {
            $user = auth()->user();
            $unread = $user ? $user->notifications()->unread()->count() : 0;
            $recent = $user ? $user->notifications()->take(6)->get() : collect();

            $view->with('navUnreadCount', $unread)->with('navNotifications', $recent);
        });

        // Switcher lintas kelas pada header mata kuliah
        View::composer('courses._hero', function ($view) {
            $user = auth()->user();
            if (! $user) {
                $view->with('switcherCourses', collect())->with('switcherRoute', 'courses.show');

                return;
            }

            $courses = ($user->isDosen() ? $user->teachingCourses() : $user->enrolledCourses())
                ->where('courses.status', \App\Models\Course::STATUS_ACTIVE)
                ->orderBy('courses.name')
                ->orderBy('courses.class_name')
                ->get(['courses.id', 'courses.name', 'courses.code', 'courses.class_name']);

            $tabRoutes = [
                'courses.show', 'courses.materials', 'courses.students',
                'assignments.index', 'attendance.index', 'grades.index',
                'forum.index', 'announcements.index', 'syllabus.show',
                'analytics.index', 'reports.index',
            ];
            $current = request()->route()?->getName();
            $switcherRoute = in_array($current, $tabRoutes, true) ? $current : 'courses.show';

            $view->with('switcherCourses', $courses)->with('switcherRoute', $switcherRoute);
        });

        // Badge jumlah pengumpulan belum dinilai pada subnavigasi kelas (khusus dosen)
        View::composer('courses._subnav', function ($view) {
            $user = auth()->user();
            $course = $view->getData()['course'] ?? null;
            $ungraded = 0;

            if ($user?->isDosen() && $course instanceof \App\Models\Course) {
                $ungraded = $course->submissions()
                    ->whereNotNull('submissions.submitted_at')
                    ->whereNull('submissions.score')
                    ->count();
            }

            $view->with('subnavUngradedCount', $ungraded);
        });

        // Daftar kelas tujuan untuk modal salin tugas/kuis/pertemuan ke kelas paralel
        View::composer(['courses.show', 'assignments._duplicate-modal'], function ($view) {
            $user = auth()->user();
            $targets = $user?->isDosen()
                ? $user->teachingCourses()
                    ->where('status', \App\Models\Course::STATUS_ACTIVE)
                    ->orderBy('name')
                    ->orderBy('class_name')
                    ->get(['id', 'name', 'code', 'class_name'])
                : collect();

            $view->with('duplicateTargetCourses', $targets);
        });

        $this->registerActivityLogging();
        $this->registerHairlineIconCompiler();
    }

    /** Ubah seluruh ikon statis Tabler (<i class="ti ti-..."></i>) di Blade menjadi SVG Hairline Icons saat kompilasi. */
    private function registerHairlineIconCompiler(): void
    {
        Blade::prepareStringsForCompilationUsing(function (string $template): string {
            if (! str_contains($template, 'ti-') || str_contains($template, '@page') || str_contains($template, 'dompdf')) {
                return $template;
            }

            return (string) preg_replace_callback(
                '/<i\s+class="ti\s+ti-([a-z0-9-]+)([^"{}]*)"([^>{}]*)><\/i>/',
                static fn (array $m): string => '{!! \\'.HairlineIcons::class.'::fromTabler('
                    .var_export('ti-'.$m[1], true).', '
                    .var_export(trim($m[2]), true).', '
                    .var_export(trim($m[3]), true)
                    .') !!}',
                $template,
            );
        });
    }

    /** Catat otomatis pembuatan & penghapusan entitas penting (riwayat aktivitas). */
    private function registerActivityLogging(): void
    {
        $logged = [
            \App\Models\Course::class => ['kelas', 'name'],
            \App\Models\Assignment::class => ['tugas/kuis', 'title'],
            \App\Models\Material::class => ['materi', 'title'],
            \App\Models\Announcement::class => ['pengumuman', 'title'],
        ];

        foreach ($logged as $class => [$noun, $attr]) {
            $class::created(function ($model) use ($noun, $attr) {
                \App\Services\Activity::log('create', 'Menambahkan '.$noun.': "'.($model->{$attr} ?? '-').'"');
            });
            $class::updated(function ($model) use ($noun, $attr) {
                \App\Services\Activity::log('update', 'Memperbarui '.$noun.': "'.($model->{$attr} ?? '-').'"');
            });
            $class::deleted(function ($model) use ($noun, $attr) {
                \App\Services\Activity::log('delete', 'Menghapus '.$noun.': "'.($model->{$attr} ?? '-').'"');
            });
        }
    }
}
