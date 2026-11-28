<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SalaryGrade extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'grade_code',
        'title',
        'title_bn',
        'applicable_roles',
        'basic_salary',
        'house_rent_allowance',
        'medical_allowance',
        'special_allowance',
        'pf_deduction_percentage',
        'gross_salary',
    ];

    protected function casts(): array
    {
        return [
            'applicable_roles' => 'array',
            'basic_salary' => 'float',
            'house_rent_allowance' => 'float',
            'medical_allowance' => 'float',
            'special_allowance' => 'float',
            'pf_deduction_percentage' => 'float',
            'gross_salary' => 'float',
        ];
    }
}
