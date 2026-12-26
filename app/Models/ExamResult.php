<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamResult extends Model
{
    protected $fillable = [
        'school_id',
        'exam_id',
        'class_id',
        'section_id',
        'student_id',
        'subjects',
        'total_marks',
        'full_marks',
        'gpa',
        'grade',
        'is_passed',
        'merit_rank',
    ];

    protected function casts(): array
    {
        return [
            'subjects' => 'array',
            'total_marks' => 'float',
            'full_marks' => 'float',
            'gpa' => 'float',
            'is_passed' => 'boolean',
            'merit_rank' => 'integer',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class, 'section_id');
    }
}
