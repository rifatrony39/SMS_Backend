<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\StudentResource;
use App\Models\Student;
use App\Models\StudentAcademicRecord;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentController extends Controller
{
    use ApiResponse, ResolvesSchool;

    public function index(Request $request): JsonResponse
    {
        $query = Student::with(['academicClass', 'section'])
            ->where('school_id', $this->schoolId($request));

        if ($request->filled('sessionYear')) {
            $query->where('session_year', $request->query('sessionYear'));
        }
        if ($request->filled('classId')) {
            $query->where('class_id', $request->query('classId'));
        }
        if ($request->filled('sectionId')) {
            $query->where('section_id', $request->query('sectionId'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('search')) {
            $search = $request->query('search');
            $query->where(function ($q) use ($search): void {
                $q->where('first_name', 'ilike', "%{$search}%")
                    ->orWhere('last_name', 'ilike', "%{$search}%")
                    ->orWhere('admission_number', 'ilike', "%{$search}%")
                    ->orWhere('roll_number', 'ilike', "%{$search}%")
                    ->orWhere('guardian_phone', 'ilike', "%{$search}%");
            });
        }

        $perPage = (int) $request->query('perPage', 20);
        $paginator = $query->orderBy('class_id')->orderBy('roll_number')->paginate($perPage);

        return $this->paginated($paginator, StudentResource::class, 'Students retrieved');
    }

    /**
     * Generate unique Student ID in format: STD + YY + 0001.
     */
    private function generateAdmissionNumber(int $schoolId): string
    {
        $prefix = 'STD'.now()->format('y');
        $sequence = Student::where('school_id', $schoolId)->count() + 1;

        do {
            $admissionNumber = $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
            $exists = Student::where('school_id', $schoolId)
                ->where('admission_number', $admissionNumber)
                ->exists();
            $sequence++;
        } while ($exists);

        return $admissionNumber;
    }

    /**
     * Generate next roll number (+1 from the highest existing roll in the same class, section, and session).
     */
    private function generateNextRollNumber(int $schoolId, int $classId, int $sectionId, string $sessionYear): string
    {
        $existingRolls = Student::where('school_id', $schoolId)
            ->where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->where('session_year', $sessionYear)
            ->pluck('roll_number');

        $maxRoll = 0;
        foreach ($existingRolls as $roll) {
            if (is_numeric($roll)) {
                $maxRoll = max($maxRoll, (int) $roll);
            }
        }

        return str_pad((string) ($maxRoll + 1), 2, '0', STR_PAD_LEFT);
    }

    public function store(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);

        $validated = $request->validate([
            'admissionNumber' => ['nullable', 'string', 'max:50'],
            'rollNumber' => ['nullable', 'string', 'max:30'],
            'firstName' => ['required', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'fullNameBn' => ['nullable', 'string', 'max:255'],
            'gender' => ['required', 'in:male,female,other'],
            'dateOfBirth' => ['required', 'date'],
            'religion' => ['nullable', 'string', 'max:50'],
            'bloodGroup' => ['nullable', 'string', 'max:10'],
            'birthRegistrationNumber' => ['nullable', 'string', 'max:100'],
            'photoUrl' => ['nullable', 'string'],
            'sessionYear' => ['nullable', 'string', 'max:20'],
            'classId' => ['required', 'integer', 'exists:academic_classes,id'],
            'sectionId' => ['required', 'integer', 'exists:class_sections,id'],
            'branchId' => ['nullable', 'integer', 'exists:branches,id'],
            'groupStream' => ['nullable', 'string', 'max:100'],
            'previousSchool' => ['nullable', 'string', 'max:255'],
            'previousSessionDue' => ['nullable', 'numeric', 'min:0'],
            'admissionType' => ['nullable', 'in:regular_promoted,new_admission'],
            'parents' => ['nullable', 'array'],
            'guardianName' => ['required', 'string', 'max:255'],
            'guardianPhone' => ['required', 'string', 'max:30'],
            'presentAddress' => ['nullable', 'array'],
            'permanentAddress' => ['nullable', 'array'],
            'medicalNotes' => ['nullable', 'string'],
            'emergencyContactPhone' => ['nullable', 'string', 'max:30'],
            'status' => ['nullable', 'in:active,inactive,graduated,transferred'],
        ]);

        $sessionYear = $validated['sessionYear'] ?? date('Y');
        $rollNumber = ! empty($validated['rollNumber'])
            ? $validated['rollNumber']
            : $this->generateNextRollNumber($schoolId, (int) $validated['classId'], (int) $validated['sectionId'], $sessionYear);

        $student = Student::create([
            'school_id' => $schoolId,
            'branch_id' => $validated['branchId'] ?? null,
            'admission_number' => $this->generateAdmissionNumber($schoolId),
            'roll_number' => $rollNumber,
            'first_name' => $validated['firstName'],
            'last_name' => $validated['lastName'],
            'full_name_bn' => $validated['fullNameBn'] ?? null,
            'gender' => $validated['gender'],
            'date_of_birth' => $validated['dateOfBirth'],
            'religion' => $validated['religion'] ?? null,
            'blood_group' => $validated['bloodGroup'] ?? null,
            'birth_registration_number' => $validated['birthRegistrationNumber'] ?? null,
            'photo_url' => $validated['photoUrl'] ?? null,
            'session_year' => $sessionYear,
            'class_id' => $validated['classId'],
            'section_id' => $validated['sectionId'],
            'group_stream' => $validated['groupStream'] ?? null,
            'previous_school' => $validated['previousSchool'] ?? null,
            'previous_session_due' => $validated['previousSessionDue'] ?? 0,
            'admission_type' => $validated['admissionType'] ?? 'new_admission',
            'parents' => $validated['parents'] ?? null,
            'guardian_name' => $validated['guardianName'],
            'guardian_phone' => $validated['guardianPhone'],
            'present_address' => $validated['presentAddress'] ?? null,
            'permanent_address' => $validated['permanentAddress'] ?? null,
            'medical_notes' => $validated['medicalNotes'] ?? null,
            'emergency_contact_phone' => $validated['emergencyContactPhone'] ?? null,
            'status' => $validated['status'] ?? 'active',
        ]);

        $student->load(['academicClass', 'section', 'academicHistory']);

        return $this->success((new StudentResource($student))->resolve(), 'Student created', 201);
    }

    public function show(Request $request, Student $student): JsonResponse
    {
        abort_if($student->school_id !== $this->schoolId($request), 404);
        $student->load(['academicClass', 'section', 'academicHistory']);

        return $this->success((new StudentResource($student))->resolve(), 'Student retrieved');
    }

    public function update(Request $request, Student $student): JsonResponse
    {
        abort_if($student->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'rollNumber' => ['sometimes', 'string', 'max:30'],
            'firstName' => ['sometimes', 'string', 'max:100'],
            'lastName' => ['sometimes', 'string', 'max:100'],
            'fullNameBn' => ['sometimes', 'nullable', 'string', 'max:255'],
            'gender' => ['sometimes', 'in:male,female,other'],
            'dateOfBirth' => ['sometimes', 'date'],
            'religion' => ['sometimes', 'nullable', 'string', 'max:50'],
            'bloodGroup' => ['sometimes', 'nullable', 'string', 'max:10'],
            'birthRegistrationNumber' => ['sometimes', 'nullable', 'string', 'max:100'],
            'photoUrl' => ['sometimes', 'nullable', 'string'],
            'sessionYear' => ['sometimes', 'nullable', 'string', 'max:20'],
            'classId' => ['sometimes', 'integer', 'exists:academic_classes,id'],
            'sectionId' => ['sometimes', 'integer', 'exists:class_sections,id'],
            'branchId' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
            'groupStream' => ['sometimes', 'nullable', 'string', 'max:100'],
            'previousSchool' => ['sometimes', 'nullable', 'string', 'max:255'],
            'previousSessionDue' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'admissionType' => ['sometimes', 'nullable', 'in:regular_promoted,new_admission'],
            'guardianName' => ['sometimes', 'string', 'max:255'],
            'guardianPhone' => ['sometimes', 'string', 'max:30'],
            'status' => ['sometimes', 'in:active,inactive,graduated,transferred'],
            'parents' => ['sometimes', 'nullable', 'array'],
            'presentAddress' => ['sometimes', 'nullable', 'array'],
            'permanentAddress' => ['sometimes', 'nullable', 'array'],
            'medicalNotes' => ['sometimes', 'nullable', 'string'],
            'emergencyContactPhone' => ['sometimes', 'nullable', 'string', 'max:30'],
        ]);

        $student->update([
            'roll_number' => $validated['rollNumber'] ?? $student->roll_number,
            'first_name' => $validated['firstName'] ?? $student->first_name,
            'last_name' => $validated['lastName'] ?? $student->last_name,
            'full_name_bn' => array_key_exists('fullNameBn', $validated) ? $validated['fullNameBn'] : $student->full_name_bn,
            'gender' => $validated['gender'] ?? $student->gender,
            'date_of_birth' => $validated['dateOfBirth'] ?? $student->date_of_birth,
            'religion' => array_key_exists('religion', $validated) ? $validated['religion'] : $student->religion,
            'blood_group' => array_key_exists('bloodGroup', $validated) ? $validated['bloodGroup'] : $student->blood_group,
            'birth_registration_number' => array_key_exists('birthRegistrationNumber', $validated) ? $validated['birthRegistrationNumber'] : $student->birth_registration_number,
            'photo_url' => array_key_exists('photoUrl', $validated) ? $validated['photoUrl'] : $student->photo_url,
            'session_year' => $validated['sessionYear'] ?? $student->session_year,
            'class_id' => $validated['classId'] ?? $student->class_id,
            'section_id' => $validated['sectionId'] ?? $student->section_id,
            'branch_id' => array_key_exists('branchId', $validated) ? $validated['branchId'] : $student->branch_id,
            'group_stream' => array_key_exists('groupStream', $validated) ? $validated['groupStream'] : $student->group_stream,
            'previous_school' => array_key_exists('previousSchool', $validated) ? $validated['previousSchool'] : $student->previous_school,
            'previous_session_due' => $validated['previousSessionDue'] ?? $student->previous_session_due,
            'admission_type' => $validated['admissionType'] ?? $student->admission_type,
            'guardian_name' => $validated['guardianName'] ?? $student->guardian_name,
            'guardian_phone' => $validated['guardianPhone'] ?? $student->guardian_phone,
            'status' => $validated['status'] ?? $student->status,
            'parents' => array_key_exists('parents', $validated) ? $validated['parents'] : $student->parents,
            'present_address' => array_key_exists('presentAddress', $validated) ? $validated['presentAddress'] : $student->present_address,
            'permanent_address' => array_key_exists('permanentAddress', $validated) ? $validated['permanentAddress'] : $student->permanent_address,
            'medical_notes' => array_key_exists('medicalNotes', $validated) ? $validated['medicalNotes'] : $student->medical_notes,
            'emergency_contact_phone' => array_key_exists('emergencyContactPhone', $validated) ? $validated['emergencyContactPhone'] : $student->emergency_contact_phone,
        ]);

        $student->load(['academicClass', 'section', 'academicHistory']);

        return $this->success((new StudentResource($student))->resolve(), 'Student updated');
    }

    public function updateStatus(Request $request, Student $student): JsonResponse
    {
        abort_if($student->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'status' => ['sometimes', 'in:active,inactive,graduated,transferred'],
        ]);

        $nextStatus = $validated['status'] ?? ($student->status === 'active' ? 'inactive' : 'active');
        $student->update(['status' => $nextStatus]);

        $student->load(['academicClass', 'section', 'academicHistory']);

        return $this->success((new StudentResource($student))->resolve(), 'Student status updated');
    }

    public function destroy(Request $request, Student $student): JsonResponse
    {
        abort_if($student->school_id !== $this->schoolId($request), 404);
        $student->delete();

        return $this->success(null, 'Student deleted');
    }

    public function promote(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);

        $validated = $request->validate([
            'targetSessionYear' => ['required', 'string', 'max:20'],
            'candidates' => ['required', 'array', 'min:1'],
            'candidates.*.studentId' => ['required', 'integer', 'exists:students,id'],
            'candidates.*.action' => ['required', 'in:promote,retain,graduate,transfer'],
            'candidates.*.targetClassId' => ['required_if:candidates.*.action,promote,retain', 'nullable', 'integer', 'exists:academic_classes,id'],
            'candidates.*.targetSectionId' => ['required_if:candidates.*.action,promote,retain', 'nullable', 'integer', 'exists:class_sections,id'],
            'candidates.*.targetRoll' => ['nullable', 'string', 'max:30'],
            'candidates.*.gpa' => ['nullable', 'numeric'],
            'candidates.*.annualMarks' => ['nullable', 'numeric'],
            'candidates.*.unpaidDues' => ['nullable', 'numeric'],
        ]);

        $processed = DB::transaction(function () use ($schoolId, $validated): int {
            $count = 0;
            $statusMap = [
                'promote' => 'promoted',
                'retain' => 'retained',
                'graduate' => 'graduated',
                'transfer' => 'transferred',
            ];

            foreach ($validated['candidates'] as $candidate) {
                $student = Student::with(['academicClass', 'section'])
                    ->where('school_id', $schoolId)
                    ->findOrFail($candidate['studentId']);

                StudentAcademicRecord::create([
                    'student_id' => $student->id,
                    'academic_year' => $student->session_year ?? date('Y'),
                    'class_name' => $student->academicClass?->name ?? '',
                    'section_name' => $student->section?->name ?? '',
                    'roll_number' => $student->roll_number,
                    'gpa' => $candidate['gpa'] ?? null,
                    'total_marks' => $candidate['annualMarks'] ?? null,
                    'result_status' => $statusMap[$candidate['action']],
                    'previous_due' => $candidate['unpaidDues'] ?? 0,
                    'promoted_at' => now(),
                ]);

                if (in_array($candidate['action'], ['graduate', 'transfer'], true)) {
                    $student->update([
                        'status' => $statusMap[$candidate['action']],
                    ]);
                } else {
                    $student->update([
                        'session_year' => $validated['targetSessionYear'],
                        'class_id' => $candidate['targetClassId'] ?? $student->class_id,
                        'section_id' => $candidate['targetSectionId'] ?? $student->section_id,
                        'roll_number' => $candidate['targetRoll'] ?? $student->roll_number,
                        'previous_session_due' => $candidate['unpaidDues'] ?? $student->previous_session_due,
                        'admission_type' => 'regular_promoted',
                    ]);
                }

                $count++;
            }

            return $count;
        });

        return $this->success(['promotedCount' => $processed], 'Students promoted successfully');
    }
}
