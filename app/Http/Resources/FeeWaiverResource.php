<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FeeWaiverResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $student = $this->whenLoaded('student');

        return [
            'id' => (string) $this->id,
            'studentId' => (string) $this->student_id,
            'studentName' => $student ? trim("{$student->first_name} {$student->last_name}") : '',
            'studentNameBn' => $student?->full_name_bn ?? '',
            'className' => $student?->academicClass?->name ?? '',
            'campusBranch' => $student?->branch?->name ?? 'Main Campus',
            'waiverType' => $this->waiver_type,
            'requestedPercentage' => $this->requested_percentage,
            'monthlySavingsBDT' => $this->monthly_savings_bdt,
            'reason' => $this->reason,
            'applicantRelation' => $this->applicant_relation,
            'status' => $this->status,
            'appliedDate' => $this->applied_date?->format('Y-m-d'),
            'reviewedBy' => $this->reviewed_by,
        ];
    }
}
