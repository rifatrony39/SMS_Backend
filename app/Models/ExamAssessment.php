<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamAssessment extends Model
{
    protected $fillable = [
        'school_id',
        'exam_id',
        'class_id',
        'section_id',
        'subject_id',
        'type',
        'title',
        'held_on',
        'full_marks',
    ];

    protected function casts(): array
    {
        return [
            'held_on' => 'date:Y-m-d',
            'full_marks' => 'integer',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function marks(): HasMany
    {
        return $this->hasMany(ExamAssessmentMark::class);
    }
}
