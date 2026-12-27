<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FeeInvoiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $student = $this->whenLoaded('student');
        $branch = $this->whenLoaded('branch');

        return [
            'id' => (string) $this->id,
            'receiptNumber' => $this->receipt_number,
            'studentId' => (string) $this->student_id,
            'studentName' => $student ? trim("{$student->first_name} {$student->last_name}") : '',
            'studentNameBn' => $student?->full_name_bn ?? '',
            'rollNumber' => $student?->roll_number ?? '',
            'className' => $student?->academicClass?->name ?? '',
            'section' => $student?->section?->name ?? '',
            'academicYear' => $this->academic_year,
            'campusBranch' => $branch?->name ?? 'Main Campus',
            'guardianName' => $student?->guardian_name ?? '',
            'guardianPhone' => $student?->guardian_phone ?? '',
            'billingMonth' => $this->billing_month,
            'billingMonthBn' => $this->billing_month_bn ?? '',
            'feeItems' => $this->fee_items ?? [],
            'totalBill' => $this->total_bill,
            'waiverDiscount' => $this->waiver_discount,
            'discountType' => $this->discount_type,
            'discountReference' => $this->discount_reference,
            'lateFine' => $this->late_fine,
            'netPayable' => $this->net_payable,
            'paidAmount' => $this->paid_amount,
            'dueAmount' => $this->due_amount,
            'status' => $this->status,
            'paymentMethod' => $this->payment_method,
            'paidAt' => $this->paid_at?->toISOString(),
            'bankTransactionId' => $this->bank_transaction_id,
            'receivedBy' => $this->received_by,
        ];
    }
}
