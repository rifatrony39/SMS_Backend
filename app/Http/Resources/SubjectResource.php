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
            'assignedTeachers' => $this->whenLoaded('allocations', fn () => $this->allocations->map(fn ($alloc) => [
                'allocationId' => (string) $alloc->id,
                'teacherId' => (string) $alloc->teacher_id,
                'teacherName' => (string) ($alloc->teacher?->name ?? ''),
                'teacherNameBn' => (string) ($alloc->teacher?->name_bn ?? ''),
                'sectionId' => (string) $alloc->section_id,
                'sectionName' => (string) ($alloc->section?->name ?? ''),
                'sessionId' => (string) ($alloc->session_id ?? ''),
                'periodsPerWeek' => (int) ($alloc->periods_per_week ?? 0),
            ])->values()->all()),
        ];
    }
}
