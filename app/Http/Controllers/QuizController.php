<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksCourseAccess;
use App\Models\Assignment;
use App\Models\Material;
use App\Models\QuizQuestion;
use App\Models\Submission;
use App\Services\AiGrader;
use App\Services\AiService;
use App\Services\Notifier;
use App\Support\Grades;
use App\Support\Monitoring;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class QuizController extends Controller
{
    use ChecksCourseAccess;

    /** Toleransi keterlambatan jaringan (detik) saat auto-submit kuis di akhir waktu. */
    private const QUIZ_GRACE_SECONDS = 60;

    // ---------- Dosen: kelola soal ----------

    public function questions(Request $request, Assignment $assignment): View
    {
        $this->ensureCourseOwner($request, $assignment->course);
        abort_unless($assignment->isInternalQuiz(), 404);

        $assignment->load('questions');

        // Materi PDF di kelas yang sama (untuk generate soal AI)
        $pdfMaterials = Material::whereHas('meeting', fn ($q) => $q->where('course_id', $assignment->course_id))
            ->where('type', 'file')
            ->where('path', 'like', '%.pdf')
            ->get(['id', 'title']);

        $aiEnabled = app(AiService::class)->isConfigured();

        return view('quizzes.questions', compact('assignment', 'pdfMaterials', 'aiEnabled'));
    }

    public function storeQuestion(Request $request, Assignment $assignment): RedirectResponse
    {
        $this->ensureCourseOwner($request, $assignment->course);
        abort_unless($assignment->isInternalQuiz(), 404);

        $data = $request->validate([
            'type' => ['required', 'in:pg,essay'],
            'question' => ['required', 'string'],
            'points' => ['required', 'integer', 'min:1', 'max:100'],
            'options' => ['required_if:type,pg', 'array'],
            'options.*' => ['nullable', 'string'],
            'correct_answer' => ['required_if:type,pg', 'nullable', 'string'],
            'grading_guide' => ['nullable', 'string', 'max:5000'],
        ]);

        $attributes = [
            'type' => $data['type'],
            'question' => $data['question'],
            'points' => $data['points'],
            'grading_guide' => $data['type'] === QuizQuestion::TYPE_ESSAY ? ($data['grading_guide'] ?? null) : null,
        ];

        if ($data['type'] === QuizQuestion::TYPE_PG) {
            // pertahankan key A,B,C,D; buang opsi kosong
            $options = array_filter($data['options'], fn ($o) => trim((string) $o) !== '');

            if (count($options) < 2 || ! array_key_exists($data['correct_answer'], $options)) {
                throw ValidationException::withMessages([
                    'options' => 'Isi minimal 2 opsi dan pastikan opsi jawaban benar terisi.',
                ]);
            }

            $attributes['options'] = $options;
            $attributes['correct_answer'] = $data['correct_answer'];
        }

        $assignment->questions()->create($attributes);

        return back()->with('status', 'Soal ditambahkan.');
    }

    public function updateQuestion(Request $request, QuizQuestion $question): RedirectResponse
    {
        $this->ensureCourseOwner($request, $question->assignment->course);
        abort_unless($question->assignment->isInternalQuiz(), 404);

        $data = $request->validate([
            'type' => ['required', 'in:pg,essay'],
            'question' => ['required', 'string'],
            'points' => ['required', 'integer', 'min:1', 'max:100'],
            'options' => ['required_if:type,pg', 'array'],
            'options.*' => ['nullable', 'string'],
            'correct_answer' => ['required_if:type,pg', 'nullable', 'string'],
            'grading_guide' => ['nullable', 'string', 'max:5000'],
        ]);

        $attributes = [
            'type' => $data['type'],
            'question' => $data['question'],
            'points' => $data['points'],
            'options' => null,
            'correct_answer' => null,
            'grading_guide' => $data['type'] === QuizQuestion::TYPE_ESSAY ? ($data['grading_guide'] ?? null) : null,
        ];

        if ($data['type'] === QuizQuestion::TYPE_PG) {
            $options = array_filter($data['options'], fn ($o) => trim((string) $o) !== '');
            if (count($options) < 2 || ! array_key_exists($data['correct_answer'], $options)) {
                throw ValidationException::withMessages([
                    'options' => 'Isi minimal 2 opsi dan pastikan opsi jawaban benar terisi.',
                ]);
            }
            $attributes['options'] = $options;
            $attributes['correct_answer'] = $data['correct_answer'];
        }

        $question->update($attributes);

        return back()->with('status', 'Soal diperbarui.');
    }

    public function duplicateQuestion(Request $request, QuizQuestion $question): RedirectResponse
    {
        $this->ensureCourseOwner($request, $question->assignment->course);
        abort_unless($question->assignment->isInternalQuiz(), 404);

        $question->assignment->questions()->create([
            'question' => $question->question,
            'type' => $question->type,
            'options' => $question->options,
            'correct_answer' => $question->correct_answer,
            'grading_guide' => $question->grading_guide,
            'points' => $question->points,
        ]);

        return back()->with('status', 'Soal berhasil diduplikat.');
    }

    public function destroyQuestion(Request $request, QuizQuestion $question): RedirectResponse
    {
        $this->ensureCourseOwner($request, $question->assignment->course);
        abort_unless($question->assignment->isInternalQuiz(), 404);
        $question->delete();

        return back()->with('status', 'Soal dihapus.');
    }

    /** Ekspor seluruh soal kuis sebagai berkas JSON (bank soal). */
    public function exportQuestions(Request $request, Assignment $assignment)
    {
        $this->ensureCourseOwner($request, $assignment->course);
        abort_unless($assignment->isInternalQuiz(), 404);

        $assignment->load('questions');

        $payload = [
            'quiz' => $assignment->title,
            'exported_at' => now()->toIso8601String(),
            'questions' => $assignment->questions->map(fn (QuizQuestion $q) => [
                'type' => $q->type,
                'question' => $q->question,
                'points' => $q->points,
                'options' => $q->options,
                'correct_answer' => $q->correct_answer,
                'grading_guide' => $q->grading_guide,
            ])->values(),
        ];

        $name = 'soal-'.Str::slug($assignment->title).'.json';

        return response()->json($payload, 200, [
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    /** Impor soal dari berkas JSON hasil ekspor (ditambahkan ke kuis ini). */
    public function importQuestions(Request $request, Assignment $assignment): RedirectResponse
    {
        $this->ensureCourseOwner($request, $assignment->course);
        abort_unless($assignment->isInternalQuiz(), 404);

        $request->validate(['file' => ['required', 'file', 'mimes:json,txt', 'max:1024']]);

        $json = json_decode(file_get_contents($request->file('file')->getRealPath()), true);
        $items = $json['questions'] ?? (is_array($json) ? $json : null);

        if (! is_array($items)) {
            return back()->with('error', 'Format berkas tidak valid — JSON soal tidak ditemukan.');
        }

        $created = 0;
        $skipped = 0;

        foreach ($items as $item) {
            if (! is_array($item)) {
                $skipped++;

                continue;
            }

            $type = ($item['type'] ?? 'pg') === 'essay' ? 'essay' : 'pg';
            $question = trim((string) ($item['question'] ?? ''));
            $points = max(1, (int) ($item['points'] ?? 1));

            if ($question === '') {
                $skipped++;

                continue;
            }

            $attr = [
                'type' => $type,
                'question' => $question,
                'points' => $points,
                'options' => null,
                'correct_answer' => null,
                'grading_guide' => $type === 'essay' ? (isset($item['grading_guide']) ? trim((string) $item['grading_guide']) ?: null : null) : null,
            ];

            if ($type === QuizQuestion::TYPE_PG) {
                $options = is_array($item['options'] ?? null)
                    ? array_filter($item['options'], fn ($o) => trim((string) $o) !== '')
                    : [];
                $correct = (string) ($item['correct_answer'] ?? '');

                if (count($options) < 2 || ! array_key_exists($correct, $options)) {
                    $skipped++;

                    continue;
                }
                $attr['options'] = $options;
                $attr['correct_answer'] = $correct;
            }

            $assignment->questions()->create($attr);
            $created++;
        }

        return back()->with('status', "Impor soal selesai: {$created} ditambahkan, {$skipped} dilewati.");
    }

    // ---------- Mahasiswa: kerjakan ----------

    public function take(Request $request, Assignment $assignment): View|RedirectResponse
    {
        $assignment->load(['course', 'questions']);
        $this->ensureCourseAccess($request, $assignment->course);
        $user = $request->user();
        abort_unless($user->isMahasiswa(), 403);
        abort_unless($assignment->isInternalQuiz() && $assignment->published, 404);
        abort_if($assignment->course->isCompleted(), 403, 'Kelas ini sudah selesai (read-only).');
        abort_if($assignment->questions->isEmpty(), 404, 'Kuis belum memiliki soal.');

        $submission = $assignment->submissionFor($user);

        // Sudah selesai → ke review
        if ($submission && $submission->submitted_at) {
            return redirect()->route('quizzes.review', $submission);
        }

        // Mulai attempt baru
        if (! $submission) {
            $submission = $assignment->submissions()->create([
                'user_id' => $user->id,
                'status' => $assignment->isPastDeadline() ? 'late' : 'ontime',
                'started_at' => now(),
            ]);
        }

        $endsAt = $assignment->duration_minutes && $submission->started_at
            ? $submission->started_at->copy()->addMinutes($assignment->duration_minutes)
            : null;

        if ($endsAt && now()->greaterThan($endsAt->copy()->addSeconds(self::QUIZ_GRACE_SECONDS))) {
            $this->finalizeExpiredQuiz($submission, $assignment, $endsAt);

            return redirect()->route('quizzes.review', $submission)
                ->with('error', 'Waktu pengerjaan kuis telah habis.');
        }

        return view('quizzes.take', compact('assignment', 'submission', 'endsAt'));
    }

    public function submit(Request $request, Assignment $assignment): RedirectResponse
    {
        $assignment->load(['course', 'questions']);
        $this->ensureCourseAccess($request, $assignment->course);
        $user = $request->user();
        abort_unless($user->isMahasiswa(), 403);
        abort_unless($assignment->isInternalQuiz() && $assignment->published, 404);
        abort_if($assignment->course->isCompleted(), 403, 'Kelas ini sudah selesai (read-only).');

        $data = $request->validate([
            'answers' => ['nullable', 'array'],
            'answers.*' => ['nullable', 'string', 'max:20000'],
        ]);
        $answers = $data['answers'] ?? []; // [question_id => value]

        $expired = \Illuminate\Support\Facades\DB::transaction(function () use ($assignment, $user, $answers): bool {
            $submission = $assignment->submissionFor($user);
            abort_if(! $submission, 404);
            $submission = Submission::whereKey($submission->id)->lockForUpdate()->firstOrFail();
            abort_if($submission->submitted_at !== null, 403, 'Kuis sudah dikumpulkan.');

            $endsAt = $assignment->duration_minutes && $submission->started_at
                ? $submission->started_at->copy()->addMinutes($assignment->duration_minutes)
                : null;

            if ($endsAt && now()->greaterThan($endsAt->copy()->addSeconds(self::QUIZ_GRACE_SECONDS))) {
                $this->finalizeExpiredQuiz($submission, $assignment, $endsAt);

                return true;
            }

            foreach ($assignment->questions as $q) {
                $value = $answers[$q->id] ?? null;
                $score = null;

                if ($q->isPg()) {
                    $score = ($value !== null && $value === $q->correct_answer) ? $q->points : 0;
                }

                $submission->answers()->updateOrCreate(
                    ['quiz_question_id' => $q->id],
                    ['answer' => $value, 'score' => $score],
                );
            }

            $submission->update(['submitted_at' => now()]);
            $this->recalculateScore($submission->fresh('answers'), $assignment);

            return false;
        });

        $submission = $assignment->submissionFor($user);

        if ($expired) {
            return redirect()->route('quizzes.review', $submission)
                ->with('error', 'Waktu pengerjaan kuis telah habis. Jawaban yang dikirim melewati batas waktu tidak dapat diproses.');
        }

        return redirect()->route('quizzes.review', $submission)
            ->with('status', 'Kuis berhasil dikumpulkan.');
    }

    /** Tutup paksa pengerjaan kuis yang telah melewati batas durasi (termasuk grace period). */
    private function finalizeExpiredQuiz(Submission $submission, Assignment $assignment, \Illuminate\Support\Carbon $endsAt): void
    {
        foreach ($assignment->questions as $q) {
            $submission->answers()->firstOrCreate(
                ['quiz_question_id' => $q->id],
                ['answer' => null, 'score' => $q->isPg() ? 0 : null],
            );
        }

        $submission->update([
            'submitted_at' => $endsAt,
            'status' => 'late',
        ]);

        $this->recalculateScore($submission->fresh('answers'), $assignment);
    }

    public function review(Request $request, Submission $submission): View
    {
        $submission->load(['assignment.course', 'assignment.questions', 'answers']);
        $assignment = $submission->assignment;
        abort_unless($assignment->isInternalQuiz(), 404);

        $user = $request->user();
        $isOwnerStudent = $submission->user_id === $user->id;
        $isDosen = $user->isDosen() && $assignment->course->user_id === $user->id;
        // Admin pemantau melihat tampilan dosen (tanpa bisa menilai).
        $isDosen = $isDosen || (! $isOwnerStudent && Monitoring::allows($request, $assignment->course));
        abort_unless($isOwnerStudent || $isDosen, 403);

        if (! $isDosen) {
            abort_unless($assignment->published, 404);
            abort_if(is_null($submission->submitted_at), 403, 'Kuis belum dikumpulkan.');
        }

        $answers = $submission->answers->keyBy('quiz_question_id');
        $aiEnabled = $isDosen && ! Monitoring::active($request) && app(AiGrader::class)->isAvailable();

        return view('quizzes.review', compact('submission', 'assignment', 'answers', 'isDosen', 'aiEnabled'));
    }

    /** Dosen menilai jawaban esai. */
    public function gradeEssays(Request $request, Submission $submission): RedirectResponse
    {
        $submission->load(['assignment.course', 'assignment.questions', 'answers.question']);
        $this->ensureCourseOwner($request, $submission->assignment->course);
        abort_unless($submission->assignment->isInternalQuiz(), 404);

        $data = $request->validate([
            'scores' => ['required', 'array'],
            'scores.*' => ['nullable', 'numeric', 'min:0'],
        ]);
        $scores = $data['scores']; // [answer_id => score]

        \Illuminate\Support\Facades\DB::transaction(function () use ($submission, $scores): void {
            foreach ($submission->answers as $answer) {
                if (! $answer->question || $answer->question->isPg()) {
                    continue;
                }
                if (array_key_exists($answer->id, $scores) && $scores[$answer->id] !== null && $scores[$answer->id] !== '') {
                    $max = (float) $answer->question->points;
                    $clamped = round(max(0.0, min((float) $scores[$answer->id], $max)), 2);
                    $answer->update(['score' => $clamped]);
                }
            }

            $this->recalculateScore($submission->fresh('answers'), $submission->assignment);
        });

        return back()->with('status', 'Nilai esai tersimpan.');
    }

    /** Simpan nilai peserta untuk kuis yang dikerjakan di platform eksternal. */
    public function saveExternalScores(Request $request, Assignment $assignment): RedirectResponse
    {
        $assignment->load('course');
        $this->ensureCourseOwner($request, $assignment->course);
        abort_unless($assignment->isExternalQuiz(), 404);

        $data = $request->validate([
            'scores' => ['nullable', 'array'],
            'scores.*' => ['nullable', 'numeric', 'min:0', 'max:'.$assignment->max_score],
        ], [
            'scores.*.max' => 'Nilai tidak boleh melebihi nilai maksimal kuis ('.$assignment->max_score.').',
        ]);

        $students = $assignment->course->students()->get()->keyBy('id');
        $existingSubmissions = $assignment->submissions()->get()->keyBy('user_id');
        $notifications = [];

        \Illuminate\Support\Facades\DB::transaction(function () use ($assignment, $data, $students, $existingSubmissions, &$notifications): void {
            foreach (($data['scores'] ?? []) as $userId => $value) {
                $userId = (int) $userId;
                $student = $students->get($userId);
                if (! $student) {
                    continue;
                }

                if ($value === null || $value === '') {
                    if ($existing = $existingSubmissions->get($userId)) {
                        $existing->delete();
                    }

                    continue;
                }

                $submission = $existingSubmissions->get($userId)
                    ?? $assignment->submissions()->make(['user_id' => $userId]);
                $oldScore = $submission->exists ? (float) $submission->score : null;
                $newScore = (float) $value;
                $submission->fill([
                    'score' => $newScore,
                    'status' => 'ontime',
                    'submitted_at' => $submission->submitted_at ?? now(),
                ])->save();

                if ($oldScore === null || $oldScore !== $newScore) {
                    $notifications[] = $student;
                }
            }
        });

        foreach ($notifications as $student) {
            $newScore = (float) ($data['scores'][$student->id] ?? 0);
            Notifier::toUser(
                $student,
                'grade',
                'Nilai kuis tersedia',
                $assignment->title.' telah dinilai: '.Grades::num($newScore),
                route('assignments.show', $assignment),
            );
        }

        return back()->with('status', 'Nilai kuis eksternal tersimpan.');
    }

    /** Hitung skor akhir submission = (poin diperoleh / total poin) * max_score. */
    private function recalculateScore(Submission $submission, Assignment $assignment): void
    {
        $total = $assignment->totalPoints();
        if ($total <= 0) {
            return;
        }

        // Jika masih ada jawaban yang belum dinilai (esai) → biarkan null
        $hasUngraded = $submission->answers->contains(fn ($a) => is_null($a->score));
        if ($hasUngraded) {
            $submission->update(['score' => null]);

            return;
        }

        $earned = (float) $submission->answers->sum(fn ($a) => (float) $a->score);
        $final = round($earned / $total * $assignment->max_score, 2);

        $submission->update(['score' => $final]);
    }
}
