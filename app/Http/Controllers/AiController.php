<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksCourseAccess;
use App\Models\Assignment;
use App\Models\Material;
use App\Models\Meeting;
use App\Models\Submission;
use App\Services\AiGrader;
use App\Services\AiService;
use App\Services\GradingQueue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;
use Throwable;

class AiController extends Controller
{
    use ChecksCourseAccess;

    public function __construct(private AiService $claude) {}

    /** Ringkasan AI untuk materi PDF. */
    public function summarizeMaterial(Request $request, Material $material): RedirectResponse
    {
        $material->load('meeting.course');
        $this->ensureCourseOwner($request, $material->meeting->course);

        if (config('demo.enabled')) {
            $material->update(['summary' => $this->demoSummary()]);

            return back()->with('status', 'Ringkasan AI berhasil dibuat (contoh — mode demo).');
        }

        if (! $this->claude->isConfigured()) {
            return back()->with('error', 'Fitur AI belum aktif. Atur provider & API key di Pengaturan → Integrasi AI.');
        }

        $text = $this->extractPdfText($material);
        if ($text === null) {
            return back()->with('error', 'Ringkasan AI hanya untuk materi berupa berkas PDF.');
        }

        try {
            $material->update(['summary' => $this->claude->summarize($text)]);
        } catch (Throwable $e) {
            Log::warning('AI summarizeMaterial failed', ['material_id' => $material->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'Gagal membuat ringkasan: '.$e->getMessage());
        }

        return back()->with('status', 'Ringkasan AI berhasil dibuat.');
    }

    /** Susun materi kuliah otomatis (AI) untuk satu pertemuan, lalu simpan sebagai materi teks. */
    public function generateMaterial(Request $request, Meeting $meeting): RedirectResponse
    {
        $meeting->load('course.syllabus', 'materials');
        $this->ensureCourseOwner($request, $meeting->course);

        if (config('demo.enabled')) {
            $meeting->materials()->create([
                'title' => 'Materi (AI) — '.$meeting->topic,
                'type' => Material::TYPE_TEXT,
                'content' => $this->demoMaterial($meeting->topic),
            ]);

            return back()->with('status', 'Materi berhasil dibuat AI (contoh — mode demo).');
        }

        if (! $this->claude->isConfigured()) {
            return back()->with('error', 'Fitur AI belum aktif. Atur provider & API key di Pengaturan → Integrasi AI.');
        }

        // Kumpulkan teks dari materi PDF yang sudah ada di pertemuan ini sebagai konteks (maks 20.000 karakter)
        $sources = '';
        foreach ($meeting->materials as $m) {
            if (mb_strlen($sources) >= 20000) {
                break;
            }
            if ($text = $this->extractPdfText($m)) {
                $sources .= "\n\n=== {$m->title} ===\n".mb_substr($text, 0, 20000);
            }
        }

        $syllabus = $meeting->course->syllabus;

        try {
            $content = $this->claude->generateMaterial([
                'course' => $meeting->course->name,
                'topic' => $meeting->topic,
                'cpl' => $syllabus?->cpl,
                'cpmk' => $syllabus?->cpmk,
                'sub_cpmk' => $syllabus?->sub_cpmk,
                'description' => $syllabus?->description,
                'references' => $syllabus?->references,
                'sources' => trim($sources) ?: null,
            ]);
        } catch (Throwable $e) {
            Log::warning('AI generateMaterial failed', ['meeting_id' => $meeting->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'Gagal membuat materi: '.$e->getMessage());
        }

        if (trim($content) === '') {
            return back()->with('error', 'AI tidak menghasilkan materi. Coba lagi.');
        }

        $meeting->materials()->create([
            'title' => 'Materi (AI) — '.$meeting->topic,
            'type' => Material::TYPE_TEXT,
            'content' => $content,
        ]);

        return back()->with('status', 'Materi berhasil dibuat AI. Periksa & sunting bila perlu.');
    }

    /** Generate soal kuis dari materi (PDF) atau teks yang ditempel. */
    public function generateQuestions(Request $request, Assignment $assignment): RedirectResponse
    {
        $assignment->load('course');
        $this->ensureCourseOwner($request, $assignment->course);
        abort_unless($assignment->isInternalQuiz(), 404);

        if (config('demo.enabled')) {
            $count = max(1, min(10, (int) $request->input('count', 3)));
            foreach ($this->demoQuestions($count) as $q) {
                $assignment->questions()->create([
                    'type' => 'pg',
                    'question' => $q['question'],
                    'options' => $q['options'],
                    'correct_answer' => $q['correct_answer'],
                    'points' => $q['points'],
                ]);
            }

            return back()->with('status', $count.' soal contoh dibuat (mode demo).');
        }

        if (! $this->claude->isConfigured()) {
            return back()->with('error', 'Fitur AI belum aktif. Atur provider & API key di Pengaturan → Integrasi AI.');
        }

        $data = $request->validate([
            'count' => ['required', 'integer', 'min:1', 'max:10'],
            'material_id' => ['nullable', 'integer', 'exists:materials,id'],
            'source_text' => ['nullable', 'string'],
        ]);

        // Sumber teks: materi PDF dari kelas yang sama, atau teks tempel
        $text = trim($data['source_text'] ?? '');
        if ($data['material_id'] ?? null) {
            $material = Material::with('meeting.course')->find($data['material_id']);
            abort_unless($material && $material->meeting->course->id === $assignment->course_id, 403);
            $text = $this->extractPdfText($material) ?? '';
        }

        if ($text === '') {
            return back()->with('error', 'Sediakan materi PDF atau tempel teks sumber.');
        }

        try {
            $questions = $this->claude->generateQuestions($text, $data['count']);
        } catch (Throwable $e) {
            Log::warning('AI generateQuestions failed', ['assignment_id' => $assignment->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'Gagal generate soal: '.$e->getMessage());
        }

        if (empty($questions)) {
            return back()->with('error', 'AI tidak menghasilkan soal yang valid. Coba lagi.');
        }

        foreach ($questions as $q) {
            $assignment->questions()->create([
                'type' => 'pg',
                'question' => $q['question'],
                'options' => $q['options'],
                'correct_answer' => $q['correct_answer'],
                'points' => $q['points'],
            ]);
        }

        return back()->with('status', count($questions).' soal berhasil dibuat oleh AI.');
    }

    /** Saran nilai/rubrik + feedback oleh AI untuk 1 pengumpulan tugas (draf JSON untuk Ruang Penilaian). */
    public function suggestSubmissionGrade(Request $request, Submission $submission, AiGrader $grader): JsonResponse
    {
        $submission->load('assignment.course', 'assignment.rubricCriteria');
        $this->ensureCourseOwner($request, $submission->assignment->course);
        abort_if($submission->assignment->isQuiz(), 404);

        try {
            $result = $grader->suggestForSubmission($submission);

            return response()->json(['ok' => true] + $result);
        } catch (Throwable $e) {
            Log::warning('AI suggestSubmissionGrade failed', ['submission_id' => $submission->id, 'error' => $e->getMessage()]);

            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /** Nilai massal pengumpulan tugas yang belum dinilai (1 per request bila JSON AJAX agar anti-504). */
    public function bulkGradeSubmissions(Request $request, Assignment $assignment, AiGrader $grader): RedirectResponse|JsonResponse
    {
        $assignment->load('course', 'rubricCriteria');
        $this->ensureCourseOwner($request, $assignment->course);
        abort_if($assignment->isQuiz(), 404);

        if (! $grader->isAvailable()) {
            $msg = 'Fitur AI belum aktif. Atur provider & API key di Pengaturan → Integrasi AI.';

            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        if ($request->expectsJson()) {
            $skipIds = collect((array) $request->input('skip_ids', []))
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->unique()
                ->take(2000)
                ->values()
                ->all();

            $sub = $assignment->submissions()
                ->with(['student', 'group'])
                ->whereNull('score')
                ->when(! empty($skipIds), fn ($q) => $q->whereNotIn('id', $skipIds))
                ->orderBy('id')
                ->first();

            if (! $sub) {
                return response()->json(['ok' => true, 'done' => true, 'remaining' => 0]);
            }

            $sub->setRelation('assignment', $assignment);
            $label = GradingQueue::label($sub, $assignment);
            $graded = 0;
            $skipped = 0;
            $score = null;
            $errorMsg = null;

            try {
                $res = $grader->gradeAndSaveSubmission($sub);
                $graded = 1;
                $score = $res['score'];
            } catch (Throwable $e) {
                Log::warning('AI bulkGradeSubmissions (AJAX) skipped submission', ['submission_id' => $sub->id, 'error' => $e->getMessage()]);
                $skipped = 1;
                $errorMsg = $e->getMessage();
            }

            $excluded = array_merge($skipIds, [$sub->id]);
            $remaining = $assignment->submissions()
                ->whereNull('score')
                ->whereNotIn('id', $excluded)
                ->count();

            return response()->json([
                'ok' => true,
                'done' => $remaining === 0,
                'processed_id' => $sub->id,
                'label' => $label,
                'graded' => $graded,
                'skipped' => $skipped,
                'score' => $score,
                'error' => $errorMsg,
                'remaining' => $remaining,
            ]);
        }

        $ungraded = $assignment->submissions()
            ->whereNull('score')
            ->limit(50)
            ->get();

        if ($ungraded->isEmpty()) {
            return back()->with('status', 'Tidak ada pengumpulan yang menunggu penilaian.');
        }

        @set_time_limit(120);
        $deadline = microtime(true) + 40.0;
        $graded = 0;
        $skipped = 0;
        $processed = 0;
        $stoppedEarly = false;
        $lastError = null;
        $instructionText = \App\Support\DocumentTextExtractor::extractAssignmentInstruction($assignment) ?? '';

        foreach ($ungraded as $sub) {
            if ($processed > 0 && microtime(true) >= $deadline) {
                $stoppedEarly = true;
                break;
            }
            $processed++;
            $sub->setRelation('assignment', $assignment);
            try {
                $grader->gradeAndSaveSubmission($sub, $instructionText);
                $graded++;
            } catch (Throwable $e) {
                Log::warning('AI bulkGradeSubmissions skipped submission', ['submission_id' => $sub->id, 'error' => $e->getMessage()]);
                $skipped++;
                $lastError = $e->getMessage();
            }
        }

        if ($graded === 0 && $skipped > 0 && ! $stoppedEarly) {
            return back()->with('error', "Tidak ada pengumpulan yang berhasil dinilai AI ({$skipped} dilewati: {$lastError})");
        }

        $msg = "Penilaian AI selesai: {$graded} pengumpulan berhasil dinilai.";
        if ($skipped > 0) {
            $reason = $lastError ? ': '.Str::limit($lastError, 120) : '';
            $msg .= " {$skipped} dilewati (perlu dinilai manual{$reason}).";
        }
        if ($stoppedEarly) {
            $leftCount = $assignment->submissions()->whereNull('score')->count();
            $msg = "Penilaian AI berhenti sementara untuk mencegah timeout: {$graded} berhasil dinilai, {$leftCount} masih tersisa — klik Nilai AI lagi untuk melanjutkan.";
        }

        return back()->with('status', $msg);
    }

    /** Saran skor + catatan AI untuk jawaban esai kuis pada 1 pengerjaan mahasiswa (draf JSON). */
    public function suggestEssayGrades(Request $request, Submission $submission, AiGrader $grader): JsonResponse
    {
        $submission->load('assignment.course', 'assignment.questions', 'answers');
        $this->ensureCourseOwner($request, $submission->assignment->course);
        abort_unless($submission->assignment->isInternalQuiz(), 404);

        try {
            $result = $grader->suggestForQuizEssays($submission, onlyUngraded: false);

            return response()->json(['ok' => true] + $result);
        } catch (Throwable $e) {
            Log::warning('AI suggestEssayGrades failed', ['submission_id' => $submission->id, 'error' => $e->getMessage()]);

            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /** Nilai massal jawaban esai kuis yang belum dinilai (1 peserta per request bila JSON AJAX agar anti-504). */
    public function bulkGradeEssays(Request $request, Assignment $assignment, AiGrader $grader): RedirectResponse|JsonResponse
    {
        $assignment->load('course', 'questions');
        $this->ensureCourseOwner($request, $assignment->course);
        abort_unless($assignment->isInternalQuiz(), 404);

        if (! $grader->isAvailable()) {
            $msg = 'Fitur AI belum aktif. Atur provider & API key di Pengaturan → Integrasi AI.';

            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        if ($request->expectsJson()) {
            $skipIds = collect((array) $request->input('skip_ids', []))
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->unique()
                ->take(2000)
                ->values()
                ->all();

            $sub = $assignment->submissions()
                ->with(['student', 'answers'])
                ->whereNotNull('submitted_at')
                ->whereNull('score')
                ->when(! empty($skipIds), fn ($q) => $q->whereNotIn('id', $skipIds))
                ->orderBy('id')
                ->first();

            if (! $sub) {
                return response()->json(['ok' => true, 'done' => true, 'remaining' => 0]);
            }

            $sub->setRelation('assignment', $assignment);
            $label = $sub->student?->name ?? 'Peserta';
            $graded = 0;
            $skipped = 0;
            $score = null;
            $errorMsg = null;

            try {
                if ($grader->gradeAndSaveQuizEssays($sub) > 0) {
                    $graded = 1;
                    $score = $sub->fresh()?->score;
                } else {
                    $skipped = 1;
                }
            } catch (Throwable $e) {
                $skipped = 1;
                $errorMsg = $e->getMessage();
            }

            $excluded = array_merge($skipIds, [$sub->id]);
            $remaining = $assignment->submissions()
                ->whereNotNull('submitted_at')
                ->whereNull('score')
                ->whereNotIn('id', $excluded)
                ->count();

            return response()->json([
                'ok' => true,
                'done' => $remaining === 0,
                'processed_id' => $sub->id,
                'label' => $label,
                'graded' => $graded,
                'skipped' => $skipped,
                'score' => $score !== null ? (float) $score : null,
                'error' => $errorMsg,
                'remaining' => $remaining,
            ]);
        }

        $pendingSubs = $assignment->submissions()
            ->whereNotNull('submitted_at')
            ->whereNull('score')
            ->with('answers')
            ->limit(50)
            ->get();

        if ($pendingSubs->isEmpty()) {
            return back()->with('status', 'Tidak ada pengerjaan kuis yang menunggu penilaian esai.');
        }

        @set_time_limit(120);
        $deadline = microtime(true) + 40.0;
        $graded = 0;
        $skipped = 0;
        $processed = 0;
        $stoppedEarly = false;
        $lastError = null;

        foreach ($pendingSubs as $sub) {
            if ($processed > 0 && microtime(true) >= $deadline) {
                $stoppedEarly = true;
                break;
            }
            $processed++;
            $sub->setRelation('assignment', $assignment);
            try {
                if ($grader->gradeAndSaveQuizEssays($sub) > 0) {
                    $graded++;
                }
            } catch (Throwable $e) {
                $skipped++;
                $lastError = $e->getMessage();
            }
        }

        if ($graded === 0 && $skipped > 0 && ! $stoppedEarly) {
            return back()->with('error', "Gagal menilai esai via AI: {$lastError}");
        }

        if ($stoppedEarly) {
            $leftCount = $assignment->submissions()->whereNotNull('submitted_at')->whereNull('score')->count();

            return back()->with('status', "Penilaian esai AI berhenti sementara untuk mencegah timeout: {$graded} peserta dinilai, {$leftCount} masih tersisa — klik Nilai Esai AI lagi untuk melanjutkan.");
        }

        return back()->with('status', "Penilaian esai AI selesai: {$graded} peserta dinilai".($skipped ? ", {$skipped} dilewati." : '.'));
    }

    // ===================== Contoh statis untuk MODE DEMO =====================

    private function demoSummary(): string
    {
        return "Ringkasan (contoh demo):\n\n"
            ."• Materi ini membahas konsep dasar beserta penerapannya dalam studi kasus nyata.\n"
            ."• Poin penting: definisi, tujuan, serta langkah-langkah penerapan di lapangan.\n"
            ."• Mahasiswa diharapkan mampu menjelaskan konsep dan menganalisis contoh kasus.\n\n"
            .'Catatan: ini hasil contoh pada mode demo. Pada aplikasi penuh, ringkasan dibuat otomatis dari isi PDF oleh AI.';
    }

    private function demoMaterial(string $topic): string
    {
        return "# {$topic}\n\n"
            ."## Pendahuluan\n"
            ."Materi ini menjelaskan konsep **{$topic}** secara ringkas dan terstruktur.\n\n"
            ."## Tujuan Pembelajaran\n"
            ."- Memahami definisi dan ruang lingkup {$topic}.\n"
            ."- Mengidentifikasi penerapannya dalam kasus nyata.\n"
            ."- Menganalisis permasalahan terkait.\n\n"
            ."## Uraian\n"
            ."1. Pengertian dan latar belakang.\n"
            ."2. Komponen utama dan keterkaitannya.\n"
            ."3. Contoh penerapan serta studi kasus.\n\n"
            ."## Rangkuman\n"
            ."{$topic} merupakan pokok bahasan penting yang menjadi dasar bagi materi berikutnya.\n\n"
            .'> Catatan: ini materi contoh pada mode demo. Pada aplikasi penuh, materi dibuat otomatis oleh AI sesuai RPS & materi sumber.';
    }

    /** @return array<int, array{question:string, options:array<string,string>, correct_answer:string, points:int}> */
    private function demoQuestions(int $count): array
    {
        $bank = [
            ['question' => 'Apa tujuan utama dari materi pertemuan ini?', 'options' => ['A' => 'Memahami konsep dasar', 'B' => 'Menghafal tanggal', 'C' => 'Mengisi presensi', 'D' => 'Tidak ada'], 'correct_answer' => 'A'],
            ['question' => 'Manakah yang merupakan contoh penerapan konsep tersebut?', 'options' => ['A' => 'Studi kasus nyata', 'B' => 'Libur kuliah', 'C' => 'Ganti jadwal', 'D' => 'Tidak relevan'], 'correct_answer' => 'A'],
            ['question' => 'Langkah pertama dalam analisis kasus adalah?', 'options' => ['A' => 'Identifikasi masalah', 'B' => 'Menyimpulkan dulu', 'C' => 'Mengabaikan data', 'D' => 'Menunda'], 'correct_answer' => 'A'],
            ['question' => 'Komponen utama yang dibahas meliputi?', 'options' => ['A' => 'Definisi & penerapan', 'B' => 'Warna sampul', 'C' => 'Nama dosen', 'D' => 'Nomor ruang'], 'correct_answer' => 'A'],
            ['question' => 'Hasil yang diharapkan setelah mempelajari materi ini?', 'options' => ['A' => 'Mampu menganalisis kasus', 'B' => 'Lupa materi', 'C' => 'Tidak paham', 'D' => 'Tidak ada'], 'correct_answer' => 'A'],
        ];

        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $q = $bank[$i % count($bank)];
            $q['question'] = ($i + 1).'. '.$q['question'];
            $q['points'] = 1;
            $out[] = $q;
        }

        return $out;
    }

    /** Ekstrak teks dari materi PDF; null jika bukan PDF. */
    private function extractPdfText(Material $material): ?string
    {
        if (! $material->isFile() || ! $material->path) {
            return null;
        }
        if (! str_ends_with(strtolower($material->path), '.pdf')) {
            return null;
        }

        $fullPath = Storage::disk('local')->path($material->path);
        if (! is_file($fullPath) || (@filesize($fullPath) ?: 0) > 15 * 1024 * 1024) {
            return null;
        }

        try {
            $parser = new Parser;
            $pdf = $parser->parseFile($fullPath);

            return $pdf->getText();
        } catch (Throwable $e) {
            Log::warning('AiController PDF extraction failed', ['material_id' => $material->id, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
