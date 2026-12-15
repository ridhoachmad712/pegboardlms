@extends('layouts.app')

@section('title', $assignment->title)
@section('page-pretitle', $assignment->course->name . ' · Tugas')
@section('page-title', $assignment->title)

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('courses.index') }}">Kelas</a></li>
    <li class="breadcrumb-item"><a href="{{ route('courses.show', $assignment->course) }}">{{ $assignment->course->name }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('assignments.index', $assignment->course) }}">Tugas & Kuis</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ \Illuminate\Support\Str::limit($assignment->title, 24) }}</li>
@endsection

@section('content')
@php($course = $assignment->course)
@include('courses._subnav')

<div class="d-md-none mb-3">
    <div class="text-secondary small">{{ $assignment->isQuiz() ? 'Kuis' : 'Tugas' }}</div>
    <h1 class="h2 mb-0">{{ $assignment->title }}</h1>
</div>

@php($pageStatus = $submission?->isGraded() ? 'graded' : ($submission?->submitted_at ? ($submission->isLate() ? 'late' : 'submitted') : ($assignment->isPastDeadline() ? 'overdue' : 'not_started')))
<div class="d-flex align-items-center gap-2 mb-3"><span class="text-secondary small">Status:</span><x-learning-status :status="$pageStatus" :score="$submission?->score" :max-score="$assignment->max_score" /></div>

<div class="row row-cards">
    <div class="col-lg-7 order-lg-1">
        <div class="card">
            <div class="card-header"><h3 class="card-title"><i class="ti ti-file-description me-1"></i>Petunjuk Tugas</h3></div>
            <div class="card-body">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <span class="badge bg-blue-lt"><i class="ti ti-file-text me-1"></i>Tugas</span>
                    <span class="badge bg-{{ $assignment->isGroup() ? 'purple' : 'azure' }}-lt"><x-icon :name="$assignment->isGroup() ? 'users' : 'user'" class="me-1" />{{ $assignment->isGroup() ? 'Kelompok' : 'Individu' }}</span>
                    <span class="badge bg-secondary-lt">Nilai maks. {{ $assignment->max_score }}</span>
                </div>
                <div class="d-flex mb-3">
                    <div>
                        <span class="text-secondary">Deadline</span>
                        <div class="fw-bold">{{ $assignment->deadline?->translatedFormat('d M Y H:i') ?? 'Tanpa deadline' }}</div>
                    </div>
                    @if ($assignment->isPastDeadline())
                        <span class="badge bg-red-lt ms-auto align-self-start">Deadline terlewat</span>
                    @endif
                </div>
                @if ($assignment->description)
                    <hr>
                    <div class="text-secondary small mb-1">Instruksi</div>
                    <div class="assignment-instructions content-prose" style="white-space:pre-line">{{ $assignment->description }}</div>
                @elseif (! $assignment->hasInstructionFile())
                    <div class="text-secondary">Tidak ada instruksi tambahan dari dosen.</div>
                @endif
                @if ($assignment->hasInstructionFile())
                    <div class="{{ $assignment->description ? 'mt-3' : '' }}">
                        <a href="{{ route('assignments.instruction.download', $assignment) }}" class="list-group-item list-group-item-action border rounded d-flex align-items-center gap-2 py-2 px-3">
                            <span class="avatar avatar-sm bg-blue-lt"><i class="ti ti-file-download" aria-hidden="true"></i></span>
                            <span class="flex-fill min-w-0"><span class="d-block fw-semibold text-truncate">{{ $assignment->instruction_file_name }}</span><span class="d-block small text-secondary">Lampiran instruksi{{ $assignment->instructionFileSizeLabel() ? ' · '.$assignment->instructionFileSizeLabel() : '' }}</span></span>
                            <i class="ti ti-download text-secondary" aria-hidden="true"></i>
                        </a>
                    </div>
                @endif
            </div>
        </div>

        {{-- ============ KELOMPOK (tugas kelompok) ============ --}}
        @if ($assignment->isGroup())
            <div class="card mt-3">
                <div class="card-header">
                    <h3 class="card-title"><i class="ti ti-users-group me-1"></i>Kelompok</h3>
                    @if ($assignment->group_max)<div class="card-actions text-secondary small">Maks {{ $assignment->group_max }} anggota</div>@endif
                </div>
                <div class="card-body">
                    @if ($myGroup)
                        <div class="mb-2">
                            <span class="fw-bold">{{ $myGroup->name }}</span>
                            @if ($myGroup->isLocked())<span class="badge bg-secondary-lt ms-1"><i class="ti ti-lock me-1"></i>Terkunci (sudah dinilai)</span>@endif
                        </div>
                        <div class="list-group list-group-flush mb-2">
                            @foreach ($myGroup->members as $m)
                                <div class="list-group-item d-flex align-items-center px-0">
                                    <x-avatar :name="$m->name" :url="$m->avatarUrl()" class="me-2" />
                                    <div class="me-auto">{{ $m->name }}
                                        @if ($m->id === $myGroup->created_by)<span class="badge bg-blue-lt ms-1">Ketua</span>@endif
                                        @if ($m->id === auth()->id())<span class="text-secondary small">(Anda)</span>@endif
                                    </div>
                                    @if (! $myGroup->isLocked() && ($m->id === auth()->id() || auth()->id() === $myGroup->created_by))
                                        <form method="POST" action="{{ route('assignment-groups.removeMember', [$myGroup, $m]) }}"
                                              data-confirm="{{ $m->id === auth()->id() ? 'Keluar dari kelompok ini?' : 'Keluarkan '.$m->name.' dari kelompok?' }}">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-ghost-danger" title="{{ $m->id === auth()->id() ? 'Keluar' : 'Keluarkan' }}"><i class="ti ti-user-minus"></i></button>
                                        </form>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        @if (! $myGroup->isLocked() && $groupmateCandidates->isNotEmpty() && (! $assignment->group_max || $myGroup->members->count() < $assignment->group_max))
                            <form method="POST" action="{{ route('assignment-groups.addMember', $myGroup) }}" class="d-flex gap-2 mobile-action-stack">
                                @csrf
                                <select name="user_id" class="form-select form-select-sm" required>
                                    <option value="">+ Tambah anggota…</option>
                                    @foreach ($groupmateCandidates as $cand)<option value="{{ $cand->id }}">{{ $cand->name }}</option>@endforeach
                                </select>
                                <button class="btn btn-sm"><i class="ti ti-user-plus me-1"></i>Tambah</button>
                            </form>
                        @endif
                    @else
                        <p class="text-secondary">Anda belum tergabung kelompok. Buat kelompok dan pilih anggota dari peserta kelas — cukup <strong>satu orang</strong> yang mengumpulkan untuk seluruh anggota.</p>
                        <form method="POST" action="{{ route('assignment-groups.store', $assignment) }}">
                            @csrf
                            <label class="form-label">Pilih anggota <span class="text-secondary">(Anda otomatis termasuk)</span></label>
                            <div class="row">
                                @forelse ($groupmateCandidates as $cand)
                                    <div class="col-md-6"><label class="form-check">
                                        <input type="checkbox" name="members[]" value="{{ $cand->id }}" class="form-check-input">
                                        <span class="form-check-label">{{ $cand->name }}</span>
                                    </label></div>
                                @empty
                                    <div class="col-12 text-secondary small">Belum ada peserta lain yang tersedia (semua sudah berkelompok). Anda tetap bisa membuat kelompok sendiri.</div>
                                @endforelse
                            </div>
                            <button class="btn btn-primary mt-2"><i class="ti ti-users-plus me-1"></i>Buat Kelompok</button>
                            @if ($assignment->group_max)<small class="form-hint d-block mt-1">Maksimal {{ $assignment->group_max }} anggota termasuk Anda.</small>@endif
                        </form>
                    @endif
                </div>
            </div>
        @endif
    </div>

    <div class="col-lg-5 order-lg-2">
        <div class="card">
            <div class="card-header"><h3 class="card-title">{{ $assignment->isGroup() ? 'Pengumpulan Kelompok' : 'Pengumpulan Anda' }}</h3></div>
            <div class="card-body">
            @if (! $submission)
                <div class="alert alert-secondary mb-3">
                    <div class="d-flex align-items-start gap-2">
                        <i class="ti ti-upload fs-2"></i>
                        <div>
                            <div class="fw-bold">Belum dikumpulkan</div>
                            <div class="small">
                                @if ($assignment->deadline)
                                    Batas pengumpulan {{ $assignment->deadline->translatedFormat('d M Y, H:i') }}
                                @else
                                    Tugas ini tidak memiliki deadline.
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @endif
            @if ($assignment->isGroup() && ! $myGroup)
                <div class="text-secondary text-center py-3">
                    <i class="ti ti-users-group" style="font-size:2rem"></i>
                    <div class="mt-2">Buat atau gabung kelompok dulu (panel di kiri) sebelum mengumpulkan tugas.</div>
                </div>
            @else
                @php($mode = $assignment->submission_mode)
                @if ($submission)
                    <div class="alert alert-{{ $submission->isLate() ? 'warning' : 'success' }} mb-3">
                        <div class="d-flex align-items-start gap-2">
                            <x-icon :name="$submission->isLate() ? 'warning' : 'circle-check'" :solid="! $submission->isLate()" :size="22" />
                            <div><div class="fw-bold">Tugas sudah dikumpulkan</div><div class="small">{{ $submission->isLate() ? 'Terlambat' : 'Tepat waktu' }} · {{ $submission->submitted_at?->translatedFormat('d M Y H:i') }}</div></div>
                        </div>
                        @if ($assignment->isGroup() && $submission->student)
                            <div class="text-secondary small mt-1"><i class="ti ti-upload me-1"></i>Diunggah oleh {{ $submission->student->id === auth()->id() ? 'Anda' : $submission->student->name }}</div>
                        @endif
                    </div>
                @endif

                @if ($submission && $submission->isGraded())
                    {{-- Sudah dinilai: tampilkan jawaban terkirim (baca saja) + nilai --}}
                    @if ($assignment->allowsText() && $submission->answer_text)
                        <div class="mb-3"><span class="text-secondary">Jawaban teks Anda</span>
                            <div class="border rounded p-2 mt-1 content-prose" style="white-space:pre-line">{{ $submission->answer_text }}</div>
                        </div>
                    @endif
                    @if ($submission->hasFiles())
                        <div class="btn-list mb-3">
                            @foreach ($submission->filePaths() as $slot => $path)
                                <a href="{{ route('submissions.download', [$submission, 'slot' => $slot]) }}" class="btn btn-sm"><i class="ti ti-download me-1"></i>Unduh berkas {{ $slot }}</a>
                            @endforeach
                        </div>
                    @endif
                    <hr>
                    <div class="mb-2"><span class="text-secondary">Nilai</span>
                        <div class="h1 mb-0 num score-text-{{ \App\Support\Grades::scoreColor($submission->score, (float) $assignment->max_score) }}">{{ \App\Support\Grades::num($submission->score) }} <small class="text-secondary fs-4">/ {{ $assignment->max_score }}</small></div>
                    </div>
                    @if ($submission->feedback)
                        <div class="mt-2"><span class="text-secondary">Feedback dosen</span>
                            <div class="alert alert-info mt-1 content-prose" style="white-space:pre-line">{{ $submission->feedback }}</div>
                        </div>
                    @endif
                @else
                    {{-- Belum dinilai (baru / sudah kumpul): form sesuai bentuk jawaban --}}
                    @if (! $submission && $assignment->isPastDeadline())
                        <div class="alert alert-warning mb-3">Deadline sudah lewat — pengumpulan akan ditandai <strong>terlambat</strong>.</div>
                    @elseif ($submission)
                        <div class="text-secondary mb-3">Menunggu penilaian dosen. Anda masih bisa memperbarui jawaban.</div>
                    @endif

                    <form method="POST" action="{{ route('submissions.store', $assignment) }}" enctype="multipart/form-data" data-warn-unsaved data-autosave="assignment-{{ $assignment->id }}"
                          x-data="{
                              filesInfo: [],
                              drag: false,
                              pick(fileList) {
                                  var arr = Array.from(fileList || []);
                                  if (arr.length > 2) {
                                      this.$refs.fileInput.value = '';
                                      this.filesInfo = [];
                                      alert('Maksimal dua berkas.');
                                      return;
                                  }
                                  var oversize = arr.find(f => f.size > 20 * 1024 * 1024);
                                  if (oversize) {
                                      this.$refs.fileInput.value = '';
                                      this.filesInfo = [];
                                      alert('Ukuran berkas ' + oversize.name + ' melebihi batas 20 MB.');
                                      return;
                                  }
                                  this.filesInfo = arr.map(f => ({
                                      name: f.name,
                                      size: f.size >= 1048576 ? (f.size / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(f.size / 1024)) + ' KB'
                                  }));
                              },
                              clearFiles() {
                                  if (this.$refs.fileInput) this.$refs.fileInput.value = '';
                                  this.filesInfo = [];
                              }
                          }" @if($submission) data-confirm="Perbarui pengumpulan ini? Berkas baru akan mengganti seluruh berkas yang sudah dikirim." @endif>
                        @csrf

                        @if ($assignment->allowsText())
                            <div class="mb-3">
                                <label class="form-label @if ($mode === 'text') required @endif">Jawaban Anda</label>
                                <textarea name="answer_text" rows="8"
                                          class="form-control @error('answer_text') is-invalid @enderror"
                                          placeholder="Tulis jawaban Anda di sini…"
                                          @if ($mode === 'text') required @endif>{{ old('answer_text', $submission->answer_text ?? '') }}</textarea>
                                @error('answer_text')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        @endif

                        @if ($assignment->allowsFile())
                            <div class="mb-3">
                                <label class="form-label @if ($mode === 'file' && ! $submission?->hasFiles()) required @endif">
                                    {{ $submission?->hasFiles() ? 'Ganti berkas' : 'Unggah berkas' }}
                                </label>
                                @if ($submission?->hasFiles())
                                    <div class="list-group mb-2">
                                        @foreach ($submission->filePaths() as $slot => $path)
                                            <a href="{{ route('submissions.download', [$submission, 'slot' => $slot]) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-2 py-2">
                                                <span class="avatar avatar-sm bg-blue-lt"><i class="ti ti-file-text"></i></span>
                                                <span class="flex-fill"><span class="d-block fw-bold">Berkas {{ $slot }}</span><span class="d-block text-secondary small">{{ strtoupper(pathinfo($path, PATHINFO_EXTENSION)) }} · ketuk untuk mengunduh</span></span>
                                                <i class="ti ti-download text-secondary"></i>
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                                <div class="lms-dropzone" :class="{ 'is-dragover': drag }" @dragover.prevent="drag = true" @dragleave.prevent="drag = false"
                                     @drop.prevent="drag = false; if ($event.dataTransfer && $event.dataTransfer.files && $event.dataTransfer.files.length) { const dt = new DataTransfer(); Array.from($event.dataTransfer.files).slice(0, 2).forEach(f => dt.items.add(f)); $refs.fileInput.files = dt.files; pick(dt.files); }">
                                    <input type="file" name="files[]" multiple x-ref="fileInput"
                                           accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.csv,.txt,.jpg,.jpeg,.png,.zip"
                                           class="lms-dropzone-input @error('files') is-invalid @enderror @error('files.*') is-invalid @enderror"
                                           @change="pick($event.target.files)"
                                           @if ($mode === 'file' && ! $submission?->hasFiles()) required @endif>
                                    <i class="ti ti-upload text-primary mb-1" style="font-size:1.5rem;"></i>
                                    <div class="fw-semibold small">Ketuk atau seret hingga 2 berkas ke sini</div>
                                    <div class="text-secondary" style="font-size:.74rem;">PDF, Word, PPT, Excel, CSV, TXT, JPG/PNG, ZIP · Maks 20 MB/berkas</div>
                                </div>
                                @error('files')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                @error('files.*')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                <div x-show="filesInfo.length" x-cloak class="bg-blue-lt rounded-3 p-2 mt-2">
                                    <div class="d-flex align-items-center justify-content-between mb-1">
                                        <span class="small fw-semibold">Berkas siap dikirim:</span>
                                        <button type="button" class="btn btn-sm btn-link p-0" @click="clearFiles()">Hapus pilihan</button>
                                    </div>
                                    <template x-for="(item, index) in filesInfo" :key="item.name + index">
                                        <div class="d-flex align-items-center gap-2 small">
                                            <i class="ti ti-file-check text-blue flex-shrink-0"></i>
                                            <span class="fw-bold text-truncate flex-fill" x-text="(index + 1) + '. ' + item.name"></span>
                                            <span class="text-secondary flex-shrink-0 num" x-text="item.size"></span>
                                        </div>
                                    </template>
                                </div>
                                @if ($submission?->hasFiles())
                                    <small class="form-hint">Kosongkan bila tidak ingin mengganti berkas yang sudah ada.</small>
                                @endif
                            </div>
                        @endif

                        @if ($mode === 'both')
                            <small class="form-hint mb-2 d-block">Isi jawaban teks atau unggah berkas — minimal salah satu.</small>
                        @endif

                        <div class="student-submit-bar">
                            <button class="btn btn-primary w-100 student-submit-action" data-loading="{{ $submission ? 'Menyimpan…' : 'Mengirim tugas…' }}">
                                <x-icon :name="$submission ? 'refresh' : 'upload'" class="me-1" />{{ $submission ? 'Perbarui Jawaban' : 'Kumpulkan Tugas' }}
                            </button>
                            <small class="form-hint d-block mt-1 text-center">Bisa diperbarui selama belum dinilai dosen.</small>
                        </div>
                    </form>

                    @if ($submission)
                        <form method="POST" action="{{ route('submissions.destroy', $submission) }}" class="mt-2"
                              data-confirm="Hapus pengumpulan Anda? Jawaban dan berkas akan dihapus, dan Anda bisa mengumpulkan ulang.">
                            @csrf @method('DELETE')
                            <button class="btn btn-outline-danger w-100"><i class="ti ti-trash me-1"></i>Hapus Pengumpulan</button>
                        </form>
                    @endif
                @endif
            @endif
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>@media(max-width:575.98px){body.student-mobile-ui .page-header{display:none;}}</style>
@endpush
