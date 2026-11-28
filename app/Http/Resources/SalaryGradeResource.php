<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalaryGradeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'gradeCode' => $this->grade_code,
            'title' => $this->title,
            'titleBn' => $this->title_bn ?? '',
            'applicableRoles' => $this->applicable_roles ?? [],
            'basicSalary' => $this->basic_salary,
            'houseRentAllowance' => $this->house_rent_allowance,
            'medicalAllowance' => $this->medical_allowance,
            'specialAllowance' => $this->special_allowance,
            'pfDeductionPercentage' => $this->pf_deduction_percentage,
            'grossSalary' => $this->gross_salary,
        ];
    }
}
