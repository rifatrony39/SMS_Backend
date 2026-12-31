<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\SubjectResource;
use App\Models\Subject;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubjectController extends Controller
{
    use ApiResponse, ResolvesSchool;

    public function index(Request $request): JsonResponse
    {
        $sessionId = $request->query('sessionId') ?? $request->query('sessionYear');

        $query = Subject::where('school_id', $this->schoolId($request))
            ->with(['allocations' => function ($q) use ($sessionId): void {
                if ($sessionId !== null && $sessionId !== '' && $sessionId !== 'all') {
                    $q->where('session_id', $sessionId);
                }
                $q->with(['section', 'teacher']);
            }]);

        if ($request->filled('classId')) {
            $query->where('class_id', $request->query('classId'));
        }

        if ($request->filled('type')) {
            $query->where('type', $request->query('type'));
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
                    ->orWhere('code', $operator, "%{$search}%");
            });
        }

        $query->orderBy('class_id')->orderBy('code');

        if ($request->filled('page') || $request->filled('perPage')) {
            $perPage = max(1, min(500, (int) $request->query('perPage', 20)));
            $paginator = $query->paginate($perPage);

            return $this->paginated($paginator, SubjectResource::class, 'Subjects retrieved');
        }

        $subjects = $query->get();

        return $this->success(SubjectResource::collection($subjects)->resolve(), 'Subjects retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'classId' => ['required', 'integer', 'exists:academic_classes,id'],
            'name' => ['required', 'string', 'max:150'],
            'nameBn' => ['nullable', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:30'],
            'type' => ['required', 'in:compulsory,optional,additional'],
            'totalMarks' => ['required', 'integer', 'min:1'],
            'passMarks' => ['required', 'integer', 'min:0'],
            'cqMarks' => ['nullable', 'integer', 'min:0'],
            'mcqMarks' => ['nullable', 'integer', 'min:0'],
            'practicalMarks' => ['nullable', 'integer', 'min:0'],
            'isActive' => ['nullable', 'boolean'],
        ]);

        $subject = Subject::create([
            'school_id' => $this->schoolId($request),
            'class_id' => $validated['classId'],
            'name' => $validated['name'],
            'name_bn' => $validated['nameBn'] ?? null,
            'code' => $validated['code'],
            'type' => $validated['type'],
            'total_marks' => $validated['totalMarks'],
            'pass_marks' => $validated['passMarks'],
            'cq_marks' => $validated['cqMarks'] ?? null,
            'mcq_marks' => $validated['mcqMarks'] ?? null,
            'practical_marks' => $validated['practicalMarks'] ?? null,
            'is_active' => $validated['isActive'] ?? true,
        ]);

        return $this->success((new SubjectResource($subject))->resolve(), 'Subject created', 201);
    }

    public function show(Request $request, Subject $subject): JsonResponse
    {
        abort_if($subject->school_id !== $this->schoolId($request), 404);

        return $this->success((new SubjectResource($subject))->resolve(), 'Subject retrieved');
    }

    public function update(Request $request, Subject $subject): JsonResponse
    {
        abort_if($subject->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'classId' => ['sometimes', 'integer', 'exists:academic_classes,id'],
            'name' => ['sometimes', 'string', 'max:150'],
            'nameBn' => ['sometimes', 'nullable', 'string', 'max:150'],
            'code' => ['sometimes', 'string', 'max:30'],
            'type' => ['sometimes', 'in:compulsory,optional,additional'],
            'totalMarks' => ['sometimes', 'integer', 'min:1'],
            'passMarks' => ['sometimes', 'integer', 'min:0'],
            'cqMarks' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'mcqMarks' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'practicalMarks' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'isActive' => ['sometimes', 'boolean'],
        ]);

        $subject->update([
            'class_id' => $validated['classId'] ?? $subject->class_id,
            'name' => $validated['name'] ?? $subject->name,
            'name_bn' => array_key_exists('nameBn', $validated) ? $validated['nameBn'] : $subject->name_bn,
            'code' => $validated['code'] ?? $subject->code,
            'type' => $validated['type'] ?? $subject->type,
            'total_marks' => $validated['totalMarks'] ?? $subject->total_marks,
            'pass_marks' => $validated['passMarks'] ?? $subject->pass_marks,
            'cq_marks' => array_key_exists('cqMarks', $validated) ? $validated['cqMarks'] : $subject->cq_marks,
            'mcq_marks' => array_key_exists('mcqMarks', $validated) ? $validated['mcqMarks'] : $subject->mcq_marks,
            'practical_marks' => array_key_exists('practicalMarks', $validated) ? $validated['practicalMarks'] : $subject->practical_marks,
            'is_active' => $validated['isActive'] ?? $subject->is_active,
        ]);

        return $this->success((new SubjectResource($subject))->resolve(), 'Subject updated');
    }

    public function toggleStatus(Request $request, Subject $subject): JsonResponse
    {
        abort_if($subject->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'isActive' => ['sometimes', 'boolean'],
        ]);

        $subject->update([
            'is_active' => $validated['isActive'] ?? ! $subject->is_active,
        ]);

        return $this->success(
            (new SubjectResource($subject))->resolve(),
            $subject->is_active ? 'Subject activated' : 'Subject deactivated'
        );
    }

    public function destroy(Request $request, Subject $subject): JsonResponse
    {
        abort_if($subject->school_id !== $this->schoolId($request), 404);
        $subject->delete();

        return $this->success(null, 'Subject deleted');
    }
}
