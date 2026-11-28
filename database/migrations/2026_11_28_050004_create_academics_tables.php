<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('name');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('is_current')->default(false);
            $table->string('status')->default('active');
            $table->timestamps();

            $table->unique(['school_id', 'name']);
        });

        Schema::create('academic_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('name');
            $table->string('name_bn')->nullable();
            $table->unsignedInteger('numeric_order')->default(1);
            $table->string('category')->default('Secondary');
            $table->string('group')->nullable();
            $table->decimal('tuition_fee_default', 12, 2)->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('class_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('academic_classes')->cascadeOnDelete();
            $table->string('name');
            $table->string('name_bn')->nullable();
            $table->string('room_number')->nullable();
            $table->unsignedInteger('capacity')->default(40);
            $table->foreignId('class_teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('academic_classes')->cascadeOnDelete();
            $table->string('name');
            $table->string('name_bn')->nullable();
            $table->string('code');
            $table->string('type')->default('compulsory');
            $table->unsignedInteger('total_marks')->default(100);
            $table->unsignedInteger('pass_marks')->default(33);
            $table->unsignedInteger('cq_marks')->nullable();
            $table->unsignedInteger('mcq_marks')->nullable();
            $table->unsignedInteger('practical_marks')->nullable();
            $table->timestamps();
        });

        Schema::create('subject_teacher_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('session_id');
            $table->foreignId('class_id')->constrained('academic_classes')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('class_sections')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->unsignedInteger('periods_per_week')->default(5);
            $table->timestamps();

            $table->unique(
                ['school_id', 'session_id', 'class_id', 'section_id', 'subject_id'],
                'sta_unique_allocation'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subject_teacher_allocations');
        Schema::dropIfExists('subjects');
        Schema::dropIfExists('class_sections');
        Schema::dropIfExists('academic_classes');
        Schema::dropIfExists('academic_sessions');
    }
};
