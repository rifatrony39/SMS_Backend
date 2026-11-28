<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teachers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('employee_id');
            $table->string('name');
            $table->string('name_bn')->nullable();
            $table->string('photo_url')->nullable();
            $table->string('category')->default('teacher');
            $table->string('email');
            $table->string('phone');
            $table->string('gender')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('blood_group')->nullable();
            $table->string('religion')->nullable();
            $table->string('nid_number')->nullable();
            $table->string('marital_status')->nullable();
            $table->string('designation');
            $table->string('department')->nullable();
            $table->string('qualification')->nullable();
            $table->string('institution')->nullable();
            $table->date('joining_date');
            $table->string('employment_type')->default('full_time');
            $table->decimal('basic_salary', 12, 2)->default(0);
            $table->string('experience_years')->nullable();
            $table->string('father_name')->nullable();
            $table->string('father_name_bn')->nullable();
            $table->string('mother_name')->nullable();
            $table->string('mother_name_bn')->nullable();
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_relation')->nullable();
            $table->string('emergency_contact_phone')->nullable();
            $table->jsonb('present_address')->nullable();
            $table->jsonb('permanent_address')->nullable();
            $table->text('bio_notes')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();

            $table->unique(['school_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teachers');
    }
};
