<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_classes', function (Blueprint $table) {
            $table->jsonb('groups')->nullable()->after('group');
        });

        DB::table('academic_classes')
            ->whereNotNull('group')
            ->whereNull('groups')
            ->orderBy('id')
            ->each(function (object $row): void {
                DB::table('academic_classes')
                    ->where('id', $row->id)
                    ->update(['groups' => json_encode([$row->group])]);
            });
    }

    public function down(): void
    {
        Schema::table('academic_classes', function (Blueprint $table) {
            $table->dropColumn('groups');
        });
    }
};
