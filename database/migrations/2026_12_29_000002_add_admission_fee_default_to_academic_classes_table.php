<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_classes', function (Blueprint $table): void {
            $table->decimal('admission_fee_default', 10, 2)->default(0)->after('tuition_fee_default');
        });
    }

    public function down(): void
    {
        Schema::table('academic_classes', function (Blueprint $table): void {
            $table->dropColumn('admission_fee_default');
        });
    }
};
