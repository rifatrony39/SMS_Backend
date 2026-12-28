<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('section_class_teachers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('class_sections')->cascadeOnDelete();
            $table->string('session_id', 32);
            $table->foreignId('teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            $table->timestamps();

            $table->unique(['school_id', 'section_id', 'session_id'], 'section_class_teachers_unique');
            $table->index(['school_id', 'session_id', 'teacher_id'], 'section_class_teachers_lookup_idx');
        });

        // Backfill existing class_teacher_id assignments into the school's current academic session
        $sections = DB::table('class_sections')
            ->whereNotNull('class_teacher_id')
            ->get(['id', 'school_id', 'class_teacher_id']);

        foreach ($sections as $section) {
            $sessionName = DB::table('academic_sessions')
                ->where('school_id', $section->school_id)
                ->orderByDesc('is_current')
                ->orderByDesc('id')
                ->value('name') ?? date('Y');

            DB::table('section_class_teachers')->updateOrInsert(
                [
                    'school_id' => $section->school_id,
                    'section_id' => $section->id,
                    'session_id' => (string) $sessionName,
                ],
                [
                    'teacher_id' => $section->class_teacher_id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('section_class_teachers');
    }
};
