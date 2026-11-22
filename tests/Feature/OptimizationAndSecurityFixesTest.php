<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AssignmentGroup;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\GradeComponent;
use App\Models\GradeScore;
use App\Models\Meeting;
use App\Models\Notification;
use App\Models\QuizQuestion;
use App\Models\Submission;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\GradeCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class OptimizationAndSecurityFixesTest extends TestCase
{
    use RefreshDatabase;

    private function makeLecturer(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_DOSEN,
            'is_admin' => false,
            'lecturer_activated_at' => now(),
        ]);
    }

    private function makeAdmin(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_DOSEN,
            'is_admin' => true,
            'lecturer_activated_at' => now(),
        ]);
    }

    private function makeStudent(string $nim = '2109010001'): User
    {
        return User::factory()->create([
            'role' => User::ROLE_MAHASISWA,
            'nim_nip' => $nim,
        ]);
    }

    private function makeCourse(User $lecturer, array $overrides = []): Course
    {
        return Course::create(array_merge([
            'user_id' => $lecturer->id,
            'name' => 'Manajemen Operasional',
            'code' => 'MGT101',
            'join_code' => Course::generateJoinCode(),
            'semester' => 'Ganjil',
            'year' => 2026,
            'status' => Course::STATUS_ACTIVE,
        ], $overrides));
    }

    public function test_attendance_bulk_student_percents_match_grid(): void
    {
        $dosen = $this->makeLecturer();
        $mhs1 = $this->makeStudent('2109010001');
        $mhs2 = $this->makeStudent('2109010002');

        $course1 = $this->makeCourse($dosen, ['name' => 'Kelas A']);
        $course2 = $this->makeCourse($dosen, ['name' => 'Kelas B']);
        $course1->students()->attach([$mhs1->id, $mhs2->id]);
        $course2->students()->attach([$mhs1->id]);

        $m1 = Meeting::create(['course_id' => $course1->id, 'number' => 1, 'topic' => 'P1']);
        $m2 = Meeting::create(['course_id' => $course1->id, 'number' => 2, 'topic' => 'P2']);
        $m3 = Meeting::create(['course_id' => $course1->id, 'number' => 3, 'topic' => 'P3']); // belum ada sesi

        Attendance::create(['meeting_id' => $m1->id, 'user_id' => $mhs1->id, 'status' => 'hadir', 'method' => 'manual']);
        Attendance::create(['meeting_id' => $m1->id, 'user_id' => $mhs2->id, 'status' => 'alpa', 'method' => 'manual']);
        Attendance::create(['meeting_id' => $m2->id, 'user_id' => $mhs2->id, 'status' => 'hadir', 'method' => 'manual']);

        $service = new AttendanceService;
        $grid1 = $service->gridForCourse($course1);
        $bulk = $service->studentPercentsForCourses([$course1->id, $course2->id], $mhs1->id);

        $this->assertSame($grid1['summary'][$mhs1->id]['percent'], $bulk[$course1->id]);
        $this->assertSame(50.0, $bulk[$course1->id]);
        $this->assertNull($bulk[$course2->id]);
        $this->assertSame(50.0, $service->studentPercent($course1, $mhs1->id));
    }

    public function test_grade_calculator_for_student_matches_for_course(): void
    {
        $dosen = $this->makeLecturer();
        $mhs1 = $this->makeStudent('2109010001');
        $mhs2 = $this->makeStudent('2109010002');
        $course = $this->makeCourse($dosen);
        $course->students()->attach([$mhs1->id, $mhs2->id]);

        $meeting = Meeting::create(['course_id' => $course->id, 'number' => 1, 'topic' => 'P1']);
        Attendance::create(['meeting_id' => $meeting->id, 'user_id' => $mhs1->id, 'status' => 'hadir', 'method' => 'manual']);

        $compAtt = GradeComponent::create(['course_id' => $course->id, 'name' => 'Kehadiran', 'type' => 'kehadiran', 'weight' => 20]);
        $compTugas = GradeComponent::create(['course_id' => $course->id, 'name' => 'Tugas', 'type' => 'tugas', 'weight' => 50]);
        $compUas = GradeComponent::create(['course_id' => $course->id, 'name' => 'UAS', 'type' => 'uas', 'weight' => 30]);

        $assignment = Assignment::create([
            'course_id' => $course->id,
            'meeting_id' => $meeting->id,
            'grade_component_id' => $compTugas->id,
            'title' => 'Tugas Kelompok 1',
            'type' => Assignment::TYPE_TUGAS,
            'mode' => Assignment::MODE_KELOMPOK,
            'max_score' => 100,
            'published' => true,
        ]);

        $group = AssignmentGroup::create(['assignment_id' => $assignment->id, 'name' => 'Kelompok 1', 'leader_id' => $mhs2->id]);
        $group->members()->attach([$mhs1->id, $mhs2->id]);
        Submission::create([
            'assignment_id' => $assignment->id,
            'user_id' => $mhs2->id,
            'assignment_group_id' => $group->id,
            'score' => 80,
            'status' => 'ontime',
            'submitted_at' => now(),
        ]);

        GradeScore::create(['grade_component_id' => $compUas->id, 'user_id' => $mhs1->id, 'score' => 90]);

        $calc = new GradeCalculator;
        $courseData = $calc->forCourse($course);
        $expectedRow = $courseData['rows']->firstWhere('student.id', $mhs1->id);
        $studentData = $calc->forStudent($course, $mhs1);

        $this->assertSame($expectedRow['components'], $studentData['row']['components']);
        $this->assertSame($expectedRow['overrides'], $studentData['row']['overrides']);
        $this->assertSame($expectedRow['final'], $studentData['row']['final']);
        $this->assertSame($expectedRow['letter'], $studentData['row']['letter']);
        $this->assertSame(87.0, $studentData['row']['final']); // 100*0.2 + 80*0.5 + 90*0.3 = 87
    }

    public function test_analytics_endpoint_avoids_n_plus_one_attendance_queries(): void
    {
        $dosen = $this->makeLecturer();
        $mhs1 = $this->makeStudent('2109010001');
        $mhs2 = $this->makeStudent('2109010002');
        $course = $this->makeCourse($dosen);
        $course->students()->attach([$mhs1->id, $mhs2->id]);

        for ($i = 1; $i <= 5; $i++) {
            $m = Meeting::create(['course_id' => $course->id, 'number' => $i, 'topic' => "Pertemuan $i"]);
            Attendance::create(['meeting_id' => $m->id, 'user_id' => $mhs1->id, 'status' => 'hadir', 'method' => 'manual']);
            Attendance::create(['meeting_id' => $m->id, 'user_id' => $mhs2->id, 'status' => 'alpa', 'method' => 'manual']);
        }

        DB::enableQueryLog();
        $response = $this->actingAs($dosen)->getJson(route('analytics.data', $course));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertOk()
            ->assertJsonPath('attendanceTrend.labels', ['P1', 'P2', 'P3', 'P4', 'P5'])
            ->assertJsonPath('attendanceTrend.values', [50, 50, 50, 50, 50]);

        $attendanceQueries = collect($queries)->filter(fn ($q) => str_contains($q['query'], 'attendances'));
        $this->assertLessThanOrEqual(1, $attendanceQueries->count());
    }

    public function test_unpublished_assignments_are_hidden_from_students_everywhere(): void
    {
        $dosen = $this->makeLecturer();
        $mhs = $this->makeStudent();
        $course = $this->makeCourse($dosen);
        $course->students()->attach($mhs->id);
        $meeting = Meeting::create(['course_id' => $course->id, 'number' => 1, 'topic' => 'P1']);

        $draftTask = Assignment::create([
            'course_id' => $course->id,
            'meeting_id' => $meeting->id,
            'title' => 'Rahasia Draft Tugas',
            'type' => Assignment::TYPE_TUGAS,
            'submission_mode' => Assignment::SUBMISSION_TEXT,
            'max_score' => 100,
            'published' => false,
        ]);

        $draftQuiz = Assignment::create([
            'course_id' => $course->id,
            'meeting_id' => $meeting->id,
            'title' => 'Rahasia Draft Kuis',
            'type' => Assignment::TYPE_KUIS,
            'delivery_mode' => Assignment::DELIVERY_INTERNAL,
            'max_score' => 100,
            'published' => false,
        ]);
        QuizQuestion::create([
            'assignment_id' => $draftQuiz->id,
            'type' => QuizQuestion::TYPE_PG,
            'question' => '1+1?',
            'options' => ['A' => '1', 'B' => '2'],
            'correct_answer' => 'B',
            'points' => 10,
        ]);

        // Global search hides drafts from students
        $this->actingAs($mhs)->get(route('search', ['q' => 'Rahasia']))
            ->assertOk()
            ->assertDontSee('Rahasia Draft Tugas')
            ->assertDontSee('Rahasia Draft Kuis');

        // Lecturer still sees drafts in search
        $this->actingAs($dosen)->get(route('search', ['q' => 'Rahasia']))
            ->assertOk()
            ->assertSee('Rahasia Draft Tugas');

        // Direct show/submit/take routes return 404 for students
        $this->actingAs($mhs)->get(route('assignments.show', $draftTask))->assertNotFound();
        $this->actingAs($mhs)->post(route('submissions.store', $draftTask), ['answer_text' => 'Jawaban'])->assertNotFound();
        $this->actingAs($mhs)->get(route('quizzes.take', $draftQuiz))->assertNotFound();
    }

    public function test_quiz_duration_is_enforced_on_server_side(): void
    {
        $dosen = $this->makeLecturer();
        $mhs = $this->makeStudent();
        $course = $this->makeCourse($dosen);
        $course->students()->attach($mhs->id);
        $meeting = Meeting::create(['course_id' => $course->id, 'number' => 1, 'topic' => 'P1']);

        $quiz = Assignment::create([
            'course_id' => $course->id,
            'meeting_id' => $meeting->id,
            'title' => 'Kuis Berbatas Waktu',
            'type' => Assignment::TYPE_KUIS,
            'delivery_mode' => Assignment::DELIVERY_INTERNAL,
            'duration_minutes' => 10,
            'max_score' => 100,
            'published' => true,
        ]);

        $question = QuizQuestion::create([
            'assignment_id' => $quiz->id,
            'type' => QuizQuestion::TYPE_PG,
            'question' => '2+2?',
            'options' => ['A' => '3', 'B' => '4'],
            'correct_answer' => 'B',
            'points' => 10,
        ]);

        // Attempt started 15 minutes ago (> 10 min + 60s grace)
        $submission = Submission::create([
            'assignment_id' => $quiz->id,
            'user_id' => $mhs->id,
            'status' => 'ontime',
            'started_at' => now()->subMinutes(15),
        ]);

        $this->actingAs($mhs)
            ->post(route('quizzes.submit', $quiz), ['answers' => [$question->id => 'B']])
            ->assertRedirect(route('quizzes.review', $submission))
            ->assertSessionHas('error');

        $submission->refresh();
        $this->assertNotNull($submission->submitted_at);
        $this->assertSame('late', $submission->status);
        $this->assertEquals(0, (float) $submission->score);
    }

    public function test_send_reminders_handles_groups_in_progress_quizzes_and_completed_courses(): void
    {
        $dosen = $this->makeLecturer();
        $mhsGroupSubmitter = $this->makeStudent('2109010001');
        $mhsGroupMember = $this->makeStudent('2109010002');
        $mhsQuizInProgress = $this->makeStudent('2109010003');
        $mhsCompletedCourse = $this->makeStudent('2109010004');

        $activeCourse = $this->makeCourse($dosen, ['status' => Course::STATUS_ACTIVE]);
        $activeCourse->students()->attach([$mhsGroupSubmitter->id, $mhsGroupMember->id, $mhsQuizInProgress->id]);

        $completedCourse = $this->makeCourse($dosen, ['name' => 'Kelas Selesai', 'status' => Course::STATUS_COMPLETED]);
        $completedCourse->students()->attach([$mhsCompletedCourse->id]);

        $tomorrow = now()->addDay()->setTime(12, 0);

        // 1. Tugas kelompok yang sudah dikumpulkan oleh salah satu anggota
        $groupAssignment = Assignment::create([
            'course_id' => $activeCourse->id,
            'title' => 'Tugas Kelompok',
            'type' => Assignment::TYPE_TUGAS,
            'mode' => Assignment::MODE_KELOMPOK,
            'deadline' => $tomorrow,
            'max_score' => 100,
            'published' => true,
        ]);
        $group = AssignmentGroup::create(['assignment_id' => $groupAssignment->id, 'name' => 'G1', 'leader_id' => $mhsGroupSubmitter->id]);
        $group->members()->attach([$mhsGroupSubmitter->id, $mhsGroupMember->id]);
        Submission::create([
            'assignment_id' => $groupAssignment->id,
            'user_id' => $mhsGroupSubmitter->id,
            'assignment_group_id' => $group->id,
            'status' => 'ontime',
            'submitted_at' => now(),
        ]);

        // 2. Kuis yang baru dimulai (submitted_at = null)
        $quiz = Assignment::create([
            'course_id' => $activeCourse->id,
            'title' => 'Kuis Besok',
            'type' => Assignment::TYPE_KUIS,
            'delivery_mode' => Assignment::DELIVERY_INTERNAL,
            'deadline' => $tomorrow,
            'max_score' => 100,
            'published' => true,
        ]);
        Submission::create([
            'assignment_id' => $quiz->id,
            'user_id' => $mhsQuizInProgress->id,
            'status' => 'ontime',
            'started_at' => now(),
            'submitted_at' => null,
        ]);

        // 3. Tugas di kelas yang sudah selesai
        Assignment::create([
            'course_id' => $completedCourse->id,
            'title' => 'Tugas Kelas Selesai',
            'type' => Assignment::TYPE_TUGAS,
            'deadline' => $tomorrow,
            'max_score' => 100,
            'published' => true,
        ]);

        Artisan::call('lms:send-reminders');

        // Anggota kelompok yang kelompoknya sudah mengumpulkan TIDAK mendapat reminder untuk Tugas Kelompok
        $this->assertDatabaseMissing('notifications', [
            'user_id' => $mhsGroupMember->id,
            'type' => 'reminder',
            'link' => route('assignments.show', $groupAssignment),
        ]);

        // Mahasiswa yang baru mulai kuis (belum submit) TETAP mendapat reminder
        $this->assertDatabaseHas('notifications', [
            'user_id' => $mhsQuizInProgress->id,
            'type' => 'reminder',
            'link' => route('assignments.show', $quiz),
        ]);

        // Mahasiswa di kelas selesai TIDAK mendapat reminder
        $this->assertSame(0, Notification::where('user_id', $mhsCompletedCourse->id)->count());
    }

    public function test_csv_import_supports_semicolon_delimiter_and_utf8_bom(): void
    {
        $dosen = $this->makeLecturer();
        $admin = $this->makeAdmin();
        $course = $this->makeCourse($dosen);

        $bom = "\xEF\xBB\xBF";
        $csvCourse = $bom."nama;email;nim\nAndi Pratama;andi@contoh.ac.id;2109010101\nBudi Santoso;budi@contoh.ac.id;2109010102\n";
        $file1 = UploadedFile::fake()->createWithContent('mahasiswa.csv', $csvCourse);

        $this->actingAs($dosen)
            ->post(route('enrollments.import', $course), ['file' => $file1])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('users', ['email' => 'andi@contoh.ac.id', 'name' => 'Andi Pratama', 'nim_nip' => '2109010101']);
        $this->assertSame(2, $course->students()->count());

        $csvAdmin = $bom."nama;email;nim\nCitra Dewi;citra@contoh.ac.id;2109010103\n";
        $file2 = UploadedFile::fake()->createWithContent('admin-mhs.csv', $csvAdmin);

        $this->actingAs($admin)
            ->post(route('admin.students.import'), ['file' => $file2])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('users', ['email' => 'citra@contoh.ac.id', 'name' => 'Citra Dewi', 'nim_nip' => '2109010103']);
    }

    public function test_join_course_route_has_throttle_middleware(): void
    {
        $route = Route::getRoutes()->getByName('enrollments.join');
        $this->assertNotNull($route);
        $this->assertContains('throttle:15,1', $route->gatherMiddleware());
    }
}
