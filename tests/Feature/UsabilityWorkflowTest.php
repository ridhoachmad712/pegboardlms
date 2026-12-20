<?php

namespace Tests\Feature;

use App\Http\Controllers\MeetingController;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\GradeComponent;
use App\Models\Material;
use App\Models\Meeting;
use App\Models\QuizQuestion;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UsabilityWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function createCourse(User $lecturer, string $name = 'Manajemen Keuangan', string $className = 'A'): Course
    {
        return Course::create([
            'user_id' => $lecturer->id,
            'name' => $name,
            'code' => 'MNJ201',
            'class_name' => $className,
            'semester' => 'Ganjil',
            'year' => 2026,
            'status' => Course::STATUS_ACTIVE,
            'join_code' => Course::generateJoinCode(),
        ]);
    }

    public function test_course_switcher_tampil_dan_mengikuti_tab_aktif(): void
    {
        $lecturer = User::factory()->activeLecturer()->create();
        $courseA = $this->createCourse($lecturer, 'Manajemen Keuangan', 'Kelas A');
        $courseB = $this->createCourse($lecturer, 'Manajemen Keuangan', 'Kelas B');

        $this->actingAs($lecturer)
            ->get(route('attendance.index', $courseA))
            ->assertOk()
            ->assertSee('Pindah ke kelas lain')
            ->assertSee(route('attendance.index', $courseB));
    }

    public function test_dosen_melihat_badge_perlu_dinilai_di_tugas_dan_subnav_serta_tautan_nilai_belum_tertaut(): void
    {
        $lecturer = User::factory()->activeLecturer()->create();
        $student = User::factory()->create(['role' => User::ROLE_MAHASISWA]);
        $course = $this->createCourse($lecturer);
        $course->students()->attach($student->id, ['enrolled_at' => now()]);

        $course->gradeComponents()->create([
            'name' => 'Tugas',
            'type' => 'tugas',
            'weight' => 100,
        ]);

        $ungradedAssignment = $course->assignments()->create([
            'title' => 'Analisis Kasus 1',
            'type' => Assignment::TYPE_TUGAS,
            'published' => true,
            'max_score' => 100,
        ]);
        Submission::create([
            'assignment_id' => $ungradedAssignment->id,
            'user_id' => $student->id,
            'answer_text' => 'Jawaban mahasiswa',
            'submitted_at' => now(),
        ]);

        $unlinkedGraded = $course->assignments()->create([
            'title' => 'Tugas Tanpa Komponen',
            'type' => Assignment::TYPE_TUGAS,
            'published' => true,
            'grade_component_id' => null,
            'max_score' => 100,
        ]);
        Submission::create([
            'assignment_id' => $unlinkedGraded->id,
            'user_id' => $student->id,
            'answer_text' => 'Sudah dinilai',
            'submitted_at' => now(),
            'score' => 88,
        ]);

        $this->actingAs($lecturer)
            ->get(route('assignments.index', $course))
            ->assertOk()
            ->assertSee('1 perlu dinilai')
            ->assertSee('Mulai menilai')
            ->assertSee('Lainnya');

        $this->actingAs($lecturer)
            ->get(route('grades.index', $course))
            ->assertOk()
            ->assertSee('Tugas Tanpa Komponen')
            ->assertSee(route('assignments.edit', $unlinkedGraded));
    }

    public function test_mahasiswa_melihat_kartu_absensi_aktif_langsung_di_beranda_kelas(): void
    {
        $lecturer = User::factory()->activeLecturer()->create();
        $student = User::factory()->create(['role' => User::ROLE_MAHASISWA]);
        $course = $this->createCourse($lecturer);
        $course->students()->attach($student->id, ['enrolled_at' => now()]);

        $meeting = $course->meetings()->create([
            'number' => 1,
            'topic' => 'Pengantar Pasar Modal',
            'type' => Meeting::TYPE_MANDIRI,
            'date' => today(),
            'attend_opens_at' => now()->subMinutes(10),
            'attend_closes_at' => now()->addHour(),
        ]);

        $this->actingAs($student)
            ->get(route('courses.show', $course))
            ->assertOk()
            ->assertSee('Absensi sedang dibuka')
            ->assertSee(route('attendance.selfAttend', $meeting));
    }

    public function test_duplikasi_tugas_menyalin_berkas_instruksi_rubrik_dan_komponen_sebagai_draft(): void
    {
        Storage::fake('local');

        $lecturer = User::factory()->activeLecturer()->create();
        $otherLecturer = User::factory()->activeLecturer()->create();
        $sourceCourse = $this->createCourse($lecturer, 'Riset Operasi', 'A');
        $targetCourse = $this->createCourse($lecturer, 'Riset Operasi', 'B');
        $otherCourse = $this->createCourse($otherLecturer, 'Kelas Orang Lain', 'Z');

        $srcComp = $sourceCourse->gradeComponents()->create(['name' => 'Tugas', 'type' => 'tugas', 'weight' => 40]);
        $tgtComp = $targetCourse->gradeComponents()->create(['name' => 'Tugas', 'type' => 'tugas', 'weight' => 40]);

        $srcPath = 'assignment-instructions/'.$sourceCourse->id.'/panduan.pdf';
        Storage::disk('local')->put($srcPath, 'PDF_CONTENT');

        $assignment = $sourceCourse->assignments()->create([
            'grade_component_id' => $srcComp->id,
            'title' => 'Optimasi Linear',
            'description' => 'Kerjakan studi kasus.',
            'grading_guide' => 'Cek formulasi fungsi tujuan.',
            'instruction_file_path' => $srcPath,
            'instruction_file_name' => 'panduan.pdf',
            'instruction_file_mime' => 'application/pdf',
            'instruction_file_size' => 11,
            'type' => Assignment::TYPE_TUGAS,
            'mode' => Assignment::MODE_INDIVIDU,
            'submission_mode' => Assignment::SUBMISSION_FILE,
            'max_score' => 100,
            'published' => true,
        ]);
        $assignment->rubricCriteria()->create(['name' => 'Model Matematika', 'max_points' => 60, 'position' => 0]);
        $assignment->rubricCriteria()->create(['name' => 'Interpretasi', 'max_points' => 40, 'position' => 1]);

        $this->actingAs($lecturer)
            ->post(route('assignments.duplicate', $assignment), [
                'target_course_id' => $targetCourse->id,
            ])
            ->assertRedirect();

        $copy = $targetCourse->assignments()->first();
        $this->assertNotNull($copy);
        $this->assertFalse($copy->published);
        $this->assertSame($tgtComp->id, $copy->grade_component_id);
        $this->assertSame('Optimasi Linear', $copy->title);
        $this->assertSame('Cek formulasi fungsi tujuan.', $copy->grading_guide);
        $this->assertCount(2, $copy->rubricCriteria);
        $this->assertNotSame($srcPath, $copy->instruction_file_path);
        Storage::disk('local')->assertExists($copy->instruction_file_path);

        // Tidak boleh menyalin ke kelas milik dosen lain
        $this->actingAs($lecturer)
            ->post(route('assignments.duplicate', $assignment), [
                'target_course_id' => $otherCourse->id,
            ])
            ->assertForbidden();
    }

    public function test_duplikasi_kuis_dan_pertemuan_beserta_materi_dan_soal(): void
    {
        Storage::fake('local');

        $lecturer = User::factory()->activeLecturer()->create();
        $sourceCourse = $this->createCourse($lecturer, 'Akuntansi Biaya', 'A');
        $targetCourse = $this->createCourse($lecturer, 'Akuntansi Biaya', 'B');

        // Kelas tujuan sudah punya P1 → salinan P1 harus otomatis jadi P2
        $targetCourse->meetings()->create([
            'number' => 1,
            'topic' => 'Pendahuluan Sudah Ada',
            'type' => Meeting::TYPE_TATAP_MUKA,
        ]);

        $meeting = $sourceCourse->meetings()->create([
            'number' => 1,
            'topic' => 'Harga Pokok Pesanan',
            'type' => Meeting::TYPE_TATAP_MUKA,
            'location' => 'Ruang 204',
        ]);

        $matPath = 'materials/'.$sourceCourse->id.'/modul1.pdf';
        Storage::disk('local')->put($matPath, 'MATERI_PDF');

        $meeting->materials()->create([
            'title' => 'Modul Job Order Costing',
            'type' => Material::TYPE_FILE,
            'path' => $matPath,
            'mime' => 'application/pdf',
            'size' => 10,
        ]);

        $quiz = $sourceCourse->assignments()->create([
            'meeting_id' => $meeting->id,
            'title' => 'Kuis 1',
            'type' => Assignment::TYPE_KUIS,
            'delivery_mode' => Assignment::DELIVERY_INTERNAL,
            'duration_minutes' => 20,
            'max_score' => 100,
            'published' => true,
        ]);
        $quiz->questions()->create([
            'question' => 'Apa definisi biaya overhead?',
            'type' => QuizQuestion::TYPE_ESSAY,
            'grading_guide' => 'Biaya tidak langsung produksi.',
            'points' => 50,
        ]);

        $this->actingAs($lecturer)
            ->post(route('meetings.duplicate', $meeting), [
                'target_course_id' => $targetCourse->id,
                'include_materials' => '1',
                'include_assignments' => '1',
            ])
            ->assertRedirect(route('courses.show', $targetCourse));

        $copiedMeeting = $targetCourse->meetings()->where('topic', 'Harga Pokok Pesanan')->first();
        $this->assertNotNull($copiedMeeting);
        $this->assertSame(2, $copiedMeeting->number);

        $copiedMat = $copiedMeeting->materials()->first();
        $this->assertNotNull($copiedMat);
        $this->assertNotSame($matPath, $copiedMat->path);
        Storage::disk('local')->assertExists($copiedMat->path);

        $copiedQuiz = $copiedMeeting->assignments()->first();
        $this->assertNotNull($copiedQuiz);
        $this->assertFalse($copiedQuiz->published);
        $this->assertCount(1, $copiedQuiz->questions);
    }

    public function test_duplikasi_pertemuan_ditolak_jika_kelas_tujuan_sudah_penuh(): void
    {
        $lecturer = User::factory()->activeLecturer()->create();
        $sourceCourse = $this->createCourse($lecturer, 'Statistika', 'A');
        $targetCourse = $this->createCourse($lecturer, 'Statistika', 'B');

        $meeting = $sourceCourse->meetings()->create([
            'number' => 1,
            'topic' => 'Distribusi Probabilitas',
            'type' => Meeting::TYPE_TATAP_MUKA,
        ]);

        for ($i = 1; $i <= MeetingController::MAX_MEETINGS; $i++) {
            $targetCourse->meetings()->create([
                'number' => $i,
                'topic' => 'Pertemuan '.$i,
                'type' => Meeting::TYPE_TATAP_MUKA,
            ]);
        }

        $this->actingAs($lecturer)
            ->post(route('meetings.duplicate', $meeting), [
                'target_course_id' => $targetCourse->id,
            ])
            ->assertSessionHasErrors('target_course_id');
    }

    public function test_dosen_dapat_mengatur_jumlah_pertemuan_dan_menyelesaikan_kelas_sesuai_target(): void
    {
        $lecturer = User::factory()->activeLecturer()->create();
        $student = User::factory()->create(['role' => User::ROLE_MAHASISWA]);

        $this->actingAs($lecturer)->post(route('courses.store'), [
            'name' => 'Manajemen Operasional',
            'code' => 'MNO101',
            'semester' => 'Ganjil',
            'year' => 2026,
            'default_meeting_type' => Meeting::TYPE_TATAP_MUKA,
            'target_meetings' => 4,
        ])->assertRedirect();

        $course = Course::where('code', 'MNO101')->firstOrFail();
        $this->assertSame(4, $course->targetMeetings());
        $course->students()->attach($student->id, ['enrolled_at' => now()]);

        $comp = $course->gradeComponents()->create([
            'name' => 'Ujian',
            'type' => 'uts',
            'weight' => 100,
        ]);
        // Komponen sisa berbobot 0% tanpa nilai tidak boleh memblokir penyelesaian kelas
        $course->gradeComponents()->create([
            'name' => 'Partisipasi',
            'type' => 'partisipasi',
            'weight' => 0,
        ]);
        \App\Models\GradeScore::create([
            'grade_component_id' => $comp->id,
            'user_id' => $student->id,
            'score' => 85,
        ]);

        // Generate 4 pertemuan sesuai target
        $this->actingAs($lecturer)->post(route('meetings.generate', $course), [
            'count' => 4,
            'first_date' => '2026-09-01',
            'interval_days' => 7,
            'type' => Meeting::TYPE_TATAP_MUKA,
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertSame(4, $course->meetings()->count());

        // Tambah pertemuan ke-5 ditolak karena sudah mencapai target 4
        $this->actingAs($lecturer)->post(route('meetings.store', $course), [
            'number' => 5,
            'topic' => 'Ekstra',
            'type' => Meeting::TYPE_TATAP_MUKA,
        ])->assertSessionHas('error');

        // Kelas dapat ditandai selesai dengan 4/4 pertemuan (tidak harus 16)
        $this->actingAs($lecturer)->patch(route('courses.complete', $course))
            ->assertRedirect()
            ->assertSessionHas('status');
        $this->assertTrue($course->fresh()->isCompleted());

        // Buka kembali dan naikkan target menjadi 6 -> tidak bisa langsung diselesaikan
        $this->actingAs($lecturer)->patch(route('courses.complete', $course))->assertRedirect();
        $this->actingAs($lecturer)->put(route('courses.update', $course), [
            'name' => 'Manajemen Operasional',
            'code' => 'MNO101',
            'semester' => 'Ganjil',
            'year' => 2026,
            'default_meeting_type' => Meeting::TYPE_TATAP_MUKA,
            'target_meetings' => 6,
        ])->assertRedirect();
        $this->assertSame(6, $course->fresh()->targetMeetings());

        $this->actingAs($lecturer)->get(route('courses.show', $course))
            ->assertOk()
            ->assertSee('4/6 pert.')
            ->assertSee('4 / 6 pertemuan');

        $this->actingAs($lecturer)->patch(route('courses.complete', $course))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertFalse($course->fresh()->isCompleted());
    }
}
