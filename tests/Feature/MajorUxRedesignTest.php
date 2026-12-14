<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\Material;
use App\Models\Meeting;
use App\Models\QuizQuestion;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MajorUxRedesignTest extends TestCase
{
    use RefreshDatabase;

    private function makeCourse(User $lecturer, string $name = 'Ekonomi Manajerial', string $class = 'A'): Course
    {
        return Course::create([
            'user_id' => $lecturer->id,
            'name' => $name,
            'code' => 'EKO301',
            'class_name' => $class,
            'semester' => 'Ganjil',
            'year' => 2026,
            'status' => Course::STATUS_ACTIVE,
            'join_code' => Course::generateJoinCode(),
        ]);
    }

    public function test_endpoint_absensi_live_mengembalikan_jumlah_hadir_dan_menolak_non_pemilik(): void
    {
        $lecturer = User::factory()->activeLecturer()->create();
        $otherLecturer = User::factory()->activeLecturer()->create();
        $studentA = User::factory()->create(['role' => User::ROLE_MAHASISWA]);
        $studentB = User::factory()->create(['role' => User::ROLE_MAHASISWA]);

        $course = $this->makeCourse($lecturer);
        $course->students()->attach([$studentA->id, $studentB->id]);

        $meeting = $course->meetings()->create([
            'number' => 1,
            'topic' => 'Permintaan & Penawaran',
            'type' => Meeting::TYPE_TATAP_MUKA,
            'date' => today(),
        ]);

        Attendance::create([
            'meeting_id' => $meeting->id,
            'user_id' => $studentA->id,
            'status' => 'hadir',
            'method' => 'qr',
        ]);

        $this->actingAs($lecturer)
            ->getJson(route('attendance.live', $meeting))
            ->assertOk()
            ->assertJson([
                'total' => 2,
                'recorded' => 1,
                'hadir' => 1,
                'izin' => 0,
                'sakit' => 0,
                'alpa' => 0,
            ]);

        $this->actingAs($otherLecturer)->getJson(route('attendance.live', $meeting))->assertForbidden();
        $this->actingAs($studentA)->getJson(route('attendance.live', $meeting))->assertForbidden();
    }

    public function test_buat_tugas_mendukung_auto_komponen_draft_dan_rubrik_inline(): void
    {
        $lecturer = User::factory()->activeLecturer()->create();
        $course = $this->makeCourse($lecturer);
        $meeting = $course->meetings()->create([
            'number' => 1,
            'topic' => 'Pendahuluan',
            'type' => Meeting::TYPE_TATAP_MUKA,
        ]);
        $tugasComp = $course->gradeComponents()->create([
            'name' => 'Tugas',
            'type' => 'tugas',
            'weight' => 30,
        ]);

        $this->actingAs($lecturer)
            ->get(route('assignments.create', [$course, 'type' => 'tugas']))
            ->assertOk()
            ->assertSee('value="'.$tugasComp->id.'" selected', false)
            ->assertSee('Simpan Draft');

        $this->actingAs($lecturer)
            ->post(route('assignments.store', $course), [
                'type' => 'tugas',
                'meeting_id' => $meeting->id,
                'title' => 'Laporan Pasar Oligopoli',
                'submission_mode' => Assignment::SUBMISSION_FILE,
                'mode' => Assignment::MODE_INDIVIDU,
                'max_score' => 100,
                'grade_component_id' => $tugasComp->id,
                'published' => '0',
                'rubric_criteria' => [
                    ['name' => 'Ketajaman Analisis', 'max_points' => 60],
                    ['name' => 'Kerapian Data', 'max_points' => 40],
                ],
            ])
            ->assertRedirect();

        $assignment = $course->assignments()->where('title', 'Laporan Pasar Oligopoli')->first();
        $this->assertNotNull($assignment);
        $this->assertFalse($assignment->published);
        $this->assertCount(2, $assignment->rubricCriteria);
    }

    public function test_rincian_nilai_mahasiswa_menampilkan_breakdown_per_tugas_dan_feedback(): void
    {
        $lecturer = User::factory()->activeLecturer()->create();
        $student = User::factory()->create(['role' => User::ROLE_MAHASISWA]);
        $course = $this->makeCourse($lecturer);
        $course->students()->attach($student->id, ['enrolled_at' => now()]);

        $comp = $course->gradeComponents()->create(['name' => 'Tugas', 'type' => 'tugas', 'weight' => 100]);
        $assignment = $course->assignments()->create([
            'grade_component_id' => $comp->id,
            'title' => 'Esai Elastisitas',
            'type' => Assignment::TYPE_TUGAS,
            'max_score' => 100,
            'published' => true,
        ]);
        Submission::create([
            'assignment_id' => $assignment->id,
            'user_id' => $student->id,
            'answer_text' => 'Jawaban mahasiswa',
            'submitted_at' => now(),
            'score' => 92,
            'feedback' => 'Analisis sangat tajam.',
        ]);

        $this->actingAs($student)
            ->get(route('grades.index', $course))
            ->assertOk()
            ->assertSee('Esai Elastisitas')
            ->assertSee('Analisis sangat tajam.');
    }

    public function test_duplikasi_soal_kuis_dan_pembatasan_pemilik(): void
    {
        $lecturer = User::factory()->activeLecturer()->create();
        $otherLecturer = User::factory()->activeLecturer()->create();
        $course = $this->makeCourse($lecturer);
        $quiz = $course->assignments()->create([
            'title' => 'Kuis Mikroekonomi',
            'type' => Assignment::TYPE_KUIS,
            'delivery_mode' => Assignment::DELIVERY_INTERNAL,
            'max_score' => 100,
            'published' => true,
        ]);
        $question = $quiz->questions()->create([
            'question' => 'Kurva permintaan memiliki slope?',
            'type' => QuizQuestion::TYPE_PG,
            'options' => ['A' => 'Negatif', 'B' => 'Positif'],
            'correct_answer' => 'A',
            'points' => 10,
        ]);

        $this->actingAs($lecturer)
            ->post(route('quizzes.questions.duplicate', $question))
            ->assertRedirect();

        $this->assertSame(2, $quiz->questions()->count());

        $this->actingAs($otherLecturer)
            ->post(route('quizzes.questions.duplicate', $question))
            ->assertForbidden();
    }

    public function test_pencarian_cepat_command_palette_terfilter_hak_akses(): void
    {
        $lecturer = User::factory()->activeLecturer()->create();
        $student = User::factory()->create(['role' => User::ROLE_MAHASISWA]);
        $course = $this->makeCourse($lecturer, 'Strategi Bisnis');
        $course->students()->attach($student->id, ['enrolled_at' => now()]);

        $openMeeting = $course->meetings()->create(['number' => 1, 'topic' => 'Visi Misi', 'type' => Meeting::TYPE_TATAP_MUKA, 'date' => today()]);
        $futureMeeting = $course->meetings()->create(['number' => 2, 'topic' => 'Rahasia Masa Depan', 'type' => Meeting::TYPE_TATAP_MUKA, 'date' => today()->addDays(5)]);

        Material::create(['meeting_id' => $openMeeting->id, 'title' => 'Modul Strategi Terbuka', 'type' => Material::TYPE_LINK, 'url' => 'https://example.com/1']);
        Material::create(['meeting_id' => $futureMeeting->id, 'title' => 'Modul Strategi Terkunci', 'type' => Material::TYPE_LINK, 'url' => 'https://example.com/2']);

        $course->assignments()->create(['title' => 'Tugas Strategi Publik', 'type' => Assignment::TYPE_TUGAS, 'published' => true]);
        $course->assignments()->create(['title' => 'Tugas Strategi Draft', 'type' => Assignment::TYPE_TUGAS, 'published' => false]);

        $this->actingAs($student)
            ->getJson(route('search.quick', ['q' => 'Strategi']))
            ->assertOk()
            ->assertSee('Strategi Bisnis')
            ->assertSee('Modul Strategi Terbuka')
            ->assertSee('Tugas Strategi Publik')
            ->assertDontSee('Modul Strategi Terkunci')
            ->assertDontSee('Tugas Strategi Draft');

        $this->actingAs($lecturer)
            ->getJson(route('search.quick', ['q' => 'Strategi']))
            ->assertOk()
            ->assertSee('Modul Strategi Terkunci')
            ->assertSee('Tugas Strategi Draft');
    }

    public function test_dashboard_admin_tampilkan_pintasan_ai_dan_tombol_aktifkan_dosen(): void
    {
        $admin = User::factory()->admin()->create();
        $pending = User::factory()->create([
            'role' => User::ROLE_DOSEN,
            'name' => 'Calon Dosen Baru',
            'lecturer_activated_at' => null,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Integrasi AI')
            ->assertSee(route('admin.ai.edit'))
            ->assertSee('Calon Dosen Baru')
            ->assertSee(route('admin.lecturers.activate', $pending));
    }
}
