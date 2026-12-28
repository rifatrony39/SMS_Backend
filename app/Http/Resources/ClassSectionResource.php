<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClassSectionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $hasResolved = array_key_exists('resolved_class_teacher_id', $this->resource->getAttributes());
        $classTeacherId = $hasResolved
            ? $this->resource->getAttribute('resolved_class_teacher_id')
            : ($this->class_teacher_id ? (string) $this->class_teacher_id : null);

        $bySession = [];
        if ($this->relationLoaded('sectionClassTeachers')) {
            foreach ($this->sectionClassTeachers as $sct) {
                $bySession[(string) $sct->session_id] = $sct->teacher_id ? (string) $sct->teacher_id : null;
            }
        }

        return [
            'id' => (string) $this->id,
            'classId' => (string) $this->class_id,
            'name' => $this->name,
            'nameBn' => $this->name_bn ?? '',
            'roomNumber' => $this->room_number ?? '',
            'capacity' => $this->capacity,
            'classTeacherId' => $classTeacherId,
            'sessionId' => $this->resource->getAttribute('resolved_session_id'),
            'classTeachersBySession' => $bySession,
            'studentsCount' => $this->resource->getAttribute('resolved_students_count') !== null
                ? (int) $this->resource->getAttribute('resolved_students_count')
                : null,
            'isActive' => (bool) $this->is_active,
        ];
    }
}
