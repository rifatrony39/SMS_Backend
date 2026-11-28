<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FeeStructureResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'name' => $this->name,
            'nameBn' => $this->name_bn ?? '',
            'category' => $this->category,
            'frequency' => $this->frequency,
            'academicYear' => $this->academic_year,
            'classApplicability' => $this->class_applicability ?? [],
            'amount' => $this->amount,
            'dueDayOfMonth' => $this->due_day_of_month,
            'lateFineAmount' => $this->late_fine_amount,
            'isActive' => (bool) $this->is_active,
            'description' => $this->description,
        ];
    }
}
