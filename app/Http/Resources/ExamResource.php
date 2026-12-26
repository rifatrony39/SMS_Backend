<?php

namespace App\Http\Resources;

use App\Services\ExamResultService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExamResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'title' => $this->title,
            'session' => $this->session,
            'term' => $this->term,
            'examCategory' => $this->exam_category,
            'startDate' => $this->start_date?->format('Y-m-d'),
            'endDate' => $this->end_date?->format('Y-m-d'),
            'targetClassIds' => array_map('strval', $this->target_class_ids ?? []),
            'targetClasses' => $this->target_classes ?? [],
            'status' => $this->status,
            'assessmentPolicy' => ExamResultService::policyFor($this->resource),
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];
    }
}
