<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'classId' => (string) $this->class_id,
            'name' => $this->name,
            'nameBn' => $this->name_bn ?? '',
            'code' => $this->code,
            'type' => $this->type,
            'totalMarks' => $this->total_marks,
            'passMarks' => $this->pass_marks,
            'cqMarks' => $this->cq_marks,
            'mcqMarks' => $this->mcq_marks,
            'practicalMarks' => $this->practical_marks,
            'isActive' => (bool) $this->is_active,
        ];
    }
}
