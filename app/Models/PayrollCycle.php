<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollCycle extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'month',
        'month_bn',
        'cycle_code',
        'total_employees',
        'total_gross_payroll',
        'total_pf_contribution',
        'total_other_deductions',
        'total_net_disbursement',
        'workflow_status',
        'approved_by',
        'approved_at',
        'disbursed_by',
        'disbursed_at',
    ];

    protected function casts(): array
    {
        return [
            'total_employees' => 'integer',
            'total_gross_payroll' => 'float',
            'total_pf_contribution' => 'float',
            'total_other_deductions' => 'float',
            'total_net_disbursement' => 'float',
            'approved_at' => 'datetime',
            'disbursed_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class, 'payroll_cycle_id');
    }
}
