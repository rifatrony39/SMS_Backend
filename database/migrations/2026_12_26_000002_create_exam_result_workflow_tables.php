<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->jsonb('assessment_policy')->nullable();
        });

        Schema::create('exam_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('academic_classes')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('class_sections')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->string('type');
            $table->string('title');
            $table->date('held_on')->nullable();
            $table->unsignedInteger('full_marks');
            $table->timestamps();

            $table->index(['exam_id', 'section_id', 'subject_id']);
        });

        Schema::create('exam_assessment_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_assessment_id')->constrained('exam_assessments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->decimal('obtained', 6, 2)->default(0);
            $table->boolean('is_absent')->default(false);
            $table->timestamps();

            $table->unique(['exam_assessment_id', 'student_id']);
        });

        Schema::create('student_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('class_sections')->cascadeOnDelete();
            $table->date('date');
            $table->boolean('is_present');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'date']);
            $table->index(['section_id', 'date']);
        });

        Schema::create('exam_mark_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('class_sections')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->string('status');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();

            $table->unique(['exam_id', 'section_id', 'subject_id']);
        });

        Schema::create('exam_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('academic_classes')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('class_sections')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->jsonb('subjects');
            $table->decimal('total_marks', 8, 2);
            $table->decimal('full_marks', 8, 2);
            $table->decimal('gpa', 4, 2);
            $table->string('grade', 5);
            $table->boolean('is_passed');
            $table->unsignedInteger('merit_rank')->default(0);
            $table->timestamps();

            $table->unique(['exam_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_results');
        Schema::dropIfExists('exam_mark_submissions');
        Schema::dropIfExists('student_attendances');
        Schema::dropIfExists('exam_assessment_marks');
        Schema::dropIfExists('exam_assessments');

        Schema::table('exams', function (Blueprint $table) {
            $table->dropColumn('assessment_policy');
        });
    }
};
