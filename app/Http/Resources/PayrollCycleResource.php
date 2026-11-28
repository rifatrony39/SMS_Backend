<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PayrollCycleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'month' => $this->month,
            'monthBn' => $this->month_bn ?? '',
            'cycleCode' => $this->cycle_code,
            'totalEmployees' => $this->total_employees,
            'totalGrossPayroll' => $this->total_gross_payroll,
            'totalProvidentFundContribution' => $this->total_pf_contribution,
            'totalOtherDeductions' => $this->total_other_deductions,
            'totalNetDisbursement' => $this->total_net_disbursement,
            'workflowStatus' => $this->workflow_status,
            'approvedBy' => $this->approved_by,
            'approvedAt' => $this->approved_at?->toISOString(),
            'disbursedBy' => $this->disbursed_by,
            'disbursedAt' => $this->disbursed_at?->toISOString(),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => (string) $item->id,
                'employeeId' => $item->teacher?->employee_id ?? '',
                'name' => $item->teacher?->name ?? '',
                'nameBn' => $item->teacher?->name_bn ?? '',
                'designation' => $item->teacher?->designation ?? '',
                'department' => $item->teacher?->department ?? '',
                'campusBranch' => $item->teacher?->branch?->name ?? 'Main Campus',
                'gradeCode' => $item->grade_code,
                'joiningDate' => $item->teacher?->joining_date?->format('Y-m-d'),
                'bankDetails' => $item->bank_details ?? [],
                'bkashNumber' => $item->bkash_number,
                'earnings' => $item->earnings ?? [],
                'deductions' => $item->deductions ?? [],
                'netPayableBDT' => $item->net_payable_bdt,
                'paymentStatus' => $item->payment_status,
                'disbursementMode' => $item->disbursement_mode,
                'payslipNumber' => $item->payslip_number,
                'disbursedAt' => $item->disbursed_at?->toISOString(),
            ])->all()),
        ];
    }
}
