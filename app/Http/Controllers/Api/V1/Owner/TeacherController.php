<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\TeacherResource;
use App\Models\Teacher;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeacherController extends Controller
{
    use ApiResponse, ResolvesSchool;

    public function index(Request $request): JsonResponse
    {
        $query = Teacher::where('school_id', $this->schoolId($request));

        if ($request->filled('category')) {
            $query->where('category', $request->query('category'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('department')) {
            $query->where('department', $request->query('department'));
        }
        if ($request->filled('search')) {
            $search = $request->query('search');
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('employee_id', 'ilike', "%{$search}%")
                    ->orWhere('email', 'ilike', "%{$search}%")
                    ->orWhere('phone', 'ilike', "%{$search}%");
            });
        }

        $perPage = (int) $request->query('perPage', 20);
        $paginator = $query->orderBy('employee_id')->paginate($perPage);

        return $this->paginated($paginator, TeacherResource::class, 'Teachers retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employeeId' => ['required', 'string', 'max:50'],
            'branchId' => ['nullable', 'integer', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:255'],
            'nameBn' => ['nullable', 'string', 'max:255'],
            'photoUrl' => ['nullable', 'string'],
            'category' => ['nullable', 'in:teacher,staff'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'gender' => ['nullable', 'in:male,female,other'],
            'dateOfBirth' => ['nullable', 'date'],
            'bloodGroup' => ['nullable', 'string', 'max:10'],
            'religion' => ['nullable', 'string', 'max:50'],
            'nidNumber' => ['nullable', 'string', 'max:50'],
            'maritalStatus' => ['nullable', 'in:single,married,other'],
            'designation' => ['required', 'string', 'max:100'],
            'department' => ['nullable', 'string', 'max:100'],
            'qualification' => ['nullable', 'string', 'max:255'],
            'institution' => ['nullable', 'string', 'max:255'],
            'joiningDate' => ['required', 'date'],
            'employmentType' => ['nullable', 'in:full_time,part_time,contractual'],
            'basicSalary' => ['nullable', 'numeric', 'min:0'],
            'experienceYears' => ['nullable', 'string', 'max:50'],
            'fatherName' => ['nullable', 'string', 'max:255'],
            'fatherNameBn' => ['nullable', 'string', 'max:255'],
            'motherName' => ['nullable', 'string', 'max:255'],
            'motherNameBn' => ['nullable', 'string', 'max:255'],
            'emergencyContactName' => ['nullable', 'string', 'max:255'],
            'emergencyContactRelation' => ['nullable', 'string', 'max:100'],
            'emergencyContactPhone' => ['nullable', 'string', 'max:30'],
            'presentAddress' => ['nullable', 'array'],
            'permanentAddress' => ['nullable', 'array'],
            'bioNotes' => ['nullable', 'string'],
            'status' => ['nullable', 'in:active,on_leave,resigned'],
        ]);

        $teacher = Teacher::create([
            'school_id' => $this->schoolId($request),
            'branch_id' => $validated['branchId'] ?? null,
            'employee_id' => $validated['employeeId'],
            'name' => $validated['name'],
            'name_bn' => $validated['nameBn'] ?? null,
            'photo_url' => $validated['photoUrl'] ?? null,
            'category' => $validated['category'] ?? 'teacher',
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'gender' => $validated['gender'] ?? null,
            'date_of_birth' => $validated['dateOfBirth'] ?? null,
            'blood_group' => $validated['bloodGroup'] ?? null,
            'religion' => $validated['religion'] ?? null,
            'nid_number' => $validated['nidNumber'] ?? null,
            'marital_status' => $validated['maritalStatus'] ?? null,
            'designation' => $validated['designation'],
            'department' => $validated['department'] ?? null,
            'qualification' => $validated['qualification'] ?? null,
            'institution' => $validated['institution'] ?? null,
            'joining_date' => $validated['joiningDate'],
            'employment_type' => $validated['employmentType'] ?? 'full_time',
            'basic_salary' => $validated['basicSalary'] ?? 0,
            'experience_years' => $validated['experienceYears'] ?? null,
            'father_name' => $validated['fatherName'] ?? null,
            'father_name_bn' => $validated['fatherNameBn'] ?? null,
            'mother_name' => $validated['motherName'] ?? null,
            'mother_name_bn' => $validated['motherNameBn'] ?? null,
            'emergency_contact_name' => $validated['emergencyContactName'] ?? null,
            'emergency_contact_relation' => $validated['emergencyContactRelation'] ?? null,
            'emergency_contact_phone' => $validated['emergencyContactPhone'] ?? null,
            'present_address' => $validated['presentAddress'] ?? null,
            'permanent_address' => $validated['permanentAddress'] ?? null,
            'bio_notes' => $validated['bioNotes'] ?? null,
            'status' => $validated['status'] ?? 'active',
        ]);

        return $this->success((new TeacherResource($teacher))->resolve(), 'Teacher created', 201);
    }

    public function show(Request $request, Teacher $teacher): JsonResponse
    {
        abort_if($teacher->school_id !== $this->schoolId($request), 404);

        return $this->success((new TeacherResource($teacher))->resolve(), 'Teacher retrieved');
    }

    public function update(Request $request, Teacher $teacher): JsonResponse
    {
        abort_if($teacher->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'nameBn' => ['sometimes', 'nullable', 'string', 'max:255'],
            'category' => ['sometimes', 'in:teacher,staff'],
            'email' => ['sometimes', 'email', 'max:255'],
            'phone' => ['sometimes', 'string', 'max:30'],
            'designation' => ['sometimes', 'string', 'max:100'],
            'department' => ['sometimes', 'nullable', 'string', 'max:100'],
            'basicSalary' => ['sometimes', 'numeric', 'min:0'],
            'status' => ['sometimes', 'in:active,on_leave,resigned'],
            'presentAddress' => ['sometimes', 'nullable', 'array'],
            'permanentAddress' => ['sometimes', 'nullable', 'array'],
            'bioNotes' => ['sometimes', 'nullable', 'string'],
        ]);

        $teacher->update([
            'name' => $validated['name'] ?? $teacher->name,
            'name_bn' => array_key_exists('nameBn', $validated) ? $validated['nameBn'] : $teacher->name_bn,
            'category' => $validated['category'] ?? $teacher->category,
            'email' => $validated['email'] ?? $teacher->email,
            'phone' => $validated['phone'] ?? $teacher->phone,
            'designation' => $validated['designation'] ?? $teacher->designation,
            'department' => array_key_exists('department', $validated) ? $validated['department'] : $teacher->department,
            'basic_salary' => $validated['basicSalary'] ?? $teacher->basic_salary,
            'status' => $validated['status'] ?? $teacher->status,
            'present_address' => array_key_exists('presentAddress', $validated) ? $validated['presentAddress'] : $teacher->present_address,
            'permanent_address' => array_key_exists('permanentAddress', $validated) ? $validated['permanentAddress'] : $teacher->permanent_address,
            'bio_notes' => array_key_exists('bioNotes', $validated) ? $validated['bioNotes'] : $teacher->bio_notes,
        ]);

        return $this->success((new TeacherResource($teacher))->resolve(), 'Teacher updated');
    }

    public function destroy(Request $request, Teacher $teacher): JsonResponse
    {
        abort_if($teacher->school_id !== $this->schoolId($request), 404);
        $teacher->delete();

        return $this->success(null, 'Teacher deleted');
    }
}
