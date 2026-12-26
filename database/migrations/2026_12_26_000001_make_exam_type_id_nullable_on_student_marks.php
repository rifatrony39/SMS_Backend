<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_marks', function (Blueprint $table) {
            $table->dropUnique('sm_unique_student_subject_exam');
            $table->dropForeign(['exam_type_id']);

            $table->foreignId('exam_type_id')->nullable()->change();
            $table->foreign('exam_type_id')->references('id')->on('exam_types')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('student_marks', function (Blueprint $table) {
            $table->dropForeign(['exam_type_id']);
            $table->foreignId('exam_type_id')->nullable(false)->change();
            $table->foreign('exam_type_id')->references('id')->on('exam_types')->cascadeOnDelete();
            $table->unique(
                ['school_id', 'student_id', 'subject_id', 'exam_type_id'],
                'sm_unique_student_subject_exam'
            );
        });
    }
};
