<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExamTypeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'code' => $this->code,
            'nameEn' => $this->name_en,
            'nameBn' => $this->name_bn ?? '',
            'category' => $this->category,
            'defaultMaxMarks' => $this->default_max_marks,
            'hasCqMcqSplit' => (bool) $this->has_cq_mcq_split,
            'defaultCqMarks' => $this->default_cq_marks,
            'defaultMcqMarks' => $this->default_mcq_marks,
            'defaultPracticalMarks' => $this->default_practical_marks,
        ];
    }
}
