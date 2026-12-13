@if (! $assignment->course->isCompleted() && ($duplicateTargetCourses ?? collect())->isNotEmpty())
<div class="modal modal-blur fade" id="modal-duplicate-assignment" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST" action="{{ route('assignments.duplicate', $assignment) }}">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Salin {{ $assignment->isQuiz() ? 'Kuis' : 'Tugas' }} ke Kelas Lain</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="text-secondary small mb-3">
                    Menyalin <strong>{{ $assignment->title }}</strong> beserta
                    {{ $assignment->isQuiz() ? 'seluruh soalnya' : 'deskripsi, rubrik, dan berkas instruksinya' }} ke kelas lain.
                </p>
                <div class="mb-3">
                    <label class="form-label required" for="dup-assign-course">Kelas tujuan</label>
                    <select name="target_course_id" id="dup-assign-course" class="form-select" required>
                        @foreach ($duplicateTargetCourses as $tc)
                            <option value="{{ $tc->id }}" @selected($tc->id === $assignment->course_id)>
                                {{ $tc->name }}@if ($tc->class_name) ({{ $tc->class_name }})@endif · {{ $tc->code }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <label class="form-check">
                    <input type="checkbox" name="publish" value="1" class="form-check-input">
                    <span class="form-check-label">Langsung publikasikan ke mahasiswa</span>
                    <span class="form-hint d-block">Biarkan tidak dicentang untuk menyimpan sebagai Draft terlebih dahulu.</span>
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-link" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary" data-loading="Menyalin…"><i class="ti ti-copy me-1"></i>Salin Sekarang</button>
            </div>
        </form>
    </div>
</div>
@endif
