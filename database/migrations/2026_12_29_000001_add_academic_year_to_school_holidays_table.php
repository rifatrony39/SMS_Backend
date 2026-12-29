<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_holidays', function (Blueprint $table): void {
            $table->string('academic_year', 32)->nullable()->after('school_id');
            $table->index(['school_id', 'academic_year'], 'school_holidays_school_year_idx');
        });

        $holidays = DB::table('school_holidays')->get(['id', 'start_date']);
        foreach ($holidays as $h) {
            $year = $h->start_date ? substr((string) $h->start_date, 0, 4) : date('Y');
            DB::table('school_holidays')
                ->where('id', $h->id)
                ->update(['academic_year' => $year]);
        }
    }

    public function down(): void
    {
        Schema::table('school_holidays', function (Blueprint $table): void {
            $table->dropIndex('school_holidays_school_year_idx');
            $table->dropColumn('academic_year');
        });
    }
};
