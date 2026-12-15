@extends('layouts.app')

@section('title', 'Kerjakan: ' . $assignment->title)
@section('page-pretitle', $assignment->course->name . ' · Kuis')
@section('page-title', $assignment->title)

@php($secondsLeft = $endsAt ? now()->diffInSeconds($endsAt, false) : null)

@section('content')
@php($qCount = $assignment->questions->count())
<form method="POST" action="{{ route('quizzes.submit', $assignment) }}" id="quiz-form" class="quiz-taking"
      data-autosave="quiz-{{ $assignment->id }}"
      data-warn-unsaved
      data-confirm="Kumpulkan jawaban sekarang? Jawaban tidak dapat diubah setelah dikirim."
      x-data="{
          ...quizTimer({{ is_null($secondsLeft) ? 'null' : max(0, (int) $secondsLeft) }}, {{ $endsAt ? (int) $endsAt->timestamp * 1000 : 'null' }}, {{ (int) $assignment->id }}),
          singleMode: false,
          current: 0,
          total: {{ $qCount }},
          flags: {},
          init() {
              this.start();
              try { this.flags = JSON.parse(localStorage.getItem('lms-quiz-flags-{{ $assignment->id }}') || '{}'); } catch (e) {}
              this.$nextTick(() => { if (window.lmsQuizSync) window.lmsQuizSync(this.flags, this.current); });
          },
          toggleFlag(idx) {
              this.flags[idx] = !this.flags[idx];
              try { localStorage.setItem('lms-quiz-flags-{{ $assignment->id }}', JSON.stringify(this.flags)); } catch (e) {}
              if (window.lmsQuizSync) window.lmsQuizSync(this.flags, this.current);
          },
          jump(idx) {
              this.current = idx;
              if (!this.singleMode) {
                  var el = document.getElementById('quiz-q-' + idx);
                  if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
              }
              if (window.lmsQuizSync) window.lmsQuizSync(this.flags, this.current);
          }
      }">
    @csrf

    @if (! is_null($secondsLeft))
        <div class="card mb-3 sticky-top quiz-timer-card">
            <div class="card-body d-flex align-items-center">
                <i class="ti ti-clock fs-2 me-2"></i>
                <div>
                    <div class="text-secondary small">Sisa waktu</div>
                    <div class="h2 mb-0 num" :class="remaining <= 60 ? 'text-red' : ''" x-text="display"></div>
                </div>
                <span class="badge bg-red-lt ms-3" x-show="remaining !== null && remaining <= 60 && remaining > 0" x-cloak><i class="ti ti-alert-triangle me-1"></i>Waktu hampir habis</span>
                <button type="submit" class="btn btn-primary ms-auto" data-loading="Mengirim…"><i class="ti ti-send me-1"></i>Kumpulkan</button>
            </div>
        </div>
    @endif

    <div class="row g-3 align-items-start">
        <div class="col-lg-8 col-xl-9">
            {{-- Progres + pemilih mode tampilan --}}
            <div class="card mb-3">
                <div class="card-body py-2">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <span class="text-secondary small">Progres: <strong id="quiz-progress-count">0/{{ $qCount }}</strong> soal terjawab</span>
                        @if ($qCount > 1)
                            <div class="btn-group btn-group-sm" role="group" aria-label="Mode tampilan soal">
                                <button type="button" class="btn" :class="{ 'btn-primary': !singleMode }" @click="singleMode = false">Semua soal</button>
                                <button type="button" class="btn" :class="{ 'btn-primary': singleMode }" @click="singleMode = true">Satu per satu</button>
                            </div>
                        @endif
                    </div>
                    <div class="progress" style="height:.4rem"><div id="quiz-progress-bar" class="progress-bar" style="width:0" role="progressbar" aria-label="Progres pengerjaan kuis"></div></div>
                </div>
            </div>

            @foreach ($assignment->questions as $i => $q)
                <div class="card mb-3" id="quiz-q-{{ $i }}" style="scroll-margin-top:5.5rem;"
                     :class="{ 'd-none': singleMode && current !== {{ $i }} }">
                    <div class="card-body">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <span class="badge bg-{{ $q->isPg() ? 'blue' : 'purple' }}-lt">Soal {{ $i + 1 }}</span>
                            <span class="text-secondary small">{{ $q->points }} poin</span>
                            <button type="button" class="btn btn-sm ms-auto"
                                    :class="flags[{{ $i }}] ? 'btn-warning' : ''"
                                    @click="toggleFlag({{ $i }})">
                                <i class="ti ti-pin me-1"></i><span x-text="flags[{{ $i }}] ? 'Ragu-ragu' : 'Tandai'"></span>
                            </button>
                        </div>

                        @if ($q->isPg())
                            <fieldset class="border-0 p-0 m-0">
                                <legend class="mb-3 content-prose" style="white-space:pre-line;font-size:1rem;float:none;width:100%;">{{ $q->question }}</legend>
                                @foreach ($q->options as $key => $opt)
                                    <label class="quiz-option d-flex align-items-start gap-2 mb-2">
                                        <input type="radio" name="answers[{{ $q->id }}]" value="{{ $key }}" data-q-idx="{{ $i }}" class="form-check-input mt-1 flex-shrink-0">
                                        <span class="responsive-item-main"><strong>{{ $key }}.</strong> {{ $opt }}</span>
                                    </label>
                                @endforeach
                            </fieldset>
                        @else
                            <div class="mb-3 content-prose" style="white-space:pre-line">{{ $q->question }}</div>
                            <textarea name="answers[{{ $q->id }}]" data-q-idx="{{ $i }}" class="form-control" rows="4" placeholder="Tulis jawaban Anda..." aria-label="Jawaban soal {{ $i + 1 }}"></textarea>
                        @endif
                    </div>
                </div>
            @endforeach

            @if ($qCount > 1)
                <div class="d-flex justify-content-between gap-2 mb-3" x-show="singleMode" x-cloak>
                    <button type="button" class="btn" :disabled="current <= 0" @click="jump(Math.max(0, current - 1))">
                        <i class="ti ti-chevron-left me-1"></i>Sebelumnya
                    </button>
                    <span class="align-self-center small text-secondary num" x-text="'Soal ' + (current + 1) + ' / ' + total"></span>
                    <button type="button" class="btn btn-primary" :disabled="current >= total - 1" @click="jump(Math.min(total - 1, current + 1))">
                        Berikutnya<i class="ti ti-chevron-right ms-1"></i>
                    </button>
                </div>
            @endif

            <div class="card quiz-submit-card">
                <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <span class="small text-secondary" id="quiz-status-summary">Periksa jawaban Anda sebelum mengirim.</span>
                    <button type="submit" class="btn btn-primary btn-lg" data-loading="Mengirim jawaban…"><i class="ti ti-send me-1"></i>Kumpulkan Jawaban</button>
                </div>
            </div>
        </div>

        {{-- Kolom Kanan: Peta Nomor Soal --}}
        <div class="col-lg-4 col-xl-3">
            <div class="card sticky-top quiz-map-card">
                <div class="card-header py-2"><h3 class="card-title mb-0">Peta Nomor Soal</h3></div>
                <div class="card-body">
                    <div class="quiz-map-grid mb-3">
                        @foreach ($assignment->questions as $i => $q)
                            <button type="button" class="quiz-map-btn" data-map-idx="{{ $i }}" @click="jump({{ $i }})">
                                {{ $i + 1 }}
                            </button>
                        @endforeach
                    </div>
                    <div class="d-flex flex-wrap gap-2 small text-secondary">
                        <span><span class="badge bg-green-lt">■</span> Dijawab</span>
                        <span><span class="badge bg-orange-lt">■</span> Ragu-ragu</span>
                        <span><span class="badge bg-secondary-lt">■</span> Kosong</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>
@endsection

@push('styles')
<style>
.quiz-timer-card{z-index:20;top:calc(var(--lms-topbar-h, 4.45rem) + 0.5rem);}
.quiz-map-card{top:calc(var(--lms-topbar-h, 4.45rem) + 5.75rem);}
.quiz-option{min-height:3rem;padding:.75rem;border:1px solid var(--tblr-border-color);border-radius:.65rem;cursor:pointer;overflow-wrap:anywhere;}
.quiz-option:has(input:checked){border-color:var(--tblr-primary);background:rgba(var(--tblr-primary-rgb),.08);}
@media(max-width:575.98px){
    body.student-mobile-ui .page-header{display:none;}
    .quiz-timer-card{top:calc(var(--lms-topbar-h, 3.85rem) + 0.35rem);}
    .quiz-timer-card .card-body{padding:.75rem;}
    .quiz-timer-card .btn{padding-left:.75rem;padding-right:.75rem;}
    .quiz-submit-card{position:sticky;z-index:20;bottom:calc(4.75rem + env(safe-area-inset-bottom));}
    .quiz-submit-card .btn{width:100%;}
}
</style>
@endpush

@push('scripts')
<script>
function quizTimer(seconds, endsAtMs, assignmentId) {
    return {
        remaining: seconds,
        targetMs: endsAtMs || (seconds !== null ? Date.now() + seconds * 1000 : null),
        display: '',
        start() {
            if (this.remaining === null || this.targetMs === null) return;
            this.sync();
            this._iv = setInterval(() => this.sync(), 1000);
            this._visHandler = () => {
                if (!document.hidden) this.sync();
            };
            document.addEventListener('visibilitychange', this._visHandler);
        },
        sync() {
            if (this.targetMs === null) return;
            this.remaining = Math.max(0, Math.ceil((this.targetMs - Date.now()) / 1000));
            if (this.remaining <= 0) {
                clearInterval(this._iv);
                if (this._visHandler) document.removeEventListener('visibilitychange', this._visHandler);
                this.display = '00:00';
                // auto-submit sekali & bersihkan draft lokal
                if (!this._submitted) {
                    this._submitted = true;
                    try {
                        localStorage.removeItem('lms-draft:quiz-' + assignmentId);
                        localStorage.removeItem('lms-quiz-flags-' + assignmentId);
                    } catch (e) {}
                    var form = document.getElementById('quiz-form');
                    if (form) {
                        form.dataset.confirmed = '1';
                        form.submit();
                    }
                }
                return;
            }
            const m = Math.floor(this.remaining / 60);
            const s = this.remaining % 60;
            this.display = String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
        },
    };
}
</script>
<script>
(function () {
    var form = document.getElementById('quiz-form');
    if (!form) return;
    var total = {{ $qCount }};
    var base = 'Kumpulkan jawaban sekarang? Jawaban tidak dapat diubah setelah dikirim.';
    var counter = document.getElementById('quiz-progress-count');
    var bar = document.getElementById('quiz-progress-bar');
    var summary = document.getElementById('quiz-status-summary');
    var lastFlags = {};
    var lastCurrent = 0;

    function answeredMap() {
        var map = {};
        form.querySelectorAll('[name^="answers["]').forEach(function (el) {
            var idx = el.getAttribute('data-q-idx');
            if (idx === null) return;
            if (el.type === 'radio') { if (el.checked) map[idx] = true; }
            else if (el.value && el.value.trim() !== '') { map[idx] = true; }
        });
        return map;
    }

    function update(flags, currentIdx) {
        if (flags !== undefined) lastFlags = flags;
        if (currentIdx !== undefined) lastCurrent = currentIdx;
        var map = answeredMap();
        var answeredNums = Object.keys(map).length;
        if (counter) counter.textContent = answeredNums + '/' + total;
        if (bar) { bar.style.width = (total ? Math.round(answeredNums / total * 100) : 0) + '%'; bar.setAttribute('aria-valuenow', answeredNums); }

        var missingList = [];
        var flaggedList = [];
        for (var i = 0; i < total; i++) {
            var isAns = !!map[String(i)];
            var isFlag = !!lastFlags[i];
            if (!isAns) missingList.push('#' + (i + 1));
            if (isFlag) flaggedList.push('#' + (i + 1));
            var btn = form.querySelector('[data-map-idx="' + i + '"]');
            if (btn) {
                btn.classList.toggle('is-answered', isAns && !isFlag);
                btn.classList.toggle('is-flagged', isFlag);
                btn.classList.toggle('is-current', i === lastCurrent);
            }
        }

        var notes = [];
        if (missingList.length > 0) notes.push('Belum dijawab (' + missingList.length + '): ' + missingList.slice(0, 6).join(', ') + (missingList.length > 6 ? '…' : ''));
        if (flaggedList.length > 0) notes.push('Ditandai ragu (' + flaggedList.length + '): ' + flaggedList.join(', '));
        if (summary) summary.textContent = notes.length ? notes.join(' · ') : 'Semua soal sudah terjawab.';
        form.setAttribute('data-confirm', base + (notes.length ? ' ' + notes.join('. ') + '.' : ''));
    }

    window.lmsQuizSync = update;
    form.addEventListener('input', function () { update(); });
    form.addEventListener('change', function () { update(); });
    form.addEventListener('submit', function (e) {
        if (e.defaultPrevented) return;
        try { localStorage.removeItem('lms-quiz-flags-{{ $assignment->id }}'); } catch (err) {}
    });
    update();
})();
</script>
@endpush
