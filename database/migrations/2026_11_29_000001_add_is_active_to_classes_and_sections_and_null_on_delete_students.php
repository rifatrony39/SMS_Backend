<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_classes', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('description');
        });

        Schema::table('class_sections', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('class_teacher_id');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->dropForeign(['class_id']);
            $table->dropForeign(['section_id']);

            $table->foreignId('class_id')->nullable()->change();
            $table->foreignId('section_id')->nullable()->change();

            $table->foreign('class_id')->references('id')->on('academic_classes')->nullOnDelete();
            $table->foreign('section_id')->references('id')->on('class_sections')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropForeign(['class_id']);
            $table->dropForeign(['section_id']);

            $table->foreignId('class_id')->nullable(false)->change();
            $table->foreignId('section_id')->nullable(false)->change();

            $table->foreign('class_id')->references('id')->on('academic_classes')->restrictOnDelete();
            $table->foreign('section_id')->references('id')->on('class_sections')->restrictOnDelete();
        });

        Schema::table('class_sections', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });

        Schema::table('academic_classes', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });
    }
};
