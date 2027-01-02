<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'admissionNumber' => $this->admission_number,
            'rollNumber' => $this->roll_number,
            'firstName' => $this->first_name,
            'lastName' => $this->last_name,
            'fullNameBn' => $this->full_name_bn,
            'gender' => $this->gender,
            'dateOfBirth' => $this->date_of_birth?->format('Y-m-d'),
            'religion' => $this->religion,
            'bloodGroup' => $this->blood_group,
            'birthRegistrationNumber' => $this->birth_registration_number,
            'photoUrl' => $this->photo_url,
            'sessionYear' => $this->session_year,
            'classId' => $this->class_id ? (string) $this->class_id : null,
            'className' => $this->whenLoaded('academicClass', fn () => $this->academicClass?->name),
            'sectionId' => $this->section_id ? (string) $this->section_id : null,
            'sectionName' => $this->whenLoaded('section', fn () => $this->section?->name),
            'groupStream' => $this->group_stream,
            'previousSchool' => $this->previous_school,
            'previousSessionDue' => $this->previous_session_due,
            'academicHistory' => $this->whenLoaded('academicHistory', fn () => $this->academicHistory->map(fn ($r) => [
                'academicYear' => $r->academic_year,
                'className' => $r->class_name,
                'sectionName' => $r->section_name,
                'rollNumber' => $r->roll_number,
                'gpa' => $r->gpa,
                'totalMarks' => $r->total_marks,
                'resultStatus' => $r->result_status,
                'previousDue' => $r->previous_due,
                'promotedAt' => $r->promoted_at?->toISOString(),
            ])->all()),
            'admissionType' => $this->admission_type,
            'admissionDate' => ($this->admission_date ?? $this->created_at)?->format('Y-m-d'),
            'billingStartMonth' => $this->billing_start_month,
            'parents' => $this->parents,
            'guardianName' => $this->guardian_name,
            'guardianPhone' => $this->guardian_phone,
            'presentAddress' => $this->present_address,
            'permanentAddress' => $this->permanent_address,
            'medicalNotes' => $this->medical_notes,
            'emergencyContactPhone' => $this->emergency_contact_phone,
            'examTotalMarks' => $this->resource->getAttribute('exam_total_marks'),
            'examMeritRank' => $this->resource->getAttribute('exam_merit_rank'),
            'suggestedNewRoll' => $this->resource->getAttribute('suggested_new_roll'),
            'status' => $this->status,
            'createdAt' => $this->created_at?->toISOString(),
        ];
    }
}
