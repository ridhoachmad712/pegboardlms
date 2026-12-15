<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->index('deleted_at', 'courses_deleted_at_idx');
            $table->index(['year', 'semester'], 'courses_year_semester_idx');
        });

        Schema::table('submissions', function (Blueprint $table) {
            $table->index(['assignment_id', 'submitted_at', 'score'], 'submissions_asgn_sub_score_idx');
            $table->index('user_id', 'submissions_user_id_idx');
        });

        Schema::table('assignments', function (Blueprint $table) {
            $table->index(['published', 'deadline'], 'assignments_pub_dl_idx');
            $table->index(['course_id', 'published', 'deadline'], 'assignments_course_pub_dl_idx');
            $table->index('grade_component_id', 'assignments_grade_comp_idx');
            $table->index('meeting_id', 'assignments_meeting_id_idx');
        });

        Schema::table('meetings', function (Blueprint $table) {
            $table->index(['course_id', 'date'], 'meetings_course_date_idx');
            $table->index(['course_id', 'attend_opens_at', 'attend_closes_at'], 'meetings_course_att_win_idx');
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->index(['user_id', 'created_at'], 'notifications_user_created_idx');
            $table->index(['user_id', 'read_at', 'created_at'], 'notifications_user_read_created_idx');
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->index(['user_id', 'status', 'meeting_id'], 'attendances_user_status_meet_idx');
        });

        Schema::table('attendance_tokens', function (Blueprint $table) {
            $table->index(['meeting_id', 'expires_at'], 'attendance_tokens_meet_exp_idx');
            $table->index('expires_at', 'attendance_tokens_exp_idx');
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->index('user_id', 'enrollments_user_id_idx');
        });

        Schema::table('grade_scores', function (Blueprint $table) {
            $table->index('user_id', 'grade_scores_user_id_idx');
        });

        Schema::table('forum_threads', function (Blueprint $table) {
            $table->index(['course_id', 'pinned', 'created_at'], 'forum_threads_course_pin_created_idx');
        });

        Schema::table('forum_replies', function (Blueprint $table) {
            $table->index(['forum_thread_id', 'created_at'], 'forum_replies_thread_created_idx');
        });

        Schema::table('announcements', function (Blueprint $table) {
            $table->index(['course_id', 'created_at'], 'announcements_course_created_idx');
        });

        Schema::table('quiz_answers', function (Blueprint $table) {
            $table->index('quiz_question_id', 'quiz_answers_question_id_idx');
        });

        Schema::table('rubric_scores', function (Blueprint $table) {
            $table->index('rubric_criterion_id', 'rubric_scores_criterion_id_idx');
        });
    }

    public function down(): void
    {
        Schema::table('rubric_scores', fn (Blueprint $t) => $t->dropIndex('rubric_scores_criterion_id_idx'));
        Schema::table('quiz_answers', fn (Blueprint $t) => $t->dropIndex('quiz_answers_question_id_idx'));
        Schema::table('announcements', fn (Blueprint $t) => $t->dropIndex('announcements_course_created_idx'));
        Schema::table('forum_replies', fn (Blueprint $t) => $t->dropIndex('forum_replies_thread_created_idx'));
        Schema::table('forum_threads', fn (Blueprint $t) => $t->dropIndex('forum_threads_course_pin_created_idx'));
        Schema::table('grade_scores', fn (Blueprint $t) => $t->dropIndex('grade_scores_user_id_idx'));
        Schema::table('enrollments', fn (Blueprint $t) => $t->dropIndex('enrollments_user_id_idx'));
        Schema::table('attendance_tokens', function (Blueprint $t) {
            $t->dropIndex('attendance_tokens_meet_exp_idx');
            $t->dropIndex('attendance_tokens_exp_idx');
        });
        Schema::table('attendances', fn (Blueprint $t) => $t->dropIndex('attendances_user_status_meet_idx'));
        Schema::table('notifications', function (Blueprint $t) {
            $t->dropIndex('notifications_user_created_idx');
            $t->dropIndex('notifications_user_read_created_idx');
        });
        Schema::table('meetings', function (Blueprint $t) {
            $t->dropIndex('meetings_course_date_idx');
            $t->dropIndex('meetings_course_att_win_idx');
        });
        Schema::table('assignments', function (Blueprint $t) {
            $t->dropIndex('assignments_pub_dl_idx');
            $t->dropIndex('assignments_course_pub_dl_idx');
            $t->dropIndex('assignments_grade_comp_idx');
            $t->dropIndex('assignments_meeting_id_idx');
        });
        Schema::table('submissions', function (Blueprint $t) {
            $t->dropIndex('submissions_asgn_sub_score_idx');
            $t->dropIndex('submissions_user_id_idx');
        });
        Schema::table('courses', function (Blueprint $t) {
            $t->dropIndex('courses_deleted_at_idx');
            $t->dropIndex('courses_year_semester_idx');
        });
    }
};
