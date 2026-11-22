@php
    $heroStudents = $course->students_count ?? ($course->relationLoaded('students') ? $course->students->count() : $course->students()->count());
    $heroMeetings = $course->meetings_count ?? ($course->relationLoaded('meetings') ? $course->meetings->count() : $course->meetings()->count());
@endphp
<div @class(['card mb-3 course-hero', 'd-none d-md-block' => auth()->user()->isMahasiswa() && ! request()->routeIs('courses.show')])>
    <div class="card-body d-flex flex-wrap align-items-center gap-3">
        <span class="v3-ico-sq text-white flex-shrink-0" style="width:2.75rem;height:2.75rem;border-radius:12px;font-size:1.35rem;background:var(--tblr-primary);"><i class="ti ti-book"></i></span>
        <div class="me-auto" style="min-width:0">
            <div class="course-hero-title mb-0">{{ $course->name }}</div>
            @unless (auth()->user()->isDosen())
                <div class="text-secondary small mt-1 course-hero-lecturer"><i class="ti ti-user me-1"></i>{{ $course->lecturer->name }}</div>
            @endunless
            <div @class(['text-secondary small mt-1 course-hero-meta', 'd-none' => auth()->user()->isMahasiswa()])>
                {{ $course->code }}@if ($course->class_name) · {{ $course->class_name }}@endif · {{ $course->semester }} {{ $course->year }}
                @unless (auth()->user()->isDosen()) · {{ $course->lecturer->name }} @endunless
                @if ($course->isCompleted()) · <span class="badge bg-green-lt rounded-pill">Selesai</span> @endif
            </div>
        </div>
        <div @class(['d-flex gap-2 text-center course-hero-stats', 'd-none' => auth()->user()->isMahasiswa()])>
            <div class="px-3 py-2 rounded-3 course-hero-students" style="background:var(--lms-surface-subtle);border:1px solid var(--lms-border);">
                <div class="h3 mb-0 lh-1 num">{{ $heroStudents }}</div>
                <div class="text-secondary" style="font-size:.7rem;">Mahasiswa</div>
            </div>
            <div class="px-3 py-2 rounded-3" style="background:var(--lms-surface-subtle);border:1px solid var(--lms-border);">
                <div class="h3 mb-0 lh-1 num">{{ $heroMeetings }}</div>
                <div class="text-secondary" style="font-size:.7rem;">Pertemuan</div>
            </div>
        </div>
        @hasSection('hero-actions')
            <div class="btn-list">@yield('hero-actions')</div>
        @endif
    </div>
</div>

@include('courses._subnav')

@push('styles')
<style>
    @media (max-width:575.98px) {
        body.student-mobile-ui .course-hero .course-hero-students { display:none; }
        body.student-mobile-ui .course-hero .course-hero-meta,
        body.student-mobile-ui .course-hero .course-hero-stats { display:none !important; }
        body.student-mobile-ui .course-hero .card-body { padding:0.95rem; }
    }
</style>
@endpush
