<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeeWaiver extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'student_id',
        'waiver_type',
        'requested_percentage',
        'monthly_savings_bdt',
        'reason',
        'applicant_relation',
        'status',
        'applied_date',
        'reviewed_by',
    ];

    protected function casts(): array
    {
        return [
            'requested_percentage' => 'float',
            'monthly_savings_bdt' => 'float',
            'applied_date' => 'date:Y-m-d',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
