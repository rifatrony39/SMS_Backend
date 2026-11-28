<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('admission_number');
            $table->string('roll_number');
            $table->string('first_name');
            $table->string('last_name');
            $table->string('full_name_bn')->nullable();
            $table->string('gender');
            $table->date('date_of_birth');
            $table->string('religion')->nullable();
            $table->string('blood_group')->nullable();
            $table->string('birth_registration_number')->nullable();
            $table->string('photo_url')->nullable();
            $table->string('session_year')->nullable();
            $table->foreignId('class_id')->constrained('academic_classes')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('class_sections')->restrictOnDelete();
            $table->string('group_stream')->nullable();
            $table->string('previous_school')->nullable();
            $table->decimal('previous_session_due', 12, 2)->default(0);
            $table->string('admission_type')->default('new_admission');
            $table->jsonb('parents')->nullable();
            $table->string('guardian_name');
            $table->string('guardian_phone');
            $table->jsonb('present_address')->nullable();
            $table->jsonb('permanent_address')->nullable();
            $table->text('medical_notes')->nullable();
            $table->string('emergency_contact_phone')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();

            $table->unique(['school_id', 'admission_number']);
        });

        Schema::create('student_academic_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('academic_year');
            $table->string('class_name');
            $table->string('section_name');
            $table->string('roll_number');
            $table->decimal('gpa', 4, 2)->nullable();
            $table->decimal('total_marks', 8, 2)->nullable();
            $table->string('result_status');
            $table->decimal('previous_due', 12, 2)->default(0);
            $table->timestamp('promoted_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_academic_records');
        Schema::dropIfExists('students');
    }
};
