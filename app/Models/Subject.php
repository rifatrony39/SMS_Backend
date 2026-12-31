<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subject extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'class_id',
        'name',
        'name_bn',
        'code',
        'type',
        'total_marks',
        'pass_marks',
        'cq_marks',
        'mcq_marks',
        'practical_marks',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'total_marks' => 'integer',
            'pass_marks' => 'integer',
            'cq_marks' => 'integer',
            'mcq_marks' => 'integer',
            'practical_marks' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function academicClass(): BelongsTo
    {
        return $this->belongsTo(AcademicClass::class, 'class_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(SubjectTeacherAllocation::class, 'subject_id');
    }
}
