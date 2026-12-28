<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Controllers\Controller;
use App\Http\Resources\StudentResource;
use App\Http\Resources\TeacherResource;
use App\Models\ClassSection;
use App\Models\SectionClassTeacher;
use App\Models\Student;
use App\Models\SubjectTeacherAllocation;
use App\Models\Teacher;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class TeacherAssignmentController extends Controller
{
    use ApiResponse, ResolvesSchool;

    public function profile(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $teacher = $this->resolveTeacher($request, $schoolId);

        if (! $teacher) {
            return $this->error('No teacher profile linked to this account.', 404, null, 'TEACHER_NOT_FOUND');
        }

        return $this->success(
            (new TeacherResource($teacher))->resolve(),
            'Teacher profile retrieved'
        );
    }

    private function resolveTeacher(Request $request, int $schoolId): ?Teacher
    {
        $user = $request->user();

        return Teacher::where('school_id', $schoolId)
            ->where(function ($q) use ($user): void {
                $q->where('user_id', $user->id)
                    ->orWhere('email', $user->email);
            })
            ->first();
    }

    /**
     * Return summary metrics for the logged-in teacher's dashboard.
     */
    public function dashboard(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $teacher = $this->resolveTeacher($request, $schoolId);

        if (! $teacher) {
            return $this->success([
                'teacherId' => null,
                'totalClasses' => 0,
                'classTeacherCount' => 0,
                'totalStudents' => 0,
                'totalSubjects' => 0,
                'totalAllocations' => 0,
                'weeklyPeriods' => 0,
                'assignedClasses' => [],
            ], 'No teacher profile linked to this account');
        }

        $sessionFilter = $request->query('sessionYear') ?? $request->query('academicYear') ?? $request->query('sessionId');

        $classTeacherQuery = SectionClassTeacher::where('school_id', $schoolId)
            ->where('teacher_id', $teacher->id);
        if ($sessionFilter !== null && $sessionFilter !== '' && $sessionFilter !== 'all') {
            $classTeacherQuery->where('session_id', $sessionFilter);
        }
        $classTeacherSectionIds = $classTeacherQuery->pluck('section_id')->unique()->values();

        $classTeacherSections = $classTeacherSectionIds->isNotEmpty()
            ? ClassSection::with('academicClass')
                ->where('school_id', $schoolId)
                ->whereIn('id', $classTeacherSectionIds)
                ->get()
            : collect();

        $allocationQuery = SubjectTeacherAllocation::with(['academicClass', 'section', 'subject'])
            ->where('school_id', $schoolId)
            ->where('teacher_id', $teacher->id);

        if ($sessionFilter !== null && $sessionFilter !== '' && $sessionFilter !== 'all') {
            $allocationQuery->where('session_id', $sessionFilter);
        }

        $allocations = $allocationQuery->get();

        $sectionIds = $classTeacherSections->pluck('id')
            ->merge($allocations->pluck('section_id'))
            ->unique()
            ->values();

        $studentCounts = $sectionIds->isNotEmpty()
            ? Student::where('school_id', $schoolId)
                ->whereIn('section_id', $sectionIds)
                ->where('status', 'active')
                ->when($sessionFilter !== null && $sessionFilter !== '' && $sessionFilter !== 'all', function ($q) use ($sessionFilter): void {
                    $q->where('session_year', $sessionFilter);
                })
                ->selectRaw('section_id, count(*) as total')
                ->groupBy('section_id')
                ->pluck('total', 'section_id')
            : collect();

        $totalStudents = (int) $studentCounts->sum();
        $totalSubjects = $allocations->pluck('subject_id')->unique()->count();
        $weeklyPeriods = (int) $allocations->sum('periods_per_week');

        return $this->success([
            'teacherId' => (string) $teacher->id,
            'employeeId' => $teacher->employee_id,
            'totalClasses' => $sectionIds->count(),
            'classTeacherCount' => $classTeacherSections->count(),
            'totalStudents' => $totalStudents,
            'totalSubjects' => $totalSubjects,
            'totalAllocations' => $allocations->count(),
            'weeklyPeriods' => $weeklyPeriods,
        ], 'Teacher dashboard metrics retrieved');
    }

    /**
     * Return assigned classes, sections, and subjects for the currently authenticated teacher.
     */
    public function index(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $teacher = $this->resolveTeacher($request, $schoolId);

        if (! $teacher) {
            return $this->success([
                'teacherId' => null,
                'assignedClasses' => [],
                'classTeacherSections' => [],
                'subjectAllocations' => [],
            ], 'No teacher profile linked to this account');
        }

        $sessionFilter = $request->query('sessionYear') ?? $request->query('academicYear') ?? $request->query('sessionId');

        $classTeacherQuery = SectionClassTeacher::where('school_id', $schoolId)
            ->where('teacher_id', $teacher->id);
        if ($sessionFilter !== null && $sessionFilter !== '' && $sessionFilter !== 'all') {
            $classTeacherQuery->where('session_id', $sessionFilter);
        }
        $classTeacherSectionIds = $classTeacherQuery->pluck('section_id')->unique()->values();

        $classTeacherSections = $classTeacherSectionIds->isNotEmpty()
            ? ClassSection::with('academicClass')
                ->where('school_id', $schoolId)
                ->whereIn('id', $classTeacherSectionIds)
                ->get()
            : collect();

        $allocationQuery = SubjectTeacherAllocation::with(['academicClass', 'section', 'subject'])
            ->where('school_id', $schoolId)
            ->where('teacher_id', $teacher->id);

        if ($sessionFilter !== null && $sessionFilter !== '' && $sessionFilter !== 'all') {
            $allocationQuery->where('session_id', $sessionFilter);
        }

        $allocations = $allocationQuery->get();

        // Count active students per section in one query
        $sectionIds = $classTeacherSections->pluck('id')
            ->merge($allocations->pluck('section_id'))
            ->unique()
            ->values();

        $studentCounts = $sectionIds->isNotEmpty()
            ? Student::where('school_id', $schoolId)
                ->whereIn('section_id', $sectionIds)
                ->where('status', 'active')
                ->when($sessionFilter !== null && $sessionFilter !== '' && $sessionFilter !== 'all', function ($q) use ($sessionFilter): void {
                    $q->where('session_year', $sessionFilter);
                })
                ->selectRaw('section_id, count(*) as total')
                ->groupBy('section_id')
                ->pluck('total', 'section_id')
            : collect();

        // Group combined class + section assignments
        $grouped = [];

        foreach ($classTeacherSections as $sec) {
            $key = "{$sec->class_id}_{$sec->id}";
            $grouped[$key] = [
                'classId' => (string) $sec->class_id,
                'className' => $sec->academicClass?->name ?? '',
                'classNameBn' => $sec->academicClass?->name_bn ?? '',
                'numericOrder' => $sec->academicClass?->numeric_order,
                'sectionId' => (string) $sec->id,
                'sectionName' => $sec->name,
                'sectionNameBn' => $sec->name_bn ?? '',
                'roomNumber' => $sec->room_number ?? '',
                'capacity' => $sec->capacity,
                'studentCount' => (int) ($studentCounts[$sec->id] ?? 0),
                'isClassTeacher' => true,
                'subjects' => [],
            ];
        }

        foreach ($allocations as $alloc) {
            $key = "{$alloc->class_id}_{$alloc->section_id}";
            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'classId' => (string) $alloc->class_id,
                    'className' => $alloc->academicClass?->name ?? '',
                    'classNameBn' => $alloc->academicClass?->name_bn ?? '',
                    'numericOrder' => $alloc->academicClass?->numeric_order,
                    'sectionId' => (string) $alloc->section_id,
                    'sectionName' => $alloc->section?->name ?? '',
                    'sectionNameBn' => $alloc->section?->name_bn ?? '',
                    'roomNumber' => $alloc->section?->room_number ?? '',
                    'capacity' => $alloc->section?->capacity ?? 0,
                    'studentCount' => (int) ($studentCounts[$alloc->section_id] ?? 0),
                    'isClassTeacher' => false,
                    'subjects' => [],
                ];
            }

            if ($alloc->subject) {
                $grouped[$key]['subjects'][] = [
                    'allocationId' => (string) $alloc->id,
                    'sessionId' => $alloc->session_id,
                    'subjectId' => (string) $alloc->subject_id,
                    'subjectName' => $alloc->subject->name,
                    'subjectNameBn' => $alloc->subject->name_bn ?? '',
                    'code' => $alloc->subject->code,
                    'type' => $alloc->subject->type,
                    'periodsPerWeek' => $alloc->periods_per_week,
                ];
            }
        }

        $assignedClasses = collect(array_values($grouped))
            ->sortBy([['numericOrder', 'asc'], ['sectionName', 'asc']])
            ->values()
            ->all();

        return $this->success([
            'teacherId' => (string) $teacher->id,
            'employeeId' => $teacher->employee_id,
            'assignedClasses' => $assignedClasses,
            'classTeacherSections' => $classTeacherSections->map(fn (ClassSection $s): array => [
                'sectionId' => (string) $s->id,
                'sectionName' => $s->name,
                'classId' => (string) $s->class_id,
                'className' => $s->academicClass?->name ?? '',
                'roomNumber' => $s->room_number ?? '',
                'studentCount' => (int) ($studentCounts[$s->id] ?? 0),
            ])->values()->all(),
            'subjectAllocations' => $allocations->map(fn (SubjectTeacherAllocation $a): array => [
                'id' => (string) $a->id,
                'sessionId' => $a->session_id,
                'classId' => (string) $a->class_id,
                'className' => $a->academicClass?->name ?? '',
                'sectionId' => (string) $a->section_id,
                'sectionName' => $a->section?->name ?? '',
                'subjectId' => (string) $a->subject_id,
                'subjectName' => $a->subject?->name ?? '',
                'periodsPerWeek' => $a->periods_per_week,
            ])->values()->all(),
        ], 'Teacher assignments retrieved');
    }

    /**
     * Return students scoped to the logged-in teacher's assigned classes/sections/subjects.
     */
    public function students(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $teacher = $this->resolveTeacher($request, $schoolId);
        $perPage = (int) $request->query('perPage', 50);

        if (! $teacher) {
            return $this->paginated(
                new LengthAwarePaginator([], 0, $perPage),
                StudentResource::class,
                'No teacher profile linked to this account'
            );
        }

        $sessionFilter = $request->query('sessionYear') ?? $request->query('academicYear') ?? $request->query('sessionId');

        $classTeacherQuery = SectionClassTeacher::where('school_id', $schoolId)
            ->where('teacher_id', $teacher->id);
        if ($sessionFilter !== null && $sessionFilter !== '' && $sessionFilter !== 'all') {
            $classTeacherQuery->where('session_id', $sessionFilter);
        }
        $classTeacherSectionIds = $classTeacherQuery->pluck('section_id')->unique()->values();

        $allocationQuery = SubjectTeacherAllocation::where('school_id', $schoolId)
            ->where('teacher_id', $teacher->id);

        if ($sessionFilter !== null && $sessionFilter !== '' && $sessionFilter !== 'all') {
            $allocationQuery->where('session_id', $sessionFilter);
        }
        if ($request->filled('subjectId')) {
            $allocationQuery->where('subject_id', $request->query('subjectId'));
        }

        $subjectSectionIds = $allocationQuery->pluck('section_id');

        $onlyClassTeacher = filter_var($request->query('onlyClassTeacher', false), FILTER_VALIDATE_BOOLEAN);

        if ($onlyClassTeacher) {
            $allowedSectionIds = $request->filled('subjectId')
                ? $classTeacherSectionIds->intersect($subjectSectionIds)
                : $classTeacherSectionIds;
        } elseif ($request->filled('subjectId')) {
            $allowedSectionIds = $subjectSectionIds;
        } else {
            $allowedSectionIds = $classTeacherSectionIds->merge($subjectSectionIds)->unique();
        }

        $allowedSectionIds = $allowedSectionIds->values();

        if ($allowedSectionIds->isEmpty()) {
            return $this->paginated(
                new LengthAwarePaginator([], 0, $perPage),
                StudentResource::class,
                'Teacher students retrieved'
            );
        }

        $query = Student::with(['academicClass', 'section'])
            ->where('school_id', $schoolId)
            ->whereIn('section_id', $allowedSectionIds);

        if ($sessionFilter !== null && $sessionFilter !== '' && $sessionFilter !== 'all') {
            $query->where('session_year', $sessionFilter);
        }
        if ($request->filled('classId')) {
            $query->where('class_id', $request->query('classId'));
        }
        if ($request->filled('sectionId')) {
            $query->where('section_id', $request->query('sectionId'));
        }

        $status = $request->query('status', 'active');
        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($request->filled('search')) {
            $search = $request->query('search');
            $operator = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $operator): void {
                $q->where('first_name', $operator, "%{$search}%")
                    ->orWhere('last_name', $operator, "%{$search}%")
                    ->orWhere('full_name_bn', $operator, "%{$search}%")
                    ->orWhere('admission_number', $operator, "%{$search}%")
                    ->orWhere('roll_number', $operator, "%{$search}%")
                    ->orWhere('guardian_phone', $operator, "%{$search}%");
            });
        }

        $paginator = $query->orderBy('class_id')
            ->orderBy('section_id')
            ->orderBy('roll_number')
            ->paginate($perPage);

        return $this->paginated($paginator, StudentResource::class, 'Teacher students retrieved');
    }
}
