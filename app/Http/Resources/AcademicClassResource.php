<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AcademicClassResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $groups = $this->groups ?? ($this->group ? [$this->group] : []);

        return [
            'id' => (string) $this->id,
            'name' => $this->name,
            'nameBn' => $this->name_bn ?? '',
            'numericOrder' => $this->numeric_order,
            'category' => $this->category,
            'group' => $groups[0] ?? null,
            'groups' => $groups,
            'tuitionFeeDefault' => $this->tuition_fee_default,
            'admissionFeeDefault' => $this->admission_fee_default ?? 0,
            'description' => $this->description,
            'isActive' => (bool) $this->is_active,
        ];
    }
}
