<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone')->nullable()->after('email');
            $table->string('avatar_url')->nullable()->after('phone');
            $table->string('role')->default('school_owner')->after('avatar_url');
            $table->foreignId('school_id')->nullable()->after('role')->constrained('schools')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->after('school_id')->constrained('branches')->nullOnDelete();
            $table->jsonb('permissions')->nullable()->after('branch_id');
            $table->boolean('is_active')->default(true)->after('permissions');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropConstrainedForeignId('school_id');
            $table->dropColumn(['phone', 'avatar_url', 'role', 'permissions', 'is_active']);
        });
    }
};
