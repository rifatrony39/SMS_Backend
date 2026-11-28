<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentScheme extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'name',
        'name_bn',
        'academic_session',
        'target_class',
        'grading_scale_id',
        'is_locked',
        'weightages',
        'component_rules',
        'fourth_subject',
        'grace_mark',
    ];

    protected function casts(): array
    {
        return [
            'is_locked' => 'boolean',
            'weightages' => 'array',
            'component_rules' => 'array',
            'fourth_subject' => 'array',
            'grace_mark' => 'array',
        ];
    }

    public function gradingScale(): BelongsTo
    {
        return $this->belongsTo(GradingScale::class);
    }
}
