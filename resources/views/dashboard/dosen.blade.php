@extends('layouts.app')

@section('title', 'Dashboard Dosen')
@section('page-pretitle', $greeting . ',')
@section('page-title', auth()->user()->name)

@php($periodeLabel = $periode === 'all' ? 'Semua semester' : ($periode === 'active' ? $activeLabel : \App\Models\Semester::keyLabel($periode)))

@section('page-actions')
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <div class="dropdown">
            <button class="btn dropdown-toggle" type="button" data-bs-toggle="dropdown">
                <i class="ti ti-calendar me-1"></i>{{ $periodeLabel }}
            </button>
            <div class="dropdown-menu dropdown-menu-end">
                <a class="dropdown-item {{ $periode === 'active' ? 'active' : '' }}" href="{{ route('dashboard.dosen', ['periode' => 'active']) }}">
                    {{ $activeLabel }} <span class="badge bg-blue-lt ms-1">aktif</span>
                </a>
                <div class="dropdown-divider"></div>
                @foreach ($periods as $p)
                    <a class="dropdown-item {{ $periode === $p->key ? 'active' : '' }}" href="{{ route('dashboard.dosen', ['periode' => $p->key]) }}">
                        {{ $p->label }}
                        @if (in_array($p->key, $activeKeys, true))<span class="badge bg-green-lt ms-1">aktif</span>@endif
                    </a>
                @endforeach
                <div class="dropdown-divider"></div>
                <a class="dropdown-item {{ $periode === 'all' ? 'active' : '' }}" href="{{ route('dashboard.dosen', ['periode' => 'all']) }}">Semua semester</a>
            </div>
        </div>
        <a href="{{ route('courses.create') }}" class="btn btn-primary d-none d-sm-inline-flex"><i class="ti ti-plus me-1"></i>Buat Kelas</a>
    </div>
@endsection

@section('content')
@if (auth()->user()->isAdmin())
    <a href="{{ route('admin.lecturers.index') }}" class="card card-lift mb-3 text-reset text-decoration-none">
        <div class="card-body py-3 d-flex align-items-center gap-3">
            <span class="v3-ico-sq text-white" style="background:var(--v3-blue);"><i class="ti ti-user-plus" aria-hidden="true"></i></span>
            <div class="responsive-item-main">
                <div class="fw-bold">Pendaftaran dosen</div>
                <div class="text-secondary small">{{ $pendingLecturerCount }} akun menunggu aktivasi</div>
            </div>
            @if ($pendingLecturerCount)<span class="badge bg-orange-lt rounded-pill">{{ $pendingLecturerCount }}</span>@endif
            <i class="ti ti-chevron-right text-secondary" aria-hidden="true"></i>
        </div>
    </a>
@endif

@if ($periods->isEmpty())
    @include('partials.welcome-banner')
@endif

{{-- Quick actions strip --}}
<div class="lms-quick-actions mb-3">
    <a href="{{ route('courses.create') }}" class="btn btn-primary d-sm-none"><i class="ti ti-plus me-1"></i>Buat Kelas</a>
    @if ($activeCourses->isNotEmpty())
        <div class="dropdown">
            <button class="btn dropdown-toggle" type="button" data-bs-toggle="dropdown"><i class="ti ti-speakerphone me-1"></i>Pengumuman</button>
            <div class="dropdown-menu">
                @foreach ($activeCourses as $c)
                    <a class="dropdown-item" href="{{ route('announcements.index', ['course' => $c, 'compose' => 1]) }}">{{ $c->name }}@if ($c->class_name) — {{ $c->class_name }}@endif</a>
                @endforeach
            </div>
        </div>
    @endif
    @if ($todayMeetings->isNotEmpty())
        <div class="dropdown">
            <button class="btn dropdown-toggle" type="button" data-bs-toggle="dropdown"><i class="ti ti-qrcode me-1"></i>Absensi Hari Ini</button>
            <div class="dropdown-menu">
                @foreach ($todayMeetings as $m)
                    <a class="dropdown-item" href="{{ route('attendance.session', $m) }}">{{ $m->course->name }}@if ($m->course->class_name) ({{ $m->course->class_name }})@endif · P{{ $m->number }}</a>
                @endforeach
            </div>
        </div>
    @endif
    <a href="{{ route('calendar') }}" class="btn"><i class="ti ti-calendar me-1"></i>Kalender</a>
</div>

{{-- v3 4-Column KPI Row --}}
@php($totalActions = $needGrading->count() + $needAttendance->count())
@php($statCards = [
    ['Kelas Aktif', $stats['active_courses'], 'ti-school', 'primary', route('courses.index', ['periode' => $periode]), $periodeLabel],
    ['Mahasiswa', $stats['students'], 'ti-users', 'green', auth()->user()->isAdmin() ? route('admin.students.index') : route('courses.index'), 'Terdaftar aktif'],
    ['Mata Kuliah', $stats['subjects'], 'ti-book', 'azure', route('courses.index', ['periode' => $periode]), 'Kode unik diampu'],
    ['Tugas & Kuis', $stats['assignments'], 'ti-checklist', 'orange', null, $needGrading->count() > 0 ? $needGrading->count().' perlu dinilai' : 'Semua tertangani'],
])
<div class="row g-2 g-md-3 mb-3">
    @foreach ($statCards as [$label, $value, $icon, $color, $url, $sub])
        <div class="col-6 col-lg-3">@include('dashboard._stat-card')</div>
    @endforeach
</div>

{{-- v3 2-Column Modular Insights --}}
@php($shownGrading = $needGrading->take(6))
@php($shownAttendance = $needAttendance->take(6))
@php($hiddenActions = $totalActions - $shownGrading->count() - $shownAttendance->count())
@php($v3Colors = ['var(--v3-blue)', 'var(--v3-teal)', 'var(--v3-green)', 'var(--v3-coral)', 'var(--v3-amber)'])
@php($avgMeetPct = $activeCourses->isNotEmpty() ? (int) round($activeCourses->avg(fn ($c) => min(100, $c->meetings_count / 16 * 100))) : 0)
@php($gradedCoursesPct = $activeCourses->isNotEmpty() ? (int) round($activeCourses->where('ungraded_count', 0)->count() / $activeCourses->count() * 100) : 100)

<div class="row g-3 align-items-start">
    {{-- Kolom Kiri: Progres Kelas + Ringkasan Donut --}}
    <div class="col-12 col-lg-7 d-flex flex-column gap-3">
        <div class="card">
            <div class="card-header d-flex align-items-center">
                <h3 class="card-title mb-0">Progres Kelas <span class="text-secondary fw-normal small">· {{ $periodeLabel }}</span></h3>
                <a href="{{ route('courses.index', ['periode' => $periode]) }}" class="btn btn-sm ms-auto">Lihat semua</a>
            </div>
            @if ($activeCourses->isEmpty())
                <div class="card-body">
                    @if ($periods->isEmpty())
                        <x-empty-state icon="ti-school" title="Belum ada kelas" description="Mulai dengan membuat kelas pertama Anda.">
                            <a href="{{ route('courses.create') }}" class="btn btn-primary"><i class="ti ti-plus me-1"></i>Buat Kelas</a>
                        </x-empty-state>
                    @elseif ($periode === 'all')
                        <x-empty-state icon="ti-school-off" title="Belum ada kelas aktif" description="Semua kelas Anda sudah ditandai selesai.">
                            <a href="{{ route('courses.create') }}" class="btn btn-primary"><i class="ti ti-plus me-1"></i>Buat Kelas</a>
                        </x-empty-state>
                    @else
                        <x-empty-state icon="ti-calendar-off" title="Belum ada kelas di {{ $periodeLabel }}">
                            <a href="{{ route('courses.create') }}" class="btn btn-primary"><i class="ti ti-plus me-1"></i>Buat Kelas</a>
                        </x-empty-state>
                    @endif
                </div>
            @else
                <div class="list-group list-group-flush">
                    @foreach ($activeCourses as $idx => $course)
                        @php($barColor = $v3Colors[$idx % count($v3Colors)])
                        @php($pct = min(100, (int) round($course->meetings_count / 16 * 100)))
                        <div class="list-group-item py-3">
                            <div class="d-flex align-items-center gap-3">
                                <span class="v3-ico-circle text-white" style="background:{{ $barColor }};"><i class="ti ti-book"></i></span>
                                <div class="min-w-0 flex-fill">
                                    <a href="{{ route('courses.show', $course) }}" class="fw-semibold text-reset text-decoration-none line-clamp-1">
                                        {{ $course->name }}@if ($course->class_name) <span class="text-secondary fw-normal">· {{ $course->class_name }}</span>@endif
                                    </a>
                                    <div class="small text-secondary">
                                        {{ $course->code }} · {{ $course->students_count }} mhs
                                        @if ($course->ungraded_count > 0)
                                            · <a href="{{ route('assignments.index', $course) }}" class="fw-semibold text-orange text-decoration-none">{{ $course->ungraded_count }} dinilai</a>
                                        @endif
                                    </div>
                                </div>
                                <div class="text-end flex-shrink-0">
                                    <div class="fw-bold small num">{{ $course->meetings_count }}/16</div>
                                    <div class="v3-mini-bar mt-1"><span style="width:{{ $pct }}%;background:{{ $barColor }};"></span></div>
                                </div>
                                <div class="d-none d-sm-flex gap-1 flex-shrink-0">
                                    <a href="{{ route('attendance.index', $course) }}" class="btn btn-sm btn-icon" title="Kehadiran" aria-label="Kehadiran"><i class="ti ti-qrcode"></i></a>
                                    <a href="{{ route('grades.index', $course) }}" class="btn btn-sm btn-icon" title="Penilaian" aria-label="Penilaian"><i class="ti ti-clipboard-check"></i></a>
                                    <a href="{{ route('courses.show', $course) }}" class="btn btn-sm btn-primary">Kelola</a>
                                </div>
                            </div>
                            <div class="d-flex gap-2 mt-2 d-sm-none">
                                <a href="{{ route('courses.show', $course) }}" class="btn btn-sm btn-primary flex-fill">Kelola</a>
                                <a href="{{ route('assignments.index', $course) }}" class="btn btn-sm btn-icon" aria-label="Tugas & Kuis"><i class="ti ti-checklist"></i></a>
                                <a href="{{ route('attendance.index', $course) }}" class="btn btn-sm btn-icon" aria-label="Kehadiran"><i class="ti ti-qrcode"></i></a>
                                <a href="{{ route('grades.index', $course) }}" class="btn btn-sm btn-icon" aria-label="Penilaian"><i class="ti ti-clipboard-check"></i></a>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        @if ($activeCourses->isNotEmpty())
        <div class="card">
            <div class="card-header"><h3 class="card-title mb-0">Ringkasan Akademik</h3></div>
            <div class="card-body">
                <div class="row text-center g-3">
                    <div class="col-4">
                        <div class="v3-ring" style="background:conic-gradient(var(--v3-teal) 0 {{ round($avgMeetPct * 3.6) }}deg, var(--v3-track) {{ round($avgMeetPct * 3.6) }}deg 360deg);">
                            <div class="v3-ring__inner">{{ $avgMeetPct }}%</div>
                        </div>
                        <div class="small fw-semibold mt-2">Pertemuan</div>
                        <div class="text-secondary" style="font-size:.72rem;">Rata-rata /16</div>
                    </div>
                    <div class="col-4">
                        <div class="v3-ring" style="background:conic-gradient(var(--v3-blue) 0 {{ round($gradedCoursesPct * 3.6) }}deg, var(--v3-track) {{ round($gradedCoursesPct * 3.6) }}deg 360deg);">
                            <div class="v3-ring__inner">{{ $gradedCoursesPct }}%</div>
                        </div>
                        <div class="small fw-semibold mt-2">Penilaian</div>
                        <div class="text-secondary" style="font-size:.72rem;">Kelas tuntas</div>
                    </div>
                    <div class="col-4">
                        <div class="v3-ring" style="background:conic-gradient(var(--v3-green) 0 360deg);">
                            <div class="v3-ring__inner">{{ $stats['active_courses'] }}</div>
                        </div>
                        <div class="small fw-semibold mt-2">Kelas Aktif</div>
                        <div class="text-secondary" style="font-size:.72rem;">{{ $stats['students'] }} mahasiswa</div>
                    </div>
                </div>
            </div>
        </div>
        @endif
    </div>

    {{-- Kolom Kanan: Perlu Tindakan --}}
    <div class="col-12 col-lg-5">
        <div class="card">
            <div class="card-header d-flex align-items-center">
                <h3 class="card-title mb-0">Perlu Tindakan @if ($totalActions > 0)<i class="ti ti-alert-triangle ms-1" style="color:var(--v3-amber);"></i>@endif</h3>
                @if ($totalActions > 0)<span class="badge bg-orange-lt rounded-pill ms-auto">{{ $totalActions }}</span>@endif
            </div>
            @if ($totalActions === 0)
                <div class="card-body text-center text-secondary py-4">
                    <i class="ti ti-circle-check" style="font-size:2.2rem;color:var(--v3-green);"></i>
                    <div class="mt-2 small">Tidak ada tindakan mendesak — semuanya sudah ditangani.</div>
                </div>
            @else
                <div class="list-group list-group-flush">
                    @foreach ($shownGrading as $a)
                        <a href="{{ route('assignments.show', $a) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3">
                            <span class="v3-ico-sq text-white" style="background:var(--v3-amber);"><i class="ti ti-clipboard-check"></i></span>
                            <div class="min-w-0 flex-fill">
                                <div class="fw-semibold line-clamp-1">{{ $a->title }}</div>
                                <div class="small text-secondary line-clamp-1">{{ $a->course->name }}@if ($a->course->class_name) ({{ $a->course->class_name }})@endif · {{ $a->isQuiz() ? 'Kuis' : 'Tugas' }}</div>
                            </div>
                            <span class="small fw-semibold flex-shrink-0" style="color:var(--v3-coral);">{{ $a->ungraded_count }} dinilai</span>
                        </a>
                    @endforeach
                    @foreach ($shownAttendance as $m)
                        <a href="{{ route('attendance.session', $m) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3">
                            <span class="v3-ico-sq text-white" style="background:var(--v3-blue);"><i class="ti ti-qrcode"></i></span>
                            <div class="min-w-0 flex-fill">
                                <div class="fw-semibold line-clamp-1">P{{ $m->number }} — {{ $m->topic }}</div>
                                <div class="small text-secondary line-clamp-1">{{ $m->course->name }}@if ($m->course->class_name) ({{ $m->course->class_name }})@endif · {{ $m->date->translatedFormat('d M Y') }}</div>
                            </div>
                            <span class="small fw-semibold flex-shrink-0" style="color:var(--v3-blue);">QR →</span>
                        </a>
                    @endforeach
                    @if ($hiddenActions > 0)
                        <div class="list-group-item text-secondary small text-center">+{{ $hiddenActions }} tindakan lainnya</div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>.page-pretitle { text-transform: none; }</style>
@endpush
