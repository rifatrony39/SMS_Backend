<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Exam extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'title',
        'session',
        'term',
        'exam_category',
        'start_date',
        'end_date',
        'target_class_ids',
        'target_classes',
        'status',
        'assessment_policy',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'target_class_ids' => 'array',
            'target_classes' => 'array',
            'assessment_policy' => 'array',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
