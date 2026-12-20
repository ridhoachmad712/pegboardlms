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
            <span class="v3-ico-sq v3-ico-tone-blue"><i class="ti ti-user-plus" aria-hidden="true"></i></span>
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
            <button class="btn dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}'><i class="ti ti-speakerphone me-1"></i>Pengumuman</button>
            <div class="dropdown-menu">
                @foreach ($activeCourses as $c)
                    <a class="dropdown-item" href="{{ route('announcements.index', ['course' => $c, 'compose' => 1]) }}">{{ $c->name }}@if ($c->class_name) — {{ $c->class_name }}@endif</a>
                @endforeach
            </div>
        </div>
    @endif
    @if ($todayMeetings->isNotEmpty())
        <div class="dropdown">
            <button class="btn dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}'><i class="ti ti-qrcode me-1"></i>Absensi Hari Ini</button>
            <div class="dropdown-menu">
                @foreach ($todayMeetings as $m)
                    <a class="dropdown-item" href="{{ route('attendance.session', $m) }}">{{ $m->course->name }}@if ($m->course->class_name) ({{ $m->course->class_name }})@endif · P{{ $m->number }}</a>
                @endforeach
            </div>
        </div>
    @endif
</div>

{{-- Strip metrik ringkas (1 kartu bersekat 1px) --}}
@php($totalActions = $needGrading->count() + $needAttendance->count())
<div class="card mb-3 overflow-hidden">
    <div class="v3-summary-grid">
        <a href="{{ route('courses.index', ['periode' => $periode]) }}" class="v3-summary-cell text-reset text-decoration-none">
            <div class="v3-summary-cell__val">{{ $stats['active_courses'] }}</div>
            <div class="v3-summary-cell__lbl">Kelas Aktif · {{ $periodeLabel }}</div>
        </a>
        <a href="{{ auth()->user()->isAdmin() ? route('admin.students.index') : route('courses.index') }}" class="v3-summary-cell text-reset text-decoration-none">
            <div class="v3-summary-cell__val" style="color:var(--v3-green);">{{ $stats['students'] }}</div>
            <div class="v3-summary-cell__lbl">Mahasiswa Aktif</div>
        </a>
        <a href="{{ route('courses.index', ['periode' => $periode]) }}" class="v3-summary-cell text-reset text-decoration-none">
            <div class="v3-summary-cell__val" style="color:var(--v3-blue);">{{ $stats['subjects'] }}</div>
            <div class="v3-summary-cell__lbl">Mata Kuliah Diampu</div>
        </a>
        <div class="v3-summary-cell">
            <div class="v3-summary-cell__val" style="color:{{ $needGrading->count() > 0 ? 'var(--v3-amber)' : 'var(--lms-ink)' }};">{{ $stats['assignments'] }}</div>
            <div class="v3-summary-cell__lbl">{{ $needGrading->count() > 0 ? $needGrading->count().' tugas perlu dinilai' : 'Semua tertangani' }}</div>
        </div>
    </div>
</div>

{{-- Fokus Hari Ini: jadwal mengajar hari ini + tombol QR langsung --}}
@if ($todayMeetings->isNotEmpty())
    <div class="card border-primary mb-3 overflow-hidden">
        <div class="card-header d-flex align-items-center gap-2 py-2">
            <span class="v3-ico-sq v3-ico-tone-blue" style="width:1.75rem;height:1.75rem;"><i class="ti ti-calendar-event"></i></span>
            <h3 class="card-title mb-0">Jadwal Mengajar Hari Ini</h3>
            <span class="badge bg-blue-lt rounded-pill ms-auto">{{ $todayMeetings->count() }} kelas</span>
        </div>
        <div class="list-group list-group-flush">
            @foreach ($todayMeetings as $tm)
                <div class="list-group-item py-2 d-flex flex-wrap align-items-center gap-2">
                    <span class="v3-meet-num">P{{ $tm->number }}</span>
                    <div class="min-w-0 flex-fill">
                        <div class="fw-bold line-clamp-1">{{ $tm->course->name }}@if ($tm->course->class_name) · {{ $tm->course->class_name }}@endif</div>
                        <div class="small text-secondary line-clamp-1">{{ $tm->topic }}@if ($tm->location) · {{ $tm->location }}@endif</div>
                    </div>
                    <div class="btn-list flex-shrink-0">
                        <a href="{{ route('courses.show', $tm->course) }}" class="btn btn-sm">Materi</a>
                        <a href="{{ route('attendance.session', $tm) }}" class="btn btn-sm btn-primary"><i class="ti ti-qrcode me-1"></i>Buka QR</a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif

{{-- Command Center 2 Kolom: Progres Kelas + Antrean Penilaian & Tindakan --}}
@php($shownGrading = $needGrading->take(6))
@php($shownAttendance = $needAttendance->take(6))
@php($hiddenActions = $totalActions - $shownGrading->count() - $shownAttendance->count())
@php($v3Colors = ['var(--v3-blue)', 'var(--v3-teal)', 'var(--v3-green)', 'var(--v3-coral)', 'var(--v3-amber)'])
@php($v3Tones = ['blue', 'teal', 'green', 'coral', 'amber'])

<div class="row g-3 align-items-start">
    {{-- Kolom Kiri: Progres Kelas --}}
    <div class="col-12 col-lg-7">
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
                        @php($tileTone = $v3Tones[$idx % count($v3Tones)])
                        @php($pct = min(100, (int) round($course->meetings_count / $course->targetMeetings() * 100)))
                        <div class="list-group-item py-3">
                            <div class="d-flex align-items-center gap-3">
                                <span class="v3-ico-circle v3-ico-tone-{{ $tileTone }}"><i class="ti ti-book"></i></span>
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
                                    <div class="fw-bold small num">{{ $course->meetings_count }}/{{ $course->targetMeetings() }}</div>
                                    <div class="v3-mini-bar mt-1"><span style="width:{{ $pct }}%;background:{{ $barColor }};"></span></div>
                                </div>
                                <div class="d-none d-sm-flex gap-1 flex-shrink-0">
                                    <a href="{{ route('attendance.index', $course) }}" class="btn btn-sm btn-icon" title="Kehadiran" aria-label="Kehadiran"><i class="ti ti-qrcode"></i></a>
                                    <a href="{{ route('grades.index', $course) }}" class="btn btn-sm btn-icon" title="Penilaian" aria-label="Penilaian"><i class="ti ti-clipboard-check"></i></a>
                                    <a href="{{ route('courses.show', $course) }}" class="btn btn-sm">Kelola</a>
                                </div>
                            </div>
                            <div class="d-flex gap-2 mt-2 d-sm-none">
                                <a href="{{ route('courses.show', $course) }}" class="btn btn-sm flex-fill">Kelola</a>
                                <a href="{{ route('assignments.index', $course) }}" class="btn btn-sm btn-icon" aria-label="Tugas & Kuis"><i class="ti ti-checklist"></i></a>
                                <a href="{{ route('attendance.index', $course) }}" class="btn btn-sm btn-icon" aria-label="Kehadiran"><i class="ti ti-qrcode"></i></a>
                                <a href="{{ route('grades.index', $course) }}" class="btn btn-sm btn-icon" aria-label="Penilaian"><i class="ti ti-clipboard-check"></i></a>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- Kolom Kanan: Antrean Penilaian & Sesi Tertunda --}}
    <div class="col-12 col-lg-5">
        <div class="card">
            <div class="card-header d-flex align-items-center">
                <h3 class="card-title mb-0">Antrean Penilaian &amp; Tindakan @if ($totalActions > 0)<i class="ti ti-alert-triangle ms-1" style="color:var(--v3-amber);"></i>@endif</h3>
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
                        <div class="list-group-item d-flex align-items-center gap-3 py-3">
                            <span class="v3-ico-sq v3-ico-tone-amber"><i class="ti ti-clipboard-check"></i></span>
                            <a href="{{ route('assignments.show', $a) }}" class="min-w-0 flex-fill text-reset text-decoration-none">
                                <div class="fw-semibold line-clamp-1">{{ $a->title }}</div>
                                <div class="small text-secondary line-clamp-1">{{ $a->course->name }}@if ($a->course->class_name) ({{ $a->course->class_name }})@endif · {{ $a->ungraded_count }} belum dinilai</div>
                            </a>
                            <a href="{{ $a->isQuiz() ? route('assignments.show', $a) : route('grading.show', $a) }}" class="btn btn-sm btn-primary flex-shrink-0">
                                {{ $a->isQuiz() ? 'Periksa' : 'Nilai' }}
                            </a>
                        </div>
                    @endforeach
                    @foreach ($shownAttendance as $m)
                        <div class="list-group-item d-flex align-items-center gap-3 py-3">
                            <span class="v3-ico-sq v3-ico-tone-blue"><i class="ti ti-qrcode"></i></span>
                            <a href="{{ route('attendance.session', $m) }}" class="min-w-0 flex-fill text-reset text-decoration-none">
                                <div class="fw-semibold line-clamp-1">P{{ $m->number }} — {{ $m->topic }}</div>
                                <div class="small text-secondary line-clamp-1">{{ $m->course->name }}@if ($m->course->class_name) ({{ $m->course->class_name }})@endif · {{ $m->date->translatedFormat('d M Y') }}</div>
                            </a>
                            <a href="{{ route('attendance.session', $m) }}" class="btn btn-sm flex-shrink-0">QR</a>
                        </div>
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
