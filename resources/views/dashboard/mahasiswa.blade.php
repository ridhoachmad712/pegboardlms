@extends('layouts.app')

@section('title', 'Dashboard')
@section('page-pretitle', $greeting . ',')
@section('page-title', auth()->user()->name)

@section('content')
<div class="d-none d-md-block">@include('partials.welcome-banner')</div>

{{-- Peringatan kehadiran rendah (<75%) --}}
@if ($lowAttendance->isNotEmpty())
    <div class="card mb-3" style="border-color:rgba(230,113,87,.35);">
        <div class="card-body py-3 d-flex align-items-start gap-3">
            <span class="v3-ico-sq text-white" style="background:var(--v3-coral);"><i class="ti ti-alert-triangle"></i></span>
            <div class="min-w-0">
                <div class="fw-bold">Peringatan Kehadiran (&lt; 75%)</div>
                <div class="small text-secondary">
                    @foreach ($lowAttendance as $item)
                        <a href="{{ route('attendance.index', $item['course']) }}" class="fw-semibold text-reset">{{ $item['course']->name }} ({{ $item['percent'] }}%)</a>@unless ($loop->last), @endunless
                    @endforeach
                </div>
            </div>
        </div>
    </div>
@endif

{{-- v3 4-Column KPI Row --}}
@php($studentStats = [
    ['Kelas Diikuti', $stats['courses'], 'ti-school', 'primary', route('courses.index'), 'Semester aktif'],
    ['Tugas Pending', $stats['pending'], 'ti-checklist', 'orange', route('activities.index'), $stats['pending'] > 0 ? 'Perlu dikumpulkan' : 'Semua selesai'],
    ['Rata-rata Hadir', is_null($stats['attendance']) ? '—' : $stats['attendance'].'%', 'ti-qrcode', 'green', null, 'Target minimal 75%'],
    ['Notif Baru', $stats['unread'], 'ti-bell', 'azure', route('notifications.index'), 'Belum dibaca'],
])
<div class="row g-2 g-md-3 mb-3">
    @foreach ($studentStats as [$label, $value, $icon, $color, $url, $sub])
        <div class="col-6 col-lg-3">@include('dashboard._stat-card')</div>
    @endforeach
</div>

@php($v3Colors = ['var(--v3-blue)', 'var(--v3-teal)', 'var(--v3-green)', 'var(--v3-coral)', 'var(--v3-amber)'])

<div class="row g-3 align-items-start">
    {{-- Kolom Kiri: Kelas Saya + Ringkasan Kehadiran --}}
    <div class="col-12 col-lg-6 d-flex flex-column gap-3">
        <div class="card">
            <div class="card-header d-flex align-items-center">
                <h3 class="card-title mb-0">Kelas Saya</h3>
                <a href="{{ route('courses.index') }}" class="btn btn-sm ms-auto">Lihat semua</a>
            </div>
            @if ($courses->isEmpty())
                <div class="card-body">
                    <x-empty-state icon="ti-books" title="Belum ada mata kuliah" description="Gabung menggunakan kode kelas dari dosen.">
                        <a href="{{ route('enrollments.join.show') }}" class="btn btn-primary"><i class="ti ti-key me-1"></i>Gabung Kelas</a>
                    </x-empty-state>
                </div>
            @else
                <div class="list-group list-group-flush">
                    @foreach ($courses as $idx => $course)
                        <a href="{{ route('courses.show', $course) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3">
                            <span class="v3-ico-circle text-white" style="background:{{ $v3Colors[$idx % count($v3Colors)] }};"><i class="ti ti-book-2"></i></span>
                            <div class="min-w-0 flex-fill">
                                <div class="fw-semibold line-clamp-2">{{ $course->name }}</div>
                                <div class="text-secondary small line-clamp-1">{{ $course->lecturer->name }}</div>
                            </div>
                            <i class="ti ti-chevron-right text-secondary flex-shrink-0"></i>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>

        @if (! is_null($stats['attendance']))
            @php($attDeg = (int) round(min(100, $stats['attendance']) * 3.6))
            <div class="card">
                <div class="card-header"><h3 class="card-title mb-0">Ringkasan Belajar</h3></div>
                <div class="card-body">
                    <div class="row text-center g-3">
                        <div class="col-6">
                            <div class="v3-ring" style="background:conic-gradient({{ $stats['attendance'] < 75 ? 'var(--v3-coral)' : 'var(--v3-teal)' }} 0 {{ $attDeg }}deg, var(--v3-track) {{ $attDeg }}deg 360deg);">
                                <div class="v3-ring__inner">{{ $stats['attendance'] }}%</div>
                            </div>
                            <div class="small fw-semibold mt-2">Kehadiran</div>
                            <div class="text-secondary" style="font-size:.72rem;">{{ $stats['attendance'] < 75 ? 'Di bawah 75%' : 'Aman (≥ 75%)' }}</div>
                        </div>
                        <div class="col-6">
                            <div class="v3-ring" style="background:conic-gradient({{ $stats['pending'] > 0 ? 'var(--v3-amber)' : 'var(--v3-green)' }} 0 360deg);">
                                <div class="v3-ring__inner">{{ $stats['pending'] }}</div>
                            </div>
                            <div class="small fw-semibold mt-2">Tugas Pending</div>
                            <div class="text-secondary" style="font-size:.72rem;">{{ $stats['pending'] > 0 ? 'Belum selesai' : 'Semua tuntas' }}</div>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>

    {{-- Kolom Kanan: Prioritas + Tugas Mendatang + Pertemuan --}}
    <div class="col-12 col-lg-6 d-flex flex-column gap-3">
        @if ($activity['total'] > 0)
            @php($next = $activity['actions']->first() ?? $activity['updates']->first())
            <div class="card" id="pengingat" style="scroll-margin-top:5rem">
                <div class="card-header d-flex align-items-center">
                    <h3 class="card-title mb-0">Perlu Perhatian <i class="ti ti-alert-triangle ms-1" style="color:var(--v3-amber);"></i></h3>
                    <a href="{{ route('activities.index') }}" class="btn btn-sm ms-auto">{{ $activity['total'] }} aktivitas</a>
                </div>
                <div class="card-body">
                    <div class="d-flex align-items-start gap-3">
                        <span class="v3-ico-sq text-white" style="background:var(--v3-amber);"><i class="ti ti-bolt"></i></span>
                        <div class="min-w-0 flex-fill">
                            <div class="fw-bold responsive-item-title">{{ $next['title'] }}</div>
                            <div class="text-secondary small responsive-item-title">{{ $next['subtitle'] }}</div>
                            <div class="small mt-1 fw-semibold" style="color:var(--v3-coral);">{{ $next['meta'] }}</div>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        <div class="card" id="tugas" style="scroll-margin-top:5rem">
            <div class="card-header d-flex align-items-center">
                <h3 class="card-title mb-0">Tugas Mendatang</h3>
                @if ($pending->isNotEmpty())<span class="badge bg-orange-lt rounded-pill ms-auto">{{ $pending->count() }}</span>@endif
            </div>
            @if ($pending->isEmpty())
                <div class="card-body"><x-empty-state icon="ti-circle-check" title="Tidak ada tugas pending" description="Semua tugas sudah dikumpulkan." /></div>
            @else
                <div class="list-group list-group-flush">
                    @foreach ($pending->groupBy('course_id') as $courseAssignments)
                        @php($pendingCourse = $courseAssignments->first()->course)
                        <a href="{{ route('assignments.index', $pendingCourse) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3">
                            <span class="v3-ico-sq text-white" style="background:var(--v3-blue);"><i class="ti ti-clipboard-list"></i></span>
                            <div class="min-w-0 flex-fill">
                                <div class="fw-semibold line-clamp-1">{{ $pendingCourse->name }}</div>
                                <div class="text-secondary small">{{ $courseAssignments->count() }} tugas/kuis belum selesai</div>
                            </div>
                            <i class="ti ti-chevron-right text-secondary flex-shrink-0"></i>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="card">
            <div class="card-header d-flex align-items-center">
                <h3 class="card-title mb-0">Pertemuan Berikutnya</h3>
                <a href="{{ route('calendar') }}" class="btn btn-sm ms-auto">Kalender</a>
            </div>
            @if ($upcomingMeetings->isEmpty())
                <div class="card-body"><x-empty-state icon="ti-calendar-off" title="Tidak ada jadwal mendatang" /></div>
            @else
                <div class="list-group list-group-flush">
                    @foreach ($upcomingMeetings as $m)
                        <a href="{{ route('courses.show', $m->course) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3">
                            <time datetime="{{ $m->date->format('Y-m-d') }}" class="text-center flex-shrink-0 rounded-3 py-1 px-2" style="min-width:2.9rem;background:var(--v3-blue-soft);color:var(--v3-blue);">
                                <span class="d-block fw-bold fs-4 lh-1 num">{{ $m->date->format('d') }}</span>
                                <span class="d-block text-uppercase fw-semibold" style="font-size:.62rem">{{ $m->date->translatedFormat('M') }}</span>
                            </time>
                            <div class="min-w-0 flex-fill">
                                <div class="fw-semibold line-clamp-2">{{ $m->topic }}</div>
                                <div class="small text-secondary line-clamp-1">{{ $m->course->name }} · P{{ $m->number }}</div>
                            </div>
                            <i class="ti ti-chevron-right text-secondary flex-shrink-0"></i>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>.page-pretitle { text-transform: none; }</style>
@endpush
