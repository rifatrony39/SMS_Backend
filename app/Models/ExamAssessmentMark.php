<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamAssessmentMark extends Model
{
    protected $fillable = [
        'exam_assessment_id',
        'student_id',
        'obtained',
        'is_absent',
    ];

    protected function casts(): array
    {
        return [
            'obtained' => 'float',
            'is_absent' => 'boolean',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
