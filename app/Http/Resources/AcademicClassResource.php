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
        return [
            'id' => (string) $this->id,
            'name' => $this->name,
            'nameBn' => $this->name_bn ?? '',
            'numericOrder' => $this->numeric_order,
            'category' => $this->category,
            'group' => $this->group,
            'tuitionFeeDefault' => $this->tuition_fee_default,
            'description' => $this->description,
            'isActive' => (bool) $this->is_active,
        ];
    }
}
