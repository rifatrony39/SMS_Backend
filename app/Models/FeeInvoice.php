<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeeInvoice extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'branch_id',
        'receipt_number',
        'student_id',
        'academic_year',
        'billing_month',
        'billing_month_bn',
        'fee_items',
        'total_bill',
        'waiver_discount',
        'discount_type',
        'discount_reference',
        'late_fine',
        'net_payable',
        'paid_amount',
        'due_amount',
        'status',
        'payment_method',
        'paid_at',
        'bank_transaction_id',
        'received_by',
    ];

    protected function casts(): array
    {
        return [
            'fee_items' => 'array',
            'total_bill' => 'float',
            'waiver_discount' => 'float',
            'late_fine' => 'float',
            'net_payable' => 'float',
            'paid_amount' => 'float',
            'due_amount' => 'float',
            'paid_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
