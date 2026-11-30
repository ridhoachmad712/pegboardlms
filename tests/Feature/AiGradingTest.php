<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Meeting;
use App\Models\QuizAnswer;
use App\Models\QuizQuestion;
use App\Models\RubricCriterion;
use App\Models\Setting;
use App\Models\Submission;
use App\Models\User;
use App\Services\Ai\AiProvider;
use App\Services\Ai\AiProviderFactory;
use App\Services\Ai\GeminiProvider;
use App\Services\AiService;
use App\Support\DocumentTextExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class AiGradingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['demo.enabled' => false]);
    }

    private function bindFakeAi(callable $responder): array
    {
        $calls = [];
        $fake = new class($responder, $calls) implements AiProvider
        {
            public array $calls;

            public function __construct(private $responder, array &$calls)
            {
                $this->calls = &$calls;
            }

            public function isConfigured(): bool
            {
                return true;
            }

            public function complete(string $system, string $prompt, int $maxTokens, array $attachments = []): string
            {
                $this->calls[] = compact('system', 'prompt', 'maxTokens', 'attachments');

                return ($this->responder)($system, $prompt, $maxTokens, $attachments);
            }

            public function testConnection(): array
            {
                return ['ok' => true, 'message' => 'OK'];
            }

            public function label(): string
            {
                return 'FakeAI';
            }
        };

        $this->app->bind(AiService::class, fn () => new AiService($fake));

        return [&$calls];
    }

    private function setupCourse(): array
    {
        $lecturer = User::factory()->activeLecturer()->create();
        $student = User::factory()->create(['role' => User::ROLE_MAHASISWA, 'nim_nip' => '210901001']);
        $course = Course::create([
            'user_id' => $lecturer->id,
            'name' => 'Manajemen Keuangan',
            'code' => 'MNJ2103',
            'join_code' => Course::generateJoinCode(),
            'semester' => 'Ganjil',
            'year' => 2026,
            'status' => Course::STATUS_ACTIVE,
        ]);
        $course->students()->attach($student->id, ['enrolled_at' => now()]);
        $meeting = Meeting::create(['course_id' => $course->id, 'number' => 1, 'topic' => 'Analisis Rasio']);

        return [$lecturer, $student, $course, $meeting];
    }

    private function createDocxOnLocalDisk(string $relativePath, string $paragraphText): void
    {
        Storage::disk('local')->makeDirectory(dirname($relativePath));
        $fullPath = Storage::disk('local')->path($relativePath);

        $zip = new ZipArchive;
        $zip->open($fullPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $escaped = htmlspecialchars($paragraphText, ENT_XML1);
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            .'<w:body><w:p><w:r><w:t>'.$escaped.'</w:t></w:r></w:p></w:body></w:document>';
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();
    }

    public function test_grading_guide_is_saved_and_hidden_from_students(): void
    {
        [$lecturer, $student, $course, $meeting] = $this->setupCourse();
        $secretGuide = 'KUNCI_RAHASIA_CURRENT_RATIO_185';

        $this->actingAs($lecturer)->post(route('assignments.store', $course), [
            'meeting_id' => $meeting->id,
            'title' => 'Tugas Rasio',
            'type' => Assignment::TYPE_TUGAS,
            'description' => 'Hitung current ratio.',
            'grading_guide' => $secretGuide,
            'submission_mode' => Assignment::SUBMISSION_TEXT,
            'mode' => Assignment::MODE_INDIVIDU,
            'max_score' => 100,
        ])->assertRedirect();

        $assignment = Assignment::firstOrFail();
        $assignment->update(['published' => true]);

        $this->assertSame($secretGuide, $assignment->grading_guide);
        $this->assertArrayNotHasKey('grading_guide', $assignment->toArray());

        $this->actingAs($student)->get(route('assignments.show', $assignment))
            ->assertOk()
            ->assertDontSee($secretGuide);
    }

    public function test_docx_extraction_and_single_score_ai_draft_suggestion(): void
    {
        Storage::fake('local');
        [$lecturer, $student, $course, $meeting] = $this->setupCourse();

        $assignment = Assignment::create([
            'course_id' => $course->id,
            'meeting_id' => $meeting->id,
            'title' => 'Analisis Likuiditas',
            'description' => 'Jelaskan rasio likuiditas perusahaan.',
            'grading_guide' => 'Wajib menyebutkan Current Ratio = 2.0',
            'type' => Assignment::TYPE_TUGAS,
            'submission_mode' => Assignment::SUBMISSION_FILE,
            'mode' => Assignment::MODE_INDIVIDU,
            'max_score' => 100,
            'published' => true,
        ]);

        $docxPath = 'submissions/'.$assignment->id.'/jawaban.docx';
        $this->createDocxOnLocalDisk($docxPath, 'Current Ratio perusahaan adalah 2.0 sehingga likuid.');

        $this->assertStringContainsString('Current Ratio perusahaan adalah 2.0', (string) DocumentTextExtractor::fromLocalDisk($docxPath));

        $submission = Submission::create([
            'assignment_id' => $assignment->id,
            'user_id' => $student->id,
            'file_path' => $docxPath,
            'status' => 'ontime',
            'submitted_at' => now(),
        ]);

        $capturedPrompt = '';
        $this->bindFakeAi(function (string $sys, string $prompt) use (&$capturedPrompt) {
            $capturedPrompt = $prompt;

            return '```json'."\n".'{"score": 92.5, "feedback": "Perhitungan Current Ratio 2.0 sudah tepat dan analisis jelas."}'."\n".'```';
        });

        // Student cannot call AI grade endpoint
        $this->actingAs($student)->postJson(route('ai.submission.grade', $submission))->assertForbidden();

        // Lecturer gets JSON draft without mutating DB yet
        $this->actingAs($lecturer)->postJson(route('ai.submission.grade', $submission))
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'score' => 92.5,
                'feedback' => 'Perhitungan Current Ratio 2.0 sudah tepat dan analisis jelas.',
            ]);

        $this->assertStringContainsString('Wajib menyebutkan Current Ratio = 2.0', $capturedPrompt);
        $this->assertStringContainsString('Current Ratio perusahaan adalah 2.0', $capturedPrompt);
        $this->assertNull($submission->fresh()->score);
    }

    public function test_bulk_ai_grading_with_rubric_saves_scores_and_notifies_students(): void
    {
        Storage::fake('local');
        [$lecturer, $student, $course, $meeting] = $this->setupCourse();
        $student2 = User::factory()->create(['role' => User::ROLE_MAHASISWA, 'nim_nip' => '210901002']);
        $course->students()->attach($student2->id, ['enrolled_at' => now()]);

        $assignment = Assignment::create([
            'course_id' => $course->id,
            'meeting_id' => $meeting->id,
            'title' => 'Studi Kasus Rubrik',
            'type' => Assignment::TYPE_TUGAS,
            'submission_mode' => Assignment::SUBMISSION_TEXT,
            'mode' => Assignment::MODE_INDIVIDU,
            'max_score' => 100,
            'published' => true,
        ]);

        $c1 = RubricCriterion::create(['assignment_id' => $assignment->id, 'name' => 'Ketepatan Rumus', 'max_points' => 60, 'position' => 1]);
        $c2 = RubricCriterion::create(['assignment_id' => $assignment->id, 'name' => 'Interpretasi', 'max_points' => 40, 'position' => 2]);

        $sub1 = Submission::create([
            'assignment_id' => $assignment->id,
            'user_id' => $student->id,
            'answer_text' => 'Rumus NPV dan interpretasi lengkap.',
            'status' => 'ontime',
            'submitted_at' => now(),
        ]);

        // Already graded submission must not be overwritten
        $sub2 = Submission::create([
            'assignment_id' => $assignment->id,
            'user_id' => $student2->id,
            'answer_text' => 'Sudah dinilai manual.',
            'score' => 75,
            'status' => 'ontime',
            'submitted_at' => now(),
        ]);

        $this->bindFakeAi(fn () => json_encode([
            'rubric' => [
                (string) $c1->id => 55,
                (string) $c2->id => 45, // Exceeds 40 -> must be clamped to 40!
            ],
            'feedback' => 'Analisis NPV baik, interpretasi tajam.',
        ]));

        $this->actingAs($lecturer)
            ->post(route('ai.assignment.gradeBulk', $assignment))
            ->assertRedirect()
            ->assertSessionHas('status');

        $sub1->refresh();
        $this->assertEquals(95.0, (float) $sub1->score); // 55 + clamped 40 = 95
        $this->assertStringContainsString('Analisis NPV baik', (string) $sub1->feedback);
        $this->assertDatabaseHas('rubric_scores', ['submission_id' => $sub1->id, 'rubric_criterion_id' => $c1->id, 'points' => 55]);
        $this->assertDatabaseHas('rubric_scores', ['submission_id' => $sub1->id, 'rubric_criterion_id' => $c2->id, 'points' => 40]);
        $this->assertDatabaseHas('notifications', ['user_id' => $student->id, 'type' => 'grade']);

        // sub2 untouched
        $this->assertEquals(75.0, (float) $sub2->fresh()->score);
    }

    public function test_quiz_essay_ai_draft_and_bulk_grading_recalculates_total_score(): void
    {
        [$lecturer, $student, $course, $meeting] = $this->setupCourse();

        $quiz = Assignment::create([
            'course_id' => $course->id,
            'meeting_id' => $meeting->id,
            'title' => 'Kuis Campuran PG & Esai',
            'type' => Assignment::TYPE_KUIS,
            'delivery_mode' => Assignment::DELIVERY_INTERNAL,
            'max_score' => 100,
            'published' => true,
        ]);

        $qPg = QuizQuestion::create([
            'assignment_id' => $quiz->id,
            'type' => QuizQuestion::TYPE_PG,
            'question' => '1 + 1 = ?',
            'options' => ['A' => '2', 'B' => '3'],
            'correct_answer' => 'A',
            'points' => 20,
        ]);

        $qEssay1 = QuizQuestion::create([
            'assignment_id' => $quiz->id,
            'type' => QuizQuestion::TYPE_ESSAY,
            'question' => 'Jelaskan konsep inflasi!',
            'grading_guide' => 'Kenaikan harga barang secara umum dan terus-menerus.',
            'points' => 50,
        ]);

        $qEssayEmpty = QuizQuestion::create([
            'assignment_id' => $quiz->id,
            'type' => QuizQuestion::TYPE_ESSAY,
            'question' => 'Sebutkan instrumen kebijakan moneter!',
            'points' => 30,
        ]);

        $submission = Submission::create([
            'assignment_id' => $quiz->id,
            'user_id' => $student->id,
            'status' => 'ontime',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
            'score' => null,
        ]);

        QuizAnswer::create(['submission_id' => $submission->id, 'quiz_question_id' => $qPg->id, 'answer' => 'A', 'score' => 20]);
        $ansEssay1 = QuizAnswer::create(['submission_id' => $submission->id, 'quiz_question_id' => $qEssay1->id, 'answer' => 'Inflasi adalah kenaikan harga umum secara terus menerus.', 'score' => null]);
        $ansEmpty = QuizAnswer::create(['submission_id' => $submission->id, 'quiz_question_id' => $qEssayEmpty->id, 'answer' => '', 'score' => null]);

        $this->bindFakeAi(fn () => json_encode([
            'items' => [
                (string) $ansEssay1->id => ['score' => 45, 'comment' => 'Definisi tepat dan jelas.'],
            ],
        ]));

        // 1. Draft JSON suggestion on review page
        $this->actingAs($lecturer)->postJson(route('ai.quiz.gradeEssays', $submission))
            ->assertOk()
            ->assertJsonPath('scores.'.$ansEssay1->id, 45)
            ->assertJsonPath('scores.'.$ansEmpty->id, 0);

        $this->assertNull($submission->fresh()->score);

        // 2. Bulk essay grading persists and recalculates final score: (20 + 45 + 0) / 100 * 100 = 65
        $this->actingAs($lecturer)
            ->post(route('ai.quiz.gradeEssaysBulk', $quiz))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertEquals(65.0, (float) $submission->fresh()->score);
        $this->assertDatabaseHas('notifications', ['user_id' => $student->id, 'type' => 'grade']);
    }

    public function test_gemini_3x_retired_upgrade_503_failover_provider_autofallback_and_multiline_json_repair(): void
    {
        // Bila admin sebelumnya menyimpan model lawas gemini-2.5-flash & ai_provider masih di anthropic (tanpa key),
        // AiProviderFactory otomatis memilih gemini dan GeminiProvider mengalihkan ke seri 3.x + failover 503.
        Setting::put('ai_enabled', '1');
        Setting::put('ai_provider', 'anthropic');
        Setting::put('ai_model_gemini', 'gemini-3.8-flash');
        Setting::putSecret('ai_key_gemini', 'AIzaFakeKey123');

        $this->assertSame('gemini', AiProviderFactory::active());

        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/gemini-3.8-flash*' => Http::response([
                'error' => ['code' => 503, 'message' => 'Model experiencing high demand.'],
            ], 503),
            'generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite*' => function ($request) {
                $genCfg = $request['generationConfig'] ?? [];
                $this->assertGreaterThanOrEqual(2048, $genCfg['maxOutputTokens'] ?? 0);
                $this->assertSame('LOW', $genCfg['thinkingConfig']['thinkingLevel'] ?? null);

                return Http::response([
                    'candidates' => [[
                        'finishReason' => 'STOP',
                        'content' => [
                            'parts' => [
                                ['thought' => true, 'text' => 'Evaluasi internal...'],
                                ['text' => "{\n\"score\": 91,\n\"feedback\": \"Kelebihan:\n- Konsep sangat jelas\n- Contoh relevan\",\n}"],
                            ],
                        ],
                    ]],
                ], 200);
            },
        ]);

        $ai = app(AiService::class);
        $this->assertTrue($ai->isConfigured());

        $graded = $ai->gradeSubmission([
            'course' => 'Ekonomi Makro',
            'title' => 'Analisis Kebijakan Fiskal',
            'max_score' => 100,
            'submission_text' => 'Kebijakan fiskal ekspansif meningkatkan belanja pemerintah.',
        ]);

        $this->assertEquals(91.0, $graded['score']);
        $this->assertStringContainsString('Konsep sangat jelas', $graded['feedback']);
    }

    public function test_image_scanned_pdf_zip_bundle_and_429_rate_limit_rotation(): void
    {
        Storage::fake('local');
        config(['services.gemini.retry_sleep_seconds' => 0]);

        [$lecturer, $student, $course, $meeting] = $this->setupCourse();

        $assignment = Assignment::create([
            'course_id' => $course->id,
            'meeting_id' => $meeting->id,
            'title' => 'Tugas Foto Catatan & ZIP Kode',
            'type' => Assignment::TYPE_TUGAS,
            'submission_mode' => Assignment::SUBMISSION_FILE,
            'mode' => Assignment::MODE_INDIVIDU,
            'max_score' => 100,
            'published' => true,
        ]);

        // Slot 1: PDF hasil scan (tanpa lapisan teks terbaca)
        $scannedPdfPath = 'submissions/scan.pdf';
        Storage::disk('local')->put($scannedPdfPath, "%PDF-1.4\n%scanned-image-only\n%%EOF");

        // Slot 2: Arsip ZIP berisi kode Python + gambar PNG jawaban
        $zipPath = 'submissions/jawaban.zip';
        $fullZip = Storage::disk('local')->path($zipPath);
        @mkdir(dirname($fullZip), 0777, true);
        $zip = new ZipArchive;
        $zip->open($fullZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('solusi.py', "def hitung_pdb(c, i, g, nx):\n    return c + i + g + nx\n");
        $zip->addFromString('grafik.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $zip->close();

        $submission = Submission::create([
            'assignment_id' => $assignment->id,
            'user_id' => $student->id,
            'file_path' => $scannedPdfPath,
            'file_path_2' => $zipPath,
            'status' => 'ontime',
            'submitted_at' => now(),
        ]);

        $extracted = DocumentTextExtractor::extractSubmission($submission);
        $this->assertEmpty($extracted['unreadable']);
        $this->assertStringContainsString('hitung_pdb', $extracted['text']);
        $this->assertCount(2, $extracted['attachments']);
        $this->assertSame('application/pdf', $extracted['attachments'][0]['mime_type']);
        $this->assertSame('image/png', $extracted['attachments'][1]['mime_type']);

        // Uji GeminiProvider merotasi model saat kena 429 lalu mengirim inline_data multimodal
        Setting::put('ai_enabled', '1');
        Setting::put('ai_provider', 'gemini');
        Setting::put('ai_model_gemini', 'gemini-3.5-flash-lite');
        Setting::putSecret('ai_key_gemini', 'AIzaFakeKey123');

        $attempts = 0;
        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite*' => function () use (&$attempts) {
                $attempts++;

                return Http::response(['error' => ['code' => 429, 'message' => 'RPM limit exceeded']], 429);
            },
            'generativelanguage.googleapis.com/v1beta/models/gemini-3-flash-preview*' => function ($request) use (&$attempts) {
                $attempts++;
                $parts = $request['contents'][0]['parts'] ?? [];
                // 2 inline_data (PDF scan + PNG) + 1 prompt text = 3 parts
                $this->assertCount(3, $parts);
                $this->assertSame('application/pdf', $parts[0]['inline_data']['mime_type'] ?? null);
                $this->assertSame('image/png', $parts[1]['inline_data']['mime_type'] ?? null);

                return Http::response([
                    'candidates' => [[
                        'finishReason' => 'STOP',
                        'content' => ['parts' => [['text' => '{"score": 94, "feedback": "Rumus PDB di kode Python dan grafik pada lampiran sudah benar."}']]],
                    ]],
                ], 200);
            },
        ]);

        $this->actingAs($lecturer)
            ->post(route('ai.assignment.gradeBulk', $assignment))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame(2, $attempts);
        $this->assertEquals(94.0, (float) $submission->fresh()->score);
    }

    public function test_score_bounds_60_to_100_ontime_and_60_to_85_when_late(): void
    {
        [$lecturer, $student, $course, $meeting] = $this->setupCourse();
        $studentLate = User::factory()->create(['role' => User::ROLE_MAHASISWA, 'nim_nip' => '210901099']);
        $course->students()->attach($studentLate->id, ['enrolled_at' => now()]);

        $assignment = Assignment::create([
            'course_id' => $course->id,
            'meeting_id' => $meeting->id,
            'title' => 'Analisis Pasar',
            'type' => Assignment::TYPE_TUGAS,
            'submission_mode' => Assignment::SUBMISSION_TEXT,
            'mode' => Assignment::MODE_INDIVIDU,
            'deadline' => now()->subDay(),
            'max_score' => 100,
            'published' => true,
        ]);

        $subOntime = Submission::create([
            'assignment_id' => $assignment->id,
            'user_id' => $student->id,
            'answer_text' => 'Pembahasan singkat tentang permintaan pasar.',
            'status' => 'ontime',
            'submitted_at' => now()->subDays(2),
        ]);

        $subLate = Submission::create([
            'assignment_id' => $assignment->id,
            'user_id' => $studentLate->id,
            'answer_text' => 'Analisis permintaan dan penawaran sangat lengkap.',
            'status' => 'late',
            'submitted_at' => now(),
        ]);

        // 1. Tepat waktu & relevan tapi AI memberi 45 -> otomatis dinaikkan ke batas bawah 60
        $this->bindFakeAi(fn () => json_encode(['relevant' => true, 'score' => 45, 'feedback' => 'Masih perlu diperdalam.']));
        $this->actingAs($lecturer)->postJson(route('ai.submission.grade', $subOntime))
            ->assertOk()
            ->assertJsonPath('score', 60);

        // 2. Meski AI menandai relevant=false dan memberi 25, nilai tetap dikunci minimal 60 dengan catatan untuk dosen
        $this->bindFakeAi(fn () => json_encode(['relevant' => false, 'score' => 25, 'feedback' => 'Berkas tidak sesuai mata kuliah.']));
        $respIrrel = $this->actingAs($lecturer)->postJson(route('ai.submission.grade', $subOntime))
            ->assertOk()
            ->assertJsonPath('score', 60);
        $this->assertStringContainsString('Catatan untuk dosen', (string) $respIrrel->json('feedback'));

        // 3. Terlambat & relevan dengan nilai AI 96 -> otomatis dibatasi maksimal 85
        $this->bindFakeAi(fn () => json_encode(['relevant' => true, 'score' => 96, 'feedback' => 'Isi sangat baik, namun terlambat.']));
        $this->actingAs($lecturer)->postJson(route('ai.submission.grade', $subLate))
            ->assertOk()
            ->assertJsonPath('score', 85);

        // 4. Terlambat & relevan dengan nilai AI 48 -> tetap minimal 60
        $this->bindFakeAi(fn () => json_encode(['relevant' => true, 'score' => 48, 'feedback' => 'Cukup relevan, terlambat.']));
        $this->actingAs($lecturer)->postJson(route('ai.submission.grade', $subLate))
            ->assertOk()
            ->assertJsonPath('score', 60);

        // 5. Terlambat dengan rubrik (55 + 40 = 95) -> disekalakan proporsional ke total 85
        $c1 = RubricCriterion::create(['assignment_id' => $assignment->id, 'name' => 'Materi', 'max_points' => 60, 'position' => 1]);
        $c2 = RubricCriterion::create(['assignment_id' => $assignment->id, 'name' => 'Analisis', 'max_points' => 40, 'position' => 2]);
        $this->bindFakeAi(fn () => json_encode([
            'relevant' => true,
            'rubric' => [(string) $c1->id => 55, (string) $c2->id => 40],
            'feedback' => 'Lengkap tetapi terlambat.',
        ]));
        $resp = $this->actingAs($lecturer)->postJson(route('ai.submission.grade', $subLate))
            ->assertOk()
            ->assertJsonPath('score', 85);
        $rubric = $resp->json('rubric');
        $this->assertEquals(85.0, round(array_sum($rubric), 2));
        $this->assertLessThanOrEqual(60.0, $rubric[$c1->id]);
        $this->assertLessThanOrEqual(40.0, $rubric[$c2->id]);

        // 6. Tepat waktu dengan rubrik rendah (15 + 10 = 25) -> dinormalisasi naik ke total 60
        $this->bindFakeAi(fn () => json_encode([
            'relevant' => false,
            'rubric' => [(string) $c1->id => 15, (string) $c2->id => 10],
            'feedback' => 'Jawaban sangat singkat.',
        ]));
        $respLow = $this->actingAs($lecturer)->postJson(route('ai.submission.grade', $subOntime))
            ->assertOk()
            ->assertJsonPath('score', 60);
        $rubricLow = $respLow->json('rubric');
        $this->assertEquals(60.0, round(array_sum($rubricLow), 2));
        $this->assertLessThanOrEqual(60.0, $rubricLow[$c1->id]);
        $this->assertLessThanOrEqual(40.0, $rubricLow[$c2->id]);
        $this->assertStringContainsString('Catatan untuk dosen', (string) $respLow->json('feedback'));
    }

    public function test_bulk_ai_grading_json_batch_processes_one_submission_per_request_and_tracks_skip_ids(): void
    {
        [$lecturer, $student1, $course, $meeting] = $this->setupCourse();
        $student2 = User::factory()->create(['role' => User::ROLE_MAHASISWA, 'nim_nip' => '210901055']);
        $course->students()->attach($student2->id, ['enrolled_at' => now()]);

        $assignment = Assignment::create([
            'course_id' => $course->id,
            'meeting_id' => $meeting->id,
            'title' => 'Uji Batch Anti-504',
            'type' => Assignment::TYPE_TUGAS,
            'submission_mode' => Assignment::SUBMISSION_TEXT,
            'mode' => Assignment::MODE_INDIVIDU,
            'max_score' => 100,
            'published' => true,
        ]);

        // Pengumpulan 1 kosong -> dilewati dan harus masuk skip_ids pada permintaan kedua
        $subEmpty = Submission::create([
            'assignment_id' => $assignment->id,
            'user_id' => $student1->id,
            'answer_text' => '',
            'status' => 'ontime',
            'submitted_at' => now(),
        ]);

        // Pengumpulan 2 valid -> harus dinilai setelah subEmpty dilewati
        $subValid = Submission::create([
            'assignment_id' => $assignment->id,
            'user_id' => $student2->id,
            'answer_text' => 'Jawaban analisis ekonomi lengkap dan relevan.',
            'status' => 'ontime',
            'submitted_at' => now(),
        ]);

        $this->bindFakeAi(fn () => json_encode([
            'relevant' => true,
            'score' => 88,
            'feedback' => 'Analisis bagus.',
        ]));

        // Permintaan batch 1: memproses subEmpty (gagal -> skipped=1, remaining=1, done=false)
        $this->actingAs($lecturer)
            ->postJson(route('ai.assignment.gradeBulk', $assignment), ['skip_ids' => []])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'done' => false,
                'processed_id' => $subEmpty->id,
                'graded' => 0,
                'skipped' => 1,
                'remaining' => 1,
            ]);

        // Permintaan batch 2: melewati subEmpty -> menilai subValid (graded=1, remaining=0, done=true)
        $this->actingAs($lecturer)
            ->postJson(route('ai.assignment.gradeBulk', $assignment), ['skip_ids' => [$subEmpty->id]])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'done' => true,
                'processed_id' => $subValid->id,
                'graded' => 1,
                'skipped' => 0,
                'score' => 88.0,
                'remaining' => 0,
            ]);

        $this->assertNull($subEmpty->fresh()->score);
        $this->assertEquals(88.0, (float) $subValid->fresh()->score);

        // Pastikan GeminiProvider juga failover ke model cadangan saat ConnectionException (timeout)
        config(['services.gemini.retry_sleep_seconds' => 0]);
        Setting::put('ai_enabled', '1');
        Setting::put('ai_provider', 'gemini');
        Setting::put('ai_model_gemini', 'gemini-3.5-flash-lite');
        Setting::putSecret('ai_key_gemini', 'AIzaFakeKey123');

        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite*' => function () {
                throw new ConnectionException('cURL error 28: Operation timed out');
            },
            'generativelanguage.googleapis.com/v1beta/models/gemini-3-flash-preview*' => Http::response([
                'candidates' => [[
                    'finishReason' => 'STOP',
                    'content' => ['parts' => [['text' => '{"score": 82, "feedback": "Berhasil lewat failover."}']]],
                ]],
            ], 200),
        ]);

        $provider = new GeminiProvider();
        $out = $provider->complete('sys', 'prompt', 500);
        $this->assertStringContainsString('Berhasil lewat failover', $out);
    }
}
