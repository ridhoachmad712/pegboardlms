@extends('layouts.app')

@section('title', 'Kelas Saya')
@section('page-pretitle', 'Perkuliahan')
@section('page-title', 'Kelas Saya')

@section('page-actions')
    @if ($courses->isNotEmpty())
        <a href="{{ route('enrollments.join.show') }}" class="btn btn-primary">
            <i class="ti ti-key me-1"></i>Gabung Kelas
        </a>
    @endif
@endsection

@section('content')
@php($v3Colors = ['var(--v3-blue)', 'var(--v3-teal)', 'var(--v3-green)', 'var(--v3-coral)', 'var(--v3-amber)'])
@php($v3Tones = ['blue', 'teal', 'green', 'coral', 'amber'])
@if ($courses->isEmpty())
    <div class="card">
        <div class="card-body">
            <x-empty-state icon="ti-books" title="Belum ada mata kuliah"
                description="Punya kode dari dosen? Klik Gabung Kelas. Atau tunggu dosen menambahkan Anda.">
                <a href="{{ route('enrollments.join.show') }}" class="btn btn-primary"><i class="ti ti-key me-1"></i>Gabung Kelas</a>
            </x-empty-state>
        </div>
    </div>
@else
    <div class="row g-3">
        @foreach ($courses as $idx => $course)
            @php($tileColor = $v3Colors[$idx % count($v3Colors)])
            @php($tileTone = $v3Tones[$idx % count($v3Tones)])
            @php($pct = min(100, (int) round($course->meetings_count / 16 * 100)))
            <div class="col-12 col-md-6 col-xl-4">
                <a href="{{ route('courses.show', $course) }}" class="card card-lift h-100 d-flex flex-column text-reset text-decoration-none">
                    <div class="card-body flex-fill d-flex flex-column gap-3">
                        <div class="d-flex align-items-start gap-3">
                            <span class="v3-ico-sq v3-ico-tone-{{ $tileTone }}" style="width:2.35rem;height:2.35rem;border-radius:10px;font-size:1.15rem;"><i class="ti ti-book-2"></i></span>
                            <div class="min-w-0 flex-fill">
                                <div class="fw-bold line-clamp-2" style="font-size:1rem;">{{ $course->name }}</div>
                                <div class="text-secondary small text-truncate mt-1">{{ $course->lecturer->name }}</div>
                            </div>
                        </div>
                        <div class="d-flex justify-content-between small text-secondary num">
                            <span>{{ $course->code }}</span>
                            <span>{{ $course->meetings_count }} pertemuan</span>
                        </div>
                        <div class="v3-mini-bar w-100"><span style="width:{{ $pct }}%;background:{{ $tileColor }};"></span></div>
                    </div>
                    <div class="card-footer d-flex align-items-center justify-content-between">
                        <span class="small text-secondary">{{ $course->semester }} {{ $course->year }}</span>
                        <span class="small fw-semibold text-primary">Buka kelas →</span>
                    </div>
                </a>
            </div>
        @endforeach
    </div>
@endif
@endsection
