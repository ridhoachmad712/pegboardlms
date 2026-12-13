@extends('layouts.app')

@section('title', $assignment->title)
@section('page-pretitle', $assignment->course->name . ' · Kuis')
@section('page-title', $assignment->title)

@section('page-actions')
    <?php $pendingEssayCount = ($hasEssay ?? false) ? $submissions->filter(fn ($s) => $s->submitted_at && is_null($s->score))->count() : 0; ?>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <a href="{{ route('quizzes.questions', $assignment) }}" class="btn btn-primary"><i class="ti ti-list-check me-1"></i>Kelola Soal</a>
        @if (! $assignment->course->isCompleted() && $pendingEssayCount > 0 && ($aiEnabled ?? false))
            <button type="button" class="btn"
                    data-ai-bulk-url="{{ route('ai.quiz.gradeEssaysBulk', $assignment) }}"
                    data-ai-bulk-total="{{ $pendingEssayCount }}"
                    data-ai-bulk-confirm="Nilai otomatis jawaban esai untuk {{ $pendingEssayCount }} peserta secara bertahap menggunakan AI?">
                <i class="ti ti-sparkles me-1 text-primary"></i>Nilai Esai AI ({{ $pendingEssayCount }})
            </button>
        @endif
        <div class="dropdown">
            <button class="btn btn-icon" type="button" data-bs-toggle="dropdown" aria-label="Opsi kuis lainnya">
                <i class="ti ti-dots"></i>
            </button>
            <div class="dropdown-menu dropdown-menu-end">
                <a href="{{ route('assignments.edit', $assignment) }}" class="dropdown-item"><i class="ti ti-edit me-2"></i>Edit Kuis</a>
                @if (! $assignment->course->isCompleted() && ($duplicateTargetCourses ?? collect())->isNotEmpty())
                    <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#modal-duplicate-assignment">
                        <i class="ti ti-copy me-2"></i>Salin ke kelas lain
                    </button>
                @endif
                <div class="dropdown-divider"></div>
                <form method="POST" action="{{ route('assignments.destroy', $assignment) }}" data-confirm="Hapus kuis ini?">
                    @csrf @method('DELETE')
                    <button class="dropdown-item text-danger"><i class="ti ti-trash me-2"></i>Hapus Kuis</button>
                </form>
            </div>
        </div>
    </div>
@endsection

@section('content')
@include('courses._subnav', ['course' => $assignment->course])

<div id="ai-bulk-panel" class="card mb-3 d-none" aria-live="polite">
    <div class="card-body">
        <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
            <span id="ai-bulk-spinner" class="spinner-border spinner-border-sm text-primary" role="status"></span>
            <strong id="ai-bulk-title">Menilai esai kuis dengan AI…</strong>
            <span id="ai-bulk-counter" class="badge bg-blue-lt num ms-auto">0 / 0</span>
            <button type="button" id="ai-bulk-stop" class="btn btn-sm">Hentikan</button>
        </div>
        <div class="progress mb-2" style="height:6px"><div id="ai-bulk-bar" class="progress-bar bg-primary" style="width:0%"></div></div>
        <div id="ai-bulk-detail" class="small text-secondary">Mempersiapkan antrean penilaian…</div>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-4">
        <div class="card"><div class="card-body">
            <div class="row text-center">
                <div class="col"><div class="h2 mb-0 num">{{ $assignment->questions_count }}</div><div class="text-secondary small">Soal</div></div>
                <div class="col"><div class="h2 mb-0 num">{{ $assignment->duration_minutes ?? '∞' }}</div><div class="text-secondary small">Menit</div></div>
                <div class="col"><div class="h2 mb-0 num">{{ $assignment->submissions_count }}</div><div class="text-secondary small">Peserta</div></div>
            </div>
            @if ($assignment->deadline)<div class="border-top mt-3 pt-3 text-secondary small"><i class="ti ti-clock me-1"></i>Deadline {{ $assignment->deadline->translatedFormat('d M Y, H:i') }}</div>@endif
        </div></div>
    </div>
    <div class="col-md-8">
        <div class="card">
            <div class="card-header"><h3 class="card-title mb-0">Hasil Peserta</h3></div>
            @if ($submissions->isEmpty())
                <div class="card-body"><x-empty-state icon="ti-users" title="Belum ada yang mengerjakan" /></div>
            @else
                <div class="table-responsive">
                    <table class="table table-vcenter card-table lms-stack-table">
                        <thead><tr><th>Mahasiswa</th><th>Status</th><th>Nilai</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($submissions as $sub)
                                <tr>
                                    <td data-primary class="fw-semibold">{{ $sub->student->name }}</td>
                                    <td data-label="Status">
                                        @if ($sub->submitted_at)
                                            <span class="badge bg-green-lt">Selesai</span>
                                        @else
                                            <span class="badge bg-yellow-lt">Sedang mengerjakan</span>
                                        @endif
                                    </td>
                                    <td data-label="Nilai">{!! is_null($sub->score) ? '<span class="text-secondary">Menunggu nilai esai</span>' : '<span class="badge bg-'.\App\Support\Grades::scoreColor($sub->score, (float) $assignment->max_score).'-lt num">'.\App\Support\Grades::num($sub->score).'</span>' !!}</td>
                                    <td data-actions class="text-end">
                                        @if ($sub->submitted_at)
                                            <a href="{{ route('quizzes.review', $sub) }}" class="btn btn-sm">Periksa</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
@include('assignments._duplicate-modal')
@endsection
