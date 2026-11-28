<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_structures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('name');
            $table->string('name_bn')->nullable();
            $table->string('category');
            $table->string('frequency');
            $table->string('academic_year')->nullable();
            $table->jsonb('class_applicability');
            $table->decimal('amount', 12, 2);
            $table->unsignedInteger('due_day_of_month')->default(10);
            $table->decimal('late_fine_amount', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('fee_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('receipt_number')->unique();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('academic_year')->nullable();
            $table->string('billing_month');
            $table->string('billing_month_bn')->nullable();
            $table->jsonb('fee_items');
            $table->decimal('total_bill', 12, 2);
            $table->decimal('waiver_discount', 12, 2)->default(0);
            $table->decimal('late_fine', 12, 2)->default(0);
            $table->decimal('net_payable', 12, 2);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->decimal('due_amount', 12, 2);
            $table->string('status')->default('unpaid');
            $table->string('payment_method')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('bank_transaction_id')->nullable();
            $table->timestamps();
        });

        Schema::create('fee_waivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('waiver_type');
            $table->decimal('requested_percentage', 5, 2);
            $table->decimal('monthly_savings_bdt', 12, 2)->default(0);
            $table->text('reason');
            $table->string('applicant_relation');
            $table->string('status')->default('pending');
            $table->date('applied_date');
            $table->string('reviewed_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_waivers');
        Schema::dropIfExists('fee_invoices');
        Schema::dropIfExists('fee_structures');
    }
};
