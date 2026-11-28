<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FeeStructure extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'name',
        'name_bn',
        'category',
        'frequency',
        'academic_year',
        'class_applicability',
        'amount',
        'due_day_of_month',
        'late_fine_amount',
        'is_active',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'class_applicability' => 'array',
            'amount' => 'float',
            'due_day_of_month' => 'integer',
            'late_fine_amount' => 'float',
            'is_active' => 'boolean',
        ];
    }
}
