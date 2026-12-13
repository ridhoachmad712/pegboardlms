@extends('layouts.app')

@section('title', 'Penilaian')

@section('hero-actions')
    <button type="button" class="btn btn-sm" data-bs-toggle="modal" data-bs-target="#modal-komponen">
        <i class="ti ti-adjustments-alt me-1"></i>Komponen
        <span class="badge bg-{{ $summary['weight_total'] === 100 ? 'green' : 'orange' }}-lt ms-1">{{ $summary['weight_total'] }}%</span>
    </button>
    <div class="dropdown">
        <button class="btn btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
            <i class="ti ti-download me-1"></i>Ekspor
        </button>
        <div class="dropdown-menu dropdown-menu-end">
            <a href="{{ route('export.nilai.excel', $course) }}" class="dropdown-item"><i class="ti ti-file-spreadsheet me-2"></i>Unduh Excel (.xlsx)</a>
            <a href="{{ route('export.nilai.pdf', $course) }}" class="dropdown-item"><i class="ti ti-file-type-pdf me-2"></i>Unduh PDF</a>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    var form = document.getElementById('grades-form');
    if (!form) return;
    var inputs = Array.from(form.querySelectorAll('.js-grade-input'));
    if (!inputs.length) return;

    var bar = document.createElement('div');
    bar.id = 'grades-sticky-save';
    bar.className = 'lms-sticky-save-bar d-none';
    bar.innerHTML =
        '<div class="small fw-semibold me-auto"><span id="grades-changed-count">0</span> nilai diubah dan belum disimpan</div>' +
        '<button type="button" class="btn btn-sm" id="grades-reset-btn">Batal</button>' +
        '<button type="submit" class="btn btn-sm btn-primary"><i class="ti ti-device-floppy me-1"></i>Simpan Nilai</button>';
    form.appendChild(bar);

    var countEl = bar.querySelector('#grades-changed-count');
    function syncBar() {
        var changed = inputs.filter(function (el) { return el.value !== (el.dataset.initial || ''); }).length;
        countEl.textContent = changed;
        bar.classList.toggle('d-none', changed === 0);
    }

    inputs.forEach(function (el) {
        el.addEventListener('input', syncBar);
        el.addEventListener('change', syncBar);
    });

    bar.querySelector('#grades-reset-btn').addEventListener('click', function () {
        inputs.forEach(function (el) { el.value = el.dataset.initial || ''; });
        syncBar();
    });
})();
</script>
@endpush

@section('content')
@include('courses._hero')

@php($weightTotal = $summary['weight_total'])

{{-- Peringatan alur penilaian --}}
@if (! $components->isEmpty() && $weightTotal !== 100)
    <div class="alert alert-warning d-flex align-items-center" role="alert">
        <i class="ti ti-alert-triangle me-2 fs-3"></i>
        <div>Total bobot komponen <strong>{{ $weightTotal }}%</strong> (seharusnya 100%).
            @if ($weightTotal < 100) Nilai akhir akan lebih rendah dari semestinya karena ada bobot yang belum dialokasikan.
            @else Bobot melebihi 100% — nilai akhir bisa melampaui 100. @endif
            <a href="#" data-bs-toggle="modal" data-bs-target="#modal-komponen" class="alert-link ms-1">Atur komponen</a>.
        </div>
    </div>
@endif
@if (($unlinkedGraded ?? 0) > 0)
    <div class="alert alert-warning d-flex align-items-start" role="alert">
        <i class="ti ti-link-off me-2 fs-3 mt-1 flex-shrink-0"></i>
        <div>
            <div>Ada <strong>{{ $unlinkedGraded }}</strong> tugas/kuis yang sudah dinilai tapi <strong>belum ditautkan</strong> ke komponen nilai, jadi nilainya tidak masuk rekap.</div>
            @if (($unlinkedAssignments ?? collect())->isNotEmpty())
                <div class="d-flex flex-wrap gap-1 mt-2">
                    @foreach ($unlinkedAssignments as $ua)
                        <a href="{{ route('assignments.edit', $ua) }}" class="btn btn-sm"><i class="ti ti-edit me-1"></i>{{ $ua->title }}</a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
@endif

{{-- Rekap (lebar penuh) --}}
<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <h3 class="card-title mb-0">Rekap Nilai</h3>
        <div class="ms-md-auto d-flex flex-wrap gap-1">
            @php($avgColor = is_numeric($summary['avg']) ? \App\Support\Grades::scoreColor($summary['avg']) : 'blue')
            @php($maxColor = is_numeric($summary['max']) ? \App\Support\Grades::scoreColor($summary['max']) : 'green')
            @php($minColor = is_numeric($summary['min']) ? \App\Support\Grades::scoreColor($summary['min']) : 'secondary')
            <span class="badge bg-{{ $avgColor }}-lt rounded-pill num">Rata-rata {{ $summary['avg'] }}</span>
            <span class="badge bg-{{ $maxColor }}-lt rounded-pill num">Tertinggi {{ $summary['max'] }}</span>
            <span class="badge bg-{{ $minColor }}-lt rounded-pill num">Terendah {{ $summary['min'] }}</span>
        </div>
    </div>
    @if ($components->isEmpty())
        <div class="card-body text-center">
            <x-empty-state icon="ti-clipboard-off" title="Atur komponen nilai dulu" description="Nilai akhir butuh komponen berbobot." />
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modal-komponen"><i class="ti ti-adjustments-alt me-1"></i>Kelola Komponen Nilai</button>
        </div>
    @elseif ($rows->isEmpty())
        <div class="card-body"><x-empty-state icon="ti-users" title="Belum ada mahasiswa" /></div>
    @else
        @php($editable = ! $course->isCompleted())
        <form method="POST" action="{{ route('grades.saveManual', $course) }}" id="grades-form" data-warn-unsaved>
            @csrf
            <div class="card-body py-2 border-bottom d-flex align-items-center gap-2 flex-wrap">
                <input type="text" class="form-control form-control-sm" style="max-width:240px" placeholder="Cari mahasiswa…" data-table-search="#tbl-rekap">
                @if ($editable)
                    <span class="text-secondary small ms-auto"><i class="ti ti-pencil me-1"></i>Semua kolom bisa diisi (0–100), lalu Simpan. Kolom <span class="text-secondary">otomatis</span>: isi untuk <strong>override manual</strong>, kosongkan untuk kembali otomatis.</span>
                @endif
            </div>
            <div class="table-responsive">
                <table id="tbl-rekap" class="table table-vcenter card-table table-sortable lms-matrix-table">
                    <thead>
                        <tr>
                            <th>Mahasiswa</th>
                            @foreach ($components as $c)
                                <th class="text-center">{{ $c->name }}
                                    <div class="small fw-normal">{{ $c->weight }}% ·
                                        @if (in_array($c->id, $autoComponentIds ?? []))
                                            <span class="text-secondary">otomatis</span>
                                        @else
                                            <span class="badge bg-blue-lt">manual</span>
                                        @endif
                                    </div>
                                </th>
                            @endforeach
                            <th class="text-center">Akhir</th><th class="text-center">Huruf</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td>{{ $row['student']->name }}<div class="small text-secondary">{{ $row['student']->nim_nip }}</div></td>
                                @foreach ($components as $c)
                                    @php($val = $row['components'][$c->id])
                                    @php($isAuto = in_array($c->id, $autoComponentIds ?? []))
                                    @php($isOverride = $row['overrides'][$c->id] ?? false)
                                    @if ($course->isCompleted())
                                        <td class="text-center">
                                            @if (is_null($val))
                                                <span class="text-secondary">—</span>
                                            @else
                                                <span class="badge bg-{{ \App\Support\Grades::scoreColor($val) }}-lt num">{{ \App\Support\Grades::num($val) }}</span>
                                            @endif
                                        </td>
                                    @elseif ($isAuto)
                                        {{-- Otomatis: kosong = pakai hitungan (placeholder), isi = override manual --}}
                                        <td class="text-center" style="min-width:92px">
                                            <input type="number" name="scores[{{ $c->id }}][{{ $row['student']->id }}]"
                                                   value="{{ $isOverride ? \App\Support\Grades::num($val) : '' }}"
                                                   data-initial="{{ $isOverride ? \App\Support\Grades::num($val) : '' }}"
                                                   min="0" max="100" step="0.01"
                                                   class="form-control form-control-sm text-center js-grade-input @if ($isOverride) fw-bold text-orange @endif"
                                                   placeholder="{{ is_null($val) ? 'auto' : \App\Support\Grades::num($val) }}"
                                                   title="Otomatis: {{ is_null($val) ? '—' : \App\Support\Grades::num($val) }}. Isi untuk override; kosongkan untuk kembali otomatis.">
                                        </td>
                                    @else
                                        <td class="text-center" style="min-width:84px">
                                            <input type="number" name="scores[{{ $c->id }}][{{ $row['student']->id }}]"
                                                   value="{{ is_null($val) ? '' : \App\Support\Grades::num($val) }}"
                                                   data-initial="{{ is_null($val) ? '' : \App\Support\Grades::num($val) }}"
                                                   min="0" max="100" step="0.01" class="form-control form-control-sm text-center js-grade-input" placeholder="—">
                                        </td>
                                    @endif
                                @endforeach
                                @php($finalColor = \App\Support\Grades::scoreColor(is_numeric($row['final']) ? $row['final'] : null))
                                <td class="text-center"><span class="badge bg-{{ $finalColor }}-lt num fw-bold">{{ $row['final'] }}</span></td>
                                <td class="text-center"><span class="badge bg-{{ $finalColor }}-lt">{{ $row['letter'] }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($editable)
                <div class="card-footer text-end">
                    <button class="btn btn-primary" data-loading="Menyimpan…"><i class="ti ti-device-floppy me-1"></i>Simpan Nilai</button>
                </div>
            @endif
        </form>
    @endif
</div>

{{-- ===================== MODAL KOMPONEN NILAI ===================== --}}
<div class="modal modal-blur fade" id="modal-komponen" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Komponen Nilai</h5>
                <span class="badge bg-{{ $weightTotal === 100 ? 'green' : 'orange' }}-lt ms-2">Total {{ $weightTotal }}%</span>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                @if ($weightTotal !== 100 && ! $components->isEmpty())
                    <div class="px-3 pt-3"><div class="text-secondary small"><i class="ti ti-info-circle me-1"></i>Total bobot sebaiknya tepat 100%.</div></div>
                @endif
                <div class="list-group list-group-flush">
                    @forelse ($components as $c)
                        <div class="list-group-item" x-data="{ edit: false, type: '{{ $c->type }}' }">
                            <div class="d-flex align-items-center">
                                <div>
                                    <div class="fw-bold">{{ $c->name }} <span class="badge bg-blue-lt ms-1">{{ $c->weight }}%</span></div>
                                    <div class="small text-secondary">{{ \App\Models\GradeComponent::TYPES[$c->type] ?? ucfirst($c->type) }}@if ($c->isAttendance()) · <span class="text-teal">otomatis dari absensi</span>@endif{{ $c->description ? ' · '.$c->description : '' }}</div>
                                </div>
                                @unless ($course->isCompleted())
                                <div class="ms-auto btn-list">
                                    <button type="button" class="btn btn-sm btn-ghost-secondary" @click="edit = ! edit" title="Ubah"><i class="ti ti-pencil"></i></button>
                                    <form method="POST" action="{{ route('grade-components.destroy', $c) }}" data-confirm="Hapus komponen ini?">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-ghost-danger" title="Hapus"><i class="ti ti-trash"></i></button>
                                    </form>
                                </div>
                                @endunless
                            </div>
                            @unless ($course->isCompleted())
                            <form method="POST" action="{{ route('grade-components.update', $c) }}" class="mt-2" x-show="edit" x-cloak>
                                @csrf @method('PUT')
                                <div class="row g-2">
                                    <div class="col-7"><label class="form-label small mb-1 required">Tipe</label>
                                        <select name="type" class="form-select form-select-sm" x-model="type">
                                            @foreach (\App\Models\GradeComponent::TYPES as $key => $label)
                                                <option value="{{ $key }}">{{ $label }}</option>
                                            @endforeach
                                        </select></div>
                                    <div class="col-5"><label class="form-label small mb-1 required">Bobot %</label>
                                        <input type="number" name="weight" class="form-control form-control-sm" min="1" max="100" value="{{ $c->weight }}" required></div>
                                    <div class="col-12" x-show="type === 'lainnya'" x-cloak><label class="form-label small mb-1 required">Nama</label>
                                        <input type="text" name="name" class="form-control form-control-sm" value="{{ $c->type === 'lainnya' ? $c->name : '' }}" placeholder="Nama komponen" :required="type === 'lainnya'"></div>
                                    <div class="col-12 text-end"><button class="btn btn-sm btn-primary"><i class="ti ti-device-floppy me-1"></i>Simpan</button></div>
                                </div>
                            </form>
                            @endunless
                        </div>
                    @empty
                        <div class="list-group-item text-secondary small">Belum ada komponen. Tambahkan agar nilai akhir terhitung.</div>
                    @endforelse
                </div>
            </div>
            @unless ($course->isCompleted())
            <div class="modal-footer">
                <form class="w-100" method="POST" action="{{ route('grade-components.store', $course) }}" x-data="{ type: 'tugas' }">
                    @csrf
                    <div class="text-secondary small mb-2">Tambah komponen baru</div>
                    <div class="row g-2">
                        <div class="col-7"><label class="form-label required">Tipe</label>
                            <select name="type" class="form-select" x-model="type">
                                @foreach (\App\Models\GradeComponent::TYPES as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select></div>
                        <div class="col-5"><label class="form-label required">Bobot %</label>
                            <input type="number" name="weight" class="form-control" min="1" max="100" required></div>
                        <div class="col-12" x-show="type === 'lainnya'" x-cloak>
                            <label class="form-label required">Nama</label>
                            <input type="text" name="name" class="form-control" placeholder="Nama komponen" :required="type === 'lainnya'">
                        </div>
                        <div class="col-12"><button class="btn btn-primary w-100"><i class="ti ti-plus me-1"></i>Tambah Komponen</button></div>
                    </div>
                </form>
            </div>
            @endunless
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var form = document.getElementById('grades-form');
    if (!form) return;
    var inputs = Array.from(form.querySelectorAll('.js-grade-input'));
    if (!inputs.length) return;

    var bar = document.createElement('div');
    bar.id = 'grades-sticky-save';
    bar.className = 'lms-sticky-save-bar d-none';
    bar.innerHTML =
        '<div class="small fw-semibold me-auto"><span id="grades-changed-count">0</span> nilai diubah dan belum disimpan</div>' +
        '<button type="button" class="btn btn-sm" id="grades-reset-btn">Batal</button>' +
        '<button type="submit" class="btn btn-sm btn-primary"><i class="ti ti-device-floppy me-1"></i>Simpan Nilai</button>';
    form.appendChild(bar);

    var countEl = bar.querySelector('#grades-changed-count');
    function syncBar() {
        var changed = inputs.filter(function (el) { return el.value !== (el.dataset.initial || ''); }).length;
        countEl.textContent = changed;
        bar.classList.toggle('d-none', changed === 0);
    }

    inputs.forEach(function (el) {
        el.addEventListener('input', syncBar);
        el.addEventListener('change', syncBar);
    });

    bar.querySelector('#grades-reset-btn').addEventListener('click', function () {
        inputs.forEach(function (el) { el.value = el.dataset.initial || ''; });
        syncBar();
    });
})();
</script>
@endpush
