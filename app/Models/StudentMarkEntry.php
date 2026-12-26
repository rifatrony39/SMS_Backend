<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentMarkEntry extends Model
{
    use HasFactory;

    protected $table = 'student_marks';

    protected $fillable = [
        'school_id',
        'exam_id',
        'student_id',
        'class_id',
        'section_id',
        'subject_id',
        'exam_type_id',
        'cq_obtained',
        'mcq_obtained',
        'practical_obtained',
        'total_obtained',
        'is_absent',
        'teacher_remarks',
    ];

    protected function casts(): array
    {
        return [
            'cq_obtained' => 'float',
            'mcq_obtained' => 'float',
            'practical_obtained' => 'float',
            'total_obtained' => 'float',
            'is_absent' => 'boolean',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
