<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\ClassSectionResource;
use App\Models\AcademicSession;
use App\Models\ClassSection;
use App\Models\SectionClassTeacher;
use App\Models\Student;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClassSectionController extends Controller
{
    use ApiResponse, ResolvesSchool;

    private function resolveSessionId(Request $request, int $schoolId): string
    {
        $session = $request->input('sessionId')
            ?? $request->input('sessionYear')
            ?? $request->query('sessionId')
            ?? $request->query('sessionYear');

        if ($session !== null && $session !== '' && $session !== 'all') {
            return (string) $session;
        }

        return (string) (AcademicSession::where('school_id', $schoolId)
            ->orderByDesc('is_current')
            ->orderByDesc('id')
            ->value('name') ?? date('Y'));
    }

    private function currentSessionName(int $schoolId): string
    {
        return (string) (AcademicSession::where('school_id', $schoolId)
            ->orderByDesc('is_current')
            ->orderByDesc('id')
            ->value('name') ?? date('Y'));
    }

    public function index(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $sessionId = $this->resolveSessionId($request, $schoolId);

        $query = ClassSection::with('sectionClassTeachers')
            ->where('school_id', $schoolId);

        if ($request->filled('classId')) {
            $query->where('class_id', $request->query('classId'));
        }
        if ($request->filled('isActive')) {
            $query->where('is_active', filter_var($request->query('isActive'), FILTER_VALIDATE_BOOLEAN));
        }
        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $operator = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $operator): void {
                $q->where('name', $operator, "%{$search}%")
                    ->orWhere('name_bn', $operator, "%{$search}%")
                    ->orWhere('room_number', $operator, "%{$search}%")
                    ->orWhereHas('academicClass', function ($cq) use ($search, $operator): void {
                        $cq->where('name', $operator, "%{$search}%")
                            ->orWhere('name_bn', $operator, "%{$search}%");
                    });
            });
        }

        $query->orderBy('class_id')->orderBy('name');

        $isPaginated = $request->filled('page') || $request->filled('perPage');
        $paginator = $isPaginated
            ? $query->paginate(max(1, min(500, (int) $request->query('perPage', 20))))
            : null;
        $sections = $paginator ? $paginator->getCollection() : $query->get();

        $sectionIds = $sections->pluck('id');
        $studentCounts = $sectionIds->isNotEmpty()
            ? Student::where('school_id', $schoolId)
                ->whereIn('section_id', $sectionIds)
                ->where('session_year', $sessionId)
                ->where('status', 'active')
                ->selectRaw('section_id, count(*) as total')
                ->groupBy('section_id')
                ->pluck('total', 'section_id')
            : collect();

        foreach ($sections as $section) {
            $match = $section->sectionClassTeachers->firstWhere('session_id', $sessionId);
            $section->setAttribute('resolved_session_id', $sessionId);
            $section->setAttribute(
                'resolved_class_teacher_id',
                $match?->teacher_id ? (string) $match->teacher_id : null
            );
            $section->setAttribute('resolved_students_count', (int) ($studentCounts[$section->id] ?? 0));
        }

        if ($paginator) {
            return $this->paginated($paginator, ClassSectionResource::class, 'Sections retrieved');
        }

        return $this->success(ClassSectionResource::collection($sections)->resolve(), 'Sections retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $validated = $request->validate([
            'classId' => ['required', 'integer', 'exists:academic_classes,id'],
            'name' => ['required', 'string', 'max:100'],
            'nameBn' => ['nullable', 'string', 'max:100'],
            'roomNumber' => ['nullable', 'string', 'max:50'],
            'capacity' => ['required', 'integer', 'min:1'],
            'classTeacherId' => ['nullable', 'integer', 'exists:teachers,id'],
            'teacherId' => ['nullable', 'integer', 'exists:teachers,id'],
            'sessionId' => ['nullable', 'string', 'max:32'],
            'sessionYear' => ['nullable', 'string', 'max:32'],
            'isActive' => ['nullable', 'boolean'],
        ]);

        $sessionId = $this->resolveSessionId($request, $schoolId);
        $classTeacherId = $validated['classTeacherId'] ?? $validated['teacherId'] ?? null;

        $section = ClassSection::create([
            'school_id' => $schoolId,
            'class_id' => $validated['classId'],
            'name' => $validated['name'],
            'name_bn' => $validated['nameBn'] ?? null,
            'room_number' => $validated['roomNumber'] ?? null,
            'capacity' => $validated['capacity'],
            'class_teacher_id' => $classTeacherId,
            'is_active' => $validated['isActive'] ?? true,
        ]);

        if ($classTeacherId !== null) {
            SectionClassTeacher::updateOrCreate(
                [
                    'school_id' => $schoolId,
                    'section_id' => $section->id,
                    'session_id' => $sessionId,
                ],
                ['teacher_id' => $classTeacherId]
            );
        }

        $section->load('sectionClassTeachers');
        $section->setAttribute('resolved_session_id', $sessionId);
        $section->setAttribute('resolved_class_teacher_id', $classTeacherId ? (string) $classTeacherId : null);

        return $this->success((new ClassSectionResource($section))->resolve(), 'Section created', 201);
    }

    public function show(Request $request, ClassSection $section): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        abort_if($section->school_id !== $schoolId, 404);
        $section->load('sectionClassTeachers');

        return $this->success((new ClassSectionResource($section))->resolve(), 'Section retrieved');
    }

    public function update(Request $request, ClassSection $section): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        abort_if($section->school_id !== $schoolId, 404);

        $validated = $request->validate([
            'classId' => ['sometimes', 'integer', 'exists:academic_classes,id'],
            'name' => ['sometimes', 'string', 'max:100'],
            'nameBn' => ['sometimes', 'nullable', 'string', 'max:100'],
            'roomNumber' => ['sometimes', 'nullable', 'string', 'max:50'],
            'capacity' => ['sometimes', 'integer', 'min:1'],
            'classTeacherId' => ['sometimes', 'nullable', 'integer', 'exists:teachers,id'],
            'teacherId' => ['sometimes', 'nullable', 'integer', 'exists:teachers,id'],
            'sessionId' => ['nullable', 'string', 'max:32'],
            'sessionYear' => ['nullable', 'string', 'max:32'],
            'isActive' => ['sometimes', 'boolean'],
        ]);

        $sessionId = $this->resolveSessionId($request, $schoolId);
        $hasTeacherInput = array_key_exists('classTeacherId', $validated) || array_key_exists('teacherId', $validated);
        $classTeacherId = $section->class_teacher_id;
        if (array_key_exists('classTeacherId', $validated)) {
            $classTeacherId = $validated['classTeacherId'];
        } elseif (array_key_exists('teacherId', $validated)) {
            $classTeacherId = $validated['teacherId'];
        }

        if ($hasTeacherInput) {
            SectionClassTeacher::updateOrCreate(
                [
                    'school_id' => $schoolId,
                    'section_id' => $section->id,
                    'session_id' => $sessionId,
                ],
                ['teacher_id' => $classTeacherId]
            );
        }

        $isCurrentSession = $sessionId === $this->currentSessionName($schoolId);

        $section->update([
            'class_id' => $validated['classId'] ?? $section->class_id,
            'name' => $validated['name'] ?? $section->name,
            'name_bn' => array_key_exists('nameBn', $validated) ? $validated['nameBn'] : $section->name_bn,
            'room_number' => array_key_exists('roomNumber', $validated) ? $validated['roomNumber'] : $section->room_number,
            'capacity' => $validated['capacity'] ?? $section->capacity,
            'class_teacher_id' => ($hasTeacherInput && $isCurrentSession) ? $classTeacherId : $section->class_teacher_id,
            'is_active' => $validated['isActive'] ?? $section->is_active,
        ]);

        $section->load('sectionClassTeachers');
        $match = $section->sectionClassTeachers->firstWhere('session_id', $sessionId);
        $section->setAttribute('resolved_session_id', $sessionId);
        $section->setAttribute('resolved_class_teacher_id', $match?->teacher_id ? (string) $match->teacher_id : null);

        return $this->success((new ClassSectionResource($section))->resolve(), 'Section updated');
    }

    public function toggleStatus(Request $request, ClassSection $section): JsonResponse
    {
        abort_if($section->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'isActive' => ['sometimes', 'boolean'],
        ]);

        $section->update([
            'is_active' => $validated['isActive'] ?? ! $section->is_active,
        ]);

        return $this->success(
            (new ClassSectionResource($section))->resolve(),
            $section->is_active ? 'Section activated' : 'Section deactivated'
        );
    }

    public function destroy(Request $request, ClassSection $section): JsonResponse
    {
        abort_if($section->school_id !== $this->schoolId($request), 404);
        $section->delete();

        return $this->success(null, 'Section deleted');
    }
}
