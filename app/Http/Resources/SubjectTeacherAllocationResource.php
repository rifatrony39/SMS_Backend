<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubjectTeacherAllocationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'sessionId' => $this->session_id,
            'classId' => (string) $this->class_id,
            'sectionId' => (string) $this->section_id,
            'subjectId' => (string) $this->subject_id,
            'teacherId' => (string) $this->teacher_id,
            'periodsPerWeek' => $this->periods_per_week,
            'updatedAt' => $this->updated_at?->toISOString(),
        ];
    }
}
