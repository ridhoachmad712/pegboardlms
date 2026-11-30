<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            $table->text('grading_guide')->nullable()->after('description');
        });

        Schema::table('quiz_questions', function (Blueprint $table) {
            $table->text('grading_guide')->nullable()->after('correct_answer');
        });
    }

    public function down(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            $table->dropColumn('grading_guide');
        });

        Schema::table('quiz_questions', function (Blueprint $table) {
            $table->dropColumn('grading_guide');
        });
    }
};
