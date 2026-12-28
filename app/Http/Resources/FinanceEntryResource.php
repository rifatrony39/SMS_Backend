<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FinanceEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'schoolId' => (string) $this->school_id,
            'type' => $this->type,
            'academicYear' => $this->academic_year,
            'category' => $this->category,
            'title' => $this->title,
            'amount' => $this->amount,
            'entryDate' => $this->entry_date?->format('Y-m-d'),
            'paymentMethod' => $this->payment_method,
            'partyName' => $this->party_name,
            'referenceNo' => $this->reference_no,
            'notes' => $this->notes,
            'recordedBy' => $this->recorded_by,
            'createdAt' => $this->created_at?->toISOString(),
        ];
    }
}
