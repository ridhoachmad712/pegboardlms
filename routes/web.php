<?php

use App\Http\Controllers\Admin\ActivityController as AdminActivityController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\LecturerController as AdminLecturerController;
use App\Http\Controllers\Admin\SemesterController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\CourseController as AdminCourseController;
use App\Http\Controllers\Admin\StudentController as AdminStudentController;
use App\Http\Controllers\AiController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\AssignmentGroupController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\Auth\ActivationController;
use App\Http\Controllers\Auth\LecturerPasswordController;
use App\Http\Controllers\Auth\LecturerRegisterController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\ProfileController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EnrollmentController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\ForumController;
use App\Http\Controllers\GradeComponentController;
use App\Http\Controllers\GradeController;
use App\Http\Controllers\GradingController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\QuizController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RubricController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\StudentActivityController;
use App\Http\Controllers\SubmissionController;
use App\Http\Controllers\SyllabusController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'));

// --- Guest ---
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:6,1');

    // Pendaftaran mandiri mahasiswa via kode kelas (nonaktif di mode demo)
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:10,1');

    Route::get('/register/dosen', [LecturerRegisterController::class, 'create'])->name('register.lecturer');
    Route::post('/register/dosen', [LecturerRegisterController::class, 'store'])->middleware('throttle:5,1');

    // Akses 1-klik mode demo (controller menolak dengan 404 jika DEMO_MODE non-aktif)
    Route::post('/demo/{role}', [LoginController::class, 'demo'])
        ->whereIn('role', ['dosen', 'mahasiswa'])
        ->middleware('throttle:30,1')
        ->name('demo.login');
});

// --- Authenticated ---
Route::middleware(['auth', 'lecturer.active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/lecturer/change-password', [LecturerPasswordController::class, 'edit'])
        ->middleware('role:dosen')->name('lecturer.password.edit');
    Route::put('/lecturer/change-password', [LecturerPasswordController::class, 'update'])
        ->middleware(['role:dosen', 'throttle:6,1,lecturer-password-change:'])->name('lecturer.password.update');

    Route::get('/activation', [ActivationController::class, 'show'])->middleware('role:dosen')->name('activation.show');
    Route::post('/activation', [ActivationController::class, 'store'])
        ->middleware(['role:dosen', 'throttle:5,1'])->name('activation.store');

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/dosen', [DashboardController::class, 'dosen'])
        ->middleware('role:dosen')->name('dashboard.dosen');
    Route::get('/dashboard/mahasiswa', [DashboardController::class, 'mahasiswa'])
        ->middleware('role:mahasiswa')->name('dashboard.mahasiswa');
    Route::get('/activities', [StudentActivityController::class, 'index'])
        ->middleware('role:mahasiswa')->name('activities.index');

    // Panduan penggunaan (per role, dibaca dari auth() di view)
    Route::view('/panduan', 'panduan')->name('panduan');

    // Kalender jadwal & pencarian global
    Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar');
    Route::get('/search', [SearchController::class, 'index'])->middleware('throttle:60,1')->name('search');
    Route::get('/search/quick', [SearchController::class, 'quick'])->middleware('throttle:60,1')->name('search.quick');

    // Profil & kata sandi
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:6,1')->name('profile.password');

    // Gabung kelas via kode (mahasiswa)
    Route::get('/join', [EnrollmentController::class, 'showJoin'])->name('enrollments.join.show');
    Route::post('/join', [EnrollmentController::class, 'join'])
        ->middleware('throttle:15,1')->name('enrollments.join');

    // Kelas — index & show untuk kedua role (otorisasi di controller)
    Route::get('/courses', [CourseController::class, 'index'])->name('courses.index');
    Route::get('/courses/{course}', [CourseController::class, 'show'])->name('courses.show');
    Route::get('/courses/{course}/materials', [CourseController::class, 'materials'])->name('courses.materials');

    // Materi — preview (inline) & download untuk kedua role
    Route::get('/materials/{material}/preview', [MaterialController::class, 'preview'])->name('materials.preview');
    Route::get('/materials/{material}/download', [MaterialController::class, 'download'])->name('materials.download');

    // ===== Notifikasi =====
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/count', [NotificationController::class, 'count'])->name('notifications.count');
    Route::get('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.readAll');
    Route::put('/notifications/preferences', [NotificationController::class, 'updatePreferences'])->name('notifications.preferences');

    // ===== Tugas & Kuis (kedua role; otorisasi di controller) =====
    Route::get('/courses/{course}/assignments', [AssignmentController::class, 'index'])->name('assignments.index');
    Route::get('/assignments/{assignment}/instruction-file', [AssignmentController::class, 'downloadInstruction'])->name('assignments.instruction.download');
    Route::get('/assignments/{assignment}', [AssignmentController::class, 'show'])->name('assignments.show');
    Route::post('/assignments/{assignment}/submit', [SubmissionController::class, 'store'])
        ->middleware('throttle:20,1')->name('submissions.store');
    Route::get('/submissions/{submission}/preview/{slot?}', [SubmissionController::class, 'preview'])->where('slot', '[12]')->name('submissions.preview');
    Route::get('/submissions/{submission}/download/{slot?}', [SubmissionController::class, 'download'])->where('slot', '[12]')->name('submissions.download');
    Route::delete('/submissions/{submission}', [SubmissionController::class, 'destroy'])->name('submissions.destroy');

    // Kelompok tugas (mahasiswa membentuk; dosen boleh mengatur — otorisasi di controller)
    Route::post('/assignments/{assignment}/groups', [AssignmentGroupController::class, 'store'])->name('assignment-groups.store');
    Route::post('/assignment-groups/{group}/members', [AssignmentGroupController::class, 'addMember'])->name('assignment-groups.addMember');
    Route::delete('/assignment-groups/{group}/members/{member}', [AssignmentGroupController::class, 'removeMember'])->name('assignment-groups.removeMember');
    Route::delete('/assignment-groups/{group}', [AssignmentGroupController::class, 'destroy'])->name('assignment-groups.destroy');

    // Kuis — kerjakan & review (mahasiswa + dosen review)
    Route::get('/assignments/{assignment}/take', [QuizController::class, 'take'])->name('quizzes.take');
    Route::post('/assignments/{assignment}/take', [QuizController::class, 'submit'])
        ->middleware('throttle:20,1')->name('quizzes.submit');
    Route::get('/submissions/{submission}/review', [QuizController::class, 'review'])->name('quizzes.review');

    // ===== Penilaian (kedua role) =====
    Route::get('/courses/{course}/grades', [GradeController::class, 'index'])->name('grades.index');

    // ===== Pengumuman (kedua role lihat) =====
    Route::get('/courses/{course}/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');

    // ===== Forum (kedua role) =====
    Route::get('/courses/{course}/forum', [ForumController::class, 'index'])->name('forum.index');
    Route::post('/courses/{course}/forum', [ForumController::class, 'storeThread'])->name('forum.threads.store');
    Route::get('/forum/{thread}', [ForumController::class, 'show'])->name('forum.show');
    Route::post('/forum/{thread}/replies', [ForumController::class, 'storeReply'])->name('forum.replies.store');
    Route::put('/forum/{thread}', [ForumController::class, 'updateThread'])->name('forum.threads.update');
    Route::put('/forum-replies/{reply}', [ForumController::class, 'updateReply'])->name('forum.replies.update');
    Route::delete('/forum/{thread}', [ForumController::class, 'destroyThread'])->name('forum.threads.destroy');
    Route::delete('/forum-replies/{reply}', [ForumController::class, 'destroyReply'])->name('forum.replies.destroy');

    // ===== Kehadiran (kedua role) =====
    Route::get('/courses/{course}/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::get('/attend/{token}', [AttendanceController::class, 'attend'])
        ->middleware('throttle:20,1')->name('attendance.attend');
    // Swa-presensi mahasiswa (pertemuan Mandiri)
    Route::post('/meetings/{meeting}/self-attend', [AttendanceController::class, 'selfAttend'])
        ->middleware('throttle:20,1')->name('attendance.selfAttend');

    // ===== Silabus / RPS (kedua role lihat & unduh) =====
    Route::get('/courses/{course}/syllabus', [SyllabusController::class, 'show'])->name('syllabus.show');
    Route::get('/courses/{course}/syllabus/pdf', [SyllabusController::class, 'pdf'])
        ->middleware('throttle:20,1')->name('syllabus.pdf');

    // --- Khusus dosen ---
    Route::middleware('role:dosen')->group(function () {
        // CRUD kelas
        Route::get('/courses-create', [CourseController::class, 'create'])->name('courses.create');
        Route::post('/courses', [CourseController::class, 'store'])->name('courses.store');
        Route::get('/courses/{course}/edit', [CourseController::class, 'edit'])->name('courses.edit');
        Route::put('/courses/{course}', [CourseController::class, 'update'])->name('courses.update');
        Route::delete('/courses/{course}', [CourseController::class, 'destroy'])->name('courses.destroy');
        Route::get('/courses-trash', [CourseController::class, 'trash'])->name('courses.trash');
        Route::patch('/courses/{id}/restore', [CourseController::class, 'restore'])->name('courses.restore');
        Route::delete('/courses/{id}/force', [CourseController::class, 'forceDestroy'])->name('courses.forceDestroy');
        Route::patch('/courses/{course}/complete', [CourseController::class, 'toggleComplete'])->name('courses.complete');
        Route::patch('/courses/{course}/join-code', [CourseController::class, 'regenerateJoinCode'])->name('courses.regenerateCode');
        Route::get('/enrollments/template', [EnrollmentController::class, 'template'])->name('enrollments.template');
        Route::post('/courses/{course}/students/{user}/reset-password', [EnrollmentController::class, 'resetPassword'])->middleware('admin')->name('enrollments.resetPassword');

        // Enrollment mahasiswa
        Route::get('/courses/{course}/students', [CourseController::class, 'students'])->name('courses.students');
        Route::post('/courses/{course}/students', [EnrollmentController::class, 'store'])->name('enrollments.store');
        Route::post('/courses/{course}/students/import', [EnrollmentController::class, 'import'])
            ->middleware('throttle:15,1')->name('enrollments.import');
        Route::delete('/courses/{course}/students/{user}', [EnrollmentController::class, 'destroy'])->name('enrollments.destroy');
        Route::post('/courses/{course}/students/bulk-destroy', [EnrollmentController::class, 'bulkDestroy'])
            ->middleware('throttle:15,1')->name('enrollments.bulkDestroy');

        // Pertemuan
        Route::post('/courses/{course}/meetings', [MeetingController::class, 'store'])->name('meetings.store');
        Route::post('/courses/{course}/meetings/generate', [MeetingController::class, 'generate'])->name('meetings.generate');
        Route::put('/meetings/{meeting}', [MeetingController::class, 'update'])->name('meetings.update');
        Route::post('/meetings/{meeting}/duplicate', [MeetingController::class, 'duplicate'])->name('meetings.duplicate');
        Route::delete('/meetings/{meeting}', [MeetingController::class, 'destroy'])->name('meetings.destroy');

        // Materi
        Route::post('/meetings/{meeting}/materials', [MaterialController::class, 'store'])->name('materials.store');
        Route::put('/materials/{material}', [MaterialController::class, 'update'])->name('materials.update');
        Route::delete('/materials/{material}', [MaterialController::class, 'destroy'])->name('materials.destroy');

        // Tugas & Kuis — CRUD
        Route::get('/courses/{course}/assignments/create', [AssignmentController::class, 'create'])->name('assignments.create');
        Route::post('/courses/{course}/assignments', [AssignmentController::class, 'store'])->name('assignments.store');
        Route::get('/assignments/{assignment}/edit', [AssignmentController::class, 'edit'])->name('assignments.edit');
        Route::put('/assignments/{assignment}', [AssignmentController::class, 'update'])->name('assignments.update');
        Route::post('/assignments/{assignment}/duplicate', [AssignmentController::class, 'duplicate'])->name('assignments.duplicate');
        Route::delete('/assignments/{assignment}', [AssignmentController::class, 'destroy'])->name('assignments.destroy');
        Route::post('/submissions/{submission}/grade', [SubmissionController::class, 'grade'])->name('submissions.grade');
        Route::get('/assignments/{assignment}/grading/{submission?}', [GradingController::class, 'show'])->name('grading.show');

        // Rubrik penilaian (kriteria per tugas)
        Route::post('/assignments/{assignment}/rubric', [RubricController::class, 'store'])->name('rubric.store');
        Route::put('/rubric-criteria/{criterion}', [RubricController::class, 'update'])->name('rubric.update');
        Route::delete('/rubric-criteria/{criterion}', [RubricController::class, 'destroy'])->name('rubric.destroy');
        Route::get('/assignments/{assignment}/download-all', [SubmissionController::class, 'downloadAll'])
            ->middleware('throttle:20,1')->name('submissions.downloadAll');
        Route::post('/submissions/{submission}/reopen', [SubmissionController::class, 'reopen'])->name('submissions.reopen');

        // Kuis — kelola soal & nilai esai
        Route::get('/assignments/{assignment}/questions', [QuizController::class, 'questions'])->name('quizzes.questions');
        Route::get('/assignments/{assignment}/questions/export', [QuizController::class, 'exportQuestions'])->name('quizzes.questions.export');
        Route::post('/assignments/{assignment}/questions/import', [QuizController::class, 'importQuestions'])
            ->middleware('throttle:15,1')->name('quizzes.questions.import');
        Route::post('/assignments/{assignment}/questions', [QuizController::class, 'storeQuestion'])->name('quizzes.questions.store');
        Route::put('/quiz-questions/{question}', [QuizController::class, 'updateQuestion'])->name('quizzes.questions.update');
        Route::post('/quiz-questions/{question}/duplicate', [QuizController::class, 'duplicateQuestion'])->name('quizzes.questions.duplicate');
        Route::delete('/quiz-questions/{question}', [QuizController::class, 'destroyQuestion'])->name('quizzes.questions.destroy');
        Route::post('/submissions/{submission}/grade-essays', [QuizController::class, 'gradeEssays'])->name('quizzes.gradeEssays');
        Route::post('/assignments/{assignment}/external-scores', [QuizController::class, 'saveExternalScores'])->name('quizzes.externalScores');

        // Komponen nilai + input nilai manual
        Route::post('/courses/{course}/grades/manual', [GradeController::class, 'saveManual'])->name('grades.saveManual');
        Route::post('/courses/{course}/grade-components', [GradeComponentController::class, 'store'])->name('grade-components.store');
        Route::put('/grade-components/{component}', [GradeComponentController::class, 'update'])->name('grade-components.update');
        Route::delete('/grade-components/{component}', [GradeComponentController::class, 'destroy'])->name('grade-components.destroy');

        // Pengumuman
        Route::post('/courses/{course}/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
        Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');

        // Forum — pin
        Route::patch('/forum/{thread}/pin', [ForumController::class, 'pin'])->name('forum.pin');

        // Admin is an explicit permission, not inherited by every lecturer.
        Route::prefix('admin')->name('admin.')->middleware('admin')->group(function () {
            Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
            Route::get('/lecturers', [AdminLecturerController::class, 'index'])->name('lecturers.index');
            Route::get('/lecturers/{lecturer}', [AdminLecturerController::class, 'show'])->name('lecturers.show');
            Route::patch('/lecturers/{lecturer}/activate', [AdminLecturerController::class, 'activate'])
                ->middleware('throttle:10,1,lecturer-access:')->name('lecturers.activate');
            Route::patch('/lecturers/{lecturer}/disable', [AdminLecturerController::class, 'disable'])
                ->middleware('throttle:10,1,lecturer-access:')->name('lecturers.disable');
            Route::patch('/lecturers/{lecturer}/enable', [AdminLecturerController::class, 'enable'])
                ->middleware('throttle:10,1,lecturer-access:')->name('lecturers.enable');
            Route::post('/lecturers/{lecturer}/reset-password', [AdminLecturerController::class, 'resetPassword'])
                ->middleware('throttle:5,1,lecturer-password-reset:')->name('lecturers.resetPassword');
            Route::delete('/lecturers/{lecturer}', [AdminLecturerController::class, 'destroy'])
                ->middleware('throttle:10,1,lecturer-access:')->name('lecturers.destroy');
            Route::post('/lecturers/{lecturer}/activation-code', [AdminLecturerController::class, 'issueCode'])
                ->middleware('throttle:10,1')->name('lecturers.issueCode');
            Route::get('/settings', [SettingController::class, 'edit'])->name('settings.edit');
            Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');
            Route::get('/grade-scale', [SettingController::class, 'editGradeScale'])->name('gradeScale.edit');
            Route::put('/grade-scale', [SettingController::class, 'updateGradeScale'])->name('gradeScale.update');
            Route::get('/ai', [SettingController::class, 'editAi'])->name('ai.edit');
            Route::put('/ai', [SettingController::class, 'updateAi'])->name('ai.update');

            Route::get('/semesters', [SemesterController::class, 'index'])->name('semesters.index');
            Route::post('/semesters', [SemesterController::class, 'store'])->name('semesters.store');
            Route::put('/semesters/active', [SemesterController::class, 'updateActive'])->name('semesters.updateActive');
            Route::delete('/semesters/{semester}', [SemesterController::class, 'destroy'])->name('semesters.destroy');

            Route::get('/courses', [AdminCourseController::class, 'index'])->name('courses.index');
            Route::get('/students', [AdminStudentController::class, 'index'])->name('students.index');
            Route::get('/students/create', [AdminStudentController::class, 'create'])->name('students.create');
            Route::post('/students', [AdminStudentController::class, 'store'])->name('students.store');
            Route::post('/students/import', [AdminStudentController::class, 'import'])
                ->middleware('throttle:15,1')->name('students.import');
            Route::post('/students/bulk/reset-password', [AdminStudentController::class, 'bulkResetPassword'])
                ->middleware('throttle:15,1')->name('students.bulkReset');
            Route::post('/students/bulk/destroy', [AdminStudentController::class, 'bulkDestroy'])
                ->middleware('throttle:15,1')->name('students.bulkDestroy');
            Route::get('/students/{student}/edit', [AdminStudentController::class, 'edit'])->name('students.edit');
            Route::put('/students/{student}', [AdminStudentController::class, 'update'])->name('students.update');
            Route::post('/students/{student}/reset-password', [AdminStudentController::class, 'resetPassword'])->name('students.resetPassword');
            Route::delete('/students/{student}', [AdminStudentController::class, 'destroy'])->name('students.destroy');

            Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
            Route::post('/backups', [BackupController::class, 'run'])->middleware('throttle:6,1')->name('backups.run');
            Route::get('/backups/{name}/download', [BackupController::class, 'download'])->name('backups.download');

            Route::get('/activity', [AdminActivityController::class, 'index'])->name('activity.index');
        });

        // Absensi — sesi & edit manual (termasuk inline matrix cepat)
        Route::get('/meetings/{meeting}/attendance', [AttendanceController::class, 'session'])->name('attendance.session');
        Route::get('/meetings/{meeting}/attendance/live', [AttendanceController::class, 'liveStatus'])->name('attendance.live');
        Route::post('/meetings/{meeting}/attendance/start', [AttendanceController::class, 'start'])->name('attendance.start');
        Route::post('/meetings/{meeting}/attendance/close', [AttendanceController::class, 'close'])->name('attendance.close');
        Route::post('/meetings/{meeting}/attendance', [AttendanceController::class, 'updateStatus'])->name('attendance.update');
        Route::post('/courses/{course}/attendance/quick', [AttendanceController::class, 'quickUpdate'])->name('attendance.quick');
        Route::post('/meetings/{meeting}/attendance/bulk', [AttendanceController::class, 'bulkFill'])->name('attendance.bulk');

        // Silabus / RPS — edit
        Route::get('/courses/{course}/syllabus/edit', [SyllabusController::class, 'edit'])->name('syllabus.edit');
        Route::put('/courses/{course}/syllabus', [SyllabusController::class, 'update'])->name('syllabus.update');

        // AI (Ringkasan, Materi, Soal & Penilaian Tugas/Esai)
        Route::post('/materials/{material}/summarize', [AiController::class, 'summarizeMaterial'])
            ->middleware('throttle:15,1')->name('ai.material.summarize');
        Route::post('/meetings/{meeting}/materials/generate', [AiController::class, 'generateMaterial'])
            ->middleware('throttle:15,1')->name('ai.material.generate');
        Route::post('/assignments/{assignment}/generate-questions', [AiController::class, 'generateQuestions'])
            ->middleware('throttle:15,1')->name('ai.questions.generate');
        Route::post('/submissions/{submission}/ai-grade', [AiController::class, 'suggestSubmissionGrade'])
            ->middleware('throttle:60,1')->name('ai.submission.grade');
        Route::post('/assignments/{assignment}/ai-grade-bulk', [AiController::class, 'bulkGradeSubmissions'])
            ->middleware('throttle:90,1')->name('ai.assignment.gradeBulk');
        Route::post('/submissions/{submission}/ai-grade-essays', [AiController::class, 'suggestEssayGrades'])
            ->middleware('throttle:60,1')->name('ai.quiz.gradeEssays');
        Route::post('/assignments/{assignment}/ai-grade-essays-bulk', [AiController::class, 'bulkGradeEssays'])
            ->middleware('throttle:90,1')->name('ai.quiz.gradeEssaysBulk');

        // Analitik
        Route::get('/courses/{course}/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
        Route::get('/api/course/{course}/analytics', [AnalyticsController::class, 'data'])->name('analytics.data');

        // Laporan perkuliahan (ringkasan + PDF)
        Route::get('/courses/{course}/report', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/courses/{course}/report/pdf', [ReportController::class, 'pdf'])
            ->middleware('throttle:20,1')->name('reports.pdf');

        // Ekspor
        Route::get('/courses/{course}/export/nilai-excel', [ExportController::class, 'nilaiExcel'])
            ->middleware('throttle:20,1')->name('export.nilai.excel');
        Route::get('/courses/{course}/export/absensi-excel', [ExportController::class, 'absensiExcel'])
            ->middleware('throttle:20,1')->name('export.absensi.excel');
        Route::get('/courses/{course}/export/absensi-pdf', [ExportController::class, 'absensiPdf'])
            ->middleware('throttle:20,1')->name('export.absensi.pdf');
        Route::get('/courses/{course}/export/nilai-pdf', [ExportController::class, 'nilaiPdf'])
            ->middleware('throttle:20,1')->name('export.nilai.pdf');
    });
});
