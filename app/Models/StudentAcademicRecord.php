<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentAcademicRecord extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'academic_year',
        'class_name',
        'section_name',
        'roll_number',
        'gpa',
        'total_marks',
        'result_status',
        'previous_due',
        'promoted_at',
    ];

    protected function casts(): array
    {
        return [
            'gpa' => 'float',
            'total_marks' => 'float',
            'previous_due' => 'float',
            'promoted_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
