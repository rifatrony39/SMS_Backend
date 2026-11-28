<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExamTypeConfig extends Model
{
    use HasFactory;

    protected $table = 'exam_types';

    protected $fillable = [
        'school_id',
        'code',
        'name_en',
        'name_bn',
        'category',
        'default_max_marks',
        'has_cq_mcq_split',
        'default_cq_marks',
        'default_mcq_marks',
        'default_practical_marks',
    ];

    protected function casts(): array
    {
        return [
            'default_max_marks' => 'integer',
            'has_cq_mcq_split' => 'boolean',
            'default_cq_marks' => 'integer',
            'default_mcq_marks' => 'integer',
            'default_practical_marks' => 'integer',
        ];
    }
}
