<div class="row">
    <div class="col-md-8 mb-3">
        <label class="form-label required">Nama Mata Kuliah</label>
        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
               value="{{ old('name', $course->name ?? '') }}" placeholder="Manajemen Keuangan" required>
        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-4 mb-3">
        <label class="form-label required">Kode MK</label>
        <input type="text" name="code" class="form-control @error('code') is-invalid @enderror"
               value="{{ old('code', $course->code ?? '') }}" placeholder="MKU101" required>
        @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-12 mb-3">
        <label class="form-label">Kelas / Rombel <span class="text-secondary">(opsional)</span></label>
        <input type="text" name="class_name" class="form-control @error('class_name') is-invalid @enderror"
               value="{{ old('class_name', $course->class_name ?? '') }}" placeholder="Kelas A / Reguler Pagi">
        <small class="form-hint">Untuk membedakan beberapa kelas paralel pada mata kuliah yang sama.</small>
        @error('class_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label required">Semester</label>
        <select name="semester" class="form-select @error('semester') is-invalid @enderror" required>
            @foreach (['Ganjil', 'Genap', 'Antara'] as $sem)
                <option value="{{ $sem }}" @selected(old('semester', $course->semester ?? \App\Models\Setting::get('semester', 'Ganjil')) === $sem)>{{ $sem }}</option>
            @endforeach
        </select>
        @error('semester')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label required">Tahun Ajaran</label>
        <input type="number" name="year" class="form-control @error('year') is-invalid @enderror"
               value="{{ old('year', $course->year ?? \App\Models\Setting::get('academic_year', date('Y'))) }}" min="2000" max="2100" required>
        @error('year')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label required">Jenis Pertemuan Default</label>
        <select name="default_meeting_type" class="form-select @error('default_meeting_type') is-invalid @enderror">
            <?php $dmt = old('default_meeting_type', $course->default_meeting_type ?? 'tatap_muka'); ?>
            <option value="tatap_muka" @selected($dmt === 'tatap_muka')>Tatap Muka (jadwal, lokasi, presensi)</option>
            <option value="mandiri" @selected($dmt === 'mandiri')>Mandiri / Full LMS (swa-presensi)</option>
        </select>
        <small class="form-hint">Dipakai otomatis saat menambah pertemuan baru. Tiap pertemuan tetap bisa diubah sendiri.</small>
        @error('default_meeting_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label required" for="target_meetings">Jumlah Pertemuan Keseluruhan</label>
        <input type="number" name="target_meetings" id="target_meetings" class="form-control @error('target_meetings') is-invalid @enderror"
               value="{{ old('target_meetings', isset($course) ? $course->targetMeetings() : \App\Models\Course::DEFAULT_TARGET_MEETINGS) }}" min="1" max="64" required>
        <small class="form-hint">Target total pertemuan untuk menyelesaikan kelas (default 16; bisa diubah mis. 8, 12, atau 14).</small>
        @error('target_meetings')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>

@php
    $syl = $course->syllabus ?? null;
    $hasSyllabus = filled(old('syllabus.cpl', $syl->cpl ?? ''))
        || filled(old('syllabus.cpmk', $syl->cpmk ?? ''))
        || filled(old('syllabus.sub_cpmk', $syl->sub_cpmk ?? ''))
        || filled(old('syllabus.description', $syl->description ?? ''))
        || filled(old('syllabus.references', $syl->references ?? ''));
@endphp
<details class="border rounded-3 p-3 mt-2" @if ($hasSyllabus) open @endif>
    <summary class="d-flex align-items-center justify-content-between fw-semibold" style="cursor:pointer;list-style:none;">
        <div>
            <div>RPS — Rencana Pembelajaran Semester <span class="badge bg-secondary-lt ms-1">Opsional</span></div>
            <div class="text-secondary small fw-normal mt-1">CPL, CPMK, Sub-CPMK, deskripsi, dan referensi. Bisa dilengkapi nanti dari tab RPS.</div>
        </div>
        <i class="ti ti-chevron-down text-secondary ms-2"></i>
    </summary>
    <div class="pt-3 mt-3 border-top">
        <x-numbered-list name="syllabus[cpl]" label="CPL — Capaian Pembelajaran Lulusan"
            :value="old('syllabus.cpl', $syl->cpl ?? '')" placeholder="Satu CPL per baris" />
        <x-numbered-list name="syllabus[cpmk]" label="CPMK — Capaian Pembelajaran Mata Kuliah"
            :value="old('syllabus.cpmk', $syl->cpmk ?? '')" placeholder="Satu CPMK per baris" />
        <x-numbered-list name="syllabus[sub_cpmk]" label="Sub-CPMK"
            :value="old('syllabus.sub_cpmk', $syl->sub_cpmk ?? '')" placeholder="Satu Sub-CPMK per baris" />
        <div class="mb-3">
            <label class="form-label">Deskripsi Mata Kuliah</label>
            <textarea name="syllabus[description]" class="form-control" rows="3" placeholder="Gambaran umum mata kuliah">{{ old('syllabus.description', $syl->description ?? '') }}</textarea>
        </div>
        <x-numbered-list name="syllabus[references]" label="Referensi / Pustaka"
            :value="old('syllabus.references', $syl->references ?? '')" placeholder="Satu referensi per baris (buku, jurnal, dll.)" />
    </div>
</details>
