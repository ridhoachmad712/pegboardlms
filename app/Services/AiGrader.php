<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\QuizQuestion;
use App\Models\RubricScore;
use App\Models\Submission;
use App\Support\DocumentTextExtractor;
use App\Support\Grades;
use RuntimeException;

/**
 * Orkestrator penilaian tugas & esai kuis menggunakan AI (mode draf asisten maupun simpan massal).
 */
class AiGrader
{
    public function __construct(private AiService $ai) {}

    public function isAvailable(): bool
    {
        return (bool) config('demo.enabled') || $this->ai->isConfigured();
    }

    /**
     * Hasilkan saran nilai/rubrik + feedback untuk satu pengumpulan tugas (tanpa menyimpan ke DB).
     *
     * @return array{score: float, rubric: array<int, float>, feedback: string, warnings: list<string>}
     */
    public function suggestForSubmission(Submission $submission, ?string $instructionText = null): array
    {
        $submission->loadMissing(['assignment.course', 'assignment.rubricCriteria']);
        $assignment = $submission->assignment;
        $criteria = $assignment->rubricCriteria
            ->map(fn ($c) => ['id' => (int) $c->id, 'name' => (string) $c->name, 'max_points' => (float) $c->max_points])
            ->values()
            ->all();

        $extracted = DocumentTextExtractor::extractSubmission($submission);
        $warnings = [];
        if (! empty($extracted['unreadable'])) {
            $warnings[] = 'Sebagian berkas tidak dapat diekstrak teksnya secara otomatis: '.implode(', ', $extracted['unreadable']).'. Periksa berkas tersebut secara manual.';
        }

        $isLate = $submission->isLate()
            || ($assignment->deadline !== null && $submission->submitted_at !== null && $submission->submitted_at->gt($assignment->deadline));

        if (config('demo.enabled')) {
            return $this->demoSubmissionSuggestion($assignment, $criteria, $warnings, $isLate);
        }

        if (! $this->ai->isConfigured()) {
            throw new RuntimeException('Fitur AI belum aktif. Atur provider & API key di Pengaturan → Integrasi AI.');
        }

        if ($extracted['text'] === '' && empty($extracted['attachments'])) {
            throw new RuntimeException(
                ! empty($extracted['unreadable'])
                    ? 'Berkas tidak dapat dibaca otomatis ('.implode('; ', $extracted['unreadable']).').'
                    : 'Pengumpulan ini tidak memiliki teks atau berkas yang dapat dinilai.'
            );
        }

        $result = $this->ai->gradeSubmission([
            'course' => $assignment->course->name,
            'title' => $assignment->title,
            'description' => $assignment->description,
            'instruction_text' => $instructionText ?? DocumentTextExtractor::extractAssignmentInstruction($assignment),
            'grading_guide' => $assignment->grading_guide,
            'max_score' => (float) $assignment->max_score,
            'is_late' => $isLate,
            'criteria' => $criteria,
            'submission_text' => $extracted['text'],
            'attachments' => $extracted['attachments'],
        ]);

        return [
            'score' => $result['score'],
            'rubric' => $result['rubric'],
            'feedback' => $result['feedback'],
            'warnings' => $warnings,
        ];
    }

    /**
     * Nilai satu pengumpulan tugas menggunakan AI lalu langsung simpan ke DB & kirim notifikasi.
     *
     * @return array{score: float, warnings: list<string>}
     */
    public function gradeAndSaveSubmission(Submission $submission, ?string $instructionText = null): array
    {
        $suggestion = $this->suggestForSubmission($submission, $instructionText);
        $assignment = $submission->assignment;

        $feedback = $suggestion['feedback'];
        if (! empty($suggestion['warnings'])) {
            $feedback .= "\n\n[Catatan: ".implode(' ', $suggestion['warnings']).']';
        }

        if (! empty($suggestion['rubric'])) {
            foreach ($assignment->rubricCriteria as $crit) {
                $pts = max(0.0, min((float) ($suggestion['rubric'][$crit->id] ?? 0), (float) $crit->max_points));
                RubricScore::updateOrCreate(
                    ['submission_id' => $submission->id, 'rubric_criterion_id' => $crit->id],
                    ['points' => $pts],
                );
            }
        }

        $submission->update([
            'score' => $suggestion['score'],
            'feedback' => $feedback,
        ]);

        $recipients = $assignment->isGroup() && $submission->assignment_group_id
            ? $submission->group()->first()?->members()->pluck('users.id')->all() ?? []
            : [$submission->user_id];

        foreach ($recipients as $uid) {
            Notifier::toUser(
                $uid,
                'grade',
                'Nilai tugas tersedia',
                $assignment->title.' telah dinilai: '.Grades::num($submission->score),
                route('assignments.show', $assignment),
            );
        }

        return [
            'score' => $suggestion['score'],
            'warnings' => $suggestion['warnings'],
        ];
    }

    /**
     * Hasilkan saran skor & komentar singkat untuk seluruh soal esai pada satu pengerjaan kuis.
     *
     * @return array{scores: array<int, float>, comments: array<int, string>}
     */
    public function suggestForQuizEssays(Submission $submission, bool $onlyUngraded = false): array
    {
        $submission->loadMissing(['assignment.course', 'assignment.questions', 'answers']);
        $assignment = $submission->assignment;
        $questions = $assignment->questions->keyBy('id');

        $scores = [];
        $comments = [];
        $toEvaluate = [];

        foreach ($submission->answers as $ans) {
            $q = $questions->get($ans->quiz_question_id);
            if (! $q || $q->type !== QuizQuestion::TYPE_ESSAY) {
                continue;
            }
            if ($onlyUngraded && ! is_null($ans->score)) {
                continue;
            }

            $studentText = trim((string) ($ans->answer ?? ''));
            if ($studentText === '') {
                $scores[$ans->id] = 0.0;
                $comments[$ans->id] = 'Jawaban kosong.';

                continue;
            }

            $toEvaluate[] = [
                'answer_id' => (int) $ans->id,
                'question' => (string) $q->question,
                'max_points' => (float) $q->points,
                'grading_guide' => $q->grading_guide,
                'student_answer' => $studentText,
            ];
        }

        if (empty($toEvaluate)) {
            return compact('scores', 'comments');
        }

        if (config('demo.enabled')) {
            foreach ($toEvaluate as $item) {
                $aid = $item['answer_id'];
                $scores[$aid] = round($item['max_points'] * 0.8, 2);
                $comments[$aid] = 'Contoh evaluasi mode demo: konsep utama sudah dijawab dengan cukup baik.';
            }

            return compact('scores', 'comments');
        }

        if (! $this->ai->isConfigured()) {
            throw new RuntimeException('Fitur AI belum aktif. Atur provider & API key di Pengaturan → Integrasi AI.');
        }

        $aiResult = $this->ai->gradeQuizEssays([
            'course' => $assignment->course->name,
            'quiz_title' => $assignment->title,
            'grading_guide' => $assignment->grading_guide,
            'items' => $toEvaluate,
        ]);

        foreach ($aiResult['scores'] as $aid => $val) {
            $scores[(int) $aid] = $val;
        }
        foreach ($aiResult['comments'] as $aid => $comment) {
            $comments[(int) $aid] = $comment;
        }

        return compact('scores', 'comments');
    }

    /**
     * Nilai seluruh jawaban esai yang belum dinilai pada satu pengerjaan kuis, simpan & hitung ulang skor akhir.
     */
    public function gradeAndSaveQuizEssays(Submission $submission): int
    {
        $suggestion = $this->suggestForQuizEssays($submission, onlyUngraded: true);
        if (empty($suggestion['scores'])) {
            return 0;
        }

        $updated = 0;
        foreach ($submission->answers as $ans) {
            if (array_key_exists($ans->id, $suggestion['scores'])) {
                $ans->update(['score' => $suggestion['scores'][$ans->id]]);
                $updated++;
            }
        }

        $this->recalculateQuizScore($submission->fresh('answers'), $submission->assignment);

        return $updated;
    }

    private function recalculateQuizScore(Submission $submission, Assignment $assignment): void
    {
        $total = $assignment->totalPoints();
        if ($total <= 0) {
            return;
        }

        if ($submission->answers->contains(fn ($a) => is_null($a->score))) {
            $submission->update(['score' => null]);

            return;
        }

        $earned = (float) $submission->answers->sum(fn ($a) => (float) $a->score);
        $final = round($earned / $total * $assignment->max_score, 2);
        $submission->update(['score' => $final]);

        Notifier::toUser(
            $submission->user_id,
            'grade',
            'Nilai kuis tersedia',
            $assignment->title.' telah dinilai: '.Grades::num($final),
            route('quizzes.review', $submission),
        );
    }

    /**
     * @param  array<int, array{id:int, name:string, max_points:float}>  $criteria
     * @param  list<string>  $warnings
     * @return array{score: float, rubric: array<int, float>, feedback: string, warnings: list<string>}
     */
    private function demoSubmissionSuggestion(Assignment $assignment, array $criteria, array $warnings, bool $isLate = false): array
    {
        $maxScore = (float) $assignment->max_score;
        $ratio = $isLate ? 0.78 : 0.85;
        $cap = $isLate ? round($maxScore * 0.85, 2) : $maxScore;
        $rubric = [];

        if (! empty($criteria)) {
            $sum = 0.0;
            foreach ($criteria as $c) {
                $pts = round($c['max_points'] * $ratio, 2);
                $rubric[$c['id']] = $pts;
                $sum += $pts;
            }
            $score = round(min($sum, $cap), 2);
        } else {
            $score = round(min($maxScore * $ratio, $cap), 2);
        }

        return [
            'score' => $score,
            'rubric' => $rubric,
            'feedback' => 'Jawaban sudah mencakup pokok bahasan utama dengan struktur yang rapi. Untuk hasil lebih optimal, perdalam analisis kasus dan sertakan rujukan data pendukung. (Contoh evaluasi pada mode demo).',
            'warnings' => $warnings,
        ];
    }
}
