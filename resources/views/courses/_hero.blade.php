@php
    $heroStudents = $course->students_count ?? ($course->relationLoaded('students') ? $course->students->count() : $course->students()->count());
    $heroMeetings = $course->meetings_count ?? ($course->relationLoaded('meetings') ? $course->meetings->count() : $course->meetings()->count());
@endphp
<div @class(['card mb-3 course-hero', 'd-none d-md-block' => auth()->user()->isMahasiswa() && ! request()->routeIs('courses.show')])>
    <div class="card-body py-3 d-flex flex-wrap align-items-center gap-3">
        <span class="v3-ico-sq v3-ico-tone-blue flex-shrink-0" style="width:2.5rem;height:2.5rem;border-radius:10px;font-size:1.25rem;"><i class="ti ti-book"></i></span>
        <div class="me-auto" style="min-width:0">
            @if (($switcherCourses ?? collect())->count() > 1)
                <div class="dropdown">
                    <button type="button" class="course-hero-title course-hero-switcher mb-0" data-bs-toggle="dropdown" aria-expanded="false" title="Pindah cepat ke kelas lain">
                        <span class="text-truncate">{{ $course->name }}</span>
                        <x-icon name="chevron-down" :size="16" class="text-secondary flex-shrink-0" />
                    </button>
                    <div class="dropdown-menu" style="min-width:17rem;max-height:20rem;overflow:auto;">
                        <div class="dropdown-header small">Pindah ke kelas lain</div>
                        @foreach ($switcherCourses as $sc)
                            <a href="{{ route($switcherRoute, $sc) }}" class="dropdown-item d-flex align-items-center justify-content-between gap-2 {{ $sc->id === $course->id ? 'active' : '' }}">
                                <span class="min-w-0">
                                    <span class="d-block fw-semibold text-truncate">{{ $sc->name }}</span>
                                    <span class="d-block small text-secondary">{{ $sc->code }}@if ($sc->class_name) · {{ $sc->class_name }}@endif</span>
                                </span>
                                @if ($sc->id === $course->id)
                                    <x-icon name="check" :size="15" class="flex-shrink-0" />
                                @endif
                            </a>
                        @endforeach
                    </div>
                </div>
            @else
                <div class="course-hero-title mb-0">{{ $course->name }}</div>
            @endif
            @unless (auth()->user()->isDosen())
                <div class="text-secondary small mt-1 course-hero-lecturer">{{ $course->lecturer->name }}</div>
            @endunless
            <div @class(['text-secondary small mt-1 course-hero-meta', 'd-none' => auth()->user()->isMahasiswa()])>
                {{ $course->code }}@if ($course->class_name) · {{ $course->class_name }}@endif · {{ $course->semester }} {{ $course->year }}
                @unless (auth()->user()->isDosen()) · {{ $course->lecturer->name }} @endunless
                · <span class="num">{{ $heroStudents }} mhs</span> · <span class="num">{{ $heroMeetings }}/{{ $course->targetMeetings() }} pert.</span>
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
