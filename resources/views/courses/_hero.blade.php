@php
    $heroStudents = $course->students_count ?? ($course->relationLoaded('students') ? $course->students->count() : $course->students()->count());
    $heroMeetings = $course->meetings_count ?? ($course->relationLoaded('meetings') ? $course->meetings->count() : $course->meetings()->count());
@endphp
<div @class(['card mb-3 course-hero overflow-hidden', 'd-none d-md-block' => auth()->user()->isMahasiswa() && ! request()->routeIs('courses.show')])>
    <div class="card-body py-3 d-flex flex-wrap align-items-center gap-3">
        <span class="v3-ico-sq text-white flex-shrink-0" style="width:2.5rem;height:2.5rem;border-radius:10px;font-size:1.25rem;background:var(--v3-blue);"><i class="ti ti-book"></i></span>
        <div class="me-auto" style="min-width:0">
            <div class="course-hero-title mb-0">{{ $course->name }}</div>
            @unless (auth()->user()->isDosen())
                <div class="text-secondary small mt-1 course-hero-lecturer">{{ $course->lecturer->name }}</div>
            @endunless
            <div @class(['text-secondary small mt-1 course-hero-meta', 'd-none' => auth()->user()->isMahasiswa()])>
                {{ $course->code }}@if ($course->class_name) · {{ $course->class_name }}@endif · {{ $course->semester }} {{ $course->year }}
                @unless (auth()->user()->isDosen()) · {{ $course->lecturer->name }} @endunless
                · <span class="num">{{ $heroStudents }} mhs</span> · <span class="num">{{ $heroMeetings }}/16 pert.</span>
                @if ($course->isCompleted()) · <span class="badge bg-green-lt rounded-pill">Selesai</span> @endif
            </div>
        </div>
        @hasSection('hero-actions')
            <div class="btn-list">@yield('hero-actions')</div>
        @endif
    </div>
    @include('courses._subnav', ['insideHero' => true])
</div>

@if ($course->isCompleted())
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

@if (auth()->user()->isMahasiswa() && ! request()->routeIs('courses.show'))
    <div class="d-md-none">
        @include('courses._subnav', ['insideHero' => false, 'mobileOnly' => true])
    </div>
@endif

@push('styles')
<style>
    @media (max-width:575.98px) {
        body.student-mobile-ui .course-hero .course-hero-meta { display:none !important; }
        body.student-mobile-ui .course-hero .card-body { padding:0.9rem 0.95rem; }
    }
</style>
@endpush
