<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->boolean('is_teacher')->default(true)->after('category');
            $table->string('role')->default('teacher')->after('is_teacher');
            $table->jsonb('permissions')->nullable()->after('role');
        });
    }

    public function down(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn(['is_teacher', 'role', 'permissions']);
        });
    }
};
