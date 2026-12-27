<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fee_structures', function (Blueprint $table) {
            $table->unsignedInteger('due_day_of_month')->nullable()->default(null)->change();
            $table->decimal('late_fine_amount', 12, 2)->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('fee_structures', function (Blueprint $table) {
            $table->unsignedInteger('due_day_of_month')->default(10)->nullable(false)->change();
            $table->decimal('late_fine_amount', 12, 2)->default(0)->nullable(false)->change();
        });
    }
};
