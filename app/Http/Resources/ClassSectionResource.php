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
        return [
            'id' => (string) $this->id,
            'classId' => (string) $this->class_id,
            'name' => $this->name,
            'nameBn' => $this->name_bn ?? '',
            'roomNumber' => $this->room_number ?? '',
            'capacity' => $this->capacity,
            'classTeacherId' => $this->class_teacher_id ? (string) $this->class_teacher_id : null,
            'isActive' => (bool) $this->is_active,
        ];
    }
}
