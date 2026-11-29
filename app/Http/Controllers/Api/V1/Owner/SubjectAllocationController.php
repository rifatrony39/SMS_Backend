<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\SubjectTeacherAllocationResource;
use App\Models\SubjectTeacherAllocation;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubjectAllocationController extends Controller
{
    use ApiResponse, ResolvesSchool;

    public function index(Request $request): JsonResponse
    {
        $query = SubjectTeacherAllocation::where('school_id', $this->schoolId($request));

        if ($request->filled('sessionId')) {
            $query->where('session_id', $request->query('sessionId'));
        }
        if ($request->filled('classId')) {
            $query->where('class_id', $request->query('classId'));
        }
        if ($request->filled('sectionId')) {
            $query->where('section_id', $request->query('sectionId'));
        }

        $allocations = $query->get();

        return $this->success(
            SubjectTeacherAllocationResource::collection($allocations)->resolve(),
            'Subject allocations retrieved'
        );
    }

    public function store(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);

        $validated = $request->validate([
            'sessionId' => ['required', 'string'],
            'classId' => ['required', 'integer', 'exists:academic_classes,id'],
            'sectionId' => ['required', 'integer', 'exists:class_sections,id'],
            'subjectId' => ['required', 'integer', 'exists:subjects,id'],
            'teacherId' => ['required', 'integer', 'exists:teachers,id'],
            'periodsPerWeek' => ['nullable', 'integer', 'min:1'],
        ]);

        $allocation = SubjectTeacherAllocation::updateOrCreate(
            [
                'school_id' => $schoolId,
                'session_id' => $validated['sessionId'],
                'class_id' => $validated['classId'],
                'section_id' => $validated['sectionId'],
                'subject_id' => $validated['subjectId'],
            ],
            [
                'teacher_id' => $validated['teacherId'],
                'periods_per_week' => $validated['periodsPerWeek'] ?? 5,
            ]
        );

        return $this->success(
            (new SubjectTeacherAllocationResource($allocation))->resolve(),
            'Allocation saved',
            201
        );
    }

    public function bulkSave(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);

        $validated = $request->validate([
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.sessionId' => ['required', 'string'],
            'allocations.*.classId' => ['required', 'integer', 'exists:academic_classes,id'],
            'allocations.*.sectionId' => ['required', 'integer', 'exists:class_sections,id'],
            'allocations.*.subjectId' => ['required', 'integer', 'exists:subjects,id'],
            'allocations.*.teacherId' => ['required', 'integer', 'exists:teachers,id'],
            'allocations.*.periodsPerWeek' => ['nullable', 'integer', 'min:1'],
        ]);

        $saved = DB::transaction(function () use ($schoolId, $validated): array {
            $results = [];
            foreach ($validated['allocations'] as $item) {
                $results[] = SubjectTeacherAllocation::updateOrCreate(
                    [
                        'school_id' => $schoolId,
                        'session_id' => $item['sessionId'],
                        'class_id' => $item['classId'],
                        'section_id' => $item['sectionId'],
                        'subject_id' => $item['subjectId'],
                    ],
                    [
                        'teacher_id' => $item['teacherId'],
                        'periods_per_week' => $item['periodsPerWeek'] ?? 5,
                    ]
                );
            }

            return $results;
        });

        return $this->success(
            SubjectTeacherAllocationResource::collection($saved)->resolve(),
            'Allocations saved'
        );
    }

    public function destroy(Request $request, SubjectTeacherAllocation $allocation): JsonResponse
    {
        abort_if($allocation->school_id !== $this->schoolId($request), 404);
        $allocation->delete();

        return $this->success(null, 'Allocation removed');
    }
}
