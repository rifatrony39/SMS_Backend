<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AssessmentSchemeResource extends JsonResource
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
            'academicSession' => $this->academic_session,
            'targetClass' => $this->target_class,
            'gradingScaleId' => (string) $this->grading_scale_id,
            'isLocked' => (bool) $this->is_locked,
            'weightages' => $this->weightages ?? [],
            'componentRules' => $this->component_rules ?? [],
            'fourthSubject' => $this->fourth_subject ?? [],
            'graceMark' => $this->grace_mark ?? [],
            'updatedAt' => $this->updated_at?->toISOString(),
        ];
    }
}
