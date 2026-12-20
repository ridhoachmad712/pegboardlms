@extends('layouts.app')

@section('title', 'Kelas Saya')
@section('page-pretitle', 'Perkuliahan')
@section('page-title', 'Kelas Saya')

@section('page-actions')
    <div class="btn-list">
        <a href="{{ route('courses.trash') }}" class="btn"><i class="ti ti-trash me-1"></i>Tong Sampah</a>
        <a href="{{ route('courses.create') }}" class="btn btn-primary">
            <i class="ti ti-plus me-1"></i>Buat Kelas
        </a>
    </div>
@endsection

@section('content')
@php($periodeLabel = $periode === 'all' ? 'Semua semester' : ($periode === 'active' ? $activeLabel : \App\Models\Semester::keyLabel($periode)))
@php($v3Colors = ['var(--v3-blue)', 'var(--v3-teal)', 'var(--v3-green)', 'var(--v3-coral)', 'var(--v3-amber)'])
@php($v3Tones = ['blue', 'teal', 'green', 'coral', 'amber'])

<div class="mb-3 d-flex flex-wrap align-items-center gap-2">
    <ul class="nav nav-pills gap-1 mobile-segmented">
        <li class="nav-item">
            <a class="nav-link {{ $filter === 'active' ? 'active' : '' }}" href="{{ route('courses.index', ['periode' => $periode]) }}">
                <i class="ti ti-school me-1"></i>Aktif <span class="badge bg-secondary-lt rounded-pill ms-1">{{ $activeCount }}</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $filter === 'completed' ? 'active' : '' }}" href="{{ route('courses.index', ['status' => 'completed', 'periode' => $periode]) }}">
                <i class="ti ti-circle-check me-1"></i>Selesai <span class="badge bg-secondary-lt rounded-pill ms-1">{{ $completedCount }}</span>
            </a>
        </li>
    </ul>

    <div class="dropdown ms-auto">
        <button class="btn dropdown-toggle" type="button" data-bs-toggle="dropdown">
            <i class="ti ti-calendar me-1"></i>{{ $periodeLabel }}
        </button>
        <div class="dropdown-menu dropdown-menu-end">
            <a class="dropdown-item {{ $periode === 'active' ? 'active' : '' }}" href="{{ route('courses.index', ['status' => $filter, 'periode' => 'active']) }}">
                {{ $activeLabel }} <span class="badge bg-blue-lt ms-1">aktif</span>
            </a>
            <div class="dropdown-divider"></div>
            @foreach ($periods as $p)
                <a class="dropdown-item {{ $periode === $p->key ? 'active' : '' }}" href="{{ route('courses.index', ['status' => $filter, 'periode' => $p->key]) }}">
                    {{ $p->label }}
                    @if (in_array($p->key, $activeKeys, true))<span class="badge bg-green-lt ms-1">aktif</span>@endif
                </a>
            @endforeach
            <div class="dropdown-divider"></div>
            <a class="dropdown-item {{ $periode === 'all' ? 'active' : '' }}" href="{{ route('courses.index', ['status' => $filter, 'periode' => 'all']) }}">Semua semester</a>
        </div>
    </div>
</div>

@if ($courses->isEmpty())
    <div class="card">
        <div class="card-body">
            @if ($filter === 'completed')
                <x-empty-state icon="ti-circle-check" title="Belum ada kelas selesai"
                    description="Kelas yang sudah Anda tandai selesai akan muncul di sini." />
            @else
                <x-empty-state icon="ti-school" title="Belum ada kelas aktif"
                    description="Buat kelas pertama Anda untuk mulai mengelola materi dan mahasiswa.">
                    <a href="{{ route('courses.create') }}" class="btn btn-primary"><i class="ti ti-plus me-1"></i>Buat Kelas</a>
                </x-empty-state>
            @endif
        </div>
    </div>
@else
    <div class="row g-3">
        @foreach ($courses as $idx => $course)
            @php($tileColor = $v3Colors[$idx % count($v3Colors)])
            @php($tileTone = $v3Tones[$idx % count($v3Tones)])
            @php($pct = min(100, (int) round($course->meetings_count / $course->targetMeetings() * 100)))
            <div class="col-12 col-md-6 col-xl-4">
                <div class="card card-lift h-100 d-flex flex-column {{ $course->isCompleted() ? 'course-archived' : '' }}">
                    <div class="card-body flex-fill d-flex flex-column gap-3">
                        <div class="d-flex align-items-start gap-3">
                            <span class="v3-ico-sq v3-ico-tone-{{ $tileTone }}" style="width:2.35rem;height:2.35rem;border-radius:10px;font-size:1.15rem;"><i class="ti ti-book"></i></span>
                            <div class="min-w-0 flex-fill">
                                <a href="{{ route('courses.show', $course) }}" class="fw-bold text-reset text-decoration-none line-clamp-2" style="font-size:1rem;">{{ $course->name }}</a>
                                <div class="text-secondary small mt-1">
                                    {{ $course->code }}@if ($course->class_name) · {{ $course->class_name }}@endif · {{ $course->semester }} {{ $course->year }}
                                </div>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between small text-secondary num">
                            <span><i class="ti ti-users me-1"></i>{{ $course->students_count }} Mahasiswa</span>
                            <span>{{ $course->meetings_count }} / {{ $course->targetMeetings() }} Pertemuan</span>
                        </div>

                        <div class="v3-mini-bar w-100"><span style="width:{{ $pct }}%;background:{{ $tileColor }};"></span></div>
                    </div>
                    <div class="card-footer d-flex align-items-center justify-content-between gap-2">
                        @if ($course->isCompleted())
                            <a href="{{ route('courses.show', $course) }}" class="btn btn-sm flex-fill"><i class="ti ti-eye me-1"></i>Lihat</a>
                            <form method="POST" action="{{ route('courses.complete', $course) }}">
                                @csrf @method('PATCH')
                                <button class="btn btn-sm btn-success"><i class="ti ti-lock-open me-1"></i>Buka Kembali</button>
                            </form>
                        @else
                            @if ($course->ungraded_count > 0)
                                <a href="{{ route('assignments.index', $course) }}" class="small fw-semibold text-decoration-none" style="color:var(--v3-coral);">{{ $course->ungraded_count }} perlu dinilai</a>
                            @else
                                <span class="small fw-semibold" style="color:var(--v3-green);">✓ Semua dinilai</span>
                            @endif
                            <div class="d-flex gap-1 ms-auto">
                                <a href="{{ route('attendance.index', $course) }}" class="btn btn-sm btn-icon" title="Absensi" aria-label="Absensi"><i class="ti ti-qrcode"></i></a>
                                <a href="{{ route('grades.index', $course) }}" class="btn btn-sm btn-icon" title="Penilaian" aria-label="Penilaian"><i class="ti ti-clipboard-check"></i></a>
                                <a href="{{ route('courses.show', $course) }}" class="btn btn-sm">Kelola</a>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endif
@endsection
