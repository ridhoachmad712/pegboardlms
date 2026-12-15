@php
    $insideHero = $insideHero ?? false;
    $mobileOnly = $mobileOnly ?? false;
    $subnav = [
        ['courses.show', 'ti-home', 'Beranda', [$course], ['courses.show']],
        ['courses.materials', 'ti-folder', 'Materi', [$course], ['courses.materials']],
        ['assignments.index', 'ti-checklist', 'Tugas & Kuis', [$course], ['assignments.*', 'quizzes.*']],
        ['attendance.index', 'ti-qrcode', 'Absensi', [$course], ['attendance.*']],
        ['grades.index', 'ti-clipboard-check', 'Penilaian', [$course], ['grades.*']],
        ['forum.index', 'ti-messages', 'Forum', [$course], ['forum.*']],
        ['announcements.index', 'ti-speakerphone', 'Pengumuman', [$course], ['announcements.*']],
        ['syllabus.show', 'ti-file-text', 'RPS', [$course], ['syllabus.*']],
    ];
    if (auth()->user()->isDosen()) {
        array_splice($subnav, 1, 1);
        $subnav[0] = ['courses.show', 'ti-folder', 'Pertemuan & Materi', [$course], ['courses.show']];
        array_splice($subnav, 1, 0, [['courses.students', 'ti-users', 'Mahasiswa', [$course], ['courses.students']]]);
        $subnav[] = ['analytics.index', 'ti-chart-histogram', 'Analitik', [$course], ['analytics.*']];
        $subnav[] = ['reports.index', 'ti-report', 'Laporan', [$course], ['reports.*']];
    }

    $activeItem = collect($subnav)->first(fn ($it) => request()->routeIs($it[4])) ?? $subnav[0];
@endphp

{{-- Mobile navigation (< 768px) --}}
@if (! $insideHero || ! (auth()->user()->isMahasiswa() && ! request()->routeIs('courses.show')))
    <div @class(['d-md-none', 'px-3 pb-3 pt-1 border-top' => $insideHero, 'mb-3' => ! $insideHero, 'course-app-bar-sticky' => ! $insideHero && ! request()->routeIs('courses.show')])>
        @if (request()->routeIs('courses.show'))
            <div class="course-mobile-menu">
                @foreach (array_slice($subnav, 1) as [$route, $icon, $label, $params, $patterns])
                    <a class="course-mobile-menu__item" href="{{ route($route, $params) }}">
                        <x-icon :name="$icon" :active="request()->routeIs($patterns)" /><span>{{ $label }}</span>
                    </a>
                @endforeach
            </div>
        @else
            <div class="course-app-bar mb-0">
                <a href="{{ route('courses.show', $course) }}" class="course-app-bar__back" aria-label="Kembali ke {{ $course->name }}"><x-icon name="chevron-left" /></a>
                <div class="dropdown flex-fill min-w-0">
                    <button class="course-app-bar__menu dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="course-app-bar__icon"><x-icon :name="$activeItem[1]" :solid="true" /></span>
                        <span class="min-w-0 me-auto text-start">
                            <span class="course-app-bar__title text-truncate">{{ $activeItem[2] }}</span>
                            <span class="course-app-bar__course text-truncate">{{ $course->name }}</span>
                        </span>
                    </button>
                    <div class="dropdown-menu w-100">
                        @foreach ($subnav as [$route, $icon, $label, $params, $patterns])
                            <a class="dropdown-item d-flex align-items-center {{ request()->routeIs($patterns) ? 'active' : '' }}" href="{{ route($route, $params) }}">
                                <x-icon :name="$icon" :active="request()->routeIs($patterns)" class="me-2" />{{ $label }}
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif
    </div>
@endif

{{-- Desktop/tablet: clean underline tabs (kelompok utama + dropdown Lainnya untuk dosen) --}}
@unless ($mobileOnly)
    @php($primaryNav = auth()->user()->isDosen() ? array_slice($subnav, 0, 7) : $subnav)
    @php($moreNav = auth()->user()->isDosen() ? array_slice($subnav, 7) : [])
    @php($moreActive = collect($moreNav)->contains(fn ($it) => request()->routeIs($it[4])))
    <div class="v3-underline-tabs-wrap {{ $insideHero ? '' : 'v3-underline-tabs-wrap--standalone' }} d-none d-md-flex">
        <nav class="v3-underline-tabs" aria-label="Bagian mata kuliah">
            @foreach ($primaryNav as [$route, $icon, $label, $params, $patterns])
                <a class="v3-underline-tab {{ request()->routeIs($patterns) ? 'active' : '' }}" href="{{ route($route, $params) }}">
                    <x-icon :name="$icon" :active="request()->routeIs($patterns)" /><span>{{ $label }}</span>
                    @if ($route === 'assignments.index' && ($subnavUngradedCount ?? 0) > 0)
                        <span class="badge bg-orange-lt rounded-pill ms-1" style="font-size:.66rem;padding:.15em .45em;">{{ $subnavUngradedCount }}</span>
                    @endif
                </a>
            @endforeach
        </nav>
        @if (! empty($moreNav))
            <div class="dropdown v3-underline-more">
                <button type="button" class="v3-underline-tab border-0 bg-transparent dropdown-toggle {{ $moreActive ? 'active' : '' }}" data-bs-toggle="dropdown" aria-expanded="false">
                    <span>Lainnya</span>
                </button>
                <div class="dropdown-menu dropdown-menu-end">
                    @foreach ($moreNav as [$route, $icon, $label, $params, $patterns])
                        <a class="dropdown-item d-flex align-items-center gap-2 {{ request()->routeIs($patterns) ? 'active' : '' }}" href="{{ route($route, $params) }}">
                            <x-icon :name="$icon" :active="request()->routeIs($patterns)" /><span>{{ $label }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
@endunless

@once
@push('styles')
<style>
@media (max-width:767.98px){
    .course-app-bar{display:flex;align-items:center;gap:.5rem;}
    .course-app-bar__back{display:grid;place-items:center;width:2.65rem;height:2.65rem;flex:0 0 2.65rem;border:1px solid var(--lms-border);border-radius:10px;background:var(--lms-surface);color:inherit;text-decoration:none;}
    .course-app-bar__back i,.course-app-bar__back .hl-icon{font-size:1.2rem;width:1.2rem;height:1.2rem;}
    .course-app-bar__menu{display:flex;align-items:center;gap:.6rem;width:100%;min-height:2.65rem;padding:.35rem .75rem;border:1px solid var(--lms-border);border-radius:10px;background:var(--lms-surface);color:inherit;}
    .course-app-bar__icon{display:grid;place-items:center;width:1.75rem;height:1.75rem;flex:0 0 1.75rem;border-radius:8px;background:var(--v3-blue-soft);color:var(--v3-blue);}
    .course-app-bar__title,.course-app-bar__course{display:block;line-height:1.15;}
    .course-app-bar__title{font-size:.82rem;font-weight:600;}
    .course-app-bar__course{margin-top:.12rem;color:var(--lms-ink-2);font-size:.68rem;}
    .course-mobile-menu{display:grid;grid-template-columns:repeat(3,1fr);gap:.55rem;}
    .course-mobile-menu__item{display:flex;min-width:0;min-height:4.6rem;padding:.6rem .3rem;flex-direction:column;align-items:center;justify-content:center;gap:.35rem;border:1px solid var(--lms-border);border-radius:12px;background:var(--lms-surface-subtle);color:inherit;text-decoration:none;text-align:center;font-size:.72rem;font-weight:600;}
    .course-mobile-menu__item i,.course-mobile-menu__item .hl-icon{font-size:1.35rem;width:1.35rem;height:1.35rem;color:var(--v3-blue);}
    .course-mobile-menu__item:hover{color:var(--v3-blue);background:var(--v3-blue-soft);}
}
</style>
@endpush
@endonce

@if (! $mobileOnly && $course->isCompleted() && ! $insideHero)
    <div class="alert alert-secondary d-flex align-items-center mb-3" role="alert">
        <i class="ti ti-lock me-2 fs-3"></i>
        <div class="me-auto"><strong>Kelas selesai</strong> — mode lihat saja (read-only).</div>
        @if (auth()->user()->isDosen())
            <form method="POST" action="{{ route('courses.complete', $course) }}">
                @csrf @method('PATCH')
                <button class="btn btn-sm"><i class="ti ti-lock-open me-1"></i>Buka Kembali</button>
            </form>
        @endif
    </div>
@endif
