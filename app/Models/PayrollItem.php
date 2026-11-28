<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'payroll_cycle_id',
        'teacher_id',
        'grade_code',
        'bank_details',
        'bkash_number',
        'earnings',
        'deductions',
        'net_payable_bdt',
        'payment_status',
        'disbursement_mode',
        'payslip_number',
        'disbursed_at',
    ];

    protected function casts(): array
    {
        return [
            'bank_details' => 'array',
            'earnings' => 'array',
            'deductions' => 'array',
            'net_payable_bdt' => 'float',
            'disbursed_at' => 'datetime',
        ];
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(PayrollCycle::class, 'payroll_cycle_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }
}
