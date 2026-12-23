<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'employeeId' => $this->employee_id,
            'name' => $this->name,
            'nameBn' => $this->name_bn,
            'photoUrl' => $this->resolvePhotoUrl($request),
            'category' => $this->category,
            'isTeacher' => (bool) $this->is_teacher,
            'role' => $this->role ?? 'teacher',
            'permissions' => $this->permissions ?? [],
            'initialPassword' => $this->when($request->user()?->role === 'school_owner', $this->initial_password),
            'email' => $this->email,
            'phone' => $this->phone,
            'gender' => $this->gender,
            'dateOfBirth' => $this->date_of_birth?->format('Y-m-d'),
            'bloodGroup' => $this->blood_group,
            'religion' => $this->religion,
            'nidNumber' => $this->nid_number,
            'maritalStatus' => $this->marital_status,
            'designation' => $this->designation,
            'department' => $this->department,
            'qualification' => $this->qualification,
            'institution' => $this->institution,
            'joiningDate' => $this->joining_date?->format('Y-m-d'),
            'employmentType' => $this->employment_type,
            'basicSalary' => $this->basic_salary,
            'experienceYears' => $this->experience_years,
            'fatherName' => $this->father_name,
            'fatherNameBn' => $this->father_name_bn,
            'motherName' => $this->mother_name,
            'motherNameBn' => $this->mother_name_bn,
            'emergencyContactName' => $this->emergency_contact_name,
            'emergencyContactRelation' => $this->emergency_contact_relation,
            'emergencyContactPhone' => $this->emergency_contact_phone,
            'presentAddress' => $this->present_address,
            'permanentAddress' => $this->permanent_address,
            'bioNotes' => $this->bio_notes,
            'status' => $this->status,
            'inactiveAt' => $this->inactive_at?->toISOString(),
            'createdAt' => $this->created_at?->toISOString(),
        ];
    }

    private function resolvePhotoUrl(Request $request): ?string
    {
        if (! $this->photo_url) {
            return null;
        }

        if (str_starts_with($this->photo_url, 'http://') || str_starts_with($this->photo_url, 'https://')) {
            return $this->photo_url;
        }

        return $request->getSchemeAndHttpHost().'/'.ltrim($this->photo_url, '/');
    }
}
