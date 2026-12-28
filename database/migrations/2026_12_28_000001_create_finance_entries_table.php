<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('type', 20); // income | expense
            $table->string('academic_year', 30)->nullable();
            $table->string('category', 100);
            $table->string('title');
            $table->decimal('amount', 12, 2);
            $table->date('entry_date');
            $table->string('payment_method', 30)->default('cash_counter');
            $table->string('party_name')->nullable();
            $table->string('reference_no', 100)->nullable();
            $table->text('notes')->nullable();
            $table->string('recorded_by')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'type', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_entries');
    }
};
