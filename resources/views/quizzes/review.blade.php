@extends('layouts.app')

@section('title', 'Review: ' . $assignment->title)
@section('page-pretitle', $assignment->course->name . ' · Kuis')
@section('page-title', 'Review — ' . $assignment->title)

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('courses.index') }}">Kelas Saya</a></li>
    <li class="breadcrumb-item"><a href="{{ route('courses.show', $assignment->course) }}">{{ $assignment->course->name }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('assignments.show', $assignment) }}">{{ \Illuminate\Support\Str::limit($assignment->title, 24) }}</a></li>
    <li class="breadcrumb-item active" aria-current="page">Review</li>
@endsection

@section('page-actions')
    <a href="{{ route('assignments.show', $assignment) }}" class="btn"><i class="ti ti-arrow-left me-1"></i>Kembali ke kuis</a>
@endsection

@section('content')
@php($hasEssay = $assignment->questions->contains(fn ($q) => ! $q->isPg()))
@php($canGradeEssay = $isDosen && ! $assignment->course->isCompleted() && ! \App\Support\Monitoring::active())

<div class="row justify-content-center">
    <div class="col-lg-9">
        <div class="card mb-3">
            <div class="card-body d-flex align-items-center flex-wrap gap-2">
                <div class="responsive-item-main">
                    <div class="text-secondary">{{ $isDosen ? 'Peserta: '.$submission->student->name : 'Hasil Anda' }}</div>
                    <div class="h1 mb-0 num {{ is_null($submission->score) ? '' : 'score-text-'.\App\Support\Grades::scoreColor($submission->score, (float) $assignment->max_score) }}">
                        {{ is_null($submission->score) ? '—' : \App\Support\Grades::num($submission->score) }}
                        <small class="text-secondary fs-4">/ {{ $assignment->max_score }}</small>
                    </div>
                </div>
                @if (is_null($submission->score))
                    <span class="badge bg-yellow-lt ms-auto">Menunggu penilaian esai</span>
                @endif
                @if ($isDosen && $hasEssay && ! $assignment->course->isCompleted() && ! \App\Support\Monitoring::active())
                    <button type="button" id="btn-ai-essays" class="btn btn-sm {{ is_null($submission->score) ? '' : 'ms-auto' }}"
                            data-url="{{ route('ai.quiz.gradeEssays', $submission) }}"
                            @disabled(! ($aiEnabled ?? false))
                            @if (! ($aiEnabled ?? false)) title="Aktifkan provider & API key di Pengaturan → Integrasi AI" @endif>
                        <i class="ti ti-sparkles me-1 text-primary"></i>Bantu Nilai Esai (AI)
                    </button>
                @endif
            </div>
            <div id="ai-essay-notice" class="alert d-none mx-3 mb-3 py-2 px-3 small" role="status"></div>
        </div>

        <form method="POST" action="{{ route('quizzes.gradeEssays', $submission) }}">
            @csrf
            @foreach ($assignment->questions as $i => $q)
                @php($ans = $answers[$q->id] ?? null)
                <div class="card mb-3">
                    <div class="card-body">
                        <div class="d-flex mb-2">
                            <span class="badge bg-{{ $q->isPg() ? 'blue' : 'purple' }}-lt me-2">Soal {{ $i + 1 }} · {{ $q->isPg() ? 'PG' : 'Esai' }}</span>
                            <span class="text-secondary small ms-auto">{{ $q->points }} poin</span>
                        </div>
                        <div class="mb-3 content-prose" style="white-space:pre-line">{{ $q->question }}</div>

                        @if ($q->isPg())
                            @foreach ($q->options as $key => $opt)
                                @php($isChosen = $ans && $ans->answer === $key)
                                @php($isCorrect = $key === $q->correct_answer)
                                <div class="p-2 rounded mb-1 content-prose {{ $isCorrect ? 'bg-green-lt' : ($isChosen ? 'bg-red-lt' : '') }}">
                                    <strong>{{ $key }}.</strong> {{ $opt }}
                                    @if ($isCorrect)<i class="ti ti-check text-green ms-1"></i>@endif
                                    @if ($isChosen)<span class="badge bg-dark-lt ms-1">Jawaban {{ $isDosen ? 'mahasiswa' : 'Anda' }}</span>@endif
                                </div>
                            @endforeach
                            <div class="text-secondary small mt-1">Skor: {{ $ans ? \App\Support\Grades::num($ans->score) : 0 }} / {{ $q->points }}</div>
                        @else
                            <div class="mb-2">
                                <div class="text-secondary small">Jawaban {{ $isDosen ? 'mahasiswa' : 'Anda' }}:</div>
                                <div class="border rounded p-2 content-prose" style="white-space:pre-line">{{ $ans?->answer ?: '(kosong)' }}</div>
                            </div>
                            @if ($canGradeEssay)
                                <div class="row align-items-end g-2">
                                    <div class="col-auto">
                                        <label class="form-label">Skor (0–{{ $q->points }})</label>
                                        <input type="number" step="0.01" min="0" max="{{ $q->points }}" name="scores[{{ $ans?->id }}]"
                                               id="essay-score-{{ $ans?->id }}"
                                               class="form-control" style="width:120px" value="{{ $ans?->score }}" @disabled(! $ans)>
                                    </div>
                                    @if ($ans)
                                        <div class="col"><div id="essay-comment-{{ $ans->id }}" class="small text-secondary d-none"></div></div>
                                    @endif
                                </div>
                            @else
                                <div class="text-secondary small">Skor: {{ is_null($ans?->score) ? 'belum dinilai' : \App\Support\Grades::num($ans->score).' / '.$q->points }}</div>
                            @endif
                        @endif
                    </div>
                </div>
            @endforeach

            @if ($canGradeEssay && $hasEssay)
                <div class="card"><div class="card-body text-end">
                    <button class="btn btn-primary"><i class="ti ti-check me-1"></i>Simpan Nilai Esai</button>
                </div></div>
            @endif
        </form>
    </div>
</div>
@endsection

@if ($isDosen && $hasEssay && ($aiEnabled ?? false))
@push('scripts')
<script>
(function () {
    var btn = document.getElementById('btn-ai-essays');
    var notice = document.getElementById('ai-essay-notice');
    if (!btn) return;
    btn.addEventListener('click', function () {
        var orig = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status"></span>Menilai esai…';
        if (notice) { notice.className = 'alert d-none mx-3 mb-3 py-2 px-3 small'; notice.textContent = ''; }

        fetch(btn.dataset.url, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
            },
        })
        .then(function (r) {
            return r.text().then(function (txt) {
                var body = null;
                try { body = txt ? JSON.parse(txt) : null; } catch (e) {}
                if (!body) {
                    if (r.status === 404) throw new Error('Rute penilaian AI belum ditemukan (404). Pastikan git pull & php artisan optimize:clear sudah dijalankan di server.');
                    if (r.status === 419) throw new Error('Sesi halaman kedaluwarsa (419). Silakan muat ulang halaman ini.');
                    if (r.status === 429) throw new Error('Batas permintaan AI per menit tercapai (429). Tunggu sebentar lalu coba lagi.');
                    throw new Error('Server mengembalikan respons tidak terduga (HTTP ' + r.status + ').');
                }
                return { status: r.status, body: body };
            });
        })
        .then(function (res) {
            var d = res.body || {};
            if (!d.ok) throw new Error(d.message || 'Gagal meminta penilaian esai AI.');
            Object.keys(d.scores || {}).forEach(function (aid) {
                var inp = document.getElementById('essay-score-' + aid);
                if (inp) inp.value = d.scores[aid];
            });
            Object.keys(d.comments || {}).forEach(function (aid) {
                var c = document.getElementById('essay-comment-' + aid);
                if (c && d.comments[aid]) {
                    c.textContent = 'Saran AI: ' + d.comments[aid];
                    c.classList.remove('d-none');
                }
            });
            if (notice) {
                notice.className = 'alert alert-info mx-3 mb-3 py-2 px-3 small';
                notice.textContent = 'Draf skor esai dari AI sudah terisi — silakan periksa lalu klik Simpan Nilai Esai.';
            }
        })
        .catch(function (err) {
            if (notice) {
                notice.className = 'alert alert-danger mx-3 mb-3 py-2 px-3 small';
                notice.textContent = err.message || 'Terjadi kesalahan saat menghubungi AI.';
            }
        })
        .finally(function () {
            btn.disabled = false;
            btn.innerHTML = orig;
        });
    });
})();
</script>
@endpush
@endif
