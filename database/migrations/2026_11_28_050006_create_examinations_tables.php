<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grading_scales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('name');
            $table->string('name_bn')->nullable();
            $table->boolean('is_default')->default(false);
            $table->jsonb('tiers');
            $table->timestamps();
        });

        Schema::create('exam_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('code');
            $table->string('name_en');
            $table->string('name_bn')->nullable();
            $table->string('category');
            $table->unsignedInteger('default_max_marks')->default(100);
            $table->boolean('has_cq_mcq_split')->default(false);
            $table->unsignedInteger('default_cq_marks')->nullable();
            $table->unsignedInteger('default_mcq_marks')->nullable();
            $table->unsignedInteger('default_practical_marks')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'code']);
        });

        Schema::create('assessment_schemes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('name');
            $table->string('name_bn')->nullable();
            $table->string('academic_session');
            $table->string('target_class');
            $table->foreignId('grading_scale_id')->constrained('grading_scales')->restrictOnDelete();
            $table->boolean('is_locked')->default(false);
            $table->jsonb('weightages');
            $table->jsonb('component_rules');
            $table->jsonb('fourth_subject');
            $table->jsonb('grace_mark');
            $table->timestamps();
        });

        Schema::create('student_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('academic_classes')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('class_sections')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('exam_type_id')->constrained('exam_types')->cascadeOnDelete();
            $table->decimal('cq_obtained', 6, 2)->nullable();
            $table->decimal('mcq_obtained', 6, 2)->nullable();
            $table->decimal('practical_obtained', 6, 2)->nullable();
            $table->decimal('total_obtained', 6, 2)->default(0);
            $table->boolean('is_absent')->default(false);
            $table->string('teacher_remarks')->nullable();
            $table->timestamps();

            $table->unique(
                ['school_id', 'student_id', 'subject_id', 'exam_type_id'],
                'sm_unique_student_subject_exam'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_marks');
        Schema::dropIfExists('assessment_schemes');
        Schema::dropIfExists('exam_types');
        Schema::dropIfExists('grading_scales');
    }
};
