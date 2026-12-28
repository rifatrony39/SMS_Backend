<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\ExamResource;
use App\Models\AcademicClass;
use App\Models\Exam;
use App\Services\ExamResultService;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExamController extends Controller
{
    use ApiResponse, ResolvesSchool;

    public function index(Request $request): JsonResponse
    {
        $query = Exam::where('school_id', $this->schoolId($request));

        if ($request->filled('examCategory')) {
            $query->where('exam_category', $request->query('examCategory'));
        }
        if ($request->filled('status') && $request->query('status') !== 'all') {
            $query->where('status', $request->query('status'));
        }
        $session = $request->query('session') ?? $request->query('academicYear') ?? $request->query('sessionYear');
        if ($session !== null && $session !== '' && $session !== 'all') {
            $query->where('session', $session);
        }
        if ($request->filled('search')) {
            $search = $request->query('search');
            $operator = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $operator): void {
                $q->where('title', $operator, "%{$search}%")
                    ->orWhere('term', $operator, "%{$search}%")
                    ->orWhere('session', $operator, "%{$search}%");
            });
        }

        $exams = $query->orderByDesc('id')->get();

        return $this->success(ExamResource::collection($exams)->resolve(), 'Examinations retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'session' => ['required', 'string', 'max:50'],
            'term' => ['required', 'string', 'max:100'],
            'examCategory' => ['nullable', 'in:main,class_test_quiz'],
            'startDate' => ['nullable', 'date'],
            'endDate' => ['nullable', 'date', 'after_or_equal:startDate'],
            'targetClassIds' => ['required_without:targetClassId', 'array', 'min:1'],
            'targetClassIds.*' => ['integer', 'exists:academic_classes,id'],
            'targetClassId' => ['required_without:targetClassIds', 'integer', 'exists:academic_classes,id'],
            'status' => ['nullable', 'in:draft,scheduled,ongoing,marks_entry,completed,published'],
        ]);

        $classIds = isset($validated['targetClassIds'])
            ? array_values(array_unique(array_map('intval', $validated['targetClassIds'])))
            : [(int) $validated['targetClassId']];

        $targetClasses = AcademicClass::where('school_id', $schoolId)
            ->whereIn('id', $classIds)
            ->orderBy('numeric_order')
            ->pluck('name')
            ->values()
            ->all();

        $exam = Exam::create([
            'school_id' => $schoolId,
            'title' => $validated['title'],
            'session' => $validated['session'],
            'term' => $validated['term'],
            'exam_category' => $validated['examCategory'] ?? 'main',
            'start_date' => $validated['startDate'] ?? null,
            'end_date' => $validated['endDate'] ?? null,
            'target_class_ids' => array_map('strval', $classIds),
            'target_classes' => $targetClasses,
            'status' => $validated['status'] ?? 'scheduled',
        ]);

        return $this->success((new ExamResource($exam))->resolve(), 'Examination created', 201);
    }

    public function show(Request $request, Exam $exam): JsonResponse
    {
        abort_if($exam->school_id !== $this->schoolId($request), 404);

        return $this->success((new ExamResource($exam))->resolve(), 'Examination retrieved');
    }

    public function update(Request $request, Exam $exam): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        abort_if($exam->school_id !== $schoolId, 404);

        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'session' => ['sometimes', 'string', 'max:50'],
            'term' => ['sometimes', 'string', 'max:100'],
            'examCategory' => ['sometimes', 'in:main,class_test_quiz'],
            'startDate' => ['sometimes', 'nullable', 'date'],
            'endDate' => ['sometimes', 'nullable', 'date'],
            'targetClassIds' => ['sometimes', 'array', 'min:1'],
            'targetClassIds.*' => ['integer', 'exists:academic_classes,id'],
            'targetClassId' => ['sometimes', 'integer', 'exists:academic_classes,id'],
            'status' => ['sometimes', 'in:draft,scheduled,ongoing,marks_entry,completed,published'],
        ]);

        if ($blocked = $this->publishBlocked($exam, $validated['status'] ?? null)) {
            return $blocked;
        }

        $classIds = $exam->target_class_ids ?? [];
        $targetClasses = $exam->target_classes ?? [];

        if (isset($validated['targetClassIds']) || isset($validated['targetClassId'])) {
            $intIds = isset($validated['targetClassIds'])
                ? array_values(array_unique(array_map('intval', $validated['targetClassIds'])))
                : [(int) $validated['targetClassId']];

            $classIds = array_map('strval', $intIds);
            $targetClasses = AcademicClass::where('school_id', $schoolId)
                ->whereIn('id', $intIds)
                ->orderBy('numeric_order')
                ->pluck('name')
                ->values()
                ->all();
        }

        $exam->update([
            'title' => $validated['title'] ?? $exam->title,
            'session' => $validated['session'] ?? $exam->session,
            'term' => $validated['term'] ?? $exam->term,
            'exam_category' => $validated['examCategory'] ?? $exam->exam_category,
            'start_date' => array_key_exists('startDate', $validated) ? $validated['startDate'] : $exam->start_date,
            'end_date' => array_key_exists('endDate', $validated) ? $validated['endDate'] : $exam->end_date,
            'target_class_ids' => $classIds,
            'target_classes' => $targetClasses,
            'status' => $validated['status'] ?? $exam->status,
        ]);

        return $this->success((new ExamResource($exam))->resolve(), 'Examination updated');
    }

    public function updateStatus(Request $request, Exam $exam): JsonResponse
    {
        abort_if($exam->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'status' => ['required', 'in:draft,scheduled,ongoing,marks_entry,completed,published'],
        ]);

        if ($blocked = $this->publishBlocked($exam, $validated['status'])) {
            return $blocked;
        }

        $exam->update(['status' => $validated['status']]);

        return $this->success((new ExamResource($exam))->resolve(), 'Examination status updated');
    }

    public function destroy(Request $request, Exam $exam): JsonResponse
    {
        abort_if($exam->school_id !== $this->schoolId($request), 404);
        $exam->delete();

        return $this->success(null, 'Examination deleted');
    }

    /**
     * An exam can only be published once every student in its classes has a processed result.
     */
    private function publishBlocked(Exam $exam, ?string $nextStatus): ?JsonResponse
    {
        if ($nextStatus !== 'published' || $exam->status === 'published') {
            return null;
        }
        $blockers = app(ExamResultService::class)->publishBlockers($exam);

        return $blockers === []
            ? null
            : $this->error('Process all results before publishing.', 422, ['missing' => $blockers], 'RESULT_NOT_READY');
    }
}
