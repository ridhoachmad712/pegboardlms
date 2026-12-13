@extends('layouts.app')

@section('title', 'Tugas & Kuis')

@section('hero-actions')
    @if (auth()->user()->isDosen() && ! $course->isCompleted())
        <a href="{{ route('assignments.create', [$course, 'type' => 'tugas']) }}" class="btn btn-primary"><i class="ti ti-plus me-1"></i>Tugas</a>
        <a href="{{ route('assignments.create', [$course, 'type' => 'kuis']) }}" class="btn btn-outline-primary"><i class="ti ti-plus me-1"></i>Kuis</a>
    @endif
@endsection

@section('content')
@include('courses._hero')

@if ($assignments->isEmpty())
    <div class="card"><div class="card-body">
        <x-empty-state icon="ti-checklist" title="Belum ada tugas atau kuis"
            :description="auth()->user()->isDosen() ? 'Buat tugas atau kuis pertama untuk kelas ini.' : 'Belum ada yang diberikan dosen.'">
            @if (auth()->user()->isDosen() && ! $course->isCompleted())
                <div class="btn-list">
                    <a href="{{ route('assignments.create', [$course, 'type' => 'tugas']) }}" class="btn btn-primary"><i class="ti ti-plus me-1"></i>Buat Tugas</a>
                    <a href="{{ route('assignments.create', [$course, 'type' => 'kuis']) }}" class="btn btn-outline-primary"><i class="ti ti-plus me-1"></i>Buat Kuis</a>
                </div>
            @endif
        </x-empty-state>
    </div></div>
@else
    @if (auth()->user()->isMahasiswa())
        @php($todoAssignments = $assignments->filter(fn($a) => !($mySubs[$a->id] ?? null)?->submitted_at)->sortBy(fn($a) => ($a->isPastDeadline() ? '0-' : '1-').str_pad((string) ($a->deadline?->timestamp ?? 9999999999), 10, '0', STR_PAD_LEFT)))
        @php($submittedAssignments = $assignments->filter(fn($a) => ($mySubs[$a->id] ?? null)?->submitted_at && !($mySubs[$a->id] ?? null)?->isGraded())->sortByDesc(fn($a) => ($mySubs[$a->id] ?? null)?->submitted_at))
        @php($gradedAssignments = $assignments->filter(fn($a) => ($mySubs[$a->id] ?? null)?->isGraded())->sortByDesc(fn($a) => ($mySubs[$a->id] ?? null)?->updated_at))
        @php($defaultAssignmentTab = $todoAssignments->isNotEmpty() ? 'todo' : ($submittedAssignments->isNotEmpty() ? 'submitted' : 'graded'))
        @php($assignmentTabs = [['todo', 'Perlu dikerjakan', $todoAssignments, 'orange', 'ti-clock'], ['submitted', 'Menunggu nilai', $submittedAssignments, 'azure', 'ti-hourglass'], ['graded', 'Selesai', $gradedAssignments, 'green', 'ti-circle-check']])
        <div class="assignment-sections" x-data="{ tab: '{{ $defaultAssignmentTab }}' }">
            <div class="assignment-tabs mb-3" role="tablist" aria-label="Status tugas">
                @foreach ($assignmentTabs as [$tabKey, $tabLabel, $items, $tabColor, $tabIcon])
                    @if ($items->isNotEmpty())
                        <button type="button" class="assignment-tab" :class="tab === '{{ $tabKey }}' ? 'active' : ''" @click="tab = '{{ $tabKey }}'" role="tab" :aria-selected="tab === '{{ $tabKey }}'">
                            <x-icon :name="$tabIcon" /><span>{{ $tabLabel }}</span><span class="badge bg-{{ $tabColor }}-lt">{{ $items->count() }}</span>
                        </button>
                    @endif
                @endforeach
            </div>

            @foreach ($assignmentTabs as [$tabKey, $tabLabel, $items, $tabColor, $tabIcon])
                @if ($items->isNotEmpty())
                    <section x-show="tab === '{{ $tabKey }}'" x-cloak role="tabpanel">
                        <div class="card overflow-hidden">
                            <div class="list-group list-group-flush">
                                @foreach ($items as $a)
                                    @php($sub = $mySubs[$a->id] ?? null)
                                    @php($learningStatus = $sub?->isGraded() ? 'graded' : ($sub?->submitted_at ? ($sub->isLate() ? 'late' : 'submitted') : ($a->isPastDeadline() ? 'overdue' : 'not_started')))
                                    <a href="{{ route('assignments.show', $a) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3">
                                        <span class="avatar bg-{{ $a->isQuiz() ? 'purple' : 'blue' }}-lt flex-shrink-0"><x-icon :name="$a->isQuiz() ? 'ti-help-circle' : 'ti-file-text'" /></span>
                                        <div class="min-w-0 flex-fill">
                                            <div class="d-flex align-items-start gap-1"><span class="fw-bold line-clamp-2">{{ $a->title }}</span>@if($a->isGroup())<i class="ti ti-users text-secondary flex-shrink-0 mt-1" title="Tugas kelompok" aria-label="Tugas kelompok"></i>@endif</div>
                                            <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
                                                <span class="badge bg-{{ $a->isQuiz() ? 'purple' : 'blue' }}-lt">{{ $a->isExternalQuiz() ? 'Kuis eksternal' : ($a->isQuiz() ? 'Kuis' : 'Tugas') }}</span>
                                                <x-learning-status :status="$learningStatus" :score="$sub?->score" :max-score="$a->max_score" />
                                            </div>
                                            <div class="text-secondary small mt-1">
                                                @if ($a->deadline)
                                                    <i class="ti ti-calendar-event me-1"></i>{{ $a->deadline->translatedFormat('d M Y, H:i') }}
                                                @else
                                                    <i class="ti ti-calendar-off me-1"></i>Tanpa deadline
                                                @endif
                                            </div>
                                        </div>
                                        <i class="ti ti-chevron-right text-secondary flex-shrink-0"></i>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    </section>
                @endif
            @endforeach
        </div>
    @else
    @php($totalUngradedAssignments = $assignments->where('ungraded_count', '>', 0)->count())
    <div x-data="{ filter: 'all', q: '' }">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
            <ul class="nav nav-pills gap-1 mobile-segmented">
                <li class="nav-item"><button type="button" class="nav-link" :class="{ 'active': filter === 'all' }" @click="filter = 'all'">Semua</button></li>
                <li class="nav-item">
                    <button type="button" class="nav-link" :class="{ 'active': filter === 'ungraded' }" @click="filter = 'ungraded'">
                        Perlu dinilai
                        @if ($totalUngradedAssignments > 0)<span class="badge bg-orange-lt rounded-pill ms-1">{{ $totalUngradedAssignments }}</span>@endif
                    </button>
                </li>
                <li class="nav-item"><button type="button" class="nav-link" :class="{ 'active': filter === 'tugas' }" @click="filter = 'tugas'">Tugas</button></li>
                <li class="nav-item"><button type="button" class="nav-link" :class="{ 'active': filter === 'kuis' }" @click="filter = 'kuis'">Kuis</button></li>
            </ul>
            <input type="search" class="form-control form-control-sm ms-md-auto" style="max-width:220px" placeholder="Cari tugas atau kuis…" x-model="q" aria-label="Cari tugas atau kuis">
        </div>

        <div class="row g-3">
            @foreach ($assignments as $a)
                @php($sub = $mySubs[$a->id] ?? null)
                @php($ungradedCount = (int) ($a->ungraded_count ?? 0))
                <div class="col-12 col-md-6"
                     x-show="(filter === 'all' || (filter === 'ungraded' && {{ $ungradedCount }} > 0) || (filter === '{{ $a->type }}')) && (q.trim() === '' || {{ \Illuminate\Support\Js::from(\Illuminate\Support\Str::lower($a->title)) }}.includes(q.trim().toLowerCase()))">
                    <div class="card card-lift h-100 d-flex flex-column">
                        <div class="card-body flex-fill">
                            <div class="d-flex align-items-start gap-3">
                                <span class="avatar bg-{{ $a->isQuiz() ? 'purple' : 'blue' }}-lt flex-shrink-0"><x-icon :name="$a->isQuiz() ? 'ti-help-circle' : 'ti-file-text'" :size="22" /></span>
                                <div class="min-w-0 flex-fill">
                                    <div class="d-flex align-items-start gap-2">
                                        <a href="{{ route('assignments.show', $a) }}" class="fw-bold text-reset text-decoration-none line-clamp-2 flex-fill">{{ $a->title }}</a>
                                        <span class="badge bg-{{ $a->isQuiz() ? 'purple' : 'blue' }}-lt rounded-pill flex-shrink-0">{{ $a->isExternalQuiz() ? 'Kuis eksternal' : ucfirst($a->type) }}</span>
                                    </div>
                                    <div class="mt-2 d-flex flex-wrap align-items-center gap-2">
                                        @unless ($a->published)
                                            <span class="badge bg-secondary-lt rounded-pill"><i class="ti ti-eye-off me-1"></i>Draft</span>
                                        @endunless
                                        @if ($a->isGroup())
                                            <span class="badge bg-teal-lt rounded-pill"><i class="ti ti-users me-1"></i>Kelompok</span>
                                        @endif
                                        <x-due :date="$a->deadline" />
                                        @if ($a->deadline)<span class="text-secondary small">{{ $a->deadline->translatedFormat('d M Y, H:i') }}</span>@endif
                                    </div>
                                    <div class="mt-2 d-flex flex-wrap align-items-center gap-2">
                                        @if (auth()->user()->isDosen() && ! $course->isCompleted())
                                            <span class="text-secondary small"><i class="ti ti-users me-1"></i>{{ $a->submissions_count }} {{ $a->isExternalQuiz() ? 'nilai diinput' : 'pengumpulan' }}</span>
                                            @if ($ungradedCount > 0)
                                                <span class="badge bg-orange-lt rounded-pill">{{ $ungradedCount }} perlu dinilai</span>
                                            @endif
                                        @else
                                            @php($learningStatus = $sub?->isGraded() ? 'graded' : ($sub?->submitted_at ? ($sub->isLate() ? 'late' : 'submitted') : ($a->isPastDeadline() ? 'overdue' : 'not_started')))
                                            <x-learning-status :status="$learningStatus" :score="$sub?->score" :max-score="$a->max_score" />
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="card-footer d-flex justify-content-end gap-2">
                            @if ($ungradedCount > 0 && ! $a->isQuiz() && auth()->user()->isDosen() && ! $course->isCompleted())
                                <a href="{{ route('grading.show', $a) }}" class="btn btn-sm btn-primary"><i class="ti ti-checkup-list me-1"></i>Mulai menilai</a>
                                <a href="{{ route('assignments.show', $a) }}" class="btn btn-sm">Detail</a>
                            @else
                                <a href="{{ route('assignments.show', $a) }}" class="btn btn-sm w-100 w-sm-auto"><i class="ti ti-folder-open me-1"></i>Buka</a>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @endif
@endif
@endsection

@push('styles')
<style>
.assignment-tabs{display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:1rem;}
.assignment-tab{display:inline-flex;align-items:center;gap:.4rem;min-height:2.6rem;padding:.45rem .85rem;border:1px solid var(--tblr-border-color);border-radius:.75rem;background:var(--tblr-bg-surface);color:var(--tblr-secondary-color);font-size:.8rem;font-weight:600;transition:color .15s ease,background-color .15s ease,border-color .15s ease;}
.assignment-tab:hover,.assignment-tab:focus{color:var(--tblr-primary);border-color:rgba(var(--tblr-primary-rgb),.35);background:rgba(var(--tblr-primary-rgb),.06);}
.assignment-tab.active{color:var(--tblr-primary);border-color:rgba(var(--tblr-primary-rgb),.45);background:rgba(var(--tblr-primary-rgb),.1);}
@media (max-width:575.98px){
    .assignment-tabs{flex-wrap:nowrap;overflow-x:auto;padding-bottom:.2rem;scrollbar-width:none;}
    .assignment-tabs::-webkit-scrollbar{display:none;}
    .assignment-tab{flex:0 0 auto;min-height:2.75rem;font-size:.75rem;}
}
</style>
@endpush
