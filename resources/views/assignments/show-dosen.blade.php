@extends('layouts.app')

@section('title', $assignment->title)
@section('page-pretitle', $assignment->course->name . ' · Tugas')
@section('page-title', $assignment->title)

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('courses.index') }}">Kelas Saya</a></li>
    <li class="breadcrumb-item"><a href="{{ route('courses.show', $assignment->course) }}">{{ $assignment->course->name }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('assignments.index', $assignment->course) }}">Tugas & Kuis</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ \Illuminate\Support\Str::limit($assignment->title, 24) }}</li>
@endsection

@section('page-actions')
    <?php $ungradedCount = max(0, $stats['submitted'] - $stats['graded']); ?>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        @if ($submissions->isNotEmpty())
            <a href="{{ route('grading.show', $assignment) }}" class="btn btn-primary"><i class="ti ti-checkup-list me-1"></i>Mulai menilai</a>
        @endif
        @if (! $assignment->course->isCompleted() && ! \App\Support\Monitoring::active() && $submissions->isNotEmpty())
            @if (($aiEnabled ?? false) && $ungradedCount > 0)
                <button type="button" class="btn"
                        data-ai-bulk-url="{{ route('ai.assignment.gradeBulk', $assignment) }}"
                        data-ai-bulk-total="{{ $ungradedCount }}"
                        data-ai-bulk-confirm="Nilai otomatis {{ $ungradedCount }} pengumpulan yang belum dinilai menggunakan AI? Nilai &amp; feedback akan langsung disimpan secara bertahap (tetap bisa Anda ubah kapan saja).">
                    <i class="ti ti-sparkles me-1 text-primary"></i>Nilai AI ({{ $ungradedCount }})
                </button>
            @elseif (! ($aiEnabled ?? false))
                <span class="d-inline-block" data-bs-toggle="tooltip" title="Atur provider & API key terlebih dahulu di menu Admin → Integrasi AI">
                    <button type="button" class="btn" disabled><i class="ti ti-sparkles me-1 text-secondary"></i>Nilai AI</button>
                </span>
            @else
                <span class="d-inline-block" data-bs-toggle="tooltip" title="Semua pengumpulan sudah dinilai. Klik 'Mulai menilai' atau 'Ubah nilai' untuk memakai asisten AI per mahasiswa.">
                    <button type="button" class="btn" disabled><i class="ti ti-sparkles me-1 text-secondary"></i>Nilai AI (0)</button>
                </span>
            @endif
        @endif
        <button type="button" class="btn" data-bs-toggle="modal" data-bs-target="#modal-rubrik">
            <i class="ti ti-list-check me-1"></i>Rubrik
            @if ($assignment->rubricCriteria->isNotEmpty())<span class="badge bg-blue-lt ms-1">{{ $assignment->rubricCriteria->count() }}</span>@endif
        </button>
        <div class="dropdown">
            <button class="btn btn-icon" type="button" data-bs-toggle="dropdown" aria-label="Opsi tugas lainnya">
                <i class="ti ti-dots"></i>
            </button>
            <div class="dropdown-menu dropdown-menu-end">
                @if ($submissions->contains(fn ($submission) => $submission->hasFiles()))
                    <a href="{{ route('submissions.downloadAll', $assignment) }}" class="dropdown-item"><i class="ti ti-file-zip me-2"></i>Unduh semua (ZIP)</a>
                @endif
                <a href="{{ route('assignments.edit', $assignment) }}" class="dropdown-item"><i class="ti ti-edit me-2"></i>Edit Tugas</a>
                @if (! $assignment->course->isCompleted() && ($duplicateTargetCourses ?? collect())->isNotEmpty())
                    <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#modal-duplicate-assignment">
                        <i class="ti ti-copy me-2"></i>Salin ke kelas lain
                    </button>
                @endif
                <div class="dropdown-divider"></div>
                <form method="POST" action="{{ route('assignments.destroy', $assignment) }}" data-confirm="Hapus tugas ini beserta seluruh pengumpulan?">
                    @csrf @method('DELETE')
                    <button class="dropdown-item text-danger"><i class="ti ti-trash me-2"></i>Hapus Tugas</button>
                </form>
            </div>
        </div>
    </div>
@endsection

@section('content')
@php($course = $assignment->course)
@php($isGroup = $assignment->isGroup())
@include('courses._subnav')

<div id="ai-bulk-panel" class="card mb-3 d-none" aria-live="polite">
    <div class="card-body">
        <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
            <span id="ai-bulk-spinner" class="spinner-border spinner-border-sm text-primary" role="status"></span>
            <strong id="ai-bulk-title">Menilai tugas dengan AI…</strong>
            <span id="ai-bulk-counter" class="badge bg-blue-lt num ms-auto">0 / 0</span>
            <button type="button" id="ai-bulk-stop" class="btn btn-sm">Hentikan</button>
        </div>
        <div class="progress mb-2" style="height:6px"><div id="ai-bulk-bar" class="progress-bar bg-primary" style="width:0%"></div></div>
        <div id="ai-bulk-detail" class="small text-secondary">Mempersiapkan antrean penilaian…</div>
    </div>
</div>

{{-- Ringkasan pengumpulan & metadata terpadu (1 kartu bersih bersekat 1px) --}}
<div class="card mb-3 overflow-hidden">
    <div class="v3-summary-grid">
        <div class="v3-summary-cell">
            <div class="v3-summary-cell__val">{{ $stats['submitted'] }}<span class="text-secondary fw-normal fs-4">/{{ $stats['total'] }}</span></div>
            <div class="v3-summary-cell__lbl">{{ $isGroup ? 'Kelompok kumpul' : 'Mengumpulkan' }}</div>
        </div>
        <div class="v3-summary-cell">
            <div class="v3-summary-cell__val" style="color:var(--v3-green);">{{ $stats['graded'] }}</div>
            <div class="v3-summary-cell__lbl">Sudah dinilai</div>
        </div>
        <div class="v3-summary-cell">
            <div class="v3-summary-cell__val" style="color:var(--v3-coral);">{{ $stats['late'] }}</div>
            <div class="v3-summary-cell__lbl">Terlambat</div>
        </div>
        <div class="v3-summary-cell" @if ($pending->isNotEmpty()) role="button" style="cursor:pointer;" data-bs-toggle="modal" data-bs-target="#modal-pending" @endif>
            <div class="v3-summary-cell__val" style="color:var(--v3-amber);">{{ $stats['pending'] }}</div>
            <div class="v3-summary-cell__lbl">{{ $isGroup ? 'Belum berkelompok' : 'Belum kumpul' }} @if ($pending->isNotEmpty())<i class="ti ti-eye ms-1"></i>@endif</div>
        </div>
    </div>
    <div class="card-body">
        <div class="d-flex align-items-center justify-content-between small text-secondary mb-1">
            <span>Progres pengumpulan kelas</span>
            <span class="fw-semibold num">{{ $stats['pct'] }}%</span>
        </div>
        <div class="progress mb-3" style="height:6px"><div class="progress-bar bg-primary" style="width:{{ $stats['pct'] }}%" role="progressbar" aria-valuenow="{{ $stats['pct'] }}" aria-valuemin="0" aria-valuemax="100"></div></div>

        <div class="row g-3 small">
            <div class="col-6 col-md-3">
                <div class="text-secondary">Deadline</div>
                <div class="fw-semibold">{{ $assignment->deadline?->translatedFormat('d M Y, H:i') ?? 'Tanpa deadline' }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-secondary">Nilai maksimal</div>
                <div class="fw-semibold num">{{ $assignment->max_score }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-secondary">Bentuk tugas</div>
                <div class="fw-semibold">
                    {{ $isGroup ? 'Kelompok' : 'Individu' }}@if ($isGroup && $assignment->group_max) (maks {{ $assignment->group_max }})@endif
                    · <span class="text-secondary fw-normal">{{ \App\Models\Assignment::SUBMISSION_MODES[$assignment->submission_mode] ?? 'Unggah berkas' }}</span>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-secondary">Metode nilai</div>
                <div class="fw-semibold">{{ $assignment->rubricCriteria->isNotEmpty() ? 'Rubrik ('.$assignment->rubricCriteria->count().' kriteria)' : 'Nilai tunggal' }}</div>
            </div>
        </div>
        @if ($assignment->description)
            <div class="border-top mt-3 pt-3 text-secondary content-prose" style="white-space:pre-line">{{ $assignment->description }}</div>
        @endif
        @if ($assignment->hasInstructionFile())
            <div class="mt-3">
                <a href="{{ route('assignments.instruction.download', $assignment) }}" class="list-group-item list-group-item-action border rounded-3 d-flex align-items-center gap-2 py-2 px-3">
                    <span class="v3-ico-sq" style="background:var(--v3-blue-soft);color:var(--v3-blue);"><i class="ti ti-file-download" aria-hidden="true"></i></span>
                    <span class="flex-fill min-w-0"><span class="d-block fw-semibold text-truncate">{{ $assignment->instruction_file_name }}</span><span class="d-block small text-secondary">Lampiran instruksi{{ $assignment->instructionFileSizeLabel() ? ' · '.$assignment->instructionFileSizeLabel() : '' }}</span></span>
                    <i class="ti ti-download text-secondary" aria-hidden="true"></i>
                </a>
            </div>
        @endif
    </div>
</div>

{{-- ============ MODE KELOMPOK: daftar per kelompok ============ --}}
@if ($isGroup)
<div class="card">
    <div class="card-header"><h3 class="card-title">Kelompok ({{ $groups->count() }})</h3></div>
    @if ($groups->isEmpty())
        <div class="card-body"><x-empty-state icon="ti-users-group" title="Belum ada kelompok"
            description="Mahasiswa membentuk kelompok sendiri. Anda juga bisa membentuk dari daftar 'Belum berkelompok' di bawah." /></div>
    @else
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead><tr><th>Kelompok</th><th>Anggota</th><th>Status</th><th>Nilai</th><th></th></tr></thead>
                <tbody>
                    @foreach ($groups as $g)
                        @php($sub = $g->submission)
                        <tr>
                            <td class="fw-bold">{{ $g->name }}</td>
                            <td class="small text-secondary">{{ $g->members->pluck('name')->join(', ') }}</td>
                            <td>
                                @if ($sub)
                                    <span class="badge bg-{{ $sub->isLate() ? 'red' : 'green' }}-lt">{{ $sub->isLate() ? 'Terlambat' : 'Tepat waktu' }}</span>
                                @else
                                    <span class="badge bg-secondary-lt">Belum kumpul</span>
                                @endif
                            </td>
                            <td>{!! $sub && $sub->isGraded() ? '<span class="badge bg-'.\App\Support\Grades::scoreColor($sub->score, (float) $assignment->max_score).'-lt num">'.\App\Support\Grades::num($sub->score).'</span>' : '<span class="text-secondary">—</span>' !!}</td>
                            <td class="text-end">
                                <div class="btn-list justify-content-end">
                                    @if ($sub?->hasFiles())
                                        @include('assignments._submission-file-actions', ['submission' => $sub, 'title' => $g->name])
                                    @endif
                                    @if ($sub)
                                        <a href="{{ route('grading.show', [$assignment, $sub]) }}" class="btn btn-sm btn-primary">{{ $sub->isGraded() ? 'Ubah nilai' : 'Nilai' }}</a>
                                        <form method="POST" action="{{ route('submissions.reopen', $sub) }}" data-confirm="Buka kembali pengumpulan {{ $g->name }}? Berkas dihapus dan kelompok bisa mengumpulkan ulang.">
                                            @csrf
                                            <button class="btn btn-sm" title="Buka kembali" data-bs-toggle="tooltip"><i class="ti ti-lock-open"></i></button>
                                        </form>
                                    @endif
                                    @unless ($course->isCompleted())
                                        <form method="POST" action="{{ route('assignment-groups.destroy', $g) }}" data-confirm="Bubarkan {{ $g->name }}?@if ($sub) Pengumpulan kelompok ikut terhapus.@endif">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-ghost-danger" title="Bubarkan kelompok"><i class="ti ti-users-minus"></i></button>
                                        </form>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @unless ($course->isCompleted())
        @if ($ungrouped->isNotEmpty())
            <div class="card-footer">
                <form method="POST" action="{{ route('assignment-groups.store', $assignment) }}">
                    @csrf
                    <div class="text-secondary small mb-2"><i class="ti ti-users-plus me-1"></i>Bentuk kelompok dari mahasiswa yang belum berkelompok ({{ $ungrouped->count() }}):</div>
                    <div class="row">
                        @foreach ($ungrouped as $u)
                            <div class="col-md-4"><label class="form-check">
                                <input type="checkbox" name="members[]" value="{{ $u->id }}" class="form-check-input">
                                <span class="form-check-label">{{ $u->name }}</span>
                            </label></div>
                        @endforeach
                    </div>
                    <button class="btn btn-sm btn-primary mt-2">Buat Kelompok</button>
                    @if ($assignment->group_max)<small class="form-hint d-inline ms-2">Maks {{ $assignment->group_max }} anggota.</small>@endif
                </form>
            </div>
        @endif
    @endunless
</div>
@else
{{-- Pengumpulan: lebar penuh --}}
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Pengumpulan ({{ $submissions->count() }})</h3>
        @if (! $submissions->isEmpty())
            <input type="text" class="form-control form-control-sm ms-auto" style="max-width:220px" placeholder="Cari mahasiswa…" data-table-search="#tbl-subs">
        @endif
    </div>
    @if (! $submissions->isEmpty())
        <div class="card-body py-2 border-bottom">
            <div class="btn-group btn-group-sm" role="group" id="sub-filter">
                <button type="button" class="btn active" data-filter="all">Semua</button>
                <button type="button" class="btn" data-filter="ontime">Tepat waktu</button>
                <button type="button" class="btn" data-filter="late">Terlambat</button>
                <button type="button" class="btn" data-filter="ungraded">Belum dinilai</button>
            </div>
        </div>
    @endif
    @if ($submissions->isEmpty())
        <div class="card-body"><x-empty-state icon="ti-inbox" title="Belum ada pengumpulan" /></div>
    @else
        <div class="table-responsive">
            <table id="tbl-subs" class="table table-vcenter card-table table-sortable lms-stack-table">
                <thead><tr><th>Mahasiswa</th><th>Status</th><th>Waktu</th><th>Nilai</th><th class="no-sort"></th></tr></thead>
                <tbody>
                    @foreach ($submissions as $sub)
                        <tr data-late="{{ $sub->isLate() ? 1 : 0 }}" data-graded="{{ $sub->isGraded() ? 1 : 0 }}">
                            <td data-primary><div><div class="fw-semibold">{{ $sub->student->name }}</div><div class="small text-secondary">{{ $sub->student->nim_nip }}</div></div></td>
                            <td data-label="Status"><span class="badge bg-{{ $sub->isLate() ? 'red' : 'green' }}-lt">{{ $sub->isLate() ? 'Terlambat' : 'Tepat waktu' }}</span></td>
                            <td data-label="Waktu" class="text-secondary small">{{ $sub->submitted_at?->translatedFormat('d M H:i') }}</td>
                            <td data-label="Nilai">{!! $sub->isGraded() ? '<span class="badge bg-'.\App\Support\Grades::scoreColor($sub->score, (float) $assignment->max_score).'-lt num">'.\App\Support\Grades::num($sub->score).'</span>' : '<span class="text-secondary">—</span>' !!}</td>
                            <td data-actions class="text-end">
                                <div class="btn-list justify-content-end">
                                    @if ($sub->hasFiles())
                                        @include('assignments._submission-file-actions', ['submission' => $sub, 'title' => $sub->student->name])
                                    @endif
                                    <a href="{{ route('grading.show', [$assignment, $sub]) }}" class="btn btn-sm btn-primary">{{ $sub->isGraded() ? 'Ubah nilai' : 'Nilai' }}</a>
                                    <form method="POST" action="{{ route('submissions.reopen', $sub) }}" data-confirm="Buka kembali pengumpulan {{ $sub->student->name }}? Berkas saat ini akan dihapus dan mahasiswa bisa mengumpulkan ulang.">
                                        @csrf
                                        <button class="btn btn-sm" title="Buka kembali" data-bs-toggle="tooltip"><i class="ti ti-lock-open"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endif

{{-- ===================== MODAL RUBRIK ===================== --}}
<div class="modal modal-blur fade" id="modal-rubrik" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="ti ti-list-check me-1"></i>Rubrik Penilaian</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                @if ($assignment->rubricCriteria->isEmpty())
                    <p class="text-secondary small mb-2">Belum ada kriteria. Tambahkan kriteria agar penilaian memakai rubrik (nilai akhir = jumlah poin tiap kriteria). Tanpa kriteria, penilaian memakai input nilai tunggal seperti biasa.</p>
                @else
                    @php($critMax = $assignment->rubricCriteria->sum('max_points'))
                    <div class="list-group list-group-flush mb-2">
                        @foreach ($assignment->rubricCriteria as $crit)
                            <div class="list-group-item px-0 d-flex align-items-center">
                                <span class="me-auto">{{ $crit->name }}</span>
                                <span class="badge bg-blue-lt me-2">maks {{ \App\Support\Grades::num($crit->max_points) }}</span>
                                @unless ($course->isCompleted())
                                    <form method="POST" action="{{ route('rubric.destroy', $crit) }}" data-confirm="Hapus kriteria &quot;{{ $crit->name }}&quot;? Skor rubrik terkait ikut terhapus.">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-ghost-danger" title="Hapus kriteria" aria-label="Hapus kriteria {{ $crit->name }}"><i class="ti ti-trash"></i></button>
                                    </form>
                                @endunless
                            </div>
                        @endforeach
                    </div>
                    <div class="small {{ (float) $critMax === (float) $assignment->max_score ? 'text-secondary' : 'text-orange' }}">
                        Total bobot kriteria: <strong>{{ \App\Support\Grades::num($critMax) }}</strong> / nilai maksimal {{ $assignment->max_score }}.
                        @if ((float) $critMax !== (float) $assignment->max_score) <i class="ti ti-alert-triangle"></i> Sebaiknya disamakan. @endif
                    </div>
                @endif
            </div>
            @unless ($course->isCompleted())
            <div class="modal-footer">
                <form class="w-100" method="POST" action="{{ route('rubric.store', $assignment) }}">
                    @csrf
                    <div class="text-secondary small mb-2">Tambah kriteria</div>
                    <div class="row g-2">
                        <div class="col-7"><input type="text" name="name" class="form-control" placeholder="Nama kriteria" required aria-label="Nama kriteria"></div>
                        <div class="col-3"><input type="number" step="0.01" min="0.5" name="max_points" class="form-control" placeholder="Maks" required aria-label="Poin maksimal kriteria"></div>
                        <div class="col-2"><button class="btn btn-primary w-100" aria-label="Tambah kriteria"><i class="ti ti-plus"></i></button></div>
                    </div>
                </form>
            </div>
            @endunless
        </div>
    </div>
</div>

{{-- ===================== MODAL BELUM MENGUMPULKAN ===================== --}}
@if ($pending->isNotEmpty())
    <div class="modal modal-blur fade" id="modal-pending" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ $isGroup ? 'Belum berkelompok' : 'Belum mengumpulkan' }} ({{ $stats['pending'] }})</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="list-group list-group-flush">
                        @foreach ($pending as $p)
                            <div class="list-group-item d-flex align-items-center py-2">
                                <x-avatar :name="$p->name" :url="$p->avatarUrl()" class="me-2" />
                                <div><div>{{ $p->name }}</div><div class="small text-secondary">{{ $p->nim_nip ?? '—' }}</div></div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
@endif

{{-- Modal preview berkas jawaban (PDF inline / Office via viewer) --}}
<div class="modal modal-blur fade" id="modal-preview" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title text-truncate" id="preview-title">Preview Berkas</h5>
                <a href="#" id="preview-download" class="btn btn-sm ms-auto"><i class="ti ti-download me-1"></i>Unduh</a>
                <button type="button" class="btn-close ms-2" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-0" style="height:80vh">
                <iframe id="preview-frame" src="" title="Preview berkas jawaban" style="width:100%;height:100%;border:0"></iframe>
            </div>
        </div>
    </div>
</div>

@include('assignments._duplicate-modal')
@endsection

@push('scripts')
<script>
(function () {
    var group = document.getElementById('sub-filter');
    var table = document.getElementById('tbl-subs');
    if (!group || !table) return;
    group.querySelectorAll('button').forEach(function (btn) {
        btn.addEventListener('click', function () {
            group.querySelectorAll('button').forEach(function (b) { b.classList.remove('active'); });
            btn.classList.add('active');
            var f = btn.dataset.filter;
            table.querySelectorAll('tbody tr').forEach(function (tr) {
                var show = f === 'all'
                    || (f === 'late' && tr.dataset.late === '1')
                    || (f === 'ontime' && tr.dataset.late === '0')
                    || (f === 'ungraded' && tr.dataset.graded === '0');
                tr.style.display = show ? '' : 'none';
            });
        });
    });
})();

// Preview berkas jawaban: isi iframe modal dari tombol yang diklik.
(function () {
    var modal = document.getElementById('modal-preview');
    if (!modal) return;
    var frame = document.getElementById('preview-frame');
    var titleEl = document.getElementById('preview-title');
    var dl = document.getElementById('preview-download');
    modal.addEventListener('show.bs.modal', function (e) {
        var btn = e.relatedTarget;
        if (!btn) return;
        frame.src = btn.getAttribute('data-preview-url') || '';
        titleEl.textContent = btn.getAttribute('data-preview-title') || 'Preview Berkas';
        if (dl) dl.setAttribute('href', btn.getAttribute('data-download-url') || '#');
    });
    modal.addEventListener('hidden.bs.modal', function () { frame.src = ''; });
})();
</script>
@endpush
