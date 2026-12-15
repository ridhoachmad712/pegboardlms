<?php

namespace Tests\Feature;

use App\Exports\AbsensiExport;
use App\Models\Assignment;
use App\Models\Attendance;
use App\Models\AttendanceToken;
use App\Models\Course;
use App\Models\ForumThread;
use App\Models\Material;
use App\Models\Meeting;
use App\Models\QuizAnswer;
use App\Models\QuizQuestion;
use App\Models\Submission;
use App\Models\User;
use App\Services\LecturerAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DeepAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private function seedCourse(): array
    {
        $lecturer = User::factory()->activeLecturer()->create();
        $student = User::factory()->create(['role' => User::ROLE_MAHASISWA, 'nim_nip' => '2109011001']);
        $course = Course::create([
            'user_id' => $lecturer->id,
            'name' => 'Audit Keamanan LMS',
            'code' => 'AUD101',
            'semester' => 'Ganjil',
            'year' => 2026,
            'status' => Course::STATUS_ACTIVE,
            'join_code' => Course::generateJoinCode(),
        ]);
        $course->students()->attach($student->id, ['enrolled_at' => now()]);
        $meeting = $course->meetings()->create([
            'number' => 1,
            'topic' => 'Pengantar',
            'type' => Meeting::TYPE_MANDIRI,
            'date' => today(),
        ]);

        return compact('lecturer', 'student', 'course', 'meeting');
    }

    public function test_material_and_submission_preview_enforce_mime_allowlist_and_sandbox_headers(): void
    {
        Storage::fake('local');
        ['lecturer' => $lecturer, 'student' => $student, 'course' => $course, 'meeting' => $meeting] = $this->seedCourse();

        // File PDF asli dengan header %PDF + Content-Type palsu text/html
        $forgedPdf = UploadedFile::fake()->createWithContent('modul.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n");
        $this->actingAs($lecturer)
            ->post(route('materials.store', $meeting), [
                'title' => 'Modul PDF Aman',
                'type' => Material::TYPE_FILE,
                'file' => $forgedPdf,
            ])->assertRedirect();

        $material = Material::firstOrFail();
        $this->assertNotSame('text/html', $material->mime);

        $previewResp = $this->actingAs($student)->get(route('materials.preview', $material))->assertOk();
        $this->assertSame('nosniff', $previewResp->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('sandbox', (string) $previewResp->headers->get('Content-Security-Policy'));

        // File non-PDF/non-gambar (DOCX) wajib dipaksa download (bukan inline)
        Storage::disk('local')->put("materials/{$course->id}/catatan.docx", 'PK-dummy-docx');
        $docxMat = $meeting->materials()->create([
            'title' => 'Dokumen Word',
            'type' => Material::TYPE_FILE,
            'path' => "materials/{$course->id}/catatan.docx",
            'mime' => 'text/html',
        ]);
        $docxResp = $this->actingAs($student)->get(route('materials.preview', $docxMat))->assertOk();
        $this->assertStringContainsString('attachment', (string) $docxResp->headers->get('Content-Disposition'));

        // Link URL non-http(s) harus ditolak validasi
        $this->actingAs($lecturer)
            ->post(route('materials.store', $meeting), [
                'title' => 'Link Bahaya',
                'type' => Material::TYPE_LINK,
                'url' => 'ftp://example.test/file',
            ])->assertSessionHasErrors('url');

        // Submission preview menyertakan header keamanan
        $assignment = $course->assignments()->create([
            'meeting_id' => $meeting->id,
            'title' => 'Tugas Upload',
            'type' => Assignment::TYPE_TUGAS,
            'submission_mode' => Assignment::SUBMISSION_FILE,
            'mode' => Assignment::MODE_INDIVIDU,
            'max_score' => 100,
            'published' => true,
        ]);
        Storage::disk('local')->put("submissions/{$assignment->id}/jwb.pdf", "%PDF-1.4\n%%EOF\n");
        $sub = Submission::create([
            'assignment_id' => $assignment->id,
            'user_id' => $student->id,
            'file_path' => "submissions/{$assignment->id}/jwb.pdf",
            'status' => 'ontime',
            'submitted_at' => now(),
        ]);

        $subResp = $this->actingAs($lecturer)->get(route('submissions.preview', [$sub, 'slot' => 1]))->assertOk();
        $this->assertSame('nosniff', $subResp->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('sandbox', (string) $subResp->headers->get('Content-Security-Policy'));
    }

    public function test_quiz_review_blocked_before_submit_and_when_unpublished_plus_essay_validation(): void
    {
        ['lecturer' => $lecturer, 'student' => $student, 'course' => $course, 'meeting' => $meeting] = $this->seedCourse();

        $quiz = Assignment::create([
            'course_id' => $course->id,
            'meeting_id' => $meeting->id,
            'title' => 'Kuis Keamanan',
            'type' => Assignment::TYPE_KUIS,
            'delivery_mode' => Assignment::DELIVERY_INTERNAL,
            'mode' => Assignment::MODE_INDIVIDU,
            'max_score' => 100,
            'published' => true,
        ]);

        $qPg = QuizQuestion::create([
            'assignment_id' => $quiz->id,
            'type' => QuizQuestion::TYPE_PG,
            'question' => '1+1=?',
            'options' => ['A' => '2', 'B' => '3'],
            'correct_answer' => 'A',
            'points' => 50,
        ]);
        $qEssay = QuizQuestion::create([
            'assignment_id' => $quiz->id,
            'type' => QuizQuestion::TYPE_ESSAY,
            'question' => 'Jelaskan konsep.',
            'points' => 50,
        ]);

        // Mahasiswa mulai kuis (submitted_at masih null) -> review wajib diblokir 403
        $this->actingAs($student)->get(route('quizzes.take', $quiz))->assertOk();
        $sub = Submission::where('assignment_id', $quiz->id)->where('user_id', $student->id)->firstOrFail();

        $this->actingAs($student)->get(route('quizzes.review', $sub))->assertForbidden();

        // Kumpulkan jawaban -> review menjadi 200
        $this->actingAs($student)->post(route('quizzes.submit', $quiz), [
            'answers' => [$qPg->id => 'A', $qEssay->id => 'Penjelasan lengkap'],
        ])->assertRedirect(route('quizzes.review', $sub));

        $this->actingAs($student)->get(route('quizzes.review', $sub))->assertOk();

        // Nilai esai negatif ditolak, dan skor soal PG tidak boleh tertimpa via request esai
        $pgAnswer = QuizAnswer::where('submission_id', $sub->id)->where('quiz_question_id', $qPg->id)->firstOrFail();
        $essayAnswer = QuizAnswer::where('submission_id', $sub->id)->where('quiz_question_id', $qEssay->id)->firstOrFail();

        $this->actingAs($lecturer)
            ->post(route('quizzes.gradeEssays', $sub), ['scores' => [$essayAnswer->id => -10]])
            ->assertSessionHasErrors('scores.'.$essayAnswer->id);

        $this->actingAs($lecturer)
            ->post(route('quizzes.gradeEssays', $sub), ['scores' => [$pgAnswer->id => 0, $essayAnswer->id => 40]])
            ->assertRedirect();

        $this->assertEquals(50.0, (float) $pgAnswer->fresh()->score);
        $this->assertEquals(40.0, (float) $essayAnswer->fresh()->score);

        // Jika kuis di-unpublish oleh dosen, mahasiswa mendapat 404 di review
        $quiz->update(['published' => false]);
        $this->actingAs($student)->get(route('quizzes.review', $sub))->assertNotFound();
    }

    public function test_completed_course_monitoring_unenrolled_and_demoguard_protections(): void
    {
        ['lecturer' => $lecturer, 'student' => $student, 'course' => $course, 'meeting' => $meeting] = $this->seedCourse();
        $admin = User::factory()->admin()->create();

        // Monitoring mode membuka grades.index tidak boleh membuat GradeComponent di kelas orang lain
        $this->actingAs($admin)->get(route('grades.index', $course))->assertOk();
        $this->assertDatabaseCount('grade_components', 0);

        // Mahasiswa membuat thread saat masih terdaftar, lalu dikeluarkan dari kelas
        $thread = ForumThread::create(['course_id' => $course->id, 'user_id' => $student->id, 'title' => 'Tanya', 'content' => 'Isi']);
        $course->students()->detach($student->id);
        $this->actingAs($student)->put(route('forum.threads.update', $thread), ['title' => 'Edit', 'content' => 'Baru'])->assertForbidden();
        $this->actingAs($student)->delete(route('forum.threads.destroy', $thread))->assertForbidden();

        // Daftarkan lagi & tandai kelas selesai (read-only)
        $course->students()->attach($student->id, ['enrolled_at' => now()]);
        $groupAssignment = $course->assignments()->create([
            'meeting_id' => $meeting->id,
            'title' => 'Tugas Kelompok',
            'type' => Assignment::TYPE_TUGAS,
            'mode' => Assignment::MODE_KELOMPOK,
            'submission_mode' => Assignment::SUBMISSION_TEXT,
            'max_score' => 100,
            'published' => true,
        ]);
        $token = $meeting->tokens()->create([
            'token' => 'tok-test-completed',
            'code' => 'ABC123',
            'expires_at' => now()->addHour(),
        ]);

        $course->update(['status' => Course::STATUS_COMPLETED]);

        $this->actingAs($student)->post(route('forum.threads.store', $course), ['title' => 'Baru', 'content' => 'Coba'])->assertForbidden();
        $this->actingAs($student)->post(route('assignment-groups.store', $groupAssignment), ['members' => [$student->id]])->assertForbidden();
        $this->actingAs($student)->post(route('attendance.selfAttend', $meeting))->assertForbidden();
        $this->actingAs($lecturer)->patch(route('courses.regenerateCode', $course))->assertForbidden();
        $this->actingAs($student)->get(route('attendance.attend', $token->token))->assertOk()->assertSee('selesai');
        $this->assertDatabaseCount('attendances', 0);

        // DemoGuard memblokir resetPassword lewat route enrollment
        $course->update(['status' => Course::STATUS_ACTIVE]);
        $demoAdmin = User::factory()->admin()->create();
        config(['demo.enabled' => true]);
        $oldHash = $student->password;
        $this->actingAs($demoAdmin)
            ->post(route('enrollments.resetPassword', [$course, $student]))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame($oldHash, $student->fresh()->password);
    }

    public function test_attendance_preserves_qr_method_and_forum_reply_uses_forum_notification_type(): void
    {
        ['lecturer' => $lecturer, 'student' => $student, 'course' => $course, 'meeting' => $meeting] = $this->seedCourse();
        $student2 = User::factory()->create(['role' => User::ROLE_MAHASISWA, 'nim_nip' => '2109011002']);
        $course->students()->attach($student2->id, ['enrolled_at' => now()]);

        Attendance::create([
            'meeting_id' => $meeting->id,
            'user_id' => $student->id,
            'status' => 'hadir',
            'method' => 'qr',
        ]);

        // Dosen menyimpan manual: student (tetap hadir) harus tetap method=qr, student2 berubah jadi manual
        $this->actingAs($lecturer)->post(route('attendance.update', $meeting), [
            'statuses' => [
                $student->id => 'hadir',
                $student2->id => 'izin',
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('attendances', ['meeting_id' => $meeting->id, 'user_id' => $student->id, 'status' => 'hadir', 'method' => 'qr']);
        $this->assertDatabaseHas('attendances', ['meeting_id' => $meeting->id, 'user_id' => $student2->id, 'status' => 'izin', 'method' => 'manual']);

        // Forum reply memakai tipe 'forum' agar sinkron dengan filter & preferensi notifikasi
        $thread = ForumThread::create(['course_id' => $course->id, 'user_id' => $student->id, 'title' => 'Diskusi', 'content' => 'Pertanyaan']);
        $this->actingAs($lecturer)->post(route('forum.replies.store', $thread), ['content' => 'Jawaban dosen'])->assertRedirect();
        $this->assertDatabaseHas('notifications', ['user_id' => $student->id, 'type' => 'forum']);
    }

    public function test_lecturer_delete_checks_trashed_courses_and_force_delete_cleans_files(): void
    {
        Storage::fake('local');
        ['lecturer' => $lecturer, 'course' => $course, 'meeting' => $meeting] = $this->seedCourse();
        $admin = User::factory()->admin()->create();

        Storage::disk('local')->put("materials/{$course->id}/file.pdf", '%PDF-1.4');
        $meeting->materials()->create([
            'title' => 'File Modul',
            'type' => Material::TYPE_FILE,
            'path' => "materials/{$course->id}/file.pdf",
        ]);

        // Soft delete course -> akun dosen tetap tidak boleh dihapus karena punya kelas di tong sampah
        $course->delete();

        $blocked = false;
        try {
            app(LecturerAccount::class)->delete($lecturer, $admin);
        } catch (ValidationException $e) {
            $blocked = true;
        }
        $this->assertTrue($blocked);
        $this->assertDatabaseHas('users', ['id' => $lecturer->id]);

        // Hapus permanen kelas membersihkan berkas materi di disk
        $course->forceDelete();
        Storage::disk('local')->assertMissing("materials/{$course->id}/file.pdf");
    }

    public function test_absensi_export_includes_jumlah_and_neutralizes_formula_injection(): void
    {
        $lecturer = User::factory()->activeLecturer()->create();
        $student = User::factory()->create([
            'role' => User::ROLE_MAHASISWA,
            'name' => '=HYPERLINK("http://evil.test","Klik")',
            'nim_nip' => '+123456',
        ]);
        $course = Course::create([
            'user_id' => $lecturer->id,
            'name' => 'Ekspor Uji',
            'code' => 'EXP101',
            'semester' => 'Ganjil',
            'year' => 2026,
            'status' => Course::STATUS_ACTIVE,
            'join_code' => Course::generateJoinCode(),
        ]);
        $course->students()->attach($student->id, ['enrolled_at' => now()]);
        $m1 = $course->meetings()->create(['number' => 1, 'topic' => 'P1']);
        $course->meetings()->create(['number' => 2, 'topic' => 'P2']);
        Attendance::create(['meeting_id' => $m1->id, 'user_id' => $student->id, 'status' => 'hadir', 'method' => 'manual']);

        $export = new AbsensiExport($course);
        $this->assertSame(['NIM', 'Nama', 'P1', 'P2', 'Hadir', 'Jumlah', '%'], $export->headings());
        $rows = $export->array();
        $this->assertSame("'+123456", $rows[0][0]);
        $this->assertSame("'=HYPERLINK(\"http://evil.test\",\"Klik\")", $rows[0][1]);
        $this->assertSame('1/1', $rows[0][4]);
        $this->assertSame('1/2', $rows[0][5]);
        $this->assertSame('100%', $rows[0][6]);
    }
}
