<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\TeacherResource;
use App\Models\Teacher;
use App\Models\User;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class TeacherController extends Controller
{
    use ApiResponse, ResolvesSchool;

    /**
     * Generate initial password from DOB (ddmmyyyy), joining date (ddmmyyyy), or fallback '12345678'.
     */
    private function generateInitialPassword(?string $dateOfBirth, ?string $joiningDate): string
    {
        if (! empty($dateOfBirth)) {
            return Carbon::parse($dateOfBirth)->format('dmY');
        }

        if (! empty($joiningDate)) {
            return Carbon::parse($joiningDate)->format('dmY');
        }

        return '12345678';
    }

    /**
     * Generate unique Employee ID in format: TS + YY + MM + 001 (count of teachers & staff).
     */
    private function generateEmployeeId(int $schoolId): string
    {
        $prefix = 'TS'.now()->format('ym');
        $sequence = Teacher::where('school_id', $schoolId)->count() + 1;

        do {
            $employeeId = $prefix.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
            $exists = Teacher::where('school_id', $schoolId)
                ->where('employee_id', $employeeId)
                ->exists();
            $sequence++;
        } while ($exists);

        return $employeeId;
    }

    /**
     * Save a base64 data URI photo to public storage and return its /storage path.
     */
    private function storeBase64Photo(string $dataUri): ?string
    {
        if (! preg_match('/^data:image\/([a-zA-Z0-9+.-]+);base64,(.+)$/s', $dataUri, $matches)) {
            return null;
        }

        $binary = base64_decode($matches[2], true);
        if ($binary === false) {
            return null;
        }

        $extMap = [
            'jpeg' => 'jpg',
            'jpg' => 'jpg',
            'png' => 'png',
            'webp' => 'webp',
            'gif' => 'gif',
            'svg+xml' => 'svg',
        ];
        $ext = $extMap[strtolower($matches[1])] ?? 'png';

        $path = 'teacher-photos/'.uniqid('teacher_', true).'.'.$ext;
        Storage::disk('public')->put($path, $binary);

        return '/storage/'.$path;
    }

    private function resolveIncomingPhoto(Request $request, ?string $photoUrl): ?string
    {
        if ($request->hasFile('photo')) {
            $path = $request->file('photo')->store('teacher-photos', 'public');

            return '/storage/'.$path;
        }

        if ($photoUrl && str_starts_with($photoUrl, 'data:image/')) {
            return $this->storeBase64Photo($photoUrl);
        }

        return $photoUrl;
    }

    public function index(Request $request): JsonResponse
    {
        $query = Teacher::where('school_id', $this->schoolId($request));

        if ($request->filled('category')) {
            $query->where('category', $request->query('category'));
        }
        if ($request->filled('isTeacher')) {
            $query->where('is_teacher', filter_var($request->query('isTeacher'), FILTER_VALIDATE_BOOLEAN));
        }
        if ($request->filled('role')) {
            $query->where('role', $request->query('role'));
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
        $paginator = $query->orderByDesc('id')->paginate($perPage);

        return $this->paginated($paginator, TeacherResource::class, 'Teachers retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);

        $validated = $request->validate([
            'branchId' => ['nullable', 'integer', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:255'],
            'nameBn' => ['nullable', 'string', 'max:255'],
            'photoUrl' => ['nullable', 'string'],
            'photo' => ['nullable', 'image', 'max:2048'],
            'category' => ['nullable', 'in:teacher,staff'],
            'isTeacher' => ['nullable', 'boolean'],
            'role' => ['nullable', 'in:teacher,admin,accountant,staff'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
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
            'joiningDate' => ['nullable', 'date'],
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
            'status' => ['nullable', 'in:active,inactive,on_leave,resigned'],
        ]);

        $isTeacher = $validated['isTeacher'] ?? (($validated['category'] ?? 'teacher') === 'teacher');
        $category = $validated['category'] ?? ($isTeacher ? 'teacher' : 'staff');
        $primaryRole = $validated['role'] ?? ($isTeacher ? 'teacher' : 'staff');
        $permissions = $validated['permissions'] ?? [$primaryRole];
        $photoPath = $this->resolveIncomingPhoto($request, $validated['photoUrl'] ?? null);
        $plainPassword = $this->generateInitialPassword(
            $validated['dateOfBirth'] ?? null,
            $validated['joiningDate'] ?? null,
        );

        $teacher = DB::transaction(function () use (
            $schoolId,
            $validated,
            $isTeacher,
            $category,
            $primaryRole,
            $permissions,
            $photoPath,
            $plainPassword
        ): Teacher {
            $user = User::updateOrCreate(
                ['email' => $validated['email']],
                [
                    'name' => $validated['name'],
                    'password' => $plainPassword,
                    'phone' => $validated['phone'],
                    'role' => $primaryRole,
                    'school_id' => $schoolId,
                    'branch_id' => $validated['branchId'] ?? null,
                    'permissions' => $permissions,
                    'is_active' => ($validated['status'] ?? 'active') === 'active',
                ]
            );

            return Teacher::create([
                'school_id' => $schoolId,
                'branch_id' => $validated['branchId'] ?? null,
                'user_id' => $user->id,
                'employee_id' => $this->generateEmployeeId($schoolId),
                'name' => $validated['name'],
                'name_bn' => $validated['nameBn'] ?? null,
                'photo_url' => $photoPath,
                'category' => $category,
                'is_teacher' => $isTeacher,
                'role' => $primaryRole,
                'permissions' => $permissions,
                'initial_password' => $plainPassword,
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
                'joining_date' => $validated['joiningDate'] ?? now()->toDateString(),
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
        });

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
            'photoUrl' => ['sometimes', 'nullable', 'string'],
            'photo' => ['sometimes', 'image', 'max:2048'],
            'category' => ['sometimes', 'in:teacher,staff'],
            'isTeacher' => ['sometimes', 'boolean'],
            'role' => ['sometimes', 'in:teacher,admin,accountant,staff'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string'],
            'email' => ['sometimes', 'email', 'max:255'],
            'phone' => ['sometimes', 'string', 'max:30'],
            'gender' => ['sometimes', 'nullable', 'in:male,female,other'],
            'dateOfBirth' => ['sometimes', 'nullable', 'date'],
            'bloodGroup' => ['sometimes', 'nullable', 'string', 'max:10'],
            'religion' => ['sometimes', 'nullable', 'string', 'max:50'],
            'nidNumber' => ['sometimes', 'nullable', 'string', 'max:50'],
            'maritalStatus' => ['sometimes', 'nullable', 'in:single,married,other'],
            'designation' => ['sometimes', 'string', 'max:100'],
            'department' => ['sometimes', 'nullable', 'string', 'max:100'],
            'qualification' => ['sometimes', 'nullable', 'string', 'max:255'],
            'institution' => ['sometimes', 'nullable', 'string', 'max:255'],
            'joiningDate' => ['sometimes', 'date'],
            'employmentType' => ['sometimes', 'in:full_time,part_time,contractual'],
            'basicSalary' => ['sometimes', 'numeric', 'min:0'],
            'experienceYears' => ['sometimes', 'nullable', 'string', 'max:50'],
            'fatherName' => ['sometimes', 'nullable', 'string', 'max:255'],
            'fatherNameBn' => ['sometimes', 'nullable', 'string', 'max:255'],
            'motherName' => ['sometimes', 'nullable', 'string', 'max:255'],
            'motherNameBn' => ['sometimes', 'nullable', 'string', 'max:255'],
            'emergencyContactName' => ['sometimes', 'nullable', 'string', 'max:255'],
            'emergencyContactRelation' => ['sometimes', 'nullable', 'string', 'max:100'],
            'emergencyContactPhone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'status' => ['sometimes', 'in:active,inactive,on_leave,resigned'],
            'presentAddress' => ['sometimes', 'nullable', 'array'],
            'permanentAddress' => ['sometimes', 'nullable', 'array'],
            'bioNotes' => ['sometimes', 'nullable', 'string'],
        ]);

        $photoPath = $teacher->photo_url;
        if ($request->hasFile('photo') || array_key_exists('photoUrl', $validated)) {
            $photoPath = $this->resolveIncomingPhoto($request, $validated['photoUrl'] ?? null);
        }

        $isTeacher = $validated['isTeacher'] ?? (isset($validated['category']) ? $validated['category'] === 'teacher' : $teacher->is_teacher);
        $category = $validated['category'] ?? (isset($validated['isTeacher']) ? ($isTeacher ? 'teacher' : 'staff') : $teacher->category);

        $nextStatus = $validated['status'] ?? $teacher->status;
        $inactiveAt = $nextStatus === 'active'
            ? null
            : ($teacher->status === 'active' ? now() : $teacher->inactive_at);

        $teacher->update([
            'name' => $validated['name'] ?? $teacher->name,
            'name_bn' => array_key_exists('nameBn', $validated) ? $validated['nameBn'] : $teacher->name_bn,
            'photo_url' => $photoPath,
            'category' => $category,
            'is_teacher' => $isTeacher,
            'role' => $validated['role'] ?? $teacher->role,
            'permissions' => $validated['permissions'] ?? $teacher->permissions,
            'email' => $validated['email'] ?? $teacher->email,
            'phone' => $validated['phone'] ?? $teacher->phone,
            'gender' => array_key_exists('gender', $validated) ? $validated['gender'] : $teacher->gender,
            'date_of_birth' => array_key_exists('dateOfBirth', $validated) ? $validated['dateOfBirth'] : $teacher->date_of_birth,
            'blood_group' => array_key_exists('bloodGroup', $validated) ? $validated['bloodGroup'] : $teacher->blood_group,
            'religion' => array_key_exists('religion', $validated) ? $validated['religion'] : $teacher->religion,
            'nid_number' => array_key_exists('nidNumber', $validated) ? $validated['nidNumber'] : $teacher->nid_number,
            'marital_status' => array_key_exists('maritalStatus', $validated) ? $validated['maritalStatus'] : $teacher->marital_status,
            'designation' => $validated['designation'] ?? $teacher->designation,
            'department' => array_key_exists('department', $validated) ? $validated['department'] : $teacher->department,
            'qualification' => array_key_exists('qualification', $validated) ? $validated['qualification'] : $teacher->qualification,
            'institution' => array_key_exists('institution', $validated) ? $validated['institution'] : $teacher->institution,
            'joining_date' => $validated['joiningDate'] ?? $teacher->joining_date,
            'employment_type' => $validated['employmentType'] ?? $teacher->employment_type,
            'basic_salary' => $validated['basicSalary'] ?? $teacher->basic_salary,
            'experience_years' => array_key_exists('experienceYears', $validated) ? $validated['experienceYears'] : $teacher->experience_years,
            'father_name' => array_key_exists('fatherName', $validated) ? $validated['fatherName'] : $teacher->father_name,
            'father_name_bn' => array_key_exists('fatherNameBn', $validated) ? $validated['fatherNameBn'] : $teacher->father_name_bn,
            'mother_name' => array_key_exists('motherName', $validated) ? $validated['motherName'] : $teacher->mother_name,
            'mother_name_bn' => array_key_exists('motherNameBn', $validated) ? $validated['motherNameBn'] : $teacher->mother_name_bn,
            'emergency_contact_name' => array_key_exists('emergencyContactName', $validated) ? $validated['emergencyContactName'] : $teacher->emergency_contact_name,
            'emergency_contact_relation' => array_key_exists('emergencyContactRelation', $validated) ? $validated['emergencyContactRelation'] : $teacher->emergency_contact_relation,
            'emergency_contact_phone' => array_key_exists('emergencyContactPhone', $validated) ? $validated['emergencyContactPhone'] : $teacher->emergency_contact_phone,
            'status' => $nextStatus,
            'inactive_at' => $inactiveAt,
            'present_address' => array_key_exists('presentAddress', $validated) ? $validated['presentAddress'] : $teacher->present_address,
            'permanent_address' => array_key_exists('permanentAddress', $validated) ? $validated['permanentAddress'] : $teacher->permanent_address,
            'bio_notes' => array_key_exists('bioNotes', $validated) ? $validated['bioNotes'] : $teacher->bio_notes,
        ]);

        if ($teacher->user) {
            $teacher->user->update([
                'name' => $teacher->name,
                'phone' => $teacher->phone,
                'role' => $teacher->role,
                'permissions' => $teacher->permissions,
                'is_active' => $teacher->status === 'active',
            ]);
        }

        return $this->success((new TeacherResource($teacher))->resolve(), 'Teacher updated');
    }

    public function updateRoles(Request $request, Teacher $teacher): JsonResponse
    {
        abort_if($teacher->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'roles' => ['required_without:permissions', 'array', 'min:1'],
            'roles.*' => ['string', 'in:teacher,admin,accountant,staff'],
            'permissions' => ['required_without:roles', 'array', 'min:1'],
            'permissions.*' => ['string', 'in:teacher,admin,accountant,staff'],
            'role' => ['sometimes', 'in:teacher,admin,accountant,staff'],
        ]);

        $assignedRoles = $validated['roles'] ?? $validated['permissions'];
        $primaryRole = $validated['role'] ?? $assignedRoles[0];

        $teacher->update([
            'role' => $primaryRole,
            'permissions' => array_values(array_unique($assignedRoles)),
        ]);

        if ($teacher->user) {
            $teacher->user->update([
                'role' => $teacher->role,
                'permissions' => $teacher->permissions,
            ]);
        }

        return $this->success((new TeacherResource($teacher))->resolve(), 'Roles updated successfully');
    }

    public function updateStatus(Request $request, Teacher $teacher): JsonResponse
    {
        abort_if($teacher->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'status' => ['sometimes', 'in:active,inactive,on_leave,resigned'],
            'inactiveAt' => ['sometimes', 'nullable', 'date'],
        ]);

        $nextStatus = $validated['status'] ?? ($teacher->status === 'active' ? 'inactive' : 'active');
        $inactiveAt = $nextStatus === 'active'
            ? null
            : (! empty($validated['inactiveAt']) ? Carbon::parse($validated['inactiveAt']) : now());

        $teacher->update([
            'status' => $nextStatus,
            'inactive_at' => $inactiveAt,
        ]);

        if ($teacher->user) {
            $teacher->user->update([
                'is_active' => $nextStatus === 'active',
            ]);
        }

        return $this->success((new TeacherResource($teacher))->resolve(), 'Teacher status updated');
    }

    public function destroy(Request $request, Teacher $teacher): JsonResponse
    {
        abort_if($teacher->school_id !== $this->schoolId($request), 404);
        $teacher->delete();

        return $this->success(null, 'Teacher deleted');
    }
}
