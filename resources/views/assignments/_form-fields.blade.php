@php($isCreate = $isCreate ?? false)
<input type="hidden" name="type" value="{{ $type }}">

<div class="row g-3 align-items-start" x-data="{ deliveryMode: '{{ old('delivery_mode', $assignment->delivery_mode ?? \App\Models\Assignment::DELIVERY_INTERNAL) }}' }">
    {{-- Kolom Kiri: Konten Utama --}}
    <div class="col-lg-8 d-flex flex-column gap-3">
        <div class="card">
            <div class="card-header"><h3 class="card-title mb-0">Informasi {{ $type === 'kuis' ? 'Kuis' : 'Tugas' }}</h3></div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label required">Judul</label>
                    <input type="text" name="title" class="form-control @error('title') is-invalid @enderror"
                           value="{{ old('title', $assignment->title ?? '') }}" placeholder="{{ $type === 'kuis' ? 'Mis. Kuis Pertemuan 3' : 'Mis. Studi Kasus Manajemen Risiko' }}" required>
                    @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                @if ($type === 'kuis')
                    <div class="mb-3">
                        <label class="form-label required">Metode Kuis</label>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-selectgroup-item w-100">
                                    <input type="radio" name="delivery_mode" value="internal" class="form-selectgroup-input"
                                           x-model="deliveryMode" @checked(old('delivery_mode', $assignment->delivery_mode ?? 'internal') === 'internal')>
                                    <span class="form-selectgroup-label d-flex align-items-start gap-2 h-100">
                                        <i class="ti ti-device-laptop fs-2 text-primary"></i>
                                        <span><strong class="d-block">Di LMS</strong><span class="small text-secondary">Soal dan pengerjaan dikelola di sini.</span></span>
                                    </span>
                                </label>
                            </div>
                            <div class="col-md-6">
                                <label class="form-selectgroup-item w-100">
                                    <input type="radio" name="delivery_mode" value="external" class="form-selectgroup-input"
                                           x-model="deliveryMode" @checked(old('delivery_mode', $assignment->delivery_mode ?? 'internal') === 'external')>
                                    <span class="form-selectgroup-label d-flex align-items-start gap-2 h-100">
                                        <i class="ti ti-external-link fs-2 text-purple"></i>
                                        <span><strong class="d-block">Platform eksternal</strong><span class="small text-secondary">Wayground, Google Forms, atau platform lain.</span></span>
                                    </span>
                                </label>
                            </div>
                        </div>
                        @error('delivery_mode')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-3" x-show="deliveryMode === 'external'" x-cloak>
                        <label class="form-label required">Tautan Kuis</label>
                        <input type="url" name="external_url" class="form-control @error('external_url') is-invalid @enderror"
                               value="{{ old('external_url', $assignment->external_url ?? '') }}" placeholder="https://wayground.com/..."
                               :required="deliveryMode === 'external'">
                        @error('external_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <small class="form-hint">Mahasiswa akan membuka kuis melalui tautan ini. Nilainya diinput dosen setelah kuis selesai.</small>
                    </div>
                @endif

                <div class="mb-3">
                    <label class="form-label">Instruksi / Deskripsi</label>
                    <textarea name="description" class="form-control @error('description') is-invalid @enderror" rows="5" placeholder="Jelaskan langkah pengerjaan, format, atau ketentuan penilaian…">{{ old('description', $assignment->description ?? '') }}</textarea>
                    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                @if ($type !== 'kuis')
                    <div class="mb-3" x-data="{ fileName: '' }">
                        <label for="instruction-file" class="form-label">Lampiran Instruksi <span class="text-secondary">(opsional)</span></label>
                        @if(isset($assignment) && $assignment->hasInstructionFile())
                            <div class="list-group mb-2">
                                <a href="{{ route('assignments.instruction.download', $assignment) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-2 py-2">
                                    <span class="avatar avatar-sm bg-blue-lt"><i class="ti ti-file-download" aria-hidden="true"></i></span>
                                    <span class="flex-fill min-w-0">
                                        <span class="d-block fw-semibold text-truncate">{{ $assignment->instruction_file_name }}</span>
                                        <span class="d-block text-secondary small">{{ $assignment->instructionFileSizeLabel() ?: 'Berkas instruksi' }} · ketuk untuk mengunduh</span>
                                    </span>
                                    <i class="ti ti-download text-secondary" aria-hidden="true"></i>
                                </a>
                            </div>
                            <label class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="remove_instruction_file" value="1" @checked(old('remove_instruction_file'))>
                                <span class="form-check-label">Hapus lampiran saat disimpan</span>
                            </label>
                        @endif
                        <div class="lms-dropzone">
                            <input id="instruction-file" type="file" name="instruction_file"
                                   accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.csv,.txt,.jpg,.jpeg,.png,.zip"
                                   class="lms-dropzone-input @error('instruction_file') is-invalid @enderror"
                                   @change="fileName = $event.target.files[0]?.name || ''">
                            <i class="ti ti-upload text-primary mb-1" style="font-size:1.35rem;"></i>
                            <div class="fw-semibold small" x-text="fileName || 'Klik atau seret berkas instruksi ke sini'"></div>
                            <div class="text-secondary" style="font-size:.74rem;">PDF, Office, CSV, TXT, JPG/PNG, atau ZIP · Maks 20 MB</div>
                        </div>
                        @error('instruction_file')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                @endif

                <?php $hasGuide = filled(old('grading_guide', $assignment->grading_guide ?? '')); ?>
                <details class="border rounded-3 p-3" x-show="deliveryMode !== 'external'" @if ($hasGuide) open @endif>
                    <summary class="d-flex align-items-center justify-content-between fw-semibold" style="cursor:pointer;list-style:none;">
                        <div>
                            <div><i class="ti ti-sparkles me-1 text-primary"></i>Pedoman Penilaian / Kunci Jawaban AI <span class="badge bg-secondary-lt ms-1">Rahasia Dosen</span></div>
                            <div class="text-secondary small fw-normal mt-1">Acuan poin penting atau kunci jawaban untuk asisten penilaian AI. Tidak pernah ditampilkan ke mahasiswa.</div>
                        </div>
                        <i class="ti ti-chevron-down text-secondary ms-2"></i>
                    </summary>
                    <div class="pt-3 mt-2 border-top">
                        <textarea name="grading_guide" class="form-control @error('grading_guide') is-invalid @enderror" rows="4"
                                  placeholder="Contoh: 1) Menjelaskan definisi rasio likuiditas (30 poin), 2) Menghitung Current Ratio dengan tepat = 1,85 (40 poin), 3) Memberi kesimpulan kelayakan kredit (30 poin).">{{ old('grading_guide', $assignment->grading_guide ?? '') }}</textarea>
                        @error('grading_guide')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </details>
            </div>
        </div>

        @if ($type !== 'kuis' && $isCreate)
            <div class="card" x-data="{
                rows: @js(array_values(old('rubric_criteria', []))),
                total() { return this.rows.reduce((s, r) => s + (parseFloat(r.max_points) || 0), 0); }
            }">
                <div class="card-header d-flex align-items-center">
                    <div>
                        <h3 class="card-title mb-0">Rubrik Penilaian <span class="badge bg-secondary-lt ms-1">Opsional</span></h3>
                        <div class="text-secondary small">Susun kriteria skor langsung di sini (atau kosongkan untuk nilai tunggal).</div>
                    </div>
                    <button type="button" class="btn btn-sm ms-auto" @click="rows.push({ name: '', max_points: '' })">
                        <i class="ti ti-plus me-1"></i>Tambah Kriteria
                    </button>
                </div>
                <div class="card-body" x-show="rows.length > 0" x-cloak>
                    <div class="vstack gap-2">
                        <template x-for="(row, idx) in rows" :key="idx">
                            <div class="row g-2 align-items-center">
                                <div class="col-7">
                                    <input type="text" :name="'rubric_criteria[' + idx + '][name]'" x-model="row.name" class="form-control form-control-sm" placeholder="Nama kriteria (mis. Analisis)">
                                </div>
                                <div class="col-3">
                                    <input type="number" step="0.5" min="0.5" max="1000" :name="'rubric_criteria[' + idx + '][max_points]'" x-model="row.max_points" class="form-control form-control-sm" placeholder="Poin">
                                </div>
                                <div class="col-2 text-end">
                                    <button type="button" class="btn btn-sm btn-ghost-danger" @click="rows.splice(idx, 1)" aria-label="Hapus baris"><i class="ti ti-trash"></i></button>
                                </div>
                            </div>
                        </template>
                    </div>
                    <div class="small text-secondary mt-2 text-end">
                        Total poin rubrik: <strong class="num" x-text="total()"></strong>
                    </div>
                </div>
            </div>
        @endif
    </div>

    {{-- Kolom Kanan: Pengaturan Pengumpulan & Nilai --}}
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h3 class="card-title mb-0">Pengaturan</h3></div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label required">Pertemuan</label>
                    <select name="meeting_id" class="form-select @error('meeting_id') is-invalid @enderror" required>
                        <option value="">— Pilih pertemuan —</option>
                        @foreach ($meetings as $m)
                            <option value="{{ $m->id }}" @selected(old('meeting_id', $assignment->meeting_id ?? ($meetingId ?? '')) == $m->id)>
                                P{{ $m->number }} — {{ $m->topic }}
                            </option>
                        @endforeach
                    </select>
                    @error('meeting_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="mb-3" x-data="{
                    setPreset(days) {
                        var d = new Date();
                        d.setDate(d.getDate() + days);
                        var pad = n => String(n).padStart(2, '0');
                        var val = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T23:59';
                        this.$refs.deadlineInput.value = val;
                    }
                }">
                    <label class="form-label">Deadline</label>
                    <input type="datetime-local" name="deadline" x-ref="deadlineInput"
                           class="form-control @error('deadline') is-invalid @enderror"
                           value="{{ old('deadline', isset($assignment->deadline) ? $assignment->deadline->format('Y-m-d\TH:i') : '') }}">
                    @error('deadline')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="d-flex flex-wrap gap-1 mt-2">
                        <button type="button" class="quick-feedback-chip" @click="setPreset(1)">Besok 23:59</button>
                        <button type="button" class="quick-feedback-chip" @click="setPreset(3)">+3 Hari</button>
                        <button type="button" class="quick-feedback-chip" @click="setPreset(7)">+7 Hari</button>
                    </div>
                </div>

                @if ($type !== 'kuis')
                    <div class="mb-3">
                        <label class="form-label required">Bentuk Jawaban</label>
                        <div class="row g-1">
                            @php($currentSubMode = old('submission_mode', $assignment->submission_mode ?? 'file'))
                            @foreach (\App\Models\Assignment::SUBMISSION_MODES as $key => $label)
                                <div class="col-4">
                                    <label class="form-selectgroup-item w-100">
                                        <input type="radio" name="submission_mode" value="{{ $key }}" class="form-selectgroup-input" @checked($currentSubMode === $key)>
                                        <span class="form-selectgroup-label text-center small py-2 px-1 d-block">{{ $label }}</span>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                        @error('submission_mode')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-3" x-data="{ mode: '{{ old('mode', $assignment->mode ?? 'individu') }}' }">
                        <label class="form-label required">Bentuk Tugas</label>
                        <select name="mode" class="form-select" x-model="mode">
                            <option value="individu">Individu</option>
                            <option value="kelompok">Kelompok</option>
                        </select>
                        <div class="mt-2" x-show="mode === 'kelompok'" x-cloak>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text">Maks</span>
                                <input type="number" name="group_max" class="form-control @error('group_max') is-invalid @enderror" min="2" max="20"
                                       value="{{ old('group_max', $assignment->group_max ?? 5) }}" placeholder="anggota">
                                <span class="input-group-text">anggota</span>
                            </div>
                            @error('group_max')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>
                @endif

                <div class="row g-2">
                    <div class="col-6 mb-3">
                        <label class="form-label required">Nilai Maksimal</label>
                        <input type="number" name="max_score" class="form-control @error('max_score') is-invalid @enderror"
                               value="{{ old('max_score', $assignment->max_score ?? 100) }}" min="1" max="1000" required>
                        @error('max_score')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    @if ($type === 'kuis')
                        <div class="col-6 mb-3" x-show="deliveryMode === 'internal'" x-cloak>
                            <label class="form-label">Durasi (menit)</label>
                            <input type="number" name="duration_minutes" class="form-control @error('duration_minutes') is-invalid @enderror"
                                   value="{{ old('duration_minutes', $assignment->duration_minutes ?? '') }}" min="1" max="600"
                                   placeholder="∞">
                            @error('duration_minutes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    @endif
                </div>

                <div>
                    <label class="form-label">Komponen Nilai</label>
                    <select name="grade_component_id" class="form-select @error('grade_component_id') is-invalid @enderror">
                        <option value="">— Tidak dikaitkan —</option>
                        @foreach ($components as $c)
                            <option value="{{ $c->id }}" @selected(old('grade_component_id', $assignment->grade_component_id ?? ($defaultComponentId ?? '')) == $c->id)>
                                {{ $c->name }} ({{ $c->weight }}%)
                            </option>
                        @endforeach
                    </select>
                    @error('grade_component_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <small class="form-hint">Kaitkan agar nilai masuk ke rekap otomatis.</small>
                </div>

                @if (! $isCreate && isset($assignment))
                    <div class="mt-3 pt-3 border-top">
                        <label class="form-check form-switch m-0">
                            <input type="hidden" name="published" value="0">
                            <input type="checkbox" name="published" value="1" class="form-check-input" @checked(old('published', $assignment->published))>
                            <span class="form-check-label fw-semibold">Terbitkan ke mahasiswa</span>
                        </label>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
