<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('grade_code');
            $table->string('title');
            $table->string('title_bn')->nullable();
            $table->jsonb('applicable_roles');
            $table->decimal('basic_salary', 12, 2);
            $table->decimal('house_rent_allowance', 12, 2)->default(0);
            $table->decimal('medical_allowance', 12, 2)->default(0);
            $table->decimal('special_allowance', 12, 2)->default(0);
            $table->decimal('pf_deduction_percentage', 5, 2)->default(0);
            $table->decimal('gross_salary', 12, 2);
            $table->timestamps();

            $table->unique(['school_id', 'grade_code']);
        });

        Schema::create('payroll_cycles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('month');
            $table->string('month_bn')->nullable();
            $table->string('cycle_code');
            $table->unsignedInteger('total_employees')->default(0);
            $table->decimal('total_gross_payroll', 14, 2)->default(0);
            $table->decimal('total_pf_contribution', 14, 2)->default(0);
            $table->decimal('total_other_deductions', 14, 2)->default(0);
            $table->decimal('total_net_disbursement', 14, 2)->default(0);
            $table->string('workflow_status')->default('draft');
            $table->string('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('disbursed_by')->nullable();
            $table->timestamp('disbursed_at')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'cycle_code']);
        });

        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_cycle_id')->constrained('payroll_cycles')->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->string('grade_code');
            $table->jsonb('bank_details')->nullable();
            $table->string('bkash_number')->nullable();
            $table->jsonb('earnings');
            $table->jsonb('deductions');
            $table->decimal('net_payable_bdt', 12, 2);
            $table->string('payment_status')->default('pending_approval');
            $table->string('disbursement_mode')->default('bank_transfer');
            $table->string('payslip_number')->unique();
            $table->timestamp('disbursed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_items');
        Schema::dropIfExists('payroll_cycles');
        Schema::dropIfExists('salary_grades');
    }
};
